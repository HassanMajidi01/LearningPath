import json
from django import forms
from django.contrib.auth.forms import AuthenticationForm, UserCreationForm
from django.contrib.auth.models import User
from django.core.exceptions import ValidationError
from .models import Category, Content, Profile, TYPES
from .services import clean_lesson, embed_url

class TeacherLoginForm(AuthenticationForm):
    email = forms.EmailField(label='ایمیل معلم (فقط اگر قبلاً ثبت نکرده‌اید)', required=False, max_length=254)

    def clean(self):
        data = super().clean()
        user = self.get_user()
        if user and getattr(getattr(user, 'profile', None), 'role', None) == 'teacher':
            if not user.email and not data.get('email'):
                self.add_error('email', 'برای اولین ورود معلم، ایمیل خود را وارد کنید.')
        return data


class RegisterForm(UserCreationForm):
    email = forms.EmailField(label='ایمیل (فقط برای معلمان الزامی است)', required=False, max_length=254)

    def clean_email(self):
        if self.cleaned_data.get('role') != 'teacher':
            return ''
        if not self.cleaned_data.get('email'):
            raise ValidationError('ایمیل معلم را وارد کنید.')
        return self.cleaned_data['email']

    role = forms.ChoiceField(label='نقش شما', choices=[('student','دانش‌آموز'),('teacher','معلم')])
    nickname = forms.CharField(label='نام نمایشی / نام مستعار', max_length=40)
    grade = forms.TypedChoiceField(label='پایه تحصیلی', choices=[(i, str(i)) for i in range(1,13)], coerce=int)
    class Meta:
        model = User
        fields = ['username','nickname','role','email','grade','password1','password2']

class ProfileForm(forms.ModelForm):
    grade = forms.TypedChoiceField(label='پایه تحصیلی', choices=[(i,str(i)) for i in range(1,13)],coerce=int)
    avatar = forms.ChoiceField(label='آواتار', choices=[(x,x) for x in ['🌱','🌻','🦊','🐢','🌟','🦋']])
    class Meta:
        model = Profile
        fields = ['nickname','grade','avatar','league_opt_in','bio']
        labels = {'nickname':'نام نمایشی','league_opt_in':'می‌خواهم با نام مستعار در لیگ عمومی شرکت کنم','bio':'معرفی کوتاه (برای معلمان عمومی است)'}

class PublishForm(forms.Form):
    title = forms.CharField(label='عنوان محتوا',max_length=160)
    description = forms.CharField(label='معرفی کوتاه',max_length=3000,widget=forms.Textarea(attrs={'rows':3}))
    topic = forms.ModelChoiceField(label='مبحث', queryset=Category.objects.filter(kind='topic'))
    kind = forms.ChoiceField(label='نوع محتوا',choices=TYPES)
    thumbnail = forms.FileField(label='تصویر شاخص • حداکثر ۱ مگابایت',required=False,widget=forms.FileInput(attrs={'accept':'image/png,image/jpeg,image/webp,image/gif'}))
    package = forms.FileField(label='فایل HTML یا ZIP • حداکثر ۲۰ مگابایت',required=False,widget=forms.FileInput(attrs={'accept':'.html,.htm,.zip'}))
    entrypoint = forms.CharField(label='فایل شروع (فقط بسته‌های چندورودی)',required=False,max_length=240)
    video_url = forms.URLField(label='لینک آپارات یا Google Drive',required=False)
    body = forms.CharField(label='متن درس‌نامه',required=False,widget=forms.Textarea(attrs={'rows':14,'class':'lesson-source'}))
    quiz_json = forms.CharField(label='پرسش‌های آزمون',required=False,widget=forms.Textarea(attrs={'rows':6}))
    def __init__(self,*args, existing=None,**kwargs):
        self.existing = existing
        super().__init__(*args,**kwargs)
    def clean(self):
        data = super().clean()
        kind,topic = data.get('kind'),data.get('topic')
        if topic and kind and not topic.children.filter(kind='type',content_type=kind).exists():
            self.add_error('topic','این نوع محتوا برای مبحث انتخابی تعریف نشده است.')
        if not self.existing and not data.get('thumbnail'):
            self.add_error('thumbnail','تصویر شاخص الزامی است.')
        if kind in {'games','exercises','simulations','animations'} or (kind=='quizzes' and data.get('package')):
            if not data.get('package') and not (self.existing and self.existing.package_id):
                self.add_error('package','فایل آموزشی را انتخاب کنید.')
        elif kind == 'videos':
            try: embed_url(data.get('video_url',''))
            except (ValidationError,ValueError): self.add_error('video_url','لینک معتبر آپارات یا Google Drive وارد کنید.')
        elif kind == 'lessons':
            data['body'] = clean_lesson(data.get('body',''))
            if not data['body'].strip(): self.add_error('body','متن درس‌نامه را بنویسید.')
        elif kind == 'quizzes':
            try:
                questions = json.loads(data.get('quiz_json',''))
                if not isinstance(questions,list) or not 1 <= len(questions) <= 50: raise ValueError()
                for q in questions:
                    if not isinstance(q,dict) or not isinstance(q.get('prompt'),str) or not 1 <= len(q['prompt']) <= 1000: raise ValueError()
                    options = q.get('options')
                    if not isinstance(options,list) or not 2 <= len(options) <= 6 or any(not isinstance(x,str) or not 1 <= len(x) <= 300 for x in options): raise ValueError()
                    if type(q.get('correct')) is not int or not 0 <= q['correct'] < len(options): raise ValueError()
                data['quiz'] = questions
            except (ValueError,TypeError,KeyError): self.add_error('quiz_json','حداقل یک پرسش با ۲ تا ۶ گزینه و پاسخ صحیح بسازید.')
        return data


class CommentForm(forms.Form):
    body = forms.CharField(label='نظر شما', max_length=4000, widget=forms.Textarea(attrs={'rows': 5}))


class ExperienceForm(CommentForm):
    title = forms.CharField(label='عنوان تجربه', max_length=140)
    body = forms.CharField(label='شرح تجربه', max_length=4000, widget=forms.Textarea(attrs={
        'rows': 7, 'placeholder': 'در کلاس با چه مسئله‌ای روبه‌رو شدی؟ چه روشی را امتحان کردی و چه نتیجه‌ای گرفتی؟',
    }))
    field_order = ['title', 'body']


class MessageForm(forms.Form):
    body = forms.CharField(label='پیام خصوصی', max_length=4000, widget=forms.Textarea(attrs={'rows': 4}))
