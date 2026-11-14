# BizFlow: personal data breach procedure

This is what BizFlow's administrators do when traders' personal information
may have been exposed, lost or changed without permission. The steps are also
shown on the admin **Incidents** page, where each incident is recorded.

The Data Protection Act No. 3 of 2021 requires the Data Protection
Commissioner to be told about a breach. Legal summaries say this must happen
within 24 hours (section 49). Check the Act's own wording before relying on
this figure.

## Who does what

| Step | Who | Where it is recorded |
|---|---|---|
| Notice a possible breach and record it | Any administrator (owner or co-admin) | Admin, Incidents, Record an incident |
| Stop it and note what was done | Any administrator | Incident page, Progress |
| List the affected traders | Any administrator | Incident page, Add affected traders |
| Tell the Data Protection Commissioner | Owner | Incident page, Data Protection Commissioner |
| Tell the affected traders | Owner (password and authenticator code) | Incident page, Tell the traders |
| Close the incident | Owner | Incident page, Status: Closed |

Every one of these actions is also written to the audit log, which cannot be
edited or deleted.

## Steps

1. **Stop it.** Suspend affected trader accounts, change the database or
   email/SMS passwords and keys, or take the server offline.
2. **Record it at once,** even when the details are not yet known. Record the
   time it was *found*: the 24-hour period for the Commissioner starts then.
3. **Work out the harm.** Which kinds of data were involved (account details,
   passwords, transactions, customers' names and numbers in imported rows,
   statement balances), which traders, and whether it could lead to fraud,
   scams, money loss or loss of privacy.
4. **Tell the Data Protection Commissioner** within 24 hours of finding it, and
   record the date and any reference on the incident page.
5. **Tell the affected traders.** Write a plain message: what happened, what
   information was involved, what BizFlow has done, and what the trader should
   do. The owner sends it. Each trader sees it in BizFlow at their next sign-in
   and gets it by email (verified email) or SMS (verified phone). The incident
   page shows who has been told and who has read it.
6. **Close it** when it is fixed, after noting what was changed so it does not
   happen again. A closed incident cannot be changed or deleted.

## Service providers

BizFlow sends codes through Google (Gmail SMTP) and Bluepeak SMS. If either one
reports a breach that involves BizFlow messages, record it as an incident and
follow the same steps.

## Limits of the prototype

- Notices only reach traders by email or SMS when that contact is verified.
  Traders with no verified contact see the notice only when they sign in.
- BizFlow does not detect breaches by itself. An administrator has to notice
  one (for example from the audit log, failed sign-in counts, or a report)
  and record it.
- The procedure has been tested on the local test database only. It has not
  been used for a real incident.
