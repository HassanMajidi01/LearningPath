"""Opt-in original educational examples, explicitly labelled in the public UI."""
import io
from django.contrib.auth.models import User
from django.core.files.uploadedfile import SimpleUploadedFile
from django.core.management import call_command
from django.core.management.base import BaseCommand
from PIL import Image, ImageDraw
from learning.models import Category, Content, Profile
from learning.services import save_image, save_package

GAME='''<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>کارگاه تقارن</title><style>*{box-sizing:border-box}body{font-family:Tahoma,sans-serif;margin:0;background:#eff7ef;color:#174b3d;text-align:center;padding:25px}h1{font-size:26px}p{font-size:14px;line-height:2}.board{display:grid;grid-template-columns:repeat(8,1fr);max-width:420px;margin:25px auto;gap:6px;direction:ltr}.cell{aspect-ratio:1;border:1px solid #c4dace;border-radius:8px;background:white;cursor:pointer;min-width:0}.cell:nth-child(8n+4){border-right:3px dashed #bf8735}.on{background:#398b70}.fixed{background:#a9ceb3;cursor:default}button.check{background:#176b61;color:white;border:0;border-radius:10px;padding:13px 25px;font:inherit;cursor:pointer}#feedback{min-height:30px}</style><h1>دو نیمه، یک شگفتی ✦</h1><p>خانه‌های سمت راست را روشن کن تا تصویر، قرینهٔ سمت چپ شود.</p><div class="board" id="board"></div><button class="check" id="check">بررسی تقارن</button><p id="feedback" role="status"></p><script>const b=document.getElementById('board');const pattern=new Set([1,2,9,10,16,17,18,19,24,25,26,27,33,34,41,42]);for(let i=0;i<48;i++){let c=document.createElement('button');c.className='cell';c.type='button';c.setAttribute('aria-label','خانه '+(i+1));if(i%8<4){c.disabled=true;if(pattern.has(i))c.classList.add('fixed');}else{c.onclick=()=>c.classList.toggle('on');}b.append(c);}document.getElementById('check').onclick=()=>{let correct=true;for(let i=0;i<48;i++){if(i%8>=4){let mirror=Math.floor(i/8)*8+7-i%8;if(b.children[i].classList.contains('on')!==pattern.has(mirror))correct=false;}}document.getElementById('feedback').textContent=correct?'آفرین! دو نیمه حالا قرینه‌اند. 🌱':'یک بار دیگر دو طرف خط تقارن را نگاه کن.';};</script></html>'''

class Command(BaseCommand):
    help='Add original, explicitly labelled sample content. Does not create student accounts or fake metrics.'
    def handle(self,*args,**kwargs):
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
            if kind=='games':item.package_id,item.entrypoint=save_package(SimpleUploadedFile('index.html',GAME.encode()))
            elif kind=='lessons':item.body='<h2>یک خط شگفت‌انگیز</h2><p>یک برگ کاغذ را از وسط تا کن. اگر دو نیمه دقیقاً روی هم قرار بگیرند، خط تا یک خط تقارن است.</p><h2>حالا تو امتحان کن</h2><p>یک قلب روی کاغذ بکش. از وسط آن خطی بکش و کاغذ را تا کن. آیا دو طرف با هم برابرند؟</p><blockquote>هر شکلی تقارن ندارد. با نگاه دقیق و امتحان کردن می‌توانی شکل‌های متقارن را پیدا کنی.</blockquote><h2>یک کشف در خانه</h2><p>به پنجره، برگ گل و نقش فرش نگاه کن. کدام‌یک خط تقارن دارد؟ یک شکل پیدا کن و با تا کردن یک نقاشی از آن بررسی کن.</p>'
            else:item.quiz=[{'prompt':'۳ + ۲ چند می‌شود؟','options':['۴','۵','۶','۷'],'correct':1},{'prompt':'از ۷ سیب، ۲ سیب برداریم. چند سیب باقی می‌ماند؟','options':['۳','۴','۵','۶'],'correct':2}]
            item.save()
        self.stdout.write(self.style.SUCCESS('3 original sample resources ready; all labelled as experimental.'))
