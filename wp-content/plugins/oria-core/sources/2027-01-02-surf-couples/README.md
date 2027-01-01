# Surf lessons and couples counselling, 2 January 2027

Three surf schools for the new category `surf-lessons` (nature), and three couples counselling services for the new service page `/explore/perth/mind/couples-counselling/`.

Every fact has a verbatim excerpt from the business's own website. Blurbs are our own words. Nobody was contacted.

Two steps the importer does not do, both in `tools/couples-counselling-setup.php` (dry run by default, `apply` to write):

- `before`: creates the service term `couples-counselling` and the suburb Secret Harbour.
- `after`: tags the three new listings with `counselling` as well, and five counsellors already listed whose own sites offer couples counselling with `couples-counselling`.

Left out: Scarborough Beach Surf School, whose site refuses our importer (403).
