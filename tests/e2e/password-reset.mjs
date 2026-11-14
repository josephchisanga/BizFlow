// Forgot password with a 4-digit code by email or SMS: the mail sender against a local
// SMTP server (STARTTLS, SSL, certificate checks, refused logins, server
// down), then the whole journey in Chrome with BizFlow on PHP's built-in
// server sending real SMTP. Creates a test account and deletes it at the end.
import { spawn, execFile } from 'node:child_process'; import { promisify } from 'node:util';
import fs from 'node:fs'; import path from 'node:path'; import crypto from 'node:crypto';
import { HERE, OUT, APP, PHP, sleep, q, q1, section, check, saveResults, launch, results, signUpUI, smsCode, testPhone } from './lib.mjs';
import { startSink, makeCert } from './smtp-sink.mjs';

const run = promisify(execFile);
const EMAIL = 'qa-reset@example.test';
const PW = 'Reset9-' + crypto.randomBytes(5).toString('hex');
const cleanup = () => q(`delete from users where email like 'qa-reset%@example.test'; delete from login_attempts where email='${EMAIL}';`);
cleanup();
const cert = makeCert();
const mailEnv = (port, extra = {}) => ({ MAIL_DRIVER: 'smtp', MAIL_HOST: '127.0.0.1', MAIL_PORT: String(port), MAIL_ENCRYPTION: 'tls', MAIL_VERIFY_PEER: 'false',
  MAIL_USERNAME: 'bizflow@test.local', MAIL_PASSWORD: 'test-pass', MAIL_FROM_ADDRESS: 'bizflow@test.local', MAIL_FROM_NAME: 'BizFlow', ...extra });
const sendTest = async (env) => { try { const r = await run(PHP, [path.join(APP, 'bin/send-test-email.php'), 'trader@example.test'], { env: { ...process.env, ...env, BIZFLOW_TEST: '1' }, cwd: APP, timeout: 40000 }); return { ok: true, out: r.stdout }; } catch (e) { return { ok: false, out: (e.stdout || '') + (e.stderr || '') }; } };

let server = null, page = null; const sinks = [];
try {
  /* ====================== The mail sender (SMTP) ====================== */
  section('Sending email (SMTP)');
  const s1 = await startSink({ cert }); sinks.push(s1);
  const a = await sendTest(mailEnv(s1.port));
  const m1 = s1.last();
  check('M1', 'Sends through an SMTP server, upgrading to an encrypted connection (STARTTLS) before logging in',
    a.ok && s1.messages.length === 1 && s1.messages[0].secure && s1.messages[0].authed && s1.log.indexOf('C: STARTTLS') < s1.log.findIndex((l) => l === 'C: ***'), a.out.trim().split('\n').pop());
  check('M2', 'The email arrives intact: sender name, recipient, subject and text', m1 && /BizFlow <bizflow@test\.local>/.test(m1.from) && /trader@example\.test/.test(m1.to) && m1.subject === 'BizFlow test email' && /password-reset emails will work/.test(m1.text));
  check('M3', 'The mail password never appears in what is sent or logged', !s1.log.join('\n').includes('test-pass') && !a.out.includes('test-pass'));
  const b = await sendTest(mailEnv(s1.port, { MAIL_VERIFY_PEER: 'true' }));
  check('M4', "With certificate checks on (the default), an untrusted server certificate is refused", !b.ok && /certificate|TLS/i.test(b.out) && s1.messages.length === 1, b.out.trim().split('\n').pop());
  const s2 = await startSink({ cert, starttls: false }); sinks.push(s2);
  const c = await sendTest(mailEnv(s2.port));
  check('M5', 'A server that cannot encrypt is refused before the login is sent', !c.ok && /STARTTLS/.test(c.out) && !s2.log.some((l) => l === 'C: ***') && s2.messages.length === 0, c.out.trim().split('\n').pop());
  const s3 = await startSink({ cert, rejectAuth: true }); sinks.push(s3);
  const d = await sendTest(mailEnv(s3.port));
  check('M6', 'A wrong mail login gives a clear error, nothing is sent', !d.ok && /535|could not authenticate/i.test(d.out) && s3.messages.length === 0, d.out.trim().split('\n').pop());
  const s4 = await startSink({ cert, implicitTls: true }); sinks.push(s4);
  const e = await sendTest(mailEnv(s4.port, { MAIL_ENCRYPTION: 'ssl' }));
  check('M7', 'Also works with SSL from the start (port 465 style)', e.ok && s4.messages.length === 1 && s4.messages[0].secure, e.out.trim().split('\n').pop());
  const f = await sendTest(mailEnv(1, {}));
  check('M8', 'If the mail server cannot be reached, it says so (no crash)', !f.ok && /Could not connect/.test(f.out), f.out.trim().split('\n').pop());
  const g = await sendTest({ MAIL_DRIVER: 'smtp', MAIL_HOST: '' });
  check('M9', 'Without mail settings it says email is not set up', !g.ok && /not set up/.test(g.out));

  /* ==================== The whole journey in Chrome ==================== */
  section('Forgot password: the whole journey');
  const sink = await startSink({ cert }); sinks.push(sink);
  const B = 'http://127.0.0.1:8766';
  const startServer = async (env) => {
    server = spawn(PHP, ['-S', '127.0.0.1:8766', path.join(HERE, 'router.php')], { cwd: APP, stdio: 'ignore', env: { ...process.env, ...env, BIZFLOW_TEST: '1' } });
    for (let i = 0; i < 40; i++) { try { await fetch(B + '/api/health'); return; } catch {} await sleep(250); }
  };
  await startServer(mailEnv(sink.port));
  page = await launch(9411);
  const p = page;
  await p.size(390, 800, true);
  // A test account, made through the normal sign-up page.
  await signUpUI(p, 'Reset Trader', EMAIL, PW, { base: B });
  const uid = +q1(`select id from users where email='${EMAIL}'`);
  q(`update users set email_verified_at=now() where id=${uid}`);
  await p.go(B + '/forgot-password');
  check('F0', 'A signed-in user is sent to the dashboard instead', (await p.path()) === '/dashboard');
  await p.nav("document.getElementById('logout-form').requestSubmit()"); await sleep(500);

  await p.go(B + '/login');
  await p.nav("document.querySelector('a[href$=\"/forgot-password\"]').click()");
  check('F1', 'Log in page links to "Forgot your password?"', (await p.path()) === '/forgot-password' && /Forgot your password\?/.test(await p.text()));
  const askCode = (email) => p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${email}'; f.submit(); })()`, 900);
  await askCode('not-an-email');
  check('F2', 'A badly typed email is pointed out', /valid email/i.test(await p.text()) && (await p.path()) === '/forgot-password');

  // Unknown email: the same message, no email sent.
  const before = sink.messages.length;
  await askCode('nobody-here@example.test');
  const unknownMsg = await p.flash();
  check('F3', 'An email with no account gets the same answer and no email is sent', (await p.path()) === '/reset-password' && /If an account uses that email/.test(unknownMsg) && sink.messages.length === before, unknownMsg);
  await p.nav(`(() => { const f = document.querySelector('form[action$="/reset-password"]'); f.querySelector('#code').value = '1234'; f.submit(); })()`, 700);
  const unknownWrong = await p.eval("(document.querySelector('.field__error')||{}).textContent||''");
  await p.send('Network.clearBrowserCookies');

  // Known email: a code arrives.
  await p.go(B + '/forgot-password');
  await askCode(EMAIL.toUpperCase());
  for (let i = 0; i < 20 && sink.messages.length === before; i++) await sleep(250);
  const knownMsg = await p.flash();
  const mail = sink.last();
  const code = (mail && mail.text.match(/\b(\d{4})\b/) || [])[1];
  check('F4', 'For a real account a code email arrives (email matched whatever the capitals)', sink.messages.length === before + 1 && mail.subject === 'Your BizFlow password reset code' && /qa-reset@example\.test/i.test(mail.to) && !!code, mail && mail.subject);
  check('F5', 'The page shows the same message as for an unknown email (no hint who has an account)', knownMsg === unknownMsg);
  check('F6', 'The page shows where it went without the full address', /q•••@example\.test/.test(await p.text()));
  check('F7', 'The email has the code, how long it works, and a warning if it was not you', /10 minutes/.test(mail.text) && /only once/.test(mail.text) && /did not ask/.test(mail.text) && mail.html.includes(code));
  const row = q(`select code_hash, attempts, timestampdiff(minute, created_at, expires_at), used_at is null from transactions_dummy`.replace('transactions_dummy', 'password_resets') + ` where user_id=${uid} order by id desc limit 1`)[0];
  check('F8', 'Only a hash of the code is stored, valid for 10 minutes', row && row[0].startsWith('$2y$') && !row[0].includes(code) && +row[2] === 10 && row[3] === '1', row && row.slice(1).join(','));

  const enter = (c) => p.nav(`(() => { const f = document.querySelector('form[action$="/reset-password"]'); f.querySelector('#code').value = '${c}'; f.submit(); })()`, 700);
  const err = () => p.eval("(document.querySelector('.field__error')||{}).textContent||''");
  await enter('12a');
  check('F9', 'Letters or the wrong length are refused without using up a try', /Enter the 4-digit code/.test(await err()) && +q1(`select attempts from password_resets where user_id=${uid} order by id desc limit 1`) === 0);
  const wrong = code === '0000' ? '1111' : '0000';
  await enter(wrong);
  const knownWrong = await err();
  check('F10', 'A wrong code says how many tries are left', /not right\. You have 4 tries left/.test(knownWrong), knownWrong);
  check('F11', 'Unknown and real accounts give the same "wrong code" message', unknownWrong === knownWrong, `${unknownWrong} | ${knownWrong}`);
  await p.nav("document.getElementById('resend').disabled = false; document.getElementById('resend').click()", 700);
  check('F12', 'Asking for another code within a minute is refused, with the wait shown', /Please wait \d+ seconds/.test(await p.flash()) && sink.messages.length === before + 1);
  for (let i = 0; i < 3; i++) await enter(wrong);
  await enter(wrong);
  check('F13', 'After 5 wrong tries the code stops working', /Too many wrong codes/.test(await err()) && q1(`select used_at is not null from password_resets where user_id=${uid} order by id desc limit 1`) === '1');
  await enter(code);
  check('F14', 'Even the right code is refused once it has been stopped', /expired or has already been used/.test(await err()));

  // A new code (new browser session; move the last request back past the one-minute wait).
  q(`update password_resets set created_at = created_at - interval 2 minute where user_id=${uid}`);
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password'); await askCode(EMAIL);
  for (let i = 0; i < 20 && sink.messages.length === before + 1; i++) await sleep(250);
  const code2 = (sink.last().text.match(/\b(\d{4})\b/) || [])[1];
  check('F15', 'A new code can be asked for, and only the newest code works', sink.messages.length === before + 2 && +q1(`select count(*) from password_resets where user_id=${uid} and used_at is null`) === 1);
  // Expired code.
  q(`update password_resets set expires_at = now() - interval 1 second where user_id=${uid} and used_at is null`);
  await enter(code2);
  check('F16', 'An expired code is refused', /expired or has already been used/.test(await err()));

  // Third code: the right code works once.
  q(`update password_resets set created_at = created_at - interval 2 minute where user_id=${uid}`);
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password'); await askCode(EMAIL);
  for (let i = 0; i < 20 && sink.messages.length === before + 2; i++) await sleep(250);
  const code3 = (sink.last().text.match(/\b(\d{4})\b/) || [])[1];
  await p.go(B + '/reset-password/new');
  check('F17', 'The new-password page cannot be opened before the right code', (await p.path()) === '/forgot-password');
  await p.go(B + '/reset-password'); await enter(code3);
  check('F18', 'The right code opens "Choose a new password"', (await p.path()) === '/reset-password/new' && /Choose a new password/.test(await p.text()));
  check('F19', 'The code is used up at once (works only once)', q1(`select used_at is not null from password_resets where user_id=${uid} order by id desc limit 1`) === '1');
  const setPw = (a1, a2) => p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#password').value = ${JSON.stringify(a1)}; f.querySelector('#password_confirm').value = ${JSON.stringify(a2)}; f.submit(); })()`, 900);
  await setPw('short', 'short');
  check('F20', 'A new password under 8 characters is refused', /at least 8/.test(await p.text()));
  await setPw('NewPassword-1', 'NewPassword-2');
  check('F21', 'Two different passwords are refused', /do not match/.test(await p.text()));
  q(`insert into login_attempts (email) values ('${EMAIL}'),('${EMAIL}'),('${EMAIL}'),('${EMAIL}'),('${EMAIL}')`);
  const NEW = PW + '-new';
  const nMsgs = sink.messages.length;
  await setPw(NEW, NEW);
  for (let i = 0; i < 20 && sink.messages.length === nMsgs; i++) await sleep(250);
  check('F22', 'Saving the new password returns to Log in with a confirmation', (await p.path()) === '/login' && /password has been changed/i.test(await p.flash()));
  check('F23', 'A "your password was changed" email is sent', sink.messages.length === nMsgs + 1 && sink.last().subject === 'Your BizFlow password was changed');
  check('F24', 'The sign-in pause for that email is lifted', +q1(`select count(*) from login_attempts where email='${EMAIL}'`) === 0);
  await p.go(B + '/reset-password/new');
  check('F25', 'The reset cannot be used a second time', (await p.path()) === '/forgot-password');
  const signIn = async (pw) => { await p.go(B + '/login'); await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = ${JSON.stringify(pw)}; f.submit(); })()`); return p.path(); };
  check('F26', 'The old password no longer works', (await signIn(PW)).startsWith('/login'));
  check('F27', 'The new password works', (await signIn(NEW)) === '/dashboard');
  await p.nav("document.getElementById('logout-form').requestSubmit()"); await sleep(400);

  // The same journey by SMS, with the mobile number on the account (texts go to storage/sms.log).
  const PHONE = q1(`select phone from users where id=${uid}`);
  const LOCAL = '0' + PHONE.slice(4);   // +260971234567 -> 0971234567, as a trader types it
  const smsCount = (num) => { const f = path.join(APP, 'storage/sms.log'); return fs.existsSync(f) ? fs.readFileSync(f, 'utf8').split('To: ' + num + '\n').length - 1 : 0; };
  const askText = (num) => p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('input[name=method][value=phone]').click(); f.querySelector('#phone').value = '${num}'; f.submit(); })()`, 900);
  q(`delete from password_resets where user_id=${uid}`);
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password');
  const shown = () => p.eval("[...document.querySelectorAll('[data-for]')].filter(b => !b.hidden).map(b => b.dataset.for).join(',')");
  const first = await shown();
  await p.eval("document.querySelector('input[name=method][value=phone]').click()");
  check('S1', 'Forgot password offers email or SMS, and shows only the box for the chosen way', await p.eval("document.querySelectorAll('input[name=method]:not([disabled])').length") === 2 && first === 'email' && (await shown()) === 'phone', `${first} then ${await shown()}`);
  await askText('12345');
  check('S2', 'A number that is not a mobile number is pointed out', /Enter a mobile number/.test(await p.text()) && (await p.path()) === '/forgot-password');
  let other = testPhone(); while (other === PHONE) other = testPhone();
  await askText('0' + other.slice(4));
  const unknownText = await p.flash();
  check('S3', 'A number with no account gets the same kind of answer, and no text is sent', (await p.path()) === '/reset-password' && /If an account uses that number, we have texted it/.test(unknownText) && smsCount(other) === 0 && +q1(`select count(*) from password_resets where user_id=${uid}`) === 0, unknownText);
  await p.send('Network.clearBrowserCookies');
  const sms0 = smsCount(PHONE);
  await p.go(B + '/forgot-password'); await askText(LOCAL);
  const knownText = await p.flash();
  const textCode = smsCode(PHONE);
  check('S4', 'For the number on an account a code is texted (typed as 097..., matched to +260...)', smsCount(PHONE) === sms0 + 1 && /^\d{4}$/.test(textCode) && +q1(`select count(*) from password_resets where user_id=${uid} and used_at is null`) === 1, textCode);
  check('S5', 'The page shows the same message as for an unknown number (no hint who has an account)', knownText === unknownText);
  const pageText = await p.text();
  check('S6', 'The page shows where the text went without the full number', pageText.includes(PHONE.slice(0, 4) + ' ' + PHONE.slice(4, 6) + '•') && !pageText.includes(PHONE) && !pageText.includes(LOCAL));
  const smsLog = fs.readFileSync(path.join(APP, 'storage/sms.log'), 'utf8').split(/^=== .* ===$/m).filter((m) => m.includes('To: ' + PHONE + '\n')).pop();
  check('S7', 'The text says it is a password reset code, how long it works, and not to share it', /password reset code is \d{4}/.test(smsLog) && /10 minutes/.test(smsLog) && /Do not share/.test(smsLog));
  await enter(textCode);
  check('S8', 'The texted code opens "Choose a new password"', (await p.path()) === '/reset-password/new');
  const NEW2 = PW + '-sms';
  await setPw(NEW2, NEW2);
  check('S9', 'The new password set after a texted code works', (await p.path()) === '/login' && (await signIn(NEW2)) === '/dashboard');

  // Profile: numbers are saved as +260..., and one number belongs to one account.
  const twin = testPhone();
  q(`insert into users (name, email, phone, password_hash) values ('Reset Twin', 'qa-reset-twin@example.test', '${twin}', 'x')`);
  const saveProfilePhone = (num) => p.nav(`(() => { const f = document.getElementById('name').form; f.querySelector('#phone').value = '${num}'; f.submit(); })()`, 800);
  await p.go(B + '/profile'); await saveProfilePhone('0' + twin.slice(4));
  check('S10', 'Profile refuses a mobile number another account already uses', /Another account already uses this mobile number/.test(await p.text()) && q1(`select phone from users where id=${uid}`) === PHONE);
  await p.go(B + '/profile'); await saveProfilePhone(LOCAL.slice(0, 4) + ' ' + LOCAL.slice(4, 7) + ' ' + LOCAL.slice(7));
  check('S11', 'Profile saves a number typed with spaces in the +260 form', /updated/.test(await p.flash()) && q1(`select phone from users where id=${uid}`) === PHONE);
  await p.go(B + '/profile'); await saveProfilePhone('123');
  check('S12', 'Profile refuses something that is not a mobile number', /Enter a mobile number/.test(await p.text()) && q1(`select phone from users where id=${uid}`) === PHONE);
  await p.nav("document.getElementById('logout-form').requestSubmit()"); await sleep(400);

  // Sign-up: a number already on an account is refused.
  await p.send('Network.clearBrowserCookies');
  await signUpUI(p, 'Reset Copy', 'qa-reset-copy@example.test', PW, { base: B, phone: twin });
  check('S13', 'Sign-up refuses a mobile number another account already uses', (await p.path()) === '/register/contact' && /An account with this phone number already exists/.test(await p.text()) && +q1(`select count(*) from users where email='qa-reset-copy@example.test'`) === 0);

  // A number saved on two accounts (from before this rule): no code is texted.
  q(`update users set phone='${LOCAL}' where email='qa-reset-twin@example.test'`);
  q(`delete from password_resets where user_id=${uid}`);
  await p.send('Network.clearBrowserCookies');
  const sms1 = smsCount(PHONE);
  await p.go(B + '/forgot-password'); await askText(LOCAL);
  check('S14', 'A number shared by two accounts gets no code (same message shown)', smsCount(PHONE) === sms1 && /If an account uses that number/.test(await p.flash()));
  q(`delete from users where email='qa-reset-twin@example.test'`);

  // Limits: at most 3 codes an hour per account.
  q(`delete from password_resets where user_id=${uid}`);
  const n0 = sink.messages.length;
  for (let i = 0; i < 4; i++) {
    q(`update password_resets set created_at = created_at - interval 70 second where user_id=${uid}`);
    await p.send('Network.clearBrowserCookies');
    await p.go(B + '/forgot-password'); await askCode(EMAIL); await sleep(500);
  }
  check('F28', 'At most 3 codes an hour are emailed for one account (the 4th request sends nothing)', sink.messages.length === n0 + 3, `${sink.messages.length - n0} emails`);
  check('F29', 'The 4th request still shows the same message (no hint)', /If an account uses that email/.test(await p.flash()));

  // After 15 wrong tries in a day, no new codes are sent for that account.
  q(`delete from password_resets where user_id=${uid}`);
  q(`insert into password_resets (user_id, code_hash, attempts, expires_at, used_at) values (${uid}, 'x', 5, now(), now()), (${uid}, 'x', 5, now(), now()), (${uid}, 'x', 5, now(), now())`);
  q(`update password_resets set created_at = created_at - interval 2 hour where user_id=${uid}`);
  const n1 = sink.messages.length;
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password'); await askCode(EMAIL); await sleep(500);
  check('F28b', 'After 15 wrong code tries in a day, no new code is emailed (same message shown)', sink.messages.length === n1 && /If an account uses that email/.test(await p.flash()));
  const n0b = sink.messages.length;

  // Form protection.
  const res = await fetch(B + '/forgot-password', { method: 'POST', redirect: 'manual', body: new URLSearchParams({ email: EMAIL }), headers: { 'content-type': 'application/x-www-form-urlencoded' } });
  check('F30', 'Requests without the form token are refused', res.status === 302 && sink.messages.length === n0b);

  // Mail server down: a clear message, and no working code is left behind.
  q(`delete from password_resets where user_id=${uid}`);
  await sink.close(); sinks.splice(sinks.indexOf(sink), 1);
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password'); await askCode(EMAIL);
  check('F31', 'If the email cannot be sent, the page says so and no code stays usable', /could not send the email/.test(await p.flash()) && +q1(`select count(*) from password_resets where user_id=${uid} and used_at is null`) === 0);

  // On a real server with no mail set up, the feature says it is unavailable.
  server.kill(); await sleep(800);
  await startServer({ MAIL_DRIVER: 'log', APP_DEBUG: 'false' });
  await p.send('Network.clearBrowserCookies');
  await p.go(B + '/forgot-password');
  check('F32', 'With no mail settings on a real server, the page says email reset is unavailable and who to ask', /not available right now/.test(await p.text()) && !(await p.eval("!!document.querySelector('#email')")));

  // Deleting the account removes its codes.
  q(`insert into password_resets (user_id, code_hash, expires_at) values (${uid}, 'x', now())`);
  q(`delete from users where id=${uid}`);
  check('F33', "Deleting an account deletes its reset codes", +q1(`select count(*) from password_resets where user_id=${uid}`) === 0);
  check('F34', 'No browser errors during the journey', page.takeErrors().length === 0, (page.lastErrors || []).join(' | '));
} catch (err) {
  check('FX', 'Password-reset test finished without crashing', false, err.stack);
} finally {
  if (page) page.close();
  if (server) server.kill();
  for (const s of sinks) await s.close();
  cleanup();
  saveResults(path.join(OUT, 'results-password-reset.json'));
  console.log(`\n${results.filter((r) => r.pass).length} of ${results.length} checks passed`);
  process.exit(0);
}
