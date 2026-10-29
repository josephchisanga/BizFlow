<?php

declare(strict_types=1);

namespace App\Content;

/**
 * Marketing guidance, a curated content bank of short, practical tips for small
 * traders, grouped into categories and shown as cards.
 *
 * This is reference content (identical for every user), so it lives in code, not
 * the database. Nothing here is generated at runtime: no AI, no external API.
 * Each tip's card shows its own drawing (App\Content\TipArt), or a photo from
 * assets/marketing-photos/ when one is added (the alt text describes it).
 *
 * Tone: short sentences, no jargon, speak directly to "you", lead with the
 * benefit, 2-3 sentences per tip.
 */
final class MarketingGuide
{
    /** Ordered category list (used for the filter bar). */
    public static function categories(): array
    {
        return [
            'Keeping customers coming back',
            'Getting new customers',
            'Pricing and offers',
            'Building trust',
            'Timing and planning',
            'Your reputation',
        ];
    }

    /**
     * The tip bank. Each: id, category, title, body, try (one thing to do
     * today), alt (describes the tip's photo, if one is added).
     * @return array<int, array<string, mixed>>
     */
    public static function tips(): array
    {
        return [
            // Keeping customers coming back
            [
                'id' => 1, 'category' => 'Keeping customers coming back',
                'title' => 'Say thank you every time',
                'body' => 'A quick "thank you, come again" costs nothing and makes people remember your shop over the next one.',
                'try' => 'Thank every customer today, and add "come again".',
                'alt' => 'A heart, showing appreciation for customers',
            ],
            [
                'id' => 2, 'category' => 'Keeping customers coming back',
                'title' => 'Start a simple loyalty habit',
                'body' => 'Every 10th purchase free, or a small discount after five visits, gives customers a reason to return to you instead of a competitor.',
                'try' => 'Start a card: one stamp per visit, the 10th is free.',
                'alt' => 'A loyalty reward badge',
            ],
            [
                'id' => 3, 'category' => 'Keeping customers coming back',
                'title' => 'Remember repeat customers by name',
                'body' => 'People feel valued when they are recognised, and valued customers tell their friends about you.',
                'try' => 'Learn the names of three regular customers this week.',
                'alt' => 'A friendly conversation',
            ],

            // Getting new customers
            [
                'id' => 4, 'category' => 'Getting new customers',
                'title' => 'Ask happy customers to tell a friend',
                'body' => 'Word of mouth is still the most trusted advertising there is, and it costs you nothing but a good product.',
                'try' => 'Ask one happy customer today to tell a friend about you.',
                'alt' => 'A megaphone spreading the word',
            ],
            [
                'id' => 5, 'category' => 'Getting new customers',
                'title' => 'Use WhatsApp Status to show your stock',
                'body' => 'A daily photo of what is fresh or newly arrived reaches everyone in your contacts, for free.',
                'try' => 'Post one photo of fresh stock on your WhatsApp Status today.',
                'alt' => 'A smartphone showing a product photo',
            ],
            [
                'id' => 6, 'category' => 'Getting new customers',
                'title' => 'Post where your customers already are',
                'body' => 'A Facebook Marketplace listing or a community WhatsApp group often reaches more local buyers than a shop sign.',
                'try' => 'Share one item in your local WhatsApp group or on Marketplace.',
                'alt' => 'A group of people in a community',
            ],

            // Pricing and offers
            [
                'id' => 7, 'category' => 'Pricing and offers',
                'title' => 'Round prices so customers trust them',
                'body' => 'A price like K48 can feel like it is hiding something. K50 feels honest and makes change easier for both of you.',
                'try' => 'Change one odd price (like K48) to a round one (K50).',
                'alt' => 'A price tag',
            ],
            [
                'id' => 8, 'category' => 'Pricing and offers',
                'title' => 'Bundle slow stock with popular items',
                'body' => 'Pairing something that is not selling with something that always sells clears stock without a straight discount.',
                'try' => 'Pair one slow item with a best-seller as a set.',
                'alt' => 'A bundle tied together like a gift',
            ],
            [
                'id' => 9, 'category' => 'Pricing and offers',
                'title' => 'Offer a small discount for buying more',
                'body' => '"Buy 3, get 10% off" lifts how much each customer spends per visit, which matters more than the price of any one item.',
                'try' => 'Offer "buy 3, pay less" on one item this week.',
                'alt' => 'A full shopping basket',
            ],

            // Building trust
            [
                'id' => 10, 'category' => 'Building trust',
                'title' => 'Give a receipt, even a handwritten one',
                'body' => 'It shows you run things properly, and it is the first thing many buyers look for from a business they do not know yet.',
                'try' => 'Keep a small receipt book and give one with every sale.',
                'alt' => 'A paper receipt',
            ],
            [
                'id' => 11, 'category' => 'Building trust',
                'title' => 'Keep your prices consistent',
                'body' => 'Charging different customers different prices for the same item, even if well meant, breaks trust once people compare notes.',
                'try' => 'Write your prices on a board so they are the same for everyone.',
                'alt' => 'A balance scale showing fairness',
            ],
            [
                'id' => 12, 'category' => 'Building trust',
                'title' => 'Show your mobile money number clearly',
                'body' => 'A visible, consistent number makes customers feel safer sending money and speeds up the sale.',
                'try' => 'Put your mobile money number on a clear sign at your stall.',
                'alt' => 'A phone showing a mobile money number',
            ],

            // Timing and planning
            [
                'id' => 13, 'category' => 'Timing and planning',
                'title' => 'Know your busy days and stock ahead',
                'body' => 'Paydays, weekends and month-end bring more customers. Having enough stock ready means you do not lose sales you could have made.',
                'try' => 'Mark next payday and stock up two days before.',
                'alt' => 'A calendar for planning ahead',
            ],
            [
                'id' => 14, 'category' => 'Timing and planning',
                'title' => 'Run small promotions around local events',
                'body' => 'A market day, school opening or nearby holiday is a natural moment for a short offer, with no big budget needed.',
                'try' => 'Plan one small offer for the next market day or school opening.',
                'alt' => 'A star marking a special event',
            ],
            [
                'id' => 15, 'category' => 'Timing and planning',
                'title' => 'Set aside a little from every good week',
                'body' => 'Reinvesting a small, steady amount into stock or a simple upgrade compounds over time more than one big spend.',
                'try' => 'Put aside a small, fixed amount after every good week.',
                'alt' => 'An upward growth line, like savings building',
            ],

            // Your reputation
            [
                'id' => 16, 'category' => 'Your reputation',
                'title' => 'Keep your stall or shop tidy',
                'body' => 'People judge quality by what they can see, and a clean, organised display suggests careful, trustworthy business.',
                'try' => 'Clean and arrange your display before you open tomorrow.',
                'alt' => 'A tidy shop front',
            ],
            [
                'id' => 17, 'category' => 'Your reputation',
                'title' => 'Respond quickly to messages',
                'body' => 'A customer who messages and waits hours often buys from whoever answers first. Speed wins sales.',
                'try' => 'Answer every message within an hour today.',
                'alt' => 'A quick chat reply',
            ],
            [
                'id' => 18, 'category' => 'Your reputation',
                'title' => 'Handle complaints calmly and fix what you can',
                'body' => 'A customer whose problem you solved well often becomes more loyal than one who never had a problem at all.',
                'try' => 'When someone complains, listen first, then fix what you can.',
                'alt' => 'A support lifebuoy',
            ],
        ];
    }

    /**
     * "Posting on WhatsApp and Facebook": the basics that make a post sell
     * (clear photo, price, what is in stock, quick replies, timing, how to buy).
     * Shown as numbered steps, each with a picture and an example post.
     * Each: title, body, example.
     * @return array<int, array<string, string>>
     */
    public static function postingTips(): array
    {
        return [
            [
                'title' => 'Take a clear, bright photo',
                'body'  => 'Stand near a door or window in daylight, use a plain background like a cloth or wall, and show one item per photo. Wipe your camera lens first. Dark or blurry photos make good stock look poor.',
                'example' => 'Photo: one pile of fresh tomatoes on a clean cloth, by the window.',
            ],
            [
                'title' => 'Always show the price',
                'body'  => 'Write the price on the photo or in the caption, for example "Chitenge, K120". Many buyers will not ask; they simply move on to a seller who shows prices.',
                'example' => 'Tomatoes, K10 a pile. Onions, K15 a pile.',
            ],
            [
                'title' => 'Say what is in stock today',
                'body'  => 'Post what you have now, with sizes or colours. When something sells out, post "Sold out" or delete it, so customers trust that what they see is really available.',
                'example' => 'In today: tomatoes, onions and green pepper. Rape is sold out, more on Friday.',
            ],
            [
                'title' => 'Reply within an hour',
                'body'  => 'A customer who waits often buys from someone else. Keep a few ready-made replies (below) and send one quickly, even when you are busy.',
                'example' => 'Yes, it is available. K10 a pile. I can keep two for you until 5 pm.',
            ],
            [
                'title' => 'Post when people are on their phones',
                'body'  => 'Early morning, lunch time and evening are good, especially around paydays and weekends. Pick two or three days a week and keep to them, so customers know when to look.',
                'example' => 'Posted at 7 am and again at 6 pm, when people are on their phones.',
            ],
            [
                'title' => 'Tell people how to buy',
                'body'  => 'End every post with how to pay and where to find you: your mobile money number, your stall or shop location and your opening hours.',
                'example' => 'Pay by Airtel Money or MTN MoMo to 097 000 0000. Kamwala Market, stall 12, open 7 am to 6 pm.',
            ],
        ];
    }

    /** Quick checklist to run through before each post. */
    public static function postingChecklist(): array
    {
        return [
            'The photo is clear and bright',
            'The price is shown',
            'The item is in stock today (with sizes or colours)',
            'It says how to pay and where to find you',
            'Your phone number is there for questions',
        ];
    }

    /** Ready-made replies a trader can copy into WhatsApp or Messenger. */
    public static function quickReplies(): array
    {
        return [
            'Yes, it is available. The price is K___. You can pay by Airtel Money or MTN MoMo.',
            'Thank you for asking. Sorry, that one is sold out. We expect more on ___. Shall I keep one for you?',
            'You can find us at ___ market, stall ___. We are open from ___ to ___.',
            'Thank you for buying from us! Please tell your friends about us.',
        ];
    }

    /**
     * Photo filenames (in assets/marketing-photos/, shipped with the app, never
     * fetched at run time). A missing file shows a simple placeholder with the
     * tip's icon instead, so the page always works. Replace a file to change
     * its picture; see assets/marketing-photos/README.md and CREDITS.md.
     */
    private const PHOTOS = [
        1 => 'tip-01-thank-you.jpg',          2 => 'tip-02-loyalty-card.jpg',
        3 => 'tip-03-regular-customer.jpg',   4 => 'tip-04-tell-a-friend.jpg',
        5 => 'tip-05-whatsapp-status.jpg',    6 => 'tip-06-community-group.jpg',
        7 => 'tip-07-round-prices.jpg',       8 => 'tip-08-bundle.jpg',
        9 => 'tip-09-buy-more.jpg',           10 => 'tip-10-receipt.jpg',
        11 => 'tip-11-price-board.jpg',       12 => 'tip-12-mobile-money-sign.jpg',
        13 => 'tip-13-busy-days.jpg',         14 => 'tip-14-market-day.jpg',
        15 => 'tip-15-savings.jpg',           16 => 'tip-16-tidy-stall.jpg',
        17 => 'tip-17-quick-reply.jpg',       18 => 'tip-18-complaint.jpg',
    ];

    /** One photo per posting step, in order. */
    private const POSTING_PHOTOS = [
        'post-1-clear-photo.jpg', 'post-2-price.jpg', 'post-3-in-stock.jpg',
        'post-4-reply.jpg', 'post-5-timing.jpg', 'post-6-how-to-buy.jpg',
    ];

    /** The photo filename for a tip id (no path), or '' if none is mapped. */
    public static function photo(int $id): string
    {
        return self::PHOTOS[$id] ?? '';
    }

    /** The photo filename for posting step $i (0-based), or ''. */
    public static function postingPhoto(int $i): string
    {
        return self::POSTING_PHOTOS[$i] ?? '';
    }

    /** A page anchor for a topic, e.g. "Pricing and offers" -> "tips-pricing-and-offers". */
    public static function anchor(string $category): string
    {
        return 'tips-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($category)), '-');
    }

    /** One tip by id, or null. */
    public static function find(int $id): ?array
    {
        foreach (self::tips() as $t) {
            if ($t['id'] === $id) {
                return $t;
            }
        }
        return null;
    }

    /**
     * Rule-based, deterministic tip suggestions from the trader's own figures.
     * No AI/API, just a few if-statements over data we already have. Returns up
     * to 3 tips, each with a plain-language reason. Empty when nothing stands out.
     *
     * @param array{hidden_fees?:float,withdraw_count?:int,txn_count?:int} $signals
     * @return array<int, array<string, mixed>>
     */
    public static function suggest(array $signals): array
    {
        $picked = [];
        $add = function (int $id, string $why) use (&$picked) {
            if (!isset($picked[$id])) {
                $tip = self::find($id);
                if ($tip !== null) {
                    $picked[$id] = $tip + ['why' => $why];
                }
            }
        };

        if (($signals['hidden_fees'] ?? 0) > 50) {
            $add(15, 'You have paid a fair amount in charges, setting a little aside each good week softens that.');
        }
        if (($signals['withdraw_count'] ?? 0) > 10) {
            $add(12, 'You withdraw cash often, showing a clear mobile money number can move more of that to instant payments.');
        }
        if (($signals['txn_count'] ?? 0) > 0 && ($signals['txn_count'] ?? 0) < 20) {
            $add(4, 'Business is still building, word of mouth is the cheapest way to bring in new customers.');
        }

        return array_slice(array_values($picked), 0, 3);
    }
}
