#!/usr/bin/env python3
"""Dev preview server with caching disabled, so the browser always fetches
fresh CSS/JS after a rebuild.  Usage: python3 serve.py [port] [dir]"""
import http.server, socketserver, sys, os

port = int(sys.argv[1]) if len(sys.argv) > 1 else 8099
directory = sys.argv[2] if len(sys.argv) > 2 else os.path.dirname(os.path.abspath(__file__))


class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *a, **kw):
        super().__init__(*a, directory=directory, **kw)

    def end_headers(self):
        self.send_header("Cache-Control", "no-store, no-cache, must-revalidate, max-age=0")
        self.send_header("Pragma", "no-cache")
        self.send_header("Expires", "0")
        super().end_headers()


socketserver.TCPServer.allow_reuse_address = True
with socketserver.ThreadingTCPServer(("127.0.0.1", port), Handler) as httpd:
    print(f"serving {directory} on http://127.0.0.1:{port} (no-cache)")
    httpd.serve_forever()
