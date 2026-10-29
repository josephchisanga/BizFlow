<?php

declare(strict_types=1);

namespace App;

use App\Models\Transaction;

/**
 * Draws the Financial Statement PDF directly with Dompdf's PDF writer.
 * Laying out a long statement as HTML takes Dompdf about half a second per
 * page; drawing it line by line takes a fraction of a second for any length,
 * so the download starts straight away. It shows the same content as the
 * Statement tab (views/reports/statement-doc.php).
 */
final class StatementPdf
{
    // A4 in points, with about 13 mm margins.
    private const W = 595.28;
    private const H = 841.89;
    private const L = 37.0;
    private const R = 558.28;
    private const TOP = 40.0;
    private const BOTTOM = 790.0;
    private const PAD = 4.0;

    private const INK = [0.106, 0.102, 0.090];
    private const MUTED = [0.396, 0.373, 0.329];
    private const HEAD_INK = [0.239, 0.227, 0.200];
    private const SHADE = [0.929, 0.910, 0.867];
    private const RULE = [0.867, 0.835, 0.776];
    private const INCOME = [0.165, 0.435, 0.282];
    private const EXPENSE = [0.706, 0.216, 0.165];

    /** Column [title, width, right-aligned]. Widths add up to the page width inside the margins. */
    private const COLS = [
        ['Date', 70.0, false],
        ['Description', 179.28, false],
        ['Money in', 70.0, true],
        ['Money out', 70.0, true],
        ['Charge', 54.0, true],
        ['Balance', 78.0, true],
    ];

    private \Dompdf\Adapter\CPDF $c;
    private string $font;
    private string $bold;
    private float $y = self::TOP;

    public function __construct(private \Dompdf\Dompdf $dompdf)
    {
        $this->c = new \Dompdf\Adapter\CPDF('a4', 'portrait', $dompdf);
        $metrics = $dompdf->getFontMetrics();
        $this->font = (string) $metrics->getFont('helvetica', 'normal');
        $this->bold = (string) $metrics->getFont('helvetica', 'bold');
    }

    /** The finished PDF file as a string. Expects the Statement tab's data. */
    public function build(array $d): string
    {
        $this->c->add_info('Title', 'Statement, ' . $d['periodLabel']);
        $this->head($d);
        $this->ledger($d);
        $this->summary($d);
        $this->disclaimer();

        Pdf::footer($this->c, $this->dompdf, 'Statement, ' . $d['periodLabel']);
        return (string) $this->c->output();
    }

    private function head(array $d): void
    {
        $title = 'BizFlow MOBILE MONEY FINANCIAL STATEMENT';
        $this->c->text((self::W - $this->c->get_text_width($title, $this->bold, 13)) / 2, $this->y, $title, $this->bold, 13, self::INK);
        $this->y += 26;

        $logo = BASE_DIR . '/assets/img/logo-pdf.jpg';
        if (is_file($logo)) {
            $this->c->image($logo, self::L, $this->y, 153, 38);   // 767 x 190 logo at 38 pt high
            $this->y += 46;
        }

        $rows = [
            'Customer Name:' => $d['user']['name'],
            'Email Address:' => $d['user']['email'],
            'Statement Period:' => $d['periodLabel'],
            'Request Date:' => date('j M Y'),
        ];
        foreach ($rows as $label => $value) {
            $this->c->text(self::L, $this->y, $label, $this->bold, 8.5, self::MUTED);
            $this->c->text(self::L + 92, $this->y, (string) $value, $this->bold, 8.5, self::INK);
            $this->y += 12.5;
        }
        $this->y += 4;
        $this->c->line(self::L, $this->y, self::R, $this->y, self::INK, 1.5);
        $this->y += 10;
    }

    private function ledger(array $d): void
    {
        $this->tableHead();

        $balance = (float) $d['opening'];
        $this->row([$d['from'] ? date('j M Y', strtotime($d['from'])) : '', 'Opening balance', '', '', '', money($balance)],
            null, [], true, self::SHADE);

        if (empty($d['ledger'])) {
            $this->row(['', 'No transactions in this period.', '', '', '', ''], null, [], false, null);
        }
        foreach ($d['ledger'] as $t) {
            $in  = $t['type'] === 'income' ? (float) $t['amount'] : 0.0;
            $out = $t['type'] === 'expense' ? (float) $t['amount'] : 0.0;
            $charge = (float) $t['fee'];
            $balance += $in - $out - $charge;
            $desc = Transaction::label($t['category']);
            if (!empty($t['provider'])) {
                $desc .= ' (' . $t['provider'] . ')';
            }
            // Owner money and own transfers are on the statement but not in profit.
            if (in_array($t['scope'] ?? 'business', ['owner', 'transfer'], true)) {
                $desc .= ' - ' . Transaction::SCOPE_LABELS[$t['scope']];
            }
            $extra = trim(($t['reference'] ? 'Ref ' . $t['reference'] : '') . ' ' . ($t['note'] ?? ''));
            $this->row([
                date('j M Y', strtotime($t['occurred_on'])),
                $desc,
                $in > 0 ? money($in) : '',
                $out > 0 ? money($out) : '',
                $charge > 0 ? money($charge) : '',
                money($balance),
            ], $extra !== '' ? $extra : null, [2 => self::INCOME, 3 => self::EXPENSE, 4 => self::EXPENSE], false, null);
        }

        $closingDate = $d['to'] ? date('j M Y', strtotime($d['to'])) : date('j M Y');
        $this->ensure(22);
        $this->c->line(self::L, $this->y, self::R, $this->y, self::INK, 1.5);
        $this->row([$closingDate, 'Closing balance', '', '', '', money((float) $d['closing'])], null, [], true, self::SHADE);
    }

    private function summary(array $d): void
    {
        $tot = $d['totals'];
        $net = (float) $tot['net'];
        $items = [
            ['Total money in', money($tot['income']), self::INCOME, 9.5],
            ['Total money out', money($tot['expense']), self::EXPENSE, 9.5],
            ['Total network fees', money($tot['fees']), self::EXPENSE, 9.5],
            ['of which levy', money((float) $tot['levy']), self::INK, 9.5],
            ['Money left after costs', ($net >= 0 ? '+ ' : '- ') . money(abs($net)), $net >= 0 ? self::INCOME : self::EXPENSE, 9.5],
            ['Closing balance', money((float) $d['closing']), self::INK, 11],
        ];
        $this->ensure(44);
        $this->y += 10;
        $this->c->line(self::L, $this->y, self::R, $this->y, self::RULE, 0.75);
        $this->y += 8;
        $colW = (self::R - self::L) / count($items);
        foreach ($items as $i => [$label, $value, $color, $size]) {
            $right = self::L + $colW * ($i + 1);
            $this->c->text($right - $this->c->get_text_width($label, $this->font, 7.5), $this->y, $label, $this->font, 7.5, self::MUTED);
            $this->c->text($right - $this->c->get_text_width($value, $this->bold, $size), $this->y + 11, $value, $this->bold, $size, $color);
        }
        $this->y += 30;
    }

    private function disclaimer(): void
    {
        $text = "Disclaimer: This statement shows the business's money, including owner money and transfers between "
            . "your own wallets; personal transactions are excluded. "
            . MobileMoneyCharges::feeNote() . " This document may contain personal information and must be handled in "
            . "line with the Data Protection Act.";
        $lines = $this->wrap($text, $this->font, 7.5, self::R - self::L);
        $this->ensure(14 + count($lines) * 10);
        $this->y += 6;
        $this->c->line(self::L, $this->y, self::R, $this->y, self::RULE, 0.75);
        $this->y += 8;
        foreach ($lines as $i => $line) {
            if ($i === 0) {   // "Disclaimer:" in bold, like the screen
                $this->c->text(self::L, $this->y, 'Disclaimer:', $this->bold, 7.5, self::MUTED);
                $line = substr($line, strlen('Disclaimer:'));
                $this->c->text(self::L + $this->c->get_text_width('Disclaimer:', $this->bold, 7.5), $this->y, $line, $this->font, 7.5, self::MUTED);
            } else {
                $this->c->text(self::L, $this->y, $line, $this->font, 7.5, self::MUTED);
            }
            $this->y += 10;
        }
    }

    /** The grey column-title row (repeated at the top of every page). */
    private function tableHead(): void
    {
        $h = 16.0;
        $this->c->filled_rectangle(self::L, $this->y, self::R - self::L, $h, self::SHADE);
        $x = self::L;
        foreach (self::COLS as [$title, $w, $right]) {
            $t = strtoupper($title);
            $tx = $right ? $x + $w - self::PAD - $this->c->get_text_width($t, $this->bold, 7) : $x + self::PAD;
            $this->c->text($tx, $this->y + 4.5, $t, $this->bold, 7, self::HEAD_INK);
            $x += $w;
        }
        $this->y += $h;
    }

    /**
     * One table row. $note is the small grey line under the description;
     * $colors maps a column to its text colour; $strong makes the
     * description and balance bold.
     */
    private function row(array $cells, ?string $note, array $colors, bool $strong, ?array $shade): void
    {
        $descW = self::COLS[1][1] - 2 * self::PAD;
        $descLines = $this->wrap($cells[1], $strong ? $this->bold : $this->font, 8.5, $descW);
        $noteLines = $note !== null ? $this->wrap($note, $this->font, 7, $descW) : [];
        $h = 2 * self::PAD + count($descLines) * 11 + count($noteLines) * 9;

        if ($this->ensure($h)) {
            $this->tableHead();
        }
        if ($shade !== null) {
            $this->c->filled_rectangle(self::L, $this->y, self::R - self::L, $h, $shade);
        }

        $x = self::L;
        foreach (self::COLS as $i => [, $w, $right]) {
            $font = ($strong && ($i === 1 || $i === 5)) ? $this->bold : $this->font;
            $color = $colors[$i] ?? self::INK;
            if ($i === 1) {
                $ty = $this->y + self::PAD;
                foreach ($descLines as $line) {
                    $this->c->text($x + self::PAD, $ty, $line, $font, 8.5, $color);
                    $ty += 11;
                }
                foreach ($noteLines as $line) {
                    $this->c->text($x + self::PAD, $ty, $line, $this->font, 7, self::MUTED);
                    $ty += 9;
                }
            } elseif ($cells[$i] !== '') {
                $tx = $right ? $x + $w - self::PAD - $this->c->get_text_width($cells[$i], $font, 8.5) : $x + self::PAD;
                $this->c->text($tx, $this->y + self::PAD, $cells[$i], $font, 8.5, $color);
            }
            $x += $w;
        }
        $this->y += $h;
        $this->c->line(self::L, $this->y, self::R, $this->y, self::RULE, 0.5);
    }

    /** Start a new page when $h more points will not fit. Returns true if it did. */
    private function ensure(float $h): bool
    {
        if ($this->y + $h <= self::BOTTOM) {
            return false;
        }
        $this->c->new_page();
        $this->y = self::TOP;
        return true;
    }

    /** Split text into lines no wider than $max points. */
    private function wrap(string $text, string $font, float $size, float $max): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->c->get_text_width($try, $font, $size) > $max) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines ?: [''];
    }
}
