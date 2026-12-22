"""Render a static Vercel preview from a new sample-only database, never the local app DB."""
import html
import json
import os
import re
import secrets
import shutil
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))


def main():
    output = ROOT / 'preview'
    if output.is_symlink() or output.resolve() != ROOT / 'preview':
        raise RuntimeError('Preview destination must be the generated workspace directory')
    if output.exists() and not (output / '.generated-preview').is_file():
        raise RuntimeError('Refusing to replace a directory without the generated-preview marker')
    with tempfile.TemporaryDirectory(prefix='roshna-preview-') as temporary:
        work = Path(temporary)
        os.environ['DJANGO_SETTINGS_MODULE'] = 'roshna.preview_settings'
        os.environ['ROSHNA_PREVIEW_WORKDIR'] = str(work)
        os.environ['DJANGO_SECRET_KEY'] = secrets.token_urlsafe(48)
        os.environ['DJANGO_DEBUG'] = '0'
        import django
        django.setup()
        from django.core.management import call_command
        from django.contrib.auth.models import AnonymousUser
        from django.db import connections
        from django.template.loader import render_to_string
        from django.test import Client, RequestFactory
        from learning.models import Category, Content, Profile
        try:
            call_command('migrate', verbosity=0)
            call_command('seed_examples', verbosity=0)
            # Stable image names keep repeat exports small and reviewable.
            for item in Content.objects.all():
                name = item.slug + '.webp'
                (work / 'images' / item.thumbnail).rename(work / 'images' / name)
                old_card = Path(item.thumbnail).stem + '-card.webp'
                (work / 'images' / old_card).rename(work / 'images' / (item.slug + '-card.webp'))
                item.thumbnail = name
                item.save(update_fields=['thumbnail'])
            stage = work / 'site'
            stage.mkdir()
            shutil.copytree(ROOT / 'static', stage / 'static')
            shutil.copytree(work / 'images', stage / 'images')
            client = Client(HTTP_HOST='preview.test')
            pages = ['/', '/library/', '/grades/', '/teachers/', '/student-league/', '/guide/', '/board/', '/support/', '/privacy/']
            pages += [node.get_absolute_url() for node in Category.objects.all()]
            pages += [item.get_absolute_url() for item in Content.objects.all()]
            pages += ['/teacher/' + str(p.user_id) + '/' for p in Profile.objects.filter(role='teacher')]

            def prepare(markup, category=''):
                markup = re.sub(r'<input[^>]*name="csrfmiddlewaretoken"[^>]*>', '', markup)
                markup = re.sub(r'data-src="http://127\.0\.0\.1:8001[^"]*"', 'disabled aria-disabled="true"', markup)
                markup = markup.replace('▷ شروع یادگیری', 'اجرای بازی در نسخهٔ کامل')
                markup = re.sub(r'<iframe\b[^>]*></iframe>', '', markup)
                markup = markup.replace('</head>', '<meta name="robots" content="noindex,nofollow">\n<script src="/static/preview.js" defer></script>\n</head>')
                markup = markup.replace('<body>', '<body data-static-preview="true" data-preview-category="' + html.escape(category, quote=True) + '">')
                notice = '<div class="container notice">نسخهٔ نمایشی • این آدرس فقط ظاهر سایت و محتوای نمونه را نمایش می‌دهد؛ ورود، ثبت‌نام و ذخیرهٔ اطلاعات فعال نیست.</div>'
                return markup.replace('</header>', '</header>' + notice)

            def save(url, markup):
                destination = stage / url.lstrip('/') / 'index.html'
                destination.parent.mkdir(parents=True, exist_ok=True)
                destination.write_text(markup, encoding='utf-8')

            for url in pages:
                response = client.get(url)
                if response.status_code != 200:
                    raise RuntimeError(f'Cannot export {url}: HTTP {response.status_code}')
                category = url[len('/grade/'):].strip('/') if url.startswith('/grade/') else ''
                save(url, prepare(response.content.decode('utf-8'), category))
            for url, title in [('/login/','ورود به روشنا'),('/register/','عضویت در روشنا'),('/dashboard/','پنل کاربری'),('/publish/','کارگاه معلم'),('/profile/','پروفایل'),('/admin/','مدیریت')]:
                request = RequestFactory().get(url)
                request.user = AnonymousUser()
                request.session = {}
                markup = render_to_string('preview_only.html', {'page_title':title, 'noindex':True}, request=request)
                save(url, prepare(markup))
            index = []
            for item in Content.objects.select_related('author__profile','category').order_by('-created_at'):
                item.like_count = 0
                index.append({'title':item.title, 'kind':item.kind, 'grade':item.category.grade,
                              'category':item.category.path, 'search':' '.join([item.title,item.description,item.author.profile.nickname,item.body]),
                              'card':render_to_string('partials/card.html',{'item':item})})
            (stage / 'preview-index.json').write_text(json.dumps(index, ensure_ascii=False), encoding='utf-8')
            not_found = client.get('/missing-preview-page/')
            (stage / '404.html').write_text(prepare(not_found.content.decode('utf-8')), encoding='utf-8')
            (stage / 'robots.txt').write_text('User-agent: *\nDisallow: /\n', encoding='utf-8')
            (stage / '.generated-preview').write_text('Generated by scripts/export_preview.py; sample content only.\n', encoding='utf-8')
            for asset in stage.rglob('*'):
                if asset.is_file() and asset.suffix in {'.html','.js','.css','.txt','.svg','.json'}:
                    text = asset.read_text(encoding='utf-8')
                    asset.write_text('\n'.join(line.rstrip() for line in text.splitlines())+'\n', encoding='utf-8')
            if output.exists():
                shutil.rmtree(output)
            shutil.copytree(stage, output)
            print(f'Exported {len(pages) + 6} static pages to {output}')
        finally:
            connections.close_all()


if __name__ == '__main__':
    main()
