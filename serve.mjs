// Local preview: node serve.mjs, then open http://localhost:8180
import http from 'http'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
const root = path.join(path.dirname(fileURLToPath(import.meta.url)), 'site')
const types = { html: 'text/html; charset=utf-8', js: 'text/javascript', css: 'text/css', json: 'application/json', svg: 'image/svg+xml', webp: 'image/webp' }
http.createServer((q, r) => {
  let f = path.join(root, decodeURIComponent(new URL(q.url, 'http://x').pathname))
  if (!f.startsWith(root)) { r.writeHead(403); return r.end() }
  if (f.endsWith(path.sep)) f += 'index.html'
  fs.readFile(f, (e, d) => {
    if (e) { r.writeHead(404); return r.end('Not found') }
    r.writeHead(200, { 'Content-Type': types[f.split('.').pop()] || 'application/octet-stream', 'Cache-Control': 'no-cache' }); r.end(d)
  })
}).listen(8180, '127.0.0.1', () => console.log('http://localhost:8180'))
