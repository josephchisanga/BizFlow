// Transaction form (plain JavaScript). Shows, live:
//   1. whether the entry is Income or Expense (from operation + agent line),
//   2. the "Sent to" / "Paid for" choices that the network charges for, and
//   3. the provider charge, with the government levy part, from the embedded
//      Airtel/MTN tables.
// The PHP server recalculates everything on save, so this is just a preview.
(function () {
  'use strict';

  var form = document.getElementById('txn-form');
  if (!form) return;

  var provider = document.getElementById('provider');
  var amount = document.getElementById('amount');
  var directionValue = document.getElementById('direction-value');
  var chargeValue = document.getElementById('charge-value');
  var levyNote = document.getElementById('levy-note');
  var kindField = document.getElementById('kind-field');
  var kindLabel = document.getElementById('kind-label');
  var kindSelect = document.getElementById('kind');

  var data = {};
  try { data = JSON.parse(form.getAttribute('data-charges') || '{}'); } catch (e) {}
  var tariffs = data.tariffs || {};
  var kinds = data.kinds || {};
  var labels = data.labels || {};

  // The value of a drop-down list (or of a ticked option, for older pages).
  function checked(name) {
    var el = form.querySelector('select[name="' + name + '"]') ||
             form.querySelector('input[name="' + name + '"]:checked');
    return el ? el.value : '';
  }

  function providerKey(name) {
    if (!name) return null;
    var p = name.toLowerCase();
    if (p.indexOf('airtel') !== -1) return 'Airtel';
    if (p.indexOf('mtn') !== -1 || p.indexOf('momo') !== -1) return 'MTN';
    return null;
  }

  function money(n) {
    return 'K ' + Number(n).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // The kinds of charge this operation can have on this network (first = default).
  function kindsFor(op, key) {
    return (kinds[op] || ['none']).filter(function (k, i) {
      return i === 0 || k === 'none' || (key && tariffs[key] && tariffs[key][k]);
    });
  }

  // Rebuild the "Sent to" / "Paid for" list, keeping the choice when it still applies.
  function syncKinds(op, key) {
    if (!kindSelect) return;
    var list = kindsFor(op, key);
    var want = kindSelect.value || kindSelect.getAttribute('data-current') || '';
    kindSelect.innerHTML = '';
    list.forEach(function (k) {
      var o = document.createElement('option');
      o.value = k; o.textContent = labels[k] || k;
      if (k === want) o.selected = true;
      kindSelect.appendChild(o);
    });
    kindField.hidden = list.length < 2;
    if (kindLabel) kindLabel.textContent = op === 'Payment' ? 'Paid for' : 'Sent to';
  }

  // [charge, levy] for an amount from bands of [upper, charge, levy].
  function tariff(key, kind, amt) {
    var bands = key && tariffs[key] && tariffs[key][kind];
    if (!bands || !bands.length || !(amt > 0)) return [0, 0];
    var row = bands[bands.length - 1];
    for (var i = 0; i < bands.length; i++) { if (amt <= bands[i][0]) { row = bands[i]; break; } }
    return [row[1], row[2]];
  }

  function update() {
    var op = checked('category');           // Deposit | Withdraw | Send | Payment
    var isAgent = checked('is_agent') === '1';
    var key = providerKey(provider ? provider.value : '');
    var amt = parseFloat((amount && amount.value ? amount.value : '').replace(/,/g, ''));
    if (isNaN(amt)) amt = 0;

    // Direction: Send and Payment are always money out; Deposit/Withdraw flip on agent line.
    var income = (op === 'Send' || op === 'Payment') ? false : (isAgent ? (op === 'Withdraw') : (op === 'Deposit'));
    if (directionValue) {
      directionValue.textContent = income ? 'Income (money in)' : 'Expense (money out)';
      directionValue.className = 'charge-box__value ' + (income ? 'is-income' : 'is-expense');
    }

    syncKinds(op, key);
    var kind = (kindSelect && !kindField.hidden) ? kindSelect.value : (kinds[op] || ['none'])[0];
    // On an agent till the customer pays the fee on deposits and cash-outs.
    if (isAgent && (op === 'Deposit' || op === 'Withdraw')) kind = 'none';
    var parts = tariff(key, kind, amt);
    if (chargeValue) chargeValue.textContent = money(parts[0] + parts[1]);
    if (levyNote) {
      levyNote.hidden = !(parts[1] > 0);
      levyNote.textContent = parts[1] > 0 ? 'Includes ' + money(parts[1]) + ' government levy' : '';
    }
  }

  form.addEventListener('change', update);
  if (amount) amount.addEventListener('input', update);
  update();
})();
