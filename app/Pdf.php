<?php

declare(strict_types=1);

namespace App;

/**
 * Turns a Reports document into a PDF file that downloads straight away.
 * Uses Dompdf (pure PHP, kept in app/vendor/dompdf), so the server needs
 * nothing besides PHP with its standard DOM and mbstring add-ons. When those
 * are missing, the Reports page keeps the browser's Print / Save PDF instead.
 */
final class Pdf
{
    private const AUTOLOAD = BASE_DIR . '/app/vendor/dompdf/autoload.inc.php';

    /** True when this server can make PDFs (otherwise the page offers Print instead). */
    public static function available(): bool
    {
        return extension_loaded('dom') && extension_loaded('mbstring') && is_file(self::AUTOLOAD);
    }

    /**
     * Make a PDF and send it as a download named "BizFlow-<$name>-<$periodLabel>.pdf".
     * $doc is a view (views/<$doc>.php) laid out as HTML, or a function that
     * draws the PDF itself (given a Dompdf set up with the same options).
     * If the PDF cannot be made, go back to $backPath with the print screen
     * opening instead.
     */
    public static function download(string|\Closure $doc, array $data, string $name, string $periodLabel, string $backPath): void
    {
        $title = $name . ', ' . $periodLabel;
        try {
            if (!self::available()) {
                throw new \RuntimeException('PDF add-ons not available');
            }
            require_once self::AUTOLOAD;

            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bizflow-pdf';
            if (!is_dir($tmp)) {
                @mkdir($tmp, 0700, true);
            }
            $options = new \Dompdf\Options();
            $options->set('defaultFont', 'Helvetica');
            $options->set('isRemoteEnabled', false);          // never fetch anything from the internet
            $options->set('isPhpEnabled', false);
            $options->set('chroot', [BASE_DIR . '/assets/img']); // only the logo may be read from disk
            $options->set('tempDir', $tmp);
            $options->set('fontCache', $tmp);

            $dompdf = new \Dompdf\Dompdf($options);
            if ($doc instanceof \Closure) {
                $pdf = (string) $doc($dompdf);
            } else {
                $dompdf->loadHtml(self::render($doc, $data + ['pdfMode' => true, 'docTitle' => $title]), 'UTF-8');
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                self::footer($dompdf->getCanvas(), $dompdf, $title);
                $pdf = (string) $dompdf->output();
            }
        } catch (\Throwable $e) {
            error_log('BizFlow PDF failed: ' . $e->getMessage());
            flash('error', 'The PDF could not be made right now, so the print screen has opened instead. Choose "Save as PDF" there.');
            redirect($backPath . (str_contains($backPath, '?') ? '&' : '?') . 'print=1');
            return;
        }

        $file = 'BizFlow-' . self::slug($name) . '-' . self::slug($periodLabel) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Cache-Control: private, no-store');   // personal financial data: never keep a copy
        echo $pdf;
    }

    /** "BizFlow · <title> · Page x of y" at the bottom right of every page (no web address). */
    public static function footer(\Dompdf\Canvas $canvas, \Dompdf\Dompdf $dompdf, string $title): void
    {
        $font = (string) $dompdf->getFontMetrics()->getFont('helvetica', 'normal');
        $text = 'BizFlow · ' . $title . ' · Page {PAGE_NUM} of {PAGE_COUNT}';
        $width = $canvas->get_text_width(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '00', $text), $font, 7);
        $canvas->page_text($canvas->get_width() - 37 - $width, $canvas->get_height() - 30, $text, $font, 7, [0.396, 0.373, 0.329]);
    }

    /** The PDF page wrapper with the document inside, as HTML. */
    private static function render(string $doc, array $data): string
    {
        $docFile = BASE_DIR . '/views/' . $doc . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        require BASE_DIR . '/views/pdf/layout.php';
        return (string) ob_get_clean();
    }

    /** "1 Oct 2026 – 5 Oct 2026" → "1-Oct-2026-to-5-Oct-2026". */
    private static function slug(string $text): string
    {
        $text = str_replace(['–', '&'], [' to ', ' and '], $text);
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-');
    }
}
