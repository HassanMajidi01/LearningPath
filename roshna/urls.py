from django.contrib import admin
from django.urls import path
from django.conf import settings
from django.conf.urls.static import static
from learning import views, community, google_auth

from django.contrib.auth import views as auth
from django.views.generic import TemplateView


class ResetRequest(auth.PasswordResetView):
    template_name = 'reset.html'
    email_template_name = 'reset_email.txt'
    subject_template_name = 'reset_subject.txt'
    extra_email_context = {'origin': settings.SITE_ORIGIN.rstrip('/')}
    extra_context = {'page_title':'بازیابی رمز', 'noindex':True}

    def post(self, request, *args, **kwargs):
        if views.limited(request, 'password-reset', 5):
            return views.HttpResponse(status=429)
        return super().post(request, *args, **kwargs)


def reset_page(view, title):
    return view.as_view(template_name='reset.html', extra_context={'page_title':title,'noindex':True})


urlpatterns = [
    path('login/google/', google_auth.start, name='google-start'),
    path('login/google/callback/', google_auth.callback, name='google-callback'),
    path('login/google/complete/', google_auth.complete, name='google-complete'),
    path('guide/', TemplateView.as_view(template_name='guide.html', extra_context={'page_title':'راهنمای فراسو'}), name='guide'),
    path('board/', TemplateView.as_view(template_name='board.html', extra_context={'page_title':'تخته مجازی'}), name='board'),
    path('password-reset/', ResetRequest.as_view(), name='password_reset'),
    path('password-reset/sent/', reset_page(auth.PasswordResetDoneView, 'اگر حساب فعالی با این ایمیل وجود داشته باشد، لینک بازیابی ارسال می‌شود.'), name='password_reset_done'),
    path('reset/<uidb64>/<token>/', reset_page(auth.PasswordResetConfirmView, 'انتخاب رمز تازه'), name='password_reset_confirm'),
    path('reset/done/', reset_page(auth.PasswordResetCompleteView, 'رمز تازه ذخیره شد'), name='password_reset_complete'),
    path('content/<slug:slug>/comments/', community.comment, name='resource-comment'),
    path('dashboard/exchange/<int:pk>/like/', community.like, name='like-experience'),
    path('dashboard/messages/', community.inbox, name='inbox'),
    path('dashboard/messages/<int:pk>/', community.inbox, name='conversation'),
    path('dashboard/exchange/', views.exchange, name='exchange'),
    path('dashboard/exchange/<int:pk>/', views.exchange, name='discussion'),
    path('dashboard/exchange/review/', views.review_exchange, name='review-exchange'),
    path('',views.home,name='home'),path('grades/',views.catalog,name='grades'),
    path('library/',views.catalog,name='catalog'),path('grade/<path:path>/',views.catalog,name='category'),
    path('content/<slug:slug>/',views.content,name='content'),
    path('content/<slug:slug>/react/',views.react,name='react'),path('content/<slug:slug>/report/',views.report,name='report'),
    path('content/<slug:slug>/quiz/',views.quiz_submit,name='quiz-submit'),
    path('register/',views.register,name='register'),path('login/',views.signin,name='login'),path('logout/',views.signout,name='logout'),
    path('dashboard/',views.dashboard,name='dashboard'),path('profile/',views.profile_edit,name='profile'),path('profile/delete/',views.delete_account,name='delete-account'),
    path('publish/',views.publish,name='publish'),path('publish/<uuid:content_id>/',views.publish,name='edit-content'),
    path('moderate/<uuid:content_id>/',views.moderate,name='moderate'),
    path('activity/start/<slug:slug>/',views.activity_start,name='activity-start'),path('activity/tick/<uuid:session_id>/',views.activity_tick,name='activity-tick'),
    path('teachers/',views.teachers,name='teachers'),path('teacher/<int:pk>/',views.teachers,name='teacher'),
    path('student-league/',views.league,name='league'),path('support/',views.support,name='support'),path('privacy/',views.privacy,name='privacy'),
    path('robots.txt',views.robots),path('sitemap.xml',views.sitemap),path('admin/',admin.site.urls),
] + (static(settings.MEDIA_URL,document_root=settings.MEDIA_ROOT) if settings.DEBUG else [])
