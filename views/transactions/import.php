<?php
/** @var string $mode 'photo' or 'pdf' @var array $operations @var array $providers @var string $chargesJson
 *  Two upload screens share this page: photos/screenshots (read on the phone,
 *  then checked in a review list) and PDF statements (imported straight away). */
$isPhoto = $mode === 'photo';
?>
<div class="page-head">
  <div>
    <h1 class="page-head__title"><?= $isPhoto ? 'Upload photos or screenshots' : 'Upload a PDF statement' ?></h1>
  </div>
  <a class="btn btn--ghost" href="<?= e(url('transactions')) ?>">&larr; Back</a>
</div>

<div class="panel form-panel" id="upload-panel">
  <div class="field">
    <label class="field__label" for="agent_line">Is this an agent number?</label>
    <select class="field__input" id="agent_line" name="agent_line">
      <option value="0" selected>No</option>
      <option value="1">Yes, it is an agent till</option>
    </select>
  </div>

  <?php if (!$isPhoto): ?>
    <!-- One choice for the whole statement (photos are chosen row by row in the review list). -->
    <div class="field">
      <label class="field__label" for="import_scope">Is this statement for your business?</label>
      <select class="field__input" id="import_scope" name="import_scope">
        <option value="business" selected>Business</option>
        <option value="personal">Personal (for myself or family, not the business)</option>
      </select>
      <p class="field__hint">You can change any single transaction afterwards from the Transactions list (Edit).</p>
    </div>
  <?php endif; ?>

  <div class="field">
    <?php if ($isPhoto): ?>
      <label class="field__label" for="pdf-file">Choose photos or screenshots</label>
      <input class="import-panel__file" type="file" id="pdf-file" accept="image/*" multiple />
    <?php else: ?>
      <label class="field__label" for="pdf-file">Choose your Airtel or MTN PDF statement</label>
      <input class="import-panel__file" type="file" id="pdf-file" accept="application/pdf,.pdf" />
    <?php endif; ?>
  </div>

  <?php if ($isPhoto): ?>
    <div class="field" id="network-field">
      <label class="field__label" for="image-network">Network</label>
      <select class="field__input" id="image-network">
        <option value="">Find it from the picture</option>
        <?php foreach ($providers as $p): ?>
          <option value="<?= e($p) ?>"><?= e($p) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>

  <?php if ($isPhoto): ?>
    <!-- Hidden by image-import.js once the picture reader is already saved on this device. -->
    <p class="import-note" id="ocr-download-note">
      <strong>First time only:</strong> BizFlow downloads about 7 MB so your device can read
      the pictures itself. Use Wi-Fi if you can. It stays on the device until you sign out.
    </p>
  <?php endif; ?>

  <div class="form-actions">
    <button class="btn btn--primary" type="button" id="read-pdf"><?= $isPhoto ? 'Read photos' : 'Import statement' ?></button>
  </div>
  <p class="import-status" id="pdf-status" role="status" aria-live="polite"></p>
</div>

<?php if ($isPhoto): ?>
  <!-- Review list: nothing is saved until the trader checks it. -->
  <section class="panel panel--flush review" id="review" hidden aria-labelledby="review-title">
    <div class="review__head">
      <h2 class="panel__title" id="review-title">Check before saving</h2>
      <p class="muted" id="review-summary"></p>
    </div>
    <form method="post" action="<?= e(url('transactions/import')) ?>" id="review-form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="source" value="photo" />
      <div class="table-scroll">
        <table class="data-table review-table">
          <thead>
            <tr>
              <th>Save?</th><th>Date</th><th>What happened</th><th>Network</th>
              <th class="ta-right">Amount (K)</th><th>What is this money</th><th>Note</th>
            </tr>
          </thead>
          <tbody id="review-rows"></tbody>
        </table>
      </div>
      <div class="review__foot">
        <p class="import-status" id="review-status" role="alert"></p>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit" id="review-save">Save ticked transactions</button>
          <a class="btn btn--ghost" href="<?= e(url('transactions/upload-photos')) ?>">Start again</a>
        </div>
      </div>
    </form>
  </section>
<?php else: ?>
  <!-- Hidden form the PDF reader fills in and submits automatically. -->
  <form id="import-form" method="post" action="<?= e(url('transactions/import')) ?>" hidden>
    <?= csrf_field() ?>
    <input type="hidden" name="source" value="pdf" />
    <div id="import-rows"></div>
  </form>

  <?php if (!empty($checks)): ?>
    <!-- Each imported statement checked against its own closing balance. -->
    <section class="panel panel--flush statement-checks" aria-labelledby="checks-title">
      <div class="panel__head" style="padding: 1.1rem 1.3rem 0;">
        <h2 class="panel__title" id="checks-title">Statement checks</h2>
      </div>
      <p class="muted statement-checks__lead">After each import, BizFlow adds up the rows it recorded from the statement's opening balance and compares the result with the statement's closing balance.</p>
      <div class="table-scroll">
        <table class="data-table">
          <thead><tr><th>Checked</th><th>Network</th><th>Statement period</th><th class="ta-right">Rows</th><th class="ta-right">Statement closing</th><th class="ta-right">BizFlow</th><th>Result</th></tr></thead>
          <tbody>
            <?php foreach ($checks as $c): $ok = (int) $c['matches'] === 1; ?>
              <tr>
                <td class="nowrap"><?= e(date('j M Y', strtotime($c['created_at']))) ?></td>
                <td><?= e(str_replace(' Money', '', $c['provider'])) ?></td>
                <td><?= e($c['period_label'] ?? '') ?></td>
                <td class="ta-right"><?= (int) $c['rows_read'] ?></td>
                <td class="ta-right nowrap"><?= e(money($c['statement_closing'])) ?></td>
                <td class="ta-right nowrap"><?= e(money($c['bizflow_closing'])) ?></td>
                <td><?= $ok
                    ? '<span class="tag tag--deposit">Matches ✓</span>'
                    : '<span class="tag tag--flag">Differs by ' . e(money(abs((float) $c['statement_closing'] - (float) $c['bizflow_closing']))) . '</span>' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<div id="import-data"
     data-mode="<?= e($mode) ?>"
     data-providers='<?= e(json_encode($providers)) ?>'
     data-operations='<?= e(json_encode(\App\Models\Transaction::OPERATIONS)) ?>'
     data-labels='<?= e(json_encode(array_map(static fn ($l) => $l[1], \App\Models\Transaction::LABELS))) ?>'
     data-worker='<?= e(asset('assets/vendor/pdfjs/pdf.worker.min.js')) ?>'
     data-ocr-worker='<?= e(url('assets/vendor/tesseract/worker.min.js')) ?>'
     data-ocr-core='<?= e(url('assets/vendor/tesseract/core')) ?>/'
     data-ocr-lang='<?= e(url('assets/vendor/tesseract/lang')) ?>/'></div>

<?php if ($isPhoto): ?>
  <script src="<?= e(asset('assets/vendor/tesseract/tesseract.min.js')) ?>"></script>
  <script src="<?= e(asset('assets/js/date-picker.js')) ?>"></script>
  <script src="<?= e(asset('assets/js/image-import.js')) ?>"></script>
<?php else: ?>
  <script src="<?= e(asset('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
  <script src="<?= e(asset('assets/js/pdf-import.js')) ?>"></script>
<?php endif; ?>
