from django.contrib import admin
from django.urls import path
from django.conf import settings
from django.conf.urls.static import static
from learning import views, community

urlpatterns = [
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
