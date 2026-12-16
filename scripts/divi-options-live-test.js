#!/usr/bin/env node
/*
 * divi-options-live-test.js: prove the Divi settings routes (plugin >= 2.6.0) on a real site, and leave it exactly as
 * it was.
 *
 *   node scripts/divi-options-live-test.js <site> options [--confirm go]
 *   node scripts/divi-options-live-test.js <site> template --template <et_template id> [--confirm go]
 *   node scripts/divi-options-live-test.js <site> all --template <id> [--confirm go]
 *
 * Without --confirm go it prints what it would change and exits 3. Run it on a dev or staging site, while nobody has
 * Theme Options, the Customizer or the Theme Builder open: for a few seconds the site's header changes.
 *
 * options:  reads every setting; a dry run and seven refusals (stale hash, unknown key, a code field, a bad colour, a
 *           number with a unit, a header style Divi does not know, a logo that is not a URL) must change nothing; then ONE
 *           write of four settings of four kinds (an ePanel switch, a Customizer switch, a colour, a number), read back in
 *           Divi's own form, seen on the front end (the colour in Divi's Customizer CSS); restore, redo, restore. END: every
 *           value and the hash are what they were.
 * template: one template's header: shown/hidden flipped and (when it has a custom header) pointed at Divi's own header;
 *           refusals (stale, a layout of the wrong type); front end checked when the template is the default one;
 *           restore, redo, restore. END: the template's hash is what it was.
 * Exit 0 = passed, 1 = a check failed, 2 = usage, 3 = waiting for --confirm go.
 */
const path = require('path'); const https = require('https'); const { execFileSync } = require('child_process');
const args = process.argv.slice(2);
const [site, what] = args;
const opt = (n) => { const i = args.indexOf('--' + n); return i > -1 ? args[i + 1] : undefined; };
const tpl = opt('template');
if (!site || !['options', 'template', 'all'].includes(what) || ((what !== 'options') && !/^\d+$/.test(tpl || ''))) {
  console.error('usage: node divi-options-live-test.js <site> options|template|all [--template <et_template id>] [--confirm go]');
  process.exit(2);
}
const WP = path.join(__dirname, 'wp.js');
const run = (a) => { try { return { ok: true, code: 0, out: execFileSync('node', [WP, site, ...a], { encoding: 'utf8', maxBuffer: 64e6, stdio: ['ignore', 'pipe', 'pipe'] }) }; } catch (e) { return { ok: false, code: e.status, out: String(e.stderr || e.message) }; } };
const J = (a) => { let r = run(a); if (!r.ok && /^(divi-options-get|tb-template-get|tb-list)$/.test(a[0])) r = run(a); if (!r.ok) return { __error: r.out.replace(/\s+/g, ' ').slice(0, 300), __code: r.code }; try { return JSON.parse(r.out); } catch (e) { return { __error: 'not json: ' + r.out.slice(0, 160) }; } };
let failed = 0;
const cleanups = []; // registered after each write that went through; run when a part stops early
const check = (name, ok, detail) => { console.log((ok ? '  PASS  ' : '  FAIL  ') + name + (!ok && detail ? '\n          ' + String(detail).slice(0, 400) : '')); if (!ok) failed++; return ok; };
const fetch = (url) => new Promise((resolve) => {
  https.get(url, { headers: { 'User-Agent': 'divi5-builder-live-test', 'Cache-Control': 'no-cache' } }, (res) => {
    if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) { res.resume(); return resolve(fetch(new URL(res.headers.location, url).href)); }
    const ch = []; res.on('data', (d) => ch.push(d)); res.on('end', () => resolve({ status: res.statusCode, body: Buffer.concat(ch).toString('utf8') }));
  }).on('error', (e) => resolve({ status: 0, body: String(e) }));
});
// The home page and the Customizer CSS Divi links from it (a static file when Divi's "static CSS" is on), cache-busted.
async function frontEnd(base) {
  const bust = 'd5blive=' + Date.now();
  const home = await fetch(base.replace(/\/$/, '') + '/?' + bust);
  let css = '';
  for (const m of home.body.matchAll(/<link[^>]+href=['"]([^'"]*(?:customizer|et-divi-dynamic|et-core-unified)[^'"]*)['"]/g)) {
    const u = new URL(m[1].replace(/&amp;/g, '&'), base).href;
    const r = await fetch(u + (u.includes('?') ? '&' : '?') + bust); css += '\n' + r.body;
  }
  const bodyTag = (home.body.match(/<body[^>]*>/i) || [''])[0];
  return { status: home.status, html: home.body, body: bodyTag, all: home.body + css };
}

const plan = {
  options: 'four Divi settings for a few seconds: divi_fixed_nav (flipped), show_search_icon (flipped), primary_nav_bg (#d5b123), minimized_menu_height (41); then put back',
  template: `template ${tpl}: its header shown/hidden flipped and, if it has a custom header, switched to Divi's own header for a few seconds; then put back`,
};

const tests = {
  async options(base) {
    console.log('\nDivi Theme Options + Customizer');
    const g0 = J(['divi-options-get', '--json']);
    if (!check('read: the route answers (plugin 2.6.0+) with a hash and values', g0.ok && /^[0-9a-f]{32}$/.test(g0.hash || '') && g0.values && g0.values.divi_fixed_nav, g0.__error)) return;
    const before = g0.values; const h0 = g0.hash;
    const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const nowAll = () => J(['divi-options-get', '--json']);
    check('read: no secret-looking key is listed', !Object.keys(before).some((k) => /api_key|apikey|password|integration|custom_css/.test(k)));
    const g1 = J(['divi-options-get', '--keys', 'accent_color,nav_bg', '--json']);
    check('read --keys: only the known key, the unknown one reported with a hint, same hash', g1.ok && same(Object.keys(g1.values), ['accent_color']) && same(g1.unknown, ['nav_bg']) && (g1.hint.nav_bg || []).length > 0 && g1.hash === h0, JSON.stringify(g1).slice(0, 300));

    const val = (k) => (before[k].set ? before[k].value : before[k].default);
    const fixedOn = val('divi_fixed_nav') !== 'false' && val('divi_fixed_nav') !== 'off';
    const searchOn = before.show_search_icon.set ? before.show_search_icon.value !== false : true;
    const set = ['--set', `divi_fixed_nav=${fixedOn ? 'off' : 'on'}`, '--set', `show_search_icon=${searchOn ? 'off' : 'on'}`, '--set', 'primary_nav_bg=#d5b123', '--set', 'minimized_menu_height=41'];

    const dry = J(['divi-options-set', ...set, '--expect-hash', h0, '--dry-run']);
    check('dry run lists the four changes and writes nothing', dry.ok && dry.dry_run && Object.keys(dry.changed).length === 4 && nowAll().hash === h0, dry.__error || JSON.stringify(dry).slice(0, 300));
    const refusals = [
      ['stale hash (exit 3)', [...set, '--expect-hash', '0'.repeat(32)], /STALE/, 3],
      ['unknown key', ['--set', 'nav_bg=#fff', '--expect-hash', h0], /unknown_key/],
      ['a code field (Integration)', ['--set', 'divi_integration_head=<b>x</b>', '--expect-hash', h0], /unknown_key/],
      ['a colour Divi rejects', ['--set', 'primary_nav_bg=reddish', '--expect-hash', h0], /invalid_value/],
      ['a number with a unit', ['--set', 'minimized_menu_height=41px', '--expect-hash', h0], /invalid_value/],
      ['a header style Divi does not know', ['--set', 'header_style=sideways', '--expect-hash', h0], /invalid_value/],
      ['a logo that is not a URL', ['--set', 'divi_logo=javascript:alert(1)', '--expect-hash', h0], /invalid_value/],
    ];
    for (const [name, a, re, code] of refusals) {
      const r = run(['divi-options-set', ...a]);
      check(`refused: ${name}, nothing written`, !r.ok && re.test(r.out) && (!code || r.code === code) && nowAll().hash === h0, r.out.slice(0, 200));
    }

    const w = J(['divi-options-set', ...set, '--expect-hash', h0]);
    cleanups.push(() => { if (nowAll().hash !== h0) { console.log('  CLEANUP  putting the settings back: ' + JSON.stringify(J(['divi-options-restore', '--force'])).slice(0, 160)); } });
    if (!check('write: accepted, four changes, a new hash', w.ok && Object.keys(w.changed || {}).length === 4 && /^[0-9a-f]{32}$/.test(w.new_hash || '') && w.new_hash !== h0, w.__error || JSON.stringify(w).slice(0, 300))) return;
    const after = nowAll();
    if (!check('read after the write answers', after.values, after.__error)) return;
    check('write: stored in Divi\'s own forms ("on"/"false", a boolean, the colour, a number)',
      after.values.divi_fixed_nav.value === (fixedOn ? 'false' : 'on') && after.values.show_search_icon.value === !searchOn &&
      after.values.primary_nav_bg.value === '#d5b123' && after.values.minimized_menu_height.value === 41, JSON.stringify({ f: after.values.divi_fixed_nav, s: after.values.show_search_icon, c: after.values.primary_nav_bg, m: after.values.minimized_menu_height }));
    check('write: every other setting untouched', Object.keys(before).every((k) => ['divi_fixed_nav', 'show_search_icon', 'primary_nav_bg', 'minimized_menu_height'].includes(k) || same(before[k], after.values[k])));
    check('write: the hash it reported is the one GET reads', after.hash === w.new_hash);
    const fe = await frontEnd(base);
    check('front end: the page loads (200)', fe.status === 200, fe.status);
    const tbHeader = /et-tb-has-header/.test(fe.body);
    if (tbHeader) console.log('  note  the home page uses a Theme Builder header: Divi\'s own header colours do not show there; looking for the CSS only');
    check('front end: the fixed navigation follows divi_fixed_nav (body class et_fixed_nav)', /\bet_fixed_nav\b/.test(fe.body) === !fixedOn, fe.body.slice(0, 300));
    check('front end: the new header colour is in Divi\'s Customizer CSS', /#d5b123/i.test(fe.all), 'not found in the home page or its customizer/unified CSS (page cache? Divi static CSS?)');
    const bk = J(['divi-options-backups', '--json']);
    check('backups: the write is backup 0 with its four keys', bk.ok && bk.backups[0] && bk.backups[0].keys.length === 4, JSON.stringify(bk).slice(0, 200));

    const r1 = J(['divi-options-restore']);
    check('restore: accepted', r1.ok && r1.ok === true, r1.__error);
    check('restore: every value and the hash are what they were', same(nowAll().values, before) && nowAll().hash === h0);
    const r2 = J(['divi-options-restore']);
    check('restore again = the write again (undoable)', r2.ok && nowAll().values.primary_nav_bg.value === '#d5b123', r2.__error);
    const r3 = J(['divi-options-restore']);
    const end = nowAll();
    check('restore once more', r3.ok, r3.__error);
    check('END STATE: every Divi setting and the hash are exactly what they were', same(end.values, before) && end.hash === h0, JSON.stringify(Object.keys(before).filter((k) => !same(before[k], end.values[k]))));
    // The first page after a write can still be the old render (seen 2026-12-16 on a site with a page cache plugin, right
    // after Divi's static CSS was cleared), so the front end gets up to three tries, 3 s apart.
    let fe2, tries = 0;
    do { if (tries) await new Promise((r) => setTimeout(r, 3000)); fe2 = await frontEnd(base); tries++; }
    while (tries < 3 && (/#d5b123/i.test(fe2.all) || /\bet_fixed_nav\b/.test(fe2.body) !== fixedOn));
    if (tries > 1) console.log(`  note  the front end needed ${tries} loads to show the restored settings`);
    check('END STATE: the test colour is gone from the front end', !/#d5b123/i.test(fe2.all));
    check('END STATE: the fixed navigation is as it was', /\bet_fixed_nav\b/.test(fe2.body) === fixedOn, fe2.body.slice(0, 300));
  },

  async template(base) {
    console.log(`\nTheme Builder template ${tpl}`);
    const t0 = J(['tb-template-get', tpl, '--json']);
    if (!check('read: the route answers (plugin 2.6.0+)', t0.ok && /^[0-9a-f]{32}$/.test(t0.hash || ''), t0.__error)) return;
    if (t0.theme_builder_has_unsaved_draft) console.log('  note  the Theme Builder has unsaved changes on this site (someone has it open?): a save there would overwrite this test');
    const h0 = t0.hash; const hd = t0.areas.header;
    const flip = hd.enabled ? 'off' : 'on';
    const toDefault = hd.layout_id > 0;
    const a = ['--header-enabled', flip, ...(toDefault ? ['--header-layout', '0'] : [])];
    const dry = J(['tb-template-set', tpl, ...a, '--expect-hash', h0, '--dry-run']);
    check('dry run lists the changes and writes nothing', dry.ok && dry.dry_run && Object.keys(dry.changed).length === (toDefault ? 2 : 1) && J(['tb-template-get', tpl, '--json']).hash === h0, dry.__error || JSON.stringify(dry).slice(0, 300));
    const st = run(['tb-template-set', tpl, ...a, '--expect-hash', 'f'.repeat(32)]);
    check('refused: stale hash (exit 3), nothing written', !st.ok && st.code === 3 && J(['tb-template-get', tpl, '--json']).hash === h0, st.out.slice(0, 200));
    const list = J(['tb-list', '--json']);
    const footer = (list.items || []).find((x) => x.type === 'et_footer_layout' && x.status === 'publish');
    if (footer) {
      const bad = run(['tb-template-set', tpl, '--header-layout', String(footer.id), '--expect-hash', h0]);
      check('refused: a footer layout as the header, nothing written', !bad.ok && /bad_layout/.test(bad.out) && J(['tb-template-get', tpl, '--json']).hash === h0, bad.out.slice(0, 200));
    }
    const w = J(['tb-template-set', tpl, ...a, '--expect-hash', h0]);
    cleanups.push(() => { if (J(['tb-template-get', tpl, '--json']).hash !== h0) { console.log('  CLEANUP  putting the template back: ' + JSON.stringify(J(['tb-template-restore', tpl, '--force'])).slice(0, 160)); } });
    if (!check('write: accepted with a new hash', w.ok && w.new_hash && w.new_hash !== h0, w.__error || JSON.stringify(w).slice(0, 300))) return;
    const t1 = J(['tb-template-get', tpl, '--json']);
    if (!check('read after the write answers', t1.areas, t1.__error)) return;
    check('write: the header is ' + (flip === 'on' ? 'shown' : 'hidden') + (toDefault ? ' and points at Divi\'s own header (layout 0)' : ''),
      t1.areas.header.enabled === (flip === 'on') && (!toDefault || t1.areas.header.layout_id === 0), JSON.stringify(t1.areas.header));
    check('write: body, footer and conditions untouched', JSON.stringify([t1.areas.body, t1.areas.footer, t1.use_on, t1.exclude_from]) === JSON.stringify([t0.areas.body, t0.areas.footer, t0.use_on, t0.exclude_from]));
    if (t0.default) {
      const fe = await frontEnd(base);
      const hasTb = /et-tb-has-header/.test(fe.body), disabled = /et-tb-header-disabled/.test(fe.body);
      // header hidden -> body class et-tb-header-disabled; Divi's own header (layout 0, shown) -> no TB header class at all.
      const ok = flip === 'off' ? disabled : (toDefault ? !hasTb : true);
      check('front end (default template): the home page follows the change', fe.status === 200 && ok, `status ${fe.status}, et-tb-has-header ${hasTb}, et-tb-header-disabled ${disabled}`);
    } else console.log('  note  not the default template: the front end is not checked (which pages it serves depends on its conditions)');
    const r1 = J(['tb-template-restore', tpl]);
    check('restore: the template hash is what it was', r1.ok && J(['tb-template-get', tpl, '--json']).hash === h0, r1.__error);
    const r2 = J(['tb-template-restore', tpl]);
    check('restore again = the write again (undoable)', r2.ok && J(['tb-template-get', tpl, '--json']).hash === w.new_hash, r2.__error);
    const r3 = J(['tb-template-restore', tpl]);
    const end = J(['tb-template-get', tpl, '--json']);
    check('END STATE: the template is exactly what it was', r3.ok && end.hash === h0 && JSON.stringify(end.areas) === JSON.stringify(t0.areas), JSON.stringify(end.areas));
  },
};

(async () => {
  const parts = what === 'all' ? ['options', 'template'] : [what];
  if (opt('confirm') !== 'go') {
    console.log(`PLAN on ${site} (nothing done yet):`);
    for (const p of parts) console.log('  - ' + plan[p]);
    console.log('Run again with --confirm go, on a dev or staging site, while nobody has Theme Options, the Customizer or the Theme Builder open.');
    process.exit(3);
  }
  const me = J(['whoami']);
  if (!me.ok) { console.error('whoami failed: ' + me.__error); process.exit(1); }
  for (const p of parts) {
    try { await tests[p](me.site); } catch (e) { check(`${p}: no crash`, false, e.stack); }
    // A part that stopped early (a failed check that returns, or a crash) must still leave the site as it was.
    while (cleanups.length) { try { cleanups.pop()(); } catch (e) { check('cleanup ran', false, e.message); } }
  }
  console.log(failed ? `\n${failed} FAILED` : '\nALL PASSED (site left as it was)');
  process.exit(failed ? 1 : 0);
})();
