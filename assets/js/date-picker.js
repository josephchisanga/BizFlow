// BizFlow calendar: ONE popup used for every date choice in the app, so it
// looks and works the same everywhere.
//
//   Range  – "Custom dates…" in a Period list (Transactions, Reports, Statement):
//            From → To at the top, choosing From moves on to To, ‹ › change
//            month, Enter or "Show" applies.
//   Day    – one date (Add / Edit transaction, the screenshot review list):
//            tap a day to choose it.
//   Month  – one month (Profit & loss): ‹ › change year, tap a month.
//
// Markup it looks for (all optional on a page):
//   select[data-range-select] + input[name=from] / input[name=to] in the same form
//   [data-open-range]                         a button that reopens the range
//   [data-date-field] > input[data-date-value] + button.date-field__btn
//   [data-month-field] > input[data-month-value] + button.date-field__btn
(function () {
  'use strict';

  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parse(s) { var m = /^(\d{4})-(\d{2})(?:-(\d{2}))?$/.exec(s || ''); return m ? new Date(+m[1], +m[2] - 1, m[3] ? +m[3] : 1) : null; }
  function niceDay(s) { var d = parse(s); return d ? d.getDate() + ' ' + SHORT[d.getMonth()] + ' ' + d.getFullYear() : 'Choose'; }
  function niceMonth(s) { var d = parse(s); return d ? MONTHS[d.getMonth()] + ' ' + d.getFullYear() : 'Choose'; }
  var TODAY = iso(new Date());

  /* ------------------------------ The popup ------------------------------ */

  var pop = null, opts = null, st = null;

  function build() {
    pop = document.createElement('div');
    pop.className = 'calendar-pop';
    pop.setAttribute('role', 'dialog');
    pop.hidden = true;
    pop.innerHTML =
      '<div class="calendar-pop__head" data-head></div>' +
      '<div class="calendar-pop__nav">' +
        '<button type="button" class="calendar-pop__step" data-step="-1">‹</button>' +
        '<span class="calendar-pop__title" data-title aria-live="polite"></span>' +
        '<button type="button" class="calendar-pop__step" data-step="1">›</button>' +
      '</div>' +
      '<div class="calendar-pop__days" data-weekdays aria-hidden="true"><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span></div>' +
      '<div class="calendar-pop__grid" data-grid></div>' +
      '<div class="calendar-pop__foot" data-foot></div>';
    document.body.appendChild(pop);

    pop.addEventListener('click', function (e) {
      e.stopPropagation();                         // taps inside never count as "outside"
      var t;
      if ((t = e.target.closest('[data-step]'))) { step(+t.getAttribute('data-step')); return; }
      if ((t = e.target.closest('[data-tab]'))) { st.active = t.getAttribute('data-tab'); var d = parse(st[st.active]); if (d) st.view = new Date(d.getFullYear(), d.getMonth(), 1); render(); return; }
      if ((t = e.target.closest('[data-cancel]'))) { close(true); return; }
      if ((t = e.target.closest('[data-go]'))) { applyRange(); return; }
      if ((t = e.target.closest('[data-today]'))) { pickDay(TODAY); return; }
      if ((t = e.target.closest('[data-day]'))) { pickDay(t.getAttribute('data-day')); return; }
      if ((t = e.target.closest('[data-month]'))) { pickMonth(t.getAttribute('data-month')); }
    });
    pop.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
      if (e.key === 'Enter' && opts.mode === 'range' && !e.target.closest('[data-tab], [data-step], [data-cancel]')) {
        e.preventDefault(); applyRange();
      }
    });
    document.addEventListener('click', function (e) {
      if (!pop.hidden && !(opts.anchor && opts.anchor.contains(e.target))) close(true);
    });
    window.addEventListener('resize', function () { if (!pop.hidden) place(); });
  }

  function place() {
    var r = opts.anchor.getBoundingClientRect();
    var w = pop.offsetWidth, vw = document.documentElement.clientWidth;
    var left = Math.max(8, Math.min(r.left, vw - w - 8));
    pop.style.left = (left + window.scrollX) + 'px';
    pop.style.top = (r.bottom + window.scrollY + 6) + 'px';
  }

  function open(o) {
    if (!pop) build();
    opts = o;
    st = { from: o.from || '', to: o.to || '', value: o.value || '', active: 'from' };
    if (o.mode === 'range') st.active = st.from && !st.to ? 'to' : 'from';
    var start = parse(o.mode === 'range' ? (st.to || st.from) : st.value) || new Date();
    st.view = new Date(start.getFullYear(), start.getMonth(), 1);
    pop.setAttribute('aria-label', o.mode === 'range' ? 'Choose dates' : o.mode === 'month' ? 'Choose a month' : 'Choose a date');
    pop.className = 'calendar-pop calendar-pop--' + o.mode;
    pop.hidden = false;
    render();
    place();
    if (o.anchor) o.anchor.setAttribute('aria-expanded', 'true');
    var f = pop.querySelector('.is-from, .is-picked') || pop.querySelector('.is-today') || pop.querySelector('[data-grid] button:not([disabled])');
    if (f) f.focus();
  }

  function close(cancelled) {
    if (!pop || pop.hidden) return;
    pop.hidden = true;
    if (opts.anchor) opts.anchor.setAttribute('aria-expanded', 'false');
    if (cancelled && opts.onCancel) opts.onCancel();
    if (opts.focusBack) opts.focusBack.focus();
  }

  function step(n) {
    st.view = opts.mode === 'month'
      ? new Date(st.view.getFullYear() + n, 0, 1)
      : new Date(st.view.getFullYear(), st.view.getMonth() + n, 1);
    render();
  }

  function render() {
    var mode = opts.mode, max = opts.max || TODAY, y = st.view.getFullYear(), m = st.view.getMonth();
    var head = pop.querySelector('[data-head]'), foot = pop.querySelector('[data-foot]');
    if (mode === 'range') {
      head.innerHTML =
        '<button type="button" class="calendar-pop__tab' + (st.active === 'from' ? ' is-active' : '') + '" data-tab="from" aria-pressed="' + (st.active === 'from') + '"><small>From</small><strong>' + niceDay(st.from) + '</strong></button>' +
        '<span class="calendar-pop__arrow" aria-hidden="true">→</span>' +
        '<button type="button" class="calendar-pop__tab' + (st.active === 'to' ? ' is-active' : '') + '" data-tab="to" aria-pressed="' + (st.active === 'to') + '"><small>To</small><strong>' + niceDay(st.to) + '</strong></button>';
      foot.innerHTML = '<button type="button" class="calendar-pop__btn" data-cancel>Cancel</button><button type="button" class="calendar-pop__btn calendar-pop__btn--go" data-go>Show</button>';
    } else {
      head.innerHTML = '<div class="calendar-pop__tab is-active is-static"><small>' + (mode === 'month' ? 'Month' : 'Date') + '</small><strong>' +
        (mode === 'month' ? niceMonth(st.value) : niceDay(st.value)) + '</strong></div>';
      foot.innerHTML = (mode === 'day' ? '<button type="button" class="calendar-pop__btn" data-today>Today</button>' : '') +
        '<button type="button" class="calendar-pop__btn" data-cancel>Cancel</button>';
    }
    pop.querySelector('[data-weekdays]').hidden = mode === 'month';
    var title = pop.querySelector('[data-title]'), grid = pop.querySelector('[data-grid]'), html = '';
    pop.querySelector('[data-step="-1"]').setAttribute('aria-label', mode === 'month' ? 'Previous year' : 'Previous month');
    pop.querySelector('[data-step="1"]').setAttribute('aria-label', mode === 'month' ? 'Next year' : 'Next month');

    if (mode === 'month') {
      title.textContent = String(y);
      grid.className = 'calendar-pop__grid calendar-pop__grid--months';
      for (var mi = 0; mi < 12; mi++) {
        var key = y + '-' + pad(mi + 1);
        var cls = 'calendar-pop__cell' + (st.value === key ? ' is-picked' : '') + (TODAY.slice(0, 7) === key ? ' is-today' : '');
        html += '<button type="button" class="' + cls + '" data-month="' + key + '"' + (key > max.slice(0, 7) ? ' disabled' : '') + '>' + SHORT[mi] + '</button>';
      }
      pop.querySelector('[data-step="1"]').disabled = (y + 1) + '-01' > max.slice(0, 7);
    } else {
      title.textContent = MONTHS[m] + ' ' + y;
      grid.className = 'calendar-pop__grid';
      var lead = (new Date(y, m, 1).getDay() + 6) % 7, days = new Date(y, m + 1, 0).getDate();
      for (var i = 0; i < lead; i++) html += '<span></span>';
      for (var d = 1; d <= days; d++) {
        var s = y + '-' + pad(m + 1) + '-' + pad(d), c = 'calendar-pop__cell';
        if (mode === 'range') {
          if (s === st.from) c += ' is-from';
          if (s === st.to) c += ' is-to';
          if (st.from && st.to && s > st.from && s < st.to) c += ' is-between';
        } else if (s === st.value) c += ' is-picked';
        if (s === TODAY) c += ' is-today';
        html += '<button type="button" class="' + c + '" data-day="' + s + '" aria-label="' + niceDay(s) + '"' + (s > max ? ' disabled' : '') + '>' + d + '</button>';
      }
      pop.querySelector('[data-step="1"]').disabled = iso(new Date(y, m + 1, 1)) > max;
    }
    grid.innerHTML = html;
  }

  function pickDay(s) {
    if (opts.mode === 'day') { opts.onApply({ value: s }); close(false); return; }
    if (st.active === 'from') { st.from = s; if (st.to && st.to < s) st.to = ''; st.active = 'to'; }
    else if (st.from && s < st.from) { st.from = s; st.to = ''; }
    else { st.to = s; }
    render();
    var again = pop.querySelector('[data-day="' + s + '"]');
    if (again) again.focus();                      // Enter then confirms
  }
  function pickMonth(key) { opts.onApply({ value: key }); close(false); }
  function applyRange() {
    if (!st.from && !st.to) return;
    var from = st.from || st.to, to = st.to || st.from;
    opts.onApply({ from: from, to: to });
    close(false);
  }

  /* ------------------------------ Wiring up ------------------------------ */

  function initRange(form) {
    var select = form.querySelector('select[data-range-select]');
    var fromIn = form.querySelector('input[name="from"]'), toIn = form.querySelector('input[name="to"]');
    var opener = form.querySelector('[data-open-range]');
    if (!select || !fromIn || !toIn) return;
    var current = select.value;
    var anchor = select.closest('.toolbar__pick') || select;
    function openIt(focusBack) {
      open({
        mode: 'range', anchor: opener && focusBack === opener ? opener : anchor, focusBack: focusBack,
        from: fromIn.value, to: toIn.value,
        onApply: function (r) { fromIn.value = r.from; toIn.value = r.to; select.value = 'custom'; form.submit(); },
        onCancel: function () { select.value = current; }
      });
    }
    select.addEventListener('change', function () {
      if (select.value === 'custom') { openIt(select); return; }
      current = select.value;
      fromIn.value = ''; toIn.value = '';
      form.submit();
    });
    if (opener) opener.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); pop && !pop.hidden ? close(true) : openIt(opener); });
    // Keep the address tidy: leave out empty dates.
    form.addEventListener('formdata', function (e) {
      if (!e.formData.get('from') && !e.formData.get('to')) { e.formData.delete('from'); e.formData.delete('to'); }
    });
  }

  // Day and month boxes (also ones added later, e.g. the review list).
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-date-field] .date-field__btn, [data-month-field] .date-field__btn');
    if (!btn) return;
    e.preventDefault(); e.stopPropagation();
    if (pop && !pop.hidden && opts.anchor === btn) { close(true); return; }
    var wrap = btn.parentNode, isMonth = wrap.hasAttribute('data-month-field');
    var input = wrap.querySelector(isMonth ? '[data-month-value]' : '[data-date-value]');
    open({
      mode: isMonth ? 'month' : 'day', anchor: btn, focusBack: btn,
      value: input.value, max: wrap.getAttribute('data-max') || TODAY,
      onApply: function (r) {
        input.value = r.value;
        btn.querySelector('[data-date-text]').textContent = isMonth ? niceMonth(r.value) : niceDay(r.value);
        input.dispatchEvent(new Event('change', { bubbles: true }));
        if (isMonth && wrap.hasAttribute('data-submit')) wrap.closest('form').submit();
      }
    });
  });

  document.querySelectorAll('form').forEach(function (f) { if (f.querySelector('select[data-range-select]')) initRange(f); });

  window.BizFlowCalendar = { open: open, close: close, niceDay: niceDay };
})();
