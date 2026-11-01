# BizFlow, Phase 9b: Security report

| | |
|---|---|
| **Project** | BizFlow, an integrated business data platform for SMEs (academic MVP) |
| **Developer** | Joseph Chisanga |
| **Phase** | 9b, Security check (Phase 9: Testing, security, deployment) |
| **Date** | First check 16 October 2026; re-run on 1 November 2026 |
| **Result** | **71 of 71 security checks passed** after fixes. 7 gaps were found and fixed on 16 October, and 2 more since (section 4). |

This version replaces the 16 October report (70 checks). It adds the sign-up
and password-reset codes, which arrived after the first check.

## 1. Purpose

Only 38% of the traders surveyed trusted a platform with their financial
information. This check looks for ways a stranger, another BizFlow user or a
harmful file could see, change or delete a trader's records, and fixes them.

## 2. How the check was done

1. **Code review** of every part that handles sign-in, sessions, passwords,
   forms, database queries, page output, file reading, PDFs and server settings.
2. **Automated attack tests** (`tests/e2e/security.mjs`) against the running
   app. Two test accounts were created; one tried to reach the other's data, and
   both were deleted at the end. Since 29 October all tests use a separate
   database (`bizflow_test`); the real database stayed at 4 users and 454
   transactions.
3. **Re-test (1 November 2026):** the security tests (71 checks) and all
   Phase 9a tests (287 checks, including 59 on password reset by email or SMS)
   were run again.
   All passed.

## 3. What was already secure

| Area | How BizFlow protects it |
|---|---|
| Passwords | Stored with bcrypt (PHP `password_hash`), never as typed; never shown back in a form. |
| Password guessing | After 5 wrong passwords for an email in 15 minutes, sign-in for that email is paused (also for the dashboard "show amounts" password). Wrong email and wrong password give the same message. |
| Sessions | New session id at sign-in (stops session fixation); made-up session ids are refused; the cookie is `HttpOnly`, `SameSite=Lax`, limited to BizFlow's folder, and `Secure` whenever the site is reached over HTTPS. Signing out ends the session. |
| One trader's data | Every database read, change and delete includes the signed-in user's id. Opening, changing or deleting another trader's transaction gives "not found". Offline entries carry the account id and are refused if it does not match. |
| Forms from other websites (CSRF) | Every form and every background request carries a random token tied to the session, checked in constant time. |
| SQL injection | All queries use prepared statements with real (not emulated) placeholders. |
| Harmful text (XSS) | Every value shown on a page is escaped; scripts that build page parts escape anything that came from a user. |
| The server decides | Money direction (in or out) and the network fee are always worked out on the server, never accepted from the phone. Amounts, dates, types and networks are checked on the server for typed, offline and imported entries. |
| Hidden amounts | Dashboard amounts are not in the page; they are sent only after the password is entered in the current sign-in (ending at sign-out or after 2 hours without use). |
| Uploads | Screenshots and PDF statements are read on the trader's own phone; the files are never uploaded to the server. Only the reviewed rows are sent, and each is checked. |
| PDF downloads | Made on the server with Dompdf, which may not fetch anything from the internet or read any file except the logo. Sent with `Cache-Control: no-store`. |
| Privacy | Name, email, mobile number and password are needed; business name is optional. No page contacts any other website (no trackers or outside fonts). The privacy page explains how data is handled, including imported names and numbers and the two services that deliver codes (Gmail and Bluepeak SMS). Deleting the account removes the account and all its transactions. |
| Sign-up and password-reset codes | Random 4-digit codes stored only as hashes, valid for 10 minutes, at most 5 tries, and a new code at most once a minute. Sign-up: at most 5 codes an hour to the same email or number. Password reset: at most 3 codes an hour per account, none after 15 wrong tries in a day, the same answer whether or not the email has an account, and a "your password was changed" email afterwards. |
| Mail and SMS secrets | The Gmail app password and the Bluepeak key are kept in `config/secrets.php`, which is not committed and is blocked from the web. Error messages never include them. Tests never use them. |

## 4. Gaps found and fixed

| # | Gap | Risk | Fix |
|---|---|---|---|
| 1 | **Error details were shown by default.** `APP_DEBUG` was on unless switched off, so on the school server a fault would show file paths and database messages to visitors. | Medium: tells an attacker how BizFlow is built. | Error details are now shown only on the developer's own computer (localhost); on any other address they are hidden unless `APP_DEBUG=true` is set (`config/config.php`). Test E3. |
| 2 | **The PDF reader had a published flaw** (pdf.js 3.11.174, CVE-2024-4367): a specially made PDF could run its own code inside BizFlow. | High: a trader tricked into uploading a fake "statement" could have their data read. | The official fix for this version is applied: `isEvalSupported: false` (`assets/js/pdf-import.js`). Test B9. |
| 3 | **Page templates and hidden files could be opened directly** (for example `/views/layout.php`, `/.gitignore`). | Low to medium: running a template on its own can produce error output; hidden files can describe the project. | `views/`, `docs/` and `marketing-photos-original/` folders and all hidden (dot) files are blocked (`.htaccess`). Test B1. |
| 4 | **An odd address crashed a page** (for example `/transactions?from[]=x`), and the error named program code. | Low: a broken page and a small information leak. | Lists sent where a single value is expected are now turned into an empty value before any page runs (`app/bootstrap.php`). Test E1. |
| 5 | **No sign-out when a phone is left.** A signed-in session lasted until the browser was closed. | Medium: on a shared or lost phone someone else could open the records. | Sign-out after **2 hours without use**, with a clear message (`app/bootstrap.php`). Entries waiting offline stay on the phone and are sent after signing in again. Test I1. |
| 6 | **No Content Security Policy or Permissions Policy.** | Low (defence in depth): limits harm if a script were ever injected. | Pages now tell the browser to load scripts, styles, pictures and data only from BizFlow, never to embed plug-ins, never to be framed by other sites, and to switch off camera, microphone and location access (`app/bootstrap.php`). Tests B6, B7. |
| 7 | **A refused form token was answered with status 500** (Apache turns the unofficial code 419 into "server error"). | Low: confusing answer; nothing was saved. | Now answered with the standard 403 (`DashboardController`, `TransactionController`). Tests C5, C11. |

All seven fixes keep the existing design and use only PHP, HTML, CSS and
JavaScript.

**Found since 16 October:**

| # | Gap | Risk | Fix |
|---|---|---|---|
| 8 | **Tests ran on the real database.** | Medium: a test fault could change or delete real traders' records. | Tests use a separate database, `bizflow_test`, chosen only on this computer (`config/config.php`). |
| 9 | **Tests could use the real mail account.** The settings in `secrets.php` overrode the tests' own, so test runs sent real emails through Gmail. | Low: emails to made-up addresses, and mail-account limits used up. | In test runs, email and SMS use the log files or the test's own local mail server, never `secrets.php` (`config/config.php`). |

## 5. Detailed results (after fixes)

Each check lists what was tested, the result, and the evidence the test recorded
(where there is some).

### Sign-in and sessions

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| S1 | Sign-in cookie cannot be read by page scripts, is not sent from other sites, and is kept to BizFlow | Pass | bizflow_session=bdfik69m8m226vd7cqu1cg0fo8; path=/bizflow-test; HttpOnly; SameSite=Lax |
| S2 | A new session id is issued at sign-in (stops session fixation) | Pass |  |
| S3 | A made-up session id is never accepted (the server issues its own) | Pass |  |
| S4 | Over HTTPS the sign-in cookie is marked Secure (sent over HTTPS only) | Pass |  |
| S5 | Passwords are stored as bcrypt hashes (cost 10 or more), never as typed | Pass | $2y$10$ |
| S6 | After signing out, the old session no longer opens the dashboard | Pass | 302 /login |

### Pages and data need sign-in

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| N/dashboard | Signed out: /dashboard redirects to Log in | Pass | 302 /login |
| N/transactions | Signed out: /transactions redirects to Log in | Pass | 302 /login |
| N/transactions/create | Signed out: /transactions/create redirects to Log in | Pass | 302 /login |
| N/transactions/upload-photos | Signed out: /transactions/upload-photos redirects to Log in | Pass | 302 /login |
| N/reports | Signed out: /reports redirects to Log in | Pass | 302 /login |
| N/reports/statement | Signed out: /reports/statement redirects to Log in | Pass | 302 /login |
| N/reports/profit-loss | Signed out: /reports/profit-loss redirects to Log in | Pass | 302 /login |
| N/reports/pdf | Signed out: /reports/pdf redirects to Log in | Pass | 302 /login |
| N/reports/statement/pdf | Signed out: /reports/statement/pdf redirects to Log in | Pass | 302 /login |
| N/marketing | Signed out: /marketing redirects to Log in | Pass | 302 /login |
| N/profile | Signed out: /profile redirects to Log in | Pass | 302 /login |
| N/profile/password | Signed out: /profile/password redirects to Log in | Pass | 302 /login |
| N/profile/delete | Signed out: /profile/delete redirects to Log in | Pass | 302 /login |
| N/dashboard/amounts | Signed out: /dashboard/amounts answers 401 with no data | Pass | 401 {"error":"signed_out"} |
| N/api/csrf | Signed out: /api/csrf answers 401 with no data | Pass | 401 {"error":"signed_out"} |
| N-sync | Signed out: sending a transaction is refused (401) | Pass |  |

### A trader cannot reach another trader's data

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| X1 | B opening A's transaction edit page gets 'not found' | Pass | 404 |
| X2 | B cannot change A's transaction | Pass |  |
| X3 | B cannot delete A's transaction | Pass |  |
| X4 | A's transactions never appear in B's lists, reports or statement | Pass |  |
| X5 | B's PDF statement has only B's records | Pass |  |
| X6 | Offline entries saved under A's account cannot be sent into B's (or A's) account from B's phone | Pass |  |
| X7 | Extra fields cannot move a transaction to another account | Pass |  |

### Forms protected against submission from other websites (CSRF)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| C1 | Adding a transaction without the form token is refused | Pass | 302 /transactions/create |
| C2 | A wrong form token is refused | Pass |  |
| C3 | Another person's form token does not work in B's session | Pass |  |
| C4 | Deleting without the form token is refused | Pass |  |
| C5 | Sending an offline entry without the token is refused (403) | Pass | 403 |
| C6 | Changing the profile without the token is refused | Pass |  |
| C12 | Changing the password without the token is refused | Pass |  |
| C7 | Deleting the account without the token is refused | Pass |  |
| C8 | Signing someone out from another site does not work | Pass |  |
| C10 | Importing rows without the token is refused | Pass |  |
| C11 | Unlocking dashboard amounts without the token is refused (403) | Pass | 403 |

### Password guessing

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| G1 | After 5 wrong passwords, signing in to that email is paused, even with the right password | Pass | 429 |
| G2 | Wrong email and wrong password give the same message (does not reveal who has an account) | Pass |  |
| G3 | The password typed is never shown back in the form | Pass |  |
| G4 | Guessing the dashboard password is paused after 5 tries too | Pass | 429 {"error":"paused","message":"Too many wrong passwords. Please try again in 15 mi |
| G5 | Dashboard amounts are refused until the password is entered in this sign-in (403) | Pass |  |

### Harmful text typed into forms (XSS and SQL injection)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| H1 | Script code typed into notes, references and the profile is shown as text, never run | Pass |  |
| H2 | The typed text is still visible as plain text (Statement) | Pass |  |
| H3 | No page contacts any other website (no trackers, fonts or libraries from outside) | Pass |  |
| Q1 | Search text like ' OR 1=1 -- does not show other people's records | Pass |  |
| Q2 | SQL-like text in filters is treated as plain text | Pass |  |
| Q3 | SQL-like text in the login form does not sign anyone in | Pass |  |
| Q4 | No records were added or removed by these attempts | Pass |  |

### The server checks every value (cannot be tricked from the phone)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| V1 | Negative, huge, future-dated, unknown type or unknown network entries are refused | Pass | 422,422,422,422,422 |
| V2 | Money direction and network fee are always worked out by the server, not taken from the phone | Pass | expense,3.00 |
| V3 | Over-long text is refused | Pass |  |
| V4 | Imported rows are checked one by one: bad rows skipped, fee and direction recalculated | Pass | 1 saved, income,0.00 |

### Errors do not reveal how BizFlow is built

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| E1 | Odd addresses (lists instead of values, unknown ids) give a normal page or "not found", never a crash or code details | Pass | 200,200,200,404,404 |
| E2 | The "not found" page shows no technical details | Pass |  |
| E3 | On a real server (not this computer) error details are hidden from visitors by default | Pass | display_errors=0 (probe removed: true) |

### Blocked files and security headers

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| B1 | Program code, settings, database layout, tests, notes and folder listings cannot be downloaded | Pass |  |
| B2 | Pages tell the browser not to guess file types (nosniff) | Pass |  |
| B3 | BizFlow cannot be shown inside another website (stops click-jacking) | Pass |  |
| B4 | Pages with money figures are not stored by the browser or shared caches | Pass | no-store, no-cache, must-revalidate |
| B5 | Referrer is kept inside BizFlow | Pass |  |
| B6 | A Content Security Policy limits where scripts and files may load from | Pass | default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob:; style-src 'self' 'unsafe-inline'; img-sr |
| B7 | Camera, microphone and location access are switched off for the site | Pass | camera=(), microphone=(), geolocation=(), payment=(), usb=() |
| B8 | PDF downloads are never cached | Pass |  |
| B9 | PDF reader cannot run code hidden in a PDF (pdf.js isEvalSupported off; CVE-2024-4367) | Pass |  |

### Signing out when the phone is left

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| I1 | After 2 hours without use, BizFlow asks to sign in again | Pass | 200 then 302 /login |

### Deleting an account

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| D1 | Deleting the account removes the account and every transaction | Pass |  |
| D2 | The deleted account's session no longer opens anything | Pass |  |

## 6. Remaining risks (accepted for this MVP)

| Risk | Why it is accepted now | Possible later step |
|---|---|---|
| **HTTPS depends on the school server.** BizFlow is ready (secure cookie, HSTS and an HTTPS redirect to switch on), but the server needs a certificate. | Out of BizFlow's control; covered in Phase 9c. | Turn on the redirect in `.htaccess` once the certificate is installed. |
| The Content Security Policy allows small scripts inside pages (`'unsafe-inline'`). | Several pages use small inline scripts; all output is already escaped, so injection is already blocked. | Move inline scripts into files, then remove `'unsafe-inline'`. |
| pdf.js is version 3.11 (protected by the official setting, not upgraded). | Version 4 needs a different way of loading scripts; the fix applied fully closes CVE-2024-4367. | Upgrade pdf.js when the import screen is next changed. |
| Password guessing is limited per email, not per network address. | Keeps no IP addresses (privacy); one guess per account per minute is still very slow. | Add a per-address limit if the site is attacked. |
| The sign-up page says when an email already has an account. | Needed so traders know to sign in instead; the login page itself does not reveal it. | — |
| Passwords need 8 or more characters but are not checked against a list of common passwords. | Simple for traders with different levels of digital experience. | Refuse the most common passwords. |
| Codes travel through Gmail and Bluepeak SMS, so these two services see the trader's email or mobile number and the code. | Codes are needed to confirm an email or number; both services are stated on the privacy page, and the messages carry nothing else. | Use a mail server run by the school if one is available. |
| Codes have 4 digits. | Easy to type on a phone; 5 tries per code and the hourly limits make guessing very unlikely. | Use 6 digits if guessing is ever seen. |
| Testing was on the local XAMPP server. | The school server is set up in Phase 9c. | Re-run `tests/e2e/security.mjs` there. |

## 7. How to run the security tests again

With XAMPP running, Google Chrome and Node.js 22+ installed:

```
node tests/e2e/security.mjs
```

It creates two test accounts in the test database, runs 71 checks and deletes
the accounts at the end. Results are saved in `tests/e2e/output/results-security.json`.
