// release-tool.js: read-only checks, plus SVN staging that never commits.
// node release-tool.js check <pluginDir>
// node release-tool.js zip <file.zip> <slug> <version>
// node release-tool.js stage <packageDir> <svnDir> <version> [assetsDir]
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const [cmd, ...a] = process.argv.slice(2);
const errors = [], warns = [];
const read = f => fs.readFileSync(f, 'utf8').replace(/\r\n/g, '\n');
const field = (s, name) => (s.match(new RegExp('^[ \\t/*#@]*' + name + ':[ \\t]*(.+?)[ \\t]*$', 'mi')) || [])[1];
const die = m => { console.error('FAIL ' + m); process.exit(1); };
const finish = info => {
  console.log(JSON.stringify(info, null, 2));
  warns.forEach(w => console.log('WARN ' + w));
  errors.forEach(e => console.log('FAIL ' + e));
  console.log(errors.length ? 'RESULT: FAIL' : 'RESULT: OK');
  process.exit(errors.length ? 1 : 0);
};

if (cmd === 'check') {
  const dir = path.resolve(a[0] || '.');
  const main = fs.readdirSync(dir).filter(f => f.endsWith('.php')).find(f => field(read(path.join(dir, f)).slice(0, 8192), 'Plugin Name'));
  if (!main) die('no main plugin file in ' + dir);
  const src = read(path.join(dir, main)), head = src.slice(0, 8192);
  const version = field(head, 'Version');
  const consts = [...src.matchAll(/define\(\s*['"](\w*VERSION)['"]\s*,\s*['"]([^'"]+)['"]/g)].map(m => [m[1], m[2]]);
  const info = { main, version, constants: Object.fromEntries(consts), textDomain: field(head, 'Text Domain') };
  if (!version) errors.push('no Version header');
  if (consts.length && !consts.some(c => c[1] === version)) errors.push('no VERSION constant equals the header ' + version);
  const rp = path.join(dir, 'readme.txt');
  if (!fs.existsSync(rp)) errors.push('readme.txt is missing');
  else {
    const r = read(rp);
    Object.assign(info, { stableTag: field(r, 'Stable tag'), testedUpTo: field(r, 'Tested up to') });
    if (info.stableTag !== version) errors.push(`Stable tag ${info.stableTag} differs from Version ${version}`);
    if (!info.testedUpTo) errors.push('Tested up to is missing');
    for (const k of ['Requires at least', 'Requires PHP']) {
      const h = field(head, k), t = field(r, k);
      if (h && t && h !== t) errors.push(`${k}: plugin header ${h}, readme ${t}`);
    }
    const section = n => (r.split(new RegExp('^==\\s*' + n + '\\s*==\\s*$', 'mi'))[1] || '').split(/^==[^=]/m)[0];
    const entry = section('Changelog').split(/^=\s*/m).find(e => e.split('\n')[0].replace(/^v/i, '').match(/^[\w.-]+/)?.[0] === version);
    if (!entry || !entry.split('\n').slice(1).join('').trim()) errors.push(`no changelog text for ${version}`);
    if ((field(r, 'Tags') || '').split(',').length > 5) warns.push('more than 5 tags');
  }
  if (/fs_dynamic_init/.test(src)) {
    const g = k => (src.match(new RegExp(`['"]${k}['"]\\s*=>\\s*['"]?([\\w-]+)`)) || [])[1];
    info.freemius = { id: g('id'), slug: g('slug'), premiumOnly: g('is_premium_only') };
    info.minFree = (src.match(/define\(\s*['"]\w*MIN\w*['"]\s*,\s*['"]([\d.]+)/) || [])[1] || null;
  }
  finish(info);
} else if (cmd === 'zip') {
  const [file, slug, version] = a, b = fs.readFileSync(file);
  let e = b.length - 22;
  while (e >= 0 && b.readUInt32LE(e) !== 0x06054b50) e--;
  if (e < 0) die('not a real zip file');
  const names = [];
  for (let i = 0, p = b.readUInt32LE(e + 16); i < b.readUInt16LE(e + 10); i++) {
    const n = b.readUInt16LE(p + 28);
    names.push(b.toString('utf8', p + 46, p + 46 + n));
    p += 46 + n + b.readUInt16LE(p + 30) + b.readUInt16LE(p + 32);
  }
  if (names.some(n => n.includes('\\'))) errors.push('backslash paths: rebuild without Compress-Archive');
  const outside = names.filter(n => !n.startsWith(slug + '/'));
  if (outside.length) errors.push(`entries outside ${slug}/: ${outside.slice(0, 5)}`);
  const bad = names.filter(n => /(^|\/)(\.[^/]+|node_modules|tests?|__MACOSX|Thumbs\.db|composer\.(json|lock)|package(-lock)?\.json|[^/]+\.(zip|log|sql|pem|token|map))(\/|$)/i.test(n.slice(slug.length)) && !/\/(freemius|vendor)\//.test(n));
  if (bad.length) errors.push(`files that should not ship: ${bad.slice(0, 10)}`);
  if (!names.includes(slug + '/readme.txt')) errors.push('readme.txt is missing from the zip');
  finish({ file, version, entries: names.length, bytes: b.length });
} else if (cmd === 'stage') {
  const [pkg, svnDir, version, assets] = a;
  if (!/^\d+(\.\d+)+$/.test(version || '')) die('bad version ' + version);
  const svn = (...x) => execFileSync('svn', [...x, '--non-interactive'], { cwd: svnDir, encoding: 'utf8', maxBuffer: 1 << 28 });
  if (!fs.existsSync(path.join(pkg, 'readme.txt'))) die('package has no readme.txt: ' + pkg);
  if (field(read(path.join(pkg, 'readme.txt')), 'Stable tag') !== version) die('package Stable tag is not ' + version);
  if (svn('status').trim()) die('SVN copy has uncommitted changes; look at them first');
  svn('update');
  if (fs.existsSync(path.join(svnDir, 'tags', version))) die(`tags/${version} already exists; released tags are never changed`);
  const mirror = (from, to) => {
    for (const f of fs.readdirSync(to)) if (f !== '.svn' && !fs.existsSync(path.join(from, f))) fs.rmSync(path.join(to, f), { recursive: true });
    for (const d of fs.readdirSync(from, { withFileTypes: true })) {
      const s = path.join(from, d.name), t = path.join(to, d.name);
      if (fs.existsSync(t) && fs.statSync(t).isDirectory() !== d.isDirectory()) die('file/folder swap needs a hand: ' + t);
      if (d.isDirectory()) { fs.mkdirSync(t, { recursive: true }); mirror(s, t); } else fs.copyFileSync(s, t);
    }
  };
  const sync = (from, to) => {
    mirror(from, path.join(svnDir, to));
    for (const l of svn('status', to).split(/\r?\n/)) if (l[0] === '!') svn('delete', '--force', l.slice(8) + '@');
    svn('add', '--force', '--no-ignore', to);
  };
  sync(pkg, 'trunk');
  if (assets) sync(assets, 'assets');
  svn('copy', 'trunk', 'tags/' + version);
  const st = svn('status').split(/\r?\n/).filter(l => l && !/[\\/]?tags[\\/]/.test(l.slice(8)));
  for (const k of ['A', 'M', 'D']) {
    const l = st.filter(x => x[0] === k).map(x => x.slice(8));
    console.log(`${k} ${l.length}: ${l.slice(0, 40).join(', ')}`);
  }
  console.log('STAGED, NOT COMMITTED');
} else die('unknown command');
