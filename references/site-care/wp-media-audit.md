# Media and large-file audit (any WordPress site)

What in `uploads/` is not used, what is big, and what else is taking space. Read-only. Does not need Divi: it works
on Divi 4, other builders and plain WordPress, and it is most useful on old sites.

First run: a 5-year-old site converted from Divi 4. Uploads 2.78 GB in 36,207 files, 1,864 library items. Found:
480 library items nothing refers to (585 MB), 641 referred to only by old revisions and old page copies (461 MB), and
4,190 files (851 MB) in four year-folders that had no library entry at all (left over from the site before a rebuild).

## The pieces

| File | What it is |
|---|---|
| `plugin/divi5-builder/` (Media audit part) | read-only REST routes, administrators only. The USER installs `divi5-builder.zip`, turns the **Media audit** switch on in Settings > Divi 5 Builder (off by default) and turns it off afterwards. Old sites can still run `assets/legacy/wp-media-audit.php` (security fixes only until 2027-01-31). Stores nothing. Returns file names, sizes, IDs and the place of a reference, never content. PHP 7.0+. |
| `scripts/site-care/media-audit.js` | `scan`, `crawl`, `report`. No command in it changes the site. |
| `scripts/media-audit-test.php` | the reference finder, no WordPress needed |
| `scripts/site-care/media-audit-test.js` | the classification and the report files, on a made-up site |

```bash
node scripts/site-care/media-audit.js scan   <site> --dir <work-folder>     # a few minutes
node scripts/site-care/media-audit.js crawl  <site> --dir <work-folder>     # loads every public page
node scripts/site-care/media-audit.js report --dir <work-folder> [--ignore-tables a,b]
```

Output in the work folder: `REPORT.md`, `review-unused.csv`, `review-background.csv`, `attachments.csv` (every item,
with where it was found), `orphan-files.csv`, `folders.csv`, `big-files.csv`, `broken-references.csv`.

## Two findings, kept apart

1. **Library items (attachments) nothing refers to.** WordPress knows these; deleting one in the Media Library removes
   its files and thumbnails.
2. **Files on disk that belong to no library item (orphans).** WordPress does not know these: FTP uploads, a previous
   site's folders, plugin caches and exports. They are reported by folder and one by one.

Also: extra copies of library images that the metadata no longer lists (old thumbnail sizes, `.webp` copies), the
biggest files, locally hosted video and audio, library items whose file is missing, references to files that do not
exist, and the size of `plugins/`, `themes/`, the rest of `wp-content` and the site root (old backups sit there).

## Status of a library item

| Status | Meaning | On the review list |
|---|---|---|
| USED | a live post, page, option, widget, menu, custom field, theme file or public page refers to it | no |
| MAYBE | only a bare number equal to its ID was found (`id="12"`, `"id":12`, an unknown meta key). Kept as used. | no |
| BACKGROUND | only revisions, trashed posts, an old builder copy of a page, meta of deleted posts, or a list/log table | `review-background.csv` |
| UNUSED | nothing | `review-unused.csv` |

The rule throughout: **when in doubt, used.** A wrong "unused" deletes somebody's image; a wrong "used" costs disk space.

## Where it looks, and how a reference is recognised

Every table with the site's prefix, every text column. Attachment rows and their own meta are skipped (every image
"refers" to itself there). Transients are skipped. The active theme and its parent are read for paths.

- **Paths.** Anything after the uploads folder's URL path (`wp-content/uploads/…`), whatever the host, with JSON
  escaping (`\/`, `\"`, `-`), `&quot;` and URL-encoding undone first. A size (`-300x200`), `-scaled`, an edit
  (`-e1612345678901`) or a `.webp` copy counts for its image, also when the metadata does not list that size.
- **IDs, strong.** `wp-image-12`, `wp-att-12`, `attachment_12`; `[gallery ids=…]`; an attribute, JSON key or
  serialized key whose NAME says media (`image_id`, `gallery_ids`, `backgroundImageId`, `custom_logo`, `_thumbnail_id`);
  a meta or option value that is only numbers under such a key; Divi 5's nested form
  `"galleryIds":{"innerContent":{"desktop":{"value":"1,2"}}}`.
- **IDs, weak.** A bare `id="12"` / `"id":12`, or a numbers-only meta value under a key that says nothing.
- **Not an ID.** Keys about size and layout (`image_width`, `gallery_columns`, `thumbnail_size_w`), and known
  non-media keys (`_edit_last`, `_menu_item_*`, `page_on_front`).
- **Old-style `[gallery]` with no ids** shows every image uploaded to that post: those all count.

## The cross-check is not optional

`crawl` loads every published page, post and custom post type and notes each upload file in the HTML and its
stylesheets. `report` then says how many items the public pages use that the database scan alone did not find.
That number must be 0, or understood.

On the first run it was 157: a Divi 5 gallery stores its IDs nested three levels down and the scan did not read that
form. No image was at risk (the crawl marks them USED), but it showed a kind of reference the scan did not know, and
the plugin was extended. Expect this on every new builder or gallery plugin: **run the crawl, read that line.**

Further checks that were run and are worth repeating on a new kind of site:
- Known cases: the logo, the site icon, a featured image and a gallery must come out USED.
- An independent instrument: search a database dump as plain text for the file names of the 50 biggest UNUSED items.
  Each should appear only in its own rows (one in `posts`, two or three in `postmeta`, plus optimiser lists). Short
  names collide with ordinary words and e-mail addresses ("nelson."): look at the text around a surprise.
- `controls.js`-style breakdown: which source alone keeps items USED. A source that keeps many items alone is either
  a real use or a table that should not count.

## What had to be learnt

| What happened | Rule now |
|---|---|
| Two visitor-statistics tables (2.3 million and 277,000 rows) took 30 minutes and cannot hold an image | tables outside WordPress core with over 200,000 rows are skipped and named; `--all-tables` scans them |
| Divi 5 keeps the Divi 4 shortcodes of every converted page in the meta `_et_pb_divi_4_content`: 136 images were "used" only there | builder backup meta (`_et_pb_divi_4_content`, `_et_pb_old_content`, …) is an old version, like a revision |
| An import plugin's image log and export settings counted as uses | `pmxi_*` / `pmxe_*` joined the list-and-log tables (image optimisers, security scanners, SEO indexes, schedulers, logs) |
| A retired plugin's own table (a grid plugin, deactivated) kept 160 images "used" | the tool cannot know a plugin is retired: the report names every table that ALONE keeps items used, and `report --ignore-tables <table>` stops counting it |
| Option values of plugins hold links to the VENDOR's uploads folder (`vendor.com/wp-content/uploads/…banner.png`) | the host is ignored on purpose (links to an old domain must count), so these show up as broken references; harmless |
| The plugin returns at most 3 places per reference | "only in an old copy" is decided only when every place is known; otherwise it stays USED |
| A scan that dies half-way loses everything | results are saved after each table; `scan --resume` continues |

## Reading the result with the owner

- BACKGROUND is mostly "only old revisions". It becomes plainly unused once revisions are removed in a database
  cleanup, so do the two jobs together and decide the order with the owner.
- Whole year-folders of orphans mean an earlier site's files were copied along. Check a few by hand, then treat the
  folder as one decision.
- Recent uploads on the unused list may be work in progress: ask.
- Drafts count as live (a draft is somebody's work). Trash does not.
- Not looked at: plugin code, anything that builds a file name in code, files outside WordPress, other sites of a
  multisite (multisite is untested).

## The database: measure, then the owner cleans

`node scripts/site-care/media-audit.js db <site> --dir D` (plugin 1.1.0+) writes `DB-REPORT.md`: every table with rows and
size, posts by type and status, revisions (and which posts have the most), the heaviest meta keys and options,
transients, spam, orphaned meta. Read-only: counts and sizes, never content.

What to look for on an old site, biggest first:
- **Counter and log tables of plugins** (form views, popup statistics, preloader impressions): often most of the
  database, and never content. Tables of plugins that are no longer installed stay behind: deleting a plugin removes
  its files, rarely its tables.
- **Revisions.** Unlimited by default; a page edited for years has hundreds.
- **Posts of post types whose plugin is gone**, trash, cached embeds, spam, transients.
- **Form submissions** are data the site owner may have to keep: ask, export, then decide.

You do not run the clean-up. Write ONE SQL file for the owner: a full export first, then one numbered section per
decision, each with what it removes and the row count to expect, the irreversible-but-doubtful ones commented out
(old content of retired plugins, form submissions), `OPTIMIZE TABLE` last. They run it section by section in
phpMyAdmin with the DATABASE selected (from the server level it fails with "No database selected"). Then run `db`
again, `media-quarantine.js verify`, and the media `scan`, `crawl`, `report`: with the revisions gone, the
BACKGROUND items become UNUSED. First run: 467 MB in 68 tables became 88 MB in 41, of which 57 MB were form
submissions kept on purpose.

## Removing: quarantine first, delete later

Nothing in the skill deletes. `scripts/site-care/media-quarantine.js` MOVES files out of `uploads/` into
`wp-content/media-audit-quarantine-<random>/<batch>/` (an unguessable name since plugin 1.0.1, so it is not served even
where the `.htaccess` deny rule does not apply, e.g. nginx; `status` prints the exact folder; dot files such as
`uploads/.htaccess` are never moved) and can move them back. It needs a
separate **Media clean-up** switch (off by default, also in Settings > Divi 5 Builder; old sites: `assets/legacy/wp-media-quarantine.php`): kept apart so the audit stays read-only. It has
no delete and does not touch the database (tests: `php scripts/media-quarantine-test.php`).

```bash
node scripts/site-care/media-quarantine.js verify  <site> --dir D                # 1. BEFORE: what is already missing (baseline)
node scripts/site-care/media-quarantine.js plan    --dir D --batch old-folders --orphan-folders 2017,2018,2019
node scripts/site-care/media-quarantine.js plan    --dir D --batch unused --status UNUSED [--csv reviewed-list.csv]
node scripts/site-care/media-quarantine.js move    <site> --dir D --batch unused             # dry run; add --write
node scripts/site-care/media-quarantine.js verify  <site> --dir D                # 2. AFTER: newly missing files, and on which page
node scripts/site-care/media-quarantine.js restore <site> --dir D --batch unused --needed --write   # what verify found
node scripts/site-care/media-quarantine.js restore <site> --dir D --batch unused --ids 123,456 --write
node scripts/site-care/media-quarantine.js restore <site> --dir D --batch unused --all --write
node scripts/site-care/media-quarantine.js status  <site>
```

- **A live site with visitors: pace every page load and file check.** The crawl and `verify` default to 4 pages / 6
  files at a time with no pause. On a live site use `media-audit.js crawl ... --workers 1 --delay-ms 1000` (about
  1.5-2 s per page, so ~2 h for 4,400 pages) and `media-quarantine.js verify ... --from-crawl --workers 1 --delay-ms 100`:
  `--from-crawl` takes the files the pages use from the audit crawl in the same `--dir` instead of loading every page
  again (fine while the pages have not changed), so both verifies are file checks only (~1 h for 18,000 files). State
  the run time to the owner before starting; run in the background with a timestamped log. A verify that runs while
  the server is busy (e.g. the owner running clean-up SQL) can report a few files "newly missing" that load fine a
  minute later: re-check those before restoring anything.
- **Bulk Media Register** (a plugin that adds FTP-uploaded files to the library) keeps the list of every file NOT in
  the library in one user meta row (`<prefix>bulkmediaregister_files`). The audit treats a mention there as a file
  list, not a use, when it is the only place that mentions the file; before this, nearly every orphan file looked
  "referenced" and `plan` held them all back. Any other mention still counts.
- **One batch per decision** (the old folders; the unused library items; later the BACKGROUND ones), so each can be
  restored or deleted on its own.
- `plan` never takes a USED or MAYBE item. It holds back a file that an item which stays also owns, a copy that could
  belong to an item which stays, and an orphan something still refers to. Read the "held back" lines.
- `--csv`: the owner deletes the rows they want to KEEP from `review-unused.csv`; what is left moves.
- `verify` loads every public page and asks the server for every upload file on it. The run before the move is the
  baseline (old sites already have missing files); afterwards only NEW misses matter. It cannot see what a visitor
  never gets: the admin, e-mails, files loaded by script, PDFs linked from other sites. So after a clean `verify` the
  owner still uses the site for some days and looks at the server's 404 log.
- A quarantined library item keeps its database row and shows as a broken thumbnail in the Media Library. That is
  expected. Once the owner is sure, they delete those items in the Media Library (their files are already gone) and
  delete the quarantine folder on the server. **Both permanent steps are the owner's, not yours.**
- After the clean-up: run `scan`, `crawl`, `report` again, and have the user delete both plugin files.

## Found on later runs (2026-10-01)

- **A file name can contain two dots** (`Open-Day..jpg`). The first version dropped every path containing
  `..` as a climb out of the folder, so the database scan missed a used image; the crawl caught it (cross-check 1).
  Only a `..` FOLDER is rejected now (plugin 1.1.1).
- **Replacing a block of image modules leaves the old images "BACKGROUND", not "UNUSED":** Divi's stored Divi 4 copy
  of the page (`_et_pb_divi_4_content`) still names them. Plan that batch with `--status BACKGROUND --csv <filtered list>`.
- **After an image optimiser's bulk run, measure delivery, not the plugin's word:** request every page image with
  `Accept: image/webp` and count the answers. A first run converted 333 of 1,720 because the optimiser skipped images
  it had handled before; "force re-optimise" brought it to 1,530 and page image weight from 235 MB to 137 MB.
- **A missing social image tag is not always the audit's doing.** Compare all posts before blaming a restore: on one
  site 2 of 107 posts printed no `og:image`, one of them untouched for a year.
- `wp.js update-post <id> --featured <media id>` sets a featured image (0 removes it).

## Finishing: the library rows of quarantined items (done on a real site 2026-10-02)

After the owner has lived with the quarantine for some days and deletes the quarantine folder, the library items whose
files were moved are still rows in the database: broken thumbnails in the Media Library. The tools never delete; the
owner removes the rows with an SQL file you prepare.

1. **`media-quarantine.js verify` once more, before anything is deleted.** If it reports files missing that are NOT in
   quarantine, ask for those files directly before believing it: on one run five files of one page were "missing",
   all five answered 200 a minute later, and a second full run found 0. A crawl of hundreds of pages meets the odd
   moment where the server does not answer. Two clean facts are needed: the files answer, and a re-run says 0.
2. **Build the list from the plans, then check each item against the site as it is today.** An item goes on the list
   only when: a plan moved its files (`<batch>.plan.json`, the reason `item N` on each file); it still exists in the
   library (`/attachments`); its main file does not answer (HTTP 404, three tries; no clear answer = held back); its
   status in the last audit is UNUSED, or it was hand-picked. Everything else goes to a "held back" file with the
   reason. On the first real run this held back exactly one item: a file that had been restored and was in use.
   Counting trap: a plan made AFTER an earlier batch lists the earlier batch's items again (already-quarantined items
   show as UNUSED with 0 MB), so de-duplicate by item id across plans.
3. **The SQL, in sections the owner runs one at a time**, each with the expected number of rows: a count first
   (changes nothing), `DELETE FROM <prefix>postmeta WHERE post_id IN (…)`, `DELETE FROM <prefix>term_relationships
   WHERE object_id IN (…)`, `DELETE FROM <prefix>posts WHERE post_type = 'attachment' AND ID IN (…)`, a count again
   (expected 0). Chunks of 400 ids. The `post_type = 'attachment'` condition on the posts delete means nothing but a
   media item can go. In a count that joins chunks with `OR`, bracket the whole list:
   `post_type = 'attachment' AND (ID IN (…) OR ID IN (…))`. The owner exports the database first.
4. **Check afterwards**: none of the listed ids is left; EVERY remaining library item's main file answers; the
   database report (`/db`) shows 0 orphan postmeta and 0 orphan term links; `/batches` is empty; `verify` says 0.
   Only then are the Media audit and Media clean-up switches turned off.

Asking the site for a file that is not there costs about two seconds each when WordPress answers the 404 (no static
404 from the web server): 1,240 checks took 40 minutes. Run it in the background and say so.

Real numbers of the finished run: library 1,933 -> 697 items, every one with its file; uploads 2.78 GB -> about 1.2 GB
including the WebP copies made later; quarantine about 2 GB deleted by the owner.

## A graphics size guide for a client's designer (2026-10-07)

Measure, do not guess: `assets/image-slots-measure.js` run in the browser on each important page at a 1920-wide
and a 375-wide viewport lists every visible picture (img and CSS background), the box it fills, the file's own
pixel size and where it sits (hero, column fraction, grid card, blog card, logo). Pictures smaller than their box
are the ones to replace; the recommended supply size is about twice the desktop box for tiles and logos (sharp on
dense screens), 1920x1080 for full-width heroes (phone shows the centre third), one shape per slot type. Deliver as
a doc or PDF with: the size table, per-slot notes, file rules, and the list of pictures measured too small.

## Database weight besides media: form entries

Forminator keeps every submission in `<prefix>frmt_form_entry` + `<prefix>frmt_form_entry_meta` (plus `_views`,
`_reports`). On one site 13,774 entries were 38 MB of an 88 MB database. Clean-up = the owner exports, then runs
`DELETE` on meta, entries, views, reports and `OPTIMIZE TABLE` (InnoDB answers "does not support optimize, doing
recreate + analyze": normal), then counts to 0. Never deleted by the tool.
