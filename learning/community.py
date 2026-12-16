import logging
from smtplib import SMTPException

from django.conf import settings
from django.contrib import messages
from django.contrib.auth.decorators import login_required
from django.core.exceptions import PermissionDenied
from django.core.mail import send_mail
from django.core.paginator import Paginator
from django.db.models import Count, F, OuterRef, Q, Subquery
from django.http import HttpResponse
from django.shortcuts import get_object_or_404, redirect, render
from django.urls import reverse
from django.views.decorators.http import require_POST

from .forms import CommentForm, MessageForm
from .models import Content, DirectMessage, Profile, TeacherPost
from .views import limited


@login_required
@require_POST
def comment(request, slug):
    item = get_object_or_404(Content, slug=slug, status='published', kind__in=['games', 'exercises'])
    if limited(request, 'comment', 10):
        return HttpResponse('یک دقیقه بعد دوباره تلاش کنید.', status=429)
    form = CommentForm(request.POST)
    if form.is_valid():
        item.comments.create(author=request.user, body=form.cleaned_data['body'])
        messages.success(request, 'نظرت ثبت شد و پس از بررسی مدیر نمایش داده می‌شود.')
    else:
        messages.error(request, 'نظر باید بین ۱ تا ۴۰۰۰ نویسه باشد.')
    return redirect(item.get_absolute_url() + '#comments')


@login_required
@require_POST
def like(request, pk):
    if not Profile.objects.filter(user=request.user, role='teacher').exists():
        raise PermissionDenied
    thread = get_object_or_404(TeacherPost, pk=pk, thread=None, status='published')
    if request.POST.get('action') == 'like':
        thread.likes.add(request.user)
    elif request.POST.get('action') == 'unlike':
        thread.likes.remove(request.user)
    else:
        raise PermissionDenied
    if request.POST.get('feed'):
        page = request.POST.get('page', '1')
        return redirect(reverse('exchange') + '?page=' + (page if page.isdecimal() else '1') + '#post-' + str(pk))
    return redirect('discussion', pk=pk)


def notify(recipient):
    try:
        sent = send_mail('پیام خصوصی تازه در روشنا',
                         'در روشنا پیام تازه‌ای داری. برای خواندن آن وارد پنل معلم شو.\n'
                         + settings.SITE_ORIGIN.rstrip('/') + reverse('inbox'),
                         settings.DEFAULT_FROM_EMAIL, [recipient.email])
        return bool(sent)
    except (SMTPException, OSError, ValueError):
        logging.getLogger(__name__).warning('Message notification delivery failed')
        return False


@login_required
def inbox(request, pk=None):
    teachers = Profile.objects.filter(role='teacher', user__is_active=True,
        messaging_email=F('user__email')).exclude(messaging_email='').select_related('user')
    verified = teachers.filter(user=request.user).exists()
    if not verified and (pk is not None or request.method == 'POST' or
                         not Profile.objects.filter(user=request.user, role='teacher').exists()):
        raise PermissionDenied
    context = {'page_title': 'پیام‌های خصوصی', 'noindex': True, 'verified': verified}
    if not verified:
        return render(request, 'inbox.html', context)
    peers = teachers.exclude(user=request.user)
    if pk is None:
        if request.method == 'POST':
            raise PermissionDenied
        recent = DirectMessage.objects.filter(
            Q(sender=request.user, recipient_id=OuterRef('user_id')) |
            Q(sender_id=OuterRef('user_id'), recipient=request.user))
        entries = peers.annotate(
            unread=Count('user__sent_messages', filter=Q(user__sent_messages__recipient=request.user,
                                                         user__sent_messages__read=False)),
            latest=Subquery(recent.values('created')[:1]),
        ).order_by('-unread', F('latest').desc(nulls_last=True), 'nickname', 'pk')
    else:
        peer = get_object_or_404(peers, user_id=pk)
        form = MessageForm(request.POST if request.method == 'POST' else None)
        if form.is_valid():
            if limited(request, 'direct', 10):
                return HttpResponse('یک دقیقه بعد دوباره تلاش کنید.', status=429)
            DirectMessage.objects.create(sender=request.user, recipient=peer.user, **form.cleaned_data)
            if not notify(peer.user):
                messages.warning(request, 'پیام ثبت شد، ولی ارسال اعلان ایمیلی ناموفق بود.')
            return redirect('conversation', pk=pk)
        entries = DirectMessage.objects.filter(
            Q(sender=request.user, recipient=peer.user) | Q(sender=peer.user, recipient=request.user))
        context.update(peer=peer, form=form)
    page = Paginator(entries, 20).get_page(request.GET.get('page'))
    if pk is not None:
        request.user.received_messages.filter(pk__in=[m.pk for m in page], read=False).update(read=True)
    return render(request, 'inbox.html', {**context, 'page': page})
