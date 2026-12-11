#!/usr/bin/env node
/**
 * package-free.mjs — build, validate and package the FREE Bandhan Community plugin
 * for WordPress.org.
 *
 *   node scripts/package-free.mjs
 *
 * Output: dist/<slug>.zip  (the ZIP root folder is <slug>/)
 *
 * Env switches:
 *   BNDC_SKIP_BUILD=1   do not run `npm run build` / `composer install`
 *   BNDC_KEEP_STAGING=1 keep the temp folder (for debugging)
 *
 * The script never edits or deletes source files. It builds into a temp folder
 * and only writes dist/<slug>.zip.
 */
import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const DIST = path.join(ROOT, 'dist');
const errors = [];
const warns = [];
const ok = (m) => console.log(`  ✓ ${m}`);
const err = (m) => { errors.push(m); console.log(`  ✗ ERROR: ${m}`); };
const warn = (m) => { warns.push(m); console.log(`  ⚠ ${m}`); };
const step = (m) => console.log(`\n── ${m}`);
const run = (cmd, args, opts = {}) => spawnSync(cmd, args, { stdio: 'inherit', cwd: ROOT, ...opts });
const has = (cmd) => spawnSync('sh', ['-c', `command -v ${cmd}`]).status === 0;

// --------------------------------------------------------------------------
// 0. Locate the main plugin file (do not assume the name)
// --------------------------------------------------------------------------
step('0. Inspect project');
for (const t of ['rsync', 'zip', 'unzip']) {
  if (!has(t)) { console.error(`'${t}' is required but not found in PATH.`); process.exit(1); }
}
const mainFiles = fs.readdirSync(ROOT).filter((f) => f.endsWith('.php') &&
  /^\s*(\/\*\*|\/\*)?[\s*#@]*Plugin Name:/m.test(fs.readFileSync(path.join(ROOT, f), 'utf8').slice(0, 8192)));
if (mainFiles.length !== 1) {
  console.error(`Expected exactly one main plugin file in ${ROOT}, found: ${mainFiles.join(', ') || 'none'}`);
  process.exit(1);
}
const MAIN = mainFiles[0];
const SLUG = path.basename(MAIN, '.php');
ok(`Main file: ${MAIN}  (slug: ${SLUG})`);

const header = (src, key) => {
  const m = src.slice(0, 8192).match(new RegExp(`^[ \\t/*#@]*${key}:[ \\t]*(.+?)\\s*$`, 'mi'));
  return m ? m[1].trim() : '';
};

// --------------------------------------------------------------------------
// 1. Build runtime artefacts (JS/CSS bundles, autoloader)
// --------------------------------------------------------------------------
step('1. Build assets and dependencies');
if (process.env.BNDC_SKIP_BUILD === '1') {
  warn('BNDC_SKIP_BUILD=1 — using the assets already built');
} else {
  if (fs.existsSync(path.join(ROOT, 'package.json'))) {
    if (!fs.existsSync(path.join(ROOT, 'node_modules'))) {
      if (run('npm', ['ci']).status !== 0) { console.error('npm ci failed'); process.exit(1); }
    }
    if (run('npm', ['run', 'build']).status !== 0) { console.error('npm run build failed'); process.exit(1); }
    ok('npm run build finished');
  }
  if (!fs.existsSync(path.join(ROOT, 'vendor/autoload.php'))) {
    if (has('composer')) {
      if (run('composer', ['install', '--no-dev', '--optimize-autoloader', '--no-interaction']).status !== 0) {
        console.error('composer install failed'); process.exit(1);
      }
      ok('composer install finished');
    } else {
      console.error('vendor/autoload.php is missing and composer is not installed.'); process.exit(1);
    }
  } else {
    ok('vendor/ already present (left untouched)');
  }
}

// --------------------------------------------------------------------------
// 2. Stage the plugin in a temp folder
// --------------------------------------------------------------------------
step('2. Stage plugin files');
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'bc-free-'));
const STAGE_PARENT = path.join(TMP, 'stage');
const STAGE = path.join(STAGE_PARENT, SLUG);
fs.mkdirSync(STAGE, { recursive: true });

// .distignore is the single source of truth (same list the WordPress.org
// deploy workflow uses). composer.json is kept in the package, as in
// build-release.sh, because vendor/ is shipped.
const distignore = fs.readFileSync(path.join(ROOT, '.distignore'), 'utf8')
  .split('\n').map((l) => l.trim())
  .filter((l) => l && !l.startsWith('#') && l !== '/composer.json');
const extra = [
  '/bc-temp-migration-lab.php', '.DS_Store', '*.zip', '*.log', '*.map', '*.orig', '*.rej', '*.bak', '*.swp', '*~',
  '/.claude', '/.idea', '/.vscode', '/.editorconfig', '/.env*', '/.phpunit.result.cache', '/.phpcs.xml*',
  '/.eslintrc*', '/.stylelintrc*', '/.prettierrc*', '/.npmrc', '/.nvmrc', '/jest.config.*', '/babel.config.*',
  '/composer.phar', '/blocks/node_modules',
];
const excludeFile = path.join(TMP, 'exclude.txt');
fs.writeFileSync(excludeFile, [...new Set([...distignore, ...extra])].join('\n') + '\n');
execFileSync('rsync', ['-a', '-m', '--quiet', `--exclude-from=${excludeFile}`, `${ROOT}/`, `${STAGE}/`]);

const walk = (dir, base = dir, out = []) => {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) walk(p, base, out); else out.push(path.relative(base, p));
  }
  return out;
};
ok(`${walk(STAGE).length} files staged`);

// Minify CSS and standalone JS in the staging copy only
if (fs.existsSync(path.join(ROOT, 'scripts/minify-assets.mjs'))) {
  const r = spawnSync('node', [path.join(ROOT, 'scripts/minify-assets.mjs'), STAGE], { stdio: 'inherit' });
  if (r.status !== 0) err('minify-assets.mjs failed');
  else ok('CSS/JS minified in staging');
}

// --------------------------------------------------------------------------
// 3. Validate the staged plugin
// --------------------------------------------------------------------------
const validate = (dir, label) => {
  step(`${label}: plugin headers`);
  const mainSrc = fs.readFileSync(path.join(dir, MAIN), 'utf8');
  const H = Object.fromEntries(['Plugin Name', 'Version', 'Requires at least', 'Requires PHP', 'Author', 'License',
    'License URI', 'Text Domain', 'Domain Path', 'Description'].map((k) => [k, header(mainSrc, k)]));
  for (const k of ['Plugin Name', 'Version', 'Requires at least', 'Requires PHP', 'License', 'Text Domain', 'Description']) {
    if (!H[k]) err(`Main file header "${k}" is missing`);
  }
  if (H['Text Domain'] && H['Text Domain'] !== SLUG) err(`Text Domain "${H['Text Domain']}" must equal the slug "${SLUG}"`);
  if (H.Version && !/^\d+\.\d+(\.\d+)?(-[\w.]+)?$/.test(H.Version)) err(`Version "${H.Version}" is not a valid version number`);
  if (H['Domain Path'] && !fs.existsSync(path.join(dir, H['Domain Path']))) err(`Domain Path "${H['Domain Path']}" folder is missing`);
  if (!/if\s*\(\s*!\s*defined\(\s*'ABSPATH'\s*\)\s*\)/.test(mainSrc)) warn('Main file has no ABSPATH guard');
  if (!errors.length) ok(`${H['Plugin Name']} ${H.Version} (PHP ${H['Requires PHP']}+, WP ${H['Requires at least']}+, ${H.License})`);
  const verConst = mainSrc.match(/define\(\s*'[A-Z_]*VERSION'\s*,\s*'([^']+)'/);
  if (verConst && verConst[1] !== H.Version) err(`Version constant (${verConst[1]}) differs from header (${H.Version})`);

  step(`${label}: readme.txt`);
  const rp = path.join(dir, 'readme.txt');
  if (!fs.existsSync(rp)) { err('readme.txt is missing'); }
  else {
    const rd = fs.readFileSync(rp, 'utf8');
    const title = rd.match(/^===\s*(.+?)\s*===/m);
    if (!title) err('readme.txt has no "=== Plugin Name ===" title');
    else if (title[1] !== H['Plugin Name']) warn(`readme title "${title[1]}" differs from plugin name "${H['Plugin Name']}"`);
    const head = rd.split(/^==\s/m)[0];
    const R = {};
    for (const m of head.matchAll(/^([A-Za-z][A-Za-z ]+):\s*(.+)$/gm)) R[m[1].trim()] = m[2].trim();
    for (const k of ['Contributors', 'Tags', 'Requires at least', 'Tested up to', 'Requires PHP', 'Stable tag', 'License']) {
      if (!R[k]) err(`readme.txt header "${k}" is missing`);
    }
    if (R['Stable tag'] && R['Stable tag'] !== H.Version) err(`readme Stable tag (${R['Stable tag']}) differs from plugin Version (${H.Version})`);
    if (R['Requires at least'] && R['Requires at least'] !== H['Requires at least']) err('readme "Requires at least" differs from the plugin header');
    if (R['Requires PHP'] && R['Requires PHP'] !== H['Requires PHP']) err('readme "Requires PHP" differs from the plugin header');
    if (R.Tags && R.Tags.split(',').length > 5) warn('readme has more than 5 tags (WordPress.org shows only the first 5)');
    const short = head.split('\n').map((l) => l.trim()).filter((l) => l && !/^(===|[A-Za-z ]+:)/.test(l)).pop() || '';
    if (!short) warn('readme.txt has no short description');
    else if (short.length > 150) err(`readme short description is ${short.length} characters (max 150)`);
    const sections = [...rd.matchAll(/^==\s*(.+?)\s*==\s*$/gm)].map((m) => m[1].toLowerCase());
    for (const s of ['description', 'installation', 'changelog']) {
      if (!sections.includes(s)) (s === 'description' ? err : warn)(`readme.txt has no "== ${s[0].toUpperCase() + s.slice(1)} ==" section`);
    }
    ok(`readme.txt parsed (Stable tag ${R['Stable tag']}, Tested up to ${R['Tested up to']})`);
  }

  step(`${label}: required files and structure`);
  const files = walk(dir);
  const required = [MAIN, 'readme.txt', 'uninstall.php', 'vendor/autoload.php', 'includes', 'languages'];
  for (const r of required) if (!fs.existsSync(path.join(dir, r))) err(`Required path is missing: ${r}`);
  if (!files.some((f) => f.startsWith('languages/') && f.endsWith('.pot'))) warn('languages/ has no .pot file');
  if (!files.some((f) => /\.(js)$/.test(f) && f.startsWith('public/assets/js/'))) err('No built JS bundle in public/assets/js/');
  if (!files.some((f) => /\.css$/.test(f) && f.startsWith('public/assets/css/'))) err('No CSS in public/assets/css/');
  const otherMain = files.filter((f) => f.endsWith('.php') && !f.includes('/') && f !== MAIN &&
    /Plugin Name:/.test(fs.readFileSync(path.join(dir, f), 'utf8').slice(0, 8192)));
  if (otherMain.length) err(`More than one file has a Plugin Name header: ${otherMain.join(', ')}`);
  const forbidden = files.filter((f) =>
    /(^|\/)(\.git|\.github|node_modules|tests?|__MACOSX|\.idea|\.vscode)(\/|$)/.test(f) ||
    /(^|\/)(\.DS_Store|\.gitignore|\.distignore|\.env.*|phpunit\.xml.*|package(-lock)?\.json|composer\.lock|vite\.config\..*|playwright\.config\..*)$/.test(f) ||
    /\.(map|log|zip|orig|rej|bak|swp|md)$/.test(f) || /bc-temp/.test(f));
  if (forbidden.length) err(`Development/temp files in the package: ${forbidden.slice(0, 8).join(', ')}${forbidden.length > 8 ? ` (+${forbidden.length - 8} more)` : ''}`);
  const hidden = files.filter((f) => f.split('/').some((p) => p.startsWith('.')));
  if (hidden.length) warn(`Hidden files in the package: ${hidden.slice(0, 5).join(', ')}`);
  const big = files.filter((f) => fs.statSync(path.join(dir, f)).size > 5 * 1024 * 1024);
  if (big.length) warn(`Files larger than 5 MB: ${big.join(', ')}`);
  ok(`${files.length} files, structure checked`);

  step(`${label}: missing dependencies (include/require targets)`);
  let missing = 0;
  const phpFiles = files.filter((f) => f.endsWith('.php'));
  const reqRe = /\b(?:require|include)(?:_once)?\s*\(?\s*(BNDC_PLUGIN_DIR|__DIR__|dirname\(\s*__FILE__\s*\)|plugin_dir_path\(\s*__FILE__\s*\))\s*\.\s*(['"])([^'"$]+)\2/g;
  for (const f of phpFiles) {
    const src = fs.readFileSync(path.join(dir, f), 'utf8');
    for (const m of src.matchAll(reqRe)) {
      const base = m[1] === 'BNDC_PLUGIN_DIR' ? dir : path.join(dir, path.dirname(f));
      const target = path.join(base, m[3]);
      if (!fs.existsSync(target)) { err(`${f}: includes a file that is not in the package: ${m[3]}`); missing++; }
    }
  }
  const asp = path.join(dir, 'vendor/composer/autoload_static.php');
  if (fs.existsSync(asp)) {
    const stale = new Set();
    for (const m of fs.readFileSync(asp, 'utf8').matchAll(/__DIR__ \. '\/\.\.\/\.\.' \. '([^']+)'/g)) {
      if (!fs.existsSync(path.join(dir, m[1]))) stale.add(m[1]);
    }
    // A classmap entry is only loaded when that class is requested, so a stale
    // entry cannot cause a fatal error by itself. Warn, and tell how to clean it.
    for (const f of stale) warn(`Composer classmap lists a file that does not exist (${f}). Harmless, but run "composer dump-autoload --no-dev --optimize" and build again to clean it`);
  }
  if (!missing) ok('All include/require and Composer autoload targets exist');

  step(`${label}: PHP syntax and risky code`);
  let php = null;
  if (has('php')) php = 'php';
  else {
    const base = path.join(os.homedir(), 'Library/Application Support/Local/lightning-services');
    if (fs.existsSync(base)) {
      const cands = [];
      for (const d of fs.readdirSync(base).filter((n) => n.startsWith('php-')).sort().reverse()) {
        const bin = path.join(base, d, 'bin');
        if (!fs.existsSync(bin)) continue;
        for (const s of fs.readdirSync(bin)) { const p = path.join(bin, s, 'bin/php'); if (fs.existsSync(p)) cands.push(p); }
      }
      php = cands[0] || null;
    }
  }
  if (!php) warn('php was not found — syntax check skipped (install PHP or Local, then run again)');
  else {
    let bad = 0;
    for (const f of phpFiles) {
      const r = spawnSync(php, ['-l', path.join(dir, f)], { encoding: 'utf8' });
      if (r.status !== 0) { bad++; err(`PHP syntax error in ${f}: ${(r.stdout + r.stderr).trim().split('\n')[0]}`); }
    }
    if (!bad) ok(`php -l passed on ${phpFiles.length} files (${execFileSync(php, ['-r', 'echo PHP_VERSION;']).toString()})`);
  }
  for (const f of phpFiles.filter((x) => !x.startsWith('vendor/'))) {
    const src = fs.readFileSync(path.join(dir, f), 'utf8');
    if (/\b(eval|create_function|assert)\s*\(\s*\$/.test(src)) err(`${f}: uses eval()/create_function() on a variable`);
    if (/\bbase64_decode\s*\(/.test(src)) warn(`${f}: uses base64_decode() — reviewers may ask why`);
    if (/<\?(?!php|=)/.test(src)) err(`${f}: uses a PHP short open tag`);
  }
  return files;
};

validate(STAGE, '3');

// --------------------------------------------------------------------------
// 4. Create the ZIP
// --------------------------------------------------------------------------
step('4. Create ZIP');
const TMP_ZIP = path.join(TMP, `${SLUG}.zip`);
// -X: no extra file attributes, so the ZIP is clean and portable
execFileSync('zip', ['-qrX', TMP_ZIP, SLUG], { cwd: STAGE_PARENT });
fs.mkdirSync(DIST, { recursive: true });
const FINAL = path.join(DIST, `${SLUG}.zip`);
if (errors.length) {
  console.log('\nValidation errors found — the ZIP in dist/ was NOT replaced.');
} else {
  execFileSync('cp', ['-f', TMP_ZIP, FINAL]);
  ok(`${path.relative(ROOT, FINAL)}  (${(fs.statSync(FINAL).size / 1048576).toFixed(2)} MB)`);

  // ------------------------------------------------------------------------
  // 5. Validate the final ZIP as WordPress would receive it
  // ------------------------------------------------------------------------
  step('5. Validate the final ZIP');
  const test = spawnSync('unzip', ['-tq', FINAL], { encoding: 'utf8' });
  if (test.status !== 0) err('ZIP integrity test failed'); else ok('ZIP integrity test passed');
  const names = execFileSync('unzip', ['-Z1', FINAL], { encoding: 'utf8' }).split('\n').filter(Boolean);
  const roots = new Set(names.map((n) => n.split('/')[0]));
  if (roots.size !== 1 || !roots.has(SLUG)) err(`ZIP root must be exactly "${SLUG}/" but contains: ${[...roots].join(', ')}`);
  else ok(`Single root folder: ${SLUG}/`);
  if (!names.includes(`${SLUG}/${MAIN}`)) err(`${SLUG}/${MAIN} not found in the ZIP`);
  const EX = path.join(TMP, 'extract');
  fs.mkdirSync(EX);
  execFileSync('unzip', ['-q', FINAL, '-d', EX]);
  validate(path.join(EX, SLUG), '5');
}

// --------------------------------------------------------------------------
// Summary
// --------------------------------------------------------------------------
if (process.env.BNDC_KEEP_STAGING !== '1') fs.rmSync(TMP, { recursive: true, force: true });
console.log('\n══════════════════════════════════════════════');
if (errors.length) {
  console.log(`  NOT READY — ${errors.length} error(s):`);
  errors.forEach((e) => console.log(`   • ${e}`));
} else {
  console.log(`  READY — dist/${SLUG}.zip can be uploaded in WordPress Admin → Plugins → Add New → Upload Plugin.`);
}
if (warns.length) { console.log(`  ${warns.length} warning(s):`); [...new Set(warns)].forEach((w) => console.log(`   • ${w}`)); }
console.log('══════════════════════════════════════════════');
process.exit(errors.length ? 1 : 0);
