#!/usr/bin/env node
/*
 * gen-divi-options.js: write plugin/divi5-builder/inc/divi-options-keys.php, the Divi Theme Options and Divi Customizer
 * settings the plugin may read and write (the `et_divi` option), from YOUR copy of the Divi theme. Never guessed: every
 * key comes from Divi's own definitions.
 *
 *   node scripts/gen-divi-options.js "<Divi theme folder>"            # writes the PHP file
 *   node scripts/gen-divi-options.js "<Divi theme folder>" --stdout   # prints it instead
 *   node scripts/gen-divi-options.js "<Divi theme folder>" --json     # the parsed list as JSON (for reading)
 *
 * Sources:
 *   options_divi.php  Theme Options (ePanel): every option array with an "id" => $shortname . "_x" (shortname "divi")
 *                     or a literal id. Kept: type, std (default), validation_type, et_array_for, a literal option list.
 *   functions.php     Customizer: every $wp_customize->add_setting( 'et_divi[x]', array( ... ) ), with its default and
 *                     sanitize_callback, and the label of the add_control for the same setting.
 *
 * Left out, on purpose (the plugin never reads or writes them):
 *   - is_global options (stored in OTHER options: Google API key, automatic-update username and API key) and every
 *     password / apikey field: secrets.
 *   - divi_custom_css: Divi sends it to WordPress's Additional CSS; it has its own route (css-get / css-set).
 *   - divi_integration_* and divi_468_adsense: raw code printed into every page. Rule 10: code goes in WPCode.
 *   - callback_function types: no value of their own.
 * The output is sorted, so the same Divi always gives the same bytes.
 */
const fs = require('fs'), path = require('path');

const args = process.argv.slice(2);
const dir = args.find((a) => !a.startsWith('--'));
const OUT = path.join(__dirname, '..', 'plugin', 'divi5-builder', 'inc', 'divi-options-keys.php');
if (!dir) { console.error('usage: node scripts/gen-divi-options.js "<Divi theme folder>" [--stdout|--json]'); process.exit(2); }
const read = (f) => { const p = path.join(dir, f); if (!fs.existsSync(p)) { console.error('ERROR: not found: ' + p); process.exit(1); } return fs.readFileSync(p, 'utf8'); };
const style = read('style.css');
const version = (style.match(/^Version:\s*(\S+)/m) || [])[1] || 'unknown';
const epanel = read('options_divi.php');
const funcs = read('functions.php');

const EXCLUDE = new Set(['divi_custom_css', 'divi_468_adsense']);
const EXCLUDE_RE = /^divi_integration_|api_key|apikey|password|_username$/;

// The balanced "array( ... )" that encloses position pos in src: [start, end) of its inside.
function enclosingArray(src, pos) {
  let depth = 0, i = pos;
  for (; i >= 0; i--) {
    const c = src[i];
    if (c === ')') depth++;
    else if (c === '(') { if (depth === 0) break; depth--; }
  }
  if (i < 0) return null;
  const start = i + 1;
  depth = 0;
  let j = start, q = null;
  for (; j < src.length; j++) {
    const c = src[j];
    if (q) { if (c === '\\') { j++; continue; } if (c === q) q = null; continue; }
    if (c === '"' || c === "'") { q = c; continue; }
    if (c === '(') depth++;
    else if (c === ')') { if (depth === 0) break; depth--; }
  }
  return src.slice(start, j);
}
// A top-level-ish scalar: "key" => "value" | 'value' | number | true/false | $var.
function field(body, key) {
  const re = new RegExp(`["']${key}["']\\s*=>\\s*("(?:[^"\\\\]|\\\\.)*"|'(?:[^'\\\\]|\\\\.)*'|-?\\d+(?:\\.\\d+)?|true|false|\\$[a-z_]+)`, 'i');
  const m = body.match(re);
  if (!m) return undefined;
  const v = m[1];
  if (v[0] === '"' || v[0] === "'") return v.slice(1, -1).replace(/\\(.)/g, '$1');
  if (v === 'true') return true;
  if (v === 'false') return false;
  if (v[0] === '$') return { php: v };
  return Number(v);
}
// A literal, plain option list: "options" => array( "a", "b" ). An ePanel select stores the option TEXT (the key only with
// et_save_values or et_array_for), so a list of plain strings is exactly what may be stored. An associative list, or one
// built by a function or a variable, gives null: no choices are checked for it.
function literalOptions(body) {
  const m = body.match(/["']options["']\s*=>\s*array\s*\(/);
  if (!m) return null;
  const inner = enclosingArray(body, m.index + m[0].length);
  if (inner === null || /=>|\(|\$/.test(inner)) return null;
  const plain = [...inner.matchAll(/(?:^|,)\s*(["'])((?:(?!\1).)*)\1\s*(?=,|$)/g)].map((x) => x[2]);
  return plain.length ? plain : null;
}

const keys = {};
// ---- Theme Options (ePanel)
for (const m of epanel.matchAll(/["']id["']\s*=>\s*(?:\$shortname\s*\.\s*["']([a-z0-9_]+)["']|["']([a-z0-9_]+)["']|\$child_theme_active\s*\?\s*'([a-z0-9_]+)'\s*:\s*'([a-z0-9_]+)')/g)) {
  const ids = m[1] ? ['divi' + m[1]] : m[2] ? [m[2]] : [m[3], m[4]];
  const body = enclosingArray(epanel, m.index);
  if (body === null) continue;
  // Commented-out option arrays: the line holding the id starts with //.
  const lineStart = epanel.lastIndexOf('\n', m.index) + 1;
  if (/^\s*\/\//.test(epanel.slice(lineStart, m.index))) continue;
  const type = field(body, 'type');
  if (typeof type !== 'string') continue;
  const entry = { src: 'theme_options', type };
  const std = field(body, 'std');
  if (std !== undefined && typeof std !== 'object') entry.default = std;
  const vt = field(body, 'validation_type'); if (typeof vt === 'string') entry.validation = vt;
  const af = field(body, 'et_array_for'); if (typeof af === 'string') entry.array_for = af;
  if (field(body, 'is_global') === true) entry.is_global = true;
  if (field(body, 'is_builder_field') === true) entry.builder_field = true;
  if (field(body, 'et_save_values') === true) entry.save_values = true;
  const vsf = field(body, 'value_sanitize_function'); if (typeof vsf === 'string') entry.value_sanitize = vsf;
  const name = field(body, 'name'); if (typeof name === 'string') entry.label = name;
  else { const n = body.match(/["']name["']\s*=>\s*esc_html__\(\s*(["'])((?:(?!\1).)*)\1/); if (n) entry.label = n[2]; }
  if ('select' === type) { const o = literalOptions(body); if (o) entry.choices = o; }
  for (const id of ids) keys[id] = { ...entry };
}
// ---- Customizer
for (const m of funcs.matchAll(/add_setting\(\s*'et_divi\[([a-z0-9_]+)\]'\s*,\s*array\s*\(/g)) {
  const id = m[1];
  const body = enclosingArray(funcs, m.index + m[0].length);
  if (body === null) continue;
  const entry = { src: 'customizer' };
  const d = field(body, 'default'); if (d !== undefined && typeof d !== 'object') entry.default = d;
  const sc = field(body, 'sanitize_callback'); if (typeof sc === 'string') entry.sanitize = sc;
  else if (/sanitize_callback['"]\s*=>\s*array/.test(body)) entry.sanitize = 'array';
  // The control for the same setting: its label and its literal choices.
  const cre = new RegExp(`'et_divi\\[${id}\\]'\\s*,\\s*array\\s*\\(`, 'g');
  for (const c of funcs.matchAll(cre)) {
    if (c.index === m.index) continue;
    const cb = enclosingArray(funcs, c.index + c[0].length);
    if (!cb || !/['"]section['"]\s*=>/.test(cb)) continue;
    const l = cb.match(/['"]label['"]\s*=>\s*esc_html__\(\s*(["'])((?:(?!\1).)*)\1/);
    if (l) entry.label = l[2];
    const t = field(cb, 'type'); if (typeof t === 'string') entry.type = t;
    const ch = cb.match(/['"]choices['"]\s*=>\s*array\s*\(/);
    if (ch) {
      const inner = enclosingArray(cb, ch.index + ch[0].length);
      const o = inner ? [...inner.matchAll(/(?:^|,)\s*(["'])((?:(?!\1).)*)\1\s*=>/g)].map((x) => x[2]) : [];
      if (o.length) entry.choices = o;
    }
    break;
  }
  if (keys[id]) entry.also_theme_option = true;
  keys[id] = { ...(keys[id] || {}), ...entry };
}

const excluded = [];
for (const id of Object.keys(keys)) {
  const k = keys[id];
  if (EXCLUDE.has(id) || EXCLUDE_RE.test(id) || k.is_global || k.type === 'password' || k.validation === 'apikey' || k.type === 'callback_function') {
    excluded.push(id); delete keys[id];
  }
}
const sorted = Object.keys(keys).sort();

if (args.includes('--json')) {
  process.stdout.write(JSON.stringify({ version, count: sorted.length, excluded: excluded.sort(), keys: Object.fromEntries(sorted.map((k) => [k, keys[k]])) }, null, 1) + '\n');
  process.exit(0);
}

const q = (s) => "'" + String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
const val = (v) => (typeof v === 'boolean' ? (v ? 'true' : 'false') : typeof v === 'number' ? String(v) : q(v));
const ORDER = ['src', 'type', 'default', 'validation', 'array_for', 'sanitize', 'value_sanitize', 'choices', 'builder_field', 'save_values', 'also_theme_option', 'label'];
const lines = sorted.map((id) => {
  const k = keys[id];
  const parts = ORDER.filter((f) => k[f] !== undefined).map((f) => f === 'choices'
    ? `'choices' => array( ${k.choices.map(q).join(', ')} )`
    : `${q(f)} => ${val(k[f])}`);
  return `\t\t\t${q(id)} => array( ${parts.join(', ')} ),`;
});
const php = `<?php
/**
 * GENERATED by scripts/gen-divi-options.js from Divi ${version} (options_divi.php and functions.php). Do not edit by hand.
 * To regenerate after a new Divi: node scripts/gen-divi-options.js "<Divi theme folder>", and commit this file.
 *
 * Every Divi Theme Options and Customizer setting kept in the \`et_divi\` option that the divi-options routes may read
 * and write: key => where Divi defines it (theme_options | customizer), its control type, Divi's default, how Divi
 * cleans it (validation / sanitize), the literal choices when Divi lists them, and its label in wp-admin.
 * Left out on purpose: secrets (API keys, passwords, the automatic-update login, every is_global option), the Custom
 * CSS field (css-get / css-set), and the Integration and AdSense code fields. ${excluded.length} keys excluded.
 * This file only defines a function.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'd5b_divi_options_keys' ) ) {
	function d5b_divi_options_keys() {
		return array(
${lines.join('\n')}
		);
	}
	function d5b_divi_options_keys_version() {
		return ${q(version)};
	}
}
`;
if (args.includes('--stdout')) { process.stdout.write(php); process.exit(0); }
fs.writeFileSync(OUT, php);
console.log(`wrote ${path.relative(process.cwd(), OUT)}: ${sorted.length} keys from Divi ${version} (${excluded.length} excluded: ${excluded.sort().join(', ')})`);
