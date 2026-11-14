// Admin-panel integration checks use only the isolated bizflow_test database.
// The web process runs with the same restricted DB identity used in production.
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { spawn, execFileSync } from 'node:child_process';
import { APP, PHP, q, q1, section, check, saveResults, results } from './lib.mjs';

const port = 9413;
const base = `http://127.0.0.1:${port}`;
const suffix = crypto.randomBytes(6).toString('hex');
const adminEmail = `qa-admin-${suffix}@example.test`;
let currentAdminEmail = adminEmail;
const adminPassword = `QaAdmin-${crypto.randomBytes(12).toString('hex')}`;
let currentAdminPassword = adminPassword;
const coAdminEmail = `qa-coadmin-${suffix}@example.test`;
const userEmail = `qa-admin-user-${suffix}@example.test`;
const unverifiedEmail = `qa-admin-user-unverified-${suffix}@example.test`;
const smsUserEmail = `qa-admin-user-sms-${suffix}@example.test`;
const termsEmail = `qa-admin-user-terms-${suffix}@example.test`;
const termsVersion = (fs.readFileSync(path.join(APP, "app", "Models", "User.php"), "utf8").match(/TERMS_VERSION = '([^']+)'/) || [])[1];
const smsPhone = `+260975${crypto.randomInt(1000000, 10000000)}`;
const userPassword = `QaUser-${crypto.randomBytes(12).toString('hex')}`;
const nextPassword = `QaNext-${crypto.randomBytes(12).toString('hex')}`;
const dbUser = `bf_admin_${suffix}`;
const dbPassword = crypto.randomBytes(24).toString('hex');
const privateSentinel = `PRIVATE-FINANCIAL-${suffix}`;
let server;
let adminId;
let userId;
let unverifiedUserId;
let smsUserId;

class Client {
  constructor() { this.cookies = new Map(); }
  cookieHeader() { return [...this.cookies].map(([key, value]) => `${key}=${value}`).join('; '); }
  keep(res) {
    for (const cookie of res.headers.getSetCookie()) {
      const [pair] = cookie.split(';');
      const i = pair.indexOf('=');
      if (i < 0) continue;
      const key = pair.slice(0, i).trim(), value = pair.slice(i + 1);
      if (!value || /max-age=0/i.test(cookie)) this.cookies.delete(key);
      else this.cookies.set(key, value);
    }
  }
  async request(route, method = 'GET', data = null) {
    const options = { method, redirect: 'manual', headers: { cookie: this.cookieHeader() } };
    if (data) {
      options.headers['content-type'] = 'application/x-www-form-urlencoded';
      options.body = new URLSearchParams(data);
    }
    const res = await fetch(base + route, options);
    this.keep(res);
    res.text_ = await res.text();
    return res;
  }
  async token(route) {
    const res = await this.request(route);
    return (res.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  }
  async post(route, data) { return this.request(route, 'POST', data); }
}

function totp(secret) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const char of secret) bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
  const bytes = Buffer.alloc(Math.floor(bits.length / 8));
  for (let i = 0; i < bytes.length; i++) bytes[i] = parseInt(bits.slice(i * 8, i * 8 + 8), 2);
  const counter = BigInt(Math.floor(Date.now() / 30000));
  const message = Buffer.alloc(8);
  message.writeBigUInt64BE(counter);
  const digest = crypto.createHmac('sha1', bytes).update(message).digest();
  const offset = digest[19] & 15;
  const value = ((digest[offset] & 127) << 24) | ((digest[offset + 1] & 255) << 16)
    | ((digest[offset + 2] & 255) << 8) | (digest[offset + 3] & 255);
  return String(value % 1000000).padStart(6, '0');
}

function addAdminDbGrants() {
  // The same list bin/setup.php grants to the real admin database login.
  const list = JSON.parse(execFileSync(PHP, ['-r', 'echo json_encode(require $argv[1]);', path.join(APP, 'database', 'admin-grants.php')], { encoding: 'utf8' }));
  const views = list.views;
  const routines = list.procedures;
  const grants = [
    `CREATE USER '${dbUser}'@'127.0.0.1' IDENTIFIED BY '${dbPassword}'`,
    ...views.map((view) => `GRANT SELECT ON bizflow_test.${view} TO '${dbUser}'@'127.0.0.1'`),
    ...routines.map((routine) => `GRANT EXECUTE ON PROCEDURE bizflow_test.${routine} TO '${dbUser}'@'127.0.0.1'`),
  ];
  q(grants.join(';'));
}

function verifyDbIsolation() {
  const code = [
    "$pdo = new PDO('mysql:host=127.0.0.1;dbname=bizflow_test;charset=utf8mb4', getenv('DB_ADMIN_USER'), getenv('DB_ADMIN_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);",
    "$pdo->query('SELECT id,email,account_status FROM admin_user_accounts')->fetchAll();",
    "try { $pdo->query('SELECT * FROM transactions')->fetchAll(); exit(4); } catch (PDOException $e) { echo 'financial_read_denied '; }",
    "try { $pdo->exec(\"UPDATE admin_user_accounts SET account_status='suspended'\"); exit(5); } catch (PDOException $e) { echo 'direct_account_write_denied'; }",
  ].join(' ');
  const output = execFileSync(PHP, ['-r', code], {
    encoding: 'utf8',
    env: { ...process.env, DB_ADMIN_USER: dbUser, DB_ADMIN_PASS: dbPassword },
  });
  check('DB1', 'Restricted admin DB identity reads account view but cannot read financial tables or write through views', /financial_read_denied direct_account_write_denied/.test(output), output);
}

async function waitForServer() {
  for (let i = 0; i < 80; i++) {
    try {
      const response = await fetch(base + '/admin/login');
      if (response.status === 200) return;
    } catch {}
    await new Promise((resolve) => setTimeout(resolve, 250));
  }
  throw new Error('PHP test server did not start.');
}

function sqlString(value) {
  return "'" + String(value).replace(/\\/g, '\\\\').replace(/'/g, "''") + "'";
}

try {
  q(`DELETE FROM users WHERE email LIKE 'qa-admin-user-%@example.test'`);
  q(`DELETE FROM admin_users WHERE email LIKE 'qa-admin-%@example.test'`);
  addAdminDbGrants();

  const userHash = execFileSync(PHP, ['-r', 'echo password_hash(getenv("TEST_PASSWORD"), PASSWORD_DEFAULT);'], {
    encoding: 'utf8',
    env: { ...process.env, TEST_PASSWORD: userPassword },
  }).trim();
  q(`INSERT INTO users (name,email,phone,password_hash,business_name,email_verified_at,terms_version,terms_accepted_at)
     VALUES ('Admin Privacy Test',${sqlString(userEmail)},'+260971234567',${sqlString(userHash)},'Private business label',NOW(),${sqlString(termsVersion)},NOW())`);
  q(`INSERT INTO users (name,email,password_hash) VALUES ('Terms Later Test',${sqlString(termsEmail)},${sqlString(userHash)})`);
  userId = Number(q1(`SELECT id FROM users WHERE email=${sqlString(userEmail)}`));
  q(`INSERT INTO users (name,email,password_hash,business_name)
     VALUES ('Unverified Account Test',${sqlString(unverifiedEmail)},${sqlString(userHash)},'Private business label')`);
  unverifiedUserId = Number(q1(`SELECT id FROM users WHERE email=${sqlString(unverifiedEmail)}`));
  q(`INSERT INTO users (name,email,phone,password_hash,business_name,phone_verified_at)
     VALUES ('Verified Phone Test',${sqlString(smsUserEmail)},${sqlString(smsPhone)},${sqlString(userHash)},'Private business label',NOW())`);
  smsUserId = Number(q1(`SELECT id FROM users WHERE email=${sqlString(smsUserEmail)}`));
  q(`INSERT INTO transactions (user_id,type,category,amount,note,occurred_on)
     VALUES (${userId},'expense','Withdraw',987654.32,${sqlString(privateSentinel)},CURDATE())`);
  q(`INSERT INTO statement_checks (user_id,provider,rows_read,opening,statement_closing,bizflow_closing,matches)
     VALUES (${userId},'Private provider',1,123.456,789.012,789.012,1)`);

  execFileSync(PHP, [path.join(APP, 'bin', 'admin-create.php')], {
    encoding: 'utf8',
    env: { ...process.env, BIZFLOW_TEST: '1', ADMIN_EMAIL: adminEmail, ADMIN_PASSWORD: adminPassword, ADMIN_NAME: 'QA Administrator' },
  });
  adminId = Number(q1(`SELECT id FROM admin_users WHERE email=${sqlString(adminEmail)}`));

  server = spawn(PHP, ['-S', `127.0.0.1:${port}`, path.join(APP, 'tests', 'e2e', 'router.php')], {
    cwd: APP,
    env: { ...process.env, BIZFLOW_TEST: '1', DB_ADMIN_USER: dbUser, DB_ADMIN_PASS: dbPassword },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  server.stdout.on('data', (chunk) => process.stdout.write(chunk));
  server.stderr.on('data', (chunk) => process.stderr.write(chunk));
  await waitForServer();

  const userClient = new Client();
  const adminClient = new Client();
  const anonymous = new Client();
  section('Administrator access controls');
  const deniedAnonymous = await anonymous.request('/api/admin/users');
  check('AC1', 'Anonymous API request is denied', deniedAnonymous.status === 401, String(deniedAnonymous.status));
  const anonPage = await anonymous.request('/admin');
  check('AC2', 'Anonymous admin page redirects to the separate admin login', anonPage.status === 302 && /\/admin\/login/.test(anonPage.headers.get('location') || ''));

  const loginToken = await userClient.token('/login');
  const traderLogin = await userClient.post('/login', { _csrf: loginToken, email: userEmail, password: userPassword });
  const ordinaryApi = await userClient.request('/api/admin/users');
  const ordinaryPage = await userClient.request('/admin');
  check('AC3', 'Ordinary user is denied admin API and HTML routes', traderLogin.status === 302 && ordinaryApi.status === 403 && ordinaryPage.status === 403);

  const badToken = await adminClient.token('/admin/login');
  const badLogin = await adminClient.post('/admin/login', { _csrf: badToken, email: adminEmail, password: 'wrong-password' });
  check('AC4', 'Failed administrator sign-in is recorded in audit log', Number(q1("SELECT COUNT(*) FROM admin_audit_log WHERE event_type='admin_login_failed'")) > 0, `${badLogin.status} ${badLogin.text_.slice(0, 180)}`);

  const correctToken = await adminClient.token('/admin/login');
  const firstFactor = await adminClient.post('/admin/login', { _csrf: correctToken, email: adminEmail, password: adminPassword });
  const adminSecret = q1(`SELECT mfa_secret FROM admin_users WHERE id=${adminId}`);
  const secondFactor = await adminClient.post('/admin/login', {
    _csrf: (firstFactor.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || correctToken,
    code: totp(adminSecret),
  });
  check('AC5', 'Administrator requires password plus TOTP and receives a separate session', firstFactor.status === 200 && /authenticator/.test(firstFactor.text_) && secondFactor.status === 302 && /\/admin$/.test(secondFactor.headers.get('location') || ''), `${firstFactor.status} ${secondFactor.status} ${secondFactor.text_.slice(0, 160)}`);

  const dashboardResponse = await adminClient.request('/api/admin/dashboard');
  const dashboard = JSON.parse(dashboardResponse.text_);
  const userApiResponse = await adminClient.request(`/api/admin/users?q=${encodeURIComponent(userEmail)}`);
  const usersPayload = JSON.parse(userApiResponse.text_);
  const serialized = dashboardResponse.text_ + userApiResponse.text_;
  check('AC6', 'Admin dashboard and account list return real account statistics and identity fields', dashboard.stats.total_users > 0 && usersPayload.users.some((u) => u.email === userEmail));
  check('PR1', 'Admin UI/API responses exclude financial data, phone, and business details', !serialized.includes(privateSentinel) && !serialized.includes('987654.32') && !serialized.includes('123.456') && !serialized.includes('+260971234567') && !serialized.includes('Private business label'));
  verifyDbIsolation();

  const settingsPage = await adminClient.request('/admin/settings');
  check('ST1', 'Settings page is available, lists the signed-in administrator, and does not expose MFA secrets', settingsPage.status === 200 && settingsPage.text_.includes('Administrator settings') && settingsPage.text_.includes(adminEmail) && !settingsPage.text_.includes(adminSecret));
  const profileToken = (settingsPage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const changedEmail = `qa-admin-updated-${suffix}@example.test`;
  const rejectedProfile = await adminClient.post('/admin/settings/profile', {
    _csrf: profileToken,
    name: 'Updated QA Administrator',
    email: changedEmail,
    current_password: 'incorrect-password',
    code: totp(adminSecret),
  });
  check('ST2a', 'Profile changes are rejected without the current password', rejectedProfile.status === 422 && q1(`SELECT email FROM admin_users WHERE id=${adminId}`) === adminEmail);
  const updateProfile = await adminClient.post('/admin/settings/profile', {
    _csrf: profileToken,
    name: 'Updated QA Administrator',
    email: changedEmail,
    current_password: currentAdminPassword,
    code: totp(adminSecret),
  });
  currentAdminEmail = changedEmail;
  check('ST2', 'Administrator can update their own name and email after password and MFA reauthentication', updateProfile.status === 302 && q1(`SELECT email FROM admin_users WHERE id=${adminId}`) === changedEmail && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='admin_profile_updated'`) === '1');

  const passwordPage = await adminClient.request('/admin/settings');
  const passwordToken = (passwordPage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const changedPassword = `QaAdminNext-${crypto.randomBytes(16).toString('hex')}`;
  const changeAdminPassword = await adminClient.post('/admin/settings/password', {
    _csrf: passwordToken,
    current_password: currentAdminPassword,
    code: totp(adminSecret),
    new_password: changedPassword,
    password_confirm: changedPassword,
  });
  currentAdminPassword = changedPassword;
  const changedPasswordHash = q1(`SELECT password_hash FROM admin_users WHERE id=${adminId}`);
  check('ST3', 'Administrator can change their password with a 14-character minimum and audit logging', changeAdminPassword.status === 302 && execFileSync(PHP, ['-r', 'echo password_verify(getenv("TEST_PASSWORD"), getenv("TEST_HASH")) ? "yes" : "no";'], {
    encoding: 'utf8',
    env: { ...process.env, TEST_PASSWORD: changedPassword, TEST_HASH: changedPasswordHash },
  }).trim() === 'yes' && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='admin_password_changed'`) === '1');

  const coAdminPage = await adminClient.request('/admin/settings');
  const coAdminToken = (coAdminPage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const rejectedCoAdmin = await adminClient.post('/admin/settings/co-admins', {
    _csrf: coAdminToken,
    name: 'QA Co-admin',
    email: coAdminEmail,
    current_password: 'incorrect-password',
    code: totp(adminSecret),
  });
  check('ST3a', 'Co-admin creation is rejected without the current administrator password', rejectedCoAdmin.status === 422 && q1(`SELECT COUNT(*) FROM admin_users WHERE email=${sqlString(coAdminEmail)}`) === '0');
  const createCoAdmin = await adminClient.post('/admin/settings/co-admins', {
    _csrf: coAdminToken,
    name: 'QA Co-admin',
    email: coAdminEmail,
    current_password: currentAdminPassword,
    code: totp(adminSecret),
  });
  const coAdminSecret = q1(`SELECT mfa_secret FROM admin_users WHERE email=${sqlString(coAdminEmail)}`);
  const coAdminPassword = (createCoAdmin.text_.match(/id="created-coadmin-password" value="([^"]+)"/) || [])[1] || '';
  const setupUriSecret = (createCoAdmin.text_.match(/otpauth:\/\/[^<]+/) || [''])[0]
    .match(/[?&]secret=([^&]+)/)?.[1];
  const listedSettings = await adminClient.request('/admin/settings');
  check('ST4', 'Co-admin creation requires reauthentication, gives the co-admin role, and reveals new credentials only once', createCoAdmin.status === 200 && createCoAdmin.text_.includes('cannot add or remove administrators') && coAdminPassword.length >= 14 && decodeURIComponent(setupUriSecret || '') === coAdminSecret && !listedSettings.text_.includes(coAdminSecret) && !listedSettings.text_.includes(coAdminPassword) && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='admin_coadmin_created'`) === '1');
  const duplicateCoAdmin = await adminClient.post('/admin/settings/co-admins', {
    _csrf: (listedSettings.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '',
    name: 'Duplicate QA Co-admin',
    email: coAdminEmail,
    current_password: currentAdminPassword,
    code: totp(adminSecret),
  });
  check('ST4a', 'Duplicate co-admin emails are rejected without creating another account', duplicateCoAdmin.status === 422 && q1(`SELECT COUNT(*) FROM admin_users WHERE email=${sqlString(coAdminEmail)}`) === '1');

  const coAdminClient = new Client();
  const coAdminLoginToken = await coAdminClient.token('/admin/login');
  const coAdminFirstFactor = await coAdminClient.post('/admin/login', {
    _csrf: coAdminLoginToken,
    email: coAdminEmail,
    password: coAdminPassword,
  });
  const coAdminSecondFactor = await coAdminClient.post('/admin/login', {
    _csrf: (coAdminFirstFactor.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || coAdminLoginToken,
    code: totp(coAdminSecret),
  });
  check('ST5', 'Created co-admin can sign in only after password and their own MFA setup', coAdminFirstFactor.status === 200 && coAdminSecondFactor.status === 302 && /\/admin$/.test(coAdminSecondFactor.headers.get('location') || ''));
  const coAdminId = Number(q1(`SELECT id FROM admin_users WHERE email=${sqlString(coAdminEmail)}`));
  check('RL1', 'The first administrator (made from the command line) is the owner and a co-admin added in Settings is a co-admin', q1(`SELECT role FROM admin_users WHERE id=${adminId}`) === 'owner' && q1(`SELECT role FROM admin_users WHERE id=${coAdminId}`) === 'coadmin');
  const coSettings = await coAdminClient.request('/admin/settings');
  const coToken = (coSettings.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const coAdds = await coAdminClient.post('/admin/settings/co-admins', {
    _csrf: coToken, name: 'Should Not Exist', email: `qa-admin-blocked-${suffix}@example.test`,
    current_password: coAdminPassword, code: totp(coAdminSecret),
  });
  check('RL2', 'A co-admin sees no Add co-admin form and cannot add an administrator', coSettings.status === 200 && !coSettings.text_.includes('Add a co-admin') && coSettings.text_.includes('Co-admin') && coAdds.status === 302 && q1(`SELECT COUNT(*) FROM admin_users WHERE email='qa-admin-blocked-${suffix}@example.test'`) === '0');
  const coDeactivatesOwner = await coAdminClient.post(`/admin/settings/co-admins/${adminId}/deactivate`, { _csrf: coToken });
  check('RL3', 'A co-admin cannot deactivate the owner', coDeactivatesOwner.status === 302 && q1(`SELECT active FROM admin_users WHERE id=${adminId}`) === '1');
  const procOut = execFileSync(PHP, ['-r', [
    "$pdo = new PDO('mysql:host=127.0.0.1;dbname=bizflow_test;charset=utf8mb4', getenv('DB_ADMIN_USER'), getenv('DB_ADMIN_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);",
    "try { $pdo->prepare('CALL admin_create_coadmin(?,?,?,?,?)')->execute([(int) getenv('CO_ID'), 'X', 'qa-admin-proc-' . getenv('SUFFIX') . '@example.test', 'h', 's']); echo 'allowed'; } catch (PDOException $e) { echo 'refused'; }",
    "try { $pdo->prepare('CALL admin_deactivate_coadmin(?,?)')->execute([(int) getenv('CO_ID'), (int) getenv('OWNER_ID')]); echo ' allowed'; } catch (PDOException $e) { echo ' refused'; }",
  ].join(' ')], { encoding: 'utf8', env: { ...process.env, DB_ADMIN_USER: dbUser, DB_ADMIN_PASS: dbPassword, CO_ID: String(coAdminId), OWNER_ID: String(adminId), SUFFIX: suffix } });
  check('RL4', 'The database itself refuses co-admin management by a co-admin, even through the admin login', procOut === 'refused refused' && q1(`SELECT active FROM admin_users WHERE id=${adminId}`) === '1', procOut);
  const deactivatePage = await adminClient.request('/admin/settings');
  const deactivateToken = (deactivatePage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const deactivateCoAdmin = await adminClient.post(`/admin/settings/co-admins/${coAdminId}/deactivate`, { _csrf: deactivateToken });
  check('ST6', 'A co-admin can be deactivated while the current administrator is kept active and the action is audited', deactivateCoAdmin.status === 302 && q1(`SELECT active FROM admin_users WHERE id=${coAdminId}`) === '0' && q1(`SELECT active FROM admin_users WHERE id=${adminId}`) === '1' && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='admin_coadmin_deactivated'`) === '1' && (await coAdminClient.request('/admin/settings')).status === 302);
  const reactivatePage = await adminClient.request('/admin/settings');
  const reactivateToken = (reactivatePage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const reactivateCo = await adminClient.post(`/admin/settings/co-admins/${coAdminId}/reactivate`, { _csrf: reactivateToken });
  check('RL5', 'The owner can reactivate a co-admin, and it is audited', reactivatePage.text_.includes('Reactivate') && reactivateCo.status === 302 && q1(`SELECT active FROM admin_users WHERE id=${coAdminId}`) === '1' && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='admin_coadmin_reactivated'`) === '1');
  const selfDeactivatePage = await adminClient.request('/admin/settings');
  const selfDeactivateToken = (selfDeactivatePage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const selfDeactivate = await adminClient.post(`/admin/settings/co-admins/${adminId}/deactivate`, { _csrf: selfDeactivateToken });
  check('ST7', 'An administrator cannot deactivate their own account', selfDeactivate.status === 302 && q1(`SELECT active FROM admin_users WHERE id=${adminId}`) === '1');

  const dashPage = await adminClient.request('/admin');
  const o = dashboard.overview || {};
  check('DS1', 'Dashboard shows last-30-days use figures, system status with the last backup, and a needs-attention list', dashPage.status === 200 && /Needs attention|All clear/.test(dashPage.text_) && dashPage.text_.includes('Last backup') && dashPage.text_.includes('Last 30 days') && o.records_30d >= 1 && o.recording_users_30d >= 1 && o.statement_checks_30d >= 1 && o.no_verified_contact >= 1 && !dashPage.text_.includes(privateSentinel) && !dashPage.text_.includes('987654.32'));
  const tradersPage = await adminClient.request(`/admin/users?q=${encodeURIComponent('qa-admin-user-')}`);
  const noContact = await adminClient.request(`/admin/users?q=${encodeURIComponent('qa-admin-user-')}&contact=none`);
  check('US1', 'Traders page shows verified contact and Terms columns without phone numbers, and filters traders with no verified contact', tradersPage.status === 200 && tradersPage.text_.includes('Verified contact') && tradersPage.text_.includes('Not recorded') && noContact.text_.includes(unverifiedEmail) && !noContact.text_.includes(smsUserEmail) && !tradersPage.text_.includes(smsPhone) && !tradersPage.text_.includes('+260971234567') && /disabled title="No verified email or phone/.test(noContact.text_));
  const auditAll = await adminClient.request('/admin/audit');
  const auditAdmins = await adminClient.request('/admin/audit?group=administrators');
  check('AU3', 'Audit log uses plain names and can show only administrator changes', auditAll.text_.includes('Co-admin added') && auditAll.text_.includes('Administrator signed in') && auditAdmins.text_.includes('Co-admin reactivated') && !auditAdmins.text_.includes('Administrator signed in'));
  const adminCsrf = (await adminClient.request('/admin/users')).text_.match(/name="_csrf" value="([^"]+)"/)?.[1] || '';
  const suspend = await adminClient.post(`/api/admin/users/${userId}/status`, { _csrf: adminCsrf, status: 'suspended' });
  check('UM1', 'Admin can suspend an account and the ordinary session is invalidated on next request', suspend.status === 200 && q1(`SELECT account_status FROM users WHERE id=${userId}`) === 'suspended' && (await userClient.request('/dashboard')).status === 302);
  const reactivate = await adminClient.post(`/api/admin/users/${userId}/status`, { _csrf: adminCsrf, status: 'active' });
  check('UM2', 'Admin can reactivate an account', reactivate.status === 200 && q1(`SELECT account_status FROM users WHERE id=${userId}`) === 'active');
  const unverifiedSuspend = await adminClient.post(`/api/admin/users/${unverifiedUserId}/status`, { _csrf: adminCsrf, status: 'suspended' });
  const unverifiedReactivate = await adminClient.post(`/api/admin/users/${unverifiedUserId}/status`, { _csrf: adminCsrf, status: 'active' });
  const unverifiedReset = await adminClient.post(`/api/admin/users/${unverifiedUserId}/reset-password`, { _csrf: adminCsrf });
  check('PR2', 'Unverified accounts remain manageable but cannot receive a support reset code', unverifiedSuspend.status === 200 && unverifiedReactivate.status === 200 && unverifiedReset.status === 409 && q1(`SELECT COUNT(*) FROM password_resets WHERE user_id=${unverifiedUserId}`) === '0');
  const smsReset = await adminClient.post(`/api/admin/users/${smsUserId}/reset-password`, { _csrf: adminCsrf });
  const smsLog = fs.readFileSync(path.join(APP, 'storage', 'sms.log'), 'utf8');
  const smsEntry = smsLog.split(/^=== .* ===$/m).filter((entry) => entry.includes(smsPhone)).pop() || '';
  const smsCode = (smsEntry.match(/one-time code is (\d{4})/) || [])[1] || '';
  const smsHash = q1(`SELECT code_hash FROM password_resets WHERE user_id=${smsUserId} ORDER BY id DESC LIMIT 1`);
  check('PW5', 'A verified phone can receive a support reset code without exposing it through the API', smsReset.status === 200 && /^\$2[aby]\$/.test(smsHash || '') && !!smsCode && !smsReset.text_.includes(smsCode));

  const recoveryToken = await anonymous.token('/account-recovery');
  const requestResult = await anonymous.post('/account-recovery', { _csrf: recoveryToken, email: userEmail, request_type: 'password_reset' });
  const recoveryRows = await adminClient.request('/api/admin/recovery');
  const recoveryPayload = JSON.parse(recoveryRows.text_);
  const requestId = Number(q1(`SELECT id FROM recovery_requests WHERE user_id=${userId} ORDER BY id DESC LIMIT 1`));
  const resolve = await adminClient.post(`/api/admin/recovery/${requestId}/resolve`, { _csrf: adminCsrf });
  check('RC1', 'Recovery request is available to admin and can be resolved', requestResult.status === 302 && recoveryPayload.requests.some((r) => Number(r.user_id) === userId) && resolve.status === 200 && q1(`SELECT status FROM recovery_requests WHERE id=${requestId}`) === 'resolved');

  const reset = await adminClient.post(`/api/admin/users/${userId}/reset-password`, { _csrf: adminCsrf });
  const resetHash = q1(`SELECT code_hash FROM password_resets WHERE user_id=${userId} ORDER BY id DESC LIMIT 1`);
  const mailLog = fs.readFileSync(path.join(APP, 'storage', 'mail.log'), 'utf8');
  const matchingMail = mailLog.split(/^=== .* ===$/m).filter((entry) => entry.includes(userEmail) && entry.includes('Your BizFlow password reset code')).pop() || '';
  const encodedBody = matchingMail.split(/\r?\n\r?\n/).filter(Boolean).pop() || '';
  const decodedBody = Buffer.from(encodedBody.replace(/\s+/g, ''), 'base64').toString('utf8');
  const resetCode = (decodedBody.match(/one-time code is (\d{4})/) || [])[1] || '';
  check('PW1', 'Admin reset sends a one-time email code and stores only a password hash', reset.status === 200 && /^\$2[aby]\$/.test(resetHash || '') && !!resetCode && !reset.text_.includes(resetCode), `${reset.status} hash=${!!resetHash} code=${!!resetCode}`);

  const resetClient = new Client();
  const supportToken = await resetClient.token('/reset-password/support');
  const begin = await resetClient.post('/reset-password/support', { _csrf: supportToken, email: userEmail });
  const codeToken = (await resetClient.request('/reset-password')).text_.match(/name="_csrf" value="([^"]+)"/)?.[1] || '';
  const codeResult = await resetClient.post('/reset-password', { _csrf: codeToken, code: resetCode });
  const newPasswordToken = (await resetClient.request('/reset-password/new')).text_.match(/name="_csrf" value="([^"]+)"/)?.[1] || '';
  const savePassword = await resetClient.post('/reset-password/new', {
    _csrf: newPasswordToken, password: nextPassword, password_confirm: nextPassword,
  });
  const verifies = execFileSync(PHP, ['-r', 'echo password_verify(getenv("TEST_PASSWORD"), getenv("TEST_HASH")) ? "yes" : "no";'], {
    encoding: 'utf8',
    env: { ...process.env, TEST_PASSWORD: nextPassword, TEST_HASH: q1(`SELECT password_hash FROM users WHERE id=${userId}`) },
  }).trim();
  check('PW2', 'User can use the emailed support code through the existing password reset flow without admin seeing the password', begin.status === 302 && codeResult.status === 302 && /\/reset-password\/new/.test(codeResult.headers.get('location') || '') && savePassword.status === 302 && verifies === 'yes', `${begin.status}/${codeResult.status}/${savePassword.status} verified=${verifies}`);

  const audit = JSON.parse((await adminClient.request('/api/admin/dashboard')).text_);
  const auditRows = Number(q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId}`));
  check('AU1', 'Successful admin actions are recorded and audit log is available', audit.stats.pending_recovery === 0 && auditRows >= 4);
  try {
    q(`UPDATE admin_audit_log SET event_type='tampered' WHERE admin_id=${adminId}`);
    check('AU2', 'Audit rows cannot be modified', false, 'Unexpected update succeeded');
  } catch {
    check('AU2', 'Audit rows cannot be modified', true);
  }

  const newLoginToken = await resetClient.token('/login');
  const newLogin = await resetClient.post('/login', { _csrf: newLoginToken, email: userEmail, password: nextPassword });
  check('PW3', 'Reset password works for subsequent sign-in', newLogin.status === 302 && /\/dashboard/.test(newLogin.headers.get('location') || ''));
  const rateLimitedReset = await adminClient.post(`/api/admin/users/${userId}/reset-password`, { _csrf: adminCsrf });
  check('PW4', 'Recent admin reset-code requests are throttled and audited', rateLimitedReset.status === 429 && Number(q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='password_reset_rate_limited'`)) === 1);

  section('Security incidents (breach register)');
  const csrfOf = async (client, route) => ((await client.request(route)).text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const localTime = (msAgo) => {
    const d = new Date(Date.now() - msAgo);
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
  };
  // The co-admin was signed out when deactivated earlier, so sign in again.
  const coAgain = new Client();
  const coAgainFirst = await coAgain.post('/admin/login', { _csrf: await coAgain.token('/admin/login'), email: coAdminEmail, password: coAdminPassword });
  await coAgain.post('/admin/login', { _csrf: (coAgainFirst.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '', code: totp(coAdminSecret) });
  const incidentTitle = `QA incident ${suffix}`;
  const futureIncident = await coAgain.post('/admin/incidents', {
    _csrf: await csrfOf(coAgain, '/admin/incidents'), title: `QA incident future ${suffix}`, what_happened: 'Should be refused',
    discovered_at: localTime(-2 * 86400000), 'data[]': 'account', risk: 'high', affected: 'none',
  });
  const recorded = await coAgain.post('/admin/incidents', {
    _csrf: await csrfOf(coAgain, '/admin/incidents'), title: incidentTitle,
    what_happened: 'Test: a database backup was copied to a shared folder.',
    discovered_at: localTime(30 * 3600000), 'data[]': 'account', risk: 'high', affected: 'none',
    actions_taken: 'Shared folder access removed.',
  });
  const incidentId = Number(q1(`SELECT id FROM security_incidents WHERE title=${sqlString(incidentTitle)}`));
  check('IN1', 'A co-admin can record an incident (a future discovery time is refused), and it is audited', futureIncident.status === 422 && q1(`SELECT COUNT(*) FROM security_incidents WHERE title LIKE 'QA incident future%'`) === '0' && recorded.status === 302 && incidentId > 0 && new RegExp(`/admin/incidents/${incidentId}$`).test(recorded.headers.get('location') || '') && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${coAdminId} AND event_type='incident_recorded'`) === '1', `${futureIncident.status} ${recorded.status} ${recorded.headers.get('location')} ${(recorded.text_.match(/field__error">[^<]+|alert--error[^<]+<|[^<]+/g) || []).filter((s) => /field__error|alert--error/.test(s)).join(' | ')}`);

  const incidentRoute = `/admin/incidents/${incidentId}`;
  const addTraders = await coAgain.post(`${incidentRoute}/traders`, {
    _csrf: await csrfOf(coAgain, incidentRoute), emails: `${userEmail}\n${unverifiedEmail}, ${smsUserEmail}\nnobody-${suffix}@example.test`,
  });
  const message = 'A copy of BizFlow account details was placed in a shared folder for two hours. Your transactions were not included. Please change your password.';
  const coSave = await coAgain.post(`${incidentRoute}/update`, {
    _csrf: await csrfOf(coAgain, incidentRoute), status: 'contained', actions_taken: 'Shared folder access removed. Backup deleted.', trader_message: message,
  });
  check('IN2', 'A co-admin can list affected traders by email and save progress and the trader message', addTraders.status === 302 && q1(`SELECT COUNT(*) FROM security_incident_traders WHERE incident_id=${incidentId}`) === '3' && coSave.status === 302 && q1(`SELECT status FROM security_incidents WHERE id=${incidentId}`) === 'contained' && q1(`SELECT trader_message FROM security_incidents WHERE id=${incidentId}`) === message);

  const coClose = await coAgain.post(`${incidentRoute}/update`, { _csrf: await csrfOf(coAgain, incidentRoute), status: 'closed', actions_taken: 'x', trader_message: message });
  const coNotify = await coAgain.post(`${incidentRoute}/notify`, { _csrf: await csrfOf(coAgain, incidentRoute), current_password: coAdminPassword, code: totp(coAdminSecret) });
  const coCommissioner = await coAgain.post(`${incidentRoute}/commissioner`, { _csrf: await csrfOf(coAgain, incidentRoute), notified_at: localTime(0), reference: 'x' });
  const coPage = await coAgain.request(incidentRoute);
  const incidentProc = execFileSync(PHP, ['-r', [
    "$pdo = new PDO('mysql:host=127.0.0.1;dbname=bizflow_test;charset=utf8mb4', getenv('DB_ADMIN_USER'), getenv('DB_ADMIN_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);",
    "try { $pdo->prepare('CALL admin_incident_trader_notified(?,?,?,?)')->execute([(int) getenv('CO_ID'), (int) getenv('INC'), (int) getenv('UID'), 'in_app']); echo 'allowed'; } catch (PDOException $e) { echo 'refused'; }",
    "try { $pdo->query('SELECT * FROM security_incidents')->fetchAll(); echo ' read'; } catch (PDOException $e) { echo ' table_denied'; }",
    "try { $pdo->exec('DELETE FROM admin_security_incidents'); echo ' deleted'; } catch (PDOException $e) { echo ' delete_denied'; }",
  ].join(' ')], { encoding: 'utf8', env: { ...process.env, DB_ADMIN_USER: dbUser, DB_ADMIN_PASS: dbPassword, CO_ID: String(coAdminId), INC: String(incidentId), UID: String(userId) } });
  check('IN3', 'Only the owner can close, record the Commissioner or tell traders; the database itself refuses a co-admin, and incidents cannot be read from the table or deleted', coClose.status === 302 && coNotify.status === 302 && coCommissioner.status === 302 && q1(`SELECT status FROM security_incidents WHERE id=${incidentId}`) === 'contained' && q1(`SELECT commissioner_notified_at FROM security_incidents WHERE id=${incidentId}`) === 'NULL' && q1(`SELECT COUNT(*) FROM security_incident_traders WHERE incident_id=${incidentId} AND notified_at IS NOT NULL`) === '0' && coPage.text_.includes('Only the owner administrator sends notices') && incidentProc === 'refused table_denied delete_denied', incidentProc);

  const incidentDash = await adminClient.request('/admin');
  check('IN4', 'The dashboard warns when the Commissioner has not been told within 24 hours and when traders are waiting', incidentDash.text_.includes('have no record of telling the Data Protection Commissioner') && incidentDash.text_.includes('have affected traders who have not been told yet'));

  const wrongNotify = await adminClient.post(`${incidentRoute}/notify`, { _csrf: await csrfOf(adminClient, incidentRoute), current_password: 'wrong-password', code: totp(adminSecret) });
  const toldAfterWrong = q1(`SELECT COUNT(*) FROM security_incident_traders WHERE incident_id=${incidentId} AND notified_at IS NOT NULL`);
  const notify = await adminClient.post(`${incidentRoute}/notify`, { _csrf: await csrfOf(adminClient, incidentRoute), current_password: currentAdminPassword, code: totp(adminSecret) });
  const channels = q(`SELECT user_id, channel FROM security_incident_traders WHERE incident_id=${incidentId} AND notified_at IS NOT NULL`);
  const channelOf = (id) => String((channels.find((row) => Number(row[0]) === id) || [])[1] || '').trim();
  const incidentMail = fs.readFileSync(path.join(APP, 'storage', 'mail.log'), 'utf8').split(/^=== .* ===$/m).some((entry) => entry.includes(userEmail) && entry.includes(`BizFlow security notice: ${incidentTitle}`));
  const incidentSms = fs.readFileSync(path.join(APP, 'storage', 'sms.log'), 'utf8').split(/^=== .* ===$/m).some((entry) => entry.includes(smsPhone) && entry.includes('BizFlow security notice'));
  check('IN5', 'The owner tells traders only after password and authenticator code: email for a verified email, SMS for a verified phone, in BizFlow for the rest, each audited', wrongNotify.status === 302 && toldAfterWrong === '0' && notify.status === 302 && channels.length === 3 && channelOf(userId) === 'email' && channelOf(smsUserId) === 'sms' && channelOf(unverifiedUserId) === 'in_app' && incidentMail && incidentSms && q1(`SELECT COUNT(*) FROM admin_audit_log WHERE admin_id=${adminId} AND event_type='incident_trader_notified'`) === '3', JSON.stringify(channels));

  const changeMessage = await adminClient.post(`${incidentRoute}/update`, { _csrf: await csrfOf(adminClient, incidentRoute), status: 'contained', actions_taken: 'x', trader_message: 'A different message' });
  check('IN6', 'The trader message cannot be changed after traders were told', changeMessage.status === 302 && q1(`SELECT trader_message FROM security_incidents WHERE id=${incidentId}`) === message);

  const traderDash = await resetClient.request('/dashboard');
  const readToken = (traderDash.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const markRead = await resetClient.post(`/security-notices/${incidentId}/read`, { _csrf: readToken });
  const traderDashAfter = await resetClient.request('/dashboard');
  check('IN7', 'The affected trader sees the notice in BizFlow until they mark it as read', traderDash.status === 200 && traderDash.text_.includes('Security notice from BizFlow') && traderDash.text_.includes('Your transactions were not included') && markRead.status === 302 && q1(`SELECT seen_at IS NOT NULL FROM security_incident_traders WHERE incident_id=${incidentId} AND user_id=${userId}`) === '1' && !traderDashAfter.text_.includes('Security notice from BizFlow'));

  const commissioner = await adminClient.post(`${incidentRoute}/commissioner`, { _csrf: await csrfOf(adminClient, incidentRoute), notified_at: localTime(3600000), reference: 'QA ref 1' });
  const close = await adminClient.post(`${incidentRoute}/update`, { _csrf: await csrfOf(adminClient, incidentRoute), status: 'closed', actions_taken: 'Shared folder removed; backups now encrypted.', trader_message: message });
  const afterClose = await adminClient.post(`${incidentRoute}/update`, { _csrf: await csrfOf(adminClient, incidentRoute), status: 'open', actions_taken: 'reopen', trader_message: message });
  const incidentAudit = await adminClient.request('/admin/audit?group=incidents');
  const closedList = await adminClient.request('/admin/incidents?tab=closed');
  check('IN8', 'The owner records the Commissioner notification and closes the incident; a closed incident cannot be changed and stays in the register', commissioner.status === 302 && q1(`SELECT commissioner_reference FROM security_incidents WHERE id=${incidentId}`) === 'QA ref 1' && close.status === 302 && afterClose.status === 302 && q1(`SELECT status FROM security_incidents WHERE id=${incidentId}`) === 'closed' && q1(`SELECT actions_taken FROM security_incidents WHERE id=${incidentId}`) !== 'reopen' && closedList.text_.includes(incidentTitle) && incidentAudit.text_.includes('Security incident closed') && incidentAudit.text_.includes('Commissioner notification recorded') && !incidentAudit.text_.includes('Administrator signed in'));

  section('Terms at next sign-in');
  const legacy = new Client();
  const legacyLogin = await legacy.post('/login', { _csrf: await legacy.token('/login'), email: termsEmail, password: userPassword });
  const gatedDash = await legacy.request('/dashboard');
  const gatedTxn = await legacy.request('/transactions');
  const termsPage = await legacy.request('/terms/accept');
  const toTerms = (res) => res.status === 302 && /\/terms\/accept$/.test(res.headers.get('location') || '');
  check('TA1', 'A trader with no Terms record is sent to the agree-to-Terms page after signing in, and every app page sends them back there', legacyLogin.status === 302 && toTerms(gatedDash) && toTerms(gatedTxn) && termsPage.status === 200 && termsPage.text_.includes('Agree to our Terms to continue') && termsPage.text_.includes('Agree and continue'));

  const termsToken = (termsPage.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '';
  const noTick = await legacy.post('/terms/accept', { _csrf: termsToken });
  check('TA2', 'Without the tick box nothing is recorded and the app stays closed', noTick.status === 422 && noTick.text_.includes('Please tick the box') && q1(`SELECT terms_version IS NULL FROM users WHERE email=${sqlString(termsEmail)}`) === '1' && toTerms(await legacy.request('/dashboard')));

  const agreed = await legacy.post('/terms/accept', { _csrf: termsToken, terms: '1' });
  const openDash = await legacy.request('/dashboard');
  const record = String(q1(`SELECT CONCAT(terms_version,'|',terms_accepted_at IS NOT NULL,'|',(SELECT COUNT(*) FROM user_activity a WHERE a.user_id=u.id AND a.event_type='terms_accepted')) FROM users u WHERE email=${sqlString(termsEmail)}`) || '').trim();
  check('TA3', 'Agreeing records the Terms version, the time and an account activity entry, then opens the app', agreed.status === 302 && /\/dashboard$/.test(agreed.headers.get('location') || '') && openDash.status === 200 && record === `${termsVersion}|1|1`, record);

  q(`UPDATE users SET terms_version='2020-01-01' WHERE email=${sqlString(termsEmail)}`);
  const changedDash = await legacy.request('/dashboard');
  const changedPage = await legacy.request('/terms/accept');
  check('TA4', 'When the Terms change, a trader who agreed to an older version must agree again', toTerms(changedDash) && changedPage.text_.includes('Our Terms have changed'));

  const outToken = (changedPage.text_.match(/name="_csrf" value="([^"]+)"/g) || []).pop()?.match(/value="([^"]+)"/)[1] || '';
  const signOut = await legacy.post('/logout', { _csrf: outToken });
  const afterOut = await legacy.request('/terms/accept');
  check('TA5', 'A trader who does not agree can sign out from the Terms page', signOut.status === 302 && afterOut.status === 302 && /\/login$/.test(afterOut.headers.get('location') || ''));

  section('Back to the requested page after sign-in');
  const later = new Client();
  await later.request('/transactions?month=2026-10');
  const laterLogin = await later.post('/login', { _csrf: await later.token('/login'), email: termsEmail, password: userPassword });
  const laterAgree = await later.post('/terms/accept', { _csrf: await later.token('/terms/accept'), terms: '1' });
  check('TA6', 'A trader who must agree to the Terms first is still taken to the page they asked for afterwards', /\/terms\/accept$/.test(laterLogin.headers.get('location') || '') && /\/transactions\?month=2026-10$/.test(laterAgree.headers.get('location') || ''), laterAgree.headers.get('location'));

  const adminBack = new Client();
  const askedAdmin = await adminBack.request('/admin/audit?group=sign_in');
  const adminFirst = await adminBack.post('/admin/login', { _csrf: await adminBack.token('/admin/login'), email: coAdminEmail, password: coAdminPassword });
  const adminDone = await adminBack.post('/admin/login', { _csrf: (adminFirst.text_.match(/name="_csrf" value="([^"]+)"/) || [])[1] || '', code: totp(coAdminSecret) });
  check('AP1', 'An administrator who opened an admin page signed out is taken back to it after password and authenticator code', askedAdmin.status === 302 && /\/admin\/audit\?group=sign_in$/.test(adminDone.headers.get('location') || ''), adminDone.headers.get('location'));
} catch (error) {
  console.error(error);
  check('ERR', 'Admin integration test completed', false, error.message);
} finally {
  if (server) server.kill();
  try {
    q(`DELETE FROM security_incidents WHERE title LIKE 'QA incident %'`);
    q(`DELETE FROM users WHERE email=${sqlString(userEmail)}`);
    q(`DELETE FROM users WHERE email=${sqlString(unverifiedEmail)}`);
    q(`DELETE FROM users WHERE email=${sqlString(smsUserEmail)}`);
    q(`DELETE FROM users WHERE email=${sqlString(termsEmail)}`);
    if (adminEmail) q(`DELETE FROM admin_users WHERE email=${sqlString(adminEmail)}`);
    if (currentAdminEmail !== adminEmail) q(`DELETE FROM admin_users WHERE email=${sqlString(currentAdminEmail)}`);
    q(`DELETE FROM admin_users WHERE email=${sqlString(coAdminEmail)}`);
    q(`DELETE FROM admin_users WHERE email LIKE 'qa-admin-blocked-%' OR email LIKE 'qa-admin-proc-%'`);
    q(`DROP USER '${dbUser}'@'127.0.0.1'`);
  } catch (error) {
    console.error('Test cleanup failed:', error.message);
  }
  saveResults(path.join(APP, 'tests', 'e2e', 'output', 'admin-results.json'));
}

const failures = results.filter((result) => !result.pass);
console.log(`\n${results.length - failures.length}/${results.length} admin checks passed.`);
if (failures.length) process.exitCode = 1;
