from django.core.management.base import BaseCommand
from learning.models import ActivityRule, Category, Curriculum, TYPES

class Command(BaseCommand):
    help='Create all 12 grades and a clearly unverified pilot taxonomy (no accounts or fake activity)'
    def handle(self,*args,**kwargs):
        curriculum,_=Curriculum.objects.get_or_create(title='برنامهٔ آزمایشی؛ نیازمند تطبیق رسمی',defaults={'verified':False,'source_url':'https://chap.sch.ir/'})
        names=['اول','دوم','سوم','چهارم','پنجم','ششم','هفتم','هشتم','نهم','دهم','یازدهم','دوازدهم']
        for number,title in enumerate(names,1):
            grade,_=Category.objects.get_or_create(path=str(number),defaults={'curriculum':curriculum,'kind':'grade','title':title,'slug':str(number),'grade':number})
            # Only pilot subjects; don't fabricate a complete official syllabus.
            if number in {1,2}:
                for slug,label,topics in [('math','ریاضی',[('symmetry','تقارن'),('addition','جمع و تفریق'),('numbers','اعداد')]),('persian','فارسی',[('reading','خواندن و واژه‌آموزی')]),('science','علوم تجربی',[('nature','کاوش در طبیعت')])]:
                    book,_=Category.objects.get_or_create(path=f'{number}/{slug}',defaults={'parent':grade,'curriculum':curriculum,'kind':'book','title':label,'slug':slug,'grade':number})
                    for topic_slug,topic_title in topics:
                        topic,_=Category.objects.get_or_create(path=f'{book.path}/{topic_slug}',defaults={'parent':book,'curriculum':curriculum,'kind':'topic','title':topic_title,'slug':topic_slug,'grade':number})
                        for kind,kind_title in TYPES:
                            Category.objects.get_or_create(path=f'{topic.path}/{kind}',defaults={'parent':topic,'curriculum':curriculum,'kind':'type','title':kind_title,'slug':kind,'grade':number,'content_type':kind})
        for kind,_ in TYPES: ActivityRule.objects.get_or_create(kind=kind,defaults={'minimum_seconds':60})
        self.stdout.write(self.style.SUCCESS('12 grades and pilot taxonomy ready. No accounts, rankings or statistics fabricated.'))
