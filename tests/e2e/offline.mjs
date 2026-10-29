// Phase 9a: offline entry with a real server outage. BizFlow runs on PHP's
// built-in server here so the test can switch the "network" (server) off and on.
import { spawn } from 'node:child_process';
import fs from 'node:fs'; import path from 'node:path';
import { HERE, OUT, APP, PHP, sleep, q, q1, section, check, saveResults, launch, results } from './lib.mjs';

const { EMAIL, PW } = JSON.parse(fs.readFileSync(path.join(OUT, 'account.json'), 'utf8'));
const B = 'http://127.0.0.1:8765';
let server = null;
async function startServer() {
  server = spawn(PHP, ['-S', '127.0.0.1:8765', path.join(HERE, 'router.php')], { cwd: APP, stdio: 'ignore', env: { ...process.env, BIZFLOW_TEST: '1' } });
  for (let i = 0; i < 40; i++) { try { await fetch(B + '/api/health'); return; } catch {} await sleep(250); }
}
const stopServer = () => { server.kill(); return sleep(800); };
const uid = +q1(`select id from users where email='${EMAIL}'`);
const count = () => +q1(`select count(*) from transactions where user_id=${uid}`);
const fill = (amount, op = 'Deposit') => `(() => { const f = document.getElementById('txn-form'); f.elements.category.value = '${op}';
  f.elements.provider.value = 'Airtel Money'; f.elements.amount.value = '${amount}'; f.elements.note.value = 'offline ${amount}'; f.requestSubmit(); return true; })()`;
const queue = `JSON.parse(localStorage.getItem('bizflow-queue-' + document.body.dataset.userId) || '[]').length`;
const banner = `(document.getElementById('offline-status') || {}).innerText || ''`;
const alertText = `(document.querySelector('.form-panel .alert:not([hidden]), #txn-form ~ .alert, .alert--success, .alert--error') || {}).textContent || ''`;

await startServer();
const p = await launch(9403);
section('Offline entry (weak or no network)');
try {
  await p.size(360, 640, true);
  await p.go(B + '/login');
  await p.nav(`(() => { const f = document.querySelector('.auth-card form'); f.querySelector('#email').value = '${EMAIL}'; f.querySelector('#password').value = '${PW}'; f.submit(); })()`);
  await sleep(3000);
  const st = await p.eval(`(async () => { const r = await navigator.serviceWorker.getRegistration(); const k = await (await caches.open('bizflow-offline-v1')).keys(); return { active: !!(r && r.active), cached: k.map(x => new URL(x.url).pathname) }; })()`);
  check('O1', 'After signing in, the Add transaction page is saved on the phone', st.active && st.cached.includes('/transactions/create'), `${st.cached.length} files saved`);
  const c0 = count();

  await stopServer();
  await p.go(B + '/reports');
  check('O2', 'Server unreachable: the saved Add transaction form still opens', await p.eval(`!!document.querySelector('#txn-form[data-offline="1"]')`));
  await p.eval(fill(120)); await sleep(2500);
  check('O3', 'Saving while the server is unreachable keeps the entry on the device', (await p.eval(queue)) === 1 && /saved on this device/i.test(await p.eval(alertText)), await p.eval(alertText));

  await p.send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: -1, uploadThroughput: -1 }); await sleep(300);
  await p.eval(fill(75, 'Send')); await sleep(800);
  check('O4', 'Phone fully offline: a second entry is kept too, and a banner says 2 are waiting', (await p.eval(queue)) === 2 && /You are offline/.test(await p.eval(banner)) && /2 transactions saved on this device/.test(await p.eval(banner)), (await p.eval(banner)).replace(/\s+/g, ' '));
  await p.eval(`(() => { const f = document.getElementById('txn-form'); f.elements.amount.value = ''; f.requestSubmit(); })()`); await sleep(400);
  check('O5', 'Offline, an entry with no amount is still refused', (await p.eval(queue)) === 2);
  check('O6', 'Nothing reached the server while offline', count() === c0);
  await p.shot('offline-banner.png');

  await startServer();
  await p.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  for (let i = 0; i < 20 && (await p.eval(queue)) > 0; i++) await sleep(500);
  await sleep(1500);
  check('O7', 'When the network returns, waiting entries are sent by themselves', (await p.eval(queue)) === 0 && count() === c0 + 2, `${count() - c0} saved`);
  check('O8', 'Each entry is saved once with its fee worked out', +q1(`select count(*) from transactions where user_id=${uid} and note in ('offline 120','offline 75')`) === 2 && +q1(`select fee from transactions where user_id=${uid} and note='offline 75'`) > 0);
  await p.shot('synced-banner.png');

  // A retry on a weak line (same entry sent twice) never makes two rows.
  const tok = await p.eval(`fetch('${B}/api/csrf', {credentials:'same-origin'}).then(r => r.json())`);
  const ref = 'qa-dup-' + Date.now();
  const post = `(() => { const fd = new FormData(); Object.entries({ _csrf: '${tok.token}', user_id: '${tok.user_id}', client_ref: '${ref}', category: 'Deposit', provider: 'MTN Money', amount: '42', occurred_on: new Date().toISOString().slice(0,10), scope: 'business', is_agent: '0' }).forEach(([k, v]) => fd.append(k, v));
    return fetch('${B}/transactions/sync', { method: 'POST', body: fd, credentials: 'same-origin' }).then(r => r.json()); })()`;
  const a = await p.eval(post); const b = await p.eval(post);
  check('O9', 'Sending the same entry twice saves it only once', a.ok && b.ok && b.duplicate === true && +q1(`select count(*) from transactions where client_ref='${ref}'`) === 1, JSON.stringify(b));

  await p.go(B + '/transactions/create');
  await p.nav(fill(33));
  check('O10', 'Online, saving goes straight through with the usual message', (await p.eval('location.pathname')) === '/transactions' && /Transaction recorded/.test(await p.text()));

  await p.go(B + '/dashboard');
  await p.nav(`document.getElementById('logout-form').requestSubmit()`); await sleep(1000);
  check('O11', 'Signing out removes the page saved on the phone', (await p.eval(`(async () => !!(await caches.match('/transactions/create')))()`)) === false);
  await stopServer();
  await p.go(B + '/transactions/create');
  check('O12', 'Offline after signing out, no account details are shown', /You are offline/.test(await p.text()) && !(await p.eval(`!!document.getElementById('txn-form')`)));
} catch (e) {
  check('OX', 'Offline test finished without crashing', false, e.stack);
} finally {
  p.close(); try { server.kill(); } catch {}
  saveResults(path.join(OUT, 'results-offline.json'));
  // Remove the test accounts so the real data is left exactly as it was.
  q(`delete t from transactions t join users u on u.id=t.user_id where u.email like 'qa-phase9%@example.test'; delete from users where email like 'qa-phase9%@example.test'; delete from login_attempts;`);
  console.log(`\n${results.filter((r) => r.pass).length} of ${results.length} checks passed`);
}
