// Read an Airtel/MTN statement PDF in the browser (pdf.js), interpret every
// transaction, and import it straight away, no manual review step. The income
// vs expense direction and the hidden provider charge are worked out on the
// server from the operation, the agent-line choice, and the tariff tables.
(function () {
  'use strict';

  var data = document.getElementById('import-data');
  if (!data || typeof pdfjsLib === 'undefined') return;

  pdfjsLib.GlobalWorkerOptions.workerSrc = data.getAttribute('data-worker');

  var fileInput = document.getElementById('pdf-file');
  var readBtn = document.getElementById('read-pdf');
  var statusEl = document.getElementById('pdf-status');
  var form = document.getElementById('import-form');
  var rowsWrap = document.getElementById('import-rows');

  function setStatus(msg, kind) {
    statusEl.textContent = msg;
    statusEl.className = 'import-status' + (kind ? ' import-status--' + kind : '');
  }

  function agentValue() {
    var el = document.getElementById('agent_line');
    return el ? el.value : '0';
  }

  function scopeValue() {
    var el = document.getElementById('import_scope');
    return el && el.value === 'personal' ? 'personal' : 'business';
  }

  // On an agent till the wallet works the other way round from a customer's:
  //   money IN  = a customer cashed out with the agent (or commission): the
  //               agent's sale -> Withdraw, which is income on an agent line;
  //               the customer paid any fee, so the agent's fee is K0
  //   a customer DEPOSIT (money OUT) = float given to the customer -> Deposit,
  //               which is spending on an agent line, again no fee to the agent
  //   the agent cashing out ITSELF (money out) is unusual on a till: kept as a
  //               fee-free payment and marked to check
  // Anything else (the agent's own sends and payments) is read as usual.
  // Returns null when the line is not an agent till or the row is not one of these.
  function agentFlow(isCredit, looksLikeDeposit, looksLikeCashOut) {
    if (agentValue() !== '1') return null;
    if (isCredit) return { op: 'Withdraw', kind: 'none', flag: null };
    if (looksLikeDeposit) return { op: 'Deposit', kind: 'none', flag: null };
    if (looksLikeCashOut) return { op: 'Payment', kind: 'none', flag: 'unclassified' };
    return null;
  }

  /* ---------- Reconstruct text lines from the PDF ---------- */
  async function extractLines(buffer) {
    // isEvalSupported: false stops a crafted PDF from running code (CVE-2024-4367).
    var pdf = await pdfjsLib.getDocument({ data: buffer, isEvalSupported: false }).promise;
    var lines = [];
    // Alongside each text line, its pieces with their positions (page, y, x):
    // the MoMo reader uses them to put wrapped names and numbers back together.
    lines.items = [];
    for (var p = 1; p <= pdf.numPages; p++) {
      var content = await (await pdf.getPage(p)).getTextContent();
      var byY = {};
      content.items.forEach(function (it) {
        if (!it.str || !it.str.trim()) return;
        var y = Math.round(it.transform[5]);
        (byY[y] = byY[y] || []).push({ x: it.transform[4], w: it.width || 0, s: it.str });
      });
      Object.keys(byY).sort(function (a, b) { return b - a; }).forEach(function (y) {
        var row = byY[y].sort(function (a, b) { return a.x - b.x; });
        lines.push(row.map(function (i) { return i.s; }).join(' '));
        lines.items.push({ page: p, y: +y, parts: row });
      });
    }
    return lines;
  }

  /* ---------- Interpret the lines into transactions ---------- */
  function pad(n) { return (n < 10 ? '0' : '') + n; }

  function parseDate(line) {
    var m = line.match(/\b(\d{1,2})-(\d{1,2})-(\d{2,4})\b/);      // 02-12-25
    if (m) { var y = +m[3]; if (y < 100) y += 2000; return y + '-' + pad(+m[2]) + '-' + pad(+m[1]); }
    m = line.match(/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/);            // 2025-12-02
    if (m) return m[1] + '-' + pad(+m[2]) + '-' + pad(+m[3]);
    return '';
  }

  function detectProvider(allText) {
    var t = allText.toLowerCase();
    if (t.indexOf('airtel') !== -1) return 'Airtel Money';
    if (t.indexOf('mtn') !== -1 || t.indexOf('momo') !== -1) return 'MTN Money';
    return 'Airtel Money';
  }

  var MONTHS = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };

  function parseMomoDate(s) {
    var m = s.match(/(\d{1,2})\s+([A-Za-z]{3})\s+(\d{4})/);   // 2 Dec 2025
    if (!m) return '';
    var mo = MONTHS[m[2].toLowerCase().slice(0, 3)];
    return mo ? m[3] + '-' + pad(mo) + '-' + pad(+m[1]) : '';
  }

  // Pick the provider-appropriate parser. Both produce the SAME row shape:
  // { date, amount, operation, kind, provider, note, source_fee, data_flag }.
  function parseTransactions(lines, provider) {
    if (provider === 'MTN Money') return parseMomo(lines);
    return isAirtelBalanceStatement(lines) ? parseAirtelBalance(lines, provider) : parseAirtel(lines, provider);
  }

  /* ---------- Airtel "Balance statement" layout (2026) ---------- */
  // Columns: Date & Time | Details | Credited | Debited | Balance, with "--" in
  // the empty amount column, dd/mm/yy dates, and amounts with or without
  // decimals ("1,000", "40.74", balance "367.333"). pdf.js splits one row over
  // several lines (date + amounts, details, time, reference) in varying order,
  // so each row is read as a block from its date line to the next date line.
  function isAirtelBalanceStatement(lines) {
    return lines.some(function (l) { return /\bCredited\s+Debited\s+Balance\b/i.test(l); });
  }

  var AIRTEL_NUM = /^\d[\d,]*(?:\.\d+)?$/;
  var AIRTEL_SKIP = /^(Date & Time|Need Help\?|Detailed Statement|Summary\b|Page \d+ of \d+)/i;

  // The last three words of a line as [credited, debited, balance], if they
  // are amounts with exactly one "--" (money moves one way per row), else null.
  function airtelColumns(line) {
    var w = line.split(' ');
    if (w.length < 3) return null;
    var cr = w[w.length - 3], dr = w[w.length - 2], bal = w[w.length - 1];
    var isAmt = function (s) { return s === '--' || AIRTEL_NUM.test(s); };
    if (!isAmt(cr) || !isAmt(dr) || !AIRTEL_NUM.test(bal)) return null;
    if ((cr === '--') === (dr === '--')) return null;
    return { credited: cr, debited: dr, balance: num(bal), rest: w.slice(0, w.length - 3).join(' ') };
  }

  function num(s) { return parseFloat(String(s).replace(/,/g, '')); }

  // Each row must take the running balance from the previous row's balance to
  // its own (opening balance first). Rows are checked in statement order, or in
  // reverse if that is what fits (newest-first statements). Marks b.mismatch.
  function checkAirtelBalances(blocks, opening) {
    var countMismatches = function (list, mark) {
      var prev = opening, bad = 0;
      list.forEach(function (b) {
        var move = b.cols.credited !== '--' ? num(b.cols.credited) : -num(b.cols.debited);
        var off = prev !== null && Math.abs(prev + move - b.cols.balance) > 0.005;
        if (off) bad++;
        if (mark) b.mismatch = off;
        prev = b.cols.balance;
      });
      return bad;
    };
    var reversed = blocks.slice().reverse();
    if (countMismatches(blocks, false) > countMismatches(reversed, false)) countMismatches(reversed, true);
    else countMismatches(blocks, true);
  }

  // Plain words for an Airtel row. Airtel writes "Money Sent to X" even for
  // money RECEIVED from X, names agents as if they were customers, and repeats
  // some names ("ZESCO ZESCO"); the type is already known from the columns and
  // the reference prefix, so the description says what really happened.
  function airtelNote(text, isCredit, operation, kind) {
    var words = text.split(' ').filter(function (w, i, all) { return i === 0 || w.toLowerCase() !== all[i - 1].toLowerCase(); });
    var t = words.join(' ').trim();
    var who = function (re) { var m = t.match(re); return m ? m[1].trim() : ''; };
    var name;
    if ((name = who(/^Money Deposit to (.+)$/i)))        t = 'Cash deposited at agent ' + name;
    else if ((name = who(/^Money Withdrawn from (.+)$/i))) t = 'Cash withdrawn at agent ' + name;
    else if ((name = who(/^Money Sent to (.+)$/i))) {
      if (isCredit) t = 'Money received from ' + name;
      else if (kind === 'other_network') t = 'Sent to another network or wallet (' + name + ')';
      else if (operation === 'Payment') t = 'Paid to ' + name;
      else t = 'Sent to ' + name;
    } else if (/^AIRTEL REWARDS$/i.test(t)) t = 'Airtel rewards';
    return t.slice(0, 120);
  }

  function parseAirtelBalance(lines, provider) {
    var blocks = [], cur = null, opening = null;
    lines.forEach(function (raw) {
      var line = raw.replace(/\s+/g, ' ').trim();
      var om = line.match(/^Opening Balance\s+(\d[\d,]*(?:\.\d+)?)$/i);
      if (om) { opening = num(om[1]); return; }
      var dm = line.match(/^(\d{1,2})\/(\d{1,2})\/(\d{2}|\d{4})\b\s*(.*)$/);
      var cols = dm ? airtelColumns(line) : null;
      if (dm && cols) {
        var y = +dm[3]; if (y < 100) y += 2000;
        cur = { date: y + '-' + pad(+dm[2]) + '-' + pad(+dm[1]), cols: cols, details: [cols.rest.replace(/^\S+\s*/, '')], ref: '' };
        blocks.push(cur);
        return;
      }
      // Lines after the reference belong to page headers/footers, not the row.
      if (!cur || cur.ref || AIRTEL_SKIP.test(line)) return;
      var rest = line.replace(/^\d{1,2}:\d{2}\s*(?:AM|PM)?\s*/i, '');
      var rm = rest.match(/\(([A-Z]{2}[A-Z0-9.]+)\)/);
      if (rm) { cur.ref = rm[1]; rest = rest.replace(rm[0], ''); }
      if (rest.trim()) cur.details.push(rest.trim());
    });

    checkAirtelBalances(blocks, opening);

    var out = [];
    blocks.forEach(function (b) {
      var isCredit = b.cols.credited !== '--';
      var amount = parseFloat((isCredit ? b.cols.credited : b.cols.debited).replace(/,/g, ''));
      if (isNaN(amount) || amount <= 0) return;
      // Airtel prints "null" where a rewards row has no sender name.
      var note = b.details.join(' ').replace(/\s+/g, ' ').replace(/^null\s+/i, '').trim();
      if (/failed|reversed to|declined|pending/i.test(note)) return;

      // The reference prefix tells the type: CI cash in, CO cash out, PP sent to
      // a person, MP paid to a company (airtime, bills, bank / other networks).
      // The wording alone is unreliable: money received also reads "Money Sent to".
      var prefix = b.ref.slice(0, 2), operation, kind, flag = null;
      var agentRow = agentFlow(isCredit, prefix === 'CI' || /deposit/i.test(note), prefix === 'CO' || /withdrawn|withdraw|cash\s?out/i.test(note));
      if (agentRow) {
        operation = agentRow.op; kind = agentRow.kind; flag = agentRow.flag;
      } else if (isCredit) {
        operation = 'Deposit'; kind = 'none';
      } else if (prefix === 'CO' || /withdrawn|withdraw|cash\s?out/i.test(note)) {
        operation = 'Withdraw'; kind = 'withdraw';
      } else if (prefix === 'PP') {
        operation = 'Send'; kind = 'send';
      } else if (prefix === 'MP' && /\bNFS\b/i.test(note)) {
        // NFS (the national switch) = a transfer to another network or wallet.
        operation = 'Send'; kind = 'other_network';
      } else if (prefix === 'MP') {
        operation = 'Payment'; kind = 'none';
      } else {
        // Money out we cannot identify: keep it, flag it for review.
        operation = 'Payment'; kind = 'none'; flag = 'unclassified';
      }

      if (b.mismatch) flag = 'balance_mismatch';

      // The debit already contains Airtel's charge: the server splits it out
      // (fee_basis 'included') so the fee is never added on top. match_note is
      // the wording BizFlow used before descriptions were cleaned, so earlier
      // imports of the same statement are still recognised as repeats.
      out.push({ date: b.date, amount: amount.toFixed(2), operation: operation, kind: kind, provider: provider,
        note: airtelNote(note, isCredit, operation, kind), match_note: note.slice(0, 120),
        source_fee: '0.00', data_flag: flag, fee_basis: 'included', reference: b.ref });
    });
    return out;
  }

  /* ---------- The statement's own opening and closing balance ---------- */
  // Sent with the rows so the server can check BizFlow's figures against the
  // statement (opening + what BizFlow recorded = the statement's closing?).
  //   Airtel (current layout): printed "Opening Balance" / "Closing Balance".
  //   MoMo: printed "Available balance" is the closing; there is no opening
  //   line, so it is the oldest row's balance before that row.
  // Older Airtel statements print neither, so no check is made for them.
  function statementInfo(lines, provider, txns) {
    var text = lines.join('\n');
    var pick = function (re) { var m = text.match(re); return m ? m[1] : ''; };
    if (provider === 'MTN Money') {
      var closing = pick(/Available balance\s+ZMW\s*(\d[\d,]*\.\d{2})/i);
      if (!closing || !txns.length) return null;
      // MoMo lists newest first; the oldest row is the one with the earliest date.
      var oldest = txns[0].date <= txns[txns.length - 1].date ? txns[0] : txns[txns.length - 1];
      var from = pick(/From date:\s*(\d{1,2} [A-Za-z]{3} \d{4})/i), to = pick(/To date:\s*(\d{1,2} [A-Za-z]{3} \d{4})/i);
      return { provider: provider, opening: (oldest.balance - oldest.move).toFixed(3), closing: num(closing).toFixed(3),
        period: from && to ? from + ' to ' + to : '' };
    }
    if (!isAirtelBalanceStatement(lines)) return null;
    var open = pick(/^Opening Balance\s+(\d[\d,]*(?:\.\d+)?)$/im), close = pick(/^Closing Balance\s+(\d[\d,]*(?:\.\d+)?)$/im);
    if (!open || !close) return null;
    return { provider: provider, opening: num(open).toFixed(3), closing: num(close).toFixed(3),
      period: pick(/^(\d{1,2} [A-Za-z]{3} \d{4} to \d{1,2} [A-Za-z]{3} \d{4})\b/m) };
  }

  // Older Airtel statements ("Credit"/"Debit" after each amount, dd-mm-yy
  // dates) do NOT print a per-transaction fee, so source_fee = 0 and the whole
  // tariff charge is the "hidden" cost BizFlow reveals.
  function parseAirtel(lines, provider) {
    var out = [];
    lines.forEach(function (raw) {
      var line = raw.replace(/\s+/g, ' ').trim();
      var cd = line.match(/([\d,]+\.\d{2})\s+(Credit|Debit)\b/);
      var date = parseDate(line);
      if (!cd || !date) return;
      if (/failed|reversed to|declined|pending/i.test(line)) return;

      var amount = parseFloat(cd[1].replace(/,/g, ''));
      if (isNaN(amount) || amount <= 0) return;

      var dm = line.match(/(?:AM|PM)\s+(.*?)\s+Transaction/i);
      var note = (dm ? dm[1] : line).replace(/\s+/g, ' ').trim().slice(0, 120);

      //   Deposit  (money in)                      -> free       (kind 'none')
      //   Withdraw (cash-out at an agent)          -> withdraw fee (kind 'withdraw')
      //   Send     (money transferred to a number) -> send fee     (kind 'send')
      //   Payment  (airtime / bundle / merchant / bill) -> free    (kind 'none')
      var operation, kind, flag = null;
      var agentRow = agentFlow(cd[2] === 'Credit', /deposit|cash\s?in/i.test(line), /withdraw|cash\s?out|cash-out/i.test(line));
      if (agentRow) {
        operation = agentRow.op; kind = agentRow.kind; flag = agentRow.flag;
      } else if (cd[2] === 'Credit') {
        operation = 'Deposit'; kind = 'none';
      } else if (/withdraw|cash\s?out|cash-out/i.test(line)) {
        operation = 'Withdraw'; kind = 'withdraw';
      } else if (/sent money|money sent|transfer|sent to/i.test(line)) {
        operation = 'Send'; kind = 'send';
      } else if (/paid to|payment|purchase|airtime|bundle|\bdata\b|\bbill|merchant|voucher|electricity|\bzesco\b|\bdstv\b/i.test(line)) {
        operation = 'Payment'; kind = 'none';
      } else {
        // Money out we cannot identify, record it (as a free Payment) but flag
        // it for review rather than guessing a fee silently.
        operation = 'Payment'; kind = 'none'; flag = 'unclassified';
      }

      var idm = line.match(/Transaction ID\s+([A-Za-z0-9.\-]+)/i);
      out.push({ date: date, amount: amount.toFixed(2), operation: operation, kind: kind, provider: provider, note: note, source_fee: '0.00', data_flag: flag,
        reference: idm ? idm[1] : '' });
    });
    return out;
  }

  // MoMo statements are column-separated and DO print a fee + tax per row next
  // to an amount that excludes it, so source_fee = fee + tax is used as the
  // charge itself (fee_basis 'printed').
  function momoClassify(type, isCredit) {
    var t = (type || '').toUpperCase().replace(/\s+/g, ' ').trim();
    if (/CASH IN/.test(t))            return { op: 'Deposit',  kind: 'none',     flag: null };
    if (/CASH OUT|WITHDRAW/.test(t))  return { op: 'Withdraw', kind: 'withdraw', flag: null };
    if (/AIRTIME|BUNDLE/.test(t))     return { op: 'Payment',  kind: 'none',     flag: null };
    if (/OTHER NETWORKS/.test(t))     return { op: 'Send',     kind: 'send',     flag: null };
    if (/MOMO USER/.test(t))          return isCredit ? { op: 'Deposit', kind: 'none', flag: null }
                                                      : { op: 'Send',    kind: 'send', flag: null };
    if (/DEBIT/.test(t))              return { op: 'Payment',  kind: 'none',     flag: null };
    // Unknown payment type, keep it, decide by direction, flag for review.
    return isCredit ? { op: 'Deposit', kind: 'none', flag: 'unclassified' }
                    : { op: 'Payment', kind: 'none', flag: 'unclassified' };
  }

  /* ---------- MoMo: put wrapped columns back together ---------- */
  // MoMo wraps long phone numbers, names and references onto one or two short
  // lines just under the row ("+260 96 37" / "42 99 0", "GRIT DIGITAL" /
  // "SYSTEMS" / "LIMITED"). The header row gives each column's left edge, so
  // every piece can be put back in its own column. Long words are also cut
  // mid-word ("KAMP" / "AMBA"); see joinWrapped for how the two are told apart.
  function momoColumns(items) {
    var heads = { from: /^To\//, name: /^Account\b/, amount: /^Amount\b/, ref: /^Reference\b/ };
    for (var i = 0; i < items.length; i++) {
      var at = {};
      items[i].parts.forEach(function (pt) {
        Object.keys(heads).forEach(function (k) { if (!(k in at) && heads[k].test(pt.s.trim())) at[k] = pt.x; });
      });
      if (at.from !== undefined && at.name !== undefined && at.amount !== undefined && at.ref !== undefined && at.from < at.name) {
        return at;
      }
    }
    return null;
  }

  // Which column a piece of text sits in: 'phone', 'name', 'ref' or null.
  function momoColumnOf(cols, pt) {
    var x = pt.x + 0.5;
    if (x >= cols.ref) return 'ref';
    if (x >= cols.name && x < cols.amount) return 'name';
    if (x >= cols.from && x < cols.name) return 'phone';
    return null;
  }

  // Join one column's lines. A line that reaches the column's right edge was
  // cut mid-word when the next line clearly carries on the same word: it
  // starts in lower case ("Ag" / "ent"), or capitals carry on capitals
  // ("KAMP" / "AMBA", "JULIE" / "T ZULU"). A new capitalised word ("Nancy" /
  // "Namugala") or a line that stops short starts a new word.
  function joinWrapped(lines, right) {
    return lines.reduce(function (acc, ln) {
      if (!acc.text) return { text: ln.text, end: ln.end };
      var a = acc.text.slice(-1), b = ln.text.charAt(0), b2 = ln.text.charAt(1);
      var full = right - acc.end < 4;   // within about one letter of the edge
      var carriesOn = /[a-z]/.test(b) || (/[A-Z]/.test(a) && /[A-Z]/.test(b) && !/[a-z]/.test(b2));
      return { text: acc.text + (full && carriesOn ? '' : ' ') + ln.text, end: ln.end };
    }, { text: '', end: 0 }).text.replace(/\s+/g, ' ').trim();
  }

  // The phone, name and reference text of the row at items[i] and the short
  // lines that continue it (same page, a few points lower, before the next row).
  // right = how far each column's text reaches anywhere on the statement.
  function momoCells(items, i, cols, isRow, right) {
    var cells = { phone: [], name: [], ref: [] };
    var take = function (row) {
      var line = {};
      row.parts.forEach(function (pt) {
        var c = momoColumnOf(cols, pt);
        if (!c) return;
        line[c] = line[c] || { text: '', end: 0 };
        line[c].text += (line[c].text ? ' ' : '') + pt.s;
        line[c].end = Math.max(line[c].end, pt.x + pt.w);
      });
      Object.keys(line).forEach(function (c) { cells[c].push(line[c]); });
    };
    take(items[i]);
    for (var j = i + 1, last = items[i]; j < items.length; j++) {
      var row = items[j];
      if (row.page !== last.page || last.y - row.y > 12 || isRow(j)) break;
      take(row);
      last = row;
    }
    var digits = cells.phone.map(function (l) { return l.text; }).join('').replace(/[^\d+]/g, '');
    return {
      phone: /^\+260\d{9}$/.test(digits) ? '+260 ' + digits.slice(4) : joinWrapped(cells.phone, Infinity),
      name: joinWrapped(cells.name, right.name),
      // References are free text that wraps at spaces: never glued together.
      ref: joinWrapped(cells.ref, Infinity)
    };
  }

  // How far text reaches in the name column on the transaction rows (its right
  // edge; the disclaimer under the table is not part of the column).
  function momoRightEdges(items, cols, isRow) {
    var right = { name: 0 };
    items.forEach(function (row, j) {
      if (!isRow(j)) return;
      row.parts.forEach(function (pt) {
        if (momoColumnOf(cols, pt) === 'name') right.name = Math.max(right.name, pt.x + pt.w);
      });
    });
    return right;
  }

  // Plain words for a MoMo row: what happened, who, their number and any
  // useful reference text. Agent tills carry a code before the name
  // ("Lsk_Lus_R_..."), which is dropped.
  function momoNote(type, isCredit, cell) {
    var t = type.toUpperCase().replace(/\s+/g, ' ').trim();
    var name = cell.name.replace(/^[A-Za-z]{2,5}_[A-Za-z]{2,5}_[A-Za-z]_/, '').trim();
    var say;
    if (/CASH OUT/.test(t))       say = 'Cash out at agent ' + name;
    else if (/CASH IN/.test(t))   say = 'Cash deposited at agent ' + name;
    else if (/MOMO USER/.test(t)) say = (isCredit ? 'Received from ' : 'Sent to ') + name;
    else if (/DEBIT/.test(t))     say = 'Paid for ' + name;
    else                          say = (type.trim() + ' ' + name).trim();
    if (cell.phone) say += ' (' + cell.phone + ')';
    var ref = cell.ref;
    if (/[A-Za-z]{4,}/.test(ref) && !/^payment$/i.test(ref) && ref.toLowerCase() !== name.toLowerCase()) say += ' - ' + ref;
    return say.replace(/\s+/g, ' ').trim().slice(0, 120);
  }

  function parseMomo(lines) {
    var out = [];
    var items = lines.items || [];
    var cols = items.length === lines.length ? momoColumns(items) : null;
    // date/time | TYPE | to/from | ±amount | txnId | ZMW fee | ZMW tax | ZMW balance
    // Payment type = a run of ALL-CAPS words (stops at the phone number / name).
    var re = /(\d{1,2}\s+[A-Za-z]{3}\s+\d{4}\s+\d{2}:\d{2})\s+([A-Z]+(?:\s+[A-Z]+)*)\s+(.*?)\s*([+\-])\s?([\d,]+\.\d{2})\s+(\d+)\s+ZMW\s*([\d,]+(?:\.\d{2})?)\s+ZMW\s*([\d,]+(?:\.\d{2})?)\s+ZMW\s*([\d,]+\.\d{2})/;
    var isRow = function (j) { return re.test(lines[j].replace(/\s+/g, ' ').trim()); };
    var right = cols ? momoRightEdges(items, cols, isRow) : null;
    lines.forEach(function (raw, idx) {
      var line = raw.replace(/\s+/g, ' ').trim();
      var m = line.match(re);
      if (!m) return;
      var date = parseMomoDate(m[1]);
      if (!date) return;
      var amount = parseFloat(m[5].replace(/,/g, ''));
      if (isNaN(amount) || amount <= 0) return;

      var isCredit = m[4] === '+';
      var fee = parseFloat((m[7] || '0').replace(/,/g, '')) || 0;
      var tax = parseFloat((m[8] || '0').replace(/,/g, '')) || 0;
      var c = agentFlow(isCredit, /CASH IN/i.test(m[2]), /CASH OUT|WITHDRAW/i.test(m[2])) || momoClassify(m[2], isCredit);
      var counter = (m[3] || '').replace(/\s+/g, ' ').trim();
      // The wording BizFlow used before it cleaned descriptions: still matched
      // as a repeat, so statements imported earlier are not saved twice.
      var oldNote = (m[2].trim() + (counter ? ' ' + counter : '')).slice(0, 120);
      var note = cols ? momoNote(m[2], isCredit, momoCells(items, idx, cols, isRow, right)) : oldNote;

      out.push({
        match_note: oldNote,
        balance: num(m[9]), move: (isCredit ? amount : -amount) - fee - tax,
        reference: m[6],   // MoMo's Transaction ID
        date: date, amount: amount.toFixed(2), operation: c.op, kind: c.kind,
        provider: 'MTN Money', note: note, source_fee: (fee + tax).toFixed(2), source_levy: tax.toFixed(2), data_flag: c.flag,
        fee_basis: 'printed'   // the printed fee + tax is the charge; the amount excludes it
      });
    });
    return out;
  }

  function hidden(name, value) {
    var i = document.createElement('input');
    i.type = 'hidden'; i.name = name; i.value = value;
    return i;
  }

  /* ---------- Wire up ---------- */
  readBtn.addEventListener('click', function () {
    var file = fileInput.files && fileInput.files[0];
    if (!file) { setStatus('Please choose your PDF statement first.', 'error'); return; }
    // This screen is for PDF statements only (photos have their own screen).
    if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) {
      setStatus('That file is not a PDF. For photos or screenshots, use "Upload photos / screenshots" in the Add transaction menu.', 'error');
      return;
    }
    setStatus('Reading the statement…');
    readBtn.disabled = true;

    var reader = new FileReader();
    reader.onload = function () {
      extractLines(new Uint8Array(reader.result)).then(function (lines) {
        var provider = detectProvider(lines.join(' '));
        var txns = parseTransactions(lines, provider);
        if (txns.length === 0) {
          setStatus('No transactions could be read from this PDF. If it is a scan/photo, please enter them manually.', 'error');
          readBtn.disabled = false;
          return;
        }
        var agent = agentValue();
        var info = statementInfo(lines, provider, txns);
        if (info) {
          ['provider', 'opening', 'closing', 'period'].forEach(function (k) { rowsWrap.appendChild(hidden('statement[' + k + ']', info[k])); });
        }
        txns.forEach(function (t, i) {
          rowsWrap.appendChild(hidden('rows[' + i + '][include]', '1'));
          rowsWrap.appendChild(hidden('rows[' + i + '][occurred_on]', t.date));
          rowsWrap.appendChild(hidden('rows[' + i + '][amount]', t.amount));
          rowsWrap.appendChild(hidden('rows[' + i + '][category]', t.operation));
          rowsWrap.appendChild(hidden('rows[' + i + '][kind]', t.kind));
          rowsWrap.appendChild(hidden('rows[' + i + '][provider]', t.provider));
          rowsWrap.appendChild(hidden('rows[' + i + '][is_agent]', agent));
          // Business or personal: the trader's choice for the whole statement.
          rowsWrap.appendChild(hidden('rows[' + i + '][scope]', scopeValue()));
          rowsWrap.appendChild(hidden('rows[' + i + '][note]', t.note));
          if (t.match_note && t.match_note !== t.note) { rowsWrap.appendChild(hidden('rows[' + i + '][match_note]', t.match_note)); }
          // The network's own transaction ID: exact repeat checks, and the row can be found on the statement.
          if (t.reference) { rowsWrap.appendChild(hidden('rows[' + i + '][reference]', String(t.reference).slice(0, 80))); }
          rowsWrap.appendChild(hidden('rows[' + i + '][source_fee]', t.source_fee));
          if (t.data_flag) { rowsWrap.appendChild(hidden('rows[' + i + '][data_flag]', t.data_flag)); }
          if (t.fee_basis) { rowsWrap.appendChild(hidden('rows[' + i + '][fee_basis]', t.fee_basis)); }
          if (t.source_levy) { rowsWrap.appendChild(hidden('rows[' + i + '][source_levy]', t.source_levy)); }
        });
        setStatus('Read ' + txns.length + ' transactions from ' + provider + '. Importing…', 'ok');
        form.submit();
      }).catch(function (err) {
        setStatus('Could not read that PDF (' + (err && err.message ? err.message : 'error') +
          '). If it is a scan/photo it has no text to read, enter transactions manually.', 'error');
        readBtn.disabled = false;
      });
    };
    reader.onerror = function () { setStatus('Could not open the file.', 'error'); readBtn.disabled = false; };
    reader.readAsArrayBuffer(file);
  });
})();
