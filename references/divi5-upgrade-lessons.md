# Divi 4 to Divi 5 upgrade: lessons (from a full staging-then-live upgrade, Nov - Dec 2026)

Each item: what happens, how to see it, what to do. All verified on a real site.

## The Divi 5 migrator
- **A text module holding two shortcodes keeps only the first.** `[a] [b]` becomes `[a]`. After migrating, count the
  shortcodes per page and layout against a raw copy taken before (`get-page --raw` / `tb-get`), and put back what is
  missing (string replace on the exact module, write with `--expect-hash`).
- **Divi 4 icon codes are copied unconverted.** A field holding `%%40%%` (Divi 4) shows a row of glyphs on hover in
  Divi 5. Sweep every page and layout for `%%[0-9]+%%` and replace with the Divi 5 icon object the site already uses.
- **Run the migrator twice.** The first run can stop after pages, headers and footers; the second converts the body
  templates. Check the format of every layout with `tb-list` afterwards.
- **Page-level CSS selectors only match on builder pages.** A page without `_et_pb_use_builder` renders module CSS
  whose selectors never match. `set-builder <id>` before styling a page that was plain content.

## Image descriptions (alt text)
- **Divi outputs only the module's own "Image Alternative Text".** It does not fall back to the Media Library's alt
  text, and "Image Title Text" is only the hover tooltip (`title=`), not a description. Divi 4 printed `alt=""`;
  Divi 5 often prints no alt attribute at all, so an upgrade can make accessibility worse.
- Find them: crawl the site's main URLs for `<img` without `alt=` (and with `alt=""`), then map each to its module by
  reading every page and layout (image, blurb, menu logo, team member, fullwidth image).
- Fixed images: describe what the picture shows (look at them: a contact sheet of all of them in one screenshot is
  quick). A logo: the organisation's name. An icon next to its own label: the short label. A linked image: where it
  goes.
- Images that change per post (featured image in a template, loop images): use Divi's dynamic value for the title:
  `$variable({"type":"content","value":{"name":"post_title","settings":{}}})$`, or `loop_post_title` inside a loop.
- Images inside Divi **Library items / global modules** cannot be written over the API (read-only); the user sets them
  in the Visual Builder. Images printed by your own PHP snippets: give the alt from the data (the person's name).
- WordPress **Image widgets** in a sidebar have their own alt: `wp/v2/widgets/<id>` (GET `?context=edit`, POST
  `{"instance":{"raw":{...}}}` with the changed `alt`).

## Headings: one H1 per page, nothing changes visually
- Audit every page, every category / tag / author archive and a sample post per template: count `<h1` in the HTML.
- **Divi's comments module makes its count ("0 Comments") an H1 by default.** Set
  `commentCount.decoration.font.font.desktop.value.headingLevel` to `h2` in each post template.
- **Promote a paragraph to the H1 without changing its look**: wrap it in `<h1 class="x">` and give the module's Custom
  CSS box `selector h1.x { font: inherit; color: inherit; letter-spacing: inherit; text-transform: inherit;
  text-align: inherit; margin: 0; padding: 0; }`. Keep designed line breaks without typed `<br>`: put each part in a
  `<span>` / `<strong>` with `display: block` and cap the part that should wrap with `max-width` in `em`.
- **Demote an H1 to H2 with the same look**: change the tag, move the module's `headingFont.h1` settings to
  `headingFont.h2`, and put the H1's measured size / weight / line height / padding in the module's CSS box
  (`selector h2 { font-size: 36px; font-weight: 600; line-height: 1.4em; padding-bottom: 10px; }`). Measure computed
  styles before and after at desktop, tablet and phone: they must be identical.
- **Pages designed with no visible title** (a photo banner, a grid): a PHP snippet that prints
  `<h1 class="screen-reader-text">` with the page / category name on `et_before_main_content`, for a listed set of
  pages and categories. Divi already styles `screen-reader-text` (1x1 px, clipped), so the design does not move.
- Text module content stored as plain text with newlines is shown with `<p>` and `<br>` added by WordPress: match on
  the stored text, not the rendered HTML, when a script edits it.

## Divi Library items and global rows
- Library items (`et_pb_layout` global modules / rows / sections) are read-only over the API: the user edits them.
- **A page that uses a global row shows the Library copy**, even where the page's own content holds an edited copy of
  the same row. Change the Library item, not the page.

## Old Divi 4 row / column classes inside shortcode output
Custom shortcodes from a Divi 4 child theme often print `et_pb_row` / `et_pb_column_1_4` markup. In Divi 5:
- inside a normal section + row + text module they get 80% of 80% width: if the old site printed them straight into
  the page, make that page's section and row full width with no padding;
- floated old columns are not cleared: a band (background) around them collapses to its padding; add a clearfix
  (`::after { content: ""; display: block; clear: both; }` or `display: flow-root`) in the module's CSS box;
- Divi 5 sizes old column classes differently (a 1/6 column ~14.2% with a double gutter instead of 13.5%) and spaces
  stacked columns differently on tablet: measure every block against the old site at 1280 / 768 / 375 and pin the old
  widths / margins per breakpoint (`@media` rules in the CSS box, written with the real selectors);
- a stray empty paragraph can appear before the output: `selector .et_pb_text_inner > p { display: none; }` when the
  module holds only shortcodes.

## Caching, headers, small hardening
- **Response headers go in `.htaccess` when a page cache is on** (WP Fastest Cache serves cached pages without running
  PHP, so headers added in PHP are missing for most visitors). Block at the very top of the file, in the folder with
  wp-config.php: HSTS (no includeSubDomains / preload unless intended), nosniff, X-Frame-Options SAMEORIGIN,
  Referrer-Policy strict-origin-when-cross-origin, Permissions-Policy. Keep a copy of the file first. Check a fresh
  page, a cached page and an image.
- **WP Fastest Cache's "file was created" marker comes after `</html>`**: `document.documentElement.outerHTML` does not
  contain it; fetch the raw response to tell a cached page.
- Do not switch on the cache plugin's minify / combine on top of Divi 5's own (Dynamic CSS); do not defer jQuery on
  sites with Gravity Forms / FilterGrid. Keep preload slow (about 4 pages a minute) on big sites.
- **Divi blocks pinch zoom** (`user-scalable=0`, no setting): a PHP snippet that removes `et_add_viewport_meta` inside
  `wp_head` at priority 0 and prints `width=device-width, initial-scale=1`.
- **XML-RPC off** (once nothing uses it, e.g. after Jetpack is gone): `xmlrpc_enabled` false, `xmlrpc_methods`
  empty, drop the X-Pingback header and the RSD link. WordPress still lists three built-in `system.*` methods; they
  cannot log in.

## Yoast and Gravity Forms over REST
- **Yoast's SEO title and meta description** are hidden post meta the REST API does not expose. A temporary snippet
  `register_post_meta( 'page', '_yoast_wpseo_metadesc' | '_yoast_wpseo_title', [ 'show_in_rest' => true,
  'single' => true, 'type' => 'string', 'auth_callback' => admin only ] )` lets a script write them through
  `wp/v2/pages/<id>` (`{"meta":{...}}`); switch it off afterwards. Yoast's archive titles default to
  "X Archives" / "X, Author at Site": match the old site's titles in Yoast > Settings when the old site was different.
- **Gravity Forms REST API** (Forms > Settings > REST API, Enabled) accepts the WordPress application password for
  reading (`gf/v2/forms`, `gf/v2/forms/<id>`); updating a form needs PUT, which `wp.js rest-post` does not send:
  form settings are a few clicks for the user. The retention setting ("delete entries permanently automatically")
  runs on the daily cron: export the entries first.

## wp.js
- Unknown options are refused before anything is sent (since 2026-12-03): a typo like `update-page --file` used to be
  ignored silently and the call reported "ok" with nothing changed. `rest-get` reads no `--namespace` (only
  `rest-post` does).
- Some hosts / security plugins block `?author=` in REST and on the front end (user-enumeration protection), even
  for a logged-in application password: that is not your change failing.
