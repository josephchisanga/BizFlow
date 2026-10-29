// Read screenshots / photos of Airtel or MTN mobile money messages or history
// on the phone (Tesseract.js, bundled in assets/vendor/tesseract/, no internet
// service), find the transactions in the text, and show them in a review list.
// Nothing is saved until the trader ticks and saves the rows. The server then
// checks every row and works out the network fee, exactly as for typed entries.
(function () {
  'use strict';

  var data = document.getElementById('import-data');
  if (!data) return;

  var statusEl = document.getElementById('pdf-status');
  var readBtn = document.getElementById('read-pdf');
  var review = document.getElementById('review');
  var rowsEl = document.getElementById('review-rows');
  var summaryEl = document.getElementById('review-summary');
  var reviewForm = document.getElementById('review-form');
  var reviewStatus = document.getElementById('review-status');
  var networkSel = document.getElementById('image-network');

  var PROVIDERS = JSON.parse(data.getAttribute('data-providers') || '[]');
  var OPERATIONS = JSON.parse(data.getAttribute('data-operations') || '[]');
  var LABELS = JSON.parse(data.getAttribute('data-labels') || '{}');   // e.g. Deposit -> "Money received (Deposit)"

  function setStatus(msg, kind) {
    statusEl.textContent = msg;
    statusEl.className = 'import-status' + (kind ? ' import-status--' + kind : '');
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function today() { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }

  // The "about 7 MB the first time" note is only shown until the picture
  // reader has been saved on this phone (by the offline helper, sw.js).
  var downloadNote = document.getElementById('ocr-download-note');
  if (downloadNote && window.caches) {
    caches.open('bizflow-offline-v1').then(function (c) { return c.keys(); }).then(function (keys) {
      if (keys.some(function (k) { return k.url.indexOf('tesseract-core') !== -1; })) downloadNote.hidden = true;
    }).catch(function () {});
  }

  /* ------------------------- Reading the text ------------------------- */

  var MONTHS = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };

  // Dates as Zambian messages write them (day first). Returns YYYY-MM-DD or ''.
  function findDate(s) {
    var m, y, mo, d;
    if ((m = s.match(/\b(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})\b/))) { y = +m[1]; mo = +m[2]; d = +m[3]; }
    else if ((m = s.match(/\b(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})\b/))) { d = +m[1]; mo = +m[2]; y = +m[3]; }
    else if ((m = s.match(/\b(\d{1,2})(?:st|nd|rd|th)?[\s\-]+([A-Za-z]{3})[a-z]*[\s\-,]+(\d{2,4})\b/))) { d = +m[1]; mo = MONTHS[m[2].toLowerCase()]; y = +m[3]; }
    else if ((m = s.match(/\b([A-Za-z]{3})[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})\b/))) { mo = MONTHS[m[1].toLowerCase()]; d = +m[2]; y = +m[3]; }
    else if ((m = s.match(/\b(\d{1,2})(?:st|nd|rd|th)?\s+([A-Za-z]{3})[a-z]*\b/)) && MONTHS[m[2].toLowerCase()]) {
      d = +m[1]; mo = MONTHS[m[2].toLowerCase()]; y = new Date().getFullYear();   // "12 Nov" (history lists)
    }
    if (!mo || !d) return '';
    if (y < 100) y += 2000;
    if (mo > 12 || d > 31 || y < 2000 || y > 2100) return '';
    var iso = y + '-' + pad(mo) + '-' + pad(d);
    return iso > today() ? '' : iso;
  }

  // Every money figure in a piece of text, with what came just before it.
  var AMOUNT_RE = /([+\-−]?)\s*(?:ZMW|ZMK|ZK|K)\s?\.?\s?(\d{1,3}(?:[,\s]\d{3})*(?:\.\d{1,2})?|\d+(?:\.\d{1,2})?)/gi;
  function findAmounts(s) {
    var out = [], m;
    AMOUNT_RE.lastIndex = 0;
    while ((m = AMOUNT_RE.exec(s))) {
      var value = parseFloat(m[2].replace(/[,\s]/g, ''));
      if (!(value > 0)) continue;
      out.push({ value: value, sign: m[1].replace('−', '-'), before: s.slice(Math.max(0, m.index - 28), m.index).toLowerCase() });
    }
    return out;
  }

  function classify(text, sign) {
    var t = text.toLowerCase();
    if (/withdr[ae]w|cash\s?-?\s?out/.test(t)) return 'Withdraw';
    if (/receiv|credited|cash\s?-?\s?in\b|deposit|you have got/.test(t)) return 'Deposit';
    if (/airtime|bundle|\bdata\b|paid to|payment (?:of|to|for)|purchase|bought|\bbill|merchant|zesco|dstv|gotv|voucher|electricity/.test(t)) return 'Payment';
    if (/\bsent\b|\bsend\b|transfer|you have paid|to \+?26/.test(t)) return 'Send';
    if (sign === '+') return 'Deposit';
    if (sign === '-') return 'Send';
    return '';
  }

  function detectProvider(s) {
    var t = s.toLowerCase();
    if (/airtel/.test(t)) return 'Airtel Money';
    if (/\bmtn\b|momo/.test(t)) return 'MTN Money';
    return '';
  }

  // Split the text into one piece per message or per history row.
  function segments(text) {
    var clean = text.replace(/\r/g, '').replace(/[ \t]+/g, ' ');
    var blocks = clean.split(/\n\s*\n+/);
    var out = [];
    blocks.forEach(function (b) {
      var lines = b.split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
      var amountLines = lines.filter(function (l) { return findAmounts(l).length; });
      // A history list: several short lines each with their own amount, and no
      // balance / fee / ID wording (which only appears inside a single message).
      var oneMessage = /\bbal(ance)?\b|\bfee\b|trans(action)?\.?\s*id|\btid\b/i.test(b);
      if (!oneMessage && amountLines.length > 1 && lines.every(function (l) { return l.length < 70; })) {
        // Each row starts at its amount line ("Ada Phiri +K1,923.00"); the lines
        // under it ("Received · 12 Oct 2026") belong to that row. Lines before
        // the first amount are the screen heading.
        var cur = null;
        lines.forEach(function (l) {
          if (findAmounts(l).length) {
            if (cur) out.push(cur.join(' '));
            cur = [l];
          } else if (cur) {
            cur.push(l);
          }
        });
        if (cur) out.push(cur.join(' '));
      } else {
        messages(lines).forEach(function (m) { out.push(m); });
      }
    });
    return out;
  }

  // Several messages read as one block: split into sentences, then start a new
  // message at each sentence that describes a transaction ("You have received
  // K250", "Money sent ZMW 75", "Cash Out of K300", ...). An ID-only sentence
  // just before it ("Trans ID: PP26...", Airtel style) belongs to the new one.
  var TRIGGER = /\b(you have (received|sent|paid|bought|withdrawn|transferred)|received|money sent|sent|cash\s?-?\s?(out|in)|withdraw\w*|payment (of|to|for)|purchase of|airtime purchase|bought|transaction of|transfer(red)?|deposit(ed)? of|paid)\b/i;
  var ID_ONLY = /^(trans(action)?\.?\s*id|txn\.?\s*id|tid|ref(erence)?)\b/i;
  function messages(lines) {
    var text = lines.join('\n').replace(/-\n/g, '-').replace(/\n/g, ' ');
    var sentences = text.split(/(?<=\.)\s+(?=[A-Z])/);
    var groups = [], cur = null;
    sentences.forEach(function (s) {
      var isTrigger = TRIGGER.test(s) && findAmounts(s).length > 0;
      if (isTrigger) {
        var carry = [];
        if (cur && !cur.hasTrigger && !cur.parts.some(function (p) { return findAmounts(p).length; })) {
          carry = groups.pop().parts;                       // heading / ID text before the first message
        } else if (cur && cur.hasTrigger && cur.parts.length > 1 && ID_ONLY.test(cur.parts[cur.parts.length - 1]) &&
            !findAmounts(cur.parts[cur.parts.length - 1]).length) {
          carry.push(cur.parts.pop());
        }
        cur = { parts: carry.concat([s]), hasTrigger: true };
        groups.push(cur);
      } else if (cur) {
        cur.parts.push(s);
      } else {
        cur = { parts: [s], hasTrigger: false };
        groups.push(cur);
      }
    });
    return groups
      .filter(function (g) { return g.hasTrigger || g.parts.some(function (p) { return findAmounts(p).length; }); })
      .map(function (g) { return g.parts.join(' '); });
  }

  // Text -> [{date, operation, provider, amount, source_fee, reference, note, check}]
  function parse(text, chosenProvider) {
    var whole = detectProvider(text);
    var rows = [];
    segments(text).forEach(function (seg) {
      if (/fail|unsuccessful|declined|insufficient|reversed|cancelled|not successful/i.test(seg)) return;
      var amounts = findAmounts(seg);
      var main = null, fee = 0;
      amounts.forEach(function (a) {
        // "Your new balance is K1,250" / "Bal: ZMW 900" are balances, not transactions.
        if (/\b(bal|balance|avail(able)?)\b[\s:.\-a-z]{0,14}$/.test(a.before)) return;
        // "Fee: K2.50" / "Charge K6" is the network fee printed in the message.
        if (/\b(fee|charge|charges|tax|levy)\b[\s:.\-a-z]{0,8}$/.test(a.before)) { fee += a.value; return; }
        if (!main) main = a;
      });
      if (!main) return;

      var ref = seg.match(/(?:trans(?:action)?\.?\s*id|txn\.?\s*id|\btid|ref(?:erence)?(?:\s*no)?)\s*[:.\-]?\s*([A-Z0-9][A-Z0-9.\-]{5,})/i);
      // "from JOHN BANDA 0961..." (MTN) or "from 0971234567 CHANDA MULENGA on ..." (Airtel)
      var who = seg.match(/\b(?:from|to)\s+(?:\+?\d[\d ]{6,}\d\s+)?([A-Za-z][A-Za-z .'\-]{2,40}?)(?=\s+(?:\+?\d|on\b|at\b|ref|trans|tid|your|new|fee|$)|[.,]|$)/i);
      // History rows have no "from / to": the name before the amount is the note.
      var lead = seg.slice(0, seg.search(/[+\-−]?\s*(?:ZMW|ZMK|ZK|K)\s?\.?\s?\d/i)).trim();
      if (!who && lead.length >= 2 && lead.length <= 40 && /[A-Za-z]/.test(lead) && !TRIGGER.test(lead) && !ID_ONLY.test(lead)) {
        who = [lead, lead];
      }
      var op = classify(seg, main.sign);
      var date = findDate(seg);
      var provider = chosenProvider || detectProvider(seg) || whole;

      var checks = [];
      if (!op) checks.push('choose what happened');
      if (!date) checks.push('check the date');
      if (!provider) checks.push('choose the network');

      rows.push({
        date: date || today(),
        operation: op,
        provider: provider,
        amount: main.value.toFixed(2),
        source_fee: fee ? fee.toFixed(2) : '0.00',
        reference: ref ? ref[1].replace(/[.\-]+$/, '').slice(0, 80) : '',
        note: (who ? (who[0] === who[1] ? '' : (/\bfrom\b/i.test(who[0]) ? 'From ' : 'To ')) + who[1].trim() : '').slice(0, 120),
        check: checks.join(', ')
      });
    });

    // The same message read twice (two overlapping screenshots): keep one.
    var seen = {};
    return rows.filter(function (r) {
      var key = r.reference ? 'ref:' + r.reference : [r.date, r.amount, r.operation].join('|');
      if (seen[key]) return false;
      seen[key] = true;
      return true;
    });
  }

  /* ---------------------------- Review list --------------------------- */

  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    if (text !== undefined) n.textContent = text;
    return n;
  }
  function select(name, options, value, placeholder, label) {
    var s = el('select', { name: name, 'class': 'cell-input', 'aria-label': label });
    if (placeholder) s.appendChild(el('option', { value: '' }, placeholder));
    options.forEach(function (o) {
      var opt = el('option', { value: o.value }, o.label);
      if (o.value === value) opt.selected = true;
      s.appendChild(opt);
    });
    return s;
  }

  function dateField(name, value) {
    var wrap = el('span', { 'class': 'date-field', 'data-date-field': '', 'data-max': today() });
    wrap.appendChild(el('input', { type: 'hidden', name: name, value: value, 'data-date-value': '' }));
    var btn = el('button', { type: 'button', 'class': 'cell-input date-field__btn', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', 'aria-label': 'Date' });
    btn.innerHTML = '<span data-date-text></span>' + CAL_ICON;
    btn.querySelector('[data-date-text]').textContent = window.BizFlowCalendar ? window.BizFlowCalendar.niceDay(value) : value;
    wrap.appendChild(btn);
    return wrap;
  }
  var CAL_ICON = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';

  function agentValue() {
    var a = document.getElementById('agent_line');
    return a ? a.value : '0';
  }

  function renderReview(rows, imageCount) {
    rowsEl.innerHTML = '';
    var agent = agentValue();
    rows.forEach(function (r, i) {
      var p = 'rows[' + i + ']';
      var tr = el('tr', { 'class': r.check ? 'row-flagged' : '' });

      var tdInc = el('td', { 'data-label': 'Save?' });
      var inc = el('input', { type: 'checkbox', name: p + '[include]', value: '1', 'aria-label': 'Save this transaction' });
      inc.checked = true;
      tdInc.appendChild(inc);
      tdInc.appendChild(el('input', { type: 'hidden', name: p + '[is_agent]', value: agent }));
      tdInc.appendChild(el('input', { type: 'hidden', name: p + '[source_fee]', value: r.source_fee }));
      tdInc.appendChild(el('input', { type: 'hidden', name: p + '[reference]', value: r.reference }));
      tr.appendChild(tdInc);

      var tdDate = el('td', { 'data-label': 'Date' });
      tdDate.appendChild(dateField(p + '[occurred_on]', r.date));   // the shared BizFlow calendar
      if (r.check) tdDate.appendChild(el('span', { 'class': 'charge-flag' }, 'Please ' + r.check));
      tr.appendChild(tdDate);

      var tdOp = el('td', { 'data-label': 'What happened' });
      tdOp.appendChild(select(p + '[category]', OPERATIONS.map(function (o) { return { value: o, label: LABELS[o] || o }; }), r.operation, 'Choose…', 'What happened'));
      tr.appendChild(tdOp);

      var tdNet = el('td', { 'data-label': 'Network' });
      tdNet.appendChild(select(p + '[provider]', PROVIDERS.map(function (o) { return { value: o, label: o }; }), r.provider, 'Choose…', 'Network'));
      tr.appendChild(tdNet);

      var tdAmt = el('td', { 'class': 'ta-right', 'data-label': 'Amount (K)' });
      tdAmt.appendChild(el('input', { type: 'number', step: '0.01', min: '0.01', inputmode: 'decimal', name: p + '[amount]', value: r.amount, 'class': 'cell-input', 'aria-label': 'Amount in Kwacha' }));
      tr.appendChild(tdAmt);

      var tdScope = el('td', { 'data-label': 'What is this money' });
      tdScope.appendChild(select(p + '[scope]', [{ value: 'business', label: 'Business' }, { value: 'owner', label: 'Owner money' },
        { value: 'transfer', label: 'Own transfer' }, { value: 'personal', label: 'Personal' }], 'business', '', 'What is this money'));
      tr.appendChild(tdScope);

      var tdNote = el('td', { 'data-label': 'Note' });
      tdNote.appendChild(el('input', { type: 'text', name: p + '[note]', value: r.note, maxlength: '255', 'class': 'cell-input', 'aria-label': 'Note' }));
      tr.appendChild(tdNote);

      rowsEl.appendChild(tr);
    });

    var flagged = rows.filter(function (r) { return r.check; }).length;
    summaryEl.textContent = 'Found ' + rows.length + ' transaction' + (rows.length === 1 ? '' : 's') + ' in ' + imageCount +
      ' picture' + (imageCount === 1 ? '' : 's') + '. Untick any that are wrong and correct anything that does not match' +
      (flagged ? ' (' + flagged + ' highlighted row' + (flagged === 1 ? ' needs' : 's need') + ' your attention).' : '.');
    review.hidden = false;
    review.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // Before saving: every ticked row needs what happened, a network, an amount and a date.
  reviewForm.addEventListener('submit', function (e) {
    var problems = 0, ticked = 0;
    Array.prototype.forEach.call(rowsEl.querySelectorAll('tr'), function (tr) {
      var inc = tr.querySelector('input[type="checkbox"]');
      if (!inc.checked) return;
      ticked++;
      var bad = Array.prototype.some.call(tr.querySelectorAll('select, input[data-date-value], input[type="number"]'), function (f) {
        return f.name.indexOf('[scope]') === -1 && (!f.value || (f.type === 'number' && !(parseFloat(f.value) > 0)));
      });
      tr.classList.toggle('row-error', bad);
      if (bad) problems++;
    });
    if (!ticked) { e.preventDefault(); reviewStatus.textContent = 'Tick at least one transaction to save.'; reviewStatus.className = 'import-status import-status--error'; return; }
    if (problems) {
      e.preventDefault();
      reviewStatus.textContent = problems + ' ticked row' + (problems === 1 ? ' is' : 's are') + ' missing what happened, the network, the date or the amount. Fill them in or untick them.';
      reviewStatus.className = 'import-status import-status--error';
    }
  });

  /* ------------------------------ Reading ----------------------------- */

  var workerPromise = null;
  var lastText = [];   // the text read from each picture (kept for troubleshooting only)
  function getWorker() {
    if (!workerPromise) {
      workerPromise = Tesseract.createWorker('eng', 1, {
        workerPath: data.getAttribute('data-ocr-worker'),
        corePath: data.getAttribute('data-ocr-core'),
        langPath: data.getAttribute('data-ocr-lang'),
        gzip: true,
        logger: function (m) {
          if (m.status === 'loading language traineddata' || m.status === 'loading tesseract core') {
            setStatus('Getting the text reader ready… ' + Math.round((m.progress || 0) * 100) + '%');
          }
        }
      });
      workerPromise.catch(function () { workerPromise = null; });
    }
    return workerPromise;
  }

  async function read(files) {
    if (typeof Tesseract === 'undefined') { setStatus('The screenshot reader could not load. Please check your connection and refresh.', 'error'); return; }
    readBtn.disabled = true;
    review.hidden = true;
    lastText = [];
    try {
      setStatus('Getting the text reader ready…');
      var worker = await getWorker();
      var all = [];
      for (var i = 0; i < files.length; i++) {
        setStatus('Reading picture ' + (i + 1) + ' of ' + files.length + '…');
        // Ask for the layout too: each message bubble comes back as its own
        // paragraph, which keeps one message = one transaction.
        var res = await worker.recognize(files[i], {}, { text: true, blocks: true });
        var paras = [];
        (res.data.blocks || []).forEach(function (b) {
          (b.paragraphs || []).forEach(function (p) { if (p.text && p.text.trim()) paras.push(p.text.trim()); });
        });
        var text = paras.length ? paras.join('\n\n') : (res.data.text || '');
        lastText.push(text);
        all = all.concat(parse(text, networkSel ? networkSel.value : ''));
      }
      // Remove repeats across pictures too.
      var seen = {};
      all = all.filter(function (r) { var k = r.reference ? 'ref:' + r.reference : [r.date, r.amount, r.operation].join('|'); if (seen[k]) return false; seen[k] = true; return true; });

      if (!all.length) {
        setStatus('No transactions could be read from ' + (files.length === 1 ? 'this picture' : 'these pictures') +
          '. Make sure the amounts are clear and not cut off, or type the transaction in.', 'error');
      } else {
        setStatus('Read ' + all.length + ' transaction' + (all.length === 1 ? '' : 's') + '. Please check them below.', 'ok');
        renderReview(all, files.length);
      }
    } catch (err) {
      setStatus('Could not read the picture (' + (err && err.message ? err.message : 'error') + '). Please try again or type the transaction in.', 'error');
    }
    readBtn.disabled = false;
  }

  // The photos screen: "Read photos" reads the chosen pictures.
  var fileInput = document.getElementById('pdf-file');
  if (data.getAttribute('data-mode') === 'photo' && readBtn && fileInput) {
    readBtn.addEventListener('click', function () {
      var files = Array.prototype.slice.call(fileInput.files || []);
      if (!files.length) { setStatus('Please choose your photos or screenshots first.', 'error'); return; }
      var images = files.filter(function (f) { return /^image\//.test(f.type); });
      if (images.length !== files.length) {
        setStatus('Please choose pictures only. For a PDF statement, use "Upload PDF statement" in the Add transaction menu.', 'error');
        return;
      }
      read(images);
    });
  }

  window.BizFlowImageImport = { read: read, parse: parse, lastText: function () { return lastText.slice(); } };
})();
