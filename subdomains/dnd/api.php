<?php
// DnD campaign journal – tiny JSON API.
// One store per campaign in data/campaigns/<id>/store.php (not web-readable).
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const DATA_DIR = __DIR__ . '/data';
const GUARD = "<?php http_response_code(403); exit; ?>\n";
const ITEM_TYPES = ['pc','npc','session','location','quest','faction','item','event','note','inventory','pet'];
const HOLDER_TYPES = ['pc','npc','inventory','pet'];
const STATBLOCK_TYPES = ['npc','pet'];   // entries that can have a statblock
const COINS = ['pp','gp','ep','sp','cp'];

// Campaigns on this site. Add an entry here to make it appear on the start page.
// 'calendar' picks the default in-game calendar (see default_calendar()); the DM can change it later in Settings.
const CAMPAIGNS = [
    'doip' => ['name'=>'Dragon of Icespire Peak', 'tagline'=>'Phandalin and the Sword Coast', 'calendar'=>'harptos', 'theme'=>'#d4a24c'],
    'cos'  => ['name'=>'Curse of Strahd',         'tagline'=>'Lost in the mists of Barovia',  'calendar'=>'barovia', 'theme'=>'#d65f4f'],
];

function out($data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }

// ---- storage ----
function default_calendar(string $kind): array {
    if ($kind === 'barovia') {
        $months = [];
        foreach ([['January',31],['February',28],['March',31],['April',30],['May',31],['June',30],['July',31],['August',31],['September',30],['October',31],['November',30],['December',31]] as [$n, $d])
            $months[] = ['name'=>$n, 'days'=>$d];
        return ['name'=>'Barovian Calendar','yearSuffix'=>'BC','weekLength'=>7,'weekName'=>'Week','months'=>$months,'current'=>['y'=>735,'m'=>0,'d'=>1]];
    }
    $harptos = [
        ['name'=>'Hammer','days'=>30],['name'=>'Midwinter','days'=>1,'festival'=>true],
        ['name'=>'Alturiak','days'=>30],['name'=>'Ches','days'=>30],['name'=>'Tarsakh','days'=>30],
        ['name'=>'Greengrass','days'=>1,'festival'=>true],['name'=>'Mirtul','days'=>30],['name'=>'Kythorn','days'=>30],
        ['name'=>'Flamerule','days'=>30],['name'=>'Midsummer','days'=>1,'festival'=>true],['name'=>'Eleasis','days'=>30],
        ['name'=>'Eleint','days'=>30],['name'=>'Highharvestide','days'=>1,'festival'=>true],['name'=>'Marpenoth','days'=>30],
        ['name'=>'Uktar','days'=>30],['name'=>'Feast of the Moon','days'=>1,'festival'=>true],['name'=>'Nightal','days'=>30],
    ];
    return ['name'=>'Calendar of Harptos','yearSuffix'=>'DR','weekLength'=>10,'weekName'=>'Tenday','months'=>$harptos,'current'=>['y'=>1491,'m'=>0,'d'=>1]];
}

function default_store(string $cid): array {
    $c = CAMPAIGNS[$cid];
    return [
        'config' => ['playerHash'=>null, 'dmHash'=>null, 'secret'=>bin2hex(random_bytes(32)), 'campaign'=>$c['name']],
        'calendar' => default_calendar($c['calendar']),
        'items' => new stdClass(),
    ];
}

function camp_dir(string $cid): string { return DATA_DIR . '/campaigns/' . $cid; }
function store_file(string $cid): string { return camp_dir($cid) . '/store.php'; }

function try_read_store(string $cid): ?array {
    $f = store_file($cid);
    if (!is_file($f)) return default_store($cid);
    $s = json_decode(substr((string)file_get_contents($f), strlen(GUARD)), true);
    if (!is_array($s)) return null;
    if (empty($s['items'])) $s['items'] = new stdClass();
    return $s;
}
function read_store(string $cid): array { return try_read_store($cid) ?? fail('Store corrupted', 500); }

function write_store(string $file, array $s): void {
    if (is_object($s['items']) || empty($s['items'])) $s['items'] = (object)(array)$s['items'];
    // The old file is only replaced by a complete new one: anything that goes wrong leaves it as it was.
    $json = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) fail('That could not be saved. Nothing was changed.', 500);
    $tmp = $file . '.tmp';
    if (@file_put_contents($tmp, GUARD . $json) !== strlen(GUARD . $json) || !@rename($tmp, $file)) {
        @unlink($tmp);
        fail('The server could not save (is its disk full?). Nothing was changed.', 500);
    }
}

function protect_data_dir(): void {
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
    if (!is_file(DATA_DIR . '/.htaccess')) @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
}

// ---- names and links from D&D Beyond ----
// For the rules lookup: what the group owns there, as names with links, never the text. One list for all campaigns of the
// site, in its own file because the campaign stores are read every two seconds during a fight.
const REF_KINDS = ['rule','condition','spell','monster','item','gear','class','origin','feat'];
function refs_file(): string { return DATA_DIR . '/refs.php'; }
function read_refs(): array {
    if (!is_file(refs_file())) return [];
    $r = json_decode(substr((string)file_get_contents(refs_file()), strlen(GUARD)), true);
    return is_array($r) ? $r : fail('The list of names is damaged', 500);
}
function clean_ref($r): ?array {
    if (!is_array($r)) return null;
    $n = trim(preg_replace('~\s+~u', ' ', clean_str($r['n'] ?? '', 200)) ?? '');
    if ($n === '' || mb_strlen($n) > 80) return null;   // longer than a name: not ours to keep
    $u = clean_str($r['u'] ?? '', 300);
    return ['k' => in_array($r['k'] ?? '', REF_KINDS, true) ? $r['k'] : 'rule', 'n' => $n, 's' => trim(clean_str($r['s'] ?? '', 80)) ?: 'Other',
            'u' => preg_match('~^https://www\.dndbeyond\.com/[\w./#%?=&+-]+$~', $u) ? $u : ''];
}
function change_refs(callable $fn): array {
    protect_data_dir();
    $lock = fopen(DATA_DIR . '/.refs.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $r = array_values($fn(read_refs()));
        if (count($r) > 20000) fail('That is more than 20,000 names: delete a book first');
        $json = GUARD . json_encode($r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // The list is shared by all campaigns, so the last state is kept next to it.
        if (is_file(refs_file())) @copy(refs_file(), DATA_DIR . '/refs-backup.php');
        $tmp = refs_file() . '.tmp';
        if (@file_put_contents($tmp, $json) !== strlen($json) || !@rename($tmp, refs_file())) { @unlink($tmp); fail('The server could not save the names', 500); }
        return $r;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

// Run $fn with an exclusive lock on the campaign, persisting the store it modifies.
// Without $backup it neither makes nor rotates a daily backup: for bookkeeping, so that days with only readers use up none.
function mutate(string $cid, callable $fn, bool $backup = true) {
    protect_data_dir();
    $dir = camp_dir($cid);
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $lock = fopen($dir . '/.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $s = read_store($cid);
        $result = $fn($s);
        // Rolling daily backup, keep 14. Taken before the day's first change, so it holds the last day's final state.
        $bk = $dir . '/backup-' . date('Y-m-d') . '.php';
        if ($backup && !is_file($bk) && is_file(store_file($cid)) && @copy(store_file($cid), $bk . '.tmp') && @rename($bk . '.tmp', $bk)) {
            $all = glob($dir . '/backup-*.php'); sort($all); while (count($all) > 14) unlink(array_shift($all));
        }
        write_store(store_file($cid), $s);
        return $result;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

// The site used to hold a single DoIP journal in data/store.php with one group password.
// Move it to data/campaigns/doip/ once; the old group password becomes the DoIP player password.
function migrate_legacy(): void {
    $old = DATA_DIR . '/store.php';
    if (!is_file($old)) return;
    protect_data_dir();
    $lock = fopen(DATA_DIR . '/.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        if (!is_file($old) || is_file(store_file('doip'))) return;
        $s = json_decode(substr(file_get_contents($old), strlen(GUARD)), true);
        if (!is_array($s)) fail('Old store corrupted', 500);
        $s['config']['playerHash'] = $s['config']['passHash'] ?? null;
        $s['config']['dmHash'] = null;
        unset($s['config']['passHash']);
        if (empty($s['items'])) $s['items'] = new stdClass();
        if (!is_dir(camp_dir('doip'))) mkdir(camp_dir('doip'), 0750, true);
        write_store(store_file('doip'), $s);
        rename($old, DATA_DIR . '/store.legacy.php');
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

// ---- identity ----
// Everything that decides who someone is lives in this block. When the journal moves to TableTopPlatform
// (see NOTES.md), current_user() is the function to replace. It returns ['id'=>…, 'name'=>…, 'role'=>'dm'|'player']
// or null; the rest of the API only uses that array: role for permissions, id for owning private entries,
// name for "edited by". Local accounts live in config.users (id => name, hash); the DM is the fixed id 'dm'.
const DM_ID = 'dm';
function cookie_name(string $cid): string { return 'cj_' . $cid; }
function user_hash(array $s, string $uid): ?string {
    return $uid === DM_ID ? ($s['config']['dmHash'] ?? null) : ($s['config']['users'][$uid]['hash'] ?? null);
}
// The token is keyed on that user's password hash, so changing a password logs out that user everywhere.
function token_for(array $s, string $uid, int $exp): string {
    return "$uid.$exp." . hash_hmac('sha256', "$uid.$exp", $s['config']['secret'] . user_hash($s, $uid));
}
function set_auth(string $cid, array $s, string $uid): void {
    $exp = time() + 60 * 60 * 24 * 60;
    setcookie(cookie_name($cid), token_for($s, $uid, $exp), ['expires'=>$exp, 'path'=>'/', 'secure'=>!empty($_SERVER['HTTPS']), 'httponly'=>true, 'samesite'=>'Lax']);
}
function clear_auth(string $cid): void { setcookie(cookie_name($cid), '', ['expires'=>1, 'path'=>'/']); }
function current_user(string $cid, array $s): ?array {
    $c = (string)($_COOKIE[cookie_name($cid)] ?? '');
    $p = explode('.', $c);
    if (count($p) !== 3 || !preg_match('~^[a-z0-9-]{1,40}$~', $p[0]) || (int)$p[1] < time() || !user_hash($s, $p[0])) return null;
    if (!hash_equals(token_for($s, $p[0], (int)$p[1]), $c)) return null;
    return $p[0] === DM_ID ? ['id'=>DM_ID, 'name'=>'DM', 'role'=>'dm']
                           : ['id'=>$p[0], 'name'=>(string)$s['config']['users'][$p[0]]['name'], 'role'=>'player'];
}
function find_user_id(array $s, $name): ?string {
    $n = mb_strtolower(trim((string)$name));
    foreach ($s['config']['users'] ?? [] as $id => $u) if (mb_strtolower((string)$u['name']) === $n) return (string)$id;
    return null;
}
// Everyone who owns something in this campaign, removed players included (entries, journal notes, trash).
function owner_ids(array $s): array {
    $ids = [];
    foreach ([(array)$s['items'], (array)($s['trash'] ?? [])] as $set) foreach ($set as $it)
        foreach ([$it, ...($it['log'] ?? [])] as $x) if (!empty($x['owner'])) $ids[(string)$x['owner']] = true;
    return $ids;
}
// Never the id of a removed player who still owns something: a new "Bob" must not get the old Bob's private notes.
function new_user_id(array $s, string $name): string {
    $base = trim(preg_replace('~[^a-z0-9]+~', '-', mb_strtolower($name)), '-') ?: 'player';
    if (preg_match('~^\d~', $base) || $base === DM_ID) $base = 'p-' . $base;
    $base = substr($base, 0, 34); $id = $base;
    $taken = owner_ids($s);
    for ($i = 2; isset($s['config']['users'][$id]) || isset($taken[$id]); $i++) $id = "$base-$i";
    return $id;
}
function check_new_password($pw): string {
    $pw = clean_str($pw ?? '', 200);
    if (strlen($pw) < 6) fail('Password needs at least 6 characters');
    return $pw;
}

// ---- who sees which entry ----
// all: everyone · dm: only the DM · owner: only whoever created it · owner_dm: its creator and the DM.
// Entries from before accounts existed have no 'access'; their old dmOnly flag decides.
const ACCESS = ['all', 'dm', 'owner', 'owner_dm'];
function access_of(array $it): string {
    $a = $it['access'] ?? '';
    return in_array($a, ACCESS, true) ? $a : (!empty($it['dmOnly']) ? 'dm' : 'all');
}
function is_private(array $it): bool { return in_array(access_of($it), ['owner', 'owner_dm'], true); }
function can_see(array $it, array $u): bool {
    $mine = ($it['owner'] ?? null) === $u['id'];
    switch (access_of($it)) {
        case 'dm': return $u['role'] === 'dm';
        case 'owner': return $mine;
        case 'owner_dm': return $mine || $u['role'] === 'dm';
        default: return true;
    }
}

function clean_row(array $r): array {
    return [
        'id' => preg_match('~^[a-z0-9]{4,16}$~', (string)($r['id'] ?? '')) ? $r['id'] : bin2hex(random_bytes(4)),
        'name' => trim(clean_str($r['name'] ?? '', 200)) ?: 'Item',
        'qty' => max(0, min(999999, (int)($r['qty'] ?? 1))),
        'note' => clean_str($r['note'] ?? '', 500),
        'value' => clean_str($r['value'] ?? '', 60),
    ];
}
// What of a visible entry a user gets to see. Uses only the role and can_see(), so it survives the move (NOTES.md):
// statblocks stay DM-only until the DM publishes them; journal notes have their own access, like entries.
function present_item(array $it, array $u): array {
    if ($u['role'] !== 'dm' && empty($it['statblockPublic'])) unset($it['statblock']);
    if (!empty($it['log'])) $it['log'] = array_values(array_filter($it['log'], fn($n) => can_see($n, $u)));
    return $it;
}
// Visibility a user asks for, limited to what their role may choose (same rule as for entries in save_item).
function wanted_access($a, bool $isDm): string {
    $a = in_array($a, ACCESS, true) ? $a : 'all';
    if ($isDm && $a === 'owner_dm') return 'owner';
    if (!$isDm && $a === 'dm') return 'owner_dm';
    return $a;
}
// Who owns an entry and who sees it after $user asked for $want: [owner, access]. $old is null for a new entry.
// Only the owner changes who sees an entry; the DM may also for anything that isn't someone's private entry.
// Whoever makes an entry private owns it from then on (e.g. the DM hiding a shared entry for themselves).
function apply_access(?array $old, string $want, array $user): array {
    $owner = $old ? ($old['owner'] ?? null) : $user['id'];
    $may = !$old || ($owner !== null && $owner === $user['id']) || ($user['role'] === 'dm' && !is_private($old));
    if (!$may) return [$owner, access_of($old)];
    return [in_array($want, ['owner', 'owner_dm'], true) ? $user['id'] : $owner, $want];
}
// The DM showed something hidden to everyone: remember it for "new since your last visit" (revealedAt on the entry or note)
// and for the message on the players' screens (the newest 10 in store['reveals']). Call it with the thing before and after.
function mark_reveal(array &$st, string $id, array $before, array &$after, array $user, ?string $note = null): void {
    if (access_of($before) === 'all' || access_of($after) !== 'all') return;
    $after['revealedAt'] = date('c');
    if ($user['role'] === 'dm') add_reveal($st, $id, $note === null ? 'entry' : 'note', $note);
}
function add_reveal(array &$st, string $id, string $what, ?string $note = null): void {
    $st['reveals'] = array_slice([...($st['reveals'] ?? []), ['n' => bin2hex(random_bytes(4)), 'item' => $id, 'what' => $what, 'note' => $note, 't' => time()]], -10);
}
// Reveals of the last hour that this user can still see (the DM may have hidden it again since).
function present_reveals(array $st, array $u): array {
    $o = []; $items = (array)$st['items'];
    foreach ($st['reveals'] ?? [] as $r) {
        $it = $items[$r['item']] ?? null;
        if (time() - $r['t'] > 3600 || !$it || !can_see($it, $u)) continue;
        if ($r['what'] === 'statblock' && empty($it['statblockPublic'])) continue;
        if ($r['what'] === 'note' && !array_filter($it['log'] ?? [], fn($n) => $n['id'] === $r['note'] && can_see($n, $u))) continue;
        $o[] = ['n' => $r['n'], 'item' => $r['item'], 'what' => $r['what'], 'title' => $it['title']];
    }
    return $o;
}

// ---- renaming an entry: [[links]] and name fields follow ----
// Who can see something, as a set of user ids; null means everyone.
function viewers(array $x): ?array {
    $o = (string)($x['owner'] ?? '');
    switch (access_of($x)) {
        case 'dm': return [DM_ID => true];
        case 'owner': return [$o => true];
        case 'owner_dm': return [$o => true, DM_ID => true];
        default: return null;
    }
}
// Can everyone who reads this text (an entry, or a note in an entry) also see $entry?
function readers_see(array $entry, array ...$text): bool {
    $e = viewers($entry);
    if ($e === null) return true;
    $t = null;
    foreach ($text as $x) if (($v = viewers($x)) !== null) $t = $t === null ? $v : array_intersect_key($t, $v);
    return $t !== null && !array_diff_key($t, $e);
}
// Entry $id was called $old: change links to it. Texts are left alone when someone who reads them can't see the entry, because
// the new name could give a secret away, and when another entry has the old or the new name too (the links couldn't be told
// apart any more). Returns the ids of the changed entries.
function relink(array &$items, string $id, string $old, array $user): array {
    $e = $items[$id]; $new = $e['title']; $key = fn($t) => mb_strtolower(trim((string)$t));
    if ($old === $new || $key($old) === '' || preg_match('~[\[\]|]~', $new)) return [];
    $twin = false;
    foreach ($items as $k => $x) if ((string)$k !== $id && $key($x['title']) === $key($new) && can_see($x, $user)) return [];
    foreach ($items as $k => $x) if ((string)$k !== $id && $key($x['title']) === $key($old)) { if (can_see($x, $user)) return []; $twin = true; }
    $re = '~\[\[\s*' . preg_quote(trim($old), '~') . '\s*(?=\]\]|\|)~iu';
    $swap = preg_match('~[\]|]~', $old) ? fn($t) => (string)$t   // can't have been linked: [[a|b]] is a link to a
        : fn($t) => preg_replace_callback($re, fn() => '[[' . $new, (string)$t) ?? (string)$t;
    $done = [];
    foreach ($items as $k => $x) {
        $was = $x; $seen = can_see($x, $user);
        if ((string)$k !== $id && ($seen || !$twin) && readers_see($e, $x)) {
            $x['body'] = $swap($x['body'] ?? '');
            foreach (['location', 'faction', 'giver', 'holder', 'owner'] as $f) if ($key($x['fields'][$f] ?? '') === $key($old)) $x['fields'][$f] = $new;
            if ($x['body'] !== ($was['body'] ?? '') || ($x['fields'] ?? []) !== ($was['fields'] ?? [])) $x['rev'] = (int)($x['rev'] ?? 0) + 1;
            else $x = $was;
        }
        foreach ($x['log'] ?? [] as $i => $n) if ((!$twin || ($seen && can_see($n, $user))) && readers_see($e, $x, $n)) $x['log'][$i]['text'] = $swap($n['text']);
        if ($x !== $was) { $items[$k] = $x; $done[] = (string)$k; }
    }
    return $done;
}
function clean_fields($f): array {
    $o = [];
    foreach (array_slice(is_array($f) ? $f : [], 0, 40, true) as $k => $v) if (preg_match('~^\w{1,40}$~', (string)$k)) $o[$k] = clean_str($v, 5000);
    return $o;
}
// Free-form JSON (statblocks): plain values only, bounded size.
function clean_tree($v, int $depth = 0) {
    if (is_array($v)) {
        if ($depth > 4) return null;
        $o = [];
        foreach (array_slice($v, 0, 100, true) as $k => $x) $o[is_int($k) ? $k : clean_str($k, 60)] = clean_tree($x, $depth + 1);
        return $o;
    }
    if (is_float($v) && !is_finite($v)) return null;   // 1e999 can't be written back as JSON
    if (is_bool($v) || is_int($v) || is_float($v) || $v === null) return $v;
    return clean_str($v, 20000);
}
function clean_str($v, int $max = 200000): string { return mb_substr(is_scalar($v) ? (string)$v : '', 0, $max); }
function clean_date($d): ?array {
    if (!is_array($d) || !isset($d['y'], $d['m'], $d['d'])) return null;
    return ['y'=>(int)$d['y'], 'm'=>(int)$d['m'], 'd'=>(int)$d['d']];
}

// Dates arrive as positions in the month list the page knows. 'calRev' says which list that was; if the DM has changed it since,
// the page gets the new one back and translates its dates (api() in index.html).
function check_calendar(array $st, array $in): void {
    if ((int)($in['calRev'] ?? 0) !== (int)($st['calendar']['rev'] ?? 0))
        out(['error' => 'The DM changed the calendar in the meantime. Copy your text, reload the page and choose the date again.', 'calendar' => $st['calendar']], 409);
}
// Dates store the position of their month. When the DM changes the month list, every date follows its month by name;
// a month that keeps its place under a new name counts as renamed. Returns the current date, moved the same way.
// A month can't go while entries the DM sees have dates in it. Dates in the trash and in notes the DM may not see go to the
// month before instead, without a word: the DM couldn't change them, and must not learn of them.
function move_months(array &$st, array $new, array $cur, array $user): array {
    $old = $st['calendar']['months'];
    $key = fn($m) => mb_strtolower(trim((string)$m['name']));
    $ok = array_map($key, $old); $nk = array_map($key, $new);
    $map = []; $used = [];
    foreach ($ok as $i => $n) foreach ($nk as $j => $m) if ($m === $n && !isset($used[$j])) { $map[$i] = $j; $used[$j] = true; break; }
    if (count($old) === count($new)) foreach ($ok as $i => $n) if (!isset($map[$i]) && !isset($used[$i])) { $map[$i] = $i; $used[$i] = true; }
    $lost = [];
    $move = function (?array $d, bool $seen) use ($map, $old, $new, &$lost): ?array {
        if (!$d || !isset($old[$d['m']])) return $d;
        if (!isset($map[$d['m']])) {
            if ($seen) { $lost[$old[$d['m']]['name']] = true; return $d; }
            for ($i = $d['m']; $i > 0 && !isset($map[$i]); $i--);
            $d['m'] = $map[$i] ?? 0; $d['d'] = min($d['d'], $new[$d['m']]['days']);
            return $d;
        }
        $d['m'] = $map[$d['m']];
        return $d;
    };
    foreach (['items', 'trash'] as $set) {
        $list = (array)($st[$set] ?? []);
        foreach ($list as $id => $it) {
            $was = $it; $seen = $set === 'items' && can_see($it, $user);
            foreach (['date', 'endDate'] as $k) if (!empty($it[$k])) $it[$k] = $move($it[$k], $seen);
            foreach ($it['log'] ?? [] as $i => $n) if (!empty($n['date'])) $it['log'][$i]['date'] = $move($n['date'], $seen && can_see($n, $user));
            if ($it !== $was) { $it['rev'] = (int)($it['rev'] ?? 0) + 1; $list[$id] = $it; }
        }
        if ($list) $st[$set] = $list;
    }
    if ($lost) fail('Entries or notes have dates in ' . implode(', ', array_keys($lost)) . '. Keep those months in the list, or change these dates first.', 409);
    $cur['m'] = $map[$cur['m']] ?? 0;
    $cur['d'] = max(1, min($new[$cur['m']]['days'], $cur['d']));
    return $cur;
}

// ---- D&D Beyond (unofficial character-service; only works for characters set to Public) ----
function ddb_summary(string $idOrUrl): array {
    if (!preg_match('~characters/(\d+)~', $idOrUrl, $m) && !preg_match('~(\d{4,})~', $idOrUrl, $m)) fail('Could not find a character ID in that link');
    $id = $m[1];
    $url = "https://character-service.dndbeyond.com/character/v5/character/$id";
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>true,
        CURLOPT_HTTPHEADER=>['Accept: application/json'], CURLOPT_USERAGENT=>'campaign-journal/1.0']);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !$body) fail("D&D Beyond answered HTTP $code – is the character set to Public?", 502);
    $j = json_decode($body, true); $c = $j['data'] ?? null;
    if (!$c) fail('Unexpected answer from D&D Beyond', 502);

    $abil = [1=>'strength',2=>'dexterity',3=>'constitution',4=>'intelligence',5=>'wisdom',6=>'charisma'];
    $scores = [];
    foreach ($abil as $sid => $name) {
        $base = 10;
        foreach ($c['stats'] ?? [] as $st) if (($st['id'] ?? 0) == $sid && $st['value'] !== null) $base = $st['value'];
        foreach ($c['bonusStats'] ?? [] as $st) if (($st['id'] ?? 0) == $sid && $st['value'] !== null) $base += $st['value'];
        foreach (['race','class','background','feat'] as $grp)
            foreach ($c['modifiers'][$grp] ?? [] as $mod)
                if (($mod['type'] ?? '') === 'bonus' && ($mod['subType'] ?? '') === "$name-score") $base += (int)($mod['value'] ?? 0);
        foreach ($c['overrideStats'] ?? [] as $st) if (($st['id'] ?? 0) == $sid && $st['value'] !== null) $base = $st['value'];
        $scores[substr($name, 0, 3)] = $base;
    }
    $classes = []; $level = 0;
    foreach ($c['classes'] ?? [] as $cl) {
        $level += (int)$cl['level'];
        $classes[] = trim(($cl['definition']['name'] ?? '?') . ' ' . $cl['level'] . (isset($cl['subclassDefinition']['name']) ? ' (' . $cl['subclassDefinition']['name'] . ')' : ''));
    }
    $conMod = intdiv($scores['con'] - 10 + 20, 2) - 10;
    // For the initiative tracker (approximate; the PC's own AC / saves fields override these).
    $mod = fn(string $a) => intdiv($scores[$a] - 10 + 20, 2) - 10;
    $prof = (int)ceil(max(1, $level) / 4) + 1;
    $saveProf = []; $percProf = 0; $acBonus = 0; $initBonus = 0;
    foreach ($c['modifiers'] ?? [] as $grp => $mods) foreach ((array)$mods as $m) {
        $t = $m['type'] ?? ''; $st = $m['subType'] ?? '';
        if ($t === 'proficiency' && preg_match('~^(\w{3})\w*-saving-throws$~', $st, $mm)) $saveProf[$mm[1]] = true;
        if ($st === 'perception') $percProf = max($percProf, $t === 'expertise' ? 2 : ($t === 'proficiency' ? 1 : 0));
        if ($t === 'bonus' && $st === 'armor-class' && is_numeric($m['value'] ?? null)) $acBonus += (int)$m['value'];
        if ($t === 'bonus' && $st === 'initiative' && is_numeric($m['value'] ?? null)) $initBonus += (int)$m['value'];
    }
    $armor = null; $shield = 0;
    foreach ($c['inventory'] ?? [] as $i) {
        if (empty($i['equipped'])) continue;
        $t = (int)($i['definition']['armorTypeId'] ?? 0);
        if ($t === 4) $shield = max($shield, (int)($i['definition']['armorClass'] ?? 2));
        elseif ($t >= 1 && $t <= 3) $armor = $i['definition'];
    }
    $classNames = array_map(fn($cl) => strtolower($cl['definition']['name'] ?? ''), $c['classes'] ?? []);
    if ($armor) { $t = (int)$armor['armorTypeId']; $ac = (int)$armor['armorClass'] + ($t === 1 ? $mod('dex') : ($t === 2 ? min($mod('dex'), 2) : 0)); }
    else {
        $ac = 10 + $mod('dex');
        if (in_array('barbarian', $classNames, true)) $ac += $mod('con');
        elseif (in_array('monk', $classNames, true) && !$shield) $ac += $mod('wis');
    }
    $ac += $shield + $acBonus;
    $saves = [];
    foreach (['str','dex','con','int','wis','cha'] as $a) $saves[$a] = $mod($a) + (!empty($saveProf[$a]) ? $prof : 0);
    $maxHp = $c['overrideHitPoints'] ?? (($c['baseHitPoints'] ?? 0) + $conMod * $level + ($c['bonusHitPoints'] ?? 0));
    return [
        'id' => $id, 'url' => "https://www.dndbeyond.com/characters/$id", 'fetchedAt' => date('c'),
        'campaignId' => isset($c['campaign']['id']) ? (string)$c['campaign']['id'] : null, 'campaignName' => $c['campaign']['name'] ?? null,
        'name' => $c['name'] ?? '', 'race' => $c['race']['fullName'] ?? '', 'classes' => implode(' / ', $classes), 'level' => $level,
        'background' => $c['background']['definition']['name'] ?? '', 'avatar' => $c['decorations']['avatarUrl'] ?? '',
        'maxHp' => $maxHp, 'currentHp' => $maxHp - ($c['removedHitPoints'] ?? 0), 'tempHp' => $c['temporaryHitPoints'] ?? 0,
        'xp' => $c['currentXp'] ?? 0, 'scores' => $scores,
        'ac' => $ac, 'saves' => $saves, 'init' => $mod('dex') + $initBonus, 'passive' => 10 + $mod('wis') + $percProf * $prof,
        'gold' => $c['currencies']['gp'] ?? null,
        'coins' => array_map('intval', array_intersect_key($c['currencies'] ?? [], array_flip(COINS))),
        'inventory' => array_values(array_map(fn($i) => [
            'name' => $i['definition']['name'] ?? '?', 'qty' => (int)($i['quantity'] ?? 1), 'equipped' => !empty($i['equipped']),
            'type' => $i['definition']['filterType'] ?? ($i['definition']['type'] ?? ''), 'rarity' => $i['definition']['rarity'] ?? '',
            'weight' => $i['definition']['weight'] ?? null, 'magic' => !empty($i['definition']['magic']),
        ], $c['inventory'] ?? [])),
    ];
}

// The campaign's shared Party Inventory on D&D Beyond (unofficial endpoint the sheet itself uses; public, no login).
function ddb_party(string $campaignId): array {
    $ch = curl_init("https://character-service.dndbeyond.com/character/v5/party/inventory/$campaignId");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>true,
        CURLOPT_HTTPHEADER=>['Accept: application/json'], CURLOPT_USERAGENT=>'campaign-journal/1.0']);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !$body) fail("D&D Beyond answered HTTP $code for the party inventory of campaign $campaignId", 502);
    $d = json_decode($body, true)['data'] ?? null;
    if (!is_array($d)) fail('Unexpected answer from D&D Beyond', 502);
    // Per-item values the party set on D&D Beyond: 8 = renamed, 9 = notes, 19 = cost override (gp)
    $vals = [];
    foreach ($d['partyValues'] ?? [] as $v) if (isset($v['valueId'], $v['typeId'])) $vals[(string)$v['valueId']][(int)$v['typeId']] = $v['value'];
    $names = [];
    foreach ($d['partyItems'] ?? [] as $i) $names[(string)$i['id']] = $vals[(string)$i['id']][8] ?? ($i['definition']['name'] ?? '?');
    $items = [];
    foreach ($d['partyItems'] ?? [] as $i) {
        $iid = (string)$i['id']; $cont = (string)($i['containerEntityId'] ?? '');
        $items[] = [
            'name' => trim((string)$names[$iid]), 'qty' => (int)($i['quantity'] ?? 1),
            'note' => trim((string)($vals[$iid][9] ?? '')),
            'in' => $cont !== $campaignId && isset($names[$cont]) ? trim((string)$names[$cont]) : '',
            'value' => isset($vals[$iid][19]) ? $vals[$iid][19] . ' gp' : (isset($i['definition']['cost']) && $i['definition']['cost'] !== null ? $i['definition']['cost'] . ' gp' : ''),
            'type' => $i['definition']['filterType'] ?? '', 'rarity' => $i['definition']['rarity'] ?? '',
            'magic' => !empty($i['definition']['magic']),
        ];
    }
    return ['campaignId' => $campaignId, 'items' => $items, 'coins' => array_map('intval', array_intersect_key($d['currency'] ?? [], array_flip(COINS))),
            'fetchedAt' => date('c')];
}

// ---- combat (initiative tracker) ----
// One fight per campaign in store['combat']. Who may do what is decided in combat_can_edit() and combat_present(),
// based only on the user's role, so it stays as it is when the accounts change (NOTES.md).
// Players may change party combatants (initiative, HP, effects) and end a party member's turn; everything about
// enemies is the DM's. Enemies stay hidden from players until their first turn, and players never see their AC or HP.
function combat_can_edit(array $x, array $u): bool { return $u['role'] === 'dm' || ($x['side'] ?? '') === 'party'; }
function health_word(array $x): string {
    $hp = (int)($x['hp'] ?? 0); $max = max(1, (int)($x['maxHp'] ?? 1));
    return $hp <= 0 ? 'down' : ($hp * 2 <= $max ? 'bloodied' : ($hp < $max ? 'hurt' : 'unhurt'));
}
function combat_event(array &$c, array $x, string $t): void {
    $c['events'][] = ['id' => bin2hex(random_bytes(3)), 't' => $t, 'dm' => ($x['side'] ?? '') === 'enemy' && empty($x['revealed'])];
}
function combat_present(?array $c, array $u): ?array {
    if (!$c) return null;
    $ev = [];
    foreach ($c['events'] ?? [] as $e) {
        if (is_string($e)) $e = ['id' => substr(md5($e), 0, 6), 't' => $e, 'dm' => true];
        if ($u['role'] === 'dm' || empty($e['dm'])) $ev[] = ['id' => $e['id'], 't' => $e['t']];
    }
    $c['events'] = $ev;
    unset($c['undo']);
    if ($u['role'] === 'dm') return $c;
    unset($c['gone']);
    $list = [];
    foreach ($c['list'] as $x) {
        if ($x['side'] === 'enemy') {
            if (empty($x['revealed'])) continue;
            $x = ['id' => $x['id'], 'side' => 'enemy', 'kind' => 'monster', 'name' => $x['name'], 'init' => $x['init'],
                  'health' => health_word($x), 'effects' => $x['effects'] ?? [], 'revealed' => true];
        }
        $list[] = $x;
    }
    $c['list'] = $list;
    return $c;
}
function first_int($v, int $def = 0): int { return preg_match('~-?\d+~', (string)$v, $m) ? (int)$m[0] : $def; }
function sb_mod($v): int { return intdiv(((int)$v ?: 10) - 10 + 20, 2) - 10; }
// A combatant from a journal entry (PC, companion, pet). Values: the entry's own fields, else D&D Beyond, else its statblock.
function combatant_from_item(array $it): array {
    $f = $it['fields'] ?? []; $d = $it['ddb'] ?? []; $sb = $it['statblock'] ?? [];
    $saves = '';
    if (trim((string)($f['saves'] ?? '')) !== '') $saves = trim((string)$f['saves']);
    elseif (!empty($d['saves'])) $saves = implode(', ', array_map(fn($a, $v) => ucfirst($a) . ' ' . ($v >= 0 ? '+' : '') . $v, array_keys($d['saves']), $d['saves']));
    elseif ($sb) $saves = trim((string)($sb['saves'] ?? '')) ?: implode(', ', array_map(fn($a) => ucfirst($a) . ' ' . (sb_mod($sb[$a] ?? 10) >= 0 ? '+' : '') . sb_mod($sb[$a] ?? 10), ['str','dex','con','int','wis','cha']));
    $max = first_int($f['maxHp'] ?? '', 0) ?: (int)($d['maxHp'] ?? 0) ?: first_int($sb['hp'] ?? '', 0);
    $hp = isset($d['currentHp']) && !first_int($f['maxHp'] ?? '', 0) ? (int)$d['currentHp'] : $max;
    return [
        'id' => bin2hex(random_bytes(4)), 'side' => 'party', 'kind' => $it['type'], 'ref' => $it['id'], 'name' => $it['title'],
        'init' => null, 'initBonus' => isset($d['init']) ? (int)$d['init'] : (trim((string)($sb['init'] ?? '')) !== '' ? first_int($sb['init']) : ($sb ? sb_mod($sb['dex'] ?? 10) : 0)),
        'ac' => first_int($f['ac'] ?? '', 0) ?: (int)($d['ac'] ?? 0) ?: first_int($sb['ac'] ?? '', 10),
        'hp' => $hp, 'maxHp' => $max, 'temp' => 0, 'saves' => $saves,
        'passive' => (int)($d['passive'] ?? 0) ?: (preg_match('~passive Perception (\d+)~i', (string)($sb['senses'] ?? ''), $m) ? (int)$m[1] : null),
        'effects' => [], 'revealed' => true, 'reaction' => false, 'deathS' => 0, 'deathF' => 0, 'concCheck' => null,
    ];
}
// Enemies: {name, count, ac, hp, initBonus, sb (statblock copy), ref (journal entry with that statblock)}.
function enemies_from(array $rows): array {
    $out = [];
    foreach (array_slice($rows, 0, 40) as $r) {
        $sb = is_array($r['sb'] ?? null) ? clean_tree($r['sb']) : null;
        $n = max(1, min(30, (int)($r['count'] ?? 1)));
        $name = trim(clean_str($r['name'] ?? ($sb['name'] ?? 'Monster'), 80)) ?: 'Monster';
        for ($i = 1; $i <= $n; $i++) $out[] = [
            'id' => bin2hex(random_bytes(4)), 'side' => 'enemy', 'kind' => 'monster', 'ref' => clean_str($r['ref'] ?? '', 40) ?: null,
            'name' => $n > 1 ? "$name $i" : $name, 'init' => null, 'cr' => clean_str($r['cr'] ?? ($sb['cr'] ?? ''), 10),
            'initBonus' => isset($r['initBonus']) && $r['initBonus'] !== '' ? (int)$r['initBonus'] : ($sb ? sb_mod($sb['dex'] ?? 10) : 0),
            'ac' => first_int($r['ac'] ?? ($sb['ac'] ?? ''), 10), 'hp' => $hp = max(1, first_int($r['hp'] ?? ($sb['hp'] ?? ''), 10)), 'maxHp' => $hp, 'temp' => 0,
            'saves' => $sb ? (trim((string)($sb['saves'] ?? '')) ?: '') : '', 'passive' => $sb ? (preg_match('~passive Perception (\d+)~i', (string)($sb['senses'] ?? ''), $pm) ? (int)$pm[1] : 10 + sb_mod($sb['wis'] ?? 10)) : null,
            'sb' => $sb, 'effects' => [], 'revealed' => false, 'reaction' => false, 'deathS' => 0, 'deathF' => 0, 'concCheck' => null,
        ];
    }
    return $out;
}
// A prepared encounter: a name and the rows of the enemy list (the same rows 'start' takes).
function clean_encounter(array $e): array {
    $rows = [];
    foreach (array_slice((array)($e['enemies'] ?? []), 0, 40) as $r) if (is_array($r)) $rows[] = [
        'name' => trim(clean_str($r['name'] ?? '', 80)) ?: 'Monster', 'count' => max(1, min(30, (int)($r['count'] ?? 1))), 'cr' => clean_str($r['cr'] ?? '0', 10),
        'ac' => clean_str($r['ac'] ?? '', 20), 'hp' => clean_str($r['hp'] ?? '', 20), 'initBonus' => (int)($r['initBonus'] ?? 0),
        'sb' => is_array($r['sb'] ?? null) ? clean_tree($r['sb']) : null, 'ref' => clean_str($r['ref'] ?? '', 40) ?: null];
    if (!$rows) fail('Add enemies first');
    if (strlen((string)json_encode($rows)) > 1000000) fail('That encounter is too big');
    return ['id' => preg_match('~^[a-f0-9]{8}$~', (string)($e['id'] ?? '')) ? $e['id'] : bin2hex(random_bytes(4)),
            'name' => trim(clean_str($e['name'] ?? '', 100)) ?: 'Encounter', 'enemies' => $rows, 'at' => date('c')];
}
// What is left of a fight when it ends. DM only: it names enemies the players never saw ('seen' says which).
function fight_summary(array $c): array {
    $row = fn($x) => ['name' => $x['name'], 'side' => $x['side'], 'ref' => $x['ref'] ?? null, 'seen' => !empty($x['revealed']), 'cr' => $x['cr'] ?? '',
        'hp' => $x['hp'], 'maxHp' => $x['maxHp'], 'taken' => $x['taken'] ?? 0, 'healed' => $x['healed'] ?? 0, 'downs' => $x['downs'] ?? 0, 'dead' => ($x['deathF'] ?? 0) >= 3];
    return ['id' => bin2hex(random_bytes(4)), 'at' => date('c'), 'rounds' => (int)$c['round'], 'list' => array_map($row, [...($c['gone'] ?? []), ...$c['list']])];
}
function combat_sort(array &$c): void {
    usort($c['list'], fn($a, $b) => [($b['init'] ?? -99), ($b['initBonus'] ?? 0), $a['side'] === 'party' ? 0 : 1] <=> [($a['init'] ?? -99), ($a['initBonus'] ?? 0), $b['side'] === 'party' ? 0 : 1]);
}
function combat_index(array $c, string $id): int { foreach ($c['list'] as $i => $x) if ($x['id'] === $id) return $i; fail('That combatant is gone – the tracker will refresh', 409); }
// The turn moves to list[$i]: reveal it, count its effects down (they tick at the start of its turn), note what ran out.
function combat_turn_to(array &$c, int $i): void {
    $x = &$c['list'][$i];
    if (empty($x['hid'])) $x['revealed'] = true;   // unless the DM hid it again
    $keep = [];
    foreach ($x['effects'] ?? [] as $e) {
        if ($e['rounds'] !== null) { $e['rounds']--; if ($e['rounds'] <= 0) { combat_event($c, $x, "{$e['label']} ended on {$x['name']}"); continue; } }
        $keep[] = $e;
    }
    $x['effects'] = $keep;
    $x['reaction'] = false;   // a creature gets its reaction back at the start of its turn
    if (!array_filter($keep, fn($e) => !empty($e['conc']))) $x['concCheck'] = null;
    $c['turnId'] = $x['id'];
    unset($c['undo']);
    $c['events'] = array_slice($c['events'] ?? [], -8);
}

// ---- router ----
migrate_legacy();
$in = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$action = $_GET['action'] ?? ($in['action'] ?? 'status');

if ($action === 'campaigns') {
    $list = [];
    foreach (CAMPAIGNS as $id => $c) {
        $st = try_read_store($id);
        if (!$st) continue;   // one broken store must not take the start page down
        $list[] = ['id'=>$id, 'name'=>$st['config']['campaign'], 'tagline'=>$c['tagline'], 'theme'=>$c['theme'],
                   'entries'=>count((array)$st['items']), 'today'=>$st['calendar']['current'] ?? null];
    }
    out(['campaigns' => $list]);
}

$cid = (string)($_GET['c'] ?? ($in['c'] ?? ''));
if (!isset(CAMPAIGNS[$cid])) fail('Unknown campaign', 404);
$s = read_store($cid);
$user = current_user($cid, $s);
$role = $user['role'] ?? null;
$meta = ['id'=>$cid, 'campaign'=>$s['config']['campaign'], 'theme'=>CAMPAIGNS[$cid]['theme']];

if ($action === 'status') out($meta + ['role'=>$role, 'me'=>$user, 'dmSetup'=>empty($s['config']['dmHash']), 'playersOpen'=>!empty($s['config']['playerHash'])]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $action !== 'export') fail('POST required', 405);

// First DM login: whoever opens the DM login first chooses the DM password.
if ($action === 'dm_setup') {
    $pw = check_new_password($in['password'] ?? '');
    $s = mutate($cid, function (&$st) use ($pw) {
        if (!empty($st['config']['dmHash'])) fail('The DM password is already set', 403);
        $st['config']['dmHash'] = password_hash($pw, PASSWORD_DEFAULT);
        return $st;
    });
    set_auth($cid, $s, DM_ID); out(['ok' => true, 'role' => 'dm']);
}
// Players log in with their own account: name + password. The DM logs in with the DM password.
if ($action === 'login') {
    $uid = ($in['role'] ?? '') === 'dm' ? DM_ID : find_user_id($s, $in['name'] ?? '');
    $hash = $uid !== null ? user_hash($s, $uid) : null;
    if (!$hash || !password_verify((string)($in['password'] ?? ''), $hash)) { sleep(1); fail($uid === DM_ID ? 'Wrong password' : 'Wrong name or password', 401); }
    set_auth($cid, $s, $uid); out(['ok' => true, 'role' => $uid === DM_ID ? 'dm' : 'player']);
}
// A player makes their own account once, with the campaign password the DM gave them.
if ($action === 'register') {
    $name = trim(preg_replace('~\s+~', ' ', clean_str($in['name'] ?? '', 40)));
    if (mb_strlen($name) < 2) fail('Choose a name with at least 2 characters');
    $pw = check_new_password($in['password'] ?? '');
    $ph = $s['config']['playerHash'] ?? null;
    if (!$ph) fail('Player accounts are not open yet: the DM sets the campaign password under Settings first', 403);
    if (!password_verify((string)($in['campaignPassword'] ?? ''), $ph)) { sleep(1); fail('Wrong campaign password', 401); }
    [$s, $uid] = mutate($cid, function (&$st) use ($name, $pw) {
        if (find_user_id($st, $name) !== null || mb_strtolower($name) === DM_ID) fail('That name is taken: log in instead, or pick another name', 409);
        $uid = new_user_id($st, $name);
        $users = (array)($st['config']['users'] ?? []);
        $users[$uid] = ['name' => $name, 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'createdAt' => date('c')];
        $st['config']['users'] = $users;
        return [$st, $uid];
    });
    set_auth($cid, $s, $uid); out(['ok' => true, 'role' => 'player']);
}
if ($action === 'logout') { clear_auth($cid); out(['ok' => true]); }

if (!$user) fail('Not logged in', 401);
$isDm = $role === 'dm';
// "View as player": the DM reads what a player without any private entries would get. Reading only.
if ($isDm && ($in['as'] ?? '') === 'player') {
    if (!in_array($action, ['load', 'combat_get', 'refs_get'], true)) fail('You are looking at the journal as a player. Leave that view to change something.', 403);
    $user = ['id' => '(player)', 'name' => 'Player', 'role' => 'player']; $role = 'player'; $isDm = false;
    unset($in['renew']);
}
function need_dm(bool $isDm): void { if (!$isDm) fail('Only the DM can do that', 403); }
$visible = fn(array $items) => (object)array_map(fn($i) => present_item($i, $user), array_filter($items, fn($i) => can_see($i, $user)));
$players = fn(array $st) => array_values(array_map(fn($id, $u) => ['id' => (string)$id, 'name' => $u['name'], 'createdAt' => $u['createdAt'] ?? null],
    array_keys((array)($st['config']['users'] ?? [])), (array)($st['config']['users'] ?? [])));

switch ($action) {
    case 'load':
        // The login lasts 60 days from the last visit. Only when a page starts: a refresh in the background could finish after
        // a logout and log the person in again.
        if (!empty($in['renew'])) set_auth($cid, $s, $user['id']);
        out($meta + ['role' => $role, 'me' => $user, 'calendar' => $s['calendar'], 'items' => $visible((array)$s['items']),
                     'players' => $isDm ? $players($s) : null,
                     'ddbCampaign' => $s['config']['ddbCampaign'] ?? null, 'ddbParty' => $s['config']['ddbParty'] ?? null,
                     'manualInv' => !empty($s['config']['manualInv']),
                     'combat' => combat_present($s['combat'] ?? null, $user), 'reveals' => present_reveals($s, $user),
                     'encounters' => $isDm ? $s['encounters'] ?? [] : null, 'fights' => $isDm ? $s['fights'] ?? [] : null,
                     'dmScreen' => $isDm ? $s['dmScreen'] ?? null : null]);
    case 'visit':
        // "New since your last visit": a visit ends after 3 hours without a sign of life; what changed after that is new.
        // 'mark' = everything has been read.
        $uid = $user['id']; $mark = !empty($in['mark']);
        $v = $s['visits'][$uid] ?? null;
        if ($mark || !$v || time() - $v['last'] > 600) $v = mutate($cid, function (&$st) use ($uid, $mark) {
            $v = $st['visits'][$uid] ?? null; $now = time();
            $v = !$v || $mark ? ['since' => $now, 'last' => $now] : ['since' => $now - $v['last'] > 3 * 3600 ? $v['last'] : $v['since'], 'last' => $now];
            $st['visits'][$uid] = $v;
            return $v;
        }, false);
        out(['since' => $v['since']]);
    case 'get_item':
        $it = ((array)$s['items'])[(string)($in['id'] ?? '')] ?? null;
        if (!$it || !can_see($it, $user)) fail('No such entry', 404);
        out(['item' => present_item($it, $user)]);
    case 'refs_get':
        out(['refs' => read_refs()]);
    case 'refs':
        // DM: add names (the same kind and name from the same book is replaced), or delete a book.
        need_dm($isDm);
        // An unclaimed campaign can be claimed by anyone: its DM must not reach the list of the others.
        foreach (array_keys(CAMPAIGNS) as $k) if (empty(read_store($k)['config']['dmHash'])) fail('First set a DM password for every campaign on this site', 403);
        $op = (string)($in['op'] ?? '');
        if ($op === 'import') {
            $rows = array_filter(array_map('clean_ref', array_slice((array)($in['rows'] ?? []), 0, 20000)));
            if (!$rows) fail('No names found');
            out(['refs' => change_refs(function (array $all) use ($rows) {
                $by = [];
                foreach ([...$all, ...$rows] as $r) $by[$r['k'] . '|' . $r['s'] . '|' . mb_strtolower($r['n'])] = $r;
                return $by;
            })]);
        }
        if ($op === 'delete') {
            $book = (string)($in['s'] ?? '');
            out(['refs' => change_refs(fn(array $all) => array_filter($all, fn($r) => $r['s'] !== $book))]);
        }
        fail('Unknown change');
    case 'encounter':
        // Prepared encounters (DM). 'save' replaces the one with the same id, else adds one.
        need_dm($isDm);
        $op = (string)($in['op'] ?? '');
        if (!in_array($op, ['save', 'delete'], true)) fail('Unknown encounter change');
        $e = $op === 'save' ? clean_encounter((array)($in['encounter'] ?? [])) : ['id' => (string)($in['id'] ?? '')];
        $list = mutate($cid, function (&$st) use ($op, $e) {
            $l = array_values($st['encounters'] ?? []);
            $at = array_search($e['id'], array_column($l, 'id'), true);
            if ($op === 'delete') { if ($at !== false) array_splice($l, $at, 1); }
            elseif ($at !== false) $l[$at] = $e;
            else { if (count($l) >= 100) fail('100 encounters are saved already: delete some first'); $l[] = $e; }
            $st['encounters'] = $l;
            return $l;
        });
        out(['encounters' => $list, 'id' => $e['id']]);
    case 'fight_done':
        need_dm($isDm);
        $id = (string)($in['id'] ?? '');
        $list = mutate($cid, function (&$st) use ($id) { return $st['fights'] = array_values(array_filter($st['fights'] ?? [], fn($f) => $f['id'] !== $id)); });
        out(['fights' => $list]);
    case 'dm_screen':
        // What the DM's session screen shows: pinned entries, and the place the party is at.
        need_dm($isDm);
        $d = mutate($cid, function (&$st) use ($in) {
            $items = (array)$st['items']; $d = $st['dmScreen'] ?? ['pins' => [], 'loc' => null];
            if (isset($in['pin'])) {
                $id = clean_str($in['pin'], 40);
                $d['pins'] = array_values(array_filter($d['pins'], fn($p) => $p !== $id && isset($items[$p])));
                if (!empty($in['on']) && isset($items[$id])) { if (count($d['pins']) >= 30) fail('30 entries are pinned already'); $d['pins'][] = $id; }
            }
            if (array_key_exists('loc', $in)) $d['loc'] = clean_str($in['loc'], 40) ?: null;
            return $st['dmScreen'] = $d;
        });
        out(['dmScreen' => $d]);
    case 'export':
        // Everything the DM can see. Players' "only me" entries stay out; the server's daily backups still hold them.
        need_dm($isDm);
        header('Content-Disposition: attachment; filename="' . $cid . '-backup-' . date('Y-m-d') . '.json"');
        out(['campaign' => $s['config']['campaign'], 'calendar' => $s['calendar'], 'items' => $visible((array)$s['items']),
             'encounters' => $s['encounters'] ?? []]);
    case 'change_password':
    case 'change_dm_password':
        if (!password_verify((string)($in['old'] ?? ''), (string)user_hash($s, $user['id']))) fail('Current password is wrong', 401);
        $pw = check_new_password($in['new'] ?? '');
        $uid = $user['id'];
        $s = mutate($cid, function (&$st) use ($pw, $uid) {
            if ($uid === DM_ID) $st['config']['dmHash'] = password_hash($pw, PASSWORD_DEFAULT);
            else $st['config']['users'][$uid]['hash'] = password_hash($pw, PASSWORD_DEFAULT);
            return $st;
        });
        set_auth($cid, $s, $uid); out(['ok' => true]);
    case 'reset_player_password':
        need_dm($isDm);
        $pid = (string)($in['id'] ?? '');
        $pw = check_new_password($in['password'] ?? '');
        mutate($cid, function (&$st) use ($pid, $pw) {
            if (!isset($st['config']['users'][$pid])) fail('No such player', 404);
            $st['config']['users'][$pid]['hash'] = password_hash($pw, PASSWORD_DEFAULT);
        });
        out(['ok' => true]);
    case 'remove_player':
        // Their entries stay. "Only me" entries of a removed player are then seen by nobody (still in the server backups).
        need_dm($isDm);
        $pid = (string)($in['id'] ?? '');
        $list = mutate($cid, function (&$st) use ($pid, $players) {
            $users = (array)($st['config']['users'] ?? []); unset($users[$pid], $st['visits'][$pid]); $st['config']['users'] = $users;
            return $players($st);
        });
        out(['players' => $list]);
    case 'save_item':
        $it = $in['item'] ?? null;
        if (!is_array($it) || !in_array($it['type'] ?? '', ITEM_TYPES, true)) fail('Bad item');
        $clean = [
            'id' => preg_match('~^[a-z0-9]{6,32}$~', $it['id'] ?? '') ? $it['id'] : bin2hex(random_bytes(6)),
            'type' => $it['type'], 'title' => trim(clean_str($it['title'] ?? '', 300)) ?: 'Untitled',
            'body' => clean_str($it['body'] ?? ''), 'tags' => array_values(array_slice(array_map(fn($t) => clean_str($t, 60), (array)($it['tags'] ?? [])), 0, 30)),
            'fields' => clean_fields($it['fields'] ?? null),
            'date' => clean_date($it['date'] ?? null), 'endDate' => clean_date($it['endDate'] ?? null),
            'updatedBy' => $user['name'], 'updatedAt' => date('c'),
        ];
        if (!$clean['date']) $clean['endDate'] = null;   // an end without a start means nothing
        $isNew = $clean['id'] !== ($it['id'] ?? null);
        $rev = (int)($it['rev'] ?? 0);
        // Who may see it. Players choose all / owner / owner_dm, the DM all / dm / owner.
        $want = in_array($it['access'] ?? '', ACCESS, true) ? $it['access'] : (!empty($it['dmOnly']) ? 'dm' : 'all');
        if ($isDm && $want === 'owner_dm') $want = 'owner';
        if (!$isDm && $want === 'dm') $want = 'owner_dm';
        $saved = mutate($cid, function (&$st) use ($clean, $user, $want, $isNew, $rev, $in) {
            if ($clean['date']) check_calendar($st, $in);
            $items = (array)$st['items'];
            $old = $items[$clean['id']] ?? null;
            if ($old && !can_see($old, $user)) fail('You can\'t edit that entry', 403);
            // 'rev' counts the saves of an entry. Whoever saves an older one than the stored gets the current entry back
            // instead of overwriting it (the page then merges the two).
            if (!$old && !$isNew) fail('Someone deleted this entry in the meantime. Restore it from the trash (Settings), then save again.', 409);
            if ($old && $rev !== (int)($old['rev'] ?? 0)) out(['error' => 'Someone else changed this entry in the meantime', 'item' => present_item($old, $user)], 409);
            [$owner, $access] = apply_access($old, $want, $user);
            $clean['rev'] = $rev + 1;
            $clean['owner'] = $owner; $clean['access'] = $access; $clean['dmOnly'] = $access === 'dm';
            $clean['createdAt'] = $old['createdAt'] ?? date('c');
            $clean['createdBy'] = $old['createdBy'] ?? $clean['updatedBy'];
            $clean['inv'] = $old['inv'] ?? [];
            $clean['coins'] = $old['coins'] ?? null;
            // The D&D Beyond copy only comes from ddb_sync, and belongs to the link it was fetched from.
            $clean['ddb'] = ($clean['fields']['ddbUrl'] ?? '') === ($old['fields']['ddbUrl'] ?? '') ? ($old['ddb'] ?? null) : null;
            // statblock and journal notes only change through their own actions
            foreach (['statblock', 'statblockPublic', 'log', 'revealedAt'] as $k) if (isset($old[$k])) $clean[$k] = $old[$k];
            if ($old) mark_reveal($st, $clean['id'], $old, $clean, $user);
            $items[$clean['id']] = $clean;
            $before = $items;   // report only entries this user sees a change in: anything else would tell of a hidden note
            $linked = $old ? relink($items, $clean['id'], $old['title'], $user) : [];
            $st['items'] = $items;
            return [$items[$clean['id']], array_values(array_map(fn($k) => present_item($items[$k], $user), array_filter($linked, fn($k) => $k !== $clean['id'] && can_see($items[$k], $user) && present_item($items[$k], $user) !== present_item($before[$k], $user))))];
        });
        out(['item' => present_item($saved[0], $user), 'linked' => $saved[1]]);
    case 'patch_item':
        // Change single fields and/or the visibility of an entry and leave the rest as it is now (one-click buttons).
        $id = (string)($in['id'] ?? '');
        $saved = mutate($cid, function (&$st) use ($id, $in, $user, $isDm) {
            $items = (array)$st['items'];
            $it = $items[$id] ?? null;
            if (!$it || !can_see($it, $user)) fail('No such entry', 404);
            $it['fields'] = array_merge($it['fields'] ?? [], clean_fields($in['fields'] ?? null));
            if (array_key_exists('access', $in)) {
                $was = $it;
                [$it['owner'], $it['access']] = apply_access($it, wanted_access($in['access'], $isDm), $user);
                mark_reveal($st, $id, $was, $it, $user);
                $it['dmOnly'] = $it['access'] === 'dm';
            }
            $it['rev'] = (int)($it['rev'] ?? 0) + 1; $it['updatedBy'] = $user['name']; $it['updatedAt'] = date('c');
            $items[$id] = $it; $st['items'] = $items;
            return $it;
        });
        out(['item' => present_item($saved, $user)]);
    case 'inv':
        // One small change to one inventory (or a move between two), done under the lock,
        // so people editing the same chest at the same time don't overwrite each other.
        // Off unless the DM switched it on (Settings): items belong on D&D Beyond, the journal only shows them.
        if (empty($s['config']['manualInv'])) fail('Editing inventories here is switched off. Use D&D Beyond, or ask the DM to switch it on in Settings.', 403);
        $op = (string)($in['op'] ?? '');
        $id = (string)($in['id'] ?? '');
        $rid = (string)($in['row'] ?? '');
        $author = $user['name'];
        $changed = mutate($cid, function (&$st) use ($in, $op, $id, $rid, $user, $author) {
            $items = (array)$st['items'];
            $get = function (string $hid) use ($items, $user): array {
                $h = $items[$hid] ?? null;
                if (!$h || !in_array($h['type'], HOLDER_TYPES, true) || !can_see($h, $user)) fail('No such inventory', 404);
                $h['inv'] = array_values($h['inv'] ?? []);
                return $h;
            };
            $find = function (array $h, string $rid): int {
                foreach ($h['inv'] as $i => $r) if ($r['id'] === $rid) return $i;
                fail('That item is gone – someone else changed this inventory. Reload to see the latest.', 409);
            };
            $h = $get($id);
            $touched = [];
            switch ($op) {
                case 'add':
                    $h['inv'][] = clean_row((array)($in['data'] ?? []));
                    break;
                case 'import':   // add rows whose name isn't in the inventory yet
                    $have = array_map(fn($r) => mb_strtolower($r['name']), $h['inv']);
                    foreach (array_slice((array)($in['rows'] ?? []), 0, 500) as $r) {
                        $r = clean_row((array)$r); unset($r['id']); $r = clean_row($r);
                        if (!in_array(mb_strtolower($r['name']), $have, true)) { $h['inv'][] = $r; $have[] = mb_strtolower($r['name']); }
                    }
                    break;
                case 'update':
                    $i = $find($h, $rid);
                    $h['inv'][$i] = clean_row(array_merge($h['inv'][$i], array_intersect_key((array)($in['data'] ?? []), array_flip(['name','qty','note','value'])), ['id' => $rid]));
                    break;
                case 'qty':
                    $i = $find($h, $rid);
                    $h['inv'][$i]['qty'] = max(0, min(999999, $h['inv'][$i]['qty'] + (int)($in['delta'] ?? 0)));
                    break;
                case 'delete':
                    array_splice($h['inv'], $find($h, $rid), 1);
                    break;
                case 'coins':
                    $c = (array)($in['coins'] ?? []);
                    $h['coins'] = [];
                    foreach (COINS as $k) $h['coins'][$k] = max(0, min(99999999, (int)($c[$k] ?? 0)));
                    break;
                case 'move':
                    $to = (string)($in['to'] ?? '');
                    if ($to === $id) fail('That is the same inventory');
                    $t = $get($to);
                    $i = $find($h, $rid);
                    $row = $h['inv'][$i];
                    $q = max(1, min(max(1, $row['qty']), (int)($in['qty'] ?? $row['qty'])));
                    if ($row['qty'] <= $q) array_splice($h['inv'], $i, 1); else $h['inv'][$i]['qty'] -= $q;
                    $moved = $row['qty'] === 0 ? 0 : $q;
                    $merged = false;
                    foreach ($t['inv'] as &$tr) if (mb_strtolower($tr['name']) === mb_strtolower($row['name'])) { $tr['qty'] = min(999999, $tr['qty'] + $moved); $merged = true; break; }
                    unset($tr);
                    if (!$merged) $t['inv'][] = clean_row(['name' => $row['name'], 'qty' => $moved, 'note' => $row['note'], 'value' => $row['value']]);
                    $t['updatedAt'] = date('c'); $t['updatedBy'] = $author;
                    $items[$to] = $t; $touched[] = $to;
                    break;
                default:
                    fail('Unknown inventory change');
            }
            $h['updatedAt'] = date('c'); $h['updatedBy'] = $author;
            $items[$id] = $h; $touched[] = $id;
            $st['items'] = $items;
            return array_map(fn($k) => present_item($items[$k], $user), $touched);
        });
        out(['items' => $changed]);
    case 'statblock':
        // DM only: set or remove an NPC's / pet's statblock, and/or whether players may see it.
        need_dm($isDm);
        $id = (string)($in['id'] ?? '');
        $sb = null;
        if (array_key_exists('statblock', $in) && $in['statblock'] !== null) {
            if (!is_array($in['statblock'])) fail('Bad statblock');
            $sb = clean_tree($in['statblock']);
            if (strlen(json_encode($sb)) > 200000) fail('That statblock is too big');
        }
        $saved = mutate($cid, function (&$st) use ($id, $sb, $in, $user) {
            $items = (array)$st['items'];
            $it = $items[$id] ?? null;
            if (!$it || !can_see($it, $user) || !in_array($it['type'], STATBLOCK_TYPES, true)) fail('No such NPC or pet', 404);
            if (array_key_exists('statblock', $in)) $it['statblock'] = $sb;
            if (array_key_exists('public', $in)) {
                if (!empty($in['public']) && empty($it['statblockPublic']) && !empty($it['statblock'])) add_reveal($st, $id, 'statblock');
                $it['statblockPublic'] = !empty($in['public']);
            }
            $items[$id] = $it; $st['items'] = $items;
            return $it;
        });
        out(['item' => present_item($saved, $user)]);
    case 'log':
        // Journal notes on an entry (NPCs, companions, pets…). Each note has its own visibility, like an entry:
        // everyone who sees a note may edit its text; only its owner (or the DM, unless it's a player's private
        // note) changes who sees it; a private note is deleted only by its owner.
        $id = (string)($in['id'] ?? '');
        $op = (string)($in['op'] ?? '');
        $nid = (string)($in['note'] ?? '');
        $data = (array)($in['data'] ?? []);
        $saved = mutate($cid, function (&$st) use ($id, $op, $nid, $data, $user, $isDm, $in) {
            if (!empty($data['date'])) check_calendar($st, $in);
            $items = (array)$st['items'];
            $it = $items[$id] ?? null;
            if (!$it || !can_see($it, $user)) fail('No such entry', 404);
            $log = array_values($it['log'] ?? []);
            $find = function () use ($log, $nid, $user): int {
                foreach ($log as $i => $n) if ($n['id'] === $nid && can_see($n, $user)) return $i;
                fail('That note is gone – reload to see the latest', 409);
            };
            $text = fn() => trim(clean_str($data['text'] ?? '', 20000)) ?: fail('The note is empty');
            switch ($op) {
                case 'add':
                    $acc = wanted_access($data['access'] ?? 'all', $isDm);
                    $log[] = ['id' => bin2hex(random_bytes(5)), 'text' => $text(), 'date' => clean_date($data['date'] ?? null),
                              'access' => $acc, 'owner' => $user['id'], 'by' => $user['name'], 'at' => date('c')];
                    break;
                case 'update':
                    $i = $find(); $n = $log[$i];
                    // 'base' is the text the editor was opened with: if someone saved another one since, show it instead of overwriting it.
                    if (isset($data['base']) && $data['base'] !== $n['text']) out(['error' => 'Someone else changed this note in the meantime', 'item' => present_item($it, $user)], 409);
                    if (array_key_exists('text', $data)) $n['text'] = $text();
                    if (array_key_exists('date', $data)) $n['date'] = clean_date($data['date']);
                    $mine = ($n['owner'] ?? null) === $user['id'];
                    if (array_key_exists('access', $data) && ($mine || ($isDm && !is_private($n)))) {
                        $n['access'] = wanted_access($data['access'], $isDm);
                        if (is_private($n)) $n['owner'] = $user['id'];
                        mark_reveal($st, $id, $log[$i], $n, $user, $nid);
                    }
                    $n['editedBy'] = $user['name']; $n['editedAt'] = date('c');
                    $log[$i] = $n;
                    break;
                case 'delete':
                    $i = $find();
                    if (is_private($log[$i]) && ($log[$i]['owner'] ?? null) !== $user['id']) fail('Only its author can delete a private note', 403);
                    array_splice($log, $i, 1);
                    break;
                default:
                    fail('Unknown note change');
            }
            // A shared note counts as an edit ("Recently edited"); a private one must not give itself away.
            if ($op === 'add' && access_of(end($log)) === 'all') { $it['updatedAt'] = date('c'); $it['updatedBy'] = $user['name']; }
            $it['log'] = $log; $items[$id] = $it; $st['items'] = $items;
            return $it;
        });
        out(['item' => present_item($saved, $user)]);
    case 'delete_item':
        $id = (string)($in['id'] ?? '');
        mutate($cid, function (&$st) use ($id, $user) {
            $items = (array)$st['items'];
            $it = $items[$id] ?? null;
            if ($it && !can_see($it, $user)) fail('You can\'t delete that entry', 403);
            if ($it && is_private($it) && ($it['owner'] ?? null) !== $user['id']) fail('Only its owner can delete a private entry', 403);
            if (!$it) return;
            // Into the trash with everything in it, hidden notes included; the newest 300 stay.
            $trash = (array)($st['trash'] ?? []);
            unset($trash[$id]);
            $trash[$id] = $it + ['deletedAt' => date('c'), 'deletedBy' => $user['name']];
            $st['trash'] = array_slice($trash, -300, null, true);
            unset($items[$id]); $st['items'] = $items;
        });
        out(['ok' => true]);
    case 'trash':
        // Titles only: what else is inside comes back with 'restore'.
        $list = array_filter((array)($s['trash'] ?? []), fn($i) => can_see($i, $user));
        out(['trash' => array_reverse(array_values(array_map(fn($i) => ['id' => $i['id'], 'type' => $i['type'], 'title' => $i['title'],
            'deletedAt' => $i['deletedAt'], 'deletedBy' => $i['deletedBy'], 'mayPurge' => is_private($i) && ($i['owner'] ?? null) === $user['id']], $list)))]);
    case 'restore':
    case 'purge':
        // Everyone may restore what they could see before. Only a private entry can be deleted for good, by its owner.
        $id = (string)($in['id'] ?? '');
        $saved = mutate($cid, function (&$st) use ($id, $user, $action) {
            $trash = (array)($st['trash'] ?? []);
            $it = $trash[$id] ?? null;
            if (!$it || !can_see($it, $user)) fail('That entry is not in the trash any more', 404);
            unset($trash[$id]); $st['trash'] = $trash;
            if ($action === 'purge') {
                if (!is_private($it) || ($it['owner'] ?? null) !== $user['id']) fail('Only your own private entries can be deleted for good', 403);
                return null;
            }
            unset($it['deletedAt'], $it['deletedBy']);
            $it['rev'] = (int)($it['rev'] ?? 0) + 1;
            $items = (array)$st['items']; $items[$id] = $it; $st['items'] = $items;
            return $it;
        });
        out(['item' => $saved ? present_item($saved, $user) : null]);
    case 'save_calendar':
        need_dm($isDm);
        $cal = $in['calendar'] ?? null;
        if (!is_array($cal) || empty($cal['months'])) fail('Bad calendar');
        $months = array_map(fn($m) => ['name'=>clean_str($m['name'] ?? '?', 60), 'days'=>max(1, min(400, (int)($m['days'] ?? 30))), 'festival'=>!empty($m['festival'])], array_slice($cal['months'], 0, 40));
        $c = mutate($cid, function (&$st) use ($cal, $months, $in, $user) {
            check_calendar($st, $in);
            $cur = clean_date($cal['current'] ?? null) ?? $st['calendar']['current'];   // its month counts in the old list, like all dates
            $rev = (int)($st['calendar']['rev'] ?? 0);
            if ($months !== $st['calendar']['months']) { $cur = move_months($st, $months, $cur, $user); $rev++; }
            $st['calendar'] = ['name'=>clean_str($cal['name'] ?? 'Calendar', 100), 'yearSuffix'=>clean_str($cal['yearSuffix'] ?? '', 20),
                'weekLength'=>max(1, min(20, (int)($cal['weekLength'] ?? 7))), 'weekName'=>clean_str($cal['weekName'] ?? 'Week', 30),
                'months'=>$months, 'current'=>$cur, 'rev'=>$rev];
            return $st['calendar'];
        });
        out(['calendar' => $c]);
    case 'set_date':
        need_dm($isDm);
        $d = clean_date($in['date'] ?? null) ?? fail('Bad date');
        $c = mutate($cid, function (&$st) use ($d, $in) { check_calendar($st, $in); $st['calendar']['current'] = $d; return $st['calendar']; });
        out(['calendar' => $c]);
    case 'set_campaign':
        need_dm($isDm);
        $name = trim(clean_str($in['name'] ?? '', 120)) ?: CAMPAIGNS[$cid]['name'];
        mutate($cid, function (&$st) use ($name) { $st['config']['campaign'] = $name; });
        out(['ok' => true]);
    case 'set_manual_inv':
        need_dm($isDm);
        $on = !empty($in['on']);
        mutate($cid, function (&$st) use ($on) { $st['config']['manualInv'] = $on; });
        out(['manualInv' => $on]);
    case 'set_player_password':
        need_dm($isDm);
        $pw = check_new_password($in['password'] ?? '');
        mutate($cid, function (&$st) use ($pw) { $st['config']['playerHash'] = password_hash($pw, PASSWORD_DEFAULT); });
        out(['ok' => true]);
    case 'ddb_party_sync':
        // Which D&D Beyond campaign? The one the DM set, else the one a synced character belongs to,
        // else ask D&D Beyond for the first character that has a D&D Beyond link.
        $camp = $s['config']['ddbCampaign']['id'] ?? null;
        $campName = $s['config']['ddbCampaign']['name'] ?? null;
        if (!$camp) foreach ((array)$s['items'] as $it) if (!empty($it['ddb']['campaignId'])) { $camp = $it['ddb']['campaignId']; $campName = $it['ddb']['campaignName'] ?? null; break; }
        if (!$camp) foreach ((array)$s['items'] as $it) if (($it['type'] ?? '') === 'pc' && !empty($it['fields']['ddbUrl'])) {
            $sum = ddb_summary($it['fields']['ddbUrl']); $camp = $sum['campaignId']; $campName = $sum['campaignName']; break;
        }
        if (!$camp) fail('No D&D Beyond campaign found. Add a D&D Beyond link to a character in the campaign, or the DM sets the campaign link in Settings.', 404);
        $party = ddb_party((string)$camp) + ['campaignName' => $campName];
        mutate($cid, function (&$st) use ($party) { $st['config']['ddbParty'] = $party; });
        out(['ddbParty' => $party]);
    case 'set_ddb_campaign':
        need_dm($isDm);
        $ref = clean_str($in['ref'] ?? '', 300);
        $camp = null;
        if (trim($ref) !== '') {
            if (!preg_match('~campaigns/(\d+)~', $ref, $m) && !preg_match('~(\d{4,})~', $ref, $m)) fail('Could not find a campaign number in that link');
            $camp = ['id' => $m[1], 'name' => trim(clean_str($in['name'] ?? '', 120)) ?: null];
        }
        mutate($cid, function (&$st) use ($camp) { $st['config']['ddbCampaign'] = $camp; $st['config']['ddbParty'] = null; });
        out(['ddbCampaign' => $camp]);
    case 'combat_get':
        out(['combat' => combat_present($s['combat'] ?? null, $user), 'reveals' => present_reveals($s, $user)]);
    case 'combat':
        $op = (string)($in['op'] ?? '');
        $fights = null;
        $c = mutate($cid, function (&$st) use ($in, $op, $user, $isDm, &$fights) {
            $c = $st['combat'] ?? null;
            $items = (array)$st['items'];
            if ($op === 'start') {
                need_dm($isDm);
                if ($c) fail('A combat is already running – end it first', 409);
                $list = [];
                foreach (array_slice((array)($in['party'] ?? []), 0, 30) as $rid)
                    if (isset($items[$rid]) && can_see($items[$rid], $user) && in_array($items[$rid]['type'], ['pc','npc','pet'], true)) $list[] = combatant_from_item($items[$rid]);
                $list = array_merge($list, enemies_from((array)($in['enemies'] ?? [])));
                if (!$list) fail('Add someone to the fight first');
                $st['combat'] = ['id' => bin2hex(random_bytes(4)), 'round' => 0, 'turnId' => null, 'started' => false, 'startedAt' => date('c'), 'version' => 1, 'events' => [], 'list' => $list];
                return $st['combat'];
            }
            if (!$c) fail('No combat is running', 404);
            $pid = (string)($in['cid'] ?? '');
            $data = (array)($in['data'] ?? []);
            switch ($op) {
                case 'end':
                    need_dm($isDm);
                    // Kept until the DM writes it into the journal or dismisses it ('fight_done'); the newest 5.
                    if ($c['started']) $st['fights'] = $fights = array_slice([...($st['fights'] ?? []), fight_summary($c)], -5);
                    $st['combat'] = null;
                    return null;
                case 'add':
                    need_dm($isDm);
                    foreach (array_slice((array)($in['party'] ?? []), 0, 30) as $rid)
                        if (isset($items[$rid]) && in_array($items[$rid]['type'], ['pc','npc','pet'], true)) $c['list'][] = combatant_from_item($items[$rid]);
                    $c['list'] = array_merge($c['list'], enemies_from((array)($in['enemies'] ?? [])));
                    break;
                case 'remove':
                    need_dm($isDm);
                    $i = combat_index($c, $pid);
                    if ($c['turnId'] === $pid) { $n = count($c['list']); if ($n > 1) { if ($c['started'] && $i === $n - 1) $c['round']++; combat_turn_to($c, ($i + 1) % $n); } else $c['turnId'] = null; }
                    $i = combat_index($c, $pid);
                    if ($c['started']) $c['gone'][] = array_diff_key($c['list'][$i], ['sb' => 1, 'effects' => 1]);
                    array_splice($c['list'], $i, 1);
                    break;
                case 'roll':   // DM: roll initiative for the enemies that have none yet
                    need_dm($isDm);
                    foreach ($c['list'] as &$x) if ($x['side'] === 'enemy' && $x['init'] === null) $x['init'] = random_int(1, 20) + (int)$x['initBonus'];
                    unset($x);
                    break;
                case 'update':
                    $i = combat_index($c, $pid);
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM can change that', 403);
                    $x = $c['list'][$i];
                    if (array_key_exists('init', $data)) $x['init'] = $data['init'] === null || $data['init'] === '' ? null : max(-10, min(60, (int)$data['init']));
                    foreach (['ac', 'maxHp', 'temp'] as $k) if (array_key_exists($k, $data)) $x[$k] = max(0, min(9999, (int)$data[$k]));
                    if (array_key_exists('hp', $data)) $x['hp'] = max(0, min(9999, (int)$data['hp']));
                    if (array_key_exists('saves', $data)) $x['saves'] = clean_str($data['saves'], 200);
                    if (array_key_exists('passive', $data)) $x['passive'] = $data['passive'] === null || $data['passive'] === '' ? null : max(0, min(60, (int)$data['passive']));
                    if (array_key_exists('reaction', $data)) $x['reaction'] = !empty($data['reaction']);
                    foreach (['deathS', 'deathF'] as $k) if (array_key_exists($k, $data)) $x[$k] = max(0, min(3, (int)$data[$k]));
                    if (array_key_exists('name', $data)) $x['name'] = trim(clean_str($data['name'], 80)) ?: $x['name'];
                    if ($isDm && array_key_exists('revealed', $data)) { $x['revealed'] = !empty($data['revealed']); $x['hid'] = !$x['revealed']; }
                    $c['list'][$i] = $x;
                    break;
                case 'hp':   // damage (negative) or healing (positive); temporary HP absorb damage first
                    $i = combat_index($c, $pid);
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM can change that', 403);
                    $x = &$c['list'][$i]; $d = max(-9999, min(9999, (int)($in['delta'] ?? 0)));
                    $wasDown = $x['hp'] <= 0 && $x['maxHp'] > 0; $before = $x['hp'];
                    if ($d < 0) {
                        $soak = min((int)$x['temp'], -$d); $x['temp'] -= $soak; $x['hp'] = max(0, $x['hp'] + $d + $soak);
                        $x['taken'] = ($x['taken'] ?? 0) + $soak + $before - $x['hp'];   // for the summary at the end
                        if (!$wasDown && $x['hp'] <= 0) $x['downs'] = ($x['downs'] ?? 0) + 1;
                        $conc = array_values(array_filter($x['effects'] ?? [], fn($e) => !empty($e['conc'])));
                        if ($x['hp'] <= 0) {
                            if ($conc) { $x['effects'] = array_values(array_filter($x['effects'], fn($e) => empty($e['conc']))); combat_event($c, $x, "{$x['name']} is down and loses concentration on {$conc[0]['label']}"); }
                            $x['concCheck'] = null;
                            if ($wasDown && $x['side'] === 'party') { $x['deathF'] = min(3, ($x['deathF'] ?? 0) + 1); combat_event($c, $x, "{$x['name']} is hit while down: one failed death save"); }
                        } elseif ($conc) {   // 2024 rules: DC 10 or half the damage, whichever is higher, at most 30
                            $dc = min(30, max(10, intdiv(-$d, 2)));
                            $x['concCheck'] = max($dc, (int)($x['concCheck'] ?? 0));
                            combat_event($c, $x, "{$x['name']}: Con save DC $dc to keep concentrating on {$conc[0]['label']}");
                        }
                    } else {
                        $x['hp'] = min(max($x['maxHp'], $x['hp']), $x['hp'] + $d);
                        $x['healed'] = ($x['healed'] ?? 0) + $x['hp'] - $before;
                        if ($wasDown && $x['hp'] > 0) { $x['deathS'] = 0; $x['deathF'] = 0; }
                    }
                    unset($x);
                    break;
                case 'effect_add':
                    $i = combat_index($c, $pid);
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM can change that', 403);
                    $label = trim(clean_str($data['label'] ?? '', 60));
                    if ($label === '') fail('Name the effect, e.g. Haste');
                    $r = $data['rounds'] ?? null;
                    if (!empty($data['conc'])) {   // only one concentration at a time: the new one ends the old one
                        $x = $c['list'][$i];
                        foreach ($x['effects'] ?? [] as $e) if (!empty($e['conc'])) combat_event($c, $x, "{$x['name']} stops concentrating on {$e['label']}");
                        $c['list'][$i]['effects'] = array_values(array_filter($x['effects'] ?? [], fn($e) => empty($e['conc'])));
                        $c['list'][$i]['concCheck'] = null;
                    }
                    $c['list'][$i]['effects'][] = ['id' => bin2hex(random_bytes(3)), 'label' => $label, 'rounds' => $r === null || $r === '' ? null : max(1, min(1000, (int)$r)),
                                                   'conc' => !empty($data['conc']), 'by' => $user['name']];
                    break;
                case 'effect_remove':
                    $i = combat_index($c, $pid);
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM can change that', 403);
                    $c['list'][$i]['effects'] = array_values(array_filter($c['list'][$i]['effects'] ?? [], fn($e) => $e['id'] !== (string)($in['eid'] ?? '')));
                    break;
                case 'conc':   // result of the concentration save: kept or lost
                    $i = combat_index($c, $pid);
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM can change that', 403);
                    $x = $c['list'][$i];
                    if (empty($in['kept'])) {
                        foreach ($x['effects'] ?? [] as $e) if (!empty($e['conc'])) combat_event($c, $x, "{$x['name']} loses concentration on {$e['label']}");
                        $x['effects'] = array_values(array_filter($x['effects'] ?? [], fn($e) => empty($e['conc'])));
                    }
                    $x['concCheck'] = null;
                    $c['list'][$i] = $x;
                    break;
                case 'begin':
                    need_dm($isDm);
                    if ($c['started'] || !$c['list']) fail('There is nothing to begin', 409);
                    combat_sort($c);
                    $c['started'] = true; $c['round'] = 1;
                    combat_turn_to($c, 0);
                    break;
                case 'next':   // end the current turn. 'expect' is the turn the button was pressed on, so a double click can't skip someone.
                case 'prev':
                    if (!$c['started']) fail('The fight has not begun yet', 409);
                    if ((string)($in['expect'] ?? '') !== (string)$c['turnId']) fail('The turn has already moved on', 409);
                    $i = combat_index($c, (string)$c['turnId']);
                    if ($op === 'prev' && ($un = $c['undo'] ?? null) && in_array($un['from'], array_column($c['list'], 'id'), true)) {
                        // Take the last "End turn" back, with what it changed on the creature whose turn began.
                        need_dm($isDm);
                        // Only that: effects someone removed since then stay removed.
                        $x = $c['list'][$i];
                        foreach ($x['effects'] as &$e) if (in_array($e['id'], $un['ticked'], true)) $e['rounds']++;
                        unset($e);
                        $busy = $x['hp'] <= 0 || array_filter($x['effects'], fn($e) => !empty($e['conc']));   // can't concentrate (again)
                        foreach ($un['ended'] as $e) if (empty($e['conc']) || !$busy) { $x['effects'][] = $e; if (!empty($e['conc'])) $x['concCheck'] = $un['concCheck']; }
                        $x['revealed'] = $un['revealed'] && !empty($x['revealed']);   // hidden by the DM since: stays hidden
                        $x['reaction'] = $un['reaction'] || !empty($x['reaction']);
                        $c['list'][$i] = $x;
                        $c['turnId'] = $un['from']; $c['round'] = $un['round'];
                        unset($c['undo']);
                        break;
                    }
                    if ($op === 'prev') { need_dm($isDm); if ($i === 0 && $c['round'] <= 1) fail('This is the first turn of the fight', 409); $j = $i - 1; if ($j < 0) { $j = count($c['list']) - 1; $c['round'] = max(1, $c['round'] - 1); } $c['turnId'] = $c['list'][$j]['id']; break; }
                    if (!combat_can_edit($c['list'][$i], $user)) fail('Only the DM ends an enemy\'s turn', 403);
                    $n = count($c['list']); $j = $i; $round = $c['round'];
                    for ($k = 0; $k < $n; $k++) {   // skip enemies that are down
                        $j = ($j + 1) % $n; if ($j === 0) $c['round']++;
                        if (!($c['list'][$j]['side'] === 'enemy' && $c['list'][$j]['hp'] <= 0)) break;
                    }
                    $x = $c['list'][$j];
                    combat_turn_to($c, $j);
                    $left = array_column($c['list'][$j]['effects'], 'id');
                    $c['undo'] = ['from' => $c['list'][$i]['id'], 'round' => $round, 'revealed' => $x['revealed'], 'reaction' => !empty($x['reaction']), 'concCheck' => $x['concCheck'] ?? null,
                        'ticked' => array_column(array_filter($x['effects'] ?? [], fn($e) => $e['rounds'] !== null && in_array($e['id'], $left, true)), 'id'),
                        'ended' => array_values(array_filter($x['effects'] ?? [], fn($e) => !in_array($e['id'], $left, true)))];
                    break;
                default:
                    fail('Unknown combat change');
            }
            if ($c['started'] && in_array($op, ['update', 'add'], true) && (array_key_exists('init', $data) || $op === 'add')) {
                $cur = $c['turnId']; combat_sort($c); $c['turnId'] = $cur;   // keep whose turn it is when initiative changes
            } elseif (!$c['started']) combat_sort($c);
            $c['events'] = array_slice($c['events'] ?? [], -8);
            $c['version'] = ($c['version'] ?? 0) + 1;
            $st['combat'] = $c;
            return $c;
        });
        out(['combat' => combat_present($c, $user)] + ($fights !== null ? ['fights' => $fights] : []));
    case 'ddb_sync':
        // Fetch a character from D&D Beyond and store the copy on the entry. The browser never sends D&D Beyond data.
        $id = (string)($in['id'] ?? '');
        $it = ((array)$s['items'])[$id] ?? null;
        if (!$it || $it['type'] !== 'pc' || !can_see($it, $user)) fail('No such character', 404);
        $url = (string)($it['fields']['ddbUrl'] ?? '');
        $ddb = ddb_summary($url);
        $saved = mutate($cid, function (&$st) use ($id, $url, $ddb, $user) {
            $items = (array)$st['items'];
            $it = $items[$id] ?? null;
            if (!$it || !can_see($it, $user) || (string)($it['fields']['ddbUrl'] ?? '') !== $url) fail('This character was changed in the meantime, sync again', 409);
            // Level and class follow D&D Beyond; a class someone worded differently stays, and so does a species.
            $f = $it['fields']; $bare = fn($c) => preg_replace('~\d+~', '', mb_strtolower((string)$c));
            $class = trim((string)($f['class'] ?? ''));
            if ($class === '' || $class === ($it['ddb']['classes'] ?? null) || $bare($class) === $bare($ddb['classes'])) $f['class'] = $ddb['classes'];
            if (trim((string)($f['race'] ?? '')) === '') $f['race'] = $ddb['race'];
            $f['level'] = (string)$ddb['level'];
            $it['fields'] = $f; $it['ddb'] = $ddb;
            $it['rev'] = (int)($it['rev'] ?? 0) + 1; $it['updatedBy'] = $user['name']; $it['updatedAt'] = date('c');
            $items[$id] = $it; $st['items'] = $items;
            return $it;
        });
        out(['item' => present_item($saved, $user)]);
    default:
        fail('Unknown action', 404);
}
