<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

# CLI probe for the statistics, comment and GeoIP contract tests
# It boots the real core like index.php, one scenario per process, with LOGS_DIR and COUNTER_DIR redirected to scratch
$probework = (string)($argv[2] ?? '');
require_once __DIR__.'/probe_boot.php';
# The moderator half of the comment class needs a signed-in administrator, and isAdmin() memoizes its verdict on the first call the boot itself makes
# So the session is opened and filled here, before core/security.php reads it: the boot then skips its own session_start() and finds the administrator already there
if (in_array($argv[1] ?? '', ['commentstage', 'commentsweep', 'commentthread', 'listparity'], true)) {
    $acon = (require BASE_DIR.'/config/db.php')['db'];
    $akey = (string)((require BASE_DIR.'/config/global.php')['admin_c'] ?? 'panel');
    $apdo = new PDO('mysql:host='.$acon['host'].';dbname='.$acon['name'].';charset=utf8mb4', $acon['uname'], $acon['pass']);
    $arow = $apdo->query('SELECT id, name, password, ip FROM '.$acon['prefix'].'_admins WHERE super = 1 AND ip != \'\' ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($arow) {
        $_SERVER['REMOTE_ADDR'] = (string)$arow['ip'];
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION[$akey] = base64_encode($arow['id'].':'.$arow['name'].':'.$arow['password']);
        $_SESSION[$akey.'-time'] = time();
    }
    $apdo = null;
}
# The feed page stores what it fetched in the data cache, which for this probe lives in scratch and never in the cache of the stand
if (($argv[1] ?? '') === 'rssview') define('CACHE_DIR', $probework.'/cache');
require_once BASE_DIR.'/core/system.php';

# Build one signed stats cookie value from raw fields using the real purpose-scoped secret
function getProbeCookie(array $part): string {
    $body = implode('|', $part);
    return rtrim(strtr(base64_encode($body.'|'.hash_hmac('sha256', $body, getSecret('stats'))), '+/', '-_'), '=');
}

# Report the scratch counter state after one statistics hit so the test can assert files instead of return values
function getProbeCounter(): array {
    $read = static fn(string $file): string => is_file(COUNTER_DIR.'/'.$file) ? (string)file_get_contents(COUNTER_DIR.'/'.$file) : '';
    $arch = glob(COUNTER_DIR.'/statistic/statistic_*.log') ?: [];
    return [
        'stat' => trim($read('statistic.log')),
        'ips' => $read('ips.log'),
        'users' => $read('user.log'),
        'days' => $read('days.log'),
        'arch' => array_map('basename', $arch),
        'log' => is_file(LOGS_DIR.'/error_file.log') ? (string)file_get_contents(LOGS_DIR.'/error_file.log') : '',
    ];
}

# Report how the comment trust boundary resolves a target while the request carries hostile cid and mod values
function getProbeComment(): array {
    global $db, $com;
    $_GET = ['id' => '1', 'cid' => '2', 'mod' => 'gallery'];
    $_POST = ['cid' => '2', 'mod' => 'account'];
    $_REQUEST = $_GET + $_POST;
    $pick = static function(string $tab, string $where) use ($db): array {
        $row = $db->getSqlRow($db->getSqlQuery('SELECT id, acomm FROM '.PREFIX_DB.'_'.$tab.' WHERE '.$where.' ORDER BY id DESC LIMIT 1'));
        return $row ? ['id' => intval($row['id']), 'acomm' => intval($row['acomm'])] : [];
    };
    $seen = 'modul = \'\' AND time <= NOW() AND (enddate >= NOW() AND status = \'0\' OR status = \'1\')';
    $db->setSqlBegin();
    $open = $pick('voting', 'acomm != 0 AND '.$seen);
    $sql = 'SELECT id FROM '.PREFIX_DB.'_voting WHERE id != :id AND '.$seen.' ORDER BY id DESC LIMIT 2';
    $rows = $open ? ($db->getSqlRows($db->getSqlQuery($sql, ['id' => $open['id']])) ?: []) : [];
    $sql = 'UPDATE '.PREFIX_DB.'_voting SET acomm = 1, status = 0, enddate = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = :id';
    if (isset($rows[0])) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 0 WHERE id = :id', ['id' => intval($rows[0]['id'])]);
    if (isset($rows[1])) $db->getSqlQuery($sql, ['id' => intval($rows[1]['id'])]);
    $off = $pick('voting', 'acomm = 0 AND '.$seen);
    $hide = $pick('voting', 'acomm != 0 AND modul = \'\' AND NOT ('.$seen.')');
    $out = [
        'open' => $open ? [$open['acomm'], $com->getTargetMode('voting', $open['id'])->value] : [],
        'off' => $off ? [0, $com->getTargetMode('voting', $off['id'])->value] : [],
        'hide' => $hide ? [0, $com->getTargetMode('voting', $hide['id'])->value] : [],
        'missing' => $com->getTargetMode('voting', 999999999)->value,
        'zero' => $open ? $com->getTargetMode('voting', 0)->value : 0,
    ];
    $out['unknown'] = [];
    foreach (['gallery', 'account', 'members', 'multimedia', 'forum', '', 'voting_', 'voting; DROP'] as $mod) {
        $out['unknown'][$mod] = $open ? $com->getTargetMode($mod, $open['id'])->value : -1;
    }
    $db->setSqlRollback();
    return $out;
}

# Report whether the read methods of the Comment class answer exactly what the queries they replace answer, against the live rows of this installation
# The legacy queries know no read rights, so the comparison leaves out comments on Node types: samples come from other targets and wide lists drop those modules
function getProbeCommentRead(): array {
    global $db, $com, $conf;
    $sort = !empty($conf['comments']['sort']) ? 'ASC' : 'DESC';
    $lnum = getPageRows($conf['comments']);
    $anum = max(1, intval($conf['pager']['arows'] ?? 50));
    $out = ['wired' => ($com instanceof Comment)];
    $bare = 'modul NOT IN (SELECT name FROM '.PREFIX_DB.'_node_types)';
    $free = 'uid NOT IN (SELECT uid FROM '.PREFIX_DB.'_comment WHERE modul IN (SELECT name FROM '.PREFIX_DB.'_node_types))';
    $sql = 'SELECT modul, cid, COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE status = 1 AND '.$bare.' GROUP BY modul, cid ORDER BY num DESC LIMIT 1';
    $top = $db->getSqlRow($db->getSqlQuery($sql));
    $mod = $top ? (string)$top['modul'] : '';
    $cid = $top ? intval($top['cid']) : 0;
    $out['target'] = [$mod, $cid];
    if ($mod === '') return $out;
    $pars = ['cid' => $cid, 'mod' => $mod, 'status' => 0];
    $cnt = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(cid) AS num FROM '.PREFIX_DB.'_comment WHERE cid = :cid AND modul = :mod AND status != :status', $pars));
    $tot = intval($cnt['num']);
    $out['count'] = [$tot, intval($db->getSqlRow($db->getSqlQuery(
        'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE cid = :cid AND modul = :mod AND status = 1 AND deleted IS NULL',
        ['cid' => $cid, 'mod' => $mod]
    ))['num'])];
    $pgs = (int)ceil($tot / $lnum);
    $out['list'] = [];
    foreach (array_unique([1, $pgs]) as $page) {
        $off = ($page - 1) * $lnum;
        $sql = 'SELECT id, cid, modul, time, uid, name, ip, body, status FROM '.PREFIX_DB.'_comment WHERE cid = :cid AND modul = :mod AND status != :status'
            .' ORDER BY time '.$sort.' LIMIT '.$off.', '.$lnum;
        $was = [];
        foreach ($db->getSqlRows($db->getSqlQuery($sql, $pars)) ?: [] as $one) $was[] = intval($one['id']);
        $now = $com->getList($mod, $cid, $page);
        $first = ($sort === 'ASC') ? $off + 1 : (($tot > $off) ? $tot - $off : $tot);
        $out['list'][] = [$was, array_column($now['rows'], 'id'), [$off, $pgs, $first], [$now['offset'], $now['pages'], $now['first']]];
    }
    $sql = 'SELECT uid FROM '.PREFIX_DB.'_comment WHERE uid IN (SELECT id FROM '.PREFIX_DB.'_users) AND status = 1 AND '.$free.' GROUP BY uid ORDER BY COUNT(*) DESC LIMIT 1';
    $urow = $db->getSqlRow($db->getSqlQuery($sql));
    $uid = $urow ? intval($urow['uid']) : 0;
    $out['author'] = [];
    if ($uid) {
        $sql = 'SELECT u.id, u.name, u.rank, u.points, g.name AS gnam, g.rank AS grnk, g.color AS gclr FROM '.PREFIX_DB.'_users AS u'
            .' LEFT JOIN '.PREFIX_DB.'_groups AS g ON ((g.extra = 1 AND u.grp = g.id) OR (g.extra != 1 AND u.points >= g.points))'
            .' WHERE u.id IN (:uid) ORDER BY g.extra ASC, g.points ASC';
        $was = [];
        foreach ($db->getSqlRows($db->getSqlQuery($sql, ['uid' => $uid])) ?: [] as $one) {
            $was = [(string)$one['name'], (string)$one['rank'], intval($one['points'])];
            $was = array_merge($was, [(string)($one['gnam'] ?? ''), (string)($one['grnk'] ?? ''), (string)($one['gclr'] ?? '')]);
        }
        $urow = $db->getSqlRow($db->getSqlQuery('SELECT modul, cid, time FROM '.PREFIX_DB.'_comment WHERE uid = :uid AND status = 1 ORDER BY id DESC LIMIT 1', ['uid' => $uid]));
        $sql = 'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE modul = :mod AND cid = :cid AND status != 0 AND time '.(($sort === 'ASC') ? '<' : '>').' :time';
        $pos = intval($db->getSqlRow($db->getSqlQuery($sql, ['mod' => $urow['modul'], 'cid' => $urow['cid'], 'time' => $urow['time']]))['num']);
        $now = $com->getList((string)$urow['modul'], intval($urow['cid']), intdiv($pos, $lnum) + 1);
        $has = [];
        foreach ($now['rows'] as $one) {
            if ($one['uid'] !== $uid || !$one['user']) continue;
            $has = [$one['user']['name'], $one['user']['rank'], $one['user']['points']];
            $has = array_merge($has, [$one['user']['gname'], $one['user']['grank'], $one['user']['gcolor']]);
        }
        $out['author'] = [$was, $has];
    }
    $sql = 'SELECT id, cid, modul, body, time FROM '.PREFIX_DB.'_comment WHERE uid = :uid AND status != \'0\' ORDER BY id DESC LIMIT 0,25';
    $was = [];
    foreach ($db->getSqlRows($db->getSqlQuery($sql, ['uid' => $uid])) ?: [] as $one) $was[] = intval($one['id']);
    $out['feed'] = [$was, array_column($com->getUserList($uid, 25), 'id')];
    $was = [];
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT DISTINCT modul FROM '.PREFIX_DB.'_comment WHERE '.$bare.' ORDER BY modul ASC')) ?: [] as $one) {
        if ($one['modul'] !== '') $was[] = (string)$one['modul'];
    }
    $out['mods'] = [$was, $com->getModuleList()];
    $join = PREFIX_DB.'_comment AS s LEFT JOIN '.PREFIX_DB.'_users AS u ON (s.uid = u.id) ';
    $sel = 'SELECT s.id, s.cid, s.modul, s.time, s.uid, s.name, s.ip, s.body, s.status, u.name AS unam FROM '.$join;
    $eid = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_comment WHERE deleted IS NULL ORDER BY id DESC LIMIT 1'));
    $eid = $eid ? intval($eid['id']) : 0;
    $one = $db->getSqlRow($db->getSqlQuery($sel.'WHERE s.id = :id', ['id' => $eid]));
    $now = $com->getComment($eid);
    $out['single'] = [
        [intval($one['id']), (string)$one['modul'], intval($one['cid']), (string)$one['body'], intval($one['status']), (string)($one['unam'] ?? '')],
        [$now['id'] ?? 0, $now['modul'] ?? '', $now['cid'] ?? 0, $now['body'] ?? '', $now['status'] ?? -1, $now['nick'] ?? ''],
    ];
    $out['missing'] = $com->getComment(999999999);
    $aord = !empty($conf['comments']['sort']) ? 'ASC' : 'DESC';
    $out['admin'] = [];
    $cases = [
        ['status != :status', ['status' => 0], CommentStatus::Published, '', 2, ''],
        ['status = :status', ['status' => 0], CommentStatus::Pending, '', 2, ''],
        ['status != :status AND s.modul LIKE :find', ['status' => 0, 'find' => '%voting%'], CommentStatus::Published, '', 4, 'voting'],
        ['status != :status AND (s.name LIKE :fnam OR u.name LIKE :fusr)', ['status' => 0, 'fnam' => '%a%', 'fusr' => '%a%'], CommentStatus::Published, '', 3, 'a'],
        ['status != :status AND s.modul = :mod', ['status' => 0, 'mod' => $mod], CommentStatus::Published, $mod, 2, ''],
    ];
    foreach ($cases as $case) {
        [$where, $args, $stat, $amod, $find, $term] = $case;
        $where .= ' AND s.'.$bare;
        $cnt = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) AS num FROM '.$join.'WHERE s.deleted IS NULL AND '.$where, $args));
        $was = [];
        $list = $db->getSqlRows($db->getSqlQuery($sel.'WHERE s.deleted IS NULL AND '.$where.' ORDER BY s.time '.$aord.' LIMIT 0, '.$anum, $args)) ?: [];
        foreach ($list as $one) $was[] = intval($one['id']);
        $now = $com->getAdminList($stat, $amod, $find, $term, 1);
        $out['admin'][] = [$was, array_column($now['rows'], 'id'), intval($cnt['num']), $now['total']];
    }
    return $out;
}

# Report what the write path of the Comment class stores, counts and awards for every comment target, inside a transaction that is always rolled back
# The registered run needs an account whose stored hash is_user() accepts, because the moderation state, the counter and the points event of a published add all depend on it
function getProbeCommentWrite(bool $guest): array {
    global $db, $com, $conf, $user;
    $map = ['account' => '_users', 'voting' => '_voting'];
    $gain = (($conf['update']['points'] ?? '') === '8.0.0' && $conf['points']['active'] === '1') ? intval($conf['points']['actions']['comment']['points']) : 0;
    $out = ['guest' => $guest, 'user' => true, 'rows' => [], 'refuse' => [], 'clean' => false];
    $uid = 0;
    if (!$guest) {
        $sql = 'SELECT id, name, password FROM '.PREFIX_DB.'_users WHERE access = 0 AND password != \'\' AND name REGEXP \'^[A-Za-z0-9_.-]+$\' ORDER BY id ASC LIMIT 1';
        $one = $db->getSqlRow($db->getSqlQuery($sql));
        if (!$one) return ['guest' => $guest, 'user' => false, 'rows' => [], 'refuse' => [], 'clean' => true];
        $uid = intval($one['id']);
        $user = [(string)$one['id'], (string)$one['name'], getUserToken((string)$one['password'])];
    }
    $out['uid'] = [$uid, is_user() ? $uid : 0];
    $ip = getIp();
    $stamp = $db->getSqlRow($db->getSqlQuery('SELECT NOW() AS now'));
    $out['skew'] = strtotime((string)$stamp['now']) - time();
    $was = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment'));
    $db->setSqlBegin();
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $ip]);
    $open = 0;
    foreach ($map as $mod => $tab) {
        $tid = 0;
        foreach ($db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.$tab.' ORDER BY id DESC LIMIT 25')) ?: [] as $one) {
            if ($mod !== 'account') $db->getSqlQuery('UPDATE '.PREFIX_DB.$tab.' SET acomm = 2 WHERE id = :id', ['id' => intval($one['id'])]);
            if ($com->getTargetMode($mod, intval($one['id'])) === CommentMode::Open) {
                $tid = intval($one['id']);
                break;
            }
        }
        if (!$tid) {
            $out['rows'][$mod] = ['target' => 0];
            continue;
        }
        if ($mod === 'voting') $open = $tid;
        $cnt = ($mod === 'account') ? ['comments' => 0] : $db->getSqlRow($db->getSqlQuery('SELECT comments FROM '.PREFIX_DB.$tab.' WHERE id = :id', ['id' => $tid]));
        $pnt = $uid ? $db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid])) : [];
        $new = $com->addComment($mod, $tid, 'probe body for '.$mod, 'Probe');
        setDeferredTasks();
        $row = $new['id'] ? $db->getSqlRow($db->getSqlQuery('SELECT cid, modul, uid, name, ip, body, status FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $new['id']])) : [];
        $cnn = ($mod === 'account') ? ['comments' => 0] : $db->getSqlRow($db->getSqlQuery('SELECT comments FROM '.PREFIX_DB.$tab.' WHERE id = :id', ['id' => $tid]));
        $pnn = $uid ? $db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid])) : [];
        $out['rows'][$mod] = [
            'target' => $tid,
            'error' => $new['error'],
            'stored' => $row ? [intval($row['cid']), (string)$row['modul'], intval($row['uid']), (string)$row['ip'], intval($row['status'])] : [],
            'want' => [$tid, $mod, $uid, $ip, $guest ? 0 : 1],
            'delta' => [intval($cnn['comments']) - intval($cnt['comments']), intval($pnn['points'] ?? 0) - intval($pnt['points'] ?? 0)],
            'wantdelta' => [($guest || $mod === 'account') ? 0 : 1, $uid ? $gain : 0],
        ];
        if ($new['id']) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = :id', ['id' => $new['id']]);
    }
    $out['edit'] = [];
    if ($open) {
        $new = $com->addComment('voting', $open, 'probe body for the edit window', 'Probe');
        $eid = intval($new['id']);
        $out['edit']['skewed'] = $eid ? getProbeEdit($com, $eid, 'probe body edited')['allow'] : null;
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = :time WHERE id = :id', ['time' => date('Y-m-d H:i:s'), 'id' => $eid]);
        $edit = getProbeEdit($com, $eid, 'probe body edited');
        $row = $db->getSqlRow($db->getSqlQuery('SELECT body FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $eid]));
        $out['edit']['fresh'] = [$edit['allow'], $edit['saved'], $edit['mod'], $edit['body'], (string)($row['body'] ?? '')];
        $past = date('Y-m-d H:i:s', time() - intval($conf['comments']['edit']) - 60);
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = :time WHERE id = :id', ['time' => $past, 'id' => $eid]);
        $out['edit']['stale'] = getProbeEdit($com, $eid, 'probe body edited again')['allow'];
        $out['edit']['status'] = $com->setStatus($eid, true);
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = :id', ['id' => $eid]);
    }
    if ($open) {
        $off = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE id != :id AND modul = \'\' ORDER BY id DESC LIMIT 1', ['id' => $open]));
        if ($off) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 0 WHERE id = :id', ['id' => intval($off['id'])]);
        $out['refuse'] = [
            'empty' => [$com->addComment('voting', $open, '', 'Probe')['error'], _CERROR1],
            'long' => [$com->addComment('voting', $open, str_repeat('a', intval($conf['comments']['letter']) + 1), 'Probe')['error'], _CERROR2],
            'unknown' => [$com->addComment('gallery', $open, 'probe body', 'Probe')['error'], _ERROR],
            'missing' => [$com->addComment('voting', 999999999, 'probe body', 'Probe')['error'], _ERROR],
            'off' => [$off ? $com->addComment('voting', intval($off['id']), 'probe body', 'Probe')['error'] : _ERROR, _ERROR],
            'noname' => [$guest ? $com->addComment('voting', $open, 'probe body', '')['error'] : _CERROR3, _CERROR3],
        ];
        $mark = $com->addComment('voting', $open, 'probe body for the flood window', 'Probe');
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = :now WHERE id = :id', ['now' => date('Y-m-d H:i:s'), 'id' => intval($mark['id'])]);
        $out['refuse']['flood'] = [$com->addComment('voting', $open, 'probe body again', 'Probe')['error'], sprintf(_CERROR5, $conf['comments']['send'])];
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $ip]);
        $word = trim(explode(',', (string)$conf['censor_l'])[0]);
        $text = '[usehtml]<b>x</b>[/usehtml] '.$word.' cost $5 back\\slash <i>kept</i>';
        $new = $com->addComment('voting', $open, $text, 'Probe');
        $row = $new['id'] ? $db->getSqlRow($db->getSqlQuery('SELECT body FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $new['id']])) : [];
        $out['norm'] = [$new['error'], (string)($row['body'] ?? ''), $word, (bool)$conf['censor'], (string)$conf['censor_r']];
    }
    $db->setSqlRollback();
    $now = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment'));
    $out['clean'] = (intval($was['num']) === intval($now['num']));
    return $out;
}

# Report the two rules every forum handler takes its right from: the stored place of a post and the one right over it
# The place is compared with the columns of live rows, and the right is asked as a guest and then as a signed-in account; nothing is written
function getProbeForumRight(): array {
    global $db, $user, $conf;
    $out = ['reply' => [], 'topic' => [], 'missing' => getForumPlace(999999999), 'guest' => [], 'cats' => [], 'user' => [], 'signed' => false];
    $sql = 'SELECT f.id, f.cid, f.uid, f.pid, t.status AS tstat FROM '.PREFIX_DB.'_forum AS f JOIN '.PREFIX_DB.'_forum AS t ON t.id = f.pid'
        .' WHERE f.pid > 0 ORDER BY f.id DESC LIMIT 1';
    $rep = $db->getSqlRow($db->getSqlQuery($sql));
    if ($rep) {
        $want = ['cid' => intval($rep['cid']), 'topic' => intval($rep['pid']), 'uid' => intval($rep['uid']), 'status' => intval($rep['tstat'])];
        $out['reply'] = [getForumPlace(intval($rep['id'])), $want];
    }
    $top = $db->getSqlRow($db->getSqlQuery('SELECT id, cid, uid, status FROM '.PREFIX_DB.'_forum WHERE pid = 0 ORDER BY id DESC LIMIT 1'));
    if ($top) {
        $want = ['cid' => intval($top['cid']), 'topic' => intval($top['id']), 'uid' => intval($top['uid']), 'status' => intval($top['status'])];
        $out['topic'] = [getForumPlace(intval($top['id'])), $want];
    }
    $out['guest'] = [
        'moder' => checkForumRight(true, false, 0, 0),
        'anon' => checkForumRight(false, true, 0, 3),
        'author' => checkForumRight(false, true, 1, 3),
    ];
    $open = static fn(string $ids): bool => $ids !== '' && intval(explode('|', $ids)[0]) <= 0 && empty(explode('|', $ids)[1] ?? '');
    $live = !empty($conf['modules']['forum']['active']) && intval($conf['modules']['forum']['view'] ?? 0) === 0;
    $want = [];
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT id, pview, pread FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\'')) ?: [] as $row) {
        if ($live && intval($row['id']) !== intval($conf['forum']['recycle'] ?? 0) && $open((string)$row['pview']) && $open((string)$row['pread'])) $want[] = intval($row['id']);
    }
    $seen = [];
    $res = getForumTopics('cid, status', '', 1000);
    while ($res && ($row = $db->getSqlRow($res))) $seen[] = [intval($row['cid']), intval($row['status'])];
    $cats = getForumCats();
    sort($cats);
    sort($want);
    $out['cats'] = ['have' => $cats, 'want' => $want, 'all' => intval($db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\''))[0]),
        'stray' => array_values(array_filter($seen, static fn(array $v): bool => !in_array($v[0], $want, true) || $v[1] <= 1))];
    $sql = 'SELECT id, name, password FROM '.PREFIX_DB.'_users WHERE access = 0 AND password != \'\' AND name REGEXP \'^[A-Za-z0-9_.-]+$\' ORDER BY id ASC LIMIT 1';
    $one = $db->getSqlRow($db->getSqlQuery($sql));
    if (!$one) return $out;
    $uid = intval($one['id']);
    $user = [(string)$one['id'], (string)$one['name'], getUserToken((string)$one['password'])];
    $out['signed'] = is_user() && intval($user[0]) === $uid;
    $out['user'] = [
        'own' => checkForumRight(false, true, $uid, 3),
        'closed' => checkForumRight(false, true, $uid, 2),
        'other' => checkForumRight(false, true, $uid + 1, 3),
        'noright' => checkForumRight(false, false, $uid, 3),
        'nobody' => checkForumRight(false, true, 0, 3),
        'delete' => checkForumRight(false, true, $uid),
        'moder' => checkForumRight(true, false, $uid + 1, 0),
    ];
    return $out;
}

# Report what stage 2 promises about a comment write: one rule set, a stable sort, a conditional state change, a soft delete and a stored format
# The run signs in as the administrator whose stored address this process reports, because the moderator half of the class cannot be reached otherwise from a CLI probe
# The flood window is measured against the stored time with the clock of PHP, so the marker is written from the clock of PHP too
# A stand whose database clock differs from its PHP clock would otherwise never let the window fire, and the rule would go untested rather than proven
function getProbeCommentStage2(): array {
    global $db, $com, $conf, $user;
    $out = ['admin' => isAdmin(true), 'moder' => (bool)is_moder('voting'), 'clean' => false];
    if (!$out['admin']) return $out;
    $sql = 'SELECT id, name, password FROM '.PREFIX_DB.'_users WHERE access = 0 AND password != \'\' AND name REGEXP \'^[A-Za-z0-9_.-]+$\' ORDER BY id ASC LIMIT 1';
    $one = $db->getSqlRow($db->getSqlQuery($sql));
    $uid = $one ? intval($one['id']) : 0;
    if ($one) $user = [(string)$one['id'], (string)$one['name'], getUserToken((string)$one['password'])];
    $out['user'] = [$uid, is_user() ? $uid : 0];
    $gain = (($conf['update']['points'] ?? '') === '8.0.0' && $conf['points']['active'] === '1') ? intval($conf['points']['actions']['comment']['points']) : 0;
    $long = intval($conf['comments']['letter']);
    $word = str_repeat('a', $long + 1);
    $out['rules'] = [
        'longest' => $com->checkRules('voting', $word.' tail', 'Probe', '', false),
        'last' => $com->checkRules('voting', 'tail '.$word, 'Probe', '', false),
        'chars' => $com->checkRules('voting', str_repeat('я', $long), 'Probe', '', false),
        'bytes' => strlen(str_repeat('я', $long)),
        'limit' => $long,
        'empty' => $com->checkRules('voting', '', 'Probe', '', false),
    ];
    $all = getProbeCommentCount();
    $db->setSqlBegin();
    $addr = getIp();
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
    $tid = 0;
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE modul = \'\' ORDER BY id DESC LIMIT 25')) ?: [] as $row) {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 2 WHERE id = :id', ['id' => intval($row['id'])]);
        if ($com->getTargetMode('voting', intval($row['id'])) === CommentMode::Open) {
            $tid = intval($row['id']);
            break;
        }
    }
    if (!$tid) {
        $db->setSqlRollback();
        return $out + ['target' => 0];
    }
    $read = static function () use ($db, $tid, $uid): array {
        $cnt = $db->getSqlRow($db->getSqlQuery('SELECT comments FROM '.PREFIX_DB.'_voting WHERE id = :id', ['id' => $tid]));
        $pnt = $db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid]));
        return [intval($cnt['comments'] ?? 0), intval($pnt['points'] ?? 0)];
    };
    $out['target'] = $tid;
    $new = $com->addComment('voting', $tid, 'stage two probe body', 'Probe', 'abcdef0123456789abcdef0123456789');
    $cid = intval($new['id']);
    $row = $db->getSqlRow($db->getSqlQuery('SELECT LOWER(HEX(reqkey)) AS rkey, status, deleted, edited FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $cid]));
    $out['stored'] = [
        'error' => $new['error'],
        'reqkey' => (string)($row['rkey'] ?? ''),
        'status' => intval($row['status'] ?? -1),
        'deleted' => $row['deleted'] ?? null,
        'edited' => $row['edited'] ?? null,
    ];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = :now WHERE id = :id', ['now' => date('Y-m-d H:i:s'), 'id' => $cid]);
    $out['rules']['flood'] = [$com->checkRules('voting', 'body', 'Probe', $addr, true), $com->checkRules('voting', 'body', 'Probe', $addr, false)];
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
    $out['rules']['freed'] = $com->checkRules('voting', 'body', 'Probe', $addr, true);
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE id = :id', ['id' => $cid]);
    $again = $com->addComment('voting', $tid, 'stage two probe body', 'Probe', 'abcdef0123456789abcdef0123456789');
    $out['replay'] = [$cid, intval($again['id']), $again['error'], getProbeCommentCount('reqkey = UNHEX(:key)', ['key' => 'abcdef0123456789abcdef0123456789'])];
    $other = $com->addComment('voting', $tid, 'stage two probe conflict', 'Probe', 'abcdef0123456789abcdef0123456789');
    $out['conflict'] = [intval($other['id']), $other['error'], getProbeCommentCount('reqkey = UNHEX(:key)', ['key' => 'abcdef0123456789abcdef0123456789'])];
    $was = $read();
    $out['hide'] = [$com->setStatus($cid, false), $read()];
    $out['hideagain'] = [$com->setStatus($cid, false), $read()];
    $out['show'] = [$com->setStatus($cid, true), $read()];
    $out['showagain'] = [$com->setStatus($cid, true), $read()];
    $out['counters'] = [$was, $read(), $gain];
    $edit = getProbeEdit($com, $cid, 'stage two probe edited');
    $row = $db->getSqlRow($db->getSqlQuery('SELECT body, edited FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $cid]));
    $out['edit'] = [$edit['allow'], $edit['saved'], (string)($row['body'] ?? ''), $row['edited'] !== null];
    $out['before'] = $read();
    $out['delete'] = $com->deleteComment($cid);
    $row = $db->getSqlRow($db->getSqlQuery('SELECT deleted FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $cid]));
    $out['deleted'] = [(string)($row['deleted'] ?? ''), $read()];
    $out['deleteagain'] = $com->deleteComment($cid);
    $row = $db->getSqlRow($db->getSqlQuery('SELECT deleted FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $cid]));
    $out['deletedagain'] = [(string)($row['deleted'] ?? ''), $read()];
    $out['gone'] = [
        'single' => $com->getComment($cid),
        'list' => in_array($cid, array_column($com->getList('voting', $tid, 1)['rows'], 'id'), true),
        'admin' => in_array($cid, array_column($com->getAdminList(CommentStatus::Published, 'voting', 2, '', 1)['rows'], 'id'), true),
        'edit' => getProbeEdit($com, $cid, 'after the delete')['saved'],
        'status' => $com->setStatus($cid, false),
    ];
    $pend = $com->addComment('voting', $tid, 'stage two pending probe', 'Probe', '');
    $pid = intval($pend['id']);
    $com->setStatus($pid, false);
    $was = $read();
    $out['pending'] = [$com->deleteComment($pid), $was, $read()];
    $out['round'] = [];
    $picks = $db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_comment WHERE deleted IS NULL AND body != \'\' ORDER BY id DESC LIMIT 2')) ?: [];
    foreach ($picks as $key => $pick) {
        $one = intval($pick['id']);
        $fmt = 'row'.$key;
        $was = $com->getComment($one)['body'] ?? '';
        $com->updateBody($one, $was);
        $now = $com->getComment($one)['body'] ?? '';
        $edit = getProbeEdit($com, $one, $was);
        $out['round'][$fmt] = [$was === $now, $edit['saved'], $was === ($com->getComment($one)['body'] ?? ''), mb_substr($was, 0, 60)];
        if ($key === 0) $out['empty'] = [$com->updateBody($one, " \n ") === _CERROR1, $was === ($com->getComment($one)['body'] ?? '')];
    }
    $out['sort'] = [];
    foreach (['stage two sort probe one', 'stage two sort probe two'] as $text) {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
        $seed = $com->addComment('voting', $tid, $text, 'Probe');
        $com->setStatus(intval($seed['id']), true);
    }
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = \'2020-01-01 00:00:00\' WHERE cid = :cid AND modul = \'voting\'', ['cid' => $tid]);
    for ($i = 0; $i < 2; $i++) {
        $out['sort'][] = array_column($com->getList('voting', $tid, 1)['rows'], 'id');
    }
    $db->setSqlRollback();
    $out['clean'] = ($all === getProbeCommentCount());
    return $out;
}

# Report a sweep of the moderation scope beside the single write: its portions, its scope, and the points it moves against one set moderated row by row
function getProbeCommentSweep(): array {
    global $db, $com, $conf, $user;
    $out = ['admin' => isAdmin(true), 'clean' => false];
    if (!$out['admin']) return $out;
    $sql = 'SELECT id, name, password FROM '.PREFIX_DB.'_users WHERE access = 0 AND password != \'\' AND name REGEXP \'^[A-Za-z0-9_.-]+$\' ORDER BY id ASC LIMIT 1';
    $one = $db->getSqlRow($db->getSqlQuery($sql));
    $uid = $one ? intval($one['id']) : 0;
    if ($one) $user = [(string)$one['id'], (string)$one['name'], getUserToken((string)$one['password'])];
    $out['gain'] = (($conf['update']['points'] ?? '') === '8.0.0' && $conf['points']['active'] === '1') ? intval($conf['points']['actions']['comment']['points']) : 0;
    $all = getProbeCommentCount();
    $db->setSqlBegin();
    $addr = getIp();
    $tid = 0;
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE modul = \'\' ORDER BY id DESC LIMIT 25')) ?: [] as $row) {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 2 WHERE id = :id', ['id' => intval($row['id'])]);
        if ($com->getTargetMode('voting', intval($row['id'])) === CommentMode::Open) {
            $tid = intval($row['id']);
            break;
        }
    }
    $out['target'] = $tid;
    if (!$tid) {
        $db->setSqlRollback();
        return $out;
    }
    $mark = 'sweepprobe'.bin2hex(random_bytes(4));
    $seed = static function (string $tag, int $num) use ($db, $com, $tid, $addr, $mark): array {
        $ids = [];
        for ($i = 1; $i <= $num; $i++) {
            $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
            $ids[] = $id = intval($com->addComment('voting', $tid, $mark.' '.$tag.' '.$i, 'Probe')['id']);
            $com->setStatus($id, false);
        }
        return $ids;
    };
    $read = static function () use ($db, $uid): int {
        $row = $db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid]));
        return intval($row['points'] ?? 0);
    };
    $state = static function (array $ids) use ($db): array {
        $out = [];
        foreach ($ids as $id) {
            $row = $db->getSqlRow($db->getSqlQuery('SELECT status, deleted FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => $id]));
            $out[] = [intval($row['status'] ?? -1), ($row['deleted'] ?? null) !== null];
        }
        return $out;
    };
    $sweep = static function (CommentStatus $stat, Closure $act, int $upto) use ($com, $mark): array {
        [$from, $where, $pars] = $com->getAdminScope($stat, 'voting', 2, $mark.' swept');
        $runs = [];
        $_POST = ['upto' => (string)$upto, 'after' => '0'];
        do {
            ob_start();
            setListPortion('s.id', $from, $where, $pars, $act, 2);
            $one = json_decode((string)ob_get_clean(), true);
            $runs[] = $one;
            $_POST['after'] = (string)$one['after'];
        } while ($one['more'] && count($runs) < 10);
        $_POST = [];
        return $runs;
    };
    $swept = $seed('swept', 3);
    $plain = $seed('plain', 3);
    $other = $seed('other', 1);
    $out['seeded'] = count(array_filter(array_merge($swept, $plain, $other)));
    $upto = intval($com->getAdminList(CommentStatus::Pending, 'voting', 2, $mark.' swept', 1)['upto']);
    $late = $seed('swept', 1);
    $was = $read();
    $out['open'] = $sweep(CommentStatus::Pending, static fn(int $id): bool => $com->setStatus($id, true), $upto);
    $mid = $read();
    foreach ($plain as $id) $com->setStatus($id, true);
    $out['opened'] = [$mid - $was, $read() - $mid, $state($swept), $state($plain)];
    $was = $read();
    $out['drop'] = $sweep(CommentStatus::Published, static fn(int $id): bool => $com->deleteComment($id), $upto);
    $mid = $read();
    foreach ($plain as $id) $com->deleteComment($id);
    $out['dropped'] = [$mid - $was, $read() - $mid, $state($swept), $state($plain)];
    $out['other'] = $state($other);
    $out['late'] = [$upto === max($swept), $state($late)];
    [$from, $where, $pars] = $com->getAdminScope(CommentStatus::Published, 'voting', 2, $mark.' swept');
    ob_start();
    $out['nothing'] = [setListPortion('s.id', $from, $where, $pars, static fn(int $id): bool => $com->deleteComment($id), 2), (string)ob_get_clean()];
    $db->setSqlRollback();
    $out['clean'] = ($all === getProbeCommentCount());
    return $out;
}

# Report how one stored body renders through the format the row carries, so a format is proven to be an input to rendering rather than a column nobody reads
function getProbeCommentFormat(): array {
    global $prs;
    $body = "**bold** *it* [b]bb[/b]\nsecond # not a heading\n\n- item";
    return [
        'plain' => $prs->filterContent($body, true, 'voting', 0, 'plain'),
        'markdown' => $prs->filterContent($body, true, 'voting', 0, 'markdown'),
        'empty' => $prs->filterContent($body, true, 'voting', 0, ''),
        'html' => $prs->filterContent('<b>x</b> <img src=x onerror=alert(1)>', true, 'voting', 0, 'markdown'),
        'htmlplain' => $prs->filterContent('<b>x</b> <img src=x onerror=alert(1)>', true, 'voting', 0, 'plain'),
        'url' => $prs->filterContent('[click](javascript:alert(1))', true, 'voting', 0, 'markdown'),
        'usehtml' => $prs->filterContent('[usehtml]<b>raw</b>[/usehtml]', true, 'voting', 0, 'markdown'),
    ];
}

# Report what the thread promises: a reply carries its parent, a crafted parent is refused, the page counts roots, and a removed parent with a live reply stays as a tombstone
# Every write runs inside one transaction that is rolled back at the end, so the tree is measured against the live table without a row of it surviving the run
# The drift sweep is measured against drift this probe creates rather than against what the installation carries, so it proves the mechanism, not one stand
function getProbeCommentThread(): array {
    global $db, $com, $conf;
    $out = ['admin' => isAdmin(true), 'moder' => (bool)is_moder('voting'), 'clean' => false];
    if (!$out['admin']) return $out;
    $all = getProbeCommentCount();
    $db->setSqlBegin();
    $addr = getIp();
    $free = static fn(): mixed => $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
    $row = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE modul = \'\' AND time <= NOW() AND status = \'1\' ORDER BY id DESC LIMIT 1'));
    $tid = $row ? intval($row['id']) : 0;
    $out['target'] = $tid;
    if (!$tid) {
        $db->setSqlRollback();
        return $out;
    }
    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 2 WHERE id = :id', ['id' => $tid]);
    $orph = 'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment AS c WHERE c.pid != 0 AND NOT EXISTS'
        .' (SELECT 1 FROM '.PREFIX_DB.'_comment AS p WHERE p.id = c.pid AND p.modul = c.modul AND p.cid = c.cid)';
    $self = 'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE pid = id';
    $out['legacy'] = [
        intval($db->getSqlRow($db->getSqlQuery($orph))['num']),
        intval($db->getSqlRow($db->getSqlQuery($self))['num']),
    ];
    $free();
    $root = $com->addComment('voting', $tid, 'thread probe root', 'Probe');
    $free();
    $kid = $com->addComment('voting', $tid, 'thread probe reply', 'Probe', '', intval($root['id']));
    $free();
    $sub = $com->addComment('voting', $tid, 'thread probe sub reply', 'Probe', '', intval($kid['id']));
    $rows = [];
    foreach ([$root, $kid, $sub] as $one) {
        $got = $com->getComment(intval($one['id']));
        $rows[] = [intval($one['id']), $one['error'], intval($got['pid'] ?? -1)];
    }
    $out['chain'] = $rows;
    $seen = [];
    foreach ($com->getBranch(intval($root['id']), 50)['rows'] as $one) $seen[intval($one['id'])] = intval($one['depth']);
    $out['nested'] = [$seen[intval($kid['id'])] ?? -1, $seen[intval($sub['id'])] ?? -1];
    $free();
    $other = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE id != :id AND modul = \'\' AND time <= NOW() AND status = \'1\''
        .' ORDER BY id DESC LIMIT 1', ['id' => $tid]));
    $out['refuse'] = ['wrong' => '', 'zero' => '', 'foreign' => ''];
    $out['refuse']['wrong'] = $com->addComment('voting', $tid, 'thread probe crafted', 'Probe', '', 999999999)['error'];
    $free();
    if ($other) $out['refuse']['foreign'] = $com->addComment('voting', intval($other['id']), 'thread probe foreign parent', 'Probe', '', intval($root['id']))['error'];
    $free();
    $out['refuse']['zero'] = $com->addComment('voting', $tid, 'thread probe root two', 'Probe', '', 0)['error'];
    $deep = intval($sub['id']);
    $made = [intval($root['id']), intval($kid['id']), $deep];
    for ($i = 4; $i <= 21; $i++) {
        $free();
        $one = $com->addComment('voting', $tid, 'thread probe depth '.$i, 'Probe', '', $deep);
        $out['depth'][$i] = [$one['error'], intval($one['id'])];
        if ($one['error'] !== '') break;
        $deep = intval($one['id']);
        $made[] = $deep;
    }
    $seen = [];
    foreach ($com->getBranch(intval($root['id']), 200)['rows'] as $one) $seen[intval($one['id'])] = intval($one['depth']);
    foreach ($out['depth'] as $lvl => $pair) {
        $out['depth'][$lvl][1] = $seen[$pair[1]] ?? -1;
    }
    $page = $com->getList('voting', $tid, 1);
    $out['page'] = [
        'total' => $page['total'],
        'roots' => intval($db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE modul = \'voting\' AND cid = :cid AND pid = 0'
            .' AND deleted IS NULL', ['cid' => $tid]))['num']),
        'rows' => count($page['rows']),
        'order' => array_slice(array_column($page['rows'], 'id'), 0, 4),
        'depths' => array_slice(array_column($page['rows'], 'depth'), 0, 4),
    ];
    $branch = $com->getBranch(intval($root['id']), 3);
    $out['branch'] = [count($branch['rows']), array_column($branch['rows'], 'id'), count($com->getBranch(intval($root['id']), 1)['rows'])];
    $out['slice'] = [
        'total' => $branch['total'],
        'left' => $branch['left'],
        'skip' => count($com->getBranch(intval($root['id']), 3, 3)['rows']),
        'past' => count($com->getBranch(intval($root['id']), 3, 9999)['rows']),
    ];
    $hide = array_map('intval', array_column($db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_comment WHERE modul = \'voting\' AND cid = :cid'
        .' AND id < :root AND deleted IS NULL', ['cid' => $tid, 'root' => intval($root['id'])])) ?: [], 'id'));
    foreach ($hide as $one) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET deleted = NOW() WHERE id = :id', ['id' => $one]);
    $free();
    $late = $com->addComment('voting', $tid, 'thread probe late root', 'Probe');
    foreach ([1, 2] as $one) {
        $free();
        $com->addComment('voting', $tid, 'thread probe late reply '.$one, 'Probe', '', intval($late['id']));
    }
    $cap = $com->getList('voting', $tid, 1);
    $wide = [];
    $crowd = [];
    $left = 0;
    foreach ($cap['rows'] as $one) {
        if (!$one['depth']) $wide[] = [$one['kids'], $one['shown']];
        if ($one['id'] === intval($late['id'])) $crowd = [$one['kids'], $one['shown']];
        if ($one['id'] === intval($root['id'])) $left = $one['kids'] - $one['shown'];
    }
    $out['cap'] = ['reps' => max(1, intval($conf['comments']['reps'] ?? 5)), 'roots' => $wide, 'crowd' => $crowd,
        'full' => [$left, count($com->getList('voting', $tid, 1, intval($root['id']))['rows']) - count($cap['rows'])]];
    $walk = [];
    for ($page = 1, $pages = 1; $page <= $pages; $page++) {
        $part = $com->getList('voting', $tid, $page);
        $pages = $part['pages'];
        foreach ($part['rows'] as $one) {
            if ($one['depth']) continue;
            $walk[] = $one['id'];
            foreach ($com->getBranch($one['id'], max(1, $one['kids']))['rows'] as $item) $walk[] = $item['id'];
        }
    }
    $out['thread'] = ['walk' => $walk, 'read' => array_column($com->getThread('voting', $tid), 'id'), 'none' => $com->getThread('voting', 0)];
    foreach ($hide as $one) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET deleted = NULL WHERE id = :id', ['id' => $one]);
    $free();
    $com->deleteComment(intval($kid['id']));
    $tomb = $com->getList('voting', $tid, 1);
    $ids = array_column($tomb['rows'], 'id');
    $out['tomb'] = [
        'kept' => in_array(intval($kid['id']), $ids, true),
        'child' => in_array(intval($sub['id']), $ids, true),
        'marked' => (string)($db->getSqlRow($db->getSqlQuery('SELECT deleted FROM '.PREFIX_DB.'_comment WHERE id = :id', ['id' => intval($kid['id'])]))['deleted'] ?? ''),
        'reply' => $com->addComment('voting', $tid, 'thread probe under a tombstone', 'Probe', '', intval($kid['id']))['error'],
    ];
    $whole = $com->getThread('voting', $tid);
    $out['tomb']['count'] = [$com->getTargetCount('voting', $tid), count(array_filter($whole, static fn(array $v): bool => $v['deleted'] === '')), count($whole),
        $com->getTargetCount('voting', 0)];
    foreach (array_reverse(array_slice($made, 2)) as $one) $com->deleteComment($one);
    $bare = $com->getList('voting', $tid, 1);
    $out['tomb']['gone'] = !in_array(intval($kid['id']), array_column($bare['rows'], 'id'), true);
    $count = static function (string $where, array $pars = []) use ($db): int {
        $row = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE '.$where, $pars));
        return $row ? intval($row['num']) : 0;
    };
    $auth = $db->getSqlRow($db->getSqlQuery('SELECT uid, COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE uid > 0 GROUP BY uid ORDER BY num DESC LIMIT 1'));
    $auid = $auth ? intval($auth['uid']) : 0;
    $out['user'] = ['uid' => $auid, 'mine' => intval($auth['num'] ?? 0)];
    if ($auid) {
        $seen = [getProbeCommentCount(), $count('pid != 0'), $count('uid = 0 AND name = \'\'')];
        $out['user']['done'] = $com->deleteUser($auid);
        $out['user']['left'] = $count('uid = :uid', ['uid' => $auid]);
        $out['user']['rows'] = (getProbeCommentCount() === $seen[0]);
        $out['user']['kids'] = ($count('pid != 0') === $seen[1]);
        $out['user']['anon'] = ($count('uid = 0 AND name = \'\'') - $seen[2]);
        $out['user']['zero'] = $com->deleteUser(0);
    }
    $out['drift'] = ['seeded' => 0, 'found' => 0, 'fixed' => 0, 'left' => 0, 'bad' => 0, 'clean' => false];
    $pick = $db->getSqlRows($db->getSqlQuery(
        'SELECT cid FROM '.PREFIX_DB.'_comment WHERE modul = \'voting\' AND status = 1 AND deleted IS NULL GROUP BY cid ORDER BY COUNT(*) DESC LIMIT 2'
    )) ?: [];
    $seed = [];
    foreach ($pick as $key => $one) {
        $tid = intval($one['cid']);
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET comments = comments + :delta WHERE id = :id', ['delta' => ($key === 0) ? 7 : -1, 'id' => $tid]);
        $seed[] = ['modul' => 'voting', 'cid' => $tid];
    }
    $out['drift']['seeded'] = count($seed);
    if ($seed) {
        $found = $com->getCountDrift('voting');
        $mine = array_values(array_filter($found, static fn(array $one): bool => in_array(['modul' => $one['modul'], 'cid' => $one['cid']], $seed, true)));
        $out['drift']['found'] = count($mine);
        $out['drift']['whole'] = count($com->getCountDrift()) >= count($found);
        $out['drift']['fixed'] = $com->updateCountDrift($mine);
        $rest = $com->getCountDrift('voting');
        $out['drift']['left'] = count(array_filter($rest, static fn(array $one): bool => in_array(['modul' => $one['modul'], 'cid' => $one['cid']], $seed, true)));
        $out['drift']['bad'] = $com->updateCountDrift([['modul' => 'gallery', 'cid' => 1], ['modul' => 'voting', 'cid' => 0], []]);
        $out['drift']['clean'] = ($com->updateCountDrift($mine) === 0);
    }
    $db->setSqlRollback();
    $out['clean'] = (getProbeCommentCount() === $all);
    $out['count'] = [$all, getProbeCommentCount()];
    return $out;
}

# Report what stage 3 promises: the queue row is written inside the transaction the comment is written in, once per stored comment, and nothing is delivered inside the request
# The two writes of the handler run in its order inside one rolled back transaction; the handler itself cannot run here, because getVar() reads a scalar through filter_input()
# Every scenario is measured as a difference between two counts of both tables, so a job without a comment or a comment without its job is a number rather than an argument
function getProbeCommentNotify(): array {
    global $db, $conf, $com, $tpl, $mailer, $locale;
    $out = ['addmail' => (string)($conf['comments']['addmail'] ?? ''), 'subs' => 0, 'target' => 0, 'clean' => false];
    $mails = static function (string $where = '', array $pars = []) use ($db): int {
        $sql = 'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_mail'.(($where !== '') ? ' WHERE '.$where : '');
        $row = $db->getSqlRow($db->getSqlQuery($sql, $pars));
        return $row ? intval($row['num']) : 0;
    };
    $post = static function (int $tid, string $body, string $key) use ($com, $conf, $tpl): array {
        $new = $com->addComment('voting', $tid, $body, 'Probe', $key);
        if ($new['error'] === '' && $new['new']) {
            $link = $conf['homeurl'].'/index.php?name=voting&op=view&id='.$tid.'#'.$new['id'];
            $clink = $tpl->getHtmlFrag('link', ['href' => $link, 'title' => '', 'label_html' => $link]);
            addAdminMail((bool)$conf['comments']['addmail'], 'voting', $new['name'], getModuleName('voting'), 1, $clink);
        }
        return $new;
    };
    $scope = $conf['multilingual'] ? ' AND (lang = :lang OR lang = \'\')' : '';
    $langs = $conf['multilingual'] ? ['lang' => $locale] : [];
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT super, modules FROM '.PREFIX_DB.'_admins WHERE smail = \'1\''.$scope, $langs)) ?: [] as $one) {
        if ($one['super'] || in_array('voting', getAdminModuleNames((string)$one['modules']), true)) $out['subs']++;
    }
    $addr = getIp();
    $free = static fn(): mixed => $db->getSqlQuery('UPDATE '.PREFIX_DB.'_comment SET time = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE ip = :ip', ['ip' => $addr]);
    $all = getProbeCommentCount();
    $sent = $mails();
    $db->setSqlBegin();
    $free();
    $tid = 0;
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE modul = \'\' ORDER BY id DESC LIMIT 25')) ?: [] as $one) {
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET acomm = 2 WHERE id = :id', ['id' => intval($one['id'])]);
        if ($com->getTargetMode('voting', intval($one['id'])) === CommentMode::Open) {
            $tid = intval($one['id']);
            break;
        }
    }
    if (!$tid) {
        $db->setSqlRollback();
        return $out;
    }
    $out['target'] = $tid;
    $key = '00112233445566778899aabbccddeeff';
    $was = [getProbeCommentCount(), $mails()];
    $stop = $post($tid, '', '');
    $out['refuse'] = [$stop['error'] !== '', $stop['new'], getProbeCommentCount() - $was[0], $mails() - $was[1]];
    $free();
    $was = [getProbeCommentCount(), $mails()];
    $time = hrtime(true);
    $new = $post($tid, 'stage three probe body', $key);
    $out['msec'] = round((hrtime(true) - $time) / 1000000, 1);
    $cid = intval($new['id']);
    $out['add'] = [$new['error'], $new['new'], getProbeCommentCount() - $was[0], $mails() - $was[1], getProbeCommentCount('reqkey = UNHEX(:key)', ['key' => $key])];
    $sql = 'SELECT kind, status, tries, prio, body, ref FROM '.PREFIX_DB.'_mail ORDER BY id DESC LIMIT '.max(1, $mails() - $was[1]);
    $out['queued'] = [];
    foreach ($db->getSqlRows($db->getSqlQuery($sql)) ?: [] as $one) {
        $link = str_contains((string)$one['body'], '#'.$cid);
        $out['queued'][] = [(string)$one['kind'], intval($one['status']), intval($one['tries']), intval($one['prio']), intval($one['ref']), $link];
    }
    $free();
    $was = [getProbeCommentCount(), $mails()];
    $again = $post($tid, 'stage three probe body', $key);
    $out['replay'] = [$again['error'], $again['new'], $cid === intval($again['id']), getProbeCommentCount() - $was[0], $mails() - $was[1]];
    $bad = $mailer->addQueue(['kind' => 'comment', 'email' => 'not an address', 'title' => 'probe', 'body' => 'probe', 'sender' => $conf['adminmail'], 'prio' => 1]);
    $out['fail'] = [$bad, $db->checkSqlActive(), getProbeCommentCount('id = :id', ['id' => $cid]), $mailer->getError()];
    $time = hrtime(true);
    addAdminMail((bool)$conf['comments']['addmail'], 'voting', 'Probe', getModuleName('voting'), 1, 'probe link');
    $out['notify'] = round((hrtime(true) - $time) / 1000000, 1);
    $db->setSqlRollback();
    $out['gone'] = [getProbeCommentCount() - $all, $mails() - $sent];
    $out['clean'] = ($all === getProbeCommentCount() && $sent === $mails());
    return $out;
}

# Render the profile feed the way it was rendered before batch 5, from the single UNION that still carried the comment branch
# It is a verbatim copy of the pre-move function and exists only so the migrated one can be compared against it byte for byte on the live rows
# Its addresses ask the registry row by row for the path the migrated feed joins, as the builder of URL batch 5 takes it
function getProbeFeedLegacy(int $uid): string {
    global $db, $conf, $tpl, $prs;
    $rte = new Route($db);
    $path = fn(string $kind, int $oid): ?string => $rte->getRouteList($kind, [$oid])[$oid] ?? null;
    if ($uid < 1 || ($conf['users']['prof'] == 1 && !is_user() && !isAdmin())) return '';
    $limit = 25;
    $parts = [];
    $params = [];
    $lists = [];
    foreach (getProfileModules() as $mod => $inf) {
        if ($mod != 'comm' && !is_active($mod)) continue;
        if ($mod == 'comm') {
            $from = PREFIX_DB.'_comment WHERE uid = :ucomm AND status != \'0\' AND deleted IS NULL';
            $parts[] = "(SELECT 'comm' AS mkey, id, cid AS ref, modul AS sub, body AS title, time, 0 AS rc, 0 AS rt FROM ".$from.' ORDER BY id DESC LIMIT 0,'.$limit.')';
        } else {
            $ron = ($conf['ratings'][$mod]['active'] ?? '') === '1';
            $rsel = ($ron && $inf['rate']) ? $inf['rate'][0].' AS rc, '.$inf['rate'][1].' AS rt' : '0 AS rc, 0 AS rt';
            $from = PREFIX_DB.'_'.$inf['table'].' WHERE '.str_replace(':uid', ':u'.$mod, $inf['where']);
            $parts[] = "(SELECT '".$mod."' AS mkey, id, 0 AS ref, '' AS sub, title, time, ".$rsel.' FROM '.$from.' ORDER BY id DESC LIMIT 0,'.$limit.')';
        }
        $params['u'.$mod] = $uid;
        $lists[$mod] = [];
    }
    if (!$parts) return '';
    $result = $db->getSqlQuery(implode(' UNION ALL ', $parts), $params);
    while ([$key, $id, $cid, $cmod, $label, $time, $cnt, $tot] = $db->getSqlRow($result)) {
        if ($key == 'comm') {
            $label = cutstr(str_replace([_QUOTE, _CODE], '', filterSeoText($prs->filterContent($label, true, $conf['name'], 0), true)), 70);
            $cnt = 0;
            $href = getSeoUrl(['name' => $cmod, 'op' => 'view', 'id' => $cid, 'route' => $path(['account' => 'user', 'voting' => 'poll'][$cmod] ?? 'node', (int)$cid)]).'#'.$id;
        } elseif ($key == 'jokes') {
            $href = getSeoUrl(['name' => 'jokes']).'#'.$id;
        } elseif ($key == 'forum') {
            $href = getSeoUrl(['name' => $key, 'op' => 'view', 'id' => $id, 'route' => $path('topic', (int)$id)]);
        } else {
            $href = getSeoUrl(['name' => $key, 'op' => 'view', 'id' => $id, 'route' => null]).'#'.$id;
        }
        $lists[$key][] = [
            'datehtml' => $tpl->getHtmlFrag('date-badge', ['iso' => date('c', strtotime($time)), 'title' => format_time($time, _TIMESTRING), 'text' => format_time($time)]),
            'href' => $href,
            'label' => $label,
            'rating' => ($cnt > 0) ? number_format($tot / $cnt, 2) : '',
        ];
    }
    $tabs = [];
    $texts = [];
    foreach (getProfileModules() as $mod => $inf) {
        if (!isset($lists[$mod])) continue;
        $tabs[] = $inf['title'];
        $texts[] = $tpl->getHtmlPart('account-profile-feed-list', ['entries' => $lists[$mod], 'icon_name' => $inf['icon'], 'empty' => ['is_small' => true]]);
    }
    return $tpl->getHtmlPart('account-profile-feed', [
        'tone' => 1,
        'head' => ['icon' => getIconName('activity'), 'title' => _LASTACTIVITY, 'live_title' => _LASTACTIVITY],
        'tabs_html' => getNaviTabs(0, 'profeed', $tabs, $texts),
    ]);
}

# Render one live poll whose answers carry markup, once as the form and once as the results, inside a transaction that is rolled back
function getProbeVotingView(): array {
    global $db;
    $out = ['poll' => 0, 'form' => '', 'view' => ''];
    $row = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_voting WHERE modul = \'\' ORDER BY id DESC LIMIT 1'));
    if (!$row) return $out;
    $out['poll'] = intval($row['id']);
    $db->setSqlBegin();
    $sql = 'UPDATE '.PREFIX_DB.'_voting SET body = :body, answer = \'3|1\', time = DATE_SUB(NOW(), INTERVAL 1 DAY), enddate = DATE_ADD(NOW(), INTERVAL 1 DAY),'
        .' status = 1, typ = 1, lang = \'\' WHERE id = :id';
    $db->getSqlQuery($sql, ['body' => '<script>alert(1)</script>|<b onmouseover="x()">x</b> & y', 'id' => $out['poll']]);
    $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_rating WHERE modul = \'voting\' AND mid = :id', ['id' => $out['poll']]);
    $out['form'] = getVotingView($out['poll'], 'blockvoting');
    $out['view'] = getVotingView($out['poll'], 'blockvoting', true);
    $db->setSqlRollback();
    return $out;
}

# Show the feed page of one address from a stored outcome, then again after that outcome aged past its 900 seconds, and once for an address outside the form of Feed
# The host lies under .invalid, so a fetch that reaches the resolver fails: the entry can only come from the store, and the refusal that follows is stored in its place
function getProbeRssView(): array {
    global $conf;
    require_once BASE_DIR.'/core/classes/feed.php';
    $url = 'https://Feed.Example.invalid/News/RSS.xml';
    $file = Cache::getFile(['rssview', Feed::getFeedUrl($url)['url'], $conf['rss']['max'] ?? ''], 'json');
    $dir = dirname($file);
    Cache::setBody($file, (string)json_encode(['body' => "## Stored entry\n"]));
    $out = ['stored' => str_contains(getRssView(htmlspecialchars($url)), 'Stored entry')];
    touch($file, time() - 901);
    $page = getRssView(htmlspecialchars($url));
    $out['aged'] = str_contains($page, 'Stored entry');
    $out['refusal'] = str_contains($page, _RSS_PROBLEM);
    $out['kept'] = json_decode((string)file_get_contents($file), true);
    $out['fresh'] = filemtime($file) >= time() - 60;
    $count = count(glob($dir.'/*') ?: []);
    $out['badpage'] = str_contains(getRssView('ftp://feed.example.com/rss'), _RSS_PROBLEM);
    $out['badfiles'] = count(glob($dir.'/*') ?: []) - $count;
    $out['empty'] = str_contains(getRssView(''), _RSS_PROBLEM);
    return $out;
}

# Report whether the migrated profile feed renders the same markup as the UNION it replaces, and whether the hub writes the three fields the comment branch of its own UNION wrote
# The comparison runs without Node types: their tabs came after the move of the comments and the legacy copy has no equal of them, NodeQueryTest holds their numbers
# The accounts are the busiest ones without a comment on a Node type, whose comments the class shows by read rights the legacy UNION never knew
function getProbeCommentFeed(): array {
    global $db, $com;
    $GLOBALS['conf']['name'] = 'account';
    $GLOBALS['conf']['node']['types'] = [];
    $out = ['feed' => [], 'hub' => []];
    $sql = 'SELECT uid, COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE uid > 0'
        .' AND uid NOT IN (SELECT uid FROM '.PREFIX_DB.'_comment WHERE modul IN (SELECT name FROM '.PREFIX_DB.'_node_types)) GROUP BY uid ORDER BY num DESC LIMIT 6';
    $uids = array_map(static fn(array $one): int => intval($one['uid']), $db->getSqlRows($db->getSqlQuery($sql)) ?: []);
    $free = 'SELECT id FROM '.PREFIX_DB.'_users WHERE id NOT IN (SELECT DISTINCT uid FROM '.PREFIX_DB.'_comment WHERE uid > 0) ORDER BY id ASC LIMIT 1';
    $row = $db->getSqlRow($db->getSqlQuery($free));
    if ($row) $uids[] = intval($row['id']);
    foreach (array_merge($uids, [999999999, 0, -4]) as $uid) {
        $was = preg_replace('#profeed0-\d+#', 'profeed0-N', getProbeFeedLegacy($uid));
        $now = preg_replace('#profeed0-\d+#', 'profeed0-N', getProfileLastView($uid));
        $at = 0;
        while ($at < strlen($was) && $at < strlen($now) && $was[$at] === $now[$at]) $at++;
        $seen = ($was === $now);
        $cut = static fn(string $one): string => $seen ? '' : mb_substr(substr($one, $at), 0, 90, 'UTF-8');
        $out['feed'][$uid] = [strlen($was), strlen($now), $seen, $cut($was), $cut($now)];
    }
    foreach ($uids as $uid) {
        $one = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(id) AS num FROM '.PREFIX_DB.'_comment WHERE uid = :uid AND status != \'0\'', ['uid' => $uid]));
        $was = [(string)intval($one['num']), '', '0'];
        $out['hub'][$uid] = [$was, [(string)$com->getUserCount($uid), '', '0']];
    }
    return $out;
}

# Edit one comment the way an author opens and saves it: the stamp is read first, then the text is stored at it, and the answer is folded into allow and saved
function getProbeEdit(Comment $com, int $id, string $text): array {
    $res = $com->updateComment($id, $text, (string)($com->getEditSource($id)['stamp'] ?? ''));
    return ['allow' => !in_array($res['code'], ['denied', 'unavailable'], true), 'saved' => $res['code'] === 'saved', 'mod' => $res['mod'], 'body' => $res['body']];
}

# Count the comment rows a probe scenario left behind, so a delete is measured as a difference between two reads instead of being claimed by its return value
function getProbeCommentCount(string $where = '', array $pars = []): int {
    global $db;
    $sql = 'SELECT COUNT(*) AS num FROM '.PREFIX_DB.'_comment'.(($where !== '') ? ' WHERE '.$where : '');
    $row = $db->getSqlRow($db->getSqlQuery($sql, $pars));
    return $row ? intval($row['num']) : 0;
}

# Report whether deleteTarget() removes exactly the rows the module delete handlers removed before the move, inside a transaction that is always rolled back
# The crafted arguments matter because the target id list is the one place a delete handler used to interpolate, so both the list and the module name are driven with hostile values
# The account of the count is the busiest one without a comment on a Node type, because the class counts those by read rights the legacy count never knew
function getProbeCommentTarget(): array {
    global $db, $com;
    $mods = ['news', 'voting'];
    $out = ['rows' => [], 'bulk' => [], 'cross' => [], 'refuse' => [], 'craft' => [], 'count' => [], 'clean' => false];
    $sql = 'SELECT uid FROM '.PREFIX_DB.'_comment WHERE uid > 0 AND uid NOT IN (SELECT uid FROM '.PREFIX_DB.'_comment WHERE modul IN (SELECT name FROM '.PREFIX_DB.'_node_types))'
        .' GROUP BY uid ORDER BY COUNT(*) DESC LIMIT 1';
    $urow = $db->getSqlRow($db->getSqlQuery($sql));
    $uid = $urow ? intval($urow['uid']) : 0;
    $was = getProbeCommentCount('uid = :uid AND status != \'0\'', ['uid' => $uid]);
    $out['count'] = [$was, $com->getUserCount($uid), $com->getUserCount(0), $com->getUserCount(-5)];
    $all = getProbeCommentCount();
    $db->setSqlBegin();
    foreach ($mods as $mod) {
        $sql = 'SELECT cid, COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE modul = :mod GROUP BY cid ORDER BY num DESC LIMIT 1';
        $pick = $db->getSqlRow($db->getSqlQuery($sql, ['mod' => $mod]));
        if (!$pick) {
            $out['rows'][$mod] = [];
            continue;
        }
        $cid = intval($pick['cid']);
        $tot = getProbeCommentCount();
        $done = $com->deleteTarget($mod, [$cid]);
        $left = getProbeCommentCount('modul = :mod AND cid = :cid', ['mod' => $mod, 'cid' => $cid]);
        $out['rows'][$mod] = [$done, intval($pick['num']), $left, $tot - getProbeCommentCount()];
    }
    $two = [];
    $sql = 'SELECT cid, COUNT(*) AS num FROM '.PREFIX_DB.'_comment WHERE modul = \'voting\' GROUP BY cid ORDER BY num DESC LIMIT 2';
    foreach ($db->getSqlRows($db->getSqlQuery($sql)) ?: [] as $row) $two[intval($row['cid'])] = intval($row['num']);
    if (count($two) === 2) {
        $tot = getProbeCommentCount();
        $done = $com->deleteTarget('voting', array_keys($two));
        $left = getProbeCommentCount('modul = \'voting\' AND cid IN ('.implode(', ', array_keys($two)).')');
        $out['bulk'] = [$done, array_sum($two), $left, $tot - getProbeCommentCount()];
    }
    $sql = 'SELECT cid FROM '.PREFIX_DB.'_comment GROUP BY cid HAVING COUNT(DISTINCT modul) > 1 ORDER BY COUNT(DISTINCT modul) DESC, cid ASC LIMIT 1';
    $row = $db->getSqlRow($db->getSqlQuery($sql));
    if ($row) {
        $cid = intval($row['cid']);
        $one = $db->getSqlRow($db->getSqlQuery('SELECT modul FROM '.PREFIX_DB.'_comment WHERE cid = :cid ORDER BY modul ASC LIMIT 1', ['cid' => $cid]));
        $mod = (string)$one['modul'];
        $pars = ['cid' => $cid, 'mod' => $mod];
        $mine = getProbeCommentCount('cid = :cid AND modul = :mod', $pars);
        $rest = getProbeCommentCount('cid = :cid AND modul != :mod', $pars);
        $done = $com->deleteTarget($mod, [$cid]);
        $out['cross'] = [$done, $mine, $rest, getProbeCommentCount('cid = :cid AND modul = :mod', $pars), getProbeCommentCount('cid = :cid AND modul != :mod', $pars)];
    }
    $tot = getProbeCommentCount();
    $out['refuse'] = [
        'nomod' => $com->deleteTarget('', [1]),
        'noids' => $com->deleteTarget('voting', []),
        'zero' => $com->deleteTarget('voting', [0, -3, 'abc']),
        'unknown' => $com->deleteTarget('gallery', [1]),
        'kept' => ($tot === getProbeCommentCount()),
    ];
    $mine = getProbeCommentCount('modul = \'voting\' AND cid = 1');
    $tot = getProbeCommentCount();
    $done = $com->deleteTarget('voting', ['1) OR 1=1 -- ', '1; DROP TABLE x']);
    $out['craft'] = [$done, $mine, $tot - getProbeCommentCount(), getProbeCommentCount() > 0];
    $tot = getProbeCommentCount();
    $out['craftmod'] = [$com->deleteTarget('voting\' OR modul != \'', [1]), $tot - getProbeCommentCount()];
    $db->setSqlRollback();
    $out['clean'] = ($all === getProbeCommentCount());
    return $out;
}

# The write helper of the extra fields over a posted form: trusted tags leave every text, a switched off field keeps its value, a name without a definition goes
# A refused value, a refused set and a missing mark each hand the stored text back untouched, and the rendered rows of a stored tag never reach eval via a trusted parse
function getProbeFieldPost(): array {
    global $conf, $fld, $prs, $tpl;
    $rule = ['title' => 'Probe', 'intro' => '', 'type' => 'text', 'default' => '', 'options' => [], 'req' => false, 'multi' => false, 'active' => true, 'sort' => 10];
    $conf['update']['fields'] = '8.0.0';
    $conf['fields']['probea'] = ['note' => $rule, 'area' => ['type' => 'textarea', 'sort' => 20] + $rule, 'off' => ['active' => false, 'sort' => 30] + $rule];
    $conf['fields']['probeb'] = ['note' => ['options' => ['max' => 3]] + $rule];
    $conf['fields']['probec'] = ['Broken-Name' => $rule];
    $old = '{"note":"before","off":"kept","ghost":"gone"}';
    $_POST['field'] = ['note' => ' [use[usephp]php]echo 6*7;[/UsePhp] [b]x[/b] ', 'area' => "[usehtml]<script>1</script>[/usehtml]\r\nline", 'off' => 'forged', 'ghost' => 'x'];
    $out = ['saved' => getFieldsPost('probea', $old)];
    $out['refused'] = getFieldsPost('probeb', $old);
    $out['broken'] = getFieldsPost('probec', $old);
    $conf['update']['fields'] = '';
    $out['nomark'] = getFieldsPost('probea', $old);
    $rows = '';
    $vals = ['note' => '[usephp]echo 6*7, "-proof";[/usephp]'];
    foreach ($fld->getFieldView($prs, ['note' => $rule], $vals, 'forum') as $row) {
        $rows .= $tpl->getHtmlFrag('field-value', ['label' => $row['label_text'], 'value_text' => $row['value_text']]);
    }
    $out['view'] = [str_contains($rows, '[usephp]'), str_contains($rows, '42-proof')];
    return $out;
}

# Report for every paged list with a sweep its count and bound beside the keys the portions of its scope reach, read only, the action touching no row
function getProbeListParity(): array {
    global $db, $com, $prv, $mailer, $probework;
    $out = ['admin' => isAdmin(true), 'lists' => []];
    if (!$out['admin']) return $out;
    foreach (['getAccountScope' => 'modules/account/admin/index.php', 'getSearchwhere' => 'modules/search/admin/index.php',
        'getFavoritesFilter' => 'admin/modules/favorites.php', 'getPrivatFilter' => 'admin/modules/privat.php', 'getVotingFilter' => 'modules/voting/admin/index.php',
        'getDeadFilter' => 'admin/modules/newsletter.php'] as $func => $file) {
        $code = (string)file_get_contents(BASE_DIR.'/'.$file);
        $from = strpos($code, "\nfunction ".$func.'(');
        file_put_contents($probework.'/lift_'.$func.'.php', "<?php\n".substr($code, $from, strpos($code, "\n}\n", $from) - $from + 3));
        require $probework.'/lift_'.$func.'.php';
    }
    $walk = static function (string $key, string $from, string $where, array $pars, int $upto): array {
        $seen = $last = $runs = 0;
        $_POST = ['upto' => (string)$upto, 'after' => '0'];
        while ($upto > 0 && $runs++ < 1000) {
            ob_start();
            setListPortion($key, $from, $where, $pars, static fn(int $id): bool => true, 100);
            $one = json_decode((string)ob_get_clean(), true);
            $seen += $one['done'];
            $last = $one['after'];
            $_POST['after'] = (string)$last;
            if (!$one['more']) break;
        }
        $_POST = [];
        return [$seen, $last];
    };
    $tally = static fn(string $sql, array $pars = []): array => array_map('intval', $db->getSqlQuery($sql, $pars)->fetch(PDO::FETCH_NUM));
    foreach ([CommentStatus::Published, CommentStatus::Pending] as $stat) {
        $list = $com->getAdminList($stat, '', 2, '', 1);
        [$from, $where, $pars] = $com->getAdminScope($stat, '', 2, '');
        $out['lists']['comments '.$stat->value] = [$list['total'], $list['upto'], ...$walk('s.id', $from, $where, $pars, $list['upto'])];
    }
    foreach (['favorites' => [], 'favorites found' => ['modul' => 'forum', 'search' => '2', 'chng' => 'a']] as $name => $get) {
        $_GET = $get;
        $flt = getFavoritesFilter();
        [$num, $top] = $tally('SELECT COUNT(f.id), MAX(f.id) FROM '.$flt['from'].$flt['where'], $flt['pars']);
        $out['lists'][$name] = [$num, $top, ...$walk('f.id', $flt['from'], $flt['where'], $flt['pars'], $top)];
    }
    foreach (['privat' => [], 'privat found' => ['status' => 'read', 'search' => '3', 'chng' => 'a']] as $name => $get) {
        $_GET = $get;
        $flt = getPrivatFilter();
        $list = $prv->getAdminList($flt['status'], $flt['search'], $flt['chng'], 1);
        [$from, $where, $pars] = $prv->getAdminScope($flt['status'], $flt['search'], $flt['chng']);
        $out['lists'][$name] = [$list['total'], $list['upto'], ...$walk('p.id', $from, $where, $pars, $list['upto'])];
    }
    foreach (['voting' => [], 'voting found' => ['modul' => '-', 'status' => 'done']] as $name => $get) {
        $_GET = $get;
        $flt = getVotingFilter();
        [$num, $top] = $tally('SELECT COUNT(id), MAX(id) FROM '.PREFIX_DB.'_voting'.$flt['where'], $flt['pars']);
        $out['lists'][$name] = [$num, $top, ...$walk('id', PREFIX_DB.'_voting', $flt['where'], $flt['pars'], $top)];
    }
    $list = $mailer->getList([]);
    [$from, $where, $pars] = $mailer->getQueueScope([]);
    $out['lists']['queue'] = [$list['total'], $list['upto'], ...$walk('id', $from, $where, $pars, $list['upto'])];
    foreach (['dead' => [], 'dead found' => ['chng' => '@'], 'dead orphan' => ['user' => 'none'], 'dead owned' => ['user' => 'some']] as $name => $get) {
        $_GET = $get;
        $flt = getDeadFilter();
        $list = $mailer->getDeadList($flt);
        [$from, $where, $pars] = $mailer->getDeadScope($flt);
        $out['lists'][$name] = [$list['total'], $list['upto'], ...$walk('id', $from, $where, $pars, $list['upto'])];
    }
    $dead = ['mail' => '1', 'seen' => '5', 'deed' => 'none', 'pmax' => '1000'];
    $cases = ['users' => ['', []], 'found' => ['', ['search' => '2', 'chng' => 'a']], 'dead' => ['', $dead], 'newuser' => ['newuser', []], 'oauthlist' => ['oauthlist', []]];
    foreach ($cases as $name => [$op, $get]) {
        $_GET = $get;
        [$from, $where, $pars] = getAccountScope($op);
        $key = ['newuser' => 'id', 'oauthlist' => 'o.id'][$op] ?? 'u.id';
        [$num, $top] = $tally('SELECT COUNT('.$key.'), MAX('.$key.') FROM '.$from.$where, $pars);
        $out['lists']['account '.$name] = [$num, $top, ...$walk($key, $from, $where, $pars, $top)];
    }
    $_GET = [];
    [$where, $pars] = getSearchwhere();
    [$num, $top] = $tally('SELECT COUNT(id), MAX(id) FROM '.PREFIX_DB.'_search'.$where, $pars);
    $out['lists']['search'] = [$num, $top, ...$walk('id', PREFIX_DB.'_search', $where, $pars, $top)];
    [$num, $top] = $tally('SELECT COUNT(DISTINCT word), MAX(id) FROM '.PREFIX_DB.'_search'.$where, $pars);
    $out['lists']['search top'] = [$num, $top, ...$walk('q.id', '(SELECT MAX(id) AS id FROM '.PREFIX_DB.'_search'.$where.' GROUP BY word) AS q', '', $pars, $top)];
    $types = array_values(array_filter(getNodeTypeMap(), fn(NodeType $v): bool => getNodeContext()->super || in_array($v->name, getNodeContext()->mods, true)));
    foreach ($types ? [$types, [$types[0]]] : [] as $pick) {
        $query = getNodeReader((count($pick) === 1) ? $pick[0] : null);
        if (count($pick) === 1) $query->setNodeType($pick[0]);
        else $query->setNodeTypes($pick);
        $query->setNodeStatus(NodeStatus::Published);
        [$from, $pars, $top] = $query->getNodeScope();
        $out['lists']['node '.count($pick)] = [$query->getNodeCount(), $top, ...$walk('q.id', $from, '', $pars, $top)];
    }
    return $out;
}
$mode = $argv[1] ?? 'statscookie';
$conf = $GLOBALS['conf'];
$chost = strtolower((string)parse_url((string)$conf['homeurl'], PHP_URL_HOST));
$out = [];
if ($mode === 'statscookie') {
    $now = time();
    $iph = substr(hash_hmac('sha256', getIp(), getSecret('stats')), 0, 16);
    $sid = str_repeat('ab', 8);
    $_COOKIE[$conf['user_c'].'-stats'] = getProbeCookie(['v2', $sid, $now - 100, $now - 50, 4, 'DE', $now - 10, $iph]);
    $state = updateStatsCookie(0);
    $out['v2_keys'] = array_keys($state);
    $out['v2_depth'] = $state['sess']['depth'] ?? 0;
    $out['v2_isnew'] = $state['sess']['is_new'] ?? true;
    $out['v2_country'] = $state['country'];
    $_COOKIE[$conf['user_c'].'-stats'] = getProbeCookie(['v1', $sid, $now - 100, $now - 50, 4, 'DE', $now - 10, date('d.m.Y'), $iph]);
    $vone = updateStatsCookie(0);
    $out['v1_isnew'] = $vone['sess']['is_new'] ?? false;
    $out['v1_depth'] = $vone['sess']['depth'] ?? 0;
} elseif ($mode === 'stathit') {
    $_SERVER['REMOTE_ADDR'] = $argv[3] ?? '127.0.0.1';
    $rep = max(1, (int)($argv[4] ?? 1));
    $guest = 0;
    if (($argv[5] ?? '') === 'user') {
        $urow = $db->getSqlRow($db->getSqlQuery('SELECT id, name, password FROM '.PREFIX_DB.'_users WHERE password != \'\' ORDER BY id ASC LIMIT 1'));
        $user = $urow ? [(string)$urow['id'], (string)$urow['name'], getUserToken((string)$urow['password'])] : [];
        $guest = 2;
    }
    for ($num = 0; $num < $rep; $num++) {
        updateStatsTrack('/index.php?name=voting', $guest, ['sess' => null, 'country' => 'DE']);
    }
    $out = getProbeCounter();
    $out['isuser'] = is_user();
} elseif ($mode === 'statsource') {
    $conf['statistic'] = (require BASE_DIR.'/config/statistic.php')['statistic'];
    $_SERVER['REMOTE_ADDR'] = '203.0.113.40';
    putenv('HTTP_HOST=slaed.test');
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'ru';
    putenv('HTTP_USER_AGENT=Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36');
    putenv('HTTP_REFERER=https://www.google.com/search?q=slaed');
    updateStatsTrack('/', 0, ['sess' => ['is_new' => true, 'depth' => 1, 'duration' => 0], 'country' => 'DE']);
    putenv('HTTP_REFERER');
    updateStatsTrack('/index.php?name=voting', 0, ['sess' => ['is_new' => false, 'depth' => 2, 'duration' => 5], 'country' => 'DE']);
    updateStatsTrack('/index.php?name=voting', 0, ['sess' => ['is_new' => true, 'depth' => 1, 'duration' => 0], 'country' => 'DE']);
    updateStatsTrack('/index.php?name=voting', 3, ['sess' => null, 'country' => 'DE']);
    putenv('HTTP_USER_AGENT=Mozilla/5.0 AppleWebKit/537.36 (compatible; GPTBot/1.2; +https://openai.com/gptbot)');
    updateStatsTrack('/index.php?name=voting', 1, ['sess' => null, 'country' => 'DE']);
    updateStatsTrack('/', 1, ['sess' => null, 'country' => 'DE']);
    putenv('HTTP_USER_AGENT=Mozilla/5.0 (compatible; FreshScoutBot/1.0)');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.41';
    putenv('HTTP_REFERER=https://www.google.com/');
    updateStatsTrack('/', 1, ['sess' => null, 'country' => 'DE']);
    putenv('HTTP_REFERER');
    $out = getProbeCounter();
} elseif ($mode === 'statrules') {
    $conf['statistic'] = (require BASE_DIR.'/config/statistic.php')['statistic'];
    if (!function_exists('getStatRow')) require_once BASE_DIR.'/core/monitor.php';
    $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';
    $out['bots'] = array_map(static fn(string $ua): string => getBotInfo($ua)['name'], [
        'chrome' => $chrome,
        'cubot' => 'Mozilla/5.0 (Linux; Android 11; CUBOT X50) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36',
        'firephp' => $chrome.' FirePHP/0.7.4',
        'google' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        'bing' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
        'yandex' => 'Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)',
        'chatgpt' => 'Mozilla/5.0 AppleWebKit/537.36 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)',
        'fresh' => 'Mozilla/5.0 (compatible; FreshScoutBot/1.0)',
        'curl' => 'curl/8.4.0',
        'none' => 'unknown',
    ]);
    $out['info'] = [getAgentInfo($chrome, 0)['device'], getAgentInfo('curl/8.4.0', 0)['device']];
    putenv('HTTP_USER_AGENT='.$chrome);
    unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
    $out['dressed'] = getVisitBot();
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'ru';
    $out['browser'] = getVisitBot();
    putenv('HTTP_HOST=slaed.test');
    $out['referers'] = [];
    foreach (['https://www.google.com/search?q=slaed.test', 'https://slaed.test/news', 'https://www.slaed.test/', 'https://forum.slaed.test/', 'https://notslaed.test/'] as $one) {
        putenv('HTTP_REFERER='.$one);
        $out['referers'][] = getReferer() !== '';
    }
    putenv('HTTP_REFERER');
    $out['types'] = array_map(static fn(string $ua): string => getBotInfo($ua)['type'], [
        'Mozilla/5.0 (compatible; GPTBot/1.2)', 'Mozilla/5.0 (compatible; Googlebot/2.1)', 'Mozilla/5.0 (compatible; AhrefsBot/7.0)',
        'facebookexternalhit/1.1', 'curl/8.4.0', $chrome,
    ]);
    $out['strays'] = [];
    foreach ($conf['statistic']['bots'] as $type => $list) {
        foreach (array_keys($list) as $mask) {
            if (getBotInfo('Mozilla/5.0 (compatible; '.$mask.'/1.0)')['type'] !== $type) $out['strays'][] = $mask;
        }
    }
    $out['cats'] = array_map('getRefCategory', [
        'none' => '',
        'france' => 'https://www.google.fr/',
        'china' => 'https://www.google.com.hk/search?q=a',
        'ya' => 'https://ya.ru/',
        'bare' => 'www.google.com',
        'maya' => 'https://maya.ru/',
        'micro' => 'https://www.microsoft.com/',
        'tco' => 'https://t.co/abc',
        'mobile' => 'https://m.facebook.com/',
        'broken' => 'http://google.com, http://spam.test/',
        'chatgpt' => 'https://chatgpt.com/',
        'gemini' => 'https://gemini.google.com/app',
    ]);
    $out['hosts'] = array_map('getRefHost', ['https://www.google.com/', 'https://m.baidu.com/s?wd=a', 'www.bing.com', 'http://google.com, http://x', 'https://a|b.com/', '']);
    $out['pages'] = array_map('getRefPage', [
        '/', '/index.php', '/news/one?utm_source=a&gclid=b', '/index.php?name=files&op=view&id=12&word=wap', '/a|b', '/a,b', '/a:b', '/'.str_repeat('a', 100),
    ]);
    $out['evict'] = updateCounterField('a:5,b:1', 'c', 2);
    $out['other'] = updateCounterField('a:5,Other:2', 'Other');
    $out['same'] = updateCounterField('a:5', '');
    $flood = '';
    for ($num = 0; $num < 40; $num++) $flood = updateCounterField($flood, '/spam'.$num, 20);
    for ($num = 0; $num < 3; $num++) $flood = updateCounterField($flood, '/real', 20);
    $out['flood'] = getCounterField($flood);
    $line = '04.10.2026|1|1|1|0|0|0|0'.str_repeat('|', 12).'|google.com:3,Other:1|/:2|OpenAI GPTBot:4|ai:4';
    $out['row'] = array_intersect_key(getStatRow($line)['dims'], ['hosts' => 1, 'pages' => 1, 'bots' => 1, 'bottype' => 1]);
} elseif ($mode === 'appendfail') {
    $out['blocked'] = addFile(COUNTER_DIR.'/blocked', 'payload,', 'a');
    $out['plain'] = addFile(COUNTER_DIR.'/plain.log', 'first,', 'a');
    $out['again'] = addFile(COUNTER_DIR.'/plain.log', 'second,', 'a');
    $out['body'] = is_file(COUNTER_DIR.'/plain.log') ? (string)file_get_contents(COUNTER_DIR.'/plain.log') : '';
    file_put_contents(COUNTER_DIR.'/named', 'content of a file on disk');
    $out['named'] = addFile(COUNTER_DIR.'/named.log', COUNTER_DIR.'/named', 'a');
    $out['namedbody'] = (string)file_get_contents(COUNTER_DIR.'/named.log');
    $out['namedpath'] = COUNTER_DIR.'/named';
    $out['warn'] = [];
    ini_set('open_basedir', COUNTER_DIR);
    set_error_handler(static function(int $code, string $text) use (&$out): bool {
        $out['warn'][] = $text;
        return true;
    });
    $out['addr'] = addFile(COUNTER_DIR.'/ips.log', '141.148.184.29,', 'a');
    restore_error_handler();
    $out['addrbody'] = (string)file_get_contents(COUNTER_DIR.'/ips.log');
    $out['log'] = is_file(LOGS_DIR.'/error_file.log') ? (string)file_get_contents(LOGS_DIR.'/error_file.log') : '';
} elseif ($mode === 'filters') {
    $out['num'] = [filterNum('123'), filterNum('abc123def'), filterNum('abc'), filterNum(''), filterNum('-5'), filterNum('999999999')];
    $out['word'] = [
        filterWord('hello123'),
        filterWord('a%b&c/d'),
        filterWord('test<script>alert</script>'),
        filterWord('Привет'),
        filterWord('say "hi" \'now\''),
        filterWord('hello world'),
    ];
    $out['var'] = [filterVar('hello-world_123'), filterVar('hello world'), filterVar('test<script>'), filterVar('test\'injection')];
    $out['vararr'] = [filterVar(['one', 'two-three']), filterVar(['ok', 'bad value'])];
    $out['text'] = [
        filterText('<b>bold</b>'),
        filterText('say "hi"'),
        filterText('<b>tag</b>', 2),
        filterText('[usehtml]raw[/usehtml][usephp]echo 1;[/usephp]normal text'),
        filterText('  hello  '),
    ];
    $out['url'] = [filterWebUrl('example.com'), filterWebUrl('https://example.com'), filterWebUrl(''), filterWebUrl('http://'),
        filterWebUrl('HTTPS://Feeds.Example.COM/News/RSS.xml?Id=A'), filterWebUrl('Example.COM/Path')];
    $_POST['web'] = 'Example.COM/a?b=1&c="d"';
    $out['urlraw'] = [filterWebUrl('Example.COM/a?b=1&c="d"'), getVar('post', 'web', 'url')];
    $_POST['cut'] = [str_repeat('я', 20).'&abcd', str_repeat('я', 22).'&b'];
    $out['cut'] = [getVar('post', 'cut[0]', 'name'), getVar('post', 'cut[1]', 'name'), filterCutText('short', 25)];
    $_POST['ttl'] = ["  Q&A \"x\" <b>\r\n", '[usephp]x[/usephp] &amp;'];
    $out['title'] = [getVar('post', 'ttl[0]', 'title'), getVar('post', 'ttl[1]', 'title')];
    $out['mark'] = [filterTextHighlight('Q&amp;A <b title="Q&amp;A">and</b> &quot;quot&quot;', 'Q&A quot'), filterTextHighlight('Q&amp;A &lt;b&gt; x', 'amp lt gt')];
    $_SERVER['HTTP_USER_AGENT'] = str_repeat('Mozilla/5.0 & Probe ', 20);
    putenv('HTTP_USER_AGENT='.$_SERVER['HTTP_USER_AGENT']);
    $out['agent'] = [mb_strlen(getAgent()), mb_strlen(filterCutText(getAgent(), 255)), md5(getAgent()) === md5(filterText($_SERVER['HTTP_USER_AGENT']))];
    $out['html'] = [filterHtml('cost $5'), filterHtml('back\\slash'), filterHtml('say "hi" and \'bye\''), filterHtml('')];
    $home = HOME_PATH;
    $out['home'] = $home;
    $out['back'] = [filterBackUrl($home.'index.php?name=news&id=2'), filterBackUrl('https://evil.example/x'), filterBackUrl('//evil.example'),
        filterBackUrl('/\\evil.example'), filterBackUrl('javascript:alert(1)'), filterBackUrl('index.php'), filterBackUrl($home."x\r\nSet-Cookie: a=b"),
        filterBackUrl($home.'a b'), filterBackUrl($home.str_repeat('a', 520)), filterBackUrl('')];
    $_GET = $_POST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $home.'admin.php?name=node&op=edit&id=5';
    $page = getBackUrl();
    $_GET = ['back' => 'https://evil.example/'];
    $bad = getBackUrl();
    $_GET = [];
    $_SERVER['HTTP_HX_REQUEST'] = 'true';
    $frag = getBackUrl();
    unset($_SERVER['HTTP_HX_REQUEST']);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $post = getBackUrl();
    $_POST = ['back' => 'https://evil.example/'];
    $evil = getBackUrl();
    $_POST = ['back' => ['x']];
    $list = getBackUrl();
    $_POST = ['back' => $home.'index.php?name=forum'];
    $out['backget'] = [$page, $bad, $frag, $post, $evil, $list, getBackUrl(), getLoginUrl()];
} elseif ($mode === 'getvar') {
    $_POST = [
        'flat' => ['red', '', 'blue'],
        'rows' => ['0' => 'one', '1' => '', '2' => 'three'],
        'lng' => ['ru' => ['_A' => 'Привет', 'plain' => ''], 'de' => ['_A' => 'Hallo']],
        'deep' => ['a' => ['b' => ['c' => 'found']]],
        'name' => 'scalar value',
        'digits' => 'a12b34',
    ];
    $_GET = ['flat' => ['get-one'], 'lng' => ['ru' => ['_A' => 'from get']], 'name' => 'get scalar'];
    $out['all_raw'] = getVar('post', 'flat[]', '');
    $out['all_typed'] = getVar('post', 'flat[]', 'var');
    $out['idx_one'] = getVar('post', 'flat[2]', '');
    $out['idx_empty'] = getVar('post', 'flat[1]', '', 'fallback');
    $out['idx_missing'] = getVar('post', 'flat[9]', '', 'fallback');
    $out['nest_all'] = getVar('post', 'lng[ru][]', '');
    $out['nest_named'] = getVar('post', 'lng[ru][_A]', '');
    $out['nest_other'] = getVar('post', 'lng[de][_A]', '');
    $out['nest_missing'] = getVar('post', 'lng[fr][]', '');
    $out['nest_deep'] = getVar('post', 'deep[a][b][c]', '');
    $out['nest_deep_all'] = getVar('post', 'deep[a][b][]', '');
    $out['nest_get'] = getVar('get', 'lng[ru][_A]', '');
    $out['nest_req'] = getVar('req', 'flat[]', '');
    $out['scalar_key_on_array'] = getVar('post', 'flat', 'raw', 'fallback');
    $out['array_default_scalar_filter'] = getVar('post', 'missing', 'num', []);
    $out['absent'] = [getVar('post', 'missing', 'num', null), getVar('post', 'missing', 'bool', null), getVar('post', 'missing', 'time', null),
        getVar('post', 'digits', 'num', null), getVar('post', 'missing', 'num', ''), getVar('post', 'missing', 'num')];
    $out['branch_untouched'] = getVar('post', 'rows[]', 'raw');
    $_GET['id'] = '101';
    $_GET['op'] = 'view';
    $out['scalar'] = [getVar('post', 'name', 'raw'), getVar('get', 'name', 'raw'), getVar('req', 'name', 'raw'), getVar('get', 'id', 'num'), getVar('req', 'op', 'var'),
        getVar('post', 'digits', 'num'), getVar('get', 'missing', 'num', 7), getVar('get', 'flat', 'var', 'fallback')];
} elseif ($mode === 'comment') {
    $out = getProbeComment();
} elseif ($mode === 'commentread') {
    $out = getProbeCommentRead();
} elseif ($mode === 'forumright') {
    $out = getProbeForumRight();
} elseif ($mode === 'commentwrite') {
    $out = getProbeCommentWrite(false);
} elseif ($mode === 'commentguest') {
    $out = getProbeCommentWrite(true);
} elseif ($mode === 'commenttarget') {
    $out = getProbeCommentTarget();
} elseif ($mode === 'commentstage') {
    $out = getProbeCommentStage2();
} elseif ($mode === 'commentsweep') {
    $out = getProbeCommentSweep();
} elseif ($mode === 'listparity') {
    $out = getProbeListParity();
} elseif ($mode === 'commentthread') {
    $out = getProbeCommentThread();
} elseif ($mode === 'commentnotify') {
    $out = getProbeCommentNotify();
} elseif ($mode === 'commentformat') {
    $out = getProbeCommentFormat();
} elseif ($mode === 'commentfeed') {
    $out = getProbeCommentFeed();
} elseif ($mode === 'votingview') {
    $out = getProbeVotingView();
} elseif ($mode === 'rssview') {
    $out = getProbeRssView();
} elseif ($mode === 'fieldpost') {
    $out = getProbeFieldPost();
} elseif ($mode === 'geoip') {
    $peak = memory_get_peak_usage(true);
    $out['country'] = Geoip::getCountry((string)($conf['geoip_test'] ?? '217.50.80.228'));
    $out['stable'] = ($out['country'] === Geoip::getCountry((string)($conf['geoip_test'] ?? '217.50.80.228')));
    $out['sixte'] = Geoip::getCountry('2001:4860:4860::8888');
    $out['four'] = Geoip::getCountry('8.8.8.8');
    $out['bad'] = Geoip::getCountry('not-an-ip');
    $out['grow'] = memory_get_peak_usage(true) - $peak;
    $out['size'] = is_file(BASE_DIR.'/'.$conf['geoip_country']) ? (int)filesize(BASE_DIR.'/'.$conf['geoip_country']) : 0;
}
while (ob_get_level() > 0) ob_end_clean();
echo json_encode($out, JSON_UNESCAPED_SLASHES);
