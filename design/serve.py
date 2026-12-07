"""Server lokal untuk prototipe CrabHub.

Sama seperti `python -m http.server`, tetapi browser selalu mengambil file terbaru
(tanpa cache), sehingga perubahan langsung terlihat setelah halaman dimuat ulang.

Jalankan dari folder Project Crab:  python design/serve.py
Port lain:                          python design/serve.py 8200
"""
import sys
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path


class NoCacheHandler(SimpleHTTPRequestHandler):
    def end_headers(self):
        self.send_header("Cache-Control", "no-store")
        super().end_headers()


if __name__ == "__main__":
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 8123
    handler = partial(NoCacheHandler, directory=str(Path(__file__).resolve().parent))
    with ThreadingHTTPServer(("", port), handler) as server:
        print(f"CrabHub prototipe: http://localhost:{port}  (Ctrl+C untuk berhenti)")
        server.serve_forever()
