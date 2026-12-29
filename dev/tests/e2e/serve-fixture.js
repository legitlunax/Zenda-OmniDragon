'use strict';
/**
 * The browser server for the bounded suite.
 *
 * It serves one owned temporary directory: the page that was rendered offline.
 * It never proxies, never reaches the installed site and never accepts a
 * request for anything it does not own.
 */
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const { execFileSync } = require('node:child_process');
const os = require('node:os');

const port = Number(process.argv[2] || 8731);
const root = path.resolve(__dirname, '../../..');
const owned = fs.mkdtempSync(path.join(os.tmpdir(), 'omnidragon-e2e-'));
const php = process.env.OMNIDRAGON_PHP || (fs.existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php');

// The pages are rendered by PHP, offline, into the directory this server owns.
// The base URL tells the pages where this server answers, so their own API
// calls reach the fixture instead of the installed site.
execFileSync(php, [path.join(root, 'dev/tests/e2e/render-fixtures.php'), owned, `http://127.0.0.1:${port}/`], { stdio: 'inherit' });

const types = { '.html': 'text/html; charset=utf-8', '.css': 'text/css; charset=utf-8', '.js': 'text/javascript; charset=utf-8' };

const server = http.createServer((request, response) => {
  const requested = decodeURIComponent((request.url || '/').split('?')[0]);
  if (requested === '/health') {
    response.writeHead(200, { 'Content-Type': 'text/plain' });
    response.end('ok');
    return;
  }
  const relative = requested === '/' ? '/index.html' : requested;
  const target = path.join(owned, path.normalize(relative).replace(/^([/\\])+/, ''));
  // The server answers only what it owns.
  if (!target.startsWith(owned) || !fs.existsSync(target) || !fs.statSync(target).isFile()) {
    response.writeHead(404, { 'Content-Type': 'text/plain' });
    response.end('Not found');
    return;
  }
  response.writeHead(200, { 'Content-Type': types[path.extname(target)] || 'application/octet-stream' });
  response.end(fs.readFileSync(target));
});

const cleanup = () => {
  try { fs.rmSync(owned, { recursive: true, force: true }); } catch (error) { /* the operating system owns the rest */ }
};
process.on('exit', cleanup);
process.on('SIGINT', () => { cleanup(); process.exit(0); });
process.on('SIGTERM', () => { cleanup(); process.exit(0); });

server.listen(port, '127.0.0.1', () => {
  process.stdout.write('Serving the owned audit fixture on http://127.0.0.1:' + port + '\n');
});
