# Marketing page photos

The Marketing page ([views/marketing/index.php](../../views/marketing/index.php))
shows one photo **above** each tip, and one for each posting step. Put the
photos **in this folder** with the exact filenames below. Any file that is
missing shows the tip's own drawn picture instead, so the page always works.
Photos are shipped with the app; nothing is fetched from the internet when a
trader opens the page.

## What makes a good photo here

- It **shows the tip happening**: a trader thanking a customer, a price board,
  someone posting stock on WhatsApp. A Zambian or African market or small-shop
  setting fits best.
- Bright, simple, with the people or product in the middle (cards crop to 4:3).
- Your own photos, with the people's permission, or a free licence for
  commercial use. Record each one in `CREDITS.md`, and describe what it shows
  in the `alt` line of its tip in app/Content/MarketingGuide.php.

## Size (important on entry-level phones)

About **800 x 600 px, JPEG ~78%, under ~120 KB each**. squoosh.app can resize
and compress in the browser. Photos load only as the trader scrolls to them.

## Filenames

| File | Shows |
|---|---|
| `tip-01-thank-you.jpg` | 1. Say thank you every time |
| `tip-02-loyalty-card.jpg` | 2. Start a simple loyalty habit |
| `tip-03-regular-customer.jpg` | 3. Remember repeat customers by name |
| `tip-04-tell-a-friend.jpg` | 4. Ask happy customers to tell a friend |
| `tip-05-whatsapp-status.jpg` | 5. Use WhatsApp Status to show your stock |
| `tip-06-community-group.jpg` | 6. Post where your customers already are |
| `tip-07-round-prices.jpg` | 7. Round prices so customers trust them |
| `tip-08-bundle.jpg` | 8. Bundle slow stock with popular items |
| `tip-09-buy-more.jpg` | 9. Offer a small discount for buying more |
| `tip-10-receipt.jpg` | 10. Give a receipt, even a handwritten one |
| `tip-11-price-board.jpg` | 11. Keep your prices consistent |
| `tip-12-mobile-money-sign.jpg` | 12. Show your mobile money number clearly |
| `tip-13-busy-days.jpg` | 13. Know your busy days and stock ahead |
| `tip-14-market-day.jpg` | 14. Run small promotions around local events |
| `tip-15-savings.jpg` | 15. Set aside a little from every good week |
| `tip-16-tidy-stall.jpg` | 16. Keep your stall or shop tidy |
| `tip-17-quick-reply.jpg` | 17. Respond quickly to messages |
| `tip-18-complaint.jpg` | 18. Handle complaints calmly and fix what you can |
| `post-1-clear-photo.jpg` | Posting step 1: take a clear, bright photo |
| `post-2-price.jpg` | Posting step 2: always show the price |
| `post-3-in-stock.jpg` | Posting step 3: say what is in stock today |
| `post-4-reply.jpg` | Posting step 4: reply within an hour |
| `post-5-timing.jpg` | Posting step 5: post when people are on their phones |
| `post-6-how-to-buy.jpg` | Posting step 6: tell people how to buy |

The list is also in `app/Content/MarketingGuide.php` (`PHOTOS`,
`POSTING_PHOTOS`).
