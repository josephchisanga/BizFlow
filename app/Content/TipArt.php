<?php
declare(strict_types=1);

namespace App\Content;

/**
 * One drawn picture per marketing tip and posting step, so each card shows
 * what its tip is about (a loyalty card with stamps, a receipt, a price
 * board...) instead of a general icon. Inline SVG on a 48 x 48 grid, drawn
 * in the app's green with orange highlights; no files to download.
 *
 * Fill classes (styled in styles.css under .mk-art): w = card white,
 * s = soft orange, a = orange, g = soft green, ok = green, inv = white line,
 * invf = white fill, rib = ribbon.
 */
final class TipArt
{
    private const ART = [
        // 1. Say thank you every time: a shopping bag and a bubble with a heart.
        'tip-1' => '<path class="w" d="M6 26h16l-1.5 16h-13z"/><path d="M10 26v-3a4 4 0 0 1 8 0v3"/>'
            . '<path class="w" d="M24 6h16a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4h-8l-6 5v-5h-2a4 4 0 0 1-4-4V10a4 4 0 0 1 4-4z"/>'
            . '<path class="a" d="M32 20.5s-5.5-3.2-5.5-6.6a2.8 2.8 0 0 1 5.5-.9 2.8 2.8 0 0 1 5.5.9c0 3.4-5.5 6.6-5.5 6.6z"/>',
        // 2. Loyalty habit: a stamp card, seven stamps done, the 10th is a star.
        'tip-2' => '<rect class="w" x="4" y="11" width="40" height="26" rx="3"/>'
            . '<path class="s" d="M4 14a3 3 0 0 1 3-3h34a3 3 0 0 1 3 3v2H4z"/>'
            . '<circle class="a" cx="11" cy="23" r="2.4"/><circle class="a" cx="17.5" cy="23" r="2.4"/><circle class="a" cx="24" cy="23" r="2.4"/>'
            . '<circle class="a" cx="30.5" cy="23" r="2.4"/><circle class="a" cx="37" cy="23" r="2.4"/>'
            . '<circle class="a" cx="11" cy="31" r="2.4"/><circle class="a" cx="17.5" cy="31" r="2.4"/>'
            . '<circle cx="24" cy="31" r="2.4"/><circle cx="30.5" cy="31" r="2.4"/>'
            . '<path class="a" d="M37 27.8l.82 2.07 2.22.14-1.71 1.42.55 2.16L37 32.4l-1.88 1.19.55-2.16-1.71-1.42 2.22-.14z"/>',
        // 3. Remember customers by name: a customer, a "hello" bubble and a name tag.
        'tip-3' => '<circle class="w" cx="18" cy="16" r="7"/><path class="w" d="M5 42a13 13 0 0 1 26 0z"/>'
            . '<rect class="s" x="19" y="33" width="8" height="5" rx="1"/>'
            . '<path class="w" d="M30 6h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3h-6l-4 4v-4h-2a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3z"/>'
            . '<path d="M31 11h10M31 15h6"/>',
        // 4. Tell a friend: one customer passes the word on to another.
        'tip-4' => '<circle class="w" cx="12" cy="22" r="5"/><path class="w" d="M3 42a9 9 0 0 1 18 0z"/>'
            . '<circle class="w" cx="36" cy="22" r="5"/><path class="w" d="M27 42a9 9 0 0 1 18 0z"/>'
            . '<path d="M15 14q9-9 18 0M33 14l-4.5-.5M33 14l.5-4.5"/>'
            . '<path class="a" d="M24 1.9l.65 1.71 1.82.09-1.42 1.14.48 1.76L24 5.6l-1.53 1-.48-1.76-1.42-1.14 1.82-.09z"/>',
        // 5. WhatsApp Status: a phone with a status ring around fresh stock.
        'tip-5' => '<rect class="w" x="13" y="3" width="22" height="42" rx="4"/><path d="M21 7h6"/>'
            . '<circle cx="24" cy="21" r="8" stroke-dasharray="10.6 2"/>'
            . '<circle class="a" cx="24" cy="22" r="4.5"/><path d="M22.5 17.5q1.5 1.5 3 0"/>'
            . '<path d="M18 34h12M20 38h8"/>',
        // 6. Post where customers are: a post shared with a group of people.
        'tip-6' => '<path class="w" d="M14 3h20a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-7l-3 3-3-3h-7a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3z"/>'
            . '<rect class="s" x="16.5" y="6" width="15" height="12" rx="1"/><path d="M17.5 17l4-4 3 3 2-2 4 3"/><circle class="a" cx="27" cy="9.5" r="1.5"/>'
            . '<circle class="w" cx="10" cy="32" r="4"/><path class="w" d="M3 45a7 7 0 0 1 14 0z"/>'
            . '<circle class="w" cx="38" cy="32" r="4"/><path class="w" d="M31 45a7 7 0 0 1 14 0z"/>'
            . '<circle class="w" cx="24" cy="30" r="4.5"/><path class="w" d="M16 45a8 8 0 0 1 16 0z"/>',
        // 7. Round prices: a price tag reading K10 beside a coin.
        'tip-7' => '<path class="w" d="M6 14h22l10 10-10 10H6a2 2 0 0 1-2-2V16a2 2 0 0 1 2-2z"/><circle cx="29.5" cy="24" r="2"/>'
            . '<text x="15.5" y="27.6" text-anchor="middle" font-size="10">K10</text>'
            . '<circle class="a" cx="39" cy="40" r="5.5"/><text class="t-inv" x="39" y="42.4" text-anchor="middle" font-size="6.5">K</text>',
        // 8. Bundle slow stock: three items tied together with a ribbon and bow.
        'tip-8' => '<circle class="a" cx="13" cy="33" r="8"/><path d="M11 25.5q2-2.5 4 0"/>'
            . '<rect class="w" x="22.5" y="12" width="4" height="6" rx="1"/><rect class="w" x="20" y="17" width="9" height="25" rx="2"/>'
            . '<rect class="s" x="30" y="24" width="13" height="18" rx="1.5"/>'
            . '<path class="rib" d="M5 34h39" stroke-width="2.6"/>'
            . '<path class="a" d="M24.5 11c-4-4.5-8.5-1-4 2zM24.5 11c4-4.5 8.5-1 4 2z"/>',
        // 9. Discount for buying more: a stack of goods with a % badge.
        'tip-9' => '<rect class="s" x="6" y="28" width="14" height="14" rx="1.5"/><rect class="s" x="20" y="28" width="14" height="14" rx="1.5"/>'
            . '<rect class="s" x="13" y="14" width="14" height="14" rx="1.5"/><path d="M13 35h7M27 35h7M20 21h7"/>'
            . '<circle class="a" cx="37" cy="13" r="8"/><path class="inv" d="M40 10l-6 6"/>'
            . '<circle class="invf" cx="34.4" cy="10.4" r="1.5"/><circle class="invf" cx="39.6" cy="15.6" r="1.5"/>',
        // 10. Give a receipt: a handwritten receipt with a pen.
        'tip-10' => '<path class="w" d="M11 4h26v38l-3.25-2.5L30.5 42l-3.25-2.5L24 42l-3.25-2.5L17.5 42l-3.25-2.5L11 42z"/>'
            . '<path d="M16 11h16M16 17h10M16 23h12M16 30h16"/><path d="M16 35h6M26 35h6" stroke-width="2.4"/>'
            . '<path class="a" d="M34 29l8.5-8.5 3 3L37 32l-4 1z"/>',
        // 11. Consistent prices: a price board on a stand, one price per item.
        'tip-11' => '<path d="M14 31l-4 13M34 31l4 13M24 31v6"/><rect class="w" x="7" y="5" width="34" height="26" rx="2"/>'
            . '<path d="M12 12h12M12 18h12M12 24h12"/>'
            . '<rect class="a" x="29" y="10" width="8" height="4" rx="1"/><rect class="a" x="29" y="16" width="8" height="4" rx="1"/><rect class="a" x="29" y="22" width="8" height="4" rx="1"/>',
        // 12. Mobile money number: a hanging sign with a phone and the number.
        'tip-12' => '<path d="M12 12l4-8h16l4 8"/><rect class="w" x="5" y="12" width="38" height="20" rx="2"/>'
            . '<rect class="s" x="9" y="16" width="8" height="12" rx="1.5"/><path d="M12 25.5h2"/>'
            . '<text x="30" y="24.2" text-anchor="middle" font-size="5.6">097 000</text>'
            . '<circle class="a" cx="24" cy="40" r="5"/><text class="t-inv" x="24" y="42.3" text-anchor="middle" font-size="6.5">K</text>',
        // 13. Busy days: a calendar with the busy days marked and stock ready.
        'tip-13' => '<rect class="w" x="4" y="8" width="30" height="28" rx="3"/><path class="s" d="M4 11a3 3 0 0 1 3-3h24a3 3 0 0 1 3 3v4H4z"/>'
            . '<path d="M11 5v6M27 5v6"/>'
            . '<rect class="g" x="8" y="19" width="4" height="4" rx="1"/><rect class="g" x="15" y="19" width="4" height="4" rx="1"/><rect class="g" x="22" y="19" width="4" height="4" rx="1"/><rect class="a" x="29" y="19" width="4" height="4" rx="1" stroke="none"/>'
            . '<rect class="g" x="8" y="27" width="4" height="4" rx="1"/><rect class="g" x="15" y="27" width="4" height="4" rx="1"/><rect class="a" x="22" y="27" width="4" height="4" rx="1" stroke="none"/>'
            . '<rect class="s" x="34" y="31" width="11" height="11" rx="1"/><rect class="s" x="36" y="21" width="9" height="10" rx="1"/>',
        // 14. Promotions around local events: a market stall under bunting.
        'tip-14' => '<path d="M3 8q21 8 42 0"/>'
            . '<path class="a" d="M7 9.6L13 10.8 10 16.5z"/><path class="s" d="M14.5 11.2L20.5 11.9 17.5 17.5z"/><path class="a" d="M21 12L27 12 24 18z"/>'
            . '<path class="s" d="M27.5 11.9L33.5 11.2 30.5 17.5z"/><path class="a" d="M35 10.8L41 9.6 38 16.5z"/>'
            . '<path class="w" d="M8 24h32l-3 6H11z"/><path d="M12 30v14M36 30v14M10 38h28"/>'
            . '<circle class="a" cx="17" cy="35.4" r="2.4"/><circle class="a" cx="22.5" cy="35.4" r="2.4"/><circle class="s" cx="28" cy="35.4" r="2.4"/>',
        // 15. Set aside savings: coins going into a savings tin, growing.
        'tip-15' => '<circle class="a" cx="22" cy="5" r="3.5"/>'
            . '<path class="w" d="M12 16h20v24a4 4 0 0 1-4 4H16a4 4 0 0 1-4-4z"/><rect class="s" x="10" y="11" width="24" height="5" rx="1.5"/>'
            . '<path d="M18 13.5h8" stroke-width="2.2"/>'
            . '<circle class="a" cx="17.5" cy="38" r="3.5"/><circle class="a" cx="26.5" cy="38" r="3.5"/><circle class="a" cx="22" cy="31.5" r="3.5"/>'
            . '<path d="M40 38V14M35 19l5-5 5 5"/>',
        // 16. Tidy stall: a striped awning over neatly stacked produce.
        'tip-16' => '<path class="w" d="M4 14l4-8h32l4 8z"/><path d="M15 6l-2 8M24 6v8M33 6l2 8"/>'
            . '<path class="s" d="M4 14a5 5 0 0 0 10 0 5 5 0 0 0 10 0 5 5 0 0 0 10 0 5 5 0 0 0 10 0z"/>'
            . '<path d="M7 19v25M41 19v25"/><rect class="w" x="5" y="34" width="38" height="10" rx="1"/>'
            . '<circle class="a" cx="15" cy="31" r="3"/><circle class="a" cx="21" cy="31" r="3"/><circle class="a" cx="27" cy="31" r="3"/><circle class="a" cx="33" cy="31" r="3"/>'
            . '<circle class="a" cx="18" cy="25.8" r="3"/><circle class="a" cx="24" cy="25.8" r="3"/><circle class="a" cx="30" cy="25.8" r="3"/>'
            . '<circle class="a" cx="21" cy="20.6" r="3"/><circle class="a" cx="27" cy="20.6" r="3"/>',
        // 17. Respond quickly: a read message and a stopwatch.
        'tip-17' => '<path class="w" d="M8 8h26a4 4 0 0 1 4 4v14a4 4 0 0 1-4 4H18l-7 6v-6H8a4 4 0 0 1-4-4V12a4 4 0 0 1 4-4z"/>'
            . '<path d="M10 15h18M10 21h11"/><path class="okl" d="M21 25.5l2 2 4.5-4.5M25 27.5l4.5-4.5"/>'
            . '<path d="M35 26h4M37 26v2"/><circle class="a" cx="37" cy="36" r="8"/><path class="inv" d="M37 32v4l3 2"/>',
        // 18. Complaints: a worried message answered with a fix.
        'tip-18' => '<path class="s" d="M6 5h20a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H14l-6 5v-5H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3z"/>'
            . '<path d="M16 9v5.5" stroke-width="2.2"/><circle cx="16" cy="17.6" r=".9" class="dot"/>'
            . '<path class="w" d="M22 24h20a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3h-2v5l-6-5H22a3 3 0 0 1-3-3V27a3 3 0 0 1 3-3z"/>'
            . '<path class="okl" d="M26 32l4 4 8-8" stroke-width="2.2"/>',

        // Posting step 1. A clear, bright photo: a camera in daylight.
        'post-1' => '<circle class="a" cx="37" cy="10" r="4"/><path d="M37 2v2M29 10h2M43 10h2M31.3 4.3l1.4 1.4M42.7 4.3l-1.4 1.4"/>'
            . '<path class="w" d="M5 22a3 3 0 0 1 3-3h5l3-4h10l3 4h5a3 3 0 0 1 3 3v17a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3z"/>'
            . '<circle class="s" cx="21.5" cy="30" r="7"/><circle cx="21.5" cy="30" r="3.5"/><path d="M31 24h3"/>',
        // 2. Show the price: a product photo with a price tag on it.
        'post-2' => '<rect class="w" x="4" y="6" width="32" height="26" rx="2"/><path class="g" d="M8 28l7-8 5 5 4-4 7 7z"/><circle class="s" cx="13" cy="13" r="2.5"/>'
            . '<path class="a" d="M24 28h15l6 6-6 6H24a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2z"/><circle class="invf" cx="40" cy="34" r="1.2"/>'
            . '<text class="t-inv" x="30.5" y="36.6" text-anchor="middle" font-size="7">K10</text>',
        // 3. What is in stock today: a full crate with a green tick.
        'post-3' => '<circle class="a" cx="12" cy="19" r="4"/><circle class="s" cx="20" cy="18" r="4.5"/><circle class="a" cx="28" cy="19" r="4"/>'
            . '<rect class="w" x="5" y="22" width="30" height="20" rx="2"/><path d="M5 29h30M5 35h30"/>'
            . '<circle class="ok" cx="37" cy="14" r="7"/><path class="inv" d="M33.5 14l2.5 2.5 5-5"/>',
        // 4. Reply within an hour: a clock and a reply being typed.
        'post-4' => '<circle class="w" cx="20" cy="24" r="15"/><path d="M20 15v9l6 4M20 11v1.5M20 35.5V37M7 24h1.5M31.5 24H33"/>'
            . '<path class="a" d="M30 30h12a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-1v4l-5-4h-6a3 3 0 0 1-3-3v-6a3 3 0 0 1 3-3z"/>'
            . '<circle class="invf" cx="32.5" cy="36" r="1.2"/><circle class="invf" cx="36" cy="36" r="1.2"/><circle class="invf" cx="39.5" cy="36" r="1.2"/>',
        // 5. Post when people are on their phones: morning sun, evening moon.
        'post-5' => '<circle class="a" cx="8" cy="12" r="4"/><path d="M8 4v2M8 18v2M0.5 12h1.5"/>'
            . '<path class="s" d="M46 33a6 6 0 1 1-6.5-9 4.6 4.6 0 0 0 6.5 9z"/>'
            . '<rect class="w" x="14" y="6" width="16" height="36" rx="3"/><circle cx="22" cy="21" r="5"/><path d="M22 18.5V21l2 1.5M20 37h4"/>',
        // 6. Tell people how to buy: where to find you and how to pay.
        'post-6' => '<path class="a" d="M16 44S5 32 5 23a11 11 0 0 1 22 0c0 9-11 21-11 21z"/><circle class="w" cx="16" cy="22" r="4"/>'
            . '<rect class="w" x="28" y="12" width="16" height="30" rx="3"/><circle class="s" cx="36" cy="25" r="5"/>'
            . '<text x="36" y="27.6" text-anchor="middle" font-size="7">K</text><path d="M34 37h4"/>',
    ];

    /** The picture for 'tip-<id>' or 'post-<n>' (1-based), as inline SVG, or '' if none. */
    public static function svg(string $key): string
    {
        $inner = self::ART[$key] ?? '';
        if ($inner === '') {
            return '';
        }
        return '<svg class="mk-art" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.6" '
            . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }
}
