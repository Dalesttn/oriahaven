# Six new categories, 30 December 2026

Padel, Rock Climbing & Bouldering, Horse Riding, Counselling, Dance Classes, and Martial Arts & Boxing. Five practices each, 30 in all.

Every fact has a verbatim excerpt from the practice's own website, read on 30 December 2026. Blurbs are our own words. No reviews, ratings, photos or testimonials were copied, and nobody was contacted.

Everything imports as a **draft**, and the categories start **pending launch** (noindex, out of the sitemap and navigation).

Padel, rock climbing and horse riding are new categories. Dance, martial arts, boxing and counselling already have public pages (`/fitness/dance/`, `/fitness/martial-arts/`, `/fitness/boxing/`, `/mind/counselling/`), so those practices are filed onto the existing pages instead of competing with them.

Each record's `flags` say what to check before publishing: missing prices, two addresses for Danza Pasion, and dated pages at Claremont.

```
wp oria sources setup
wp oria sources fetch   --batch=2026-12-30-new-categories
wp oria sources verify  --batch=2026-12-30-new-categories
wp oria sources import  --batch=2026-12-30-new-categories
wp oria sources publish --batch=2026-12-30-new-categories
wp oria sources launch  padel   # and rock-climbing, horse-riding
```
