#!/usr/bin/env python3
"""Builds subdomains/dnd/srd.json (the rules lookup) from the SRD 5.2 in Markdown.

Usage: python build-dnd-rules.py <src/ folder of github.com/springbov/dndsrd5.2_markdown> <srd.json> <SRD_CC_v5.2.1.txt>
The text file is 'pdftotext -enc UTF-8' of the official PDF (https://www.dndbeyond.com/srd). It supplies what the Markdown lost in
monsters (reactions, sizes, legendary uses), and entries whose wording differs from it are reported.
Only SRD material (CC-BY-4.0) belongs in the output, never text from other books.

Entry: k kind, n name, s subtitle, t Markdown text; spells also lv, sc (school), cl (classes), co, ri; monsters sb (statblock), cr.
"""
import io, json, re, sys
from pathlib import Path

SRC, OUT = Path(sys.argv[1]), Path(sys.argv[2])
E = []
PDF = io.open(sys.argv[3], encoding='utf-8').read().replace('\f', '\n').replace('’', "'")
PDF = re.sub(r'\n\s*(\d+ )?System Reference Document 5\.2\.1( \d+)?\s*\n', '\n', PDF)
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
for cap, tab in re.findall(r'^Table: *((?:Simple|Martial) .+?)\n+((?:\|.*\n)+)', eq, flags=re.M):
    rows = [[c.strip() for c in l.strip('|').split('|')] for l in tab.strip().split('\n')]
    for r in rows[2:]: add('gear', r[0], cap.strip().rstrip('s'), '\n'.join(f'- **{h}:** {v}' for h, v in zip(rows[0][1:], r[1:])))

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
    f = {a: b.strip() for a, b in re.findall(r'^\*\*(Casting Time|Range|Components?|Duration):\*\* *(.+)$', body, flags=re.M)}
    add('spell', n, ('Level ' + m.group(1) + ' ' + m.group(2)) if m.group(1) else m.group(3) + ' cantrip', body[:m.start()] + '*' + m.group(4) + '*' + body[m.end():],
        lv=int(m.group(1) or 0), sc=m.group(2) or m.group(3), cl=[c.strip() for c in m.group(4).split(',')], co=int(f.get('Duration', '').startswith('Concentration')), ri=int('Ritual' in f.get('Casting Time', '')))

# ---- magic items ----
mi = read('10_MagicItems'); cut = re.search(r'^## .*Magic Items A.Z.*$', mi, flags=re.M)
chapter(mi[:cut.start()], 'Magic Items')
for lv, n, body in tree(mi[cut.start():]):
    if lv < 4: continue
    m = re.match(r'\s*[*_]+(.+?)[*_]+\s*\n', body)
    if m and re.search(r'Common|Uncommon|Rare|Legendary|Artifact|Varies', m.group(1), flags=re.I): add('item', n, m.group(1), body[m.end():])
    else: E[-1]['t'] += '\n\n**' + n + '**\n\n' + text(body)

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
def from_pdf(n, sb):
    b = BLOCK[n.replace('’', "'")][1]
    line = lambda t: re.sub(r'\s+', ' ', t).strip()
    if 'reactions' not in sb and '\nReactions\n' in b:
        t = re.split(r'\n(?:Legendary Actions|Bonus Actions)\n', b.split('\nReactions\n', 1)[1])[0]; t = t[:t.rindex('.') + 1]
        f = re.split(r'(?:^|\n)([A-Z][\w\' ]+(?: \([^)]+\))?)\. (?=Trigger:)', t)
        sb['reactions'] = [{'name': f[i], 'text': re.sub(r'(Trigger|Response|Failure|Success|\w+ Saving Throw):', r'*\1:*', line(f[i + 1]))} for i in range(1, len(f), 2)]
        assert sb['reactions'], n
    m = re.search(r'\nCoven Magic\. ([^\n]+(?:\n+[a-z(][^\n]*)*)', b)
    if m and not any(f['name'] == 'Coven Magic' for f in sb.get('traits', [])): sb.setdefault('traits', []).insert(0, {'name': 'Coven Magic', 'text': line(m.group(1))})
    m = re.search(r'\n(Legendary Action Uses: .*?each of its turns\.)', b, flags=re.S)
    if m and 'legendary' in sb: sb['legendaryIntro'] = line(m.group(1))
# "Hit:" is missing in the Markdown
def hit(t): return re.sub(r'(Attack Roll:?\*?:?\*? *[+−-]\d+[^.]*?(?:reach|range)[^.]*? ft\.)(?: or range [\d/]+ ft\.)?( )(?!\*?Hit)', lambda m: m.group(0).rstrip() + ' *Hit:* ', t)
SEC = {'Traits': 'traits', 'Actions': 'actions', 'Bonus Actions': 'bonus', 'Reactions': 'reactions', 'Legendary Actions': 'legendary'}
def features(t):
    p = re.split(r'^\*\*\*(.+?)\*\*\*', t, flags=re.M)
    return text(p[0]), [{'name': title(p[i]).rstrip('.'), 'text': hit(text(p[i + 1]))} for i in range(1, len(p), 2)]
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
        imm = [x.strip() for x in re.split(r'[;,]', g.get('Immunities', '')) if x.strip()]
        cr = re.match(r'[\d/]+', g['CR']).group(0)
        sb = {'name': n, 'size': size.group(1), 'type': size.group(2), 'alignment': align.strip(), 'ac': g['Armor Class'], 'hp': g['Hit Points'], 'speed': g['Speed'],
              'init': g['Initiative'], **{a: v[0] for a, v in ab.items()}, 'saves': ', '.join(f'{a.capitalize()} {v[2]}' for a, v in ab.items() if v[1].replace('−', '-') != v[2].replace('−', '-')),
              'skills': g.get('Skills', ''), 'vuln': g.get('Vulnerabilities', ''), 'resist': g.get('Resistances', ''),
              'immune': ', '.join(x for x in imm if x not in CONDS), 'condImmune': ', '.join(x for x in imm if x in CONDS),
              'senses': re.sub(r'Passive Perception', 'passive Perception', g.get('Senses', '')).replace(';', ','), 'languages': g.get('Languages', '') or '—', 'cr': cr}
        for i in range(1, len(secs), 2):
            intro, f = features(secs[i + 1]); key = SEC[secs[i].strip()]; sb[key] = f
            if intro: sb['legendaryIntro' if key == 'legendary' else 'lair'] = intro
        from_pdf(n, sb)
        if g.get('Gear'): sb.setdefault('traits', []).append({'name': 'Gear', 'text': g['Gear']})
        add('monster', n, f"{kind} · CR {cr}", '', cr=cr, sb={a: b for a, b in sb.items() if b not in ('', [])}, **({'an': 1} if re.search(r'\bBeast\b', kind) else {}))

# The Markdown has no Octopus.
_o = BLOCK['Octopus'][1]; _f = lambda n: re.sub(r'\s+', ' ', re.search(r'\n' + re.escape(n) + r'\. ((?:.|\n)+?\.)(?=\n)', _o).group(1))
add('monster', 'Octopus', 'Small Beast · CR 0', '', cr='0', an=1, sb={'name': 'Octopus', 'size': 'Small', 'type': 'Beast', 'alignment': 'Unaligned', 'ac': '12', 'hp': '3 (1d6)', 'speed': '5 ft., Swim 30 ft.', 'init': '+2 (12)',
    'str': 4, 'dex': 15, 'con': 11, 'int': 3, 'wis': 10, 'cha': 4, 'skills': 'Perception +2, Stealth +6', 'senses': 'Darkvision 30 ft., passive Perception 12', 'languages': '—', 'cr': '0',
    'traits': [{'name': x, 'text': _f(x)} for x in ('Compression', 'Water Breathing')], 'actions': [{'name': 'Tentacles', 'text': hit(_f('Tentacles')).replace('Hit: ', '*Hit:* ', 1)}], 'reactions': [{'name': 'Ink Cloud (1/Day)', 'text': _f('Ink Cloud (1/Day)')}]})

# the same text twice (a glossary entry that only repeats a heading) is one entry
seen = set(); L = []
for e in E:
    key = (e['k'], e['n'], e['s'])
    if key in seen: continue
    seen.add(key); L.append(e)
OUT.write_text(json.dumps({'v': 'SRD 5.2.1', 'e': L}, ensure_ascii=False, separators=(',', ':')), encoding='utf-8', newline='\n')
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
