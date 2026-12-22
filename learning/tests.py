import io
import json
import tempfile
import zipfile
from datetime import date, datetime, timedelta, timezone as dt_timezone
from pathlib import Path
from PIL import Image
from django.contrib.auth.models import User
from django.core.exceptions import ValidationError
from django.core.files.uploadedfile import SimpleUploadedFile
from django.core.management import call_command
from django.test import Client, TestCase, override_settings
from django.utils import timezone
from .models import ActivityDay, ActivityRule, Category, Content, Profile, QuizAttempt, Reaction
from .services import clean_lesson, embed_url, normalize, save_image, save_package, start_activity, streak_for_days, tick_activity

def picture():
    buf=io.BytesIO();Image.new('RGB',(60,40),'green').save(buf,'PNG')
    return SimpleUploadedFile('image.png',buf.getvalue(),content_type='image/png')

def archive(files):
    buf=io.BytesIO()
    with zipfile.ZipFile(buf,'w',zipfile.ZIP_DEFLATED) as output:
        for name,data in files.items():
            info=zipfile.ZipInfo(name)
            info.filename=name  # Keep hostile backslashes verbatim, including on Windows.
            info.compress_type=zipfile.ZIP_DEFLATED
            output.writestr(info,data)
    return SimpleUploadedFile('game.zip',buf.getvalue())

class PlatformTests(TestCase):
    @classmethod
    def setUpTestData(cls):
        call_command('bootstrap',verbosity=0)
        cls.teacher=User.objects.create_user('teacher',password='StrongPass-746!')
        Profile.objects.create(user=cls.teacher,role='teacher',nickname='آموزگار')
        cls.other=User.objects.create_user('other',password='StrongPass-746!')
        Profile.objects.create(user=cls.other,role='teacher',nickname='همکار')
        cls.student=User.objects.create_user('student',password='StrongPass-746!')
        Profile.objects.create(user=cls.student,role='student',nickname='جوانه')
        cls.admin=User.objects.create_user('manager',password='StrongPass-746!',is_staff=True)
        cls.item=Content.objects.create(author=cls.teacher,category=Category.objects.get(path='2/math/symmetry/games'),
            title='بازی تقارن',slug='symmetry',description='کشف تقارن',kind='games',status='published',thumbnail='sample.webp')
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.override=override_settings(PACKAGE_ROOT=Path(self.temp.name)/'packages',MEDIA_ROOT=Path(self.temp.name)/'images')
        self.override.enable()
        self.addCleanup(self.override.disable);self.addCleanup(self.temp.cleanup)
        from django.core.cache import cache
        cache.clear()
    def test_student_username_login_and_legacy_reset(self):
        from django.core import mail
        data = dict(username='reader', first_name='Sara', last_name='Azad', role='student',
                    grade=4, password1='StrongPass-746!', password2='StrongPass-746!')
        self.assertEqual(self.client.post('/register/', data).status_code, 302)
        user = User.objects.get(username='reader')
        self.assertEqual(user.get_full_name(), 'Sara Azad')
        self.assertNotIn('Sara', user.profile.nickname)
        self.client.logout()
        self.assertEqual(user.email, '')
        self.assertEqual(self.client.post('/login/', {'username':'reader','password':data['password1']}).status_code,302)
        self.client.logout()
        user.email = 'reader@example.org'
        user.save(update_fields=['email'])
        self.assertEqual(self.client.post('/password-reset/', {'email':user.email}).status_code,302)
        self.assertEqual(len(mail.outbox),1)
        link = mail.outbox[0].body.splitlines()[1]
        self.assertNotIn(data['password1'], mail.outbox[0].body)
        reset = self.client.get(link)
        password = 'OtherStrong-980!'
        self.assertEqual(self.client.post(reset.url, {'new_password1':password,'new_password2':password}).status_code,302)
        user.refresh_from_db()
        self.assertTrue(user.check_password(password))
        self.assertFalse(self.client.get(link).context['validlink'])

    def test_link_moderation_notification(self):
        from django.core import mail
        self.admin.email = 'review@example.org'
        self.admin.save()
        self.client.force_login(self.teacher)
        data = dict(title='Link',description='Sample',topic=self.item.category.parent_id,kind='games',action='submit')
        for link in ['http://example.org','javascript:alert(1)','https://someone@example.org/']:
            self.assertEqual(self.client.post('/publish/',dict(data,thumbnail=picture(),video_url=link)).status_code,200)
        url = 'https://example.org/game'
        response = self.client.post('/publish/',dict(data,thumbnail=picture(),video_url=url))
        self.assertEqual(response.status_code,302)
        self.assertEqual(mail.outbox[0].to,[self.admin.email])
        self.assertContains(self.client.get(response.url),url)
        self.assertEqual(Client().get(response.url).status_code,404)
        resource = Content.objects.get(title='Link')
        resource.status = 'published'
        resource.save()
        self.client.force_login(self.student)
        self.assertEqual(self.client.post('/activity/start/'+resource.slug+'/').status_code,400)

    def test_coverage_is_personal_and_distinct(self):
        from .models import ActivitySession
        self.client.force_login(self.student)
        now = timezone.now()
        for user in [self.teacher,self.student,self.student]:
            ActivitySession.objects.create(user=user,content=self.item,started_at=now,last_heartbeat=now,valid_at=now)
        context = self.client.get('/dashboard/').context
        self.assertEqual(len(context['coverage']),12)
        self.assertEqual(context['coverage'][1]['percent'],100)
        self.assertEqual(context['counts'][0][1],1)
        self.client.force_login(self.other)
        self.assertNotIn('coverage',self.client.get('/dashboard/').context)

    def test_public_routes_render_and_private_noindex(self):
        for url in ['/','/library/','/grades/','/grade/2/','/grade/2/math/','/grade/2/math/symmetry/','/grade/2/math/symmetry/games/','/content/symmetry/','/teachers/','/student-league/','/support/','/privacy/','/robots.txt','/sitemap.xml','/login/','/register/']:
            with self.subTest(url=url):self.assertEqual(self.client.get(url).status_code,200)
        self.client.force_login(self.student)
        self.assertEqual(self.client.get('/dashboard/')['X-Robots-Tag'],'noindex, nofollow')
        self.assertEqual(self.client.get('/profile/').status_code,200)
        self.assertEqual(self.client.get('/publish/').status_code,403)
        self.assertIn("frame-ancestors 'none'",self.client.get('/')['Content-Security-Policy'])
    def test_html_publication_moderation_and_ownership(self):
        self.client.force_login(self.teacher)
        response=self.client.post('/publish/',{'title':'کاوش','description':'نمونه','topic':Category.objects.get(path='2/math/symmetry').pk,
            'kind':'games','thumbnail':picture(),'package':SimpleUploadedFile('game.html',b'<!doctype html><html><script>let x=1</script></html>'),'action':'submit'})
        self.assertEqual(response.status_code,302)
        item=Content.objects.get(title='کاوش')
        self.assertEqual(item.status,'pending');self.assertTrue(item.package_id)
        self.assertEqual(Client().get(item.get_absolute_url()).status_code,404)
        self.assertEqual(self.client.get(item.get_absolute_url()).status_code,200)
        self.client.force_login(self.other)
        self.assertEqual(self.client.get('/publish/'+str(item.pk)+'/').status_code,404)
        self.assertEqual(self.client.post('/moderate/'+str(item.pk)+'/',{'action':'published'}).status_code,403)
        self.client.force_login(self.admin)
        self.assertEqual(self.client.get('/dashboard/').status_code,200)
        self.client.post('/moderate/'+str(item.pk)+'/',{'action':'published'})
        self.assertEqual(Client().get(item.get_absolute_url()).status_code,200)
        self.assertContains(Client().get('/grade/2/math/symmetry/games/'),'کاوش')
        self.client.post('/moderate/'+str(item.pk)+'/',{'action':'disabled'})
        self.assertEqual(Client().get(item.get_absolute_url()).status_code,404)
    def test_lesson_sanitized_and_wrong_type_not_accepted(self):
        self.client.force_login(self.teacher)
        response=self.client.post('/publish/',{'title':'متن امن','description':'نمونه','topic':Category.objects.get(path='2/math/symmetry').pk,
            'kind':'lessons','thumbnail':picture(),'body':'<h2>آموزش</h2><script>alert(1)</script><img src="x" onerror="alert(1)">','action':'draft'})
        self.assertEqual(response.status_code,302)
        body=Content.objects.get(title='متن امن').body
        self.assertNotIn('<script',body);self.assertNotIn('onerror',body)
    def test_zip_preserves_assets_and_nested_entry(self):
        package,entry=save_package(archive({'game/index.html':'<!doctype html><script src="js/a.js"></script>','game/js/a.js':'console.log(1)','game/css/style.css':'body{color:red}'}))
        self.assertEqual(entry,'game/index.html')
        self.assertTrue((Path(self.temp.name)/'packages'/str(package)/'game/js/a.js').exists())
    def test_zip_rejects_unsafe_paths_and_files(self):
        for path in ['../x.html','/x.html','C:/x.html','a\\b.html','a.php','x.svg','.htaccess','a/CON.html','a%2fb.html']:
            with self.subTest(path=path),self.assertRaises(ValidationError):save_package(archive({'index.html':'ok',path:'bad'}))
    def test_zip_bomb_and_missing_or_ambiguous_entry(self):
        for files in [{'index.html':'a'*200000},{'a.js':'let x=1'},{'a.html':'a','b.html':'b'}]:
            with self.subTest(files=list(files)),self.assertRaises(ValidationError):save_package(archive(files))
        _,entry=save_package(archive({'a.html':'a','b.html':'b'}),'b.html');self.assertEqual(entry,'b.html')
    def test_zip_symlink_and_duplicate(self):
        for variant in ['link','duplicate']:
            buf=io.BytesIO()
            with zipfile.ZipFile(buf,'w') as output:
                output.writestr('index.html','ok')
                if variant=='link':
                    info=zipfile.ZipInfo('link.html');info.create_system=3;info.external_attr=0o120777<<16;output.writestr(info,'index.html')
                else:output.writestr('INDEX.HTML','duplicate')
            with self.assertRaises(ValidationError):save_package(SimpleUploadedFile('bad.zip',buf.getvalue()))
    def test_thumbnail_true_type_limit_and_webp(self):
        name=save_image(picture())
        self.assertEqual(Image.open(Path(self.temp.name)/'images'/name).format,'WEBP')
        with self.assertRaises(ValidationError):save_image(SimpleUploadedFile('fake.png',b'not image'))
        with self.assertRaises(ValidationError):save_image(SimpleUploadedFile('big.png',b'x'*(1024*1024+1)))
    def test_video_validation(self):
        self.assertIn('/abc123/',embed_url('https://www.aparat.com/v/abc123'))
        self.assertEqual(embed_url('https://drive.google.com/file/d/abcdef/view'),'https://drive.google.com/file/d/abcdef/preview')
        for url in ['http://aparat.com/v/abc','https://aparat.com.evil.test/v/abc','https://aparat.com@evil.test/v/abc','https://localhost/a.mp4','https://drive.google.com/evil']:
            with self.subTest(url=url),self.assertRaises((ValidationError,ValueError)):embed_url(url)
    def test_normalization(self):self.assertEqual(normalize(' كي\u200c۱۲  ٣ '),'کی 12 3')
    def test_streak_multiple_days_gap_and_longest(self):
        today=date(2026,12,13)
        self.assertEqual(streak_for_days([today,today,today-timedelta(days=1)],today),(2,2))
        self.assertEqual(streak_for_days([today-timedelta(days=x) for x in [2,3,4]],today),(0,3))
        self.assertEqual(streak_for_days([today-timedelta(days=x) for x in [0,3,4,5]],today),(1,3))
    def test_server_time_hidden_tabs_and_unique_day(self):
        now=timezone.now()
        session=start_activity(self.student,self.item,now)
        tick_activity(self.student,session.pk,False,False,now+timedelta(seconds=10))
        session.refresh_from_db();self.assertEqual(session.active_seconds,0)
        for i in range(2,8):tick_activity(self.student,session.pk,True,False,now+timedelta(seconds=10*i))
        session.refresh_from_db();self.assertIsNotNone(session.valid_at)
        tick_activity(self.student,session.pk,True,False,now+timedelta(seconds=80))
        self.assertEqual(ActivityDay.objects.filter(user=self.student).count(),1)
    def test_parallel_sessions_only_latest_accrues_and_long_gaps_excluded(self):
        now=timezone.now();first=start_activity(self.student,self.item,now);second=start_activity(self.student,self.item,now)
        tick_activity(self.student,first.pk,True,False,now+timedelta(seconds=10))
        first.refresh_from_db();self.assertEqual(first.active_seconds,0)
        tick_activity(self.student,second.pk,True,False,now+timedelta(seconds=100))
        second.refresh_from_db();self.assertEqual(second.active_seconds,0)
    def test_tehran_day_boundary(self):
        now=datetime(2026,12,12,20,29,50,tzinfo=dt_timezone.utc)
        ActivityRule.objects.filter(kind='games').update(minimum_seconds=10)
        session=start_activity(self.student,self.item,now)
        tick_activity(self.student,session.pk,True,False,now+timedelta(seconds=15))
        self.assertEqual(ActivityDay.objects.get(user=self.student).day,date(2026,12,13))
    def test_external_video_cannot_claim_streak(self):
        self.item.kind='videos';self.item.save();now=timezone.now();session=start_activity(self.student,self.item,now)
        for i in range(1,9):tick_activity(self.student,session.pk,True,True,now+timedelta(seconds=10*i))
        session.refresh_from_db();self.assertIsNone(session.valid_at)
    def test_lesson_requires_scroll_or_short_content_signal(self):
        self.item.kind='lessons';self.item.save();now=timezone.now();session=start_activity(self.student,self.item,now)
        for i in range(1,8):tick_activity(self.student,session.pk,True,False,now+timedelta(seconds=10*i))
        session.refresh_from_db();self.assertIsNone(session.valid_at)
        tick_activity(self.student,session.pk,True,True,now+timedelta(seconds=80));session.refresh_from_db();self.assertIsNotNone(session.valid_at)
    def test_reactions_unique_rating_and_favorites(self):
        self.client.force_login(self.student)
        self.client.post('/content/symmetry/react/',{'action':'like'})
        self.client.post('/content/symmetry/react/',{'action':'like'})
        self.client.post('/content/symmetry/react/',{'action':'favorite'})
        self.client.post('/content/symmetry/react/',{'action':'rate','rating':'5'})
        self.assertEqual(Reaction.objects.count(),1)
        obj=Reaction.objects.get();self.assertFalse(obj.liked);self.assertTrue(obj.favorite);self.assertEqual(obj.rating,5)
        self.assertEqual(self.client.post('/content/symmetry/react/',{'action':'rate','rating':'9'}).status_code,400)
    def test_quiz_scored_server_side(self):
        self.item.kind='quizzes';self.item.quiz=[{'prompt':'جمع','options':['۱','۲'],'correct':1}];self.item.save()
        self.client.force_login(self.student)
        self.client.post('/content/symmetry/quiz/',{'q0':'1','score':'0'})
        self.assertEqual(QuizAttempt.objects.get().score,100);self.assertEqual(ActivityDay.objects.count(),1)
        self.assertEqual(self.client.get('/student-league/').context['personal']['rank'], 1)

    def test_automatic_league_rank_and_public_visibility(self):
        self.client.force_login(self.student)
        url = '/student-league/'
        self.assertIsNone(self.client.get(url).context['personal'])
        today = timezone.localdate()
        other = User.objects.create_user('public-student')
        Profile.objects.create(user=other, role='student', grade=12, nickname='ماه', league_opt_in=True)
        for user in (self.student, other, self.teacher):
            ActivityDay.objects.create(user=user, day=today)
        for user in (self.student, self.teacher):
            ActivityDay.objects.create(user=user, day=today-timedelta(days=1))
        response = self.client.get(url)
        self.assertEqual(response.context['personal'], {'rank':1, 'current':2, 'longest':2})
        self.assertContains(response, 'رتبهٔ تو')
        self.assertEqual([row['rank'] for row in response.context['rows']], [2])
        filtered = self.client.get(url, {'grade':12})
        self.assertIsNone(filtered.context['personal'])
        self.assertEqual(filtered.context['rows'][0]['rank'], 1)
        guest = Client().get(url)
        self.assertIsNone(guest.context['personal'])
        self.assertNotContains(guest, self.student.profile.nickname)
        self.assertNotContains(guest, 'رتبهٔ تو')
        self.student.is_active = False
        self.student.save()
        self.assertEqual(Client().get(url).context['rows'][0]['rank'], 1)

    def test_league_opt_in_ties_and_no_real_username(self):
        other=User.objects.create_user('real-secret-name');p=Profile.objects.create(user=other,role='student',nickname='آفتاب',league_opt_in=True)
        self.student.profile.league_opt_in=True;self.student.profile.save()
        for user in [other,self.student]:ActivityDay.objects.create(user=user,day=timezone.localdate())
        response=self.client.get('/student-league/')
        self.assertEqual([r['rank'] for r in response.context['rows']],[1,1]);self.assertNotContains(response,'real-secret-name')
        p.league_opt_in=False;p.save();self.assertEqual(len(self.client.get('/student-league/').context['rows']),1)
    def test_csrf_enforced_and_login_rate_limit(self):
        client=Client(enforce_csrf_checks=True)
        self.assertEqual(client.post('/login/',{'username':'x'}).status_code,403)
        for _ in range(10):self.client.post('/login/',{'username':'invalid','password':'wrong'})
        self.assertEqual(self.client.post('/login/',{'username':'invalid','password':'wrong'}).status_code,429)
    def test_student_delete_cascades_activity(self):
        ActivityDay.objects.create(user=self.student,day=timezone.localdate())
        self.client.force_login(self.student)
        self.client.post('/profile/delete/',{'password':'StrongPass-746!'})
        self.assertFalse(User.objects.filter(pk=self.student.pk).exists());self.assertEqual(ActivityDay.objects.count(),0)
    def test_private_drafts_not_in_sitemap_or_catalog(self):
        self.item.status='pending';self.item.save()
        self.assertNotContains(self.client.get('/sitemap.xml'),'/content/symmetry/')
        self.assertNotContains(self.client.get('/library/'),'بازی تقارن')
    def test_search_persian_arabic_equivalence(self):
        self.item.title='بازی کیمیا ۱۲';self.item.save()
        self.assertContains(self.client.get('/library/',{'q':'كيميا 12'}),'بازی کیمیا ۱۲')
    def test_category_integrity(self):
        node=Category.objects.get(path='2/math/symmetry/games');node.parent=Category.objects.get(path='1')
        with self.assertRaises(ValidationError):node.full_clean()
    def test_optional_field_tree_reaches_type_leaf(self):
        grade=Category.objects.get(path='10')
        parent=grade
        for kind,slug,title in [('field','mathematics','رشتهٔ نمونه'),('book','geometry','کتاب نمونه'),('topic','shapes','مبحث نمونه'),('type','games','بازی نمونه')]:
            parent=Category.objects.create(parent=parent,curriculum=grade.curriculum,kind=kind,title=title,slug=slug,path=parent.path+'/'+slug,grade=10,content_type='games' if kind=='type' else '')
        response=self.client.get(parent.get_absolute_url())
        self.assertEqual(response.status_code,200)
        self.assertContains(response,'href="'+parent.get_absolute_url()+'"')
        self.assertContains(response,'رشتهٔ نمونه')
    def test_missing_or_foreign_activity_session_is_rejected(self):
        self.client.force_login(self.student)
        import uuid
        response=self.client.post('/activity/tick/'+str(uuid.uuid4())+'/',data=json.dumps({'visible':True}),content_type='application/json')
        self.assertEqual(response.status_code,400)
    def test_teacher_upload_only_accepts_html_and_rejects_renamed_archives(self):
        self.client.force_login(self.teacher)
        page = self.client.get('/publish/')
        self.assertContains(page, 'accept=".html,.htm"')
        self.assertContains(page, 'name="video_url"')
        self.assertNotContains(page, 'entrypoint')
        self.assertNotContains(page, 'ZIP')
        self.assertEqual(self.client.get('/dashboard/').status_code, 200)
        for name in ('game.zip', 'game.HTML', 'game.htm', 'game.txt'):
            with self.subTest(name=name):
                upload = archive({'index.html': '<html>ok</html>'})
                upload.name = name
                response = self.client.post('/publish/', {
                    'title': 'بسته چندفایلی', 'description': 'نمونه',
                    'topic': Category.objects.get(path='2/math/symmetry').pk,
                    'kind': 'games', 'thumbnail': picture(), 'package': upload,
                    'entrypoint': 'index.html', 'action': 'submit',
                })
                self.assertContains(response, 'فقط یک فایل HTML')
                self.assertFalse(Content.objects.filter(title='بسته چندفایلی').exists())
