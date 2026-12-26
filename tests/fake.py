"""Stands in for Meta and for ArabyBot: keeps what it was asked, in sent.jsonl, and answers as they do."""
import json, os, re
from http.server import BaseHTTPRequestHandler, HTTPServer


class Fake(BaseHTTPRequestHandler):
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        token = self.headers.get('Authorization', '')
        with open('sent.jsonl', 'a', encoding='utf-8') as f:
            f.write(json.dumps({'path': self.path, 'token': token, 'body': body}, ensure_ascii=False) + '\n')
        if token != 'Bearer good-token':
            return self.answer(401, {'error': {'message': 'Invalid OAuth access token ' + token[7:], 'type': 'OAuthException', 'code': 190}})
        name = body['template'] if isinstance(body['template'], str) else body['template']['name']
        if name == 'missing':
            return self.answer(404, {'success': False, 'error_code': 'TEMPLATE_NOT_FOUND', 'message': 'القالب غير موجود', 'message_en': 'There is no template with this name.'} if self.path == '/messages/template'
                               else {'error': {'message': '(#132001) Template name does not exist in the translation', 'code': 132001}})
        if name == 'moved':
            self.send_response(302)
            self.send_header('Location', 'http://127.0.0.1:8098/elsewhere')
            return self.end_headers()
        self.answer(200, {'messages': [{'id': 'wamid.test'}]})

    def answer(self, status, body):
        body = json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *a):
        pass


HTTPServer(('127.0.0.1', 8098), Fake).serve_forever()
