"""Serve the static build locally with the same security headers as Vercel."""
import json
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
HEADERS = json.loads((ROOT / 'vercel.json').read_text(encoding='utf-8'))['headers'][0]['headers']


class PreviewHandler(SimpleHTTPRequestHandler):
    def end_headers(self):
        for header in HEADERS:
            self.send_header(header['key'], header['value'])
        super().end_headers()


if __name__ == '__main__':
    print('Static preview: http://127.0.0.1:8010', flush=True)
    handler = partial(PreviewHandler, directory=str(ROOT / 'dist'))
    ThreadingHTTPServer(('127.0.0.1', 8010), handler).serve_forever()
