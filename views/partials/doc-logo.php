<?php
/** BizFlow logo at the top of a Statement / Profit & loss document. The PDF
 *  download ($pdfMode) uses a JPEG copy from disk, which Dompdf can embed
 *  without PHP's GD image add-on. */
?>
<div class="statement__logo">
<?php if (!empty($pdfMode)): ?>
  <img src="<?= e(BASE_DIR . '/assets/img/logo-pdf.jpg') ?>" alt="BizFlow, Know Your Money. Grow Your Business." />
<?php else: ?>
  <img class="brand__logo--on-light" src="<?= e(asset('assets/img/logo-full.png')) ?>" width="230" height="57" alt="BizFlow, Know Your Money. Grow Your Business." />
  <img class="brand__logo--on-dark" src="<?= e(asset('assets/img/logo-full-light.png')) ?>" loading="lazy" width="230" height="57" alt="BizFlow, Know Your Money. Grow Your Business." />
<?php endif; ?>
</div>
