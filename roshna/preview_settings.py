"""Export-only settings. Never used by the running Django application."""
import os
from pathlib import Path
from .settings import *  # noqa: F403

WORK_DIR = Path(os.environ['ROSHNA_PREVIEW_WORKDIR']).resolve()
DATABASES = {'default': {'ENGINE': 'django.db.backends.sqlite3', 'NAME': WORK_DIR / 'preview.sqlite3'}}
MEDIA_ROOT = WORK_DIR / 'images'
PACKAGE_ROOT = WORK_DIR / 'packages'
ALLOWED_HOSTS = ['preview.test', 'testserver']
SITE_ORIGIN = 'https://learning-path-alpha.vercel.app'
DEBUG = False
SECURE_SSL_REDIRECT = False
SECURE_HSTS_SECONDS = 0
SESSION_COOKIE_SECURE = False
CSRF_COOKIE_SECURE = False
