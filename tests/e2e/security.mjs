// Phase 9b security tests. Two test accounts try to reach each other's data,
// forms are sent without their protection token, wrong passwords are repeated,
// harmful text is typed into forms, and blocked files and headers are checked.
// Development only; creates two accounts and deletes them at the end.
import fs from 'node:fs'; import path from 'node:path'; import crypto from 'node:crypto'; import http from 'node:http';
import { OUT, APP, PHP, B, sleep, q, q1, section, check, saveResults, launch, results, smsCode, testPhone } from './lib.mjs';

const PW = 'Sec9-' + crypto.randomBytes(6).toString('hex');
const A = 'qa-sec-a@example.test', Bm = 'qa-sec-b@example.test';
const cleanup = () => q(`delete t from transactions t join users u on u.id=t.user_id where u.email like 'qa-sec-%@example.test'; delete from users where email like 'qa-sec-%@example.test'; delete from login_attempts;`);
cleanup();
const SESS_DIR = process.env.SESSION_DIR || 'C:/xampp/tmp';

/** A tiny browser-less client with its own cookies (one per "person"). */
class Client {
  constructor() { this.jar = {}; }
  cookie() { return Object.entries(this.jar).map(([k, v]) => `${k}=${v}`).join('; '); }
  keep(res) {
    for (const c of res.headers.getSetCookie?.() || []) {
      const [kv] = c.split(';'); const [k, ...v] = kv.split('=');
      if (v.join('=') === '' || /deleted/.test(v.join('='))) delete this.jar[k.trim()]; else this.jar[k.trim()] = v.join('=');
    }
  }
  async get(p, headers = {}) {
    const res = await fetch(B + p, { redirect: 'manual', headers: { cookie: this.cookie(), ...headers } });
    this.keep(res); res.body_ = await res.text(); return res;
  }
  async post(p, data, headers = {}) {
    const body = new URLSearchParams();
    for (const [k, v] of Object.entries(data)) (Array.isArray(v) ? v : [v]).forEach((x) => body.append(k, x));
    const res = await fetch(B + p, { method: 'POST', redirect: 'manual', body, headers: { cookie: this.cookie(), 'content-type': 'application/x-www-form-urlencoded', ...headers } });
    this.keep(res); res.body_ = await res.text(); return res;
  }
  async token(p = '/dashboard') { const r = await this.get(p); return (r.body_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || ''; }
  get sid() { return this.jar.bizflow_session; }
}
const loc = (r) => (r.headers.get('location') || '').replace(/^https?:\/\/[^/]+/, '').replace(/^\/bizflow(-test)?/, '');
const today = new Date().toISOString().slice(0, 10);

async function signUp(c, email, name) {
  const phone = testPhone();
  await c.post('/register', { _csrf: await c.token('/register'), name, password: PW, password_confirm: PW, terms: '1' });
  await c.post('/register/contact', { _csrf: await c.token('/register/contact'), email, phone, method: 'phone' });
  return c.post('/register/verify', { _csrf: await c.token('/register/verify'), code: smsCode(phone) });
}
async function logIn(c, email, password = PW) {
  const t = await c.token('/login');
  return c.post('/login', { _csrf: t, email, password });
}
async function addTxn(c, fields) {
  const t = await c.token('/transactions/create');
  return c.post('/transactions', { _csrf: t, category: 'Deposit', scope: 'business', is_agent: '0', provider: 'Airtel Money', amount: '100', occurred_on: today, reference: '', note: '', ...fields });
}

const a = new Client(), b = new Client();
try {
  /* ============================ Sessions ============================= */
  section('Sign-in and sessions');
  await a.get('/login'); const sidBefore = a.sid;
  const reg = await signUp(a, A, 'Sec Trader A');
  check('S1', 'Sign-in cookie cannot be read by page scripts, is not sent from other sites, and is kept to BizFlow', /HttpOnly/i.test(reg.headers.getSetCookie().join(';')) && /SameSite=Lax/i.test(reg.headers.getSetCookie().join(';')) && /path=\/bizflow/i.test(reg.headers.getSetCookie().join(';')), reg.headers.getSetCookie().join(' || ').slice(0, 160));
  check('S2', 'A new session id is issued at sign-in (stops session fixation)', a.sid && a.sid !== sidBefore);
  const forced = new Client(); forced.jar.bizflow_session = 'attackerchosenid1234567890';
  await forced.get('/login');
  check('S3', 'A made-up session id is never accepted (the server issues its own)', forced.sid !== 'attackerchosenid1234567890');
  const httpsRes = await new Client().get('/login', { 'x-forwarded-proto': 'https' });
  check('S4', 'Over HTTPS the sign-in cookie is marked Secure (sent over HTTPS only)', /;\s*secure/i.test(httpsRes.headers.getSetCookie().join(';')));
  const hash = q1(`select password_hash from users where email='${A}'`) || '';
  check('S5', 'Passwords are stored as bcrypt hashes (cost 10 or more), never as typed', /^\$2y\$(1[0-9]|[2-9][0-9])\$/.test(hash) && !hash.includes(PW), hash.slice(0, 7));
  const oldSid = a.sid;
  const lt = await a.token('/dashboard');
  await a.post('/logout', { _csrf: lt });
  const reuse = new Client(); reuse.jar.bizflow_session = oldSid;
  const after = await reuse.get('/dashboard');
  check('S6', 'After signing out, the old session no longer opens the dashboard', after.status === 302 && loc(after).startsWith('/login'), `${after.status} ${loc(after)}`);
  await logIn(a, A);

  /* ======================= Pages need sign-in ======================== */
  section('Pages and data need sign-in');
  const anon = new Client();
  for (const p_ of ['/dashboard', '/transactions', '/transactions/create', '/transactions/upload-photos', '/reports', '/reports/statement', '/reports/profit-loss', '/reports/pdf', '/reports/statement/pdf', '/marketing', '/profile', '/profile/password', '/profile/delete',
    '/transactions/upload-pdf', '/transactions/import', '/transactions/1/edit', '/reports/profit-loss/pdf', '/terms/accept']) {
    const r = await anon.get(p_);
    check('N' + p_, `Signed out: ${p_} redirects to Log in`, r.status === 302 && loc(r).startsWith('/login'), `${r.status} ${loc(r)}`);
  }
  for (const [p_, code] of [['/dashboard/amounts', 401], ['/api/csrf', 401]]) {
    const r = await anon.get(p_);
    check('N' + p_, `Signed out: ${p_} answers ${code} with no data`, r.status === code && !/amount|token"/.test(r.body_.replace('signed_out', '')), `${r.status} ${r.body_.slice(0, 60)}`);
  }
  const ns = await anon.post('/transactions/sync', { category: 'Deposit', amount: '5' });
  check('N-sync', 'Signed out: sending a transaction is refused (401)', ns.status === 401);
  for (const p_ of ['/admin', '/admin/users', '/admin/recovery', '/admin/incidents', '/admin/audit', '/admin/settings']) {
    const r = await anon.get(p_);
    check('N' + p_, `Signed out: ${p_} redirects to administrator sign-in`, r.status === 302 && loc(r) === '/admin/login', `${r.status} ${loc(r)}`);
  }

  section('Back to the requested page after sign-in');
  const pb = new Client();
  const asked = await pb.get('/reports/statement?month=2026-10');
  await pb.get('/dashboard/amounts'); // background (JSON) calls do not replace it
  const pbLogin = await logIn(pb, A);
  check('P1', 'Signing in after opening a protected page goes back to that page, with its options', asked.status === 302 && pbLogin.status === 302 && loc(pbLogin) === '/reports/statement?month=2026-10', loc(pbLogin));
  await pb.post('/logout', { _csrf: await pb.token('/dashboard') });
  const pbAgain = await logIn(pb, A);
  check('P2', 'The page is used once; a plain sign-in goes to the dashboard', loc(pbAgain) === '/dashboard', loc(pbAgain));
  const evil = new Client();
  await evil.get('//evil.example.com/steal');
  await evil.get('/%2F%2Fevil.example.com');
  const evilLogin = await logIn(evil, A);
  check('P3', 'Sign-in never sends anyone to another website', /^\/[a-z]/.test(loc(evilLogin)) && !/evil/.test(evilLogin.headers.get('location') || ''), evilLogin.headers.get('location'));
  const adminAsk = new Client();
  await adminAsk.get('/admin/audit');
  const toTrader = await logIn(adminAsk, A);
  check('P4', 'A trader sign-in never returns to an administrator page', loc(toTrader) === '/dashboard', loc(toTrader));

  /* ===================== One user, other's data ====================== */
  section("A trader cannot reach another trader's data");
  await addTxn(a, { amount: '777', note: 'A-secret-note', reference: 'A-REF-1' });
  const aUid = +q1(`select id from users where email='${A}'`);
  const aTxn = +q1(`select id from transactions where user_id=${aUid} order by id desc limit 1`);
  await signUp(b, Bm, 'Sec Trader B');
  const bUid = +q1(`select id from users where email='${Bm}'`);
  const e1 = await b.get(`/transactions/${aTxn}/edit`);
  check('X1', "B opening A's transaction edit page gets 'not found'", e1.status === 404 && !e1.body_.includes('A-secret-note'), `${e1.status}`);
  const bt = await b.token('/transactions');
  await b.post(`/transactions/${aTxn}/update`, { _csrf: bt, category: 'Withdraw', provider: 'MTN Money', amount: '1', occurred_on: today, scope: 'business', is_agent: '0' });
  check('X2', "B cannot change A's transaction", q1(`select concat(amount,category) from transactions where id=${aTxn}`) === '777.00Deposit');
  await b.post(`/transactions/${aTxn}/delete`, { _csrf: bt });
  check('X3', "B cannot delete A's transaction", +q1(`select count(*) from transactions where id=${aTxn}`) === 1);
  const views = await Promise.all(['/transactions?period=all&q=A-secret', '/reports?period=all', '/reports/statement?period=all', '/reports/profit-loss', '/dashboard'].map((p_) => b.get(p_)));
  check('X4', "A's transactions never appear in B's lists, reports or statement", views.every((r) => !r.body_.includes('A-secret-note') && !r.body_.includes('777.00') && !r.body_.includes('A-REF-1')));
  const bpdf = await b.get('/reports/statement/pdf?period=all');
  check('X5', "B's PDF statement has only B's records", bpdf.headers.get('content-type') === 'application/pdf' && !bpdf.body_.includes('A-secret'));
  const tok = JSON.parse((await b.get('/api/csrf')).body_);
  const wrongUser = await b.post('/transactions/sync', { _csrf: tok.token, user_id: String(aUid), client_ref: 'qa-sec-wrong-' + Date.now(), category: 'Deposit', provider: 'Airtel Money', amount: '5', occurred_on: today });
  check('X6', "Offline entries saved under A's account cannot be sent into B's (or A's) account from B's phone", wrongUser.status === 409 && +q1(`select count(*) from transactions where user_id=${aUid}`) === 1);
  const forgedOwner = await b.post('/transactions/sync', { _csrf: tok.token, user_id: String(bUid), client_ref: 'qa-sec-own-' + Date.now(), category: 'Deposit', provider: 'Airtel Money', amount: '6', occurred_on: today, user: String(aUid) });
  check('X7', 'Extra fields cannot move a transaction to another account', forgedOwner.status === 200 && +q1(`select count(*) from transactions where user_id=${aUid}`) === 1);

  /* ========================= Form protection ========================= */
  section('Forms protected against submission from other websites (CSRF)');
  const bCount = () => +q1(`select count(*) from transactions where user_id=${bUid}`);
  const c0 = bCount();
  const noTok = await b.post('/transactions', { category: 'Deposit', provider: 'Airtel Money', amount: '50', occurred_on: today });
  check('C1', 'Adding a transaction without the form token is refused', bCount() === c0 && noTok.status === 302, `${noTok.status} ${loc(noTok)}`);
  const badTok = await b.post('/transactions', { _csrf: 'x'.repeat(64), category: 'Deposit', provider: 'Airtel Money', amount: '50', occurred_on: today });
  check('C2', 'A wrong form token is refused', bCount() === c0);
  const aTok = await a.token('/transactions/create');
  await b.post('/transactions', { _csrf: aTok, category: 'Deposit', provider: 'Airtel Money', amount: '50', occurred_on: today });
  check('C3', "Another person's form token does not work in B's session", bCount() === c0);
  const bTx = (await addTxn(b, { amount: '55' }), +q1(`select id from transactions where user_id=${bUid} order by id desc limit 1`));
  await b.post(`/transactions/${bTx}/delete`, {});
  check('C4', 'Deleting without the form token is refused', +q1(`select count(*) from transactions where id=${bTx}`) === 1);
  const nsync = await b.post('/transactions/sync', { user_id: String(bUid), client_ref: 'qa-sec-nt-' + Date.now(), category: 'Deposit', provider: 'Airtel Money', amount: '5', occurred_on: today });
  check('C5', 'Sending an offline entry without the token is refused (403)', nsync.status === 403 && /csrf/.test(nsync.body_), `${nsync.status}`);
  await b.post('/profile/update', { name: 'Hacked' });
  check('C6', 'Changing the profile without the token is refused', q1(`select name from users where id=${bUid}`) === 'Sec Trader B');
  const bHash = q1(`select password_hash from users where id=${bUid}`);
  await b.post('/profile/password', { current_password: PW, new_password: 'Changed-by-another-site' });
  check('C12', 'Changing the password without the token is refused', q1(`select password_hash from users where id=${bUid}`) === bHash);
  await b.post('/profile/delete', { confirm_delete: '1', delete_password: PW });
  check('C7', 'Deleting the account without the token is refused', +q1(`select count(*) from users where id=${bUid}`) === 1);
  await b.post('/logout', {});
  check('C8', 'Signing someone out from another site does not work', (await b.get('/dashboard')).status === 200);
  await b.post('/transactions/import', { source: 'pdf', 'rows[0][include]': '1', 'rows[0][category]': 'Deposit', 'rows[0][provider]': 'Airtel Money', 'rows[0][amount]': '9', 'rows[0][occurred_on]': today });
  check('C10', 'Importing rows without the token is refused', bCount() === c0 + 1);
  const unlockNoTok = await b.post('/dashboard/unlock', { password: PW });
  check('C11', 'Unlocking dashboard amounts without the token is refused (403)', unlockNoTok.status === 403 && /csrf/.test(unlockNoTok.body_), `${unlockNoTok.status}`);

  /* ======================== Password guessing ======================== */
  section('Password guessing');
  const g = new Client();
  for (let i = 0; i < 5; i++) await logIn(g, A, 'wrong-' + i);
  const sixth = await logIn(g, A, PW);
  check('G1', 'After 5 wrong passwords, signing in to that email is paused, even with the right password', sixth.status === 429 && /paused/.test(sixth.body_), `${sixth.status}`);
  const other = await logIn(new Client(), 'nobody-here@example.test', 'x');
  check('G2', 'Wrong email and wrong password give the same message (does not reveal who has an account)', /Incorrect email or password/.test(other.body_));
  check('G3', 'The password typed is never shown back in the form', !sixth.body_.includes(PW) && !other.body_.includes('value="x"'));
  q(`delete from login_attempts`);
  const ut = await b.token('/dashboard');
  let last;
  for (let i = 0; i < 6; i++) last = await b.post('/dashboard/unlock', { _csrf: ut, password: 'wrong' + i });
  check('G4', 'Guessing the dashboard password is paused after 5 tries too', last.status === 429, `${last.status} ${last.body_.slice(0, 80)}`);
  q(`delete from login_attempts`);
  const noKey = await b.get('/dashboard/amounts');
  const badKey = await b.get('/dashboard/amounts', { 'x-amounts-key': 'guess' });
  check('G5', 'Dashboard amounts are refused until the password is entered in this sign-in (403)', noKey.status === 403 && badKey.status === 403);

  /* ========================= Harmful input =========================== */
  section('Harmful text typed into forms (XSS and SQL injection)');
  const XSS = `<script>window.__xss=1</script><img src=x onerror="window.__xss=2">`;
  await addTxn(b, { amount: '12', note: XSS, reference: `"><svg onload=window.__xss=3>` });
  const pt = await b.token('/profile');
  await b.post('/profile/update', { _csrf: pt, name: `B <b onmouseover=x>${'<script>window.__xss=4</script>'}`, phone: testPhone(), business_name: `<img src=x onerror=window.__xss=5>` });
  const page = await launch(9404);
  await page.send('Network.setCookie', { name: 'bizflow_session', value: b.sid, domain: 'localhost', path: new URL(B).pathname });
  const xssPages = ['/dashboard', '/transactions?period=all', '/reports?period=all', '/reports/statement?period=all', '/profile', '/transactions?q=%3Cscript%3Ewindow.__xss%3D6%3C%2Fscript%3E', '/reports?period=custom&from=%22%3E%3Cscript%3Ewindow.__xss%3D7%3C%2Fscript%3E'];
  const ran = [];
  for (const p_ of xssPages) {
    await page.go(B + p_, 700);
    const v = await page.eval('window.__xss || 0');
    if (v) ran.push(`${p_}: ${v}`);
  }
  check('H1', 'Script code typed into notes, references and the profile is shown as text, never run', ran.length === 0, ran.join(', '));
  await page.go(B + '/reports/statement?period=all', 500);
  check('H2', 'The typed text is still visible as plain text (Statement)', (await page.eval('document.body.innerText')).includes('<script>window.__xss=1</script>'));
  const extUrls = new Set();
  page.send('Network.enable');
  page.l.push({ m: 'never', f: () => {} });
  page.ws.addEventListener('message', (ev) => { const m = JSON.parse(ev.data); if (m.method === 'Network.requestWillBeSent') { const u = new URL(m.params.request.url); if (!['localhost', '127.0.0.1'].includes(u.hostname) && u.protocol.startsWith('http')) extUrls.add(u.host); } });
  for (const p_ of ['/dashboard', '/transactions', '/transactions/upload-photos', '/reports', '/marketing', '/profile']) await page.go(B + p_, 800);
  await page.send('Network.clearBrowserCookies');
  for (const p_ of ['/', '/login', '/register', '/privacy']) await page.go(B + p_, 800);
  check('H3', 'No page contacts any other website (no trackers, fonts or libraries from outside)', extUrls.size === 0, [...extUrls].join(', '));
  page.close();

  const all0 = +q1('select count(*) from transactions');
  const sqli = await b.get(`/transactions?period=all&q=${encodeURIComponent("' OR 1=1 -- ")}`);
  check('Q1', 'Search text like \' OR 1=1 -- does not show other people\'s records', !sqli.body_.includes('A-secret-note') && sqli.status === 200);
  const sqli2 = await b.get(`/transactions?from=${encodeURIComponent("2026-01-01' OR '1'='1")}&provider=${encodeURIComponent("x' OR '1'='1")}`);
  check('Q2', 'SQL-like text in filters is treated as plain text', sqli2.status === 200 && !sqli2.body_.includes('A-secret-note'));
  const sqli3 = await logIn(new Client(), "' OR '1'='1' -- @x.com", "' OR '1'='1");
  check('Q3', 'SQL-like text in the login form does not sign anyone in', sqli3.status !== 302 || !loc(sqli3).startsWith('/dashboard'));
  q(`delete from login_attempts`);
  check('Q4', 'No records were added or removed by these attempts', +q1('select count(*) from transactions') === all0);

  /* ====================== Server checks the data ===================== */
  section('The server checks every value (cannot be tricked from the phone)');
  const s = JSON.parse((await b.get('/api/csrf')).body_);
  const send = (f) => b.post('/transactions/sync', { _csrf: s.token, user_id: String(bUid), client_ref: 'qa-sec-' + crypto.randomBytes(6).toString('hex'), category: 'Deposit', provider: 'Airtel Money', amount: '10', occurred_on: today, scope: 'business', is_agent: '0', ...f });
  const neg = await send({ amount: '-50' }); const huge = await send({ amount: '1e12' }); const fut = await send({ occurred_on: '2099-01-01' });
  const op = await send({ category: 'Steal' }); const prov = await send({ provider: 'Fake Bank' });
  check('V1', 'Negative, huge, future-dated, unknown type or unknown network entries are refused', [neg, huge, fut, op, prov].every((r) => r.status === 422), [neg, huge, fut, op, prov].map((r) => r.status).join(','));
  const forged = await send({ category: 'Send', amount: '1000', type: 'income', fee: '0', user_id: String(bUid) });
  const fRow = q(`select type, fee from transactions where id=${JSON.parse(forged.body_).id}`)[0];
  check('V2', 'Money direction and network fee are always worked out by the server, not taken from the phone', fRow[0] === 'expense' && +fRow[1] > 0, fRow.join(','));
  const longNote = await send({ note: 'x'.repeat(5000) });
  check('V3', 'Over-long text is refused', longNote.status === 422);
  const it = await b.token('/transactions/upload-pdf');
  const c1 = bCount();
  await b.post('/transactions/import', { _csrf: it, source: 'pdf',
    'rows[0][include]': '1', 'rows[0][category]': 'Deposit', 'rows[0][provider]': 'Airtel Money', 'rows[0][amount]': '15', 'rows[0][occurred_on]': today, 'rows[0][type]': 'expense', 'rows[0][fee]': '999',
    'rows[1][include]': '1', 'rows[1][category]': 'Hack', 'rows[1][provider]': 'Airtel Money', 'rows[1][amount]': '15', 'rows[1][occurred_on]': today,
    'rows[2][include]': '1', 'rows[2][category]': 'Deposit', 'rows[2][provider]': 'Airtel Money', 'rows[2][amount]': '-5', 'rows[2][occurred_on]': today });
  const imp = q(`select type, fee from transactions where user_id=${bUid} order by id desc limit 1`)[0];
  check('V4', 'Imported rows are checked one by one: bad rows skipped, fee and direction recalculated', bCount() === c1 + 1 && imp[0] === 'income' && +imp[1] === 0, `${bCount() - c1} saved, ${imp.join(',')}`);

  /* ======================= Errors and odd input ====================== */
  section('Errors do not reveal how BizFlow is built');
  const odd = await Promise.all(['/transactions?from[]=x&q[]=y&page[]=2', '/reports?period[]=all&from[]=1', '/reports/profit-loss?month[]=2026-01', '/transactions/abc/edit', '/transactions/999999999/edit'].map((p_) => b.get(p_)));
  const leaks = odd.filter((r) => r.status >= 500 || /Fatal error|Warning:|Notice:|Stack trace|\.php on line|C:\\|xampp|PDOException|SQLSTATE/i.test(r.body_));
  check('E1', 'Odd addresses (lists instead of values, unknown ids) give a normal page or "not found", never a crash or code details', leaks.length === 0, odd.map((r) => r.status).join(','));
  const nf = await anon.get('/no-such-page');
  check('E2', 'The "not found" page shows no technical details', nf.status === 404 && !/xampp|\.php|Stack/i.test(nf.body_));
  // Ask Apache as if the request came to the school server's address. A
  // temporary page reports the setting, then is removed straight away.
  const probe = path.join(APP, '_qa_debug_probe.php');
  fs.writeFileSync(probe, "<?php require __DIR__ . '/app/bootstrap.php'; echo 'display_errors=' . ini_get('display_errors');");
  let shown = '';
  try {
    // fetch() ignores a custom Host header, so use a plain HTTP request.
    const u = new URL(B + '/_qa_debug_probe.php');
    shown = await new Promise((ok, no) => http.get({ host: '127.0.0.1', port: u.port || 80, path: u.pathname, headers: { host: 'bizflow.school.example' } }, (res) => { let d = ''; res.on('data', (c) => d += c); res.on('end', () => ok(d)); }).on('error', no));
  } finally { fs.rmSync(probe, { force: true }); }
  const local = await (await fetch(B + '/_qa_debug_probe.php')).status;
  check('E3', 'On a real server (not this computer) error details are hidden from visitors by default', /display_errors=(0|)$/.test(shown.trim()) && local === 404, `${shown.trim()} (probe removed: ${local === 404})`);

  /* ===================== Files and server headers ==================== */
  section('Blocked files and security headers');
  const blocked = ['/app/Auth.php', '/app/vendor/dompdf/autoload.inc.php', '/config/config.php', '/database/schema.sql', '/bin/setup.php', '/bin/demo-account.json', '/tests/e2e/main.mjs', '/tests/e2e/output/results-main.json', '/README.md', '/docs/phase-9a-test-report.md', '/.htaccess', '/.gitignore', '/.git/config', '/.git/HEAD', '/marketing-photos-original/README.md', '/views/layout.php', '/assets/img/',
    '/vendor/autoload.php', '/vendor/composer/installed.json', '/composer.json', '/qa-probe.cookies', '/qa-probe.headers', '/qa-probe.html', '/qa-probe.txt'];
  // Loose files like saved cookie or page dumps must never be served.
  const probes = ['qa-probe.cookies', 'qa-probe.headers', 'qa-probe.html', 'qa-probe.txt'].map((n) => path.join(APP, n));
  for (const p_ of probes) fs.writeFileSync(p_, 'bizflow_session=probe');
  const open_ = [];
  for (const f of blocked) { const r = await anon.get(f); if (r.status === 200 && r.body_.length > 0 && !/<title>[^<]*Not found/i.test(r.body_)) open_.push(`${f} ${r.status}`); }
  for (const p_ of probes) fs.rmSync(p_, { force: true });
  check('B1', 'Program code, settings, database layout, tests, notes, libraries, loose pages or cookie dumps and folder listings cannot be downloaded', open_.length === 0, open_.join(', '));
  // The browser-side readers and fonts must stay downloadable.
  const needed = ['/assets/vendor/pdfjs/pdf.min.js', '/assets/vendor/tesseract/tesseract.min.js', '/assets/vendor/tesseract/VERSIONS.txt', '/assets/fonts/OFL.txt', '/sw.js'];
  const shut = [];
  for (const f of needed) { const r = await anon.get(f); if (r.status !== 200) shut.push(`${f} ${r.status}`); }
  check('B1b', 'The picture and PDF readers, fonts and offline helper are still served', shut.length === 0, shut.join(', '));
  const hc = await anon.get('/api/health');
  check('B1c', 'The public health check says only whether BizFlow works (no PHP version or error details)', hc.status === 200 && /"status":"ok"/.test(hc.body_) && !/php|version|error|PHP_|\d+\.\d+\.\d+/i.test(hc.body_), hc.body_);
  const hp = await b.get('/dashboard');
  const h = (n) => hp.headers.get(n) || '';
  check('B2', 'Pages tell the browser not to guess file types (nosniff)', /nosniff/i.test(h('x-content-type-options')));
  check('B3', 'BizFlow cannot be shown inside another website (stops click-jacking)', /SAMEORIGIN|DENY/i.test(h('x-frame-options')) || /frame-ancestors/.test(h('content-security-policy')));
  check('B4', 'Pages with money figures are not stored by the browser or shared caches', /no-store|no-cache/i.test(h('cache-control')), h('cache-control'));
  check('B5', 'Referrer is kept inside BizFlow', /same-origin|strict-origin/i.test(h('referrer-policy')));
  check('B6', 'A Content Security Policy limits where scripts and files may load from', /default-src 'self'/.test(h('content-security-policy')) && /object-src 'none'/.test(h('content-security-policy')), h('content-security-policy').slice(0, 120));
  check('B7', 'Camera, microphone and location access are switched off for the site', /camera=\(\)/.test(h('permissions-policy')) && /geolocation=\(\)/.test(h('permissions-policy')), h('permissions-policy'));
  const pdfH = await b.get('/reports/pdf');
  check('B8', 'PDF downloads are never cached', /no-store/.test(pdfH.headers.get('cache-control') || ''));
  const pdfjsCfg = fs.readFileSync(path.join(APP, 'assets/js/pdf-import.js'), 'utf8');
  check('B9', 'PDF reader cannot run code hidden in a PDF (pdf.js isEvalSupported off; CVE-2024-4367)', /isEvalSupported:\s*false/.test(pdfjsCfg));

  /* ======================== Idle sign-out ============================= */
  section('Signing out when the phone is left');
  const idle = new Client(); await logIn(idle, A);
  const sf = path.join(SESS_DIR, 'sess_' + idle.sid);
  const fresh = (await idle.get('/dashboard')).status;
  if (fs.existsSync(sf)) {
    const data = fs.readFileSync(sf, 'utf8');
    fs.writeFileSync(sf, data.replace(/last_seen\|i:\d+;/, `last_seen|i:${Math.floor(Date.now() / 1000) - 3 * 3600};`));
  }
  const stale = await idle.get('/dashboard');
  check('I1', 'After 2 hours without use, BizFlow asks to sign in again', fresh === 200 && stale.status === 302 && loc(stale).startsWith('/login'), `${fresh} then ${stale.status} ${loc(stale)}`);

  /* ======================= Account deletion ========================== */
  section('Deleting an account');
  const dt = await b.token('/profile');
  await b.post('/profile/delete', { _csrf: dt, confirm_delete: '1', delete_password: PW });
  check('D1', 'Deleting the account removes the account and every transaction', +q1(`select count(*) from users where id=${bUid}`) === 0 && +q1(`select count(*) from transactions where user_id=${bUid}`) === 0);
  const ghost = await b.get('/dashboard');
  check('D2', 'The deleted account\'s session no longer opens anything', ghost.status === 302 && loc(ghost).startsWith('/login'));
} catch (e) {
  check('ZX', 'Security test finished without crashing', false, e.stack);
} finally {
  cleanup();
  saveResults(path.join(OUT, 'results-security.json'));
  console.log(`\n${results.filter((r) => r.pass).length} of ${results.length} checks passed`);
}
