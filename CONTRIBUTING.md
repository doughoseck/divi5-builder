# Contributing to divi5-builder

Thanks for helping extend this! The most useful contributions are **new module
support** and **fixes for Divi 5 serialization changes**. This guide covers how to
add them reliably.

## Ground rules (non-negotiable)

These keep generated pages editable and re-themeable in the Divi Visual Builder —
please don't send PRs that break them:

1. **No inline CSS.** Never emit `style="..."` in module content. Style through
   module settings (the `decoration.*` objects the compiler builds). The one
   exception is a deliberate `code` module. Run the check in "Testing" below.
2. **Global variables/presets over literals.** Colours reference `gcid-*` names,
   fonts reference global family names. Only set a typography prop when it must
   deviate from the module's preset (setting a value pins it and breaks global
   inheritance).
3. **Native modules first.** Reach for `code` only when there's no native
   equivalent. Fractional flex for content rows, CSS Grid for card/looped grids.

Full rationale is in `SKILL.md` ("Styling rules — NON-NEGOTIABLE").

## The reverse-engineering loop (how to add a module)

Never guess a module's attribute keys — read them from a real one:

1. In the Divi Visual Builder, add the module to a scratch page and configure the
   fields you want to support. Save.
2. Dump its exact serialization:
   ```bash
   node scripts/wp.js <site> dump-blocks <pageId>          # full attrs
   node scripts/wp.js <site> dump-blocks <pageId> --tree   # structure only
   ```
3. Add a small builder function in `scripts/divi.js` following the existing ones
   (map a compact spec → the block's `content`/`decoration`/`advanced` keys), wire
   it into the `buildModule` switch, and document the keys in
   `references/divi5-modules-verified.md`.
4. Prefer a thin passthrough for rarely-used fields (see how `filtergrid` and
   `exwo_options`-style arrays are passed verbatim) so contributors don't have to
   model every option.

Mark anything you couldn't verify against a live block as `[verify-live]` in the
reference docs — honesty about confidence matters here.

## Dev setup

- **Node.js 18+** (built-ins only — no `npm install`).
- A **Divi 5** test site + a WordPress **Application Password** (admin user).
- Credentials: copy `.web-creds.example.txt` to `~/.web-creds.txt` (or set
  `WEB_CREDS_PATH`). **Never commit it.**
- Install the plugin (`divi5-builder.zip`, built with `node scripts/build-plugin-zips.js`) on the test site.

## Testing

Before opening a PR:

1. **Compile the example** (must succeed, and emit zero inline CSS):
   ```bash
   node scripts/divi.js compile examples/spec.json --out /tmp/out.html
   grep -c 'style=' /tmp/out.html      # expect 0
   ```
2. **Offline suites** (no site needed), all must pass:
   ```bash
   node scripts/compile-test.js && node scripts/preset-spec-test.js && node scripts/catalog-test.js
   node scripts/variable-refs-test.js   # Divi 5.18 variables in values, byte for byte vs a builder-saved page; the math-operator warning
   node scripts/stale-guard-test.js   # page/post/canvas writes refuse when the content changed since the read
   node scripts/spec-check-test.js    # unknown spec keys are reported; every documented example checks clean
   node scripts/blocks-test.js        # block-level edits leave the rest of the page byte for byte
   node scripts/vb-resave-check-test.js   # the Visual Builder re-save comparison, on a real Divi 5.15.1 before/after pair
   node scripts/site-care/media-audit-test.js && node scripts/site-care/site-updates-test.js
   node scripts/switch-advice-test.js    # what the scripts say when a switch is off
   node scripts/plugin-live-check-test.js    # the read-only live check (plugin-live-check.js <site>): GET only, exit 0/1/2
   node scripts/abilities-live-check-test.js   # the read-only abilities check (abilities-live-check.js <site>): GET only, exit 0/1/2
   node scripts/abilities-live-write-test.js   # the live write script (abilities-live-write.js <site> <step>) against the fake site: only d5b-live- items, previews then --confirm, exit 0/1/2/3
   node scripts/abilities-live-site-test.js    # the live site script (abilities-live-site.js <site> <step>) against the fake site: changes and puts back, homepage needs --confirm go, exit 0/1/2/3
   node scripts/abilities-live-maint-test.js   # the live maintenance script (abilities-live-maint.js <site> <step>) against the fake site: hello-dolly and d5b-live-user only, kept copies asserted, exit 0/1/2/3
   node scripts/build-plugin-zips-test.js
   php scripts/permissions-test.php && php scripts/double-load-test.php && php scripts/media-quarantine-test.php && php scripts/media-audit-test.php
   php scripts/site-updates-test.php
   node scripts/site-care/hook-profiler.js gen <empty-dir> && php scripts/site-care/hook-profiler-test.php <empty-dir>   # generate the profiler, then check it
   php scripts/plugin-switches-test.php && php scripts/plugin-takeover-test.php && php scripts/plugin-settings-test.php && php scripts/plugin-anysite-test.php
   php scripts/plugin-uninstall-test.php   # deleting the plugin removes its options (every site of a network too)
   php scripts/plugin-abilities-switches-test.php && php scripts/plugin-abilities-gate-test.php && php scripts/plugin-abilities-audit-test.php && php scripts/plugin-abilities-content-test.php && php scripts/plugin-abilities-site-test.php && php scripts/plugin-abilities-divi-test.php && php scripts/plugin-abilities-history-test.php && php scripts/plugin-abilities-confirm-test.php && php scripts/plugin-abilities-blocks-test.php && php scripts/plugin-abilities-write-posts-test.php && php scripts/plugin-abilities-write-comments-test.php && php scripts/plugin-abilities-write-media-test.php && php scripts/plugin-abilities-write-terms-test.php && php scripts/plugin-abilities-write-menus-test.php && php scripts/plugin-abilities-write-divi-test.php && php scripts/plugin-abilities-risky-test.php && php scripts/plugin-abilities-write-settings-test.php && php scripts/plugin-abilities-write-appearance-test.php && php scripts/plugin-abilities-write-widgets-test.php && php scripts/plugin-abilities-write-site-test.php && php scripts/plugin-abilities-write-templates-test.php && php scripts/plugin-abilities-registry-test.php   # the AI abilities: reads, then the change history, confirmation codes, block edits and every write
   php scripts/plugin-abilities-maint-test.php && php scripts/plugin-abilities-write-plugins-test.php && php scripts/plugin-abilities-write-themes-test.php && php scripts/plugin-abilities-write-core-test.php && php scripts/plugin-abilities-write-users-test.php && php scripts/plugin-abilities-write-email-test.php   # the 2.4.0 maintenance abilities: page checks, kept copies and store caps, plugins, themes, core, users, email
   php -d max_execution_time=60 scripts/plugin-updater-test.php   # 2.5.0: updates from GitHub Releases (the update_plugins_github.com answer, validation, the 12 h cache, must-use copies)
   php -d max_execution_time=120 scripts/plugin-divi-read-test.php   # 2.7.0: the Divi reads (tree, block, interactions, find): addresses, hash, who may read, paging, category switches
   ```
   Two more need arguments (a WordPress `wp-includes` folder, a Divi 5 theme folder) and are optional:
   `php scripts/tree-guard-test.php <wp-includes> <sent.html> <stored.html>` and `php scripts/ds-write-test.php "<Divi theme folder>"`.
   A change to the design-system writes runs `ds-write-test.php` against BOTH a Divi 5.18 and a 5.15 copy (nested variables
   need 5.18 for Divi's own reference finder; 5.15 proves the fallback).
   Anything that changes a write path in `wp.js` needs a case in `stale-guard-test.js`, which runs `wp.js`
   against a fake WordPress (state in a JSON file) so a "save in the builder" can be simulated.
3. **Live round-trip** for anything new — create a draft, flip Divi mode, verify it
   renders as native modules, then delete:
   ```bash
   node scripts/wp.js <site> create-page --title "PR test" --content-file /tmp/out.html --status draft
   node scripts/wp.js <site> set-builder <id>
   node scripts/wp.js <site> rendered <id>     # real et_pb_* output, no leaked <!-- wp:divi comments
   node scripts/wp.js <site> delete-page <id> --force
   ```
4. **New Divi release?** Run the [per-release checklist](references/divi-release-checklist.md) (catalogue, round
   trip, Visual Builder re-save with `scripts/vb-resave-check.js`) and add a row to the README's "Verified on" table.

## Pull requests

- Keep PRs focused (one module or fix). Update `references/` for any new keys.
- Note the Divi version you verified against (it moves fast).
- **Never commit** credentials, `snapshots/`, private page content, real site URLs,
  or client data. `.gitignore` blocks the obvious cases — double-check your diff.
- Match the existing code style (plain Node, small functions, terse comments).

## Adding a route to the plugin

Plugin code lives in `plugin/divi5-builder/`. Put a new REST route in the matching file in
`plugin/divi5-builder/parts/` (`page-building.php`, `media-audit.php`, `media-clean-up.php` or
`updates.php`). A route in one of the three switch parts must not exist while its switch is off;
`scripts/plugin-switches-test.php` covers that.

## Releasing the plugin

Sites running the plugin (2.5.0 and later) learn about a new version from `plugin/update.json` on `main`
and download the zip from the GitHub release it names, checking its sha256 first. So the json is part of
the release and is never edited by hand: the build writes it.

1. **Bump the version** in the three places that must agree: the `Version:` header and `D5B_VERSION` in
   `plugin/divi5-builder/divi5-builder.php`, and `Stable tag:` in `plugin/divi5-builder/readme.txt`
   (plus its changelog entry). **Commit** the bump and every other change under `plugin/divi5-builder/`:
   in a git checkout the build zips only what git tracks, and STOPs (writing nothing) while anything
   there, or `LICENSE`, is untracked, ignored or not committed. It names those files.
2. **Build with the tag** of the release you are about to create (the date, `.2` for a second one that day):
   ```bash
   node scripts/build-plugin-zips.js --tag v2026.11.05 --out <a folder outside the repo>
   ```
   Only a `--tag` build writes `plugin/update.json` (version, tag, asset URL, sha256 of the zip). The json
   must point at the tag you are about to create. Without `--tag` the build writes the zip, the loader and
   an `update.json` into `--out` only, for a look, and never touches the repository's copy.
3. **Commit `plugin/update.json`** in the same PR as the bump. `node scripts/build-plugin-zips-test.js`
   holds the committed json to the release rule: when its `version` equals the plugin header's, its
   `sha256` must be that of a build of the commit; when they differ, the header must be the newer one.
4. **Merge**, then build again from `main` into the release folder (no `--tag` needed now). The zip is
   reproducible, so its bytes and its sha256 are the ones in the json; `git status` stays clean.
5. **Publish**: `gh release create v2026.11.05 <folder>/divi5-builder.zip <folder>/divi5-builder-loader.php`
   with the changelog as notes. Only those two files are release assets; `update.json` is not one.

Between the merge and the release a site that checks sees the new version but gets a 404 on "Update now";
it simply tries again later. Keep that gap to minutes.

**A change under `plugin/` reaches `main` only together with a version bump and a `--tag` build** (the
release rule above: a plugin change without a bump fails `build-plugin-zips-test.js`, on purpose). Every
site reads `plugin/update.json` from `main`, so its sha256 must stay that of the released asset until the
next release. Between releases, work on `plugin/` stays on branches. `.gitattributes` keeps `LICENSE`,
`plugin/` and the json at LF line ends on every checkout, and the build also turns CRLF into LF in every
file without a NUL byte, so a zip built on any machine has the release asset's bytes.

## Security

Report vulnerabilities privately, never in a public issue: see [SECURITY.md](SECURITY.md)
(GitHub Security tab -> "Report a vulnerability"). Any change to a PHP plugin's routes
must keep `php scripts/permissions-test.php` passing, and new routes need cases in it.

This tool holds
site credentials at runtime — treat the creds file and any dumped page content as
secret and keep them out of git.
