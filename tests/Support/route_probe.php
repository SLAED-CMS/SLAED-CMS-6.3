<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

# CLI probe for the public and administrative routes of Node answered by the real index.php and admin.php over real HTTP
# It builds one disposable MariaDB database from the shipped table.sql, a scratch configuration that registers four types and a scratch upload root without guards
# It serves the tree with the built-in server and tests/Support/route_web.php as router; every exchange is a real request with its own cookies
# The report answers what each exchange returned and what the database, the cache and the files hold afterwards; nothing touches the site database or directories
# The second argument support runs the comments of Node and the private requests of the support type instead of the base routes
# Its child modes comments and ext boot the core on the same scratch configuration and database as one visitor and ask the comment subsystem and NodeSupport directly
# The argument sync runs the external materials with two types of the extension sync; its child mode syncext asks NodeSync with a scripted transport
# The argument event runs the events of one type of the extension event; its child mode eventext asks NodeEvent and the reader directly
# The argument integ runs the integrations - rating, favorites, poll, search, RSS, blocks and their settings - and its child integext the sitemap
# The argument guard runs the closed routes on the same integrations, and its child guardext asks the service for the right of polls
# The argument intact runs the integrity checks on the same integrations: point corrections, the block save and vote annulments
# The argument secure runs the public form on the same integrations: the upload right and limits, the write window, the captcha and the title in search
# The argument tree runs the document tree on docs switched to the tree, and its child treeext counts the statements of the tree read of one view
# The argument modes runs the display modes on five types; serve modes or serve event keeps a server with those types up until the file stop appears
# The argument seo runs the canonical routes, the head and the feeds, and its child seoext asks the core for the feeds
# The argument head runs the routes, the notices, the theme header and the header of a list with its counts
# The argument quick runs the quick edit of a comment over its two routes: methods, the header token, the closed forms, the codes and what each leaves in the row
# The argument files runs the files of the forum on the file route, the writers of a post that bind a name, the forum of no category and the unused filter of the upload browser
# The argument forum runs the topic page in both orders of posts, a moderator's save of a reply and a category closed to a guest
# The argument profile runs the four text fields of a profile: the save of the site and of the panel, the forms they return and the pages that print them
# The argument leave runs the files a row leaves behind: a refused save of the public form and of the panel, a replaced resource, a replaced avatar and a deleted member
# The argument journal runs the journals of the panel, the logins and OAuth: a passed token writes one line, a refused one none, and a login is written once
# The argument address runs the writers of the registry of addresses: every path given, moved and marked gone inside the write of its entity
# The argument parse runs the resolution of a path: the pages of the address table, the grammar, the cut and the keys of a path over those of the query
# The argument build runs the links the pages print on the registry, the statements of the lists and the warnings, and its child buildext asks the builder itself
# The argument entry runs the branch of the API of index.php beside the site and the panel: its JSON, the light core, its refusals, a ban and a lost database
# The argument router runs the core of the connector over three modules it writes for the run: the route, the guards in their order, the input, the envelope and the file
# The argument master runs the module master: its panel, master/check and master/file over its inbox/; its child masterext runs the two jobs of the master
# The argument blocks runs the zones of a type and of a page, the expired, lost, gone and free blocks, the free tag of a writer, the order, the term and the title of a save
# The argument mailing runs the form of a mailing and its launch in the panel: the draft, the edit, the launch and the campaigns that take neither
# The argument refuse runs the refusals: a contact message past its room, a number field of the settings forms and the status of the pages of setExit()
# The argument loose runs the loose ends of the live test: a journal page past the last, a legacy name in the file window, a forged moderation and forms of the panel
# The argument gate runs the closed site of a code newer than its step mark: every entry at 503, the light mode of the panel, its login and steps, then the notices and settings
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
error_reporting(E_ALL);
ini_set('display_errors', '0');
$rwork = str_replace('\\', '/', (string)($argv[1] ?? sys_get_temp_dir().'/slaed_node_route'));
if (in_array($argv[2] ?? '', ['view', 'comments', 'ext', 'syncext', 'eventext', 'integext', 'guardext', 'treeext', 'seoext', 'buildext', 'masterext', 'pageext', 'pubext',
    'restext'], true)) {
    $probework = $rwork.'/child';
    $rdirs = ['CONFIG_DIR' => 'config', 'BACKUP_DIR' => 'backup', 'CACHE_DIR' => 'cache', 'UPLOADS_DIR' => 'uploads', 'UPDATE_DIR' => 'update', 'LAYOUT_DIR' => 'layout',
        'SITEMAP_DIR' => 'sitemap'];
    foreach ($rdirs as $rkey => $rdir) {
        define($rkey, $rwork.'/'.$rdir);
    }
    require_once __DIR__.'/probe_boot.php';
    if (($argv[2] ?? '') === 'comments') setRouteChild((string)($argv[3] ?? ''));
    require_once BASE_DIR.'/core/system.php';
    $rchild = ['view' => 'getRouteViewData', 'comments' => 'getRouteCommentData', 'ext' => 'getRouteExtData', 'syncext' => 'getRouteSyncData', 'eventext' => 'getRouteEventData',
        'integext' => 'getRouteIntegData', 'guardext' => 'getRouteGuardData', 'treeext' => 'getRouteTreeData',
        'seoext' => 'getRouteSeoData', 'buildext' => 'getRouteBuildData', 'masterext' => 'getRouteMasterData', 'pageext' => 'getRoutePageData', 'pubext' => 'getRoutePublishData',
        'restext' => 'getRouteRestoreData'][$argv[2]];
    echo json_encode($rchild());
    exit;
}
if (!defined('BASE_DIR')) define('BASE_DIR', str_replace('\\', '/', dirname(__DIR__, 2)));
if (!defined('PUBLIC_DIR')) define('PUBLIC_DIR', BASE_DIR.'/public');

# The table prefix of the disposable database
const RPREF = 'probe';

# Remove one scratch tree
function deleteRouteTree(string $dir): void {
    if (is_link($dir) || is_file($dir)) {
        unlink($dir);
        return;
    }
    if (!is_dir($dir)) return;
    foreach (scandir($dir) ?: [] as $one) if ($one !== '.' && $one !== '..') deleteRouteTree($dir.'/'.$one);
    rmdir($dir);
}

# Write one scratch configuration source in the shape getConfig() reads
function setRouteFile(string $file, array $data): void {
    file_put_contents($file, "<?php\nreturn ".var_export($data, true).";\n");
}

# One connection to the database server, with a database selected when one is named
function getRoutePdo(string $name = ''): PDO {
    $dbc = (require BASE_DIR.'/config/db.php')['db'];
    $dsn = 'mysql:host='.$dbc['host'].($name === '' ? '' : ';dbname='.$name).';charset=utf8mb4';
    return new PDO($dsn, $dbc['uname'], $dbc['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

# Lift the installer splitter and the statement cleaner it calls out of core/admin.php
function addRouteSplitter(): void {
    $code = (string)file_get_contents(BASE_DIR.'/core/admin.php');
    foreach (['getSqlbatch', 'getSqlclean'] as $name) {
        if (function_exists($name)) continue;
        $from = strpos($code, 'function '.$name.'(');
        $to = ($from === false) ? false : strpos($code, "\n}\n", $from);
        if ($from === false || $to === false) throw new RuntimeException($name.'() is gone from core/admin.php');
        eval(substr($code, $from, $to - $from + 3));
    }
}

# Create the disposable database with the whole shipped schema; the site database can never be the one created
function addRouteBase(): array {
    $dbc = (require BASE_DIR.'/config/db.php')['db'];
    $name = 'slaed_route_'.bin2hex(random_bytes(4));
    if ($name === $dbc['name']) throw new RuntimeException('The disposable name collides with the site database');
    getRoutePdo()->exec('CREATE DATABASE `'.$name.'` DEFAULT CHARACTER SET utf8mb4 COLLATE '.$dbc['collate']);
    $pdo = getRoutePdo($name);
    addRouteSplitter();
    $sql = getSqlbatch((string)file_get_contents(BASE_DIR.'/storage/update/sql/table.sql'));
    if ($sql['error'] !== '') throw new RuntimeException('table.sql does not split');
    foreach ($sql['statements'] as $one) $pdo->exec(str_replace(['{prefix}', '{engine}', '{charset}', '{collate}'], [RPREF, 'InnoDB', 'utf8mb4', $dbc['collate']], $one));
    return [$pdo, $name];
}

# Drop the disposable database again
function deleteRouteBase(string $name): bool {
    if ($name === '' || !str_starts_with($name, 'slaed_route_')) return false;
    try {
        getRoutePdo()->exec('DROP DATABASE IF EXISTS `'.$name.'`');
        return true;
    } catch (Throwable) {
        return false;
    }
}

# One stored role of the assets section
function getRouteRole(string $title, string $mode, array $kinds, int $max, bool $link, bool $report, int $sort): array {
    return ['title' => $title, 'kinds' => $kinds, 'max' => $max, 'canlink' => $link, 'report' => $report, 'mode' => $mode, 'sort' => $sort];
}

# The switches of the features section with the named ones on
function getRouteFeatures(array $on): array {
    $out = [];
    foreach (['categories', 'comments', 'rating', 'favorites', 'poll', 'home', 'pinned', 'submit', 'moderation', 'schedule', 'related',
        'tree'] as $key) $out[$key] = in_array($key, $on, true);
    return $out;
}

# The scratch configuration: the sources of the stand with the disposable database, the address of the probe server, the page cache on, news as the start page
# It registers three types: news with categories, public submission under review and two roles, docs without submission, and the disabled off
function addRouteConfig(string $work, string $base, int $port): void {
    foreach (glob(BASE_DIR.'/config/*.php') ?: [] as $file) if (basename($file) !== 'local.php') copy($file, $work.'/config/'.basename($file));
    $data = require BASE_DIR.'/config/db.php';
    $data['db']['name'] = $base;
    $data['db']['prefix'] = RPREF;
    setRouteFile($work.'/config/db.php', $data);
    $data = require BASE_DIR.'/config/global.php';
    $data = array_replace($data, ['homeurl' => 'http://127.0.0.1:'.$port, 'cache' => '1', 'close' => '0', 'module' => 'news', 'multilingual' => '0']);
    setRouteFile($work.'/config/global.php', $data);
    $news = [
        'version' => 1,
        'list' => ['orders' => ['published', 'title', 'views'], 'limit' => 2, 'alpha' => true],
        'features' => getRouteFeatures(['categories', 'comments', 'submit', 'moderation', 'related']),
        'assets' => ['cover' => getRouteRole('Cover', 'image', ['image'], 1, false, false, 0), 'files' => getRouteRole('Files', 'download', [], 3, true, true, 1)],
    ];
    $help = ['version' => 1, 'list' => ['limit' => 20, 'show' => ['category', 'date']], 'view' => ['mode' => 'support'],
        'features' => getRouteFeatures(['categories', 'comments', 'submit']), 'workflow' => ['notify' => ['pending' => false, 'result' => false]], 'ext' => ['mail' => true]];
    $data = require BASE_DIR.'/config/node.php';
    $data['node']['types'] = ['docs' => ['version' => 1, 'features' => getRouteFeatures([])], 'help' => $help, 'news' => $news, 'off' => ['version' => 1,
        'features' => getRouteFeatures([])]];
    $data['node']['limits']['send'] = 0;
    setRouteFile($work.'/config/node.php', $data);
    $data = require BASE_DIR.'/config/comments.php';
    $data['comments'] = array_replace($data['comments'], ['send' => '0', 'anonpost' => '1', 'edit' => '600']);
    setRouteFile($work.'/config/comments.php', $data);
    $data = require BASE_DIR.'/config/uploads.php';
    $rate = require BASE_DIR.'/config/ratings.php';
    foreach (['news', 'docs', 'off', 'help'] as $name) {
        $data['uploads'][$name] = $data['uploads']['all'];
        $rate['ratings']['node.'.$name] = ['active' => '1', 'period' => '2592000', 'detail' => '1', 'guests' => '1'];
    }
    setRouteFile($work.'/config/uploads.php', $data);
    setRouteFile($work.'/config/ratings.php', $rate);
}

# The rows of the disposable database: a group, four accounts, five administrators, two categories of news and one of help, the four types, their materials and resources
# The account helper is a site account and the subscribed administrator of help at once; root and moder are subscribed as well, so a notice to a wrong reader shows up
function addRouteRows(PDO $pdo): void {
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'groups (id, name, intro, points, extra) VALUES (1, \'club\', \'\', 0, 1)');
    $pdo->exec('INSERT INTO '.$pre.'users (id, name, email, password, sig, block, warnings, field, grp, points, ip) VALUES'
        .' (2, \'anna\', \'anna@probe.test\', \'hash-anna\', \'\', \'\', \'\', \'\', 1, 0, \'127.0.0.1\'),'
        .' (3, \'boris\', \'boris@probe.test\', \'hash-boris\', \'\', \'\', \'\', \'\', 0, 0, \'127.0.0.1\'),'
        .' (4, \'clara\', \'clara@probe.test\', \'hash-clara\', \'\', \'\', \'\', \'\', 0, 0, \'127.0.0.1\'),'
        .' (5, \'helper\', \'helper@probe.test\', \'hash-helper\', \'\', \'\', \'\', \'\', 0, 0, \'127.0.0.1\')');
    $pdo->exec('INSERT INTO '.$pre.'admins (id, name, email, password, super, smail, modules, ip) VALUES'
        .' (1, \'root\', \'root@probe.test\', \'hash-root\', 1, 1, \'\', \'127.0.0.1\'),'
        .' (2, \'moder\', \'moder@probe.test\', \'hash-moder\', 0, 1, \'node-news\', \'127.0.0.1\'),'
        .' (3, \'boss\', \'boss@probe.test\', \'hash-boss\', 0, 0, \'node\', \'127.0.0.1\'),'
        .' (4, \'docsman\', \'docsman@probe.test\', \'hash-docsman\', 0, 0, \'node-docs\', \'127.0.0.1\'),'
        .' (5, \'helper\', \'helper@probe.test\', \'hash-helper\', 0, 1, \'node-help,comments\', \'127.0.0.1\')');
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, lang) VALUES (1, \'news\', \'Open\', \'\', \'0|0\', \'0|0\', \'1|0\', \'\'),'
        .' (2, \'news\', \'Members\', \'\', \'1|0\', \'1|0\', \'1|0\', \'\'), (3, \'help\', \'Desk\', \'\', \'1|0\', \'1|0\', \'1|0\', \'\')');
    $pdo->exec('INSERT INTO '.$pre.'node_types (id, name, title, intro, ext, active, sort, version) VALUES (1, \'news\', \'News\', \'\', \'\', 1, 10, 1),'
        .' (2, \'docs\', \'Docs\', \'\', \'\', 1, 20, 1), (3, \'off\', \'Off\', \'\', \'\', 0, 30, 1), (4, \'help\', \'Help\', \'\', \'support\', 1, 40, 1)');
    $rows = [
        101 => [1, 1, 2, 'Alpha', 2, '2026-01-01 10:00:00', 'Body with [attach=att-aaaaaaaaaa.png align=left title=att]'],
        102 => [1, 0, 2, 'Beta', 2, '2026-01-02 10:00:00', 'Body of beta'],
        103 => [1, 2, 3, 'Members', 2, '2026-01-03 10:00:00', 'Body of members'],
        104 => [1, 0, 2, 'Pending one', 1, null, 'Body of pending'],
        105 => [1, 0, 3, 'Gamma', 2, '2026-01-05 10:00:00', 'Body of gamma'],
        201 => [2, 0, 3, 'Doc one', 2, '2026-01-06 10:00:00', 'Body of doc'],
        301 => [3, 0, 3, 'Off one', 2, '2026-01-07 10:00:00', 'Body of off'],
    ];
    $st = $pdo->prepare('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (?, ?, ?, ?, \'\', \'127.0.0.1\', ?, ?, ?, \'\', ?, ?)');
    foreach ($rows as $id => [$tid, $cid, $uid, $title, $state, $pub, $body]) $st->execute([$id, $tid, $cid, $uid, $title, 'intro of '.$id, $body, $state, $pub]);
    $pdo->exec('INSERT INTO '.$pre.'node_assets (id, nid, kind, role, src, name, intro, mime, size, width, height, hits, sort) VALUES'
        .' (1, 101, \'image\', \'cover\', \'cover-cccccccccc.png\', \'cover.png\', \'\', \'image/png\', 70, 1, 1, 0, 0),'
        .' (2, 101, \'file\', \'files\', \'manual-dddddddddd.pdf\', \'manual.pdf\', \'\', \'application/pdf\', 2000, NULL, NULL, 0, 0),'
        .' (3, 101, \'file\', \'files\', \'https://example.com/tool\', \'Tool\', \'\', NULL, NULL, NULL, NULL, 0, 1)');
}

# The scratch upload root with the directory of every type and of the forum, and the files the texts point at; no folder carries a guard, the light path refuses the private ones
function addRouteFiles(string $work): void {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    mkdir($work.'/uploads/node', 0777, true);
    foreach (['news', 'docs', 'off', 'help'] as $name) {
        mkdir($work.'/uploads/node/'.$name.'/thumb', 0777, true);
    }
    foreach (['cover-cccccccccc.png', 'att-aaaaaaaaaa.png', 'other-bbbbbbbbbb.png', 'thumb/att-aaaaaaaaaa.png'] as $one) file_put_contents($work.'/uploads/node/news/'.$one, $png);
    mkdir($work.'/uploads/forum/thumb', 0777, true);
    $forum = ['fa-aaaaaaaaaa.png', 'fb-aaaaaaaaaa.png', 'fc-aaaaaaaaaa.png', 'fd-aaaaaaaaaa.png', 'fe-aaaaaaaaaa.png', 'free-aaaaaaaaaa.png', 'mine-aaaaaaaaaa-2.png',
        'other-bbbbbbbbbb-3.png', 'thumb/fa-aaaaaaaaaa.png'];
    foreach ($forum as $one) file_put_contents($work.'/uploads/forum/'.$one, $png);
    foreach (['account', 'profile', 'voting'] as $dir) mkdir($work.'/uploads/'.$dir.'/thumb', 0777, true);
    $owns = ['account' => ['pa-aaaaaaaaaa-3.png', 'pb-aaaaaaaaaa-3.png', 'mine-aaaaaaaaaa-2.png', 'other-bbbbbbbbbb-4.png', 'thumb/pa-aaaaaaaaaa-3.png'],
        'profile' => ['sig-aaaaaaaaaa-3.png', 'own-aaaaaaaaaa-2.png', 'other-bbbbbbbbbb-4.png', 'thumb/sig-aaaaaaaaaa-3.png', 'pc-aaaaaaaaaa-4.png', 'pd-aaaaaaaaaa-2.png',
            'blk-aaaaaaaaaa-3.png'],
        'voting' => ['va-aaaaaaaaaa-3.png', 'vb-aaaaaaaaaa-2.png', 'vc-aaaaaaaaaa-3.png', 'mine-aaaaaaaaaa-2.png', 'other-bbbbbbbbbb-4.png', 'thumb/va-aaaaaaaaaa-3.png']];
    foreach ($owns as $dir => $list) foreach ($list as $one) file_put_contents($work.'/uploads/'.$dir.'/'.$one, $png);
    file_put_contents($work.'/uploads/account/brandbook.pdf', '%PDF-1.4'.str_repeat('0123456789', 199).'%%');
    file_put_contents($work.'/uploads/node/news/manual-dddddddddd.pdf', '%PDF-1.4'.str_repeat('0123456789', 199).'%%');
    file_put_contents($work.'/upload.png', $png);
}

# Start the built-in server with the route router on a free port and wait until it answers
# OPcache revalidates on every request: the probe rewrites the scratch configuration between requests, and a file cached for two seconds more would serve the old values
function addRouteServer(string $work, int $port): mixed {
    $env = getenv() + ['SLAED_ROUTE_ROOT' => $work];
    $log = ['file', $work.'/server.log', 'a'];
    $cmd = [PHP_BINARY, '-d', 'opcache.revalidate_freq=0', '-S', '127.0.0.1:'.$port, '-t', PUBLIC_DIR, BASE_DIR.'/tests/Support/route_web.php'];
    $proc = proc_open($cmd, [1 => $log, 2 => $log], $pipes, BASE_DIR, $env);
    set_error_handler(static fn(): bool => true);
    for ($i = 0; $i < 50 && !($test = stream_socket_client('tcp://127.0.0.1:'.$port, $no, $err, 1)); $i++) usleep(100000);
    restore_error_handler();
    if (!$test) throw new RuntimeException('The route server did not start');
    fclose($test);
    return $proc;
}

# One free local port
function getRoutePort(): int {
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int)substr((string)strrchr((string)stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    return $port;
}

# One real exchange as one visitor with the cookies of that visitor: the status, the headers by lower-case name and the body; a 301 of a page on the site is followed once
function getRouteReply(string $who, string $method, string $path, array $post = [], array $head = [], bool $hop = true): array {
    global $rwork, $rport;
    $curl = curl_init('http://127.0.0.1:'.$rport.'/'.ltrim($path, '/'));
    $jar = $rwork.'/jar-'.($who === '' ? 'guest' : $who).'.txt';
    $send = array_merge(['X-Probe-Who: '.$who], $head);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_HTTPHEADER => $send, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD']);
    $multi = array_filter($post, fn($v) => $v instanceof CURLFile) !== [];
    if ($method === 'POST') curl_setopt($curl, CURLOPT_POSTFIELDS, $multi ? $post : http_build_query($post));
    $raw = (string)curl_exec($curl);
    $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $size = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $heads = [];
    foreach (explode("\r\n", substr($raw, 0, $size)) as $line) {
        if (str_contains($line, ':')) {
            [$key, $val] = explode(':', $line, 2);
            $heads[strtolower(trim($key))] = trim($val);
        }
    }
    unset($curl);
    $site = 'http://127.0.0.1:'.$rport.'/';
    $move = $heads['location'] ?? '';
    if ($hop && $code === 301 && str_starts_with($move, $site)) return getRouteReply($who, $method, substr($move, strlen($site)), $post, $head, false);
    return ['code' => $code, 'head' => $heads, 'body' => substr($raw, $size)];
}

# The hidden token of the first form of a page that carries the given mark, the value of an op field or any other text of that form
function getRouteToken(string $html, string $mark): string {
    preg_match_all('#<form\b.*?</form>#s', $html, $all);
    foreach ($all[0] as $form) {
        $flat = (string)preg_replace('/\s+/', ' ', $form);
        $good = preg_match('/^[a-z]+$/D', $mark) ? str_contains($flat, 'name="op" value="'.$mark.'"') : str_contains($flat, $mark);
        if ($good && preg_match('#name="token"\s+value="([a-f0-9]{64})"#', $form, $hit)) return $hit[1];
    }
    return '';
}

# The value of a named hidden field of a page
function getRouteField(string $html, string $name): string {
    return preg_match('#name="'.preg_quote($name, '#').'"\s+value="([^"]*)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
}

# One column of one material row
function getRouteCol(PDO $pdo, int $id, string $col): mixed {
    $val = $pdo->query('SELECT '.$col.' FROM '.RPREF.'_nodes WHERE id = '.$id)->fetchColumn();
    return ($val === false) ? null : $val;
}

# The hits of one resource
function getRouteHits(PDO $pdo, int $id): int {
    return (int)$pdo->query('SELECT hits FROM '.RPREF.'_node_assets WHERE id = '.$id)->fetchColumn();
}

# The deferred counter of a view runs after the answer; wait for it a bounded time
function getRouteViews(PDO $pdo, int $id, int $want): int {
    for ($i = 0; $i < 30; $i++) {
        $num = (int)getRouteCol($pdo, $id, 'views');
        if ($num >= $want) return $num;
        usleep(100000);
    }
    return (int)getRouteCol($pdo, $id, 'views');
}

# The public list: status, clean parameters, paging, the category rights, the start page, a live render and a forged context
function getRouteLists(PDO $pdo): array {
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $out = [];
    $one = getRouteReply('', 'GET', 'index.php?name=news');
    $out['list'] = [$one['code'], str_contains($one['body'], 'Gamma'), str_contains($one['body'], 'Beta'), str_contains($one['body'], 'Alpha'), str_contains($one['body'],
        'Members')];
    $out['canon'] = (bool)preg_match('#rel="canonical"\s+href="http://127\.0\.0\.1#', $one['body']);
    $out['nostore'] = str_contains((string)($one['head']['cache-control'] ?? ''), 'no-store');
    $pdo->exec('UPDATE '.RPREF.'_nodes SET title = \'Gamma changed\' WHERE id = 105');
    $out['hit'] = str_contains(getRouteReply('', 'GET', 'index.php?name=news')['body'], 'Gamma changed');
    $out['user'] = str_contains(getRouteReply('anna', 'GET', 'index.php?name=news')['body'], 'Gamma changed');
    $pdo->exec('UPDATE '.RPREF.'_nodes SET title = \'Gamma\' WHERE id = 105');
    $two = getRouteReply('', 'GET', 'index.php?name=news&page=2');
    $out['page'] = [$two['code'], str_contains($two['body'], 'Alpha'), $code('', 'index.php?name=news&page=3')];
    $post = getRouteReply('', 'POST', 'index.php?name=news');
    $put = getRouteReply('', 'PUT', 'index.php?name=news');
    $out['post'] = [$post['code'], $post['head']['location'] ?? '', $put['code'], $put['head']['allow'] ?? ''];
    $out['node'] = $code('', 'index.php?name=node');
    $out['bad'] = [$code('', 'index.php?name=news&cat=abc'), $code('', 'index.php?name=news&let=AB'), $code('', 'index.php?name=news&order=rating'),
        $code('', 'index.php?name=news&dir=up'), $code('', 'index.php?name=news&cat=99'), $code('', 'index.php?name=news&op=liste'), $code('', 'index.php?name=news&op=bogus')];
    $clean = getRouteReply('', 'GET', 'index.php?name=news&order=published&dir=desc');
    $out['clean'] = [$clean['code'], $clean['head']['location'] ?? ''];
    $sort = getRouteReply('', 'GET', 'index.php?name=news&order=title&dir=asc');
    $out['sort'] = [$sort['code'], str_contains($sort['body'], 'content="noindex, follow"'), $code('', 'index.php?name=news&let=A')];
    $file = $GLOBALS['rwork'].'/config/node.php';
    $keep = require $file;
    $node = $keep;
    $node['node']['types']['news']['list'] = ['orders' => ['title', 'views'], 'order' => 'title', 'dir' => 'asc'] + $node['node']['types']['news']['list'];
    setRouteFile($file, $node);
    if (is_file($GLOBALS['rwork'].'/config/local.php')) unlink($GLOBALS['rwork'].'/config/local.php');
    $out['published'] = [$code('', 'index.php?name=news&order=published&dir=desc'), $code('', 'index.php?name=news&order=rating')];
    setRouteFile($file, $keep);
    if (is_file($GLOBALS['rwork'].'/config/local.php')) unlink($GLOBALS['rwork'].'/config/local.php');
    $shut = getRouteReply('', 'GET', 'index.php?name=news&cat=2');
    $open = getRouteReply('anna', 'GET', 'index.php?name=news&cat=2');
    $out['cat'] = [$shut['code'], str_contains($shut['body'], 'Members'), $open['code'], str_contains($open['body'], '>Members<'), $code('', 'index.php?name=news&cat=1')];
    $out['off'] = [$code('', 'index.php?name=off'), $code('root', 'index.php?name=off'), $code('', 'index.php?name=off&super=1&mods=off&task=1&aid=1&manage=1')];
    $home = getRouteReply('', 'GET', '');
    $out['home'] = [$home['code'], str_contains($home['body'], 'Gamma')];
    return $out;
}

# One material: the route type, the rights, the views counted after the answer, never for HEAD, and the controlled address of its attachment
function getRouteViewRuns(PDO $pdo): array {
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $one = getRouteReply('', 'GET', 'index.php?name=news&op=view&id=101');
    $out = ['view' => [$one['code'], str_contains($one['body'], '<h1 class="sl-pane-title">Alpha</h1>'),
        str_contains($one['body'], 'go=file&amp;own=node&amp;id=101&amp;key=att-aaaaaaaaaa.png'), str_contains($one['body'], '/news/asset/2'),
        str_contains($one['body'], 'uploads/node/news/')]];
    $out['views'] = getRouteViews($pdo, 101, 1);
    getRouteReply('', 'HEAD', 'index.php?name=news&op=view&id=101');
    usleep(500000);
    $out['head'] = (int)getRouteCol($pdo, 101, 'views');
    $ogimg = fn(string $html): string => preg_match('#property="og:image"\s+content="([^"]*)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $pdo->exec('INSERT INTO '.RPREF.'_node_assets (id, nid, kind, role, src, name, intro, hits, sort)'
        .' VALUES (40, 102, \'image\', \'cover\', \'https://cdn.example.com/p.png\', \'\', \'\', 0, 0)');
    $out['cover'] = [$ogimg($one['body']), $ogimg(getRouteReply('', 'GET', 'index.php?name=news&op=view&id=102')['body'])];
    $pdo->exec('DELETE FROM '.RPREF.'_node_assets WHERE id = 40');
    $out['rights'] = [$code('', 'index.php?name=news&op=view&id=103'), $code('anna', 'index.php?name=news&op=view&id=103'), $code('', 'index.php?name=news&op=view&id=104'),
        $code('moder', 'index.php?name=news&op=view&id=104'), $code('docsman', 'index.php?name=news&op=view&id=104'), $code('', 'index.php?name=news&op=view&id=201'),
        $code('', 'index.php?name=news&op=view&id=0'), $code('', 'index.php?name=news&op=view&id=abc')];
    return $out;
}

# The editor attachment of a stored material on the file route: its own name only, the thumb, and every crafted key or parameter refused with the same not found
function getRouteAttach(): array {
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $own = 'index.php?go=file&own=node&id=101&key=att-aaaaaaaaaa.png';
    $one = getRouteReply('', 'GET', $own);
    $head = getRouteReply('', 'HEAD', $own);
    return [
        'file' => [$one['code'], $one['head']['content-type'] ?? '', $one['head']['cache-control'] ?? '', strlen($one['body'])],
        'head' => [$head['code'], strlen($head['body'])],
        'thumb' => $code('', $own.'&thumb=1'),
        'refused' => [
            $code('', 'index.php?go=file&own=node&id=101&key=other-bbbbbbbbbb.png'), $code('', 'index.php?go=file&own=node&id=101&key=att-aaaaaaaaaa.png%00.php'),
            $code('', $own.'&foo=1'), $code('', $own.'&preview=1'), $code('', $own.'&thumb=2'), $code('', 'index.php?go=file&own=node&id=103&key=att-aaaaaaaaaa.png'),
            $code('', 'index.php?go=file&own=forum&id=101&key=att-aaaaaaaaaa.png'), $code('', 'index.php?go=file&own=node&name=news&key=att-aaaaaaaaaa.png&preview=1'),
            $code('', $own.'&%6Bey=att-aaaaaaaaaa.png'), $code('', 'index.php?go=file&own=node&id=101&id=101&key=att-aaaaaaaaaa.png'), $code('', $own.'&amp;thumb=1'),
            $code('', $own.'&utm_source=x'), $code('', 'index.php?go=file&own=node&id=01&key=att-aaaaaaaaaa.png'), $code('', $own.'&=x'),
            $code('', 'index.php?go=file&own=node&name=news&id=101&key=att-aaaaaaaaaa.png'), $code('', 'index.php?go=file&own=node&key=att-aaaaaaaaaa.png&preview=1'),
            $code('', 'index.php?go=file&own=forum&name=news&key=att-aaaaaaaaaa.png&preview=1'), $code('', 'index.php?go=file&own=public&id=101&key=att-aaaaaaaaaa.png'),
            $code('', 'index.php?go=file&own=zz&id=101&key=att-aaaaaaaaaa.png'), $code('', 'index.php?go=file&id=101&key=att-aaaaaaaaaa.png'),
        ],
        'coded' => $code('', 'index.php?go=file&own=%6E%6F%64%65&id=101&%6Bey=att-aaaaaaaaaa.png'),
        'post' => $code('', $own, 'POST'),
        'retired' => $code('', 'index.php?name=news&op=attach&id=101&key=att-aaaaaaaaaa.png'),
        'direct' => $code('', 'uploads/node/news/att-aaaaaaaaaa.png'),
        'climb' => str_contains(getRouteReply('', 'GET', 'index.php?go=file&own=node&id=101&key=..%2Fconfig%2Fdb.php')['body'], "'pass'"),
    ];
}

# The structured resources: an image shown without counting, a download counted before a whole body or a range from zero only, an external visit counted before its redirect
# An external image address is shown by its page itself, with no redirect at all
function getRouteAssets(PDO $pdo): array {
    $img = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=1');
    $out = ['image' => [$img['code'], $img['head']['content-type'] ?? '', getRouteHits($pdo, 1)]];
    $get = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=2');
    $out['download'] = [$get['code'], $get['head']['content-type'] ?? '', $get['head']['content-disposition'] ?? '', strlen($get['body']), getRouteHits($pdo, 2)];
    getRouteReply('', 'HEAD', 'index.php?name=news&op=asset&id=2');
    $out['head'] = getRouteHits($pdo, 2);
    $zero = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=2', [], ['Range: bytes=0-9']);
    $mid = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=2', [], ['Range: bytes=10-19']);
    $out['range'] = [$zero['code'], $mid['code'], strlen($mid['body']), getRouteHits($pdo, 2)];
    $bad = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=2', [], ['Range: bytes=9999-']);
    $out['unmet'] = [$bad['code'], getRouteHits($pdo, 2)];
    $link = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=3');
    $out['link'] = [$link['code'], $link['head']['location'] ?? '', getRouteHits($pdo, 3)];
    $pdo->exec('INSERT INTO '.RPREF.'_node_assets (id, nid, kind, role, src, name, intro, hits, sort) VALUES (4, 101, \'image\', \'cover\', \'https://example.com/p.png\','
        .' \'\', \'\', 0, 1)');
    $shown = getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=4');
    $out['shown'] = [$shown['code'], $shown['head']['location'] ?? '', getRouteHits($pdo, 4)];
    $pdo->exec('DELETE FROM '.RPREF.'_node_assets WHERE id = 4');
    $out['foreign'] = [getRouteReply('', 'GET', 'index.php?name=docs&op=asset&id=2')['code'], getRouteReply('', 'GET', 'index.php?name=news&op=asset&id=99')['code']];
    $out['direct'] = getRouteReply('', 'GET', 'uploads/node/news/manual-dddddddddd.pdf')['code'];
    return $out;
}

# The report of a resource: POST with the token of the page, stored once for a guest, and a second report of the same visitor within a minute refused
function getRouteReports(PDO $pdo): array {
    $page = getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=101');
    $tok = getRouteToken($page['body'], '/report/');
    $out = ['get' => getRouteReply('boris', 'GET', 'index.php?name=news&op=report&id=2')['code']];
    $out['token'] = getRouteReply('boris', 'POST', 'index.php?name=news&op=report&id=2', ['refer' => '1'])['code'];
    $one = getRouteReply('boris', 'POST', 'index.php?name=news&op=report&id=2', ['token' => $tok, 'refer' => '1']);
    $row = $pdo->query('SELECT reported IS NOT NULL AS open, ruid FROM '.RPREF.'_node_assets WHERE id = 2')->fetch(PDO::FETCH_ASSOC);
    $out['sent'] = [$one['code'], (int)$row['open'], (int)$row['ruid']];
    $out['back'] = $one['head']['location'] ?? '';
    $two = getRouteReply('boris', 'POST', 'index.php?name=news&op=report&id=2', ['token' => $tok, 'refer' => '1']);
    $out['again'] = [$two['code'], ($two['head']['retry-after'] ?? '') !== ''];
    $out['image'] = getRouteReply('clara', 'POST', 'index.php?name=news&op=report&id=1', ['token' => getRouteToken(getRouteReply('clara', 'GET',
        'index.php?name=news&op=view&id=101')['body'], '/report/')])['code'];
    return $out;
}

# The public form: the workflow decides who may open it, a preview writes nothing, a submission needs its token and lands pending with its author
function getRouteForm(PDO $pdo): array {
    $count = fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_nodes')->fetchColumn();
    $out = ['guest' => getRouteReply('', 'GET', 'index.php?name=news&op=add')['code'], 'docs' => getRouteReply('anna', 'GET', 'index.php?name=docs&op=add')['code']];
    $form = getRouteReply('anna', 'GET', 'index.php?name=news&op=add');
    $tok = getRouteToken($form['body'], 'name="action"');
    $out['form'] = [$form['code'], $tok !== '', str_contains($form['body'], 'name="intro"'), str_contains($form['body'], 'data-sl-repeat')];
    $file = $GLOBALS['rwork'].'/config/node.php';
    $keep = require $file;
    $node = $keep;
    $node['node']['types']['news']['features']['moderation'] = false;
    setRouteFile($file, $node);
    if (is_file($GLOBALS['rwork'].'/config/local.php')) unlink($GLOBALS['rwork'].'/config/local.php');
    $open = getRouteReply('anna', 'GET', 'index.php?name=news&op=add')['body'];
    setRouteFile($file, $keep);
    if (is_file($GLOBALS['rwork'].'/config/local.php')) unlink($GLOBALS['rwork'].'/config/local.php');
    $out['link'] = [str_contains($form['body'], 'name="aurl'), str_contains($open, 'name="aurl'), str_contains($open, 'name="apath')];
    $base = ['title' => 'Probe submission', 'intro' => 'Intro of the submission', 'body' => 'Body of the submission', 'cid' => '1'];
    $was = $count();
    $prev = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', $base + ['action' => 'preview', 'token' => $tok]);
    $out['preview'] = [$prev['code'], str_contains($prev['body'], 'Intro of the submission'), $count() - $was];
    $out['notoken'] = [getRouteReply('anna', 'POST', 'index.php?name=news&op=add', $base + ['action' => 'submit'])['code'], $count() - $was];
    $out['badact'] = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', $base + ['action' => 'publish', 'token' => $tok])['code'];
    $done = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', $base + ['action' => 'submit', 'token' => $tok]);
    $row = $pdo->query('SELECT status, uid, cid FROM '.RPREF.'_nodes WHERE title = \'Probe submission\'')->fetch(PDO::FETCH_ASSOC) ?: [];
    $out['submit'] = [$done['code'], $done['head']['location'] ?? '', $count() - $was, array_map('intval', $row)];
    $bad = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', ['title' => '', 'action' => 'submit', 'token' => $tok]);
    $out['invalid'] = [$bad['code'], $count() - $was];
    $file = new CURLFile($GLOBALS['rwork'].'/upload.png', 'image/png', 'upload.png');
    $multi = ['title' => 'With cover', 'intro' => '', 'body' => '', 'action' => 'preview', 'token' => $tok, 'asset[0][role]' => 'cover', 'asset[0][id]' => '',
        'asset[0][title]' => 'My cover', 'afile0' => $file];
    $prev = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', $multi);
    $key = preg_match('#go=file&amp;own=node&amp;name=news&amp;key=([A-Za-z0-9_.-]+)&amp;preview=1#', $prev['body'], $hit) ? $hit[1] : '';
    $path = 'index.php?go=file&own=node&name=news&key='.$key.'&preview=1';
    $mine = getRouteReply('anna', 'GET', $path);
    $out['upload'] = [$prev['code'], $key !== '', str_contains($key, '-2.'), is_file($GLOBALS['rwork'].'/uploads/node/news/'.$key), $mine['code'],
        $mine['head']['cache-control'] ?? '', getRouteReply('boris', 'GET', $path)['code'], getRouteReply('', 'GET', $path)['code'], getRouteReply('moder', 'GET', $path)['code'],
        $count() - $was];
    $sub = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', ['title' => 'With cover', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $tok,
        'asset' => [['role' => 'cover', 'id' => '', 'title' => 'My cover']], 'apath0' => $key]);
    $row = $pdo->query('SELECT a.src, a.kind, a.mime FROM '.RPREF.'_node_assets AS a INNER JOIN '.RPREF.'_nodes AS n ON n.id = a.nid'
        .' WHERE n.title = \'With cover\'')->fetch(PDO::FETCH_ASSOC);
    $out['bound'] = [$sub['code'], $row ? array_values($row) : []];
    $steal = getRouteReply('boris', 'POST', 'index.php?name=news&op=add', ['title' => 'Stolen', 'intro' => '', 'body' => '[attach='.$key.' align=left title=x]',
        'action' => 'submit',
        'token' => getRouteToken(getRouteReply('boris', 'GET', 'index.php?name=news&op=add')['body'], 'name="action"')]);
    $out['steal'] = [$steal['code'], (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_nodes WHERE title = \'Stolen\'')->fetchColumn()];
    return $out;
}

# The administrative entry: who passes the gate, who sees which screen, the state move with its notice, the conflict of two editors and the deletion
function getRouteAdmin(PDO $pdo): array {
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $out = [];
    $list = getRouteReply('root', 'GET', 'admin.php?name=node&status=1');
    $more = getRouteReply('root', 'GET', 'admin.php?name=node&status=1&num=2');
    $out['queue'] = [$list['code'], str_contains($list['body'], 'Probe submission'), str_contains($list['body'].$more['body'], 'Pending one')];
    $out['gate'] = [
        'moder' => [$code('moder', 'admin.php?name=node'), $code('moder', 'admin.php?name=node&op=types'), $code('moder', 'admin.php?name=node&op=edit&id=101'),
            $code('moder', 'admin.php?name=node&op=edit&id=201')],
        'boss' => [$code('boss', 'admin.php?name=node'), $code('boss', 'admin.php?name=node&op=types'), $code('boss', 'admin.php?name=node&op=edit&id=101')],
        'docsman' => [$code('docsman', 'admin.php?name=node'), $code('docsman', 'admin.php?name=node&op=edit&id=201'), $code('docsman', 'admin.php?name=node&op=edit&id=101')],
        'user' => str_contains(getRouteReply('clara', 'GET', 'admin.php?name=node')['body'], 'name="pwd"'),
        'bogus' => $code('root', 'admin.php?name=node&op=bogus'),
        'getmove' => $code('root', 'admin.php?name=node&op=status&id=104'),
        'info' => [$code('root', 'admin.php?name=node&op=info'), $code('moder', 'admin.php?name=node&op=info')],
        'queue' => [$code('moder', 'admin.php?name=node&type=docs'), str_contains(getRouteReply('moder', 'GET', 'admin.php?name=node')['body'], 'value="docs"'),
            str_contains(getRouteReply('root', 'GET', 'admin.php?name=node')['body'], 'value="docs"')],
    ];
    $page = getRouteReply('moder', 'GET', 'admin.php?name=node&status=1');
    $tok = getRouteToken($page['body'], 'status');
    $mails = (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_mail')->fetchColumn();
    $move = getRouteReply('moder', 'POST', 'admin.php', ['name' => 'node', 'op' => 'status', 'id' => '104', 'type' => 'news', 'status' => '2', 'version' => '1', 'token' => $tok]);
    $mail = $pdo->query('SELECT email, kind FROM '.RPREF.'_mail ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $out['move'] = [$move['code'], (int)getRouteCol($pdo, 104, 'status'), (int)getRouteCol($pdo, 104, 'version'),
        (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_mail')->fetchColumn() - $mails, $mail['email'] ?? '', $mail['kind'] ?? ''];
    $stale = getRouteReply('moder', 'POST', 'admin.php', ['name' => 'node', 'op' => 'status', 'id' => '104', 'type' => 'news', 'status' => '3', 'version' => '1', 'token' => $tok]);
    $out['stale'] = [$stale['code'], (int)getRouteCol($pdo, 104, 'status')];
    $one = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id=102&type=news');
    $tok = getRouteToken($one['body'], 'edit');
    $ver = getRouteField($one['body'], 'version');
    $form = ['name' => 'node', 'op' => 'edit', 'id' => '102', 'type' => 'news', 'token' => $tok, 'version' => $ver, 'action' => 'save', 'intro' => 'intro of 102',
        'body' => 'Body of beta'];
    $first = getRouteReply('root', 'POST', 'admin.php', $form + ['title' => 'Beta first']);
    $second = getRouteReply('boss', 'GET', 'admin.php?name=node&op=edit&id=102');
    $clash = getRouteReply('root', 'POST', 'admin.php', $form + ['title' => 'Beta second']);
    $out['clash'] = [$first['code'], $clash['code'], (string)getRouteCol($pdo, 102, 'title'), str_contains($clash['body'], 'value="keep"'), str_contains($clash['body'],
        'Beta second'),
        getRouteField($clash['body'], 'version'), $second['code']];
    $keep = getRouteReply('root', 'POST', 'admin.php', array_replace($form, ['action' => 'keep', 'title' => 'Beta second']));
    $now = getRouteField($keep['body'], 'version');
    $out['keep'] = [$keep['code'], $now, (string)getRouteCol($pdo, 102, 'title'), str_contains($keep['body'], 'Beta second')];
    $last = getRouteReply('root', 'POST', 'admin.php', array_replace($form, ['version' => $now, 'title' => 'Beta second']));
    $out['save'] = [$last['code'], (string)getRouteCol($pdo, 102, 'title'), (int)getRouteCol($pdo, 102, 'version')];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node');
    $tok = getRouteToken($page['body'], 'delete');
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'delete', 'id' => ['105'], 'type' => 'news', 'version' => '1', 'token' => $tok]);
    $out['delete'] = [$gone['code'], getRouteCol($pdo, 105, 'id')];
    return $out;
}

# The type screens of the manager: create, export, import under a new name, the limits and the deletion; switching a type off closes its public list
# A limit save that cannot write its source answers 500, and one refused by an unfinished operation of the journal answers 409; neither changes the stored limits
# The source is made unwritable by a directory in the place of its temporary file, and the one warning that failure is expected to leave is taken out of the PHP log
function getRouteTypes(PDO $pdo, string $work): array {
    $has = fn(string $name): int => (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_node_types WHERE name = '.$pdo->quote($name))->fetchColumn();
    $form = getRouteReply('boss', 'GET', 'admin.php?name=node&op=type');
    $tok = getRouteToken($form['body'], 'type');
    $post = ['name' => 'node', 'op' => 'type', 'token' => $tok, 'tname' => 'temp', 'title' => 'Temp', 'intro' => '', 'ext' => '', 'sort' => '5', 'orders' => ['published'],
        'order' => 'published', 'dir' => 'desc', 'limit' => '10', 'show' => ['date'], 'mode' => 'default', 'access' => ['1|0'], 'notify_pending' => '1', 'seo' => 'website'];
    $made = getRouteReply('boss', 'POST', 'admin.php', $post);
    $out = ['create' => [$made['code'], $has('temp'), (int)$pdo->query('SELECT active FROM '.RPREF.'_node_types WHERE name = \'temp\'')->fetchColumn(),
        is_dir($work.'/uploads/node/temp')]];
    $out['twice'] = [getRouteReply('boss', 'POST', 'admin.php', $post)['code'], $has('temp')];
    $roles = ['role' => [['name' => 'shot', 'title' => 'Shot', 'mode' => 'image', 'max' => '1', 'report' => '1', 'active' => '1'],
        ['name' => 'pack', 'title' => 'Pack', 'mode' => 'download', 'max' => '1', 'report' => '1', 'active' => '1']]];
    $rolled = getRouteReply('boss', 'POST', 'admin.php', array_replace($post, ['tname' => 'rolled'], $roles))['code'];
    $cfg = require $work.'/config/node.php';
    $set = $cfg['node']['types']['rolled']['assets'] ?? [];
    $out['roles'] = [$rolled, $set['shot']['report'] ?? false, $set['pack']['report'] ?? false, str_contains($form['body'], 'sl-role-report'),
        str_contains($form['body'], '<option value="article"')];
    $out['mode'] = [getRouteReply('boss', 'POST', 'admin.php', array_replace($post, ['tname' => 'badmode', 'mode' => 'gallery']))['code'], $has('badmode'),
        getRouteReply('boss', 'POST', 'admin.php', array_replace($post, ['tname' => 'supmode', 'mode' => 'support']))['code'], $has('supmode')];
    $json = getRouteReply('boss', 'GET', 'admin.php?name=node&op=export&type=temp');
    $out['export'] = [$json['code'], $json['head']['content-type'] ?? '', $json['head']['content-disposition'] ?? '', (json_decode($json['body'], true)['format'] ?? '')];
    $page = getRouteReply('boss', 'GET', 'admin.php?name=node&op=clone&type=temp');
    $copy = getRouteReply('boss', 'POST', 'admin.php', ['name' => 'node', 'op' => 'clone', 'type' => 'temp', 'tname' => 'copy', 'token' => getRouteToken($page['body'], 'clone')]);
    $out['clone'] = [$copy['code'], $has('copy')];
    $page = getRouteReply('boss', 'GET', 'admin.php?name=node&op=config');
    $tok = getRouteToken($page['body'], 'config');
    $low = getRouteReply('boss', 'POST', 'admin.php', ['name' => 'node', 'op' => 'config', 'token' => $tok, 'maxassets' => '100', 'maxlist' => '1', 'syncbatch' => '500',
        'send' => '0', 'edit' => '600']);
    $cfg = require $work.'/config/node.php';
    $out['limits'] = [$low['code'], $cfg['node']['limits']['maxlist']];
    $few = getRouteReply('boss', 'POST', 'admin.php', ['name' => 'node', 'op' => 'config', 'token' => $tok, 'maxassets' => '1', 'maxlist' => '100', 'syncbatch' => '500',
        'send' => '0', 'edit' => '600']);
    $cfg = require $work.'/config/node.php';
    $out['limits'][] = $few['code'];
    $out['limits'][] = $cfg['node']['limits']['maxassets'];
    $wide = ['name' => 'node', 'op' => 'config', 'token' => $tok, 'maxassets' => '100', 'maxlist' => '150', 'syncbatch' => '500', 'send' => '0', 'edit' => '600'];
    $out['limits'][] = getRouteReply('boss', 'POST', 'admin.php', $wide)['code'];
    $cfg = require $work.'/config/node.php';
    $out['limits'][] = $cfg['node']['limits']['maxlist'];
    $out['send'] = [getRouteReply('boss', 'POST', 'admin.php', array_replace($wide, ['send' => '-5']))['code'], getRouteReply('boss', 'POST', 'admin.php',
        array_diff_key($wide, ['send' => '']))['code'], $cfg['node']['limits']['send'], (require $work.'/config/node.php')['node']['limits']['send']];
    mkdir($work.'/config/node.php.tmp');
    $out['limits'][] = getRouteReply('boss', 'POST', 'admin.php', array_replace($wide, ['maxassets' => '90']))['code'];
    rmdir($work.'/config/node.php.tmp');
    $plog = $work.'/logs/error_php.log';
    if (is_file($plog)) file_put_contents($plog, implode('', array_filter(file($plog) ?: [], fn($v) => !str_contains($v, 'config/node.php.tmp'))));
    if (!is_dir($work.'/backup/config')) mkdir($work.'/backup/config', 0777, true);
    file_put_contents($work.'/backup/config/marker.json', '{}');
    $out['limits'][] = getRouteReply('boss', 'POST', 'admin.php', array_replace($wide, ['maxassets' => '90']))['code'];
    unlink($work.'/backup/config/marker.json');
    $cfg = require $work.'/config/node.php';
    $out['limits'][] = $cfg['node']['limits']['maxassets'];
    $page = getRouteReply('boss', 'GET', 'admin.php?name=node&op=types');
    $del = ['name' => 'node', 'op' => 'typedelete', 'type' => 'copy', 'version' => '1', 'token' => getRouteToken($page['body'], 'typedelete')];
    $out['delete'] = [getRouteReply('boss', 'POST', 'admin.php', $del)['code'], $has('copy'), getRouteReply('moder', 'POST', 'admin.php', array_replace($del,
        ['type' => 'temp']))['code'], $has('temp')];
    $off = ['name' => 'node', 'op' => 'typestatus', 'type' => 'docs', 'active' => '0', 'version' => '1', 'token' => getRouteToken($page['body'], 'typestatus')];
    $out['off'] = [getRouteReply('boss', 'POST', 'admin.php', $off)['code'], getRouteReply('', 'GET', 'index.php?name=docs')['code'], getRouteReply('docsman', 'GET',
        'index.php?name=docs')['code']];
    return $out;
}

# The data contract of the view preparer on the materials of the probe, read in a child process that boots the core on the scratch configuration and database
# Every mode answers exactly the keys of docs/NODE.md (NodeView keys); a target answers them empty; the resources carry no source, report or reporter; foreign pairs are refused
function getRouteViewData(): array {
    global $db, $prs, $fld;
    $keys = ['id', 'type', 'mode', 'href', 'title', 'intro', 'intro_html', 'body_html', 'author', 'ahref', 'ctitle', 'chref', 'date', 'date_iso', 'mtime_iso', 'views', 'comnum',
        'rating', 'ratings', 'fields', 'assets'];
    $item = ['id', 'kind', 'role', 'href', 'rhref', 'name', 'title', 'intro', 'mime', 'size', 'stext', 'width', 'height', 'duration', 'hits', 'islink'];
    $ctx = new NodeContext(0, [], 0, [], false, false, '127.0.0.1', '');
    $query = new NodeQuery($db, $ctx, $fld);
    $news = $query->getNodeType('news');
    $docs = $query->getNodeType('docs');
    $node = $query->getNode(101, $news);
    $tgt = $query->getNodeTarget('news', 102);
    $view = new NodeView($prs, $fld);
    $out = ['keys' => [], 'refused' => []];
    foreach (['list', 'view', 'card'] as $mode) $out['keys'][$mode] = array_keys($view->getNodeView($news, $node, $mode)) === $keys;
    $out['keys']['tcard'] = array_keys($view->getNodeView($news, $tgt, 'card')) === $keys;
    $full = $view->getNodeView($news, $node, 'view');
    $light = $view->getNodeView($news, $tgt, 'card');
    $out['full'] = ['href' => $full['href'], 'title' => $full['title'], 'intro' => $full['intro'], 'body' => str_contains($full['body_html'], 'go=file&amp;own=node&amp;id=101'),
        'chref' => $full['chref'], 'ctitle' => $full['ctitle'], 'author' => $full['author'], 'ahref' => $full['ahref'], 'date' => $full['date'] !== '',
            'iso' => $full['date_iso'] !== '',
        'rating' => $full['rating'], 'roles' => array_keys($full['assets'])];
    $one = $full['assets']['files'][0] ?? [];
    $out['asset'] = ['keys' => array_keys($one) === $item, 'href' => $one['href'] ?? '', 'rhref' => $one['rhref'] ?? '', 'src' => str_contains(json_encode($full),
        'manual-dddddddddd'),
        'link' => $full['assets']['files'][1]['islink'] ?? null, 'cover' => $full['assets']['cover'][0]['href'] ?? ''];
    $out['light'] = ['title' => $light['title'], 'intro' => $light['intro'], 'body' => $light['body_html'], 'views' => $light['views'], 'fields' => $light['fields'],
        'assets' => $light['assets']];
    $out['list'] = $view->getNodeView($news, $node, 'list')['body_html'];
    $pairs = [[$news, $node, 'block'], [$news, $tgt, 'view'], [$news, $node, 'print'], [$docs, $node, 'view'], [$docs, $tgt, 'card'], [$news, $tgt, 'block'],
        [$news, $tgt, 'search']];
    foreach ($pairs as $i => [$type, $obj, $mode]) {
        try {
            $view->getNodeView($type, $obj, $mode);
            $out['refused'][$i] = 'ok';
        } catch (NodeException $err) {
            $out['refused'][$i] = $err->getCode();
        }
    }
    $rate = new Node(9, $news->id, 0, 0, '', null, 'T', 'I', null, null, 0, false, CommentMode::Disabled, false, 0, 0, 13, 3, NodeStatus::Published, 1, '', '', null, null, null,
        null, null, null, null);
    $out['average'] = [$view->getNodeView($news, $rate, 'card')['rating'], $full['rating']];
    $text = fn(string $intro): array => $view->getNodeView($news, new Node(8, $news->id, 0, 0, '', null, 'T', $intro, null, null, 0, false, CommentMode::Disabled, false, 0, 0, 0,
        0, NodeStatus::Published, 1, '', '', null, null, null, null, null, null, null), 'card');
    $mixed = $text('<b>x</b> [usehtml]<i>y</i><script>z()</script>[/usehtml] Plain');
    $out['trusted'] = [str_contains($text('<b>x</b>')['intro_html'], '<b>'), str_contains($mixed['intro_html'], '<b>x'), str_contains($mixed['intro_html'], '<i>y</i>'),
        str_contains($mixed['intro'], 'z()'), str_contains($mixed['intro'], 'Plain')];
    return $out;
}

# Stand in for one visitor of a child process before the core boots: the account cookie and the administrator session of the seeded accounts
function setRouteChild(string $who): void {
    $glob = require CONFIG_DIR.'/global.php';
    $users = ['anna' => '2:anna:hash-anna', 'boris' => '3:boris:hash-boris', 'helper' => '5:helper:hash-helper',
        'mailer' => '16:mailer:$2y$12$OmJ8Kb9NGj277ClzEh3gyuNwmPjLIXTkRED.be/AiSCwbyyuFvd.q'];
    $admins = ['root' => '1:root:hash-root', 'docsman' => '4:docsman:hash-docsman', 'helper' => '5:helper:hash-helper'];
    if (isset($users[$who])) $_COOKIE[$glob['user_c'].'-account'] = getProbeAccount($users[$who]);
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($admins[$who])) [$_SESSION[$glob['admin_c']], $_SESSION[$glob['admin_c'].'-time']] = [base64_encode($admins[$who]), time()];
}

# The comment reads of one visitor in a child process: the moderation list and its module selector, and the profile feed of anna
function getRouteCommentData(): array {
    global $com;
    $ids = fn(array $rows): array => array_map(fn($v) => $v['modul'].':'.$v['cid'], $rows);
    return [
        'admin' => array_values(array_unique($ids($com->getAdminList(CommentStatus::Published, '', 2, '', 1)['rows']))),
        'mods' => $com->getModuleList(),
        'feed' => array_values(array_unique($ids($com->getUserList(2, 25)))),
    ];
}

# One call of the class NodeSupport answered as its result or the code and message of its refusal
function getRouteCall(Closure $work): array {
    try {
        return ['ok' => true, 'value' => $work()];
    } catch (NodeException $err) {
        return ['ok' => false, 'code' => $err->getCode(), 'msg' => $err->getMessage()];
    }
}

# The class NodeSupport asked directly with explicit contexts: the configuration it accepts, the maps it checks, the scope of each reader, the closed actions
# It also reports the refusals of its commands and a write of the core that its hooks take back as a whole
function getRouteExtData(): array {
    global $db, $conf, $fld, $pnt;
    $root = new NodeContext(0, [], 1, [], true, true, '127.0.0.1', '');
    $anna = new NodeContext(2, [1], 0, [], false, false, '127.0.0.1', '');
    $guest = new NodeContext(0, [], 0, [], false, false, '127.0.0.1', '');
    $task = new NodeContext(0, [], 0, [], false, false, '', '', true);
    $help = (new NodeQuery($db, $root, $fld))->getNodeType('help');
    $set = $help->settings;
    $ext = new NodeSupport($db, $root);
    $tryconf = fn(array $cfg, array $over = []): array => getRouteCall(fn() => $ext->filterNodeConfig($cfg, array_replace_recursive($set, $over), []));
    $out = ['config' => [
        'good' => $tryconf(['mail' => false]),
        'empty' => $tryconf([]),
        'number' => $tryconf(['mail' => 1]),
        'extra' => $tryconf(['mail' => true, 'copy' => true]),
        'rating' => $tryconf(['mail' => true], ['features' => ['rating' => true]]),
        'moderation' => $tryconf(['mail' => true], ['features' => ['moderation' => true]]),
        'search' => $tryconf(['mail' => true], ['integrations' => ['search' => true]]),
        'guests' => $tryconf(['mail' => true], ['workflow' => ['access' => 'all']]),
        'mode' => $tryconf(['mail' => true], ['view' => ['mode' => 'default']]),
    ]];
    $keep = $conf['node']['support'];
    $maps = ['swap' => ['state' => ['staff' => 0, 'author' => 1, 'closed' => 5]], 'order' => ['prio' => ['low' => 3, 'normal' => 1, 'high' => 2, 'urgent' => 0]],
        'lost' => ['state' => ['staff' => 0, 'author' => 1]], 'text' => ['prio' => ['low' => '0', 'normal' => 1, 'high' => 2, 'urgent' => 3]]];
    foreach ($maps as $key => $over) {
        $conf['node']['support'] = array_replace($keep, $over);
        $out['maps'][$key] = getRouteCall(fn() => $ext->filterNodeConfig(['mail' => true], $set, []));
    }
    $conf['node']['support'] = $keep;
    $out['scope'] = [(new NodeSupport($db, $root))->getNodeScope($help, null), (new NodeSupport($db, $anna))->getNodeScope($help, null),
        (new NodeSupport($db, $guest))->getNodeScope($help, null)];
    $tgt = (new NodeQuery($db, $root, $fld))->getNodeTarget('help', (int)$db->getSqlQuery('SELECT MIN(id) FROM '.PREFIX_DB.'_nodes WHERE tid = 4')->fetchColumn());
    foreach (['comment', 'rate', 'favorite', 'asset', 'report', 'vote', 'Comment'] as $one) $out['actions'][$one] = getRouteCall(fn() => $ext->checkNodeAction($help, $tgt, $one));
    $out['data'] = getRouteCall(fn() => $ext->filterNodeData($help, ['x' => 1]));
    $out['notrans'] = getRouteCall(fn() => $ext->updateNodeAction($help, $tgt, 'comment', $tgt->uid));
    $out['taskcard'] = getRouteCall(fn() => (new NodeSupport($db, $task))->updateNodeSupport($tgt->id, 0, 0, 1, 1));
    $out['ownerlist'] = getRouteCall(fn() => (new NodeSupport($db, $anna))->getNodeSupportList($help, 1, 10));
    $out['badlist'] = [getRouteCall(fn() => $ext->getNodeSupportList($help, 1, 1000)), getRouteCall(fn() => $ext->getNodeSupportList($help, 1, 10, 7)),
        getRouteCall(fn() => $ext->getNodeSupportList($help, 0, 10))];
    $count = fn(): int => (int)$db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_nodes')->fetchColumn();
    $was = $count();
    $input = new NodeInput(3, [], '', 'Nobody owns it', 'intro', 'body', [], 0, false, CommentMode::Open, false, null, null, [], [], []);
    $out['noowner'] = [getRouteCall(fn() => (new NodeService($db, $root, $fld, $pnt, $ext))->addNode($help, $input, NodeStatus::Published)), $count() - $was];
    $one = (new NodeQuery($db, $root, $fld))->setNodeExtension($ext)->getNode($tgt->id, $help);
    $move = new NodeInput($one->cid, [], '', $one->title, $one->intro, (string)$one->body, [], 0, false, CommentMode::Moderated, false, $one->pubdate, null, [], [], []);
    $out['comon'] = [getRouteCall(fn() => (new NodeService($db, $root, $fld, $pnt, $ext))->updateNode($one->id, $move, $one->version)),
        (int)$db->getSqlQuery('SELECT comon FROM '.PREFIX_DB.'_nodes WHERE id = :id', ['id' => $one->id])->fetchColumn()];
    return $out;
}

# The comments of Node and the private requests of support over real HTTP: the guest refusal, the requests of two owners and their notices
# The replies of the owner and the staff move the waiting side and the counter; every reader keeps privacy, the owner closes and reopens, operators get a card and a queue
function getRouteSupport(PDO $pdo): array {
    global $rwork;
    $pre = RPREF.'_';
    $data = require $rwork.'/config/points.php';
    $data['points']['active'] = '1';
    $data['points']['actions']['moderate'] = ['points' => '2', 'period' => '0', 'limit' => '0'];
    setRouteFile($rwork.'/config/points.php', $data);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $mails = fn(): array => $pdo->query('SELECT email, title, body FROM '.$pre.'mail ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $card = fn(int $id): array => array_map('intval', $pdo->query('SELECT aid, state, prio, version FROM '.$pre.'node_support WHERE nid = '.$id)->fetch(PDO::FETCH_ASSOC) ?: []);
    $when = fn(int $id): string => (string)$pdo->query('SELECT activity FROM '.$pre.'node_support WHERE nid = '.$id)->fetchColumn();
    $rows = fn(int $id): array => array_map('intval', $pdo->query('SELECT status FROM '.$pre.'comment WHERE modul = \'help\' AND cid = '.$id.' ORDER BY id')
        ->fetchAll(PDO::FETCH_COLUMN));
    $since = function (int $was) use ($mails): array {
        $list = array_slice($mails(), $was);
        $to = array_column($list, 'email');
        sort($to);
        return ['to' => $to, 'text' => implode(' ', array_column($list, 'body'))];
    };
    $open = function (string $who, string $title) use ($pdo, $pre): array {
        $tok = getRouteToken(getRouteReply($who, 'GET', 'index.php?name=help&op=add')['body'], 'name="action"');
        $made = getRouteReply($who, 'POST', 'index.php?name=help&op=add', ['title' => $title, 'intro' => $title.' private intro', 'body' => $title.' private body', 'cid' => '3',
            'action' => 'submit', 'token' => $tok]);
        return [$made['code'], (int)$pdo->query('SELECT id FROM '.$pre.'nodes WHERE title = '.$pdo->quote($title))->fetchColumn()];
    };
    $ctok = fn(string $html): string => preg_match('#id="formcsave".*?name="token"\s+value="([a-f0-9]{64})"#s', $html, $hit) ? $hit[1] : '';
    $reply = function (string $who, int $id, string $text) use ($ctok) {
        $page = getRouteReply($who, 'GET', 'index.php?name=help&op=view&id='.$id);
        $tok = $ctok($page['body']) ?: (preg_match('#name="sl-token" content="([a-f0-9]{64})"#', $page['body'], $hit) ? $hit[1] : '');
        return getRouteReply($who, 'POST', 'index.php?go=1&op=addComment&id='.$id.'&mod=help&com=1', ['text' => $text, 'name' => '', 'token' => $tok]);
    };
    $out = ['guest' => [$code('', 'index.php?name=help'), $code('', 'index.php?name=help&op=add'), $code('', 'index.php?name=help&op=view&id=1')]];
    $was = count($mails());
    [$made, $aid] = $open('anna', 'Anna request');
    $new = $since($was);
    $out['open'] = [$made, (int)getRouteCol($pdo, $aid, 'status'), (int)getRouteCol($pdo, $aid, 'comon'), $card($aid), $new['to'], str_contains($new['text'], 'Anna request'),
        str_contains($new['text'], 'private'), str_contains($new['text'], '/help/view/'.$aid)];
    [, $bid] = $open('boris', 'Boris request');
    $list = fn(string $who): string => getRouteReply($who, 'GET', 'index.php?name=help')['body'];
    $out['lists'] = [
        'anna' => [str_contains($list('anna'), 'Anna request'), str_contains($list('anna'), 'Boris request')],
        'boris' => [str_contains($list('boris'), 'Anna request'), str_contains($list('boris'), 'Boris request')],
        'helper' => [str_contains($list('helper'), 'Anna request'), str_contains($list('helper'), 'Boris request')],
        'robots' => str_contains($list('anna'), 'content="noindex, nofollow"'),
        'chip' => str_contains($list('anna'), 'bi-life-preserver'),
    ];
    $page = getRouteReply('anna', 'GET', 'index.php?name=help&op=view&id='.$aid);
    $out['view'] = [$page['code'], str_contains($page['body'], 'name="state" value="2"'), str_contains($page['body'], 'id="formcsave"'), str_contains($page['body'],
        'content="noindex, nofollow"'),
        $code('boris', 'index.php?name=help&op=view&id='.$aid), $code('moder', 'index.php?name=help&op=view&id='.$aid), $code('helper', 'index.php?name=help&op=view&id='.$aid),
        str_contains(getRouteReply('helper', 'GET', 'index.php?name=help&op=view&id='.$aid)['body'], 'name="state" value="2"')];
    $was = count($mails());
    $one = $reply('anna', $aid, 'Anna reply one');
    $new = $since($was);
    $cid = (int)$pdo->query('SELECT MAX(id) FROM '.$pre.'comment WHERE modul = \'help\'')->fetchColumn();
    $pts = $pdo->query('SELECT action, scope, source FROM '.$pre.'points WHERE uid = 2 AND action = \'comment\' ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    $out['owner'] = [$one['code'], $rows($aid), (int)getRouteCol($pdo, $aid, 'comnum'), $card($aid), $new['to'], str_contains($new['text'], 'Anna reply one'), $pts];
    $was = count($mails());
    $two = $reply('helper', $aid, 'Helper reply one');
    $new = $since($was);
    $hid = (int)$pdo->query('SELECT MAX(id) FROM '.$pre.'comment WHERE modul = \'help\'')->fetchColumn();
    $out['staff'] = [$two['code'], $rows($aid), (int)getRouteCol($pdo, $aid, 'comnum'), $card($aid), $new['to'], str_contains($new['text'], 'Helper reply one')];
    $btok = $ctok(getRouteReply('boris', 'GET', 'index.php?name=help&op=view&id='.$bid)['body']);
    $steal = getRouteReply('boris', 'POST', 'index.php?go=1&op=addComment&id='.$aid.'&mod=help&com=1', ['text' => 'Boris intrudes', 'name' => '', 'token' => $btok]);
    $out['foreign'] = [$steal['code'], $rows($aid), (int)getRouteCol($pdo, $aid, 'comnum')];
    $atok = $ctok(getRouteReply('anna', 'GET', 'index.php?name=help&op=view&id='.$aid)['body']);
    $frag = fn(string $who, string $tok, string $op): string => getRouteReply($who, 'GET', 'index.php?go=1&op='.$op.'&id='.(($op === 'getCommentPage') ? $aid.'&mod=help&com=1'
        : $cid.'&skip=0'), [], ['X-CSRF-TOKEN: '.$tok])['body'];
    $out['fragments'] = [str_contains($frag('anna', $atok, 'getCommentPage'), 'Anna reply one'), str_contains($frag('boris', $btok, 'getCommentPage'), 'Anna reply one'),
        str_contains($frag('boris', $btok, 'getCommentBranch'), 'reply'), str_contains($frag('boris', $btok, 'getCommentPage'), 'Helper reply one')];
    $prof = fn(string $who): string => getRouteReply($who, 'GET', 'index.php?name=account&op=view&uname=anna')['body'];
    $out['profile'] = [str_contains($prof('boris'), 'Anna reply one'), str_contains($prof('anna'), 'Anna reply one'), str_contains($prof('helper'), 'Anna reply one')];
    $page = getRouteReply('anna', 'GET', 'index.php?name=help&op=view&id='.$aid);
    $tok = getRouteToken($page['body'], '/support/');
    $bnode = getRouteToken(getRouteReply('boris', 'GET', 'index.php?name=help&op=view&id='.$bid)['body'], '/support/');
    $ver = getRouteField($page['body'], 'version');
    $before = $when($aid);
    sleep(1);
    $was = count($mails());
    $shut = getRouteReply('anna', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $tok, 'version' => $ver, 'state' => '2']);
    $out['close'] = [$shut['code'], $card($aid), $when($aid) !== $before, count($mails()) - $was];
    $out['closed'] = [
        getRouteReply('anna', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $tok, 'version' => $ver, 'state' => '2'])['code'],
        getRouteReply('anna', 'GET', 'index.php?name=help&op=support&id='.$aid)['code'],
        getRouteReply('anna', 'POST', 'index.php?name=help&op=support&id='.$aid, ['version' => (string)$card($aid)['version'], 'state' => '0'])['code'],
        getRouteReply('boris', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $bnode, 'version' => (string)$card($aid)['version'], 'state' => '0'])['code'],
        getRouteReply('anna', 'POST', 'index.php?name=news&op=support&id=101', ['token' => $tok, 'version' => '1', 'state' => '0'])['code'],
    ];
    $late = $reply('anna', $aid, 'Anna after close');
    $shown = getRouteReply('anna', 'GET', 'index.php?name=help&op=view&id='.$aid)['body'];
    $out['locked'] = [$late['code'], $rows($aid), str_contains($shown, 'id="formcsave"'), str_contains($shown, 'Anna reply one'), str_contains($shown, 'name="state" value="0"')];
    $out['author'] = getRouteReply('anna', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $tok, 'version' => (string)$card($aid)['version'],
        'state' => '1'])['code'];
    $again = getRouteReply('anna', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $tok, 'version' => (string)$card($aid)['version'], 'state' => '0']);
    $out['reopen'] = [$again['code'], $card($aid)];
    $htok = $ctok(getRouteReply('helper', 'GET', 'index.php?name=help&op=view&id='.$aid)['body']);
    $staff = getRouteReply('helper', 'POST', 'index.php?name=help&op=support&id='.$aid, ['token' => $htok, 'version' => (string)$card($aid)['version'], 'state' => '1']);
    $out['staffswitch'] = [$staff['code'], $card($aid)];
    $desk = getRouteReply('helper', 'GET', 'admin.php?name=node&op=support&id='.$aid);
    $out['card'] = [$desk['code'], str_contains($desk['body'], 'name="aid"'), str_contains($desk['body'], 'Anna reply one'),
        str_contains($desk['body'], 'Anna request private body'), $code('moder', 'admin.php?name=node&op=support&id='.$aid),
        $code('docsman', 'admin.php?name=node&op=support&id='.$aid), $code('helper', 'admin.php?name=node&op=support&id=101')];
    $tok = getRouteToken($desk['body'], 'support');
    $ver = getRouteField($desk['body'], 'version');
    $before = $when($aid);
    $was = count($mails());
    $post = ['name' => 'node', 'op' => 'support', 'id' => (string)$aid, 'token' => $tok, 'version' => $ver, 'state' => '0', 'prio' => '3', 'aid' => '5'];
    $set = getRouteReply('helper', 'POST', 'admin.php', $post);
    $out['assign'] = [$set['code'], $card($aid), $when($aid) === $before, count($mails()) - $was];
    $out['refuse'] = [getRouteReply('helper', 'POST', 'admin.php', array_replace($post, ['version' => (string)$card($aid)['version'], 'aid' => '2']))['code'], $card($aid),
        getRouteReply('helper', 'POST', 'admin.php', $post)['code'], getRouteReply('helper', 'POST', 'admin.php', array_replace($post, ['token' => '']))['code'], $card($aid)];
    $queue = fn(string $query): string => getRouteReply('helper', 'GET', 'admin.php?name=node&type=help'.$query)['body'];
    $full = $queue('');
    $out['queue'] = [
        'both' => [str_contains($full, 'Anna request'), str_contains($full, 'Boris request'), strpos($full, 'Anna request') < strpos($full, 'Boris request')],
        'closed' => str_contains($queue('&state=2'), 'Anna request'),
        'bad' => getRouteReply('helper', 'GET', 'admin.php?name=node&type=help&state=abc')['code'],
        'pub' => (function () use ($pdo, $queue, $bid): array {
            $pdo->exec('UPDATE '.RPREF.'_nodes SET status = 3 WHERE id = '.(int)$bid);
            $out = [str_contains($queue('&status=3'), 'Boris request'), str_contains($queue('&status=3'), 'Anna request'),
                str_contains($queue('&state=all'), 'Boris request'), getRouteReply('helper', 'GET', 'admin.php?name=node&type=help&status=x')['code']];
            $pdo->exec('UPDATE '.RPREF.'_nodes SET status = 2 WHERE id = '.(int)$bid);
            return $out;
        })(),
        'moder' => $code('moder', 'admin.php?name=node&type=help'),
        'single' => $code('helper', 'admin.php?name=node'),
    ];
    $was = count($mails());
    $reply('anna', $aid, 'Anna reply two');
    $out['assigned'] = [$since($was)['to'], $card($aid)];
    $admin = getRouteReply('root', 'GET', 'admin.php?name=comments');
    $htok = $ctok(getRouteReply('helper', 'GET', 'index.php?name=help&op=view&id='.$aid)['body']);
    $hide = getRouteReply('helper', 'POST', 'index.php?go=1&op=updateCommentStatus&id='.$cid.'&typ=0&numb=1', ['token' => $htok]);
    $out['hide'] = [$hide['code'], (int)getRouteCol($pdo, $aid, 'comnum'), $card($aid)['state']];
    $show = getRouteReply('helper', 'POST', 'index.php?go=1&op=updateCommentStatus&id='.$cid.'&typ=1&numb=1', ['token' => $htok]);
    $out['show'] = [$show['code'], (int)getRouteCol($pdo, $aid, 'comnum'), $card($aid)['state']];
    $pdo->exec('INSERT INTO '.$pre.'comment (cid, modul, time, uid, name, ip, body, status) VALUES ('.$bid.', \'help\', NOW(), 3, \'boris\', \'127.0.0.1\', \'Boris pending\', 0)');
    $pid = (int)$pdo->lastInsertId();
    $turn = fn(int $typ): int => getRouteReply('helper', 'POST', 'index.php?go=1&op=updateCommentStatus&id='.$pid.'&typ='.$typ.'&numb=1', ['token' => $htok])['code'];
    $first = $card($bid);
    $was = count($mails());
    $okay = $turn(1);
    $new = $since($was);
    $out['approve'] = [$okay, $first['state'], $card($bid)['state'], $card($bid)['version'] - $first['version'], $new['to'],
        (int)$pdo->query('SELECT shown IS NOT NULL FROM '.$pre.'comment WHERE id = '.$pid)->fetchColumn()];
    $mid = $card($bid);
    $was = count($mails());
    $out['reapprove'] = [$turn(0), $turn(1), count($mails()) - $was, $card($bid) === $mid];
    $pdo->exec('DELETE FROM '.$pre.'comment WHERE id = '.$pid);
    $gone = getRouteReply('helper', 'POST', 'index.php?go=1&op=deleteComment&id='.$cid, ['token' => $htok]);
    $pts = $pdo->query('SELECT COUNT(*) FROM '.$pre.'points WHERE uid = 2 AND action = \'comment\' AND rid > 0')->fetchColumn();
    $out['delete'] = [$gone['code'], (int)getRouteCol($pdo, $aid, 'comnum'), (int)$pts];
    $reply('helper', $aid, 'Helper reply two');
    $sql = 'SELECT uid, aid, scope, source, mid, rid FROM '.$pre.'points WHERE action = \'moderate\' ORDER BY id';
    $pick = fn(array $v): array => [(int)$v['uid'], (int)$v['aid'], $v['scope'], $v['source'], (int)$v['mid'], $v['rid'] === null];
    $out['moderate'] = [array_map($pick, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)), $hid, $pid, $aid, $bid];
    $out['adminlist'] = [$admin['code'], str_contains($admin['body'], 'Anna reply')];
    $out['children'] = [];
    foreach (['docsman', 'helper', 'boris', 'anna'] as $who) {
        $raw = (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($GLOBALS['rwork']).' comments '.$who.' 2>&1');
        $out['children'][$who] = json_decode($raw, true) ?? $raw;
    }
    $out['ext'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($GLOBALS['rwork']).' ext 2>&1'), true);
    $out['ids'] = [$aid, $bid, $cid];
    return $out;
}

# The two types of the extension sync for its own run: content, active, and feeds, disabled, with their upload folders, rating rules and the scheduler switched on
function addRouteSyncTypes(PDO $pdo, string $work): void {
    $pdo->exec('INSERT INTO '.RPREF.'_node_types (id, name, title, intro, ext, active, sort, version) VALUES (5, \'content\', \'Content\', \'\', \'sync\', 1, 50, 1),'
        .' (6, \'feeds\', \'Feeds\', \'\', \'sync\', 0, 60, 1)');
    $data = require $work.'/config/node.php';
    foreach (['content', 'feeds'] as $name) $data['node']['types'][$name] = ['version' => 1, 'features' => getRouteFeatures([])];
    setRouteFile($work.'/config/node.php', $data);
    $data = require $work.'/config/uploads.php';
    $rate = require $work.'/config/ratings.php';
    foreach (['content', 'feeds'] as $name) {
        $data['uploads'][$name] = $data['uploads']['all'];
        $rate['ratings']['node.'.$name] = ['active' => '1', 'period' => '2592000', 'detail' => '1', 'guests' => '1'];
        mkdir($work.'/uploads/node/'.$name.'/thumb', 0777, true);
    }
    setRouteFile($work.'/config/uploads.php', $data);
    setRouteFile($work.'/config/ratings.php', $rate);
    $data = require $work.'/config/scheduler.php';
    $data['scheduler']['active'] = '1';
    setRouteFile($work.'/config/scheduler.php', $data);
}

# One source row of the probe as whole numbers and texts; the due time is measured from the last check (gap) and from the last change of the material (lag)
# Both are written by the clock of the site, because the session of the probe may run in another time zone than the connection of the site
function getRouteSource(PDO $pdo, int $nid): array {
    $sql = 'SELECT s.url, s.refresh, s.etag, s.modified, s.fails, s.error, s.checked IS NOT NULL AS seen, s.synced IS NOT NULL AS done, s.due IS NULL AS never,'
        .' TIMESTAMPDIFF(SECOND, s.checked, s.due) AS gap, TIMESTAMPDIFF(SECOND, n.updated, s.due) AS lag FROM '.RPREF.'_node_sync AS s'
        .' INNER JOIN '.RPREF.'_nodes AS n ON n.id = s.nid WHERE s.nid = '.$nid;
    $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    if (!$row) return [];
    foreach (['refresh', 'fails', 'seen', 'done', 'never'] as $key) $row[$key] = (int)$row[$key];
    foreach (['gap', 'lag'] as $key) $row[$key] = ($row[$key] === null) ? null : (int)$row[$key];
    return $row;
}

# The external materials over real HTTP: the administrative form takes a source instead of a body, a new period keeps the validators and a new address drops them
# The manual check refuses what it must and keeps the text on a failure, the public page never shows the source, the scheduler carries and runs nodesync with its limit
# The child mode syncext then drives NodeSync with a scripted transport, and the page cache has to drop the old text of a material once the child changed it
function getRouteSync(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $code = fn(string $who, string $path, string $method = 'GET'): int => getRouteReply($who, $method, $path)['code'];
    $count = fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'nodes WHERE tid = 5')->fetchColumn();
    $idof = fn(string $title): int => (int)$pdo->query('SELECT id FROM '.$pre.'nodes WHERE title = '.$pdo->quote($title))->fetchColumn();
    $form = getRouteReply('root', 'GET', 'admin.php?name=node&op=add&type=content');
    $tok = getRouteToken($form['body'], 'add');
    $out = ['form' => [$form['code'], str_contains($form['body'], 'name="source"'), str_contains($form['body'], 'name="refresh"'), str_contains($form['body'], 'name="body"')]];
    $base = ['name' => 'node', 'op' => 'add', 'type' => 'content', 'token' => $tok, 'status' => '2', 'intro' => 'Own intro', 'body' => 'Injected body'];
    $made = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Feed one', 'source' => ' https://Example.COM:443/feed.xml#top ', 'refresh' => '600']);
    $aid = $idof('Feed one');
    $out['add'] = [$made['code'], (string)getRouteCol($pdo, $aid, 'body'), (string)getRouteCol($pdo, $aid, 'intro'), (int)getRouteCol($pdo, $aid, 'status'),
        getRouteSource($pdo, $aid)];
    $was = $count();
    $late = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Bad period', 'source' => 'https://example.com/a.xml', 'refresh' => '299']);
    $label = preg_match('#<label[^>]*for="f-refresh"[^>]*>\s*([^<]+?)\s*<#', $form['body'], $hit) ? html_entity_decode($hit[1]) : '';
    $out['named'] = [$label !== '', str_contains(html_entity_decode($late['body']), '('.$label.')')];
    $out['bad'] = [
        $late['code'],
        getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Bad scheme', 'source' => 'ftp://example.com/a.xml', 'refresh' => '600'])['code'],
        getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Bad user', 'source' => 'https://me:pw@example.com/a.xml', 'refresh' => '600'])['code'],
        getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'No source', 'refresh' => '600'])['code'],
        getRouteReply('moder', 'POST', 'admin.php', $base + ['title' => 'Foreign', 'source' => 'https://example.com/a.xml', 'refresh' => '600'])['code'],
        $count() - $was,
    ];
    getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Feed two', 'source' => 'http://127.0.0.1/two.xml', 'refresh' => '300']);
    getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Feed manual', 'source' => 'https://example.com/manual.xml', 'refresh' => '0']);
    $bid = $idof('Feed two');
    $mid = $idof('Feed manual');
    $out['manual'] = getRouteSource($pdo, $mid);
    $pdo->exec('UPDATE '.$pre.'node_sync SET etag = \'"v1"\', modified = \'Mon, 01 Jan 2024 00:00:00 GMT\', checked = NOW() - INTERVAL 100 SECOND,'
        .' synced = NOW() - INTERVAL 100 SECOND WHERE nid = '.$aid);
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$aid.'&type=content');
    $flat = (string)preg_replace('/\s+/', ' ', $page['body']);
    $out['edit'] = [$page['code'], str_contains($flat, 'name="op" value="sync"'), str_contains($flat, 'value="https://example.com/feed.xml"'), str_contains($flat, 'name="body"')];
    $tok = getRouteToken($page['body'], 'edit');
    $post = ['name' => 'node', 'op' => 'edit', 'id' => (string)$aid, 'type' => 'content', 'token' => $tok, 'action' => 'save', 'title' => 'Feed one', 'intro' => 'Own intro',
        'body' => 'Hacked body', 'source' => 'https://example.com/feed.xml'];
    $one = getRouteReply('root', 'POST', 'admin.php', $post + ['version' => getRouteField($page['body'], 'version'), 'refresh' => '1200']);
    $out['period'] = [$one['code'], (string)getRouteCol($pdo, $aid, 'body'), getRouteSource($pdo, $aid)];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$aid.'&type=content');
    $two = getRouteReply('root', 'POST', 'admin.php', array_replace($post, ['version' => getRouteField($page['body'], 'version'), 'refresh' => '1200',
        'source' => 'https://example.org/other.xml']));
    $out['address'] = [$two['code'], getRouteSource($pdo, $aid)];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$aid.'&type=content');
    $stok = getRouteToken($page['body'], 'sync');
    $pdo->exec('UPDATE '.$pre.'node_sync SET url = \'https://127.0.0.1/feed.xml\' WHERE nid = '.$aid);
    $pdo->exec('UPDATE '.$pre.'nodes SET body = \'Kept body\' WHERE id = '.$aid);
    $sync = ['name' => 'node', 'op' => 'sync', 'id' => (string)$aid, 'type' => 'content', 'token' => $stok];
    $ver = (int)getRouteCol($pdo, $aid, 'version');
    $mtok = getRouteToken(getRouteReply('moder', 'GET', 'admin.php?name=node&status=2')['body'], 'status');
    $btok = getRouteToken(getRouteReply('boss', 'GET', 'admin.php?name=node&op=types')['body'], 'typestatus');
    $out['refuse'] = [$code('root', 'admin.php?name=node&op=sync&id='.$aid.'&type=content'),
        getRouteReply('root', 'POST', 'admin.php', array_replace($sync, ['token' => '']))['code'],
        getRouteReply('root', 'POST', 'admin.php', array_replace($sync, ['id' => '101', 'type' => 'news']))['code'],
        getRouteReply('moder', 'POST', 'admin.php', array_replace($sync, ['token' => $mtok]))['code'],
        getRouteReply('boss', 'POST', 'admin.php', array_replace($sync, ['token' => $btok]))['code'], $mtok !== '' && $btok !== '', getRouteSource($pdo, $aid)['fails']];
    $fail = getRouteReply('root', 'POST', 'admin.php', $sync + ['task' => '1', 'super' => '1']);
    $first = getRouteSource($pdo, $aid);
    $again = getRouteReply('root', 'POST', 'admin.php', $sync);
    $out['fail'] = [$fail['code'], str_contains($fail['body'], '(address)'), (string)getRouteCol($pdo, $aid, 'body'), (int)getRouteCol($pdo, $aid, 'version') - $ver, $first,
        $again['code'], getRouteSource($pdo, $aid)];
    $view = getRouteReply('', 'GET', 'index.php?name=content&op=view&id='.$aid);
    $out['public'] = [$view['code'], str_contains($view['body'], 'Kept body'), str_contains($view['body'], '127.0.0.1/feed')];
    $pdo->exec('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published) VALUES'
        .' (501, 5, 0, 0, \'\', \'127.0.0.1\', \'Trashed feed\', \'\', \'\', \'\', 4, NOW()), (601, 6, 0, 0, \'\', \'127.0.0.1\', \'Off feed\', \'\', \'\', \'\', 2, NOW())');
    $pdo->exec('INSERT INTO '.$pre.'node_sync (nid, url, refresh, due) VALUES (501, \'http://127.0.0.1/trash.xml\', 300, NOW() - INTERVAL 1 HOUR),'
        .' (601, \'http://127.0.0.1/off.xml\', 300, NOW() - INTERVAL 1 HOUR)');
    $list = getRouteReply('root', 'GET', 'admin.php?name=scheduler');
    $job = getRouteReply('root', 'GET', 'admin.php?name=scheduler&op=add&job=nodesync');
    $pub = getRouteReply('root', 'GET', 'admin.php?name=scheduler&op=add&job=nodepublish');
    $jtok = getRouteToken($job['body'], 'save');
    $save = ['name' => 'scheduler', 'op' => 'save', 'job' => 'nodesync', 'type' => 'system', 'token' => $jtok, 'title' => 'Node sync', 'schedule' => '*/5 * * * *',
        'priority' => '7', 'lock_timeout' => '180', 'active' => '1', 'manual' => '1'];
    $high = getRouteReply('root', 'POST', 'admin.php', $save + ['limit' => '51']);
    $cfg = require $work.'/config/scheduler.php';
    $keep = $cfg['scheduler']['jobs']['nodesync']['settings']['limit'] ?? '';
    $good = getRouteReply('root', 'POST', 'admin.php', $save + ['limit' => '20']);
    $cfg = require $work.'/config/scheduler.php';
    $out['scheduler'] = [$list['code'], str_contains($list['body'], 'Node sync'), str_contains($job['body'], 'name="limit"'), str_contains($job['body'], 'max="50"'),
        str_contains($pub['body'], 'max="500"'), $high['code'], str_contains($high['body'], 'value="51"'), $keep, $good['code'],
        $cfg['scheduler']['jobs']['nodesync']['settings']['limit'] ?? '', $cfg['scheduler']['jobs']['nodesync']['system'] ?? ''];
    $rtok = getRouteToken($list['body'], 'run');
    $run = getRouteReply('root', 'POST', 'admin.php', ['name' => 'scheduler', 'op' => 'run', 'job' => 'nodesync', 'token' => $rtok]);
    $file = $work.'/logs/scheduler/nodesync.json';
    $state = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    $out['run'] = [$run['code'], getRouteSource($pdo, $bid), getRouteSource($pdo, $aid)['fails'], getRouteSource($pdo, 501)['fails'], getRouteSource($pdo, 601)['fails'],
        getRouteSource($pdo, $mid)['fails'], $state['last_status'] ?? '', $state['last_message'] ?? ''];
    $pdo->exec('UPDATE '.$pre.'node_sync SET url = \'https://example.com/feed.xml\', etag = \'\', modified = \'\', fails = 0, error = \'\' WHERE nid = '.$aid);
    $before = getRouteReply('', 'GET', 'index.php?name=content');
    $pdo->exec('UPDATE '.$pre.'nodes SET intro = '.$pdo->quote('Quiet intro').' WHERE id = '.$aid);
    $after = getRouteReply('', 'GET', 'index.php?name=content');
    $out['ext'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' syncext 2>&1'), true);
    $out['live'] = [str_contains($before['body'], 'Own intro'), str_contains($after['body'], 'Quiet intro'),
        str_contains(getRouteReply('', 'GET', 'index.php?name=content&op=view&id='.$aid)['body'], 'Hello feed')];
    $out['ids'] = [$aid, $bid, $mid];
    return $out;
}

# NodeSync asked directly in a child process with explicit contexts and a scripted transport of Feed: the input it accepts, what each reader gets, the background queue
# The results of a fetch are new text, 304, the same text, an error, a concurrent change of either side and a text the column cannot hold
function getRouteSyncData(): array {
    global $db, $conf, $fld, $pnt;
    require_once BASE_DIR.'/core/classes/node/ext/load.php';
    $root = new NodeContext(0, [], 1, [], true, true, '127.0.0.1', '');
    $moder = new NodeContext(0, [], 2, ['news'], false, false, '127.0.0.1', '');
    $anna = new NodeContext(2, [1], 0, [], false, false, '127.0.0.1', '');
    $task = new NodeContext(0, [], 0, [], false, false, '', '', true);
    $col = fn(int $id, string $name): string => (string)$db->getSqlQuery('SELECT '.$name.' FROM '.PREFIX_DB.'_nodes WHERE id = :id', ['id' => $id])->fetchColumn();
    $src = fn(int $id): array => $db->getSqlQuery('SELECT url, etag, modified, fails, error, checked IS NOT NULL AS seen, synced IS NOT NULL AS done,'
        .' TIMESTAMPDIFF(SECOND, checked, due) AS gap FROM '.PREFIX_DB.'_node_sync WHERE nid = :id', ['id' => $id])->fetch(PDO::FETCH_ASSOC) ?: [];
    $aid = (int)$db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_nodes WHERE title = \'Feed one\'')->fetchColumn();
    $bid = (int)$db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_nodes WHERE title = \'Feed two\'')->fetchColumn();
    $mid = (int)$db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_nodes WHERE title = \'Feed manual\'')->fetchColumn();
    $type = (new NodeQuery($db, $root, $fld))->getNodeType('content');
    $gets = [];
    $replies = [];
    $send = function (string $op, array $req) use (&$gets, &$replies): array {
        if ($op === 'resolve') return ['addresses' => ['93.184.216.34']];
        $gets[] = $req;
        $one = array_shift($replies) ?? ['code' => 500, 'headers' => [], 'body' => ''];
        return ($one instanceof Closure) ? $one($req) : $one;
    };
    $rss = fn(string $title, array $head = []): array => ['code' => 200, 'headers' => $head + ['Content-Type' => ['application/rss+xml']], 'body' => '<?xml version="1.0"?>'
        .'<rss version="2.0"><channel><title>C</title><item><title>'.$title.'</title><link>https://example.com/1</link></item></channel></rss>'];
    $ext = new NodeSync($db, $root, new Feed($conf['rss'], $send));
    $out = ['config' => [getRouteCall(fn() => $ext->filterNodeConfig([], $type->settings, [])), getRouteCall(fn() => $ext->filterNodeConfig(['x' => 1], $type->settings, [])),
        getRouteCall(fn() => $ext->filterNodeConfig([], array_replace_recursive($type->settings, ['features' => ['submit' => true]]), []))]];
    $data = fn(array $in): array => getRouteCall(fn() => $ext->filterNodeData($type, $in));
    $out['input'] = [
        'good' => $data(['refresh' => 0, 'url' => ' https://EXAMPLE.com:443/a|b?q=1#top ']),
        'intl' => $data(['url' => 'https://example.com/feed', 'refresh' => 31536000]),
        'low' => $data(['url' => 'https://example.com/feed', 'refresh' => 299]),
        'high' => $data(['url' => 'https://example.com/feed', 'refresh' => 31536001]),
        'text' => $data(['url' => 'https://example.com/feed', 'refresh' => '600']),
        'lost' => $data(['url' => 'https://example.com/feed']),
        'extra' => $data(['url' => 'https://example.com/feed', 'refresh' => 600, 'headers' => []]),
        'port' => $data(['url' => 'https://example.com:8443/feed', 'refresh' => 600]),
        'long' => $data(['url' => 'https://example.com/'.str_repeat('a', 2100), 'refresh' => 600]),
        'anna' => getRouteCall(fn() => (new NodeSync($db, $anna, new Feed($conf['rss'], $send)))->filterNodeData($type, ['url' => 'https://example.com/f', 'refresh' => 600])),
    ];
    $out['scope'] = [$ext->getNodeScope($type, null),
        getRouteCall(fn() => $ext->checkNodeAction($type, (new NodeQuery($db, $root, $fld))->getNodeTarget('content', $aid), 'comment')),
        getRouteCall(fn() => $ext->checkNodeAction($type, (new NodeQuery($db, $root, $fld))->getNodeTarget('content', $aid), 'vote'))];
    $node = (new NodeQuery($db, $root, $fld))->setNodeExtension($ext)->getNode($aid, $type);
    $out['data'] = [array_keys($ext->getNodeData($type, [$node], 'admin')[$aid] ?? []), $ext->getNodeData($type, [$node], 'view'),
        (new NodeSync($db, $moder, new Feed($conf['rss'], $send)))->getNodeData($type, [$node], 'admin')];
    $ver = (int)$col($aid, 'version');
    $replies = [$rss('Hello feed', ['ETag' => ['"e1"'], 'Last-Modified' => ['Tue, 02 Jan 2024 00:00:00 GMT']])];
    $res = $ext->updateNodeSync($aid);
    $out['new'] = [$res, str_contains($col($aid, 'body'), '## Hello feed'), (int)$col($aid, 'version') - $ver, $src($aid),
        isset($gets[0]['headers']['If-None-Match'])];
    $body = $col($aid, 'body');
    $ver = (int)$col($aid, 'version');
    $replies = [['code' => 304, 'headers' => [], 'body' => '']];
    $gets = [];
    $out['same'] = [$ext->updateNodeSync($aid), $gets[0]['headers']['If-None-Match'] ?? '', $gets[0]['headers']['If-Modified-Since'] ?? '', $col($aid, 'body') === $body,
        (int)$col($aid, 'version') - $ver, $src($aid)['etag']];
    $replies = [$rss('Hello feed', ['ETag' => ['"e2"']])];
    $out['equal'] = [$ext->updateNodeSync($aid), (int)$col($aid, 'version') - $ver, $src($aid)['etag']];
    $replies = [['code' => 500, 'headers' => [], 'body' => 'oops'], ['code' => 200, 'headers' => ['Content-Type' => ['application/rss+xml']], 'body' => '<rss><broken']];
    $one = $ext->updateNodeSync($aid);
    $first = $src($aid);
    $two = $ext->updateNodeSync($aid);
    $out['error'] = [$one, $first, $two, $src($aid), $col($aid, 'body') === $body, (int)$col($aid, 'version') - $ver];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_sync SET fails = 0, error = \'\' WHERE nid = :id', ['id' => $aid]);
    $replies = [function (array $req) use ($db, $aid, $rss): array {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_nodes SET version = version + 1 WHERE id = :id', ['id' => $aid]);
        return $rss('Stale text');
    }, function (array $req) use ($db, $aid, $rss): array {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_sync SET url = \'https://example.net/moved.xml\' WHERE nid = :id', ['id' => $aid]);
        return ['code' => 500, 'headers' => [], 'body' => ''];
    }];
    $out['race'] = [$ext->updateNodeSync($aid), str_contains($col($aid, 'body'), 'Stale text'), $ext->updateNodeSync($aid), $src($aid)];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_sync SET url = \'https://example.com/feed.xml\' WHERE nid = :id', ['id' => $aid]);
    $snap = ['nid' => $aid, 'url' => 'https://example.com/feed.xml', 'etag' => '', 'modified' => '', 'body' => $col($aid, 'body'), 'version' => (int)$col($aid, 'version'),
        'status' => 2, 'name' => 'content', 'ext' => 'sync'];
    $huge = ['ok' => true, 'changed' => true, 'code' => 200, 'body' => str_repeat('a', 16777216), 'etag' => '', 'modified' => '', 'error' => ''];
    $call = (new ReflectionMethod(NodeSync::class, 'setSourceResult'))->invoke($ext, $snap, $huge);
    $out['huge'] = [$call, $col($aid, 'body') === $body];
    $lost = new class($conf['db']['host'], $conf['db']['uname'], $conf['db']['pass'], $conf['db']['name'], $conf['db']['collate']) extends Database {
        # Refuse the write of the source row that follows the new text, so the result fails inside its open transaction
        public function getSqlQuery(string $query = '', array $params = []): PDOStatement|false {
            return str_starts_with($query, 'UPDATE '.PREFIX_DB.'_node_sync') ? false : parent::getSqlQuery($query, $params);
        }
        # Roll back for real and answer as a connection whose rollback is not proven would, which leaves the outcome unknown
        public function setSqlRollback(): bool {
            parent::setSqlRollback();
            return false;
        }
    };
    $new = ['ok' => true, 'changed' => true, 'code' => 200, 'body' => 'Lost text', 'etag' => '', 'modified' => '', 'error' => ''];
    $call = (new ReflectionMethod(NodeSync::class, 'setSourceResult'))->invoke(new NodeSync($lost, $root, new Feed($conf['rss'], $send)), $snap, $new);
    $out['undo'] = [$call, $col($aid, 'body') === $body];
    $out['refused'] = [getRouteCall(fn() => (new NodeSync($db, $task, new Feed($conf['rss'], $send)))->updateNodeSync($aid)),
        getRouteCall(fn() => (new NodeSync($db, $anna, new Feed($conf['rss'], $send)))->updateNodeSync($aid)), getRouteCall(fn() => $ext->updateNodeSync(101)),
        getRouteCall(fn() => $ext->updateNodeSync(999999)), getRouteCall(fn() => $ext->updateNodeSyncList(10))];
    $queue = new NodeSync($db, $task, new Feed($conf['rss'], $send));
    $out['limits'] = [getRouteCall(fn() => $queue->updateNodeSyncList(0)), getRouteCall(fn() => $queue->updateNodeSyncList(51))];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_sync SET due = NOW() - INTERVAL 2 HOUR WHERE nid IN (:a, :b, :c, :d)', ['a' => $bid, 'b' => 501, 'c' => 601, 'd' => $aid]);
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_sync SET due = NOW() - INTERVAL 3 HOUR, url = \'https://example.com/two.xml\' WHERE nid = :b', ['b' => $bid]);
    $gets = [];
    $replies = [$rss('Two text'), $rss('Hello feed')];
    $list = $queue->updateNodeSyncList(50);
    $out['queue'] = [$list, array_column($gets, 'url'), str_contains($col($bid, 'body'), 'Two text'), $src($mid)['seen'], $src(501)['seen'], $src(601)['seen']];
    $svc = new NodeService($db, $root, $fld, $pnt, $ext);
    $count = fn(): int => (int)$db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_node_sync')->fetchColumn();
    $was = $count();
    $input = new NodeInput(0, [], '', 'With body', '', 'Own body', [], 0, false, CommentMode::Disabled, false, null, null, [], [],
        ['url' => 'https://example.com/w', 'refresh' => 600]);
    $out['hooks'] = [getRouteCall(fn() => $svc->addNode($type, $input, NodeStatus::Published)), $count() - $was];
    $one = (new NodeQuery($db, $root, $fld))->setNodeExtension($ext)->getNode($aid, $type);
    $move = new NodeInput(0, [], '', $one->title, $one->intro, 'Changed body', [], 0, false, CommentMode::Disabled, false, $one->pubdate, null, [], [],
        ['url' => 'https://example.com/other.xml', 'refresh' => 600]);
    $out['hooks'][] = getRouteCall(fn() => $svc->updateNode($aid, $move, $one->version));
    $out['hooks'][] = [$src($aid)['url'], $col($aid, 'body') === $one->body];
    return $out;
}

# A type an unfinished configuration operation holds is closed with 503 before any query, an unknown op or method included, and opens again once the marker is gone
function getRouteHold(string $work): array {
    if (!is_dir($work.'/backup/config')) mkdir($work.'/backup/config', 0777, true);
    file_put_contents($work.'/backup/config/marker.json', json_encode(['op' => 'probe-op', 'types' => ['news'], 'files' => []]));
    $one = getRouteReply('', 'GET', 'index.php?name=news');
    $early = [getRouteReply('', 'GET', 'index.php?name=news&op=bogus')['code'], getRouteReply('', 'POST', 'index.php?name=news')['code']];
    unlink($work.'/backup/config/marker.json');
    return [$one['code'], $one['head']['retry-after'] ?? '', str_contains((string)($one['head']['cache-control'] ?? ''), 'no-store'), getRouteReply('', 'GET',
        'index.php?name=news')['code'], $early];
}

# The integrations on two types: news rates, keeps favorites, links a poll, marks home materials and feeds search, RSS, sitemap and blocks
# The type docs feeds search, sitemap and blocks without RSS, rating or favorites; a poll, a home mark and three instances of the file block node.php are seeded
function addRouteIntegTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['types']['news']['features'] = getRouteFeatures(['categories', 'comments', 'submit', 'moderation', 'related', 'rating', 'favorites', 'poll', 'home']);
    $data['node']['types']['news']['integrations'] = ['search' => true, 'rss' => true, 'sitemap' => true, 'blocks' => true, 'seo' => 'news'];
    $data['node']['types']['docs']['integrations'] = ['search' => true, 'rss' => false, 'sitemap' => true, 'blocks' => true, 'seo' => 'article'];
    setRouteFile($work.'/config/node.php', $data);
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, typ, status) VALUES'
        .' (7, \'\', \'Probe poll\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 30 DAY, \'\', 1, 1)');
    $pdo->exec('UPDATE '.$pre.'nodes SET poll = 7 WHERE id = 102');
    $pdo->exec('UPDATE '.$pre.'nodes SET home = 1 WHERE id IN (101, 105)');
    $st = $pdo->prepare('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (?, \'\', ?, \'\', \'\', \'c\', ?, 1, 0, 0, \'\', \'node.php\', 0, NULL, \'d\', \'rss\', ?)');
    $st->execute([50, 'Node home block', 1, '{"type":["news"],"mode":"home","limit":5}']);
    $st->execute([51, 'Node mixed block', 2, '{"type":[],"mode":"last","limit":5}']);
    $st->execute([52, 'Node broken block', 3, '{"type":["off"],"mode":"last","limit":2}']);
}

# The aggregate of one material and the stored votes and actors of its rating target
function getRouteRate(PDO $pdo, int $id): array {
    $pre = RPREF.'_';
    $cnt = fn(string $tab): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.$tab.' WHERE scope = \'node.news\' AND mid = '.$id)->fetchColumn();
    return [(int)getRouteCol($pdo, $id, 'score'), (int)getRouteCol($pdo, $id, 'ratings'), $cnt('rating_votes'), $cnt('rating_actors')];
}

# The live token a page hands its rating widget, the address of the favorite switch it offers and the header token the switch posts with
function getRoutePageBits(string $html): array {
    $tok = preg_match('#"token": "([A-Za-z0-9]+)"#', $html, $hit) ? $hit[1] : '';
    $fav = preg_match('#hx-post="/(index\.php\?go=1&amp;op=addFavorite[^"]+)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $ftok = preg_match('#op=addFavorite[^"]+"[^>]*"X-CSRF-TOKEN": "([A-Za-z0-9]+)"#', $html, $hit) ? $hit[1] : '';
    return [$tok, $fav, $ftok];
}

# Post the favorite switch the way the star does: an empty body and the token in the header
function getRouteFavPost(string $who, string $path, string $tok): array {
    return getRouteReply($who, 'POST', $path, [], ['X-CSRF-TOKEN: '.$tok]);
}

# The shared rating, the favorites, the poll, search, RSS, the blocks and the settings of the integrations over real HTTP, the sitemap in a child
function getRouteInteg(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $out = [];
    $vote = fn(string $who, string $mod, int $id, string $req, string $tok): int => getRouteReply($who, 'POST', 'index.php?go=1&op=getRatingView',
        ['mod' => $mod, 'id' => (string)$id, 'rate' => '4', 'request' => $req, 'typ' => 'stars', 'token' => $tok])['code'];
    $page = getRouteReply('', 'GET', 'index.php?name=news&op=view&id=102');
    [$tok] = getRoutePageBits($page['body']);
    $out['widgets'] = [$page['code'], str_contains($page['body'], 'data-sl-rate'), str_contains($page['body'], 'Probe poll'), str_contains($page['body'], 'addFavorite'),
        $tok !== ''];
    $docs = getRouteReply('', 'GET', 'index.php?name=docs&op=view&id=201')['body'];
    $out['docsview'] = [str_contains($docs, 'data-sl-rate'), str_contains($docs, 'Probe poll')];
    $out['vote'] = [$vote('', 'node.news', 102, str_repeat('a', 32), $tok), getRouteRate($pdo, 102), $vote('', 'node.news', 102, str_repeat('a', 32), $tok),
        getRouteRate($pdo, 102), $vote('', 'node.news', 102, str_repeat('b', 32), $tok), getRouteRate($pdo, 102), (int)getRouteCol($pdo, 102, 'version')];
    $out['refuse'] = [$vote('', 'node.news', 103, str_repeat('c', 32), $tok), $vote('', 'node.news', 104, str_repeat('c', 32), $tok),
        $vote('', 'node.off', 301, str_repeat('c', 32), $tok), $vote('', 'node.docs', 201, str_repeat('c', 32), $tok), $vote('', 'node.nope', 102, str_repeat('c', 32), $tok),
        $vote('', 'node.news', 102, str_repeat('d', 32), 'bad'), getRouteReply('', 'GET', 'index.php?go=1&op=getRatingView')['code']];
    [$atok] = getRoutePageBits(getRouteReply('anna', 'GET', 'index.php?name=news&op=view&id=101')['body']);
    $out['own'] = [$vote('anna', 'node.news', 101, str_repeat('e', 32), $atok), getRouteRate($pdo, 101), $vote('anna', 'node.news', 103, str_repeat('e', 32), $atok),
        getRouteRate($pdo, 103)];
    $pdo->exec('CREATE TRIGGER '.$pre.'probe_rate BEFORE UPDATE ON '.$pre.'nodes FOR EACH ROW BEGIN IF NEW.id = 105 AND NEW.score <> OLD.score THEN'
        .' SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'probe refuses the aggregate\'; END IF; END');
    $out['rollback'] = [$vote('', 'node.news', 105, str_repeat('f', 32), $tok), getRouteRate($pdo, 105)];
    $pdo->exec('DROP TRIGGER '.$pre.'probe_rate');
    $out['after'] = [$vote('', 'node.news', 105, str_repeat('f', 32), $tok), getRouteRate($pdo, 105)];
    $live = getRouteReply('', 'POST', 'index.php?go=1&op=getRatingView', ['mod' => 'node.news', 'id' => '101', 'rate' => '5', 'request' => str_repeat('9', 32), 'typ' => 'stars',
        'token' => $tok]);
    $out['average'] = [$live['code'], preg_match('#class="sl-urating"[^>]*#', $live['body']) ? '' : 'none',
        preg_match('#<div title="([^"]*)" class="sl-urating"#', $live['body'], $hit) ? $hit[1] : ''];
    $favs = fn(int $uid, int $fid): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'favorites WHERE uid = '.$uid.' AND fid = '.$fid)->fetchColumn();
    [, $afav, $aftok] = getRoutePageBits(getRouteReply('anna', 'GET', 'index.php?name=news&op=view&id=102')['body']);
    $visit = getRouteReply('anna', 'GET', $afav.'&token='.$aftok);
    $plain = $favs(2, 102);
    $one = getRouteFavPost('anna', $afav, $aftok);
    $docfav = str_replace(['id=102', 'mod=news'], ['id=201', 'mod=docs'], $afav);
    getRouteFavPost('anna', $docfav, $aftok);
    getRouteFavPost('anna', str_replace('id=102', 'id=105', $afav), $aftok);
    [, $bfav, $bftok] = getRoutePageBits(getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=102')['body']);
    getRouteFavPost('boris', str_replace('id=102', 'id=104', $bfav), $bftok);
    $out['fav'] = [$afav !== '', $one['code'], str_contains($one['body'], 'sl-fav-on'), $favs(2, 102), $favs(2, 201), $favs(2, 105), $favs(3, 104), $plain, $visit['code'],
        $visit['head']['allow'] ?? ''];
    $list = fn(): string => getRouteReply('anna', 'GET', 'index.php?name=account&op=favorites')['body'];
    $shown = str_contains($list(), 'Beta');
    $pdo->exec('UPDATE '.$pre.'nodes SET status = 0 WHERE id = 102');
    $hidden = str_contains($list(), 'Beta');
    $pdo->exec('UPDATE '.$pre.'nodes SET status = 2 WHERE id = 102');
    $bare = getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=102')['body'].$list();
    $out['favlist'] = [$shown, $hidden, str_contains(getRouteReply('root', 'GET', 'admin.php?name=favorites')['body'], 'Beta'),
        str_contains($bare, 'op=deleteFavorite') && str_contains($bare, 'op=addFavorite'), (bool)preg_match('#href="[^"]*op=(?:add|delete)Favorite#', $bare)];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node');
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'delete', 'id' => ['105'], 'type' => 'news', 'version' => '1',
        'token' => getRouteToken($page['body'], 'delete')]);
    $out['delete'] = [$gone['code'], getRouteCol($pdo, 105, 'id'), $favs(2, 105)];
    $was = (int)getRouteCol($pdo, 102, 'version');
    $page = getRouteReply('root', 'GET', 'admin.php?name=voting');
    $drop = getRouteReply('root', 'POST', 'admin.php', ['name' => 'voting', 'op' => 'delete', 'id' => ['7'], 'token' => getRouteToken($page['body'], 'delete')]);
    $out['poll'] = [$drop['code'], (int)getRouteCol($pdo, 102, 'poll'), (int)getRouteCol($pdo, 102, 'version') - $was,
        (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'voting WHERE id = 7')->fetchColumn(),
        str_contains(getRouteReply('', 'GET', 'index.php?name=news&op=view&id=102')['body'], 'Probe poll')];
    $find = fn(string $who, string $query): string => getRouteReply($who, 'GET', 'index.php?name=search&'.$query)['body'];
    $all = $find('', 'word=intro+of');
    $form = $find('', '');
    $out['search'] = [str_contains($all, 'Beta'), str_contains($all, 'Doc one'), str_contains($all, 'Off one'), str_contains($all, 'Members'), str_contains($all, 'Pending one'),
        str_contains($find('anna', 'word=intro+of'), 'Members'), str_contains($find('', 'mod=docs&word=intro+of'), 'Beta'), str_contains($find('', 'word=_ne'), 'Doc one'),
        str_contains($form, 'value="news"'), str_contains($form, 'value="docs"'), str_contains($form, 'value="off"'), str_contains($form, 'value="help"')];
    $rss = getRouteReply('', 'GET', 'index.php?go=rss&name=news');
    $none = getRouteReply('', 'GET', 'index.php?go=rss&name=docs')['body'];
    $pick = getRouteReply('', 'GET', 'index.php?name=rss')['body'];
    $out['rss'] = [$rss['code'], str_contains($rss['body'], '<title>Beta</title>'), str_contains($rss['body'], 'Members'), str_contains($rss['body'], 'Pending one'),
        str_contains($rss['body'], '/news/view/102'), str_contains($none, '<item>'), str_contains($pick, 'value="news"'), str_contains($pick, 'value="docs"')];
    $blk = getRouteReply('', 'GET', 'index.php?name=rss')['body'];
    $root = getRouteReply('root', 'GET', 'index.php?name=rss')['body'];
    $cut = fn(string $html, string $title): string => (string)strstr((string)strstr($html, $title), '</ol>', true);
    $out['blocks'] = [str_contains($blk, 'Node home block'), str_contains($cut($blk, 'Node home block'), 'Alpha'), str_contains($cut($blk, 'Node home block'), 'Beta'),
        str_contains($cut($blk, 'Node mixed block'), 'Doc one'), str_contains($cut($blk, 'Node mixed block'), 'Beta'), str_contains($blk, 'Node broken block'),
        str_contains($root, 'Node broken block')];
    $edit = getRouteReply('root', 'GET', 'admin.php?name=blocks&op=edit&id=51');
    $post = ['name' => 'blocks', 'op' => 'editsave', 'token' => getRouteToken($edit['body'], 'editsave'), 'bid' => '51', 'bkey' => '', 'title' => 'Node mixed block',
        'bfile' => 'node.php', 'bpos' => 'c', 'oldposition' => 'c', 'weight' => '2', 'status' => '1', 'view' => '0', 'expire' => '0', 'action' => 'd',
        'blockwhere[]' => 'rss'];
    $param = fn(): string => (string)$pdo->query('SELECT param FROM '.$pre.'blocks WHERE id = 51')->fetchColumn();
    $bad = getRouteReply('root', 'POST', 'admin.php', $post + ['ntype[]' => 'off', 'nmode' => 'last', 'nlimit' => '3']);
    $kept = $param();
    $good = getRouteReply('root', 'POST', 'admin.php', $post + ['ntype[]' => 'docs', 'nmode' => 'last', 'nlimit' => '3']);
    $out['editor'] = [$edit['code'], str_contains($edit['body'], 'name="ntype[]"'), str_contains($edit['body'], 'name="nlimit"'), $bad['code'], $kept, $good['code'], $param()];
    $bound =getRouteReply('root', 'POST', 'admin.php', ['blockwhere[]' => 'docs'] + $post + ['ntype[]' => 'docs', 'nmode' => 'last', 'nlimit' => '3']);
    $box = fn(string $val): bool => (bool)preg_match('#name="blockwhere\[\]"\s+value="'.$val.'"#', $edit['body']);
    $out['where'] = [$box('docs'), $box('node'), $bound['code'], (string)$pdo->query('SELECT which FROM '.$pre.'blocks WHERE id = 51')->fetchColumn()];
    $conf = getRouteReply('root', 'GET', 'admin.php?name=search&op=config');
    $save = getRouteReply('root', 'POST', 'admin.php?name=search&op=save', ['token' => getRouteToken($conf['body'], 'ver[docs]'), 'asearch' => '1', 'search' => ['forum', 'voting'],
        'ntype[]' => 'news', 'ver[news]' => '1', 'ver[docs]' => '1', 'slet' => '3', 'slimit' => '500', 'rows' => '1', 'span' => '5']);
    $node = require $work.'/config/node.php';
    $out['toggle'] = [(bool)preg_match('#name="ntype\[\]"\s+value="news"#', $conf['body']), $save['code'], $node['node']['types']['docs']['integrations']['search'] ?? null,
        (int)$pdo->query('SELECT version FROM '.$pre.'node_types WHERE name = \'docs\'')->fetchColumn(), str_contains($find('', 'word=intro+of'), 'Doc one')];
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, typ, status) VALUES'
        .' (21, \'\', \'Quorum open\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 30 DAY, \'\', 1, 1),'
        .' (22, \'news\', \'Quorum bound\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 30 DAY, \'\', 1, 1),'
        .' (23, \'\', \'Quorum closed\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 1 DAY, \'\', 1, 0)');
    $poll = $find('', 'mod=voting&word=Quorum');
    $out['polls'] = [str_contains($poll, 'Quorum open'), str_contains($poll, 'Quorum bound'), str_contains($poll, 'Quorum closed'),
        str_contains($find('', ''), 'value="voting"'), str_contains($find('', 'mod=voting&word=%25'), 'Quorum')];
    $pdo->exec('DELETE FROM '.$pre.'voting WHERE id IN (21, 22, 23)');
    [$one, $two] = [$find('', 'word=intro+of&page=1'), $find('', 'word=intro+of&page=2')];
    $out['paged'] = [str_contains($one, 'Beta'), str_contains($one, 'Alpha'), str_contains($two, 'Alpha'), str_contains($two, 'Beta'), str_contains($one, 'page=2')];
    $pdo->exec('INSERT INTO '.$pre.'node_relations (nid, rid, type, sort) VALUES (102, 101, \'related\', 0)');
    $rel = function (string $html): array {
        $part = preg_match('#</article>\s*<section>.*?</section>#s', $html, $hit) ? $hit[0] : '';
        return [$part !== '', str_contains($part, '>Alpha</a>'), str_contains($part, 'sl-card-reads')];
    };
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, typ, status) VALUES'
        .' (8, \'\', \'Render poll\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 30 DAY, \'\', 1, 1)');
    $pdo->exec('UPDATE '.$pre.'nodes SET poll = 8 WHERE id = 102');
    $plain = getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=102')['body'];
    $node = require $work.'/config/node.php';
    $keep = $node;
    $node['node']['types']['news']['view'] = ['mode' => 'support'];
    setRouteFile($work.'/config/node.php', $node);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $sup = getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=102');
    setRouteFile($work.'/config/node.php', $keep);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out['render'] = [$rel($plain), $sup['code'], str_contains($plain, 'data-sl-rate'), str_contains($plain, 'Render poll')];
    $st = $pdo->prepare('INSERT INTO '.$pre.'nodes (tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (2, 0, 3, \'\', \'127.0.0.1\', ?, \'\', \'\', \'\', 2, \'2026-01-06 10:00:00\')');
    for ($i = 1; $i <= 600; $i++) $st->execute(['Bulk '.$i]);
    $out['sitemap'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' integext 2>&1'), true);
    return $out;
}

# The sitemap of the child: the generator runs against the files of the tree, so the maps and robots.txt of the stand are kept byte for byte and put back afterwards
# Two warm runs, at the configured limits.syncbatch and at 100, answer how many statements more the smaller cursor batches of Node cost
# A multilingual map lists a category of the site language and leaves out one of another language, which a visitor without a language cookie gets as not found
function getRouteIntegData(): array {
    global $db, $conf;
    $keep = [];
    foreach (array_merge([PUBLIC_DIR.'/sitemap.xml', SITEMAP_DIR.'/sitemap.json', PUBLIC_DIR.'/robots.txt'], glob(SITEMAP_DIR.'/*.rows') ?: []) as $file) {
        $keep[$file] = is_file($file) ? [file_get_contents($file), filemtime($file)] : null;
    }
    try {
        $res = addSitemapTask(true);
        $xml = (string)file_get_contents(PUBLIC_DIR.'/sitemap.xml');
        $page = (string)file_get_contents(SITEMAP_DIR.'/sitemap.json');
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $all);
        $locs = array_map('html_entity_decode', $all[1]);
        $has = fn(string $tail): bool => in_array($GLOBALS['conf']['homeurl'].'/'.$tail, $locs, true);
        $out = ['status' => $res['status'], 'count' => $res['extra']['last_url_count'] ?? 0, 'valid' => simplexml_load_string($xml) !== false,
            'raw' => str_contains($xml, '&op='), 'list' => [$has('news'), $has('docs'), $has('off')], 'cats' => [$has('news?cat=1'), $has('news?cat=2')],
            'items' => [$has('news/view/101'), $has('news/view/102'), $has('news/view/103'), $has('news/view/104'), $has('docs/view/201'), $has('off/view/301')],
            'bulk' => count(array_filter($locs, fn($v) => str_contains($v, '/docs/view/'))),
            'page' => [str_contains($page, '"title":"Open"'), str_contains($page, 'Members'),
                str_contains($page, '"Alpha"')], 'parts' => count(glob(BASE_DIR.'/sitemap-*.xml*') ?: [])];
        $data = json_decode($page, true);
        $out['rows'] = [0, 0, 0];
        foreach ($data['secs'] as $sec) {
            foreach (($sec['name'] === 'docs') ? $sec['cats'] : [] as $cat) {
                $rows = file(SITEMAP_DIR.'/'.$data['stamp'].'-docs-'.$cat['id'].'.rows');
                $out['rows'] = [$out['rows'][0] + $cat['count'], max($out['rows'][1], count($cat['rows'])), $out['rows'][2] + count($rows)];
            }
        }
        $num = $db->qnum;
        addSitemapTask(true);
        $wide = $db->qnum - $num;
        $conf['node']['limits']['syncbatch'] = 100;
        $num = $db->qnum;
        $out['batch'] = [addSitemapTask(true)['status'], $db->qnum - $num - $wide];
        $conf['multilingual'] = 1;
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_categories SET lang = :lang WHERE id = 1', ['lang' => 'zz']);
        addSitemapTask(true);
        $out['lang'] = str_contains(html_entity_decode((string)file_get_contents(PUBLIC_DIR.'/sitemap.xml')), '/news?cat=1<');
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_categories SET lang = :lang WHERE id = 1', ['lang' => $conf['language']]);
        addSitemapTask(true);
        $out['lang'] = [$out['lang'], str_contains(html_entity_decode((string)file_get_contents(PUBLIC_DIR.'/sitemap.xml')), '/news?cat=1<')];
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_categories SET lang = \'\' WHERE id = 1');
        $conf['multilingual'] = 0;
        preg_match_all('#^Sitemap:\s*(\S+)#m', (string)file_get_contents(PUBLIC_DIR.'/robots.txt'), $all);
        $out['robots'] = [$all[1] === [$conf['homeurl'].'/sitemap.xml'], str_contains((string)file_get_contents(PUBLIC_DIR.'/robots.txt'), 'Disallow: /setup.php')];
        return $out;
    } finally {
        foreach (glob(SITEMAP_DIR.'/*.rows') ?: [] as $file) if (!isset($keep[$file])) unlink($file);
        foreach ($keep as $file => $old) {
            if ($old === null) {
                if (is_file($file)) unlink($file);
                continue;
            }
            file_put_contents($file, $old[0]);
            touch($file, $old[1]);
        }
    }
}

# The seed of the guards on top of the integrations: the marks of the data update with its step marks, a select field of accounts, a favorite worth points and a limit of two
# It adds a hostile Node title, a script in an intro, three forum topics on a shelf of the site language, the poll screen for docsman and forum shelves of two languages
function addRouteGuardRows(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $steps = (is_file($work.'/config/update.php') ? require $work.'/config/update.php' : [])['update']['steps'] ?? [];
    setRouteFile($work.'/config/update.php', ['update' => ['fields' => '8.0.0', 'points' => '8.0.0', 'ratings' => '8.0.0', 'steps' => $steps]]);
    $item = fn(string $title, int $sort): array => ['title' => $title, 'active' => true, 'sort' => $sort];
    $data = require $work.'/config/fields.php';
    $data['fields']['account'] = ['city' => ['title' => 'City', 'intro' => '', 'type' => 'select', 'default' => '',
        'options' => ['items' => ['north' => $item('North', 10), 'south' => $item('South', 20)]], 'req' => false, 'multi' => false, 'active' => true, 'sort' => 10]];
    setRouteFile($work.'/config/fields.php', $data);
    $data = require $work.'/config/points.php';
    $data['points']['active'] = '1';
    $data['points']['actions']['favorite'] = ['points' => '5', 'period' => '0', 'limit' => '0'];
    setRouteFile($work.'/config/points.php', $data);
    $data = require $work.'/config/favorites.php';
    $data['favorites'] = array_replace($data['favorites'], ['favact' => '1', 'favorites' => '2']);
    setRouteFile($work.'/config/favorites.php', $data);
    $pdo->exec('UPDATE '.$pre.'nodes SET title = \'<img src=x onerror=alert(1)>Beta\', intro = \'[usehtml]<script>noise(3)</script><style>.noise{}</style>[/usehtml]Beta plumage\''
        .' WHERE id = 102');
    $pdo->exec('UPDATE '.$pre.'nodes SET intro = \'<script>alert(2)</script>Gamma\' WHERE id = 105');
    $topic = fn(int $id, string $title, int $stat): string => '('.$id.', 0, 60, 3, \'boris\', \''.$title.'\', NOW() - INTERVAL 1 DAY, \'\', \'\', '
        .'3, \'boris\', NOW() - INTERVAL 1 DAY, '.$stat.')';
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status) VALUES '
        .$topic(7, 'Lamp', 2).', '.$topic(8, 'Desk', 2).', '.$topic(9, 'Hidden', 0));
    $pdo->exec('UPDATE '.$pre.'admins SET modules = \'node-docs,voting\' WHERE id = 4');
    $lang = (string)(require $work.'/config/global.php')['language'];
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, lang) VALUES (60, \'forum\', \'Own shelf\', \'\', \'0|0\', \'0|0\', \'0|0\', '
        .$pdo->quote($lang).'), (61, \'forum\', \'Alien shelf\', \'\', \'0|0\', \'0|0\', \'0|0\', '.$pdo->quote($lang === 'en' ? 'de' : 'en').')');
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, topics, posts, lang) VALUES (70, \'forum\', \'Drifted forum\', \'\', 5, 7, \'\')');
}

# Every control of the first form of a page that posts the given op as the browser sends it, in document order: inputs, checked boxes and the selected option
function getRouteInputs(string $html, string $op): array {
    preg_match_all('#<form\b.*?</form>#s', $html, $all);
    foreach ($all[0] as $form) {
        if (!preg_match('#name="op"\s+value="'.preg_quote($op, '#').'"#', $form)) continue;
        $out = [];
        preg_match_all('#<input\b([^>]*)>|<select\b([^>]*)>(.*?)</select>#s', $form, $tags, PREG_SET_ORDER);
        foreach ($tags as $tag) {
            $attr = ($tag[1] ?? '') !== '' ? $tag[1] : ($tag[2] ?? '');
            $name = preg_match('#name="([^"]*)"#', $attr, $hit) ? html_entity_decode($hit[1], ENT_QUOTES) : '';
            if ($name === '') continue;
            if (isset($tag[3])) {
                $pick = preg_match('#<option\b[^>]*value="([^"]*)"[^>]*\bselected\b#', $tag[3], $hit) || preg_match('#<option\b[^>]*value="([^"]*)"#', $tag[3], $hit);
                if ($pick) $out[] = [$name, html_entity_decode($hit[1], ENT_QUOTES)];
                continue;
            }
            if (preg_match('#type="(?:checkbox|radio)"#', $attr) && !preg_match('#\schecked\b#', $attr)) continue;
            $out[] = [$name, preg_match('#value="([^"]*)"#', $attr, $hit) ? html_entity_decode($hit[1], ENT_QUOTES) : ''];
        }
        return $out;
    }
    return [];
}

# The pairs of a form as the nested array PHP makes of their body, with named controls replaced and the pairs from the first one carrying the cut prefix dropped
function getRoutePairs(array $pairs, array $set = [], string $cut = ''): array {
    $raw = [];
    foreach ($pairs as [$name, $val]) {
        if ($cut !== '' && str_starts_with($name, $cut)) break;
        $raw[] = rawurlencode($name).'='.rawurlencode(array_key_exists($name, $set) ? $set[$name] : $val);
    }
    parse_str(implode('&', $raw), $out);
    return $out;
}

# The fingerprint of the configuration files a fields save writes
function getRouteConf(string $work): array {
    return array_map(fn($v) => sha1_file($work.'/config/'.$v.'.php'), ['fields', 'node']);
}

# The guards over real HTTP: search output, the fields screen, the type of a Node deletion, favorites, Node categories, the head category language
function getRouteGuard(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $out = [];
    $count = fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
    $find = getRouteReply('', 'GET', 'index.php?name=search&word=Beta')['body'];
    $gamma = getRouteReply('', 'GET', 'index.php?name=search&word=Gamma')['body'];
    $out['search'] = [str_contains($find, '&lt;img src=x onerror=alert(1)&gt;'), str_contains($find, '<img src=x'), str_contains($gamma, '&lt;script&gt;alert(2)'),
        str_contains($gamma, '<script>alert(2)'), str_contains($find, 'plumage'), str_contains($find, 'noise')];
    $page = getRouteReply('root', 'GET', 'admin.php?name=fields')['body'];
    $pairs = getRouteInputs($page, 'save');
    $tok = getRouteToken($page, 'save');
    $post = fn(array $set = [], string $cut = ''): array => getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, $set, $cut));
    $was = getRouteConf($work);
    $get = getRouteReply('root', 'GET', 'admin.php?name=fields&op=save&token='.$tok);
    $out['fields']['get'] = [$tok !== '', $get['code'], getRouteConf($work) === $was];
    $cut = $post(['def[account][0][title]' => 'Town'], 'def[node.');
    $out['fields']['cut'] = [$cut['code'], (bool)preg_match('#node\.[a-z0-9]+: form#', $cut['body']), getRouteConf($work) === $was];
    $name = $post(['def[account][0][name]' => 'town']);
    $out['fields']['name'] = [str_contains($name['body'], 'account: city.name'), getRouteConf($work) === $was];
    $key = $post(['def[account][0][items][0][key]' => '', 'def[account][0][items][0][title]' => '']);
    $out['fields']['key'] = [str_contains($key['body'], 'account: city.options.items.north'), getRouteConf($work) === $was];
    $word = $post(['def[account][0][title]' => '_FIELDS_BAD']);
    $out['fields']['word'] = [str_contains($word['body'], 'account: city.title'), getRouteConf($work) === $was];
    $site = $post(['def[account][0][title]' => '_ACCOUNT']);
    $conf = require $work.'/config/fields.php';
    $out['fields']['site'] = [$site['code'], $conf['fields']['account']['city']['title'] ?? ''];
    $page = getRouteReply('root', 'GET', 'admin.php?name=fields')['body'];
    $pairs = getRouteInputs($page, 'save');
    $slot = '';
    foreach ($pairs as [$one]) if (preg_match('#^(def\[node\.docs\]\[\d+\])\[name\]$#', $one, $hit)) $slot = $hit[1];
    $size = $post([$slot.'[name]' => 'size', $slot.'[title]' => 'Size', $slot.'[type]' => 'int', $slot.'[default]' => '9223372036854775807']);
    $conf = require $work.'/config/fields.php';
    $journal = [];
    foreach (is_file($work.'/logs/error_site.log') ? file($work.'/logs/error_site.log', FILE_IGNORE_NEW_LINES) : [] as $line) {
        $one = json_decode($line, true);
        if (($one['msg'] ?? '') === 'Node: a type operation was published') $journal[] = [$one['level'], $one['kind'], $one['name'], $one['old'], $one['new'], $one['aid']];
    }
    $out['fields']['int'] = [$slot !== '', $size['code'], $conf['fields']['node']['docs']['size']['default'] ?? null, $journal];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node')['body'];
    $drop = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'delete', 'id' => ['201'], 'type' => 'news', 'version' => '1',
        'token' => getRouteToken($page, 'delete')]);
    $out['delete'] = [$drop['code'], $count('SELECT COUNT(*) FROM '.$pre.'nodes WHERE id = 201')];
    [, $fav, $ftok] = getRoutePageBits(getRouteReply('anna', 'GET', 'index.php?name=news&op=view&id=102')['body']);
    $try = fn(string $mod, int $id): int => getRouteFavPost('anna', str_replace(['id=102', 'mod=news'], ['id='.$id, 'mod='.$mod], $fav), $ftok)['code'];
    $favs = fn(string $mod): int => $count('SELECT COUNT(*) FROM '.$pre.'favorites WHERE uid = 2 AND modul = \''.$mod.'\'');
    $out['fav'] = [$fav !== '', $try('bogus', 5), $favs('bogus'), $try('forum', 999), $favs('forum'), $try('forum', 9), $try('forum', 7), $try('news', 102), $try('forum', 8),
        $favs('forum'), $favs('news'), $count('SELECT COUNT(*) FROM '.$pre.'points WHERE uid = 2 AND action = \'favorite\''),
        $pdo->query('SELECT source FROM '.$pre.'points WHERE uid = 2 AND action = \'favorite\' ORDER BY source')->fetchAll(PDO::FETCH_COLUMN)];
    $cats = fn(): int => $count('SELECT COUNT(*) FROM '.$pre.'categories');
    $add = fn(string $who, array $row): int => getRouteReply($who, 'POST', 'admin.php', $row + ['name' => 'categories', 'op' => 'addsave', 'title' => 'Probe cat',
        'description' => '', 'imgcat' => '', 'lang' => '', 'status' => '1', 'token' => getRouteToken(getRouteReply($who, 'GET', 'admin.php?name=categories&op=add')['body'],
        'addsave')])['code'];
    $num = $cats();
    $out['cats']['parent'] = [$add('root', ['modul' => 'news', 'cid' => '3']), $cats() - $num];
    $add('root', ['modul' => 'news', 'cid' => '1', 'pview' => ['2|1'], 'pedit' => ['2|1', '2|0'], 'pmod' => ['1|0']]);
    $made = $pdo->query('SELECT parent, pview, pread, pedit, pmod FROM '.$pre.'categories ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM);
    $out['cats']['rights'] = [$cats() - $num, $made];
    $edit = getRouteReply('root', 'GET', 'admin.php?name=categories&op=edit&cid=1')['body'];
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'categories', 'op' => 'save', 'id' => '1', 'modul' => 'news', 'title' => 'Open', 'description' => '',
        'imgcat' => '', 'lang' => '', 'parent' => '0', 'status' => '1', 'ppost' => ['2|1'], 'pread' => ['0|0'], 'token' => getRouteToken($edit, 'save')]);
    $out['cats']['save'] = $pdo->query('SELECT ppost, pread FROM '.$pre.'categories WHERE id = 1')->fetch(PDO::FETCH_NUM);
    $vote = getRouteReply('docsman', 'GET', 'admin.php?name=voting')['body'];
    $gone = getRouteReply('docsman', 'POST', 'admin.php', ['name' => 'voting', 'op' => 'delete', 'id' => ['7'], 'token' => getRouteToken($vote, 'delete')]);
    $out['poll'] = [$gone['code'], (int)getRouteCol($pdo, 102, 'poll'), $count('SELECT COUNT(*) FROM '.$pre.'voting WHERE id = 7')];
    $forum = getRouteReply('root', 'GET', 'admin.php?name=forum')['body'];
    $drift = $count('SELECT topics + posts FROM '.$pre.'categories WHERE id = 70');
    $tab = preg_match('#op=sync"[^>]*data-sl-post="([^"]+)"#', $forum, $hit) ? $hit[1] : '';
    $synced = getRouteReply('root', 'POST', 'admin.php', ['name' => 'forum', 'op' => 'sync', 'token' => $tab]);
    $out['forum'] = [$drift, $synced['code'], $count('SELECT topics + posts FROM '.$pre.'categories WHERE id = 70')];
    $data = require $work.'/config/global.php';
    setRouteFile($work.'/config/global.php', array_replace($data, ['multilingual' => '1']));
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $trail = fn(int $cid): string => preg_match('#"@type":\s*"BreadcrumbList".*?\]#s', getRouteReply('', 'GET', 'index.php?name=forum&cat='.$cid)['body'], $hit) ? $hit[0] : '';
    $out['lang'] = [str_contains($trail(60), 'Own shelf'), str_contains($trail(61), 'Alien shelf')];
    setRouteFile($work.'/config/global.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out['child'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' guardext 2>&1'), true);
    return $out;
}

# The integrity over real HTTP: a manual point correction applies once per form and is checked before the profile is written
# A block save that fails in its last statement takes its parameter back
# The main administrator annuls votes of a disabled material, a type without rating and a disabled type
function getRouteIntact(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $out = [];
    $data = require $work.'/config/update.php';
    setRouteFile($work.'/config/update.php', ['update' => array_replace($data['update'] ?? [], ['points' => '8.0.0'])]);
    $data = require $work.'/config/points.php';
    $data['points']['active'] = '1';
    setRouteFile($work.'/config/points.php', $data);
    $data = require $work.'/config/fields.php';
    $data['fields']['account'] = [];
    setRouteFile($work.'/config/fields.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $count = fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
    $say = fn(array $res): string => preg_match('#<div class="sl-alert-body">(.*?)</div>#s', $res['body'], $hit) ? trim(strip_tags($hit[1])) : '';
    $page = getRouteReply('root', 'GET', 'admin.php?name=account&op=add&id=2')['body'];
    $pairs = getRouteInputs($page, 'addsave');
    $keys = array_column($pairs, 1, 0);
    $save = fn(array $set): array => getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, $set));
    $bal = fn(): array => [(int)$count('SELECT points FROM '.$pre.'users WHERE id = 2'), (int)$count('SELECT COUNT(*) FROM '.$pre.'points WHERE uid = 2 AND action = \'adjust\'')];
    $was = $bal();
    $one = $save(['pdiff' => '5', 'pnote' => 'Probe gift']);
    $two = $save(['pdiff' => '7', 'pnote' => 'Probe gift']);
    $pairs = getRouteInputs($two['body'], 'addsave');
    $fresh = array_column($pairs, 1, 0)['pkey'] ?? '';
    $save = fn(array $set): array => getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, $set));
    $out['adjust'] = [
        'key' => (bool)preg_match('/^[0-9a-f]{32}$/D', $keys['pkey'] ?? ''),
        'codes' => [$one['code'], $two['code']],
        'was' => $was,
        'now' => $bal(),
        'say' => [$say($one), preg_match_all('#<div class="sl-alert-body">(.*?)</div>#s', $two['body'], $hit) ? trim(strip_tags(implode(' ', $hit[1]))) : ''],
        'fresh' => (bool)preg_match('/^[0-9a-f]{32}$/D', $fresh) && $fresh !== ($keys['pkey'] ?? ''),
    ];
    $occ = (string)$count('SELECT occ FROM '.$pre.'users WHERE id = 2');
    $long = $save(['pdiff' => '3', 'pnote' => str_repeat('n', 256), 'occ' => 'Changed long']);
    $tags = $save(['pdiff' => '3', 'pnote' => '<b>bold</b>', 'occ' => 'Changed tags']);
    $out['note'] = ['codes' => [$long['code'], $tags['code']], 'occ' => (string)$count('SELECT occ FROM '.$pre.'users WHERE id = 2') === $occ, 'points' => $bal(),
        'kept' => str_contains($long['body'], 'value="'.($fresh ?: '-').'"'), 'say' => [$say($long), $say($tags)]];
    $page = getRouteReply('root', 'GET', 'admin.php?name=blocks&op=edit&id=50')['body'];
    $form = getRouteInputs($page, 'editsave');
    $param = fn(): string => (string)$count('SELECT param FROM '.$pre.'blocks WHERE id = 50');
    $before = $param();
    $pdo->exec('CREATE TRIGGER '.$pre.'probe_block BEFORE UPDATE ON '.$pre.'blocks FOR EACH ROW BEGIN IF NEW.title = \'Boom\' THEN'
        .' SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'probe refuses the block\'; END IF; END');
    $boom = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($form, ['title' => 'Boom', 'nlimit' => '3']));
    $pdo->exec('DROP TRIGGER '.$pre.'probe_block');
    $out['block']['boom'] = [$form !== [], $boom['code'], $param() === $before, (string)$count('SELECT title FROM '.$pre.'blocks WHERE id = 50')];
    $fine = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($form, ['title' => 'Fine', 'nlimit' => '3']));
    $out['block']['fine'] = [$fine['code'], json_decode($param(), true)['limit'] ?? null, (string)$count('SELECT title FROM '.$pre.'blocks WHERE id = 50')];
    $votes = [];
    foreach ([['', 102], ['boris', 102], ['', 101]] as $i => [$who, $mid]) {
        [$tok] = getRoutePageBits(getRouteReply($who, 'GET', 'index.php?name=news&op=view&id='.$mid)['body']);
        $votes[] = getRouteReply($who, 'POST', 'index.php?go=1&op=getRatingView', ['mod' => 'node.news', 'id' => (string)$mid, 'rate' => '4',
            'request' => str_repeat((string)($i + 1), 32), 'typ' => 'stars', 'token' => $tok])['code'];
    }
    $ids = $pdo->query('SELECT id FROM '.$pre.'rating_votes WHERE scope = \'node.news\' AND mid IN (101, 102) ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $out['votes'] = [$votes, count($ids), getRouteRate($pdo, 102), getRouteRate($pdo, 101)];
    $annul = function (int $vote, int $mid) use ($pdo, $pre): array {
        $page = getRouteReply('root', 'GET', 'admin.php?name=ratings&op=votes&vote='.$vote)['body'];
        $res = getRouteReply('root', 'POST', 'admin.php', ['name' => 'ratings', 'op' => 'annul', 'vote' => (string)$vote, 'reason' => 'probe',
            'token' => getRouteToken($page, 'annul')]);
        return [$res['code'], $pdo->query('SELECT annulled FROM '.$pre.'rating_votes WHERE id = '.$vote)->fetchColumn() !== null, getRouteRate($pdo, $mid)];
    };
    $pdo->exec('UPDATE '.$pre.'nodes SET status = 0 WHERE id = 102');
    $out['annul']['material'] = $annul((int)($ids[0] ?? 0), 102);
    $pdo->exec('UPDATE '.$pre.'nodes SET status = 2 WHERE id = 102');
    $keep = (string)file_get_contents($work.'/config/node.php');
    $data = require $work.'/config/node.php';
    $data['node']['types']['news']['features']['rating'] = false;
    setRouteFile($work.'/config/node.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out['annul']['rating'] = $annul((int)($ids[1] ?? 0), 102);
    file_put_contents($work.'/config/node.php', $keep);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $pdo->exec('UPDATE '.$pre.'node_types SET active = 0 WHERE name = \'news\'');
    $out['annul']['type'] = $annul((int)($ids[2] ?? 0), 101);
    $pdo->exec('UPDATE '.$pre.'node_types SET active = 1 WHERE name = \'news\'');
    $out['annul']['again'] = $annul((int)($ids[0] ?? 0), 102);
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pread, lang) VALUES (90, \'docs\', \'Broken\', \'\', \'0|0\', \'\')');
    $pdo->exec('UPDATE '.$pre.'node_types SET version = version + 1 WHERE name = \'docs\'');
    $tok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=categories&op=add')['body'], 'addsave');
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'categories', 'op' => 'delete', 'id' => '90', 'modul' => 'docs', 'token' => $tok]);
    $pdo->exec('UPDATE '.$pre.'node_types SET version = version - 1 WHERE name = \'docs\'');
    $out['broken'] = [$tok !== '', $gone['code'], (int)$count('SELECT COUNT(*) FROM '.$pre.'categories WHERE id = 90')];
    $again = getRouteReply('root', 'POST', 'admin.php', ['name' => 'categories', 'op' => 'delete', 'id' => '90', 'modul' => 'docs', 'token' => $tok]);
    $out['broken'][] = [$again['code'], (int)$count('SELECT COUNT(*) FROM '.$pre.'categories WHERE id = 90')];
    $data = require $work.'/config/favorites.php';
    $data['favorites'] = array_replace($data['favorites'], ['favact' => '1', 'favorites' => '2']);
    setRouteFile($work.'/config/favorites.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $pdo->exec('DELETE FROM '.$pre.'favorites WHERE uid = 2');
    $pdo->exec('INSERT INTO '.$pre.'favorites (uid, fid, modul, time) VALUES (2, 104, \'news\', NOW())');
    [, $fav, $ftok] = getRoutePageBits(getRouteReply('anna', 'GET', 'index.php?name=news&op=view&id=101')['body']);
    $hold = proc_open([PHP_BINARY, __FILE__, $work, 'favhold', $GLOBALS['rbase']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $held = trim((string)fgets($pipes[1]));
    $star = getRouteFavPost('anna', $fav, $ftok);
    proc_close($hold);
    $out['favrace'] = [$fav !== '', $held, $star['code'], (int)$count('SELECT COUNT(*) FROM '.$pre.'favorites WHERE uid = 2'),
        (int)$count('SELECT COUNT(*) FROM '.$pre.'favorites WHERE uid = 2 AND fid = 101')];
    $ring = fn(int $id, int $up, int $num): string => '('.$id.', \'news\', \'Ring '.$id.'\', \'\', '.$up.', '.$num.', \'0|0\', \'0|0\', \'0|0\', \'\')';
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, parent, ordern, pview, pread, ppost, lang) VALUES '.$ring(95, 96, 0).', '.$ring(96, 95, 0).', '
        .$ring(97, 999, 5).', '.$ring(98, 97, 1));
    $pdo->exec('UPDATE '.$pre.'nodes SET cid = 95 WHERE id = 102');
    foreach (glob($work.'/cache/data/*') ?: [] as $one) if (is_file($one)) unlink($one);
    $start = microtime(true);
    $cat = getRouteReply('root', 'GET', 'admin.php?name=categories&op=edit&cid=95');
    $rss = getRouteReply('', 'GET', 'index.php?name=rss&mod=news');
    $sheet = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id=102')['body'];
    $out['ring'] = [$cat['code'], str_contains($cat['body'], 'Ring 96'), $rss['code'], str_contains($rss['body'], 'Ring 96'),
        (bool)preg_match('#name="cid" value="95"[^>]*\bchecked#', $sheet), microtime(true) - $start < 30,
        strpos($sheet, 'value="97"') < strpos($sheet, 'value="98"'), (bool)preg_match('#--sl-d-depth: 1"><label[^>]*><input type="checkbox" name="cids\[\]" value="98"#', $sheet)];
    return $out;
}

# The service side in a child that boots the core, where only a main administrator reaches the category screen: a moderator of docs creates a category of docs
# The moderator is refused one of news without a row, and an administrator context without the right of polls is refused a poll before any statement
function getRouteGuardData(): array {
    global $db, $fld;
    $ctx = fn(array $mods): NodeContext => new NodeContext(0, [], 4, $mods, false, false, '127.0.0.1', '');
    $row = ['title' => 'Child cat', 'intro' => '', 'img' => '', 'lang' => '', 'parent' => 0, 'status' => 1, 'pview' => '0|0', 'pread' => '0|0', 'ppost' => '0|0',
        'preply' => '0|0', 'pedit' => '3|0', 'pdelete' => '3|0', 'pmod' => '3|0'];
    $cats = fn(): int => (int)$db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_categories')->fetchColumn();
    $num = $cats();
    $out = ['other' => getRouteCall(fn() => (new NodeService($db, $ctx(['docs']), $fld))->addNodeCategory(['modul' => 'news'] + $row))];
    $out['own'] = getRouteCall(fn() => (new NodeService($db, $ctx(['docs']), $fld))->addNodeCategory(['modul' => 'docs'] + $row) > 0);
    $out['rows'] = $cats() - $num;
    $db->setSqlBegin();
    $out['poll'] = getRouteCall(fn() => (new NodeService($db, $ctx(['docs']), $fld))->deleteNodePoll(7));
    $db->setSqlRollback();
    return $out;
}

# The public form on the integration types: news open to guests under review, an inactive and a link role beside its two, the write window of one minute
# News gets a rule without guest upload and with two files a request, the materials of the stand older than the window, and a published title with an ampersand
# For the categories and links of the form news gets the tree, a scheduled material 107, a members-only category Secret, a category Lobby for every writer and a shown Open
function addRouteSecureTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['limits']['send'] = 60;
    $data['node']['types']['news']['workflow'] = ['access' => 'all'];
    $data['node']['types']['news']['assets']['old'] = getRouteRole('Old', 'download', [], 1, false, false, 2) + ['active' => false];
    $data['node']['types']['news']['assets']['site'] = getRouteRole('Site', 'link', ['file'], 1, true, false, 3);
    $data['node']['types']['news']['features']['tree'] = true;
    setRouteFile($work.'/config/node.php', $data);
    $data = require $work.'/config/uploads.php';
    $rule = explode('|', $data['uploads']['news']);
    [$rule[5], $rule[9], $rule[10]] = ['2', '1', '0'];
    $data['uploads']['news'] = implode('|', $rule);
    setRouteFile($work.'/config/uploads.php', $data);
    $pdo->exec('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (106, 1, 0, 2, \'\', \'127.0.0.1\', \'Q&A probe\', \'intro of 106\', \'Body of 106\', \'\', 2, \'2026-01-08 10:00:00\'),'
        .' (107, 1, 0, 2, \'\', \'127.0.0.1\', \'Later\', \'intro of 107\', \'Body of 107\', \'\', 2, NOW() + INTERVAL 1 DAY)');
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, lang) VALUES (4, \'news\', \'Secret\', \'\', \'1|0\', \'0|0\', \'0|0\', \'\'),'
        .' (5, \'news\', \'Lobby\', \'\', \'0|0\', \'0|0\', \'0|0\', \'\')');
    $pdo->exec('UPDATE '.$pre.'categories SET pview = \'0|0\' WHERE id = 1');
    $pdo->exec('UPDATE '.$pre.'nodes SET created = NOW() - INTERVAL 1 DAY');
}

# Switch the captcha of comments on or off in the scratch configuration and drop the merged cache, so the next request reads it
function setRouteCaptcha(string $work, bool $on): void {
    $data = require $work.'/config/security.php';
    $data['security']['captcha'] = array_replace($data['security']['captcha'], ['active' => $on ? '1' : '0', 'provider' => 'altcha', 'comments' => '1']);
    setRouteFile($work.'/config/security.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# Solve the challenge the captcha route hands one visitor, as the widget does: the number whose hash with the salt is the challenge, sent back signed
function getRouteAltcha(string $who): string {
    $task = json_decode(getRouteReply($who, 'GET', 'index.php?go=captcha&act=comment')['body'], true);
    if (!is_array($task)) return '';
    for ($num = 0; $num <= (int)$task['maxnumber']; $num++) {
        if (hash('sha256', $task['salt'].$num) !== $task['challenge']) continue;
        return base64_encode((string)json_encode(['algorithm' => $task['algorithm'], 'challenge' => $task['challenge'], 'number' => $num, 'salt' => $task['salt'],
            'signature' => $task['signature']]));
    }
    return '';
}

# The public form: the upload right, the role and request limits of a file, the write window, the captcha of a guest, the closed category and search
# Then come the categories the form offers, related and parent links to materials the writer may not read, the escaped title of the pending notice, the profile import
function getRouteSecure(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $count = fn(string $table): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.$table)->fetchColumn();
    $files = fn(): int => count(glob($work.'/uploads/node/news/*-*.*') ?: []);
    $form = fn(string $who): string => getRouteReply($who, 'GET', 'index.php?name=news&op=add')['body'];
    $send = fn(string $who, array $post): int => getRouteReply($who, 'POST', 'index.php?name=news&op=add', $post)['code'];
    $file = fn(): CURLFile => new CURLFile($work.'/upload.png', 'image/png', 'upload.png');
    $row = fn(int $idx, string $role): array => ['asset['.$idx.'][role]' => $role, 'asset['.$idx.'][id]' => '', 'afile'.$idx => $file()];
    $out = [];
    $gtok = getRouteToken($form(''), 'name="action"');
    $atok = getRouteToken($form('anna'), 'name="action"');
    $base = ['title' => 'Secure one', 'intro' => 'Intro', 'body' => 'Body', 'action' => 'preview'];
    $try = function (string $who, string $tok, array $rows) use ($base, $send, $files): array {
        $was = $files();
        return [$send($who, $base + ['token' => $tok, 'aname' => 'Guest'] + $rows), $files() - $was];
    };
    $out['upload'] = [
        'guest' => $try('', $gtok, $row(0, 'cover')),
        'user' => $try('anna', $atok, $row(0, 'cover')),
        'role' => $try('anna', $atok, $row(0, 'cover') + $row(1, 'cover')),
        'request' => $try('anna', $atok, $row(0, 'cover') + $row(1, 'files') + $row(2, 'files')),
        'inactive' => $try('anna', $atok, $row(0, 'old')),
        'link' => $try('anna', $atok, $row(0, 'site')),
    ];
    $was = $count('nodes');
    $first = $send('anna', ['title' => 'Window one', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $atok]);
    $again = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', ['title' => 'Window two', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $atok]);
    $mtok = getRouteToken($form('moder'), 'name="action"');
    $moder = $send('moder', ['title' => 'Window moder', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $mtok]);
    $out['window'] = [$first, $again['code'], $moder, $count('nodes') - $was];
    $pdo->exec('UPDATE '.$pre.'nodes SET created = NOW() - INTERVAL 1 DAY');
    setRouteCaptcha($work, true);
    $page = $form('');
    $gtok = getRouteToken($page, 'name="action"');
    $post = ['title' => 'Guest one', 'aname' => 'Guest', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $gtok, 'sl_ct' => getRouteField($page, 'sl_ct')];
    [$rows, $mails] = [$count('nodes'), $count('mail')];
    $bad = base64_encode('{"algorithm":"SHA-256","challenge":"00","number":1,"salt":"x","signature":"00"}');
    $out['captcha'] = [str_contains($page, 'altcha'), str_contains($form('anna'), 'altcha'), $send('', $post), $send('', $post + ['altcha' => $bad]),
        $count('nodes') - $rows, $count('mail') - $mails];
    sleep(2);
    $good = $send('', $post + ['altcha' => getRouteAltcha('')]);
    $out['captcha'][] = $good;
    $out['captcha'][] = $count('nodes') - $rows;
    $out['captcha'][] = $count('mail') > $mails;
    setRouteCaptcha($work, false);
    $find = getRouteReply('', 'GET', 'index.php?name=search&word=probe')['body'];
    $out['search'] = [str_contains($find, 'title="Q&amp;A probe"'), str_contains($find, 'Q&amp;amp;A')];
    $has = fn(string $html, int $cid): bool => str_contains($html, 'name="cid" value="'.$cid.'"');
    [$gform, $aform] = [$form(''), $form('anna')];
    $out['cats'] = [$has($gform, 5), $has($gform, 4), $has($gform, 1), $has($aform, 4), $has($aform, 1)];
    $gtok = getRouteToken($gform, 'name="action"');
    $atok = getRouteToken($aform, 'name="action"');
    $look = fn(string $who, string $tok, string $key, int $rid): int => $send($who, $base + ['token' => $tok, 'aname' => 'Guest', $key => (string)$rid]);
    $out['refs'] = [
        'guest' => array_map(fn(int $rid): array => [$look('', $gtok, 'relrel', $rid), $look('', $gtok, 'relparent', $rid)], [999, 103, 107, 105]),
        'user' => [$look('anna', $atok, 'relrel', 103), $look('anna', $atok, 'relparent', 107)],
    ];
    $out['hidden'] = [$look('', $gtok, 'cid', 4), $look('anna', $atok, 'cid', 4)];
    $pdo->exec('UPDATE '.$pre.'nodes SET created = NOW() - INTERVAL 1 DAY');
    $evil = '<a href="x">t</a>';
    $made = $send('', ['title' => $evil, 'aname' => 'Guest', 'intro' => '', 'body' => '', 'action' => 'submit', 'token' => $gtok]);
    $st = $pdo->prepare('SELECT body FROM '.$pre.'mail WHERE title LIKE ? ORDER BY id DESC LIMIT 1');
    $st->execute(['%'.$evil]);
    $body = (string)$st->fetchColumn();
    $out['mail'] = [$made, $body !== '', str_contains($body, htmlspecialchars($evil, ENT_QUOTES)), str_contains($body, $evil)];
    $admin = getRouteReply('root', 'GET', 'admin.php?name=node&op=import')['body'];
    $prof = getRouteReply('root', 'GET', 'admin.php?name=node&op=export&type=docs')['body'];
    $types = fn(): int => $count('node_types');
    $load = function (string $ext, ?string $body = null) use ($work, $prof, $admin): array {
        file_put_contents($work.'/profile.'.$ext, $body ?? $prof);
        $got = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'import', 'token' => getRouteToken($admin, 'import'), 'tname' => 'docsc'.$ext[0],
            'file' => new CURLFile($work.'/profile.'.$ext, 'application/json', 'profile.'.$ext)]);
        return [$got['code'], preg_match('#class="sl-alert-body">\s*(.*?)\s*</div>#s', $got['body'], $hit) ? $hit[1] : ''];
    };
    $was = $types();
    $txt = $load('txt');
    $big = $load('json', str_repeat(' ', 1048577));
    $bad = $load('json', '{');
    $out['importtext'] = [$txt, $big, $bad, $types() - $was];
    $out['import'] = [str_starts_with(ltrim($prof), '{'), $txt[0], $types() - $was, $load('json')[0], $types() - $was];
    return $out;
}

# The document tree: docs gets the tree and related links, two branches under Guide, a pending root Hidden with the published child Orphan
# The plain root Doc one of the shared rows stands beside them, with one related link of Config, so the view reads its related cards as well
function addRouteTreeTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['types']['docs']['features'] = getRouteFeatures(['related', 'tree']);
    setRouteFile($work.'/config/node.php', $data);
    $rows = [202 => ['Guide', 2], 203 => ['Install & run', 2], 204 => ['Config', 2], 205 => ['Advanced', 2], 206 => ['Hidden', 1], 207 => ['Orphan', 2]];
    $st = $pdo->prepare('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (?, 2, 0, 3, \'\', \'127.0.0.1\', ?, ?, ?, \'\', ?, ?)');
    foreach ($rows as $id => [$title, $state]) $st->execute([$id, $title, 'intro of '.$id, 'Body of '.$id, $state, ($state === 2) ? '2026-01-06 10:00:00' : null]);
    $pdo->exec('INSERT INTO '.$pre.'node_relations (nid, rid, type, sort) VALUES (203, 202, \'parent\', 0), (204, 202, \'parent\', 0), (205, 204, \'parent\', 0),'
        .' (207, 206, \'parent\', 0), (204, 201, \'related\', 0)');
}

# The branch block of one answered material read back from its markup: the trail, the level, the children of the current one, the current one and the neighbours
function getRouteTreeNav(string $html): array {
    if (!preg_match('#<nav class="sl-node-tree".*?</nav>#s', $html, $hit)) return [];
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$hit[0]);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $text = fn(string $path): array => array_map(fn($v) => trim($v->textContent), iterator_to_array($xp->query($path)));
    return [
        'path' => $text('//p[@class="sl-category-nav"]/*[contains(@class, "sl-crumb") and not(contains(@class, "sl-crumb-sep"))]'),
        'items' => $text('//ol[@class="sl-list"]/li/*[1]'),
        'kids' => $text('//ol[@class="sl-sublist"]/li/a'),
        'cur' => $text('//*[@aria-current="page"]'),
        'prev' => $text('//a[@rel="prev"]'),
        'next' => $text('//a[@rel="next"]'),
        'more' => count($text('//p[@class="sl-node-tree-more"]')),
        'first' => implode('', $text('//ol[@class="sl-list"]/@style')),
    ];
}

# The document tree over real requests: the branch, the trail and the neighbours of the reading order, a pending parent that stays hidden
# It also reads the pending root itself for the moderator of docs, a type without the tree and one escaping of a title
# The child treeext counts the statements before and after the type outgrows one batch of getNodeTree()
function getRouteTree(PDO $pdo): array {
    global $rwork;
    $page = fn(string $who, int $id): array => getRouteReply($who, 'GET', 'index.php?name=docs&op=view&id='.$id);
    $count = fn(): array => json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($rwork).' treeext 2>&1'), true) ?? [];
    $out = [];
    foreach ([201, 204, 205, 207] as $id) {
        $one = $page('', $id);
        $out['nav'][$id] = [$one['code'], getRouteTreeNav($one['body'])];
    }
    $mid = $page('', 204)['body'];
    $out['escape'] = [str_contains($mid, '>Install &amp; run</a>'), str_contains($mid, '&amp;amp;')];
    $out['hidden'] = [str_contains($page('', 207)['body'], '/docs/view/206'), $page('', 206)['code']];
    $mod = $page('docsman', 206);
    $out['moder'] = [$mod['code'], getRouteTreeNav($mod['body'])];
    $news = getRouteReply('', 'GET', 'index.php?name=news&op=view&id=101');
    $out['plain'] = [$news['code'], str_contains($news['body'], 'sl-node-tree')];
    $out['sql'][] = $count();
    $pdo->exec('INSERT INTO '.RPREF.'_nodes (tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' SELECT 2, 0, 3, \'\', \'127.0.0.1\', CONCAT(\'Zulu \', seq), \'\', \'\', \'\', 2, \'2026-01-06 10:00:00\' FROM seq_1_to_600');
    $pdo->exec('INSERT INTO '.RPREF.'_node_relations (nid, rid, type, sort) SELECT id, 205, \'parent\', 0 FROM '.RPREF.'_nodes'
        .' WHERE tid = 2 AND title LIKE \'Zulu %\' AND CAST(SUBSTRING(title, 6) AS UNSIGNED) <= 25');
    $mid = (int)$pdo->query('SELECT id FROM '.RPREF.'_nodes WHERE title = \'Zulu 300\'')->fetchColumn();
    $wide = fn(int $id): array => array_map(fn($v) => is_array($v) ? count($v) : $v, getRouteTreeNav($page('', $id)['body']));
    $out['wide'] = ['edge' => $wide(207), 'middle' => $wide($mid), 'kids' => $wide(205), 'cur' => getRouteTreeNav($page('', $mid)['body'])['items'][10] ?? ''];
    $out['sql'][] = $count();
    return $out;
}

# The statements of one view of Config as a guest through the real helpers of the controller: the type, the material and its related cards, then the tree read apart
function getRouteTreeData(): array {
    global $db;
    define('ADMIN_FILE', true);
    require_once BASE_DIR.'/modules/node/index.php';
    $num = $db->qnum;
    $query = getNodeReader();
    $type = $query->getNodeType('docs');
    $node = $query->getNode(204, $type);
    $refs = [];
    foreach ($node->rels ?? [] as $rel) if ($rel->type === 'related') $refs[$rel->rid] = 'docs';
    if ($refs) $query->getNodeTargetList($refs);
    $view = $db->qnum - $num;
    $num = $db->qnum;
    $data = getNodeTreeData($query, $type, $node);
    return ['view' => $view, 'tree' => $db->qnum - $num, 'items' => array_column($data['items'] ?? [], 'title'), 'next' => $data['next_title'] ?? ''];
}

# The display modes: news on article, docs on docs, and three more types - faq, files with a cover and a download role, media with a poster
# Media also has a player source, a gallery and the field year; two materials each, one media material with a poster and one with a gallery image only
function addRouteModeTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['types']['news']['view'] = ['mode' => 'article'];
    $data['node']['types']['docs']['view'] = ['mode' => 'docs'];
    $data['node']['types']['docs']['list'] = ['views' => ['list', 'rail']];
    $data['node']['types']['news']['list']['views'] = ['cards', 'compact', 'tiles'];
    $data['node']['types']['faq'] = ['version' => 1, 'view' => ['mode' => 'faq'], 'features' => getRouteFeatures([])];
    $data['node']['types']['files'] = ['version' => 1, 'view' => ['mode' => 'files'], 'features' => getRouteFeatures([]), 'assets' => ['cover' => getRouteRole('Cover',
        'image', ['image'], 1, false, false, 0), 'download' => getRouteRole('Download', 'download', [], 3, true, true, 1)]];
    $data['node']['types']['media'] = ['version' => 1, 'view' => ['mode' => 'media'], 'features' => getRouteFeatures([]), 'assets' => ['poster' => getRouteRole('Poster',
        'none', ['image'], 1, false, false, 0), 'source' => getRouteRole('Source', 'player', ['video', 'audio'], 1, true, false, 1), 'gallery' => getRouteRole('Gallery',
        'gallery', ['image'], 5, false, false, 2)]];
    setRouteFile($work.'/config/node.php', $data);
    $data = require $work.'/config/fields.php';
    $data['fields']['node']['media'] = ['year' => ['title' => 'Year', 'intro' => '', 'type' => 'int', 'default' => null, 'options' => ['min' => 1, 'max' => 9999],
        'req' => false, 'multi' => false, 'active' => true, 'sort' => 10]];
    setRouteFile($work.'/config/fields.php', $data);
    $data = require $work.'/config/uploads.php';
    $rate = require $work.'/config/ratings.php';
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    foreach (['faq', 'files', 'media'] as $name) {
        $data['uploads'][$name] = $data['uploads']['all'];
        $rate['ratings']['node.'.$name] = ['active' => '1', 'period' => '2592000', 'detail' => '1', 'guests' => '1'];
        mkdir($work.'/uploads/node/'.$name.'/thumb', 0777, true);
    }
    setRouteFile($work.'/config/uploads.php', $data);
    setRouteFile($work.'/config/ratings.php', $rate);
    file_put_contents($work.'/uploads/node/files/pack-eeeeeeeeee.zip', str_repeat('0123456789', 200));
    foreach (['files/cover-hhhhhhhhhh.png', 'media/poster-ffffffffff.png', 'media/shot-iiiiiiiiii.png'] as $one) file_put_contents($work.'/uploads/node/'.$one, $png);
    file_put_contents($work.'/uploads/node/media/clip-gggggggggg.mp4', str_repeat("\0", 64));
    $pdo->exec('INSERT INTO '.$pre.'node_types (id, name, title, intro, ext, active, sort, version) VALUES (5, \'faq\', \'FAQ\', \'\', \'\', 1, 50, 1),'
        .' (6, \'files\', \'Files\', \'\', \'\', 1, 60, 1), (7, \'media\', \'Media\', \'\', \'\', 1, 70, 1)');
    $rows = [
        501 => [5, 'How to reset a password?', 'Open the profile and choose Security.', ''],
        502 => [5, 'Why no mail arrives?', 'Check the spam folder and the SMTP settings.', ''],
        601 => [6, 'Release pack', 'The archive of a clean installation.', ''],
        602 => [6, 'Patch notes', 'Only the notes, no file yet.', ''],
        701 => [7, 'Overview video', 'What is new in ten minutes.', '{"year":2026}'],
        702 => [7, 'Gallery only', 'Stills without a poster.', ''],
    ];
    $st = $pdo->prepare('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (?, ?, 0, 3, \'\', \'127.0.0.1\', ?, ?, ?, ?, 2, ?)');
    foreach ($rows as $id => [$tid, $title, $intro, $field]) $st->execute([$id, $tid, $title, $intro, 'Body of '.$id, $field, '2026-01-0'.($id % 10).' 10:00:00']);
    $pdo->exec('INSERT INTO '.$pre.'node_assets (id, nid, kind, role, src, name, intro, mime, size, width, height, hits, sort) VALUES'
        .' (11, 601, \'image\', \'cover\', \'cover-hhhhhhhhhh.png\', \'cover.png\', \'\', \'image/png\', 70, 1, 1, 0, 0),'
        .' (12, 601, \'file\', \'download\', \'pack-eeeeeeeeee.zip\', \'pack.zip\', \'\', \'application/zip\', 2000, NULL, NULL, 318, 1),'
        .' (13, 701, \'image\', \'poster\', \'poster-ffffffffff.png\', \'poster.png\', \'\', \'image/png\', 70, 1, 1, 0, 0),'
        .' (14, 701, \'video\', \'source\', \'clip-gggggggggg.mp4\', \'clip.mp4\', \'\', \'video/mp4\', 64, NULL, NULL, 0, 1),'
        .' (15, 701, \'image\', \'gallery\', \'shot-iiiiiiiiii.png\', \'shot.png\', \'\', \'image/png\', 70, 1, 1, 0, 2),'
        .' (16, 702, \'image\', \'gallery\', \'shot-iiiiiiiiii.png\', \'still.png\', \'\', \'image/png\', 70, 1, 1, 0, 0)');
}

# The markup of one mode read back from a page: the elements of the marked class, their tags, and the titles, chips, resource links, images and foot buttons inside them
function getRouteModeBits(string $html, string $mark): array {
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $in = '//*[contains(concat(" ", @class, " "), " '.$mark.' ")]';
    $list = iterator_to_array($xp->query($in));
    $text = fn(string $path): array => array_map(fn($v) => trim($v->textContent), iterator_to_array($xp->query($in.$path)));
    return ['count' => count($list), 'tags' => array_values(array_unique(array_map(fn($v) => $v->nodeName, $list))), 'titles' => $text('//*[contains(@class, "sl-title")]'),
        'chips' => $text('//*[contains(@class, "sl-chip")]'), 'links' => $text('//a[contains(@href, "/asset/")]/@href'), 'images' => $text('//img/@src'),
        'buttons' => count($xp->query($in.'//*[contains(@class, "sl-meta-foot")]//a[contains(@class, "sl-but")]'))];
}

# The order of the marks inside one answered page, each by the offset of its first occurrence, missing marks last
function getRouteModeOrder(string $html, array $marks): array {
    $pos = [];
    foreach ($marks as $one) $pos[$one] = strpos($html, $one);
    $pos = array_filter($pos, fn($v) => $v !== false);
    asort($pos);
    return array_keys($pos);
}

# The display modes over real requests: every list and one view of each type, read back by the classes of its mode; article keeps the base set beside the head, part and foot
# The related cards of a media material come in the grid of its mode as well
function getRouteModes(PDO $pdo): array {
    $pdo->exec('INSERT INTO '.RPREF.'_node_relations (nid, rid, type, sort) VALUES (701, 702, \'related\', 0)');
    $get = fn(string $path): array => getRouteReply('', 'GET', $path);
    $out = [];
    foreach (['news', 'docs', 'faq', 'files', 'media'] as $name) {
        $one = $get('index.php?name='.$name);
        $out['list'][$name] = [$one['code'], preg_match('/class="[^"]*sl-node-(?!head|list"|foot"|more")/', $one['body']) === 1,
            substr_count($one['body'], 'class="sl-pane sl-post sl-card"')];
    }
    $one = $get('index.php?name=news&op=view&id=101');
    $out['news'] = [$one['code'], preg_match('/class="[^"]*sl-node-(?!head|list"|foot"|more")/', $one['body']) === 1];
    $out['docs'] = getRouteModeBits($get('index.php?name=docs')['body'], 'sl-node-toc');
    $one = $get('index.php?name=docs&op=view&id=201')['body'];
    $out['docsview'] = [str_contains($one, 'sl-views'), str_contains($one, 'sl-author'), str_contains($one, 'sl-date')];
    $out['faq'] = getRouteModeBits($get('index.php?name=faq')['body'], 'sl-node-faq');
    $one = $get('index.php?name=faq&op=view&id=501')['body'];
    $out['faqview'] = [str_contains($one, '<h1 class="sl-pane-title">How to reset a password?</h1>'), str_contains($one, 'sl-views'), str_contains($one, 'sl-author')];
    $out['files'] = getRouteModeBits($get('index.php?name=files')['body'], 'sl-node-file');
    $out['filesview'] = getRouteModeOrder($get('index.php?name=files&op=view&id=601')['body'], ['sl-entry-content', 'bi-download']);
    $out['media'] = getRouteModeBits($get('index.php?name=media')['body'], 'sl-node-tile');
    $out['grid'] = substr_count($get('index.php?name=media')['body'], 'class="sl-node-tiles"');
    $one = $get('index.php?name=media&op=view&id=701')['body'];
    $out['mediaview'] = [getRouteModeOrder($one, ['sl-entry-content', '<video']), substr_count($one, 'class="sl-node-tiles"'),
        getRouteModeBits($one, 'sl-node-tile')['titles']];
    return $out;
}

# The views of a list over real requests: the switch offers the views of the type, and a POST with its own token sets the view of the visitor and returns to the list
# A view the type does not offer, the token of another form and a cookie outside the views leave the view as it was or the first one; a type of one view draws no switch
function getRouteLooks(): array {
    $get = fn(string $path, string $who = 'looker', array $head = []): array => getRouteReply($who, 'GET', $path, [], $head);
    $read = fn(string $html): array => [preg_match_all('#name="view" value="([a-z]+)"#', $html, $all) ? $all[1] : [],
        preg_match('#name="view" value="([a-z]+)"[^>]*aria-pressed="true"#', $html, $one) ? $one[1] : '',
        preg_match('#class="sl-(node-compact|node-row|node-tiles|duo sl-node-rail)"#', $html, $box) ? $box[1] : ''];
    $page = $get('index.php?name=news&page=2')['body'];
    $tok = getRouteToken($page, 'data-sl-knob="view"');
    $post = fn(string $view, string $token): array => getRouteReply('looker', 'POST', 'index.php?name=news&page=2', ['token' => $token, 'view' => $view]);
    $set = $post('compact', $tok);
    $out = ['news' => [$read($page), $set['code'], $set['head']['location'] ?? '', $read($get('index.php?name=news')['body'])]];
    $post('rail', $tok);
    $post('tiles', getRouteToken($page, 'mode'));
    $out['keep'] = $read($get('index.php?name=news')['body']);
    $out['stale'] = $read($get('index.php?name=news', 'stale', ['Cookie: slaed-view-news=rail'])['body']);
    $docs = $get('index.php?name=docs', 'reader')['body'];
    getRouteReply('reader', 'POST', 'index.php?name=docs', ['token' => getRouteToken($docs, 'data-sl-knob="view"'), 'view' => 'rail']);
    $rail = $get('index.php?name=docs', 'reader')['body'];
    $out['docs'] = [$read($docs), $read($rail), substr_count($rail, 'data-sl-tab-panel="node-201"'), substr_count($rail, 'data-sl-tab-link')];
    $out['faq'] = $read($get('index.php?name=faq')['body']);
    return $out;
}

# The live list over real requests: an htmx request gets the part alone headed by the title of the list, a plain one the whole page, and both vary by that header
# The part is the history element of its swaps with its boosted regions; "Show more" links the next page, and the last page has none
function getRouteLive(): array {
    $get = fn(string $path, array $head = []): array => getRouteReply('', 'GET', $path, [], $head);
    $title = fn(string $html): string => preg_match('#<title>(.*?)</title>#s', $html, $hit) ? $hit[1] : '';
    $more = fn(string $html): string => preg_match('#<a id="sl-node-more" href="([^"]+)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $full = $get('index.php?name=news&page=2');
    $part = $get('index.php?name=news&page=2', ['HX-Request: true']);
    $first = $get('index.php?name=news', ['HX-Request: true'])['body'];
    return [
        'part' => [$part['code'], str_starts_with($part['body'], '<title>'), str_contains($part['body'], '<div id="sl-node-list"'), str_contains($part['body'], '<body'),
            str_contains($part['body'], 'sl-wrp')],
        'full' => [$full['code'], str_contains($full['body'], '<body'), str_contains($full['body'], '<div id="sl-node-list"')],
        'vary' => [str_contains($full['head']['vary'] ?? '', 'HX-Request'), str_contains($part['head']['vary'] ?? '', 'HX-Request')],
        'title' => [$title($part['body']), $title($full['body'])],
        'more' => [$more($first), $more($part['body'])],
        'marks' => [str_contains($first, 'hx-history-elt hx-history="false"'), substr_count($first, 'hx-boost="true"')],
    ];
}
# The types of the routes and feeds: docs sorted by title without the publication sort, in a feed and a block of its own, news in a feed with an attachment in an introduction
# News also has a material in a category named by a language constant, and the site has a slogan the start page must show
function addRouteSeoTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['types']['docs']['list'] = ['orders' => ['title', 'updated', 'views'], 'order' => 'title', 'dir' => 'asc'];
    $data['node']['types']['docs']['integrations'] = ['search' => false, 'rss' => true, 'sitemap' => false, 'blocks' => true, 'seo' => 'article'];
    $data['node']['types']['news']['integrations'] = ['search' => false, 'rss' => true, 'sitemap' => false, 'blocks' => false, 'seo' => 'news'];
    setRouteFile($work.'/config/node.php', $data);
    $data = require $work.'/config/global.php';
    $data['slogan'] = 'Probe slogan of the site';
    setRouteFile($work.'/config/global.php', $data);
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pread, ppost, lang) VALUES (4, \'news\', \'_CATEGORY\', \'\', \'0|0\', \'1|0\', \'\'),'
        .' (6, \'news\', \'Quiet\', \'\', \'0|0\', \'1|0\', \'\')');
    $pdo->exec('UPDATE '.$pre.'nodes SET cid = 4 WHERE id = 105');
    $pdo->exec('UPDATE '.$pre.'nodes SET intro = \'Intro [attach=att-aaaaaaaaaa.png align=left title=att]\' WHERE id = 105');
    $pdo->exec('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (202, 2, 0, 3, \'\', \'127.0.0.1\', \'Zebra doc\', \'intro of 202\', \'Body of zebra\', \'\', 2, \'2026-01-10 10:00:00\')');
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (60, \'\', \'Docs last block\', \'\', \'\', \'c\', 1, 1, 0, 0, \'\', \'node.php\', 0, NULL, \'d\', \'rss\', \'{"type":["docs"],"mode":"last","limit":5}\'),'
        .' (61, \'\', \'Stale seo block\', \'\', \'\', \'c\', 2, 1, 0, 0, \'\', \'node.php\', 0, NULL, \'d\', \'rss\', \'{"type":["off"],"mode":"last","limit":2}\')');
}

# The canonical route answers: canonical addresses beside foreign parameters, the description of the start page, a category named by a constant in view and feed
# Then the date order of the docs block and feed, a page past the end with the default sort, the feeds without rss and the alternate link, absolute description addresses
# The channel head of news by category and reader, its tag answered 304 and a closed or unknown category refused
# Last the whole correspondence of a support card with twenty root messages and a branch of six replies
function getRouteSeo(PDO $pdo, string $work): array {
    global $rport;
    $pre = RPREF.'_';
    $site = 'http://127.0.0.1:'.$rport;
    $get = fn(string $path, string $who = ''): array => getRouteReply($who, 'GET', $path);
    $link = fn(string $html, string $rel): string => preg_match('#<link\s+rel="'.$rel.'"[^>]*href="([^"]*)"#s', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $meta = fn(string $html): string => preg_match('#<meta\s+name="description"\s+content="([^"]*)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $out = [];
    $junk = $get('index.php?name=news&op=view&id=102&cat=5&let=Q&uname=zed')['body'];
    $out['nopage'] = $get('index.php?name=news&op=view&id=102&page=3')['code'];
    $out['canon'] = [$link($junk, 'canonical'), $link($get('index.php?name=news&op=view&id=102')['body'], 'canonical'),
        $link($get('index.php?name=news&cat=1&id=9&uname=zed')['body'], 'canonical'), $link($get('index.php?name=news&page=2&id=9')['body'], 'canonical'),
        $link($get('')['body'], 'canonical'), $link($get('index.php?id=5&uname=zed')['body'], 'canonical'), str_contains($junk, 'content="index, follow"'),
        $link($get('index.php?name=news')['body'], 'canonical')];
    $out['site'] = $site;
    $home = $get('')['body'];
    $out['desc'] = [$meta($home), str_contains($home, 'property="og:description" content="Probe slogan of the site"'), $meta($get('index.php?name=news')['body'])];
    $feed = $get('index.php?go=rss&name=news');
    $word = preg_match("#define\('_CATEGORY', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/lang/ru.php'), $hit) ? $hit[1] : '?';
    $gamma = $get('index.php?name=news&op=view&id=105')['body'];
    $head = preg_match('#<title>([^<]*)</title>#', $gamma, $hit) ? $hit[1] : '';
    $out['const'] = [str_contains($gamma, '_CATEGORY'), str_contains($head, $word), str_contains($get('index.php?name=news')['body'], '_CATEGORY'),
        str_contains($feed['body'], '_CATEGORY'), preg_match('#<title>Gamma</title>.*?<category>([^<]*)</category>#s', $feed['body'], $hit) ? $hit[1] === $word : false];
    $cut = fn(string $html, string $mark): string => (string)substr($html, (int)strpos($html, $mark), 3000);
    $page = $get('index.php?name=rss')['body'];
    $blk = $cut($page, 'Docs last block');
    $get('index.php?name=rss&num=2');
    $form = getRouteReply('root', 'GET', 'index.php?name=news&op=add')['body'];
    $user = getRouteReply('anna', 'GET', 'index.php?name=news&op=add')['body'];
    $out['hint'] = [str_contains($form, 'id="f-relrel-hint"'), str_contains($form, 'aria-describedby="f-relrel-hint"'), str_contains($form.$user, 'id=""'),
        str_contains($user, 'name="relrel"')];
    $docs = $get('index.php?go=rss&name=docs')['body'];
    $out['order'] = [strpos($blk, 'Zebra doc') !== false && strpos($blk, 'Zebra doc') < (int)strpos($blk, 'Doc one'),
        strpos($docs, '<title>Zebra doc</title>') !== false && strpos($docs, '<title>Zebra doc</title>') < (int)strpos($docs, '<title>Doc one</title>'),
        getRouteModeOrder($get('index.php?name=docs')['body'], ['Doc one', 'Zebra doc'])];
    $far = $get('index.php?name=news&order=published&dir=desc&page=9');
    $near = $get('index.php?name=news&order=published&dir=desc&page=2');
    $out['bound'] = [$far['code'], $far['head']['location'] ?? '', $near['code'], $near['head']['location'] ?? ''];
    $move = function (string $path, string $who = ''): array {
        $one = getRouteReply($who, 'GET', $path, [], [], false);
        return [$one['code'], $one['head']['location'] ?? ''];
    };
    $wild = function (string $target) use ($site): array {
        $curl = curl_init($site.'/');
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_REQUEST_TARGET => $target, CURLOPT_TIMEOUT => 60]);
        $raw = (string)curl_exec($curl);
        return [(int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), preg_match('#^Location:\s*(\S+)#mi', $raw, $hit) ? $hit[1] : ''];
    };
    $gone = $get('news.html');
    $out['retired'] = [$gone['code'], str_contains($gone['body'], 'content="noindex, follow"'), $get('faq-cat-39.html')['code'], $get('config/db.php')['code'],
        $move('index.php/index.php?name=sitemap'), $move('index.php/'), $move('index.php'), $move('admin.php/x', 'root'), $wild('//evil.example/index.php'),
        $wild('//evil.example/index.php/x'), $get('templates/aurora/index.php?error=403')['code'], $get('uploads/presentation/none.png')['code']];
    $out['kept'] = [$get('')['code'], $get('index.php?name=news')['code'], getRouteReply('root', 'GET', 'admin.php')['code'], $get('error.html')['code'],
        str_contains($get('error.html')['body'], 'Service temporarily unavailable')];
    $plain = html_entity_decode($feed['body']);
    $out['rss'] = [$get('index.php?go=rss&name=help')['code'], $get('index.php?go=rss&name=nosuch')['code'], $get('index.php?go=rss&name=off')['code'],
        $get('index.php?go=rss')['code'], str_contains($get('index.php?go=rss')['body'], '<title>Beta</title>'),
        $link($get('index.php?name=docs&op=view&id=201')['body'], 'alternate'), $link($get('index.php?name=rss')['body'], 'alternate'),
        str_contains($plain, '="'.$site.'/index.php?go=file&amp;own=node&amp;id=105'), str_contains($plain, '="index.php?go=file')];
    $tag = fn(string $xml, string $name): string => preg_match('#<channel>.*?<'.$name.'>([^<]*)</'.$name.'>#s', $xml, $hit) ? html_entity_decode($hit[1]) : '';
    $newest = fn(string $xml): int => preg_match_all('#<pubDate>([^<]*)</pubDate>#', $xml, $hit) ? max(array_map('strtotime', $hit[1])) : 0;
    $open = $get('index.php?go=rss&name=news&cat=1');
    $club = $get('index.php?go=rss&name=news&cat=2', 'anna');
    $etag = $feed['head']['etag'] ?? '';
    $same = getRouteReply('', 'GET', 'index.php?go=rss&name=news', [], ['If-None-Match: '.$etag]);
    $stale = getRouteReply('', 'GET', 'index.php?go=rss&name=news', [], ['If-None-Match: "0000"']);
    $out['feed'] = [
        'title' => [$tag($feed['body'], 'title'), $tag($open['body'], 'title'), $tag($club['body'], 'title')],
        'link' => [$tag($feed['body'], 'link'), $tag($open['body'], 'link')],
        'built' => [strtotime($tag($feed['body'], 'lastBuildDate')) === $newest($feed['body']), $newest($feed['body']) > 0,
            strtotime($tag($open['body'], 'lastBuildDate')) === $newest($open['body']), $get('index.php?go=rss&name=news&cat=6')['code'],
            preg_match('#<item>|<lastBuildDate>#', $get('index.php?go=rss&name=news&cat=6')['body'])],
        'copy' => $tag($feed['body'], 'copyright'),
        'cache' => [str_contains($feed['head']['cache-control'] ?? '', 'private'), $etag !== '', $same['code'], $same['body'], $stale['code'],
            ($get('index.php?go=rss&name=news', 'anna')['head']['etag'] ?? '') !== $etag],
        'closed' => [$get('index.php?go=rss&name=news&cat=2')['code'], $club['code'], $get('index.php?go=rss&name=news&cat=99')['code'],
            $get('index.php?go=rss&name=docs&cat=1')['code']],
        'site' => (require $work.'/config/global.php')['sitename'],
    ];
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=help&op=add')['body'], 'name="action"');
    $made = getRouteReply('anna', 'POST', 'index.php?name=help&op=add', ['title' => 'Seo request', 'intro' => 'Seo request intro', 'body' => 'Seo request body', 'cid' => '3',
        'action' => 'submit', 'token' => $tok]);
    $aid = (int)$pdo->query('SELECT id FROM '.$pre.'nodes WHERE title = \'Seo request\'')->fetchColumn();
    $st = $pdo->prepare('INSERT INTO '.$pre.'comment (id, pid, cid, modul, time, uid, name, ip, body, status) VALUES (?, ?, ?, \'help\', ?, 2, \'anna\', \'127.0.0.1\', ?, 1)');
    for ($i = 1; $i <= 20; $i++) $st->execute([900 + $i, 0, $aid, sprintf('2026-02-01 10:%02d:00', $i), sprintf('Root message %02d', $i)]);
    for ($i = 1; $i <= 6; $i++) $st->execute([950 + $i, 901, $aid, sprintf('2026-02-02 10:%02d:00', $i), 'Reply message '.$i]);
    $desk = getRouteReply('root', 'GET', 'admin.php?name=node&op=support&id='.$aid);
    $out['support'] = [$made['code'], $aid > 0, $desk['code'], preg_match_all('/Root message \d\d/', $desk['body']), preg_match_all('/Reply message \d/', $desk['body'])];
    $out['data'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' seoext 2>&1'), true);
    $log = is_file($work.'/logs/error_site.log') ? (string)file_get_contents($work.'/logs/error_site.log') : '';
    $out['stale'] = [str_contains($page, 'Stale seo block'), str_contains($log, 'Block node.php'), str_contains($log, '404 Not Found')];
    return $out;
}

# The setup of the head run before the server starts: docs is the faq type of the header marquee, a guest may submit news, anna keeps one favorite
# A mixed Node block of home materials on the feeds page has nothing to list, because no type has the home feature
# News offers favorites and a feed, anna was last here on the second of January, and one news waits for its publication in 2030
function addRouteHeadTypes(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $data = require $work.'/config/node.php';
    $data['node']['types']['docs']['view'] = ['mode' => 'faq'];
    $data['node']['types']['news']['workflow'] = ['access' => 'all'];
    $data['node']['types']['news']['features']['favorites'] = true;
    $data['node']['types']['news']['integrations']['rss'] = true;
    $data['node']['types']['news']['integrations']['search'] = true;
    setRouteFile($work.'/config/node.php', $data);
    $pdo->exec('INSERT INTO '.$pre.'favorites (uid, fid, modul, time) VALUES (2, 101, \'news\', NOW())');
    $pdo->exec('UPDATE '.$pre.'users SET lastvis = \'2026-01-02 12:00:00\' WHERE id = 2');
    $pdo->exec('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (106, 1, 1, 2, \'\', \'127.0.0.1\', \'Zeta later\', \'intro of 106\', \'Body of zeta\', \'\', 2, \'2030-01-01 00:00:00\')');
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (70, \'\', \'Empty head block\', \'\', \'\', \'c\', 1, 1, 0, 0, \'\', \'node.php\', 0, NULL, \'d\', \'rss\', \'{"type":[],"mode":"home","limit":5}\')');
}

# The route answers of notices and the page cache: a page past the reader bound, the notice after a submission once and the list cached after it, the notice after a report once
# The header marquee shows the latest faq material, a closed category stays out of the banner and the breadcrumb, and the start page keeps its canonical address
# Letters keep the category, an empty block is left out, and the favorites are read without a token in their address
function getRouteHead(): array {
    global $rport;
    $site = 'http://127.0.0.1:'.$rport;
    $get = fn(string $path, string $who = ''): array => getRouteReply($who, 'GET', $path);
    $link = fn(string $html): string => preg_match('#<link\s+rel="canonical"[^>]*href="([^"]*)"#s', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $word = fn(string $file, string $key): string => preg_match("#define\('".$key."', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/'.$file), $hit) ? $hit[1] : '?';
    $crumb = fn(string $html): string => preg_match('#<div class="sl-breadcrumbs">(.*?)</div>#s', $html, $hit) ? $hit[1] : '';
    $trail = fn(string $html): string => preg_match('#"@type":\s*"BreadcrumbList".*?\]#s', $html, $hit) ? $hit[0] : '';
    $far = $get('index.php?name=news&page=999999999');
    $out = ['bound' => [$far['code'], $get('index.php?name=news&page=4294967295')['code'], $get('index.php?name=news&op=view&id=4294967295')['code']]];
    $mark = $get('index.php?name=news')['body'];
    $out['faq'] = preg_match('#sl-head-marquee">(.*?)</li>#s', $mark, $hit) ? trim(strip_tags($hit[1])) : '';
    preg_match_all('#(?:href|src)="/((?:templates|plugins)/[^"?\#]+)#', $mark, $hits);
    $files = array_values(array_unique($hits[1]));
    $out['assets'] = [count($files), array_values(array_filter($files, fn(string $v): bool => $get(html_entity_decode($v))['code'] !== 200))];
    $form = $get('index.php?name=news&op=add')['body'];
    $post = ['title' => 'Head notice', 'aname' => 'Guest', 'intro' => 'Intro', 'body' => 'Body', 'action' => 'submit', 'token' => getRouteToken($form, 'name="action"')];
    $sent = getRouteReply('', 'POST', 'index.php?name=news&op=add', $post);
    $note = $word('modules/node/lang/ru.php', '_NODE_PENDING');
    $first = $get('index.php?name=news')['body'];
    $again = $get('index.php?name=news')['body'];
    $out['notice'] = [$sent['code'], $sent['head']['location'] ?? '', str_contains($first, $note), str_contains($again, $note)];
    $tok = getRouteToken($get('index.php?name=news&op=view&id=101')['body'], '/report/');
    $told = getRouteReply('', 'POST', 'index.php?name=news&op=report&id=2', ['token' => $tok]);
    $said = $word('modules/node/lang/ru.php', '_NODE_REPORTED');
    $out['report'] = [$told['code'], $told['head']['location'] ?? '', str_contains($get('index.php?name=news&op=view&id=101')['body'], $said),
        str_contains($get('index.php?name=news&op=view&id=101')['body'], $said)];
    $guest = $get('index.php?name=news&op=add&cat=2')['body'];
    $anna = $get('index.php?name=news&op=add&cat=2', 'anna')['body'];
    $view = $get('index.php?name=news&op=view&id=102&cat=2')['body'];
    $own = $get('index.php?name=news&op=view&id=101&cat=2')['body'];
    $out['banner'] = [str_contains($crumb($guest), 'Members'), str_contains($trail($guest), 'Members'), str_contains($crumb($anna), 'Members'),
        str_contains($crumb($view), 'Members'), str_contains($crumb($own), 'Open') && !str_contains($crumb($own), 'Members')];
    $out['canon'] = [$link($get('index.php?cat=1')['body']), $link($get('index.php?page=2')['body']), $link($get('')['body'])];
    $out['site'] = $site;
    $list = $get('index.php?name=news&cat=1')['body'];
    $out['letters'] = [str_contains($list, '/news?cat=1&amp;let='), str_contains($get('index.php?name=news')['body'], '/news?let=')];
    $feeds = $get('index.php?name=rss')['body'];
    $out['block'] = [str_contains($feeds, 'Empty head block'), str_contains($feeds, $word('lang/ru.php', '_BLOCKPROBLEM2'))];
    $shelf = $get('index.php?name=account&op=favorites', 'anna')['body'];
    $part = $get('index.php?go=1&op=getFavoriteList&part=shelves', 'anna');
    $out['favorites'] = [str_contains($shelf, 'op=getFavoriteList'), str_contains($shelf, 'getFavoriteList&amp;part=shelves&amp;token='), $part['code'],
        str_contains($part['body'], 'id="favshelves"'), trim($get('index.php?go=1&op=getFavoriteList&part=shelves')['body'])];
    return $out;
}

# The header of a Node list read back from its markup in the order of its controls: the sorts, the direction, the personal filters, the reset, the feed, the form
# The count is the digits of the count chip, the personal filters add their own numbers; the category tiles and the letters are read apart
function getRouteHeadRead(string $html): array {
    if (!preg_match('#<header class="sl-node-head".*?</header>#s', $html, $hit)) return ['hrefs' => [], 'chips' => [], 'html' => '', 'count' => ''];
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$hit[0]);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $list = fn(string $path): array => array_map(fn($v) => trim($v->textContent), iterator_to_array($xp->query($path)));
    $sort = '//div[@id="sl-node-sort"]/div[contains(@class, "sl-node-head-sorts")]';
    $hrefs = array_merge($list($sort.'[1]/a/@href'), $list('//span[contains(@class, "sl-node-head-pill")]/a/@href'), $list($sort.'[2]/a/@href'),
        $list('//div[contains(@class, "sl-node-head-filters")]/a[contains(@class, "sl-chip")]/@href'),
        $list('//div[contains(@class, "sl-node-head-acts")]/a[contains(@href, "go=rss")]/@href'),
        $list('//div[contains(@class, "sl-node-head-filters")]/a[contains(@class, "sl-but")]/@href'));
    $count = implode('', $list('//div[contains(@class, "sl-node-head-title")]/span'));
    return ['hrefs' => $hrefs, 'chips' => [implode(' ', preg_split('/\D+/', $count, -1, PREG_SPLIT_NO_EMPTY)), ...$list($sort.'[2]/a/b')], 'html' => $hit[0], 'count' => $count];
}

# The header of the news list: the sorts, the direction, the reset and the feed of a guest, the personal links of anna and the filters each link keeps
# Then the counts of the header by reader and the one cache file of the type: its entries, its moment of the next publication and its drop by a write
# The previous visit of anna stays the one her session found, though her first answer moves the column; a guest's personal filter narrows nothing
function getRouteHeadBar(PDO $pdo, string $work): array {
    $get = fn(string $path, string $who = ''): array => getRouteReply($who, 'GET', $path);
    $bar = fn(string $html): string => html_entity_decode(getRouteHeadRead($html)['html']);
    $hrefs = fn(string $html): array => getRouteHeadRead($html)['hrefs'];
    $chips = fn(string $html): array => getRouteHeadRead($html)['chips'];
    $file = $work.'/cache/data/'.sha1('nodecount|news').'.json';
    $guest = $get('index.php?name=news');
    $anna = $get('index.php?name=news', 'anna');
    $keep = json_decode((string)file_get_contents($file), true);
    $out = ['guest' => [$hrefs($guest['body']), $chips($guest['body'])], 'anna' => [$hrefs($anna['body']), $chips($anna['body'])]];
    $new = $get('index.php?name=news&new=1', 'anna');
    $fav = $get('index.php?name=news&fav=1', 'anna');
    $both = $get('index.php?name=news&new=1&fav=1', 'anna');
    $has = fn(array $page): array => array_values(array_filter([101, 102, 103, 105], fn(int $v): bool => str_contains($page['body'], 'id="node-'.$v.'"')));
    $out['new'] = [$hrefs($new['body']), $chips($new['body']), $has($new)];
    $out['fav'] = [$chips($fav['body']), $has($fav), $both['code'], $has($both)];
    $moved = $pdo->query('SELECT lastvis FROM '.RPREF.'_users WHERE id = 2')->fetchColumn();
    $out['visit'] = [strcmp((string)$moved, '2026-06-01') > 0, $chips($get('index.php?name=news', 'anna')['body'])];
    $back = getRouteReply('anna', 'GET', 'index.php?name=news&new=1&order=published&dir=desc');
    $sort = $get('index.php?name=news&fav=1&order=title&dir=asc', 'anna');
    $out['keep'] = [$back['code'], $back['head']['location'] ?? '', $hrefs($sort['body'])];
    $loose = $get('index.php?name=news&new=1&fav=1');
    $out['loose'] = [$loose['code'], str_contains($loose['body'], 'content="noindex, follow"'), $chips($loose['body']), str_contains($bar($loose['body']), 'new=1')];
    $out['bad'] = [$get('index.php?name=docs&fav=1', 'anna')['code'], $get('index.php?name=news&new=2')['code'], $get('index.php?name=news&fav=yes', 'anna')['code']];
    $out['feed'] = array_values(array_filter($hrefs($get('index.php?name=news&cat=1&let=A')['body']), fn(string $v): bool => str_contains($v, 'go=rss')));
    $letter = fn(string $html, string $char): bool => str_contains($html, '/news?let='.$char.'"');
    $tile = fn(string $html, string $name): string => preg_match('#sl-cat-name">'.$name.'</span><span title="[^"]*" class="sl-chip sl-chip-info">(\d+)<#', $html, $hit)
        ? $hit[1] : '';
    $out['counts'] = [[$letter($guest['body'], 'A'), $letter($guest['body'], 'M'), $letter($guest['body'], 'Z')], [$letter($anna['body'], 'M'), $letter($anna['body'], 'Z')],
        [$tile($guest['body'], 'Open'), $tile($anna['body'], 'Open'), $tile($anna['body'], 'Members')]];
    $out['cache'] = [array_keys($keep['sets'] ?? []), abs(($keep['until'] ?? 0) - strtotime('2030-01-01 00:00:00')) < 86400, $keep['sets']['c1']['total'] ?? 0,
        $keep['sets']['c1-2']['total'] ?? 0];
    $form = $get('index.php?name=news&op=add')['body'];
    $post = ['title' => 'Bar notice', 'aname' => 'Guest', 'intro' => 'Intro', 'body' => 'Body', 'action' => 'submit', 'token' => getRouteToken($form, 'name="action"')];
    $sent = getRouteReply('', 'POST', 'index.php?name=news&op=add', $post);
    $gone = !is_file($file);
    $get('index.php?name=news');
    $out['drop'] = [$sent['code'], $gone, is_file($file)];
    $out['words'] = [getRouteHeadRead($guest['body'])['count'], getRouteHeadRead($new['body'])['count']];
    $out['form'] = preg_match('#href="/news/add"[^>]*hx-boost="false"#', $guest['body']);
    $heads = fn(string $html): array => preg_match_all('#<p class="sl-date-head">(.*?)</p>#s', $html, $hit)
        ? array_map(fn($v) => preg_replace('/\s+/u', ' ', trim(strip_tags($v))), $hit[1]) : [];
    $out['months'] = [$heads($guest['body']), $heads($sort['body'])];
    $one = $get('index.php?name=news&cat=1')['body'];
    $out['catlets'] = [str_contains($one, '/news?cat=1&amp;let=A"'), str_contains($one, '/news?cat=1&amp;let=B"'),
        $letter($guest['body'], 'B')];
    return $out;
}

# The search hints of news over the light route: five links at most, none under the minimum length or outside the search, a closed category only for anna of the club
function getRouteHint(PDO $pdo): array {
    $st = $pdo->prepare('INSERT INTO '.RPREF.'_nodes (tid, cid, uid, aname, ip, title, intro, body, field, status, published)'
        .' VALUES (1, 0, 2, \'\', \'127.0.0.1\', ?, \'\', \'Hinted body\', \'\', 2, ?)');
    foreach (range(1, 6) as $i) $st->execute(['Hinted '.$i, '2026-02-0'.$i.' 10:00:00']);
    $get = fn(string $word, string $who = '', string $name = 'news'): array
        => getRouteReply($who, 'GET', 'index.php?go=1&op=getNodeHint&name='.$name.'&word='.rawurlencode($word));
    $read = function (array $page): array {
        preg_match_all('#<a class="sl-node-hint" role="option"[^>]* href="([^"]+)">(.*?)</a>#s', $page['body'], $hit);
        $out = array_map(fn($v) => html_entity_decode($v), $hit[2]);
        sort($out);
        return $out;
    };
    $many = $get('Hinted');
    $own = array_filter($read($many), fn(string $v): bool => str_starts_with($v, 'Hinted '));
    $one = $get('Body of');
    return [
        'many' => [$many['code'], count($read($many)), count($own), str_contains($many['body'], '<body')],
        'short' => [trim($get('Bo')['body']), trim($get('')['body']), count($read($get('Bod')))],
        'rights' => [$read($one), $read($get('Body of', 'anna'))],
        'href' => preg_match('#href="([^"]+)">Gamma<#', $one['body'], $hit) ? html_entity_decode($hit[1]) : '',
        'other' => [trim($get('Doc one', '', 'docs')['body']), trim($get('Body of', '', 'nope')['body'])],
    ];
}

# The child seoext of the seo run asks the core directly for the feeds of the site
function getRouteSeoData(): array {
    return ['feeds' => array_keys(getRssFeeds())];
}

# The quick edit of one comment of anna on an open material, driven over the two routes as anna, boris and the main administrator with the page token of each
# Every exchange reports its status, and every save what the row holds after it, so the order under the lock is measured rather than claimed
function getRouteQuick(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $when = (new DateTime('now', new DateTimeZone((require $work.'/config/global.php')['gtime'])))->format('Y-m-d H:i:s');
    $pdo->exec('UPDATE '.$pre.'nodes SET comon = 2 WHERE id = 101');
    $pdo->prepare('INSERT INTO '.$pre.'comment (cid, modul, time, uid, name, ip, body, status, shown)'
        .' VALUES (101, \'news\', ?, 2, \'anna\', \'127.0.0.1\', \'Anna first text\', 1, ?)')->execute([$when, $when]);
    $cid = (int)$pdo->lastInsertId();
    $tok = fn(string $who): string => preg_match('#id="formcsave".*?name="token"\s+value="([a-f0-9]{64})"#s',
        getRouteReply($who, 'GET', 'index.php?name=news&op=view&id=101')['body'], $hit) ? $hit[1] : '';
    $toks = ['anna' => $tok('anna'), 'boris' => $tok('boris'), 'root' => $tok('root'), 'moder' => $tok('moder')];
    $head = fn(string $who): array => ['X-CSRF-TOKEN: '.$toks[$who]];
    $subj = 'kind=comment&id='.$cid.'&field=body';
    $get = fn(string $who, string $query = '', ?array $hdr = null): array => getRouteReply($who, 'GET', 'index.php?go=1&op=getQuickEdit&'.($query ?: $subj), [],
        $hdr ?? $head($who));
    $post = fn(string $who, array $form, ?array $hdr = null): array => getRouteReply($who, 'POST', 'index.php?go=1&op=updateQuickEdit',
        $form + ['kind' => 'comment', 'id' => (string)$cid, 'field' => 'body'], $hdr ?? $head($who));
    $row = fn(): array => $pdo->query('SELECT body, edited FROM '.$pre.'comment WHERE id = '.$cid)->fetch(PDO::FETCH_ASSOC);
    $stamp = fn(array $one): string => sha1($one['body']."\0".(string)$one['edited']);
    $out = ['ids' => [$cid], 'tokens' => array_map(fn($v) => $v !== '', $toks)];
    $open = $get('anna');
    $first = getRouteField($open['body'], 'stamp');
    $out['open'] = [$open['code'], str_contains($open['body'], 'data-sl-quick-form'), $first === $stamp($row()), str_contains($open['body'], 'id="quick-comment-'.$cid.'-body"'),
        str_contains($open['body'], 'Anna first text'), str_contains($open['body'], '"X-CSRF-TOKEN": "'.$toks['anna'].'"')];
    $wrong = getRouteReply('anna', 'POST', 'index.php?go=1&op=getQuickEdit&'.$subj, [], $head('anna'));
    $right = getRouteReply('anna', 'GET', 'index.php?go=1&op=updateQuickEdit&'.$subj, [], $head('anna'));
    $out['methods'] = [$wrong['code'], $wrong['head']['allow'] ?? '', $right['code'], $right['head']['allow'] ?? ''];
    $was = $row();
    $out['tokens'] += [
        'none' => $get('anna', '', [])['code'],
        'param' => $get('anna', $subj.'&token='.$toks['anna'], [])['code'],
        'postparam' => $post('anna', ['stamp' => $first, 'text' => 'Anna by parameter', 'token' => $toks['anna']], [])['code'],
        'stale' => $post('anna', ['stamp' => $first, 'text' => 'Anna by stale token'], ['X-CSRF-TOKEN: '.str_repeat('0', 64)])['code'],
        'kept' => $row() === $was,
    ];
    $out['forms'] = [
        $get('anna', 'kind=bogus&id='.$cid.'&field=body')['code'], $get('anna', 'kind=comment&id=0&field=body')['code'],
        $get('anna', 'kind=comment&id='.$cid.'&field=intro')['code'], $post('anna', ['stamp' => 'short', 'text' => 'Anna short stamp'])['code'],
        $post('anna', ['stamp' => $first, 'text' => 'Anna bad kind', 'kind' => 'node'])['code'], $row() === $was,
    ];
    $save = $post('anna', ['stamp' => $first, 'text' => 'Anna second text']);
    $saved = $row();
    $out['save'] = [$save['code'], str_contains($save['body'], 'Anna second text'), str_contains($save['body'], 'id="quick-mark-comment-'.$cid.'" hx-swap-oob="outerHTML"'),
        $saved['body'], $saved['edited'] !== null, str_contains($save['body'], 'data-sl-quick-form')];
    sleep(1);
    $again = $post('anna', ['stamp' => $first, 'text' => 'Anna second text']);
    $out['repeat'] = [$again['code'], $row() === $saved];
    $clash = $post('anna', ['stamp' => $first, 'text' => 'Anna third text']);
    $now = preg_match('#data-sl-quick-stamp="([a-f0-9]{40})"#', $clash['body'], $hit) ? $hit[1] : '';
    $out['conflict'] = [$clash['code'], $now === $stamp($row()), str_contains($clash['body'], 'Anna second text'), $row() === $saved];
    $fresh = $stamp($row());
    $out['rules'] = [$post('anna', ['stamp' => $fresh, 'text' => str_repeat('w', 101)])['code'], $post('anna', ['stamp' => $fresh, 'text' => '  '])['code'], $row() === $saved];
    $out['foreign'] = [$get('boris')['code'], $post('boris', ['stamp' => $fresh, 'text' => 'Boris took it'])['code'], $row() === $saved];
    $moder = $post('root', ['stamp' => $fresh, 'text' => 'Root fixed it']);
    $out['moder'] = [$get('root')['code'], $moder['code'], $row()['body']];
    $open = $get('anna');
    $pdo->exec('UPDATE '.$pre.'comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = '.$cid);
    $kept = $row();
    $out['lost'] = [$open['code'], $post('anna', ['stamp' => getRouteField($open['body'], 'stamp'), 'text' => 'Anna too late'])['code'], $get('anna')['code'], $row() === $kept];
    $pdo->exec('UPDATE '.$pre.'comment SET deleted = NOW() WHERE id = '.$cid);
    $out['gone'] = [$get('root')['code'], $post('root', ['stamp' => $stamp($kept), 'text' => 'Root after the delete'])['code'], $row() === $kept];
    $out['forum'] = getRouteQuickForum($pdo, $head);
    $out['node'] = getRouteQuickNode($pdo, $when, $head);
    return $out;
}

# The quick edit of the published material 101 of anna: her own entry on the page, a save that sends it back to moderation with its note, the repeat and the conflict
# Then the moderator in the dial before the editor, a stranger, a field the kind does not carry, and the list whose cards offer no quick edit
function getRouteQuickNode(PDO $pdo, string $when, Closure $head): array {
    $pre = RPREF.'_';
    $pdo->prepare('UPDATE '.$pre.'nodes SET created = ? WHERE id = 101')->execute([$when]);
    $get = fn(string $who, string $field = 'body'): array => getRouteReply($who, 'GET', 'index.php?go=1&op=getQuickEdit&kind=node&id=101&field='.$field, [], $head($who));
    $post = fn(string $who, string $stamp, string $text, string $field = 'body'): array => getRouteReply($who, 'POST', 'index.php?go=1&op=updateQuickEdit',
        ['kind' => 'node', 'id' => '101', 'field' => $field, 'stamp' => $stamp, 'text' => $text], $head($who));
    $row = fn(): array => $pdo->query('SELECT status, version, body, intro FROM '.$pre.'nodes WHERE id = 101')->fetch(PDO::FETCH_ASSOC);
    $page = getRouteReply('anna', 'GET', 'index.php?name=news&op=view&id=101')['body'];
    $list = getRouteReply('moder', 'GET', 'index.php?name=news')['body'];
    $mod = getRouteReply('moder', 'GET', 'index.php?name=news&op=view&id=101')['body'];
    $out = ['page' => [str_contains($page, 'kind=node&amp;id=101&amp;field=body'), str_contains($page, 'id="repnode101body" data-sl-quick'),
        str_contains(getRouteReply('boris', 'GET', 'index.php?name=news&op=view&id=101')['body'], 'op=getQuickEdit'), str_contains($list, 'op=getQuickEdit'),
        strpos($mod, 'field=intro') !== false && strpos($mod, 'field=intro') < strpos($mod, 'op=edit&amp;id=101')]];
    $open = $get('anna');
    $was = $row();
    $out['open'] = [$open['code'], getRouteField($open['body'], 'stamp') === (string)$was['version'], str_contains($open['body'], 'id="quick-node-101-body"')];
    $save = $post('anna', (string)$was['version'], 'Body by anna quickly');
    $now = $row();
    $note = str_contains($save['head']['hx-trigger'] ?? '', 'sl-quick-note');
    $out['save'] = [$save['code'], str_contains($save['body'], 'Body by anna quickly'), $note,
        intval($now['status']), intval($now['version']) - intval($was['version'])];
    $out['repeat'] = [$post('anna', (string)$was['version'], 'Body by anna quickly')['code'], $row() === $now];
    $out['conflict'] = [$post('anna', (string)$was['version'], 'Body by anna again')['code'], $row() === $now];
    $out['foreign'] = [$get('boris')['code'], $post('boris', (string)$now['version'], 'Body by boris')['code'], $get('anna', 'title')['code']];
    $pdo->exec('INSERT INTO '.$pre.'nodes (id, tid, cid, uid, aname, ip, title, intro, body, field, status) VALUES (106, 1, 0, 2, \'\', \'127.0.0.1\', \'Draft\','
        .' \'intro\', \'body\', \'\', 0)');
    $draft = getRouteReply('boris', 'POST', 'index.php?go=1&op=updateQuickEdit', ['kind' => 'node', 'id' => '106', 'field' => 'body', 'stamp' => '1', 'text' => 'x'],
        $head('boris'));
    $out['draft'] = [getRouteReply('boris', 'GET', 'index.php?go=1&op=getQuickEdit&kind=node&id=106&field=body', [], $head('boris'))['code'], $draft['code'],
        getRouteReply('boris', 'GET', 'index.php?go=1&op=getQuickEdit&kind=node&id=102&field=body', [], $head('boris'))['code']];
    $fix = $post('moder', (string)$now['version'], 'Intro by the moderator', 'intro');
    $out['moder'] = [$fix['code'], isset($fix['head']['hx-trigger']), $row()['intro'], intval($row()['status'])];
    return $out;
}

# The quick edit of a reply of anna in an open topic: a save, its repeat, a conflict, and the place read again under the lock when the topic closes or the post moves
function getRouteQuickForum(PDO $pdo, Closure $head): array {
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (4, \'forum\', \'Board\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'\', \'\'),'
        .' (5, \'forum\', \'Locked\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'\', \'\', \'\', \'\')');
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status) VALUES'
        .' (501, 0, 4, 2, \'anna\', \'Anna topic\', NOW(), \'Anna topic body\', \'\', 2, \'anna\', NOW(), 3),'
        .' (502, 501, 4, 2, \'anna\', \'Anna topic\', NOW(), \'Anna reply body\', \'\', 2, \'anna\', NOW(), 3)');
    $subj = 'kind=forum&id=502&field=body';
    $get = fn(string $who): array => getRouteReply($who, 'GET', 'index.php?go=1&op=getQuickEdit&'.$subj, [], $head($who));
    $post = fn(string $who, string $stamp, string $text): array => getRouteReply($who, 'POST', 'index.php?go=1&op=updateQuickEdit',
        ['kind' => 'forum', 'id' => '502', 'field' => 'body', 'stamp' => $stamp, 'text' => $text], $head($who));
    $row = fn(): array => $pdo->query('SELECT cid, body, etime FROM '.$pre.'forum WHERE id = 502')->fetch(PDO::FETCH_ASSOC);
    $open = $get('anna');
    $first = getRouteField($open['body'], 'stamp');
    $out = ['open' => [$open['code'], str_contains($open['body'], 'id="quick-forum-502-body"'), $first === sha1('Anna reply body'."\0")]];
    $save = $post('anna', $first, 'Anna reply edited');
    $saved = $row();
    $out['save'] = [$save['code'], str_contains($save['body'], 'Anna reply edited'), str_contains($save['body'], 'id="quick-mark-forum-502" hx-swap-oob="outerHTML"'),
        $saved['body'], $saved['etime'] !== null];
    sleep(1);
    $out['repeat'] = [$post('anna', $first, 'Anna reply edited')['code'], $row() === $saved];
    $out['conflict'] = [$post('anna', $first, 'Anna reply again')['code'], $row() === $saved];
    $out['foreign'] = [$get('boris')['code'], $post('boris', sha1($saved['body']."\0".$saved['etime']), 'Boris took it')['code'], $row() === $saved];
    $alien = $post('anna', sha1($saved['body']."\0".$saved['etime']), 'Anna takes [attach=other-bbbbbbbbbb-3.png align=left title=o]');
    $out['names'] = [$alien['code'], str_contains($alien['body'], ': other-bbbbbbbbbb-3.png'), $row() === $saved];
    $fresh = getRouteField($get('anna')['body'], 'stamp');
    $pdo->exec('UPDATE '.$pre.'forum SET status = 1 WHERE id = 501');
    $out['closed'] = [$post('anna', $fresh, 'Anna after the close')['code'], $get('anna')['code'], $row() === $saved];
    $pdo->exec('UPDATE '.$pre.'forum SET status = 3 WHERE id = 501');
    $fresh = getRouteField($get('anna')['body'], 'stamp');
    $pdo->exec('UPDATE '.$pre.'forum SET cid = 5 WHERE id IN (501, 502)');
    $out['moved'] = [$post('anna', $fresh, 'Anna after the move')['code'], $row()['body'] === $saved['body']];
    $out['moder'] = [$post('root', $fresh, 'Root fixed the reply')['code'], $row()['body']];
    return $out;
}

# The forum files on the file route for a guest, a member, the club and a moderator, the preview of an own upload, the topic page and the three writers of a reply
function getRouteFiles(PDO $pdo): array {
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (6, \'forum\', \'Open\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'\', \'\'),'
        .' (7, \'forum\', \'Club\', \'\', \'1|1\', \'1|1\', \'1|1\', \'1|1\', \'1|1\', \'1|1\', \'\', \'\')');
    $rows = [[601, 0, 6, 'Open topic', 'fa', 3], [602, 601, 6, 'Open topic', 'fb', 3], [603, 601, 6, 'Open topic', 'fc', 0], [611, 0, 6, 'Hidden topic', 'fd', 1],
        [621, 0, 7, 'Club topic', 'fe', 3]];
    $st = $pdo->prepare('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status)'
        .' VALUES (?, ?, ?, 3, \'boris\', ?, \'2026-01-01 10:00:00\', ?, \'\', 3, \'boris\', \'2026-01-01 10:00:00\', ?)');
    foreach ($rows as [$id, $pid, $cid, $title, $key, $stat]) $st->execute([$id, $pid, $cid, $title, 'Text [attach='.$key.'-aaaaaaaaaa.png align=left title=a]', $stat]);
    $code = fn(string $who, string $path): int => getRouteReply($who, 'GET', $path)['code'];
    $url = fn(int $id, string $key, string $tail = ''): string => 'index.php?go=file&own=forum&id='.$id.'&key='.$key.'-aaaaaaaaaa.png'.$tail;
    $view = fn(string $key): string => 'index.php?go=file&own=forum&name=forum&key='.$key.'&preview=1';
    $one = getRouteReply('', 'GET', $url(601, 'fa'));
    $out = ['file' => [$one['code'], $one['head']['content-type'] ?? '', $one['head']['cache-control'] ?? ''],
        'reader' => [$code('', $url(602, 'fb')), $code('', $url(601, 'fa', '&thumb=1')), $code('', $url(603, 'fc')), $code('', $url(611, 'fd')), $code('', $url(621, 'fe')),
            $code('', $url(601, 'fb')), $code('', $url(601, 'free')), $code('', $url(602, 'fb', '&thumb=1'))],
        'club' => [$code('anna', $url(621, 'fe')), $code('boris', $url(621, 'fe')), $code('anna', $url(611, 'fd'))],
        'moder' => [$code('root', $url(603, 'fc')), $code('root', $url(611, 'fd')), $code('root', $url(621, 'fe')), $code('moder', $url(611, 'fd'))],
        'direct' => [$code('', 'uploads/forum/fa-aaaaaaaaaa.png'), $code('root', 'uploads/forum/fa-aaaaaaaaaa.png')],
        'preview' => [$code('anna', $view('mine-aaaaaaaaaa-2.png')), $code('boris', $view('mine-aaaaaaaaaa-2.png')), $code('', $view('mine-aaaaaaaaaa-2.png')),
            $code('root', $view('mine-aaaaaaaaaa-2.png')), $code('anna', $view('other-bbbbbbbbbb-3.png')), $code('anna', $view('fa-aaaaaaaaaa.png')),
            $code('anna', 'index.php?go=file&own=forum&name=news&key=mine-aaaaaaaaaa-2.png&preview=1')]];
    $page = getRouteReply('', 'GET', 'index.php?name=forum&op=view&id=601')['body'];
    $st->execute([631, 0, 6, 'Picture topic', 'See ![a \] b](https://cdn.example.com/f%20one.png "t") here', 3]);
    $pic = getRouteReply('', 'GET', 'index.php?name=forum&op=view&id=631')['body'];
    $out['meta'] = [preg_match('#property="og:image"\s+content="([^"]*)"#', $page, $hit) ? html_entity_decode($hit[1]) : '',
        preg_match('#property="og:image"\s+content="([^"]*)"#', $pic, $hit) ? html_entity_decode($hit[1]) : ''];
    $out['page'] = [str_contains($page, 'go=file&amp;own=forum&amp;id=601&amp;key=fa-aaaaaaaaaa.png&amp;thumb=1'),
        str_contains($page, 'go=file&amp;own=forum&amp;id=602&amp;key=fb-aaaaaaaaaa.png'), str_contains($page, 'uploads/forum/')];
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=forum&op=add&cat=6&pid=601')['body'], 'send');
    $send = fn(string $text): array => getRouteReply('anna', 'POST', 'index.php?name=forum', ['op' => 'send', 'token' => $tok, 'cat' => '6', 'pid' => '601', 'fid' => '0',
        'id' => '0', 'subject' => 'Open topic', 'hometext' => $text, 'posttype' => 'save']);
    $count = fn(): int => intval($pdo->query('SELECT COUNT(*) FROM '.$pre.'forum WHERE pid = 601')->fetchColumn());
    $was = $count();
    $bad = $send('Anna takes [attach=other-bbbbbbbbbb-3.png align=left title=o]');
    $out['send'] = [$tok !== '', $bad['code'], str_contains($bad['body'], ': other-bbbbbbbbbb-3.png'), $count() - $was];
    $form = getRouteReply('anna', 'GET', 'index.php?name=forum&op=add&cat=6&pid=601&qid=602')['body'];
    $out['reply'] = [str_contains($form, "&gt; Text [attach=fb-aaaaaaaaaa.png align=left title=a]\n\n"), str_contains($form, '[quote]')];
    $out['quote'] = [$send("> Text [attach=fb-aaaaaaaaaa.png align=left title=a]\n\nagreed")['code'], $count() - $was];
    $out['own'] = [$send('Anna shows [attach=mine-aaaaaaaaaa-2.png align=left title=m]')['code'], $count() - $was];
    $view = getRouteReply('anna', 'POST', 'index.php?name=forum', ['op' => 'send', 'token' => $tok, 'cat' => '6', 'pid' => '601', 'fid' => '0', 'id' => '0',
        'subject' => 'Open topic', 'hometext' => 'Preview [attach=mine-aaaaaaaaaa-2.png align=left title=m]', 'posttype' => 'preview'])['body'];
    $out['draft'] = [str_contains($view, 'go=file&amp;own=forum&amp;name=forum&amp;key=mine-aaaaaaaaaa-2.png&amp;preview=1'), $count() - $was];
    $st->execute([641, 0, 99, 'Lost topic', 'Text', 3]);
    $form = fn(string $tail): int => $code('anna', 'index.php?name=forum&op=add'.$tail);
    $post = fn(array $data): int => getRouteReply('anna', 'POST', 'index.php?name=forum', ['token' => $tok] + $data)['code'];
    $out['nocat'] = [$code('', 'index.php?name=forum&op=add'), $form(''), $form('&cat=99'), $form('&id=699'), $form('&pid=699'), $form('&id=641'),
        $post(['op' => 'send', 'cat' => '99', 'pid' => '0', 'fid' => '0', 'id' => '0', 'subject' => 'Lost', 'hometext' => 'Lost', 'posttype' => 'save']),
        $post(['op' => 'move', 'cat' => '99', 'id[]' => '641', 'tmove' => 's0']), $post(['op' => 'delete', 'id' => '641']),
        intval($pdo->query('SELECT COUNT(*) FROM '.$pre.'forum WHERE cid = 99')->fetchColumn())];
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang)'
        .' VALUES (8, \'news\', \'Foreign\', \'\', \'0|0\', \'0|0\', \'0|0\', \'0|0\', \'0|0\', \'0|0\', \'0|0\', \'\')');
    $st->execute([642, 0, 8, 'Foreign topic', 'Text', 3]);
    $out['foreign'] = [$code('', 'index.php?name=forum&op=add&cat=8'), $form('&id=642'),
        $post(['op' => 'send', 'cat' => '8', 'pid' => '0', 'fid' => '0', 'id' => '0', 'subject' => 'Foreign', 'hometext' => 'Foreign', 'posttype' => 'save']),
        $post(['op' => 'move', 'cat' => '8', 'id[]' => '642', 'tmove' => 's0']), $post(['op' => 'delete', 'id' => '642']),
        array_map('intval', $pdo->query('SELECT COUNT(*), MAX(status) FROM '.$pre.'forum WHERE cid = 8')->fetch(PDO::FETCH_NUM))];
    return $out;
}

# The topic page for a guest in both orders of posts, a moderator's save of a reply with the time left alone and then moved, a category closed to a guest and its forms
function getRouteForum(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (6, \'forum\', \'Open\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'3|0\', \'\'),'
        .' (7, \'forum\', \'Sealed shelf\', \'\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'3|0\', \'\')');
    $rows = [[701, 0, 6, 'Late', '\'2026-01-02 10:00:30\'', 3], [702, 701, 6, 'Late', '\'2026-01-03 10:00:42\'', 1], [711, 0, 6, 'Early', '\'2026-01-02 10:00:30\'', 3],
        [712, 711, 6, 'Early', '\'2026-01-02 10:00:00\'', 1], [721, 0, 6, 'Shut', '\'2026-01-02 10:00:30\'', 1], [722, 721, 6, 'Shut', '\'2026-01-03 10:00:42\'', 1],
        [731, 0, 6, 'Coming', 'NOW() + INTERVAL 1 DAY', 3], [732, 731, 6, 'Coming', '\'2026-01-03 10:00:42\'', 1], [741, 0, 7, 'Sealed', '\'2026-01-02 10:00:30\'', 3],
        [751, 0, 6, 'Edited', '\'2026-01-05 10:00:30\'', 3], [752, 751, 6, 'Edited', '\'2026-01-05 10:00:45\'', 1]];
    foreach ($rows as [$id, $pid, $cid, $title, $time, $stat]) {
        $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status)'
            .' VALUES ('.$id.', '.$pid.', '.$cid.', 3, \'boris\', \''.$title.' topic\', '.$time.', \'Text of '.$id.'\', \'\', 3, \'boris\', '.$time.', '.$stat.')');
    }
    $code = fn(string $who, string $path): int => getRouteReply($who, 'GET', $path)['code'];
    $row = fn(): array => $pdo->query('SELECT time, body FROM '.$pre.'forum WHERE id = 752')->fetch(PDO::FETCH_NUM);
    $form = getRouteReply('root', 'GET', 'index.php?name=forum&op=add&id=752')['body'];
    $tok = getRouteToken($form, 'send');
    $shown = getRouteField($form, 'time');
    $save = fn(string $time, string $text): int => getRouteReply('root', 'POST', 'index.php?name=forum', ['op' => 'send', 'token' => $tok, 'cat' => '6', 'pid' => '0',
        'fid' => '752', 'id' => '752', 'postname' => 'root', 'subject' => 'Edited topic', 'hometext' => $text, 'status' => '1', 'time' => $time,
        'posttype' => 'save'], [], false)['code'];
    $out = ['edit' => [$tok !== '', $shown, $save($shown, 'Text of 752 edited'), $row(), $code('', 'index.php?name=forum&op=view&id=751')]];
    $out['moved'] = [$save('2026-01-06 11:11', 'Text of 752 moved'), $row()];
    $conf = require $work.'/config/forum.php';
    foreach (['asc' => '1', 'desc' => '0'] as $key => $sort) {
        $conf['forum']['sort'] = $sort;
        setRouteFile($work.'/config/forum.php', $conf);
        if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
        $view = fn(string $who, int $id): int => $code($who, 'index.php?name=forum&op=view&id='.$id);
        $out[$key] = [$view('', 701), $view('', 711), $view('', 721), $view('root', 721), $view('', 731), $view('root', 731), $view('', 741), $view('anna', 741)];
    }
    $shelf = fn(string $who): array => getRouteReply($who, 'GET', 'index.php?name=forum&cat=7');
    $out['sealed'] = [$shelf('')['code'], str_contains($shelf('')['body'], 'Sealed shelf'), $shelf('anna')['code'], str_contains($shelf('anna')['body'], 'Sealed shelf')];
    $form = fn(string $who, string $tail): array => getRouteReply($who, 'GET', 'index.php?name=forum&op=add&'.$tail);
    $lost = array_map(fn(string $tail): array => $form('', $tail), ['cat=7', 'pid=741', 'id=741']);
    $out['forms'] = [array_column($lost, 'code'), array_map(fn(array $one): bool => str_contains($one['body'], 'Sealed shelf'), $lost), $form('anna', 'cat=7')['code'],
        str_contains($form('anna', 'cat=7')['body'], 'Sealed shelf'), $form('', 'cat=6')['code']];
    return $out;
}

# The profile fields occ, origin, interest and website over real requests: a save of the site and of the panel, the forms they return and the pages that print them
function getRouteProfile(PDO $pdo): array {
    global $rwork;
    $pre = RPREF.'_';
    $conf = require $rwork.'/config/fields.php';
    $conf['fields']['account'] = [];
    setRouteFile($rwork.'/config/fields.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (6, \'forum\', \'Open\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'3|0\', \'\')');
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status)'
        .' VALUES (761, 0, 6, 2, \'anna\', \'Typed topic\', \'2026-01-02 10:00:30\', \'Text of 761\', \'\', 2, \'anna\', \'2026-01-02 10:00:30\', 3)');
    $pdo->exec('INSERT INTO '.$pre.'comment (id, pid, cid, modul, time, uid, name, ip, body, status, shown) VALUES'
        .' (921, 0, 3, \'account\', NOW(), 2, \'anna\', \'127.0.0.1\', \'R&D shop\', 1, NOW())');
    $typed = ['site' => 'https://example.com/qa?x=1&y=2', 'occ' => '<script>alert(1)</script>', 'from' => '"\'><b>', 'inter' => 'Q&A, <i>, "x"'];
    $row = fn(): array => $pdo->query('SELECT website, occ, origin, interest FROM '.$pre.'users WHERE id = 2')->fetch(PDO::FETCH_NUM);
    $shown = fn(array $pairs): array => array_map(fn(string $key): string => array_column($pairs, 1, 0)[$key] ?? '', array_keys($typed));
    $deep = fn(string $html): int => (int)preg_match_all('/&amp;(?:amp|lt|gt|quot|#0?39);/', $html);
    $has = fn(string $html, string ...$list): array => array_map(fn(string $one): bool => str_contains($html, $one), $list);
    $form = fn(): array => getRouteInputs(getRouteReply('anna', 'GET', 'index.php?name=account&op=edithome')['body'], 'savehome');
    $send = fn(array $pairs, array $set = []): int => getRouteReply('anna', 'POST', 'index.php?name=account', getRoutePairs($pairs, $set))['code'];
    $out = ['site' => [$send($form(), $typed), $row(), $shown($form())], 'again' => []];
    for ($i = 0; $i < 3; $i++) $out['again'][] = [$send($form()), $row(), $shown($form())];
    $card = getRouteReply('boris', 'GET', 'index.php?name=account&op=view&uname=anna')['body'];
    $out['card'] = [$deep($card), $has($card, '&lt;script&gt;alert(1)&lt;/script&gt;', '&quot;&#039;&gt;&lt;b&gt;', 'href="https://example.com/qa?x=1&amp;y=2"', 'Q&amp;A',
        'R&amp;D shop', '<script>alert(1)</script>')];
    $topic = getRouteReply('boris', 'GET', 'index.php?name=forum&op=view&id=761')['body'];
    $out['topic'] = [$deep($topic), $has($topic, '&quot;&#039;&gt;&lt;b&gt;', 'href="https://example.com/qa?x=1&amp;y=2"')];
    $out['cut'] = [$send($form(), ['occ' => str_repeat('я', 99).'&x']), $row()[1] === str_repeat('я', 99).'&', $send($form(), $typed)];
    $edit = fn(): array => getRouteInputs(getRouteReply('root', 'GET', 'admin.php?name=account&op=add&id=2')['body'], 'addsave');
    $post = fn(array $pairs, array $set = []): array => getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, $set));
    $out['panel'] = [$shown($edit())];
    for ($i = 0; $i < 2; $i++) $out['panel'][] = [$post($edit())['code'], $row()];
    $fresh = ['site' => 'https://example.com/p?a=1&b=2', 'occ' => 'A&B <i>"p"</i>', 'from' => 'O\'Hara & <Co>', 'inter' => '<b>, &amp;'];
    $out['write'] = [$post($edit(), $fresh)['code'], $row(), $shown($edit())];
    $bad = $post($edit(), ['pass' => 'x', 'pass2' => 'y', 'occ' => 'Typed & <kept>', 'site' => 'example.com/?q=1&r=2']);
    $out['back'] = [$shown(getRouteInputs($bad['body'], 'addsave')), $row()];
    $list = getRouteReply('root', 'GET', 'admin.php?name=account&search=2&chng=anna')['body'];
    $out['list'] = [$deep($list), str_contains($list, 'href="https://example.com/p?a=1&amp;b=2"')];
    return $out;
}

# A refused save of the public form and of the panel takes back the file it stored, a preview keeps it for the save that follows, a saved replacement removes the old file
# An avatar leaves when its member uploads another, takes a preset or is deleted; a picture another member carries, a legacy name and the preset itself stay
function getRouteLeave(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $conf = require $work.'/config/fields.php';
    $conf['fields']['account'] = [];
    setRouteFile($work.'/config/fields.php', $conf);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $png = (string)file_get_contents($work.'/upload.png');
    $file = fn(): CURLFile => new CURLFile($work.'/upload.png', 'image/png', 'upload.png');
    $news = function () use ($work): array {
        clearstatcache();
        return array_map('basename', glob($work.'/uploads/node/news/*-*.*') ?: []);
    };
    $slot = fn(string $html): string => preg_match('#<input\b[^>]*name="apath0"[^>]*>#', $html, $tag) && preg_match('#value="([^"]*)"#', $tag[0], $hit) ? $hit[1] : '?';
    $cover = ['asset[0][role]' => 'cover', 'asset[0][id]' => '', 'afile0' => $file()];
    $text = ['intro' => 'Intro of a leave', 'body' => 'Body of a leave'];
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=news&op=add')['body'], 'name="action"');
    $was = $news();
    $bad = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', ['title' => '', 'action' => 'submit', 'token' => $tok] + $text + $cover);
    $out = ['site' => [$bad['code'], array_values(array_diff($news(), $was)), $slot($bad['body'])]];
    $cover['afile0'] = $file();
    $prev = getRouteReply('anna', 'POST', 'index.php?name=news&op=add', ['title' => 'Leave preview', 'action' => 'preview', 'token' => $tok] + $text + $cover);
    $kept = array_values(array_diff($news(), $was));
    $out['preview'] = [$prev['code'], count($kept), $slot($prev['body']) === ($kept[0] ?? '-')];
    $form = getRouteReply('root', 'GET', 'admin.php?name=node&op=add&type=news')['body'];
    $base = ['name' => 'node', 'op' => 'add', 'type' => 'news', 'token' => getRouteToken($form, 'add'), 'status' => '0'] + $text;
    $was = $news();
    $cover['afile0'] = $file();
    $bad = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => ''] + $cover);
    $out['panel'] = [$bad['code'], array_values(array_diff($news(), $was)), $slot($bad['body'])];
    $cover['afile0'] = $file();
    $made = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Leave one'] + $cover);
    $nid = (int)$pdo->query('SELECT id FROM '.$pre.'nodes WHERE title = \'Leave one\'')->fetchColumn();
    $row = fn(): array => $pdo->query('SELECT id, src FROM '.$pre.'node_assets WHERE nid = '.$nid.' ORDER BY id')->fetchAll(PDO::FETCH_NUM);
    [$aid, $first] = $row()[0] ?? [0, ''];
    $out['made'] = [$made['code'], $nid > 0, in_array($first, $news(), true)];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$nid.'&type=news')['body'];
    $edit = ['name' => 'node', 'op' => 'edit', 'id' => (string)$nid, 'type' => 'news', 'token' => getRouteToken($page, 'edit'), 'version' => getRouteField($page, 'version'),
        'action' => 'save', 'asset[0][role]' => 'cover', 'asset[0][id]' => (string)$aid, 'apath0' => (string)$first] + $text;
    $was = $news();
    $bad = getRouteReply('root', 'POST', 'admin.php', $edit + ['title' => '', 'afile0' => $file()]);
    $out['edit'] = [$bad['code'], array_values(array_diff($news(), $was)), $slot($bad['body']) === $first, in_array($first, $news(), true)];
    $done = getRouteReply('root', 'POST', 'admin.php', $edit + ['title' => 'Leave one', 'afile0' => $file()]);
    $next = (string)($row()[0][1] ?? '');
    $out['swap'] = [$done['code'], $next !== '' && $next !== $first, in_array($first, $news(), true), in_array($next, $news(), true), count($row())];
    $list = getRouteReply('root', 'GET', 'admin.php?name=node&type=news&status=0')['body'];
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'delete', 'type' => 'news', 'id[]' => (string)$nid, 'status' => '0',
        'token' => getRouteToken($page, 'edit')]);
    $out['drop'] = [$gone['code'], (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'nodes WHERE id = '.$nid)->fetchColumn(), in_array($next, $news(), true), $list !== ''];
    $dir = $work.'/uploads/avatars';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    file_put_contents($dir.'/gallery.png', $png);
    $have = function () use ($dir): array {
        clearstatcache();
        return array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
    };
    $on = function (string $name) use ($dir): bool {
        clearstatcache();
        return is_file($dir.'/'.$name);
    };
    $ava = fn(int $id = 2): string => (string)$pdo->query('SELECT avatar FROM '.$pre.'users WHERE id = '.$id)->fetchColumn();
    $save = function (bool $load) use ($file): int {
        $post = [];
        foreach (getRouteInputs(getRouteReply('anna', 'GET', 'index.php?name=account&op=edithome')['body'], 'savehome') as [$name, $val]) $post[$name] = $val;
        unset($post['avatar'], $post['userfile']);
        return getRouteReply('anna', 'POST', 'index.php?name=account', $post + ($load ? ['userfile' => $file()] : []))['code'];
    };
    $pdo->exec('UPDATE '.$pre.'users SET avatar = \'gallery.png\' WHERE id IN (2, 4)');
    $code = $save(true);
    $one = $ava();
    $out['legacy'] = [$code, $one !== '' && $one !== 'gallery.png', $on('gallery.png'), $on($one), str_ends_with($one, '-2.png')];
    $code = $save(true);
    $two = $ava();
    $out['replace'] = [$code, $two !== $one, $on($one), $on($two)];
    $out['plain'] = [$save(false), $ava() === $two, $on($two)];
    $pdo->prepare('UPDATE '.$pre.'users SET avatar = ? WHERE id = 3')->execute([$two]);
    $page = getRouteReply('anna', 'GET', 'index.php?name=account&op=edithome')['body'];
    $name = preg_match('#<input\b[^>]*name="avatar"[^>]*value="([^"]+)"#', $page, $hit) ? $hit[1] : '';
    $real = dirname(__DIR__, 2).'/public/templates/aurora/images/avatars/presets/'.$name;
    $sum = is_file($real) ? sha1_file($real) : '';
    $pick = fn(): int => getRouteReply('anna', 'POST', 'index.php?name=account&op=setavatar', ['avatar' => $name, 'token' => getRouteToken($page, 'savehome')])['code'];
    $code = $pick();
    $out['shared'] = [$code, $ava() === 'presets/'.$name, $on($two)];
    $pdo->exec('UPDATE '.$pre.'users SET avatar = \'\' WHERE id = 3');
    $pdo->prepare('UPDATE '.$pre.'users SET avatar = ? WHERE id = 2')->execute([$two]);
    $code = $pick();
    $out['preset'] = [$code, $ava() === 'presets/'.$name, $on($two), $sum !== '' && is_file($real) && sha1_file($real) === $sum];
    $code = $save(true);
    $last = $ava();
    $out['after'] = [$code, $on($last), $sum !== '' && is_file($real) && sha1_file($real) === $sum];
    $form = getRouteReply('root', 'GET', 'admin.php?name=account')['body'];
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'account', 'op' => 'delete', 'id[]' => '2', 'token' => getRouteToken($form, 'delete')]);
    $out['member'] = [$gone['code'], (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'users WHERE id = 2')->fetchColumn(), $on($last)];
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'account', 'op' => 'delete', 'id[]' => '4', 'token' => getRouteToken($form, 'delete')]);
    $out['gallery'] = [$gone['code'], (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'users WHERE id = 4')->fetchColumn(), $have()];
    return $out;
}

# The private messages and the signature on the file route: both sides, a deleted side, a third account, a guest and a moderator, the previews and the writers that bind a name
function getRouteAccount(PDO $pdo): array {
    global $rwork;
    $pre = RPREF.'_';
    $conf = require $rwork.'/config/privat.php';
    $conf['privat'] = array_replace($conf['privat'], ['act' => '1', 'send' => '0', 'himself' => '0']);
    setRouteFile($rwork.'/config/privat.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $pdo->exec('INSERT INTO '.$pre.'privat (id, uidin, uidout, title, body, time, ip, viewed, saved, delin, delout) VALUES'
        .' (701, 2, 3, \'Kept\', \'Look [attach=pa-aaaaaaaaaa-3.png align=left title=a]\', NOW(), \'127.0.0.1\', 0, 0, 0, 0),'
        .' (702, 2, 3, \'Gone\', \'Look [attach=pb-aaaaaaaaaa-3.png align=left title=b]\', NOW(), \'127.0.0.1\', 0, 0, 1, 0),'
        .' (703, 2, 3, \'Book\', \'See [attach=brandbook.pdf align=none title=pdf file]\', NOW(), \'127.0.0.1\', 0, 0, 0, 0)');
    $pdo->exec('UPDATE '.$pre.'users SET sig = \'Boris [attach=sig-aaaaaaaaaa-3.png align=left title=s]\' WHERE id = 3');
    $code = fn(string $who, string $path): int => getRouteReply($who, 'GET', $path)['code'];
    $mail = fn(int $id, string $key, string $tail = ''): string => 'index.php?go=file&own=privat&id='.$id.'&key='.$key.$tail;
    $sign = fn(int $id, string $key): string => 'index.php?go=file&own=profile&id='.$id.'&key='.$key;
    $view = fn(string $own, string $name, string $key): string => 'index.php?go=file&own='.$own.'&name='.$name.'&key='.$key.'&preview=1';
    $out = ['privat' => [$code('anna', $mail(701, 'pa-aaaaaaaaaa-3.png')), $code('boris', $mail(701, 'pa-aaaaaaaaaa-3.png')),
        $code('anna', $mail(701, 'pa-aaaaaaaaaa-3.png', '&thumb=1')), $code('clara', $mail(701, 'pa-aaaaaaaaaa-3.png')), $code('', $mail(701, 'pa-aaaaaaaaaa-3.png')),
        $code('anna', $mail(702, 'pb-aaaaaaaaaa-3.png')), $code('boris', $mail(702, 'pb-aaaaaaaaaa-3.png')), $code('anna', $mail(701, 'mine-aaaaaaaaaa-2.png')),
        $code('root', $mail(702, 'pb-aaaaaaaaaa-3.png')), $code('moder', $mail(701, 'pa-aaaaaaaaaa-3.png'))]];
    $out['rule'] = [$code('anna', $mail(703, 'brandbook.pdf')), $code('clara', $mail(703, 'brandbook.pdf')),
        $code('anna', $view('privat', 'account', 'brandbook.pdf'))];
    $out['shut'] = [$code('anna', 'uploads/account/pa-aaaaaaaaaa-3.png'), $code('', 'uploads/profile/sig-aaaaaaaaaa-3.png')];
    $out['pview'] = [$code('anna', $view('privat', 'account', 'mine-aaaaaaaaaa-2.png')), $code('boris', $view('privat', 'account', 'mine-aaaaaaaaaa-2.png')),
        $code('', $view('privat', 'account', 'mine-aaaaaaaaaa-2.png')), $code('root', $view('privat', 'account', 'other-bbbbbbbbbb-4.png')),
        $code('anna', $view('privat', 'profile', 'mine-aaaaaaaaaa-2.png'))];
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=account&op=privat&typ=4')['body'], 'op=addPrivateMessage');
    $page = getRouteReply('anna', 'POST', 'index.php?go=1&op=setPrivateMessageRead', ['token' => $tok, 'id' => '701', 'cid' => '1'])['body'];
    $out['mpage'] = [str_contains($page, 'go=file&amp;own=privat&amp;id=701&amp;key=pa-aaaaaaaaaa-3.png'),
        str_contains($page, 'go=file&amp;own=profile&amp;id=3&amp;key=sig-aaaaaaaaaa-3.png'), str_contains($page, 'uploads/account/')];
    $send = fn(string $text): array => getRouteReply('anna', 'POST', 'index.php?go=1&op=addPrivateMessage', ['token' => $tok, 'name' => 'clara',
        'title' => 'Note', 'text' => $text], ['HX-Request: true']);
    $count = fn(): int => intval($pdo->query('SELECT COUNT(*) FROM '.$pre.'privat WHERE uidout = 2')->fetchColumn());
    $bad = $send('Anna takes [attach=other-bbbbbbbbbb-4.png align=left title=o]');
    $out['msend'] = [$tok !== '', str_contains($bad['body'], ': other-bbbbbbbbbb-4.png'), $count()];
    $out['mgone'] = [str_contains($send('Anna takes [attach=pb-aaaaaaaaaa-3.png align=left title=b]')['body'], ': pb-aaaaaaaaaa-3.png'), $count()];
    $send('Forward [attach=pa-aaaaaaaaaa-3.png align=left title=a]');
    $fwd = intval($pdo->query('SELECT MAX(id) FROM '.$pre.'privat WHERE uidout = 2')->fetchColumn());
    $send('Mine [attach=mine-aaaaaaaaaa-2.png align=left title=m]');
    $out['mfwd'] = [$count(), $code('clara', $mail($fwd, 'pa-aaaaaaaaaa-3.png')), $code('boris', $mail($fwd, 'pa-aaaaaaaaaa-3.png'))];
    $out['sign'] = [$code('', $sign(3, 'sig-aaaaaaaaaa-3.png')), $code('clara', $sign(3, 'sig-aaaaaaaaaa-3.png')), $code('', $sign(2, 'sig-aaaaaaaaaa-3.png')),
        $code('', $sign(3, 'own-aaaaaaaaaa-2.png'))];
    $conf = require $rwork.'/config/users.php';
    $conf['users']['prof'] = '1';
    setRouteFile($rwork.'/config/users.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $out['closed'] = [$code('', $sign(3, 'sig-aaaaaaaaaa-3.png')), $code('anna', $sign(3, 'sig-aaaaaaaaaa-3.png'))];
    $conf['users']['prof'] = '0';
    setRouteFile($rwork.'/config/users.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $out['sview'] = [$code('anna', $view('profile', 'profile', 'own-aaaaaaaaaa-2.png')), $code('boris', $view('profile', 'profile', 'own-aaaaaaaaaa-2.png')),
        $code('anna', $view('profile', 'profile', 'other-bbbbbbbbbb-4.png'))];
    $page = getRouteReply('', 'GET', 'index.php?name=forum&op=view&id=601')['body'];
    $out['spage'] = [str_contains($page, 'go=file&amp;own=profile&amp;id=3&amp;key=sig-aaaaaaaaaa-3.png'), str_contains($page, 'uploads/account/')];
    $page = getRouteReply('', 'GET', 'index.php?name=account&op=view&uname=boris')['body'];
    $out['sprof'] = str_contains($page, 'go=file&amp;own=profile&amp;id=3&amp;key=sig-aaaaaaaaaa-3.png');
    $conf = require $rwork.'/config/fields.php';
    $conf['fields']['account'] = [];
    setRouteFile($rwork.'/config/fields.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $form = getRouteReply('anna', 'GET', 'index.php?name=account&op=edithome')['body'];
    $tok = getRouteToken($form, 'savehome');
    $save = fn(string $sig): array => getRouteReply('anna', 'POST', 'index.php?name=account', ['op' => 'savehome', 'token' => $tok, 'mail' => 'anna@probe.test',
        'sig' => $sig, 'block' => '']);
    $sig = fn(): string => (string)$pdo->query('SELECT sig FROM '.$pre.'users WHERE id = 2')->fetchColumn();
    $bad = $save('Anna [attach=other-bbbbbbbbbb-4.png align=left title=o]');
    $out['ssave'] = [$tok !== '', str_contains($bad['body'], ': other-bbbbbbbbbb-4.png'), $sig()];
    $save('Anna [attach=own-aaaaaaaaaa-2.png align=left title=m]');
    $out['sown'] = [$sig(), $code('', $sign(2, 'own-aaaaaaaaaa-2.png')), str_contains($form, 'place=profile.attach')];
    return $out;
}

# The unused filter of the upload browser in every covered folder: an old file no row names is listed, a named one of any state, its thumb and a fresh one are not
function getRouteUnused(PDO $pdo): array {
    global $rwork;
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    mkdir($rwork.'/uploads/avatars', 0777, true);
    foreach (['ava-aaaaaaaaaa.png', 'lost-aaaaaaaaaa.png'] as $one) file_put_contents($rwork.'/uploads/avatars/'.$one, $png);
    file_put_contents($rwork.'/uploads/voting/lost-aaaaaaaaaa.png', $png);
    $pdo->exec('UPDATE '.RPREF.'_users SET avatar = \'ava-aaaaaaaaaa.png\' WHERE id = 2');
    $old = ['forum/fa-aaaaaaaaaa.png', 'forum/free-aaaaaaaaaa.png', 'forum/thumb/fa-aaaaaaaaaa.png', 'node/news/att-aaaaaaaaaa.png', 'node/news/cover-cccccccccc.png',
        'node/news/manual-dddddddddd.pdf', 'node/news/other-bbbbbbbbbb.png', 'avatars/ava-aaaaaaaaaa.png', 'avatars/lost-aaaaaaaaaa.png', 'account/pa-aaaaaaaaaa-3.png',
        'account/other-bbbbbbbbbb-4.png', 'profile/sig-aaaaaaaaaa-3.png', 'profile/pc-aaaaaaaaaa-4.png', 'profile/other-bbbbbbbbbb-4.png', 'voting/va-aaaaaaaaaa-3.png',
        'voting/other-bbbbbbbbbb-4.png', 'voting/vb-aaaaaaaaaa-2.png', 'voting/lost-aaaaaaaaaa.png'];
    foreach ($old as $one) touch($rwork.'/uploads/'.$one, time() - 2 * 86400);
    $list = function (string $dir, bool $lone): array {
        $body = getRouteReply('root', 'GET', 'admin.php?name=uploads&dir='.$dir.($lone ? '&unused=1' : ''))['body'];
        preg_match_all('#<tr data-sl-fm-file="([^"]+)"#', $body, $rows);
        $num = preg_match('#bi-funnel" aria-hidden="true"></i>&nbsp;[^<]*?(\d+)</a>#', $body, $hit) ? intval($hit[1]) : -1;
        return ['rows' => $rows[1], 'count' => $num, 'body' => $body];
    };
    $forum = $list('forum', true);
    $out = ['unused' => ['forum' => [$forum['rows'], $forum['count']], 'thumb' => $list('forum/thumb', true)['rows'], 'news' => $list('node/news', true)['rows'],
        'avatars' => $list('avatars', true)['rows'], 'account' => $list('account', true)['rows'], 'profile' => $list('profile', true)['rows'],
        'voting' => $list('voting', true)['rows'], 'plain' => $list('forum', false)['count'], 'node' => $list('node', false)['count']]];
    $tok = getRouteToken($forum['body'], 'sl-fm-ops');
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'uploads', 'op' => 'fmdelete', 'ctx' => 'uploads', 'back' => 'forum', 'unused' => '1', 'token' => $tok,
        'mark' => ['forum/free-aaaaaaaaaa.png']]);
    $out['unused']['delete'] = [$gone['code'], str_ends_with($gone['head']['location'] ?? '', '&dir=forum&unused=1'), is_file($rwork.'/uploads/forum/free-aaaaaaaaaa.png'),
        $list('forum', true)['rows']];
    return $out;
}

# The comments of a poll and of a profile on the file route: published and pending, a hidden poll, a guest, the author, a moderator, the own block and the writers of a comment
function getRouteComment(PDO $pdo): array {
    global $rwork;
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, acomm, typ, status) VALUES'
        .' (801, \'\', \'Open poll\', \'A|B\', \'0|0\', \'2026-01-01 10:00:00\', \'2099-12-31 10:00:00\', \'\', 2, 0, 1),'
        .' (802, \'\', \'Later poll\', \'A|B\', \'0|0\', \'2099-01-01 10:00:00\', \'2099-12-31 10:00:00\', \'\', 2, 0, 1)');
    $pdo->exec('INSERT INTO '.$pre.'comment (id, pid, cid, modul, time, uid, name, ip, body, status, shown) VALUES'
        .' (901, 0, 801, \'voting\', NOW(), 3, \'boris\', \'127.0.0.1\', \'Poll [attach=va-aaaaaaaaaa-3.png align=left title=a]\', 1, NOW()),'
        .' (902, 0, 801, \'voting\', NOW(), 2, \'anna\', \'127.0.0.1\', \'Wait [attach=vb-aaaaaaaaaa-2.png align=left title=b]\', 0, NULL),'
        .' (903, 0, 802, \'voting\', NOW(), 3, \'boris\', \'127.0.0.1\', \'Later [attach=vc-aaaaaaaaaa-3.png align=left title=c]\', 1, NOW()),'
        .' (911, 0, 3, \'account\', NOW(), 4, \'clara\', \'127.0.0.1\', \'Hi [attach=pc-aaaaaaaaaa-4.png align=left title=c]\', 1, NOW()),'
        .' (912, 0, 3, \'account\', NOW(), 2, \'anna\', \'127.0.0.1\', \'Wait [attach=pd-aaaaaaaaaa-2.png align=left title=d]\', 0, NULL)');
    $pdo->exec('UPDATE '.$pre.'users SET block = \'Mine [attach=blk-aaaaaaaaaa-3.png align=left title=k]\' WHERE id = 3');
    $pdo->exec('UPDATE '.$pre.'nodes SET comon = 2 WHERE id = 101');
    $code = fn(string $who, string $path): int => getRouteReply($who, 'GET', $path)['code'];
    $file = fn(string $own, int $id, string $key, string $tail = ''): string => 'index.php?go=file&own='.$own.'&id='.$id.'&key='.$key.$tail;
    $view = fn(string $name, string $key): string => 'index.php?go=file&own=comment&name='.$name.'&key='.$key.'&preview=1';
    $out = ['poll' => [$code('', $file('comment', 901, 'va-aaaaaaaaaa-3.png')), $code('', $file('comment', 901, 'va-aaaaaaaaaa-3.png', '&thumb=1')),
        $code('', $file('comment', 902, 'vb-aaaaaaaaaa-2.png')), $code('anna', $file('comment', 902, 'vb-aaaaaaaaaa-2.png')),
        $code('root', $file('comment', 902, 'vb-aaaaaaaaaa-2.png')), $code('', $file('comment', 903, 'vc-aaaaaaaaaa-3.png')),
        $code('', $file('comment', 901, 'vb-aaaaaaaaaa-2.png')), $code('moder', $file('comment', 902, 'vb-aaaaaaaaaa-2.png'))]];
    $out['prof'] = [$code('', $file('comment', 911, 'pc-aaaaaaaaaa-4.png')), $code('', $file('comment', 912, 'pd-aaaaaaaaaa-2.png')),
        $code('anna', $file('comment', 912, 'pd-aaaaaaaaaa-2.png')), $code('root', $file('comment', 912, 'pd-aaaaaaaaaa-2.png')),
        $code('', $file('profile', 3, 'pc-aaaaaaaaaa-4.png'))];
    $out['block'] = [$code('boris', $file('profile', 3, 'blk-aaaaaaaaaa-3.png')), $code('anna', $file('profile', 3, 'blk-aaaaaaaaaa-3.png')),
        $code('', $file('profile', 3, 'blk-aaaaaaaaaa-3.png')), $code('root', $file('profile', 3, 'blk-aaaaaaaaaa-3.png'))];
    $out['vshut'] = [$code('', 'uploads/voting/va-aaaaaaaaaa-3.png'), $code('root', 'uploads/voting/va-aaaaaaaaaa-3.png')];
    $out['vview'] = [$code('anna', $view('voting', 'mine-aaaaaaaaaa-2.png')), $code('boris', $view('voting', 'mine-aaaaaaaaaa-2.png')),
        $code('', $view('voting', 'mine-aaaaaaaaaa-2.png')), $code('root', $view('voting', 'other-bbbbbbbbbb-4.png')), $code('anna', $view('profile', 'own-aaaaaaaaaa-2.png'))];
    $conf = require $rwork.'/config/users.php';
    $conf['users']['prof'] = '1';
    setRouteFile($rwork.'/config/users.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $out['pshut'] = [$code('', $file('comment', 911, 'pc-aaaaaaaaaa-4.png')), $code('anna', $file('comment', 911, 'pc-aaaaaaaaaa-4.png'))];
    $conf['users']['prof'] = '0';
    setRouteFile($rwork.'/config/users.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $page = getRouteReply('', 'GET', 'index.php?name=voting&op=view&id=801')['body'];
    $out['vpage'] = [str_contains($page, 'go=file&amp;own=comment&amp;id=901&amp;key=va-aaaaaaaaaa-3.png'), str_contains($page, 'uploads/voting/'),
        str_contains($page, 'vb-aaaaaaaaaa-2.png')];
    $page = getRouteReply('', 'GET', 'index.php?name=account&op=view&uname=boris')['body'];
    $out['ppage'] = [str_contains($page, 'go=file&amp;own=comment&amp;id=911&amp;key=pc-aaaaaaaaaa-4.png'), str_contains($page, 'pd-aaaaaaaaaa-2.png')];
    $html = getRouteReply('anna', 'GET', 'index.php?name=voting&op=view&id=801')['body'];
    $tok = preg_match('#id="formcsave".*?name="token"\s+value="([a-f0-9]{64})"#s', $html, $hit) ? $hit[1] : '';
    $add = fn(string $mod, int $id, string $text): string => getRouteReply('anna', 'POST', 'index.php?go=1&op=addComment&id='.$id.'&mod='.$mod.'&com=1',
        ['text' => $text, 'name' => '', 'token' => $tok], ['HX-Request: true'])['body'];
    $count = fn(string $mod): int => intval($pdo->query('SELECT COUNT(*) FROM '.$pre.'comment WHERE uid = 2 AND modul = '.$pdo->quote($mod))->fetchColumn());
    $was = [$count('voting'), $count('account'), $count('news')];
    $out['pwrite'] = [$tok !== '', str_contains($add('voting', 801, 'Takes [attach=other-bbbbbbbbbb-4.png align=left title=o]'), ': other-bbbbbbbbbb-4.png'),
        str_contains($add('voting', 801, 'Takes [attach=vc-aaaaaaaaaa-3.png align=left title=c]'), ': vc-aaaaaaaaaa-3.png')];
    $add('voting', 801, 'Quotes [attach=va-aaaaaaaaaa-3.png align=left title=a]');
    $add('voting', 801, 'Shows [attach=mine-aaaaaaaaaa-2.png align=left title=m]');
    $out['pwrite'][] = $count('voting') - $was[0];
    $mine = $pdo->query('SELECT id, body FROM '.$pre.'comment WHERE uid = 2 AND modul = \'voting\' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $body = fn(int $id): string => (string)$pdo->query('SELECT body FROM '.$pre.'comment WHERE id = '.$id)->fetchColumn();
    $edit = fn(string $text): array => getRouteReply('anna', 'POST', 'index.php?go=1&op=updateQuickEdit', ['kind' => 'comment', 'id' => (string)$mine['id'],
        'field' => 'body', 'stamp' => sha1($body((int)$mine['id'])."\0"), 'text' => $text], ['X-CSRF-TOKEN: '.$tok]);
    $bad = $edit($mine['body'].' [attach=other-bbbbbbbbbb-4.png align=left title=o]');
    $out['pedit'] = [str_contains($bad['body'], ': other-bbbbbbbbbb-4.png'), $body((int)$mine['id']) === $mine['body']];
    $edit($mine['body'].' [attach=va-aaaaaaaaaa-3.png align=left title=a]');
    $out['pedit'][] = $body((int)$mine['id']) === $mine['body'].' [attach=va-aaaaaaaaaa-3.png align=left title=a]';
    $mtok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=comments&op=edit&id=901')['body'], 'editsave');
    $more = $body(901).' [attach=other-bbbbbbbbbb-4.png align=left title=o]';
    getRouteReply('root', 'POST', 'admin.php?name=comments', ['op' => 'editsave', 'id' => '901', 'comment' => $more, 'token' => $mtok]);
    $out['medit'] = [$mtok !== '', $body(901) === $more];
    $out['awrite'] = [str_contains($add('account', 3, 'Takes [attach=blk-aaaaaaaaaa-3.png align=left title=k]'), ': blk-aaaaaaaaaa-3.png')];
    $add('account', 3, 'Shows [attach=own-aaaaaaaaaa-2.png align=left title=m]');
    $out['awrite'][] = $count('account') - $was[1];
    $out['nwrite'] = [str_contains($add('news', 101, 'Takes [attach=other-bbbbbbbbbb.png align=left title=o]'), ': other-bbbbbbbbbb.png')];
    $add('news', 101, 'Quotes [attach=att-aaaaaaaaaa.png align=left title=a]');
    $out['nwrite'][] = $count('news') - $was[2];
    return $out;
}

# The time forms of the schema over real requests: the cleanups, a block on a page with a centre column, the sessions, the forum mark
function getRouteTime(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $one = fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
    $row = fn(string $sql): array => $pdo->query($sql)->fetch(PDO::FETCH_NUM) ?: [];
    $pdo->exec('INSERT INTO '.$pre.'users_temp (name, email, password, regdate, code) VALUES (\'stale\', \'stale@probe.test\', \'x\', NOW() - INTERVAL 2 DAY, \'a\'),'
        .' (\'fresh\', \'fresh@probe.test\', \'x\', NOW() - INTERVAL 1 HOUR, \'b\')');
    getRouteReply('', 'GET', 'index.php?name=account&op=activate&user=nobody&num=none');
    $out = ['temp' => $pdo->query('SELECT name FROM '.$pre.'users_temp ORDER BY name')->fetchAll(PDO::FETCH_COLUMN)];
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, status) VALUES'
        .' (1, \'\', \'Probe poll\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 DAY, \'\', 0)');
    $pdo->exec('INSERT INTO '.$pre.'rating (mid, modul, time, uid, ip) VALUES (1, \'voting\', UNIX_TIMESTAMP() - 40000000, 0, \'10.0.0.1\'),'
        .' (1, \'voting\', UNIX_TIMESTAMP(), 0, \'10.0.0.2\')');
    $poll = getRouteReply('', 'GET', 'index.php?name=voting&op=view&id=1');
    $out['rating'] = [$poll['code'], $pdo->query('SELECT ip FROM '.$pre.'rating ORDER BY ip')->fetchAll(PDO::FETCH_COLUMN)];
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param) VALUES'
        .' (82, \'\', \'Stale feed\', \'kept feed\', \'http://127.0.0.1:1/feed.xml\', \'c\', 1, 1, 3600, 0, \'\', \'\', 0, NULL, \'\', \'all\', \'\'),'
        .' (83, \'\', \'Fresh feed\', \'fresh feed\', \'http://127.0.0.1:1/feed.xml\', \'c\', 2, 1, 3600, UNIX_TIMESTAMP() - 10, \'\', \'\', 0, NULL, \'\', \'all\', \'\'),'
        .' (80, \'\', \'Gone block\', \'gone text\', \'\', \'c\', 3, 1, 0, 0, \'\', \'\', 0, NOW() - INTERVAL 1 HOUR, \'d\', \'all\', \'\'),'
        .' (81, \'\', \'Kept block\', \'kept text\', \'\', \'c\', 4, 1, 0, 0, \'\', \'\', 0, NOW() + INTERVAL 1 DAY, \'d\', \'all\', \'\')');
    $pdo->exec('INSERT INTO '.$pre.'session (uname, time, ip, guest, modul, url) VALUES (\'oldbot\', UNIX_TIMESTAMP() - 5000, \'10.0.0.3\', 1, \'news\', \'\'),'
        .' (\'newbot\', UNIX_TIMESTAMP(), \'10.0.0.4\', 1, \'news\', \'\')');
    file_put_contents($work.'/counter/session.log', '0');
    $was = time();
    $feed = getRouteReply('', 'GET', 'index.php?name=news');
    getRouteReply('', 'GET', '/');
    $out['blocks'] = [$feed['code'], $row('SELECT time >= '.($was - 1).', content FROM '.$pre.'blocks WHERE id = 82'),
        $row('SELECT time < '.$was.' FROM '.$pre.'blocks WHERE id = 83'), $row('SELECT status, expire FROM '.$pre.'blocks WHERE id = 80'),
        $row('SELECT status, expire > NOW() FROM '.$pre.'blocks WHERE id = 81')];
    $out['session'] = $pdo->query('SELECT uname FROM '.$pre.'session WHERE uname LIKE \'%bot\' ORDER BY uname')->fetchAll(PDO::FETCH_COLUMN);
    $add = getRouteReply('root', 'GET', 'admin.php?name=blocks&op=add');
    getRouteReply('root', 'POST', 'admin.php?name=blocks', ['op' => 'addsave', 'token' => getRouteToken($add['body'], 'addsave'), 'title' => 'Timed block',
        'content' => 'timed text', 'bpos' => 'l', 'status' => '1', 'view' => '0', 'expire' => '2', 'action' => 'd', 'blockwhere[]' => 'all']);
    $days = 'ROUND(TIMESTAMPDIFF(SECOND, NOW(), expire) / 86400)';
    $out['panel'] = [$one('SELECT '.$days.' FROM '.$pre.'blocks WHERE title = \'Timed block\'')];
    $pdo->exec('INSERT INTO '.$pre.'categories (id, modul, title, intro, status, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (6, \'forum\', \'Times\', \'\', 1, \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'\', \'\')');
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status) VALUES'
        .' (601, 0, 6, 3, \'boris\', \'Older topic\', \'2026-01-01 09:00:00\', \'old\', \'\', 3, \'boris\', \'2026-01-01 10:00:00\', 3),'
        .' (602, 0, 6, 3, \'boris\', \'Newer topic\', \'2026-01-01 09:00:00\', \'new\', \'\', 3, \'boris\', \'2026-01-03 10:00:00\', 3)');
    $pdo->exec('UPDATE '.$pre.'users SET lastvis = \'2026-01-02 12:00:00\' WHERE id = 4');
    $pdo->exec('UPDATE '.$pre.'users SET lastvis = NULL WHERE id = 3');
    $marks = static function (string $html): array {
        $out = [];
        foreach (['Older topic', 'Newer topic'] as $title) {
            $at = strpos($html, 'title="'.$title.'"');
            $cut = ($at === false) ? '' : substr($html, $at, (int)strpos($html, '</a>', $at) - $at);
            $out[] = str_contains($cut, 'sl-topic-new') ? 'new' : (str_contains($cut, 'sl-topic-old') ? 'old' : '');
        }
        return $out;
    };
    $out['forum'] = ['clara' => $marks(getRouteReply('clara', 'GET', 'index.php?name=forum&cat=6')['body']),
        'boris' => $marks(getRouteReply('boris', 'GET', 'index.php?name=forum&cat=6')['body']), 'guest' => $marks(getRouteReply('', 'GET', 'index.php?name=forum&cat=6')['body'])];
    $out['visit'] = [$one('SELECT lastvis IS NOT NULL FROM '.$pre.'users WHERE id = 3'), $one('SELECT lastvis > \'2026-06-01\' FROM '.$pre.'users WHERE id = 4')];
    return $out;
}

# The empty values of the schema over real requests: the address hidden by default, an empty birthday stored as none, a language code read as its name
function getRouteNull(PDO $pdo): array {
    global $rwork;
    $pre = RPREF.'_';
    $conf = require $rwork.'/config/fields.php';
    $conf['fields']['account'] = [];
    setRouteFile($rwork.'/config/fields.php', $conf);
    if (is_file($rwork.'/config/local.php')) unlink($rwork.'/config/local.php');
    $row = fn(string $sql): array => $pdo->query($sql)->fetch(PDO::FETCH_NUM) ?: [];
    $word = fn(string $file, string $key): string => preg_match("#define\('".$key."', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/'.$file), $hit) ? $hit[1] : '?';
    $pick = fn(array $pairs, string $name): ?string => array_values(array_filter($pairs, fn(array $v): bool => $v[0] === $name))[0][1] ?? null;
    $pdo->exec('UPDATE '.$pre.'users SET lang = \'de\' WHERE id = 4');
    $pdo->exec('UPDATE '.$pre.'users SET birthday = \'1990-05-17\' WHERE id = 3');
    $out = ['stored' => $row('SELECT viewmail, birthday, sig, occ, origin FROM '.$pre.'users WHERE id = 4')];
    $prof = getRouteReply('anna', 'GET', 'index.php?name=account&op=view&uname=clara')['body'];
    $out['profile'] = [str_contains($prof, $word('lang/ru.php', '_GERMAN')), str_contains($prof, 'clara@probe.test')];
    $form = getRouteReply('clara', 'GET', 'index.php?name=account&op=edithome')['body'];
    $pairs = getRouteInputs($form, 'savehome');
    $lamp = [$word('modules/account/lang/ru.php', '_ACCOUNT_HIDDEN'), $word('modules/account/lang/ru.php', '_ACCOUNT_SHOWN')];
    $out['form'] = [$pick($pairs, 'view'), $pick($pairs, 'user_birthday'), str_contains($form, $lamp[0]), str_contains($form, $lamp[1])];
    $save = getRouteReply('clara', 'POST', 'index.php?name=account', getRoutePairs($pairs) + ['sig' => '', 'block' => '']);
    $out['save'] = [$save['code'], $row('SELECT viewmail, birthday FROM '.$pre.'users WHERE id = 4')];
    $form = getRouteReply('boris', 'GET', 'index.php?name=account&op=edithome')['body'];
    $pairs = getRouteInputs($form, 'savehome');
    $was = $pick($pairs, 'user_birthday');
    $save = getRouteReply('boris', 'POST', 'index.php?name=account', getRoutePairs($pairs, ['user_birthday' => '']) + ['sig' => '', 'block' => '']);
    $out['clear'] = [$was, $save['code'], $row('SELECT birthday FROM '.$pre.'users WHERE id = 3')];
    $panel = getRouteInputs(getRouteReply('root', 'GET', 'admin.php?name=account&op=add&id=4')['body'], 'addsave');
    $out['panel'] = [$pick($panel, 'view'), $pick($panel, 'birth')];
    return $out;
}

# The mailing form and its launch over real requests: a save is a draft, a launch hands it over once, a campaign in work or with mail in its queue is neither rewritten nor launched
function getRouteMailing(PDO $pdo): array {
    $pre = RPREF.'_';
    $row = static function (int $id) use ($pdo, $pre): array {
        $one = $pdo->query('SELECT title, status, send, total FROM '.$pre.'newsletter WHERE id = '.$id)->fetch(PDO::FETCH_NUM) ?: ['', -1, -1, -1];
        return [(string)$one[0], (int)$one[1], (int)$one[2], (int)$one[3]];
    };
    $tok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=newsletter&op=add')['body'], 'save');
    $base = ['name' => 'newsletter', 'op' => 'save', 'posttype' => 'save', 'nid' => '0', 'title' => 'Draft one', 'body' => 'Probe text', 'audit' => 'subs-', 'days' => '365',
        'token' => $tok];
    $out = ['save' => getRouteReply('root', 'POST', 'admin.php', $base)['code']];
    $id = (int)$pdo->query('SELECT MAX(id) FROM '.$pre.'newsletter')->fetchColumn();
    $edit = static fn(array $more): array => getRouteReply('root', 'POST', 'admin.php', array_replace($base, ['nid' => (string)$id], $more));
    $start = static fn(string $with): array => getRouteReply('root', 'POST', 'admin.php', ['name' => 'newsletter', 'op' => 'launch', 'id' => (string)$id, 'token' => $with]);
    $out['draft'] = [$row($id), (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'mail')->fetchColumn()];
    $edit(['title' => 'Draft two']);
    $out['edited'] = [$row($id), (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'newsletter')->fetchColumn()];
    $out['fan'] = str_contains(getRouteReply('root', 'GET', 'admin.php?name=newsletter')['body'], 'name="op" value="launch"');
    $start(str_repeat('0', 64));
    $out['badtoken'] = $row($id)[1];
    $start($tok);
    $out['launched'] = $row($id)[1];
    $edit(['title' => 'Late edit']);
    $start($tok);
    $out['inwork'] = $row($id);
    $pdo->exec('UPDATE '.$pre.'newsletter SET status = 6, send = 5, total = 5 WHERE id = '.$id);
    $pdo->exec('INSERT INTO '.$pre.'mail (kind, sender, email, title, body, ref) VALUES (\'newsletter\', \'site@probe.test\', \'late@probe.test\', \'x\', \'\', '.$id.')');
    $edit(['title' => 'Busy edit']);
    $start($tok);
    $out['busy'] = $row($id);
    $pdo->exec('DELETE FROM '.$pre.'mail');
    $out['again'] = str_contains(getRouteReply('root', 'GET', 'admin.php?name=newsletter')['body'], 'name="op" value="launch"');
    $edit(['title' => 'Third']);
    $out['reopened'] = $row($id);
    $edit(['title' => 'Fourth', 'launch' => '1']);
    $out['savelaunch'] = $row($id);
    $pdo->exec('UPDATE '.$pre.'newsletter SET status = 6 WHERE id = '.$id);
    $out['forms'] = [getRouteField(getRouteReply('root', 'GET', 'admin.php?name=newsletter&op=add&id='.$id)['body'], 'nid'),
        getRouteField(getRouteReply('root', 'GET', 'admin.php?name=newsletter&op=add&id='.$id.'&copy=1')['body'], 'nid')];
    $start($tok);
    $out['relaunch'] = $row($id);
    return $out;
}

# The unique address over real requests: a taken one in the settings, a registration racing a held one, a late activation, two OAuth accounts without one
function getRouteEmail(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $data = require $work.'/config/security.php';
    $data['security']['captcha']['active'] = '0';
    setRouteFile($work.'/config/security.php', $data);
    $data = require $work.'/config/oauth.php';
    $data['oauth']['active'] = '1';
    $data['oauth']['google'] = array_replace($data['oauth']['google'], ['active' => '1', 'clientid' => 'probe-client', 'secret' => 'probe-secret']);
    setRouteFile($work.'/config/oauth.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $taken = preg_match("#define\('_ERROR_EMAIL', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/lang/ru.php'), $hit) ? $hit[1] : '?';
    $count = fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
    $pairs = getRouteInputs(getRouteReply('clara', 'GET', 'index.php?name=account&op=edithome')['body'], 'savehome');
    $save = getRouteReply('clara', 'POST', 'index.php?name=account', getRoutePairs($pairs, ['mail' => 'ANNA@probe.test']) + ['sig' => '', 'block' => '']);
    $out = ['save' => [$save['code'], str_contains($save['body'], $taken), $pdo->query('SELECT email FROM '.$pre.'users WHERE id = 4')->fetchColumn()]];
    $pdo->prepare('INSERT INTO '.$pre.'users (id, name, email, password, sig, block, warnings, field, grp, points, ip)'
        .' VALUES (16, \'mailer\', \'mailer@probe.test\', ?, \'\', \'\', \'\', \'\', 0, 0, \'127.0.0.1\')')
        ->execute(['$2y$12$OmJ8Kb9NGj277ClzEh3gyuNwmPjLIXTkRED.be/AiSCwbyyuFvd.q']);
    $addr = fn(): string => (string)$pdo->query('SELECT email FROM '.$pre.'users WHERE id = 16')->fetchColumn();
    $mailer = function(array $more) {
        $pairs = getRouteInputs(getRouteReply('mailer', 'GET', 'index.php?name=account&op=edithome')['body'], 'savehome');
        return getRouteReply('mailer', 'POST', 'index.php?name=account', getRoutePairs($pairs, $more + ['field[field3]' => 'a@probe.test']) + ['sig' => '', 'block' => ''])['code'];
    };
    $out['mailpass'] = [$mailer(['mail' => 'new@probe.test']), $addr(), $mailer(['mail' => 'new@probe.test', 'mailpass' => 'wrong']), $addr()];
    $out['mailpass'][] = $mailer(['mail' => 'new@probe.test', 'mailpass' => 'mail-pass-1']);
    $out['mailpass'][] = $addr();
    $pdo->exec('DELETE FROM '.$pre.'users WHERE id = 16');
    $pairs = getRouteInputs(getRouteReply('root', 'GET', 'admin.php?name=account&op=add&id=4')['body'], 'addsave');
    $more = ['name' => 'account', 'op' => 'addsave', 'sig' => '', 'block' => ''];
    $user = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, ['email' => 'ANNA@probe.test']) + $more);
    $pairs = getRouteInputs(getRouteReply('root', 'GET', 'admin.php?name=admins&op=add&id=2')['body'], 'save');
    $boss = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, ['email' => 'ROOT@probe.test']) + ['name' => 'admins', 'op' => 'save']);
    $out['panel'] = [$user['code'], str_contains($user['body'], $taken), $pdo->query('SELECT email FROM '.$pre.'users WHERE id = 4')->fetchColumn(),
        $boss['code'], str_contains($boss['body'], $taken), $pdo->query('SELECT email FROM '.$pre.'admins WHERE id = 2')->fetchColumn()];
    $pairs = getRouteInputs(getRouteReply('', 'GET', 'index.php?name=account&op=newuser')['body'], 'finnewuser');
    $nick = array_values(array_filter(array_column($pairs, 0), fn($v) => !in_array($v, ['token', 'mail', 'user_password', 'user_password2', 'rules'], true)))[0] ?? '';
    $hold = proc_open([PHP_BINARY, __FILE__, $work, 'mailhold', $GLOBALS['rbase']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $held = trim((string)fgets($pipes[1]));
    $reg = getRouteReply('', 'POST', 'index.php?name=account', getRoutePairs($pairs, [$nick => 'racer', 'mail' => 'race@probe.test']) + ['op' => 'finnewuser']);
    proc_close($hold);
    $out['race'] = [$nick !== '', $held, str_contains($reg['body'], $taken), $count('SELECT COUNT(*) FROM '.$pre.'users_temp WHERE email = \'race@probe.test\''),
        $count('SELECT COUNT(*) FROM '.$pre.'users_temp WHERE name = \'racer\'')];
    $pdo->exec('INSERT INTO '.$pre.'users_temp (name, email, password, regdate, code) VALUES (\'late\', \'late@probe.test\', \'x\', NOW(), \'c0de\')');
    $pdo->exec('INSERT INTO '.$pre.'users (id, name, email, password, sig, block, warnings, field) VALUES (6, \'early\', \'LATE@probe.test\', \'x\', \'\', \'\', \'\', \'\')');
    $act = getRouteReply('', 'GET', 'index.php?name=account&op=activate&user=late&num=c0de');
    $out['activate'] = [str_contains($act['body'], $taken), $count('SELECT COUNT(*) FROM '.$pre.'users_temp WHERE name = \'late\''),
        $count('SELECT COUNT(*) FROM '.$pre.'users WHERE name = \'late\'')];
    $codes = [];
    foreach (['ohne1' => 'Ohne Eins', 'ohne2' => 'Ohne Zwei'] as $who => $name) {
        $ptok = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO '.$pre.'oauth_temp (token, kind, provider, uid, email, uname, redirect, time) VALUES (?, \'pending\', \'google\', ?, \'\', ?, \'/\', ?)')
            ->execute([$ptok, 'sub-'.$who, $name, time()]);
        file_put_contents($work.'/jar-'.$who.'.txt', "127.0.0.1\tFALSE\t/\tFALSE\t0\toauth-pt\t".$ptok."\n", FILE_APPEND);
        $atok = getRouteToken(getRouteReply($who, 'GET', 'index.php?name=account&op=oauth_finish')['body'], 'name="uname"');
        $codes[] = getRouteReply($who, 'POST', 'index.php?name=account', ['op' => 'oauth_finish', 'act' => 'create', 'uname' => $who, 'token' => $atok])['code'];
    }
    $out['oauth'] = [$codes, $count('SELECT COUNT(*) FROM '.$pre.'users WHERE name IN (\'ohne1\', \'ohne2\') AND email IS NULL'),
        $count('SELECT COUNT(*) FROM '.$pre.'user_oauth WHERE puid IN (\'sub-ohne1\', \'sub-ohne2\') AND email = \'\'')];
    return $out;
}

# The journal run: both login journals on, OAuth on with a provider that is never called, a known password for the account clara and the administrator docsman
function addRouteJournalConf(PDO $pdo, string $work): void {
    $data = require $work.'/config/security.php';
    $data['security'] = array_replace($data['security'], ['log' => '0', 'log_a' => '1', 'log_u' => '1']);
    $data['security']['captcha']['active'] = '0';
    setRouteFile($work.'/config/security.php', $data);
    $data = require $work.'/config/oauth.php';
    $data['oauth']['active'] = '1';
    $data['oauth']['google'] = array_replace($data['oauth']['google'], ['active' => '1', 'clientid' => 'probe-client', 'secret' => 'probe-secret']);
    setRouteFile($work.'/config/oauth.php', $data);
    $pdo->prepare('UPDATE '.RPREF.'_users SET password = ? WHERE id = 4')->execute([password_hash('clara-pass-1', PASSWORD_BCRYPT)]);
    $pdo->prepare('UPDATE '.RPREF.'_admins SET password = ? WHERE id = 4')->execute([password_hash('docs-pass-1', PASSWORD_BCRYPT)]);
}

# The lines one journal of the scratch gained since the given count, each reduced to the fields a test compares and whether it carried any part of the request body
function getRouteLines(string $name, int $from = 0): array {
    global $rwork;
    $file = $rwork.'/logs/'.$name.'.log';
    $out = [];
    foreach (array_slice(is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [], $from) as $line) {
        $row = json_decode($line, true);
        if (!is_array($row)) {
            $out[] = ['raw' => $line];
            continue;
        }
        $keep = array_intersect_key($row, array_flip(['level', 'chan', 'msg', 'event', 'aname', 'modul', 'op', 'target', 'num', 'result', 'way', 'uid', 'login', 'prov',
            'blocks', 'block', 'kind']));
        $out[] = $keep + ['body' => array_intersect_key($row, array_flip(['query', 'post', 'cookie_keys', 'session_keys'])) !== []];
    }
    return $out;
}

# The journals of the panel, the logins and OAuth over real requests: what a passed token writes, what a refused one does not, and the logins written once
function getRouteJournal(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $count = fn(string $name): int => count(getRouteLines($name));
    $out = [];
    $gate = getRouteReply('gate', 'POST', 'admin.php', ['op' => 'check_admin', 'name' => 'docsman', 'pwd' => 'wrong-pass']);
    $open = getRouteReply('gate', 'POST', 'admin.php', ['op' => 'check_admin', 'name' => 'docsman', 'pwd' => 'docs-pass-1']);
    $out['panellogin'] = [$gate['code'], $open['code'], getRouteLines('admin')];
    $mark = $count('admin');
    $tok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=voting&op=add')['body'], 'save');
    $base = ['name' => 'voting', 'op' => 'save', 'title' => 'Journal one', 'body' => ['secret body text'], 'answer' => ['0'],
        'date' => '2026-01-01 10:00:00', 'enddate' => '2036-01-01 10:00:00', 'token' => $tok];
    $codes = [getRouteReply('root', 'POST', 'admin.php', $base)['code']];
    $mid = (int)$pdo->query('SELECT id FROM '.$pre.'voting WHERE title = \'Journal one\'')->fetchColumn();
    $codes[] = getRouteReply('root', 'POST', 'admin.php', ['name' => 'voting', 'op' => 'delete', 'id' => [(string)$mid], 'token' => str_repeat('0', 64)])['code'];
    $codes[] = getRouteReply('root', 'POST', 'admin.php', array_replace($base, ['id' => (string)$mid, 'title' => '']))['code'];
    $codes[] = getRouteReply('root', 'POST', 'admin.php', ['name' => 'voting', 'op' => 'delete', 'id' => [(string)$mid], 'token' => $tok])['code'];
    $when = date('Y-m-d H:i:s');
    foreach (['first', 'second'] as $text) {
        $pdo->prepare('INSERT INTO '.$pre.'comment (cid, modul, time, uid, name, ip, body, status, shown) VALUES (101, \'news\', ?, 2, \'anna\', \'127.0.0.1\', ?, 1, ?)')
            ->execute([$when, $text, $when]);
    }
    $cids = $pdo->query('SELECT id FROM '.$pre.'comment ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $ctok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=comments')['body'], 'id="sl-list-pick"');
    $codes[] = getRouteReply('root', 'POST', 'admin.php', ['name' => 'comments', 'op' => 'delete', 'id' => array_map('strval', $cids), 'token' => $ctok])['code'];
    $blocks = getRouteReply('root', 'GET', 'admin.php?name=blocks')['body'];
    $btok = preg_match('#data-sl-drag-token="([a-f0-9]{64})"#', $blocks, $hit) ? $hit[1] : '';
    $codes[] = getRouteReply('root', 'POST', 'index.php?go=5&op=updateAdminBlockOrder', ['ids' => '', 'token' => str_repeat('0', 64)])['code'];
    $codes[] = getRouteReply('root', 'POST', 'index.php?go=5&op=updateAdminBlockOrder', ['ids' => '', 'token' => $btok])['code'];
    $stok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=news')['body'], 'mode');
    $codes[] = getRouteReply('anna', 'POST', 'index.php', ['op' => 'mode', 'mode' => 'dark', 'token' => $stok])['code'];
    $dtok = getRouteToken(getRouteReply('root', 'GET', 'admin.php?name=database&op=dump')['body'], 'name="string"');
    $codes[] = getRouteReply('root', 'POST', 'admin.php?name=database&op=dump', ['type' => 'dump', 'action' => 'exec', 'string' => 'SELECT 1;', 'token' => $dtok])['code'];
    $out['actions'] = ['codes' => $codes, 'tokens' => [$tok !== '', $ctok !== '', $btok !== '', $stok !== '', $dtok !== ''], 'gone' => [$mid > 0,
        (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'voting WHERE id = '.$mid)->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'comment WHERE deleted IS NULL')
        ->fetchColumn()], 'lines' => getRouteLines('admin', $mark), 'database' => getRouteLines('database')];
    $mark = $count('admin');
    mkdir($work.'/logs/admin.log.tmp');
    rename($work.'/logs/admin.log', $work.'/logs/admin.log.tmp/admin.log');
    mkdir($work.'/logs/admin.log');
    $kept = getRouteReply('root', 'POST', 'admin.php', array_replace($base, ['title' => 'Journal kept']))['code'];
    rmdir($work.'/logs/admin.log');
    rename($work.'/logs/admin.log.tmp/admin.log', $work.'/logs/admin.log');
    rmdir($work.'/logs/admin.log.tmp');
    $out['broken'] = [$kept, (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'voting WHERE title = \'Journal kept\'')->fetchColumn(), $count('admin') - $mark];
    $ltok = getRouteToken(getRouteReply('door', 'GET', 'index.php?name=account')['body'], 'user_password');
    $out['sitelogin'] = [$ltok !== '', getRouteReply('door', 'POST', 'index.php?name=account', ['op' => 'login', 'user_name' => 'clara', 'user_password' => 'wrong-pass',
        'token' => $ltok])['code'], getRouteReply('door', 'POST', 'index.php?name=account', ['op' => 'login', 'user_name' => 'clara', 'user_password' => 'clara-pass-1',
        'token' => $ltok])['code']];
    $mark = $count('user');
    $init = getRouteReply('link', 'GET', 'index.php?name=account&op=oauth_init&prov=google');
    $ptok = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO '.$pre.'oauth_temp (token, kind, provider, uid, email, uname, redirect, time) VALUES (?, \'pending\', \'google\', \'sub-clara\', \'\', \'Clara\','
        .' \'/\', ?)')->execute([$ptok, time()]);
    file_put_contents($work.'/jar-link.txt', "127.0.0.1\tFALSE\t/\tFALSE\t0\toauth-pt\t".$ptok."\n", FILE_APPEND);
    $atok = getRouteToken(getRouteReply('link', 'GET', 'index.php?name=account&op=oauth_finish')['body'], 'user_password');
    $link = ['op' => 'oauth_finish', 'act' => 'link', 'user_name' => 'clara', 'user_password' => 'wrong-pass', 'token' => $atok];
    $out['oauth'] = ['codes' => [$init['code'], $atok !== '', getRouteReply('link', 'POST', 'index.php?name=account', $link)['code'],
        getRouteReply('link', 'POST', 'index.php?name=account', array_replace($link, ['user_password' => 'clara-pass-1']))['code']],
        'linked' => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'user_oauth WHERE uid = 4 AND provider = \'google\'')->fetchColumn(),
        'user' => getRouteLines('user'), 'since' => $mark, 'events' => getRouteLines('oauth')];
    $out['read'] = getRouteJournalView($work);
    return $out;
}

# The table of the journals on the logs screen over real requests: the filters, the pager, a foreign line skipped and the link of a module for a super-admin alone
function getRouteJournalView(string $work): array {
    $cells = static function (string $html): array {
        $rows = [];
        if (!preg_match('#<tbody>(.*?)</tbody>#s', $html, $body)) return $rows;
        preg_match_all('#<tr\b.*?</tr>#s', $body[1], $all);
        foreach ($all[0] as $tr) {
            preg_match_all('#<td\b[^>]*>(.*?)</td>#s', $tr, $tds);
            $rows[] = array_map(static fn($v) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8'))), $tds[1]);
        }
        return $rows;
    };
    $page = static fn(string $query): string => getRouteReply('root', 'GET', 'admin.php?name=logs&op=logview&'.$query)['body'];
    $view = static fn(string $query): array => $cells($page($query));
    file_put_contents($work.'/logs/admin.log', "Login: Yes\nForeign block\n---\n", FILE_APPEND);
    $lines = '';
    for ($i = 0; $i < 120; $i++) {
        $lines .= json_encode(['ts' => date('c', time() - 600 + $i), 'level' => $i % 2 ? 'error' : 'warning', 'chan' => 'warn', 'msg' => 'Probe line '.$i,
            'ip' => '127.0.0.1'])."\n";
    }
    file_put_contents($work.'/logs/warn.log', $lines, FILE_APPEND);
    $first = $page('file=warn');
    $soon = date('Y-m-d', time() + 86400 * 2);
    $past = date('Y-m-d', time() - 86400 * 2);
    $tabs = getRouteReply('root', 'GET', 'admin.php?name=voting')['body'];
    $help = getRouteReply('helper', 'GET', 'admin.php?name=comments');
    $deny = getRouteReply('helper', 'GET', 'admin.php?name=logs&op=logview&file=admin');
    return [
        'actions' => $view('file=admin'),
        'logins' => $view('file=admin&event=login'),
        'all' => count($view('file=admin&event=all')),
        'modul' => count($view('file=admin&modul=voting')),
        'open' => count($view('file=admin&res=open')),
        'foreign' => str_contains($page('file=admin&event=all'), 'Foreign block'),
        'pages' => [count($cells($first)), str_contains($first, 'class="sl-pager"'), count($view('file=warn&num=3')), count($view('file=warn&level=error&num=2'))],
        'order' => [$cells($first)[0][2] ?? '', $view('file=warn&level=error')[0][2] ?? '', array_unique(array_column($view('file=warn&level=error'), 1))],
        'days' => [count($view('file=warn&from='.$past)), count($view('file=warn&from='.$soon)), count($view('file=warn&to='.$past))],
        'link' => [str_contains($tabs, 'op=logview'), $help['code'], str_contains($help['body'], 'op=logview'),
            str_contains($deny['body'], '<tbody>')],
    ];
}

# The keys and the token the secrets run starts from, the request journal on, and the administrator boss delegated both sections that used to hold them
function addRouteSecretConf(PDO $pdo, string $work): void {
    $data = require $work.'/config/security.php';
    $data['security'] = array_replace($data['security'], ['log' => '1', 'log_a' => '1']);
    setRouteFile($work.'/config/security.php', $data);
    $data = require $work.'/config/oauth.php';
    $data['oauth']['google'] = array_replace($data['oauth']['google'], ['clientid' => 'probe-gid', 'secret' => 'probe-gkey-old']);
    $data['oauth']['microsoft'] = array_replace($data['oauth']['microsoft'], ['clientid' => 'probe-mid', 'secret' => 'probe-mkey-old']);
    setRouteFile($work.'/config/oauth.php', $data);
    setRouteFile($work.'/config/changelog.php', ['changelog' => ['source' => 'local', 'ghowner' => 'probe', 'ghrepo' => 'probe', 'ghtoken' => 'probe-ghtoken-old', 'limit' => '50',
        'rows' => '', 'span' => '', 'cachettl' => '900', 'grpdate' => '0', 'showfile' => '0', 'showstat' => '0', 'exporten' => '0']]);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $pdo->exec('UPDATE '.RPREF.'_admins SET modules = \'account,changelog\' WHERE id = 3');
}

# The secrets over real requests: a delegated administrator neither sees nor writes them while the rest of a form still saves, a super-administrator does both, no journal holds one
function getRouteSecrets(string $work): array {
    $file = static fn(string $name): string => (string)file_get_contents($work.'/config/'.$name.'.php');
    $seen = static fn(array $reply): array => array_map(static fn(string $v): bool => str_contains($reply['body'], $v),
        ['probe-gkey-old', 'probe-mkey-old', 'name="gsecret"', 'probe-ghtoken-old', 'name="ghtoken"', 'name="ghowner"', 'name="ghrepo"', 'name="source"']);
    $acc = getRouteReply('boss', 'GET', 'admin.php?name=account&op=config');
    $log = getRouteReply('boss', 'GET', 'admin.php?name=changelog&op=config');
    $sec = getRouteReply('boss', 'GET', 'admin.php?name=security&op=oauthkeys');
    $out = ['boss' => ['account' => [$acc['code'], $seen($acc)], 'changelog' => [$log['code'], $seen($log)], 'security' => $seen($sec)]];
    $pairs = getRoutePairs(getRouteInputs($acc['body'], 'save'), ['awidth' => '321']);
    $save = getRouteReply('boss', 'POST', 'admin.php', $pairs + ['rules' => '', 'name' => 'account', 'op' => 'save', 'gsecret' => 'probe-stolen', 'oactive' => '1']);
    $deny = getRouteReply('boss', 'POST', 'admin.php', ['name' => 'security', 'op' => 'oauthsave', 'token' => (string)($pairs['token'] ?? ''), 'gsecret' => 'probe-stolen']);
    $mark = 'name=changelog&amp;op=configsave';
    $form = ['token' => getRouteToken($log['body'], $mark), 'source' => 'github', 'ghowner' => 'probe-foreign', 'ghrepo' => 'probe-foreign', 'limit' => '50', 'rows' => '11',
        'cachettl' => '900', 'ghtoken' => 'probe-stolen'];
    $chlog = getRouteReply('boss', 'POST', 'admin.php?name=changelog&op=configsave', $form);
    $text = $file('changelog');
    $own = getRouteReply('boss', 'POST', 'admin.php?name=changelog&op=configsave',
        ['rows' => '12'] + array_diff_key($form, array_flip(['source', 'ghowner', 'ghrepo', 'ghtoken'])));
    $kept = $file('changelog');
    $out['write'] = ['codes' => [$save['code'], $chlog['code'], $own['code']], 'denied' => str_contains($deny['body'], 'probe-gkey-old'),
        'users' => str_contains($file('users'), "'awidth' => '321'"),
        'oauth' => [str_contains($file('oauth'), 'probe-gkey-old'), str_contains($file('oauth'), 'probe-stolen')],
        'token' => [str_contains($text, 'probe-ghtoken-old'), str_contains($text, 'probe-stolen'), str_contains($text, "'rows' => '11'")],
        'place' => [str_contains($text, "'source' => 'local'"), str_contains($text, 'probe-foreign')],
        'own' => [str_contains($kept, "'rows' => '12'"), str_contains($kept, 'probe-ghtoken-old'), str_contains($kept, "'source' => 'local'")]];
    $page = getRouteReply('root', 'GET', 'admin.php?name=security&op=oauthkeys');
    $pairs = getRoutePairs(getRouteInputs($page['body'], 'oauthsave'), ['gsecret' => 'probe-gkey-new']);
    $none = getRouteReply('root', 'POST', 'admin.php', array_diff_key($pairs, ['token' => 1]));
    $cold = str_contains($file('oauth'), 'probe-gkey-new');
    $done = getRouteReply('root', 'POST', 'admin.php', $pairs);
    $mine = getRouteReply('root', 'GET', 'admin.php?name=changelog&op=config');
    $next = getRouteReply('root', 'POST', 'admin.php?name=changelog&op=configsave', ['ghtoken' => 'probe-ghtoken-new', 'ghowner' => 'probe-root', 'source' => 'local',
        'token' => getRouteToken($mine['body'], $mark)] + $form);
    $out['root'] = ['seen' => [$seen($page), $seen($mine)], 'codes' => [$none['code'], $done['code'], $next['code']], 'cold' => $cold,
        'oauth' => [str_contains($file('oauth'), 'probe-gkey-new'), str_contains($file('oauth'), 'probe-mkey-old'), str_contains($file('oauth'), "'jwks' =>")],
        'token' => [str_contains($file('changelog'), 'probe-ghtoken-new'), str_contains($file('changelog'), 'probe-ghtoken-old'), str_contains($file('changelog'), 'probe-root')]];
    $held = [];
    foreach (glob($work.'/logs/*') ?: [] as $one) {
        $text = is_file($one) ? (string)file_get_contents($one) : '';
        if (preg_match('/probe-(gkey|mkey|ghtoken|stolen)/', $text)) $held[] = basename($one);
    }
    $out['logs'] = ['held' => $held, 'request' => str_contains((string)(is_file($work.'/logs/request.log') ? file_get_contents($work.'/logs/request.log') : ''), 'gsecret')];
    return $out;
}

# The proxy list the forms of the settings file must keep, both jobs switched on, and one journal so the list of the journals has a row
function addRouteFormConf(string $work): void {
    $data = require $work.'/config/security.php';
    $data['security'] = array_replace($data['security'], ['proxy' => '10.9.8.7/32', 'log_b' => '1', 'log_d' => '1', 'mail_d' => '0', 'dump_age' => '7', 'write_h' => '1']);
    setRouteFile($work.'/config/security.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    if (!is_dir($work.'/logs')) mkdir($work.'/logs', 0777, true);
    file_put_contents($work.'/logs/admin.log', '');
}

# The three forms that write config/security.php over real requests: each shows its own fields, writes them alone and leaves every other key as it was
function getRouteForms(string $work): array {
    $text = static fn(): string => (string)file_get_contents($work.'/config/security.php');
    $keys = ['log_b', 'dump_age', 'log_d', 'dump_skip', 'mail_d', 'log', 'error_log', 'write_h', 'write_w', 'log_a', 'log_u', 'log_size', 'sess_d', 'sess_b'];
    $urls = ['dbbackup' => 'name=scheduler&op=add&job=dbbackup', 'filescan' => 'name=scheduler&op=add&job=filescan', 'sitemap' => 'name=scheduler&op=add&job=sitemap',
        'logs' => 'name=logs&op=config', 'security' => 'name=security&op=config'];
    $out = ['fields' => [], 'pages' => []];
    $body = [];
    foreach ($urls as $key => $url) {
        $body[$key] = getRouteReply('root', 'GET', 'admin.php?'.$url)['body'];
        $out['fields'][$key] = array_values(array_filter($keys, static fn(string $v): bool => str_contains($body[$key], 'name="'.$v.'"')));
    }
    foreach (['name=logs', 'name=logs&op=logins', 'name=logs&op=info', 'name=security', 'name=security&op=banlist'] as $url) {
        $out['pages'][$url] = getRouteReply('root', 'GET', 'admin.php?'.$url)['code'];
    }
    $list = getRouteReply('root', 'GET', 'admin.php?name=logs')['body'];
    $none = [];
    foreach (glob(dirname(__DIR__, 2).'/admin/lang/*.php') ?: [] as $one) {
        if (preg_match("/define\('_SEC_CHECK_NONE','([^']+)'\)/", (string)file_get_contents($one), $hit)) $none[] = htmlspecialchars($hit[1], ENT_QUOTES);
    }
    $told = static fn(string $html): bool => array_filter($none, static fn(string $v): bool => str_contains($html, $v)) !== [];
    $out['alert'] = [$told(getRouteReply('root', 'GET', 'admin.php?name=security')['body']), $told($list), str_contains($list, 'file=admin')];
    $warn = static function (): array {
        preg_match_all('#<a\b[^>]*>#', getRouteReply('root', 'GET', 'admin.php?name=scheduler')['body'], $tags);
        $seen = [];
        foreach ($tags[0] as $tag) {
            if (!str_contains($tag, 'sl-dial') && preg_match('#name=scheduler&amp;op=add&amp;job=([a-z]+)#', $tag, $hit)) $seen[] = $hit[1];
        }
        return $seen;
    };
    $out['warn'] = [$warn()];
    $was = (require $work.'/config/security.php')['security'];
    $flip = static fn(string $key): string => ((string)($was[$key] ?? '0') === '1') ? '0' : '1';
    $job = getRoutePairs(getRouteInputs($body['dbbackup'], 'save'));
    $cold = getRouteReply('root', 'POST', 'admin.php', array_diff_key(['log_b' => '0', 'dump_age' => '3'] + $job, ['token' => 1]));
    $out['cold'] = [$cold['code'], str_contains($text(), "'dump_age' => '3'")];
    $one = getRouteReply('root', 'POST', 'admin.php', ['log_b' => '0', 'dump_age' => '3'] + $job);
    $job = getRoutePairs(getRouteInputs($body['filescan'], 'save'));
    $two = getRouteReply('root', 'POST', 'admin.php', ['log_d' => '0', 'mail_d' => '1', 'dump_skip' => "./one\\two\n..\\up\n.git\n.git/\n"] + $job);
    $job = getRoutePairs(getRouteInputs($body['logs'], 'configsave'));
    $tri = getRouteReply('root', 'POST', 'admin.php', ['log_size' => '12345', 'write_h' => '0'] + $job);
    $job = getRoutePairs(getRouteInputs($body['security'], 'configsave'));
    $out['warn'][] = $warn();
    $own = ['error' => '1', 'idle' => '33', 'blocker_cookie' => 'probecook', 'url_get' => $flip('url_get'), 'url_post' => $flip('url_post'), 'mail' => $flip('mail'),
        'mail_w' => $flip('mail_w'), 'block' => $flip('block'), 'cap_ttl' => '777'];
    $sec = getRouteReply('root', 'POST', 'admin.php', $own + $job);
    $data = $text();
    $out['codes'] = [$one['code'], $two['code'], $tri['code'], $sec['code']];
    $out['saved'] = array_map(static fn(string $v): bool => str_contains($data, $v), ["'log_b' => '0'", "'dump_age' => '3'", "'log_d' => '0'", "'mail_d' => '1'",
        "'dump_skip' => 'one/two/\n.git/'", "'log_size' => '12345'", "'write_h' => '0'", "'proxy' => '10.9.8.7/32'", "'error' => '1'", "'idle' => '1980'",
        "'blocker_cookie' => 'probecook'", "'ttl' => '777'", "'url_get' => '".$own['url_get']."'", "'url_post' => '".$own['url_post']."'", "'mail' => '".$own['mail']."'",
        "'mail_w' => '".$own['mail_w']."'", "'block' => '".$own['block']."'"]);
    $out['secret'] = strlen((string)((require $work.'/config/security.php')['security']['secret'] ?? ''));
    return $out;
}

# The refuse run: no ban and no report mail behind the hack page, no captcha on the contact form, so each request answers for its own rule alone
function addRouteRefuseConf(string $work): void {
    $data = require $work.'/config/security.php';
    $data['security'] = array_replace($data['security'], ['block' => '0', 'mail' => '0', 'mail_w' => '0', 'error' => '0']);
    $data['security']['captcha'] = array_replace($data['security']['captcha'], ['active' => '0']);
    setRouteFile($work.'/config/security.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The number inputs of the form that carries the op, by name, each once
function getRouteNumbers(string $html, string $op): array {
    preg_match_all('#<form\b.*?</form>#s', $html, $all);
    foreach ($all[0] as $form) {
        if (!preg_match('#name="op"\s+value="'.preg_quote($op, '#').'"#', $form)) continue;
        preg_match_all('#<input\b[^>]*type="number"[^>]*>#s', $form, $tags);
        $out = [];
        foreach ($tags[0] as $tag) if (preg_match('#name="([^"]*)"#', $tag, $hit)) $out[html_entity_decode($hit[1], ENT_QUOTES)] = true;
        return array_keys($out);
    }
    return [];
}

# The refusals over real requests: a contact message past the room of a text, every number field of the settings forms, and the status of the pages setExit() prints
function getRouteRefuse(PDO $pdo, string $work): array {
    global $rport;
    $mails = static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM '.RPREF.'_mail WHERE kind = \'contact\'')->fetchColumn();
    $send = static function (string $text) use ($mails, $rport): array {
        $page = getRouteReply('', 'GET', 'index.php?name=contact')['body'];
        $path = preg_match('#<form\b[^>]*action="([^"]*)"[^>]*>(?:(?!</form>).)*name="send"#s', $page, $hit) ? html_entity_decode($hit[1]) : '';
        $was = $mails();
        $one = getRouteReply('', 'POST', str_replace('http://127.0.0.1:'.$rport.'/', '', $path ?: 'index.php?name=contact'),
            ['token' => getRouteToken($page, 'name="send"'), 'send' => '1', 'sname' => 'Probe', 'semail' => 'probe@example.com', 'message' => $text], [], false);
        return [$one['code'], $mails() - $was, str_contains($one['body'], 'Текст длиннее, чем вмещает это поле'), str_contains($one['body'], substr($text, 0, 200))];
    };
    $out = ['contact' => ['over' => $send(str_repeat('a', 65536)), 'wide' => $send(str_repeat('я', 32768)), 'fit' => $send(str_repeat('я', 32767).'a')]];
    $hash = static function () use ($work): string {
        $sum = '';
        foreach (glob($work.'/config/*.php') ?: [] as $file) if (basename($file) !== 'local.php') $sum .= basename($file).sha1_file($file);
        return sha1($sum);
    };
    $forms = ['comments' => ['name=comments&op=config', 'save'], 'config' => ['name=config', 'save'], 'favorites' => ['name=favorites&op=config', 'save'],
        'lang' => ['name=lang&op=config', 'configsave'], 'logs' => ['name=logs&op=config', 'configsave'], 'mail' => ['name=newsletter&op=mailconf', 'mailsave'],
        'newsletter' => ['name=newsletter&op=config', 'configsave'], 'privat' => ['name=privat&op=config', 'save'], 'job' => ['name=scheduler&op=add&job=dbbackup', 'save'],
        'limit' => ['name=scheduler&op=add&job=nodepublish', 'save'], 'security' => ['name=security&op=config', 'configsave'],
        'uploads' => ['name=uploads&op=config', 'configsave'], 'account' => ['name=account&op=config', 'save'], 'changelog' => ['name=changelog&op=config', 'configsave'],
        'forum' => ['name=forum&op=config', 'configsave'], 'rss' => ['name=rss&tab=1', 'save'],
        'search' => ['name=search&op=config', 'save'], 'sitemap' => ['name=sitemap&op=config', 'configsave'], 'voting' => ['name=voting&op=config', 'configsave']];
    $form = static function (string $html, string $op): string {
        preg_match_all('#<form\b.*?</form>#s', $html, $all);
        foreach ($all[0] as $one) {
            if (preg_match('#name="op"\s+value="'.$op.'"#', $one)) return $one;
            if (preg_match('#^<form\b[^>]*action="[^"]*op='.$op.'"#', $one)) return str_replace('</form>', '<input type="hidden" name="op" value="'.$op.'"></form>', $one);
        }
        return '';
    };
    $out['forms'] = [];
    $pairs = [];
    $paths = [];
    foreach ($forms as $key => [$url, $op]) {
        $body = $form(getRouteReply('root', 'GET', 'admin.php?'.$url)['body'], $op);
        $pairs[$key] = getRouteInputs($body, $op);
        $paths[$key] = 'admin.php?'.explode('&', $url)[0].'&op='.$op;
        $nums = getRouteNumbers($body, $op);
        $lost = [];
        $mute = [];
        foreach ($nums as $name) {
            foreach (['abc', '-5', str_repeat('9', 20)] as $bad) {
                $was = $hash();
                $one = getRouteReply('root', 'POST', $paths[$key], getRoutePairs($pairs[$key], [$name => $bad]));
                if ($hash() !== $was) $lost[] = $name.'='.$bad;
                if ($bad !== 'abc') continue;
                $next = getRouteReply('root', 'GET', 'admin.php?'.$url);
                if (!str_contains($one['body'].$next['body'], ' принимает число от ')) $mute[] = $name;
            }
        }
        getRouteReply('root', 'POST', $paths[$key], getRoutePairs($pairs[$key]));
        $pass = !str_contains(getRouteReply('root', 'GET', 'admin.php?'.$url)['body'], ' принимает число от ');
        $out['forms'][$key] = ['nums' => $nums, 'lost' => $lost, 'mute' => $mute, 'pass' => $pass];
    }
    $text = static fn(string $name): string => (string)file_get_contents($work.'/config/'.$name.'.php');
    $post = static function (string $key, array $set) use ($pairs, $paths, $hash): bool {
        $was = $hash();
        getRouteReply('root', 'POST', $paths[$key], getRoutePairs($pairs[$key], $set));
        return $hash() === $was;
    };
    $out['bound'] = [$post('comments', ['send' => '86401']), $post('favorites', ['favorites' => '0']), $post('config', ['pager_rows' => '101']),
        $post('uploads', ['size[]' => '0']), $post('account', ['amaxsize' => '1.555']), $post('job', ['lock_timeout' => '59'])];
    $out['cross'] = [$post('rss', ['min' => '50', 'max' => '10']), $post('rss', ['min' => '10', 'max' => '10']), $post('config', ['live_site' => '4']),
        $post('config', ['live_site' => '0']), str_contains($text('global'), "'site' => '0'"), $post('config', ['live_site' => '5']),
        str_contains($text('global'), "'site' => '5'")];
    $out['saved'] = [[$post('comments', ['send' => '45']), str_contains($text('comments'), "'send' => '45'")],
        [$post('favorites', ['favorites' => '321']), str_contains($text('favorites'), "'favorites' => '321'")],
        [$post('config', ['pager_rows' => '20']), str_contains($text('global'), "'rows' => '20'")],
        [$post('account', ['amaxsize' => '2,5']), str_contains($text('users'), "'amaxsize' => '2621440'")],
        [$post('comments', ['rows' => '']), str_contains($text('comments'), "'rows' => ''")]];
    $conf = require $work.'/config/global.php';
    $name = $conf['user_c'].'-'.(require $work.'/config/security.php')['security']['blocker_cookie'];
    $page = static fn(array $one, string $word): array => [$one['code'], str_contains($one['body'], $word)];
    $out['exit'] = ['hack' => $page(getRouteReply('', 'GET', 'index.php?name=news&q=%3Cscript%3E'), 'Попытка взлома'),
        'warn' => $page(getRouteReply('', 'GET', 'index.php?name=news&q='.str_repeat('a', 2100)), 'Запрещенное действие'),
        'ban' => $page(getRouteReply('ghost', 'GET', 'index.php', [], ['Cookie: '.$name.'=block']), 'Вам запрещён доступ на сайт'),
        'lost' => getRouteReply('', 'GET', 'index.php?error=404')['code'], 'down' => getRouteReply('', 'GET', 'index.php?error=503')['code'],
        'home' => getRouteReply('', 'GET', 'index.php')['code']];
    setRouteFile($work.'/config/global.php', array_replace($conf, ['close' => '1']));
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out['exit']['closed'] = getRouteReply('', 'GET', 'index.php')['code'];
    return $out;
}

# The loose mode clears the extra fields of a profile and turns the captcha off, so the forms of the panel save by their own fields alone
function addRouteLooseConf(string $work): void {
    $data = require $work.'/config/fields.php';
    $data['fields']['account'] = [];
    setRouteFile($work.'/config/fields.php', $data);
    $data = require $work.'/config/security.php';
    $data['security']['captcha'] = array_replace($data['security']['captcha'], ['active' => '0']);
    setRouteFile($work.'/config/security.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The loose ends over real requests: a journal page past the last, the address of a job, a legacy name in the file window, a forged moderation, four forms of the panel
function getRouteLoose(PDO $pdo, string $work): array {
    global $rport;
    $pre = RPREF.'_';
    $one = fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
    $page = fn(string $who, string $path): string => getRouteReply($who, 'GET', $path)['body'];
    $rows = fn(string $html): int => preg_match('#<tbody>(.*?)</tbody>#s', $html, $hit) ? (int)preg_match_all('#<tr\b#', $hit[1]) : 0;
    $pick = fn(array $pairs, string $key): ?string => array_column($pairs, 1, 0)[$key] ?? null;
    $lines = '';
    for ($i = 0; $i < 30; $i++) $lines .= json_encode(['ts' => date('c', time() - 600 + $i), 'level' => 'error', 'chan' => 'warn', 'msg' => 'Loose '.$i, 'ip' => '127.0.0.1'])."\n";
    file_put_contents($work.'/logs/warn.log', $lines, FILE_APPEND);
    $out = ['logs' => [$rows($page('root', 'admin.php?name=logs&op=logview&file=warn')), $rows($page('root', 'admin.php?name=logs&op=logview&file=warn&num=99'))]];
    $job = $page('root', 'admin.php?name=scheduler&op=add');
    $type = (preg_match('#<input\b[^>]*id="f-url"[^>]*>#', $job, $hit) && preg_match('#type="([a-z]+)"#', $hit[0], $kind)) ? $kind[1] : '';
    $sent = getRoutePairs(getRouteInputs($job, 'save'), ['job' => 'loosejob', 'title' => 'Loose job', 'url' => '/index.php?name=news', 'priority' => '777']);
    $code = getRouteReply('root', 'POST', 'admin.php', $sent)['code'];
    $out['job'] = [$type, $code, (string)((require $work.'/config/scheduler.php')['scheduler']['jobs']['loosejob']['settings']['url'] ?? '')];
    copy($work.'/upload.png', $work.'/uploads/node/news/del.png');
    $form = str_replace('\\/', '/', html_entity_decode($page('root', 'index.php?name=news&op=add'), ENT_QUOTES));
    $addr = preg_match('#"token":"([a-f0-9]{64})","upload":"[^"]*","files":"([^"]*)"#', $form, $hit) ? ltrim(str_replace('http://127.0.0.1:'.$rport, '', $hit[2]), '/') : '';
    $list = json_decode(getRouteReply('root', 'POST', $addr, ['token' => $hit[1] ?? ''])['body'], true)['files'] ?? [];
    $file = fn(string $name): array => array_values(array_filter($list, fn(array $v): bool => $v['file'] === $name))[0] ?? [];
    $look = function (array $row): array {
        $code = fn(string $url): int => ($url === '') ? 0 : getRouteReply('root', 'GET', ltrim($url, '/'))['code'];
        return [$row !== [], $code((string)($row['url'] ?? '')), $code((string)($row['thumb'] ?? '')), !empty($row['able']['preview']), !empty($row['able']['download']),
            !empty($row['able']['insert'])];
    };
    $out['legacy'] = [$look($file('del.png')), $look($file('att-aaaaaaaaaa.png'))];
    $pdo->exec('INSERT INTO '.$pre.'comment (id, pid, cid, modul, time, uid, name, ip, body, status, shown) VALUES'
        .' (931, 0, 101, \'news\', NOW(), 2, \'anna\', \'127.0.0.1\', \'Loose text\', 1, NOW())');
    $ctok = fn(string $who): string => preg_match('#name="sl-token" content="([a-f0-9]{64})"#', $page($who, 'index.php?name=news&op=view&id=101'), $hit) ? $hit[1] : '';
    $act = fn(string $who, string $query): int => getRouteReply($who, 'POST', 'index.php?go=1&op='.$query, ['token' => $ctok($who)])['code'];
    $live = fn(): int => (int)$one('SELECT COUNT(*) FROM '.$pre.'comment WHERE id = 931 AND deleted IS NULL AND status = 1');
    $out['forged'] = [$act('boris', 'deleteComment&id=931'), $act('boris', 'updateCommentStatus&id=931&typ=0&numb=1'), $act('boris', 'deleteComment&id=999999'), $live(),
        $act('root', 'updateCommentStatus&id=999999&typ=0&numb=1'), $act('root', 'deleteComment&id=931'), $live()];
    preg_match_all('#<form\b.*?</form>#s', $page('root', 'admin.php?name=newsletter&op=mailconf'), $all);
    $mail = array_values(array_filter($all[0], fn(string $v): bool => str_contains($v, 'name="mailto"')))[0] ?? '';
    preg_match_all('#<(input|button)\b[^>]*name="op"\s+value="([a-z]+)"#', $mail, $ops, PREG_SET_ORDER);
    $out['mail'] = array_map(fn(array $v): string => $v[1].':'.$v[2], $ops);
    $pass = ['pwd' => 'Loose-pass-7x!', 'pwdtwo' => 'Loose-pass-7x!'];
    $blank = fn(): array => getRouteInputs($page('root', 'admin.php?name=admins&op=add'), 'save');
    $post = fn(array $pairs, array $set = []): array => getRouteReply('root', 'POST', 'admin.php?name=admins&op=save', getRoutePairs($pairs, $set));
    $code = $post($blank(), ['aname' => 'qalt7adm', 'email' => 'qalt7adm@probe.test', 'url' => 'https://Example.com/a?x=1&y=2'] + $pass)['code'];
    $aid = (int)$one('SELECT id FROM '.$pre.'admins WHERE name = \'qalt7adm\'');
    $url = fn(): string => (string)$one('SELECT url FROM '.$pre.'admins WHERE id = '.$aid);
    $edit = fn(): array => getRouteInputs($page('root', 'admin.php?name=admins&op=add&id='.$aid), 'save');
    $out['admin'] = [$code, $url(), $pick($edit(), 'url')];
    for ($i = 0; $i < 2; $i++) $out['admin'][] = [$post($edit())['code'], $url()];
    $bad = $post($blank(), ['aname' => 'qalt7two', 'email' => 'qalt7two@probe.test', 'url' => 'example.com/?q=1&r=2', 'pwd' => 'Loose-pass-7x!', 'pwdtwo' => 'other']);
    $out['admin'][] = [$pick(getRouteInputs($bad['body'], 'save'), 'url'), (int)$one('SELECT COUNT(*) FROM '.$pre.'admins WHERE name = \'qalt7two\'')];
    $rank = fn(): string => (string)$one('SELECT `rank` FROM '.$pre.'users WHERE id = 2');
    $card = fn(): array => getRouteInputs($page('root', 'admin.php?name=account&op=add&id=2'), 'addsave');
    $send = fn(array $set): array => getRouteReply('root', 'POST', 'admin.php', getRoutePairs($card(), $set));
    $bad = $send(['pass' => 'x', 'pass2' => 'y', 'rank' => 'R&D "lead"']);
    $out['rank'] = [$pick(getRouteInputs($bad['body'], 'addsave'), 'rank'), $rank(), $send(['rank' => 'R&D "lead"'])['code'], $rank(), $pick($card(), 'rank')];
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param) VALUES'
        .' (170, \'\', \'Timed\', \'timed text\', \'\', \'l\', 8, 0, 0, 0, \'\', \'\', 0, NOW() + INTERVAL 40 DAY, \'d\', \'all\', \'\')');
    $term = fn(): mixed => $one('SELECT expire FROM '.$pre.'blocks WHERE id = 170');
    $save = function (array $set) use ($page): array {
        $pairs = getRouteInputs($page('root', 'admin.php?name=blocks&op=edit&id=170'), 'editsave');
        $rep = getRouteReply('root', 'POST', 'admin.php', array_replace(getRoutePairs($pairs), ['content' => 'timed text'], $set));
        return [array_column($pairs, 1, 0)['expire'] ?? null, $rep['code']];
    };
    $till = $term();
    $out['term'] = [$save([]), $till !== null && $term() === $till];
    $save(['expire' => '5']);
    $out['term'][] = (int)$one('SELECT expire > NOW() + INTERVAL 4 DAY AND expire <= NOW() + INTERVAL 5 DAY FROM '.$pre.'blocks WHERE id = 170');
    $save(['expire' => '0']);
    $out['term'][] = $term();
    mkdir($work.'/uploads/avatars', 0777, true);
    foreach (['ava-aaaaaaaaaa-2.png', 'shared-bbbbbbbbbb-3.png'] as $name) copy($work.'/upload.png', $work.'/uploads/avatars/'.$name);
    $pdo->exec('UPDATE '.$pre.'users SET avatar = \'ava-aaaaaaaaaa-2.png\' WHERE id = 2');
    $pdo->exec('UPDATE '.$pre.'users SET avatar = \'shared-bbbbbbbbbb-3.png\' WHERE id IN (3, 4)');
    $pdo->exec('DELETE FROM '.$pre.'admins');
    $made = fn(string $name): int => getRouteReply('', 'POST', 'admin.php', ['op' => 'add_admin', 'token' => getRouteToken($page('', 'admin.php'), 'add_admin'), 'aname' => $name,
        'aurl' => 'example.com/?a=1&b=2', 'aemail' => $name.'@first.test', 'apwd' => 'Loose-pass-7x!', 'apwd2' => 'Loose-pass-7x!', 'auser_new' => '1'])['code'];
    $out['first'] = [$made('anna'), (int)$one('SELECT COUNT(*) FROM '.$pre.'admins'), (string)$one('SELECT url FROM '.$pre.'admins LIMIT 1'),
        is_file($work.'/uploads/avatars/ava-aaaaaaaaaa-2.png'), (string)$one('SELECT avatar FROM '.$pre.'users WHERE name = \'anna\'')];
    $pdo->exec('DELETE FROM '.$pre.'admins');
    array_push($out['first'], $made('boris'), is_file($work.'/uploads/avatars/shared-bbbbbbbbbb-3.png'));
    return $out;
}

# Every row the registry holds for one entity in the order it was written: path, state and the generated cur
function getRouteAddress(PDO $pdo, string $kind, int $oid): array {
    $st = $pdo->prepare('SELECT path, state, cur FROM '.RPREF.'_routes WHERE kind = ? AND oid = ? ORDER BY id');
    $st->execute([$kind, $oid]);
    return array_map(fn(array $v): array => [$v[0], (int)$v[1], ($v[2] === null) ? null : (int)$v[2]], $st->fetchAll(PDO::FETCH_NUM));
}

# Whether any file of the scratch data cache holds the text, the way the category map stores a path
function getRouteCached(string $work, string $text): bool {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work.'/cache', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && str_contains((string)file_get_contents($file->getPathname()), $text)) return true;
    }
    return false;
}

# The forum of the address run: two sections the members post into and delete their own topics from, the second one the recycle section
function addRouteAddressConf(PDO $pdo, string $work): void {
    $pdo->exec('INSERT INTO '.RPREF.'_categories (id, modul, title, intro, pview, pread, ppost, preply, pedit, pdelete, pmod, lang) VALUES'
        .' (10, \'forum\', \'Talk\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'3|0\', \'\'),'
        .' (11, \'forum\', \'Bin\', \'\', \'0|0\', \'0|0\', \'1|0\', \'1|0\', \'1|0\', \'1|0\', \'3|0\', \'\')');
    $data = require $work.'/config/forum.php';
    $data['forum'] = array_replace($data['forum'], ['add' => '1', 'recycle' => '11', 'addmail' => '0']);
    setRouteFile($work.'/config/forum.php', $data);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The writers of the registry of addresses over real requests: each gives, moves and marks gone the paths of its entity inside its own transaction
# A trigger then refuses every path with a word starting fail, and each writer must leave neither its entity nor a route row behind; the refusals it logs are counted apart
function getRouteWriters(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $one = fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
    $out = [];
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=add&type=news');
    $base = ['name' => 'node', 'op' => 'add', 'type' => 'news', 'token' => getRouteToken($page['body'], 'add'), 'intro' => 'intro', 'body' => 'body', 'comon' => '0'];
    $made = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Адаптивный шаблон Pure', 'status' => '2']);
    $nid = (int)$one('SELECT id FROM '.$pre.'nodes WHERE title = \'Адаптивный шаблон Pure\'');
    $draft = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Черновик', 'status' => '0']);
    $did = (int)$one('SELECT id FROM '.$pre.'nodes WHERE title = \'Черновик\'');
    $out['node'] = ['made' => [$made['code'], getRouteAddress($pdo, 'node', $nid)], 'draft' => [$draft['code'], getRouteAddress($pdo, 'node', $did)]];
    $form = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$nid.'&type=news')['body'];
    $edit = ['name' => 'node', 'op' => 'edit', 'id' => (string)$nid, 'type' => 'news', 'token' => getRouteToken($form, 'edit'), 'action' => 'save', 'intro' => 'intro',
        'body' => 'body', 'comon' => '0'];
    $out['node']['field'] = [getRouteField($form, 'path'), str_contains($form, 'name="path"'),
        str_contains(getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$did.'&type=news')['body'], 'name="path"')];
    $ver = getRouteField($form, 'version');
    $retitle = getRouteReply('root', 'POST', 'admin.php', $edit + ['version' => $ver, 'title' => 'Совсем другой заголовок', 'path' => getRouteField($form, 'path')]);
    $out['node']['retitle'] = [$retitle['code'], getRouteAddress($pdo, 'node', $nid)];
    $form = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$nid.'&type=news')['body'];
    $moved = getRouteReply('root', 'POST', 'admin.php', $edit + ['version' => getRouteField($form, 'version'), 'title' => 'Совсем другой заголовок', 'path' => 'Новый адрес']);
    $out['node']['moved'] = [$moved['code'], getRouteAddress($pdo, 'node', $nid)];
    $list = getRouteReply('root', 'GET', 'admin.php?name=node')['body'];
    $pub = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'status', 'id' => (string)$did, 'type' => 'news', 'status' => '2',
        'version' => (string)$one('SELECT version FROM '.$pre.'nodes WHERE id = '.$did), 'token' => $edit['token']]);
    $out['node']['publish'] = [$pub['code'], getRouteAddress($pdo, 'node', $did)];
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'index.php?name=help&op=add')['body'], 'name="action"');
    $priv = getRouteReply('anna', 'POST', 'index.php?name=help&op=add', ['title' => 'Private request', 'intro' => 'intro', 'body' => 'body', 'cid' => '3',
        'action' => 'submit', 'token' => $tok]);
    $hid = (int)$one('SELECT id FROM '.$pre.'nodes WHERE title = \'Private request\'');
    $out['node']['private'] = [$priv['code'], (int)$one('SELECT status FROM '.$pre.'nodes WHERE id = '.$hid), getRouteAddress($pdo, 'node', $hid)];
    $gone = getRouteReply('root', 'POST', 'admin.php', ['name' => 'node', 'op' => 'delete', 'id' => [(string)$nid], 'type' => 'news',
        'version' => (string)$one('SELECT version FROM '.$pre.'nodes WHERE id = '.$nid), 'token' => getRouteToken($list, 'delete')]);
    $out['node']['delete'] = [$gone['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'nodes WHERE id = '.$nid), getRouteAddress($pdo, 'node', $nid)];
    $again = getRouteReply('root', 'POST', 'admin.php', $base + ['title' => 'Адаптивный шаблон Pure', 'status' => '2']);
    $aid = (int)$one('SELECT id FROM '.$pre.'nodes WHERE title = \'Адаптивный шаблон Pure\'');
    $out['node']['noreuse'] = [$again['code'], getRouteAddress($pdo, 'node', $aid)];
    $page = getRouteReply('boss', 'GET', 'admin.php?name=node&op=type');
    $type = ['name' => 'node', 'op' => 'type', 'token' => getRouteToken($page['body'], 'type'), 'tname' => 'recipes', 'title' => 'Recipes', 'intro' => '', 'ext' => '',
        'sort' => '5', 'orders' => ['published'], 'order' => 'published', 'dir' => 'desc', 'limit' => '10', 'show' => ['date'], 'mode' => 'default', 'access' => ['1|0'],
        'notify_pending' => '1', 'seo' => 'website'];
    $new = getRouteReply('boss', 'POST', 'admin.php', $type);
    $tid = (int)$one('SELECT id FROM '.$pre.'node_types WHERE name = \'recipes\'');
    $out['type'] = ['made' => [$new['code'], getRouteAddress($pdo, 'type', $tid)]];
    $list = getRouteReply('boss', 'GET', 'admin.php?name=node&op=types')['body'];
    $del = getRouteReply('boss', 'POST', 'admin.php', ['name' => 'node', 'op' => 'typedelete', 'type' => 'recipes', 'version' => '1',
        'token' => getRouteToken($list, 'typedelete')]);
    $out['type']['delete'] = [$del['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'node_types WHERE name = \'recipes\''), getRouteAddress($pdo, 'type', $tid)];
    $names = [];
    foreach (['recipes', 'api', 'uploads'] as $name) {
        getRouteReply('boss', 'POST', 'admin.php', array_replace($type, ['tname' => $name]));
        $names[$name] = (int)$one('SELECT COUNT(*) FROM '.$pre.'node_types WHERE name = '.$pdo->quote($name));
    }
    $out['type']['refused'] = $names;
    $form = getRouteReply('root', 'GET', 'admin.php?name=categories&op=add&modul=news')['body'];
    $cat = ['name' => 'categories', 'op' => 'addsave', 'token' => getRouteToken($form, 'addsave'), 'description' => '', 'imgcat' => '', 'lang' => '', 'cid' => '0',
        'status' => '1', 'path' => ''];
    $add = getRouteReply('root', 'POST', 'admin.php', $cat + ['modul' => 'news', 'title' => 'Модули']);
    $cid = (int)$one('SELECT id FROM '.$pre.'categories WHERE title = \'Модули\'');
    $twin = getRouteReply('root', 'POST', 'admin.php', array_replace($cat, ['path' => 'Модули']) + ['modul' => 'news', 'title' => 'Другие модули']);
    $tcid = (int)$one('SELECT id FROM '.$pre.'categories WHERE title = \'Другие модули\'');
    $out['cat'] = ['made' => [$add['code'], getRouteAddress($pdo, 'cat', $cid)], 'twin' => [$twin['code'], getRouteAddress($pdo, 'cat', $tcid)]];
    $form = getRouteReply('root', 'GET', 'admin.php?name=categories&op=edit&cid='.$cid)['body'];
    $save = ['name' => 'categories', 'op' => 'save', 'id' => (string)$cid, 'token' => getRouteToken($form, 'save'), 'description' => '', 'imgcat' => '', 'lang' => '',
        'parent' => '0', 'status' => '1', 'title' => 'Модули'];
    $out['cat']['field'] = [getRouteField($form, 'path'), str_contains($form, '/news/moduli')];
    $move = getRouteReply('root', 'POST', 'admin.php', $save + ['modul' => 'news', 'path' => 'Плагины']);
    $out['cat']['moved'] = [$move['code'], getRouteAddress($pdo, 'cat', $cid), (getRouteReply('', 'GET', 'index.php?name=news')['code'])];
    $out['cat']['cache'] = [getRouteCached($work, '"news/plaginy"')];
    $forum = getRouteReply('root', 'POST', 'admin.php', $save + ['modul' => 'forum', 'path' => 'plaginy']);
    $out['cat']['modul'] = [$forum['code'], getRouteAddress($pdo, 'cat', $cid)];
    $out['cat']['cache'][] = getRouteCached($work, '"news/plaginy"');
    $del = getRouteReply('root', 'POST', 'admin.php', ['name' => 'categories', 'op' => 'delete', 'id' => (string)$cid, 'modul' => 'forum', 'token' => $save['token']]);
    $out['cat']['delete'] = [$del['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'categories WHERE id = '.$cid), getRouteAddress($pdo, 'cat', $cid)];
    $ndel = getRouteReply('root', 'POST', 'admin.php', ['name' => 'categories', 'op' => 'delete', 'id' => (string)$tcid, 'modul' => 'news', 'token' => $save['token']]);
    $out['cat']['nodedelete'] = [$ndel['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'categories WHERE id = '.$tcid), getRouteAddress($pdo, 'cat', $tcid)];
    $fadd = getRouteReply('root', 'POST', 'admin.php', $cat + ['modul' => 'forum', 'title' => 'Общие вопросы']);
    $fcid = (int)$one('SELECT id FROM '.$pre.'categories WHERE title = \'Общие вопросы\'');
    $out['cat']['forum'] = [$fadd['code'], getRouteAddress($pdo, 'cat', $fcid)];
    $form = getRouteReply('anna', 'GET', 'index.php?name=forum&op=add&cat=10')['body'];
    $tok = getRouteToken($form, 'name="hometext"');
    $post = ['name' => 'forum', 'op' => 'send', 'posttype' => 'save', 'cat' => '10', 'id' => '', 'fid' => '0', 'pid' => '0', 'token' => $tok, 'hometext' => 'Text of it'];
    $topic = getRouteReply('anna', 'POST', 'index.php', $post + ['subject' => 'Модуль поиска']);
    $tid = (int)$one('SELECT id FROM '.$pre.'forum WHERE title = \'Модуль поиска\' AND pid = 0');
    $reply = getRouteReply('anna', 'POST', 'index.php', array_replace($post, ['pid' => (string)$tid]) + ['subject' => 'Модуль поиска']);
    $rid = (int)$one('SELECT id FROM '.$pre.'forum WHERE pid = '.$tid);
    $out['topic'] = ['made' => [$topic['code'], getRouteAddress($pdo, 'topic', $tid)], 'reply' => [$reply['code'], $rid > 0, getRouteAddress($pdo, 'topic', $rid)]];
    $bin = getRouteReply('anna', 'POST', 'index.php', ['name' => 'forum', 'op' => 'delete', 'id' => (string)$rid, 'token' => $tok]);
    $out['topic']['binreply'] = [$bin['code'], (int)$one('SELECT pid FROM '.$pre.'forum WHERE id = '.$rid), getRouteAddress($pdo, 'topic', $rid)];
    $bin = getRouteReply('anna', 'POST', 'index.php', ['name' => 'forum', 'op' => 'delete', 'id' => (string)$tid, 'token' => $tok]);
    $out['topic']['bin'] = [$bin['code'], (int)$one('SELECT cid FROM '.$pre.'forum WHERE id = '.$tid), getRouteAddress($pdo, 'topic', $tid)];
    $kill = getRouteReply('anna', 'POST', 'index.php', ['name' => 'forum', 'op' => 'delete', 'id' => (string)$tid, 'token' => $tok]);
    $out['topic']['delete'] = [$kill['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'forum WHERE id = '.$tid), getRouteAddress($pdo, 'topic', $tid)];
    $form = getRouteReply('root', 'GET', 'admin.php?name=account&op=add')['body'];
    $pairs = getRouteInputs($form, 'addsave');
    $user = getRoutePairs($pairs, ['uname' => 'Eduard', 'email' => 'eduard@probe.test', 'pass' => 'Secret-123', 'pass2' => 'Secret-123']) + ['sig' => '', 'block' => ''];
    $forged = getRouteReply('root', 'POST', 'admin.php', array_diff_key($user, ['token' => 1]));
    $forged = [$forged['code'], str_ends_with($forged['head']['location'] ?? '', 'name=account&op=add'), (int)$one('SELECT COUNT(*) FROM '.$pre.'users WHERE name = \'Eduard\'')];
    $bare = fn(array $pass): array => [($res = getRouteReply('root', 'POST', 'admin.php', array_replace($user, $pass)))['code'],
        str_contains($res['body'], 'name="uname"'), (int)$one('SELECT COUNT(*) FROM '.$pre.'users WHERE name = \'Eduard\'')];
    $nopass = [$bare(['pass' => '', 'pass2' => '']), $bare(['pass' => 'Short-1', 'pass2' => 'Short-1']), $bare(['pass2' => 'Secret-124'])];
    $made = getRouteReply('root', 'POST', 'admin.php', $user);
    $uid = (int)$one('SELECT id FROM '.$pre.'users WHERE name = \'Eduard\'');
    $out['user'] = ['made' => [$made['code'], getRouteAddress($pdo, 'user', $uid)], 'forged' => $forged, 'nopass' => $nopass];
    $pairs = getRouteInputs(getRouteReply('root', 'GET', 'admin.php?name=account&op=add&id='.$uid)['body'], 'addsave');
    $same = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs) + ['sig' => '', 'block' => '']);
    $out['user']['same'] = [$same['code'], getRouteAddress($pdo, 'user', $uid)];
    $rename = getRouteReply('root', 'POST', 'admin.php', getRoutePairs($pairs, ['uname' => 'Edik']) + ['sig' => '', 'block' => '']);
    $out['user']['rename'] = [$rename['code'], getRouteAddress($pdo, 'user', $uid)];
    $taken = getRouteReply('root', 'POST', 'admin.php', getRoutePairs(getRouteInputs($form, 'addsave'), ['uname' => 'Eduard', 'email' => 'other@probe.test',
        'pass' => 'Secret-123', 'pass2' => 'Secret-123']) + ['sig' => '', 'block' => '']);
    $out['user']['taken'] = [$taken['code'], getRouteAddress($pdo, 'user', (int)$one('SELECT id FROM '.$pre.'users WHERE name = \'Eduard\''))];
    $list = getRouteReply('root', 'GET', 'admin.php?name=account')['body'];
    $drop = getRouteReply('root', 'POST', 'admin.php', ['name' => 'account', 'op' => 'delete', 'id' => [(string)$uid], 'token' => getRouteToken($list, 'delete')]);
    $out['user']['delete'] = [$drop['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'users WHERE id = '.$uid), getRouteAddress($pdo, 'user', $uid)];
    $pdo->exec('INSERT INTO '.$pre.'users_temp (name, email, password, regdate, code) VALUES (\'dora\', \'dora@probe.test\', \'x\', NOW(), \'probecode\')');
    $act = getRouteReply('', 'GET', 'index.php?name=account&op=activate&user=dora&num=probecode');
    $out['user']['activate'] = [$act['code'], getRouteAddress($pdo, 'user', (int)$one('SELECT id FROM '.$pre.'users WHERE name = \'dora\''))];
    $form = getRouteReply('root', 'GET', 'admin.php?name=voting&op=add')['body'];
    $vote = getRoutePairs(getRouteInputs($form, 'save'), ['title' => 'Как вам новый дизайн?', 'path' => '']);
    $vote['body'] = ['Да', 'Нет'];
    $vote['answer'] = ['0', '0'];
    $poll = getRouteReply('root', 'POST', 'admin.php', $vote);
    $vid = (int)$one('SELECT id FROM '.$pre.'voting WHERE title = \'Как вам новый дизайн?\'');
    $out['poll'] = ['made' => [$poll['code'], getRouteAddress($pdo, 'poll', $vid)]];
    $form = getRouteReply('root', 'GET', 'admin.php?name=voting&op=add&id='.$vid)['body'];
    $out['poll']['field'] = getRouteField($form, 'path');
    $edit = getRoutePairs(getRouteInputs($form, 'save'), ['path' => 'Дизайн']);
    $edit['body'] = ['Да', 'Нет'];
    $edit['answer'] = ['0', '0'];
    $out['poll']['moved'] = [getRouteReply('root', 'POST', 'admin.php', $edit)['code'], getRouteAddress($pdo, 'poll', $vid)];
    $out['poll']['delete'] = [getRouteReply('root', 'POST', 'admin.php', ['name' => 'voting', 'op' => 'delete', 'id' => [(string)$vid], 'token' => $edit['token']])['code'],
        (int)$one('SELECT COUNT(*) FROM '.$pre.'voting WHERE id = '.$vid), getRouteAddress($pdo, 'poll', $vid)];
    $pdo->exec('CREATE TRIGGER '.$pre.'routes_fail BEFORE INSERT ON '.$pre.'routes FOR EACH ROW BEGIN'
        .' IF NEW.path LIKE \'%/fail%\' THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'probe refuses\'; END IF; END');
    $rows = fn(): int => (int)$one('SELECT COUNT(*) FROM '.$pre.'routes');
    $before = $rows();
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=add&type=news');
    getRouteReply('root', 'POST', 'admin.php', array_replace($base, ['token' => getRouteToken($page['body'], 'add')]) + ['title' => 'Failing story', 'status' => '2']);
    $form = getRouteReply('root', 'GET', 'admin.php?name=categories&op=add&modul=forum')['body'];
    getRouteReply('root', 'POST', 'admin.php', array_replace($cat, ['token' => getRouteToken($form, 'addsave')]) + ['modul' => 'forum', 'title' => 'Failing section']);
    getRouteReply('root', 'POST', 'admin.php', array_replace($cat, ['token' => getRouteToken($form, 'addsave')]) + ['modul' => 'news', 'title' => 'Failing kind']);
    getRouteReply('anna', 'POST', 'index.php', $post + ['subject' => 'Failing topic']);
    $form = getRouteReply('root', 'GET', 'admin.php?name=account&op=add')['body'];
    getRouteReply('root', 'POST', 'admin.php', getRoutePairs(getRouteInputs($form, 'addsave'), ['uname' => 'failer', 'email' => 'failer@probe.test', 'pass' => 'Secret-123',
        'pass2' => 'Secret-123']) + ['sig' => '', 'block' => '']);
    $pdo->exec('INSERT INTO '.$pre.'users_temp (name, email, password, regdate, code) VALUES (\'failing\', \'failing@probe.test\', \'x\', NOW(), \'failcode\')');
    getRouteReply('', 'GET', 'index.php?name=account&op=activate&user=failing&num=failcode');
    $form = getRouteReply('root', 'GET', 'admin.php?name=voting&op=add')['body'];
    $vote = getRoutePairs(getRouteInputs($form, 'save'), ['title' => 'Failing poll', 'path' => '']);
    $vote['body'] = ['Yes', 'No'];
    $vote['answer'] = ['0', '0'];
    getRouteReply('root', 'POST', 'admin.php', $vote);
    $out['fail'] = [
        'node' => (int)$one('SELECT COUNT(*) FROM '.$pre.'nodes WHERE title = \'Failing story\''),
        'forumcat' => (int)$one('SELECT COUNT(*) FROM '.$pre.'categories WHERE title = \'Failing section\''),
        'nodecat' => (int)$one('SELECT COUNT(*) FROM '.$pre.'categories WHERE title = \'Failing kind\''),
        'topic' => (int)$one('SELECT COUNT(*) FROM '.$pre.'forum WHERE title = \'Failing topic\''),
        'user' => (int)$one('SELECT COUNT(*) FROM '.$pre.'users WHERE name IN (\'failer\', \'failing\')'),
        'poll' => (int)$one('SELECT COUNT(*) FROM '.$pre.'voting WHERE title = \'Failing poll\''),
        'routes' => $rows() - $before,
    ];
    $out['apart'] = (int)$one('SELECT COUNT(*) FROM '.$pre.'routes WHERE (state = 1) <> (cur <=> 1)');
    $slog = $work.'/logs/error_sql.log';
    $lines = is_file($slog) ? (file($slog, FILE_IGNORE_NEW_LINES) ?: []) : [];
    $out['refusals'] = count(array_filter($lines, fn(string $v): bool => str_contains($v, 'probe refuses')));
    if (is_file($slog)) file_put_contents($slog, implode("\n", array_filter($lines, fn(string $v): bool => !str_contains($v, 'probe refuses'))));
    return $out;
}

# The registry of the parse run, written by hand: every type, a material with a current and a former path, a category, a section, a topic, a profile and a poll
# Gone are one material of news and the deleted type recipes with a material of its own; the forum of the address run holds the section and the topic
function addRouteParseConf(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    addRouteAddressConf($pdo, $work);
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status) VALUES'
        .' (601, 0, 10, 2, \'anna\', \'Topic one\', NOW(), \'Topic one body\', \'\', 2, \'anna\', NOW(), 3)');
    $pdo->exec('INSERT INTO '.$pre.'voting (id, modul, title, body, answer, time, enddate, lang, typ, status) VALUES'
        .' (7, \'\', \'Poll one\', \'Yes|No\', \'0|0\', NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 30 DAY, \'\', 1, 1)');
    $rows = [['news', 'type', 1, 1], ['docs', 'type', 2, 1], ['off', 'type', 3, 1], ['help', 'type', 4, 1], ['recipes', 'type', 9, 2], ['news/old-alpha', 'node', 101, 0],
        ['news/alpha', 'node', 101, 1], ['news/beta', 'node', 102, 1], ['news/gone-one', 'node', 999, 2], ['recipes/old-dish', 'node', 998, 2], ['news/open', 'cat', 1, 1],
        ['forum/talk', 'cat', 10, 1], ['forum/topic-one', 'topic', 601, 1], ['users/anna', 'user', 2, 1], ['voting/poll-one', 'poll', 7, 1]];
    $st = $pdo->prepare('INSERT INTO '.$pre.'routes (path, kind, oid, state) VALUES (?, ?, ?, ?)');
    foreach ($rows as $row) $st->execute($row);
}

# The resolution of a path over real requests: the status, the title and the canonical address, which the core builds from getVar('get', ...) of the route keys
# The pages of the decided address table, every row of the grammar, the cut of a path no address can have, and the keys of a path over the same keys of the query
function getRouteParse(): array {
    global $rport;
    $site = 'http://127.0.0.1:'.$rport.'/';
    $ask = function (string $path, string $who = '') use ($site): array {
        $one = getRouteReply($who, 'GET', $path);
        $title = preg_match('#<title>([^<]*)</title>#', $one['body'], $hit) ? html_entity_decode($hit[1]) : '';
        $canon = preg_match('#<link\s+rel="canonical"[^>]*href="([^"]*)"#s', $one['body'], $hit) ? html_entity_decode($hit[1]) : '';
        return [$one['code'], implode(' - ', array_slice(explode(' - ', $title), 0, -1)) ?: $title, str_replace($site, '', $canon)];
    };
    $out = ['pages' => [], 'grammar' => [], 'cut' => [], 'wins' => []];
    foreach (['news', 'news/alpha', 'news/open', 'news?let=B', 'news?order=title', 'forum', 'forum/topic-one', 'forum/talk', 'users', 'voting/poll-one', 'news/view/101',
        'account/login', 'news/old-alpha'] as $path) {
        $out['pages'][$path] = $ask($path);
    }
    $out['pages']['news/add'] = $ask('news/add', 'anna');
    $out['pages']['users/anna'] = $ask('users/anna', 'boris');
    $out['pages']['account/privat'] = $ask('account/privat', 'anna');
    foreach (['news/gone-one', 'news/nosuch', 'recipes', 'recipes/old-dish', 'nosuch', 'nosuch/alpha', 'news/view/abc', 'news/view/101/x',
        'news/alpha/x', 'search/add', 'node'] as $path) {
        $out['grammar'][$path] = $ask($path)[0];
    }
    foreach (['news.html', 'news-view-101.html', 'a/b/c/d/e/f', 'news/a/b/c/d', 'News/Alpha', 'news/alpha/', 'index.php/news/alpha', 'news//alpha',
        'news%2Falpha'] as $path) {
        $out['cut'][$path] = array_slice($ask($path), 0, 2);
    }
    $out['wins'] = [$ask('news/view/101?id=102&name=docs&op=add'), $ask('news/alpha?id=102'), $ask('news?name=docs'), $ask('index.php?name=news&op=view&id=102')];
    $page = getRouteReply('', 'GET', 'news/alpha')['body'];
    preg_match_all('#(?:href|src)="([^"]*\.(?:css|js)(?:\?[^"]*)?)"#', $page, $hit);
    $kits = array_values(array_unique($hit[1]));
    $out['root'] = ['count' => count($kits) > 0, 'relative' => array_values(array_filter($kits, fn(string $v): bool => !str_starts_with($v, '/'))),
        'missing' => array_values(array_filter($kits, fn(string $v): bool => getRouteReply('', 'GET', html_entity_decode($v))['code'] !== 200))];
    return $out;
}

# The entry of the API over real requests: the JSON of the light core, the files it loaded, its refusals, a ban and a lost database, and the site and the panel beside it
function getRouteEntry(string $work): array {
    $ask = function (string $path, string $method = 'GET', array $head = [], string $who = 'api') use ($work): array {
        if (is_file($work.'/api.json')) unlink($work.'/api.json');
        $got = getRouteReply($who, $method, $path, ($method === 'POST') ? ['probe' => '1 UNION SELECT', 'url' => 'http://x/<script>'] : [], $head);
        $load = is_file($work.'/api.json') ? (json_decode((string)file_get_contents($work.'/api.json'), true) ?: []) : [];
        return ['code' => $got['code'], 'type' => $got['head']['content-type'] ?? '', 'cache' => $got['head']['cache-control'] ?? '',
            'cookie' => isset($got['head']['set-cookie']), 'rid' => $got['head']['x-request-id'] ?? '', 'body' => $got['body'], 'json' => json_decode($got['body'], true),
            'files' => array_map(fn(string $v): string => str_replace(BASE_DIR.'/', '', $v), $load['files'] ?? []), 'session' => $load['session'] ?? null];
    };
    $sec = require $work.'/config/security.php';
    $sec['security'] = array_replace($sec['security'], ['block' => '1', 'write_h' => '1', 'url_get' => '1', 'error' => 2, 'error_log' => '1']);
    setRouteFile($work.'/config/security.php', $sec);
    $glob = require $work.'/config/global.php';
    setRouteFile($work.'/config/global.php', array_replace($glob, ['multilingual' => '1']));
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out = ['site' => $ask('news', 'GET', [], ''), 'start' => $ask('', 'GET', [], ''), 'bare' => $ask('api', 'GET', [], ''), 'beside' => $ask('apis/v1', 'GET', [], ''),
        'admin' => $ask('admin.php', 'GET', [], 'root')];
    $out['ping'] = $ask('api/v1/system/ping', 'GET', ['X-Request-Id: probe-request-01']);
    $out['badid'] = $ask('api/v1/system/ping', 'GET', ['X-Request-Id: bad id']);
    $out['deep'] = $ask('api/v1/a/b/c/d/e/f');
    $out['query'] = $ask('api/v1/master/file?v=../8.0.1&kind=full&error=500');
    $out['post'] = $ask('api/v1/system/ping', 'POST');
    $out['head'] = $ask('api/v1/system/ping', 'HEAD');
    $now = require $work.'/config/security.php';
    $out['kept'] = ['ip' => $now['security']['blocker_ip'] === $sec['security']['blocker_ip'], 'hack' => is_file($work.'/logs/hack.log'),
        'site' => $ask('news', 'GET', [], '')['code']];
    $now['security']['blocker_ip'] .= '127.0.0.1|0|'.(time() + 3600).'|probe||';
    setRouteFile($work.'/config/security.php', $now);
    unlink($work.'/config/local.php');
    $out['ban'] = $ask('api/v1/system/ping');
    setRouteFile($work.'/config/security.php', $sec);
    $base = require $work.'/config/db.php';
    setRouteFile($work.'/config/db.php', array_replace_recursive($base, ['db' => ['pass' => 'probe-wrong-pass']]));
    unlink($work.'/config/local.php');
    $out['lost'] = $ask('api/v1/system/ping');
    setRouteFile($work.'/config/db.php', $base);
    unlink($work.'/config/local.php');
    $out['back'] = $ask('api/v1/system/ping')['code'];
    $slog = $work.'/logs/error_sql.log';
    $lines = is_file($slog) ? (file($slog, FILE_IGNORE_NEW_LINES) ?: []) : [];
    $out['refused'] = count(array_filter($lines, fn(string $v): bool => str_contains($v, '[1045]')));
    if (is_file($slog)) file_put_contents($slog, implode("\n", array_filter($lines, fn(string $v): bool => !str_contains($v, '[1045]'))));
    return $out;
}

# The gate run: steps marked at 7.0.0 below the code, a super-administrator keeper, two step files and a broken one, a MyISAM table of another program in the base
function addRouteGateConf(PDO $pdo, string $work): void {
    $data = is_file($work.'/config/update.php') ? require $work.'/config/update.php' : ['update' => []];
    $data['update']['steps'] = ['7.0.0' => '2026-01-01 00:00:00'];
    setRouteFile($work.'/config/update.php', $data);
    $sec = require $work.'/config/security.php';
    $sec['security'] = array_replace($sec['security'], ['log' => '0', 'log_a' => '1']);
    setRouteFile($work.'/config/security.php', $sec);
    $pdo->exec('INSERT INTO '.RPREF.'_admins (id, name, email, password, super, smail, modules, ip) VALUES (6, \'keeper\', \'keeper@probe.test\', '
        .$pdo->quote(password_hash('keeper-pass-1', PASSWORD_BCRYPT)).', 1, 0, \'\', \'127.0.0.1\')');
    mkdir($work.'/update/step', 0777, true);
    file_put_contents($work.'/update/step/7.0.5.sql', "CREATE TABLE {prefix}_probe_step (id INT NOT NULL PRIMARY KEY) ENGINE={engine};\n");
    file_put_contents($work.'/update/step/7.0.7.sql', "INSERT INTO {prefix}_probe_nosuch (id) VALUES (1);\n");
    file_put_contents($work.'/update/step/7.0.7.php', "<?php\nfile_put_contents(UPDATE_DIR.'/step.ran', 'ran');\nreturn true;\n");
    $pdo->exec('CREATE TABLE gate_other (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The gate over real requests: every entry closed while the code is newer than its step mark, the light mode of the panel with its login and steps, then the panel opened
function getRouteGate(PDO $pdo, string $work): array {
    $look = static fn(array $got): array => ['code' => $got['code'], 'type' => $got['head']['content-type'] ?? '', 'retry' => $got['head']['retry-after'] ?? '',
        'card' => str_contains($got['body'], 'class="sl-setup"'), 'op' => getRouteField($got['body'], 'op'), 'error' => str_contains($got['body'], 'sl-alert-error'),
        'body' => $got['body']];
    $marks = static fn(): array => array_keys((include $work.'/config/update.php')['update']['steps'] ?? []);
    $setup = static function () use ($work): int {
        $code = 'define("BASE_DIR", '.var_export(BASE_DIR, true).'); define("PUBLIC_DIR", BASE_DIR."/public"); define("CONFIG_DIR", '.var_export($work.'/config', true).');'
            .' register_shutdown_function(static function (): void { fwrite(STDERR, "code=".http_response_code()); }); ob_start(); include PUBLIC_DIR."/setup.php";';
        file_put_contents($work.'/setup.php', '<?php '.$code);
        $res = (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($work.'/setup.php').' 2>&1');
        return preg_match('#code=(\d+)#', $res, $hit) ? intval($hit[1]) : 0;
    };
    $table = static fn(): int => intval($pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '
        .$pdo->quote(RPREF.'_probe_step'))->fetchColumn());
    $out = ['closed' => ['site' => $look(getRouteReply('', 'GET', '')), 'news' => $look(getRouteReply('', 'GET', 'news')),
        'api' => $look(getRouteReply('', 'GET', 'api/v1/system/ping')), 'cron' => $look(getRouteReply('', 'GET', 'index.php?go=3&op=scheduler')), 'setup' => $setup(),
        'root' => $look(getRouteReply('root', 'GET', 'admin.php')), 'module' => $look(getRouteReply('root', 'GET', 'admin.php?name=update')),
        'guest' => $look(getRouteReply('keeper', 'GET', 'admin.php'))]];
    $token = getRouteToken($out['closed']['guest']['body'], 'login');
    $out['wrong'] = $look(getRouteReply('keeper', 'POST', 'admin.php', ['op' => 'login', 'token' => $token, 'name' => 'keeper', 'pwd' => 'wrong-pass']));
    $out['login'] = getRouteReply('keeper', 'POST', 'admin.php', ['op' => 'login', 'token' => $token, 'name' => 'keeper', 'pwd' => 'keeper-pass-1']);
    $out['steps'] = $look(getRouteReply('keeper', 'GET', 'admin.php'));
    $token = getRouteToken($out['steps']['body'], 'steps');
    $out['fail'] = $look(getRouteReply('keeper', 'POST', 'admin.php', ['op' => 'steps', 'token' => $token])) + ['marks' => $marks(), 'table' => $table(),
        'ran' => is_file($work.'/update/step.ran'), 'site' => getRouteReply('', 'GET', '')['code']];
    file_put_contents($work.'/update/step/7.0.7.sql', "INSERT INTO {prefix}_probe_step (id) VALUES (1);\n");
    if (!is_dir($work.'/cache')) mkdir($work.'/cache', 0777, true);
    file_put_contents($work.'/cache/probe-old.html', 'a page of the old code');
    $done = getRouteReply('keeper', 'POST', 'admin.php', ['op' => 'steps', 'token' => $token]);
    $out['done'] = ['code' => $done['code'], 'move' => $done['head']['location'] ?? '', 'marks' => $marks(),
        'clean' => ['local' => is_file($work.'/config/local.php'), 'cache' => is_file($work.'/cache/probe-old.html')], 'ran' => is_file($work.'/update/step.ran'),
        'rows' => intval($pdo->query('SELECT COUNT(*) FROM '.RPREF.'_probe_step')->fetchColumn()), 'backup' => count(glob($work.'/backup/*') ?: []),
        'dump' => array_map(static fn(string $file): array => json_decode((string)file_get_contents($file), true)['tabs'] ?? [], glob($work.'/backup/steps/*/dump.json') ?: []),
        'kept' => array_map('basename', glob($work.'/backup/steps/*', GLOB_ONLYDIR) ?: []),
        'site' => getRouteReply('', 'GET', '')['code'], 'api' => getRouteReply('', 'GET', 'api/v1/system/ping')['code'],
        'panel' => $look(getRouteReply('keeper', 'GET', 'admin.php'))];
    $msgs = array_map(static fn(array $v): string => (string)($v['msg'] ?? ''), getRouteLines('admin'));
    $out['log'] = array_values(array_filter($msgs, static fn(string $v): bool => str_starts_with($v, 'update') || str_starts_with($v, 'Login')));
    $again = getRouteReply('keeper', 'POST', 'admin.php', ['op' => 'steps', 'token' => $token]);
    $out['again'] = ['code' => $again['code'], 'backup' => count(glob($work.'/backup/*') ?: []), 'marks' => $marks()];
    getRouteReply('root', 'GET', 'admin.php?name=update');
    $note = ['type' => 'note', 'id' => 1760000001, 'level' => 'warn', 'ver' => '', 'sid' => '', 'until' => 0, 'ru' => '<b>bold</b> https://evil.test/x https://slaed.net/news',
        'en' => '<b>bold</b> https://evil.test/x https://slaed.net/news'];
    file_put_contents($work.'/update/client/notes.json', json_encode(['list' => [$note], 'hide' => []]));
    $state = json_decode((string)file_get_contents($work.'/update/client/state.json'), true);
    file_put_contents($work.'/update/client/state.json', json_encode(array_replace($state ?: [], ['found' => ['version' => '9.9.9', 'security' => true]])));
    $home = getRouteReply('root', 'GET', 'admin.php')['body'];
    $out['notice'] = ['red' => str_contains($home, 'sl-alert-error') && str_contains($home, '9.9.9'),
        'page' => str_contains($home, 'href="https://github.com/SLAED-CMS/SLAED/releases/tag/v9.9.9"'),
        'escaped' => str_contains($home, '&lt;b&gt;bold&lt;/b&gt;') && !str_contains($home, '<b>bold</b>'), 'link' => str_contains($home, 'href="https://slaed.net/news"'),
        'text' => str_contains($home, 'https://evil.test/x') && !str_contains($home, 'href="https://evil.test/x"'), 'sid' => (string)($state['sid'] ?? '')];
    $hide = getRouteReply('root', 'POST', 'admin.php', ['name' => 'update', 'op' => 'hide', 'id' => '1760000001', 'refer' => '1', 'token' => getRouteToken($home, 'hide')]);
    $out['hide'] = ['code' => $hide['code'], 'gone' => !str_contains(getRouteReply('root', 'GET', 'admin.php')['body'], '&lt;b&gt;bold'),
        'file' => json_decode((string)file_get_contents($work.'/update/client/notes.json'), true)['hide'] ?? []];
    $view = getRouteReply('root', 'GET', 'admin.php?name=update');
    $sets = getRouteReply('root', 'GET', 'admin.php?name=update&tab=1')['body'];
    $save = getRouteReply('root', 'POST', 'admin.php?name=update&op=save', ['token' => getRouteToken($sets, 'name="upcheck"'), 'channel' => 'beta',
        'upcheck' => '0', 'upsite' => '0', 'keepbak' => '1']);
    $conf = (include $work.'/config/update.php')['update'] ?? [];
    $sched = getRouteReply('root', 'GET', 'admin.php?name=scheduler')['body'];
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'scheduler', 'op' => 'run', 'job' => 'updatecheck', 'token' => getRouteToken($sched, 'value="updatecheck"')]);
    $job = json_decode((string)(is_file($work.'/logs/scheduler/updatecheck.json') ? file_get_contents($work.'/logs/scheduler/updatecheck.json') : ''), true) ?: [];
    $out['panel'] = ['code' => $view['code'], 'sid' => str_contains($view['body'], (string)($state['sid'] ?? 'x')), 'save' => $save['code'], 'check' => $conf['check'] ?? [],
        'kept' => array_intersect_key($conf, array_flip(['fields', 'points', 'ratings'])), 'steps' => array_keys($conf['steps'] ?? []),
        'job' => (string)($job['last_status'] ?? '')];
    foreach (['closed', 'wrong', 'steps', 'fail'] as $key) {
        if (isset($out[$key]['body'])) unset($out[$key]['body']);
        foreach ($out[$key] as $one => $val) if (is_array($val)) unset($out[$key][$one]['body']);
    }
    unset($out['done']['panel']['body'], $out['login']['body']);
    return $out;
}

# The modules of the router run, in modules/ for the run only: apiprobe declares every case, apibroken a key action without scope, apiidle stays inactive
# No configuration but the scratch one names them, so the stand never routes to them, and they are removed when the probe ends, whatever it ended with
function addRouteApiConf(string $work): void {
    $mods = ['apiprobe', 'apibroken', 'apiidle'];
    register_shutdown_function(static function () use ($mods): void {
        foreach ($mods as $name) deleteRouteTree(BASE_DIR.'/modules/'.$name);
    });
    $head = "<?php\nif (!defined('FUNC_FILE')) die('Illegal file access');\n\n";
    $files = [
        'apiprobe/api.php' => $head.<<<'PHP'
return [
    'title' => 'Probe',
    'scopes' => ['apiprobe:write' => 'Probe writes'],
    'events' => [],
    'actions' => [
        'echo' => ['method' => 'GET', 'auth' => 'public', 'size' => 64, 'call' => 'getProbeEcho',
            'params' => ['v' => 'ver', 'kind' => ['word', ['full', 'delta']], 'days' => ['num', 90, 'def' => 7], 'note' => ['text', 20, 'def' => '']]],
        'save' => ['method' => 'POST', 'scope' => 'apiprobe:write', 'call' => 'addProbeSave', 'params' => ['num' => 'num']],
        'hook' => ['method' => 'POST', 'auth' => 'secret', 'call' => 'addProbeSave'],
        'fail' => ['method' => 'GET', 'auth' => 'public', 'call' => 'getProbeFail'],
        'crash' => ['method' => 'GET', 'auth' => 'public', 'call' => 'getProbeCrash'],
        'file' => ['method' => 'GET', 'auth' => 'public', 'reply' => 'file', 'cache' => 60, 'call' => 'getProbeFile', 'params' => ['name' => 'word']],
        'twice' => ['method' => 'GET', 'auth' => 'public', 'ver' => [2], 'call' => 'getProbeEcho'],
        'off' => ['method' => 'GET', 'auth' => 'public', 'call' => 'getProbeEcho'],
    ],
];
PHP,
        'apiprobe/common.php' => $head.<<<'PHP'
function getProbeEcho(array $in, ApiClient $cli): array {
    return $in;
}

function addProbeSave(array $in, ApiClient $cli): array {
    return ['saved' => true];
}

function getProbeFail(array $in, ApiClient $cli): array {
    throw new ApiError('conflict', ['why' => 'probe']);
}

function getProbeCrash(array $in, ApiClient $cli): array {
    throw new RuntimeException('probe secret detail');
}

function getProbeFile(array $in, ApiClient $cli): array {
    return ['path' => ($in['name'] === 'out') ? BASE_DIR.'/config/global.php' : UPLOADS_DIR.'/apiprobe/'.$in['name'].'.bin', 'name' => 'probe.bin'];
}
PHP,
        'apibroken/api.php' => $head."return ['title' => 'Broken', 'actions' => ['echo' => ['method' => 'GET', 'call' => 'getProbeEcho']]];\n",
        'apiidle/api.php' => $head."return ['title' => 'Idle', 'actions' => ['echo' => ['method' => 'GET', 'auth' => 'public', 'call' => 'getProbeEcho']]];\n",
    ];
    foreach ($files as $path => $code) {
        if (!is_dir(dirname(BASE_DIR.'/modules/'.$path))) mkdir(dirname(BASE_DIR.'/modules/'.$path), 0777, true);
        file_put_contents(BASE_DIR.'/modules/'.$path, $code);
    }
    mkdir($work.'/uploads/apiprobe', 0777, true);
    file_put_contents($work.'/uploads/apiprobe/data.bin', str_repeat('0123456789', 100));
    $data = require $work.'/config/modules.php';
    foreach ($mods as $name) $data['modules'][$name] = array_replace($data['modules']['account'], ['active' => ($name === 'apiidle') ? '0' : '1', 'menu' => '0']);
    setRouteFile($work.'/config/modules.php', $data);
    setRouteFile($work.'/config/api.php', ['api' => ['active' => '1', 'maint' => '0', 'off' => ['apiprobe/off'], 'cors' => ['https://partner.example'],
        'limits' => ['flood' => 600, 'burst' => 600, 'size' => 65536]]]);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The core of the connector over real requests: routes and versions, each guard against the next one, typed input, the envelope, a fault of a handler and the mode file
function getRouteApi(string $work): array {
    global $rport;
    $ask = function (string $path, string $method = 'GET', array $head = [], string $body = '') use ($work, &$rport): array {
        if (is_file($work.'/api.json')) unlink($work.'/api.json');
        $curl = curl_init('http://127.0.0.1:'.$rport.'/'.$path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $head, CURLOPT_TIMEOUT => 60,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD']);
        if ($body !== '') curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        $raw = (string)curl_exec($curl);
        $size = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $heads = [];
        foreach (explode("\r\n", substr($raw, 0, $size)) as $line) {
            if (str_contains($line, ':')) {
                [$key, $val] = explode(':', $line, 2);
                $heads[strtolower(trim($key))] = trim($val);
            }
        }
        $load = is_file($work.'/api.json') ? (json_decode((string)file_get_contents($work.'/api.json'), true) ?: []) : [];
        return ['code' => (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'head' => $heads, 'body' => substr($raw, $size), 'json' => json_decode(substr($raw, $size), true),
            'files' => array_map(fn(string $v): string => str_replace(BASE_DIR.'/', '', $v), $load['files'] ?? [])];
    };
    $set = function (array $api) use ($work): void {
        $data = require $work.'/config/api.php';
        setRouteFile($work.'/config/api.php', ['api' => array_replace($data['api'], $api)]);
        unlink($work.'/config/local.php');
    };
    $code = fn(array $one): array => [$one['code'], $one['json']['error']['code'] ?? 'ok', $one['json']['error']['details'] ?? null];
    $out = ['ping' => $ask('api/v1/system/ping'), 'schema' => $ask('api/v1/system/schema'), 'auth' => $ask('api/v1/system/schema', 'GET', ['Authorization: Bearer SLAED_probe.x']),
        'echo' => $ask('api/v1/apiprobe/echo?v=8.0.1&kind=full&extra=1'), 'days' => $ask('api/v1/apiprobe/echo?v=8.0.1&kind=delta&days=90&note=hi'),
        'head' => $ask('api/v1/system/ping', 'HEAD'), 'twice' => $ask('api/v2/apiprobe/twice'), 'method' => $ask('api/v1/apiprobe/save')];
    $bad = ['dots' => 'v=../8.0.1&kind=full', 'beta' => 'v=8.0.1-beta&kind=full', 'kind' => 'v=8.0.1&kind=zip', 'miss' => 'v=8.0.1', 'max' => 'v=8.0.1&kind=full&days=91',
        'list' => 'v[]=8.0.1&kind=full', 'ctrl' => 'v=8.0.1&kind=full&note=a%01b', 'long' => 'v=8.0.1&kind=full&note='.str_repeat('a', 21)];
    foreach ($bad as $name => $query) $out['bad'][$name] = $code($ask('api/v1/apiprobe/echo?'.$query));
    $path = ['action' => 'v1/apiprobe/nope', 'service' => 'v1/nope/echo', 'upper' => 'v1/System/ping', 'slash' => 'v1/system/ping/', 'bare' => 'system/ping',
        'version' => 'v2/system/ping', 'twice' => 'v1/apiprobe/twice', 'idle' => 'v1/apiidle/echo', 'broken' => 'v1/apibroken/echo'];
    foreach ($path as $name => $one) $out['route'][$name] = $code($ask('api/'.$one));
    $json = ['Content-Type: application/json'];
    $out['order'] = ['save' => $code($ask('api/v1/apiprobe/save', 'POST', $json, '{"num":1}')), 'hook' => $code($ask('api/v1/apiprobe/hook', 'POST', $json, '{}')),
        'big' => $code($ask('api/v1/apiprobe/save', 'POST', $json, str_repeat(' ', 70000).'{}')),
        'size' => $code($ask('api/v1/apiprobe/echo?v=../x', 'GET', [], str_repeat('x', 65))),
        'off' => $code($ask('api/v1/apiprobe/off'))];
    $out['fail'] = $ask('api/v1/apiprobe/fail');
    $out['crash'] = $ask('api/v1/apiprobe/crash', 'GET', ['X-Request-Id: probe-crash-0001']);
    $log = is_file($work.'/logs/error_php.log') ? (string)file_get_contents($work.'/logs/error_php.log') : '';
    $out['log'] = ['crash' => str_contains($log, 'probe-crash-0001') && str_contains($log, 'probe secret detail'), 'broken' => str_contains($log, 'API declaration refused')
        && str_contains($log, 'apibroken')];
    $out['file'] = $ask('api/v1/apiprobe/file?name=data');
    $out['range'] = $ask('api/v1/apiprobe/file?name=data', 'GET', ['Range: bytes=0-3']);
    $out['fhead'] = $ask('api/v1/apiprobe/file?name=data', 'HEAD');
    $out['same'] = $ask('api/v1/apiprobe/file?name=data', 'GET', ['If-None-Match: '.($out['file']['head']['etag'] ?? '')]);
    $out['fmiss'] = $ask('api/v1/apiprobe/file?name=none');
    $out['fout'] = $ask('api/v1/apiprobe/file?name=out');
    $log = is_file($work.'/logs/error_php.log') ? (string)file_get_contents($work.'/logs/error_php.log') : '';
    $out['log']['out'] = str_contains($log, 'outside storage/update and uploads');
    if (is_file($work.'/logs/error_php.log')) unlink($work.'/logs/error_php.log');
    $from = ['Origin: https://partner.example'];
    $out['cors'] = ['pre' => $ask('api/v1/apiprobe/save', 'OPTIONS', array_merge($from, ['Access-Control-Request-Method: POST'])),
        'prenone' => $ask('api/v1/apiprobe/nope', 'OPTIONS', $from), 'foreign' => $ask('api/v1/system/ping', 'GET', ['Origin: https://evil.example']),
        'partner' => $ask('api/v1/system/ping', 'GET', $from), 'own' => $ask('api/v1/system/ping', 'GET', ['Origin: http://127.0.0.1:'.$rport]),
        'lost' => $ask('api/v1/apiprobe/nope', 'GET', $from)];
    $set(['maint' => '1']);
    $out['maint'] = ['echo' => $code($ask('api/v1/apiprobe/echo?v=8.0.1&kind=full')), 'ping' => $code($ask('api/v1/system/ping'))];
    $set(['maint' => '0', 'active' => '0']);
    $out['maint']['inactive'] = $code($ask('api/v1/system/ping'));
    $set(['active' => '1', 'limits' => ['flood' => 1, 'burst' => 3, 'size' => 65536]]);
    $out['flood'] = ['pass' => [$ask('api/v1/system/ping')['code'], $ask('api/v1/system/ping')['code'], $ask('api/v1/system/ping')['code']], 'stop' => $ask('api/v1/system/ping')];
    $out['flood'] += ['save' => $code($ask('api/v1/apiprobe/save', 'POST', $json, '{"num":1}')), 'off' => $code($ask('api/v1/apiprobe/off')),
        'action' => $code($ask('api/v1/apiprobe/nope')), 'pre' => $ask('api/v1/apiprobe/save', 'OPTIONS', $from)['code']];
    return $out;
}

# The master run: the real module master, active in the scratch configuration only, its tables in the disposable database, its folder in the scratch update root
# Its inbox/ holds releases and notes signed with the test keys of tests/Fixtures/update, the factory keys of the run by UPDATE_KEYS
# Among them a forged archive, a recovery signature and an expired manifest
function addRouteMasterConf(PDO $pdo, string $work): void {
    $sql = getSqlbatch((string)file_get_contents(BASE_DIR.'/modules/master/sql/table.sql'));
    if ($sql['error'] !== '') throw new RuntimeException('modules/master/sql/table.sql does not split');
    $dbc = (require $work.'/config/db.php')['db'];
    foreach ($sql['statements'] as $one) $pdo->exec(str_replace(['{prefix}', '{engine}', '{charset}', '{collate}'], [RPREF, 'InnoDB', 'utf8mb4', $dbc['collate']], $one));
    $data = require $work.'/config/modules.php';
    $data['modules']['master'] = array_replace($data['modules']['account'], ['lang' => '_MASTER', 'active' => '1', 'menu' => '0']);
    setRouteFile($work.'/config/modules.php', $data);
    setRouteFile($work.'/config/api.php', ['api' => ['active' => '1', 'maint' => '0', 'off' => [], 'cors' => [], 'limits' => ['flood' => 6000, 'burst' => 6000, 'size' => 65536]]]);
    foreach (['master.php', 'local.php'] as $name) if (is_file($work.'/config/'.$name)) unlink($work.'/config/'.$name);
    $inbox = $work.'/update/master/inbox';
    $pri = getRouteMasterKey('primary');
    $rec = getRouteMasterKey('recovery');
    addRouteMasterPack($inbox.'/8.0.1', '8.0.1', $pri, '8.0.0');
    addRouteMasterPack($inbox.'/8.0.2', '8.0.2', $pri);
    addRouteMasterPack($inbox.'/8.0.3', '8.0.3', $pri);
    file_put_contents($inbox.'/8.0.3/slaed-8.0.3.zip', 'forged', FILE_APPEND);
    addRouteMasterPack($inbox.'/8.0.4', '8.0.4', $rec);
    addRouteMasterPack($inbox.'/8.0.5', '8.0.5', $pri, '', ['time' => time() - 100, 'expires' => time() - 10]);
    mkdir($inbox.'/notes', 0777, true);
    $notes = [1001 => [$pri, '<8.0.2', ''], 1002 => [$pri, '', str_repeat('a', 32)], 1003 => [$rec, '', '']];
    foreach ($notes as $id => [$sec, $range, $sid]) {
        $body = json_encode(['type' => 'note', 'id' => $id, 'level' => 'warn', 'ver' => $range, 'sid' => $sid, 'until' => 0, 'ru' => 'Текст '.$id, 'en' => 'Text '.$id],
            JSON_UNESCAPED_UNICODE)."\n";
        file_put_contents($inbox.'/notes/'.$id.'.json', $body);
        file_put_contents($inbox.'/notes/'.$id.'.sig', base64_encode(sodium_crypto_sign_detached("SLAED-NOTE-v1\n".$body, $sec)));
    }
}

# The secret key of a test key of tests/Fixtures/update, opened by its known password the way tools/sign.php opens a key file
function getRouteMasterKey(string $role): string {
    $data = json_decode((string)file_get_contents(BASE_DIR.'/tests/Fixtures/update/'.$role.'.key'), true);
    $kek = sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'slaed-test', base64_decode($data['salt']), (int)$data['ops'], (int)$data['mem'],
        SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    $seed = sodium_crypto_secretbox_open(base64_decode($data['box']), base64_decode($data['nonce']), $kek);
    if (!is_string($seed)) throw new RuntimeException('The test key '.$role.' does not open');
    return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($seed));
}

# One release folder as tools/release.php publish leaves it in inbox/: the archives and both manifests signed by $sec, with fields of the manifest replaced by $over
function addRouteMasterPack(string $dir, string $ver, string $sec, string $from = '', array $over = []): void {
    mkdir($dir, 0777, true);
    $full = 'full archive of '.$ver.str_repeat('.', 400);
    file_put_contents($dir.'/slaed-'.$ver.'.zip', $full);
    $delta = null;
    if ($from !== '') {
        $part = 'delta archive of '.$ver;
        file_put_contents($dir.'/slaed-'.$ver.'-from-'.$from.'.zip', $part);
        $delta = ['size' => strlen($part), 'usize' => 100, 'sha256' => hash('sha256', $part), 'from' => $from];
    }
    $now = time();
    foreach (['beta', 'stable'] as $chan) {
        $data = array_replace(['type' => 'release', 'version' => $ver, 'channel' => $chan, 'min' => '8.0.0', 'php' => '8.4', 'security' => false,
            'full' => ['size' => strlen($full), 'usize' => 1000, 'sha256' => hash('sha256', $full)], 'delta' => $delta, 'commit' => str_repeat('c', 40), 'time' => $now,
            'expires' => $now + 45 * 86400, 'kid' => substr(hash('sha256', substr($sec, 32)), 0, 16)], $over);
        $body = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        file_put_contents($dir.'/manifest-'.$chan.'.json', $body);
        file_put_contents($dir.'/manifest-'.$chan.'.json.sig', base64_encode(sodium_crypto_sign_detached("SLAED-UPDATE-MANIFEST-v1\n".$body, $sec))."\n");
    }
}

# The master over real requests: acceptance from inbox/, the panel, master/check with its record, offer, share, pause, keys and notes, and master/file
function getRouteMaster(PDO $pdo, string $work): array {
    global $rport;
    $ask = function (string $path, string $method = 'GET', array $head = []) use (&$rport): array {
        $curl = curl_init('http://127.0.0.1:'.$rport.'/api/v1/master/'.$path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $head, CURLOPT_TIMEOUT => 60,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD']);
        $raw = (string)curl_exec($curl);
        $size = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $heads = [];
        foreach (explode("\r\n", substr($raw, 0, $size)) as $line) {
            if (str_contains($line, ':')) {
                [$key, $val] = explode(':', $line, 2);
                $heads[strtolower(trim($key))] = trim($val);
            }
        }
        return ['code' => (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'head' => $heads, 'body' => substr($raw, $size), 'json' => json_decode(substr($raw, $size), true)];
    };
    $sida = str_repeat('a', 32);
    $sidb = str_repeat('b', 32);
    $check = fn(string $sid, string $chan, string $ver, string $more = ''): array => $ask('check?sid='.$sid.'&v='.$ver.'&ch='.$chan.$more)['json']['data'] ?? [];
    $offer = function (array $data): string {
        $body = base64_decode((string)($data['manifest']['body'] ?? ''));
        $man = json_decode($body, true);
        return is_array($man) ? $man['version'].'/'.$man['channel'] : '';
    };
    $page = getRouteReply('root', 'GET', 'admin.php?name=master');
    $tok = getRouteToken($page['body'], 'accept');
    $post = fn(string $op, array $args): int => getRouteReply('root', 'POST', 'admin.php', ['name' => 'master', 'op' => $op, 'token' => $tok] + $args)['code'];
    $row = fn(string $sql): array => $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    $out = ['page' => ['code' => $page['code'], 'inbox' => substr_count($page['body'], 'inbox/8.0.')]];
    $out['notoken'] = getRouteReply('root', 'POST', 'admin.php', ['name' => 'master', 'op' => 'accept', 'ver' => '8.0.1'])['code'];
    $out['notokenrow'] = $row('SELECT COUNT(*) AS num FROM '.RPREF.'_master_release')['num'];
    foreach (['8.0.1', '8.0.2', '8.0.3', '8.0.4', '8.0.5'] as $ver) $out['accept'][$ver] = $post('accept', ['ver' => $ver]);
    $out['releases'] = $pdo->query('SELECT ver, state, share FROM '.RPREF.'_master_release ORDER BY ver')->fetchAll(PDO::FETCH_ASSOC);
    $out['moved'] = ['8.0.1' => array_values(array_diff(scandir($work.'/update/master/8.0.1') ?: [], ['.', '..'])), 'inbox' => is_dir($work.'/update/master/inbox/8.0.1'),
        'left' => array_values(array_diff(scandir($work.'/update/master/inbox') ?: [], ['.', '..']))];
    $out['offer']['wait'] = $offer($check($sida, 'beta', '8.0.0'));
    $post('state', ['ver' => '8.0.1', 'state' => 'beta']);
    $out['offer']['betabeta'] = $offer($check($sida, 'beta', '8.0.0'));
    $out['offer']['betastable'] = $offer($check($sidb, 'stable', '8.0.0'));
    $post('state', ['ver' => '8.0.2', 'state' => 'stable']);
    $out['offer']['stablebeta'] = $offer($check($sida, 'beta', '8.0.0'));
    $out['offer']['stable'] = $offer($check($sidb, 'stable', '8.0.0'));
    $out['offer']['above'] = $offer($check($sidb, 'stable', '8.0.2'));
    $out['offer']['old'] = $offer($check($sidb, 'stable', '7.9.0'));
    $out['signed'] = $check($sidb, 'stable', '8.0.0')['manifest'] ?? [];
    $post('setshare', ['ver' => '8.0.2', 'share' => '0']);
    $out['offer']['nobody'] = $offer($check($sidb, 'stable', '8.0.0'));
    $out['offer']['nobodybeta'] = $offer($check($sida, 'beta', '8.0.0'));
    $post('setshare', ['ver' => '8.0.2', 'share' => '100']);
    $post('state', ['ver' => '8.0.2', 'state' => 'pause']);
    $out['paused'] = ['offer' => $offer($check($sidb, 'stable', '8.0.0')), 'file' => $ask('file?v=8.0.2&kind=full')['code'],
        'row' => $row('SELECT state, pauseby FROM '.RPREF.'_master_release WHERE ver = \'8.0.2\'')];
    $post('state', ['ver' => '8.0.2', 'state' => 'stable']);
    $out['back'] = $offer($check($sidb, 'stable', '8.0.0'));
    $file = $ask('file?v=8.0.1&kind=full');
    $out['file'] = ['code' => $file['code'], 'same' => $file['body'] === file_get_contents($work.'/update/master/8.0.1/slaed-8.0.1.zip'),
        'type' => $file['head']['content-type'] ?? '', 'etag' => $file['head']['etag'] ?? '', 'cache' => $file['head']['cache-control'] ?? ''];
    $out['range'] = $ask('file?v=8.0.1&kind=full', 'GET', ['Range: bytes=0-3']);
    $out['fhead'] = $ask('file?v=8.0.1&kind=full', 'HEAD');
    $out['delta'] = [$ask('file?v=8.0.1&kind=delta')['code'], $ask('file?v=8.0.2&kind=delta')['code'], $ask('file?v=8.0.9&kind=full')['code'],
        $ask('file?v=8.0.3&kind=full')['code']];
    $code = fn(array $one): array => [$one['code'], $one['json']['error']['code'] ?? 'ok', $one['json']['error']['details']['param'] ?? ''];
    $bad = ['dots' => 'file?v=../8.0.1&kind=full', 'beta' => 'file?v=8.0.1-beta&kind=full', 'kind' => 'file?v=8.0.1&kind=zip', 'sid' => 'check?sid=xyz&v=8.0.0',
        'upper' => 'check?sid='.strtoupper($sida).'&v=8.0.0', 'local' => 'check?sid='.$sida.'&v=8.0.0&host=localhost', 'ip' => 'check?sid='.$sida.'&v=8.0.0&host=192.168.0.1',
        'chan' => 'check?sid='.$sida.'&v=8.0.0&ch=alpha', 'post' => 'check?sid='.$sida.'&v=8.0.0'];
    foreach ($bad as $name => $path) $out['bad'][$name] = $code($ask($path, ($name === 'post') ? 'POST' : 'GET'));
    $sidc = str_repeat('c', 32);
    $full = '&host=example.com&php=8.4.13&db=mariadb&dbv=10.11.6&ext=3&ep=2&es=1&kseq=0';
    $check($sidc, 'beta', '8.0.0', $full);
    $site = 'SELECT host, ver, chan, php, db, dbver, ext, ep, es, failver, failstep, failed IS NOT NULL AS fail FROM '.RPREF.'_master_site WHERE sid = \''.$sidc.'\'';
    $out['site']['first'] = $row($site);
    $check($sidc, 'beta', '8.0.0', '&host=example.com&fv=8.0.1&fs=6');
    $out['site']['fail'] = $row($site);
    $check($sidc, 'beta', '8.0.1');
    $out['site']['after'] = $row($site);
    $out['site']['ip'] = $row('SELECT COUNT(*) AS num FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = \''.RPREF.'_master_site\''
        .' AND column_name IN (\'ip\', \'addr\')')['num'];
    foreach ([1001, 1002, 1003] as $id) $out['noteadd'][$id] = $post('noteadd', ['id' => $id]);
    $ids = fn(array $data): array => array_column($data['notes'] ?? [], 'id');
    $out['notes'] = ['a' => $ids($check($sida, 'stable', '8.0.0')), 'b' => $ids($check($sidb, 'stable', '8.0.0')), 'anew' => $ids($check($sida, 'stable', '8.0.2')),
        'body' => base64_decode((string)($check($sida, 'stable', '8.0.0')['notes'][0]['body'] ?? '')), 'sig' => $check($sida, 'stable', '8.0.0')['notes'][0]['sig'] ?? '',
        'left' => array_values(array_diff(scandir($work.'/update/master/inbox/notes') ?: [], ['.', '..']))];
    $post('noteoff', ['id' => 1002]);
    $out['notes']['off'] = $ids($check($sida, 'stable', '8.0.0'));
    $rec = getRouteMasterKey('recovery');
    $news = sodium_crypto_sign_keypair();
    mkdir($work.'/update/master/inbox/keys', 0777, true);
    $statement = function (int $kseq, string $sec) use ($work, $rec): void {
        $body = json_encode(['type' => 'keychange', 'kseq' => $kseq, 'primary' => base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())),
            'recovery' => base64_encode(substr($rec, 32)), 'time' => time()], JSON_PRETTY_PRINT)."\n";
        file_put_contents($work.'/update/master/inbox/keys/'.$kseq.'.json', $body);
        file_put_contents($work.'/update/master/inbox/keys/'.$kseq.'.sig', base64_encode(sodium_crypto_sign_detached("SLAED-KEYCHANGE-v1\n".$body, $sec)));
    };
    $statement(1, $rec);
    $statement(2, sodium_crypto_sign_secretkey($news));
    $out['keys'] = ['zero' => array_column($check($sida, 'stable', '8.0.0')['keys'] ?? [], 'kseq'), 'one' => array_column($check($sida, 'stable', '8.0.0', '&kseq=1')['keys'] ?? [],
        'kseq')];
    $check($sidc, 'beta', '8.0.1', '&host=example.com');
    foreach (['tab=0', 'tab=1', 'tab=1&q=example&quiet=0', 'tab=1&quiet=1', 'tab=2', 'tab=3', 'tab=4', 'tab=5', 'op=info', 'op=share&ver=8.0.1'] as $name) {
        $one = getRouteReply('root', 'GET', 'admin.php?name=master&'.$name);
        $out['tabs'][$name] = $one['code'];
        $out['body'][$name] = $one['body'];
    }
    $keys = $out['body']['tab=4'];
    $out['keytab'] = ['error' => str_contains($keys, 'sl-alert-error'), 'one' => str_contains($keys, 'inbox/keys/1.json'), 'two' => str_contains($keys, 'inbox/keys/2.json')];
    $find = $out['body']['tab=1&q=example&quiet=0'];
    $out['sitetab'] = ['hint' => str_contains($out['body']['tab=1'], 'release.php note --level info --sid '.$sidc),
        'find' => str_contains($find, $sidc) && !str_contains($find, $sidb), 'quiet' => !str_contains($out['body']['tab=1&quiet=1'], $sidc)];
    unset($out['body']);
    $moder = getRouteReply('moder', 'GET', 'admin.php?name=master');
    $out['moder'] = str_contains($moder['body'], 'inbox/8.0.');
    $bads = array_map(fn(string $v): int => $post('save', ['silent' => $v, 'keep' => '365', 'limit' => '7']), ['abc', '-5', str_repeat('9', 20), '3651']);
    $out['refuse'] = [$bads, is_file($work.'/config/master.php')];
    $out['save'] = $post('save', ['silent' => '90', 'keep' => '365', 'limit' => '7']);
    $out['config'] = is_file($work.'/config/master.php') ? (require $work.'/config/master.php') : [];
    $sched = require $work.'/config/scheduler.php';
    $jobs = array_intersect_key($sched['scheduler']['jobs'], ['masterclean' => 1, 'masterwatch' => 1]);
    $out['jobs'] = array_map(fn(array $job): array => [$job['system'] ?? '', $job['active'] ?? ''], $jobs);
    $log = is_file($work.'/logs/admin.log') ? (string)file_get_contents($work.'/logs/admin.log') : '';
    $out['journal'] = ['state' => substr_count($log, '"master state"'), 'ver' => str_contains($log, '"ver":"8.0.2"')];
    return $out;
}

# The jobs of the master over the disposable database: the daily totals with the terms of the saved settings, and the automatic pause on seeded sites and releases
function addRouteMasterRows(PDO $pdo): void {
    $pre = RPREF.'_master_';
    $pdo->exec('INSERT INTO '.$pre.'release (ver, state, accepted, changed) VALUES (\'9.0.1\', \'stable\', NOW() - INTERVAL 1 DAY, NOW()),'
        .' (\'9.0.2\', \'beta\', NOW() - INTERVAL 1 DAY, NOW()), (\'9.0.3\', \'stable\', NOW() - INTERVAL 1 DAY, NOW())');
    $st = $pdo->prepare('INSERT INTO '.$pre.'site (sid, ver, chan, php, db, dbver, ext, ep, es, failver, failstep, failed, added, seen)'
        .' VALUES (?, ?, \'stable\', \'8.4.13\', \'mariadb\', \'10.11.6\', 1, 1, 0, ?, ?, ?, NOW(), ?)');
    $num = 0;
    $add = function (int $count, string $ver, string $fver, int $step, string $seen = '') use ($st, &$num): void {
        for ($i = 0; $i < $count; $i++) $st->execute([sprintf('%032x', ++$num), $ver, $fver, $step, $fver !== '' ? date('Y-m-d H:i:s') : null, $seen ?: date('Y-m-d H:i:s')]);
    };
    $add(50, '9.0.1', '', 0);
    $add(3, '9.0.0', '9.0.1', 6);
    $add(2, '9.0.0', '9.0.1', 5);
    $add(4, '9.0.1', '9.0.2', 5);
    $add(5, '9.0.3', '9.0.3', 6);
    $add(3, '9.0.2', '9.0.1', 6);
    $add(1, '8.0.0', '', 0, date('Y-m-d H:i:s', time() - 100 * 86400));
    $pdo->exec('INSERT INTO '.$pre.'stat (day, chan, ver, php, db, sites) VALUES (CURDATE() - INTERVAL 400 DAY, \'stable\', \'8.0.0\', \'8.4\', \'mariadb 10.11\', 1)');
}

# The child masterext: the two jobs through the scheduler adapter of the core, run twice, and the adapter without the module; then what they left
function getRouteMasterData(): array {
    global $conf, $db;
    $out = ['clean' => addSchedulerSystemJob('masterclean'), 'watch' => addSchedulerSystemJob('masterwatch'), 'again' => addSchedulerSystemJob('masterwatch')];
    $rows = static fn(string $sql): array => $db->getSqlRows($db->getSqlQuery($sql)) ?: [];
    $out['release'] = array_map(static fn(array $v): array => [$v['ver'], $v['state'], $v['pauseby'], (int)$v['pfail'], (int)$v['pok']],
        $rows('SELECT ver, state, pauseby, pfail, pok FROM '.PREFIX_DB.'_master_release WHERE ver LIKE \'9.%\' ORDER BY ver'));
    $out['stat'] = array_map(static fn(array $v): array => [$v['ver'], $v['php'], $v['db'], (int)$v['sites'], (int)$v['nosod'], (int)$v['nozip'], (int)$v['errs'],
        (int)$v['fails']], $rows('SELECT ver, php, db, sites, nosod, nozip, errs, fails FROM '.PREFIX_DB.'_master_stat WHERE day = CURDATE() AND ver LIKE \'9.%\' ORDER BY ver'));
    $out['old'] = (int)($rows('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_master_stat WHERE day < CURDATE()')[0]['num'] ?? -1);
    $out['silent'] = (int)($rows('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_master_site WHERE ver = \'8.0.0\' AND seen < NOW() - INTERVAL 50 DAY')[0]['num'] ?? -1);
    $out['mail'] = array_map(static fn(array $v): array => [$v['kind'], $v['email'], $v['title'], str_contains($v['body'], '9.0.1')],
        $rows('SELECT kind, email, title, body FROM '.PREFIX_DB.'_mail WHERE kind = \'master\''));
    $out['adminmail'] = (string)$conf['adminmail'];
    $log = is_file(LOGS_DIR.'/admin.log') ? (string)file_get_contents(LOGS_DIR.'/admin.log') : '';
    $out['journal'] = substr_count($log, 'master autopause');
    $conf['modules']['master']['active'] = '0';
    $out['off'] = addSchedulerSystemJob('masterclean');
    return $out;
}

# The registry of the build run is the one of the parse run, with the generation line of the footer on, and anna keeps a material and a topic of one id as favorites
function addRouteBuildConf(PDO $pdo, string $work): void {
    addRouteParseConf($pdo, $work);
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'forum (id, pid, cid, uid, name, title, time, body, field, luid, lname, ltime, status) VALUES'
        .' (101, 0, 10, 2, \'anna\', \'Collide\', NOW() - INTERVAL 1 DAY, \'Collide body\', \'\', 2, \'anna\', NOW() - INTERVAL 1 DAY, 3)');
    $pdo->exec('INSERT INTO '.$pre.'routes (path, kind, oid, state) VALUES (\'forum/collide\', \'topic\', 101, 1)');
    $pdo->exec('INSERT INTO '.$pre.'favorites (uid, fid, modul, time) VALUES (2, 101, \'news\', NOW()), (2, 101, \'forum\', NOW())');
    $data = require $work.'/config/global.php';
    setRouteFile($work.'/config/global.php', array_replace($data, ['db_t' => '1']));
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
}

# The addresses of one page a browser would resolve against the path of the page: attributes, inline styles and the fetches of inline scripts that start nowhere
function getRouteRelative(string $who, string $path): array {
    $one = getRouteReply($who, 'GET', $path);
    $attr = '(?:href|src|action|formaction|poster|hx-get|hx-post|hx-put|hx-delete|data-[a-z-]*(?:url|src|href|action|query))';
    preg_match_all('#\s'.$attr.'\s*=\s*"([^"]*)"#i', $one['body'], $hit);
    preg_match_all('#url\(\s*[\'"]?([^\'")]+)#i', $one['body'], $css);
    preg_match_all('#fetch\(\s*[\'"]([^\'"]*)#', $one['body'], $call);
    $all = array_map('html_entity_decode', array_merge($hit[1], $css[1], $call[1]));
    $bad = array_filter($all, fn(string $v): bool => $v !== '' && !preg_match('#^(?:/|\#|[a-z][a-z0-9+.-]*:|\{|\[|data:)#i', $v));
    return [$one['code'], array_values(array_unique($bad))];
}

# The links, the statements and the route warnings of the pages over real requests, a published submission, and the child buildext that asks the builder itself
function getRouteBuild(string $work): array {
    $links = function (string $path, string $who = ''): array {
        preg_match_all('#\s(?:href|action)="(/(?:news|docs|help|forum|users|voting|account)[^"\#]*)#', getRouteReply($who, 'GET', $path)['body'], $hit);
        return array_values(array_unique(array_map('html_entity_decode', $hit[1])));
    };
    $out = ['links' => [], 'counts' => [], 'relative' => []];
    $deep = ['' => ['news/alpha', 'news/open', 'forum/talk', 'forum/topic-one', 'voting/poll-one', 'users/anna', 'account/newuser', 'account/passlost', 'news/view/101'],
        'anna' => ['news/alpha', 'forum/topic-one', 'users/anna', 'account/privat', 'account/favorites', 'account/edithome', 'account/logins', 'news/add', 'forum/add?cat=10'],
        'root' => ['news/alpha', 'news/open', 'forum/topic-one', 'voting/poll-one', 'users/anna']];
    foreach ($deep as $who => $list) foreach ($list as $path) $out['relative'][($who ?: 'guest').' '.$path] = getRouteRelative($who, $path);
    foreach (['news', 'news/alpha', 'news/open', 'forum/talk', 'forum/topic-one', 'voting', 'account'] as $path) $out['links'][$path] = $links($path);
    $out['links']['news/add'] = $links('news/add', 'anna');
    $out['links']['account/favorites'] = $links('account/favorites', 'anna');
    $out['links']['cabinet'] = $links('account', 'anna');
    foreach (['news', 'news/open', 'news?page=2', 'news/alpha', 'forum', 'forum/talk', 'forum/topic-one', 'users', 'voting', 'voting/poll-one', 'users/anna'] as $path) {
        getRouteReply('', 'GET', $path);
        $out['counts'][$path] = preg_match('#(\d+) запрос#u', getRouteReply('', 'GET', $path)['body'], $hit) ? (int)$hit[1] : -1;
    }
    $file = $work.'/config/node.php';
    $keep = require $file;
    $node = $keep;
    $node['node']['types']['news']['features']['moderation'] = false;
    setRouteFile($file, $node);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $tok = getRouteToken(getRouteReply('anna', 'GET', 'news/add')['body'], 'name="action"');
    $done = getRouteReply('anna', 'POST', 'news/add', ['title' => 'Probe built', 'intro' => 'Intro', 'body' => 'Body', 'cid' => '1', 'action' => 'submit', 'token' => $tok]);
    $out['added'] = [$done['code'], $done['head']['location'] ?? ''];
    setRouteFile($file, $keep);
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $slog = $work.'/logs/error_site.log';
    $lines = is_file($slog) ? (file($slog, FILE_IGNORE_NEW_LINES) ?: []) : [];
    $out['warn'] = array_values(array_filter($lines, fn(string $v): bool => str_contains($v, 'an entity link without its route')));
    $out['child'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' buildext 2>&1'), true);
    return $out;
}

# The builder asked in a child process: the address table from its entities, a material by id, a forgotten route, and an approval whose answer carries its new path
function getRouteBuildData(): array {
    global $db, $fld, $pnt;
    $query = new NodeQuery($db, new NodeContext(0, [], 1, [], true, true, '127.0.0.1', ''), $fld);
    $news = $query->getNodeType('news');
    $alpha = $query->getNode(101, $news);
    $wait = $query->getNode(104, $news);
    $rte = new Route($db);
    $out = ['table' => [
        'home' => getSeoUrl(['name' => 'news']),
        'node' => getSeoUrl(['name' => 'news', 'op' => 'view', 'id' => $alpha->id, 'route' => $alpha->path]),
        'cat' => getSeoUrl(['name' => 'news', 'cat' => 1]),
        'page' => getSeoUrl(['name' => 'news', 'cat' => 1, 'page' => 2]),
        'first' => getSeoUrl(['name' => 'news', 'cat' => 1, 'page' => 1]),
        'sort' => getSeoUrl(['name' => 'news', 'order' => 'title', 'let' => 'a']),
        'topic' => getSeoUrl(['name' => 'forum', 'op' => 'view', 'id' => 601, 'route' => $rte->getRouteList('topic', [601])[601] ?? null]),
        'section' => getSeoUrl(['name' => 'forum', 'cat' => 10]),
        'profile' => getSeoUrl(['name' => 'account', 'op' => 'view', 'uname' => 'anna', 'route' => $alpha->upath]),
        'poll' => getSeoUrl(['name' => 'voting', 'op' => 'view', 'id' => 7, 'route' => $rte->getRouteList('poll', [7])[7] ?? null]),
        'add' => getSeoUrl(['name' => 'news', 'op' => 'add']),
        'asset' => getSeoUrl(['name' => 'news', 'op' => 'asset', 'id' => 2]),
        'login' => getSeoUrl(['name' => 'account', 'op' => 'login']),
        'privat' => getSeoUrl(['name' => 'account', 'op' => 'privat', 'uname' => 'anna']),
        'public' => getPublicUrl(['name' => 'news', 'op' => 'view', 'id' => $alpha->id, 'route' => $alpha->path, 'com' => 2]),
    ]];
    $out['byid'] = [
        'pending' => [$wait->path, getSeoUrl(['name' => 'news', 'op' => 'view', 'id' => $wait->id, 'route' => $wait->path])],
        'help' => getSeoUrl(['name' => 'help', 'op' => 'view', 'id' => 7, 'route' => null]),
    ];
    $slog = LOGS_DIR.'/error_site.log';
    $before = is_file($slog) ? count(file($slog, FILE_IGNORE_NEW_LINES) ?: []) : 0;
    $out['forgot'] = ['url' => getSeoUrl(['name' => 'news', 'op' => 'view', 'id' => 101]), 'line' => __LINE__];
    $lines = array_slice(is_file($slog) ? (file($slog, FILE_IGNORE_NEW_LINES) ?: []) : [], $before);
    $out['forgot']['log'] = array_map(fn(string $v): array => array_intersect_key(json_decode($v, true) ?: [], ['level' => 0, 'msg' => 0, 'name' => 0, 'caller' => 0]), $lines);
    $svc = new NodeService($db, new NodeContext(0, [], 1, [], true, true, '127.0.0.1', ''), $fld, $pnt);
    $out['approved'] = [$svc->updateNodeStatus(104, NodeStatus::Published, $wait->version)->path, $rte->getRouteList('node', [104])[104] ?? null];
    return $out;
}

# The registry of the move run is the one of the build run with a former path of the closed material 103 and of the pending 104, and the _node_legacy row of pages 9 for the alpha
function addRouteMoveConf(PDO $pdo, string $work): void {
    addRouteBuildConf($pdo, $work);
    $pre = RPREF.'_';
    $pdo->exec('INSERT INTO '.$pre.'routes (path, kind, oid, state) VALUES (\'news/old-members\', \'node\', 103, 0), (\'news/members\', \'node\', 103, 1),'
        .' (\'news/old-wait\', \'node\', 104, 0)');
    $pdo->exec('INSERT INTO '.$pre.'node_legacy (modul, oid, nid) VALUES (\'pages\', 9, 101)');
}

# The one redirect over real requests, never followed, the site as ~: each reason, the kept query, host and scheme, what it leaves alone, no view counted
function getRouteMove(PDO $pdo, string $work): array {
    global $rport;
    $site = 'http://127.0.0.1:'.$rport;
    $move = function (string $path, string $who = '', string $method = 'GET', array $head = []) use ($site): array {
        $one = getRouteReply($who, $method, $path, [], $head, false);
        return [$one['code'], str_replace($site, '~', $one['head']['location'] ?? '')];
    };
    $out = ['alone' => [], 'kept' => [], 'left' => []];
    foreach (['news/old-alpha', 'News/Alpha', 'news/alpha/', 'index.php/news/alpha', 'index.php?name=news&op=view&id=101', 'news/view/101', 'news?num=2', 'news?page=1',
        'index.php', 'index.php/', 'index.php/index.php?name=voting', 'index.php?name=forum&op=view&id=601', 'index.php?name=forum&cat=10', 'index.php?name=voting&op=view&id=7',
        'index.php?name=news&cat=1&num=2', 'index.php?name=pages&op=view&id=9', 'news/alpha', 'news?page=2'] as $path) {
        $out['alone'][$path] = $move($path);
    }
    $out['alone']['index.php?name=account&op=view&uname=anna'] = $move('index.php?name=account&op=view&uname=anna', 'boris');
    foreach (['index.php?name=news&op=view&id=101&com=2&utm=x', 'index.php?name=news&order=title&let=B', 'news?num=3&page=2', 'index.php?name=account&op=activate&user=x&num=abc',
        'index.php?name=news&op=add&cat=1'] as $path) {
        $out['kept'][$path] = $move($path, ($path === 'index.php?name=news&op=add&cat=1') ? 'anna' : '');
    }
    $out['left'] = ['closed' => $move('news/old-members'), 'closedq' => $move('index.php?name=news&op=view&id=103'), 'pending' => $move('news/old-wait'),
        'post' => $move('index.php?name=voting&op=view&id=7', '', 'POST'), 'htmx' => $move('index.php?name=news', '', 'GET', ['HX-Request: true']),
        'head' => $move('index.php?name=news&op=view&id=101', '', 'HEAD'), 'sort' => $move('news?order=title&let=B'), 'gone' => $move('news/gone-one'),
        'bare' => $move('index.php?op=add', 'anna')];
    $canon = getRouteReply('', 'GET', 'news?page=2')['body'];
    $out['canon'] = preg_match('#<link\s+rel="canonical"[^>]*href="([^"]*)"#s', $canon, $hit) ? str_replace($site, '~', html_entity_decode($hit[1])) : '';
    $seen = (int)getRouteCol($pdo, 101, 'views');
    $talk = fn(): int => (int)$pdo->query('SELECT counter FROM '.RPREF.'_forum WHERE id = 601')->fetchColumn();
    $said = $talk();
    $move('index.php?name=news&op=view&id=101');
    $move('news/old-alpha', '', 'HEAD');
    $move('index.php?name=forum&op=view&id=601');
    $quiet = [$talk() - $said];
    getRouteReply('', 'GET', 'news/alpha');
    getRouteReply('', 'GET', 'forum/topic-one');
    $out['views'] = array_merge($quiet, [getRouteViews($pdo, 101, $seen + 1) - $seen, $talk() - $said]);
    $file = $work.'/config/global.php';
    $keep = require $file;
    $force = function (array $set) use ($file, $keep, $work): void {
        setRouteFile($file, array_replace($keep, $set));
        if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    };
    $wrong = ['Host: other.test'];
    $force(['forcehost' => '1']);
    $out['host'] = [$move('news/alpha', '', 'GET', $wrong), $move('News/Old-Alpha/', '', 'GET', $wrong), $move('index.php?name=pages&op=view&id=9&utm=x', '', 'GET', $wrong),
        $move('news/alpha'), $move('index.php?go=rss&name=news', '', 'GET', $wrong), $move('news/nosuch', '', 'GET', $wrong)];
    $force(['forcessl' => '1']);
    $out['ssl'] = [$move('index.php?name=news&op=view&id=101'), $move('news/alpha', '', 'GET', ['X-Forwarded-Proto: https'])];
    $force([]);
    return $out;
}

# The layout of the page run: the home page with the slot of the home module, a page 404, pages of sections with and without an address, for users, hidden and with a slot
function getRoutePageLayout(array $miss): array {
    $sec = static fn(int $id, string $type, array $over = []): array => array_replace(['id' => $id, 'type' => $type, 'on' => true, 'who' => '0', 'lang' => ''], $over);
    $page = static fn(string $title, array $over, array $list): array => array_replace(['title' => $title, 'addr' => '', 'desc' => '', 'band' => true, 'side' => '3',
        'top' => '3', 'og' => '', 'noindex' => false, 'who' => '0'], $over, ['sections' => $list]);
    return ['layout' => ['v' => 1, 'shipped' => false, 'next' => 60, 'home' => 1, 'notfound' => 2, 'theme' => [], 'menus' => [], 'pages' => [
        1 => $page('', [], [$sec(30, 'module', ['module' => ''])]),
        2 => $page('Lost here', ['noindex' => true], $miss),
        10 => $page('About', ['desc' => 'All about us', 'og' => 'uploads/all/og.png'], [$sec(31, 'hero')]),
        11 => $page('Members', ['who' => '1'], [$sec(32, 'hero')]),
        12 => $page('Hidden', ['noindex' => true], [$sec(33, 'hero')]),
        13 => $page('Docs page', [], [$sec(34, 'module', ['module' => 'docs'])]),
        14 => $page('Unpublished', [], [$sec(35, 'hero')]),
    ]]];
}

# The page run: the layout, the rows of the registry, a draft with a counter of links of 3, a new page, a slot page of the home module, a section more on home, recommend for club
function addRoutePageConf(PDO $pdo, string $work): void {
    setRouteFile($work.'/config/layout.php', getRoutePageLayout([['id' => 40, 'type' => 'hero', 'on' => true, 'who' => '0']]));
    $rows = [['about-us', 'page', 10, 1], ['about', 'page', 10, 0], ['members', 'page', 11, 1], ['hidden', 'page', 12, 1], ['gone-page', 'page', 15, 2],
        ['docs-page', 'page', 13, 1], ['news', 'type', 1, 1], ['docs', 'type', 2, 1]];
    $st = $pdo->prepare('INSERT INTO '.RPREF.'_routes (path, kind, oid, state) VALUES (?, ?, ?, ?)');
    foreach ($rows as $row) $st->execute($row);
    $draft = getRoutePageLayout([])['layout'];
    $draft['pages'][10]['title'] = 'About draft';
    $draft['pages'][20] = array_replace($draft['pages'][14], ['title' => 'Fresh']);
    $draft['pages'][21] = array_replace($draft['pages'][14], ['title' => 'Blank', 'sections' => [['id' => 42, 'type' => 'module', 'on' => true, 'module' => '']]]);
    $draft['pages'][1]['sections'][] = ['id' => 41, 'type' => 'hero', 'on' => true, 'who' => '0'];
    file_put_contents($work.'/layout/draft.json', json_encode(['layout' => $draft, 'link' => 3]));
    $mods = require $work.'/config/modules.php';
    $mods['modules']['recommend'] = array_replace($mods['modules']['recommend'], ['active' => '1', 'view' => '1', 'group' => '1']);
    setRouteFile($work.'/config/modules.php', $mods);
}

# The child pageext boots the core on the scratch configuration: the links of the draft it signs, and the sitemap with the pages that have an address of their own
function getRoutePageData(): array {
    global $conf;
    $now = time();
    $tok = [
        'about' => Layout::getDraftToken(10, $now + 3600, 3), 'fresh' => Layout::getDraftToken(20, $now + 3600, 3), 'home' => Layout::getDraftToken(1, $now + 3600, 3),
        'docs' => Layout::getDraftToken(13, $now + 3600, 3), 'blank' => Layout::getDraftToken(21, $now + 3600, 3),
        'expired' => Layout::getDraftToken(10, $now - 60, 3), 'revoked' => Layout::getDraftToken(10, $now + 3600, 2),
    ];
    $out = ['tokens' => $tok, 'checks' => [Layout::checkDraftToken(10, $tok['about'], 3), Layout::checkDraftToken(20, $tok['about'], 3),
        Layout::checkDraftToken(10, $tok['about'], 4), Layout::checkDraftToken(10, $tok['expired'], 3), Layout::checkDraftToken(10, 'x.'.str_repeat('a', 64), 3)]];
    $keep = [];
    $maps = array_merge(glob(PUBLIC_DIR.'/sitemap-*.xml*') ?: [], glob(SITEMAP_DIR.'/*.rows') ?: []);
    foreach (array_merge([PUBLIC_DIR.'/sitemap.xml', PUBLIC_DIR.'/robots.txt', SITEMAP_DIR.'/sitemap.json'], $maps) as $file) {
        $keep[$file] = is_file($file) ? [file_get_contents($file), filemtime($file)] : null;
    }
    try {
        $conf['sitemap'] = array_replace($conf['sitemap'], ['gen_m' => '1', 'txt' => '1']);
        $out['sitemap'] = addSitemapTask(true)['status'];
        preg_match_all('#<loc>([^<]+)</loc>#', (string)file_get_contents(PUBLIC_DIR.'/sitemap.xml'), $all);
        $home = $conf['homeurl'].'/';
        $locs = array_map(static fn(string $v): string => str_replace($home, '', html_entity_decode($v)), $all[1]);
        $out['locs'] = array_values(array_intersect($locs, ['about-us', 'about', 'members', 'hidden', 'docs-page', 'gone-page', 'page-10', 'page-14']));
        $page = (string)file_get_contents(SITEMAP_DIR.'/sitemap.json');
        $out['page'] = [str_contains($page, '"About"'), str_contains($page, 'Hidden'), str_contains($page, 'Members')];
    } finally {
        foreach (array_merge(glob(PUBLIC_DIR.'/sitemap-*.xml*') ?: [], glob(SITEMAP_DIR.'/*.rows') ?: []) as $file) if (!isset($keep[$file])) unlink($file);
        foreach ($keep as $file => $old) {
            if ($old === null) {
                if (is_file($file)) unlink($file);
                continue;
            }
            file_put_contents($file, $old[0]);
            touch($file, $old[1]);
        }
    }
    return $out;
}

# A page of the layout over real requests, never followed: its address, former one and name, the gone one, the audience, the robots, the page 404, the draft; then closed modules
function getRoutePage(string $work): array {
    global $rport;
    $site = 'http://127.0.0.1:'.$rport;
    $ask = function (string $path, string $who = '') use ($site): array {
        $one = getRouteReply($who, 'GET', $path, [], [], false);
        $body = $one['body'];
        $meta = static fn(string $attr, string $key): string => preg_match('#<meta\s+'.$attr.'="'.preg_quote($key, '#').'"\s+content="([^"]*)"#s', $body, $hit)
            ? html_entity_decode($hit[1]) : '';
        $title = preg_match('#<title>([^<]*)</title>#', $body, $hit) ? html_entity_decode($hit[1]) : '';
        $canon = preg_match('#<link\s+rel="canonical"[^>]*href="([^"]*)"#s', $body, $hit) ? str_replace($site, '~', html_entity_decode($hit[1])) : '';
        return ['code' => $one['code'], 'move' => str_replace($site, '~', $one['head']['location'] ?? ''), 'title' => explode(' - ', $title)[0], 'canon' => $canon,
            'robots' => $meta('name', 'robots'), 'og' => str_replace($site, '~', $meta('property', 'og:image')), 'desc' => $meta('name', 'description'),
            'draft' => str_contains($body, 'Черновик: страница ещё не опубликована.'), 'dead' => str_contains($body, 'Ссылка для просмотра устарела или неверна.')];
    };
    $data = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' pageext 2>&1'), true);
    if (!is_array($data)) throw new RuntimeException('The child pageext did not answer');
    $tok = $data['tokens'];
    $out = ['data' => array_diff_key($data, ['tokens' => 1]), 'pages' => []];
    foreach (['about-us', 'about', 'index.php?name=page-10', 'index.php?name=page-10&utm=x', 'page-10', 'hidden', 'gone-page', 'docs-page', 'members',
        'index.php?name=page-1', 'index.php?name=page-2', 'index.php?name=page-13', 'index.php?name=page-14', 'index.php?name=page-99', 'nosuch', 'users?page=50'] as $path) {
        $out['pages'][$path] = $ask($path);
    }
    $out['pages']['members:anna'] = $ask('members', 'anna');
    $word = static fn(string $key): string => preg_match("#define\('".$key."', *'([^'<]+)#", (string)file_get_contents(BASE_DIR.'/lang/ru.php'), $hit) ? $hit[1] : '?';
    $shut = static function (string $name, string $who) use ($word): array {
        $one = getRouteReply($who, 'GET', 'index.php?name='.$name);
        return [$one['code'], str_contains($one['body'], $word('_MODULEUSERS')), str_contains($one['body'], $word('_MODULECLOSED')),
            str_contains($one['body'], $word('_ADDITIONALYGRP').': club')];
    };
    $out['closed'] = ['none' => [$shut('privat', ''), $shut('privat', 'boris')],
        'club' => [$shut('recommend', ''), $shut('recommend', 'boris'), $shut('recommend', 'anna')]];
    $out['draft'] = [
        'about' => $ask('index.php?name=page-10&draft='.$tok['about']), 'path' => $ask('about-us?draft='.$tok['about']),
        'fresh' => $ask('index.php?name=page-20&draft='.$tok['fresh']), 'home' => $ask('index.php?name=page-1&draft='.$tok['home']),
        'docs' => $ask('index.php?name=page-13&draft='.$tok['docs']), 'swap' => $ask('index.php?name=page-20&draft='.$tok['about']),
        'expired' => $ask('index.php?name=page-10&draft='.$tok['expired']), 'revoked' => $ask('index.php?name=page-10&draft='.$tok['revoked']),
        'junk' => $ask('index.php?name=page-10&draft=junk'), 'blank' => $ask('index.php?name=page-21&draft='.$tok['blank']),
    ];
    setRouteFile($work.'/config/layout.php', getRoutePageLayout([]));
    if (is_file($work.'/config/local.php')) unlink($work.'/config/local.php');
    $out['empty'] = $ask('nosuch');
    return $out;
}

# The blocks run: docs without side columns, the page About with all four at about-us, and blocks that expire, lost their file, name a page or a gone place, or stand free
function addRouteBlockConf(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    $node = require $work.'/config/node.php';
    $node['node']['types']['docs']['view'] = ['side' => 3];
    setRouteFile($work.'/config/node.php', $node);
    $fields = require $work.'/config/fields.php';
    $fields['fields']['account'] = [];
    setRouteFile($work.'/config/fields.php', $fields);
    $lay = getRoutePageLayout([]);
    $lay['layout']['pages'][10] = array_replace($lay['layout']['pages'][10], ['side' => '0', 'top' => '0']);
    setRouteFile($work.'/config/layout.php', $lay);
    $pdo->exec('INSERT INTO '.$pre.'routes (path, kind, oid, state) VALUES (\'about-us\', \'page\', 10, 1), (\'news\', \'type\', 1, 1), (\'docs\', \'type\', 2, 1)');
    $pdo->exec('DELETE FROM '.$pre.'blocks');
    $st = $pdo->prepare('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (?, \'\', ?, ?, \'\', ?, ?, 1, 0, 0, \'\', ?, 0, ?, \'d\', ?, \'\')');
    $rows = [[90, 'Right all', 'right text', 'r', 1, '', null, 'all'], [92, 'Gone block', 'gone text', 'c', 1, '', date('Y-m-d H:i:s', time() - 3600), 'all'],
        [93, 'After gone', 'after text', 'c', 2, '', null, 'all'], [94, 'Lost file', '', 'r', 2, 'gone.php', null, 'all'],
        [95, 'Page block', 'page text', 'r', 3, '', null, 'page-10'],
        [96, 'Stray block', 'stray text', 'r', 4, '', null, 'Account,news'], [97, 'Fixed free', 'fixed text', 'r', 5, '', null, 'infly,news,flyfix'],
        [98, 'Free one', 'free text', 'r', 6, '', null, 'infly,']];
    foreach ($rows as $row) $st->execute($row);
    $pdo->exec('UPDATE '.$pre.'nodes SET body = CONCAT(body, \'\n\n[block=98]\n\n[block=97]\n\n`[block=98]` coded\') WHERE id IN (102, 201)');
}

# The blocks over real requests: the columns of a type and of a page, the expired block, the lost file, the free blocks in a trusted text, the panel writing order, term and title
function getRouteBlocks(PDO $pdo): array {
    $pre = RPREF.'_';
    $one = fn(string $sql): mixed => $pdo->query($sql)->fetchColumn();
    $zone = fn(string $pos): string => (string)$one('SELECT GROUP_CONCAT(CONCAT(id, \':\', weight) ORDER BY weight, id) FROM '.$pre.'blocks WHERE bpos = \''.$pos.'\'');
    $word = fn(string $key): string => preg_match("#define\('".$key."', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/admin/lang/ru.php'), $hit) ? $hit[1] : '?';
    $page = fn(string $who, string $path): string => getRouteReply($who, 'GET', $path)['body'];
    [$news, $docs, $about] = [$page('', 'index.php?name=news'), $page('', 'index.php?name=docs'), $page('', 'about-us')];
    [$beta, $doc, $boss] = [$page('', 'index.php?name=news&op=view&id=102'), $page('', 'index.php?name=docs&op=view&id=201'), $page('root', 'index.php?name=news')];
    $has = fn(string $html, array $list): array => array_map(fn(string $v): bool => str_contains($html, $v), $list);
    $out = ['news' => $has($news, ['right text', 'after text', 'gone text', 'Lost file', 'page text', 'stray text', 'fixed text', 'free text']),
        'docs' => [$has($docs, ['right text', 'after text', 'Doc one']), $has($doc, ['right text', 'after text'])],
        'about' => $has($about, ['right text', 'page text', 'after text']), 'root' => $has($boss, ['Lost file']),
        'gone' => [(int)$one('SELECT status FROM '.$pre.'blocks WHERE id = 92'), $one('SELECT expire FROM '.$pre.'blocks WHERE id = 92')],
        'free' => [$has($beta, ['free text', 'fixed text', '[block=98]</code>']), $has($doc, ['free text', 'fixed text'])]];
    $form = getRouteReply('clara', 'GET', 'index.php?name=account&op=edithome')['body'];
    getRouteReply('clara', 'POST', 'index.php?name=account', array_replace(getRoutePairs(getRouteInputs($form, 'savehome')), ['sig' => '[block=98] [usehtml]x[/usehtml] keep',
        'block' => '']));
    $out['sig'] = (string)$one('SELECT sig FROM '.$pre.'users WHERE id = 4');
    $list = $page('root', 'admin.php?name=blocks');
    $stray = $page('root', 'admin.php?name=blocks&op=edit&id=96');
    $lost = $page('root', 'admin.php?name=blocks&op=edit&id=94');
    $box = fn(string $html, string $val): bool => (bool)preg_match('#name="blockwhere\[\]"\s+value="'.preg_quote($val, '#').'"\s+checked#', $html);
    $addf = $page('root', 'admin.php?name=blocks&op=add');
    $opts = preg_match('#<select[^>]*name="bpos"[^>]*>(.*?)</select>#s', $addf, $hit) ? $hit[1] : '';
    $out['panel'] = [str_contains($list, $word('_BLOCK_NOFILE')), str_contains($list, $word('_BLOCK_NOWHERE')), $box($stray, 'Account'), $box($stray, 'news'),
        str_contains($stray, $word('_BLOCK_NOWHERE').': Account'), (bool)preg_match('#value="gone\.php"\s+selected#', $lost),
        $box($page('root', 'admin.php?name=blocks&op=edit&id=95'), 'page-10'), substr_count($opts, '<option'), (bool)preg_match('#value="[bf]"#', $opts)];
    $tok = getRouteToken($addf, 'addsave');
    $over = ['token' => $tok, 'title' => 'Too long', 'content' => str_repeat('x', 65536), 'bpos' => 'r', 'status' => '1', 'view' => '0', 'expire' => '0', 'action' => 'd'];
    $roomadd = getRouteReply('root', 'POST', 'admin.php?name=blocks', $over + ['op' => 'addsave']);
    $roomedit = getRouteReply('root', 'POST', 'admin.php?name=blocks', $over + ['op' => 'editsave', 'bid' => '90', 'oldposition' => 'r']);
    $again = fn(array $rep, string $op): bool => str_contains($rep['body'], 'value="Too long"') && str_contains($rep['body'], 'sl-alert-list')
        && getRouteToken($rep['body'], $op) !== '';
    $out['room'] = [$roomadd['code'], $roomedit['code'], (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE title = \'Too long\''), str_contains($addf, 'blocks.content'),
        $again($roomadd, 'addsave'), $again($roomedit, 'editsave')];
    $add = ['op' => 'addsave', 'token' => $tok, 'content' => 'added text', 'status' => '1', 'view' => '0', 'expire' => '0', 'action' => 'd', 'blockwhere[]' => 'all'];
    getRouteReply('root', 'POST', 'admin.php?name=blocks', $add + ['title' => 'Added', 'bpos' => 'r']);
    $banned = getRouteReply('root', 'POST', 'admin.php?name=blocks', $add + ['title' => 'Banned', 'bpos' => 'b']);
    $out['add'] = [$zone('r'), (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE title = \'Banned\''), $banned['code']];
    $edit = $page('root', 'admin.php?name=blocks&op=edit&id=90');
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'editsave', 'token' => getRouteToken($edit, 'editsave'), 'bid' => '90', 'bkey' => '',
        'title' => 'Right all', 'content' => 'right text', 'bpos' => 'l', 'oldposition' => 'r', 'weight' => '1', 'status' => '1', 'view' => '0', 'expire' => '0', 'action' => 'd',
        'blockwhere[]' => 'all']);
    $out['move'] = [$zone('l'), $zone('r')];
    $list = $page('root', 'admin.php?name=blocks');
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'delete', 'id' => '95', 'token' => getRouteToken($list, 'delete')]);
    $out['delete'] = $zone('r');
    $drag = preg_match('#data-sl-drag-token="([a-f0-9]{64})"#', $list, $hit) ? $hit[1] : '';
    $ids = array_reverse(array_map(fn(string $v): string => strstr($v, ':', true), explode(',', $zone('r'))));
    getRouteReply('root', 'POST', 'index.php?go=5&op=updateAdminBlockOrder', ['ids' => implode('-', $ids), 'token' => $drag]);
    $out['drag'] = $zone('r');
    $pdo->exec('UPDATE '.$pre.'blocks SET weight = weight * 10 WHERE bpos = \'r\'');
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'fix', 'token' => getRouteToken($list, 'fix')]);
    $out['fix'] = $zone('r');
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (80, \'userbox\', \'User box\', \'\', \'\', \'d\', 1, 1, 0, 0, \'\', \'\', 0, NULL, \'d\', \'all\', \'\')');
    $list = $page('root', 'admin.php?name=blocks');
    preg_match_all('#name="op" value="delete".{0,300}?name="id" value="(\d+)"#s', $list, $hits);
    getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'delete', 'id' => '80', 'token' => getRouteToken($list, 'delete')]);
    $sysedit = $page('root', 'admin.php?name=blocks&op=edit&id=80');
    $sysave = getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'editsave', 'token' => getRouteToken($sysedit, 'editsave'), 'bid' => '80', 'bkey' => '',
        'title' => 'User box', 'content' => '', 'bpos' => 'd', 'status' => '1', 'view' => '0', 'action' => 'd', 'blockwhere[]' => 'all', 'bfile' => 'menu.php']);
    $out['system'] = [in_array('80', $hits[1], true), in_array('96', $hits[1], true), (string)$one('SELECT CONCAT(bkey, \':\', bfile) FROM '.$pre.'blocks WHERE id = 80'),
        $sysave['code']];
    $spec = ['op' => 'addsave', 'token' => $tok, 'content' => 'spec text', 'bpos' => 'l', 'status' => '1', 'view' => '0', 'action' => 'd', 'blockwhere[]' => 'all'];
    getRouteReply('root', 'POST', 'admin.php?name=blocks', $spec + ['title' => str_repeat('t', 70), 'expire' => '99999']);
    getRouteReply('root', 'POST', 'admin.php?name=blocks', ['title' => 'Bad file', 'bfile' => '../core/admin.php', 'content' => '', 'expire' => '0'] + $spec);
    $rssid = (int)$one('SELECT MAX(id) FROM '.$pre.'blocks') + 1;
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES ('.$rssid.', \'\', \'Feed\', \'feed text\', \'http://127.0.0.1:1/old.xml\', \'d\', 2, 1, 3600, 0, \'\', \'\', 0, NULL, \'d\', \'all\', \'\')');
    $rsedit = $page('root', 'admin.php?name=blocks&op=edit&id='.$rssid);
    $rssave = getRouteReply('root', 'POST', 'admin.php', ['name' => 'blocks', 'op' => 'editsave', 'token' => getRouteToken($rsedit, 'editsave'), 'bid' => (string)$rssid,
        'title' => 'Feed', 'url' => 'http://127.0.0.1:1/new.xml', 'refresh' => '3600', 'bpos' => 'd', 'status' => '1', 'view' => '0', 'action' => 'd', 'blockwhere[]' => 'all']);
    $out['spec'] = [(int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE title = \''.str_repeat('t', 60).'\''),
        (int)$one('SELECT DATEDIFF(expire, NOW()) FROM '.$pre.'blocks WHERE title = \''.str_repeat('t', 60).'\''),
        (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE title = \'Bad file\''), $rssave['code'], str_contains($rssave['body'], $word('_RSSFAIL')),
        (string)$one('SELECT CONCAT(url, \'|\', content) FROM '.$pre.'blocks WHERE id = '.$rssid), str_contains($addf, 'maxlength="60"') && str_contains($addf, 'max="3650"'),
        str_contains($page('root', 'admin.php?name=blocks&op=edit&id=90'), 'maxlength="60"'), str_contains($rssave['body'], 'value="http://127.0.0.1:1/new.xml"')];
    $attr = static fn(string $html, string $name): string => preg_match('#'.$name.'="([^"]*)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $screen = $page('root', 'admin.php?name=layout');
    $lay = ['token' => $attr($screen, 'data-sl-lay-token'), 'ed' => $attr($screen, 'data-sl-lay-ed'), 'rev' => $attr($screen, 'data-sl-lay-rev'),
        'live' => $attr($screen, 'data-sl-lay-live'), 'page' => '1'];
    $act = static function (string $op, array $pars) use (&$lay, $attr): string {
        $one = getRouteReply('root', 'POST', 'admin.php?name=layout&op='.$op, $pars + $lay);
        $lay['rev'] = $attr($one['body'], 'data-sl-lay-rev') ?: $lay['rev'];
        $lay['live'] = $attr($one['body'], 'data-sl-lay-live') ?: $lay['live'];
        $evs = json_decode($one['head']['hx-trigger'] ?? '{}', true) ?: [];
        return (string)($evs['sl-quick-note'] ?? ($evs['sl-layout-saved']['text'] ?? ''));
    };
    $sysdel = $act('act', ['act' => 'blk-del', 'id' => '80']);
    $act('act', ['act' => 'blk-add']);
    $empty = $act('act', ['act' => 'publish']);
    $rows = (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks');
    $act('save', ['sel' => 'blk:n1', 'field[content]' => 'built text', 'field[status]' => '1']);
    $act('act', ['act' => 'publish']);
    $out['builder'] = [str_contains($sysdel, 'User box'), str_contains($empty, explode('%s', $word('_LAYOUT_BLKBAD'))[1]) && str_contains($empty, $word('_BLOCKS_EMPTY')),
        $rows === (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks') - 1, (string)$one('SELECT CONCAT(bpos, \':\', status) FROM '.$pre.'blocks WHERE content = \'built text\''),
        array_map(static fn(string $v): int => (int)explode(':', $v)[1], explode(',', $zone('r'))) === range(1, count(explode(',', $zone('r'))))];
    $act('act', ['act' => 'blk-add']);
    $act('save', ['sel' => 'blk:n2', 'field[kind]' => 'rss', 'field[url]' => 'http://127.0.0.1:1/built.xml']);
    $feed = $act('act', ['act' => 'publish']);
    $out['builder'][] = str_contains($feed, $word('_RSSFAIL')) && (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE url LIKE \'%built.xml\'') === 0;
    $insp = $page('root', 'admin.php?name=layout&op=pick&sel=page:13&page=13');
    $home = $page('root', 'admin.php?name=layout&op=pick&sel=page:1&page=1');
    $out['columns'] = [str_contains($insp, 'name=node&amp;op=type&amp;type=docs'), str_contains($insp, 'field[side]'), str_contains($home, 'field[side]')];
    $pdo->exec('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param) VALUES'
        .' (70, \'\', \'Timed\', \'timed text\', \'\', \'l\', 8, 0, 0, 0, \'\', \'\', 0, NOW() + INTERVAL 40 DAY, \'d\', \'all\', \'\'),'
        .' (71, \'\', \'Plain\', \'plain text\', \'\', \'l\', 9, 0, 0, 0, \'\', \'\', 0, NULL, \'d\', \'all\', \'\')');
    $save = function (int $bid, array $set) use ($page): array {
        $pairs = getRouteInputs($page('root', 'admin.php?name=blocks&op=edit&id='.$bid), 'editsave');
        $rep = getRouteReply('root', 'POST', 'admin.php', array_replace(getRoutePairs($pairs), ['content' => 'kept text'], $set));
        return [in_array('expire', array_column($pairs, 0), true), $rep['code'], $rep['body']];
    };
    $till = $one('SELECT expire FROM '.$pre.'blocks WHERE id = 70');
    [$field, $code] = $save(70, ['title' => 'Timed anew', 'content' => 'timed text anew', 'bpos' => 'r']);
    $out['term'] = [$field, $code, (string)$one('SELECT CONCAT(title, \'|\', content, \'|\', bpos) FROM '.$pre.'blocks WHERE id = 70'),
        $till !== null && $one('SELECT expire FROM '.$pre.'blocks WHERE id = 70') === $till];
    [$field, $code] = $save(71, ['expire' => '0']);
    array_push($out['term'], $field, $code, $one('SELECT expire FROM '.$pre.'blocks WHERE id = 71'));
    $save(71, ['expire' => '5']);
    $out['term'][] = (int)$one('SELECT expire > NOW() + INTERVAL 4 DAY AND expire <= NOW() + INTERVAL 5 DAY FROM '.$pre.'blocks WHERE id = 71');
    $said = preg_match("#define\('_CERROR', *'([^']+)'\)#", (string)file_get_contents(BASE_DIR.'/lang/ru.php'), $hit) ? $hit[1] : '?';
    $bare = getRouteReply('root', 'POST', 'admin.php?name=blocks', ['op' => 'addsave', 'token' => getRouteToken($page('root', 'admin.php?name=blocks&op=add'), 'addsave'),
        'title' => '', 'content' => 'untitled text', 'bpos' => 'l', 'status' => '0', 'view' => '0', 'expire' => '0', 'action' => 'd']);
    [, $code, $body] = $save(70, ['title' => ' ']);
    $out['bare'] = [$bare['code'], str_contains($bare['body'], $said), str_contains($bare['body'], 'untitled text'),
        (int)$one('SELECT COUNT(*) FROM '.$pre.'blocks WHERE content = \'untitled text\''), $code, str_contains($body, $said),
        (string)$one('SELECT title FROM '.$pre.'blocks WHERE id = 70')];
    return $out;
}

# The publish run: the page layout with its addresses and three blocks, two on the right and one on the left
function addRoutePublishConf(PDO $pdo, string $work): void {
    $pre = RPREF.'_';
    setRouteFile($work.'/config/layout.php', getRoutePageLayout([]));
    $pdo->exec('INSERT INTO '.$pre.'routes (path, kind, oid, state) VALUES (\'about-us\', \'page\', 10, 1), (\'members\', \'page\', 11, 1), (\'hidden\', \'page\', 12, 1),'
        .' (\'docs-page\', \'page\', 13, 1), (\'news\', \'type\', 1, 1), (\'docs\', \'type\', 2, 1)');
    $pdo->exec('DELETE FROM '.$pre.'blocks');
    $st = $pdo->prepare('INSERT INTO '.$pre.'blocks (id, bkey, title, content, url, bpos, weight, status, refresh, time, lang, bfile, view, expire, action, which, param)'
        .' VALUES (?, \'\', ?, ?, \'\', ?, ?, 1, 0, 0, \'\', \'\', 0, NULL, \'d\', \'all\', \'\')');
    foreach ([[90, 'Right all', 'right text', 'r', 1], [91, 'Second', 'second text', 'r', 2], [92, 'Left one', 'left text', 'l', 1]] as $row) $st->execute($row);
}

# The child pubext publishes over a connection whose commit reports a failure: drop never commits, lost commits and reports one all the same; no panel code runs
function getRoutePublishData(): array {
    global $conf, $argv;
    $mode = (string)($argv[3] ?? '');
    $cdb = $conf['db'];
    $lost = new class($cdb['host'], $cdb['uname'], $cdb['pass'], $cdb['name'], $cdb['collate']) extends Database {
        public bool $keep = false;
        function setSqlCommit(): bool {
            if ($this->keep) parent::setSqlCommit();
            return false;
        }
    };
    $lost->keep = $mode === 'lost';
    $data = $conf['layout'];
    $data['pages'][10]['title'] = 'About '.$mode;
    $work = static function () use ($lost): array {
        if ($lost->getSqlQuery('UPDATE '.PREFIX_DB.'_blocks SET title = :title WHERE id = 90', ['title' => 'Unsure']) === false) throw new RuntimeException('probe');
        return [];
    };
    $res = Layout::setPublish($lost, $data, Layout::getLayoutHash($conf['layout']), [90], $work);
    $jour = getConfigJournal();
    return ['state' => $res['state'], 'why' => $jour['why'] ?? '', 'types' => $jour['types'] ?? null, 'marker' => is_file(BACKUP_DIR.'/config/marker.json'),
        'proof' => [$jour['proof']['kind'] ?? '', $jour['proof']['table'] ?? '', $jour['proof']['id'] ?? 0]];
}

# The child restext finishes the operation the child pubext left by its witness row in a process of its own, as the restore screen of the panel does
function getRouteRestoreData(): array {
    global $db;
    $done = setConfigRestore();
    $lay = (static fn(string $file): mixed => include $file)(CONFIG_DIR.'/layout.php');
    $row = $db->getSqlRow($db->getSqlQuery('SELECT title FROM '.PREFIX_DB.'_blocks WHERE id = 90'));
    return ['done' => $done, 'page' => $lay['layout']['pages'][10]['title'] ?? '', 'block' => (string)($row[0] ?? ''), 'marker' => is_file(BACKUP_DIR.'/config/marker.json')];
}

# The publication over real requests: the acts of the screen make the draft, another editor, a changed site and a changed block refuse it, then it goes live and comes back
function getRoutePublish(PDO $pdo, string $work): array {
    $pre = RPREF.'_';
    $file = $work.'/config/layout.php';
    $attr = static fn(string $html, string $name): string => preg_match('#'.$name.'="([^"]*)"#', $html, $hit) ? html_entity_decode($hit[1]) : '';
    $screen = getRouteReply('root', 'GET', 'admin.php?name=layout')['body'];
    [$tok, $ed, $rev, $live] = [$attr($screen, 'data-sl-lay-token'), $attr($screen, 'data-sl-lay-ed'), $attr($screen, 'data-sl-lay-rev'), $attr($screen, 'data-sl-lay-live')];
    $post = static function (string $op, array $pars, array $over = []) use (&$rev, $tok, $ed, $live, $attr): array {
        $send = array_replace($pars + ['token' => $tok, 'ed' => $ed, 'rev' => $rev, 'live' => $live, 'page' => '1'], $over);
        $one = getRouteReply('root', 'POST', 'admin.php?name=layout&op='.$op, $send);
        $rev = $attr($one['body'], 'data-sl-lay-rev') ?: $rev;
        $evs = json_decode($one['head']['hx-trigger'] ?? '{}', true) ?: [];
        return ['code' => $one['code'], 'text' => (string)($evs['sl-quick-note'] ?? ($evs['sl-layout-saved']['text'] ?? '')), 'body' => $one['body']];
    };
    $draft = static fn(): array => json_decode((string)file_get_contents($work.'/layout/draft.json'), true) ?: [];
    $trace = function () use ($pdo, $pre, $file, $work): array {
        $routes = $pdo->query('SELECT oid, path, state FROM '.$pre.'routes WHERE kind = \'page\' ORDER BY oid, path')->fetchAll(PDO::FETCH_NUM);
        $blocks = $pdo->query('SELECT id, title, bpos, weight, status FROM '.$pre.'blocks ORDER BY bpos, weight, id')->fetchAll(PDO::FETCH_NUM);
        return ['file' => sha1_file($file), 'routes' => array_map(static fn(array $v): string => implode(':', $v), $routes),
            'blocks' => array_map(static fn(array $v): string => implode(':', $v), $blocks), 'story' => array_map('basename', glob($work.'/layout/pub-*.json') ?: []),
            'marker' => is_file($work.'/backup/config/marker.json')];
    };
    $out = ['marks' => [$tok !== '', strlen($ed) === 12, strlen($rev) === 16, strlen($live) === 40]];
    $out['acts'] = [$post('act', ['act' => 'blk-del', 'id' => '91'])['code'], $post('save', ['sel' => 'blk:90', 'field[title]' => 'Right now'])['code'],
        $post('act', ['act' => 'blk-add'])['code'], $post('save', ['sel' => 'blk:n1', 'field[content]' => 'new text'])['code'],
        $post('act', ['act' => 'page-add'])['code'], $post('act', ['act' => 'page-del', 'id' => '12'])['code'],
        $post('save', ['sel' => 'page:10', 'field[addr]' => 'about-team'])['code']];
    $before = $trace();
    $pages = count($draft()['layout']['pages'] ?? []);
    $other = $post('act', ['act' => 'page-add'], ['ed' => 'otherone', 'rev' => 'stale']);
    $out['other'] = [$other['text'], count($draft()['layout']['pages'] ?? []) === $pages];
    $orig = (string)file_get_contents($file);
    $data = (static fn(string $one): mixed => include $one)($file);
    $data['layout']['pages'][1]['title'] = 'Changed elsewhere';
    setRouteFile($file, $data);
    $stale = $post('act', ['act' => 'publish']);
    file_put_contents($file, $orig);
    $out['stale'] = [$stale['text'], $trace() === $before];
    $pdo->exec('UPDATE '.$pre.'blocks SET title = \'Elsewhere\' WHERE id = 91');
    $moved = $post('act', ['act' => 'publish']);
    $pdo->exec('UPDATE '.$pre.'blocks SET title = \'Second\' WHERE id = 91');
    $out['moved'] = [$moved['text'], $trace() === $before, ($draft()['blocks'] ?? []) !== []];
    $done = $post('act', ['act' => 'publish']);
    $lay = (static fn(string $one): mixed => include $one)($file)['layout'];
    $dft = $draft();
    $story = (static fn(string $one): mixed => json_decode((string)file_get_contents($one), true))($work.'/layout/pub-1.json');
    $out['done'] = ['text' => $done['text'], 'trace' => $trace(), 'pages' => array_keys($lay['pages']), 'addr' => [$lay['pages'][10]['addr'], $lay['pages'][60]['addr'] ?? ''],
        'shipped' => $lay['shipped'], 'draft' => [$dft['blocks'], $dft['bwas'], $dft['undo']], 'story' => [$story['num'] ?? 0, $story['by'] ?? '', count($story['blocks'] ?? [])],
        'live' => str_contains($done['body'], 'sl-chip-success')];
    $out['visit'] = [];
    foreach (['about-us', 'about-team', 'hidden', (string)($lay['pages'][60]['addr'] ?? 'none')] as $path) {
        $one = getRouteReply('', 'GET', $path, [], [], false);
        $out['visit'][] = $one['code'].' '.str_replace('http://127.0.0.1:'.$GLOBALS['rport'], '~', $one['head']['location'] ?? '');
    }
    $list = getRouteReply('root', 'GET', 'admin.php?name=layout&op=story')['body'];
    $out['list'] = [substr_count($list, 'data-sl-lay-act="story-back"'), str_contains($list, 'Сейчас на сайте'), str_contains($list, 'root')];
    $post('act', ['act' => 'page-add']);
    $back = $post('act', ['act' => 'story-back', 'id' => '1']);
    $out['back'] = [$back['text'] !== '', str_contains($back['body'], 'sl-chip-success'), count($draft()['undo'] ?? [])];
    foreach (['drop', 'lost'] as $mode) {
        $pub = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' pubext '.$mode.' 2>&1'), true);
        $back = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($work).' restext 2>&1'), true);
        $out['unsure'][$mode] = [$pub, $back];
    }
    return $out;
}

# The type of the extension event for its own run: events, active, shown by its display mode, open to the public form of a member without moderation
function addRouteEventTypes(PDO $pdo, string $work): void {
    $pdo->exec('INSERT INTO '.RPREF.'_node_types (id, name, title, intro, ext, active, sort, version) VALUES (7, \'events\', \'Events\', \'\', \'event\', 1, 70, 1)');
    $data = require $work.'/config/node.php';
    $data['node']['types']['events'] = ['version' => 1, 'view' => ['mode' => 'event'], 'features' => getRouteFeatures(['submit'])];
    setRouteFile($work.'/config/node.php', $data);
    $data = require $work.'/config/uploads.php';
    $data['uploads']['events'] = $data['uploads']['all'];
    mkdir($work.'/uploads/node/events/thumb', 0777, true);
    setRouteFile($work.'/config/uploads.php', $data);
}

# The positions of the titles in one page, -1 for a title the page does not show
function getRouteSpots(string $html, array $titles): array {
    $out = [];
    foreach ($titles as $one) $out[$one] = preg_match('#<a href="[^"]*" title="'.preg_quote($one, '#').'">#', $html, $hit, PREG_OFFSET_CAPTURE) ? $hit[0][1] : -1;
    return $out;
}

# The events over real HTTP: the forms of the panel and of a member write the start, the end and the place, a refused input stores nothing and names its field
# The list shows the upcoming events nearest first and the archive the past ones newest first, with no sort of its own, and a past event keeps its page
function getRouteEvent(PDO $pdo): array {
    $pre = RPREF.'_';
    $count = fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$pre.'nodes WHERE tid = 7')->fetchColumn();
    $idof = fn(string $title): int => (int)$pdo->query('SELECT id FROM '.$pre.'nodes WHERE title = '.$pdo->quote($title))->fetchColumn();
    $row = fn(int $id): array => $pdo->query('SELECT starts, ends, place FROM '.$pre.'node_event WHERE nid = '.$id)->fetch(PDO::FETCH_ASSOC) ?: [];
    $day = fn(int $days, string $time = '12:00'): string => date('Y-m-d', strtotime($days.' days')).'T'.$time;
    $form = getRouteReply('root', 'GET', 'admin.php?name=node&op=add&type=events');
    $tok = getRouteToken($form['body'], 'add');
    $out = ['form' => [$form['code'], str_contains($form['body'], 'name="starts"'), str_contains($form['body'], 'name="ends"'), str_contains($form['body'], 'name="place"')]];
    $base = ['name' => 'node', 'op' => 'add', 'type' => 'events', 'token' => $tok, 'status' => '2', 'intro' => 'Intro', 'body' => 'Body'];
    $add = fn(string $title, string $from, string $till, string $place): array => getRouteReply('root', 'POST', 'admin.php', $base + ['title' => $title, 'starts' => $from,
        'ends' => $till, 'place' => $place]);
    $out['add'] = [];
    foreach ([['Later', $day(5), '', 'Hall'], ['Soon', $day(2, '19:30'), $day(2, '22:00'), ' Club '], ['Running', $day(-2), $day(2), 'Park'],
        ['Past', $day(-5), $day(-4), 'Old hall'], ['Old', $day(-9), '', '']] as [$title, $from, $till, $place]) $out['add'][] = $add($title, $from, $till, $place)['code'];
    $out['row'] = [$row($idof('Soon')), ['starts' => str_replace('T', ' ', $day(2, '19:30')).':00', 'ends' => str_replace('T', ' ', $day(2, '22:00')).':00', 'place' => 'Club'],
        array_key_exists('ends', $row($idof('Old'))) ? $row($idof('Old'))['ends'] : 'missing'];
    $was = $count();
    $back = $add('Backwards', $day(3, '20:00'), $day(3, '19:00'), '');
    $label = preg_match('#<label[^>]*for="f-ends"[^>]*>\s*([^<]+?)\s*<#', $form['body'], $hit) ? html_entity_decode($hit[1]) : '';
    $out['named'] = [$label !== '', str_contains(html_entity_decode($back['body']), '('.$label.')')];
    $out['bad'] = [$back['code'], $add('No start', '', '', '')['code'], $add('Bad date', '2030-02-30T10:00', '', '')['code'],
        $add('Long place', $day(3), '', str_repeat('x', 256))['code'], $add('Same end', $day(3, '20:00'), $day(3, '20:00'), '')['code'], $count() - $was];
    $titles = ['Running', 'Soon', 'Later', 'Past', 'Old'];
    $list = getRouteReply('', 'GET', 'index.php?name=events');
    $flat = (string)preg_replace('/\s+/', ' ', $list['body']);
    $out['list'] = [$list['code'], getRouteSpots($list['body'], $titles), substr_count($list['body'], 'class="sl-event-date"'),
        str_contains($flat, 'data-sl-toggle-control="sl-node-sort"'), str_contains($flat, 'archive=1'), str_contains($flat, 'bi-sort-down'), str_contains($flat, 'Club')];
    $arch = getRouteReply('', 'GET', 'index.php?name=events&archive=1');
    $out['archive'] = [$arch['code'], getRouteSpots($arch['body'], $titles), str_contains((string)preg_replace('/\s+/', ' ', $arch['body']), 'sl-is-active"><a class="sl-but"'),
        substr_count($arch['body'], 'bi-archive')];
    $out['refuse'] = [getRouteReply('', 'GET', 'index.php?name=events&order=title')['code'], getRouteReply('', 'GET', 'index.php?name=events&dir=asc')['code'],
        getRouteReply('', 'GET', 'index.php?name=events&archive=2')['code'], getRouteReply('', 'GET', 'index.php?name=news&archive=1')['code']];
    $past = getRouteReply('', 'GET', 'index.php?name=events&op=view&id='.$idof('Past'));
    $out['view'] = [$past['code'], str_contains($past['body'], 'Old hall'), str_contains($past['body'], 'class="sl-event-date"')];
    $sid = $idof('Soon');
    $page = getRouteReply('root', 'GET', 'admin.php?name=node&op=edit&id='.$sid.'&type=events');
    $post = ['name' => 'node', 'op' => 'edit', 'id' => (string)$sid, 'type' => 'events', 'token' => getRouteToken($page['body'], 'edit'), 'action' => 'save',
        'version' => getRouteField($page['body'], 'version'), 'title' => 'Soon', 'intro' => 'Intro', 'body' => 'Body', 'starts' => $day(2, '19:30'), 'ends' => '',
        'place' => 'Arena'];
    $save = getRouteReply('root', 'POST', 'admin.php', $post);
    $out['edit'] = [$page['code'], str_contains($page['body'], 'value="'.$day(2, '19:30').'"'), str_contains($page['body'], 'value="Club"'), $save['code'], $row($sid)];
    $user = getRouteReply('anna', 'GET', 'index.php?name=events&op=add');
    $utok = getRouteToken($user['body'], 'name="action"');
    $done = getRouteReply('anna', 'POST', 'index.php?name=events&op=add', ['title' => 'Member event', 'intro' => 'Intro', 'body' => 'Body', 'starts' => $day(4, '18:00'),
        'ends' => '', 'place' => 'Square', 'action' => 'submit', 'token' => $utok]);
    $out['member'] = [$user['code'], str_contains($user['body'], 'name="starts"'), $done['code'], $row($idof('Member event'))['place'] ?? ''];
    $out['ext'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($GLOBALS['rwork']).' eventext 2>&1'), true);
    return $out;
}

# The child eventext asks NodeEvent and the reader directly: the input, the settings, the scope and order by the list arguments, the end of the day and the list budget
function getRouteEventData(): array {
    global $db, $fld;
    require_once BASE_DIR.'/core/classes/node/ext/load.php';
    $guest = new NodeContext(0, [], 0, [], false, false, '127.0.0.1', '');
    $ext = getNodeExtension('event', $db, $guest);
    $type = (new NodeQuery($db, $guest, $fld))->getNodeType('events');
    $data = fn(array $one): array => getRouteCall(fn() => $ext->filterNodeData($type, $one + ['starts' => '2030-05-01 10:00:00', 'ends' => '', 'place' => '']));
    $out = ['input' => [
        'good' => $data(['ends' => '2030-05-01 12:00:00', 'place' => ' Hall ']),
        'open' => $data(['ends' => null]),
        'same' => $data(['ends' => '2030-05-01 10:00:00']),
        'early' => $data(['starts' => '0999-05-01 10:00:00']),
        'day' => $data(['starts' => '2030-02-30 10:00:00']),
        'text' => $data(['starts' => 'tomorrow']),
        'ctrl' => $data(['place' => "Hall\nB"]),
        'wide' => $data(['place' => str_repeat('я', 255)])['ok'],
        'long' => $data(['place' => str_repeat('я', 256)]),
        'extra' => getRouteCall(fn() => $ext->filterNodeData($type, ['starts' => '2030-05-01 10:00:00', 'ends' => '', 'place' => '', 'x' => 1])),
    ]];
    $reader = new NodeQuery($db, $guest, $fld);
    $set = $type->settings;
    $out['config'] = [getRouteCall(fn() => $ext->filterNodeConfig([], $set, [])), getRouteCall(fn() => $ext->filterNodeConfig(['x' => 1], $set, [])),
        getRouteCall(fn() => $reader->filterNodeSettings('event', ['view' => ['mode' => 'default'], 'features' => $set['features']], [])),
        getRouteCall(fn() => $reader->filterNodeSettings('', ['view' => ['mode' => 'event'], 'features' => $set['features']], [])),
        getRouteCall(fn() => $reader->filterNodeSettings('event', ['view' => ['mode' => 'event'], 'features' => $set['features']], []))['ok']];
    $out['scope'] = [$ext->getNodeScope($type, null), $ext->getNodeOrder($type, null), $ext->getNodeScope($type, ['archive' => false])['join'] !== '',
        $ext->getNodeOrder($type, ['archive' => false]), $ext->getNodeOrder($type, ['archive' => true]), getRouteCall(fn() => $ext->getNodeScope($type, ['archive' => 1])),
        getRouteCall(fn() => $ext->getNodeOrder($type, ['old' => true]))];
    $titles = function (bool $past) use ($db, $guest, $fld, $ext): array {
        $query = new NodeQuery($db, $guest, $fld);
        $query->setNodeType($query->getNodeType('events'))->setNodeExtension($ext)->setNodeArgs(['archive' => $past])->setNodePage(1, 10);
        return array_map(fn(Node $v): string => $v->title, $query->getNodeList());
    };
    $oid = (int)$db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_nodes WHERE title = \'Old\'')->fetchColumn();
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_event SET starts = GREATEST(DATE(NOW()), NOW() - INTERVAL 1 HOUR), ends = NULL WHERE nid = :id', ['id' => $oid]);
    $today = [in_array('Old', $titles(false), true), in_array('Old', $titles(true), true)];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_node_event SET starts = DATE(NOW()) - INTERVAL 1 SECOND, ends = NULL WHERE nid = :id', ['id' => $oid]);
    $out['day'] = [$today, [in_array('Old', $titles(false), true), in_array('Old', $titles(true), true)]];
    $query = new NodeQuery($db, $guest, $fld);
    $num = $db->qnum;
    $query->setNodeType($query->getNodeType('events'))->setNodeExtension($ext)->setNodeArgs(['archive' => false])->setNodePage(1, 10);
    $list = $query->getNodeList();
    $query->getNodeCount();
    $ext->getNodeData($type, $list, 'list');
    $out['budget'] = $db->qnum - $num;
    $news = new NodeQuery($db, $guest, $fld);
    $out['misuse'] = [
        getRouteCall(fn() => $news->setNodeType($news->getNodeType('news'))->setNodeArgs(['archive' => false])->getNodeCount()),
        getRouteCall(fn() => (new NodeQuery($db, $guest, $fld))->setNodeType($type)->setNodeExtension($ext)->setNodeArgs(['archive' => false])->setNodeOrder('title', 'asc')
            ->getNodeList()),
        getRouteCall(fn() => count((new NodeQuery($db, $guest, $fld))->setNodeType($type)->setNodeExtension($ext)->getNodeList())),
    ];
    return $out;
}

# The child favhold of the intact run holds the account of anna with one more favorite for two seconds, as a parallel request at the limit does before its commit
if (($argv[2] ?? '') === 'favhold') {
    $hpdo = getRoutePdo((string)($argv[3] ?? ''));
    $hpdo->beginTransaction();
    $hpdo->query('SELECT id FROM '.RPREF.'_users WHERE id = 2 FOR UPDATE');
    $hpdo->exec('INSERT INTO '.RPREF.'_favorites (uid, fid, modul, time) VALUES (2, 103, \'news\', NOW())');
    echo "held\n";
    sleep(2);
    $hpdo->commit();
    exit;
}

# The child mailhold of the email run holds a pending registration of race@probe.test for two seconds, as a parallel registration does before its commit
if (($argv[2] ?? '') === 'mailhold') {
    $hpdo = getRoutePdo((string)($argv[3] ?? ''));
    $hpdo->beginTransaction();
    $hpdo->exec('INSERT INTO '.RPREF.'_users_temp (name, email, password, regdate, code) VALUES (\'rival\', \'race@probe.test\', \'x\', NOW(), \'hold\')');
    echo "held\n";
    sleep(2);
    $hpdo->commit();
    exit;
}

$report = ['error' => '', 'clean' => false, 'runs' => []];
$rbase = '';
$rproc = null;
try {
    deleteRouteTree($rwork);
    foreach (['config', 'backup', 'cache', 'counter', 'logs', 'sitemap', 'captcha', 'uploads', 'layout'] as $rdir) mkdir($rwork.'/'.$rdir, 0777, true);
    [$rpdo, $rbase] = addRouteBase();
    addRouteRows($rpdo);
    $rport = getRoutePort();
    addRouteConfig($rwork, $rbase, $rport);
    addRouteFiles($rwork);
    if (($argv[2] ?? '') === 'sync') addRouteSyncTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'event' || ($argv[3] ?? '') === 'event') addRouteEventTypes($rpdo, $rwork);
    if (in_array($argv[2] ?? '', ['integ', 'guard', 'intact', 'secure'], true)) addRouteIntegTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'secure') addRouteSecureTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'tree') addRouteTreeTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'guard') addRouteGuardRows($rpdo, $rwork);
    if (($argv[2] ?? '') === 'modes' || ($argv[3] ?? '') === 'modes') addRouteModeTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'seo') addRouteSeoTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'head') addRouteHeadTypes($rpdo, $rwork);
    if (($argv[2] ?? '') === 'journal') addRouteJournalConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'secrets') addRouteSecretConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'forms') addRouteFormConf($rwork);
    if (($argv[2] ?? '') === 'refuse') addRouteRefuseConf($rwork);
    if (($argv[2] ?? '') === 'loose') addRouteLooseConf($rwork);
    if (($argv[2] ?? '') === 'address') addRouteAddressConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'parse') addRouteParseConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'build') addRouteBuildConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'move') addRouteMoveConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'router') addRouteApiConf($rwork);
    if (($argv[2] ?? '') === 'gate') addRouteGateConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'master') addRouteMasterConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'page') addRoutePageConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'blocks') addRouteBlockConf($rpdo, $rwork);
    if (($argv[2] ?? '') === 'publish') addRoutePublishConf($rpdo, $rwork);
    $rproc = addRouteServer($rwork, $rport);
    if (($argv[2] ?? '') === 'serve') {
        fwrite(STDERR, 'serving on '.$rport.' with '.$rbase."\n");
        while (!is_file($rwork.'/stop')) sleep(1);
        throw new RuntimeException('stopped');
    }
    if (($argv[2] ?? '') === 'support') {
        $report['runs']['support'] = getRouteSupport($rpdo);
    } elseif (($argv[2] ?? '') === 'sync') {
        $report['runs']['sync'] = getRouteSync($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'event') {
        $report['runs']['event'] = getRouteEvent($rpdo);
    } elseif (($argv[2] ?? '') === 'integ') {
        $report['runs']['integ'] = getRouteInteg($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'guard') {
        $report['runs']['guard'] = getRouteGuard($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'intact') {
        $report['runs']['intact'] = getRouteIntact($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'secure') {
        $report['runs']['secure'] = getRouteSecure($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'tree') {
        $report['runs']['tree'] = getRouteTree($rpdo);
    } elseif (($argv[2] ?? '') === 'modes') {
        $report['runs']['modes'] = getRouteModes($rpdo) + ['looks' => getRouteLooks(), 'live' => getRouteLive()];
    } elseif (($argv[2] ?? '') === 'seo') {
        $report['runs']['seo'] = getRouteSeo($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'head') {
        $report['runs']['head'] = ['bar' => getRouteHeadBar($rpdo, $rwork)] + getRouteHead() + ['hint' => getRouteHint($rpdo)];
    } elseif (($argv[2] ?? '') === 'quick') {
        $report['runs']['quick'] = getRouteQuick($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'journal') {
        $report['runs']['journal'] = getRouteJournal($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'secrets') {
        $report['runs']['secrets'] = getRouteSecrets($rwork);
    } elseif (($argv[2] ?? '') === 'forms') {
        $report['runs']['forms'] = getRouteForms($rwork);
    } elseif (($argv[2] ?? '') === 'address') {
        $report['runs']['address'] = getRouteWriters($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'parse') {
        $report['runs']['parse'] = getRouteParse();
    } elseif (($argv[2] ?? '') === 'build') {
        $report['runs']['build'] = getRouteBuild($rwork);
    } elseif (($argv[2] ?? '') === 'entry') {
        $report['runs']['entry'] = getRouteEntry($rwork);
    } elseif (($argv[2] ?? '') === 'gate') {
        $report['runs']['gate'] = getRouteGate($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'router') {
        $report['runs']['router'] = getRouteApi($rwork);
    } elseif (($argv[2] ?? '') === 'master') {
        $report['runs']['master'] = getRouteMaster($rpdo, $rwork);
        addRouteMasterRows($rpdo);
        $report['runs']['jobs'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($rwork).' masterext 2>&1'), true);
    } elseif (($argv[2] ?? '') === 'move') {
        $report['runs']['move'] = getRouteMove($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'page') {
        $report['runs']['page'] = getRoutePage($rwork);
    } elseif (($argv[2] ?? '') === 'blocks') {
        $report['runs']['blocks'] = getRouteBlocks($rpdo);
    } elseif (($argv[2] ?? '') === 'publish') {
        $report['runs']['publish'] = getRoutePublish($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'time') {
        $report['runs']['time'] = getRouteTime($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'null') {
        $report['runs']['null'] = getRouteNull($rpdo);
    } elseif (($argv[2] ?? '') === 'mailing') {
        $report['runs']['mailing'] = getRouteMailing($rpdo);
    } elseif (($argv[2] ?? '') === 'email') {
        $report['runs']['email'] = getRouteEmail($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'files') {
        $report['runs']['files'] = getRouteFiles($rpdo) + getRouteAccount($rpdo) + getRouteComment($rpdo) + getRouteUnused($rpdo);
    } elseif (($argv[2] ?? '') === 'forum') {
        $report['runs']['forum'] = getRouteForum($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'profile') {
        $report['runs']['profile'] = getRouteProfile($rpdo);
    } elseif (($argv[2] ?? '') === 'leave') {
        $report['runs']['leave'] = getRouteLeave($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'refuse') {
        $report['runs']['refuse'] = getRouteRefuse($rpdo, $rwork);
    } elseif (($argv[2] ?? '') === 'loose') {
        $report['runs']['loose'] = getRouteLoose($rpdo, $rwork);
    } else {
        $report['runs']['lists'] = getRouteLists($rpdo);
        $report['runs']['view'] = getRouteViewRuns($rpdo);
        $report['runs']['data'] = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($rwork).' view 2>&1'), true);
        $report['runs']['attach'] = getRouteAttach();
        $report['runs']['assets'] = getRouteAssets($rpdo);
        $report['runs']['reports'] = getRouteReports($rpdo);
        $report['runs']['form'] = getRouteForm($rpdo);
        $report['runs']['admin'] = getRouteAdmin($rpdo);
        $report['runs']['types'] = getRouteTypes($rpdo, $rwork);
        $report['runs']['hold'] = getRouteHold($rwork);
    }
    $report['logs'] = [];
    foreach (['error_php.log', 'error_sql.log'] as $rone) {
        $rfile = $rwork.'/logs/'.$rone;
        $report['logs'][$rone] = is_file($rfile) ? array_slice(file($rfile, FILE_IGNORE_NEW_LINES) ?: [], 0, 5) : [];
    }
} catch (Throwable $err) {
    $report['error'] = get_class($err).': '.$err->getMessage().' @'.basename($err->getFile()).':'.$err->getLine();
}
if (is_resource($rproc)) {
    proc_terminate($rproc);
    proc_close($rproc);
}
$report['clean'] = deleteRouteBase($rbase);
echo json_encode($report, JSON_INVALID_UTF8_SUBSTITUTE);
