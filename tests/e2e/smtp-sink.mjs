// A tiny local SMTP server for the tests: speaks real SMTP (EHLO, STARTTLS,
// AUTH PLAIN/LOGIN, MAIL, RCPT, DATA) with a throwaway self-signed
// certificate, and keeps every message it receives. Development only.
import net from 'node:net'; import tls from 'node:tls'; import fs from 'node:fs'; import os from 'node:os'; import path from 'node:path';
import { execFileSync } from 'node:child_process';

/** Make a self-signed certificate for localhost with XAMPP's openssl. */
export function makeCert() {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'bf-smtp-'));
  const key = path.join(dir, 'k.pem'), cert = path.join(dir, 'c.pem');
  execFileSync(process.env.OPENSSL_PATH || 'C:/xampp/apache/bin/openssl.exe',
    ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=localhost', '-days', '1', '-keyout', key, '-out', cert],
    { stdio: 'ignore', env: { ...process.env, OPENSSL_CONF: process.env.OPENSSL_CONF || 'C:/xampp/apache/conf/openssl.cnf' } });
  return { key: fs.readFileSync(key), cert: fs.readFileSync(cert) };
}

/** Decode a received message's headers and text MIME parts. */
export function decode(raw) {
  const split = raw.search(/\r?\n\r?\n/);
  const head = split < 0 ? raw : raw.slice(0, split);
  const body = split < 0 ? '' : raw.slice(split).replace(/^\r?\n\r?\n/, '');
  const header = (name) => (head.match(new RegExp('^' + name + ':\\s*(.*)$', 'mi')) || [])[1] || '';
  const boundary = (head.match(/boundary="?([^";]+)"?/i) || [])[1];
  const sections = boundary ? body.split(`--${boundary}`).slice(1) : [raw];
  const parts = sections.flatMap((section) => {
    if (section.startsWith('--')) return [];
    const partSplit = section.search(/\r?\n\r?\n/);
    if (partSplit < 0) return [];
    const partHead = section.slice(0, partSplit);
    const partBody = section.slice(partSplit).replace(/^\r?\n\r?\n/, '').replace(/\r?\n$/, '');
    const type = (partHead.match(/Content-Type:\s*(text\/(?:plain|html))/i) || [])[1]?.toLowerCase();
    if (!type) return [];
    const transfer = (partHead.match(/Content-Transfer-Encoding:\s*([^\r\n]+)/i) || [])[1]?.trim().toLowerCase();
    let decoded = partBody;
    if (transfer === 'base64') decoded = Buffer.from(partBody.replace(/\s+/g, ''), 'base64').toString('utf8');
    if (transfer === 'quoted-printable') {
      decoded = partBody.replace(/=\r?\n/g, '').replace(/=([0-9a-f]{2})/gi, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
    }
    return [{ type, body: decoded }];
  });
  const subject = header('Subject').replace(/=\?UTF-8\?B\?([^?]+)\?=/g, (_, b) => Buffer.from(b, 'base64').toString('utf8'));
  return { from: header('From'), to: header('To'), subject, text: (parts.find((p) => p.type === 'text/plain') || {}).body || '', html: (parts.find((p) => p.type === 'text/html') || {}).body || '', raw };
}

/**
 * Start a server. Options: starttls (offer STARTTLS), implicitTls (TLS from the
 * first byte, like port 465), user/pass (required login), rejectAuth.
 */
export function startSink({ port = 0, cert, starttls = true, implicitTls = false, user = 'bizflow@test.local', pass = 'test-pass', rejectAuth = false } = {}) {
  const messages = []; const log = [];
  const handle = (socket, secure) => {
    let buf = ''; let mode = 'cmd'; let data = ''; let mail = null; let authed = false; let loginStep = 0; let loginUser = '';
    const reply = (s) => { log.push('S: ' + s); socket.write(s + '\r\n'); };
    const features = () => ['250-bizflow-test-smtp', ...(starttls && !secure ? ['250-STARTTLS'] : []), '250-AUTH PLAIN LOGIN', '250 8BITMIME'].join('\r\n');
    const checkAuth = (u, p) => { if (!rejectAuth && u === user && p === pass) { authed = true; reply('235 Accepted'); } else reply('535 Authentication failed'); };
    const onLine = (line) => {
      if (mode === 'data') {
        if (line === '.') { mode = 'cmd'; messages.push({ ...mail, data: data.replace(/^\.\./gm, '.'), secure, authed }); reply('250 Queued'); data = ''; return; }
        data += line + '\r\n'; return;
      }
      log.push('C: ' + (/^AUTH PLAIN /i.test(line) || loginStep ? '***' : line));
      if (loginStep === 1) { loginUser = Buffer.from(line, 'base64').toString(); loginStep = 2; reply('334 UGFzc3dvcmQ6'); return; }
      if (loginStep === 2) { loginStep = 0; checkAuth(loginUser, Buffer.from(line, 'base64').toString()); return; }
      const cmd = line.split(' ')[0].toUpperCase();
      if (cmd === 'EHLO' || cmd === 'HELO') reply(features());
      else if (cmd === 'STARTTLS' && starttls && !secure) {
        reply('220 Go ahead'); socket.removeAllListeners('data');
        const t = new tls.TLSSocket(socket, { isServer: true, key: cert.key, cert: cert.cert });
        handle(t, true);
      }
      else if (cmd === 'AUTH' && /^AUTH PLAIN (.+)$/i.test(line)) { const [, u, p] = Buffer.from(line.split(' ')[2], 'base64').toString().split('\0'); checkAuth(u, p); }
      else if (cmd === 'AUTH' && /^AUTH LOGIN$/i.test(line)) { loginStep = 1; reply('334 VXNlcm5hbWU6'); }
      else if (cmd === 'MAIL') { if (user && !authed) reply('530 Authentication required'); else { mail = { from: (line.match(/<([^>]*)>/) || [])[1], to: [] }; reply('250 OK'); } }
      else if (cmd === 'RCPT') { mail.to.push((line.match(/<([^>]*)>/) || [])[1]); reply('250 OK'); }
      else if (cmd === 'DATA') { mode = 'data'; reply('354 End with <CRLF>.<CRLF>'); }
      else if (cmd === 'QUIT') { reply('221 Bye'); socket.end(); }
      else if (cmd === 'RSET' || cmd === 'NOOP') reply('250 OK');
      else reply('502 Not implemented');
    };
    socket.on('data', (chunk) => { buf += chunk.toString('utf8'); let i; while ((i = buf.indexOf('\r\n')) >= 0) { const l = buf.slice(0, i); buf = buf.slice(i + 2); onLine(l); } });
    socket.on('error', () => {});
    if (!secure || implicitTls) reply('220 bizflow-test-smtp ready');
  };
  const server = implicitTls
    ? tls.createServer({ key: cert.key, cert: cert.cert }, (s) => handle(s, true))
    : net.createServer((s) => handle(s, false));
  return new Promise((resolve) => server.listen(port, '127.0.0.1', () => resolve({
    port: server.address().port, messages, log,
    last: () => (messages.length ? decode(messages[messages.length - 1].data) : null),
    close: () => new Promise((r) => server.close(r)),
  })));
}
