#!/usr/bin/env python3
"""Builds subdomains/dnd/srd.json (the rules lookup) from the SRD 5.2 in Markdown.

Usage: python build-dnd-rules.py <src/ folder of github.com/springbov/dndsrd5.2_markdown> <srd.json> <SRD_CC_v5.2.1.txt>
The text file is 'pdftotext -enc UTF-8' of the official PDF (https://www.dndbeyond.com/srd). The numbers and texts of monsters
and 15 magic items come from it, because the Markdown has errors there. Entries whose wording differs from it are reported.
Only SRD material (CC-BY-4.0) belongs in the output, never text from other books.

Entry: k kind, n name, s subtitle, t Markdown text; spells also lv, sc (school), cl (classes), co, ri; monsters sb (statblock), cr.
"""
import difflib, io, json, re, sys
from pathlib import Path

SRC, OUT = Path(sys.argv[1]), Path(sys.argv[2])
E = []
PDF = io.open(sys.argv[3], encoding='utf-8').read().replace('\f', '\n').replace('’', "'")
PDF = re.sub(r'\n\s*(\d+ )?System Reference Document 5\.2\.1( \d+)?\s*\n', '\n', PDF)
PDF = re.sub(r'\n[ \t]*[1-3]\d\d[ \t]*(?=\n)', '', PDF)   # page numbers
CONDS = 'Blinded Charmed Deafened Exhaustion Frightened Grappled Incapacitated Invisible Paralyzed Petrified Poisoned Prone Restrained Stunned Unconscious'.split()

def read(name):
    t = io.open(SRC / (name + '.md'), encoding='utf-8').read().replace('\r\n', '\n').replace('\u00a0', ' ')
    return re.sub(r'[ \t]+$', '', t, flags=re.M)
def title(s): return re.sub(r'\s+', ' ', re.sub(r'[*_#]', '', s)).strip(' …"')
def text(s):
    s = re.sub(r'^Table: *(.+)$', r'**\1**\n', s, flags=re.M)
    s = re.sub(r'^\| *(-[-| :]*)$', lambda m: re.sub(r'-{4,}', '---', m.group(0)), s, flags=re.M)
    s = '\n'.join(re.sub(r' {2,}', ' ', l) if l.startswith('|') else l for l in s.split('\n'))
    return re.sub(r'\n{3,}', '\n\n', s).strip()
def add(k, n, s, t, **x):
    n = title(n)
    m = re.match(r'(.+?) \(((?:[\d,/]+|Varies)[^()]*(?:GP|SP|CP)?)\)$', n) if k == 'gear' else None   # the price belongs in the subtitle
    if m: n, s = m.group(1), s + ' · ' + m.group(2)
    if text(t) or x.get('sb'): E.append({'k': k, 'n': n, 's': s, 't': text(t), **x})
def tree(t):
    """[(level, title, text below it up to the next heading)]"""
    p = re.split(r'^(#{1,6}) +(.+)$', t, flags=re.M)
    return [(len(p[i]), title(p[i + 1]), p[i + 2]) for i in range(1, len(p), 3)]
def chapter(t, where, kind='rule', deep=()):
    """One entry per ### (its #### inside), per ## with its own text; #### get their own entry below headings in 'deep'."""
    h2 = h3 = ''; cur = None
    def flush():
        nonlocal cur
        if cur: add(*cur[:4]); cur = None
    for lv, n, body in tree(t):
        if lv <= 2:
            flush(); h2, h3 = n, ''
            cur = [kind, n, where, body]
        elif lv == 3:
            flush(); h3 = n
            cur = [kind, n, where + (' · ' + h2 if h2 and h2 != where else ''), body]
        elif (h3 or h2) in deep:
            flush(); cur = [deep[h3 or h2], n, h3 or h2, body]
        else:
            if cur: cur[3] += '\n\n**' + n + '**\n\n' + body
            else: cur = [kind, n, where + ' · ' + (h3 or h2), body]
    flush()

# ---- rules ----
chapter(read('01_PlayingTheGame'), 'Playing the Game')
chapter(read('02_CharacterCreation'), 'Character Creation')
for lv, n, body in tree(read('08_RulesGlossary')):
    if lv < 4: continue
    m = re.match(r'(.+?) \[(.+)\]$', n)
    cat = m.group(2) if m else ''
    add('condition' if cat == 'Condition' else 'rule', m.group(1) if m else n, 'Rules Glossary' + (' · ' + cat if cat and cat != 'Condition' else ''), body)
chapter(read('09_GameplayToolbox'), 'Gameplay Toolbox', deep={'Sample Poisons': 'gear', 'Example Traps': 'rule', 'Magical Contagions': 'rule'})
chapter(read('11_Monsters'), 'Reading a statblock')
chapter(read('06_Equipment'), 'Equipment', deep={'Properties': 'rule', 'Mastery Properties': 'rule', "Artisan's Tools": 'gear', 'Other Tools': 'gear', 'Adventuring Gear': 'gear'})

# ---- weapons and armor, one entry per table row ----
eq = read('06_Equipment')
for cap, tab in re.findall(r'^Table: *((?:Simple|Martial|Light Armor|Medium Armor|Heavy Armor|Shield) .+?)\n+((?:\|.*\n)+)', eq, flags=re.M):
    rows = [[c.strip() for c in l.strip('|').split('|')] for l in tab.strip().split('\n')]
    for r in rows[2:]: add('gear', r[0], re.sub(r' \(.*', '', cap).strip().rstrip('s'), '\n'.join(f'- **{h}:** {v}' for h, v in zip(rows[0][1:], r[1:])))

# ---- spells ----
sp = read('07_Spells'); head, desc = sp.split('## Spell Descriptions', 1)
chapter(head, 'Spells')
SCHOOLS = 'Abjuration|Conjuration|Divination|Enchantment|Evocation|Illusion|Necromancy|Transmutation'
for lv, n, body in tree(desc):
    if n == 'Thunderwavea': n = 'Thunderwave'
    m = re.search(r'^[*_]+(?:Level (\d) (' + SCHOOLS + r')|(' + SCHOOLS + r') Cantrip) *\((.+?)\)[*_]*$', body, flags=re.M)
    if lv < 4 and not m: continue
    if not m:
        E[-1]['t'] += '\n\n**' + n + '**\n\n' + text(body); continue
    body = re.sub(r'(?<!\n) *(\*\*(?:Range|Components?|Duration):\*\*)', r'\n\n\1', body)
    m = re.search(re.escape(m.group(0)), body) and re.search(r'^[*_]+(?:Level (\d) (' + SCHOOLS + r')|(' + SCHOOLS + r') Cantrip) *\((.+?)\)[*_]*$', body, flags=re.M)
    f = {a: b.strip() for a, b in re.findall(r'^\*\*(Casting Time|Range|Components?|Duration):\*\* *(.+)$', body, flags=re.M)}
    assert {'Casting Time', 'Range', 'Duration'} <= set(f), n
    add('spell', n, ('Level ' + m.group(1) + ' ' + m.group(2)) if m.group(1) else m.group(3) + ' cantrip', body[:m.start()] + '*' + m.group(4) + '*' + body[m.end():],
        lv=int(m.group(1) or 0), sc=m.group(2) or m.group(3), cl=[c.strip() for c in m.group(4).split(',')], co=int(f.get('Duration', '').startswith('Concentration')), ri=int('Ritual' in f.get('Casting Time', '')))

# ---- magic items ----
mi = read('10_MagicItems'); cut = re.search(r'^## .*Magic Items A.Z.*$', mi, flags=re.M)
chapter(mi[:cut.start()], 'Magic Items')
for lv, n, body in tree(mi[cut.start():]):
    if lv < 4: continue
    m = re.match(r'\s*[*_]+([^*_]+)[*_]+', body)
    if m and re.search(r'Common|Uncommon|Rare|Legendary|Artifact|Varies', m.group(1), flags=re.I): add('item', n, m.group(1), body[m.end():])
    else: E[-1]['t'] += '\n\n**' + n + '**\n\n' + text(body)

RAR = r'(?:Common|Uncommon|Rare|Very Rare|Legendary|Artifact|Rarity Varies)'
_i = list(re.finditer(r"\n([A-Z][^\n]{3,70})\n((?:Weapon|Armor|Wondrous Item|Ring|Rod|Staff|Wand|Potion|Scroll)\b[^\n]*?,\s" + RAR + r"[^.]*?)\n(?=[A-Z])", PDF))
_have = {e['n'].replace('’', "'") for e in E if e['k'] == 'item'}
for _x, m in enumerate(_i):
    if m.group(1) in _have: continue
    t = PDF[m.end():_i[_x + 1].start()] if _x + 1 < len(_i) else ''
    paras = [re.sub(r'(?<=[a-z])- (?=[a-z])', '', re.sub(r'\s+', ' ', x)) for x in re.split(r'(?<=[.:)])\s*\n\s*', t.strip())]
    if m.group(1) == 'Hat of Many Spells':   # its table is scrambled in the text file
        i = next(i for i, x in enumerate(paras) if x.startswith('1d100 ')); x = ' '.join(paras[i:])
        for a in ('1d100 Effect 01–50 51–55 ', '56–60 ', '61–65 66–70 ', '71–75 ', '76–80 81–85 ', '1d100 86–90 91–95 96 – 0 0 Effect '):
            assert a in x, a; x = x.replace(a, '@@')
        starts = ('You have the Stunned', 'You suffer', 'A creature appears', 'A vertical', 'You pull a magic')
        for a in starts: assert x.count(a) == 1, a; x = x.replace(a, '@@' + a)
        rows = [y.strip() for y in x.split('@@') if y.strip()]; rolls = '01–50 51–55 56–60 61–65 66–70 71–75 76–80 81–85 86–90 91–95 96–00'.split(); assert len(rows) == len(rolls), rows
        paras[i:] = ['| 1d100 | Effect |\n| --- | --- |\n' + '\n'.join(f'| {a} | {b} |' for a, b in zip(rolls, rows))]
    paras = [re.sub(r"^((?:[A-Z][\w'-]*|of|the|and)(?: (?:[A-Z(][\w'-]*|\d+-\w+|of|the|and|Only\)))*\)?\.) (?=[A-Z])", r'***\1*** ', x) for x in paras]
    print('item from the PDF:', m.group(1))
    add('item', m.group(1), re.sub(r'\s+', ' ', m.group(2)), '\n\n'.join(paras))

# ---- classes, species, backgrounds, feats ----
for p in sorted((SRC / '03_Classes').glob('*.md')):
    if p.stem.startswith('00'): continue
    cls = ''; sub = ''
    for lv, n, body in tree(read('03_Classes/' + p.stem)):
        if lv == 2 and not n.startswith('As a '): cls = n; add('class', n, 'Class', body); top = E[-1]
        elif re.match(cls + r' Subclass: ', n): sub = n.split(': ', 1)[1]; add('class', sub, cls + ' subclass', body); top = E[-1]
        elif re.match(r'Level \d+: ', n):
            l, name = n.split(': ', 1); add('class', name, f'{sub or cls} · {l}', body); top['t'] += f'\n\n**{l}: {name}.** ' + text(body)
        elif n == cls + ' Class Features': top['t'] += '\n\n' + text(body)
        elif 'Spell List' in n: add('class', n, cls, body); last = E[-1]
        elif re.search(r'Options?$', n): add('class', n, cls, body); last = E[-1]
        elif n.startswith('Becoming') or n.startswith('As a '): top['t'] += '\n\n**' + n + '**\n\n' + text(body)
        else: E[-1]['t'] += '\n\n**' + n + '**\n\n' + text(body)
h2 = h3 = ''
for lv, n, body in tree(read('04_CharacterOrigins')):
    if n in ('Acolyte', 'Criminal', 'Sage', 'Soldier'): add('origin', n, 'Background', body)
    elif lv == 4 and h3 == 'Species Descriptions': add('origin', n, 'Species', body)
    elif lv == 2: h2 = n; add('rule', n, 'Character Origins', body)
    elif lv == 3: h3 = n; add('rule', n, 'Character Origins', body)
    elif E[-1]['s'] == 'Species': E[-1]['t'] += '\n\n**' + n + '**\n\n' + text(body)
    else: add('rule', n, h3, body)
h3 = ''
for lv, n, body in tree(read('05_Feats')):
    if lv == 3: h3 = n
    if lv == 4 and h3.endswith('Feats'): add('feat', n, h3[:-1], body)
    elif lv > 1: add('rule', n, 'Feats', body)

# ---- monsters ----
_h = [(m.start(), m.group(1).strip(), m.group(2)) for m in re.finditer(r'\n([A-Z][^\n]{2,50})\n((?:Tiny|Small|Medium|Large|Huge|Gargantuan)[^\n]*, [A-Z][^\n]*)\n', PDF)]
BLOCK = {h[1]: (h[2], PDF[h[0]:_h[i + 1][0] if i + 1 < len(_h) else None]) for i, h in enumerate(_h)}
LABELS = 'Skills|Vulnerabilities|Resistances|Immunities|Gear|Senses|Languages|CR'
SAVES = {'Mastiff': {'wis': '+3'}, 'Swarm of Rats': {'dex': '+2'}}   # wrong in the Markdown
one = lambda t: re.sub(r'\s+', ' ', t).strip()
HEADS = r'\n(Traits|Actions|Bonus Actions|Reactions|Legendary Actions)(?=\n)'
def pdf_top(n):
    t = one(re.split(HEADS, BLOCK[n.replace('’', "'")][1])[0])
    g = {k: re.search(p, t).group(1).replace('−', '-') for k, p in (('ac', r'AC (\d+)'), ('init', r'Initiative ([+−-]\d+ \(\d+\))'), ('hp', r'HP (\d+ \([^)]*\))'), ('speed', r'Speed (.+?) (?=Initiative|MOD|HP|AC |Str |Skills |Senses )'))}
    for k, v in re.findall(r'\b(' + LABELS + r') (.+?)(?= (?:' + LABELS + r') |$)', t): g.setdefault(k, v)
    return g
# Texts from the PDF, split at the feature names that the Markdown knows; its italics (spell names) are kept.
def pdf_texts(n, sb):
    p = re.split(HEADS, BLOCK[n.replace('’', "'")][1])
    known = [f for k in SEC.values() for f in sb.get(k, [])]
    out = {}
    for i in range(1, len(p), 2):
        key, t = SEC[p[i]], '\n' + p[i + 1]
        names = [re.escape(re.sub(r'(\d)-(\d)', r'\1–\2', f['name'].replace('’', "'"))).replace('\\ ', r'\s+').replace('\\–', '–') for f in known]
        if names: t = re.sub(r'\. (?=(?:' + '|'.join(names) + r')\. [\w ]+ (?:Attack Roll|Saving Throw):)', '.\n', t)
        q = re.split(r'\n+\s*(' + '|'.join(sorted(set(names), key=len, reverse=True) + [r"[A-Z][\w' -]+(?: \([^)]+\))?(?=\. Trigger:)", r'Coven Magic', r'Ink Cloud \(1/Day\)', r'Compression|Water Breathing|Tentacles']) + r')\.\s', t)
        if one(q[0]):
            assert key == 'legendary', (n, key, q[0][:80]); out['legendaryIntro'] = one(q[0])
        out[key] = []
        for j in range(1, len(q), 2): out[key].append({'name': one(q[j]), 'text': q[j + 1]})
    last = out[list(k for k in out if k != 'legendaryIntro')[-1]][-1]   # headings of the next group end up in the last text
    m = re.search(r'((?:(?:\n\s*\n|(?<=\.)\n)\s*[A-Z][\w\' –-]{2,45})+)\s*$', last['text'])
    if m and ':' not in m.group(1): last['text'] = last['text'][:m.start()]; TAILS.append(one(m.group(1)))
    it = {re.sub(r'\W+$', '', x) for f in known for x in re.findall(r'(?<!\*)\*([A-Z][^*:]{2,40})\*(?!\*)', f['text'])}
    MD = {re.sub(r'\W', '', f['name']): f['text'] for f in known}
    for k, L in out.items():
        if k == 'legendaryIntro': continue
        for f in L:
            t = re.sub(r'\s*\n*\s*\b(At Will|\d/Day(?: Each)?):\s*', r'\n@@\1:@ ', f['text'])
            t = '\n'.join(one(x) for x in t.split('\n@@')[:1]) + ''.join('\n\n- **' + one(x).replace(':@', ':**', 1) for x in t.split('\n@@')[1:]) if '\n@@' in t else one(t)
            t = re.sub(r'\b((?:Melee or Ranged|Melee|Ranged) Attack Roll|(?:Strength|Dexterity|Constitution|Intelligence|Wisdom|Charisma) Saving Throw|Hit or Miss|Failure or Success|(?:First |Second |Third )?(?:Failure|Success)|Hit|Miss|Trigger|Response):', r'*\1:*', t)
            t = rejoin(t, MD.get(re.sub(r'\W', '', f['name']), ''))
            for x in sorted(it | (SPELLS if '- **' in t else set()), key=len, reverse=True): t = re.sub(r'(?<![*\w])' + re.escape(x) + r'(?![*\w])', lambda m: '*' + m.group(0) + '*' if t[:m.start()].count('*') % 2 == 0 else m.group(0), t)
            f['text'] = t.replace('−', '-')
    return out
TAILS, LOST = [], []
# Words that a line break in the PDF split or glued together ('tar get', '5-footwide') are taken from the Markdown.
def rejoin(t, md):
    a, b = t.split(' '), re.sub(r'[*]', '', md.replace('’', "'")).split(); sq = lambda x: re.sub(r'[^a-z0-9]', '', ''.join(x).lower()); out = []
    ka, kb = [sq([x]) for x in a], [sq([x]) for x in b]
    for op, i, j, k, l in difflib.SequenceMatcher(None, ka, kb, autojunk=False).get_opcodes(): out += b[k:l] if op == 'replace' and sq(a[i:j]) == sq(b[k:l]) and '\n' not in ''.join(a[i:j]) else a[i:j]
    return ' '.join(out)
SPELLS = {e['n'].replace('’', "'") for e in E if e['k'] == 'spell'}
SEC = {'Traits': 'traits', 'Actions': 'actions', 'Bonus Actions': 'bonus', 'Reactions': 'reactions', 'Legendary Actions': 'legendary'}
def features(t):
    p = re.split(r'^\*\*\*(.+?)\*\*\*', t, flags=re.M)
    return text(p[0]), [{'name': title(p[i]).rstrip('.'), 'text': text(p[i + 1])} for i in range(1, len(p), 2)]
for src, sub in (('12_MonstersA-Z', ''), ('13_Animals', 'Animal')):
    for part in re.split(r'^## +', read(src), flags=re.M)[1:]:
        n, body = part.split('\n', 1); n = title(n)
        if '**Armor Class' not in body: E[-1]['t'] += text(body); continue
        secs = re.split(r'^### +(.+)$', body, flags=re.M); top = secs[0]
        kind, align = BLOCK[n.replace('’', "'")][0].rsplit(', ', 1)
        size = re.match(r'((?:Tiny|Small|Medium|Large|Huge|Gargantuan)(?: or \w+)?) (.+)', kind)
        g = {a.strip(): b.strip() for a, b in re.findall(r'^- \*\*([A-Za-z ]+?):?\*\*:? *(.+)$', top, flags=re.M)}
        ab = {a.lower(): (int(b), c, d) for a, b, c, d in re.findall(r'^\| *(STR|DEX|CON|INT|WIS|CHA) *\| *(\d+) *\| *(\S+) *\| *(\S+) *\|', top, flags=re.M)}
        assert len(ab) == 6, n
        ab = {a: (v[0], v[1], SAVES.get(n, {}).get(a, v[2])) for a, v in ab.items()}; pt = pdf_top(n); g = {**pt, 'CR': pt['CR']}
        imm = [x.strip() for x in re.split(r'[;,]', g.get('Immunities', '')) if x.strip()]
        cr = re.match(r'[\d/]+', g['CR']).group(0)
        sb = {'name': n, 'size': size.group(1), 'type': size.group(2), 'alignment': align.strip(), 'ac': g['ac'], 'hp': g['hp'], 'speed': g['speed'],
              'init': g['init'], **{a: v[0] for a, v in ab.items()}, 'saves': ', '.join(f'{a.capitalize()} {v[2]}' for a, v in ab.items() if v[1].replace('−', '-') != v[2].replace('−', '-')),
              'skills': g.get('Skills', ''), 'vuln': g.get('Vulnerabilities', ''), 'resist': g.get('Resistances', ''),
              'immune': ', '.join(x for x in imm if x not in CONDS), 'condImmune': ', '.join(x for x in imm if x in CONDS),
              'senses': re.sub(r'Passive Perception', 'passive Perception', g.get('Senses', '')).replace(';', ','), 'languages': g.get('Languages', '') or '—', 'cr': cr}
        for i in range(1, len(secs), 2):
            sb[SEC[secs[i].strip()]] = features(secs[i + 1])[1]
        for k in ('traits', 'actions', 'bonus', 'reactions', 'legendary'): sb.setdefault(k, [])
        names = {f['name'] for k in SEC.values() for f in sb[k]}; sb.update({**{k: [] for k in SEC.values()}, **pdf_texts(n, {k: v for k, v in sb.items() if v != []})})
        lost = {re.sub(r'\W', '', x) for x in names} - {re.sub(r'\W', '', f['name']) for k in SEC.values() for f in sb[k]}
        if lost: LOST.append((n, lost))
        if g.get('Gear'): sb.setdefault('traits', []).append({'name': 'Gear', 'text': g['Gear']})
        add('monster', n, f"{kind} · CR {cr}", '', cr=cr, sb={a: b for a, b in sb.items() if b not in ('', [])}, **({'an': 1} if re.search(r'\bBeast\b', kind) else {}))

# The Markdown has no Octopus.
_g = pdf_top('Octopus')
add('monster', 'Octopus', 'Small Beast · CR 0', '', cr='0', an=1, sb={'name': 'Octopus', 'size': 'Small', 'type': 'Beast', 'alignment': 'Unaligned', **{k: _g[k] for k in ('ac', 'hp', 'speed', 'init')},
    'str': 4, 'dex': 15, 'con': 11, 'int': 3, 'wis': 10, 'cha': 4, 'skills': _g['Skills'], 'senses': _g['Senses'].replace('; Passive', ', passive'), 'languages': '—', 'cr': '0', **pdf_texts('Octopus', {'traits': [{'name': 'Compression', 'text': ''}]})})

for e in E:
    if e['n'] == 'Druid Spell List':
        L = sorted(x['n'] for x in E if x['k'] == 'spell' and x['lv'] == 0 and 'Druid' in x['cl'])
        a, b = re.search(r'(\| *School *\| *Special *\|\n)(\|[-| :]+\|\n)((?:\|.*\n?)+)', e['t']).span(); rows = [x for x in e['t'][a:b].strip().split('\n')[2:] if re.search(r'\w', x)]
        assert len(rows) == len(L); e['t'] = e['t'][:a] + '| Spell | School | Special |\n| --- | --- | --- |\n' + '\n'.join('| ' + n + ' ' + x for n, x in zip(L, rows)) + '\n' + e['t'][b:]
for e in E:
    t = json.dumps(e, ensure_ascii=False); assert not re.search(r'XPHB|Hitom|Hitazard|\de/Day|Alternate \?|Choose \?', t), (e['n'], re.search(r'.{30}(XPHB|Hitom|Hitazard|\de/Day|\?).{20}', t))
assert not LOST, LOST
print('cut from the end of monsters:', sorted(set(TAILS)))

# the same text twice (a glossary entry that only repeats a heading) is one entry
seen = set(); L = []
for e in E:
    key = (e['k'], e['n'], e['s'])
    if key in seen: continue
    seen.add(key); L.append(e)
js = json.dumps({'v': 'SRD 5.2.1', 'e': L}, ensure_ascii=False, separators=(',', ':'))
js = re.sub(r'(\d)-?foot-?(wide|long|high|deep|radius|square|diameter|by)\b', r'\1-foot-\2', js); js = re.sub(r'(\d)foot\b', r'\1-foot', js); js = re.sub(r'\b(ver|Glos)- (sion|sary)', r'\1\2', js)
OUT.write_text(js, encoding='utf-8', newline='\n')
print({k: sum(e['k'] == k for e in L) for k in dict.fromkeys(e['k'] for e in L)}, OUT.stat().st_size, 'bytes')

# ---- check against the official text ----
norm = lambda s: re.findall(r'[a-z0-9]+', re.sub(r'[’\'*_]|-\n', '', s.lower()))
w = norm(PDF); N = 5
pdf = {tuple(w[i:i + N]) for i in range(len(w) - N)}
bad = []
for e in L:
    body = '\n'.join(l for l in e['t'].split('\n') if not l.startswith('|') and not re.match(r'(- )?\*\*[^*]+:\*\*', l)) if not e.get('sb') else ' \n '.join(f['text'] for k in SEC.values() for f in e['sb'].get(k, []))
    miss = tot = 0
    for para in body.split('\n'):
        x = norm(para); g = [tuple(x[i:i + N]) for i in range(len(x) - N)]; tot += len(g); miss += sum(a not in pdf for a in g)
    if tot > 15 and miss / tot > .12: bad.append((round(miss / tot, 2), e['k'], e['n'], e['s']))
print(len(bad), 'entries differ noticeably from the PDF text:'); [print(' ', *b) for b in sorted(bad, reverse=True)[:45]]
