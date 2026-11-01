# BizFlow audit report

**Project:** Design and Development of a Web-Based Mobile Money Transaction
Management and Financial Reporting Platform for SMEs at Kamwala Market, Lusaka

**Audit date:** 29 October 2026. Figures re-run at 17:01 SAST.
**Updated:** 1 November 2026, after a full re-run and the corrections in
section 5.

**Environment:** XAMPP (PHP 8.2, MariaDB), Windows 11, headless Google Chrome,
Node.js.

**Method:**
- Code inspection.
- Automated end-to-end tests that drive the real pages and check the saved
  records.
- Extra read-only probes on real and made-up statements.

From 29 October all tests use a separate database (`bizflow_test`). The real
database stayed at 4 users and 454 transactions, and its last-change time was
the same before and after every run.

## 1. Results of the automated test suites

| Suite | 29 October 2026 | 1 November 2026 |
|---|---|---|
| `tests/e2e/main.mjs`: accounts, entry, imports, reports, PDFs, phone size, speed | 210 / 210 passed | **216 / 216 passed** |
| `tests/e2e/security.mjs` | 71 / 71 passed | **71 / 71 passed** |
| `tests/e2e/offline.mjs` | 12 / 12 passed | **12 / 12 passed** |
| `tests/e2e/password-reset.mjs` | 6 / 17 passed (P3) | **59 / 59 passed** |
| **Total** | 299 / 310 | **358 / 358** |

The main and password-reset suites grew with the new sign-up (email or phone
confirmed with a code) and the fixes below. The real database stayed at 4 users
and 454 transactions. Full details are in `docs/phase-9a-test-report.md` and
`docs/phase-9b-security-report.md`.

## 2. Features verified and how

| Feature | How it was verified |
|---|---|
| Sign up, log in, log out, idle sign-out, change password, delete account | Main suite (account and profile checks); security suite (sessions, password guessing paused after 5 tries) |
| Sign-up in three steps, with the email or phone confirmed by a 4-digit code | Main suite A2a–A4b and A7 (codes read from the test logs). **Real email** sent through Gmail on 1 November and delivered. **Real SMS:** a first attempt got 503 "temporarily unable to send" from Bluepeak (nothing charged); a later test text was accepted and marked "sent" by Bluepeak on 1 November at 19:42, charged K0.90 (P12) |
| Password reset by email or SMS | Password-reset suite, 59 checks: email through a mail server the test starts locally, SMS through the test log (S1–S14), including numbers matched however they are typed and one number per account |
| Manual entry: direction (money in / money out) and fee | Main suite: saved fee and live preview compared for each operation; agent-till entries (AG5) |
| Fee calculation: Airtel tariff of 4 January 2026, levy split out | Main suite I20, I23–I25, K1–K6. Tables compared with Airtel's official tariff guide |
| Airtel PDF import, current layout | Made-up sample in tests (I18–I21, N1). **Real statement (1–21 Oct 2026):** 27/27 rows read, K1,897.74 in and K2,153.00 out, equal to Airtel's own totals, with 27/27 transaction IDs |
| Airtel PDF import, older layout | One made-up 3-row PDF (I6, I13): 3/3 rows |
| MTN MoMo PDF import | Made-up sample in tests (N2, N3). **Real statement (24 Jul–22 Oct 2026):** 7/7 rows, printed fees used, 7/7 transaction IDs |
| Agent-till imports | AG1–AG4. The probe gives profit K62.00, equal to the wallet's real gain |
| Business / Personal choice on import | PS1–PS3 |
| Owner money and own transfers kept out of profit | W1–W5 |
| Duplicate detection | By transaction ID, by text, and against older rows without IDs (I12, I13, I21, J1–J3, N4) |
| Balance check against the statement | B1–B4, AG2, AG4. Both real-use imports in the live database reconciled to Airtel's closing balance of K152.81 |
| Reports: Summary, Statement, Profit & loss, and their PDFs | Main suite: report figures against the database; PDF downloads under 1 second |
| Offline entry and sync | Offline suite: weak and no network simulated by stopping the server and in Chrome; queued entries sync once, with no duplicates |
| Account separation | Security X1–X7: another trader's records cannot be viewed, changed, deleted, listed, exported or moved |
| Security controls | Security suite: CSRF, XSS and SQL injection, server-side validation, error hiding, blocked files and headers. `config/secrets.php`, `config/config.php`, `storage/` and `database/` return 403 |
| Database backup | `bin/backup-db.php` backup restored into a separate database: users, transactions, totals and fees identical |

## 3. Problems found, and their status

| # | Problem | Status |
|---|---|---|
| P1 | Agent-till imports recorded money in as spending, and charged the customer's fee to the agent. The balance check could not detect this. | **Fixed and tested** (AG1–AG5). The check now counts rows the way the Statement does. |
| P2 | Every PDF import was saved as Business, so personal money counted as business. | **Fixed and tested** (PS1–PS3) |
| P3 | Password-reset email fails: the mail server rejects the saved login, and the password-reset tests cannot run while `secrets.php` overrides their settings. | **Fixed and tested (1 November).** A Gmail app password for bizflow07@gmail.com works and a real email was delivered. Test runs ignore `secrets.php` for mail and SMS. A short network drop is retried once. All 59 password-reset checks pass |
| P4 | No version control or backups. | **Fixed:** git repository (secrets, test output and backups excluded); backup script, with a restore check |
| P5 | Tests ran on the real database. | **Fixed:** separate `bizflow_test` database |
| P6 | Imported descriptions now store other people's names and phone numbers; the privacy page does not mention this. | **Fixed (1 November).** The privacy page also now says the mobile number is required and that Gmail and Bluepeak deliver the codes |
| P7 | The earlier test reports in `docs/` show old check counts (137 and 70). | **Fixed (1 November).** Both reports were rebuilt from the 1 November results (287 and 71 checks) |
| P8 | 400 older rows use the pre-2026 Airtel send fees, with no levy and no transaction IDs. | **Accepted by the owner:** left unchanged |
| P9 | MTN typed-entry fees are BizFlow's own table, because MTN publishes no tariff online. The MTN balance check works out the opening balance from the rows, so it is weaker than Airtel's. | **Limitation:** to be stated in the thesis |
| P10 | Test runs sent real emails through the Gmail account, because `secrets.php` overrode the tests' settings. | **Fixed (1 November):** test runs use the log files or their own local mail server |
| P11 | Report checks R5 and R14 failed from 1 November: they expected last month to hold only one K2,000 sale, but the made-up statements have October 2026 rows. A mistake in the tests, not in BizFlow. | **Fixed (1 November):** the checks compare with the database |
| P12 | Real SMS delivery was not confirmed: Bluepeak answered 503 "temporarily unable to send" on 1 November. The setup and code match Bluepeak's documentation; the cause was on Bluepeak's side. | **Fixed (1 November).** A later test text through `bin/send-test-sms.php` was accepted, marked "sent" by Bluepeak and charged K0.90 (one message). The SMS timeout is now 30 seconds, because this network sometimes takes over 20 seconds to reach Bluepeak |

## 4. Still needs testing

- Real Android phones and browsers other than Chrome. Phone size and slow
  networks were simulated only.
- Truly offline use on a phone.
- A real agent-till statement. The agent fix follows how the wallet moves; no
  real agent layout has been seen.
- Real older-layout Airtel statements, multi-page statements, scanned PDFs,
  and MTN screenshots.
- HTTPS deployment on the school server, including the secure cookie setting.
- Many users at once.
- Accessibility with a screen reader.
- Known vulnerabilities in Dompdf 3.1.6.
- **Testing with Kamwala Market traders.** There is no user-acceptance evidence
  yet.

## 5. Corrections

| Correction | Status (1 November 2026) |
|---|---|
| P3, email | **Done.** Working Gmail app password; tests independent of `secrets.php` |
| P6, privacy page | **Done** |
| P7, test reports | **Done** |
| P8 and P9, thesis | **Still to do, in the thesis text:** state the limits on older data, MTN tariffs and the MTN balance check |
| P12, SMS | **Done.** A real test text was sent |

## 6. What the thesis can and cannot claim

| Can claim, with evidence | Cannot claim yet |
|---|---|
| Reading Airtel and MTN PDF statements and screenshots in the browser | **Direct Airtel or MTN API integration**: none exists |
| Fees per Airtel's 4 January 2026 tariff, with the levy shown separately | **User acceptance**: no trials with traders yet |
| Duplicate detection, and reconciliation with the statement's closing balance | **Improved loan access**: no evidence |
| 358 automated checks passing (main, security, offline and password-reset suites, 1 November 2026) | **Comprehensive security compliance**: 71 automated checks, not an audit or certification |
| Sign-up confirmed by an email or SMS code, and password reset by email or SMS, with a real email and a real text sent | **Proof a text reached the handset**: Bluepeak's "sent" means the mobile network accepted it; it gives no delivery receipt |

## How to reproduce

With XAMPP running, Chrome and Node.js installed, and the test link set up (see
the README, *Testing*):

```
node tests/e2e/main.mjs
node tests/e2e/offline.mjs
node tests/e2e/security.mjs
node tests/e2e/password-reset.mjs
```

Run the offline suite straight after the main one: it uses the account the main
suite creates.

The real-statement checks were run on the owner's own statements, which are
not stored in the project for privacy reasons.
