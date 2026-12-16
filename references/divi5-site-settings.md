# Divi's site-wide settings over REST: Theme Options, Customizer, Theme Builder templates (plugin >= 2.6.0)

Divi keeps its site-wide settings where an Application Password cannot reach them: the Theme Options panel (ePanel)
saves through wp-admin AJAX with a nonce, the Customizer through its own session, and Divi 5's
`/divi/v1/outside-vb/theme-options/update` (built for Divi's AI agent) wants a cookie nonce and allows 17 keys. Theme
Builder templates (`et_template`) are not in core REST at all. Before 2.6.0 every such change was a list of clicks
for the user. The plugin now does it, with the same guards as a Theme Builder layout write.

## Where the settings live

- **One option, `et_divi`**, holds BOTH the Theme Options values and the Divi Customizer values (Divi stores its
  options "in one row"; `et_get_option( 'x' )` reads `et_divi['x']`). Theme Options keys mostly start with `divi_`
  (`divi_logo`, `divi_fixed_nav`); Customizer keys do not (`primary_nav_bg`, `menu_height`, `header_style`).
- **The forms differ by where the setting comes from, and Divi compares strictly:**
  | Setting kind | Stored as | Example |
  |---|---|---|
  | Theme Options switch (`checkbox`, `checkbox2`) | `'on'` / `'false'` (`'off'` for a few builder fields) | `divi_fixed_nav` |
  | Customizer switch (`wp_validate_boolean`) | real `true` / `false` (`true === et_get_option(...)`) | `show_search_icon`, `vertical_nav` |
  | Customizer number (`absint`, int, float) | a number, no unit | `menu_height` 66, `minimized_menu_height` 40 |
  | Colour (`et_sanitize_alpha_color`) | `#hex`, `rgb(...)`, `rgba(...)` without spaces, or `hsl(from var(--gcid-x) ...)` | `primary_nav_bg` |
  | Choice (`et_sanitize_header_style`, fonts ...) | one of Divi's keys | `header_style` left / centered / split / slide / fullscreen / left-right |
  | Logo (`upload`) | a full URL | `divi_logo` |
  The plugin converts what you send (`on`/`off`, `true`/`false`, `"66"`) into the right form.
- **Not reachable, on purpose:** API keys and passwords (Google Maps key, the Elegant Themes update login, every
  `is_global` option, which lives in other options anyway), the Custom CSS field (it is WordPress's Additional CSS:
  `css-get` / `css-set`), the Integration fields and the AdSense code (code printed into every page; SKILL rule 10:
  JavaScript goes in WPCode).
- **The key list is generated from Divi's own source**, never guessed: `scripts/gen-divi-options.js "<Divi theme
  folder>"` parses `options_divi.php` (Theme Options) and every `add_setting( 'et_divi[...]' )` in `functions.php`
  (Customizer) into `plugin/divi5-builder/inc/divi-options-keys.php` (key, source, control type, Divi's default, how
  Divi cleans it, literal choices, the label shown in wp-admin). 236 keys from Divi 5.18.0. Regenerate after a Divi
  release that adds settings; `scripts/divi-options-test.php <Divi folder>` fails when the committed file is not what
  that Divi gives.

## Finding the key for a setting

`wp.js <site> divi-options-get --schema` lists every key with its label in wp-admin ("Fixed Navigation Bar", "Menu
Height", "Fixed Menu Height", "Primary Color" ...) and its control type and default. An unknown name in a get or a set
comes back with up to five similar keys. Useful ones for the header:

| What the user sees | Key |
|---|---|
| Theme Options > General > Logo | `divi_logo` (URL of a media file) |
| Theme Options > General > Fixed Navigation Bar | `divi_fixed_nav` |
| Customizer > Header & Navigation > Header Format > Header Style | `header_style` |
| ... > Primary Menu Bar > Menu Height / Logo Max Height | `menu_height`, `logo_height` |
| ... > Primary Menu Bar > Background Colour / Text Colour / Active Link Colour | `primary_nav_bg`, `menu_link`, `menu_link_active` |
| ... > Fixed Navigation Settings > Fixed Menu Height / Background / Link Colour | `minimized_menu_height`, `fixed_primary_nav_bg`, `fixed_menu_link` |
| ... > Header Elements > Show Search Icon | `show_search_icon` |
| ... > Mobile Menu > background | `mobile_primary_nav_bg` |
| General Settings > Typography > Header / Body Font | `heading_font`, `body_font` |
| General Settings > Layout > Theme Accent Colour, Link Colour | `accent_color`, `link_color` |

Check a guess with `--schema` before writing: labels repeat ("Background Color" appears for several areas).

## Commands

```bash
node scripts/wp.js <site> divi-options-get [--keys a,b] [--schema] [--json]      # values + the hash
node scripts/wp.js <site> divi-options-set --set divi_fixed_nav=on --set minimized_menu_height=50 \
     --expect-hash <hash> [--dry-run]                                              # or --file values.json
node scripts/wp.js <site> divi-options-backups
node scripts/wp.js <site> divi-options-restore [--index N] [--force] [--dry-run]
```

- **Site-wide.** Every key changes every page. Get a nod from the user before each write, as for a header layout.
- **One call = one decision**, 1 to 25 keys. Values are checked the way Divi checks them, and a value Divi would
  store differently (a colour it rejects, `66px` for a number, a font or header style it does not know, a logo that
  is not a full URL, HTML Divi would strip) is REFUSED with the reason. One refusal = nothing written. Divi only
  reformats one thing silently: spaces in an `rgba(...)` colour, which the answer shows as stored.
- **`--expect-hash`** is the hash `divi-options-get` printed: an md5 over every readable key. Exit 3 STALE = someone
  saved Theme Options or the Customizer since your read: STOP and ask, as for a page (their open panel would save
  over yours).
- **Undo.** Each write keeps the previous values of the keys it changed (a key that was not set is removed again on
  restore). `divi-options-restore` puts back the last write (`--index N` an older one, see `divi-options-backups`); it
  refuses (409 `changed_since`) when one of those keys was changed again since, because restoring would undo that
  too: ask before `--force`. A restore is itself kept, so restoring index 0 again redoes the write. Kept: the newest
  10 writes plus the first write of each of the last 5 days (option `d5b_dopt_backups`).
- **Caches.** The write clears Divi's static CSS files (the Customizer CSS is one), as Divi's own save does. A page
  cache plugin still needs clearing.
- **Divi itself must be loaded** for its cleaners: a REST request on a site where Divi is not the active theme answers
  501 (`no_divi` / `divi_missing`).

## Theme Builder templates

A template (`et_template`) points each of its three areas at a layout and says whether that area shows (the eye icon in
the Theme Builder). Divi's own save (`et_theme_builder_store_template`) writes these post meta, and so does the plugin:

| Meta | Meaning |
|---|---|
| `_et_<area>_layout_id` (`header`, `body`, `footer`) | the layout's id; **0 = no custom layout**: Divi's own header/footer (built from Theme Options and the Customizer), or the post content for the body |
| `_et_<area>_layout_enabled` | `'1'` shown, `'0'` hidden: **nothing at all** in that area, not even Divi's own header |
| `_et_enabled` | the whole template on or off |

So "go back to Divi's default header" is `--header-layout 0` with the header shown, NOT hiding it. Divi only uses a
layout that is published and of the right type; the plugin refuses anything else (`bad_layout`).

```bash
node scripts/wp.js <site> tb-list                               # template ids, and which layouts they use
node scripts/wp.js <site> tb-template-get <id>                  # each area: layout, shown/hidden, what it shows; the hash
node scripts/wp.js <site> tb-template-set <id> --expect-hash <hash> --header-layout 0 --header-enabled on [--dry-run]
node scripts/wp.js <site> tb-template-restore <id> [--force]    # put back what the last tb-template-set replaced
```

- Same guards as above: `--expect-hash` over the template's area meta and its conditions (exit 3 STALE), only the
  values given change, the previous state kept in the template's own meta (`_d5b_prev_template`), restore refused
  when the template changed again since (`--force` to override), a restore redone by restoring again.
- `tb-template-get` warns when the Theme Builder has unsaved changes (Divi keeps an auto-draft Theme Builder post while
  someone works in it): their next save there writes every template from the browser, over a change made here.
- A template used by several pages is site-wide: get a nod first. Which pages a template serves (`use_on`,
  `exclude_from`) is shown, not changed. Creating or deleting templates is not in 2.6.0.

## Worked example: Theme Builder header to Divi's default fixed header (the case that started this, 2026-12-16)

A site wanted Divi's own header with the fixed navigation that shrinks on scroll, instead of a Theme Builder header used
by four templates. The colours and heights below are example values.

1. `tb-list`: find the templates that use the custom header (here four).
2. `divi-options-get --keys divi_logo,divi_fixed_nav,header_style,menu_height,minimized_menu_height,primary_nav_bg,fixed_primary_nav_bg,menu_link,fixed_menu_link --schema`.
3. Show the user the plan; on their nod: `divi-options-set --set divi_logo=<media URL> --set divi_fixed_nav=on --set
   header_style=left --set menu_height=90 --set minimized_menu_height=54 --set primary_nav_bg=#1f2a44 ... --expect-hash <hash>`.
4. For each template: `tb-template-get <id>` then `tb-template-set <id> --expect-hash <hash> --header-layout 0
   --header-enabled on`.
5. Clear the page cache, load the home page and scroll it: the header shrinks to the fixed height.
6. Anything wrong: `divi-options-restore`, and `tb-template-restore <id>` per template.

## Tests

- `php scripts/divi-options-test.php [<Divi theme folder>]`: no site needed. With the Divi folder, Divi's real
  sanitizers decide; also proves the committed key list matches that Divi. Every refusal is checked to write
  nothing; a write WordPress changed on its way is put back. 15 deliberate mutations of `inc/divi-options.php` are
  each caught (2026-12-16).
- `php scripts/permissions-test.php`: the seven routes refuse a contributor and an editor (no `edit_theme_options`).
- **Live, 2026-12-16, plugin 2.6.0 on a Divi 5 site with WP Fastest Cache:** `all` passed (dry run, seven refusals,
  four settings written in Divi's forms and seen on the front end, the default template's header hidden and seen hidden,
  restore / redo / restore), and the site's 236 settings and the template compared identical to a snapshot taken before
  the run. Two lessons: (1) right after a write the cache plugin appended `<!-- DONOTCACHEPAGE is defined as TRUE -->`
  to the REST answer, which broke JSON parsing in wp.js; wp.js now ignores HTML comments around a JSON answer
  (`parseBody`), for every command. (2) The first page load after a restore can still show the old settings; the live
  test reloads up to three times before it judges the front end.
- `node scripts/divi-options-live-test.js <site> options|template|all [--template <id>] --confirm go`: on a dev or
  staging site, changes four settings of four kinds and one template's header, checks Divi's stored forms and the
  front end, and puts everything back (it ends by proving the hashes are the originals). Without `--confirm go` it
  prints the plan and exits 3.
