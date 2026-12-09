#!/usr/bin/env python3
"""Generate languages/bandhan-community.pot from the plugin's PHP source.

Usage:  python3 scripts/make-pot.py
(WP-CLI `wp i18n make-pot . languages/bandhan-community.pot` is the standard tool;
this script is a dependency-free fallback.)
"""
import os, re, sys, datetime
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOMAIN = 'bandhan-community'
SKIP = {'vendor', 'node_modules', 'tests', 'tools', 'dist', 'docs', '.git', 'scripts', 'src', 'build', 'languages'}
# function -> argument layout
FUNCS = {
 '__': ('s',), '_e': ('s',), 'esc_html__': ('s',), 'esc_html_e': ('s',),
 'esc_attr__': ('s',), 'esc_attr_e': ('s',),
 '_x': ('s', 'c'), '_ex': ('s', 'c'), 'esc_html_x': ('s', 'c'), 'esc_attr_x': ('s', 'c'),
 '_n': ('s', 'p'), '_nx': ('s', 'p', 'c'),
}
def unquote(tok):
    q = tok[0]; body = tok[1:-1]
    if q == "'":
        return re.sub(r"\\([\\'])", r'\1', body)
    m = {'n': '\n', 't': '\t', '\\': '\\', '"': '"', '$': '$', 'r': '\r'}
    return re.sub(r'\\(.)', lambda x: m.get(x.group(1), '\\' + x.group(1)), body)
STR = r"""(?:'(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")"""
call_re = re.compile(r'(?<![\w>:$])(' + '|'.join(sorted(FUNCS, key=len, reverse=True)) + r')\s*\(\s*(' + STR + r')\s*(?:,\s*(' + STR + r'))?\s*(?:,\s*(' + STR + r'))?\s*(?:,\s*(' + STR + r'))?', re.S)
entries = {}
def add(msgid, plural, ctx, ref, comment):
    key = (ctx, msgid)
    e = entries.setdefault(key, {'plural': plural, 'refs': [], 'comments': []})
    if ref not in e['refs']: e['refs'].append(ref)
    if comment and comment not in e['comments']: e['comments'].append(comment)
def esc(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n').replace('\t', '\\t')
files = []
for d, dirs, fs in os.walk(ROOT):
    dirs[:] = [x for x in dirs if x not in SKIP]
    for f in fs:
        if f.endswith('.php'): files.append(os.path.join(d, f))
for p in sorted(files):
    src = open(p, encoding='utf8', errors='ignore').read()
    rel = os.path.relpath(p, ROOT)
    for m in call_re.finditer(src):
        fn = m.group(1); layout = FUNCS[fn]
        args = [a for a in m.groups()[1:] if a]
        # domain is the LAST string arg after the layout args
        if len(args) <= len(layout) or unquote(args[len(layout)]) != DOMAIN:
            # _n needs (single, plural, number, domain) -> number not a string: handle below
            if fn in ('_n', '_nx') and len(args) >= 2:
                pass
            else:
                continue
        vals = [unquote(a) for a in args[:len(layout)]]
        msgid = vals[0]
        if not msgid.strip(): continue
        plural = vals[1] if 'p' in layout else None
        ctx = vals[layout.index('c')] if 'c' in layout else None
        line = src.count('\n', 0, m.start()) + 1
        # translators comment: closest comment within 300 chars before call
        pre = src[max(0, m.start() - 300):m.start()]
        cm = re.search(r'/\*\s*translators:(.*?)\*/', pre, re.S) or re.search(r'//\s*translators:(.*)', pre)
        comment = ' '.join(cm.group(1).split()) if cm else ''
        add(msgid, plural, ctx, f'{rel}:{line}', comment)
# plugin header strings
hdr = open(os.path.join(ROOT, 'bandhan-community.php'), encoding='utf8').read()
for field in ('Plugin Name', 'Description'):
    m = re.search(r'^\s*\*\s*' + field + r':\s*(.+)$', hdr, re.M)
    if m: add(m.group(1).strip(), None, None, 'bandhan-community.php', field)
ver = re.search(r'Version:\s*(\S+)', hdr).group(1)
out = ['# Copyright (C) %d Nitin Patil' % datetime.date.today().year,
 '# This file is distributed under the same license as the Bandhan Community plugin.',
 'msgid ""', 'msgstr ""',
 f'"Project-Id-Version: Bandhan Community {ver}\\n"',
 '"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/bandhan-community\\n"',
 '"MIME-Version: 1.0\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"',
 '"Content-Transfer-Encoding: 8bit\\n"',
 '"POT-Creation-Date: %s\\n"' % datetime.datetime.utcnow().strftime('%Y-%m-%d %H:%M+0000'),
 '"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n"', '"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n"',
 '"Language-Team: LANGUAGE <LL@li.org>\\n"', '"X-Domain: %s\\n"' % DOMAIN, '']
for (ctx, msgid), e in sorted(entries.items(), key=lambda kv: (kv[1]['refs'][0], kv[0][1])):
    for c in e['comments']: out.append('#. ' + c)
    out.append('#: ' + ' '.join(e['refs'][:8]))
    if re.search(r'%(?:\d+\$)?[sdfu]', msgid): out.append('#, php-format')
    if ctx is not None: out.append(f'msgctxt "{esc(ctx)}"')
    out.append(f'msgid "{esc(msgid)}"')
    if e['plural'] is not None:
        out += [f'msgid_plural "{esc(e["plural"])}"', 'msgstr[0] ""', 'msgstr[1] ""']
    else:
        out.append('msgstr ""')
    out.append('')
dest = os.path.join(ROOT, 'languages', DOMAIN + '.pot')
os.makedirs(os.path.dirname(dest), exist_ok=True)
open(dest, 'w', encoding='utf8').write('\n'.join(out))
print(f'{len(entries)} strings from {len(files)} files -> {os.path.relpath(dest, ROOT)}')
