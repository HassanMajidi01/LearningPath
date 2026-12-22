import uuid
from django.conf import settings
from django.db import models
from django.urls import reverse

TYPES = [('games', 'بازی آموزشی'), ('exercises', 'تمرین تعاملی'), ('simulations', 'شبیه‌ساز'),
         ('animations', 'انیمیشن'), ('videos', 'ویدیوی آموزشی'), ('quizzes', 'آزمون آنلاین'), ('lessons', 'درس‌نامه')]

class Profile(models.Model):
    google_sub = models.CharField(max_length=255, unique=True, null=True, editable=False)
    messaging_email = models.EmailField('ایمیل تأییدشده برای پیام خصوصی', blank=True,
        help_text='فقط پس از احراز معلم بودن، بزرگسالی و مالکیت ایمیل، نشانی حساب را اینجا وارد کنید. برای لغو دسترسی خالی کنید.')
    user = models.OneToOneField(settings.AUTH_USER_MODEL, on_delete=models.CASCADE, related_name='profile')
    role = models.CharField(max_length=10, choices=[('student', 'دانش‌آموز'), ('teacher', 'معلم')])
    nickname = models.CharField(max_length=40)
    grade = models.PositiveSmallIntegerField(default=2)
    league_opt_in = models.BooleanField(default=False)
    bio = models.TextField(blank=True, max_length=1000)
    avatar = models.CharField(max_length=10, default='🌱')
    def __str__(self): return self.nickname

class Curriculum(models.Model):
    title = models.CharField(max_length=100)
    verified = models.BooleanField(default=False)
    source_url = models.URLField(blank=True)
    def __str__(self): return self.title

class Category(models.Model):
    parent = models.ForeignKey('self', null=True, blank=True, on_delete=models.PROTECT, related_name='children')
    curriculum = models.ForeignKey(Curriculum, on_delete=models.PROTECT)
    kind = models.CharField(max_length=12, choices=[('grade','پایه'),('field','رشته'),('book','کتاب'),('topic','مبحث'),('type','نوع محتوا')])
    title = models.CharField(max_length=100)
    slug = models.SlugField()
    path = models.CharField(max_length=300, unique=True)
    grade = models.PositiveSmallIntegerField()
    content_type = models.CharField(max_length=15, choices=TYPES, blank=True)
    order = models.PositiveSmallIntegerField(default=0)
    class Meta:
        ordering = ['grade', 'order', 'pk']
        constraints = [models.UniqueConstraint(fields=['parent','content_type'],condition=models.Q(kind='type'),name='one_type_per_topic')]
    def __str__(self): return self.path + ' • ' + self.title
    def get_absolute_url(self): return '/grade/' + self.path + '/'
    def clean(self):
        from django.core.exceptions import ValidationError
        expected = {'grade': {None}, 'field': {'grade'}, 'book': {'grade', 'field'}, 'topic': {'book'}, 'type': {'topic'}}
        parent_kind = self.parent.kind if self.parent else None
        if parent_kind not in expected.get(self.kind, set()):
            raise ValidationError('ترتیب پایه، رشته، کتاب، مبحث و نوع محتوا را رعایت کنید.')
        if self.parent and (self.grade != self.parent.grade or self.curriculum_id != self.parent.curriculum_id):
            raise ValidationError('پایه و نسخه برنامه درسی باید با والد یکسان باشند.')
        if self.kind == 'type' and self.content_type not in dict(TYPES):
            raise ValidationError('نوع محتوا را مشخص کنید.')
        if not 1 <= self.grade <= 12:
            raise ValidationError('پایه باید بین اول تا دوازدهم باشد.')
        expected_path=self.parent.path+'/'+self.slug if self.parent else str(self.grade)
        if self.path != expected_path:
            raise ValidationError('مسیر باید از مسیر والد و شناسهٔ کوتاه ساخته شود: '+expected_path)

class Content(models.Model):
    id = models.UUIDField(primary_key=True, default=uuid.uuid4, editable=False)
    author = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.PROTECT, related_name='contents')
    category = models.ForeignKey(Category, on_delete=models.PROTECT, related_name='contents')
    title = models.CharField(max_length=160)
    slug = models.SlugField(max_length=180, unique=True)
    description = models.TextField(max_length=3000)
    kind = models.CharField(max_length=15, choices=TYPES)
    status = models.CharField(max_length=12, default='pending', choices=[('draft','پیش‌نویس'),('pending','در انتظار بررسی'),('published','منتشرشده'),('rejected','ردشده'),('disabled','غیرفعال'),('archived','بایگانی')])
    thumbnail = models.CharField(max_length=200)
    body = models.TextField(blank=True)
    video_url = models.URLField(blank=True)
    package_id = models.UUIDField(null=True, blank=True)
    entrypoint = models.CharField(max_length=300, blank=True)
    quiz = models.JSONField(default=list, blank=True)
    version = models.PositiveIntegerField(default=1)
    moderation_note = models.TextField(blank=True)
    views = models.PositiveIntegerField(default=0)
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)
    class Meta:
        ordering = ['-created_at']
        indexes = [models.Index(fields=['status','kind','created_at'])]
    def __str__(self): return self.title
    def get_absolute_url(self): return reverse('content', args=[self.slug])

class ContentVersion(models.Model):
    content = models.ForeignKey(Content, on_delete=models.CASCADE, related_name='versions')
    number = models.PositiveIntegerField()
    snapshot = models.JSONField()
    created_at = models.DateTimeField(auto_now_add=True)
    class Meta: constraints = [models.UniqueConstraint(fields=['content','number'], name='unique_content_version')]

class Reaction(models.Model):
    user = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    content = models.ForeignKey(Content, on_delete=models.CASCADE, related_name='reactions')
    liked = models.BooleanField(default=False)
    favorite = models.BooleanField(default=False)
    rating = models.PositiveSmallIntegerField(null=True, blank=True)
    class Meta:
        constraints = [models.UniqueConstraint(fields=['user','content'], name='unique_reaction'),
                       models.CheckConstraint(condition=models.Q(rating__isnull=True) | models.Q(rating__gte=1, rating__lte=5), name='rating_one_to_five')]

class ActivitySession(models.Model):
    id = models.UUIDField(primary_key=True, default=uuid.uuid4, editable=False)
    user = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    content = models.ForeignKey(Content, on_delete=models.PROTECT)
    started_at = models.DateTimeField()
    last_heartbeat = models.DateTimeField()
    active_seconds = models.FloatField(default=0)
    scrolled = models.BooleanField(default=False)
    valid_at = models.DateTimeField(null=True, blank=True)

class ActivityDay(models.Model):
    user = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    day = models.DateField()
    class Meta:
        constraints = [models.UniqueConstraint(fields=['user','day'], name='one_activity_day')]
        ordering = ['day']

class ActivityLock(models.Model):
    user = models.OneToOneField(settings.AUTH_USER_MODEL, primary_key=True, on_delete=models.CASCADE)
    session = models.ForeignKey(ActivitySession, null=True, on_delete=models.SET_NULL)
    last_tick = models.DateTimeField()

class ActivityRule(models.Model):
    kind = models.CharField(max_length=15, choices=TYPES, unique=True)
    minimum_seconds = models.PositiveIntegerField(default=60)
    def __str__(self): return dict(TYPES)[self.kind]

class QuizAttempt(models.Model):
    user = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    content = models.ForeignKey(Content, on_delete=models.PROTECT)
    answers = models.JSONField()
    score = models.PositiveSmallIntegerField()
    created_at = models.DateTimeField(auto_now_add=True)

class Report(models.Model):
    user = models.ForeignKey(settings.AUTH_USER_MODEL, null=True, on_delete=models.SET_NULL)
    content = models.ForeignKey(Content, on_delete=models.CASCADE)
    message = models.TextField(max_length=2000)
    resolved = models.BooleanField(default=False)
    created_at = models.DateTimeField(auto_now_add=True)

class AuditLog(models.Model):
    actor = models.ForeignKey(settings.AUTH_USER_MODEL, null=True, on_delete=models.SET_NULL)
    action = models.CharField(max_length=100)
    target = models.CharField(max_length=200)
    created_at = models.DateTimeField(auto_now_add=True)


class TeacherPost(models.Model):
    likes = models.ManyToManyField(settings.AUTH_USER_MODEL, blank=True, related_name='liked_experiences')
    author = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    thread = models.ForeignKey('self', null=True, blank=True, related_name='comments', on_delete=models.CASCADE)
    title = models.CharField(max_length=140, blank=True)
    body = models.TextField(max_length=4000)
    created = models.DateTimeField(auto_now_add=True)
    status = models.CharField(max_length=10, default='published', db_index=True, choices=[
        ('published', 'منتشرشده'), ('disabled', 'غیرفعال'),
    ])

    class Meta:
        ordering = ['-created', '-pk']
        constraints = [
            models.CheckConstraint(
                condition=(models.Q(thread__isnull=True) & ~models.Q(title='')) |
                          models.Q(thread__isnull=False, title=''),
                name='teacher_title_only_on_thread',
            )
        ]


class DirectMessage(models.Model):
    sender = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE, related_name='sent_messages')
    recipient = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE, related_name='received_messages')
    body = models.TextField(max_length=4000)
    created = models.DateTimeField(auto_now_add=True)
    read = models.BooleanField(default=False)

    class Meta:
        ordering = ['-created', '-pk']
        constraints = [models.CheckConstraint(condition=~models.Q(sender=models.F('recipient')), name='distinct_message_users')]


class ResourceComment(models.Model):
    content = models.ForeignKey(Content, on_delete=models.CASCADE, related_name='comments')
    author = models.ForeignKey(settings.AUTH_USER_MODEL, on_delete=models.CASCADE)
    body = models.TextField(max_length=4000)
    created = models.DateTimeField(auto_now_add=True)
    status = models.CharField('وضعیت', max_length=10, default='pending', choices=[
        ('pending', 'در انتظار بررسی'), ('published', 'منتشرشده'), ('disabled', 'غیرفعال'),
    ])

    class Meta:
        ordering = ['-created', '-pk']
        verbose_name = 'نظر بازی و تمرین'
        verbose_name_plural = 'نظرات بازی و تمرین'
