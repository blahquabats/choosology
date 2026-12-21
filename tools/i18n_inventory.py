#!/usr/bin/env python3
"""Inventory user-facing text in Choosology (heuristic).

Usage: python tools/i18n_inventory.py [repo_root] [out_dir]
Writes strings.csv (one row per string) and summary.md.
Heuristic: expect some false positives (code-ish strings) and misses
(text built from fragments, text stored in the database).
"""
import csv, html, os, re, sys
from collections import Counter, defaultdict

ROOT = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '..'))
OUT = os.path.abspath(sys.argv[2] if len(sys.argv) > 2 else os.path.join(ROOT, 'tools', 'i18n_inventory_out'))

SKIP_DIRS = {'.git', 'oldstuff', 'vendor', 'node_modules', 'tests', 'images', 'style', 'storage',
             'deploy', 'tools', 'sql', 'mockups', 'pics', '.claude'}
SKIP_FILES = {'connect.php', 'connect.local.php', 'connect.local.php.example', 'db-config.php',
              'paths-config.php', 'router.php'}

# ---------------------------------------------------------------- areas
AREA_RULES = [  # (regex on relative path, area)
    (r'(^|/)(terms|privacy)\.php$|legal-pages', 'legal'),
    (r'(^|/)about\.php$|about-content', 'about-faq'),
    (r'bulletin|digest|run_digests|send_bulletins', 'email'),
    (r'guide', 'guide-mascot'),
    (r'restricted|officeadmin|office-admin|news-admin|adventure-review', 'admin'),
    (r'datascrip|ledger|degrees|awards|clipboard|results|(^|/)office|ajax/office', 'office-dashboard'),
    (r'hints', 'common-misc'),
    (r'story-metrics|storymetrics', 'browse-home-news'),
    (r'signup|authent|login|signin|password|resetpass|forgot|account-removal|removeaccount|restricted', 'auth-account'),
    (r'(^|/)account|saveaccount|prefs\.php|switch\.php', 'auth-account'),
    (r'officeadmin|office-admin|news-admin|guide-admin|adventure-review', 'admin'),
    (r'message|comments|fetchcomments|messagesfunc', 'messages-comments'),
    (r'clipboard|ledger|degrees|awards|results|story-metrics|storymetrics', 'office-dashboard'),
    (r'vised|screen-editor|screen-autosave|editor-panels|adv-settings|advsettings|saveadvmeta|structure|addchoicescreen|screenajax|screen-choice|screen-schema|newadventure|deleteadventure|applystructure|loadadvstructure|try-draft|trydraft|(^|/)try\.php|experiments|datascrip|hints', 'editor'),
    (r'resource|upload|pic|thumbs', 'resources-images'),
    (r'office', 'office-dashboard'),
    (r'(^|/)view|play|ending|rating|rate\.php|ratjax|choice-blind|story-unavailable|story-preview|story-suggestions|share', 'reader'),
    (r'browse|search|feed|home|news|author|labfeed|index|buildadvflag', 'browse-home-news'),
]
def area_for(rel):
    for rx, a in AREA_RULES:
        if re.search(rx, rel):
            return a
    return 'common-misc'

# ---------------------------------------------------------------- classifier
FONT_NAMES = set()
def load_font_names():
    try:
        src = open(os.path.join(ROOT, 'font-options.php'), encoding='utf-8', errors='replace').read()
    except OSError:
        return
    for stack in re.findall(r'["\']([^"\']*,[^"\']*(?:serif|monospace|cursive|fantasy)[^"\']*)["\']', src):
        for name in stack.split(','):
            FONT_NAMES.add(name.strip().strip('"\''))
    for m in re.findall(r'["\']([^"\'<>]{2,40})["\']\s*=>\s*["\'][^"\']*(?:serif|monospace|cursive|fantasy)', src):
        FONT_NAMES.add(m.strip())

# Kept hard-coded by decision (AGENTS.md): admin tools and the lab guide/mascot.
EXEMPT_AREAS = {'admin', 'guide-mascot'}

SQL_RX = re.compile(r'^\s*(select|insert|update|delete|create|alter|show|replace|drop|set\s+names)\b|\b(from|where|values)\b.*\b(and|or|limit|order|=)', re.I)
EVENTS = set('click dblclick keyup keydown keypress change input submit focus blur mouseenter mouseleave mouseover mouseout mousedown mouseup touchstart touchend resize scroll load hover'.split())
TAG_RX = re.compile(r'<[^>]*>')
JS_SKIP_CALL = re.compile(r'(\$|jQuery|\.find|\.attr|\.prop|\.on|\.off|\.css|\.addClass|\.removeClass|\.toggleClass|\.hasClass|\.data|\.closest|\.children|\.parent|\.is|\.filter|getElementById|querySelector|querySelectorAll|getItem|setItem|removeItem|createElement|addEventListener|\.get|\.post|\.getJSON|\.ajax|require|\.trigger|\.not|\.siblings|\.next|\.prev|\.call|\.indexOf|\.split|\.join|\.replace|\.match|\.test|new\s+RegExp|\.dateFormat|\.format)\s*\(\s*$')
PHP_SKIP_CALL = re.compile(r'(header|define|defined|constant|setcookie|ini_set|ini_get|session_name|date|gmdate|strtotime|preg_\w+|str_replace|explode|implode|in_array|array_key_exists|isset|json_encode|mysqli_\w+|query|prepare|bind_param|require|require_once|include|include_once|getenv|function_exists|class_exists|method_exists|sprintf|printf|number_format|htmlspecialchars|trim|rtrim|ltrim|strpos|stripos|substr|str_pad|hash|hash_hmac|setlocale|mb_\w+|filter_var|choosology_\w+_url|choosology_safe_\w+|error_log|ctype_\w+|hash_equals|file_\w+|fopen|is_\w+|unlink|mkdir|basename|pathinfo|chr|ord)\s*\(\s*$', re.I)

def clean_text(s):
    s = TAG_RX.sub(' ', s)
    s = html.unescape(s)
    s = re.sub(r'\s+', ' ', s).strip()
    return s

def looks_user_text(raw):
    t = clean_text(raw)
    if len(t) < 2 or not re.search(r'[A-Za-z]{2}', t):
        return None
    if SQL_RX.search(t):
        return None
    if re.search(r'\b(LIMIT|ADD COLUMN|ALTER TABLE|JOIN|ORDER BY|GROUP BY|NOT NULL|DEFAULT NULL|VARCHAR|CHAR\(|AUTO_INCREMENT|IS NULL|COALESCE|DISTINCT|ON DUPLICATE)\b', t):
        return None  # SQL fragment
    if re.search(r'!=|==|<=|>=|\s=\s|\w\.\w+\s*=|=["\']|\bAND\b|\bOR\b', t):
        return None  # SQL / markup / code fragment
    if re.search(r'\b(sans-serif|serif|monospace|cursive|fantasy)\b', t) and ',' in t:
        return None  # font stack
    if t in FONT_NAMES or re.match(r'^(use strict|px solid|path=/.*|.*SameSite.*|Lax|Strict)$', t, re.I):
        return None
    if re.match(r'^[MmLlHhVvCcSsQqTtAaZz][\d\s.,hvlmzcsqtaHVLMZCSQTA-]+$', t):
        return None  # SVG path
    if re.match(r'^(https?:|mailto:|data:|javascript:|\.{0,2}/)', t):
        return None
    if re.search(r'[{};]\s*$', t) and re.search(r'[{}]', t) and ';' in t:
        return None  # code / css
    if re.search(r'\b(function|var|return|document\.|window\.)\b|=>|===|!==|&&|\|\|', t):
        return None
    if re.match(r'^[\w\-]+\s*:\s*[^ ]+;?$', t) or re.search(r'(^|;)\s*[a-z\-]+\s*:\s*[^;]+;', t):
        return None  # css declarations
    if re.match(r'^[YmdDjlNSwzWFMntLoyaABgGhHisuveIOPTZcrU\\ :\-/,.]+$', t) and re.search(r'[YmdHis]', t) and ' ' not in t.strip(' ') or re.match(r'^[YmdHisDjlMFn]([\-/: ,.][YmdHisDjlMFnaA]+)+$', t):
        return None  # date format
    toks = t.split()
    if len(toks) == 1:
        w = toks[0]
        if re.match(r'^[A-Z][a-z]{2,}[!?.:…]?$', w) or re.match(r'^[A-Z][a-z]+(\'[a-z]+)?[!?.]$', w):
            return t  # single capitalised word: button / label
        if re.match(r'^[A-Z][a-z]+(-[A-Za-z]+)+[.!?]?$', w) and not re.match(r'^(Content|Cache|X|Accept|Set|Last|If)-', w):
            return t
        return None
    if all(tok.lower() in EVENTS for tok in toks):
        return None
    if t == t.lower():
        marked = sum(1 for tok in toks if re.search(r'[-_#.\[\]=]', tok))
        if marked * 2 >= len(toks):
            return None  # class lists / selectors
    if re.match(r'^[\w\-\.]+(\s+[\w\-\.]+)*$', t) and re.search(r'_', t) and not re.search(r'[A-Z]', t):
        return None
    if re.match(r'^(%[sd0-9.]*\s*)+$', t):
        return None
    return t

# ---------------------------------------------------------------- scanners
def line_at(text, idx, base=1):
    return base + text.count('\n', 0, idx)

def scan_code(src, lang, base_line=1):
    """Yield (offset, raw_string, prev_ctx, next_ctx, quote) for string literals in PHP or JS code."""
    i, n = 0, len(src)
    while i < n:
        c = src[i]
        if c == '/' and i + 1 < n and src[i+1] == '/':
            j = src.find('\n', i)
            i = n if j < 0 else j
            continue
        if lang == 'php' and c == '#' and not src.startswith('#[', i):
            j = src.find('\n', i)
            i = n if j < 0 else j
            continue
        if c == '/' and i + 1 < n and src[i+1] == '*':
            j = src.find('*/', i + 2)
            i = n if j < 0 else j + 2
            continue
        if lang == 'php' and src.startswith('<<<', i):
            m = re.match(r'<<<\s*["\']?(\w+)["\']?\r?\n', src[i:])
            if m:
                tag = m.group(1)
                body_start = i + m.end()
                endm = re.compile(r'^\s*' + re.escape(tag) + r'\b', re.M).search(src, body_start)
                end = endm.start() if endm else n
                yield ('heredoc', body_start, src[body_start:end], src[max(0, i-40):i], '')
                i = endm.end() if endm else n
                continue
        if c in '"\'' or (lang == 'js' and c == '`'):
            j = i + 1
            while j < n and src[j] != c:
                if src[j] == '\\':
                    j += 1
                j += 1
            raw = src[i+1:j]
            yield (c, i + 1, raw, src[max(0, i-40):i], src[j+1:j+12])
            i = j + 1
            continue
        if lang == 'js' and c == '/':
            # crude regex-literal skip
            k = i - 1
            while k >= 0 and src[k] in ' \t':
                k -= 1
            if k < 0 or src[k] in '(,=:[!&|?{};\n':
                j = i + 1
                while j < n and src[j] not in '/\n':
                    if src[j] == '\\':
                        j += 1
                    elif src[j] == '[':
                        while j < n and src[j] != ']':
                            j += 1
                    j += 1
                i = j + 1
                continue
        i += 1

def norm_interp(raw, quote, lang):
    s = raw
    if quote == '`':
        s = re.sub(r'\$\{[^}]*\}', '{var}', s)
    if lang == 'php' and quote in ('"', 'heredoc'):
        s = re.sub(r'\{\$[^}]*\}|\$[A-Za-z_]\w*(\[[^\]]*\]|->\w+)*', '{var}', s)
    s = s.replace('\\n', ' ').replace('\\t', ' ').replace("\\'", "'").replace('\\"', '"')
    return s

ATTR_RX = re.compile(r'\b(title|placeholder|alt|aria-label|value|data-tip|data-title|label)\s*=\s*("([^"]*)"|\'([^\']*)\')', re.I)

def scan_html(seg, rows, rel, seg_line, interp_left, interp_right):
    # scripts -> JS
    def js_repl(m):
        body_off = m.start(2)
        scan_js_block(m.group(2), rows, rel, line_at(seg, body_off, seg_line))
        return ' ' * len(m.group(0))  # keep offsets
    seg2 = re.sub(r'(<script\b[^>]*>)(.*?)(</script>)', js_repl, seg, flags=re.S | re.I)
    seg2 = re.sub(r'<style\b.*?</style>|<!--.*?-->', lambda m: re.sub(r'[^\n]', ' ', m.group(0)), seg2, flags=re.S | re.I)
    for m in ATTR_RX.finditer(seg2):
        val = m.group(3) if m.group(3) is not None else m.group(4)
        if m.group(1).lower() == 'value' and not re.search(r'type\s*=\s*["\']?(submit|button|reset)', seg2[max(0, m.start()-120):m.end()+120], re.I):
            continue
        t = looks_user_text(val)
        if t:
            rows.append(dict(file=rel, line=line_at(seg2, m.start(), seg_line), kind='html-attr:' + m.group(1).lower(), text=t, fragment=''))
    wrapped = '>' + seg2 + '<'
    for m in re.finditer(r'>([^<>]+)<', wrapped):
        raw = m.group(1)
        t = looks_user_text(raw)
        if not t:
            continue
        frag = ''
        if (m.start() == 0 and interp_left and raw.strip()) or (m.end() == len(wrapped) and interp_right):
            frag = 'interpolated'
        rows.append(dict(file=rel, line=line_at(seg2, max(0, m.start(1) - 1), seg_line), kind='html-text', text=t, fragment=frag))

def emit_code_strings(src, lang, rows, rel, base_line):
    for quote, off, raw, prev, nxt in scan_code(src, lang):
        p = prev.rstrip()
        if quote == 'heredoc' or ('<' in raw and re.search(r'<\w+[^>]*>', raw)):
            # string that contains markup: treat as HTML snippet
            s = norm_interp(raw, quote, lang)
            sub = []
            scan_html(s, sub, rel, line_at(src, off, base_line), True, True)
            for r in sub:
                r['kind'] = ('php' if lang == 'php' else 'js') + '-html:' + r['kind']
                r['fragment'] = r['fragment'] or ('concat' if re.search(r'[.+]\s*$', p) or re.match(r'\s*[.+]', nxt) else '')
            rows.extend(sub)
            continue
        if p.endswith('[') and nxt.lstrip().startswith(']'):
            continue  # array key
        if re.match(r'\s*=>', nxt):
            continue  # array key
        if lang == 'js' and (JS_SKIP_CALL.search(p) or re.match(r'\s*:', nxt) and re.search(r'[{,]\s*$', p)):
            continue  # selector / object key
        if lang == 'php' and PHP_SKIP_CALL.search(p):
            continue
        if re.search(r'(case|===?|!==?)\s*$', p):
            continue  # comparisons with codes
        s = norm_interp(raw, quote, lang)
        t = looks_user_text(s)
        if not t:
            continue
        frag = ''
        if re.search(r'[.+]\s*$', p) or re.match(r'\s*[.+]\s*[$\w(]', nxt):
            frag = 'concat'
        if '{var}' in t:
            frag = (frag + ' interpolated').strip()
        rows.append(dict(file=rel, line=line_at(src, off, base_line), kind=lang + '-string', text=t, fragment=frag))

def scan_js_block(src, rows, rel, base_line):
    emit_code_strings(src, 'js', rows, rel, base_line)

def scan_php_file(text, rows, rel):
    # split into HTML / PHP segments
    pos, n = 0, len(text)
    in_php = False
    parts = []  # (is_php, start, end)
    while pos < n:
        if not in_php:
            m = re.compile(r'<\?(php|=)?').search(text, pos)
            end = m.start() if m else n
            parts.append((False, pos, end))
            if not m:
                break
            pos = m.end()
            in_php = True
        else:
            # find closing ?> outside strings/comments
            j, end = pos, n
            while j < n:
                c = text[j]
                if text.startswith('?>', j):
                    end = j
                    break
                if c in '"\'':
                    k = j + 1
                    while k < n and text[k] != c:
                        if text[k] == '\\':
                            k += 1
                        k += 1
                    j = k + 1
                    continue
                if text.startswith('//', j) or (c == '#' and not text.startswith('#[', j)):
                    nl = text.find('\n', j)
                    cl = text.find('?>', j)
                    if cl != -1 and (nl == -1 or cl < nl):
                        j = cl
                        continue
                    j = n if nl == -1 else nl
                    continue
                if text.startswith('/*', j):
                    k = text.find('*/', j + 2)
                    j = n if k == -1 else k + 2
                    continue
                if text.startswith('<<<', j):
                    m = re.match(r'<<<\s*["\']?(\w+)["\']?\r?\n', text[j:])
                    if m:
                        endm = re.compile(r'^\s*' + re.escape(m.group(1)) + r'\b', re.M).search(text, j + m.end())
                        j = endm.end() if endm else n
                        continue
                j += 1
            parts.append((True, pos, end))
            pos = end + 2
            in_php = False
    for idx, (is_php, s, e) in enumerate(parts):
        seg = text[s:e]
        base = line_at(text, s)
        if is_php:
            emit_code_strings(seg, 'php', rows, rel, base)
        else:
            scan_html(seg, rows, rel, base, idx > 0, idx < len(parts) - 1)

def main():
    load_font_names()
    rows = []
    for dirpath, dirnames, filenames in os.walk(ROOT):
        rel_dir = os.path.relpath(dirpath, ROOT).replace('\\', '/')
        dirnames[:] = [d for d in dirnames if d not in SKIP_DIRS and not (rel_dir in ('.', '') and d == 'scripts' and False)]
        if rel_dir.startswith('scripts/vendor') or rel_dir.startswith('scripts/lib'):
            dirnames[:] = []
            continue
        for fn in filenames:
            rel = (fn if rel_dir == '.' else rel_dir + '/' + fn)
            if fn in SKIP_FILES:
                continue
            if rel.startswith('scripts/') and fn.endswith('.php'):
                if not re.search(r'bulletin|digest', fn):
                    continue  # CLI maintenance scripts
            path = os.path.join(dirpath, fn)
            try:
                text = open(path, encoding='utf-8', errors='replace').read()
            except OSError:
                continue
            if fn.endswith('.php'):
                scan_php_file(text, rows, rel)
            elif fn.endswith('.js') and not fn.endswith('.min.js'):
                scan_js_block(text, rows, rel, 1)
            elif fn.endswith(('.html', '.htm')):
                scan_html(text, rows, rel, 1, False, False)
    # dedupe exact (file,line,text)
    seen, out = set(), []
    for r in rows:
        k = (r['file'], r['line'], r['text'])
        if k in seen:
            continue
        if r['file'] == 'font-options.php' and re.match(r'^([A-Z0-9][\w]*\s?)+$', r['text']):
            continue  # font names are proper nouns
        seen.add(k)
        r['area'] = area_for(r['file'])
        r['surface'] = 'lite' if r['file'].startswith('lite/') else ('email' if r['area'] == 'email' else 'classic/shared')
        r['words'] = len(r['text'].split())
        out.append(r)
    out.sort(key=lambda r: (r['area'], r['file'], r['line']))
    os.makedirs(OUT, exist_ok=True)
    with open(os.path.join(OUT, 'strings.csv'), 'w', newline='', encoding='utf-8') as f:
        w = csv.DictWriter(f, fieldnames=['area', 'surface', 'file', 'line', 'kind', 'fragment', 'words', 'text'])
        w.writeheader()
        w.writerows(out)
    # summary
    by_area = defaultdict(list)
    for r in out:
        by_area[r['area']].append(r)
    uniq_texts = Counter(r['text'] for r in out)
    lines = ['# Choosology user-facing text inventory', '',
             'Areas marked (exempt) stay hard-coded by decision (see AGENTS.md, "User-facing text"). Date formats are not listed.', '',
             f'- Strings found: **{len(out)}** ({len(uniq_texts)} distinct), about **{sum(r["words"] for r in out):,}** words',
             f'- Built from fragments (concatenated or interpolated): **{sum(1 for r in out if r["fragment"])}**',
             f'- In Lite pages: {sum(1 for r in out if r["surface"]=="lite")}; Classic/shared: {sum(1 for r in out if r["surface"]=="classic/shared")}; email: {sum(1 for r in out if r["surface"]=="email")}',
             '', '| Area | Strings | Distinct | Words | Fragments | Files |', '| --- | ---: | ---: | ---: | ---: | ---: |']
    for a in sorted(by_area, key=lambda a: (a in EXEMPT_AREAS, -len(by_area[a]))):
        rs = by_area[a]
        label = f'{a} (exempt)' if a in EXEMPT_AREAS else a
        lines.append(f'| {label} | {len(rs)} | {len(set(r["text"] for r in rs))} | {sum(r["words"] for r in rs):,} | {sum(1 for r in rs if r["fragment"])} | {len(set(r["file"] for r in rs))} |')
    lines += ['', '## Files with the most strings', '', '| File | Strings |', '| --- | ---: |']
    for fpath, c in Counter(r['file'] for r in out).most_common(25):
        lines.append(f'| {fpath} | {c} |')
    lines += ['', '## Most repeated strings (candidates for shared `common.*` keys)', '', '| Text | Times |', '| --- | ---: |']
    for t, c in uniq_texts.most_common(30):
        if c < 3:
            break
        lines.append(f'| {t[:80].replace("|", "/")} | {c} |')
    lines += ['', '## By kind', '']
    for k, c in Counter(r['kind'] for r in out).most_common():
        lines.append(f'- {k}: {c}')
    open(os.path.join(OUT, 'summary.md'), 'w', encoding='utf-8').write('\n'.join(lines) + '\n')
    print('\n'.join(lines))

if __name__ == '__main__':
    main()
