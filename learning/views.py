import json
import time
import uuid
from datetime import timedelta
from functools import wraps
from django.conf import settings
from django.contrib import messages
from django.contrib.auth import login, logout
from django.contrib.auth.decorators import login_required
from django.core.cache import cache
from django.core.exceptions import PermissionDenied, ValidationError
from django.core.paginator import Paginator
from django.db import transaction
from django.db.models import Avg, Count, F, Q
from django.http import Http404, HttpResponse, JsonResponse
from django.shortcuts import get_object_or_404, redirect, render
from django.urls import reverse
from django.utils import timezone
from django.utils.html import strip_tags
from django.views.decorators.http import require_POST
from .forms import LoginForm, CommentForm, ExperienceForm, ProfileForm, PublishForm, RegisterForm
from .models import (ActivityDay, ActivityLock, ActivitySession, AuditLog, Category, Content, ContentVersion, Profile, QuizAttempt, Reaction, Report, TeacherPost, TYPES)
from .services import (embed_url, normalize, sandbox_url, save_image, save_package, start_activity, streak, streak_for_days, tick_activity)

def role_required(role):
    def decorator(view):
        @login_required
        @wraps(view)
        def wrapped(request,*args,**kwargs):
            if not request.user.is_staff and (not hasattr(request.user,'profile') or request.user.profile.role != role):
                raise PermissionDenied
            return view(request,*args,**kwargs)
        return wrapped
    return decorator

def limited(request, group, maximum=30):
    identity = str(request.user.pk) if request.user.is_authenticated else request.META.get('REMOTE_ADDR','')
    key = 'limit:' + group + ':' + identity
    count = cache.get(key,0)
    cache.set(key,count+1,60)
    return count >= maximum

def public_contents():
    return Content.objects.filter(status='published').select_related('author__profile','category').annotate(
        like_count=Count('reactions',filter=Q(reactions__liked=True)), average_rating=Avg('reactions__rating'))

def home(request):
    items = public_contents()
    return render(request,'home.html',{'items':items[:6], 'content_count':items.count(),
        'teacher_count':Profile.objects.filter(role='teacher',user__contents__status='published').distinct().count(),
        'types':TYPES,'page_title':'فراسو؛ فراتر از مرزهای دانش، به سوی افق‌های تازه','meta_description':'یادگیری رایگان با بازی، تمرین تعاملی و درس‌نامه آنلاین برای پایه اول تا دوازدهم.'})

def catalog(request, path=None):
    category = get_object_or_404(Category,path=path) if path else None
    items = public_contents()
    ancestors = []
    if category:
        items = items.filter(Q(category=category) | Q(category__path__startswith=category.path+'/'))
        current = category
        while current:
            ancestors.insert(0,current)
            current = current.parent
    query = request.GET.get('q','')[:120]
    if query:
        needle = normalize(query)
        # Portable initial search; replace with a normalized indexed column at scale.
        ids = [c.pk for c in items if needle in normalize(' '.join([c.title,c.description,strip_tags(c.body),c.category.path,c.category.title,c.author.profile.nickname]))]
        items = items.filter(pk__in=ids)
    kind = request.GET.get('kind','')
    if kind in dict(TYPES): items = items.filter(kind=kind)
    grade = request.GET.get('grade','')
    if grade.isdigit() and 1<=int(grade)<=12: items=items.filter(category__grade=int(grade))
    order = request.GET.get('sort','new')
    sorts = {'new':'-created_at','views':'-views','likes':'-like_count','rating':'-average_rating','popular':'-like_count'}
    items = items.order_by(sorts.get(order,'-created_at'),'-created_at')
    page = Paginator(items,12).get_page(request.GET.get('page'))
    branches = Category.objects.filter(parent=category) if category else Category.objects.filter(kind='grade')
    return render(request,'catalog.html',{'items':page,'page':page,'category':category,'branches':branches,
        'tree':Category.objects.select_related('parent').all(),'ancestors':ancestors,'query':query,'types':TYPES,
        'selected_kind':kind,'sort':order,'page_title':category.title if category else 'بانک یادگیری',
        'noindex':bool(request.GET) or not page.paginator.count})

def content(request, slug):
    item = get_object_or_404(Content.objects.select_related('author__profile','category'),slug=slug)
    preview = item.status != 'published'
    if preview and not (request.user.is_authenticated and (request.user.is_staff or item.author_id==request.user.pk)):
        raise Http404
    if not preview and not request.session.get('viewed:'+str(item.pk)):
        Content.objects.filter(pk=item.pk).update(views=F('views')+1)
        request.session['viewed:'+str(item.pk)] = True
    ancestors,current = [],item.category
    while current:
        ancestors.insert(0,current)
        current=current.parent
    reaction = Reaction.objects.filter(user=request.user,content=item).first() if request.user.is_authenticated else None
    runner = sandbox_url(item,preview) if item.package_id else ''
    player = embed_url(item.video_url) if item.kind=='videos' else ''
    stats=item.reactions.aggregate(likes=Count('pk',filter=Q(liked=True)),average=Avg('rating'),ratings=Count('rating'))
    stats['rating']=stats.pop('average')
    schema={'@context':'https://schema.org','@type':'LearningResource','name':item.title,'description':item.description,
            'inLanguage':'fa','isAccessibleForFree':True,'learningResourceType':item.get_kind_display()}
    comments = None
    if not preview and item.kind in ('games', 'exercises'):
        visible = item.comments.filter(status='published').select_related('author__profile')
        comments = Paginator(visible, 15).get_page(request.GET.get('page'))
    return render(request,'content.html',{'comments':comments, 'comment_form':CommentForm(), 'item':item,'ancestors':ancestors,'reaction':reaction,'runner':runner,'player':player,
        'stats':stats,'related':public_contents().filter(category__grade=item.category.grade).exclude(pk=item.pk)[:3],
        'preview':preview,'schema':schema,'page_title':item.title,'meta_description':item.description[:160],'noindex':preview})

def google_enabled():
    return bool(settings.GOOGLE_CLIENT_ID and settings.GOOGLE_CLIENT_SECRET)


def create_profile(user, data, **extra):
    prefix = 'یادگیرنده ' if data['role'] == 'student' else 'آموزگار '
    return Profile.objects.create(user=user, role=data['role'], grade=data['grade'],
                                  nickname=prefix + uuid.uuid4().hex[:6], **extra)


def register(request):
    if request.method=='POST' and limited(request,'register',8): return HttpResponse('کمی بعد دوباره تلاش کنید.',status=429)
    form=RegisterForm(request.POST or None)
    if request.method=='POST' and form.is_valid():
        with transaction.atomic():
            user=form.save()
            create_profile(user, form.cleaned_data)
        login(request,user)
        return redirect('dashboard')
    return render(request,'form.html',{'form':form,'page_title':'عضو فراسو شو','submit':'ساخت حساب رایگان','register':True,'google_enabled':google_enabled(),'noindex':True})

def signin(request):
    if request.method=='POST' and limited(request,'login',10): return HttpResponse('تعداد تلاش‌ها زیاد است؛ یک دقیقه بعد امتحان کنید.',status=429)
    form=LoginForm(request,data=request.POST or None)
    if request.method=='POST' and form.is_valid():
        user = form.get_user()
        login(request,user)
        return redirect('dashboard')
    return render(request,'form.html',{'form':form,'page_title':'دوباره سلام!','submit':'ورود به فراسو','login':True,'google_enabled':google_enabled(),'noindex':True})

@require_POST
def signout(request):
    logout(request)
    return redirect('home')

@login_required
def dashboard(request):
    profile=Profile.objects.filter(user=request.user).first()
    if request.user.is_staff:
        return render(request,'moderate.html',{'items':Content.objects.select_related('author__profile').filter(status__in=['pending','published']), 'page_title':'میز بررسی محتوا'})
    if profile and profile.role=='teacher':
        items=Content.objects.filter(author=request.user)
        return render(request,'teacher_dashboard.html',{'items':items,'page_title':'کارگاه معلم','published':items.filter(status='published').count()})
    current,longest=streak(request.user)
    days=list(ActivityDay.objects.filter(user=request.user).values_list('day',flat=True))
    today=timezone.localdate()
    calendar=[{'day':today-timedelta(days=i),'active':today-timedelta(days=i) in days} for i in reversed(range(35))]
    valid = ActivitySession.objects.filter(user=request.user, valid_at__isnull=False).values('content_id')
    published = Content.objects.filter(status='published')
    totals = published.values('category__grade').annotate(total=Count('pk'), seen=Count('pk',filter=Q(pk__in=valid)))
    by_grade = {row['category__grade']:row for row in totals}
    coverage = []
    for grade in range(1,13):
        row = by_grade.get(grade, {'seen':0,'total':0})
        coverage.append(dict(row, grade=grade, percent=round(100*row['seen']/row['total'],1) if row['total'] else 0))
    started = ActivitySession.objects.filter(user=request.user).values('content_id')
    counts = dict(published.filter(pk__in=started).values('kind').annotate(n=Count('pk')).values_list('kind','n'))
    badges=[]
    if days: badges.append(('🌱 اولین قدم','با ثبت نخستین فعالیت معتبر این جوانه را گرفتی.'))
    for count in [3,7,14,30,60,100]:
        if longest>=count: badges.append((f'🔥 استمرار {count} روزه',f'حداقل {count} روز پیاپی، هر روز یک فعالیت معتبر داشتی.'))
    return render(request,'dashboard.html',{'page_title':'مسیر یادگیری من','current':current,'longest':longest,'calendar':calendar,'today':today,'coverage':coverage,'counts':[(label,counts.get(key,0)) for key,label in TYPES],
        'today_active':today in days,'badges':badges,'history':ActivitySession.objects.filter(user=request.user).select_related('content').order_by('-started_at'),
        'favorites':public_contents().filter(reactions__user=request.user,reactions__favorite=True),'days_count':len(days)})

@login_required
def profile_edit(request):
    profile=get_object_or_404(Profile,user=request.user)
    form=ProfileForm(request.POST or None,instance=profile)
    if request.method=='POST' and form.is_valid():
        form.save()
        messages.success(request,'تنظیمات شما ذخیره شد.')
        return redirect('dashboard')
    return render(request,'form.html',{'form':form,'page_title':'پروفایل و حریم خصوصی','submit':'ذخیره تغییرات','noindex':True,'profile_edit':True})

@login_required
@require_POST
def delete_account(request):
    if not request.user.has_usable_password():
        if (not request.POST.get('confirm_delete') or not getattr(getattr(request.user, 'profile', None), 'google_sub', None)
                or time.time() - request.session.get('google_login_at', 0) > 300):
            messages.error(request, 'برای حذف حساب، خارج شو و دوباره با گوگل وارد شو.')
            return redirect('profile')
    elif not request.user.check_password(request.POST.get('password','')):
        messages.error(request,'برای حذف حساب رمز فعلی را درست وارد کنید.')
        return redirect('profile')
    if request.user.contents.exists() or request.user.is_staff:
        messages.error(request,'حذف حساب دارای محتوای منتشرشده یا دسترسی مدیریتی نیازمند بررسی مدیر است.')
        return redirect('profile')
    request.user.delete()
    logout(request)
    return redirect('home')

@role_required('teacher')
def publish(request, content_id=None):
    existing=get_object_or_404(Content,pk=content_id,author=request.user) if content_id else None
    # Keep an approved version live; staged replacement UI is a later phase.
    if existing and existing.status=='published':
        messages.info(request,'ویرایش نسخه منتشرشده در این مرحله فعال نیست؛ نسخه فعلی محفوظ می‌ماند.')
        return redirect('dashboard')
    initial={}
    if existing:
        initial={field:getattr(existing,field) for field in ['title','description','kind','video_url','body']}
        initial.update(topic=existing.category.parent_id,quiz_json=json.dumps(existing.quiz,ensure_ascii=False))
    form=PublishForm(request.POST or None,request.FILES or None,initial=initial,existing=existing)
    if request.method=='POST' and form.is_valid():
        if limited(request,'publish',10): return HttpResponse('کمی بعد تلاش کنید.',status=429)
        data=form.cleaned_data
        try:
            package_id,entry = (existing.package_id,existing.entrypoint) if existing else (None,'')
            if data.get('package') and data['kind'] in {'games','exercises','simulations','animations','quizzes'}:
                package_id,entry=save_package(data['package'])
            if data.get('video_url') or data['kind'] in {'lessons','videos'}: package_id,entry=None,''
            thumbnail=save_image(data['thumbnail']) if data.get('thumbnail') else existing.thumbnail
            with transaction.atomic():
                item=existing or Content(author=request.user,slug=uuid.uuid4().hex)
                if existing:
                    ContentVersion.objects.create(content=item,number=item.version,snapshot={'title':item.title,'body':item.body,'package_id':str(item.package_id),'entrypoint':item.entrypoint,'thumbnail':item.thumbnail,'quiz':item.quiz,'video_url':item.video_url})
                    item.version+=1
                for field in ['title','description','kind','body','video_url']:
                    setattr(item,field,data.get(field,''))
                item.category=data['topic'].children.get(kind='type',content_type=data['kind'])
                item.thumbnail,item.package_id,item.entrypoint=thumbnail,package_id,entry
                item.quiz=data.get('quiz',[]) if not package_id else []
                item.status='pending' if request.POST.get('action')=='submit' else 'draft'
                item.save()
            if item.status == 'pending':
                from django.core.mail import send_mail
                from django.contrib.auth.models import User
                recipients = User.objects.filter(is_staff=True, is_active=True).exclude(email='').values_list('email', flat=True).distinct()
                for recipient in recipients:
                    if not send_mail('فراسو | محتوای تازه برای بررسی', item.title + '\n' + settings.SITE_ORIGIN.rstrip('/') + '/dashboard/', None, [recipient], fail_silently=True):
                        messages.warning(request, 'محتوا در صف بررسی است. ارسال اعلان ایمیلی ناموفق بود.')
                        break
            messages.success(request,'محتوا برای بررسی ارسال شد.' if item.status=='pending' else 'پیش‌نویس ذخیره شد؛ می‌توانید آن را پیش‌نمایش کنید.')
            return redirect(item)
        except ValidationError as error:
            form.add_error(None,error)
    taxonomy=list(Category.objects.values('id','parent_id','title','kind','grade','path'))
    return render(request,'publish.html',{'form':form,'taxonomy':taxonomy,'existing':existing,'page_title':'یک کشف تازه بساز','noindex':True})

@login_required
@require_POST
def moderate(request,content_id):
    if not request.user.is_staff: raise PermissionDenied
    item=get_object_or_404(Content,pk=content_id)
    action=request.POST.get('action')
    if action not in {'published','rejected','disabled'}: raise Http404
    if item.status not in {'pending','published'}: raise PermissionDenied
    item.status=action
    item.moderation_note=request.POST.get('note','')[:2000]
    item.save(update_fields=['status','moderation_note','updated_at'])
    AuditLog.objects.create(actor=request.user,action=action,target=str(item.pk))
    messages.success(request,'وضعیت محتوا تغییر کرد.')
    return redirect('dashboard')

@login_required
@require_POST
def react(request,slug):
    if limited(request,'reaction',60): return HttpResponse(status=429)
    item=get_object_or_404(Content,slug=slug,status='published')
    obj,_=Reaction.objects.get_or_create(user=request.user,content=item)
    action=request.POST.get('action')
    if action=='like': obj.liked=not obj.liked
    elif action=='favorite': obj.favorite=not obj.favorite
    elif action=='rate':
        rating=request.POST.get('rating','')
        if rating not in ['1','2','3','4','5']: return HttpResponse(status=400)
        obj.rating=int(rating)
    else: return HttpResponse(status=400)
    obj.save()
    return redirect(item)

@login_required
@require_POST
def report(request,slug):
    if limited(request,'report',5): return HttpResponse(status=429)
    item=get_object_or_404(Content,slug=slug,status='published')
    message=request.POST.get('message','').strip()[:2000]
    if message:
        Report.objects.create(user=request.user,content=item,message=message)
        messages.success(request,'گزارش شما برای بررسی ثبت شد.')
    return redirect(item)

@role_required('student')
@require_POST
def activity_start(request,slug):
    if limited(request,'activity-start',15): return JsonResponse({'error':'کمی بعد تلاش کنید.'},status=429)
    item=get_object_or_404(Content,slug=slug,status='published')
    if item.video_url and item.kind != 'videos':
        return HttpResponse(status=400)
    session=start_activity(request.user,item)
    return JsonResponse({'id':str(session.pk)})

@role_required('student')
@require_POST
def activity_tick(request,session_id):
    if limited(request,'activity-tick',40): return JsonResponse({'error':'too many'},status=429)
    try:
        data=json.loads(request.body)
        if not isinstance(data,dict): raise ValueError()
        session=tick_activity(request.user,session_id,data.get('visible') is True,data.get('scrolled') is True)
    except (ValueError,ActivitySession.DoesNotExist,ActivityLock.DoesNotExist): return JsonResponse({'error':'نشست معتبر نیست.'},status=400)
    return JsonResponse({'valid':bool(session.valid_at),'seconds':int(session.active_seconds)})

@role_required('student')
@require_POST
def quiz_submit(request,slug):
    item=get_object_or_404(Content,slug=slug,status='published',kind='quizzes')
    if not item.quiz or limited(request,'quiz',10): return HttpResponse(status=400)
    answers=[request.POST.get('q'+str(i),'') for i in range(len(item.quiz))]
    if any(a not in [str(i) for i in range(len(q['options']))] for a,q in zip(answers,item.quiz)):
        messages.error(request,'به همه پرسش‌ها پاسخ دهید.')
        return redirect(item)
    score=round(100*sum(int(a)==q['correct'] for a,q in zip(answers,item.quiz))/len(item.quiz))
    with transaction.atomic():
        QuizAttempt.objects.create(user=request.user,content=item,answers=answers,score=score)
        now=timezone.now()
        ActivitySession.objects.create(user=request.user,content=item,started_at=now,last_heartbeat=now,valid_at=now)
        ActivityDay.objects.get_or_create(user=request.user,day=timezone.localdate(now))
    messages.success(request,f'نتیجه آزمون: {score} از ۱۰۰. فعالیت امروز ثبت شد.')
    return redirect(item)

def teachers(request,pk=None):
    profiles=Profile.objects.filter(role='teacher',user__is_active=True,user__contents__status='published').distinct()
    if pk:
        profile=get_object_or_404(profiles,user_id=pk)
        return render(request,'teachers.html',{'teacher':profile,'items':public_contents().filter(author_id=pk),'page_title':profile.nickname})
    query=request.GET.get('q','')[:80]
    if query: profiles=profiles.filter(nickname__icontains=query)
    return render(request,'teachers.html',{'teachers':profiles.annotate(published_count=Count('user__contents',filter=Q(user__contents__status='published'))),'query':query,'page_title':'باشگاه معلمان'})

def league(request):
    profiles = Profile.objects.filter(role='student', user__is_active=True)
    grade = request.GET.get('grade', '')
    selected_grade = int(grade) if grade in {str(i) for i in range(1, 13)} else None
    if selected_grade:
        profiles = profiles.filter(grade=selected_grade)
    days = ActivityDay.objects.filter(user_id__in=profiles.values('user_id'))
    all_days = {}
    for uid, day in days.values_list('user_id', 'day'):
        all_days.setdefault(uid, []).append(day)

    # Rank all active streaks before applying public visibility and display limits.
    today = timezone.localdate()
    standings = []
    for uid, dates in all_days.items():
        current, longest = streak_for_days(dates, today)
        if current:
            standings.append((current, uid, longest))
    standings.sort(key=lambda entry: (-entry[0], entry[1]))
    public = {p.user_id: p for p in profiles.filter(league_opt_in=True)}
    rows, personal = [], None
    previous = None
    for position, (current, uid, longest) in enumerate(standings, 1):
        if current != previous:
            rank = position
            previous = current
        result = {'rank': rank, 'current': current, 'longest': longest}
        if uid == request.user.pk:
            personal = result
        if uid in public and len(rows) < 100:
            profile = public[uid]
            rows.append({**result, 'nickname': profile.nickname, 'avatar': profile.avatar, 'grade': profile.grade})
    return render(request, 'league.html', {
        'rows': rows, 'personal': personal, 'selected_grade': selected_grade,
        'page_title': 'لیگ استمرار یادگیری',
    })

def support(request):
    return render(request,'support.html',{'page_title':'حامی آموزش رایگان باشیم'})

def privacy(request):
    return render(request,'privacy.html',{'page_title':'حریم خصوصی و قوانین انتشار'})

def robots(request):
    return HttpResponse('User-agent: *\nDisallow: /dashboard/\nDisallow: /admin/\nDisallow: /publish/\nDisallow: /login/\nDisallow: /register/\nDisallow: /profile/\nSitemap: '+settings.SITE_ORIGIN+'/sitemap.xml\n',content_type='text/plain')

def sitemap(request):
    from xml.sax.saxutils import escape
    paths=['/','/grades/','/teachers/']
    paths += [x.get_absolute_url() for x in Content.objects.filter(status='published')]
    paths += [x.get_absolute_url() for x in Category.objects.filter(contents__status='published').distinct()]
    body=''.join('<url><loc>'+escape(settings.SITE_ORIGIN+p)+'</loc></url>' for p in paths)
    return HttpResponse('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+body+'</urlset>',content_type='application/xml')


@role_required('teacher')
def exchange(request, pk=None):
    posts = TeacherPost.objects.filter(status='published').select_related('author__profile')
    threads = posts.filter(thread=None)
    threads = threads.annotate(
        like_count=Count('likes', distinct=True),
        liked=Count('likes', filter=Q(likes=request.user), distinct=True))
    thread = get_object_or_404(threads, pk=pk) if pk is not None else None
    can_write = getattr(getattr(request.user, 'profile', None), 'role', None) == 'teacher'
    form = None
    if request.method == 'POST' and not can_write:
        raise PermissionDenied
    if can_write:
        form_class = CommentForm if thread else ExperienceForm
        form = form_class(request.POST if request.method == 'POST' else None)
        if form.is_valid():
            if limited(request, 'teacher-post', 10):
                return HttpResponse('یک دقیقه بعد دوباره امتحان کنید.', status=429)
            TeacherPost.objects.create(author=request.user, thread=thread, **form.cleaned_data)
            messages.success(request, 'نوشته‌ات منتشر شد.')
            return redirect('discussion', pk=pk) if thread else redirect('exchange')
    if thread:
        entries = posts.filter(thread=thread)
    else:
        entries = threads.annotate(
            total=Count('comments', filter=Q(comments__status='published'), distinct=True)).order_by('-created', '-pk')
    return render(request, 'exchange.html', {
        'page_title': thread.title if thread else 'تبادل تجربه معلمان',
        'noindex': True, 'thread': thread, 'form': form,
        'page': Paginator(entries, 15).get_page(request.GET.get('page')),
    })


@login_required
def review_exchange(request):
    if not request.user.is_staff:
        raise PermissionDenied
    entries = TeacherPost.objects.select_related('author__profile', 'thread').filter(
        Q(thread=None) | Q(thread__status='published'), status='published')
    if request.method == 'POST':
        if request.POST.get('action') != 'disabled':
            raise PermissionDenied
        try:
            pk = int(request.POST.get('post', ''))
        except ValueError:
            raise Http404
        if not 0 < pk < 2**63 or not entries.filter(pk=pk).update(status='disabled'):
            raise Http404
        messages.success(request, 'نوشته غیرفعال شد.')
        return redirect(request.get_full_path())
    return render(request, 'review_exchange.html', {
        'page_title': 'مدیریت گفت‌وگوهای معلمان', 'noindex': True,
        'page': Paginator(entries, 15).get_page(request.GET.get('page')),
    })
