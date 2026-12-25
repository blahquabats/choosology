#!/usr/bin/env python3
"""
Copy review sheet: every member-facing message in lang/en/*.json as one spreadsheet,
and the way back.

    python tools/copy_sheet.py export [--out FILE.xlsx]
        Writes tools/copy_sheet_out/copy-review.xlsx (sheet "Copy" plus "How to use").

    python tools/copy_sheet.py import FILE.xlsx|FILE.csv [--base COMMIT] [--apply]
        Compares the sheet's Text and Context columns with the catalogs and lists every
        change. Nothing is written without --apply. Rows whose new text would break the
        site (a missing or renamed {placeholder}, unbalanced braces, HTML other than
        <strong> <em> <b> <i> <br>, an empty text) are refused and listed; the rest apply.

        --base: the commit the sheet was made from, when the site's text has moved on since.
        Only what differs from that commit counts as an edit, so older text in the sheet
        never undoes newer; a message changed on both sides is refused and listed.

    python tools/copy_sheet.py selftest
        Checks the formatter, the validation and an export/import round trip.

Standard library only (Python 3.8+), so it runs anywhere the repo does. Only the Key, Text
and Context columns are read back; the others (Area, Screen, Example, Used in, Review,
Notes) are for the reviewer. After --apply, run the unit tests (I18nTest) and commit.
The long documents (lang/en/pages/*.md: Terms, Privacy, FAQ) are edited as files.
"""
import csv
import io
import json
import os
import re
import subprocess
import sys
import zipfile
from xml.etree import ElementTree as ET
from xml.sax.saxutils import escape

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LANG = os.path.join(ROOT, 'lang', 'en')
OUT_DIR = os.path.join(ROOT, 'tools', 'copy_sheet_out')
# Text and the reviewer's columns first: a Sheet beside the chat shows about six columns.
COLUMNS = ['Area', 'Screen', 'Text', 'Review', 'Notes', 'Context', 'Example', 'Used in', 'Key']
WIDTHS = [10, 15, 60, 11, 30, 42, 40, 30, 30]
REVIEW_CHOICES = ['OK', 'Change', 'Question']
ALLOWED_TAG = re.compile(r'<(?=[A-Za-z/])(?!/?(strong|em|b|i)>|br\s*/?>)')
SCAN_DIRS_SKIP = {'lang', 'tests', 'vendor', 'node_modules', 'oldstuff', '.git', 'tools', 'deploy', 'sql', 'storage', 'pics'}


# --------------------------------------------------------------------------- catalogs

def catalog_files():
    return sorted(f for f in os.listdir(LANG) if f.endswith('.json'))


def load_catalog(name):
    path = os.path.join(LANG, name)
    with open(path, encoding='utf-8') as fh:
        raw = fh.read()
    data = json.loads(raw)
    indent = '\t' if raw.split('\n', 2)[1].startswith('\t') else 2
    return data, indent


def save_catalog(name, data, indent):
    with open(os.path.join(LANG, name), 'w', encoding='utf-8', newline='\n') as fh:
        fh.write(json.dumps(data, ensure_ascii=False, indent=indent) + '\n')


def all_messages():
    """[(file, key, entry)] in catalog order."""
    out = []
    for name in catalog_files():
        data, _ = load_catalog(name)
        for key, entry in data.items():
            if key != '_meta':
                out.append((name, key, entry))
    return out


# --------------------------------------------------------------------------- message syntax

class MessageError(ValueError):
    pass


def parse(msg, pos=0, depth=0):
    """Parse an ICU-subset message into nodes: str | ('arg', name) | ('plural'|'select', name, {case: nodes}) | ('#',)."""
    nodes, buf = [], []
    while pos < len(msg):
        ch = msg[pos]
        if ch == '{':
            if buf:
                nodes.append(''.join(buf))
                buf = []
            node, pos = parse_arg(msg, pos + 1, depth)
            nodes.append(node)
            continue
        if ch == '}':
            if depth == 0:
                raise MessageError('a } with no { before it')
            break
        if ch == '#' and depth > 0:
            if buf:
                nodes.append(''.join(buf))
                buf = []
            nodes.append(('#',))
            pos += 1
            continue
        buf.append(ch)
        pos += 1
    if buf:
        nodes.append(''.join(buf))
    return nodes, pos


def parse_arg(msg, pos, depth):
    end = pos
    while end < len(msg) and msg[end] not in ',}':
        end += 1
    if end >= len(msg):
        raise MessageError('a { with no } after it')
    name = msg[pos:end].strip()
    if not re.fullmatch(r'[A-Za-z0-9_]+', name):
        raise MessageError('a placeholder name must be letters, digits or _ (found "{%s")' % name)
    if msg[end] == '}':
        return ('arg', name), end + 1
    rest = msg[end + 1:]
    m = re.match(r'\s*(plural|select)\s*,', rest)
    if not m:
        raise MessageError('{%s, …} must be plural or select' % name)
    kind = m.group(1)
    pos = end + 1 + m.end()
    cases = {}
    while True:
        while pos < len(msg) and msg[pos].isspace():
            pos += 1
        if pos >= len(msg):
            raise MessageError('{%s, %s} is not closed' % (name, kind))
        if msg[pos] == '}':
            pos += 1
            break
        cm = re.match(r'(=\d+|[A-Za-z_]+)\s*\{', msg[pos:])
        if not cm:
            raise MessageError('in {%s, %s}: expected a case such as one {…}' % (name, kind))
        case = cm.group(1)
        sub, pos = parse(msg, pos + cm.end(), depth + 1)
        if pos >= len(msg) or msg[pos] != '}':
            raise MessageError('in {%s, %s}: case %s is not closed' % (name, kind, case))
        pos += 1
        cases[case] = sub
    if 'other' not in cases:
        raise MessageError('{%s, %s} needs an "other {…}" case' % (name, kind))
    return (kind, name, cases), pos


def placeholder_names(nodes):
    names = set()
    for n in nodes:
        if isinstance(n, tuple):
            if n[0] == 'arg':
                names.add(n[1])
            elif n[0] in ('plural', 'select'):
                names.add(n[1])
                for sub in n[2].values():
                    names |= placeholder_names(sub)
    return names


def render(nodes, params, num=None):
    out = []
    for n in nodes:
        if isinstance(n, str):
            out.append(n)
        elif n[0] == '#':
            out.append('' if num is None else str(num))
        elif n[0] == 'arg':
            out.append(str(params.get(n[1], '{' + n[1] + '}')))
        elif n[0] == 'plural':
            v = params.get(n[1], 0)
            cases = n[2]
            sub = cases.get('=%s' % v) or (cases.get('one') if v == 1 else None) or cases['other']
            out.append(render(sub, params, v))
        else:
            v = str(params.get(n[1], 'other'))
            out.append(render(n[2].get(v, n[2]['other']), params, num))
    return ''.join(out)


def first_choices(nodes):
    """Plural and select variables with the values worth showing."""
    found = {}
    for n in nodes:
        if isinstance(n, tuple) and n[0] in ('plural', 'select'):
            if n[0] == 'plural':
                found[n[1]] = [1, 5] + [int(c[1:]) for c in n[2] if c.startswith('=')]
            else:
                found[n[1]] = [c for c in n[2] if c != 'other'] + ['other']
            for sub in n[2].values():
                for k, v in first_choices(sub).items():
                    found.setdefault(k, v)
    return found


def example(message):
    """Plural and select messages written out, one line per form; '' for plain messages."""
    try:
        nodes, _ = parse(message)
    except MessageError:
        return ''
    choices = first_choices(nodes)
    if not choices:
        return ''
    name, values = next(iter(choices.items()))
    lines = []
    for v in sorted(set(values), key=lambda x: (isinstance(x, str), x)):
        params = {name: v}
        for other, ovals in list(choices.items())[1:]:
            params[other] = ovals[0]
        lines.append(render(nodes, params))
    return '\n'.join(dict.fromkeys(lines))


def problems(new_text, old_text):
    """Why a new message would break the site; [] when it is fine."""
    out = []
    if new_text.strip() == '':
        return ['the text is empty']
    try:
        new_nodes, _ = parse(new_text)
    except MessageError as e:
        return ['braces: %s' % e]
    try:
        old_names = placeholder_names(parse(old_text)[0])
    except MessageError:
        old_names = set()
    new_names = placeholder_names(new_nodes)
    if new_names != old_names:
        missing = sorted(old_names - new_names)
        extra = sorted(new_names - old_names)
        bits = []
        if missing:
            bits.append('missing ' + ', '.join('{%s}' % n for n in missing))
        if extra:
            bits.append('unknown ' + ', '.join('{%s}' % n for n in extra))
        out.append('placeholders changed (%s); keep them as they were, or ask a developer for a new key' % '; '.join(bits))
    if ALLOWED_TAG.search(new_text):
        out.append('HTML other than <strong>, <em>, <b>, <i> and <br> is not allowed')
    if '\n' in new_text and '\n' not in old_text:
        out.append('a line break inside the text; use <br> where the page shows HTML')
    return out


# --------------------------------------------------------------------------- where keys are used

def usage_index(keys):
    wanted = set(keys)
    prefixes = []
    for name in catalog_files():
        data, _ = load_catalog(name)
        prefixes += data.get('_meta', {}).get('dynamic_prefixes', [])
    found = {k: [] for k in keys}
    key_rx = re.compile(r'["\']([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+\.?)["\']')
    for dirpath, dirnames, filenames in os.walk(ROOT):
        rel_dir = os.path.relpath(dirpath, ROOT).replace('\\', '/')
        top = rel_dir.split('/')[0]
        if top in SCAN_DIRS_SKIP or '/vendor' in rel_dir:
            dirnames[:] = []
            continue
        for fn in filenames:
            if not fn.endswith(('.php', '.js')) or fn.endswith('.min.js'):
                continue
            rel = os.path.normpath(os.path.join(rel_dir, fn)).replace('\\', '/')
            try:
                with open(os.path.join(dirpath, fn), encoding='utf-8', errors='replace') as fh:
                    src = fh.read()
            except OSError:
                continue
            for m in key_rx.finditer(src):
                k = m.group(1)
                if k in wanted and rel not in found[k]:
                    found[k].append(rel)
                elif k.endswith('.'):
                    for full in wanted:
                        if full.startswith(k) and any(full.startswith(p) for p in prefixes) and rel not in found[full]:
                            found[full].append(rel)
    return found


# --------------------------------------------------------------------------- xlsx writing

def col_letter(i):
    s = ''
    i += 1
    while i:
        i, r = divmod(i - 1, 26)
        s = chr(65 + r) + s
    return s


def cell_xml(ref, value, style):
    s = ' s="%d"' % style if style else ''
    if value is None or value == '':
        return '<c r="%s"%s/>' % (ref, s)
    text = escape(str(value)).replace('\n', '&#10;')
    return '<c r="%s"%s t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>' % (ref, s, text)


def sheet_xml(rows, widths, styles_by_col, header=True, freeze=True, validation=None, autofilter=True):
    cols = ''.join('<col min="%d" max="%d" width="%s" customWidth="1"/>' % (i + 1, i + 1, w) for i, w in enumerate(widths))
    view = ''
    if freeze:
        view = ('<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
                '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>')
    body = []
    for r, row in enumerate(rows, start=1):
        cells = []
        for c, value in enumerate(row):
            style = 1 if (header and r == 1) else styles_by_col.get(c, 0)
            cells.append(cell_xml('%s%d' % (col_letter(c), r), value, style))
        body.append('<row r="%d">%s</row>' % (r, ''.join(cells)))
    last = '%s%d' % (col_letter(len(widths) - 1), max(len(rows), 1))
    extra = ''
    if header and autofilter:
        extra += '<autoFilter ref="A1:%s"/>' % last
    if validation:
        col, choices = validation
        extra += ('<dataValidations count="1"><dataValidation type="list" allowBlank="1" showErrorMessage="0" sqref="%s2:%s%d">'
                  '<formula1>"%s"</formula1></dataValidation></dataValidations>') % (col, col, max(len(rows), 2), ','.join(choices))
    return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            '%s<cols>%s</cols><sheetData>%s</sheetData>%s</worksheet>') % (view, cols, ''.join(body), extra)


STYLES = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
          '<fonts count="3"><font><sz val="10"/><name val="Arial"/></font><font><b/><sz val="10"/><name val="Arial"/></font>'
          '<font><sz val="10"/><color rgb="FF666666"/><name val="Arial"/></font></fonts>'
          '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
          '<fill><patternFill patternType="solid"><fgColor rgb="FFF3F3F3"/><bgColor indexed="64"/></patternFill></fill></fills>'
          '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
          '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
          '<cellXfs count="4">'
          '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top"/></xf>'
          '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
          '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
          '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
          '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>')


def write_xlsx(path, sheets):
    """sheets: [(name, sheet_xml)]"""
    ct = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
          '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
          '<Default Extension="xml" ContentType="application/xml"/>'
          '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
          '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
          + ''.join('<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' % (i + 1) for i in range(len(sheets)))
          + '</Types>')
    rels = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            '</Relationships>')
    wb = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
          '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
          + ''.join('<sheet name="%s" sheetId="%d" r:id="rId%d"/>' % (escape(n), i + 1, i + 1) for i, (n, _) in enumerate(sheets))
          + '</sheets></workbook>')
    wbrels = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
              '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
              + ''.join('<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>' % (i + 1, i + 1) for i in range(len(sheets)))
              + '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' % (len(sheets) + 1)
              + '</Relationships>')
    with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
        z.writestr('[Content_Types].xml', ct)
        z.writestr('_rels/.rels', rels)
        z.writestr('xl/workbook.xml', wb)
        z.writestr('xl/_rels/workbook.xml.rels', wbrels)
        z.writestr('xl/styles.xml', STYLES)
        for i, (_, xml) in enumerate(sheets):
            z.writestr('xl/worksheets/sheet%d.xml' % (i + 1), xml)


HOW_TO = [
    ['How to use this sheet'],
    ['Each row of "Copy" is one message the site shows to members. Key says which; Area and Screen group them roughly in the order a member meets them.'],
    ['Edit Text to reword a message, and Context if its note is wrong. Nothing else is read back.'],
    ['Keep {placeholders} exactly as they are: the site fills them in (a name, a count, a link). Words in {n, plural, one {...} other {...}} are the singular and plural forms; Example shows them written out.'],
    ['<strong>, <em>, <b>, <i> and <br> are the only formatting. Other HTML is refused.'],
    ['Review and Notes are yours: mark rows OK, Change or Question and leave notes. They are not written anywhere.'],
    ['To apply your edits: download this sheet as .xlsx (or .csv), then run  python tools/copy_sheet.py import <file>  to see the changes, and again with --apply to write them. Or ask Claude to apply them.'],
    ['Rows that would break a page are refused with the reason, and the rest still apply. A change of meaning that needs a different placeholder goes to a developer as a new key.'],
    ['Not here: the Terms, Privacy and FAQ documents (lang/en/pages/*.md, edited as files), admin tools, the lab guide/mascot, dates, and text members type.'],
]


def export(out_path):
    msgs = all_messages()
    used = usage_index([k for _, k, _ in msgs])
    rows = [COLUMNS]
    for name, key, entry in msgs:
        parts = key.split('.')
        files = sorted(used.get(key, []))
        cells = {
            'Key': key,
            'Area': parts[0],
            'Screen': parts[1] if len(parts) > 2 else '',
            'Text': entry.get('message', ''),
            'Context': entry.get('context', ''),
            'Example': example(entry.get('message', '')),
            'Used in': ', '.join(files[:4]) + (' …' if len(files) > 4 else ''),
            'Review': '',
            'Notes': '',
        }
        rows.append([cells[c] for c in COLUMNS])
    styles = {COLUMNS.index('Text'): 2, COLUMNS.index('Notes'): 2, COLUMNS.index('Context'): 3,
              COLUMNS.index('Example'): 3, COLUMNS.index('Used in'): 3}
    copy = sheet_xml(rows, WIDTHS, styles, validation=(col_letter(COLUMNS.index('Review')), REVIEW_CHOICES))
    how = sheet_xml(HOW_TO, [120], {0: 2}, header=True, freeze=False, autofilter=False)
    os.makedirs(os.path.dirname(out_path), exist_ok=True)
    write_xlsx(out_path, [('Copy', copy), ('How to use', how)])
    return len(rows) - 1


# --------------------------------------------------------------------------- reading a sheet back

NS = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
      'r': 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'}


def col_index(ref):
    letters = re.match(r'[A-Z]+', ref).group(0)
    n = 0
    for ch in letters:
        n = n * 26 + (ord(ch) - 64)
    return n - 1


def text_of(el):
    return ''.join(t.text or '' for t in el.iter('{%s}t' % NS['m']))


def read_xlsx(path, sheet_name='Copy'):
    with zipfile.ZipFile(path) as z:
        wb = ET.fromstring(z.read('xl/workbook.xml'))
        rels = ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))
        targets = {r.get('Id'): r.get('Target') for r in rels}
        sheets = [(s.get('name'), targets[s.get('{%s}id' % NS['r'])]) for s in wb.find('m:sheets', NS)]
        chosen = next((t for n, t in sheets if n == sheet_name), sheets[0][1])
        chosen = chosen.lstrip('/')
        if not chosen.startswith('xl/'):
            chosen = 'xl/' + chosen
        shared = []
        if 'xl/sharedStrings.xml' in z.namelist():
            sst = ET.fromstring(z.read('xl/sharedStrings.xml'))
            shared = [text_of(si) for si in sst.findall('m:si', NS)]
        ws = ET.fromstring(z.read(chosen))
    rows = []
    for row in ws.iter('{%s}row' % NS['m']):
        cells = {}
        for c in row.findall('m:c', NS):
            t = c.get('t')
            v = c.find('m:v', NS)
            if t == 's' and v is not None:
                val = shared[int(v.text)]
            elif t == 'inlineStr':
                val = text_of(c.find('m:is', NS))
            elif v is not None:
                val = v.text or ''
                if t not in ('str', 'e') and re.fullmatch(r'-?\d+\.0', val):
                    val = val[:-2]
            else:
                val = ''
            cells[col_index(c.get('r'))] = val
        if cells:
            rows.append([cells.get(i, '') for i in range(max(cells) + 1)])
    return rows


def read_csv(path):
    with open(path, encoding='utf-8-sig', newline='') as fh:
        return [row for row in csv.reader(fh)]


def read_sheet(path):
    return read_xlsx(path) if path.lower().endswith('.xlsx') else read_csv(path)


def messages_at(commit):
    """{key: entry} as the catalogs were at a commit."""
    git = lambda *a: subprocess.run(['git', *a], cwd=ROOT, check=True, stdout=subprocess.PIPE).stdout.decode('utf-8')
    out = {}
    for path in git('ls-tree', '--name-only', commit, 'lang/en/').split():
        if path.endswith('.json'):
            out.update(json.loads(git('show', '%s:%s' % (commit, path))))
    out.pop('_meta', None)
    return out


def compare(rows, base=None):
    """(changes, refused, unknown_keys) from a sheet's rows against the catalogs. base: messages_at()."""
    header = [h.strip() for h in rows[0]]
    try:
        ki, ti, ci = header.index('Key'), header.index('Text'), header.index('Context')
    except ValueError:
        raise SystemExit('The sheet needs Key, Text and Context columns in its first row (found: %s).' % ', '.join(header))
    by_key = {k: (name, e) for name, k, e in all_messages()}
    changes, refused, unknown = [], [], []
    for n, row in enumerate(rows[1:], start=2):
        get = lambda i: (row[i] if i < len(row) else '').replace('\r\n', '\n')
        key = get(ki).strip()
        if not key:
            continue
        made = (base or {}).get(key)
        if made is not None and get(ti) == made.get('message', '') and get(ci) == made.get('context', ''):
            continue
        if key not in by_key:
            unknown.append((n, key))
            continue
        name, entry = by_key[key]
        old_text, old_ctx = entry.get('message', ''), entry.get('context', '')
        new_text, new_ctx = get(ti), get(ci)
        if made is not None:
            if new_text == made.get('message', ''):
                new_text = old_text
            elif old_text not in (made.get('message', ''), new_text):
                refused.append((n, key, new_text, ['the site changed this one too, to: ' + old_text]))
                new_text = old_text
            if new_ctx == made.get('context', ''):
                new_ctx = old_ctx
        if new_text != old_text:
            why = problems(new_text, old_text)
            if why:
                refused.append((n, key, new_text, why))
            else:
                changes.append((name, key, 'message', old_text, new_text))
        if new_ctx != old_ctx:
            if new_ctx.strip() == '':
                refused.append((n, key, '(context)', ['the context note is empty']))
            else:
                changes.append((name, key, 'context', old_ctx, new_ctx))
    return changes, refused, unknown


def apply(changes):
    by_file = {}
    for name, key, field, _old, new in changes:
        by_file.setdefault(name, []).append((key, field, new))
    for name, items in by_file.items():
        data, indent = load_catalog(name)
        for key, field, new in items:
            data[key][field] = new
        save_catalog(name, data, indent)
    return sorted(by_file)


def do_import(path, write, base=None):
    changes, refused, unknown = compare(read_sheet(path), messages_at(base) if base else None)
    for name, key, field, old, new in changes:
        label = 'Text' if field == 'message' else 'Context'
        print('%s (%s)\n  was: %s\n  now: %s\n' % (key, label, old, new))
    for n, key, new, why in refused:
        print('REFUSED row %d, %s: %s\n  %s\n' % (n, key, '; '.join(why), new))
    for n, key in unknown:
        print('Row %d: no message has the key "%s" (renamed or removed since the sheet was made?); skipped.' % (n, key))
    print('%d change(s), %d refused, %d unknown key(s).' % (len(changes), len(refused), len(unknown)))
    if write and changes:
        files = apply(changes)
        print('Wrote %s. Now run the unit tests (I18nTest) and commit.' % ', '.join('lang/en/' + f for f in files))
    elif changes:
        print('Nothing written. Run again with --apply to write these changes.')
    return 1 if refused else 0


# --------------------------------------------------------------------------- self test

def selftest():
    import tempfile
    assert render(parse('{n, plural, one {# item} other {# items}}')[0], {'n': 1}) == '1 item'
    assert render(parse('{n, plural, =0 {none} one {# item} other {# items}}')[0], {'n': 0}) == 'none'
    assert render(parse('Hi {name}!')[0], {'name': 'Ada'}) == 'Hi Ada!'
    assert example('{n, plural, one {# ending found} other {# endings found}}') == '1 ending found\n5 endings found'
    assert example('Plain') == ''
    assert problems('Hello {name}', 'Hi {name}') == []
    assert problems('Hello', 'Hi {name}')[0].startswith('placeholders changed (missing {name})')
    assert problems('Hi {nme}', 'Hi {name}')[0].startswith('placeholders changed')
    assert problems('Hi {name', 'Hi {name}')[0].startswith('braces')
    assert 'HTML' in problems('<a href="x">Hi</a>', 'Hi')[0]
    assert problems('<strong>Hi</strong><br>there', 'Hi there') == []
    assert problems(' ', 'Hi') == ['the text is empty']
    assert problems('{n, plural, one {#}}', '{n, plural, one {#} other {#}}')[0].startswith('braces')
    with tempfile.TemporaryDirectory() as tmp:
        path = os.path.join(tmp, 'copy.xlsx')
        count = export(path)
        rows = read_xlsx(path)
        assert len(rows) == count + 1 and rows[0] == COLUMNS, 'round trip lost rows'
        changes, refused, unknown = compare(rows)
        assert (changes, refused, unknown) == ([], [], []), 'an untouched sheet should change nothing'
        ki, ti = COLUMNS.index('Key'), COLUMNS.index('Text')
        assert COLUMNS.index('Text') < 4, 'Text should be in view in a narrow pane'
        target = next(r for r in rows[1:] if r[ki] == 'common.cancel')
        target[ti] = 'Never mind'
        changes, refused, _ = compare(rows)
        assert changes == [('common.json', 'common.cancel', 'message', 'Cancel', 'Never mind')] and not refused
        was = {k: dict(e) for _n, k, e in all_messages()}
        was['common.close'] = dict(was['common.close'], message='Shut')      # older text in the sheet
        next(r for r in rows[1:] if r[ki] == 'common.close')[ti] = 'Shut'
        assert compare(rows, was)[0] == changes, 'older text should not come back'
        next(r for r in rows[1:] if r[ki] == 'common.close')[ti] = 'Shut it'
        assert compare(rows, was)[1][0][1] == 'common.close', 'changed on both sides'
        next(r for r in rows[1:] if r[ki] == 'common.close')[ti] = was['common.close']['message'] = next(e['message'] for _n, k, e in all_messages() if k == 'common.close')
        csv_path = os.path.join(tmp, 'copy.csv')
        with open(csv_path, 'w', encoding='utf-8', newline='') as fh:
            csv.writer(fh).writerows(rows)
        assert compare(read_csv(csv_path))[0] == changes, 'csv should read like xlsx'
    print('selftest ok (%d messages)' % count)
    return 0


def main(argv):
    if len(argv) < 2 or argv[1] not in ('export', 'import', 'selftest'):
        print(__doc__)
        return 2
    if argv[1] == 'export':
        out = os.path.join(OUT_DIR, 'copy-review.xlsx')
        if '--out' in argv:
            out = argv[argv.index('--out') + 1]
        n = export(out)
        print('Wrote %d messages to %s' % (n, os.path.relpath(out, ROOT)))
        return 0
    if argv[1] == 'selftest':
        return selftest()
    if len(argv) < 3:
        print('Give the sheet to read: python tools/copy_sheet.py import FILE.xlsx [--apply]')
        return 2
    return do_import(argv[2], '--apply' in argv, argv[argv.index('--base') + 1] if '--base' in argv else None)


if __name__ == '__main__':
    sys.exit(main(sys.argv))
