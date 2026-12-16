"""Opt-in original educational examples, explicitly labelled in the public UI."""
import hashlib
import io
from pathlib import Path
from django.conf import settings
from django.db import transaction
from django.contrib.auth.models import User
from django.core.files.uploadedfile import SimpleUploadedFile
from django.core.management import call_command
from django.core.management.base import BaseCommand, CommandError
from PIL import Image, ImageDraw
from learning.models import Category, Content, Profile
from learning.services import save_image, save_package

GAME = (Path(__file__).resolve().parents[2] / 'examples' / 'symmetry.html').read_bytes()
ORIGINAL_GAME_HASH = '124e30ee312dca84932a23f120948f86790fbd162bd5a6d670b31d5b82dcb982'


@transaction.atomic
def refresh_symmetry():
    item = Content.objects.select_for_update().filter(
        slug='sample-symmetry', author__username='roshna-editorial', kind='games',
        status='published', entrypoint='index.html', package_id__isnull=False,
    ).first()
    if not item:
        raise CommandError('Published editorial symmetry sample not found.')
    old_file = settings.PACKAGE_ROOT / str(item.package_id) / 'index.html'
    if not old_file.is_file():
        raise CommandError('Missing original game package.')
    old = old_file.read_bytes()
    if old == GAME:
        return 'Symmetry game already current.'
    if hashlib.sha256(old).hexdigest() != ORIGINAL_GAME_HASH:
        raise CommandError('The published game differs from the original sample. No change made.')
    item.versions.get_or_create(number=item.version, defaults={'snapshot': {
        'title': item.title, 'body': item.body, 'package_id': str(item.package_id),
        'entrypoint': item.entrypoint, 'thumbnail': item.thumbnail,
        'quiz': item.quiz, 'video_url': item.video_url,
    }})
    item.package_id, item.entrypoint = save_package(SimpleUploadedFile('index.html', GAME))
    item.version += 1
    item.save(update_fields=['package_id', 'entrypoint', 'version', 'updated_at'])
    return 'Updated original symmetry game. Previous package retained.'


class Command(BaseCommand):
    help='Add original, explicitly labelled sample content. Does not create student accounts or fake metrics.'
    def add_arguments(self, parser):
        parser.add_argument('--refresh-symmetry', action='store_true',
                            help='Upgrade only the unchanged original symmetry sample.')

    def handle(self,*args,**kwargs):
        if kwargs.get('refresh_symmetry'):
            self.stdout.write(self.style.SUCCESS(refresh_symmetry()))
            return
        call_command('bootstrap')
        user,created=User.objects.get_or_create(username='roshna-editorial',defaults={'first_name':'روشنا'})
        if created:
            user.set_unusable_password()
            user.save()
        Profile.objects.get_or_create(user=user,defaults={'role':'teacher','nickname':'کارگاه نمونهٔ روشنـا','bio':'محتواهای تألیفی آزمایشی برای بررسی امکانات پلتفرم.','avatar':'🌱'})
        examples=[
            ('sample-symmetry','دو نیمه، یک شگفتی','games','symmetry','بازی تألیفی آزمایشی؛ خانه‌ها را قرینه کن و مفهوم تقارن را تجربه کن.'),
            ('sample-symmetry-lesson','تقارن را دور و برت پیدا کن','lessons','symmetry','درس‌نامهٔ تألیفی آزمایشی؛ با تا کردن کاغذ و نگاه به طبیعت، تقارن را کشف کن.'),
            ('sample-addition-quiz','یک جمع کوچک، یک کشف تازه','quizzes','addition','آزمون تألیفی آزمایشی برای تمرین جمع و تفریق ساده؛ نتیجه‌ات را همان لحظه ببین.')]
        for index,(slug,title,kind,topic,description) in enumerate(examples):
            if Content.objects.filter(slug=slug).exists(): continue
            image=Image.new('RGB',(1000,625),['#d8eade','#dfeaf3','#f0e0cd'][index]);draw=ImageDraw.Draw(image)
            if index==0:
                for box,color in [((230,100,500,330),'#2e7864'),((500,100,770,330),'#75b59c'),((300,310,500,510),'#98c8ac'),((500,310,700,510),'#b3d7bf')]: draw.ellipse(box,fill=color)
                for y in range(50,570,25):draw.line((500,y,500,y+12),fill='#b58a35',width=5)
            elif index==1:
                draw.rounded_rectangle((250,115,750,510),25,fill='#fffdf7');draw.line((500,145,500,480),fill='#bbcfcb',width=3)
                for y in range(190,460,45):draw.line((290,y,450,y),fill='#7caca6',width=8);draw.line((550,y,710,y),fill='#adc8c4',width=8)
            else:
                for x in [270,430,590]:draw.rounded_rectangle((x,180,x+130,380),25,fill='#fdf8ed');draw.ellipse((x+42,240,x+88,286),fill='#c39558')
                draw.line((325,430,675,430),fill='#ab8247',width=8)
            buffer=io.BytesIO();image.save(buffer,'PNG')
            thumb=save_image(SimpleUploadedFile('example.png',buffer.getvalue()))
            item=Content(author=user,category=Category.objects.get(path=f'2/math/{topic}/{kind}'),title=title,slug=slug,kind=kind,status='published',description=description,thumbnail=thumb)
            if kind=='games':item.package_id,item.entrypoint=save_package(SimpleUploadedFile('index.html',GAME))
            elif kind=='lessons':item.body='<h2>یک خط شگفت‌انگیز</h2><p>یک برگ کاغذ را از وسط تا کن. اگر دو نیمه دقیقاً روی هم قرار بگیرند، خط تا یک خط تقارن است.</p><h2>حالا تو امتحان کن</h2><p>یک قلب روی کاغذ بکش. از وسط آن خطی بکش و کاغذ را تا کن. آیا دو طرف با هم برابرند؟</p><blockquote>هر شکلی تقارن ندارد. با نگاه دقیق و امتحان کردن می‌توانی شکل‌های متقارن را پیدا کنی.</blockquote><h2>یک کشف در خانه</h2><p>به پنجره، برگ گل و نقش فرش نگاه کن. کدام‌یک خط تقارن دارد؟ یک شکل پیدا کن و با تا کردن یک نقاشی از آن بررسی کن.</p>'
            else:item.quiz=[{'prompt':'۳ + ۲ چند می‌شود؟','options':['۴','۵','۶','۷'],'correct':1},{'prompt':'از ۷ سیب، ۲ سیب برداریم. چند سیب باقی می‌ماند؟','options':['۳','۴','۵','۶'],'correct':2}]
            item.save()
        self.stdout.write(self.style.SUCCESS('3 original sample resources ready; all labelled as experimental.'))
