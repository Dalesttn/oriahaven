# Six new categories, 30 December 2026

Padel, Rock Climbing & Bouldering, Horse Riding, Counselling, Dance Classes, and Martial Arts & Boxing. Five practices each, 30 in all.

Every fact has a verbatim excerpt from the practice's own website, read on 30 December 2026. Blurbs are our own words. No reviews, ratings, photos or testimonials were copied, and nobody was contacted.

Everything imports as a **draft**, and the categories start **pending launch** (noindex, out of the sitemap and navigation).

`dance`, `martial-arts` and `counselling` already exist as *service* terms, which have no public page. The new practice categories are the pages. Existing listings with those services have not been moved.

Each record's `flags` say what to check before publishing: missing prices, two addresses for Danza Pasion, and dated pages at Claremont.

```
wp oria sources setup
wp oria sources fetch   --batch=2026-12-30-new-categories
wp oria sources verify  --batch=2026-12-30-new-categories
wp oria sources import  --batch=2026-12-30-new-categories
wp oria sources publish --batch=2026-12-30-new-categories
wp oria sources launch  padel   # and rock-climbing, horse-riding, counselling, dance-classes, martial-arts
```
