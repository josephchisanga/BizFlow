# BizFlow, Phase 9a: Test report

| | |
|---|---|
| **Project** | BizFlow, an integrated business data platform for SMEs (academic MVP) |
| **Developer** | Joseph Chisanga |
| **Phase** | 9a, Testing (Phase 9: Testing, security, deployment) |
| **Date** | 16 October 2026 |
| **Result** | **137 of 137 checks passed**, 0 failed |

## 1. Purpose

To check that every main part of BizFlow works from start to finish, as a trader
would use it, on a laptop and on an entry-level Android-sized phone, and that the
figures BizFlow shows agree with the records it saved. The tests cover the eight
needs found in the research among 50 traders at Kamwala Market, Lusaka:

1. Automatic transaction recording (typing, screenshots, PDF statements)
2. Business transaction summaries, with business and personal kept apart
3. Profit and loss reports that can be downloaded for loan applications
4. Offline entry that sends when the network returns
5. Social media marketing guidance and posting reminders
6. Security and privacy
7. A simple, readable English interface
8. Ease of use and speed on entry-level phones

Security is only checked here as far as normal use goes (for example, pages
needing sign-in and passwords being stored hashed). The full security check is
Phase 9b.

## 2. How the tests were run

- **Method:** automated end-to-end tests. A real browser (Google Chrome, without
  a window) opens BizFlow's pages, fills in the forms, presses the buttons and
  reads what appears, exactly as a person would. After each action the test also
  reads the database to confirm what was really saved, and recomputes the totals
  to check the figures on screen.
- **Test account:** a fresh account (`qa-phase9@example.test`) was created
  through the normal sign-up page, used for all tests, and deleted at the end.
  A second account was created and deleted through the Profile page to test
  account deletion. Real accounts and data were not touched (2 users and 400
  transactions before and after).
- **Screen sizes:** laptop 1366 × 768; entry-level phone 360 × 640 (a common
  size for low-cost Android phones), with phone touch emulation.
- **Slow network:** about 1.6 Mbit/s download, 750 kbit/s upload and 150 ms delay
  (similar to a weak 3G connection), measured as a first visit: the browser
  cache and BizFlow's offline helper were both bypassed so every file is
  downloaded.
- **Offline:** BizFlow was run on PHP's built-in server so the test could switch
  the server off (a real outage) and also put the phone fully offline.

| Item | Version |
|---|---|
| Operating system | Windows 11 Pro |
| Web server | Apache (XAMPP), PHP 8.2.12 |
| Database | MariaDB 10.4.32 |
| Browser | Google Chrome 155.0.8059.80 (headless) |
| Test runner | Node.js 24.19.0 (development only, not part of BizFlow) |

The tests are kept in `tests/e2e/` and can be run again (see section 7).

## 3. Summary of results

| Area | Research need | Checks | Passed |
|---|---|---|---|
| Public pages | 7, 8 | 9 | 9 |
| Sign up, log in, log out | 6, 8 | 15 | 15 |
| Recording transactions | 1, 2 | 11 | 11 |
| Transactions list, edit, delete | 1, 2 | 13 | 13 |
| Dashboard | 2, 6 | 7 | 7 |
| Import from screenshots and PDF | 1 | 8 | 8 |
| Reports: Summary, Statement, Profit & loss | 2, 3 | 15 | 15 |
| PDF downloads | 3 | 4 | 4 |
| Marketing | 5 | 8 | 8 |
| Entry-level phone (360 × 640) | 7, 8 | 23 | 23 |
| Speed on a slow connection | 8 | 5 | 5 |
| Profile and deleting an account | 6 | 7 | 7 |
| Offline entry (weak or no network) | 4 | 12 | 12 |
| **Total** | | **137** | **137** |

## 4. Detailed results

Each check lists what was tested, the result, and the evidence the test recorded
(where there is some).

### Public pages

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| P1 | Landing page loads with title and slideshow | Pass |  |
| P2 | Landing has exactly one Sign up and one Log in | Pass |  |
| P3 | Footer shows project, developer, email link and copyright | Pass |  |
| P4 | Slideshow arrow moves to the next slide | Pass |  |
| P5 | All four "How it works" screenshots load | Pass |  |
| P6 | Privacy page loads | Pass |  |
| P7 | Health check answers | Pass | {"status":"ok","timestamp":"2026-10-16T04:39:13+02:00","php":"8.2.12","database":{"ok":true}} |
| P8 | Unknown address shows a friendly "not found" page | Pass |  |
| P9 | No browser errors on public pages | Pass |  |

### Sign up, log in, log out

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| A1/dashboard | Signed out: /dashboard sends you to Log in | Pass | /login |
| A1/transactions | Signed out: /transactions sends you to Log in | Pass | /login |
| A1/reports | Signed out: /reports sends you to Log in | Pass | /login |
| A1/reports/statement/pdf | Signed out: /reports/statement/pdf sends you to Log in | Pass | /login |
| A1/marketing | Signed out: /marketing sends you to Log in | Pass | /login |
| A1/profile | Signed out: /profile sends you to Log in | Pass | /login |
| A2 | Sign up with empty boxes shows what is missing | Pass | Full name is required. \| Email is required. \| Password is required. |
| A3 | Sign up rejects a bad email and a short password | Pass | Please enter a valid email address. \| Password must be at least 8 characters. |
| A4 | Sign up works and opens "Add transaction" with a welcome message | Pass | /transactions/create |
| A5 | Password is stored hashed, never as typed | Pass |  |
| A6 | Sign out works | Pass | / |
| A7 | Signing up twice with the same email is refused | Pass |  |
| A8 | Wrong password: one general message (does not say which part was wrong) | Pass |  |
| A9 | Log in works and opens the dashboard | Pass | /dashboard |
| A10 | No browser errors during sign up and log in | Pass |  |

### Recording transactions

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| T1 | Add transaction menu has Type it in, Upload photos, Upload PDF | Pass | Type it in / Upload photos / screenshots / Upload PDF statement / Type it in / Upload photos / screenshots / Upload PDF statement |
| T2 | An incomplete form is stopped with a clear message, nothing saved | Pass | Please choose the network: Airtel or MTN. |
| T2b | Typing offers Money received, Cash out and Send money (Payment comes from imports) | Pass |  |
| T3 | Money received (K1,500 Airtel) is saved as money in with no fee | Pass | 1286,income,Deposit,business,1500.00,0.00,Airtel Money,2026-10-16 |
| T4 | Before saving, the form shows "money in" and the fee | Pass | {"dir":"Income (money in)","fee":"K 0.00"} |
| T5 | Cash out (K600 MTN) is money out with the network fee worked out (K20) | Pass | 1287,expense,Withdraw,business,600.00,20.00,MTN Money,2026-10-16 preview K 20.00 |
| T6 | Send money is saved as money out with its fee | Pass | 1288,expense,Send,business,400.00,1.20,Airtel Money,2026-10-16 |
| T7 | Money sent for yourself (school fees) is saved as Personal | Pass | 1289,expense,Send,personal,120.00,0.58,MTN Money,2026-10-16 |
| T8 | On an agent till, a deposit counts the other way (money out), shown before saving | Pass | 1290,expense,Deposit,business,300.00,0.00,MTN Money,2026-10-16 Expense (money out) |
| T9 | A transaction can be dated in an earlier month | Pass | 1291,income,Deposit,business,2000.00,0.00,Airtel Money,2026-09-12 |
| T10 | A date in the future is refused | Pass | The date cannot be in the future. |

### Transactions list, edit, delete

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| L1 | List totals (money in, out, fees, count) match what was saved | Pass | K 3,500.00 / K 1,420.00 / K 21.78 / K 2,058.22 / 6 vs 3500.00 / 1420.00 / 21.78 / 6 |
| L2 | Balance = money in − money out − fees | Pass | K 2,058.22 |
| L3 | All 6 transactions are listed | Pass |  |
| L4 | Filter Business / Personal works | Pass |  |
| L5 | Filter by network works | Pass |  |
| L6 | Filter by type works | Pass |  |
| L7 | Period "This month" leaves out last month | Pass |  |
| L8 | Search by note works | Pass |  |
| L9 | Search by reference works | Pass |  |
| L10 | Editing an amount saves it and recalculates the fee | Pass | 450.00,1.20 |
| L11 | Deleting asks first, then removes the transaction | Pass |  |
| L12 | More than 15 transactions are split into pages | Pass | 2 page links |
| L13 | No browser errors on transaction pages | Pass |  |

### Dashboard

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| D1 | Amounts are hidden until the password is entered (not in the page at all) | Pass |  |
| D2 | Wrong password on the dashboard is refused | Pass |  |
| D3 | Correct password shows this month's business balance, matching the records | Pass | K 766.00 vs 766 |
| D4 | The 30-day chart and summary appear after unlocking | Pass |  |
| D5 | Amounts stay shown in the same window after reloading | Pass |  |
| D6 | Quick actions: Add, Transactions, Reports, More | Pass | Add / Type it in / Upload photos / screenshots / Upload PDF statement / Transactions / Reports / More / Profit & loss / Marketing tips / Profile |
| D7 | No browser errors on the dashboard | Pass |  |

### Import from screenshots and PDF

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| I1 | Upload photos screen accepts pictures only | Pass |  |
| I2 | Screenshot is read on the device and 3 transactions are found for review | Pass | 3 rows |
| I3 | Amounts read correctly (450, 75, 20) | Pass | 1 0 0.00 PP261007.1022.A12345 2026-10-07 450.00 From CHANDA MULENGA 1 0 0.00 PP261008.1500.B23456 2026-10-08 75.00 To BWALYA 1 0 0.00 PP261009.0812.C34567 2026- |
| I4 | Saving the reviewed rows adds them (3 more transactions) | Pass | 3 added, now at /reports/statement?period=all |
| I5 | Upload PDF screen accepts PDF only | Pass |  |
| I6 | A PDF statement is read and imported, then the Statement opens | Pass | 3 added, at /reports/statement?period=all Imported 3 transactions, charges added automatically. |
| I7 | Imported rows get their network fees worked out | Pass |  |
| I8 | No browser errors while importing | Pass |  |

### Reports: Summary, Statement, Profit & loss

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| R1 | Summary (this month): money in, spent and fees match the records | Pass | K 3,136.00 / K 1,295.00 / K 26.16 vs 3136 / 1295 / 26.16 / 21 |
| R2 | Summary: money left after costs = in − spent − fees | Pass |  |
| R3 | Personal spending is kept out and shown on its own line | Pass |  |
| R4 | Summary (all time) matches the records | Pass |  |
| R5 | Changing the Period list reloads with that period | Pass |  |
| R6 | "Custom dates…" opens one calendar with From and To | Pass |  |
| R7 | A custom date range shows its dates and figures | Pass |  |
| R8 | Statement lists every business transaction with a running balance | Pass | 22 rows vs 22 |
| R9 | Statement closing balance = in − out − fees | Pass | 3814.84 |
| R10 | The last running balance equals the closing balance | Pass |  |
| R11 | Opening balance carries over from earlier months | Pass | 2000 vs 2000 |
| R12 | Profit & loss shows the month's profit in plain words | Pass | business made a profit of K 1,814.84 Item Amount Money in (income) Payments received from customers (15 transactions) K 3,136.00 Total income K 3,136.00 Money out (spending) Cash w |
| R13 | Profit & loss shows the last 6 months | Pass |  |
| R14 | Month arrows move to the previous month | Pass |  |
| R15 | Old /statement address opens the Statement tab | Pass |  |

### PDF downloads

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| F1 | Download PDF gives BizFlow-Summary-All-time.pdf within 5 seconds, page stays open | Pass | BizFlow-Summary-All-time.pdf 0.307s |
| F2 | Download PDF gives BizFlow-Statement-All-time.pdf within 5 seconds, page stays open | Pass | BizFlow-Statement-All-time.pdf 0.239s |
| F3 | Download PDF gives BizFlow-Profit-and-loss-October-2026.pdf within 5 seconds, page stays open | Pass | BizFlow-Profit-and-loss-October-2026.pdf 0.219s |
| F4 | No browser errors on Reports | Pass |  |

### Marketing

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| M1 | Marketing tips page loads with the tip slideshow | Pass |  |
| M2 | Next tip button changes the tip | Pass |  |
| M3 | Advice on photos, prices, stock and fast replies is there | Pass |  |
| M4 | Saving posting days shows a confirmation and stores the plan | Pass | 5 |
| M5 | Calendar reminder file is valid and repeats weekly | Pass |  |
| M6 | On a posting day the dashboard shows the reminder | Pass |  |
| M7 | "Done for today" hides the reminder | Pass |  |
| M8 | No browser errors on Marketing | Pass |  |

### Entry-level phone (360 × 640)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| S/ | Phone: / fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S/dashboard | Phone: /dashboard fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/dashboard | Phone: /dashboard has the bottom menu | Pass |  |
| S/transactions | Phone: /transactions fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/transactions | Phone: /transactions has the bottom menu | Pass |  |
| S/transactions/create | Phone: /transactions/create fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/transactions/create | Phone: /transactions/create has the bottom menu | Pass |  |
| S/transactions/upload-photos | Phone: /transactions/upload-photos fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/transactions/upload-photos | Phone: /transactions/upload-photos has the bottom menu | Pass |  |
| S/transactions/upload-pdf | Phone: /transactions/upload-pdf fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/transactions/upload-pdf | Phone: /transactions/upload-pdf has the bottom menu | Pass |  |
| S/reports | Phone: /reports fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/reports | Phone: /reports has the bottom menu | Pass |  |
| S/reports/statement | Phone: /reports/statement fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/reports/statement | Phone: /reports/statement has the bottom menu | Pass |  |
| S/reports/profit-loss | Phone: /reports/profit-loss fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/reports/profit-loss | Phone: /reports/profit-loss has the bottom menu | Pass |  |
| S/marketing | Phone: /marketing fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/marketing | Phone: /marketing has the bottom menu | Pass |  |
| S/profile | Phone: /profile fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/profile | Phone: /profile has the bottom menu | Pass |  |
| S/privacy | Phone: /privacy fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-err | No browser errors at phone size | Pass |  |

### Speed on a slow connection

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| V/dashboard | Slow 3G-like phone: /dashboard usable in under 5 s | Pass | 1.0 s to use, 1.8 s fully loaded, 247 KB |
| V/transactions | Slow 3G-like phone: /transactions usable in under 5 s | Pass | 1.1 s to use, 1.9 s fully loaded, 257 KB |
| V/transactions/create | Slow 3G-like phone: /transactions/create usable in under 5 s | Pass | 1.1 s to use, 1.9 s fully loaded, 259 KB |
| V/reports | Slow 3G-like phone: /reports usable in under 5 s | Pass | 1.1 s to use, 1.7 s fully loaded, 219 KB |
| V/marketing | Slow 3G-like phone: /marketing usable in under 5 s | Pass | 1.0 s to use, 1.8 s fully loaded, 249 KB |

### Profile and deleting an account

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| U1 | Profile changes are saved and shown | Pass |  |
| U2 | The Statement uses the new name and mobile number | Pass |  |
| U3 | Deleting an account needs the right password | Pass |  |
| U4 | Deleting an account removes the account and all its transactions | Pass | /login?account=deleted |
| U5 | No browser errors on Profile | Pass |  |
| S/login | Phone: /login fits the screen | Pass |  |
| S/register | Phone: /register fits the screen | Pass |  |

### Offline entry (weak or no network)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| O1 | After signing in, the Add transaction page is saved on the phone | Pass | 12 files saved |
| O2 | Server unreachable: the saved Add transaction form still opens | Pass |  |
| O3 | Saving while the server is unreachable keeps the entry on the phone | Pass | The connection is weak. The transaction was saved on this phone. It will be sent when you are back online. You can add another one. |
| O4 | Phone fully offline: a second entry is kept too, and a banner says 2 are waiting | Pass | You are offline. You can still add transactions. They will be saved on this phone and sent when you are back online. 2 transactions saved on this phone, waiting to send. |
| O5 | Offline, an entry with no amount is still refused | Pass |  |
| O6 | Nothing reached the server while offline | Pass |  |
| O7 | When the network returns, waiting entries are sent by themselves | Pass | 2 saved |
| O8 | Each entry is saved once with its fee worked out | Pass |  |
| O9 | Sending the same entry twice saves it only once | Pass | {"ok":true,"id":1313,"duplicate":true} |
| O10 | Online, saving goes straight through with the usual message | Pass |  |
| O11 | Signing out removes the page saved on the phone | Pass |  |
| O12 | Offline after signing out, no account details are shown | Pass |  |

## 5. Speed on a slow connection (phone size)

This is a trader's **first visit** on a weak connection: nothing is saved on the
phone yet, so every file is downloaded. "Ready to use" is when the page can be
read and tapped; "fully loaded" includes pictures and scripts. Later visits are
faster, because BizFlow keeps its style and script files on the phone.

| Page | Ready to use | Fully loaded | Downloaded |
|---|---|---|---|
| /dashboard | 1.0 s | 1.8 s | 247 KB |
| /transactions | 1.1 s | 1.9 s | 257 KB |
| /transactions/create | 1.1 s | 1.9 s | 259 KB |
| /reports | 1.1 s | 1.7 s | 219 KB |
| /marketing | 1.0 s | 1.8 s | 249 KB |

PDF downloads (Summary, Statement and Profit & loss) each arrived in about half a
second (checks F1 to F3). The Statement PDF is drawn directly rather than laid
out as a web page, so long statements are just as fast.

## 6. Faults found and observations

**Faults found in BizFlow: none.** On the first run 15 checks failed. Each one
was investigated and all were mistakes in the test script, not in BizFlow:

| First-run failure | Cause | What was changed |
|---|---|---|
| Personal **Payment** not saved (T7), and seven checks that depended on it | "Payment" is not offered when typing a transaction; by design it comes only from screenshot and PDF imports (bills, airtime, shop payments, with a K0 fee). The test tried to type one. | The test now records the personal item as **Send money**, and a new check (T2b) confirms the typing list offers Money received, Cash out and Send money. |
| Dashboard balance did not match (D3) | The dashboard **Balance** is this month's business money; the test compared it with all-time figures. | The test now compares with this month. |
| "Browser errors" (A10, D7, U5) | Chrome logs the expected "wrong password" and "form has mistakes" answers as errors. These are not faults. | Expected answers of that kind are no longer counted; real script errors still are. |
| Screenshot amounts (I3), Profit & loss wording (R12), Next tip (M2) | The test read the wrong part of the page. | The test now reads the review boxes, ignores line breaks, and uses the tip slideshow's own Next button. |

**Observations (not faults; for information):**

- When a typed transaction has more than one problem (for example, no network
  and no amount), BizFlow points out one problem at a time. This keeps the
  message short and clear on a small screen. On the second try it points out the
  next one.
- **Payment** can only be added from screenshots and PDF statements, not typed.
  Bills, airtime and shop payments usually arrive that way; a trader who wants to
  type one in can record it as **Send money**.
- The dashboard **Balance** is for the current month; the Reports Summary shows any
  period.

## 7. Limits of this testing

- Tests ran in Chrome with phone sizes and touch emulated, not on a physical
  Android phone. A short check on a real low-cost phone is still worth doing.
- Reading screenshots was tested with one sample Airtel Money screenshot (three
  messages), and PDF import with one sample statement. Real screenshots vary in
  quality and layout.
- Testing was on the local XAMPP server. The school server is covered in
  Phase 9c (deployment).
- Security beyond normal use is covered in Phase 9b.

## 8. How to run the tests again

On the development computer, with XAMPP (Apache and MySQL) running, Google Chrome
and Node.js 22 or newer installed:

```
node tests/e2e/main.mjs
node tests/e2e/offline.mjs
```

Run them in that order (the offline test uses the account the main test creates,
then deletes it). Results are saved in `tests/e2e/output/` (results files and
phone-size screenshots of every page). The `tests/` folder is for development
only: it is blocked from web access and does not need to be uploaded to the
school server.
