// Phase 9a end-to-end tests (everything except offline sync): accounts,
// dashboard, transactions, imports, reports and PDFs, marketing, profile,
// phone sizes. Every action goes through the real pages in headless Chrome;
// figures are checked against the database.
import fs from 'node:fs'; import path from 'node:path'; import crypto from 'node:crypto'; import { execFileSync } from 'node:child_process';
import { FIX, OUT, APP, PHP, B, sleep, q, q1, section, check, saveResults, launch, kw, results, smsCode, testPhone, signUpUI } from './lib.mjs';
const PW = 'Qa9-' + crypto.randomBytes(6).toString('hex');
const EMAIL = 'qa-phase9@example.test';
const EMAIL2 = 'qa-phase9-delete@example.test';
fs.writeFileSync(path.join(OUT, 'account.json'), JSON.stringify({ EMAIL, EMAIL2, PW }));
const before = { users: +q1('select count(*) from users'), txns: +q1('select count(*) from transactions') };
q(`delete t from transactions t join users u on u.id=t.user_id where u.email in ('${EMAIL}','${EMAIL2}'); delete from users where email in ('${EMAIL}','${EMAIL2}'); delete from login_attempts;`);

const p = await launch(9401);
const uid = () => +q1(`select id from users where email='${EMAIL}'`);
const today = new Date(); const pad = (n) => String(n).padStart(2, '0');
const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const TODAY = ymd(today); const YM = TODAY.slice(0, 7);

try {
  await p.size(1366, 768);

  /* ============================ Public pages ============================ */
  section('Public pages');
  await p.go(B + '/');
  check('P1', 'Landing page loads with title and slideshow', /BizFlow/.test(await p.eval('document.title')) && (await p.eval("document.querySelectorAll('.hero-slide').length")) === 3);
  check('P2', 'Landing has exactly one Sign up and one Log in', (await p.eval("[...document.querySelectorAll('a')].filter(a => a.textContent.trim() === 'Sign up').length")) === 1 && (await p.eval("[...document.querySelectorAll('a')].filter(a => a.textContent.trim() === 'Log in').length")) === 1);
  check('P3', 'Footer shows project, developer, email link and copyright', await p.eval(`(() => { const f = document.querySelector('.site-footer'); const t = f.innerText;
    return /BizFlow/.test(t) && /Developed by Joseph Chisanga/.test(t) && /© 2026\\. All rights reserved\\./.test(t) && !!f.querySelector('a[href="mailto:josephchisanga72@gmail.com"]'); })()`));
  await p.eval("document.querySelector('.hero__nav--next').click()"); await sleep(1500);
  check('P4', 'Slideshow arrow moves to the next slide', (await p.eval("[...document.querySelectorAll('.hero-slide')].findIndex(s => s.classList.contains('is-active'))")) === 1);
  const howImgs = await p.eval("Promise.all([...document.querySelectorAll('.how-card__shot')].map(i => (i.loading = 'eager', i.decode().then(() => i.naturalWidth > 0, () => false))))");
  check('P5', 'All four "How it works" screenshots load', howImgs.length === 4 && howImgs.every(Boolean));
  await p.go(B + '/privacy');
  check('P6', 'Privacy page loads', /data/i.test(await p.eval('document.title + document.body.innerText')) && (await p.eval('document.querySelectorAll("h1,h2").length')) > 1);
  const health = await (await fetch(B + '/api/health')).json().catch(() => null);
  check('P7', 'Health check answers', health && (health.ok === true || health.status === 'ok'), JSON.stringify(health));
  await p.go(B + '/no-such-page');
  check('P8', 'Unknown address shows a friendly "not found" page', /not found|can.t find|404/i.test(await p.text()));
  check('P9', 'No browser errors on public pages', p.takeErrors().filter((e) => !/404/.test(e)).length === 0);

  /* ============================== Sign up =============================== */
  section('Sign up, log in, log out');
  for (const path_ of ['/dashboard', '/transactions', '/reports', '/reports/statement/pdf', '/marketing', '/profile']) {
    await p.go(B + path_);
    check('A1' + path_, `Signed out: ${path_} sends you to Log in`, (await p.path()).startsWith('/login'), await p.path());
  }
  await p.go(B + '/register');
  const errs = () => p.eval("[...document.querySelectorAll('.field__error')].map(e => e.textContent).join(' | ')");
  check('A2a', 'Sign up step 1 asks only for name and password, with a "Next" button', await p.eval("!document.getElementById('email') && !!document.getElementById('name') && document.querySelector('.auth-card form button[type=submit]').textContent.trim() === 'Next'"));
  await p.nav("(document.getElementById('name').removeAttribute('required'), document.getElementById('password').removeAttribute('required'), document.querySelector('.auth-card form').submit())");
  check('A2', 'Sign up with empty boxes shows what is missing', /Full name is required|name/i.test(await errs()) && (await p.path()).startsWith('/register'), await errs());
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.noValidate = true; f.querySelector('#name').value = 'QA Trader'; f.querySelector('#password').value = 'short'; f.querySelector('#password_confirm').value = 'short'; f.querySelector('#terms').checked = true; f.submit(); })()`);
  check('A3', 'Sign up rejects a short password', /8/.test(await errs()), await errs());
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#name').value = 'QA Trader'; f.querySelector('#password').value = '${PW}'; f.querySelector('#password_confirm').value = 'not-the-same-1'; f.querySelector('#terms').checked = true; f.submit(); })()`);
  check('A3b', 'Sign up refuses two passwords that do not match', /do not match/.test(await errs()) && (await p.path()).startsWith('/register'));
  check('A3t', 'Sign up has a Terms and Conditions box, and "Next" is off until it is ticked', await p.eval("(() => { const b = document.getElementById('terms'); b.checked = false; b.dispatchEvent(new Event('change')); return b.type === 'checkbox' && !!document.querySelector('.terms-check a[href$=\"/terms\"]') && document.getElementById('register-next').disabled; })()"));
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#name').value = 'QA Trader'; f.querySelector('#password').value = '${PW}'; f.querySelector('#password_confirm').value = '${PW}'; f.querySelector('#terms').checked = false; f.submit(); })()`);
  check('A3u', 'Sign up refuses to continue without agreeing to the Terms', /Terms and Conditions/.test(await errs()) && (await p.path()).startsWith('/register') && (await p.path()) !== '/register/contact', await errs());
  check('A3c', 'Sign up asks for Password and Confirm password', await p.eval("!!document.getElementById('password') && !!document.getElementById('password_confirm') && /Confirm password/.test(document.querySelector('label[for=password_confirm]').textContent)"));
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#name').value = 'QA Trader'; f.querySelector('#password').value = '${PW}'; f.querySelector('#password_confirm').value = '${PW}'; f.querySelector('#terms').checked = true; f.submit(); })()`);
  check('A3d', '"Next" opens step 2: email, phone, and a choice of email or SMS for the code', (await p.path()) === '/register/contact' && await p.eval("!!document.getElementById('email') && !!document.getElementById('phone') && document.querySelectorAll('input[name=method]').length === 2"));
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.noValidate = true; f.querySelector('#email').value = 'not-an-email'; f.querySelector('#phone').value = '123'; f.submit(); })()`);
  check('A3e', 'Step 2 rejects a bad email and phone, and asks where to send the code', /valid email/i.test(await errs()) && /mobile number/i.test(await errs()) && /Choose where/.test(await errs()), await errs());
  const PHONE = testPhone();
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#phone').value = '0${PHONE.slice(4)}'; f.querySelector('input[value=phone]').checked = true; f.submit(); })()`);
  check('A3f', 'Choosing SMS texts a 4-digit code to the number and opens step 3', (await p.path()) === '/register/verify' && /^\d{4}$/.test(smsCode(PHONE)) && +q1(`select count(*) from users where email='${EMAIL}'`) === 0, await p.path());
  const right = smsCode(PHONE), wrong = right === '0000' ? '1111' : '0000';
  await p.nav(`(() => { const f = document.querySelector('form[action$="/register/verify"]'); f.querySelector('#code').value = '${wrong}'; f.submit(); })()`);
  check('A3g', 'A wrong code is refused, with the tries left', /4 tries left/.test(await errs()) && +q1(`select count(*) from users where email='${EMAIL}'`) === 0, await errs());
  await p.nav(`(() => { const f = document.querySelector('form[action$="/register/verify"]'); f.querySelector('#code').value = '${right}'; f.submit(); })()`);
  check('A4', 'The right code makes the account and opens "Add transaction" with a welcome message', (await p.path()).startsWith('/transactions/create') && /Welcome to BizFlow/.test(await p.flash()), await p.path());
  check('A4b', 'The account keeps the phone number and notes it was checked by SMS', q1(`select concat(phone, '|', phone_verified_at is not null, '|', email_verified_at is null) from users where email='${EMAIL}'`) === `${PHONE}|1|1`);
  check('A5', 'Password is stored hashed, never as typed', (() => { const h = q1(`select password_hash from users where email='${EMAIL}'`) || ''; return h.startsWith('$2y$') || h.startsWith('$argon2'); })());
  check('A6t', 'The new account records which Terms were agreed to, and when', q1(`select concat(terms_version, '|', terms_accepted_at is not null) from users where email='${EMAIL}'`) === '2026-11-03|1', q1(`select concat(ifnull(terms_version,'NULL'), '|', ifnull(terms_accepted_at,'NULL')) from users where email='${EMAIL}'`));
  await p.nav("document.querySelector('form[action$=\"/logout\"]').submit()");
  check('A6', 'Sign out works', /signed out/i.test(await p.flash()) || (await p.path()) === '/', await p.path());
  await signUpUI(p, 'Again', EMAIL, PW);
  check('A7', 'Signing up twice with the same email is refused', /already exists/.test(await p.text()) && (await p.path()) === '/register/contact');
  await p.go(B + '/login');
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = 'wrong-password'; f.submit(); })()`);
  check('A8', 'Wrong password: one general message (does not say which part was wrong)', /Incorrect email or password/.test(await p.text()) && (await p.path()).startsWith('/login'));
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = '${PW}'; f.submit(); })()`);
  check('A9', 'Log in works and opens the dashboard (no "Welcome back" message)', (await p.path()) === '/dashboard' && !/Welcome back/.test(await p.text()), await p.path());
  check('A10', 'No browser errors during sign up and log in', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  /* ============================ Transactions ============================ */
  section('Recording transactions');
  // Menu: Add transaction offers three ways.
  await p.go(B + '/transactions');
  const addChoices = await p.eval("[...document.querySelectorAll('.add-menu a, .add-menu__list a')].map(a => a.textContent.trim())");
  check('T1', 'Add transaction menu has Type it in, Upload photos, Upload PDF', addChoices.some((t) => /Type it in/.test(t)) && addChoices.some((t) => /photo/i.test(t)) && addChoices.some((t) => /PDF/.test(t)), addChoices.join(' / '));
  await p.go(B + '/transactions/create');
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.noValidate = true; f.elements.amount.value = ''; f.elements.provider.value = ''; f.requestSubmit(); })()`, 900);
  const formErr = await p.eval("[...document.querySelectorAll('.field__error:not([hidden]), .alert--error')].map(e => e.textContent.trim()).filter(Boolean).join(' | ')");
  check('T2', 'An incomplete form is stopped with a clear message, nothing saved', formErr !== '' && +q1(`select count(*) from transactions where user_id=${uid()}`) === 0, formErr);
  check('T2b', 'Typing offers Money received, Cash out, Send money and Payment (bills, airtime, shops)', (await p.eval("[...document.getElementById('category').options].map(o => o.value).join(',')")) === 'Deposit,Withdraw,Send,Payment');

  const add = async (o) => {
    await p.go(B + '/transactions/create');
    await p.eval(`(() => { const f = document.getElementById('txn-form');
      f.elements.category.value = '${o.op}'; f.elements.category.dispatchEvent(new Event('change', { bubbles: true }));
      f.elements.scope.value = '${o.scope || 'business'}';
      f.elements.is_agent.value = '${o.agent ? 1 : 0}'; f.elements.is_agent.dispatchEvent(new Event('change', { bubbles: true }));
      f.elements.provider.value = '${o.provider}'; f.elements.provider.dispatchEvent(new Event('change', { bubbles: true }));
      f.elements.amount.value = '${o.amount}'; f.elements.amount.dispatchEvent(new Event('input', { bubbles: true }));
      ${o.date ? `f.elements.occurred_on.value = '${o.date}';` : ''}
      f.elements.note.value = '${o.note || ''}'; f.elements.reference.value = '${o.ref || ''}'; return true; })()`);
    await sleep(150);
    const preview = { dir: await p.eval("(document.getElementById('direction-value')||{}).textContent||''"), fee: await p.eval("(document.getElementById('charge-value')||{}).textContent||''") };
    await p.nav("document.getElementById('txn-form').requestSubmit()", 800);
    const row = q(`select id, type, category, scope, amount, fee, provider, occurred_on from transactions where user_id=${uid()} order by id desc limit 1`)[0] || [];
    return { preview, row, path: await p.path(), flash: await p.flash() };
  };

  const r1 = await add({ op: 'Deposit', provider: 'Airtel Money', amount: 1500, note: 'Customer payment', ref: 'QA-001' });
  check('T3', 'Money received (K1,500 Airtel) is saved as money in with no fee', r1.row[1] === 'income' && +r1.row[4] === 1500 && +r1.row[5] === 0 && r1.path === '/transactions' && /recorded/.test(r1.flash), r1.row.join(','));
  check('T4', 'Before saving, the form shows "money in" and the fee', /in/i.test(r1.preview.dir) && kw(r1.preview.fee) === 0, JSON.stringify(r1.preview));
  const r2 = await add({ op: 'Withdraw', provider: 'MTN Money', amount: 600, note: 'Cash for change' });
  check('T5', 'Cash out (K600 MTN) is money out with the network fee worked out (K20)', r2.row[1] === 'expense' && +r2.row[5] === 20 && kw(r2.preview.fee) === 20, r2.row.join(',') + ' preview ' + r2.preview.fee);
  const r3 = await add({ op: 'Send', provider: 'Airtel Money', amount: 400, note: 'Supplier' });
  check('T6', 'Send money is saved as money out with its fee', r3.row[1] === 'expense' && +r3.row[5] > 0, r3.row.join(','));
  const r4 = await add({ op: 'Send', provider: 'MTN Money', amount: 120, scope: 'personal', note: 'School fees' });
  check('T7', 'Money sent for yourself (school fees) is saved as Personal', r4.row[3] === 'personal', r4.row.join(','));
  const r5 = await add({ op: 'Deposit', provider: 'MTN Money', amount: 300, agent: true, note: 'Agent float' });
  check('T8', 'On an agent till, a deposit counts the other way (money out), shown before saving', r5.row[1] === 'expense' && /out/i.test(r5.preview.dir), r5.row.join(',') + ' ' + r5.preview.dir);
  const lastMonth = new Date(today.getFullYear(), today.getMonth() - 1, 12);
  const r6 = await add({ op: 'Deposit', provider: 'Airtel Money', amount: 2000, date: ymd(lastMonth), note: 'Last month sale' });
  check('T9', 'A transaction can be dated in an earlier month', r6.row[7] === ymd(lastMonth), r6.row.join(','));
  await p.go(B + '/transactions/create');
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.noValidate = true; f.elements.category.value='Deposit'; f.elements.provider.value='Airtel Money'; f.elements.amount.value='50'; f.elements.occurred_on.value='${ymd(new Date(today.getTime() + 3 * 864e5))}'; f.requestSubmit(); })()`, 900);
  check('T10', 'A date in the future is refused', +q1(`select count(*) from transactions where user_id=${uid()}`) === 6, await p.eval("[...document.querySelectorAll('.field__error:not([hidden]), .alert--error')].map(e => e.textContent.trim()).join(' | ')"));

  section('Transactions list, edit, delete');
  await p.go(B + '/transactions?period=all');
  const strip = await p.eval("[...document.querySelectorAll('.summary-strip dd')].map(d => d.textContent.trim())");
  const db = q(`select sum(type='income')*0+coalesce(sum(case when type='income' then amount end),0), coalesce(sum(case when type='expense' then amount end),0), sum(fee), count(*) from transactions where user_id=${uid()}`)[0];
  check('L1', 'List totals (money in, out, fees, count) match what was saved', kw(strip[0]) === +db[0] && kw(strip[1]) === +db[1] && kw(strip[2]) === +db[2] && +strip[4] === +db[3], strip.join(' / ') + ' vs ' + db.join(' / '));
  check('L2', 'Balance = money in − money out − fees', Math.abs(kw(strip[3]) - (+db[0] - db[1] - db[2])) < 0.01, strip[3]);
  check('L3', 'All 6 transactions are listed', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 6);
  await p.go(B + '/transactions?period=all&scope=personal');
  check('L4', 'Filter Business / Personal works', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 1);
  await p.go(B + '/transactions?period=all&provider=MTN+Money');
  check('L5', 'Filter by network works', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === +q1(`select count(*) from transactions where user_id=${uid()} and provider='MTN Money'`));
  await p.go(B + '/transactions?period=all&category=Deposit');
  check('L6', 'Filter by type works', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 3);
  await p.go(B + '/transactions?period=this-month');
  check('L7', 'Period "This month" leaves out last month', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 5);
  await p.go(B + '/transactions?period=all&q=Supplier');
  check('L8', 'Search by note works', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 1);
  await p.go(B + '/transactions?period=all&q=QA-001');
  check('L9', 'Search by reference works', (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 1);

  const editId = r3.row[0];
  await p.go(B + `/transactions/${editId}/edit`);
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.elements.amount.value = '450'; f.elements.amount.dispatchEvent(new Event('input', { bubbles: true })); f.requestSubmit(); })()`, 800);
  const edited = q(`select amount, fee from transactions where id=${editId}`)[0];
  check('L10', 'Editing an amount saves it and recalculates the fee', +edited[0] === 450 && +edited[1] > 0 && /updated/.test(await p.flash()), edited.join(','));
  await p.go(B + '/transactions?period=all');
  await p.nav(`document.querySelector('form[action$="/transactions/${editId}/delete"]').requestSubmit()`, 800);
  check('L11', 'Deleting asks first, then removes the transaction', +q1(`select count(*) from transactions where id=${editId}`) === 0 && /deleted/.test(await p.flash()));
  // Pagination: add rows through the same save path the phone uses, then check page 2.
  const tok = await p.eval("fetch('" + B + "/api/csrf', {credentials:'same-origin'}).then(r => r.json())");
  for (let i = 0; i < 12; i++) {
    await p.eval(`(() => { const fd = new FormData(); Object.entries({ _csrf: '${tok.token}', user_id: '${tok.user_id}', client_ref: 'qa-page-${i}-${Date.now()}', category: 'Deposit', provider: 'Airtel Money', amount: '${10 + i}', occurred_on: '${TODAY}', scope: 'business', is_agent: '0' }).forEach(([k, v]) => fd.append(k, v));
      return fetch('${B}/transactions/sync', { method: 'POST', body: fd, credentials: 'same-origin' }).then(r => r.status); })()`);
  }
  await p.go(B + '/transactions?period=all');
  const pages = await p.eval("document.querySelectorAll('.pagination__link').length");
  await p.go(B + '/transactions?period=all&page=2');
  check('L12', 'More than 15 transactions are split into pages', pages >= 2 && (await p.eval("document.querySelectorAll('#txn-table tbody tr').length")) === 2, `${pages} page links`);
  // A bill paid by mobile money, typed in: Payment, money out, no network fee.
  const rp = await add({ op: 'Payment', provider: 'Airtel Money', amount: 350, note: 'ZESCO electricity units' });
  check('L14', 'A typed bill payment (K350) is saved as Payment, money out, with no network fee', rp.row[2] === 'Payment' && rp.row[1] === 'expense' && +rp.row[5] === 0 && rp.path === '/transactions', rp.row.join(','));
  check('L15', 'Before saving, the form shows a Payment as money out with K 0.00 fee', /out/i.test(rp.preview.dir) && kw(rp.preview.fee) === 0, JSON.stringify(rp.preview));
  const rpa = await add({ op: 'Payment', provider: 'MTN Money', amount: 2000, agent: true, note: 'Shop payment on agent line' });
  check('L16', 'A Payment stays money out with no fee even on an agent till', rpa.row[2] === 'Payment' && rpa.row[1] === 'expense' && +rpa.row[5] === 0, rpa.row.join(','));
  check('L13', 'No browser errors on transaction pages', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  /* ============================== Dashboard ============================= */
  section('Dashboard');
  await p.go(B + '/dashboard', 1000);
  const src = await p.eval(`fetch(location.href, {credentials:'same-origin'}).then(r => r.text())`);
  check('D1', 'Amounts are hidden until the password is entered (not in the page at all)', /••|\*\*\*|hidden/i.test(await p.eval("document.getElementById('balance-amount').textContent + document.getElementById('balance-amount').className")) && !src.includes('1,500.00'));
  await p.eval("document.getElementById('toggle-amounts').click()"); await sleep(300);
  await p.eval("document.getElementById('unlock-password').value = 'nope'; document.getElementById('unlock-form').requestSubmit()"); await sleep(1200);
  check('D2', 'Wrong password on the dashboard is refused', /not correct/.test(await p.eval("document.getElementById('unlock-error').textContent")));
  await p.eval(`document.getElementById('unlock-password').value = '${PW}'; document.getElementById('unlock-form').requestSubmit()`); await sleep(1800);
  const net = (cond) => +q1(`select coalesce(sum(case when type='income' then amount else -amount end),0) - coalesce(sum(fee),0) from transactions where user_id=${uid()} and scope in ('business','owner','transfer') ${cond}`);
  const bf = net(`and occurred_on < '${YM}-01'`), monthNet = net(`and occurred_on >= '${YM}-01'`);
  const shown = await p.eval("document.getElementById('balance-amount').textContent");
  check('D3', 'Balance = business money carried forward to date (brought forward + this month)', Math.abs(kw(shown) - (bf + monthNet)) < 0.01 && bf > 0, `${shown.trim()} vs ${bf} + ${monthNet}`);
  const carry = await p.eval("[...document.querySelectorAll('#balance-carry strong')].map(s => s.textContent.trim())");
  check('D3b', 'Under it: "Brought forward" = last month\'s closing balance, "This month" = this month so far', Math.abs(kw(carry[0]) - bf) < 0.01 && Math.abs(kw(carry[1]) - monthNet) < 0.01 && /^[+-] K/.test(carry[1]), carry.join(' / '));
  await p.go(B + `/reports/statement?period=this-month`);
  const stmtOpen = kw(await p.eval("document.querySelector('.statement-row--opening td:last-child').textContent"));
  const stmtClose = kw(await p.eval("document.querySelector('.statement-summary__item--balance strong').textContent"));
  check('D3c', "Dashboard figures match this month's Statement (opening and closing balance)", Math.abs(stmtOpen - kw(carry[0])) < 0.01 && Math.abs(stmtClose - kw(shown)) < 0.01, `${stmtOpen} / ${stmtClose}`);
  await p.go(B + '/dashboard', 1200);
  check('D4', 'The 30-day chart and summary appear after unlocking', (await p.eval("document.querySelectorAll('#dash-chart .dash-chart__day').length")) === 30 && /Profit|Loss/.test(await p.eval("document.getElementById('dash-chart-summary').textContent")));
  await p.go(B + '/dashboard', 1000);
  check('D5', 'Amounts stay shown in the same window after reloading', !(await p.eval("document.getElementById('dash-chart').classList.contains('is-locked')")));
  const locked = () => p.eval("document.getElementById('dash-chart').classList.contains('is-locked')");
  const dialogOpen = () => p.eval("document.getElementById('unlock-dialog').open");
  // A new window (nothing kept in this window) during the same sign-in.
  await p.eval('sessionStorage.clear()'); await p.go(B + '/dashboard', 1200);
  check('D8', 'In a new window during the same sign-in, amounts show without the password again', !(await locked()) && !(await dialogOpen()));
  await p.eval("document.getElementById('toggle-amounts').click()"); await sleep(300);
  check('D9', 'The eye hides the amounts at once', await locked() && /••/.test(await p.eval("document.getElementById('balance-amount').textContent")));
  await p.go(B + '/dashboard', 1200);
  check('D10', 'Once hidden with the eye, they stay hidden in that window after a reload', await locked());
  await p.eval("document.getElementById('toggle-amounts').click()"); await sleep(1500);
  check('D11', 'Tapping the eye again shows them without asking for the password', !(await locked()) && !(await dialogOpen()));
  await p.nav("document.querySelector('form[action$=\"/logout\"]').submit()");
  await p.go(B + '/login');
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = '${PW}'; f.submit(); })()`);
  await p.go(B + '/dashboard', 1200);
  const relock = await p.eval(`fetch('${B}/dashboard/amounts', {credentials:'same-origin'}).then(r => r.status)`);
  check('D12', 'After signing out and in again, the password is needed again', await locked() && relock === 403, `amounts answer ${relock}`);
  await p.eval("document.getElementById('toggle-amounts').click()"); await sleep(300);
  check('D13', 'The eye then opens the password box', await dialogOpen());
  await p.eval("document.getElementById('unlock-cancel').click()");
  const quick = await p.eval("[...document.querySelectorAll('.quick-actions a, .quick-actions summary')].map(a => a.textContent.trim().replace(/\\s+/g,' '))");
  check('D6', 'Quick actions: Add, Transactions, Reports, More', ['Add', 'Transactions', 'Reports', 'More'].every((w) => quick.some((t) => t.includes(w))), quick.join(' / '));
  check('D14', 'No "Welcome back" greeting and no notification bell on the dashboard', await p.eval("!/Welcome back/.test(document.body.innerText) && !document.querySelector('.icon-btn--dot, .dash__top, [aria-label*=Reminder]')"));
  check('D15', "The owner's name appears once, under Sign out", await p.eval("(() => { const t = document.body.innerText.split('QA Trader').length - 1; const o = document.querySelector('.app-sidebar__owner'); const so = document.getElementById('logout-form'); return t === 1 && !!o && o.textContent.trim() === 'QA Trader' && !!(so.compareDocumentPosition(o) & Node.DOCUMENT_POSITION_FOLLOWING); })()"));
  check('D16', 'With no business name yet, the top right is empty (no owner name there)', await p.eval("!document.querySelector('.app-topbar__user')"));
  check('D7', 'No browser errors on the dashboard', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  /* ======================== Imports (photos, PDF) ======================== */
  section('Import from screenshots and PDF');
  const countNow = () => +q1(`select count(*) from transactions where user_id=${uid()}`);
  await p.go(B + '/transactions/upload-photos');
  check('I1', 'Upload photos screen accepts pictures only', /image/.test(await p.eval("document.getElementById('pdf-file').accept")));
  check('I15', 'First visit: a note says the picture reader downloads about 7 MB once', await p.eval("(() => { const n = document.getElementById('ocr-download-note'); return !!n && !n.hidden && /7 MB/.test(n.textContent); })()"));
  await p.eval("document.getElementById('image-network') && (document.getElementById('image-network').value = 'Airtel Money')");
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel.png')]);
  await p.eval("document.getElementById('read-pdf').click()");
  let rows = 0; for (let i = 0; i < 90 && rows === 0; i++) { await sleep(1000); rows = await p.eval("document.querySelectorAll('#review-rows tr, #review-rows .review-row, #review-rows li').length"); }
  const reviewTxt = await p.eval("[...document.querySelectorAll('#review-rows input')].map(i => i.value).join(' ')");
  check('I2', 'Screenshot is read on the device and 3 transactions are found for review', rows === 3, `${rows} rows`);
  check('I3', 'Amounts read correctly (450, 75, 20)', /450/.test(reviewTxt) && /75/.test(reviewTxt) && /20/.test(reviewTxt), reviewTxt.replace(/\s+/g, ' ').slice(0, 160));
  const c0 = countNow();
  await p.nav("document.getElementById('review-save').click()", 1000);
  check('I4', 'Saving the reviewed rows adds them (3 more transactions)', countNow() === c0 + 3, `${countNow() - c0} added, now at ${await p.path()}`);
  await p.go(B + '/transactions/upload-photos', 1200);
  check('I16', 'Once the reader is saved on the phone, the 7 MB note is no longer shown', await p.eval("document.getElementById('ocr-download-note').hidden"));
  await p.go(B + '/transactions/upload-pdf');
  check('I5', 'Upload PDF screen accepts PDF only', /pdf/.test(await p.eval("document.getElementById('pdf-file').accept")));
  check('I17', 'The PDF screen has no picture-reader note', !(await p.eval("!!document.getElementById('ocr-download-note')")));
  await p.setFiles('#pdf-file', [path.join(FIX, 'test-statement.pdf')]);
  const c1 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c1; i++) await sleep(500);
  check('I6', 'A PDF statement is read and imported, then the Statement opens', countNow() > c1 && (await p.path()).startsWith('/reports/statement'), `${countNow() - c1} added, at ${await p.path()} ${await p.flash()}`);
  check('I7', 'Imported rows get their network fees worked out', +q1(`select count(*) from transactions where user_id=${uid()} and id > (select max(id) - ${countNow() - c1} from transactions where user_id=${uid()}) and category in ('Withdraw','Send') and fee > 0`) > 0);
  // The same screenshot and the same PDF uploaded again must add nothing.
  await p.go(B + '/transactions/upload-photos');
  await p.eval("document.getElementById('image-network') && (document.getElementById('image-network').value = 'Airtel Money')");
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel.png')]);
  await p.eval("document.getElementById('read-pdf').click()");
  let rows2 = 0; for (let i = 0; i < 90 && rows2 === 0; i++) { await sleep(1000); rows2 = await p.eval("document.querySelectorAll('#review-rows tr, #review-rows .review-row, #review-rows li').length"); }
  const c2 = countNow();
  await p.nav("document.getElementById('review-save').click()", 1000);
  const again1 = await p.flash();
  check('I12', 'Uploading the same screenshot again adds nothing and says so', rows2 === 3 && countNow() === c2 && /already recorded/.test(again1), `${countNow() - c2} added: ${again1}`);
  await p.go(B + '/transactions/upload-pdf');
  await p.setFiles('#pdf-file', [path.join(FIX, 'test-statement.pdf')]);
  const c3 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  await sleep(1000);
  const again2 = await p.flash();
  check('I13', 'Uploading the same PDF statement again adds nothing and says so', countNow() === c3 && /already recorded/.test(again2), `${countNow() - c3} added: ${again2}`);
  // Two real look-alike payments with no reference and no text must both be kept.
  await p.go(B + '/transactions/upload-pdf');
  const c4 = countNow();
  await p.nav(`(() => { const f = document.createElement('form'); f.method = 'post'; f.action = '${B}/transactions/import';
    const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    add('_csrf', document.querySelector('input[name=_csrf]').value); add('source', 'pdf');
    for (const r of [0, 1]) { add('rows[' + r + '][include]', '1'); add('rows[' + r + '][category]', 'Deposit'); add('rows[' + r + '][provider]', 'MTN Money'); add('rows[' + r + '][amount]', '50'); add('rows[' + r + '][occurred_on]', '${TODAY}'); }
    document.body.appendChild(f); f.submit(); })()`, 800);
  check('I14', 'Two real look-alike transactions (same day and amount, no reference or text) are both kept', countNow() === c4 + 2, `${countNow() - c4} added`);

  // Editing an imported Payment (the K20 airtime from the screenshot) must keep it a Payment.
  const payId = q1(`select id from transactions where user_id=${uid()} and category='Payment' order by id desc limit 1`);
  await p.go(B + `/transactions/${payId}/edit`);
  const payForm = await p.eval(`({ op: document.getElementById('category').value, ops: [...document.getElementById('category').options].map(o => o.value).join(','),
    dir: (document.getElementById('direction-value')||{}).textContent || '', fee: (document.getElementById('charge-value')||{}).textContent || '' })`);
  check('I9', 'Editing an imported Payment opens with Payment chosen, shown as money out with no fee', payForm.op === 'Payment' && /out/i.test(payForm.dir) && kw(payForm.fee) === 0, JSON.stringify(payForm));
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.elements.note.value = 'Airtime, note edited'; f.requestSubmit(); })()`, 800);
  let payRow = [];
  for (let i = 0; i < 20 && payRow[3] !== 'Airtime, note edited'; i++) { payRow = q(`select category, type, fee, note from transactions where id=${payId}`)[0] || []; if (payRow[3] !== 'Airtime, note edited') await sleep(250); }
  check('I10', 'Saving the edit keeps it a Payment (money out, K0 fee)', payRow[0] === 'Payment' && payRow[1] === 'expense' && +payRow[2] === 0 && payRow[3] === 'Airtime, note edited', payRow.join(','));
  const depId = q1(`select id from transactions where user_id=${uid()} and category='Deposit' order by id desc limit 1`);
  await p.go(B + `/transactions/${depId}/edit`);
  check('I11', 'Editing other types offers the usual four types', (await p.eval("[...document.getElementById('category').options].map(o => o.value).join(',')")) === 'Deposit,Withdraw,Send,Payment');
  // The current Airtel "Balance statement" layout (Credited | Debited | Balance,
  // dd/mm/yy). airtel-2026.pdf is made up: 7 rows, in K422.74, out K360.74,
  // including money received that reads "Money Sent to" and a row whose details
  // sit on their own line below the amounts.
  await p.go(B + '/transactions/upload-pdf');
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel-2026.pdf')]);
  const c5 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c5; i++) await sleep(500);
  const imp26 = await p.flash();
  // [category, amount, fee, source_fee, data_flag, note] for an imported month.
  const airtelRows = (from, to) => q(`select category, amount, fee, source_fee, coalesce(data_flag,''), note from transactions where user_id=${uid()} and provider='Airtel Money' and occurred_on between '${from}' and '${to}' order by occurred_on, id`).map((r) => r.map((c) => String(c).trim()));
  const a26 = airtelRows('2024-03-01', '2024-03-07');
  const a26in = a26.filter((r) => r[0] === 'Deposit').reduce((s, r) => s + +r[1], 0);
  const a26out = a26.filter((r) => r[0] !== 'Deposit').reduce((s, r) => s + +r[1] + +r[2], 0);
  check('I18', 'The current Airtel statement layout is read: all 7 rows, money in and out (with fees) match the statement', a26.length === 7 && countNow() === c5 + 7 && a26in.toFixed(2) === '422.74' && a26out.toFixed(2) === '360.74', `${a26.length} rows, in ${a26in.toFixed(2)}, out ${a26out.toFixed(2)}`);
  check('I19', 'Each Airtel row gets its type from the statement (received money stays money in)', a26.map((r) => r[0]).join(',') === 'Deposit,Deposit,Withdraw,Send,Payment,Deposit,Payment'
    && a26[6]?.[5] === 'Paid to ZESCO' && a26[5]?.[5] === 'Airtel rewards', a26.map((r) => r[0][0]).join('') + ' | 6: ' + JSON.stringify(a26[5]?.[5]) + ' | 7: ' + JSON.stringify(a26[6]?.[5]));
  // Airtel's debit already holds the charge: K205 cash-out = K200 + K5, K40.74 send = K40 + K0.74 (2026 tariff incl. levy).
  check('I20', 'Airtel fees are taken out of the debit, not added on top (K205 = K200 + K5; K40.74 = K40 + K0.74)',
    a26[2]?.[1] === '200.00' && a26[2]?.[2] === '5.00' && a26[3]?.[1] === '40.00' && a26[3]?.[2] === '0.74' && +a26[4]?.[2] === 0 && +a26[6]?.[2] === 0 && a26.every((r) => +r[3] === 0 && r[4] === ''),
    a26.map((r) => `${r[0]} ${r[1]}+${r[2]}`).join(', '));
  await p.go(B + '/transactions/upload-pdf');
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel-2026.pdf')]);
  const c6 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500); await sleep(1000);
  const again26 = await p.flash();
  check('I21', 'Importing the same Airtel statement again adds nothing', countNow() === c6 && /already recorded/.test(again26));

  /* ---- The network's transaction ID is kept and used for exact repeat checks ---- */
  const refs26 = q(`select reference from transactions where user_id=${uid()} and provider='Airtel Money' and occurred_on between '2024-03-01' and '2024-03-07' order by occurred_on, id`).map((r) => String(r[0]).trim());
  check('J1', 'Imported rows keep the statement\'s own transaction ID (e.g. CI240301.0910.A11111)', refs26.length === 7 && refs26[0] === 'CI240301.0910.A11111' && refs26.every((r) => /^[A-Z]{2}2403\d\d\.\d{4}\.[A-Z]\d+$/.test(r)), refs26.join(', '));
  const postRows = async (rows) => {
    await p.go(B + '/transactions/upload-pdf');
    await p.nav(`(() => { const f = document.createElement('form'); f.method = 'post'; f.action = '${B}/transactions/import';
      const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
      add('_csrf', document.querySelector('input[name=_csrf]').value); add('source', 'pdf');
      ${JSON.stringify(rows)}.forEach((r, i) => { add('rows[' + i + '][include]', '1'); Object.keys(r).forEach((k) => add('rows[' + i + '][' + k + ']', r[k])); });
      document.body.appendChild(f); f.submit(); })()`, 800);
    return p.flash();
  };
  const twin = { category: 'Deposit', provider: 'MTN Money', amount: '75', occurred_on: '2024-09-03', note: 'MOMO USER same customer' };
  const c8 = countNow();
  await postRows([{ ...twin, reference: '90000000001' }, { ...twin, reference: '90000000002' }]);
  const afterTwins = countNow();
  const againTwins = await postRows([{ ...twin, reference: '90000000002' }]);
  check('J2', 'Two look-alike rows with different transaction IDs are both kept; the same ID again is skipped', afterTwins === c8 + 2 && countNow() === afterTwins && /already recorded/.test(againTwins), `${afterTwins - c8} kept, then ${countNow() - afterTwins} added: ${againTwins}`);
  // A row saved before IDs were kept (no reference) is still recognised when its statement comes in again with IDs.
  const legacy = { category: 'Withdraw', kind: 'withdraw', provider: 'Airtel Money', amount: '140', occurred_on: '2024-09-04', note: 'Money Withdrawn from Old Agent' };
  await postRows([legacy]);
  const c9 = countNow();
  const againLegacy = await postRows([{ ...legacy, reference: 'CO240904.1000.Z99999' }]);
  check('J3', 'An older row saved without an ID is still matched when the statement is imported again with IDs', countNow() === c9 && /already recorded/.test(againLegacy), `${countNow() - c9} added: ${againLegacy}`);

  /* ---- Statement check: opening balance + what BizFlow recorded = the statement's closing balance ---- */
  const checksNow = () => q(`select provider, rows_read, opening, statement_closing, bizflow_closing, matches, coalesce(period_label,'') from statement_checks where user_id=${uid()} order by id`).map((r) => r.map((c) => String(c).trim()));
  const ch = checksNow();
  check('B1', 'After the Airtel import, BizFlow checks the statement: K500 opening + the 7 rows = its K562 closing, and says it matches',
    /closing balance of K 562\.00 matches BizFlow/.test(imp26) && ch[0]?.join('|') === 'Airtel Money|7|500.000|562.000|562.000|1|01 Mar 2024 to 07 Mar 2024', `${imp26} | ${ch[0]?.join('|')}`);
  check('B2', 'Older-layout statements and photos (no balances printed) make no check; importing again checks again', ch.length === 2 && ch[1][5] === '1' && /matches BizFlow/.test(again26), `${ch.length} checks`);
  // A statement whose closing balance the rows do not explain: K10 opening + K100 in = K110, but it says K120.
  await p.go(B + '/transactions/upload-pdf');
  await p.nav(`(() => { const f = document.createElement('form'); f.method = 'post'; f.action = '${B}/transactions/import';
    const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    add('_csrf', document.querySelector('input[name=_csrf]').value); add('source', 'pdf');
    add('statement[provider]', 'MTN Money'); add('statement[opening]', '10.000'); add('statement[closing]', '120.000'); add('statement[period]', '01 Jul 2024 to 31 Jul 2024');
    add('rows[0][include]', '1'); add('rows[0][category]', 'Deposit'); add('rows[0][provider]', 'MTN Money'); add('rows[0][amount]', '100'); add('rows[0][occurred_on]', '2024-07-02'); add('rows[0][note]', 'Check test deposit'); add('rows[0][fee_basis]', 'printed');
    document.body.appendChild(f); f.submit(); })()`, 800);
  const diffMsg = await p.flash();
  const ch3 = checksNow()[2] || [];
  check('B3', 'When the rows do not add up to the closing balance, BizFlow says so and shows the K10 difference', /Please check: the MTN statement closes at K 120\.00, but the rows in BizFlow give K 110\.00 \(a difference of K 10\.00\)/.test(diffMsg) && ch3[5] === '0' && ch3[4] === '110.000', `${diffMsg} | ${ch3.join('|')}`);
  await p.go(B + '/transactions/upload-pdf', 600);
  const checkList = await p.eval("[...document.querySelectorAll('.statement-checks tbody tr')].map(r => r.innerText.replace(/\\s+/g, ' ').trim())");
  check('B4', 'The upload page lists recent statement checks, newest first, with Matches / Differs', checkList.length === 3 && /Differs by K 10\.00/.test(checkList[0]) && /Matches/.test(checkList[2]) && /01 Mar 2024 to 07 Mar 2024/.test(checkList[2]), checkList.join(' || '));
  // airtel-2026-mismatch.pdf: the same rows in April 2024 with row 4's balance printed wrong.
  await p.go(B + '/transactions/upload-pdf');
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel-2026-mismatch.pdf')]);
  const c7 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c7; i++) await sleep(500);
  const bad = airtelRows('2024-04-01', '2024-04-07');
  check('I22', 'A row that does not add up to the statement balance is imported but marked to check', bad.length === 7 && bad.map((r) => r[4] ? 1 : 0).join('') === '0001100' && bad[3][4] === 'balance_mismatch', bad.map((r) => r[4] || '-').join(','));

  /* ---- Clean descriptions ---- */
  check('N1', 'Airtel descriptions say what happened (money received is not "Sent to", agents are named as agents, no "ZESCO ZESCO")',
    a26.map((r) => r[5]).join(' | ') === 'Cash deposited at agent Test Agent One | Money received from Test Customer Two | Cash withdrawn at agent Test Agent One | Sent to Test Supplier Three | Paid to Airtel Networks Zambia Plc | Airtel rewards | Paid to ZESCO',
    a26.map((r) => r[5]).join(' | '));
  // momo-2026.pdf is a made-up MoMo statement whose phone numbers, names and references wrap like the real one.
  await p.go(B + '/transactions/upload-pdf');
  await p.setFiles('#pdf-file', [path.join(FIX, 'momo-2026.pdf')]);
  const c10 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c10; i++) await sleep(500);
  const momoMsg = await p.flash();
  const mo = q(`select category, amount, fee, reference, note from transactions where user_id=${uid()} and provider='MTN Money' and occurred_on between '2024-11-01' and '2024-11-30' order by occurred_on, id`).map((r) => r.map((c) => String(c).trim()));
  check('N2', 'MoMo rows are read with wrapped names and numbers put back together and agent codes removed',
    mo.length === 4 && mo[0][4] === 'Cash deposited at agent Agent Two (+260 969988776)' && mo[1][4] === 'Received from TEST TRADING COMPANY LIMITED (+260 765544332) - Invoice 17 for maize'
      && mo[2][4] === 'Cash out at agent TESTAGENT ONE (+260 961122334)' && mo[3][4] === 'Paid for Mobile Money Data Bundle', mo.map((r) => r[4]).join(' | '));
  check('N3', 'MoMo: the printed fee is used, IDs are kept, and the statement check matches its K742 closing balance',
    mo[2]?.[2] === '5.00' && mo.every((r) => /^2000000000\d$/.test(r[3])) && /closing balance of K 742\.00 matches BizFlow/.test(momoMsg), `${mo.map((r) => r[0] + ' ' + r[1] + '+' + r[2]).join(', ')} | ${momoMsg}`);
  // A row imported before descriptions were cleaned (old wording, no ID) is still a repeat.
  await postRows([{ category: 'Deposit', provider: 'Airtel Money', amount: '65', occurred_on: '2024-09-10', note: 'Money Sent to Old Customer' }]);
  const c11 = countNow();
  const againOld = await postRows([{ category: 'Deposit', provider: 'Airtel Money', amount: '65', occurred_on: '2024-09-10', note: 'Money received from Old Customer',
    match_note: 'Money Sent to Old Customer', reference: 'PP240910.1200.Q11111' }]);
  check('N4', 'A row saved with the old wording is still recognised when the statement is imported again', countNow() === c11 && /already recorded/.test(againOld), `${countNow() - c11} added: ${againOld}`);

  /* ---- Agent till: the wallet works the other way round ---- */
  // airtel-2026-agent.pdf = the same made-up rows in May 2024, imported as an agent till.
  // Money in (K300 + K120 + K2.74) is the agent's income with no fee; the wallet gains K62.
  await p.go(B + '/transactions/upload-pdf');
  await p.eval("document.getElementById('agent_line').value = '1'");
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel-2026-agent.pdf')]);
  const c12 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c12; i++) await sleep(500);
  const agentMsg = await p.flash();
  const ag = q(`select category, type, amount, fee, coalesce(data_flag,'') from transactions where user_id=${uid()} and is_agent=1 and occurred_on between '2024-05-01' and '2024-05-07' order by occurred_on, id`).map((r) => r.map((c) => String(c).trim()));
  check('AG1', 'Agent till import: money into the wallet is the agent\'s income (cash-out sales) with no fee charged to the agent',
    ag.length === 7 && [0, 1, 5].every((i) => ag[i][0] === 'Withdraw' && ag[i][1] === 'income' && +ag[i][3] === 0) && ag[3][0] === 'Send' && ag[3][3] === '0.74', ag.map((r) => `${r[0]}/${r[1]}/${r[2]}+${r[3]}`).join(', '));
  check('AG2', 'Agent till import: the agent cashing out itself is kept but marked to check, and the check matches the K562 closing balance',
    ag[2]?.[1] === 'expense' && ag[2]?.[4] === 'unclassified' && /closing balance of K 562\.00 matches BizFlow/.test(agentMsg), `${ag[2]?.join('/')} | ${agentMsg}`);
  await p.go(B + '/reports/profit-loss?month=2024-05', 800);
  check('AG3', 'Agent till Profit & loss: K422.74 income, profit K62.00 (what the wallet really gained)', /profit of K 62\.00/.test(await p.text()) && /Total income\s+K 422\.74/.test(await p.text()));
  // A row saved the wrong way round no longer passes the statement check: K100 into an agent wallet sent as a Deposit (money out).
  await p.go(B + '/transactions/upload-pdf');
  await p.nav(`(() => { const f = document.createElement('form'); f.method = 'post'; f.action = '${B}/transactions/import';
    const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    add('_csrf', document.querySelector('input[name=_csrf]').value); add('source', 'pdf');
    add('statement[provider]', 'Airtel Money'); add('statement[opening]', '0'); add('statement[closing]', '100'); add('statement[period]', '20 May 2024 to 20 May 2024');
    [['include', '1'], ['category', 'Deposit'], ['is_agent', '1'], ['provider', 'Airtel Money'], ['amount', '100'], ['occurred_on', '2024-05-20'], ['note', 'Wrong way round test'], ['reference', 'CI240520.1000.W00001']].forEach(([k, v]) => add('rows[0][' + k + ']', v));
    document.body.appendChild(f); f.submit(); })()`, 800);
  const wrongMsg = await p.flash();
  check('AG4', 'A row saved the wrong way round is caught by the statement check (BizFlow K -100 vs statement K 100)', /Please check: the Airtel statement closes at K 100\.00, but the rows in BizFlow give - K 100\.00/.test(wrongMsg), wrongMsg);
  // Typed on an agent till: a customer's cash-out is the agent's sale, and the fee is the customer's.
  const ra = await add({ op: 'Withdraw', provider: 'Airtel Money', amount: 500, agent: true, date: '2024-05-21', note: 'Agent cash-out typed' });
  check('AG5', 'Typed on an agent till: a customer cash-out (K500) is income with no fee to the agent, also in the live preview', ra.row[1] === 'income' && +ra.row[5] === 0 && kw(ra.preview.fee) === 0, ra.row.join(',') + ' preview ' + ra.preview.fee);

  /* ---- A whole statement can be imported as Personal ---- */
  // airtel-2026-personal.pdf = the same made-up rows in October 2024.
  await p.go(B + '/transactions/upload-pdf');
  const scopeOpts = await p.eval("[...document.getElementById('import_scope').options].map(o => o.value + (o.selected ? '*' : '')).join(',')");
  check('PS1', 'The PDF upload asks whether the statement is for the business (Business chosen unless changed)', scopeOpts === 'business*,personal', scopeOpts);
  await p.eval("document.getElementById('import_scope').value = 'personal'");
  await p.setFiles('#pdf-file', [path.join(FIX, 'airtel-2026-personal.pdf')]);
  const c13 = countNow();
  await p.nav("document.getElementById('read-pdf').click()", 1500);
  for (let i = 0; i < 20 && countNow() === c13; i++) await sleep(500);
  const psMsg = await p.flash(), psPath = await p.path();
  const ps = q(`select id, scope, category, amount from transactions where user_id=${uid()} and occurred_on between '2024-10-01' and '2024-10-07' order by occurred_on, id`).map((r) => r.map((c) => String(c).trim()));
  await p.go(B + '/reports/profit-loss?month=2024-10', 800);
  const plOct = await p.text();
  check('PS2', 'Imported as Personal: all 7 rows are Personal, kept out of the Profit & loss, and the Personal list opens',
    ps.length === 7 && ps.every((r) => r[1] === 'personal') && /No business transactions were recorded in October 2024/.test(plOct) && psPath.startsWith('/transactions?scope=personal') && /saved as Personal/.test(psMsg) && /matches BizFlow/.test(psMsg),
    `${ps.map((r) => r[1]).join(',')} | ${psPath} | ${psMsg}`);
  // One of them was really a sale: change just that row to Business.
  await p.go(B + `/transactions/${ps[0][0]}/edit`);
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.elements.scope.value = 'business'; f.requestSubmit(); })()`, 800);
  let psRow = '';
  for (let i = 0; i < 20 && psRow !== 'business'; i++) { psRow = String(q1(`select scope from transactions where id=${ps[0][0]}`)).trim(); if (psRow !== 'business') await sleep(250); }
  await p.go(B + '/reports/profit-loss?month=2024-10', 800);
  check('PS3', 'Changing one imported row to Business moves just that row into the Profit & loss (K300 income)', psRow === 'business' && /Total income\s+K 300\.00/.test(await p.text()), psRow);
  // MoMo prints its own fee (and tax): that figure is the charge, even when the built-in table differs.
  await p.go(B + '/transactions/upload-pdf');
  await p.nav(`(() => { const f = document.createElement('form'); f.method = 'post'; f.action = '${B}/transactions/import';
    const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
    add('_csrf', document.querySelector('input[name=_csrf]').value); add('source', 'pdf');
    [['580', '19.00', 'printed', 'MoMo printed fee test'], ['580', '0', '', 'MoMo table fee test'], ['2', '0', 'included', 'Airtel no band test']].forEach(([amt, fee, basis, note], r) => {
      const prov = basis === 'included' ? 'Airtel Money' : 'MTN Money';
      add('rows[' + r + '][include]', '1'); add('rows[' + r + '][category]', 'Withdraw'); add('rows[' + r + '][kind]', 'withdraw'); add('rows[' + r + '][provider]', prov);
      add('rows[' + r + '][amount]', amt); add('rows[' + r + '][source_fee]', fee); add('rows[' + r + '][occurred_on]', '2024-05-02'); add('rows[' + r + '][note]', note);
      if (basis) add('rows[' + r + '][fee_basis]', basis); });
    document.body.appendChild(f); f.submit(); })()`, 800);
  const feeOf = (note) => (q(`select amount, fee, coalesce(data_flag,'') from transactions where user_id=${uid()} and note='${note}'`)[0] || []).map((c) => String(c).trim());
  const printed = feeOf('MoMo printed fee test'), table = feeOf('MoMo table fee test'), noBand = feeOf('Airtel no band test');
  check('I23', 'MoMo: the fee printed on the statement is used (K19), not the table (K20); without it the table applies',
    printed[0] === '580.00' && printed[1] === '19.00' && table[1] === '20.00', `printed ${printed.join('/')}, table ${table.join('/')}`);
  check('I24', 'An Airtel debit no fee band explains is kept whole and marked to check', noBand[0] === '2.00' && +noBand[1] === 0 && noBand[2] === 'fee_unknown', noBand.join('/'));
  // Editing the note of an imported Airtel send keeps the statement's K0.74 (the old table would say K0.58).
  const sendId = q1(`select id from transactions where user_id=${uid()} and provider='Airtel Money' and category='Send' and occurred_on='2024-03-04'`);
  await p.go(B + `/transactions/${sendId}/edit`);
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.elements.note.value = 'Supplier, note edited'; f.requestSubmit(); })()`, 800);
  let sendRow = [];
  for (let i = 0; i < 20 && sendRow[1] !== 'Supplier, note edited'; i++) { sendRow = (q(`select fee, note from transactions where id=${sendId}`)[0] || []).map((c) => String(c).trim()); if (sendRow[1] !== 'Supplier, note edited') await sleep(250); }
  check('I25', 'Editing an imported row keeps the fee the statement proved', sendRow[0] === '0.74' && sendRow[1] === 'Supplier, note edited', sendRow.join(' / '));

  /* ---- Airtel tariff of 4 January 2026: kinds of fee, levy on its own line ---- */
  // Typed entries dated June 2024 so this month's report figures stay as they are.
  const fillKind = async (o) => {
    await p.go(B + '/transactions/create');
    await p.eval(`(() => { const f = document.getElementById('txn-form'); const set = (n, v, ev) => { f.elements[n].value = v; f.elements[n].dispatchEvent(new Event(ev || 'change', { bubbles: true })); };
      set('category', '${o.op}'); set('provider', '${o.provider}'); set('amount', '${o.amount}', 'input');
      ${o.kind ? `set('kind', '${o.kind}');` : ''} f.elements.occurred_on.value = '2024-06-03'; f.elements.note.value = '${o.note}'; return true; })()`);
    await sleep(150);
    return p.eval(`({ kinds: [...document.getElementById('kind').options].map(o => o.value).join(','), shown: !document.getElementById('kind-field').hidden,
      fee: document.getElementById('charge-value').textContent, levy: document.getElementById('levy-note').hidden ? '' : document.getElementById('levy-note').textContent })`);
  };
  const saveKind = async (o) => {
    const form = await fillKind(o);
    await p.nav("document.getElementById('txn-form').requestSubmit()", 800);
    const row = (q(`select fee, levy, coalesce(charge_kind,'') from transactions where user_id=${uid()} and note='${o.note}'`)[0] || []).map((c) => String(c).trim());
    return { form, row };
  };
  const f1 = await fillKind({ op: 'Send', provider: 'Airtel Money', amount: 40, note: 'x' });
  const f1m = await fillKind({ op: 'Send', provider: 'MTN Money', amount: 40, note: 'x' });
  const f1p = await fillKind({ op: 'Payment', provider: 'Airtel Money', amount: 40, note: 'x' });
  check('K1', 'Send money asks "Sent to" (same network, other network, bank) for Airtel; Payment asks "Paid for"; MTN has only its own send fee',
    f1.shown && f1.kinds === 'send,other_network,bank' && f1p.shown && f1p.kinds === 'none,merchant' && !f1m.shown, `${f1.kinds} | ${f1p.kinds} | MTN shown ${f1m.shown}`);
  const s1 = await saveKind({ op: 'Send', provider: 'Airtel Money', amount: 40, kind: 'send', note: 'Tariff send 40' });
  check('K2', 'Airtel send K40: K0.74 fee shown and saved, with K0.32 government levy on its own', kw(s1.form.fee) === 0.74 && /K 0\.32 government levy/.test(s1.form.levy) && s1.row.join('/') === '0.74/0.32/send', `${s1.form.fee} "${s1.form.levy}" saved ${s1.row.join('/')}`);
  const s2 = await saveKind({ op: 'Send', provider: 'Airtel Money', amount: 200, kind: 'other_network', note: 'Tariff other network 200' });
  const s3 = await saveKind({ op: 'Send', provider: 'Airtel Money', amount: 500, kind: 'bank', note: 'Tariff bank 500' });
  const s4 = await saveKind({ op: 'Payment', provider: 'Airtel Money', amount: 600, kind: 'merchant', note: 'Tariff merchant 600' });
  const s5 = await saveKind({ op: 'Payment', provider: 'Airtel Money', amount: 100, kind: 'none', note: 'Tariff bill 100' });
  check('K3', 'Airtel 2026 fees: other network K200 = K5.40 (K0.40 levy), bank K500 = K5.00, shop K600 = K5.00, bill = free',
    s2.row.join('/') === '5.40/0.40/other_network' && s3.row.join('/') === '5.00/0.00/bank' && s4.row.join('/') === '5.00/0.00/merchant' && s5.row.join('/') === '0.00/0.00/none',
    [s2, s3, s4, s5].map((s) => s.row.join('/')).join(' | '));
  const s6 = await saveKind({ op: 'Send', provider: 'MTN Money', amount: 40, note: 'Tariff MTN send 40' });
  check('K4', 'MTN typed send keeps the built-in MTN fee (K0.58)', s6.row[0] === '0.58' && +s6.row[1] === 0, s6.row.join('/'));
  // March 2024 holds the imported sample statement: K205 cash-out (K5) and K40.74 send (K0.42 + K0.32 levy).
  await p.go(B + '/reports/profit-loss?month=2024-03', 800);
  const plText = await p.text();
  check('K5', 'Profit & loss shows network charges and the government levy on separate lines, and the tariff date',
    /Mobile money charges\s*\(Airtel \/ MTN fees\)\s*K 5\.42/.test(plText) && /Government mobile money levy\s+K 0\.32/.test(plText) && /4 January 2026/.test(plText), JSON.stringify(plText.slice(plText.indexOf('Money out'), plText.indexOf('Money out') + 260)));
  await p.go(B + '/reports/statement?period=custom&from=2024-03-01&to=2024-03-31', 800);
  const stText = await p.text();
  /* ---- Owner money and transfers between own wallets: on the Statement, not in profit (August 2024) ---- */
  const saveOwn = async (o) => {
    await p.go(B + '/transactions/create');
    await p.eval(`(() => { const f = document.getElementById('txn-form'); const set = (n, v, ev) => { f.elements[n].value = v; f.elements[n].dispatchEvent(new Event(ev || 'change', { bubbles: true })); };
      set('category', '${o.op}'); set('scope', '${o.scope}'); set('provider', 'Airtel Money'); set('amount', '${o.amount}', 'input'); ${o.kind ? `set('kind', '${o.kind}');` : ''}
      f.elements.occurred_on.value = '2024-08-05'; f.elements.note.value = '${o.note}'; return true; })()`);
    await sleep(150);
    await p.nav("document.getElementById('txn-form').requestSubmit()", 800);
    return (q(`select scope, type, amount, fee from transactions where user_id=${uid()} and note='${o.note}'`)[0] || []).map((c) => String(c).trim());
  };
  await p.go(B + '/transactions/create');
  check('W1', 'The form asks "What is this money?": business, owner money, moving between own wallets, personal',
    (await p.eval("[...document.getElementById('scope').options].map(o => o.value).join(',')")) === 'business,owner,transfer,personal' && /What is this money/.test(await p.text()));
  const o1 = await saveOwn({ op: 'Deposit', scope: 'owner', amount: 1000, note: 'Own capital in' });
  const o2 = await saveOwn({ op: 'Send', scope: 'transfer', amount: 300, kind: 'other_network', note: 'To my MTN wallet' });
  const o3 = await saveOwn({ op: 'Deposit', scope: 'business', amount: 500, note: 'August sale' });
  const o4 = await saveOwn({ op: 'Send', scope: 'business', amount: 200, kind: 'send', note: 'August supplier' });
  check('W2', 'Owner money and an own transfer are saved as such (with their fees)', o1[0] === 'owner' && o2[0] === 'transfer' && o2[3] === '5.40' && o3[0] === 'business' && o4[3] === '1.30', [o1, o2, o3, o4].map((r) => r.join('/')).join(' | '));
  // Profit = K500 sale - K200 supplier - fees (K1.30 send + K5.40 transfer) = K293.30; the K1,000 owner money and K300 transfer are not income or spending.
  await p.go(B + '/reports/profit-loss?month=2024-08', 800);
  const plAug = await p.text();
  check('W3', 'Profit & loss counts only business money: K500 in, K200 out, fees K6.70, profit K293.30; owner money and transfers listed apart',
    /profit of K 293\.30/.test(plAug) && /Total income\s+K 500\.00/.test(plAug) && /Not counted in profit/.test(plAug) && /Owner money put into the business\s+K 1,000\.00/.test(plAug) && /Moved out to your other wallets\s+K 300\.00/.test(plAug),
    JSON.stringify(plAug.slice(plAug.indexOf('Total income'), plAug.indexOf('Total income') + 420)));
  await p.go(B + '/reports/statement?period=custom&from=2024-08-01&to=2024-08-31', 800);
  const stAug = await p.text();
  check('W4', 'The Statement still shows all the money: K1,500 in, K500 out, with owner money and the transfer marked',
    /Total money in\s+K 1,500\.00/.test(stAug) && /Total money out\s+K 500\.00/.test(stAug) && /Owner money/.test(stAug) && /Own transfer/.test(stAug), JSON.stringify(stAug.slice(stAug.indexOf('Total money in'), stAug.indexOf('Total money in') + 120)));
  await p.go(B + '/transactions?scope=owner', 800);
  const ownerList = await p.eval("({ rows: document.querySelectorAll('.data-table tbody tr').length, tagged: [...document.querySelectorAll('.data-table tbody .tag--personal')].every(t => /Owner money/.test(t.textContent)) })");
  check('W5', 'The list can be filtered to owner money, and those rows are tagged', ownerList.rows === 1 && ownerList.tagged && /K 1,000\.00/.test(await p.text()), JSON.stringify(ownerList));

  check('K6', 'The statement shows how much of the fees is government levy, and where the fees come from', /of which government levy\s+K 0\.32/.test(stText) && /4 January 2026/.test(stText), (stText.match(/of which government levy[^\n]*\n?[^\n]*/) || [''])[0]);
  check('I8', 'No browser errors while importing', p.takeErrors().filter((e) => !/tesseract|wasm/i.test(e)).length === 0, p.errors.join(' | '));

  /* =============================== Reports ============================== */
  section('Reports: Summary, Statement, Profit & loss');
  // [in, out, fees, rows] the way BizFlow counts them: 'business' = profit (trading in/out,
  // fees from all business-wallet rows), 'cash' = all business-wallet money, 'personal'.
  const sums = (from, to, sc = 'business') => {
    const rows = sc === 'personal' ? "scope='personal'" : "scope in ('business','owner','transfer')";
    const trade = sc === 'business' ? " and scope='business'" : '';
    return q(`select coalesce(sum(case when type='income'${trade} then amount end),0), coalesce(sum(case when type='expense'${trade} then amount end),0), coalesce(sum(fee),0), count(*) from transactions where user_id=${uid()} and ${rows} ${from ? `and occurred_on >= '${from}'` : ''} ${to ? `and occurred_on <= '${to}'` : ''}`)[0].map(Number);
  };
  await p.go(B + '/reports');
  const monthEnd = ymd(new Date(today.getFullYear(), today.getMonth() + 1, 0));
  const m = sums(YM + '-01', monthEnd);
  const card = await p.eval("[...document.querySelectorAll('.summary-card .balance-card__row dd')].map(d => d.textContent.trim())");
  check('R1', 'Summary (this month): money in, spent and fees match the records', kw(card[0]) === m[0] && kw(card[1]) === m[1] && Math.abs(kw(card[2]) - m[2]) < 0.01, card.join(' / ') + ' vs ' + m.join(' / '));
  check('R2', 'Summary: money left after costs = in − spent − fees', Math.abs(kw(await p.eval("document.querySelector('.summary-card .balance-card__amount').textContent")) - (m[0] - m[1] - m[2])) < 0.01);
  check('R3', 'Personal spending is kept out and shown on its own line', /Personal spending/.test(await p.text()) && card.every((c) => !c.includes('120.00')));
  await p.go(B + '/reports?period=all');
  const a = sums(null, null);
  check('R4', 'Summary (all time) matches the records', kw((await p.eval("[...document.querySelectorAll('.summary-card .balance-card__row dd')].map(d => d.textContent)"))[0]) === a[0]);
  await p.eval("const s = document.getElementById('period-select'); s.value = 'last-month'; s.dispatchEvent(new Event('change', { bubbles: true }))"); await sleep(1800);
  // Last month also holds rows from the made-up statements (fixed October 2026 dates), so
  // compare with the records rather than only the K2,000 sale typed earlier.
  const lm = sums(ymd(lastMonth).slice(0, 7) + '-01', ymd(new Date(today.getFullYear(), today.getMonth(), 0)));
  const lmCard = await p.eval("[...document.querySelectorAll('.summary-card .balance-card__row dd')].map(d => d.textContent.trim())");
  check('R5', 'Changing the Period list reloads with that period', /period=last-month/.test(await p.path()) && lm[0] >= 2000 && kw(lmCard[0]) === lm[0] && kw(lmCard[1]) === lm[1], lmCard.join(' / ') + ' vs ' + lm.join(' / '));
  await p.go(B + '/reports');
  await p.eval("const s = document.getElementById('period-select'); s.value = 'custom'; s.dispatchEvent(new Event('change', { bubbles: true }))"); await sleep(500);
  check('R6', '"Custom dates…" opens one calendar with From and To', await p.eval("!!document.querySelector('.calendar-pop:not([hidden])') && /From/.test(document.querySelector('.calendar-pop').innerText) && /To/.test(document.querySelector('.calendar-pop').innerText)"));
  await p.go(B + `/reports?period=custom&from=${YM}-01&to=${TODAY}`);
  check('R7', 'A custom date range shows its dates and figures', /Custom|–/.test(await p.eval("document.getElementById('period-select').selectedOptions[0].textContent")) && kw((await p.eval("[...document.querySelectorAll('.summary-card .balance-card__row dd')].map(d => d.textContent)"))[0]) === sums(YM + '-01', TODAY)[0]);
  await p.go(B + '/reports/statement?period=all');
  const ledgerRows = await p.eval("document.querySelectorAll('.statement-table tbody tr').length - 2");
  const closing = kw(await p.eval("document.querySelector('.statement-summary__item--balance strong').textContent"));
  const cashAll = sums(null, null, 'cash'); // the Statement includes owner money and own transfers
  check('R8', 'Statement lists every business-wallet transaction with a running balance', ledgerRows === cashAll[3], `${ledgerRows} rows vs ${cashAll[3]}`);
  check('R9', 'Statement closing balance = in − out − fees', Math.abs(closing - (cashAll[0] - cashAll[1] - cashAll[2])) < 0.01, `${closing}`);
  const lastBal = kw(await p.eval("[...document.querySelectorAll('.statement-table tbody tr')].slice(-2, -1)[0].lastElementChild.textContent"));
  check('R10', 'The last running balance equals the closing balance', Math.abs(lastBal - closing) < 0.01);
  await p.go(B + `/reports/statement?period=this-month`);
  const open = kw(await p.eval("document.querySelector('.statement-row--opening td:last-child').textContent"));
  const before_ = q(`select coalesce(sum(case when type='income' then amount else -amount end),0) - coalesce(sum(fee),0) from transactions where user_id=${uid()} and scope in ('business','owner','transfer') and occurred_on < '${YM}-01'`)[0].map(Number)[0];
  check('R11', 'Opening balance carries over from earlier months', Math.abs(open - before_) < 0.01, `${open} vs ${before_}`);
  await p.go(B + '/reports/profit-loss');
  const plTxt = (await p.text()).replace(/\s+/g, ' ');
  check('R12', 'Profit & loss shows the month\'s profit in plain words', new RegExp(`business made a (profit|loss) of K ${(Math.abs(m[0] - m[1] - m[2])).toLocaleString('en-US', { minimumFractionDigits: 2 })}`).test(plTxt), plTxt.match(/business made a[^\n]*/)?.[0]);
  check('R13', 'Profit & loss shows the last 6 months', (await p.eval("document.querySelectorAll('.pl ~ * tbody tr, #profit-loss table:last-of-type tbody tr').length")) === 6 || (await p.eval("[...document.querySelectorAll('#profit-loss table')].pop().querySelectorAll('tbody tr').length")) === 6);
  await p.nav("document.querySelector('a[aria-label=\"Previous month\"]').click()", 800);
  const lmPl = (await p.text()).replace(/\s+/g, ' ');
  check('R14', 'Month arrows move to the previous month', (await p.path()).includes('month=' + ymd(lastMonth).slice(0, 7)) && new RegExp(`business made a (profit|loss) of K ${(Math.abs(lm[0] - lm[1] - lm[2])).toLocaleString('en-US', { minimumFractionDigits: 2 })}`).test(lmPl), lmPl.match(/business made a[^\n]{0,40}/)?.[0]);
  await p.go(B + '/statement?period=this-year');
  check('R15', 'Old /statement address opens the Statement tab', (await p.path()) === '/reports/statement?period=this-year');

  section('PDF downloads');
  for (const [id, url, name] of [['F1', '/reports?period=all', 'BizFlow-Summary-All-time.pdf'], ['F2', '/reports/statement?period=all', 'BizFlow-Statement-All-time.pdf'], ['F3', '/reports/profit-loss?month=' + YM, `BizFlow-Profit-and-loss-${today.toLocaleString('en-GB', { month: 'long' })}-${today.getFullYear()}.pdf`]]) {
    await p.go(B + url);
    const n0 = p.downloads.length; const u0 = await p.path();
    // Click Download PDF; if the browser reports no download (a rare headless hiccup), click once more.
    for (let attempt = 0; attempt < 2 && !(p.downloads[n0] && p.downloads[n0].secs); attempt++) {
      await p.eval("[...document.querySelectorAll('.report-head a')].find(a => /Download PDF/.test(a.textContent)).click()");
      for (let i = 0; i < 40 && !(p.downloads[n0] && p.downloads[n0].secs); i++) await sleep(250);
    }
    const d = p.downloads[n0] || {};
    const file = d.name ? path.join(p.dl, d.name) : '';
    check(id, `Download PDF gives ${name} within 5 seconds, page stays open`, d.name === name && d.secs < 5 && fs.existsSync(file) && fs.readFileSync(file).subarray(0, 5).toString() === '%PDF-' && (await p.path()) === u0, `${d.name} ${d.secs}s`);
  }
  check('F4', 'No browser errors on Reports', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  /* ============================== Marketing ============================= */
  section('Marketing');
  await p.go(B + '/marketing', 900);
  const mk = await p.eval(`({ cards: document.querySelectorAll('.mk-card').length, withPic: [...document.querySelectorAll('.mk-card')].filter(c => c.firstElementChild.classList.contains('mk-photo')).length,
    tries: document.querySelectorAll('.mk-card__try').length, sections: document.querySelectorAll('section.mk-section[id^="tips-"]').length,
    steps: document.querySelectorAll('.mk-steps > .mk-step').length, examples: document.querySelectorAll('.mk-step__example').length })`);
  check('M1', 'All 18 tips are picture cards (picture above the words) with a "Try this today" line, in 6 topics', mk.cards === 18 && mk.withPic === 18 && mk.tries === 18 && mk.sections === 6, JSON.stringify(mk));
  check('M2', 'Posting on WhatsApp and Facebook is one column of 6 steps, each with a picture and an example post', mk.steps === 6 && mk.examples === 6
    && await p.eval("getComputedStyle(document.querySelector('.mk-steps')).gridTemplateColumns.split(' ').length === 1 && [...document.querySelectorAll('.mk-step')].every(s => s.firstElementChild.classList.contains('mk-photo'))"));
  check('M3', 'Advice on photos, prices, stock and fast replies is there, as six posting steps', await p.eval("['photo','price','(stock|available)','(repl|respond)'].every(w => new RegExp(w,'i').test(document.body.innerText)) && document.querySelectorAll('.mk-step').length === 6 && !/Before you post|Ready-made replies/.test(document.body.innerText)"));
  check('M4', 'The page opens straight on the tips (no opening banner or topic buttons)', await p.eval("!document.querySelector('.mk-hero, .mk-jump') && document.querySelector('.app-content h2')?.closest('section')?.id === 'tips-keeping-customers-coming-back'"));
  check('M5', 'The Posting Plan is gone (no plan form, no reminder calendar file)', !(await p.eval("!!document.getElementById('posting-plan') || /posting plan/i.test(document.body.innerText)"))
    && (await p.eval(`fetch('${B}/marketing/reminder.ics', {credentials:'same-origin', redirect:'manual'}).then(r => r.status)`)) === 404);
  await p.go(B + '/dashboard', 800);
  check('M6', 'The dashboard shows no posting reminder', !(await p.eval("!!document.getElementById('post-reminder')")));
  await p.go(B + '/marketing', 900);
  check('M7', 'Every tip and posting step shows its own drawing (24, none repeated)', await p.eval("(() => { const a = [...document.querySelectorAll('.mk-card svg.mk-art, .mk-step svg.mk-art')].map(s => s.innerHTML); return a.length === 24 && new Set(a).size === 24; })()"));
  check('M8', 'No browser errors on Marketing', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  /* ======================== Phone size and speed ======================== */
  section('Entry-level phone (360 × 640)');
  await p.size(360, 640, true);
  const phonePages = ['/', '/login', '/register', '/dashboard', '/transactions', '/transactions/create', '/transactions/upload-photos', '/transactions/upload-pdf', '/reports', '/reports/statement', '/reports/profit-loss', '/marketing', '/profile', '/profile/password', '/profile/delete', '/privacy'];
  for (const pg of phonePages) {
    const signedOutPage = ['/', '/login', '/register', '/privacy'].includes(pg);
    if (['/login', '/register'].includes(pg)) continue; // checked below while signed out
    await p.go(B + pg, 700);
    const sw = await p.eval('document.documentElement.scrollWidth');
    const small = await p.eval(`[...document.querySelectorAll('a.btn, button.btn, .bottom-nav a, .toolbar__pick, input.field__input, select.field__input')].filter(e => e.offsetParent && e.getBoundingClientRect().height < 40).map(e => (e.textContent || e.name || e.className).trim().slice(0, 20))`);
    check('S' + pg, `Phone: ${pg} fits the screen (no sideways scrolling), buttons big enough to tap`, sw <= 360 && small.length === 0, `width ${sw}${small.length ? ', small: ' + small.join(', ') : ''}`);
    if (!signedOutPage) check('S-nav' + pg, `Phone: ${pg} has the bottom menu`, await p.eval("!!document.querySelector('.bottom-nav') && getComputedStyle(document.querySelector('.bottom-nav')).display !== 'none'"));
    await p.shot(`phone${pg.replace(/\//g, '_') || '_home'}.png`);
  }
  check('S-err', 'No browser errors at phone size', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  section('Speed on a slow connection');
  await p.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6 * 1024 * 1024 / 8, uploadThroughput: 750 * 1024 / 8 });
  await p.send('Network.setCacheDisabled', { cacheDisabled: true });
  // First visit: nothing saved on the phone yet, so the offline helper must not serve files.
  await p.send('Network.setBypassServiceWorker', { bypass: true });
  const speed = [];
  for (const pg of ['/dashboard', '/transactions', '/transactions/create', '/reports', '/marketing']) {
    await p.go(B + pg, 300);
    const t = await p.eval(`(() => { const n = performance.getEntriesByType('navigation')[0]; const res = performance.getEntriesByType('resource');
      const bytes = (n.transferSize || 0) + res.reduce((s, r) => s + (r.transferSize || 0), 0);
      return { load: Math.round(n.loadEventEnd), dcl: Math.round(n.domContentLoadedEventEnd), kb: Math.round(bytes / 1024) }; })()`);
    speed.push({ page: pg, ...t });
    check('V' + pg, `Slow 3G-like phone: ${pg} usable in under 5 s`, t.dcl < 5000, `${(t.dcl / 1000).toFixed(1)} s to use, ${(t.load / 1000).toFixed(1)} s fully loaded, ${t.kb} KB`);
  }
  fs.writeFileSync(path.join(OUT, 'speed.json'), JSON.stringify(speed, null, 2));
  await p.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  await p.send('Network.setCacheDisabled', { cacheDisabled: false });
  await p.send('Network.setBypassServiceWorker', { bypass: false });

  /* =============================== Profile ============================== */
  section('Profile and deleting an account');
  await p.size(1366, 768);
  await p.go(B + '/profile');
  await p.nav(`(() => { const f = document.getElementById('name').form; f.querySelector('#name').value = 'QA Trader Two'; f.querySelector('#phone').value = '0970000123'; f.querySelector('#business_name').value = 'QA Shop'; f.submit(); })()`, 800);
  const opts = await p.eval("[...document.querySelectorAll('.option-list__item .option-list__title')].map(t => t.textContent.trim())");
  check('U20', 'Profile is one column and lists Change password, Delete my account, then How we handle your data last', JSON.stringify(opts) === JSON.stringify(['Change password', 'Delete my account', 'How we handle your data']) && !(await p.eval("!!document.querySelector('#current_password, #delete_password')")), opts.join(' / '));
  await p.nav("[...document.querySelectorAll('.option-list__item')].find(a => /Change password/.test(a.textContent)).click()");
  check('U21', 'Change password opens its own page, with a way back to Profile', (await p.path()) === '/profile/password' && await p.eval("!!document.getElementById('current_password') && !!document.querySelector('a[href$=\"/profile\"]')"));
  await p.go(B + '/profile');
  await p.nav("[...document.querySelectorAll('.option-list__item')].find(a => /How we handle/.test(a.textContent)).click()");
  check('U22', 'How we handle your data opens the privacy page', (await p.path()) === '/privacy');
  await p.go(B + '/profile');
  await p.nav(`(() => { const f = document.getElementById('name').form; f.querySelector('#name').value = 'QA Trader Two'; f.querySelector('#phone').value = '0970000123'; f.querySelector('#business_name').value = 'QA Shop'; f.submit(); })()`, 800);
  check('U1', 'Profile changes are saved and shown', /updated/.test(await p.flash()) && /QA Trader Two/.test(await p.text()) && q1(`select business_name from users where id=${uid()}`) === 'QA Shop');
  await p.go(B + '/dashboard', 800);
  check('U1b', 'Top right shows only the business name; the phone number appears nowhere', (await p.eval("(document.querySelector('.app-topbar__user')||{}).textContent||''")).trim() === 'QA Shop' && !(await p.text()).includes('0970000123'));
  await p.go(B + '/reports/statement');
  check('U2', 'The Statement uses the new name and never shows the mobile number', /QA Trader Two/.test(await p.text()) && !/0970000123|Mobile number/i.test(await p.text()));
  // Change password on Profile.
  const changePw = async (cur, next) => {
    await p.go(B + '/profile/password');
    await p.nav(`(() => { const f = document.getElementById('current_password').form; f.querySelector('#current_password').value = ${JSON.stringify(cur)}; f.querySelector('#new_password').value = ${JSON.stringify(next)}; f.submit(); })()`, 700);
    return { errs: await p.eval("[...document.querySelectorAll('#change-password .field__error')].map(e => e.textContent.trim()).join(' | ')"), flash: await p.flash() };
  };
  const hash0 = q1(`select password_hash from users where id=${uid()}`);
  const w1 = await changePw('not-my-password', 'NewPassword-123');
  check('U6', 'Change password: a wrong current password is refused', /not your current password/.test(w1.errs) && q1(`select password_hash from users where id=${uid()}`) === hash0, w1.errs);
  const w2 = await changePw(PW, 'short');
  check('U7', 'Change password: a new password under 8 characters is refused', /at least 8/.test(w2.errs) && q1(`select password_hash from users where id=${uid()}`) === hash0, w2.errs);
  const w3 = await changePw(PW, PW);
  check('U8', 'Change password: the same password again is refused', /different/.test(w3.errs), w3.errs);
  const NEWPW = PW + '-new';
  const ok1 = await changePw(PW, NEWPW);
  check('U9', 'Change password works and says so', /password has been changed/.test(ok1.flash) && q1(`select password_hash from users where id=${uid()}`) !== hash0, ok1.flash);
  check('U10', 'Still signed in after changing the password', (await p.path()) === '/profile');
  await p.nav("document.querySelector('form[action$=\"/logout\"]').submit()");
  const signIn = async (pw) => { await p.go(B + '/login'); await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = ${JSON.stringify(pw)}; f.submit(); })()`); return p.path(); };
  check('U11', 'The old password no longer works', (await signIn(PW)).startsWith('/login'));
  check('U12', 'The new password works', (await signIn(NEWPW)) === '/dashboard');
  for (let i = 0; i < 5; i++) await changePw('guess-' + i, 'Another-12345');
  const paused = await changePw(NEWPW, 'Another-12345');
  check('U13', 'Guessing the current password on Profile is paused after 5 tries', /Too many wrong passwords/.test(paused.errs), paused.errs);
  await p.nav("document.querySelector('form[action$=\"/logout\"]').submit()");
  await p.go(B + '/login');
  check('U14', 'Log in page links to "Forgot your password?" (email code reset)', await p.eval("!!document.querySelector('.auth-card__forgot a[href$=\"/forgot-password\"]')"));
  // Administrator reset (command line).
  const out = execFileSync(PHP, [path.join(APP, 'bin/reset-password.php'), EMAIL], { encoding: 'utf8', env: { ...process.env, BIZFLOW_TEST: '1' } });
  const temp = (out.match(/Temporary password: (\S+)/) || [])[1] || '';
  check('U15', 'Administrator reset gives a temporary password and lifts the pause', temp.length >= 12 && +q1(`select count(*) from login_attempts where email='${EMAIL}'`) === 0, out.split('\n')[0]);
  check('U16', 'The temporary password signs in', (await signIn(temp)) === '/dashboard');
  const back = await changePw(temp, PW);
  check('U17', 'The trader can then set their own password on Profile', /password has been changed/.test(back.flash), back.flash);
  check('U18', 'The administrator reset did not touch the transactions', +q1(`select count(*) from transactions where user_id=${uid()}`) > 0);

  // Second account: delete it through the Profile page.
  await p.nav("document.querySelector('form[action$=\"/logout\"]').submit()");
  await signUpUI(p, 'QA Delete', EMAIL2, PW);
  await p.go(B + '/transactions/create');
  await p.nav(`(() => { const f = document.getElementById('txn-form'); f.elements.category.value='Deposit'; f.elements.provider.value='Airtel Money'; f.elements.amount.value='99'; f.requestSubmit(); })()`, 800);
  const uid2 = +q1(`select id from users where email='${EMAIL2}'`);
  await p.go(B + '/profile');
  await p.nav("[...document.querySelectorAll('.option-list__item')].find(a => /Delete my account/.test(a.textContent)).click()");
  check('U19', 'Delete my account opens its own page from the Profile list', (await p.path()) === '/profile/delete' && await p.eval("!!document.getElementById('delete_password')"));
  await p.nav(`(() => { const f = document.getElementById('delete_password').form; f.querySelector('[name=confirm_delete]').checked = true; f.querySelector('#delete_password').value = 'wrong'; f.submit(); })()`, 800);
  check('U3', 'Deleting an account needs the right password', +q1(`select count(*) from users where id=${uid2}`) === 1);
  await p.nav(`(() => { const f = document.getElementById('delete_password').form; f.querySelector('[name=confirm_delete]').checked = true; f.querySelector('#delete_password').value = '${PW}'; f.submit(); })()`, 800);
  check('U4', 'Deleting an account removes the account and all its transactions', +q1(`select count(*) from users where id=${uid2}`) === 0 && +q1(`select count(*) from transactions where user_id=${uid2}`) === 0 && (await p.path()).startsWith('/login'), await p.path());
  check('U5', 'No browser errors on Profile', p.takeErrors().length === 0, (p.lastErrors || []).join(' | '));

  await p.size(360, 640, true);
  for (const pg of ['/login', '/register']) {
    await p.go(B + pg, 600);
    check('S' + pg, `Phone: ${pg} fits the screen`, (await p.eval('document.documentElement.scrollWidth')) <= 360);
    await p.shot(`phone${pg.replace(/\//g, '_')}.png`);
  }
} catch (e) {
  check('X', 'Test run finished without crashing', false, e.stack);
} finally {
  p.close();
  saveResults(path.join(OUT, 'results-main.json'));
  const after = { users: +q1('select count(*) from users'), txns: +q1('select count(*) from transactions') };
  console.log('\nData before:', before, ' after (incl. QA account):', after);
  const pass = results.filter((r) => r.pass).length;
  console.log(`\n${pass} of ${results.length} checks passed`);
}
