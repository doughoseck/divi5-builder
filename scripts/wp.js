#!/usr/bin/env node
/*
 * wp.js — minimal WordPress REST client for the divi5-builder skill.
 *
 * Reads credentials from ~/.web-creds.txt (or WEB_CREDS_PATH) at runtime and builds a
 * Basic-auth header IN MEMORY. The Application Password is NEVER printed,
 * echoed, logged, or placed in argv/output. Read -> use -> discard.
 *
 * Usage:
 *   node wp.js <site> whoami
 *   node wp.js <site> list-pages
 *   node wp.js <site> get-page <id> [--raw | --out F]   # summary with the content HASH; --raw = content byte for byte
 *   --- Content writes are stale-guarded: they need the hash from the read you based the change on ---
 *   --- (get-page / get-post / get-canvas, or md5 of their --raw output); exit 3 = changed since then.   ---
 *   --- --force overwrites anyway. What a content write replaces is kept in ~/.divi5-builder/backups/. ---
 *   node wp.js <site> rendered <id>                # server-rendered Divi HTML (proof of render)
 *   node wp.js <site> builder-version              # detect site's Divi builderVersion
 *   node wp.js <site> global-colors                # discover gcid global-color IDs in use
 *   node wp.js <site> create-page --title T --content-file F [--status draft|publish] [--slug S]
 *   node wp.js <site> update-page <id> [--title T] [--content-file F --expect-hash H | --force] [--status ...]
 *                                                  # to change ONE section/module of it: blocks.js (header there)
 *   node wp.js <site> delete-page <id> [--force]   # --force = permanent (skip trash)
 *   node wp.js <site> set-homepage <id>            # show_on_front=page, page_on_front=id
 *   node wp.js <site> reset-homefront              # show_on_front=posts (undo)
 *   node wp.js <site> upload-media <filepath> [--alt "..."]
 *   node wp.js <site> list-categories              # id, post count, name, slug
 *   node wp.js <site> set-post-categories <id> --names "Setup,How it works"
 *                                                  # resolves names to ids, creating any that are missing
 *   --- Canvases (popups, off-canvas menus; see references/divi5-interactions-canvases.md) ---
 *   node wp.js <site> list-canvases                # id | status | modified | title
 *   node wp.js <site> get-canvas <id> [--raw | --out F]
 *   node wp.js <site> create-canvas --title T --content-file F
 *   node wp.js <site> update-canvas <id> --content-file F (--expect-hash H | --force) [--title T]
 *   node wp.js <site> link-canvas <canvas_id> <parent_id>   # parent = page, a Theme Builder layout, or "global"
 *   --- Read a Divi document without downloading it (plugin >= 2.7.0; read-only; pages, posts, TB layouts, canvases, Library) ---
 *   node wp.js <site> tree <id> [--json]           # every block: address, label, #id, .classes, links, targets, hidden, presets + hash
 *   node wp.js <site> block-get <id> --at A        # one block's settings (A = 3.2.1.4, label:Name or #css-id)
 *   node wp.js <site> interactions <id>            # who opens what: triggers, targets resolved to this doc/canvases, missing, untargeted
 *   node wp.js <site> find [--q TEXT] [--block divi/button,...] [--id N] [--types page,et_body_layout] [--after ID] [--json]
 *                                                  # blocks whose type/settings match, one doc or site-wide (50 docs a call; --after = next_after)
 *   --- Theme Builder (needs divi5-builder-rest.php >= 1.5; see SKILL.md) ---
 *   node wp.js <site> plugin-version               # which divi5-builder plugin version is installed
 *   node wp.js <site> status                       # the plugin's status route: version, which switches are on (read-only)
 *   node wp.js <site> tb-list [--json]             # templates + layouts, each layout's format and hash
 *   node wp.js <site> tb-get <id> [--out F]        # raw layout content + the hash tb-set needs
 *   node wp.js <site> tb-set <id> --content-file F --expect-hash H [--dry-run] [--mark-divi5]
 *                                                  # SITE-WIDE write; refuses if the layout changed since tb-get
 *   node wp.js <site> tb-restore <id>              # put back what the last tb-set replaced
 *   --- Theme Builder templates (plugin >= 2.6.0): header/body/footer of one template. SITE-WIDE, get a nod first ---
 *   node wp.js <site> tb-template-get <id> [--json]   # which layout each area uses, shown or hidden, and the hash
 *   node wp.js <site> tb-template-set <id> --expect-hash H [--header-layout N] [--header-enabled on|off]
 *            [--body-layout N] [--body-enabled on|off] [--footer-layout N] [--footer-enabled on|off] [--enabled on|off] [--dry-run]
 *                                                  # layout 0 = Divi's own header/footer; enabled off = nothing shown
 *   node wp.js <site> tb-template-restore <id> [--force] [--dry-run]   # put back what the last tb-template-set replaced
 *   --- Divi Theme Options + Customizer (plugin >= 2.6.0). SITE-WIDE: get a nod first ---
 *   node wp.js <site> divi-options-get [--keys a,b] [--schema] [--json]   # values + the hash a write needs
 *   node wp.js <site> divi-options-set --set key=value [--set ...] [--file values.json] --expect-hash H [--dry-run]
 *                                                  # exit 3 = STALE (saved in wp-admin since): stop and ask
 *   node wp.js <site> divi-options-backups         # what each write changed
 *   node wp.js <site> divi-options-restore [--index N] [--force] [--dry-run]   # put one write's keys back
 *   --- Site-wide Custom CSS (needs divi5-builder-rest.php >= 1.7) ---
 *   node wp.js <site> css-get [--raw]              # Divi Theme Options -> Custom CSS, as JSON or raw text
 *   node wp.js <site> css-set --file style.css [--append]
 *                                                  # replaces by default; --append adds to what's there
 *   --- Design system (read needs >= 1.6, writes need >= 1.8; see references/divi5-presets-variables.md) ---
 *   node wp.js <site> design-system [--full | --json]   # every preset, variable and global colour, with ids
 *   node wp.js <site> ds-selftest                  # run BEFORE the first write on a site: proves the preset split
 *   node wp.js <site> ds-color-set --label L --color C [--id gcid-x] [--dry-run]
 *   node wp.js <site> ds-variable-set --type numbers --label L --value V [--id gvid-x] [--dry-run]
 *                                                  # V may nest variables (Divi 5.18, plugin >= 2.0.1): "{{gvid-x}} * -1",
 *                                                  # "clamp( {{gvid-min}}, 4vw, {{gvid-max}})"; sent as Divi's token
 *   node wp.js <site> ds-variable-archive --id gvid-x [--dry-run]   # delete one variable, the builder's way (mu-plugin >= 1.8.4)
 *                                                  # refused (409, users listed) while an active variable uses it (>= 2.0.1)
 *   node wp.js <site> ds-preset-set --file preset.json [--dry-run] [--summary]
 *   node wp.js <site> ds-backups [--store S --index N]  # what was kept before each write
 *   node wp.js <site> ds-restore --store S --index N    # put a whole store back
 *                                                  # writes add or update ONE item; same name/label = update
 *   --- Any other REST route, read only ---
 *   node wp.js <site> rest-get <path> [--out f]    # GET /wp-json/<path>, e.g. wp-media-audit/v1/info (used by media-audit.js)
 *   node wp.js <site> rest-post wp/v2/<route> --data-file body.json [--out f]   # POST to a core content route (custom post types, ACF fields, terms)
 *   node wp.js <site> rest-post wp-abilities/v1/abilities/divi5-builder/<name>/run --data-file body.json   # run a divi5-builder write ability: body is {"input":{...}}
 *   node wp.js <site> rest-post wp-abilities/v1/abilities/rank-math/<name>/run --vendor rank-math --data-file body.json   # another vendor's ability, named exactly (no divi5-builder history for its writes)
 *   node wp.js <site> rest-post rankmath/v1/updateMeta --namespace rankmath/v1 --data-file body.json   # one route of a plugin's own REST namespace, named exactly (its rules, its undo)
 *   node wp.js <site> quarantine move|restore --data-file f.json   # used by media-quarantine.js; moves files, never deletes
 *
 * Output is compact JSON or plain lines on stdout; errors to stderr, exit 1.
 */
const fs = require('fs');
const path = require('path');
const os = require('os');
const https = require('https');
const crypto = require('crypto');
const { URL } = require('url');
const { adviceFor } = require('./switch-advice.js');

// Default: .web-creds.txt in the user's home folder. Node does not expand "~", so it is done here
// (also for a WEB_CREDS_PATH that starts with "~").
const CREDS_PATH = (process.env.WEB_CREDS_PATH || '~/.web-creds.txt').replace(/^~(?=$|[\\/])/, os.homedir());

// The creds file holds Application Passwords: on macOS/Linux, warn when other users on the computer can read it
// (issue #22). Windows does not use these permission bits (every file reports as readable), so there the advice is
// documentation only: keep the file in your own user folder. D5B_PERMS_PLATFORM lets the test run the check anywhere.
function warnCredsPerms(file) {
  if ((process.env.D5B_PERMS_PLATFORM || process.platform) === 'win32') return;
  let st; try { st = fs.statSync(file); } catch (e) { return; }
  if (st.mode & 0o077) process.stderr.write(`WARNING: ${file} can be read by other users on this computer (mode ${(st.mode & 0o777).toString(8)}). ` +
    `It holds Application Passwords: run  chmod 600 "${file}"\n`);
}

function parseCreds(site) {
  let txt;
  try { txt = fs.readFileSync(CREDS_PATH, 'utf8'); }
  catch (e) { die(`cannot read creds file at ${CREDS_PATH}: ${e.message}`); }
  warnCredsPerms(CREDS_PATH);
  const sections = {};
  let cur = null;
  for (const line of txt.split(/\r?\n/)) {
    const s = line.trim();
    const m = s.match(/^\[(.+)\]$/);
    if (m) { cur = m[1]; sections[cur] = {}; continue; }
    const kv = s.match(/^(\w+)\s*=\s*(.+)$/);
    if (kv && cur) sections[cur][kv[1]] = kv[2].trim();
  }
  const c = sections[site];
  if (!c) die(`no [${site}] section in creds file. Sections: ${Object.keys(sections).join(', ')}`);
  if (!c.url || !c.user || !c.pass) die(`[${site}] missing url/user/pass`);
  return c;
}

function die(msg) { process.stderr.write('ERROR: ' + msg + '\n'); process.exit(1); }

// The last line of an HTTP error: "ERROR-JSON: " and the error's code, its HTTP status and the history row its data names,
// as JSON (null when the body is not a WordPress error). The scripts read these from here, never from the cut body text.
function errJson(json) {
  let o = null;
  if (json && typeof json === 'object' && typeof json.code === 'string') {
    const d = json.data && typeof json.data === 'object' ? json.data : {};
    o = { code: json.code };
    if (Number.isInteger(d.status)) o.status = d.status;
    if (Number.isInteger(d.history_id) && d.history_id > 0) o.history_id = d.history_id;
  }
  return '\nERROR-JSON: ' + JSON.stringify(o);
}

// Build auth header in memory; never returned to caller as a string that gets logged.
function authHeader(c) {
  return 'Basic ' + Buffer.from(c.user + ':' + c.pass.replace(/\s+/g, '')).toString('base64');
}

function request(method, urlStr, headers, body) {
  return new Promise((resolve, reject) => {
    const u = new URL(urlStr);
    const opts = { method, hostname: u.hostname, path: u.pathname + u.search,
      headers: Object.assign({ 'User-Agent': 'divi5-builder' }, headers) };
    const req = https.request(opts, (res) => {
      const chunks = [];
      res.on('data', (d) => chunks.push(d));
      res.on('end', () => resolve({ status: res.statusCode, body: Buffer.concat(chunks) }));
    });
    req.on('error', reject);
    if (body) req.write(body);
    req.end();
  });
}

// The JSON of a REST answer, or null. A page cache plugin can append an HTML comment to EVERY answer, the REST API's
// too (WP Fastest Cache: "<!-- DONOTCACHEPAGE is defined as TRUE -->", seen 2026-12-16 right after Divi's static CSS
// was cleared), which made the answer unreadable here. Comments before or after the JSON are ignored; nothing else is.
function parseBody(text) {
  try { return JSON.parse(text); } catch (e) { /* try without cache-plugin comments */ }
  const t = String(text).replace(/^(\s*<!--[\s\S]*?-->)+/, '').replace(/(<!--[\s\S]*?-->\s*)+$/, '');
  if (t === text) return null;
  try { return JSON.parse(t); } catch (e) { return null; }
}

async function jreq(method, url, c, payload) {
  const headers = { Authorization: authHeader(c) };
  let body = null;
  if (payload) { body = Buffer.from(JSON.stringify(payload)); headers['Content-Type'] = 'application/json'; headers['Content-Length'] = body.length; }
  const r = await request(method, url, headers, body);
  const text = r.body.toString('utf8');
  const json = parseBody(text);
  if (r.status >= 400) die(`HTTP ${r.status} ${method} ${url.replace(c.url, '')}\n${text.slice(0, 500)}${errJson(json)}`);
  return json !== null ? json : text;
}

// A design-system write whose refusal is explained, not dumped: the plugin's 400 bad_references (nested variables:
// each bad reference and why) and 409 variable_in_use (the variables that still use it, by id and label). Any other
// error is printed like jreq does. Exits 1 on a refusal; nothing was written.
async function dsWrite(url, c, payload) {
  const body = Buffer.from(JSON.stringify(payload));
  const r = await request('POST', url, { Authorization: authHeader(c), 'Content-Type': 'application/json', 'Content-Length': body.length }, body);
  const text = r.body.toString('utf8');
  const json = parseBody(text);
  if (r.status < 400) return json !== null ? json : text;
  const d = (json && json.data) || {};
  if (json && json.code === 'variable_in_use') {
    const deps = (d.dependents || []).map((x) => `  ${x.id}  "${x.label}"  (${x.type}${x.direct === false ? ', indirectly' : ''})`);
    die(`HTTP ${r.status} variable_in_use: ${d.id || payload.id} is still used by ${deps.length} active variable(s); nothing was written.\n${deps.join('\n')}\nChange or archive those first (wp.js <site> design-system lists them).`);
  }
  if (json && json.code === 'value_too_complex') {
    const ids = (d.ids || []).join(', ') || (payload.id || payload.label || 'this value');
    die(`HTTP ${r.status} value_too_complex: the value of ${ids} is too convoluted to check for variable references; simplify it. Nothing was written.`);
  }
  if (json && json.code === 'bad_references') {
    die(`HTTP ${r.status} bad_references: nothing was written.\n${(d.references || []).map((x) => `  ${x.id}: ${x.problem}: ${x.message}`).join('\n')}`);
  }
  die(`HTTP ${r.status} POST ${url.replace(c.url, '')}\n${text.slice(0, 500)}${errJson(json)}`);
}

// A Divi settings write (divi-options-*, tb-template-*, plugin >= 2.6.0) whose refusals are explained. 409 stale = the
// settings or the template were saved since the read: exit 3, STOP and ask, as for a page. Nothing is written on any refusal.
async function optWrite(url, c, payload, what) {
  const body = Buffer.from(JSON.stringify(payload));
  const r = await request('POST', url, { Authorization: authHeader(c), 'Content-Type': 'application/json', 'Content-Length': body.length }, body);
  const text = r.body.toString('utf8');
  const json = parseBody(text);
  if (r.status < 400) return json !== null ? json : text;
  const d = (json && json.data) || {};
  if (r.status === 404 && json && json.code === 'rest_no_route') die(`HTTP 404: this site's divi5-builder plugin has no such route. ${what} need plugin 2.6.0 or later (wp.js <site> plugin-version).`);
  if (json && json.code === 'stale') {
    process.stderr.write(`STALE: ${what} changed since you read them (current hash ${d.current_hash || '?'}).\n` +
      `Nothing was written. STOP and ask the user: someone may be working in Theme Options, the Customizer or the Theme\n` +
      `Builder right now, and their next save there writes over yours. When they confirm they are done, read again and\n` +
      `redo the change on top of theirs, once.\n`);
    process.exit(STALE_EXIT);
  }
  if (json && json.code === 'changed_since') die(`HTTP 409 changed_since: ${json.message}\nNothing was written. Ask the user before restoring with --force: it would also undo their later change.`);
  if (json && json.code === 'unknown_key') {
    const hint = Object.entries(d.hint || {}).map(([k, v]) => `  ${k}: ${v.length ? 'maybe ' + v.join(', ') : 'no similar key'}`).join('\n');
    die(`HTTP 400 unknown_key: ${json.message}. Nothing was written.\n${hint}\n(divi-options-get --schema lists every key with its label in wp-admin)`);
  }
  if (json && json.code === 'invalid_value') die(`HTTP 400 invalid_value: ${json.message}`);
  die(`HTTP ${r.status} POST ${url.replace(c.url, '')}\n${text.slice(0, 500)}${errJson(json)}`);
}

// ---- Stale-write guard for pages, posts and canvases (issue #14) ------------------------------------
// The content hash is the MD5 of the raw content exactly as stored (`content.raw`), the same scheme as the
// Theme Builder's tb-get / tb-set. Every get command prints it, and `--raw` prints the content byte for
// byte, so a script can also take md5(what it read). A content write re-reads the post just before
// writing and refuses (exit 3) when the hash differs: someone saved it in the Visual Builder since.
// What it replaces is always kept first, in WP_BACKUP_DIR (default ~/.divi5-builder/backups/<site>/).
// A small window remains between that re-read and the write; the check is client-side, no plugin needed.
const md5 = s => crypto.createHash('md5').update(String(s), 'utf8').digest('hex');
const STALE_EXIT = 3;

async function guardContentWrite({ c, api, site, kind, id, f }) {
  const cur = await jreq('GET', `${api}/${kind}/${id}?context=edit&_fields=content,modified_gmt`, c);
  const raw = (cur.content && cur.content.raw) || '';
  const now = md5(raw);
  const expect = typeof f['expect-hash'] === 'string' ? f['expect-hash'].trim().toLowerCase() : '';
  if (!f.force) {
    if (!expect) die(`${kind} ${id}: a content write needs --expect-hash <hash> (printed by the get command you read it with), or --force to overwrite whatever is stored now`);
    if (expect !== now) {
      const ago = cur.modified_gmt ? Math.round((Date.now() - Date.parse(cur.modified_gmt + 'Z')) / 60000) : NaN;
      const when = Number.isFinite(ago) ? (ago < 1 ? 'less than a minute ago' : ago < 120 ? `${ago} minutes ago` : `${Math.round(ago / 60)} hours ago`) : 'at an unknown time';
      process.stderr.write(`STALE: ${kind} ${id} changed since you read it. It was last saved ${when} (${cur.modified_gmt} UTC).\n` +
        `  expected hash ${expect}\n  current hash  ${now}\n` +
        `Nothing was written. STOP and ask the user before doing anything else with this ${kind === 'et_pb_canvas' ? 'canvas' : kind.slice(0, -1)}:\n` +
        `someone may have it open in the Visual Builder right now${Number.isFinite(ago) && ago < 30 ? ' (it was saved very recently)' : ''}, and the builder's\n` +
        `next save writes the whole page from the browser, which would wipe your change. Wait until they confirm\n` +
        `it is saved and closed, then read it again and redo the change on top of theirs. Do not retry in a loop,\n` +
        `and do not use --force to get past this unless the user explicitly says to overwrite their version.\n`);
      process.exit(STALE_EXIT);
    }
  }
  const dir = path.join((process.env.WP_BACKUP_DIR || '~/.divi5-builder/backups').replace(/^~(?=$|[\\/])/, os.homedir()),
    site.replace(/[^A-Za-z0-9._-]+/g, '_'));
  fs.mkdirSync(dir, { recursive: true });
  const file = path.join(dir, `${kind}-${id}-${new Date().toISOString().replace(/[:.]/g, '-')}.txt`);
  fs.writeFileSync(file, raw, 'utf8');
  return { backup: file, previousHash: now };
}

// crude flag parser: --key value  (or --key for booleans)
function flags(argv) {
  const out = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    if (argv[i].startsWith('--')) {
      const k = argv[i].slice(2);
      if (i + 1 < argv.length && !argv[i + 1].startsWith('--')) { out[k] = argv[++i]; }
      else out[k] = true;
    } else out._.push(argv[i]);
  }
  return out;
}

// Plugin >= 2.7.0: GET divi5-builder/v1/divi-read/<route>. params: id (tree, block, interactions; one document), at (block),
// q / block / id / types / after (find). raw = print the JSON answer; else a readable listing (tree, find).
async function diviRead(c, route, params, raw) {
  const q = new URLSearchParams();
  if (route !== 'find') { if (!params.id || !/^\d+$/.test(String(params.id))) die(`${route === 'block' ? 'block-get' : route} needs <id>`); }
  for (const [k, v] of Object.entries(params)) if (v != null && v !== true && v !== '') q.set(k, String(v));
  const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/divi-read/${route}?${q.toString()}`, c);
  if (raw) { console.log(JSON.stringify(r, null, 2)); return; }
  if (route === 'tree') {
    console.log(`#${r.post_id} ${r.type} ${r.status} "${r.title}"  hash ${r.hash}  ${r.count} blocks${r.truncated ? ` (first ${r.limit} shown)` : ''}`);
    for (const n of r.nodes || []) {
      const bits = [n.label && `"${n.label}"`, n.cssId && `#${n.cssId}`, n.cssClass && `.${n.cssClass.replace(/ /g, '.')}`, n.links && `-> ${n.links.join(' ')}`,
        n.interactionTarget && `target:${n.interactionTarget}`, n.interactions && `${n.interactions} interaction(s)`, n.hiddenOn && `hidden:${n.hiddenOn.join(',')}`,
        n.presets && `preset:${n.presets.join('+')}`, n.component && `component:${n.component}`].filter(Boolean).join('  ');
      console.log(`${'  '.repeat(n.address.split('.').length - 1)}${n.address}  ${n.block.replace(/^divi\//, '')}${bits ? '  ' + bits : ''}`);
    }
    return;
  }
  for (const d of r.documents || []) {
    console.log(`#${d.post_id} ${d.type} "${d.title}"  hash ${d.hash}`);
    for (const h of d.hits) console.log(`   ${h.address}  ${h.block}${h.label ? ` "${h.label}"` : ''}${(h.matches || []).map((m) => `\n        ${m.path} = ${m.value}`).join('')}`);
    if (d.truncated) console.log('   (more blocks match in this document: read it with --id)');
  }
  console.log(`${(r.documents || []).length} document(s)${r.has_more ? `; more: --after ${r.next_after}` : ''}${r.skipped ? `; ${r.skipped} skipped (not yours to edit, too big or unparseable)` : ''}${r.capped ? '; ' + r.note : ''}`);
}

// Refuse options a command does not read (a typo such as `update-page --file x` used to be ignored without a word,
// so the call "succeeded" and changed nothing). The allowed options are read from this file itself: every option the
// command's own `case` block reads from the parsed flags, plus the ones the shared helpers above the switch read (keep
// literal flag-object examples out of comments above the switch: they would count as allowed). Runs before
// anything is sent. Unknown commands are left to the switch's own "unknown command" message.
function checkFlags(cmd, f) {
  const src = fs.readFileSync(__filename, 'utf8');
  const sw = src.indexOf('switch (cmd)');
  if (sw < 0) return;
  const grab = (t) => new Set([...t.matchAll(/\bf(?:\.([A-Za-z_$][\w$]*)|\[['"]([\w-]+)['"]\])/g)].map((m) => m[1] || m[2]).filter((k) => k !== '_'));
  const body = src.slice(sw);
  const start = body.indexOf(`case '${cmd}':`);
  if (start < 0) return;
  const next = body.slice(start + 1).search(/\n\s*(case '[a-z0-9-]+':|default:)/);
  const block = next < 0 ? body.slice(start) : body.slice(start, start + 1 + next);
  // a retired command (reads no options, goes straight to die() with "use X instead") keeps its own message
  if (!grab(block).size && /^case '[^']+':\s*\{\s*(\/\/[^\n]*\n\s*)*die\(/.test(block)) return;
  const allowed = new Set([...grab(src.slice(0, sw)), ...grab(block)]);
  const unknown = Object.keys(f).filter((k) => k !== '_' && !allowed.has(k));
  if (unknown.length) {
    die(`unknown option${unknown.length > 1 ? 's' : ''} for "${cmd}": ${unknown.map((k) => '--' + k).join(', ')}. ` +
      `Options this command reads: ${[...allowed].sort().map((k) => '--' + k).join(', ') || '(none)'}`);
  }
}

(async () => {
  const [site, cmd, ...rest] = process.argv.slice(2);
  if (!site || !cmd) die('usage: node wp.js <site> <command> [...]. See header of wp.js.');
  const f = flags(rest);
  checkFlags(cmd, f);
  const c = parseCreds(site);
  const api = c.url.replace(/\/$/, '') + '/wp-json/wp/v2';

  switch (cmd) {
    case 'whoami': {
      const me = await jreq('GET', `${api}/users/me`, c);
      console.log(JSON.stringify({ ok: true, name: me.name, id: me.id, site: c.url }));
      break;
    }
    case 'list-pages': {
      const arr = await jreq('GET', `${api}/pages?per_page=100&status=any&_fields=id,title,status,link,slug`, c);
      for (const p of arr) console.log(`#${p.id}\t[${p.status}]\t${p.title.rendered}\t${p.link}`);
      break;
    }
    case 'get-page': {
      const id = f._[0]; if (!id) die('get-page needs <id>');
      const p = await jreq('GET', `${api}/pages/${id}?context=edit&_fields=id,title,status,slug,link,content,modified_gmt`, c);
      const raw = p.content.raw || '';
      if (f.raw) { process.stdout.write(raw); break; }
      const info = { id: p.id, title: p.title.raw, status: p.status, slug: p.slug, link: p.link, modified_gmt: p.modified_gmt, contentLength: raw.length, hash: md5(raw) };
      if (f.out) { fs.writeFileSync(f.out, raw, 'utf8'); info.saved = f.out; }
      console.log(JSON.stringify(info, null, 2));
      break;
    }
    case 'rendered': {
      const id = f._[0]; if (!id) die('rendered needs <id>');
      const p = await jreq('GET', `${api}/pages/${id}?context=edit&_fields=content`, c);
      process.stdout.write(p.content.rendered || '');
      break;
    }
    case 'divi-check': {
      // Is the target site on Divi 5 (block markup) or Divi 4 (shortcodes)? This
      // skill only works on Divi 5 — Divi 4 pages use [et_pb_*] shortcodes, an
      // incompatible format. Scans recent pages for the tell-tale markup.
      const arr = await jreq('GET', `${api}/pages?per_page=20&status=any&_fields=id`, c);
      let d5 = 0, d4 = 0;
      for (const p of arr) {
        const pg = await jreq('GET', `${api}/pages/${p.id}?context=edit&_fields=content`, c);
        const raw = pg.content.raw || '';
        if (/<!--\s*wp:divi\//.test(raw)) d5++;
        else if (/\[et_pb_/.test(raw)) d4++;
      }
      const verdict = d5 > 0 ? 'divi5' : d4 > 0 ? 'divi4' : 'unknown';
      console.log(JSON.stringify({ verdict, pagesWithDivi5Blocks: d5, pagesWithDivi4Shortcodes: d4,
        ok: verdict === 'divi5', note: verdict === 'divi4' ? 'STOP: site is Divi 4 (shortcodes) — this skill is Divi 5 only.' : verdict === 'unknown' ? 'No Divi content found to sample.' : 'Divi 5 — good to build.' }));
      break;
    }
    case 'builder-version': {
      // scan first page that has a divi block for its builderVersion
      const arr = await jreq('GET', `${api}/pages?per_page=20&status=any&_fields=id`, c);
      for (const p of arr) {
        const pg = await jreq('GET', `${api}/pages/${p.id}?context=edit&_fields=content`, c);
        const m = (pg.content.raw || '').match(/"builderVersion":"([^"]+)"/);
        if (m) { console.log(m[1]); return; }
      }
      console.log('5.9.0'); // sane default
      break;
    }
    case 'global-colors': {
      // NOTE: this only reports gcids ALREADY USED by a page — it scrapes page
      // content, it does not read Divi's palette. On a site with no Divi pages
      // yet it returns [] whether or not a palette exists. Use `design-system`
      // for the real answer on Divi 5 (every global colour, with its id and value).
      const arr = await jreq('GET', `${api}/pages?per_page=50&status=any&_fields=id`, c);
      const gcids = new Set();
      for (const p of arr) {
        const pg = await jreq('GET', `${api}/pages/${p.id}?context=edit&_fields=content`, c);
        for (const m of (pg.content.raw || '').matchAll(/gcid-[a-z0-9-]+/g)) gcids.add(m[0]);
      }
      console.log(JSON.stringify([...gcids], null, 2));
      break;
    }
    case 'list-media': {
      // usage: list-media [--search foo] [--per-page 100]
      // Prints id, mime, dimensions, filename and URL for each attachment, so a
      // page spec can reference images already in the library instead of
      // re-uploading them.
      const per = f['per-page'] || 100;
      const q = f.search ? `&search=${encodeURIComponent(f.search)}` : '';
      const items = await jreq('GET', `${api}/media?per_page=${per}&orderby=date&order=desc${q}`, c);
      const rows = items.map((m) => ({
        id: m.id,
        mime: m.mime_type,
        size: m.media_details ? `${m.media_details.width}x${m.media_details.height}` : '',
        file: (m.source_url || '').split('/').pop(),
        url: m.source_url,
      }));
      console.log(JSON.stringify(rows, null, 2));
      break;
    }
    case 'option-get': {
      // usage: option-get <name>   (whitelisted palette options only)
      const name = f._[0]; if (!name) die('option-get needs <option name>');
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/option?name=${encodeURIComponent(name)}`, c);
      console.log(JSON.stringify(r, null, 2));
      break;
    }
    case 'option-set': {
      // usage: option-set <name> --value-file <json>
      const name = f._[0]; if (!name) die('option-set needs <option name>');
      if (!f['value-file']) die('option-set needs --value-file <path to json>');
      const value = JSON.parse(fs.readFileSync(f['value-file'], 'utf8'));
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/option`, c, { name, value });
      console.log(JSON.stringify(r, null, 2));
      break;
    }
    case 'palette-get': {
      // Reads three wp_options: the Divi 4 palette (et_global_colors, divi_global_colors) and et_divi_global_variables.
      // On Divi 5 the global colours are in none of them (they sit under et_global_data inside the et_divi option),
      // so use `design-system` there. Kept for Divi 4 sites. Requires divi5-builder-rest.php >= 1.3.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/global-colors`, c);
      console.log(JSON.stringify(r, null, 2));
      break;
    }
    case 'palette-set': {
      // Retired (issue #20). It wrote the Divi 4 option et_global_colors, which Divi 5 ignores once it has its own
      // store (et_global_data): the colours were saved and never used. Nothing is sent to the site.
      die('palette-set is retired: it wrote the Divi 4 option et_global_colors, which Divi 5 ignores (a section bound to the gcid kept the factory colour). ' +
        'Create or update a global colour with: wp.js <site> ds-color-set --label "Brand" --color "#112233" [--dry-run]   (plugin 1.8 or newer). ' +
        'See what the site has with: wp.js <site> design-system. ' +
        'On a Divi 4 site the palette option can still be written with: wp.js <site> option-set et_global_colors --value-file palette.json (replaces the whole option).');
    }
    case 'css-get': {
      // Divi's Theme Options -> Custom CSS field. Requires divi5-builder-rest.php >= 1.7.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/custom-css`, c);
      console.log(f.raw ? r.css : JSON.stringify(r, null, 2));
      break;
    }
    case 'css-set': {
      // usage: css-set --file style.css [--append]
      // Replaces the site's Custom CSS by default; --append adds to whatever
      // is already there (blank-line separated) instead of overwriting it.
      if (!f.file) die('css-set needs --file <path to .css>');
      const css = fs.readFileSync(f.file, 'utf8');
      const body = { css };
      if (f.append) body.mode = 'append';
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/custom-css`, c, body);
      console.log(JSON.stringify(r, null, 2));
      break;
    }
    // ---- Blog posts -------------------------------------------------------
    // Posts, not pages: they want an archive, dates, categories and tags.
    // Content is ordinary semantic HTML rather than Divi block markup — a post
    // renders in the theme's post template, and Divi-building one makes it
    // harder to edit for no gain.
    case 'list-posts': {
      const arr = await jreq('GET', `${api}/posts?per_page=50&status=any&_fields=id,title,status,link,slug`, c);
      for (const p of arr) console.log(`#${p.id}\t[${p.status}]\t${p.title.rendered}\t${p.link}`);
      break;
    }
    case 'get-post': {
      const id = f._[0]; if (!id) die('get-post needs <id>');
      const p = await jreq('GET', `${api}/posts/${id}?context=edit`, c);
      const raw = p.content.raw || '';
      if (f.raw) { process.stdout.write(raw); break; }   // byte for byte: md5(output) = the hash
      const info = { id: p.id, status: p.status, slug: p.slug, title: p.title.raw, modified_gmt: p.modified_gmt, contentLength: raw.length, hash: md5(raw) };
      if (f.out) { fs.writeFileSync(f.out, raw, 'utf8'); info.saved = f.out; }
      console.log(JSON.stringify(info, null, 2));
      break;
    }
    case 'create-post': {
      if (!f.title) die('create-post needs --title');
      const content = f['content-file'] ? fs.readFileSync(f['content-file'], 'utf8') : (f.content || '');
      const payload = { title: f.title, content, status: f.status || 'draft' };
      if (f.slug) payload.slug = f.slug;
      if (f.excerpt) payload.excerpt = f.excerpt;
      const p = await jreq('POST', `${api}/posts?context=edit&_fields=id,status,link,slug,content`, c, payload);
      console.log(JSON.stringify({ ok: true, id: p.id, status: p.status, link: p.link, slug: p.slug, hash: md5((p.content && p.content.raw) || '') }));
      break;
    }
    case 'update-post': {
      const id = f._[0]; if (!id) die('update-post needs <id>');
      const payload = {};
      if (f.title) payload.title = f.title;
      if (f.status) payload.status = f.status;
      if (f.slug) payload.slug = f.slug;
      if (f.excerpt) payload.excerpt = f.excerpt;
      if (f.featured !== undefined) payload.featured_media = Number(f.featured);   // --featured <media id>, 0 removes it
      let guard = null;
      if (f['content-file']) {
        payload.content = fs.readFileSync(f['content-file'], 'utf8');
        guard = await guardContentWrite({ c, api, site, kind: 'posts', id, f });   // exits if stale
      }
      // --now: publish IMMEDIATELY. Setting status=publish alone is not enough
      // on a scheduled post — WordPress keeps a future-dated post as 'future'
      // and answers {ok:true} while it stays queued. The date has to move too.
      if (f.now) {
        payload.status = 'publish';
        payload.date_gmt = new Date().toISOString().replace(/\.\d+Z$/, '');
      }
      const p = await jreq('POST', `${api}/posts/${id}?context=edit`, c, payload);
      const warn = p.status === 'future' ? ' (STILL SCHEDULED — use --now to publish immediately)' : '';
      const out = { ok: true, id: p.id, status: p.status + warn, slug: p.slug, link: p.link, date: p.date };
      if (guard) { const stored = (p.content && p.content.raw) || ''; Object.assign(out, { hash: md5(stored), storedAsSent: stored === payload.content, previousHash: guard.previousHash, backup: guard.backup }); }
      console.log(JSON.stringify(out));
      break;
    }
    // ---- Categories -------------------------------------------------------
    // WordPress files every uncategorised post under "Uncategorized", which
    // then renders as a real, indexable archive listing your best content under
    // a meaningless label. set-post-categories resolves names to ids and
    // CREATES any that do not exist, so one call does the whole job.
    case 'list-categories': {
      const arr = await jreq('GET', `${api}/categories?per_page=100&_fields=id,name,slug,count`, c);
      for (const t of arr) console.log(`#${t.id}\t${t.count} posts\t${t.name}\t(${t.slug})`);
      break;
    }
    case 'set-post-categories': {
      const id = f._[0]; if (!id) die('set-post-categories needs <id> --names "A,B"');
      const names = String(f.names || '').split(',').map(s => s.trim()).filter(Boolean);
      if (!names.length) die('set-post-categories needs --names "A,B"');
      const existing = await jreq('GET', `${api}/categories?per_page=100&_fields=id,name`, c);
      const ids = [];
      for (const n of names) {
        let hit = existing.find(t => t.name.toLowerCase() === n.toLowerCase());
        if (!hit) { hit = await jreq('POST', `${api}/categories`, c, { name: n }); existing.push(hit); }
        ids.push(hit.id);
      }
      const p = await jreq('POST', `${api}/posts/${id}`, c, { categories: ids });
      console.log(JSON.stringify({ ok: true, id: p.id, categories: p.categories, names }));
      break;
    }
    case 'create-page': {
      if (!f.title) die('create-page needs --title');
      const content = f['content-file'] ? fs.readFileSync(f['content-file'], 'utf8') : (f.content || '');
      const payload = { title: f.title, content, status: f.status || 'draft' };
      if (f.slug) payload.slug = f.slug;
      const p = await jreq('POST', `${api}/pages?context=edit&_fields=id,status,link,slug,content`, c, payload);
      console.log(JSON.stringify({ ok: true, id: p.id, status: p.status, link: p.link, slug: p.slug, hash: md5((p.content && p.content.raw) || '') }));
      break;
    }
    case 'update-page': {
      const id = f._[0]; if (!id) die('update-page needs <id>');
      const payload = {};
      if (f.title) payload.title = f.title;
      if (f.status) payload.status = f.status;
      // create-page has always accepted --slug; update-page silently DROPPED it
      // and still answered {ok:true}, so a slug that never changed looked
      // exactly like one that had. The slug is echoed back below for the same
      // reason: an answer you cannot check is not an answer.
      if (f.slug) payload.slug = f.slug;
      let guard = null;
      if (f['content-file']) {
        payload.content = fs.readFileSync(f['content-file'], 'utf8');
        guard = await guardContentWrite({ c, api, site, kind: 'pages', id, f });   // exits if stale
      }
      const p = await jreq('POST', `${api}/pages/${id}?context=edit&_fields=id,status,slug,link,content`, c, payload);
      const out = { ok: true, id: p.id, status: p.status, slug: p.slug, link: p.link };
      if (guard) { const stored = (p.content && p.content.raw) || ''; Object.assign(out, { hash: md5(stored), storedAsSent: stored === payload.content, previousHash: guard.previousHash, backup: guard.backup }); }
      console.log(JSON.stringify(out));
      break;
    }
    case 'delete-page': {
      const id = f._[0]; if (!id) die('delete-page needs <id>');
      const q = f.force ? '?force=true' : '';
      const p = await jreq('DELETE', `${api}/pages/${id}${q}`, c);
      console.log(JSON.stringify({ ok: true, deleted: id, force: !!f.force }));
      break;
    }
    case 'set-homepage': {
      const id = f._[0]; if (!id) die('set-homepage needs <id>');
      const s = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/wp/v2/settings`, c,
        { show_on_front: 'page', page_on_front: Number(id) });
      console.log(JSON.stringify({ ok: true, show_on_front: s.show_on_front, page_on_front: s.page_on_front }));
      break;
    }
    case 'reset-homefront': {
      const s = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/wp/v2/settings`, c, { show_on_front: 'posts' });
      console.log(JSON.stringify({ ok: true, show_on_front: s.show_on_front }));
      break;
    }
    case 'upload-media': {
      const fp = f._[0]; if (!fp) die('upload-media needs <filepath>');
      const data = fs.readFileSync(fp);
      const name = path.basename(fp);
      const ext = path.extname(fp).slice(1).toLowerCase();
      const mime = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp', svg: 'image/svg+xml',
        mp4: 'video/mp4', webm: 'video/webm', pdf: 'application/pdf' }[ext] || 'application/octet-stream';
      const headers = { Authorization: authHeader(c), 'Content-Type': mime,
        'Content-Disposition': `attachment; filename="${name}"`, 'Content-Length': data.length };
      const r = await request('POST', `${api}/media`, headers, data);
      if (r.status >= 400) die(`HTTP ${r.status} upload\n${r.body.toString('utf8').slice(0, 400)}`);
      const m = JSON.parse(r.body.toString('utf8'));
      if (f.alt) await jreq('POST', `${api}/media/${m.id}`, c, { alt_text: f.alt });
      console.log(JSON.stringify({ ok: true, id: m.id, url: m.source_url }));
      break;
    }
    case 'set-builder': {
      // Flip a page into "Divi mode" by writing Divi's builder/layout meta.
      // REQUIRES the divi5-builder-rest.php mu-plugin (assets/) so these
      // protected _et_* meta keys are REST-writable. Without it, WP silently
      // drops the write and the page stays a non-Divi (sidebar) page.
      const id = f._[0]; if (!id) die('set-builder needs <id>');
      const on = !f.off;
      const meta = {
        _et_pb_use_builder: on ? 'on' : 'off',
        _et_pb_page_layout: f.layout || 'et_no_sidebar',
        _et_pb_side_nav: f.sidenav || 'off',
        _et_pb_built_for_post_type: 'page',
      };
      // _et_pb_use_divi_5 is what every builder-saved Divi 5 page carries, and the only marker found on
      // all of them, so set it rather than rely on something else setting it later.
      if (on) meta._et_pb_use_divi_5 = 'on';
      // The builder never rewrites the version stamp (migrated pages keep 'VB|Divi|4.27.4' after a Divi 5
      // save), so leave an existing stamp alone and only fill an empty one.
      const before = (await jreq('GET', `${api}/pages/${id}?context=edit&_fields=meta`, c)).meta || {};
      if (f.version || !before._et_builder_version) meta._et_builder_version = f.version || 'VB|Divi|5.9.0';
      const p = await jreq('POST', `${api}/pages/${id}`, c, { meta });
      const got = p.meta || {};
      const ok = got._et_pb_use_builder === (on ? 'on' : 'off') && (!on || got._et_pb_use_divi_5 === 'on');
      console.log(JSON.stringify({ ok, id: p.id, wrote: meta, readback: {
        _et_pb_use_builder: got._et_pb_use_builder, _et_pb_use_divi_5: got._et_pb_use_divi_5,
        _et_pb_page_layout: got._et_pb_page_layout, _et_builder_version: got._et_builder_version } }));
      if (!ok) die('meta did NOT stick. ' + adviceFor('page_building', null));
      break;
    }
    case 'check-plugin': {
      // Is the divi5-builder-rest.php mu-plugin active? It registers _et_* meta
      // for REST, so they appear in the pages meta schema once installed.
      const r = await request('OPTIONS', `${api}/pages`, { Authorization: authHeader(c) });
      let ok = false;
      try { ok = !!(((JSON.parse(r.body.toString('utf8')).schema || {}).properties || {}).meta || {}).properties?._et_pb_use_builder; } catch (e) { /* */ }
      console.log(JSON.stringify({ pluginActive: ok, hint: ok ? 'ready — set-builder will work' : adviceFor('page_building', null) }));
      break;
    }
    case 'create-canvas': {
      // Create an et_pb_canvas post (holds Divi 5 popup/off-canvas content).
      if (!f.title) die('create-canvas needs --title');
      const content = f['content-file'] ? fs.readFileSync(f['content-file'], 'utf8') : (f.content || '');
      const cv = await jreq('POST', `${api}/et_pb_canvas`, c, { title: f.title, content, status: f.status || 'publish' });
      console.log(JSON.stringify({ ok: true, id: cv.id, status: cv.status }));
      break;
    }
    case 'design-system': {
      // READ-ONLY (mu-plugin >= 1.6): every preset and variable on the site, so a page can reference them.
      // --json = raw; --full also returns each preset's attrs.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system${f.full ? '?full=1' : ''}`, c);
      if (f.json || f.full) { console.log(JSON.stringify(r, null, 2)); break; }
      const P = r.presets || { module: [], group: [] };
      console.log(`MODULE PRESETS (${P.module.length})  id | default? | module | name   -> use as "modulePreset":["<id>"]`);
      for (const p of P.module) console.log(`  ${p.id} | ${p.isDefault ? 'DEFAULT' : '-'} | ${p.for} | ${p.name}`);
      console.log(`\nOPTION GROUP PRESETS (${P.group.length})  id | default? | groupName | name   -> use in "groupPreset":{"<slot>":{"presetId":["<id>"],"groupName":"<groupName>"}}`);
      for (const p of P.group) console.log(`  ${p.id} | ${p.isDefault ? 'DEFAULT' : '-'} | ${p.for} | ${p.name}`);
      const V = r.variables || {}; const kinds = Object.keys(V);
      console.log(`\nVARIABLES (${kinds.map(k => k + ':' + Object.keys(V[k] || {}).length).join(', ') || 'none'})`);
      for (const k of kinds) for (const [id, v] of Object.entries(V[k] || {})) console.log(`  ${id} | ${k} | ${v.label || ''} | ${typeof v.value === 'string' ? v.value.slice(0, 60) : JSON.stringify(v.value).slice(0, 60)}${v.status === 'archived' ? ' | ARCHIVED (deleted)' : ''}`);
      const C = r.colors || {}; console.log(`\nGLOBAL COLOURS (${Object.keys(C).length})`);
      for (const [id, v] of Object.entries(C)) console.log(`  ${id} | ${v.label || ''} | ${v.color || ''} | ${v.status || ''}`);
      break;
    }
    // ---- Design system WRITES (mu-plugin >= 1.8). One item per call, add or update, never delete. ----
    // Same id, or same name/label, updates. --dry-run returns what would be stored and writes nothing.
    case 'ds-selftest': {
      // Proof before any write: re-splits every module preset on the site and compares with what the builder stored.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/selftest`, c);
      if (f.json) { console.log(JSON.stringify(r, null, 2)); break; }
      console.log(`checked ${r.checked} preset(s), different: ${r.different}`);
      for (const p of r.presets || []) console.log(`  ${p.match ? 'same ' : 'DIFF '} | ${p.kind || 'module'} | ${p.for} | ${p.name} | style ${p.styleAttrs || '-'} | render ${p.renderAttrs || '-'}${p.error ? ' | ' + p.error : ''}`);
      if (r.different) process.exitCode = 1;
      break;
    }
    case 'ds-color-set': {
      if (!f.label || !f.color) die('ds-color-set needs --label L --color C [--id gcid-x] [--dry-run]');
      const p = { label: String(f.label), color: String(f.color), dry_run: !!f['dry-run'] }; if (f.id) p.id = String(f.id);
      console.log(JSON.stringify(await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/color`, c, p)));
      break;
    }
    case 'ds-variable-set': {
      if (!f.type || !f.label || f.value === undefined || f.value === true) die('ds-variable-set needs --type numbers|strings|images|links|fonts|gradients --label L --value V [--id gvid-x] [--dry-run]');
      // Nested variables (Divi 5.18, plugin >= 2.0.1): --value may hold {{gvid-xxxx}} placeholders, sent as the token the
      // Visual Builder stores, e.g. --value "clamp( {{gvid-min}}, 4vw, {{gvid-max}})" or "{{gvid-space}} * -1". The same
      // conversion as divi.js compile (expandRefs). The plugin checks every reference before writing anything.
      let value = String(f.value);
      if (/\{\{\s*dc:/.test(value)) die('ds-variable-set: {{dc:…}} (dynamic content) cannot go in a variable value; Divi only resolves other variables there');
      try { value = require('./divi.js').expandRefs(value); } catch (e) { die('ds-variable-set: ' + e.message); }
      const p = { type: String(f.type), label: String(f.label), value, dry_run: !!f['dry-run'] }; if (f.id) p.id = String(f.id);
      console.log(JSON.stringify(await dsWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/variable`, c, p)));
      break;
    }
    case 'ds-variable-archive': {
      // Divi 5.15+ deletes a variable by setting its status to "archived" and refuses a store that drops an id; on
      // older Divi the plugin removes it. On 5.15+ a module that uses an archived variable still renders it (read from
      // source, not yet seen live: FrontEnd.php 802-846 prints referenced variables regardless of status), but the
      // builder hides it, so do not rely on that. See references/divi5-presets-variables.md 5.0.
      // Plugin >= 2.0.1 refuses (409 variable_in_use) while another active variable uses it; the users are printed.
      if (!f.id || f.id === true) die('ds-variable-archive needs --id gvid-x [--dry-run]   (ids: design-system)');
      console.log(JSON.stringify(await dsWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/variable/archive`, c, { id: String(f.id), dry_run: !!f['dry-run'] })));
      break;
    }
    case 'ds-preset-set': {
      // --file = JSON: { moduleName, name, attrs, kind?, id?, groupName?, groupId?, priority?, setDefault? }
      // attrs = a module's design attrs, shaped as in a block. Content (innerContent, admin label) is removed by the
      // plugin; styleAttrs / renderAttrs are worked out by Divi's own code on the site. --summary prints one line.
      if (!f.file) die('ds-preset-set needs --file preset.json [--dry-run] [--summary]');
      let p; try { p = JSON.parse(fs.readFileSync(f.file, 'utf8')); } catch (e) { die('cannot read ' + f.file + ': ' + e.message); }
      p.dry_run = !!f['dry-run'];
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/preset`, c, p);
      if (f.summary) console.log(`${r.dryRun ? 'DRY ' : ''}${r.action} | ${r.id} | ${r.for} | ${r.item && r.item.name}${(r.warnings || []).length ? ' | WARN: ' + r.warnings.join('; ') : ''}${(r.strippedContent || []).length ? ' | content removed: ' + r.strippedContent.length : ''}`);
      else console.log(JSON.stringify(r, null, 2));
      break;
    }
    case 'ds-backups': {
      const q = f.store ? `?store=${encodeURIComponent(f.store)}&index=${parseInt(f.index || '0', 10)}` : '';
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/backups${q}`, c);
      if (q || f.json) { console.log(JSON.stringify(r, null, 2)); break; }
      for (const b of r.backups || []) console.log(`${b.store} | ${b.index} | ${b.time} | ${b.bytes} bytes${b.firstOfDay ? " | before the first write of that day" : ""}`);
      if (!(r.backups || []).length) console.log('no backups yet');
      break;
    }
    case 'ds-restore': {
      // Puts a whole store back as it was. Presets created since then disappear, and modules that use them lose
      // that styling without any error. The store as it is now becomes backup 0, so a restore can be undone.
      if (!f.store || f.index === undefined) die('ds-restore needs --store presets|variables|colors --index N   (see ds-backups)');
      // Plugin >= 2.0.1: a variables restore that would archive a variable an active one uses is refused (409, printed).
      console.log(JSON.stringify(await dsWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/design-system/restore`, c, { store: String(f.store), index: parseInt(f.index, 10) })));
      break;
    }
    case 'list-canvases': {
      const list = await jreq('GET', `${api}/et_pb_canvas?context=edit&per_page=100&status=any&_fields=id,title,status,modified`, c);
      for (const k of list) console.log(`${k.id} | ${k.status} | ${k.modified} | ${(k.title && (k.title.raw || k.title.rendered)) || ''}`);
      break;
    }
    case 'get-canvas': {
      // Raw, unrendered canvas content (--raw prints it; --out <file> saves it). Without either: a summary.
      const id = f._[0]; if (!id) die('get-canvas needs <id>');
      const k = await jreq('GET', `${api}/et_pb_canvas/${id}?context=edit&_fields=id,title,status,modified,content.raw`, c);
      const raw = (k.content && k.content.raw) || '';
      // --raw is byte for byte (it used to add a newline, which globalize.js then wrote back into the canvas).
      if (f.out) { fs.writeFileSync(f.out, raw, 'utf8'); console.log(JSON.stringify({ ok: true, id: k.id, saved: f.out, chars: raw.length, hash: md5(raw) })); }
      else if (f.raw) process.stdout.write(raw);
      else console.log(JSON.stringify({ id: k.id, title: k.title && k.title.raw, status: k.status, modified: k.modified, contentLength: raw.length, hash: md5(raw) }, null, 2));
      break;
    }
    case 'update-canvas': {
      // Overwrite an existing canvas's content. A canvas is only output where something targets it,
      // but once targeted from a header it is site-wide: get a nod first.
      const id = f._[0]; if (!id) die('update-canvas needs <id>');
      if (!f['content-file']) die('update-canvas needs --content-file');
      const content = fs.readFileSync(f['content-file'], 'utf8');
      const guard = await guardContentWrite({ c, api, site, kind: 'et_pb_canvas', id, f });   // exits if stale
      const body = { content }; if (f.title) body.title = f.title;
      const k = await jreq('POST', `${api}/et_pb_canvas/${id}?context=edit&_fields=id,status,content.raw`, c, body);
      const stored = (k.content && k.content.raw) || '';
      console.log(JSON.stringify({ ok: true, id: k.id, status: k.status, sentChars: content.length, storedChars: stored.length, storedAsSent: stored === content, hash: md5(stored), previousHash: guard.previousHash, backup: guard.backup }));
      break;
    }
    case 'link-canvas': {
      // Link a canvas to a page (sets post_parent) so Divi appends it on render.
      // Requires divi5-builder-rest.php >= 1.1.
      // `global` as the page (plugin >= 2.4.2): no parent at all, Divi appends the canvas on any page where an
      // interaction targets it, whichever document holds the trigger (needs edit_theme_options).
      const canvas = f._[0], page = f._[1];
      if (!canvas || !page) die('usage: link-canvas <canvas_id> <page_id|global>');
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/link-canvas`, c, { canvas_id: Number(canvas), page_id: page === 'global' ? 0 : Number(page) });
      console.log(JSON.stringify(r));
      break;
    }
    case 'delete-canvas': {
      const id = f._[0]; if (!id) die('delete-canvas needs <id>');
      await jreq('DELETE', `${api}/et_pb_canvas/${id}${f.force ? '?force=true' : ''}`, c);
      console.log(JSON.stringify({ ok: true, deleted: id }));
      break;
    }
    // Plugin >= 2.7.0: the Divi read side (server-parsed, bounded; read-only). Each case lists its own options (checkFlags).
    case 'tree': {
      await diviRead(c, 'tree', { id: f._[0] }, f.json);
      break;
    }
    case 'block-get': {
      if (!f.at) die('block-get needs --at <address | label:Name | #css-id>');
      await diviRead(c, 'block', { id: f._[0], at: f.at }, true);
      break;
    }
    case 'interactions': {
      await diviRead(c, 'interactions', { id: f._[0] }, true);
      break;
    }
    case 'find': {
      if (!f.q && !f.block) die('find needs --q TEXT and/or --block divi/xxx[,divi/yyy]');
      await diviRead(c, 'find', { q: f.q, block: f.block, id: f.id, types: f.types, after: f.after }, f.json);
      break;
    }
    case 'postinfo': {
      // Diagnostic (requires divi5-builder-rest.php >= 1.1): parent/type/meta[/options].
      const id = f._[0]; if (!id) die('postinfo needs <id>');
      const scan = f.scan ? `&scan=${encodeURIComponent(f.scan)}` : '';
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/postinfo?id=${id}${scan}`, c);
      console.log(JSON.stringify(r, null, 2));
      break;
    }
    case 'rest-get': {
      // Read any REST route of the site with the stored credentials. GET only, so it cannot change anything.
      const p = String(f._[0] || '').replace(/^\/+/, '');
      // rest-get --index reads the REST index itself (/wp-json/, which lists the namespaces); still a GET.
      if (!f.index && (!p || /^https?:/i.test(p))) die('rest-get needs the path after /wp-json/, e.g. wp-media-audit/v1/info (or --index for the REST index)');
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/${f.index ? '' : p}`, c);
      const out = typeof r === 'string' ? r : JSON.stringify(r);
      if (f.out) { fs.writeFileSync(f.out, out); console.log(JSON.stringify({ ok: true, out: f.out, bytes: out.length })); }
      else console.log(out);
      break;
    }
    case 'rest-post': {
      // Write to a core content route (wp/v2/...) with a JSON body from a file: custom post types, their ACF fields
      // ({"acf":{...}}), taxonomy terms. POST only (create or update, never delete), core routes only.
      //   rest-post wp/v2/book/123 --data-file body.json
      const p = String(f._[0] || '').replace(/^\/+/, '');
      // Also the run route of one ability (issue #32, plugin 2.2.0): core takes a POST for an ability that changes things, with the
      // body {"input":{...}}. Only that exact shape: the run route of ONE ability, never another wp-abilities route, and only
      // the divi5-builder/ namespace unless `--vendor <name>` names ONE other vendor exactly (rank-math, core ...; 2026-11-03).
      // Another vendor's write has no divi5-builder change-history row: read that vendor's own undo story first.
      //   rest-post wp-abilities/v1/abilities/divi5-builder/posts-update/run --data-file body.json
      //   rest-post wp-abilities/v1/abilities/rank-math/set-homepage-seo/run --vendor rank-math --data-file body.json
      //   rest-post rankmath/v1/updateMeta --namespace rankmath/v1 --data-file body.json   # a plugin's own REST route, namespace named exactly
      const vendor = typeof f.vendor === 'string' && /^[a-z0-9_\-]+$/.test(f.vendor) ? f.vendor : 'divi5-builder';
      const runRoute = new RegExp('^wp-abilities\\/v1\\/abilities\\/' + vendor.replace(/[-]/g, '\\-') + '\\/[a-z0-9_\\-]+\\/run$');
      // --namespace <ns>/v<n>: POST to one route inside that plugin's own REST namespace (Rank Math's updateMeta ...). The
      // namespace must be given exactly, the path after it is one or more plain segments, never ".." and never wp-abilities.
      const ns = typeof f.namespace === 'string' && /^[a-z0-9_\-]+\/v[0-9]+$/.test(f.namespace) && f.namespace !== 'wp/v2' && !/^wp-abilities\//.test(f.namespace) ? f.namespace : null;
      const nsRoute = ns ? new RegExp('^' + ns.replace(/[-\/]/g, '\\$&') + '(\\/[A-Za-z0-9_\\-]+)+$') : null;
      if (!/^wp\/v2\/[a-z0-9_\-\/]+$/i.test(p) && !runRoute.test(p) && !(nsRoute && nsRoute.test(p))) die('rest-post needs a wp/v2/... path, e.g. wp/v2/book/123, or wp-abilities/v1/abilities/' + vendor + '/<name>/run (another vendor only with --vendor <name>), or a route inside --namespace <plugin>/v<n>');
      if (!f['data-file']) die('rest-post needs --data-file <json file>');
      const body = JSON.parse(fs.readFileSync(f['data-file'], 'utf8'));
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/${p}`, c, body);
      const out = JSON.stringify(r);
      if (f.out) { fs.writeFileSync(f.out, out); console.log(JSON.stringify({ ok: true, id: r && r.id, out: f.out, bytes: out.length })); }
      else console.log(out);
      break;
    }
    case 'quarantine': {
      // POST to the media quarantine plugin only (the Media clean-up part of divi5-builder): quarantine move|restore --data-file f.json
      const act = f._[0];
      if (!['move', 'restore'].includes(act) || !f['data-file']) die('quarantine needs move|restore and --data-file <json>');
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/wp-media-quarantine/v1/${act}`, c, JSON.parse(fs.readFileSync(f['data-file'], 'utf8')));
      console.log(typeof r === 'string' ? r : JSON.stringify(r));
      break;
    }
    case 'updates': {
      // POST to the site updates plugin only (the Updates part of divi5-builder): updates update|clear-caches|refresh [--data-file f.json]
      // Prints the JSON answer even when the site answers with an error, so the caller can report why.
      const act = f._[0];
      if (!['update', 'clear-caches', 'refresh'].includes(act)) die('updates needs update (with --data-file <json>), clear-caches or refresh');
      const body = Buffer.from(f['data-file'] ? fs.readFileSync(f['data-file'], 'utf8') : '{}');
      const r = await request('POST', `${c.url.replace(/\/$/, '')}/wp-json/wp-site-updates/v1/${act}`, { Authorization: authHeader(c), 'Content-Type': 'application/json', 'Content-Length': body.length }, body);
      const text = r.body.toString('utf8'); let j; j = parseBody(text); if (j === null) { j = { code: 'not_json', message: text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 300) }; }
      console.log(JSON.stringify(Object.assign({ http: r.status }, j)));
      break;
    }
    // ---- Theme Builder (requires divi5-builder-rest.php >= 1.5) ----------------
    case 'status': {
      // GET divi5-builder/v1/status: version, divi5, which switches are on, which parts stood aside, and which have an
      // old copy installed but inactive. Read-only.
      // The scripts use it to say which switch to flip; nothing here (or anywhere in the scripts) switches anything on.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/status`, c);
      console.log(typeof r === 'string' ? r : JSON.stringify(r));
      break;
    }
    case 'plugin-version': {
      const r = await request('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/version`, { Authorization: authHeader(c) });
      if (r.status === 404) { console.log(JSON.stringify({ version: '<1.5', note: 'no /version route. ' + adviceFor('page_building', null) })); break; }
      console.log(r.body.toString('utf8'));
      break;
    }
    case 'tb-list': {
      // Every template + layout: format (divi5/divi4), bytes, hash, and which layouts each template uses.
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-list`, c);
      if (f.json) { console.log(JSON.stringify(r, null, 1)); break; }
      const one = (m, k) => (m[k] && m[k][0]) || '-';
      const used = {};
      console.log(`Theme Builder posts: ${r.count}`);
      console.log('\nTEMPLATES  id | status | title | enabled | default | header/body/footer | use_on');
      for (const t of r.items.filter((x) => x.type === 'et_template')) {
        const h = one(t.meta, '_et_header_layout_id'), b = one(t.meta, '_et_body_layout_id'), ft = one(t.meta, '_et_footer_layout_id');
        for (const id of [h, b, ft]) if (+id) (used[id] = used[id] || []).push(t.id);
        console.log(`  ${t.id} | ${t.status} | ${t.title} | ${one(t.meta, '_et_enabled')} | ${one(t.meta, '_et_default')} | ${h}/${b}/${ft} | ${(t.meta._et_use_on || []).join(' + ') || '-'}`);
      }
      console.log('\nLAYOUTS  id | type | status | FORMAT | bytes | use_divi_5 | used by templates | hash');
      for (const l of r.items.filter((x) => /_layout$/.test(x.type))) {
        console.log(`  ${l.id} | ${l.type.replace(/^et_|_layout$/g, '')} | ${l.status} | ${l.format} | ${l.bytes} | ${one(l.meta, '_et_pb_use_divi_5')} | ${(used[l.id] || []).join(',') || 'NONE'} | ${l.hash}`);
      }
      break;
    }
    case 'tb-get': {
      // Raw, unrendered content of one layout. --out <file> saves it; always prints the hash tb-set needs.
      const id = f._[0]; if (!id) die('tb-get needs <id>');
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-layout?id=${id}`, c);
      const { content, ...head } = r;
      if (f.out) { fs.writeFileSync(f.out, content, 'utf8'); head.saved_to = f.out; }
      console.log(JSON.stringify(head, null, 1));
      if (!f.out && !f.quiet) console.log(content);
      break;
    }
    case 'tb-set': {
      // Overwrite a header/body/footer layout. SITE-WIDE EFFECT. Needs the hash from a tb-get you just did.
      const id = f._[0];
      if (!id || !f['content-file'] || !f['expect-hash']) die('usage: tb-set <id> --content-file <f> --expect-hash <hash from tb-get> [--mark-divi5] [--dry-run]');
      const content = fs.readFileSync(f['content-file'], 'utf8');
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-layout`, c,
        { id: Number(id), content, expect_hash: String(f['expect-hash']), mark_divi5: !!f['mark-divi5'], dry_run: !!f['dry-run'] });
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    case 'tb-restore': {
      // Put back the content that the last tb-set replaced (the swap is itself undoable).
      const id = f._[0]; if (!id) die('tb-restore needs <id>');
      const r = await jreq('POST', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-layout-restore`, c, { id: Number(id) });
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    // ---- Divi Theme Options + Customizer (plugin >= 2.6.0). SITE-WIDE: get a nod from the user before every write. ----
    case 'divi-options-get': {
      // Every Divi Theme Options / Customizer setting the plugin may read (or --keys a,b), with the hash a write needs.
      // --schema adds each key's control type, Divi's default, its choices and its label in wp-admin. --json = raw.
      const q = [];
      if (typeof f.keys === 'string') q.push('keys=' + encodeURIComponent(f.keys));
      if (f.schema) q.push('schema=1');
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/divi-options${q.length ? '?' + q.join('&') : ''}`, c);
      if (f.json || f.schema) { console.log(JSON.stringify(r, null, 1)); break; }
      console.log(`hash ${r.hash}   (keys from ${r.keys_from}; ${r.count} listed, ${r.not_in_list} other entries in et_divi not readable here)`);
      for (const [k, v] of Object.entries(r.values || {})) {
        console.log(`  ${k} = ${v.set ? JSON.stringify(v.value) : '(not set' + (v.default !== undefined ? ', Divi default ' + JSON.stringify(v.default) : '') + ')'}`);
      }
      if (r.unknown) console.log(`UNKNOWN (not read): ${r.unknown.map((u) => `${u}${(r.hint[u] || []).length ? ' -> maybe ' + r.hint[u].join(', ') : ''}`).join('; ')}`);
      break;
    }
    case 'divi-options-set': {
      // --set key=value (repeat it, up to 25 keys) and/or --file values.json ({ "key": value }, for true/false, numbers and
      // lists). Values are checked the way Divi checks them; one refused value = nothing written. --dry-run = changes only.
      const set = {};
      if (typeof f.file === 'string') {
        let j; try { j = JSON.parse(fs.readFileSync(f.file, 'utf8')); } catch (e) { die('cannot read ' + f.file + ': ' + e.message); }
        if (!j || typeof j !== 'object' || Array.isArray(j)) die('--file must hold a JSON object { "key": value }');
        Object.assign(set, j);
      }
      // flags() keeps only the last --set, so every --set is read from the command line itself.
      for (let i = 0; i < rest.length; i++) {
        if (rest[i] !== '--set') continue;
        const kv = rest[i + 1];
        if (typeof kv !== 'string' || kv.startsWith('--') || !/^[a-z0-9_]+=/.test(kv)) die('--set needs key=value, e.g. --set divi_fixed_nav=on');
        set[kv.slice(0, kv.indexOf('='))] = kv.slice(kv.indexOf('=') + 1);
      }
      if (f.set === true) die('--set needs key=value');
      if (!Object.keys(set).length || typeof f['expect-hash'] !== 'string') die('usage: divi-options-set --set key=value [--set ...] [--file values.json] --expect-hash <hash from divi-options-get> [--dry-run]');
      const r = await optWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/divi-options`, c,
        { set, expect_hash: String(f['expect-hash']), dry_run: !!f['dry-run'] }, 'Divi Theme Options / Customizer settings');
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    case 'divi-options-backups': {
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/divi-options/backups`, c);
      if (f.json) { console.log(JSON.stringify(r, null, 1)); break; }
      for (const b of r.backups || []) console.log(`${b.index} | ${b.time} | user ${b.user} | ${b.keys.join(', ')}${b.firstOfDay ? ' | first write of that day' : ''}`);
      if (!(r.backups || []).length) console.log('no backups yet');
      break;
    }
    case 'divi-options-restore': {
      // Puts the keys of one write (default: the last, index 0) back as they were before it. Refused (409) when one of
      // them was changed again since; --force restores anyway. The values replaced become backup 0 (undo = restore 0).
      const index = f.index === undefined ? 0 : parseInt(f.index, 10);
      if (!Number.isInteger(index) || index < 0) die('divi-options-restore [--index N] [--force] [--dry-run]   (see divi-options-backups)');
      const r = await optWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/divi-options/restore`, c,
        { index, force: !!f.force, dry_run: !!f['dry-run'] }, 'Divi Theme Options / Customizer settings');
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    // ---- Theme Builder templates (plugin >= 2.6.0): which header/body/footer a template uses, and whether it shows ----
    case 'tb-template-get': {
      const id = f._[0]; if (!id) die('tb-template-get needs <template id>   (tb-list shows them)');
      const r = await jreq('GET', `${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-template?id=${Number(id)}`, c);
      if (f.json) { console.log(JSON.stringify(r, null, 1)); break; }
      console.log(`${r.id} | ${r.title} | ${r.status} | ${r.default ? 'DEFAULT | ' : ''}${r.enabled ? 'enabled' : 'DISABLED'} | use on: ${r.use_on.join(' + ') || '-'}${r.exclude_from.length ? ' | not on: ' + r.exclude_from.join(' + ') : ''}`);
      for (const [a, v] of Object.entries(r.areas)) console.log(`  ${a}: layout ${v.layout_id}${v.layout_title ? ' "' + v.layout_title + '"' : ''}${v.layout_status && v.layout_status !== 'publish' ? ' [' + v.layout_status + ']' : ''} | ${v.enabled ? 'shown' : 'HIDDEN'} -> shows ${v.shows}`);
      console.log(`hash ${r.hash}${r.has_backup ? ' | a previous state is kept (tb-template-restore)' : ''}${r.in_live_theme_builder === false ? ' | NOT in the live Theme Builder' : ''}${r.theme_builder_has_unsaved_draft ? ' | WARNING: the Theme Builder has unsaved changes (someone may have it open)' : ''}`);
      break;
    }
    case 'tb-template-set': {
      // --header-layout N (0 = Divi's own header from Theme Options), --header-enabled on|off (off = no header at all),
      // the same for body and footer, --enabled on|off for the whole template. Only what is given changes.
      const id = f._[0];
      const body = { id: Number(id), expect_hash: typeof f['expect-hash'] === 'string' ? f['expect-hash'] : '', dry_run: !!f['dry-run'] };
      const area = (name, layout, enabled) => {
        if (layout === undefined && enabled === undefined) return;
        const a = {};
        if (layout !== undefined) { if (!/^\d+$/.test(String(layout))) die(`--${name}-layout needs a layout id, or 0 for Divi's own ${name}`); a.layout_id = Number(layout); }
        if (enabled !== undefined) { if (!/^(on|off|true|false|1|0)$/.test(String(enabled))) die(`--${name}-enabled needs on or off`); a.enabled = /^(on|true|1)$/.test(String(enabled)); }
        body[name] = a;
      };
      area('header', f['header-layout'], f['header-enabled']);
      area('body', f['body-layout'], f['body-enabled']);
      area('footer', f['footer-layout'], f['footer-enabled']);
      if (f.enabled !== undefined) { if (!/^(on|off)$/.test(String(f.enabled))) die('--enabled needs on or off'); body.enabled = f.enabled === 'on'; }
      if (!id || !body.expect_hash || !['header', 'body', 'footer', 'enabled'].some((k) => k in body)) die('usage: tb-template-set <id> --expect-hash <hash from tb-template-get> [--header-layout N] [--header-enabled on|off] [--body-layout N] [--body-enabled on|off] [--footer-layout N] [--footer-enabled on|off] [--enabled on|off] [--dry-run]');
      const r = await optWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-template`, c, body, `Theme Builder template ${id}`);
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    case 'tb-template-restore': {
      const id = f._[0]; if (!id) die('tb-template-restore needs <template id> [--force] [--dry-run]');
      const r = await optWrite(`${c.url.replace(/\/$/, '')}/wp-json/divi5-builder/v1/tb-template-restore`, c,
        { id: Number(id), force: !!f.force, dry_run: !!f['dry-run'] }, `Theme Builder template ${id}`);
      console.log(JSON.stringify(r, null, 1));
      break;
    }
    case 'dump-blocks': {
      // Reverse-engineer ANY Divi module: build it once in the VB on a scratch page,
      // then `dump-blocks <id>` prints the block tree + each block's attrs (JSON) so
      // its content keys are obvious. This is how new modules get added to divi.js.
      const id = f._[0]; if (!id) die('dump-blocks needs <id>');
      const p = await jreq('GET', `${api}/pages/${id}?context=edit&_fields=content`, c);
      const raw = p.content.raw || '';
      const re = /<!--\s*(\/?)wp:(divi\/[a-z0-9-]+)/g; let m, depth = 0; const blocks = [];
      while ((m = re.exec(raw))) {
        const closing = m[1] === '/', name = m[2]; let pp = re.lastIndex, attrs = null, selfClose = false;
        while (raw[pp] === ' ') pp++;
        if (raw[pp] === '{') { let d = 0, inS = false, esc = false; const st = pp; for (; pp < raw.length; pp++) { const ch = raw[pp]; if (inS) { if (esc) esc = false; else if (ch === '\\') esc = true; else if (ch === '"') inS = false; } else { if (ch === '"') inS = true; else if (ch === '{') d++; else if (ch === '}') { d--; if (d === 0) { pp++; break; } } } } try { attrs = JSON.parse(raw.slice(st, pp)); } catch (e) { attrs = 'PARSE_ERR'; } }
        const cl = raw.indexOf('-->', pp); if (raw[cl - 1] === '/') selfClose = true;
        if (closing) { depth--; } else {
          const lbl = attrs && attrs.module && attrs.module.meta && attrs.module.meta.adminLabel && attrs.module.meta.adminLabel.desktop && attrs.module.meta.adminLabel.desktop.value;
          blocks.push({ depth, name, lbl, attrs, selfClose });
          if (!selfClose) depth++;
        }
        re.lastIndex = cl + 3;
      }
      if (f.tree) { for (const b of blocks) console.log('  '.repeat(b.depth) + b.name.replace('divi/', '') + (b.lbl ? '  «' + b.lbl + '»' : '')); }
      else { for (const b of blocks) { console.log(`\n${'  '.repeat(b.depth)}=== ${b.name}${b.lbl ? ' «' + b.lbl + '»' : ''} ===`); if (b.attrs) console.log(JSON.stringify(b.attrs, null, 1)); } }
      break;
    }
    case 'page-meta': {
      const id = f._[0]; if (!id) die('page-meta needs <id>');
      const p = await jreq('GET', `${api}/pages/${id}?context=edit&_fields=id,meta`, c);
      console.log(JSON.stringify(p.meta || {}, null, 2));
      break;
    }
    default:
      die(`unknown command: ${cmd}`);
  }
})().catch((e) => die(e.stack || String(e)));
