"""Development runner: isolated static serving, no application sessions or cookies."""
import mimetypes
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import PurePosixPath
from urllib.parse import unquote, urlsplit
from django.conf import settings
from django.core import signing
from django.core.management.base import BaseCommand, CommandError
from django.db import close_old_connections
from learning.models import Content
from learning.services import safe_asset_path

class Runner(BaseHTTPRequestHandler):
    def do_GET(self):
        close_old_connections()
        try:
            path=unquote(urlsplit(self.path).path)
            _,prefix,token,asset=path.split('/',3)
            if prefix!='run': raise ValueError()
            grant=signing.loads(token,salt='runner',max_age=3600)
            item=Content.objects.get(pk=grant['content'],package_id=grant['package'])
            if grant.get('preview'):
                signing.loads(token,salt='runner',max_age=900)
                if item.status not in {'draft','pending','rejected','published'}: raise ValueError()
            elif item.status!='published': raise ValueError()
            relative=safe_asset_path(asset)
            root=(settings.PACKAGE_ROOT/str(item.package_id)).resolve()
            file=root.joinpath(*relative.parts).resolve()
            if not file.is_relative_to(root) or not file.is_file(): raise ValueError()
            data=file.read_bytes()
            mime=mimetypes.guess_type(file.name)[0] or 'application/octet-stream'
        except Exception:
            self.send_error(404)
            return
        finally:
            close_old_connections()
        self.send_response(200)
        self.send_header('Content-Type',mime+('; charset=utf-8' if mime.startswith('text/') else ''))
        self.send_header('Content-Length',str(len(data)))
        self.send_header('X-Content-Type-Options','nosniff')
        self.send_header('X-Robots-Tag','noindex, nofollow')
        self.send_header('Cache-Control','no-store')
        self.send_header('Referrer-Policy','no-referrer')
        self.send_header('Access-Control-Allow-Origin','*')
        self.send_header('Permissions-Policy','camera=(), microphone=(), geolocation=()')
        self.send_header('Content-Security-Policy',"sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline' 'unsafe-eval' http://127.0.0.1:8001; style-src 'unsafe-inline' http://127.0.0.1:8001; img-src data: http://127.0.0.1:8001; font-src http://127.0.0.1:8001; media-src http://127.0.0.1:8001; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors "+settings.SITE_ORIGIN)
        self.end_headers()
        self.wfile.write(data)
    def log_message(self,*args): pass

class Command(BaseCommand):
    help='Run the local isolated package server on 127.0.0.1:8001 (development only)'
    def handle(self,*args,**kwargs):
        if not settings.DEBUG:
            raise CommandError('This runner is for local development only. Provision a separate, hardened content origin for production.')
        self.stdout.write('Isolated runner: http://127.0.0.1:8001 | use http://localhost:8000 for the app')
        ThreadingHTTPServer(('127.0.0.1',8001),Runner).serve_forever()
