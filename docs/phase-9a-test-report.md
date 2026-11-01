# BizFlow, Phase 9a: Test report

| | |
|---|---|
| **Project** | BizFlow, an integrated business data platform for SMEs (academic MVP) |
| **Developer** | Joseph Chisanga |
| **Phase** | 9a, Testing (Phase 9: Testing, security, deployment) |
| **Date** | First run 16 October 2026; updated with a full re-run on 1 November 2026 |
| **Result** | **287 of 287 checks passed**, 0 failed (main 216, offline 12, password reset 59) |

This version replaces the 16 October report (137 checks). Since then BizFlow
gained balance checks against Airtel and MTN statements, agent-till imports,
sign-up with an email or SMS code, and password reset by email or SMS, and the tests
grew with them.
The audit of 29 October (`docs/audit-report.md`) lists the faults found along
the way and how each was fixed.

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
- **Test accounts and database:** fresh accounts are created through the normal
  three-step sign-up (name and password, then email and phone, then the code),
  used for the tests, and deleted at the end. All tests run on a separate
  database, `bizflow_test`; the real database stayed at 4 users and 454
  transactions.
- **Email and text messages:** during tests, codes are written to log files
  (`storage/mail.log`, `storage/sms.log`) or sent to a small mail server the
  test starts on the same computer, never to the real Gmail account or to
  Bluepeak.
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
| Browser | Google Chrome 156.0.8078.74 (headless) |
| Email sending | PHPMailer 6 (installed with Composer) |
| Test runner | Node.js 24.19.0 (development only, not part of BizFlow) |

The tests are kept in `tests/e2e/` and can be run again (see section 8).

## 3. Summary of results

| Area | Research need | Checks | Passed |
|---|---|---|---|
| Public pages | 7, 8 | 9 | 9 |
| Sign up, log in, log out | 6, 8 | 23 | 23 |
| Recording transactions | 1, 2 | 11 | 11 |
| Transactions list, edit, delete | 1, 2 | 16 | 16 |
| Dashboard | 2, 6 | 18 | 18 |
| Import from screenshots and PDF | 1, 2 | 55 | 55 |
| Reports: Summary, Statement, Profit & loss | 2, 3 | 15 | 15 |
| PDF downloads | 3 | 4 | 4 |
| Marketing | 5 | 8 | 8 |
| Entry-level phone (360 × 640) | 7, 8 | 27 | 27 |
| Speed on a slow connection | 8 | 5 | 5 |
| Profile and deleting an account | 6 | 25 | 25 |
| Offline entry (weak or no network) | 4 | 12 | 12 |
| Sending email (SMTP) | 6 | 9 | 9 |
| Forgot password: the whole journey (email or SMS) | 6 | 50 | 50 |
| **Total** | | **287** | **287** |

The full security check (71 more checks, all passed) is in the Phase 9b report.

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
| P7 | Health check answers | Pass | {"status":"ok","timestamp":"2026-11-01T20:21:15+02:00","php":"8.2.12","database":{"ok":true}} |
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
| A2a | Sign up step 1 asks only for name and password, with a "Next" button | Pass |  |
| A2 | Sign up with empty boxes shows what is missing | Pass | Full name is required. \| Password is required. \| Confirm password is required. |
| A3 | Sign up rejects a short password | Pass | Password must be at least 8 characters. |
| A3b | Sign up refuses two passwords that do not match | Pass |  |
| A3c | Sign up asks for Password and Confirm password | Pass |  |
| A3d | "Next" opens step 2: email, phone, and a choice of email or SMS for the code | Pass |  |
| A3e | Step 2 rejects a bad email and phone, and asks where to send the code | Pass | Please enter a valid email address. \| Enter a mobile number, for example 0971234567. Numbers outside Zambia start with + and the country code. \| Choose where we should send your code. |
| A3f | Choosing SMS texts a 4-digit code to the number and opens step 3 | Pass | /register/verify |
| A3g | A wrong code is refused, with the tries left | Pass | That code is not right. You have 4 tries left. |
| A4 | The right code makes the account and opens "Add transaction" with a welcome message | Pass | /transactions/create |
| A4b | The account keeps the phone number and notes it was checked by SMS | Pass |  |
| A5 | Password is stored hashed, never as typed | Pass |  |
| A6 | Sign out works | Pass | / |
| A7 | Signing up twice with the same email is refused | Pass |  |
| A8 | Wrong password: one general message (does not say which part was wrong) | Pass |  |
| A9 | Log in works and opens the dashboard (no "Welcome back" message) | Pass | /dashboard |
| A10 | No browser errors during sign up and log in | Pass |  |

### Recording transactions

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| T1 | Add transaction menu has Type it in, Upload photos, Upload PDF | Pass | Type it in / Upload photos / screenshots / Upload PDF statement / Type it in / Upload photos / screenshots / Upload PDF statement |
| T2 | An incomplete form is stopped with a clear message, nothing saved | Pass | Please choose the network: Airtel or MTN. |
| T2b | Typing offers Money received, Cash out, Send money and Payment (bills, airtime, shops) | Pass |  |
| T3 | Money received (K1,500 Airtel) is saved as money in with no fee | Pass | 1352,income,Deposit,business,1500.00,0.00,Airtel Money,2026-11-01 |
| T4 | Before saving, the form shows "money in" and the fee | Pass | {"dir":"Income (money in)","fee":"K 0.00"} |
| T5 | Cash out (K600 MTN) is money out with the network fee worked out (K20) | Pass | 1353,expense,Withdraw,business,600.00,20.00,MTN Money,2026-11-01 preview K 20.00 |
| T6 | Send money is saved as money out with its fee | Pass | 1354,expense,Send,business,400.00,1.60,Airtel Money,2026-11-01 |
| T7 | Money sent for yourself (school fees) is saved as Personal | Pass | 1355,expense,Send,personal,120.00,0.58,MTN Money,2026-11-01 |
| T8 | On an agent till, a deposit counts the other way (money out), shown before saving | Pass | 1356,expense,Deposit,business,300.00,0.00,MTN Money,2026-11-01 Expense (money out) |
| T9 | A transaction can be dated in an earlier month | Pass | 1357,income,Deposit,business,2000.00,0.00,Airtel Money,2026-10-12 |
| T10 | A date in the future is refused | Pass | The date cannot be in the future. |

### Transactions list, edit, delete

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| L1 | List totals (money in, out, fees, count) match what was saved | Pass | K 3,500.00 / K 1,420.00 / K 22.18 / K 2,057.82 / 6 vs 3500.00 / 1420.00 / 22.18 / 6 |
| L2 | Balance = money in − money out − fees | Pass | K 2,057.82 |
| L3 | All 6 transactions are listed | Pass |  |
| L4 | Filter Business / Personal works | Pass |  |
| L5 | Filter by network works | Pass |  |
| L6 | Filter by type works | Pass |  |
| L7 | Period "This month" leaves out last month | Pass |  |
| L8 | Search by note works | Pass |  |
| L9 | Search by reference works | Pass |  |
| L10 | Editing an amount saves it and recalculates the fee | Pass | 450.00,1.60 |
| L11 | Deleting asks first, then removes the transaction | Pass |  |
| L12 | More than 15 transactions are split into pages | Pass | 2 page links |
| L14 | A typed bill payment (K350) is saved as Payment, money out, with no network fee | Pass | 1370,expense,Payment,business,350.00,0.00,Airtel Money,2026-11-01 |
| L15 | Before saving, the form shows a Payment as money out with K 0.00 fee | Pass | {"dir":"Expense (money out)","fee":"K 0.00"} |
| L16 | A Payment stays money out with no fee even on an agent till | Pass | 1371,expense,Payment,business,2000.00,0.00,MTN Money,2026-11-01 |
| L13 | No browser errors on transaction pages | Pass |  |

### Dashboard

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| D1 | Amounts are hidden until the password is entered (not in the page at all) | Pass |  |
| D2 | Wrong password on the dashboard is refused | Pass |  |
| D3 | Balance = business money carried forward to date (brought forward + this month) | Pass | K 416.00 vs 2000 + -1584 |
| D3b | Under it: "Brought forward" = last month's closing balance, "This month" = this month so far | Pass | K 2,000.00 / - K 1,584.00 |
| D3c | Dashboard figures match this month's Statement (opening and closing balance) | Pass | 2000 / 416 |
| D4 | The 30-day chart and summary appear after unlocking | Pass |  |
| D5 | Amounts stay shown in the same window after reloading | Pass |  |
| D8 | In a new window during the same sign-in, amounts show without the password again | Pass |  |
| D9 | The eye hides the amounts at once | Pass |  |
| D10 | Once hidden with the eye, they stay hidden in that window after a reload | Pass |  |
| D11 | Tapping the eye again shows them without asking for the password | Pass |  |
| D12 | After signing out and in again, the password is needed again | Pass | amounts answer 403 |
| D13 | The eye then opens the password box | Pass |  |
| D6 | Quick actions: Add, Transactions, Reports, More | Pass | Add / Type it in / Upload photos / screenshots / Upload PDF statement / Transactions / Reports / More / Profit & loss / Marketing tips / Profile |
| D14 | No "Welcome back" greeting and no notification bell on the dashboard | Pass |  |
| D15 | The owner's name appears once, under Sign out | Pass |  |
| D16 | With no business name yet, the top right is empty (no owner name there) | Pass |  |
| D7 | No browser errors on the dashboard | Pass |  |

### Import from screenshots and PDF

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| I1 | Upload photos screen accepts pictures only | Pass |  |
| I15 | First visit: a note says the picture reader downloads about 7 MB once | Pass |  |
| I2 | Screenshot is read on the device and 3 transactions are found for review | Pass | 3 rows |
| I3 | Amounts read correctly (450, 75, 20) | Pass | 1 0 0.00 PP261007.1022.A12345 2026-10-07 450.00 From CHANDA MULENGA 1 0 0.00 PP261008.1500.B23456 2026-10-08 75.00 To BWALYA 1 0 0.00 PP261009.0812.C34567 2026- |
| I4 | Saving the reviewed rows adds them (3 more transactions) | Pass | 3 added, now at /reports/statement?period=all |
| I16 | Once the reader is saved on the phone, the 7 MB note is no longer shown | Pass |  |
| I5 | Upload PDF screen accepts PDF only | Pass |  |
| I17 | The PDF screen has no picture-reader note | Pass |  |
| I6 | A PDF statement is read and imported, then the Statement opens | Pass | 3 added, at /reports/statement?period=all Imported 3 transactions, charges added automatically. |
| I7 | Imported rows get their network fees worked out | Pass |  |
| I12 | Uploading the same screenshot again adds nothing and says so | Pass | 0 added: Nothing new to add: all 3 transactions are already recorded in BizFlow. |
| I13 | Uploading the same PDF statement again adds nothing and says so | Pass | 0 added: Nothing new to add: all 3 transactions are already recorded in BizFlow. |
| I14 | Two real look-alike transactions (same day and amount, no reference or text) are both kept | Pass | 2 added |
| I9 | Editing an imported Payment opens with Payment chosen, shown as money out with no fee | Pass | {"op":"Payment","ops":"Deposit,Withdraw,Send,Payment","dir":"Expense (money out)","fee":"K 0.00"} |
| I10 | Saving the edit keeps it a Payment (money out, K0 fee) | Pass | Payment,expense,0.00,Airtime, note edited |
| I11 | Editing other types offers the usual four types | Pass |  |
| I18 | The current Airtel statement layout is read: all 7 rows, money in and out (with fees) match the statement | Pass | 7 rows, in 422.74, out 360.74 |
| I19 | Each Airtel row gets its type from the statement (received money stays money in) | Pass | DDWSPDP \| 6: "Airtel rewards" \| 7: "Paid to ZESCO" |
| I20 | Airtel fees are taken out of the debit, not added on top (K205 = K200 + K5; K40.74 = K40 + K0.74) | Pass | Deposit 300.00+0.00, Deposit 120.00+0.00, Withdraw 200.00+5.00, Send 40.00+0.74, Payment 10.00+0.00, Deposit 2.74+0.00, Payment 105.00+0.00 |
| I21 | Importing the same Airtel statement again adds nothing | Pass |  |
| J1 | Imported rows keep the statement's own transaction ID (e.g. CI240301.0910.A11111) | Pass | CI240301.0910.A11111, PP240302.1020.B22222, CO240303.1405.C33333, PP240304.1531.D44444, MP240305.1717.E55555, XX240306.0153.F66666, MP240307.1940.G77777 |
| J2 | Two look-alike rows with different transaction IDs are both kept; the same ID again is skipped | Pass | 2 kept, then 0 added: Nothing new to add: this transaction is already recorded in BizFlow. |
| J3 | An older row saved without an ID is still matched when the statement is imported again with IDs | Pass | 0 added: Nothing new to add: this transaction is already recorded in BizFlow. |
| B1 | After the Airtel import, BizFlow checks the statement: K500 opening + the 7 rows = its K562 closing, and says it matches | Pass | Imported 7 transactions, charges added automatically. Checked against the Airtel statement: its closing balance of K 562.00 matches BizFlow ✓ \| Airtel Money\|7\|500.000\|562.000\|562.000\|1\|01 Mar 2 |
| B2 | Older-layout statements and photos (no balances printed) make no check; importing again checks again | Pass | 2 checks |
| B3 | When the rows do not add up to the closing balance, BizFlow says so and shows the K10 difference | Pass | Imported 1 transaction, charges added automatically. Please check: the MTN statement closes at K 120.00, but the rows in BizFlow give K 110.00 (a difference of K 10.00). Look for rows marked "check" o |
| B4 | The upload page lists recent statement checks, newest first, with Matches / Differs | Pass | 1 Nov 2026 MTN 01 Jul 2024 to 31 Jul 2024 1 K 120.00 K 110.00 Differs by K 10.00 \|\| 1 Nov 2026 Airtel 01 Mar 2024 to 07 Mar 2024 7 K 562.00 K 562.00 Matches ✓ \|\| 1 Nov 2026 Airtel 01 Mar 2024 to 0 |
| I22 | A row that does not add up to the statement balance is imported but marked to check | Pass | -,-,-,balance_mismatch,balance_mismatch,-,- |
| N1 | Airtel descriptions say what happened (money received is not "Sent to", agents are named as agents, no "ZESCO ZESCO") | Pass | Cash deposited at agent Test Agent One \| Money received from Test Customer Two \| Cash withdrawn at agent Test Agent One \| Sent to Test Supplier Three \| Paid to Airtel Networks Zambia Plc \| Airtel |
| N2 | MoMo rows are read with wrapped names and numbers put back together and agent codes removed | Pass | Cash deposited at agent Agent Two (+260 969988776) \| Received from TEST TRADING COMPANY LIMITED (+260 765544332) - Invoice 17 for maize \| Cash out at agent TESTAGENT ONE (+260 961122334) \| Paid for |
| N3 | MoMo: the printed fee is used, IDs are kept, and the statement check matches its K742 closing balance | Pass | Deposit 500.00+0.00, Deposit 450.00+0.00, Withdraw 200.00+5.00, Payment 3.00+0.00 \| Imported 4 transactions, charges added automatically. Checked against the MTN statement: its closing balance of K 7 |
| N4 | A row saved with the old wording is still recognised when the statement is imported again | Pass | 0 added: Nothing new to add: this transaction is already recorded in BizFlow. |
| AG1 | Agent till import: money into the wallet is the agent's income (cash-out sales) with no fee charged to the agent | Pass | Withdraw/income/300.00+0.00, Withdraw/income/120.00+0.00, Payment/expense/205.00+0.00, Send/expense/40.00+0.74, Payment/expense/10.00+0.00, Withdraw/income/2.74+0.00, Payment/expense/105.00+0.00 |
| AG2 | Agent till import: the agent cashing out itself is kept but marked to check, and the check matches the K562 closing balance | Pass | Payment/expense/205.00/0.00/unclassified \| Imported 7 transactions, charges added automatically. Checked against the Airtel statement: its closing balance of K 562.00 matches BizFlow ✓ |
| AG3 | Agent till Profit & loss: K422.74 income, profit K62.00 (what the wallet really gained) | Pass |  |
| AG4 | A row saved the wrong way round is caught by the statement check (BizFlow K -100 vs statement K 100) | Pass | Imported 1 transaction, charges added automatically. Please check: the Airtel statement closes at K 100.00, but the rows in BizFlow give - K 100.00 (a difference of K 200.00). Look for rows marked "ch |
| AG5 | Typed on an agent till: a customer cash-out (K500) is income with no fee to the agent, also in the live preview | Pass | 1411,income,Withdraw,business,500.00,0.00,Airtel Money,2024-05-21 preview K 0.00 |
| PS1 | The PDF upload asks whether the statement is for the business (Business chosen unless changed) | Pass | business*,personal |
| PS2 | Imported as Personal: all 7 rows are Personal, kept out of the Profit & loss, and the Personal list opens | Pass | personal,personal,personal,personal,personal,personal,personal \| /transactions?scope=personal \| Imported 7 transactions, charges added automatically. They were saved as Personal, so they are kept ou |
| PS3 | Changing one imported row to Business moves just that row into the Profit & loss (K300 income) | Pass | business |
| I23 | MoMo: the fee printed on the statement is used (K19), not the table (K20); without it the table applies | Pass | printed 580.00/19.00, table 580.00/20.00 |
| I24 | An Airtel debit no fee band explains is kept whole and marked to check | Pass | 2.00/0.00/fee_unknown |
| I25 | Editing an imported row keeps the fee the statement proved | Pass | 0.74 / Supplier, note edited |
| K1 | Send money asks "Sent to" (same network, other network, bank) for Airtel; Payment asks "Paid for"; MTN has only its own send fee | Pass | send,other_network,bank \| none,merchant \| MTN shown false |
| K2 | Airtel send K40: K0.74 fee shown and saved, with K0.32 government levy on its own | Pass | K 0.74 "Includes K 0.32 government levy" saved 0.74/0.32/send |
| K3 | Airtel 2026 fees: other network K200 = K5.40 (K0.40 levy), bank K500 = K5.00, shop K600 = K5.00, bill = free | Pass | 5.40/0.40/other_network \| 5.00/0.00/bank \| 5.00/0.00/merchant \| 0.00/0.00/none |
| K4 | MTN typed send keeps the built-in MTN fee (K0.58) | Pass | 0.58/0.00/send |
| K5 | Profit & loss shows network charges and the government levy on separate lines, and the tariff date | Pass | "Money out (spending)\nCash withdrawn for the business\n(1 transaction)\n\tK 200.00\nPayments and purchases\n(2 transactions)\n\tK 115.00\nMoney sent (suppliers, rent, wages)\n(1 transaction)\n\tK 40. |
| W1 | The form asks "What is this money?": business, owner money, moving between own wallets, personal | Pass |  |
| W2 | Owner money and an own transfer are saved as such (with their fees) | Pass | owner/income/1000.00/0.00 \| transfer/expense/300.00/5.40 \| business/income/500.00/0.00 \| business/expense/200.00/1.30 |
| W3 | Profit & loss counts only business money: K500 in, K200 out, fees K6.70, profit K293.30; owner money and transfers listed apart | Pass | "Total income\tK 500.00\nMoney out (spending)\nMoney sent (suppliers, rent, wages)\n(1 transaction)\n\tK 200.00\nMobile money charges\n(Airtel / MTN fees)\n\tK 5.90\nGovernment mobile money levy\tK 0. |
| W4 | The Statement still shows all the money: K1,500 in, K500 out, with owner money and the transfer marked | Pass | "Total money in\nK 1,500.00\nTotal money out\nK 500.00\nTotal network fees\nK 6.70\nof which government levy\nK 0.80\nMoney left " |
| W5 | The list can be filtered to owner money, and those rows are tagged | Pass | {"rows":1,"tagged":true} |
| K6 | The statement shows how much of the fees is government levy, and where the fees come from | Pass | of which government levy K 0.32 |
| I8 | No browser errors while importing | Pass |  |

### Reports: Summary, Statement, Profit & loss

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| R1 | Summary (this month): money in, spent and fees match the records | Pass | K 1,786.00 / K 3,250.00 / K 20.00 vs 1786 / 3250 / 20 / 19 |
| R2 | Summary: money left after costs = in − spent − fees | Pass |  |
| R3 | Personal spending is kept out and shown on its own line | Pass |  |
| R4 | Summary (all time) matches the records | Pass |  |
| R5 | Changing the Period list reloads with that period | Pass | K 3,450.00 / K 395.00 / K 6.48 vs 3450 / 395 / 6.48 / 7 |
| R6 | "Custom dates…" opens one calendar with From and To | Pass |  |
| R7 | A custom date range shows its dates and figures | Pass |  |
| R8 | Statement lists every business-wallet transaction with a running balance | Pass | 72 rows vs 72 |
| R9 | Statement closing balance = in − out − fees | Pass | 1660.6 |
| R10 | The last running balance equals the closing balance | Pass |  |
| R11 | Opening balance carries over from earlier months | Pass | 3144.6 vs 3144.6 |
| R12 | Profit & loss shows the month's profit in plain words | Pass | business made a loss of K 1,484.00 Item Amount Money in (income) Payments received from customers (15 transactions) K 1,786.00 Total income K 1,786.00 Money out (spending) Payments and purchases (2 tr |
| R13 | Profit & loss shows the last 6 months | Pass |  |
| R14 | Month arrows move to the previous month | Pass | business made a profit of K 3,048.52 Item Amount Money |
| R15 | Old /statement address opens the Statement tab | Pass |  |

### PDF downloads

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| F1 | Download PDF gives BizFlow-Summary-All-time.pdf within 5 seconds, page stays open | Pass | BizFlow-Summary-All-time.pdf 0.167s |
| F2 | Download PDF gives BizFlow-Statement-All-time.pdf within 5 seconds, page stays open | Pass | BizFlow-Statement-All-time.pdf 0.154s |
| F3 | Download PDF gives BizFlow-Profit-and-loss-November-2026.pdf within 5 seconds, page stays open | Pass | BizFlow-Profit-and-loss-November-2026.pdf 0.133s |
| F4 | No browser errors on Reports | Pass |  |

### Marketing

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| M1 | All 18 tips are picture cards (picture above the words) with a "Try this today" line, in 6 topics | Pass | {"cards":18,"withPic":18,"tries":18,"sections":6,"steps":6,"examples":6} |
| M2 | Posting on WhatsApp and Facebook is one column of 6 steps, each with a picture and an example post | Pass |  |
| M3 | Advice on photos, prices, stock and fast replies is there, as six posting steps | Pass |  |
| M4 | The page opens straight on the tips (no opening banner or topic buttons) | Pass |  |
| M5 | The Posting Plan is gone (no plan form, no reminder calendar file) | Pass |  |
| M6 | The dashboard shows no posting reminder | Pass |  |
| M7 | Every tip and posting step shows its own drawing (24, none repeated) | Pass |  |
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
| S/profile/password | Phone: /profile/password fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/profile/password | Phone: /profile/password has the bottom menu | Pass |  |
| S/profile/delete | Phone: /profile/delete fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-nav/profile/delete | Phone: /profile/delete has the bottom menu | Pass |  |
| S/privacy | Phone: /privacy fits the screen (no sideways scrolling), buttons big enough to tap | Pass | width 360 |
| S-err | No browser errors at phone size | Pass |  |

### Speed on a slow connection

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| V/dashboard | Slow 3G-like phone: /dashboard usable in under 5 s | Pass | 1.0 s to use, 1.8 s fully loaded, 247 KB |
| V/transactions | Slow 3G-like phone: /transactions usable in under 5 s | Pass | 1.1 s to use, 1.9 s fully loaded, 259 KB |
| V/transactions/create | Slow 3G-like phone: /transactions/create usable in under 5 s | Pass | 1.1 s to use, 1.9 s fully loaded, 263 KB |
| V/reports | Slow 3G-like phone: /reports usable in under 5 s | Pass | 1.0 s to use, 1.7 s fully loaded, 258 KB |
| V/marketing | Slow 3G-like phone: /marketing usable in under 5 s | Pass | 1.0 s to use, 1.6 s fully loaded, 213 KB |

### Profile and deleting an account

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| U20 | Profile is one column and lists Change password, Delete my account, then How we handle your data last | Pass | Change password / Delete my account / How we handle your data |
| U21 | Change password opens its own page, with a way back to Profile | Pass |  |
| U22 | How we handle your data opens the privacy page | Pass |  |
| U1 | Profile changes are saved and shown | Pass |  |
| U1b | Top right shows only the business name; the phone number appears nowhere | Pass |  |
| U2 | The Statement uses the new name and never shows the mobile number | Pass |  |
| U6 | Change password: a wrong current password is refused | Pass | That is not your current password. |
| U7 | Change password: a new password under 8 characters is refused | Pass | The new password must be at least 8 characters. |
| U8 | Change password: the same password again is refused | Pass | Choose a password different from your current one. |
| U9 | Change password works and says so | Pass | Your password has been changed. Use the new password next time you sign in. |
| U10 | Still signed in after changing the password | Pass |  |
| U11 | The old password no longer works | Pass |  |
| U12 | The new password works | Pass |  |
| U13 | Guessing the current password on Profile is paused after 5 tries | Pass | Too many wrong passwords. Please try again in 15 minutes. |
| U14 | Log in page links to "Forgot your password?" (email code reset) | Pass |  |
| U15 | Administrator reset gives a temporary password and lifts the pause | Pass | Password reset for QA Trader Two (qa-phase9@example.test). |
| U16 | The temporary password signs in | Pass |  |
| U17 | The trader can then set their own password on Profile | Pass | Your password has been changed. Use the new password next time you sign in. |
| U18 | The administrator reset did not touch the transactions | Pass |  |
| U19 | Delete my account opens its own page from the Profile list | Pass |  |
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
| O3 | Saving while the server is unreachable keeps the entry on the device | Pass | The connection is weak. The transaction was saved on this device. It will be sent when you are back online. You can add another one. |
| O4 | Phone fully offline: a second entry is kept too, and a banner says 2 are waiting | Pass | You are offline. You can still add transactions. They will be saved on this device and sent when you are back online. 2 transactions saved on this device, waiting to send. |
| O5 | Offline, an entry with no amount is still refused | Pass |  |
| O6 | Nothing reached the server while offline | Pass |  |
| O7 | When the network returns, waiting entries are sent by themselves | Pass | 2 saved |
| O8 | Each entry is saved once with its fee worked out | Pass |  |
| O9 | Sending the same entry twice saves it only once | Pass | {"ok":true,"id":1435,"duplicate":true} |
| O10 | Online, saving goes straight through with the usual message | Pass |  |
| O11 | Signing out removes the page saved on the phone | Pass |  |
| O12 | Offline after signing out, no account details are shown | Pass |  |

### Sending email (SMTP)

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| M1 | Sends through an SMTP server, upgrading to an encrypted connection (STARTTLS) before logging in | Pass | Sent to trader@example.test. Check the inbox (and the spam folder). |
| M2 | The email arrives intact: sender name, recipient, subject and text | Pass |  |
| M3 | The mail password never appears in what is sent or logged | Pass |  |
| M4 | With certificate checks on (the default), an untrusted server certificate is refused | Pass | Not sent: SMTP Error: Could not connect to SMTP host. Connection failed. stream_socket_enable_crypto(): SSL operation failed with code 1. OpenSSL Error messages: error:0A000086:SSL routines::certifica |
| M5 | A server that cannot encrypt is refused before the login is sent | Pass | Not sent: SMTP Error: Could not connect to SMTP host. STARTTLS command failed Not implemented |
| M6 | A wrong mail login gives a clear error, nothing is sent | Pass | Not sent: SMTP Error: Could not authenticate. |
| M7 | Also works with SSL from the start (port 465 style) | Pass | Sent to trader@example.test. Check the inbox (and the spam folder). |
| M8 | If the mail server cannot be reached, it says so (no crash) | Pass | Not sent: SMTP Error: Could not connect to SMTP host. Failed to connect to server |
| M9 | Without mail settings it says email is not set up | Pass |  |

### Forgot password: the whole journey

| ID | What was checked | Result | Evidence |
|---|---|---|---|
| F0 | A signed-in user is sent to the dashboard instead | Pass |  |
| F1 | Log in page links to "Forgot your password?" | Pass |  |
| F2 | A badly typed email is pointed out | Pass |  |
| F3 | An email with no account gets the same answer and no email is sent | Pass | If an account uses that email, we have sent it a 4-digit code. It works for 10 minutes. Check your spam folder too. |
| F4 | For a real account a code email arrives (email matched whatever the capitals) | Pass | Your BizFlow password reset code |
| F5 | The page shows the same message as for an unknown email (no hint who has an account) | Pass |  |
| F6 | The page shows where it went without the full address | Pass |  |
| F7 | The email has the code, how long it works, and a warning if it was not you | Pass |  |
| F8 | Only a hash of the code is stored, valid for 10 minutes | Pass | 0,10,1 |
| F9 | Letters or the wrong length are refused without using up a try | Pass |  |
| F10 | A wrong code says how many tries are left | Pass | That code is not right. You have 4 tries left. |
| F11 | Unknown and real accounts give the same "wrong code" message | Pass | That code is not right. You have 4 tries left. \| That code is not right. You have 4 tries left. |
| F12 | Asking for another code within a minute is refused, with the wait shown | Pass |  |
| F13 | After 5 wrong tries the code stops working | Pass |  |
| F14 | Even the right code is refused once it has been stopped | Pass |  |
| F15 | A new code can be asked for, and only the newest code works | Pass |  |
| F16 | An expired code is refused | Pass |  |
| F17 | The new-password page cannot be opened before the right code | Pass |  |
| F18 | The right code opens "Choose a new password" | Pass |  |
| F19 | The code is used up at once (works only once) | Pass |  |
| F20 | A new password under 8 characters is refused | Pass |  |
| F21 | Two different passwords are refused | Pass |  |
| F22 | Saving the new password returns to Log in with a confirmation | Pass |  |
| F23 | A "your password was changed" email is sent | Pass |  |
| F24 | The sign-in pause for that email is lifted | Pass |  |
| F25 | The reset cannot be used a second time | Pass |  |
| F26 | The old password no longer works | Pass |  |
| F27 | The new password works | Pass |  |
| S1 | Forgot password offers email or SMS, and shows only the box for the chosen way | Pass | email then phone |
| S2 | A number that is not a mobile number is pointed out | Pass |  |
| S3 | A number with no account gets the same kind of answer, and no text is sent | Pass | If an account uses that number, we have texted it a 4-digit code. It works for 10 minutes. |
| S4 | For the number on an account a code is texted (typed as 097..., matched to +260...) | Pass | 4332 |
| S5 | The page shows the same message as for an unknown number (no hint who has an account) | Pass |  |
| S6 | The page shows where the text went without the full number | Pass |  |
| S7 | The text says it is a password reset code, how long it works, and not to share it | Pass |  |
| S8 | The texted code opens "Choose a new password" | Pass |  |
| S9 | The new password set after a texted code works | Pass |  |
| S10 | Profile refuses a mobile number another account already uses | Pass |  |
| S11 | Profile saves a number typed with spaces in the +260 form | Pass |  |
| S12 | Profile refuses something that is not a mobile number | Pass |  |
| S13 | Sign-up refuses a mobile number another account already uses | Pass |  |
| S14 | A number shared by two accounts gets no code (same message shown) | Pass |  |
| F28 | At most 3 codes an hour are emailed for one account (the 4th request sends nothing) | Pass | 3 emails |
| F29 | The 4th request still shows the same message (no hint) | Pass |  |
| F28b | After 15 wrong code tries in a day, no new code is emailed (same message shown) | Pass |  |
| F30 | Requests without the form token are refused | Pass |  |
| F31 | If the email cannot be sent, the page says so and no code stays usable | Pass |  |
| F32 | With no mail settings on a real server, the page says email reset is unavailable and who to ask | Pass |  |
| F33 | Deleting an account deletes its reset codes | Pass |  |
| F34 | No browser errors during the journey | Pass |  |

## 5. Speed on a slow connection (phone size)

This is a trader's **first visit** on a weak connection: nothing is saved on the
phone yet, so every file is downloaded. "Ready to use" is when the page can be
read and tapped; "fully loaded" includes pictures and scripts. Later visits are
faster, because BizFlow keeps its style and script files on the phone.

| Page | Ready to use | Fully loaded | Downloaded |
|---|---|---|---|
| /dashboard | 1.0 s | 1.8 s | 247 KB |
| /transactions | 1.1 s | 1.9 s | 259 KB |
| /transactions/create | 1.1 s | 1.9 s | 263 KB |
| /reports | 1.0 s | 1.7 s | 258 KB |
| /marketing | 1.0 s | 1.6 s | 213 KB |

PDF downloads (Summary, Statement and Profit & loss) each arrived in under a
third of a second (PDF download checks F1 to F3). The Statement PDF is drawn directly rather than laid
out as a web page, so long statements are just as fast.

## 6. Faults found and observations

### First run (16 October)

**Faults found in BizFlow: none.** On the first run 15 checks failed. Each one
was investigated and all were mistakes in the test script, not in BizFlow:

| First-run failure | Cause | What was changed |
|---|---|---|
| Personal **Payment** not saved (T7), and seven checks that depended on it | "Payment" is not offered when typing a transaction; by design it comes only from screenshot and PDF imports (bills, airtime, shop payments, with a K0 fee). The test tried to type one. | The test now records the personal item as **Send money**, and a new check (T2b) confirms the typing list offers Money received, Cash out and Send money. |
| Dashboard balance did not match (D3) | The dashboard **Balance** is this month's business money; the test compared it with all-time figures. | The test now compares with this month. |
| "Browser errors" (A10, D7, U5) | Chrome logs the expected "wrong password" and "form has mistakes" answers as errors. These are not faults. | Expected answers of that kind are no longer counted; real script errors still are. |
| Screenshot amounts (I3), Profit & loss wording (R12), Next tip (M2) | The test read the wrong part of the page. | The test now reads the review boxes, ignores line breaks, and uses the tip slideshow's own Next button. |

### Since 16 October

| Found | Problem | What was done |
|---|---|---|
| Audit, 29 October (P1) | Agent-till imports recorded money in as spending and charged the customer's fee to the agent. | **Fault in BizFlow, fixed.** Checks AG1 to AG5. |
| Audit, 29 October (P2) | Every PDF import was saved as Business, so personal money counted as business. | **Fault in BizFlow, fixed.** The upload now asks Business or Personal. Checks PS1 to PS3. |
| Audit, 29 October (P3) | Password-reset email failed: the mail server refused the saved login, and the tests used the real mail settings. | **Fixed.** A Gmail app password is used, and tests never use the real mail account. 45 of 45 password-reset checks pass, and a real email was delivered on 1 November. |
| Audit, 29 October (P5) | Tests ran on the real database. | **Fixed.** Tests use the separate `bizflow_test` database. |
| 1 November | R5 and R14 failed once October became "last month": they expected only the K2,000 sale, but the made-up statements have October 2026 rows. | **Mistake in the test, not BizFlow.** The checks now compare with the database. |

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
  messages). PDF import was tested with made-up Airtel (current and older
  layout), MTN MoMo and agent-till statements, and checked once by hand on one
  real Airtel and one real MTN statement (see the audit report). Real
  screenshots, multi-page and scanned statements, and real agent-till
  statements were not tested.
- In the automated tests, sign-up and password-reset codes by SMS go to a log
  file. A real text was sent separately on 1 November with
  `bin/send-test-sms.php`: Bluepeak
  accepted it and marked it "sent" (accepted by the mobile network; Bluepeak
  gives no handset delivery receipt). A first attempt that day got
  "temporarily unable to send" (503) from Bluepeak, and nothing was charged.
- Testing was on the local XAMPP server. The school server is covered in
  Phase 9c (deployment).
- Security beyond normal use is covered in Phase 9b.

## 8. How to run the tests again

On the development computer, with XAMPP (Apache and MySQL) running, Google Chrome
and Node.js 22 or newer installed:

```
node tests/e2e/main.mjs
node tests/e2e/offline.mjs
node tests/e2e/password-reset.mjs
```

Run the first two in that order (the offline test uses the account the main test
creates, then deletes it). Results are saved in `tests/e2e/output/` (results files and
phone-size screenshots of every page). The `tests/` folder is for development
only: it is blocked from web access and does not need to be uploaded to the
school server.
