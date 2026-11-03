// Shared helpers for the Phase 9a end-to-end tests: headless Chrome over the
// DevTools protocol, a results log, and direct database reads to check figures.
// Development only: needs Node 22+, Google Chrome and the local XAMPP database.
// Not part of BizFlow itself and not uploaded to the server.
import { spawn, execFileSync } from 'node:child_process';
import fs from 'node:fs'; import os from 'node:os'; import path from 'node:path'; import { fileURLToPath } from 'node:url';

export const HERE = path.dirname(fileURLToPath(import.meta.url));
/** Test files (a sample Airtel screenshot and PDF statement). */
export const FIX = path.join(HERE, 'fixtures');
/** Screenshots, results and the test login go here (not part of the app). */
export const OUT = path.join(HERE, 'output');
export const APP = path.resolve(HERE, '../..');
// Tests run BizFlow at its test address, which uses the separate bizflow_test
// database (config/config.php), so real traders' data is never touched.
export const B = (process.env.BIZFLOW_URL || 'http://localhost/bizflow-test').replace(/\/$/, '');
export const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
export const PHP = process.env.PHP_PATH || 'C:/xampp/php/php.exe';
fs.mkdirSync(path.join(OUT, 'shots'), { recursive: true });
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const MYSQL = process.env.MYSQL_PATH || 'C:/xampp/mysql/bin/mysql.exe';
/** The test database. The real one (bizflow) is refused outright. */
export const TEST_DB = 'bizflow_test';
if (!/\/bizflow-test$/.test(B) && !process.env.BIZFLOW_URL) throw new Error('Tests must use the test address');

// Make sure the test database exists and has the current tables (safe to repeat).
execFileSync(PHP, [path.join(APP, 'bin/setup.php')], { env: { ...process.env, BIZFLOW_TEST: '1' }, stdio: 'ignore' });

/** One SQL query against the TEST database; rows as arrays of strings. */
export function q(sql) {
  const out = execFileSync(MYSQL, ['-uroot', '-h127.0.0.1', '-N', '-B', TEST_DB, '-e', sql], { encoding: 'utf8' });
  return out.trim() === '' ? [] : out.trim().split('\n').map((l) => l.split('\t'));
}
export const q1 = (sql) => (q(sql)[0] || [])[0];

/* ------------------------------ results ------------------------------ */
export const results = [];
let area = '';
export function section(name) { area = name; console.log(`\n== ${name}`); }
export function check(id, name, pass, detail = '') {
  results.push({ id, area, name, pass: !!pass, detail: String(detail ?? '') });
  console.log(`${pass ? 'PASS' : 'FAIL'} ${id} ${name}${detail !== '' ? '  [' + String(detail).slice(0, 160) + ']' : ''}`);
}
export function saveResults(file) { fs.writeFileSync(file, JSON.stringify(results, null, 2)); }

/* ------------------------------- Chrome ------------------------------ */
export async function launch(port) {
  const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'bf-qa-'));
  const proc = spawn(CHROME,
    ['--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, '--no-first-run', '--hide-scrollbars', 'about:blank'], { stdio: 'ignore' });
  let t; for (let i = 0; i < 60; i++) { try { t = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json(); if (t.length) break; } catch {} await sleep(250); }
  const page = new Page(t.find((x) => x.type === 'page').webSocketDebuggerUrl, proc);
  await page.open();
  await page.init();
  return page;
}

export class Page {
  constructor(u, proc) {
    this.proc = proc; this.ws = new WebSocket(u); this.id = 0; this.p = new Map(); this.l = []; this.errors = []; this.downloads = [];
    this.ws.addEventListener('message', (ev) => {
      const m = JSON.parse(ev.data);
      if (m.id && this.p.has(m.id)) { const { res, rej } = this.p.get(m.id); this.p.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); return; }
      if (!m.method) return;
      if (m.method === 'Page.javascriptDialogOpening') this.send('Page.handleJavaScriptDialog', { accept: true });
      if (m.method === 'Runtime.exceptionThrown') this.errors.push((m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text || '').split('\n')[0]);
      if (m.method === 'Runtime.consoleAPICalled' && m.params.type === 'error') this.errors.push(m.params.args.map((a) => a.value ?? a.description ?? '').join(' '));
      // Chrome logs every 4xx answer (wrong password, form with errors); those are expected, not page faults.
      if (m.method === 'Log.entryAdded' && m.params.entry.level === 'error' && !/favicon/.test(m.params.entry.url || '') && !(m.params.entry.source === 'network' && /status of 4\d\d/.test(m.params.entry.text))) this.errors.push(m.params.entry.text + ' ' + (m.params.entry.url || ''));
      if (m.method === 'Browser.downloadWillBegin') this.downloads.push({ name: m.params.suggestedFilename, t0: Date.now() });
      if (m.method === 'Browser.downloadProgress' && m.params.state === 'completed') { const d = this.downloads[this.downloads.length - 1]; if (d) d.secs = (Date.now() - d.t0) / 1000; }
      this.l = this.l.filter((x) => !(x.m === m.method && (x.f(m.params), true)));
    });
  }
  open() { return new Promise((r, j) => { this.ws.addEventListener('open', r, { once: true }); this.ws.addEventListener('error', j, { once: true }); }); }
  async init() {
    await this.send('Page.enable'); await this.send('Runtime.enable'); await this.send('Log.enable'); await this.send('Network.enable'); await this.send('DOM.enable');
    this.dl = fs.mkdtempSync(path.join(os.tmpdir(), 'bf-qa-dl-'));
    await this.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: this.dl, eventsEnabled: true });
  }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.p.set(id, { res, rej })); }
  once(m) { return new Promise((r) => this.l.push({ m, f: r })); }
  async eval(expression) {
    const r = await this.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'eval failed');
    return r.result.value;
  }
  async go(url, wait = 600) { const l = this.once('Page.loadEventFired'); await this.send('Page.navigate', { url }); await Promise.race([l, sleep(15000)]); await sleep(wait); }
  /** Run something that navigates (form submit, link click) and wait for the next page. */
  async nav(js, wait = 600) { const l = this.once('Page.loadEventFired'); await this.eval(js); await Promise.race([l, sleep(15000)]); await sleep(wait); }
  async size(w, h, mobile = false) { await this.send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: mobile ? 2 : 1, mobile }); }
  async shot(file, full = false) {
    const h = full ? await this.eval('document.documentElement.scrollHeight') : undefined;
    const w = await this.eval('innerWidth');
    const r = await this.send('Page.captureScreenshot', full ? { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: h, scale: 1 } } : { format: 'png' });
    fs.writeFileSync(path.join(OUT, 'shots', file), Buffer.from(r.data, 'base64'));
  }
  async setFiles(selector, files) {
    const doc = await this.send('DOM.getDocument', { depth: -1 });
    const n = await this.send('DOM.querySelector', { nodeId: doc.root.nodeId, selector });
    await this.send('DOM.setFileInputFiles', { nodeId: n.nodeId, files });
  }
  path() { return this.eval('location.pathname.replace(/^\\/bizflow(-test)?/, "") + location.search'); }
  text() { return this.eval('document.body.innerText'); }
  flash() { return this.eval(`[...document.querySelectorAll('.alert')].filter(a => !a.hidden && a.offsetParent).map(a => a.textContent.trim()).join(' | ')`); }
  /** Errors since the last call (and clears them); the list is kept on lastErrors for the report. */
  takeErrors() { const e = this.errors; this.errors = []; this.lastErrors = e; return e; }
  close() { try { this.ws.close(); } catch {} this.proc.kill(); }
}

/** The newest sign-up code texted to this number (the "log" SMS driver writes storage/sms.log). */
export function smsCode(phone) {
  const log = fs.existsSync(path.join(APP, 'storage/sms.log')) ? fs.readFileSync(path.join(APP, 'storage/sms.log'), 'utf8') : '';
  const msgs = log.split(/^=== .* ===$/m).filter((m) => m.includes('To: ' + phone + '\n'));
  return ((msgs.pop() || '').match(/code is (\d{4})/) || [])[1] || '';
}
/** A made-up Zambian mobile number, in the form BizFlow stores it. */
export const testPhone = () => '+26097' + String(Math.floor(Math.random() * 1e7)).padStart(7, '0');

/** Sign up through the three pages: name and password, then email and phone (code by SMS), then the code. */
export async function signUpUI(p, name, email, pw, { base = B, phone = testPhone() } = {}) {
  await p.go(base + '/register');
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#name').value = ${JSON.stringify(name)}; f.querySelector('#password').value = ${JSON.stringify(pw)}; f.querySelector('#password_confirm').value = ${JSON.stringify(pw)}; f.querySelector('#terms').checked = true; f.submit(); })()`);
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = ${JSON.stringify(email)}; f.querySelector('#phone').value = ${JSON.stringify(phone)}; f.querySelector('input[value=phone]').checked = true; f.submit(); })()`);
  if (!(await p.path()).startsWith('/register/verify')) return;
  await p.nav(`(() => { const f = document.querySelector('form[action$="/register/verify"]'); f.querySelector('#code').value = '${smsCode(phone)}'; f.submit(); })()`);
}

/** Kwacha text like "K 1,234.50" or "- K 20.00" to a number. */
export const kw = (s) => { const n = parseFloat(String(s).replace(/[^0-9.]/g, '')); return /-\s*K|^-/.test(String(s).trim()) ? -n : n; };
export const money = (n) => 'K ' + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
