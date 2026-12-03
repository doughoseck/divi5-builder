// Test for wp.js's unknown-option check (2026-12-03). Offline: uses a site name that is not in the creds file, so a
// call that PASSES the option check dies afterwards with the creds error, and a call that FAILS it dies with
// "unknown option". Usage: node scripts/wpjs-options-test.js
// 1. every documented example (`node ... wp.js <site> <cmd> ... --opt`) in wp.js's header, SKILL.md and references/
//    must pass the check;
// 2. known-bad calls (the --file typo etc.) must be refused, naming the option.
const fs = require('fs'), path = require('path'), { spawnSync } = require('child_process');
const skill = path.join(__dirname, '..');
const wp = path.join(skill, 'scripts', 'wp.js');
const run = (args) => {
  const r = spawnSync('node', [wp, '__no_such_site__', ...args], { encoding: 'utf8' });
  return (r.stdout || '') + (r.stderr || '');
};
const docs = [wp, path.join(skill, 'SKILL.md'), ...fs.readdirSync(path.join(skill, 'references')).filter((f) => f.endsWith('.md')).map((f) => path.join(skill, 'references', f))];
const examples = new Map();
for (const file of docs) {
  for (const line of fs.readFileSync(file, 'utf8').split('\n')) {
    const m = line.match(/wp\.js\s+(?:<site>|"[^"]*"|'[^']*'|\S+)\s+([a-z][a-z0-9-]+)((?:\s+[^\s|#`]+)*)/);
    if (!m) continue;
    const cmd = m[1];
    const opts = [...(m[2] || '').matchAll(/(?:^|\s)--([a-z][\w-]*)/g)].map((x) => x[1]);
    if (!opts.length) continue;
    const key = cmd + ' ' + opts.join(' ');
    if (!examples.has(key)) examples.set(key, { cmd, opts, where: path.basename(file) });
  }
}
let bad = 0, ok = 0;
for (const { cmd, opts, where } of examples.values()) {
  const args = [cmd, 'X']; for (const o of opts) args.push('--' + o, 'v');
  const out = run(args);
  if (/unknown option/.test(out)) { bad++; console.log('REFUSED (should pass):', cmd, opts.map((o) => '--' + o).join(' '), '| from', where, '\n   ', out.trim().split('\n')[0].slice(0, 220)); }
  else ok++;
}
console.log(`documented examples: ${examples.size}, passed ${ok}, wrongly refused ${bad}`);
const mustFail = [
  ['update-page', '1', '--file', 'x.html', '--expect-hash', 'abc'],
  ['get-page', '1', '--output', 'x.html'],
  ['tb-set', '1', '--content', 'x', '--expect-hash', 'abc'],
  ['rest-get', 'wp/v2/pages', '--namspace', 'x'],
];
let caught = 0;
for (const a of mustFail) {
  const out = run(a);
  const named = /unknown option/.test(out) && out.includes('--' + a[a.findIndex((x, i) => i > 1 && x.startsWith('--') && !['--expect-hash'].includes(x))].slice(2));
  console.log(named ? 'refused ok  ' : 'NOT REFUSED ', a.join(' '), '|', out.trim().split('\n')[0].slice(0, 160));
  if (named) caught++;
}
console.log(`bad calls refused: ${caught}/${mustFail.length}`);
process.exit(bad || caught !== mustFail.length ? 1 : 0);
