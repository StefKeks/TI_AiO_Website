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
const STATBLOCK_TYPES = ['npc','pet'];   // entries that can have a statblock   // entries that can carry an inventory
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

function read_store(string $cid): array {
    $f = store_file($cid);
    if (!is_file($f)) return default_store($cid);
    $s = json_decode(substr(file_get_contents($f), strlen(GUARD)), true);
    if (!is_array($s)) fail('Store corrupted', 500);
    if (empty($s['items'])) $s['items'] = new stdClass();
    return $s;
}

function write_store(string $file, array $s): void {
    if (is_object($s['items']) || empty($s['items'])) $s['items'] = (object)(array)$s['items'];
    $tmp = $file . '.tmp';
    file_put_contents($tmp, GUARD . json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    rename($tmp, $file);
}

function protect_data_dir(): void {
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
    if (!is_file(DATA_DIR . '/.htaccess')) @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
}

// Run $fn with an exclusive lock on the campaign, persisting the store it modifies.
function mutate(string $cid, callable $fn) {
    protect_data_dir();
    $dir = camp_dir($cid);
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $lock = fopen($dir . '/.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $s = read_store($cid);
        $result = $fn($s);
        write_store(store_file($cid), $s);
        // rolling daily backup, keep 14
        $bk = $dir . '/backup-' . date('Y-m-d') . '.php';
        if (!is_file($bk)) { copy(store_file($cid), $bk); $all = glob($dir . '/backup-*.php'); sort($all); while (count($all) > 14) unlink(array_shift($all)); }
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
// Everything that decides who someone is lives in this block. When the Nextcloud login takes over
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
function new_user_id(array $s, string $name): string {
    $base = trim(preg_replace('~[^a-z0-9]+~', '-', mb_strtolower($name)), '-') ?: 'player';
    if (preg_match('~^\d~', $base) || $base === DM_ID) $base = 'p-' . $base;
    $base = substr($base, 0, 34); $id = $base;
    for ($i = 2; isset($s['config']['users'][$id]); $i++) $id = "$base-$i";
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
// What of a visible entry a user gets to see. Uses only the role and can_see(), so it survives the Nextcloud switch:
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
// Free-form JSON (statblocks): plain values only, bounded size.
function clean_tree($v, int $depth = 0) {
    if (is_array($v)) {
        if ($depth > 4) return null;
        $o = [];
        foreach (array_slice($v, 0, 100, true) as $k => $x) $o[is_int($k) ? $k : clean_str($k, 60)] = clean_tree($x, $depth + 1);
        return $o;
    }
    if (is_bool($v) || is_int($v) || is_float($v) || $v === null) return $v;
    return clean_str($v, 20000);
}
function clean_str($v, int $max = 200000): string { return mb_substr(is_scalar($v) ? (string)$v : '', 0, $max); }
function clean_date($d): ?array {
    if (!is_array($d) || !isset($d['y'], $d['m'], $d['d'])) return null;
    return ['y'=>(int)$d['y'], 'm'=>(int)$d['m'], 'd'=>(int)$d['d']];
}

// ---- D&D Beyond (unofficial character-service; only works for characters set to Public) ----
function ddb_summary(string $idOrUrl): array {
    if (!preg_match('~(\d{4,})~', $idOrUrl, $m)) fail('Could not find a character ID in that link');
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
    $maxHp = $c['overrideHitPoints'] ?? (($c['baseHitPoints'] ?? 0) + $conMod * $level + ($c['bonusHitPoints'] ?? 0));
    return [
        'id' => $id, 'url' => "https://www.dndbeyond.com/characters/$id", 'fetchedAt' => date('c'),
        'campaignId' => isset($c['campaign']['id']) ? (string)$c['campaign']['id'] : null, 'campaignName' => $c['campaign']['name'] ?? null,
        'name' => $c['name'] ?? '', 'race' => $c['race']['fullName'] ?? '', 'classes' => implode(' / ', $classes), 'level' => $level,
        'background' => $c['background']['definition']['name'] ?? '', 'avatar' => $c['decorations']['avatarUrl'] ?? '',
        'maxHp' => $maxHp, 'currentHp' => $maxHp - ($c['removedHitPoints'] ?? 0), 'tempHp' => $c['temporaryHitPoints'] ?? 0,
        'xp' => $c['currentXp'] ?? 0, 'scores' => $scores,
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

// ---- router ----
migrate_legacy();
$in = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$action = $_GET['action'] ?? ($in['action'] ?? 'status');

if ($action === 'campaigns') {
    $list = [];
    foreach (CAMPAIGNS as $id => $c) {
        $st = read_store($id);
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
function need_dm(bool $isDm): void { if (!$isDm) fail('Only the DM can do that', 403); }
$visible = fn(array $items) => (object)array_map(fn($i) => present_item($i, $user), array_filter($items, fn($i) => can_see($i, $user)));
$players = fn(array $st) => array_values(array_map(fn($id, $u) => ['id' => (string)$id, 'name' => $u['name'], 'createdAt' => $u['createdAt'] ?? null],
    array_keys((array)($st['config']['users'] ?? [])), (array)($st['config']['users'] ?? [])));

switch ($action) {
    case 'load':
        out($meta + ['role' => $role, 'me' => $user, 'calendar' => $s['calendar'], 'items' => $visible((array)$s['items']),
                     'players' => $isDm ? $players($s) : null,
                     'ddbCampaign' => $s['config']['ddbCampaign'] ?? null, 'ddbParty' => $s['config']['ddbParty'] ?? null]);
    case 'export':
        // Everything the DM can see. Players' "only me" entries stay out; the server's daily backups still hold them.
        need_dm($isDm);
        header('Content-Disposition: attachment; filename="' . $cid . '-backup-' . date('Y-m-d') . '.json"');
        out(['campaign' => $s['config']['campaign'], 'calendar' => $s['calendar'], 'items' => $visible((array)$s['items'])]);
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
            $users = (array)($st['config']['users'] ?? []); unset($users[$pid]); $st['config']['users'] = $users;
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
            'fields' => array_map(fn($v) => is_array($v) ? $v : clean_str($v, 5000), array_slice((array)($it['fields'] ?? []), 0, 40, true)),
            'date' => clean_date($it['date'] ?? null), 'endDate' => clean_date($it['endDate'] ?? null),
            'ddb' => is_array($it['ddb'] ?? null) ? $it['ddb'] : null,
            'updatedBy' => $user['name'], 'updatedAt' => date('c'),
        ];
        // Who may see it. Players choose all / owner / owner_dm, the DM all / dm / owner.
        $want = in_array($it['access'] ?? '', ACCESS, true) ? $it['access'] : (!empty($it['dmOnly']) ? 'dm' : 'all');
        if ($isDm && $want === 'owner_dm') $want = 'owner';
        if (!$isDm && $want === 'dm') $want = 'owner_dm';
        $saved = mutate($cid, function (&$st) use ($clean, $isDm, $user, $want) {
            $items = (array)$st['items'];
            $old = $items[$clean['id']] ?? null;
            if ($old && !can_see($old, $user)) fail('You can\'t edit that entry', 403);
            $owner = $old ? ($old['owner'] ?? null) : $user['id'];
            // Only the owner changes who sees an entry; the DM may also for anything that isn't someone's private entry.
            $mayChange = !$old || ($owner !== null && $owner === $user['id']) || ($isDm && !is_private($old));
            $access = $mayChange ? $want : access_of($old);
            // Whoever makes an entry private owns it from then on (e.g. the DM hiding a shared entry for themselves).
            if ($mayChange && in_array($access, ['owner', 'owner_dm'], true)) $owner = $user['id'];
            $clean['owner'] = $owner; $clean['access'] = $access; $clean['dmOnly'] = $access === 'dm';
            $clean['createdAt'] = $old['createdAt'] ?? date('c');
            $clean['createdBy'] = $old['createdBy'] ?? $clean['updatedBy'];
            $clean['inv'] = $old['inv'] ?? [];
            $clean['coins'] = $old['coins'] ?? null;
            // statblock and journal notes only change through their own actions
            foreach (['statblock', 'statblockPublic', 'log'] as $k) if (isset($old[$k])) $clean[$k] = $old[$k];
            $items[$clean['id']] = $clean; $st['items'] = $items;
            return $clean;
        });
        out(['item' => present_item($saved, $user)]);
    case 'inv':
        // One small change to one inventory (or a move between two), done under the lock,
        // so people editing the same chest at the same time don't overwrite each other.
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
            if (array_key_exists('public', $in)) $it['statblockPublic'] = !empty($in['public']);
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
        $saved = mutate($cid, function (&$st) use ($id, $op, $nid, $data, $user, $isDm) {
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
                    if (array_key_exists('text', $data)) $n['text'] = $text();
                    if (array_key_exists('date', $data)) $n['date'] = clean_date($data['date']);
                    $mine = ($n['owner'] ?? null) === $user['id'];
                    if (array_key_exists('access', $data) && ($mine || ($isDm && !is_private($n)))) {
                        $n['access'] = wanted_access($data['access'], $isDm);
                        if (is_private($n)) $n['owner'] = $user['id'];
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
            unset($items[$id]); $st['items'] = $items;
        });
        out(['ok' => true]);
    case 'save_calendar':
        need_dm($isDm);
        $cal = $in['calendar'] ?? null;
        if (!is_array($cal) || empty($cal['months'])) fail('Bad calendar');
        $months = array_map(fn($m) => ['name'=>clean_str($m['name'] ?? '?', 60), 'days'=>max(1, min(400, (int)($m['days'] ?? 30))), 'festival'=>!empty($m['festival'])], array_slice($cal['months'], 0, 40));
        $c = mutate($cid, function (&$st) use ($cal, $months) {
            $st['calendar'] = ['name'=>clean_str($cal['name'] ?? 'Calendar', 100), 'yearSuffix'=>clean_str($cal['yearSuffix'] ?? '', 20),
                'weekLength'=>max(1, min(20, (int)($cal['weekLength'] ?? 7))), 'weekName'=>clean_str($cal['weekName'] ?? 'Week', 30),
                'months'=>$months, 'current'=>clean_date($cal['current'] ?? null) ?? $st['calendar']['current']];
            return $st['calendar'];
        });
        out(['calendar' => $c]);
    case 'set_date':
        need_dm($isDm);
        $d = clean_date($in['date'] ?? null) ?? fail('Bad date');
        $c = mutate($cid, function (&$st) use ($d) { $st['calendar']['current'] = $d; return $st['calendar']; });
        out(['calendar' => $c]);
    case 'set_campaign':
        need_dm($isDm);
        $name = trim(clean_str($in['name'] ?? '', 120)) ?: CAMPAIGNS[$cid]['name'];
        mutate($cid, function (&$st) use ($name) { $st['config']['campaign'] = $name; });
        out(['ok' => true]);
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
            if (!preg_match('~(\d{4,})~', $ref, $m)) fail('Could not find a campaign number in that link');
            $camp = ['id' => $m[1], 'name' => trim(clean_str($in['name'] ?? '', 120)) ?: null];
        }
        mutate($cid, function (&$st) use ($camp) { $st['config']['ddbCampaign'] = $camp; $st['config']['ddbParty'] = null; });
        out(['ddbCampaign' => $camp]);
    case 'ddb_fetch':
        out(['ddb' => ddb_summary(clean_str($in['ref'] ?? '', 300))]);
    default:
        fail('Unknown action', 404);
}
