"""Google OpenID Connect for the Django application only."""
import time
import uuid

from authlib.integrations.django_client import OAuth
from authlib.integrations.base_client.errors import OAuthError
from django.conf import settings
from django.contrib import messages
from django.contrib.auth import login
from django.contrib.auth.models import User
from django.db import IntegrityError, transaction
from django.http import HttpResponse
from django.shortcuts import redirect, render
from django.urls import reverse
from django.views.decorators.http import require_GET, require_http_methods
from joserfc.errors import JoseError
from requests.exceptions import RequestException

from .forms import LoginForm, RoleForm
from .models import Profile
from .views import create_profile, google_enabled, limited


def google_client():
    return OAuth().register(
        'google', client_id=settings.GOOGLE_CLIENT_ID, client_secret=settings.GOOGLE_CLIENT_SECRET,
        server_metadata_url='https://accounts.google.com/.well-known/openid-configuration',
        client_kwargs={'scope': 'openid', 'code_challenge_method': 'S256', 'default_timeout': 10},
    )


def failed(request):
    messages.error(request, 'ورود با گوگل انجام نشد. دوباره تلاش کن یا با نام کاربری وارد شو.')
    return redirect('login')


@require_GET
def start(request):
    if request.user.is_authenticated:
        return redirect('dashboard')
    if not google_enabled() or limited(request, 'google-start', 15):
        return failed(request)
    request.session.pop('google_pending', None)
    callback_url = settings.SITE_ORIGIN.rstrip('/') + reverse('google-callback')
    try:
        return google_client().authorize_redirect(request, callback_url, prompt='select_account')
    except (OAuthError, RequestException, ValueError):
        return failed(request)


def signed_in(request, user):
    request.session.pop('google_pending', None)
    login(request, user)
    request.session['google_login_at'] = time.time()
    return redirect('dashboard')


@require_GET
def callback(request):
    if request.user.is_authenticated or not google_enabled() or not request.GET.get('code') or not request.GET.get('state'):
        return failed(request)
    try:
        # Authlib validates state, nonce, signature, expiry, issuer and audience.
        token = google_client().authorize_access_token(request)
        subject = token['userinfo']['sub']
        if not token.get('id_token') or not isinstance(subject, str) or not 1 <= len(subject) <= 255:
            return failed(request)
    except (OAuthError, JoseError, RequestException, ValueError, KeyError, TypeError):
        return failed(request)
    profile = Profile.objects.select_related('user').filter(google_sub=subject).first()
    if profile:
        if not profile.user.is_active or profile.user.is_staff or profile.user.is_superuser:
            return failed(request)
        return signed_in(request, profile.user)
    request.session.cycle_key()
    request.session['google_pending'] = [subject, time.time()]
    return redirect('google-complete')


@require_http_methods(['GET', 'POST'])
def complete(request):
    pending = request.session.get('google_pending')
    if request.user.is_authenticated or not google_enabled() or not pending or time.time() - pending[1] > 600:
        request.session.pop('google_pending', None)
        return failed(request)
    subject = pending[0]
    linking = request.POST.get('action') == 'link'
    if request.method == 'POST' and limited(request, 'login' if linking else 'register', 8):
        return HttpResponse('یک دقیقه بعد دوباره تلاش کن.', status=429)
    role = RoleForm(None if linking else request.POST or None)
    credentials = LoginForm(request, data=request.POST if linking else None)
    try:
        if linking and credentials.is_valid():
            user = credentials.get_user()
            if user.is_staff or user.is_superuser or not Profile.objects.filter(
                user=user, google_sub__isnull=True
            ).update(google_sub=subject):
                return failed(request)
            return signed_in(request, user)
        if request.POST.get('action') == 'create' and role.is_valid():
            with transaction.atomic():
                user = User.objects.create_user(username='google-' + uuid.uuid4().hex)
                create_profile(user, role.cleaned_data, google_sub=subject)
            return signed_in(request, user)
    except IntegrityError:
        return failed(request)
    return render(request, 'google_complete.html', {
        'page_title': 'تکمیل ورود با گوگل', 'noindex': True, 'role_form': role,
        'credentials': credentials, 'linking': linking,
    })
