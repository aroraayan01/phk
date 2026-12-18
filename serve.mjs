// Local preview: node serve.mjs, then open http://localhost:8180
// Uses its own database in ../phk-data, never the live one.
import { spawn } from 'child_process'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
const here = path.dirname(fileURLToPath(import.meta.url))
const php = process.env.PHP || (fs.existsSync('C:/php84/php.exe') ? 'C:/php84/php.exe' : 'php')
console.log('http://localhost:8180  (stop with Ctrl+C)')
spawn(php, ['-d', 'upload_max_filesize=16M', '-d', 'post_max_size=64M', '-S', 'localhost:8180', '-t', path.join(here, 'site')],
  { stdio: ['ignore', 'ignore', 'ignore'], env: { ...process.env, PHK_DATA: process.env.PHK_DATA || path.join(here, '../phk-data') } })
  .on('error', () => console.error('PHP was not found. Set PHP=C:/path/to/php.exe'))
