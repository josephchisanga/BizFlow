# BizFlow, An Integrated Business Data Platform for SMEs

A deployable **PHP + MySQL** web application (built for **XAMPP**) that helps urban
traders and small businesses:

1. **Log mobile-money transactions** (record, categorise, manage)
2. **Generate financial reports** (income, expenditure, cash flow, from real data)
3. **Follow marketing guidance** (practical, structured digital-marketing tips)

> This README grows with each phase. It currently documents **Phase 1
> (Foundation + Landing Page)**. Full deployment notes are finalised in Phase 9.

---

## Tech stack

| Layer     | Choice                                   |
|-----------|------------------------------------------|
| Language  | PHP 8.2 (runs on XAMPP)                   |
| Web server| Apache (bundled with XAMPP)              |
| Database  | MySQL / MariaDB via **PDO** (prepared statements) |
| Views     | PHP templates + a small front-controller router |
| Security  | Prepared statements, output escaping, CSRF tokens (used from Phase 2), session hardening, `.htaccess` protection of source files |

No frameworks or Composer packages are required, it runs on a stock XAMPP
install by copying the folder into `htdocs`. The one PHP library, Dompdf (for
PDF downloads), is already inside the folder.

---

## Requirements

- **XAMPP** with **PHP 8.1+** and **MySQL/MariaDB** (developed on XAMPP 8.2.12).
- A web browser.

---

## Installation (XAMPP)

1. **Copy the project** into your XAMPP web root so the path is:
   ```
   C:\xampp\htdocs\bizflow
   ```
   (You can use any folder name; the app auto-detects its base URL.)

2. **Start Apache and MySQL** from the XAMPP Control Panel.

3. **Create the database.** Either:

   **A) Command line (recommended):**
   ```bash
   cd C:\xampp\htdocs\bizflow
   C:\xampp\php\php.exe bin/setup.php
   ```
   This creates the `bizflow` database and its tables.

   **B) phpMyAdmin:** open <http://localhost/phpmyadmin>, then **Import** the file
   `database/schema.sql`.

4. **Open the app:** <http://localhost/bizflow/>

### Health check

<http://localhost/bizflow/api/health> returns JSON saying whether the app and database are working, handy
for confirming the database connection on a new server. It shows no software
versions or error details; a database error goes to the server error log.

---

## Configuration

Settings live in [`config/config.php`](config/config.php) with sensible XAMPP
defaults (MySQL `root` / empty password / database `bizflow`). You can
override any value with an environment variable of the same name
(`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`, `APP_ENV`, `APP_DEBUG`),
which is useful on the school server without editing code.

| Variable   | Default        | Purpose                         |
|------------|----------------|---------------------------------|
| `DB_HOST`  | `127.0.0.1`    | MySQL host                      |
| `DB_PORT`  | `3306`         | MySQL port                      |
| `DB_NAME`  | `bizflow` | Database name                   |
| `DB_USER`  | `root`         | MySQL user                      |
| `DB_PASS`  | _(empty)_      | MySQL password                  |
| `APP_ENV`  | `development`  | `development` or `production`   |
| `APP_DEBUG`| `true`         | Show detailed errors (set `false` in production) |

### Administrator panel

The separate administrator area is at `/admin/login`. Administrator accounts
are stored in `admin_users`, never in the trader `users` table. They can be
created from the command line or by an authenticated administrator in
`/admin/settings`. Every administrator sign-in requires a password and a
time-based code from an authenticator app.

The admin panel uses a **separate database login**. After applying the schema,
customise and run `database/admin-privileges.example.sql` as a MySQL/MariaDB
administrator (use the actual database name and a long random password). Set
`DB_ADMIN_USER` and `DB_ADMIN_PASS` to that restricted login. It can read only
the admin-safe account/statistics views and execute the controlled admin
procedures; it has no grants on transactions, imported statements, reports, or
business data. The application refuses admin access if this separate login is
not configured. Do not reuse the main `DB_USER` credentials.
After that first setup, `php bin/setup.php` grants this login exactly the
views and procedures listed in `database/admin-grants.php` every time it runs,
so new admin features never need hand-written grants.

Apply database changes using `php bin/setup.php`, then create an administrator
from a CLI-only shell with `ADMIN_EMAIL`, `ADMIN_PASSWORD` (at least 14
characters), and optionally `ADMIN_NAME` set in that process environment:

```powershell
$env:ADMIN_EMAIL = Read-Host "Administrator email"
$secure = Read-Host "Unique administrator password" -AsSecureString
$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
    $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
    & C:\xampp\php\php.exe bin\admin-create.php
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
    Remove-Item Env:ADMIN_EMAIL, Env:ADMIN_PASSWORD -ErrorAction SilentlyContinue
}
```

The command prints the authenticator provisioning URI once; scan it into a
trusted authenticator and keep it private. Failed admin sign-ins, MFA failures,
profile/password changes, co-admin creation, account status changes, reset-code
actions and recovery resolutions are kept in an append-only audit log. In
`/admin/settings`, an administrator can update their own name/email and change
their password after re-entering their password and authenticator code.

**Roles.** The first administrator (made with `bin/admin-create.php`) is the
**owner**; `bin/setup.php` makes the earliest active administrator the owner
if a database has none. Only the owner can add, deactivate and reactivate
**co-admins**, and the database procedures refuse those actions from anyone
else. A co-admin can suspend and reactivate trader accounts, send reset codes,
answer recovery requests, read the audit log and change their own sign-in
details. A new co-admin gets a one-time password and their own authenticator
setup link, shown once; they should change the password after signing in. No
administrator can deactivate their own account.

**Dashboard.** A needs-attention list (recovery requests, failed admin
sign-ins, missing email/SMS, old or missing backups, traders with no verified
contact, suspended accounts), trader account counts, and use in the last 30
days as **counts only** (traders who signed in, traders recording, records
added, statement checks and mismatches) from the `admin_platform_overview`
view: no amounts, descriptions or per-trader figures. System status shows email,
SMS, two-step sign-in, the date of the newest file in `storage/backups/` and
failed admin sign-ins in the last 24 hours.

**Traders page.** Search and filter by status, "no verified contact" or "never
signed in". Each row shows which contacts are verified (yes/no only, never the
phone number) and the Terms version and date the trader agreed to. Suspending
or deactivating asks for confirmation; the reset-code button is disabled when
there is no verified contact.

**Audit log.** Plain-English action names, the trader's name for account
actions, and tabs for sign-ins, trader accounts, administrators and incidents.

**Security incidents (breach register).** `/admin/incidents` records personal
data breaches: what happened, when it was found, the kinds of data involved,
whether it could harm traders, what was done, and which traders are affected.
Any administrator can record an incident and update it. Only the owner can
record when the Data Protection Commissioner was told, close an incident, or
tell the affected traders. Telling traders needs the owner's password and
authenticator code. Each trader then sees a notice in BizFlow until they mark
it as read, and also gets it by email (verified email) or SMS (verified phone).
The dashboard warns when an incident is more than 24 hours old with no
Commissioner notification recorded. Incidents cannot be deleted, a closed one
cannot be changed, and every step goes into the audit log. The written
procedure is in `docs/breach-response-procedure.md`.

Admin-issued reset codes are sent only to the registered email and expire in
ten minutes; the administrator never sees or sets the user's password.

Account-support requests accept only a fixed category (no free text), and the
admin interface exposes only account identity and account activity. Financial
records are excluded from admin views and are inaccessible to the restricted
admin database identity.

### Operations and their charges

Every transaction is one of three operations, and the correct provider fee is
applied automatically (`app/MobileMoneyCharges.php`):

| Operation | What it is | Provider charge |
|-----------|------------|-----------------|
| **Deposit** | money received / cash-in | **free (K0)** |
| **Withdraw** | cash-out at an agent | **withdrawal fee** (tariff column 1) |
| **Send** | transfer to another number | **send fee** (tariff column 2) |

**Airtime top-ups and merchant/bill payments** are free, so they are recorded
as **Payment** with a K0 charge, whether typed in ("Payment (bills, airtime,
shops)") or found in an imported statement or screenshot.

For a **Deposit** or **Withdraw**, whether it counts as income or expense depends
on the line type:

| Line | Withdraw | Deposit |
|------|----------|---------|
| **Agent** (you run a till) | a sale → **income** | float top-up → **expense** |
| **Ordinary** business | cash out → **expense** | payment received → **income** |

A **Send** or **Payment** is always money leaving the account → **expense**.

### Dashboard and phone menu

Every app page shows only the **business name** at the top right (nothing when
none is set) and the **owner's name once, under Sign out** in the side menu.
The mobile number can be kept on Profile but is never shown on any page,
statement or PDF. Sign-up asks for the password twice (**Password** and
**Confirm password**).

The dashboard (`views/dashboard/index.php`) is a clean card layout: a
**Balance** card (business money carried forward month to month: last month's
closing balance plus this month so far, shown as "Brought forward" and "This
month"; the same figures as the Statement) with an eye button, round quick
actions (Add, Transactions, Reports, More), and a 30-day business chart with a
short profit or loss summary. Amounts are never in the page: they appear after
the password is entered once per sign-in (in any window, until sign-out or 2
hours without use). The eye hides them again with no password; they stay hidden
in that window, even after a reload, until the eye is tapped again. On
phones a **bottom menu bar** (Home, Transactions, Reports, Marketing, More)
replaces the top "Menu" button; **More** opens the side menu (Profile,
Sign out). Computers keep the side menu.

### Screenshot / photo import (with review)

**Add transaction** is a drop-down with three choices: **Type it in** (`/transactions/create`), **Upload photos / screenshots** (`/transactions/upload-photos`, pictures only) and **Upload PDF statement** (`/transactions/upload-pdf`, PDF only; the old `/transactions/import` address forwards to the photos screen). The photos screen accepts one or more
screenshots/photos of Airtel or MTN messages or history screens. Pictures are
read **on the phone** with [Tesseract.js](https://github.com/naptha/tesseract.js)
5.1.1, bundled in `assets/vendor/tesseract/` (no internet service or API key;
about 7 MB is downloaded the first time and then cached). `assets/js/image-import.js`
splits the text into messages / history rows, finds the date, type, network,
amount, reference and name, skips failed transactions and balances, removes
repeats, and shows a **review list** (cards on phones). Nothing is saved until
the trader ticks rows and taps **Save**; the server then validates each row and
works out the fee exactly as for typed entries.

### What is this money? (business, owner money, own transfers, personal)

Each transaction says what the money is (`transactions.scope`):

| Choice | Counts in profit | On the Statement and Balance |
|---|---|---|
| **Business** (default): sales, stock, business costs | yes | yes |
| **Owner money**: your own money put in, or taken out for yourself | no, listed apart; its fees are costs | yes |
| **Moving money between my own wallets or bank** | no, listed apart; its fees are costs | yes |
| **Personal**: for yourself or family | no, shown on its own line | no |

So a top-up from your own pocket is not a sale, and taking cash for yourself
is not a business expense. The Profit & loss lists those amounts under
**Not counted in profit**. Re-run `php bin/setup.php` on an existing database
to add the choices (all existing rows stay Business).

### Reports: Summary, Statement and Profit & loss

**Reports** is one page with three tabs: **Summary** (`/reports`, opens first),
**Statement** (`/reports/statement`) and **Profit & loss**. Summary and
Statement share one **Period** choice (rules in `app/ReportPeriod.php`), and
switching tabs keeps the period being looked at. One **Download PDF** button
downloads the open tab as a PDF file. The old `/statement` address forwards to the Statement tab.

### PDF downloads (pure PHP, no other software)

**Download PDF** sends the open tab as a file straight away, named for example
`BizFlow-Statement-October-2026.pdf` (addresses `/reports/pdf`,
`/reports/statement/pdf` and `/reports/profit-loss/pdf`, with the same period or
month as the tab). The file has no web address, only "BizFlow · <report> · Page x
of y" at the bottom of each page, and is never cached (personal data).

- PDFs are made by [Dompdf](https://github.com/dompdf/dompdf) 3.1.6 (LGPL), a
  PHP library kept in `app/vendor/dompdf` (blocked from web access). Nothing
  needs installing: it uploads with the rest of the folder. It needs only PHP's
  standard **DOM** and **mbstring** add-ons, not GD; the PDF logo is
  `assets/img/logo-pdf.jpg` so no image add-on is needed.
- Summary and Profit & loss are laid out from HTML (`views/reports/summary-doc.php`,
  `views/reports/pl-doc.php`, page styles in `views/pdf/layout.php`). The
  Statement is drawn line by line (`app/StatementPdf.php`) so even hundreds of
  rows download in under a second.
- If a server is missing those add-ons, the button falls back to the browser's
  **Print / Save PDF**; if a PDF ever fails, the page reopens with the print
  screen and a short message.

### Monthly profit and loss

**Reports → Profit & loss** (`/reports/profit-loss?month=YYYY-MM`)
shows one month's business income, spending and mobile-money charges, the
profit or loss in plain words, and the last six months side by side. It is laid
out to be downloaded as PDF for a loan application.

### Offline transaction entry

The **Add transaction** page works without internet after the trader has opened
BizFlow once while online and signed in (`sw.js` saves that page and the static
files, nothing else). Entries made offline, or when the connection is too weak,
are kept on the phone (`assets/js/offline-queue.js`, per account) and sent to
`POST /transactions/sync` when the network returns. The server validates them
and works out the charge exactly as for the normal form; a unique `client_ref`
per entry stops a retry from saving the same transaction twice. Reports,
statements and lists always need a connection. Signing out removes the saved page.

**Note:** browsers only allow offline pages (service workers) on `localhost` or
over **HTTPS**. On a school server reached by plain `http://`, the app still works
online and still keeps entries on the phone if the connection drops while the
Add transaction page is open, but the page cannot be opened from scratch offline.

### Marketing guidance

One scrolling page (`views/marketing/index.php`, content in
`app/Content/MarketingGuide.php`), pictures above the words:

- the **18 tips as picture cards** in six topics, each with two lines of advice
  and one "Try this today" action;
- **Posting on WhatsApp and Facebook** as one column of six steps (clear photo,
  price, what is in stock, quick replies, timing, how to buy), each with a
  picture and an example post.

Each tip and posting step has its own drawing (inline SVG in
`app/Content/TipArt.php`: a stamp card, a receipt, a price board...). A photo
put in `assets/marketing-photos/` (filenames in its README) replaces the
drawing for that tip; none are shipped at the moment. Nothing is stored
and there is no social-media connection, analytics or customer tracking. (The
earlier posting plan and reminders were removed; the old `users.post_days`,
`post_hour` and `post_done_on` columns are no longer used.)

### Speed on entry-level phones

- **Pages are compressed** by PHP (`zlib.output_compression`, set in
  `app/bootstrap.php`), about a quarter of their size on the wire.
- **Static files are kept on the phone for a year** (`assets/.htaccess`). Safe
  because every page links them through `asset()`, which adds `?v=<file time>`;
  always use `asset()` for files under `assets/`.
- **CSS/JS compression:** enable Apache's `mod_deflate` (XAMPP:
  `apache/conf/httpd.conf`, remove the `#` before `LoadModule deflate_module`,
  restart Apache). The rules are already in `.htaccess`; this cuts
  `styles.css` from 69 KB to 14 KB.
- **Landing images:** phones load 900px (hero) / 800px (screenshots) copies
  named `*-900.jpg` / `*-800.webp` (via `asset_srcset()`); hero photos 2 and 3
  load after the page. If you replace an image, regenerate its small copy too.

### Security and privacy

- **Your data and privacy** page (`/privacy`, linked from sign-up and Profile)
  explains in plain English what is stored and what is never asked for.
- **Every app page needs sign-in:** each trader page calls `require_auth()`
  and each admin page `guard()`; background (JSON) calls use
  `require_auth_json()` and answer 401 or 403 instead. Only the public pages
  (home, Privacy, Terms, sign-up, sign-in, password reset, account recovery)
  open without signing in. Apache serves only `index.php`, `sw.js` and
  `assets/`; program folders, `vendor/`, `composer.json` and any loose
  `.html`, `.txt`, `.cookies` or `.headers` file in the top folder are refused.
- **Back to the page you asked for:** opening a protected page while signed
  out remembers it (GET page visits only); after signing in, and after
  agreeing to the Terms if needed, the trader is taken there instead of the
  dashboard. Administrators get the same after password and authenticator
  code. Only in-app paths are kept (`safe_intended()`), trader sign-in never
  returns to an admin page and the reverse, and each address is used once.
- **Terms agreed by every account:** sign-up requires ticking the Terms box.
  Accounts made before that, or whose agreed version is older than
  `User::TERMS_VERSION`, are sent by `require_auth()` to `/terms/accept` after
  signing in and cannot use BizFlow until they agree (or sign out). Agreeing
  stores the version and time and adds a `terms_accepted` account activity
  entry. To make everyone agree to new Terms, update the date on `/terms` and
  `User::TERMS_VERSION`.
- **Password guessing is paused:** 5 wrong passwords for one email within 15
  minutes pauses sign-in for that email (`app/LoginThrottle.php`, table
  `login_attempts`; only email + time kept, rows older than a day removed).
- **Secure cookies:** the sign-in cookie is marked `secure` automatically on
  HTTPS. On a server with an SSL certificate, enable the HTTPS redirect in
  `.htaccess` (two commented lines); HSTS is sent only over HTTPS.
- **Profile** is one column: the trader's details, then a list that opens
  **Change password** (`/profile/password`), **Delete my account**
  (`/profile/delete`) and, last, **How we handle your data** (`/privacy`).
- **Delete my account** (password + tick box) permanently removes
  the account and all its transactions.
- **Change password** (current password needed; wrong
  guesses count towards the same 15-minute pause as signing in).
- **Forgotten password (email or SMS code):** "Forgot your password?" on Log in
  lets the trader choose email or SMS, then sends a 4-digit code to the
  account's email or to the mobile number on the account
  (`app/Controllers/PasswordResetController.php`). Numbers are matched in the
  +260 form however they are typed; sign-up and Profile allow each number on one
  account only, and a number found on two older accounts gets no code.
  Only a hash of the code is stored (table `password_resets`). It works once,
  for 10 minutes, and stops after 5 wrong tries; at most 3 codes an hour (one a
  minute) per account, none after 15 wrong tries in a day. The pages give the
  same answers whether or not an email or number has an account. The right code allows a
  new password (typed twice) for 10 minutes in that browser; then every code
  ends, any sign-in pause is lifted and a "your password was changed" email is
  sent. See **Email setup** below.
- **Administrator reset (no email needed):** `php bin/reset-password.php trader@example.com`
  prints a temporary password (give it in person or by phone), lifts any pause,
  and leaves the records untouched; the trader then changes it on Profile.
- **Signed out after 2 hours without use** (`IDLE_SIGN_OUT_SECONDS` in
  `app/bootstrap.php`), for shared or lost phones.
- **Error details hidden on the server:** shown only on localhost unless
  `APP_DEBUG=true` is set (`config/config.php`).
- **Browser protections** sent with every page (`app/bootstrap.php`): Content
  Security Policy (only BizFlow's own files), no framing by other sites,
  camera/microphone/location off, no MIME guessing.
- **PDF reader** (pdf.js 3.11) runs with `isEvalSupported: false`, the official
  fix for CVE-2024-4367.
- `views/`, `docs/`, `tests/`, `bin/`, `app/`, `config/`, `database/` and hidden
  files are blocked from the web (`.htaccess`).
- Full results: [docs/phase-9b-security-report.md](docs/phase-9b-security-report.md)
  (`node tests/e2e/security.mjs` runs the 70 checks again).

### Automatic mobile-money charges

The Airtel Money and MTN MoMo tariff tables are **built into the app**. The
provider charge is **calculated automatically** from the operation and amount,
there is no manual charge field. This is the platform's core idea: provider
statements show the amount but **hide the fee inside the running balance**, so
traders under-count their real costs. The clean **Reports → Statement** tab shows every
charge and a running balance, like a bank statement, ready to show a bank or
investor.

The Airtel tables follow **Airtel's tariff guide effective 4 January 2026**
(`App\MobileMoneyCharges::TARIFFS`):
- cash out;
- send to an Airtel number (Airtel charge + government levy);
- send to another network or wallet (charge + levy);
- wallet-to-bank;
- shop / merchant payments.

Airtime and bills are free. When typing a Send or Payment, a **Sent to** /
**Paid for** choice picks the right fee, and the form shows the levy part.

The levy is stored on its own (`transactions.levy`, part of `fee`) and shown as
its own line on the Profit & loss, Summary and Statement. Every report says
which tariff the fees come from. MTN does not publish its tariff online, so
typed MTN entries use BizFlow's built-in MTN table; imported MoMo fees come
from the statement.

When a statement is imported, BizFlow uses the fee the statement itself proves
and never adds it twice:

- **MTN MoMo** prints the fee and tax in their own columns, next to an amount
  that excludes them, so the printed fee is the charge.
- **Airtel's current statement** debits amount + charge as one figure (K40.74 =
  K40 + K0.74), so BizFlow splits it using Airtel's tariff of 4 January 2026
  (cash-out fee; Airtel-to-Airtel send = Airtel charge + government levy).
  Each row is also checked against the statement's running balance.
- A row that doesn't add up, or that no fee band explains, is still imported
  but marked **check**.
- Editing a row keeps its statement fee unless you change the amount, type or
  network. Manual entries, photos and older Airtel statements use the
  built-in tables as before.

### PDF statement import (no external service)

Upload a PDF of your Airtel/MTN statement and the app reads it **in your
browser** with [pdf.js](https://mozilla.github.io/pdf.js/) (bundled in
`assets/vendor/pdfjs/`, no internet or API key). It interprets every
transaction, classifies it as a Deposit, Withdraw, Send or Payment, adds the
exact provider fee for that type, and imports them straight into your statement,
no manual review step. Scanned/photo PDFs with no selectable text can't be read,
add those manually.

Airtel statements are read in both layouts: the current "Balance statement"
(Credited | Debited | Balance columns, `dd/mm/yy` dates, `--` in the empty
column; the type comes from the reference prefix CI / CO / PP / MP, because
money received can also read "Money Sent to") and the older layout with
"Credit"/"Debit" after each amount. The test file
`tests/e2e/fixtures/airtel-2026.pdf` is a made-up statement in the current
layout.

**Clean descriptions.** Imported rows get plain descriptions.

Airtel:
- Money received reads "Money received from …", even though Airtel writes
  "Money Sent to …".
- Agent rows read "Cash deposited at agent …" or "Cash withdrawn at agent …".
- Payments read "Paid to …", and repeated words ("ZESCO ZESCO") are removed.

MoMo:
- Phone numbers, names and references that wrap onto extra lines are put back
  together column by column, using the header's positions.
- Agent codes like `Lsk_Lus_R_` are dropped.
- A name cut mid-word is joined only when its piece fills the column and the
  next piece clearly continues the word: KAMP + AMBA becomes KAMPAMBA, while
  Nancy + Namugala stays two words.

The old wording is still matched, so statements imported before this change
are not saved twice. `tests/e2e/fixtures/momo-2026.pdf` is a made-up MoMo
statement in the current layout.

**Transaction IDs.** Each imported row keeps the network's own transaction ID
in `reference` (Airtel's `CI261002.1935.M94186`, MoMo's `10870912823`). It
shows as "Ref …" on the Statement, and repeats are matched on it exactly: the
same ID on the same network is skipped, while different IDs are always kept.
Rows imported before IDs were kept are still recognised by date, amount, type,
network and text.

**Business or personal statement.** The PDF upload asks whether the
statement is for the business (Business unless changed). A statement imported
as Personal is kept out of all business figures, and the Personal list opens
afterwards. Any single row can be switched with Edit. Photos are chosen row by
row in their review list.

**Agent tills.** Tick "agent number" when importing an agent till's statement.
The wallet works the other way round from a customer's:

- Money coming in (a customer cashing out, or commission) is the agent's
  income, recorded as a cash-out sale.
- A customer's deposit (money going out) is float given out.
- In both cases the customer pays the network's fee, so the agent's fee is K0.
  The same applies to agent deposits and cash-outs typed in by hand.
- The agent cashing out itself is kept but marked **check**.

No real agent-till statement has been tested yet, so this follows how the
wallet moves, not a confirmed agent layout.

**Statement check.** After each import BizFlow starts from the statement's
opening balance, adds the rows it recorded the way its own Statement counts
them (money in, money out and fees) and compares the result with the
statement's closing balance. A row saved the wrong way round therefore shows as
a difference.

- Airtel prints both balances. MoMo prints only the closing "Available
  balance"; the opening is the oldest row's balance before that row.
- The import message says whether they match ✓ or by how much they differ.
- Each check is saved (`statement_checks`) and listed under **Statement checks**
  on the Upload PDF page.
- Older Airtel statements and photos print no balances, so they get no check.

---


### Testing

End-to-end tests in `tests/e2e/` drive the real pages in headless Chrome and
check the saved records in the database: accounts, dashboard, transactions,
screenshot and PDF import, Reports and PDF downloads, Marketing, Profile, phone
size (360 × 640), a slow connection, and offline entry with a real server
outage. With XAMPP running, Google Chrome and Node.js 22+ installed:

```
node tests/e2e/main.mjs
node tests/e2e/offline.mjs
node tests/e2e/security.mjs
node tests/e2e/password-reset.mjs
```

**The tests never touch real data.** They use a separate database,
`bizflow_test`, which they create and update themselves (`bin/setup.php` with
`BIZFLOW_TEST=1`). They reach it in one of two ways:

- **Under XAMPP** at `http://localhost/bizflow-test`, a second link to this
  folder that is used only by requests from this computer. Create the link
  once in PowerShell:

  ```
  New-Item -ItemType Junction -Path C:\xampp\htdocs\bizflow-test -Target "<this folder>"
  ```

- **On PHP's built-in test server**, started by the offline and password-reset
  suites with `BIZFLOW_TEST=1`.

The switch is in `config/config.php`: nothing else can change the database,
and the test helpers refuse any other address.

`password-reset.mjs` starts its own local SMTP test server (`tests/e2e/smtp-sink.mjs`,
with a throwaway certificate from XAMPP's openssl) and checks the mail sender
(STARTTLS, SSL, certificate checks, refused logins, server down) and the whole
Forgot password journey. Each suite creates its test accounts in the test database and deletes them at the end. Results and phone-size
screenshots go to `tests/e2e/output/`. The latest results are in
[docs/phase-9a-test-report.md](docs/phase-9a-test-report.md). `tests/` is for
development only (blocked from the web, not needed on the server).

## Project structure

```
bizflow/
├─ index.php              # Front controller (all requests route here)
├─ .htaccess              # Apache rewrite + security rules
├─ config/config.php      # Configuration (DB, app, security)
├─ app/
│  ├─ bootstrap.php       # Autoloader, sessions, base-path, error setup
│  ├─ Database.php        # PDO connection + query helpers + health check
│  ├─ Router.php          # Minimal router
│  ├─ helpers.php         # view(), url(), e(), csrf, flash, validation
│  └─ Controllers/        # HomeController, HealthController, AuthController
├─ views/                 # layout, landing, partials, errors, auth
├─ assets/                # css, js, images (served directly)
├─ database/schema.sql    # Canonical schema (importable via phpMyAdmin)
└─ bin/setup.php          # CLI DB setup / schema apply
```

Source folders (`app`, `config`, `database`, `bin`) are blocked from direct web
access by `.htaccess`.

## Version control and backups

The project is a git repository (branch `main`). These are never committed:

- `config/secrets.php`, which holds passwords;
- test output, which includes each run's test-account password;
- scratch files;
- database backups.

Commit after each approved change.

**Back up the database** before any change to real data, and before the
defence:

```
php bin/backup-db.php
```

This saves `storage/backups/bizflow-YYYY-MM-DD-HHMMSS.sql` and keeps the newest
10. The folder is blocked from the web and kept out of git, because backups
hold real traders' transactions. Copy them somewhere safe, such as a USB stick
kept by the owner.

**Restore** a backup (this replaces the current data):

```
C:\xampp\mysql\bin\mysql.exe -u root bizflow < storage\backups\bizflow-....sql
```

A backup was checked by restoring it into a separate database: users,
transactions, totals, fees and statement checks were identical.

---

## Deploying to the school server

1. Copy the `bizflow` folder into the server's `htdocs` (or `public_html`).
2. Ensure Apache **mod_rewrite** is enabled (default in XAMPP).
3. Set the database credentials (edit `config/config.php` or set env vars).
4. Run `php bin/setup.php` **or** import `database/schema.sql` via phpMyAdmin
   (this also creates the `password_resets` table).
5. For production, set `APP_DEBUG=false`.
6. Set up email for password-reset codes (below), then check it with
   `php bin/send-test-email.php you@example.com`.

### Email setup (password-reset codes)

BizFlow uses PHPMailer over SMTP (`app/Mailer.php`). Any normal mail account
works. A free Gmail account is the simplest:

1. Install Composer, then run `composer install` from the BizFlow project
   folder to install the dependencies listed in `composer.lock`. The PHP ZIP
   extension must be enabled for Composer to extract package archives.
2. Turn on **2-Step Verification** for the Google account, then create an
   **App password** (Google Account > Security > App passwords).
3. On the server, copy `config/secrets.example.php` to `config/secrets.php`
   and fill in the account and the 16-character app password
   (`smtp.gmail.com`, port `587`, `tls`). `secrets.php` is git-ignored and
   `config/` is blocked from the web. Environment variables `MAIL_DRIVER`,
   `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`,
   `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` work too.
4. Run `php bin/send-test-email.php you@example.com`. It prints "Sent" or the
   exact reason (for example a wrong app password, or a blocked port).

Notes:
- With `tls` the connection is encrypted (STARTTLS) before logging in; if the
  server cannot encrypt, nothing is sent. The server certificate is checked
  (`MAIL_VERIFY_PEER` stays `true` on a real server).
- If the school network blocks port 587, try port 465 with `ssl`.
- Gmail allows about 500 emails a day, far more than password resets need.
- On this computer (localhost) with no mail settings, codes are written to
  `storage/mail.log` instead (development only; never served). On a real
  server with neither mail nor SMS set up, "Forgot your password?" says reset is
  unavailable and points to the administrator, who can still use
  `php bin/reset-password.php`.

---

## Roadmap (phases)

- [x] **Phase 1**, Foundation, database, config, landing page
- [x] **Phase 2**, Authentication & user accounts (register, login, logout, sessions, protected routes)
- [x] **Phase 3**, Authenticated dashboard (live income/expenditure/cash-flow, recent transactions, app layout)
- [x] **Phase 4**, Mobile-money transaction CRUD (add, view, edit, delete, categorise, search & filter, pagination, validation)
- [x] **Phase 5**, Financial reporting (income/expenditure/cash-flow summaries, period filters, category & provider breakdowns, monthly trend, print)
- [x] **Phase 6**, Marketing tips (curated 18-tip content bank in 6 categories; now one scrolling page of picture cards plus a step-by-step WhatsApp/Facebook posting guide; each tip has its own drawn picture; optional local photos in `assets/marketing-photos/` replace them. No analytics/API integrations)
- [x] **Phase 7**, Automatic charges (embedded Airtel/MTN tables) + bank-style Statement + in-browser PDF import
- [x] **Phase 8**, Responsive design & polish
- [ ] Phase 9, Testing, security, deployment
  - [x] 9a Testing: 137 end-to-end checks, all passed ([test report](docs/phase-9a-test-report.md))
  - [x] 9b Security check: 7 gaps fixed, 70 checks pass ([security report](docs/phase-9b-security-report.md))
  - [ ] 9c Deployment to the school server
