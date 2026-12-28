# Phone advisor for Pakistan: version 1 design

Date: 2026-12-24. Status: the 10-phone test passed on 2026-12-24. The owner marked all 10 phones correct. The owner then marked 20 more phones correct, so all 30 are checked. On 2026-12-28 19 more phones were added. The owner marked them and the PTA wording correct the same day, so all 49 are checked. On 2026-12-29 (Karachi time) 23 more phones were added, with the first 4 iPhones. The owner marked them correct the same day, so 72 are checked. Then 6 more were added, with the first foldable, and the owner marked them correct, so 78 are checked. Then 12 more were added from lab reviews and shop pages, with no WhatMobile page. Then 20 more were added in one go (110 in total). A phone may now have no PriceOye offer when its page was not read; the other shops set its price. They wait for the owner's check. Where WhatMobile has no price for a size, the list price is the retail price on PriceOye's page: on 58 sizes with both prices, 49 were equal and 2 differed by Rs 1.

## Goal

Help people in Pakistan choose a phone by budget and need, in Urdu and English. AI collects and updates the facts. A person approves risky changes, in about 15 minutes a week.

Version 1 covers 30 phones. It starts only if the 10-phone test passes: at least 9 of 10 correct when the owner checks them.

## Not in version 1

User accounts, user reviews, price alerts, selling phones, a PTA tax calculator, an app, and automatic reading of Facebook or Reddit.

## What visitors get

1. **Finder.** Four questions: budget in PKR, main need, must-haves, new or used. The needs are camera, gaming, battery, long life, parents, and student or work.
2. **Results.** Three groups with up to 3 phones each. The top phone in each group is open; a button shows the others.
   - Best match: highest score for the chosen need, within budget.
   - Cheaper choice: costs at least 15% less than the top match.
   - Longest lasting: highest average of longevity and durability, within budget. The update end year must be known.
   - Each phone is shown once, in the size that suits the need best within budget. Other sizes are on its page.
   - When the longest lasting phone is already in another group, the empty group names it.
   - A phone appears in one group only. Groups are filled in the order above. If fewer phones qualify, fewer are shown.
3. **Phone page.** Quick facts first, in this order: budget, camera, battery time, heat, 5G in Pakistan, screen glass, water and dust rating (IP), screen type (IPS or AMOLED). Then a table of every size (RAM and storage) with its own list price, shop price, stock and date, and a note when a bigger size costs at most 5% more. Then scores, 5G and PTA notes, pros, cons, common issues, user reports with counts, "buy if" and "don't buy if", and sources.
4. **Phone list with filters.** Every phone on one page, in each language. Filters work together and show how many phones match:
   - Brand.
   - Budget: ready-made ranges (under 40,000; 40,000 to 60,000; 60,000 to 100,000; 100,000 to 150,000; above 150,000) and an own minimum and maximum.
   - Memory: RAM and storage. A phone matches only if one single size meets the memory, budget and stock filters together.
   - Features: 5G, 5G bands confirmed, AMOLED or OLED screen, optical stabilisation, wide lens, zoom lens, memory card slot, NFC, fast charging (45W or more), under-water rating (IP67 or better), 5 more years of updates. Only phones in stock are listed.
   - Sort by price, newest, or any score.
   - A fact we have not confirmed never matches a feature filter. The page says how many phones were left out for this reason.
   - Every phone page and the compare page say if covers are easy to find. The number is how many covers for that exact model Clair.pk had in stock, with the date: 5 or more is easy, 1 to 4 is few choices, no list is not known. Clair.pk is read by hand, not every night.
   - Memory card, NFC, zoom and screen type must be stored as facts before these filters are built.
5. **"Best for" labels.** Each phone shows up to 3 labels, such as "Best for battery" or "Best for long life", and one "Not good for" label. When no score is high enough, it shows its "Strongest point" instead. Labels come from the scores by a fixed rule, never from AI. A phone earns a label only when its score is at least 7 and that score's facts are known.
6. **Compare.** 2 or 3 phones side by side. The best score is marked only among phones with enough facts, and not at all when a phone with fewer facts shows a higher score. A score with no facts shows "Not known", here and on every other page, and sorts last.
7. **Used phone checklist.** One page in each language. It first explains the four types of used phone: PTA approved (best), CPID or patched (do not buy, the IMEI was changed), non-PTA (check the tax) and network locked or JV (better to avoid). This belongs to one handset, not to a model, so it is never stored as a phone fact. Choosing "used" in the finder shows this checklist beside the results. Buttons on each phone page open a search on OLX and Facebook Marketplace. No used prices are shown, because OLX's terms ban collecting data from its ads.
8. **Shop prices.** Each size shows only the shops that have it in stock, cheapest first, with the price, date and link. Shops read: PriceOye, Mega.pk, Techroid, Shophive, Advance Telecom and the Samsung Store. A shop without stock is hidden. So is a shop whose stock we cannot check: Daraz (its terms ban using its prices), Mistore and Telemart (they block automated visits) and Bawany Mobile (no prices). Non-PTA offers are never shown. A shop that does not state PTA approval is shown with a note, and its price is never used by the finder or called the lowest. The phone list hides phones that no shop has. Nothing is collected from OLX or Facebook.

Each language has its own separate page, never both on one page. A link at the top switches to the same phone in the other language. Urdu is the main language (owner's decision, 2026-12-29): Urdu pages are at `/phones/<id>/` and English pages at `/en/phones/<id>/`. They are linked with hreflang, and x-default points to Urdu. Each page is its own canonical, because an English page that named the Urdu one would drop out of Google. Urdu pages are right to left. Search also accepts Roman Urdu words from a fixed word list.

## Parts

| Part | Job | Depends on |
|---|---|---|
| Phone record | One record per phone: shared facts and issues in both languages, plus price, stock, RAM and storage for each size | Nothing |
| Collector | Scheduled AI job that reads allowed sites and proposes changes | Phone record format |
| Checker | Plain code that applies the rules below: publish or hold | Collector output |
| Scorer | Plain code that calculates scores | Phone record |
| WordPress plugin | Stores records, shows pages, finder and approval list | Phone record, scorer |

The AI never writes a score and never publishes directly. It proposes a change, and the checker decides.

## Scores

Each score is 0 to 10. Value is worked out against the phones people can buy now. The others use fixed scales, so adding a phone does not change another phone's score.

| Score | Inputs |
|---|---|
| Camera | Main sensor size, optical stabilisation, ultra-wide lens, video quality, lab camera result. The lab result counts for half of the score, and the four specs share the other half. A missing lab result counts as average, 5 out of 10 (owner's decisions, 2026-12-29) |
| Performance | Chip benchmark, RAM, storage type |
| Battery | Charging speed and lab battery hours. Capacity counts only when there is no lab time (owner's decision, 2026-12-29) |
| Heat | Highest surface temperature in the lab load test |
| Durability | Screen glass type, water and dust rating |
| Longevity | Years of updates left, common issues |
| 5G | Confirmed bands: n78 and n41 first, then n40 and n28 |
| Value | Total of the other scores compared with shop price |

A missing input counts as average and lowers the confidence label, and every finder result shows that label. A phone with a low confidence label ranks after all better-known phones. With a medium label, an unknown fact can still rank above a known weak one, so gaps must be filled before launch. A phone with a confirmed common issue loses 3 longevity points and cannot be the top phone in any group until the issue is marked fixed.

For the chosen need, the matching score counts for 50%. The other scores share the rest equally. "Parents" uses battery and longevity at 25% each. "Student or work" uses value at 50%. "Gaming" uses performance.

## Publishing rules

These include changes learned from the 10-phone test.

1. **Two prices, not one.** Store the list price and the shop price separately. Shop discounts of 7% to 22% are normal, so a gap between them is not an error by itself.
2. **Price change.** Publish if the same source moved less than 10% since the last check. Otherwise hold.
3. **Changed specs.** Hold if any fact except price and stock changes or disappears. Hardware does not change after launch.
4. **Large gap.** Hold if the list and shop prices differ by more than 25%.
5. **Stock first.** A discontinued or out-of-stock phone never appears in finder results. Its page stays, with a clear label and newer choices.
6. **Exact variant.** Compare prices only for the same RAM and storage. Compare each shop with its own last price. Hold an offer that is more than 25% cheaper than every other shop.
7. **5G.** Say "works on Pakistan's 5G bands" only when the brand's own page lists the bands. Otherwise say "bands not confirmed".
8. **Common issue.** Needs 5 or more separate owners across 2 or more sources. Repeated copies of one review count once. A person always approves it.
9. **Shop reviews.** Ignore reviews about delivery or packing. They say nothing about the phone.
10. **Old prices.** Hide a price that is more than 14 days old.
11. **Lab results.** Battery hours, heat and camera scores used in a score come from one tester, Notebookcheck, because each tester measures differently. Results from other testers may be shown with their name, but are not scored.
12. **User reports.** Show a problem with its count even below the common issue limit. Price complaints are opinions and are listed apart from faults. Skip sale ads. Never store names or phone numbers.
13. **Sources.** Every fact has a link and a date. No source means no publishing.

If a run fails, the site keeps its current data and the owner gets an email. Every change keeps the old version for undo. The job stops when it reaches the monthly spending limit.

## Sites the collector reads

Only sites whose robots.txt allows it, and whose terms the owner has checked. Specs and owner reviews may come from any such site, not only from shops that sell the phone. Facts are collected; text and photos are not copied. GSMArena is not scraped. YouTube comments come only through the official API, after its storage rules are checked.

Owner opinions come from Samsung Pakistan reviews and WhatMobile comments, where Pakistani owners write in Roman Urdu. WhatMobile's terms still need checking before the automatic job uses it.

## Halal and trust rules

No ads for gambling, dating, alcohol or interest-based loans. No promotion of interest-based instalments. No images of people. Paid placements are labelled and never change a score.

## Testing

- Scorer and checker: automatic tests for each rule above, using the 110 collected phones as data.
- Finder: tests for empty results, one result, and the no-duplicates rule.
- Pages: checked in both languages on a small phone screen with slow internet.
- Before launch: 10 real people try the finder.

## Done when

- 30 phones are live in both languages with sources and dates.
- One full weekly run finishes without help, and held items appear in the approval list.
- A phone page loads its main content within 3 seconds on a slow 4G test.
