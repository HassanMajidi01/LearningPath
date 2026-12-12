"""Domain services. Uploaded code is never evaluated by the application server."""
import io
import re
import shutil
import stat
import uuid
import zipfile
from datetime import timedelta
from pathlib import Path, PurePosixPath
from urllib.parse import urlparse

import bleach
from PIL import Image, ImageOps, UnidentifiedImageError
from django.conf import settings
from django.core.exceptions import ValidationError
from django.core import signing
from django.db import transaction
from django.utils import timezone
from .models import ActivityDay, ActivityLock, ActivityRule, ActivitySession, Content, TYPES

MAX_PACKAGE = 20 * 1024 * 1024
MAX_EXPANDED = 60 * 1024 * 1024
ALLOWED_ASSETS = {'.html','.htm','.css','.js','.json','.png','.jpg','.jpeg','.webp','.gif','.ico','.woff','.woff2','.ttf','.otf','.mp3','.wav','.ogg','.m4a'}

def normalize(text):
    text = str(text).translate(str.maketrans('يك٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', 'یک01234567890123456789'))
    return ' '.join(text.replace('\u200c', ' ').split()).casefold()

def clean_lesson(value):
    return bleach.clean(value, tags=['h2','h3','h4','p','strong','em','ul','ol','li','blockquote','a','table','thead','tbody','tr','th','td','br','hr','figure','figcaption','img','sup','sub'],
                        attributes={'a':['href','title'], 'img':['src','alt','width','height']}, protocols=['https'], strip=True)

def save_image(upload):
    if upload.size > 1024 * 1024:
        raise ValidationError('حجم تصویر باید حداکثر یک مگابایت باشد.')
    try:
        raw = upload.read()
        with Image.open(io.BytesIO(raw)) as test:
            if test.format not in {'PNG','JPEG','WEBP','GIF'} or test.width * test.height > 16_000_000:
                raise ValidationError('تصویر PNG، JPEG، WebP یا GIF با ابعاد مناسب انتخاب کنید.')
            test.verify()
        with Image.open(io.BytesIO(raw)) as source:
            picture = ImageOps.exif_transpose(source).convert('RGB')
            picture.thumbnail((1200, 800))
            name = uuid.uuid4().hex
            settings.MEDIA_ROOT.mkdir(parents=True, exist_ok=True)
            picture.save(settings.MEDIA_ROOT / (name + '.webp'), 'WEBP', quality=85)
            picture.thumbnail((600, 400))
            picture.save(settings.MEDIA_ROOT / (name + '-card.webp'), 'WEBP', quality=80)
        return name + '.webp'
    except (UnidentifiedImageError, OSError, Image.DecompressionBombError, Image.DecompressionBombWarning) as exc:
        raise ValidationError('فایل تصویر معتبر نیست.') from exc

def safe_asset_path(name):
    if '\\' in name or '\x00' in name or ':' in name or '%' in name:
        raise ValidationError('مسیر غیرمجاز در بسته پیدا شد.')
    path = PurePosixPath(name)
    if path.is_absolute() or any(part in {'..','.'} or part.startswith('.') or part.endswith((' ','.')) for part in path.parts):
        raise ValidationError('مسیر غیرمجاز در بسته پیدا شد.')
    if len(name) > 240 or not path.parts or path.suffix.lower() not in ALLOWED_ASSETS:
        raise ValidationError('بسته شامل نوع فایل غیرمجاز است: ' + name[:80])
    if any(part.split('.')[0].upper() in {'CON','PRN','AUX','NUL', *('COM'+str(i) for i in range(10)), *('LPT'+str(i) for i in range(10))} for part in path.parts):
        raise ValidationError('نام فایل غیرمجاز است.')
    return path

def save_package(upload, requested_entry=''):
    if upload.size > MAX_PACKAGE:
        raise ValidationError('حجم بسته باید کمتر از ۲۰ مگابایت باشد.')
    suffix = Path(upload.name).suffix.lower()
    files = {}
    try:
        if suffix in {'.html','.htm'}:
            data = upload.read(MAX_PACKAGE + 1)
            data.decode('utf-8-sig')
            files['index.html'] = data
        elif suffix == '.zip':
            with zipfile.ZipFile(upload) as archive:
                infos = archive.infolist()
                if not infos or len(infos) > 500:
                    raise ValidationError('بسته باید بین ۱ تا ۵۰۰ فایل و پوشه داشته باشد.')
                total, names = 0, set()
                for info in infos:
                    # Python normalizes names on Windows. Validate the original central-directory name too.
                    original = info.orig_filename
                    if '\\' in original or '\x00' in original:
                        raise ValidationError('مسیر غیرمجاز در بسته پیدا شد.')
                    if stat.S_ISLNK(info.external_attr >> 16) or info.flag_bits & 1:
                        raise ValidationError('پیوند نمادین و فایل رمزگذاری‌شده مجاز نیست.')
                    if info.is_dir():
                        # Directory entries are never extracted, but still validate traversal.
                        safe_asset_path(info.filename.rstrip('/') + '/placeholder.html')
                        continue
                    path = safe_asset_path(info.filename)
                    if str(path).casefold() in names:
                        raise ValidationError('نام فایل تکراری در بسته وجود دارد.')
                    names.add(str(path).casefold())
                    total += info.file_size
                    if total > MAX_EXPANDED or info.file_size > MAX_PACKAGE or info.file_size > max(info.compress_size, 1) * 200:
                        raise ValidationError('حجم استخراج‌شده یا ضریب فشرده‌سازی بسته بیش از حد مجاز است.')
                    data = archive.read(info)
                    if path.suffix.lower() in {'.html','.htm','.css','.js','.json'}:
                        data.decode('utf-8-sig')
                    files[str(path)] = data
        else:
            raise ValidationError('فقط فایل HTML یا ZIP پذیرفته می‌شود.')
    except (zipfile.BadZipFile, RuntimeError, UnicodeDecodeError, NotImplementedError, OSError) as exc:
        raise ValidationError('بسته خراب است یا فایل‌های متنی آن UTF-8 نیستند.') from exc
    entries = sorted(name for name in files if name.lower().endswith(('.html','.htm')))
    indexes = [name for name in entries if PurePosixPath(name).name.lower() == 'index.html']
    if requested_entry:
        if requested_entry not in entries:
            raise ValidationError('فایل ورودی انتخاب‌شده داخل بسته وجود ندارد.')
        entry = requested_entry
    elif 'index.html' in indexes:
        entry = 'index.html'
    elif len(indexes) == 1:
        entry = indexes[0]
    elif len(entries) == 1:
        entry = entries[0]
    else:
        raise ValidationError('فایل ورودی مشخص نیست. در فیلد فایل شروع یکی را وارد کنید: ' + '، '.join(entries[:8]))
    package_id = uuid.uuid4()
    root = settings.PACKAGE_ROOT / str(package_id)
    try:
        root.mkdir(parents=True)
        for name, data in files.items():
            dest = root.joinpath(*PurePosixPath(name).parts)
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(data)
    except OSError:
        shutil.rmtree(root, ignore_errors=True)
        raise
    return package_id, entry

def embed_url(url):
    parsed = urlparse(url)
    if parsed.scheme != 'https' or parsed.username or parsed.password or parsed.port not in {None,443}:
        raise ValidationError('لینک ویدیو باید HTTPS و از سرویس مجاز باشد.')
    if parsed.hostname in {'aparat.com','www.aparat.com'}:
        match = re.fullmatch(r'/v/([A-Za-z0-9_-]+)/?', parsed.path)
        if match: return 'https://www.aparat.com/video/video/embed/videohash/' + match[1] + '/vt/frame'
    if parsed.hostname == 'drive.google.com':
        match = re.fullmatch(r'/file/d/([A-Za-z0-9_-]+)/(?:view|preview)', parsed.path)
        if match: return 'https://drive.google.com/file/d/' + match[1] + '/preview'
    raise ValidationError('لینک صفحه ویدیوی آپارات یا فایل Google Drive وارد کنید.')

def sandbox_url(content, preview=False):
    from urllib.parse import quote
    token = signing.dumps({'content': str(content.pk), 'package': str(content.package_id), 'preview': preview}, salt='runner')
    return settings.SANDBOX_ORIGIN + '/run/' + token + '/' + quote(content.entrypoint)

def streak_for_days(days, today=None):
    today = today or timezone.localdate()
    days = sorted(set(days))
    longest = run = 0
    previous = None
    for day in days:
        run = run + 1 if previous and day == previous + timedelta(days=1) else 1
        longest = max(longest, run)
        previous = day
    current = run if previous in {today, today - timedelta(days=1)} else 0
    return current, longest

def streak(user):
    return streak_for_days(ActivityDay.objects.filter(user=user).values_list('day',flat=True))

@transaction.atomic
def start_activity(user, content, now=None):
    now = now or timezone.now()
    session = ActivitySession.objects.create(user=user, content=content, started_at=now, last_heartbeat=now)
    lock, _ = ActivityLock.objects.get_or_create(user=user, defaults={'last_tick': now})
    lock = ActivityLock.objects.select_for_update().get(pk=user.pk)
    lock.session, lock.last_tick = session, now
    lock.save()
    return session

@transaction.atomic
def tick_activity(user, session_id, visible, scrolled, now=None):
    now = now or timezone.now()
    lock = ActivityLock.objects.select_for_update().get(user=user)
    session = ActivitySession.objects.select_for_update().select_related('content').get(pk=session_id,user=user)
    if lock.session_id != session.pk or session.valid_at:
        return session
    delta = (now - lock.last_tick).total_seconds()
    if 0 < delta <= 20 and visible:
        session.active_seconds += delta
    session.scrolled = session.scrolled or (scrolled and visible)
    lock.last_tick = now
    lock.save(update_fields=['last_tick'])
    session.last_heartbeat = now
    minimum = ActivityRule.objects.get(kind=session.content.kind).minimum_seconds
    # Uninstrumented external players don't establish actual playback.
    can_validate = session.content.kind not in {'videos','quizzes'}
    if session.content.kind == 'lessons' and not session.scrolled:
        can_validate = False
    if can_validate and session.active_seconds >= minimum:
        session.valid_at = now
        ActivityDay.objects.get_or_create(user=user, day=timezone.localdate(now))
    session.save()
    return session
