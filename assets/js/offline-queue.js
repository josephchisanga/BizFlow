// Offline transaction entry (plain JavaScript).
//
// - Registers the service worker so the Add transaction page opens without
//   internet (after one visit online).
// - On the Add transaction form, saves through /transactions/sync. If there
//   is no connection, the entry is kept on this device in a queue that belongs
//   to the signed-in account only.
// - Sends waiting entries automatically when the connection returns. Each
//   entry carries an id made on the phone, so a retry never saves it twice.
// The server checks every entry and works out the charge, exactly as for the
// normal form. Nothing here calculates money.
(function () {
  'use strict';

  var body = document.body;
  var userId = body.getAttribute('data-user-id');
  var base = body.getAttribute('data-base') || '';
  if (!userId || userId === '0') return;

  var QUEUE_KEY = 'bizflow-queue-' + userId;
  var WARM_KEY = 'bizflow-warm-' + userId;
  var statusEl = document.getElementById('offline-status');
  var syncing = false;
  var lastMessage = '';

  /* ---------------- Queue storage (this device only) ---------------- */

  function loadQueue() {
    try { return JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]') || []; } catch (e) { return []; }
  }
  function saveQueue(q) {
    try { localStorage.setItem(QUEUE_KEY, JSON.stringify(q)); return true; } catch (e) { return false; }
  }
  function newRef() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'r' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
  }

  /* ---------------- Status banner ---------------- */

  function render(message) {
    if (!statusEl) return;
    if (message !== undefined) lastMessage = message;
    var q = loadQueue();
    var waiting = q.filter(function (i) { return !i.error; });
    var failed = q.filter(function (i) { return i.error; });
    var html = '';

    if (!navigator.onLine) {
      html += '<p><strong>You are offline.</strong> You can still add transactions. ' +
        'They will be saved on this device and sent when you are back online.</p>';
    }
    if (waiting.length) {
      html += '<p>' + waiting.length + ' transaction' + (waiting.length === 1 ? '' : 's') +
        ' saved on this device, waiting to send.' +
        (navigator.onLine ? ' <button type="button" class="btn btn--primary btn--sm" data-action="send">Send now</button>' : '') +
        '</p>';
    }
    failed.forEach(function (item) {
      html += '<p class="offline-status__failed">Not saved: ' + escapeHtml(describe(item)) + ', ' +
        escapeHtml(item.error) + ' <button type="button" class="btn btn--ghost btn--sm" data-action="remove" data-ref="' +
        escapeHtml(item.ref) + '">Remove</button></p>';
    });
    if (lastMessage) html += '<p>' + lastMessage + '</p>';

    statusEl.innerHTML = html;
    statusEl.hidden = html === '';
    statusEl.classList.toggle('is-offline', !navigator.onLine);
  }

  function describe(item) {
    var d = item.data || {};
    return (d.category || 'Transaction') + ' K ' + (d.amount || '0') + ' on ' + (d.occurred_on || '');
  }
  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  if (statusEl) {
    statusEl.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-action]');
      if (!btn) return;
      if (btn.getAttribute('data-action') === 'send') {
        syncAll();
      } else if (btn.getAttribute('data-action') === 'remove') {
        var ref = btn.getAttribute('data-ref');
        saveQueue(loadQueue().filter(function (i) { return i.ref !== ref; }));
        render('');
      }
    });
  }

  /* ---------------- Talking to the server ---------------- */

  function withTimeout(promise, ms) {
    return new Promise(function (resolve, reject) {
      var t = setTimeout(function () { reject(new Error('timeout')); }, ms);
      promise.then(function (v) { clearTimeout(t); resolve(v); }, function (e) { clearTimeout(t); reject(e); });
    });
  }

  function getToken() {
    return withTimeout(fetch(base + '/api/csrf', {
      credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' }
    }), 15000).then(function (res) {
      if (res.status === 401) return { status: 'signed_out' };
      if (!res.ok) throw new Error('server');
      return res.json().then(function (j) {
        if (String(j.user_id) !== String(userId)) return { status: 'wrong_user' };
        return { status: 'ok', token: j.token };
      });
    });
  }

  // Resolves to {status: 'ok'|'invalid'|'signed_out'|'wrong_user', errors?}.
  // Rejects only when the network failed (the entry should stay queued).
  function send(item, direct) {
    return getToken().then(function (t) {
      if (t.status !== 'ok') return t;
      var fd = new FormData();
      Object.keys(item.data).forEach(function (k) { fd.append(k, item.data[k]); });
      fd.append('_csrf', t.token);
      fd.append('client_ref', item.ref);
      fd.append('user_id', userId);
      if (direct) fd.append('direct', '1');
      return withTimeout(fetch(base + '/transactions/sync', {
        method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' }
      }), 20000).then(function (res) {
        if (res.ok) return { status: 'ok' };
        if (res.status === 401) return { status: 'signed_out' };
        if (res.status === 409) return { status: 'wrong_user' };
        if (res.status === 422) {
          return res.json().then(function (j) { return { status: 'invalid', errors: j.errors || {} }; },
            function () { return { status: 'invalid', errors: {} }; });
        }
        throw new Error('server');
      });
    });
  }

  function firstError(errors) {
    var keys = Object.keys(errors || {});
    return keys.length ? errors[keys[0]] : 'please check the details';
  }

  function syncAll() {
    if (syncing || !navigator.onLine) return;
    var pending = loadQueue().filter(function (i) { return !i.error; });
    if (!pending.length) return;
    syncing = true;
    render('Sending saved transactions…');
    var sent = 0;

    function next(i) {
      if (i >= pending.length) return finish('');
      var item = pending[i];
      send(item, false).then(function (r) {
        if (r.status === 'ok') {
          sent++;
          saveQueue(loadQueue().filter(function (q) { return q.ref !== item.ref; }));
          next(i + 1);
        } else if (r.status === 'invalid') {
          saveQueue(loadQueue().map(function (q) {
            if (q.ref === item.ref) q.error = firstError(r.errors);
            return q;
          }));
          next(i + 1);
        } else if (r.status === 'signed_out') {
          finish('Please <a href="' + base + '/login">sign in</a> to send your saved transactions.');
        } else {
          finish('These saved transactions belong to another account on this device. Sign in to that account to send them.');
        }
      }, function () {
        finish('The connection is weak. BizFlow will try again when the network is better.');
      });
    }

    function finish(note) {
      syncing = false;
      var msg = note;
      if (sent) {
        msg = sent + ' saved transaction' + (sent === 1 ? ' was' : 's were') + ' sent. ' +
          '<a href="' + base + '/transactions">View transactions</a>' + (note ? ' ' + note : '');
      }
      render(msg);
    }
    next(0);
  }

  /* ---------------- The Add transaction form ---------------- */

  var form = document.getElementById('txn-form');
  if (form && form.getAttribute('data-offline') === '1') {
    var formAlert = document.createElement('div');
    formAlert.className = 'alert';
    formAlert.hidden = true;
    form.parentNode.insertBefore(formAlert, form);

    var showFormAlert = function (kind, text) {
      formAlert.className = 'alert alert--' + kind;
      formAlert.textContent = text;
      formAlert.hidden = false;
      formAlert.scrollIntoView({ block: 'center' });
    };

    // Basic checks so an offline entry is not rejected later. The server
    // checks everything again when it arrives.
    var checkEntry = function (d) {
      var ops = ['Deposit', 'Withdraw', 'Send', 'Payment'];
      var amt = parseFloat(String(d.amount || '').replace(/,/g, ''));
      var today = new Date();
      var todayStr = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
      if (ops.indexOf(d.category) === -1) return 'Please choose what happened (money received, cash out, send money or payment).';
      if (!d.provider) return 'Please choose the network: Airtel or MTN.';
      if (!(amt > 0) || amt > 99999999.99) return 'Please enter an amount greater than 0.';
      if (!/^\d{4}-\d{2}-\d{2}$/.test(d.occurred_on || '')) return 'Please enter the date.';
      if (d.occurred_on > todayStr) return 'The date cannot be in the future.';
      if ((d.reference || '').length > 80) return 'The reference is too long (80 characters at most).';
      if ((d.note || '').length > 255) return 'The note is too long (255 characters at most).';
      return '';
    };

    var queueEntry = function (item, why) {
      var q = loadQueue();
      q.push(item);
      if (!saveQueue(q)) {
        showFormAlert('error', 'This device has no space left to save the transaction. Please free some space and try again.');
        return;
      }
      showFormAlert('success', why + ' The transaction was saved on this device. It will be sent when you are back online. You can add another one.');
      ['amount', 'reference', 'note'].forEach(function (n) { if (form.elements[n]) form.elements[n].value = ''; });
      form.dispatchEvent(new Event('change'));
      render();
    };

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var data = {};
      new FormData(form).forEach(function (v, k) { if (k !== '_csrf') data[k] = v; });

      var problem = checkEntry(data);
      if (problem) { showFormAlert('error', problem); return; }

      var item = { ref: newRef(), data: data, savedAt: new Date().toISOString() };
      if (!navigator.onLine) { queueEntry(item, 'You are offline.'); return; }

      var btn = form.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
      var restore = function () { if (btn) { btn.disabled = false; btn.textContent = 'Add transaction'; } };

      send(item, true).then(function (r) {
        if (r.status === 'ok') {
          window.location.href = base + '/transactions';
        } else if (r.status === 'invalid') {
          // Let the normal form submission show the server's messages.
          HTMLFormElement.prototype.submit.call(form);
        } else if (r.status === 'signed_out') {
          restore();
          queueEntry(item, 'You are signed out.');
          render('Please <a href="' + base + '/login">sign in</a> to send your saved transactions.');
        } else {
          restore();
          showFormAlert('error', 'You are signed in to a different account. Please refresh the page.');
        }
      }, function () {
        restore();
        queueEntry(item, 'The connection is weak.');
      });
    });
  }

  /* ---------------- Sign out: remove the saved page ---------------- */

  var logoutForm = document.getElementById('logout-form');
  if (logoutForm) {
    logoutForm.addEventListener('submit', function (e) {
      var waiting = loadQueue().filter(function (i) { return !i.error; }).length;
      if (waiting && !window.confirm('You have ' + waiting + ' transaction' + (waiting === 1 ? '' : 's') +
          ' saved on this device that ' + (waiting === 1 ? 'has' : 'have') + ' not been sent yet. ' +
          'They will stay on this device and be sent the next time you sign in. Sign out anyway?')) {
        e.preventDefault();
        return;
      }
      try { localStorage.removeItem(WARM_KEY); } catch (err) {}
      // Delete the saved page (it shows this account's name) before leaving.
      if (window.caches) {
        e.preventDefault();
        caches.delete('bizflow-offline-v1').catch(function () {}).then(function () {
          HTMLFormElement.prototype.submit.call(logoutForm);
        });
      }
    });
  }

  /* ---------------- Start ---------------- */

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).then(function () {
      return navigator.serviceWorker.ready;
    }).then(function (reg) {
      // Keep the saved Add transaction page fresh, at most every 12 hours.
      var last = 0;
      try { last = parseInt(localStorage.getItem(WARM_KEY) || '0', 10); } catch (e) {}
      if (navigator.onLine && reg.active && Date.now() - last > 12 * 3600 * 1000) {
        reg.active.postMessage({ type: 'warm' });
        try { localStorage.setItem(WARM_KEY, String(Date.now())); } catch (e) {}
      }
    }).catch(function () { /* offline page not available; online use is unaffected */ });
  }

  window.addEventListener('online', function () { render(''); syncAll(); });
  window.addEventListener('offline', function () { render(''); });
  render();
  syncAll();
})();
