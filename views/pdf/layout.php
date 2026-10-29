<?php
/** Page wrapper for the PDF downloads (rendered by Dompdf, not a browser).
 *  Expects $docFile (the document to include) and $docTitle. Styles are plain
 *  tables and blocks, which Dompdf supports well. Page numbers are added by
 *  App\Pdf after the pages are laid out. */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title><?= e($docTitle) ?></title>
<style>
  @page { margin: 14mm 13mm 16mm; }
  body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #1b1a17; line-height: 1.35; }
  .brand__logo--on-dark, .no-print { display: none; }

  .statement__head { border-bottom: 2px solid #1b1a17; padding-bottom: 8px; margin-bottom: 10px; }
  .statement__title { text-align: center; font-size: 13pt; letter-spacing: 1px; margin: 0 0 8px; }
  .statement__logo img { height: 38px; width: auto; }
  .statement__customer { display: table; margin: 8px 0 0; }
  .statement__customer div { display: table-row; }
  .statement__customer dt, .statement__customer dd { display: table-cell; padding: 1px 0; margin: 0; font-size: 8.5pt; }
  .statement__customer dt { color: #655f54; font-weight: bold; width: 32mm; }
  .statement__customer dd { font-weight: bold; }

  .statement-table { width: 100%; border-collapse: collapse; margin: 0; }
  .statement-table thead { display: table-header-group; }
  .statement-table th, .statement-table td { padding: 4px 5px; border-bottom: 1px solid #ddd5c6; text-align: left; vertical-align: top; }
  .statement-table thead th { background: #ede8dd; color: #3d3a33; font-size: 7.5pt; text-transform: uppercase; }
  .statement-row--opening td, .statement-row--closing td { background: #ede8dd; }
  .statement-row--closing td { border-top: 2px solid #1b1a17; }
  .statement-empty { text-align: center; color: #655f54; }
  .statement-note { display: block; color: #655f54; font-size: 7.5pt; }
  .ta-right { text-align: right !important; }
  .nowrap { white-space: nowrap; }
  .muted { color: #655f54; }
  .is-income { color: #2a6f48; }
  .is-expense { color: #b4372a; }

  .statement-summary { display: table; width: 100%; margin-top: 10px; padding-top: 8px; border-top: 1px solid #ddd5c6; }
  .statement-summary__item { display: table-cell; text-align: right; padding-left: 8px; }
  .statement-summary__item span { display: block; font-size: 7.5pt; color: #655f54; }
  .statement-summary__item strong { font-size: 9.5pt; }
  .statement-summary__item--balance strong { font-size: 11pt; color: #1b1a17; }

  .statement__legal { margin-top: 12px; padding-top: 8px; border-top: 1px solid #ddd5c6; page-break-inside: avoid; }
  .statement__disclaimer { color: #655f54; font-size: 7.5pt; line-height: 1.45; margin: 0; }

  .pl-result { margin: 0 0 10px; padding: 8px 10px; border: 1px solid #ddd5c6; background: #ede8dd; font-size: 9.5pt; }
  .pl-result strong { display: block; font-size: 15pt; }
  .pl-result--profit { border-left: 4px solid #2a6f48; }
  .pl-result--profit strong { color: #2a6f48; }
  .pl-result--loss { border-left: 4px solid #b4372a; }
  .pl-result--loss strong { color: #b4372a; }
  .pl-section td { font-weight: bold; background: #ede8dd; }
  .pl-indent { padding-left: 16px !important; }
  .pl-total td { font-weight: bold; border-top: 1px solid #c9c1b1; }
  .pl-grand td { font-weight: bold; font-size: 10pt; border-top: 2px solid #1b1a17; border-bottom: 2px solid #1b1a17; }
  .pl-subtitle { margin: 14px 0 5px; font-size: 10pt; page-break-after: avoid; }
  .pl-current td { background: #e3eee5; }
  .pl-average { margin: 6px 0 0; font-size: 8.5pt; color: #3d3a33; }
</style>
</head>
<body>
<?php include $docFile; ?>
</body>
</html>
