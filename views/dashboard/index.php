<?php
/** @var array $user @var bool $hasPersonal @var bool $hasPersonalIncome
 *  @var int $allTimeCount @var string $monthLabel
 *  Amounts are NOT in this page: each spot is a placeholder (data-amount) filled
 *  in only after the password is entered (see DashboardController::amounts). */
$icon = static function (string $name): string {
    ob_start();
    include BASE_DIR . '/views/partials/icons/' . $name . '.php';
    return (string) ob_get_clean();
};
$hidden = static fn (string $key): string => '<span class="js-amount" data-amount="' . e($key) . '">••••••</span>';
?>
<div class="dash">

  <div class="dash__cols">
  <div class="dash__main">
  <!-- Main card: the business balance carried forward month to month (the same
       closing balance as the Statement), with this month's money underneath. -->
  <section class="balance-card" aria-labelledby="balance-label">
    <!-- Amounts start hidden. The eye asks for the password (once per sign-in). -->
    <button class="icon-btn balance-card__eye" type="button" id="toggle-amounts" aria-pressed="true" aria-label="Show amounts (needs your password)">
      <span class="balance-card__eye-open"><?= $icon('eye') ?></span>
      <span class="balance-card__eye-shut"><?= $icon('eye-off') ?></span>
    </button>
    <p class="balance-card__label" id="balance-label">Balance</p>
    <p class="balance-card__amount" id="balance-amount">
      <?= $hidden('balance') ?><span class="balance-card__cents js-amount" data-amount="balance_cents"></span>
    </p>
    <p class="balance-card__carry" id="balance-carry">
      <span>Brought forward <strong><?= $hidden('brought_forward') ?></strong></span>
      <span>This month <strong><?= $hidden('month_net') ?></strong></span>
    </p>
    <p class="balance-card__sub">
      <?= e($monthLabel) ?>
    </p>
    <dl class="balance-card__row">
      <div><dt>Money in</dt><dd><?= $hidden('income') ?></dd></div>
      <div><dt>Spent</dt><dd><?= $hidden('expense') ?></dd></div>
      <div><dt>Network fees</dt><dd><?= $hidden('fees') ?></dd></div>
    </dl>
  </section>

  <!-- Round quick-action buttons -->
  <nav class="quick-actions" aria-label="Quick actions">
    <?php $addMenuStyle = 'quick'; include BASE_DIR . '/views/partials/add-menu.php'; ?>
    <a class="quick-action" href="<?= e(url('transactions')) ?>">
      <span class="quick-action__circle"><?= $icon('wallet') ?></span><span>Transactions</span>
    </a>
    <a class="quick-action" href="<?= e(url('reports')) ?>">
      <span class="quick-action__circle"><?= $icon('chart') ?></span><span>Reports</span>
    </a>
    <details class="quick-action quick-action--more" data-menu>
      <summary><span class="quick-action__circle"><?= $icon('dots') ?></span><span>More</span></summary>
      <ul class="quick-action__menu">
        <li><a href="<?= e(url('reports/profit-loss')) ?>">Profit &amp; loss</a></li>
        <li><a href="<?= e(url('marketing')) ?>">Marketing tips</a></li>
        <li><a href="<?= e(url('profile')) ?>">Profile</a></li>
      </ul>
    </details>
  </nav>

  <?php if ($hasPersonal): ?>
    <p class="personal-note">
      <strong>Personal spending this month: <?= $hidden('personal_spent') ?></strong>
      <?php if ($hasPersonalIncome): ?> · personal money received: <?= $hidden('personal_income') ?><?php endif; ?>
      <a class="personal-note__link" href="<?= e(url('transactions') . '?scope=personal') ?>">View</a>
    </p>
  <?php endif; ?>
  </div>
  <div class="dash__side">

  <?php if ($allTimeCount === 0): ?>
    <!-- New account: nothing recorded yet -->
    <section class="panel dash-empty">
      <p class="dash-empty__title">No transactions yet</p>
      <?php $addMenuStyle = 'button'; include BASE_DIR . '/views/partials/add-menu.php'; ?>
    </section>
  <?php else: ?>
    <!-- Business performance, last 30 days. Filled in only after the password
         (the figures come from /dashboard/amounts, like every amount here). -->
    <section class="panel dash-chart" aria-labelledby="chart-title">
      <div class="dash-chart__head">
        <h2 class="panel__title" id="chart-title">Business performance · last 30 days</h2>
        <div class="dash-chart__legend" aria-hidden="true">
          <span><i class="swatch swatch--income"></i> Money in</span>
          <span><i class="swatch swatch--expense"></i> Money out</span>
        </div>
      </div>
      <div class="dash-chart__plot" id="dash-chart" role="img" aria-label="Chart hidden until you enter your password">
        <?php for ($i = 0; $i < 30; $i++): ?><span class="dash-chart__ghost" style="height: <?= 18 + (($i * 37) % 60) ?>%"></span><?php endfor; ?>
      </div>
      <div class="dash-chart__axis" id="dash-chart-axis" aria-hidden="true"></div>
      <p class="dash-chart__summary" id="dash-chart-summary">Tap the eye above to see your chart.</p>
    </section>
  <?php endif; ?>
  </div>
  </div>
</div>


<!-- Password box: amounts are only shown after the trader confirms it is them. -->
<dialog class="unlock-dialog" id="unlock-dialog" aria-labelledby="unlock-title">
  <form method="dialog" id="unlock-form" novalidate>
    <h2 class="unlock-dialog__title" id="unlock-title">Enter your password to show amounts</h2>
    <input type="hidden" id="unlock-csrf" value="<?= e(csrf_token()) ?>" />
    <label class="field__label" for="unlock-password">Password</label>
    <input class="field__input" type="password" id="unlock-password" autocomplete="current-password" required />
    <p class="field__error" id="unlock-error" role="alert" hidden></p>
    <div class="form-actions">
      <button class="btn btn--primary" type="submit" id="unlock-submit">Show amounts</button>
      <button class="btn btn--ghost" type="button" id="unlock-cancel">Cancel</button>
    </div>
  </form>
</dialog>

<script>
// Amounts are not in this page. Once the password is entered, the server sends
// them for the rest of this sign-in, in any window (until sign-out or 2 hours
// without use). The eye hides them on this screen with no password; they stay
// hidden in this window, even after a reload, until the eye is tapped again.
(function () {
  var base = document.body.getAttribute('data-base') || '';
  var HIDDEN = 'bizflow-amounts-hidden';   // this window: trader chose to hide them
  var btn = document.getElementById('toggle-amounts');
  var dialog = document.getElementById('unlock-dialog');
  var form = document.getElementById('unlock-form');
  var pw = document.getElementById('unlock-password');
  var err = document.getElementById('unlock-error');
  var submit = document.getElementById('unlock-submit');
  var spots = document.querySelectorAll('[data-amount]');
  var dash = document.querySelector('.dash');
  if (!btn) return;

  function chosenHidden() { try { return sessionStorage.getItem(HIDDEN) === '1'; } catch (e) { return false; } }
  function setChosenHidden(v) { try { v ? sessionStorage.setItem(HIDDEN, '1') : sessionStorage.removeItem(HIDDEN); } catch (e) {} }

  // ---- Business performance chart (last 30 days) ----
  var plot = document.getElementById('dash-chart');
  var axis = document.getElementById('dash-chart-axis');
  var summary = document.getElementById('dash-chart-summary');
  var ghost = plot ? plot.innerHTML : '';
  function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function hideChart() {
    if (!plot) return;
    plot.innerHTML = ghost;
    plot.classList.add('is-locked');
    plot.setAttribute('aria-label', 'Chart hidden until you enter your password');
    axis.innerHTML = '';
    summary.textContent = 'Tap the eye above to see your chart.';
  }
  function drawChart(c) {
    if (!plot || !c) return;
    var max = 1;
    c.days.forEach(function (d) { max = Math.max(max, d.income, d.expense); });
    var h = function (v) { return v > 0 ? Math.max(2, Math.round(v / max * 100)) : 0; };
    plot.classList.remove('is-locked');
    plot.innerHTML = c.days.map(function (d) {
      return '<div class="dash-chart__day" title="' + esc(d.label + ': money in ' + d.in_text + ', money out ' + d.out_text) + '">' +
        '<span class="dash-chart__bar dash-chart__bar--in" style="height:' + h(d.income) + '%"></span>' +
        '<span class="dash-chart__bar dash-chart__bar--out" style="height:' + h(d.expense) + '%"></span></div>';
    }).join('');
    axis.innerHTML = c.days.map(function (d, i) {
      // A label every 7 days, counted back from today, so they never overlap.
      var show = (c.days.length - 1 - i) % 7 === 0;
      return '<span' + (i === c.days.length - 1 ? ' class="is-last"' : '') + '>' + (show ? esc(d.label) : '') + '</span>';
    }).join('');
    // Short summary in plain words.
    summary.innerHTML = '';
    if (!c.count) {
      summary.textContent = 'No business transactions in the last 30 days.';
    } else {
      var lead = document.createElement('strong');
      lead.className = c.profit >= 0 ? 'is-income' : 'is-expense';
      lead.textContent = (c.profit >= 0 ? 'Profit of ' : 'Loss of ') + c.profit_text;
      summary.appendChild(lead);
      var text = ' in the last 30 days: money in ' + c.in_text + ', money out ' + c.out_text + ', network fees ' + c.fees_text + '.';
      if (c.prev_count) {
        text += c.change >= 0 ? ' That is ' + c.change_text + ' better than the 30 days before.'
                              : ' That is ' + c.change_text + ' less than the 30 days before.';
      }
      if (c.best_label) text += ' Best day for money in: ' + c.best_label + ' (' + c.best_text + ').';
      summary.appendChild(document.createTextNode(text));
    }
    plot.setAttribute('aria-label', summary.textContent);
  }

  function mask() {
    spots.forEach(function (el) { el.textContent = el.getAttribute('data-amount') === 'balance_cents' ? '' : '••••••'; });
    document.getElementById('balance-amount').classList.remove('is-negative');
    dash.classList.add('amounts-hidden');
    hideChart();
    btn.setAttribute('aria-pressed', 'true');
    btn.setAttribute('aria-label', 'Show amounts (needs your password)');
  }
  function fill(amounts) {
    spots.forEach(function (el) {
      var k = el.getAttribute('data-amount');
      if (Object.prototype.hasOwnProperty.call(amounts, k)) el.textContent = amounts[k];
    });
    document.getElementById('balance-amount').classList.toggle('is-negative', /^-/.test(amounts.balance || ''));
    dash.classList.remove('amounts-hidden');
    btn.setAttribute('aria-pressed', 'false');
    btn.setAttribute('aria-label', 'Hide amounts');
  }
  // Fetch the amounts (allowed once the password was entered in this sign-in). Resolves true when shown.
  function load() {
    return fetch(base + '/dashboard/amounts', { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.ok) { fill(j.amounts); drawChart(j.chart); return true; } return false; })
      .catch(function () { return false; });
  }

  function openDialog() {
    err.hidden = true; pw.value = '';
    if (dialog.showModal) { dialog.showModal(); } else { dialog.setAttribute('open', ''); }
    pw.focus();
  }
  function closeDialog() { if (dialog.close) { dialog.close(); } else { dialog.removeAttribute('open'); } }

  btn.addEventListener('click', function () {
    if (btn.getAttribute('aria-pressed') === 'false') { setChosenHidden(true); mask(); return; }   // hide: no password needed
    setChosenHidden(false);
    load().then(function (shown) { if (!shown) openDialog(); });
  });
  document.getElementById('unlock-cancel').addEventListener('click', closeDialog);

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!pw.value) { err.textContent = 'Please enter your password.'; err.hidden = false; return; }
    submit.disabled = true;
    var fd = new FormData();
    fd.append('_csrf', document.getElementById('unlock-csrf').value);
    fd.append('password', pw.value);
    fetch(base + '/dashboard/unlock', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (j) {
        submit.disabled = false;
        if (j && j.ok) {
          setChosenHidden(false);
          pw.value = '';
          closeDialog();
          load();
        } else {
          err.textContent = (j && j.message) || 'Could not check your password. Please refresh the page and try again.';
          err.hidden = false;
          pw.select();
        }
      })
      .catch(function () { submit.disabled = false; err.textContent = 'No connection. Please try again.'; err.hidden = false; });
  });

  // Start hidden; show them if the password was already entered in this sign-in
  // (unless the trader hid them in this window).
  mask();
  if (!chosenHidden()) load();
  try { localStorage.removeItem('bizflow-hide-amounts'); sessionStorage.removeItem('bizflow-amounts-key'); } catch (e) {}   // old settings, no longer used

  // Close the "More" list when tapping elsewhere.
  var more = document.querySelector('.quick-action--more');
  document.addEventListener('click', function (e) { if (more && more.open && !more.contains(e.target)) more.open = false; });
})();
</script>
