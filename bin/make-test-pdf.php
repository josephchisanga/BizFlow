<?php
// Dev helper: generate a minimal text-based PDF resembling a mobile-money
// statement, to test the browser PDF reader. Usage: php bin/make-test-pdf.php out.pdf
declare(strict_types=1);

$lines = [
    'MTN MoMo Statement - Grace Groceries',
    'Date         Description                    Amount',
    '01/09/2026   Deposit received from customer  3,000.00',
    '03/09/2026   Withdrawal cash out (Airtel)    2,000.00',
    '04/09/2026   Send money to supplier (MTN)    800.00',
    '05/09/2026   Airtime purchase MTN            50.00',
    'Closing balance                              1150.00',
];

$content = "BT /F1 11 Tf 40 750 Td 14 TL\n";
foreach ($lines as $i => $ln) {
    $ln = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ln);
    $content .= ($i === 0 ? "($ln) Tj\n" : "T* ($ln) Tj\n");
}
$content .= 'ET';

$o = [
    1 => '<</Type/Catalog/Pages 2 0 R>>',
    2 => '<</Type/Pages/Kids[3 0 R]/Count 1>>',
    3 => '<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
    4 => "<</Length " . strlen($content) . ">>\nstream\n$content\nendstream",
    5 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>',
];

$pdf = "%PDF-1.4\n";
$off = [];
for ($i = 1; $i <= 5; $i++) {
    $off[$i] = strlen($pdf);
    $pdf .= "$i 0 obj\n{$o[$i]}\nendobj\n";
}
$xs = strlen($pdf);
$pdf .= "xref\n0 6\n0000000000 65535 f \n";
for ($i = 1; $i <= 5; $i++) {
    $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
}
$pdf .= "trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n$xs\n%%EOF";

file_put_contents($argv[1] ?? 'test-statement.pdf', $pdf);
echo 'wrote ' . strlen($pdf) . " bytes\n";
