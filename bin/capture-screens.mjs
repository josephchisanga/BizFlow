/**
 * capture-screens.mjs, captures the real BizFlow screens used in the landing
 * page "How it works" section.
 *
 *     node bin/capture-screens.mjs
 *
 * Drives the installed Google Chrome (headless) over the DevTools protocol, so
 * no extra packages are needed. Against the running app (default
 * http://localhost/bizflow, override with BIZFLOW_URL) it:
 *   1. signs a fictional demo trader up through the real signup form,
 *   2. records a few months of demo transactions through the real
 *      "Add transaction" form (amounts, charges and totals are worked out by
 *      BizFlow itself),
 *   3. saves four screenshots to assets/img/how/ (each also as an 800px-wide
 *      copy for phones), and
 *   4. saves a phone-sized Reports screen (scratch/hero-phone-screen.png)
 *      that goes on the phone in the hero photo hero-2-bizflow-app.jpg.
 *
 * The demo login is generated once and kept in bin/demo-account.json (bin/ is
 * blocked from the web; the file is git-ignored). Re-running reuses it and does
 * not record the transactions twice.
 */

import { spawn } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const BASE = (process.env.BIZFLOW_URL || 'http://localhost/bizflow').replace(/\/$/, '');
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const OUT_DIR = path.resolve(HERE, '../assets/img/how');
const ACCOUNT_FILE = path.join(HERE, 'demo-account.json');
const PORT = 9333;

// Every screenshot is a 4:3 view of a 1280px-wide desktop window, saved at 1.25x.
const VIEW_W = 1280;
const VIEW_H = 960;
const SHOT_SCALE = 1.25;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

/* ----------------------------- Demo account ------------------------------ */

function loadAccount() {
  if (fs.existsSync(ACCOUNT_FILE)) return JSON.parse(fs.readFileSync(ACCOUNT_FILE, 'utf8'));
  const account = {
    note: 'Fictional demo account for landing-page screenshots (local development only).',
    name: 'Chanda Mwale',
    email: 'demo.trader@bizflow.test',
    phone: '0970000000',
    business: "Chanda's Hardware",
    password: crypto.randomBytes(12).toString('base64url'),
    seeded: false,
  };
  fs.writeFileSync(ACCOUNT_FILE, JSON.stringify(account, null, 2) + '\n');
  return account;
}

function saveAccount(account) {
  fs.writeFileSync(ACCOUNT_FILE, JSON.stringify(account, null, 2) + '\n');
}

/** A small hardware shop's mobile-money activity over the last four months. */
function demoTransactions() {
  const today = new Date();
  const day = (monthsAgo, d) => {
    const dt = new Date(today.getFullYear(), today.getMonth() - monthsAgo, 1);
    const last = monthsAgo === 0 ? today.getDate() : new Date(dt.getFullYear(), dt.getMonth() + 1, 0).getDate();
    dt.setDate(Math.min(d, last));
    const p = (n) => String(n).padStart(2, '0');
    return `${dt.getFullYear()}-${p(dt.getMonth() + 1)}-${p(dt.getDate())}`;
  };
  // [monthsAgo, day, operation, provider, amount, note]
  return [
    [3, 4, 'Deposit', 'Airtel Money', 1250, 'Cement, 5 bags'],
    [3, 9, 'Send', 'MTN Money', 1800, 'Stock: roofing sheets'],
    [3, 15, 'Deposit', 'MTN Money', 940, 'Paint and brushes'],
    [3, 22, 'Send', 'Airtel Money', 250, 'Delivery transport'],
    [3, 27, 'Deposit', 'Airtel Money', 1600, 'Plumbing fittings order'],
    [2, 3, 'Deposit', 'MTN Money', 2100, 'Building site order'],
    [2, 8, 'Send', 'Airtel Money', 1500, 'Shop rent'],
    [2, 14, 'Deposit', 'Airtel Money', 780, 'Nails and wire'],
    [2, 20, 'Withdraw', 'MTN Money', 600, 'Cash for change float'],
    [2, 26, 'Deposit', 'MTN Money', 1350, 'Cement, 5 bags'],
    [1, 2, 'Send', 'MTN Money', 2200, 'Stock: cement delivery'],
    [1, 7, 'Deposit', 'Airtel Money', 1900, 'Roofing sheets'],
    [1, 13, 'Deposit', 'MTN Money', 1150, 'Paint order'],
    [1, 19, 'Send', 'MTN Money', 300, 'Delivery transport'],
    [1, 24, 'Deposit', 'Airtel Money', 2450, 'Contractor order'],
    [1, 29, 'Send', 'Airtel Money', 1500, 'Shop rent'],
    [0, 2, 'Deposit', 'MTN Money', 1700, 'Cement, 6 bags'],
    [0, 5, 'Withdraw', 'Airtel Money', 500, 'Cash for change float'],
    [0, 8, 'Deposit', 'Airtel Money', 1320, 'Tiles and grout'],
    [0, 10, 'Send', 'MTN Money', 1250, 'Stock: paint'],
    [0, 11, 'Deposit', 'MTN Money', 860, 'Door hinges and locks'],
  ].map(([m, d, op, provider, amount, note]) => ({ date: day(m, d), op, provider, amount, note }));
}

/* --------------------------- Chrome DevTools ----------------------------- */

class Page {
  constructor(wsUrl) {
    this.ws = new WebSocket(wsUrl);
    this.id = 0;
    this.pending = new Map();
    this.listeners = [];
    this.ws.addEventListener('message', (ev) => {
      const msg = JSON.parse(ev.data);
      if (msg.id && this.pending.has(msg.id)) {
        const { resolve, reject } = this.pending.get(msg.id);
        this.pending.delete(msg.id);
        msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
      } else if (msg.method) {
        this.listeners = this.listeners.filter((l) => !(l.method === msg.method && (l.fn(msg.params), true)));
      }
    });
  }
  open() {
    return new Promise((resolve, reject) => {
      this.ws.addEventListener('open', resolve, { once: true });
      this.ws.addEventListener('error', reject, { once: true });
    });
  }
  send(method, params = {}) {
    const id = ++this.id;
    this.ws.send(JSON.stringify({ id, method, params }));
    return new Promise((resolve, reject) => this.pending.set(id, { resolve, reject }));
  }
  once(method) {
    return new Promise((resolve) => this.listeners.push({ method, fn: resolve }));
  }
  async eval(expression) {
    const r = await this.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'evaluate failed');
    return r.result.value;
  }
  /** Run an action that causes a navigation and wait for the new page to load. */
  async navigating(action) {
    const loaded = this.once('Page.loadEventFired');
    await action();
    await loaded;
    await this.eval('document.fonts.ready.then(() => true)');
    await sleep(300);
  }
  goto(url) {
    return this.navigating(() => this.send('Page.navigate', { url }));
  }
  path() {
    return this.eval('location.pathname');
  }
}

async function launchChrome() {
  const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'bizflow-shots-'));
  const proc = spawn(CHROME, [
    '--headless=new', `--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`,
    '--no-first-run', '--no-default-browser-check', '--hide-scrollbars', '--disable-extensions',
    'about:blank',
  ], { stdio: 'ignore' });
  for (let i = 0; i < 50; i++) {
    try {
      const targets = await (await fetch(`http://127.0.0.1:${PORT}/json`)).json();
      const page = targets.find((t) => t.type === 'page');
      if (page) return { proc, profile, wsUrl: page.webSocketDebuggerUrl };
    } catch { /* not up yet */ }
    await sleep(200);
  }
  proc.kill();
  throw new Error('Chrome did not start');
}

/* ------------------------------ Screenshots ------------------------------ */

async function shot(page, name, clip) {
  const { data } = await page.send('Page.captureScreenshot', {
    format: 'webp', quality: 86, captureBeyondViewport: true,
    clip: { ...clip, scale: SHOT_SCALE },
  });
  const file = path.join(OUT_DIR, name);
  fs.writeFileSync(file, Buffer.from(data, 'base64'));
  // 800px-wide copy for phones (asset_srcset() offers it next to the full one).
  const small = await page.send('Page.captureScreenshot', {
    format: 'webp', quality: 82, captureBeyondViewport: true,
    clip: { ...clip, scale: 800 / clip.width },
  });
  fs.writeFileSync(file.replace(/\.webp$/, '-800.webp'), Buffer.from(small.data, 'base64'));
  console.log(`  saved ${path.relative(process.cwd(), file)}  (${Math.round(clip.width)}x${Math.round(clip.height)} css px) + 800px copy`);
}

/** The top of the page, as a 4:3 desktop window. */
const windowClip = () => ({ x: 0, y: 0, width: VIEW_W, height: VIEW_H });

/** A 4:3 region of the real page centred on an element (with page background around it). */
async function clipAround(page, selector, pad) {
  const r = await page.eval(`(() => { const b = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect();
    return { x: b.left + scrollX, y: b.top + scrollY, w: b.width, h: b.height }; })()`);
  const height = r.h + pad * 2;
  const width = Math.min(VIEW_W, height * 4 / 3);
  return { x: Math.max(0, r.x + r.w / 2 - width / 2), y: Math.max(0, r.y - pad), width, height: width * 3 / 4 };
}

async function fill(page, values) {
  await page.eval(`(() => {
    const v = ${JSON.stringify(values)};
    for (const [sel, val] of Object.entries(v)) {
      const el = document.querySelector(sel);
      if (!el) throw new Error('missing ' + sel);
      if (el.type === 'radio' || el.type === 'checkbox') el.checked = true; else el.value = val;
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    }
    document.activeElement && document.activeElement.blur();
    return true;
  })()`);
}

/* --------------------------------- Run ----------------------------------- */

async function main() {
  fs.mkdirSync(OUT_DIR, { recursive: true });
  const account = loadAccount();
  const { proc, profile, wsUrl } = await launchChrome();
  const page = new Page(wsUrl);
  await page.open();

  try {
    await page.send('Page.enable');
    await page.send('Emulation.setDeviceMetricsOverride', { width: VIEW_W, height: VIEW_H, deviceScaleFactor: 1, mobile: false });
    await page.send('Emulation.setEmulatedMedia', { features: [
      { name: 'prefers-color-scheme', value: 'light' },
      { name: 'prefers-reduced-motion', value: 'reduce' },
    ] });

    // 1) Signup: the complete form, filled in with the demo trader's details.
    console.log('Signup');
    await page.goto(`${BASE}/register`);
    await fill(page, { '#name': account.name, '#email': account.email, '#password': account.password, '#password_confirm': account.password });
    await shot(page, 'step-1-signup.webp', await clipAround(page, '.auth-card', 36));

    await page.navigating(() => page.eval('document.querySelector(".auth-card form").requestSubmit(), true'));
    if (!(await page.path()).endsWith('/dashboard')) {
      // Already registered on an earlier run: sign in instead.
      await page.goto(`${BASE}/login`);
      await fill(page, { '#email': account.email, '#password': account.password });
      await page.navigating(() => page.eval('document.querySelector(".auth-card form").requestSubmit(), true'));
      if (!(await page.path()).endsWith('/dashboard')) throw new Error('Could not sign in to the demo account');
    }
    console.log('  signed in as the demo trader');

    // 2) Demo transactions, recorded through the real form (only once).
    if (!account.seeded) {
      const rows = demoTransactions();
      console.log(`Recording ${rows.length} demo transactions`);
      for (const t of rows) {
        await page.goto(`${BASE}/transactions/create`);
        await fill(page, {
          [`input[name="category"][value="${t.op}"]`]: true,
          'input[name="is_agent"][value="0"]': true,
          '#provider': t.provider, '#amount': String(t.amount), '#occurred_on': t.date, '#note': t.note,
        });
        await page.navigating(() => page.eval('document.querySelector("#txn-form").requestSubmit(), true'));
        if (!(await page.path()).endsWith('/transactions')) throw new Error(`Transaction not saved: ${JSON.stringify(t)}`);
      }
      account.seeded = true;
      saveAccount(account);
    }

    // 3) Record a payment: the real entry form with a customer payment typed in.
    console.log('Record a payment');
    await page.goto(`${BASE}/transactions/create`);
    await fill(page, {
      '#category': 'Deposit', '#scope': 'business', '#is_agent': '0',
      '#provider': 'Airtel Money', '#amount': '1450', '#note': 'Roofing nails and wire',
    });
    await page.eval('scrollTo(0, 0), true');
    const formMetrics = await page.eval(`(() => { const f = document.querySelector('#txn-form').getBoundingClientRect(); return { bottom: f.bottom + scrollY }; })()`);
    console.log(`  form bottom at ${Math.round(formMetrics.bottom)}px`);
    await shot(page, 'step-2-record.webp', windowClip());

    // 4) Reports (Summary tab) for the year so the monthly trend has several months.
    console.log('Reports');
    await page.goto(`${BASE}/reports?period=this-year`);
    await shot(page, 'step-3-reports.webp', windowClip());

    // 5) Marketing guidance.
    console.log('Marketing');
    await page.goto(`${BASE}/marketing`);
    await shot(page, 'step-4-marketing.webp', windowClip());

    // 6) The Reports screen as a phone shows it, for the phone in the hero photo.
    console.log('Hero phone screen');
    await page.send('Emulation.setDeviceMetricsOverride', { width: 390, height: 760, deviceScaleFactor: 2, mobile: true });
    await page.goto(`${BASE}/reports?period=this-year`);
    const phone = await page.send('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: 390, height: 760, scale: 1 } });
    const scratch = path.join(HERE, 'scratch');
    fs.mkdirSync(scratch, { recursive: true });
    fs.writeFileSync(path.join(scratch, 'hero-phone-screen.png'), Buffer.from(phone.data, 'base64'));
    console.log('  saved bin/scratch/hero-phone-screen.png (390x760 css px)');
  } finally {
    page.ws.close();
    proc.kill();
    await sleep(500);
    fs.rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
