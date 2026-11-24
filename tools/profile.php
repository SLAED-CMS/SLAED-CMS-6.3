<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

# Decode once the profile fields occ, origin, interest and website of _users a site stored HTML-escaped; they are plain text now and escaped on output alone
# A second decode would spoil a field where a person typed an entity, so fix marks each column it decoded in storage/backup/profile.json and never decodes it again
# A field escaped again by every save loses all its layers; no stored value is ever printed, only the counts, the layers and the lengths
# Usage: php tools/profile.php report - read-only, counts the rows of each column that would change
# Usage: php tools/profile.php fix - decodes the columns not yet marked and marks them
# A one-off for the stands and the production site outside the release archive; production runs fix right after the files of the step are uploaded

if (PHP_SAPI !== 'cli') die('CLI only');

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('MODULE_FILE', true);
define('BASE_DIR', str_replace('\\', '/', dirname(__DIR__)));

# The plain text of a stored field and the number of escaping layers it loses; every decode shortens the text, so the loop ends
function getProfileText(string $text): array {
    $num = 0;
    while (($next = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $text) {
        $text = $next;
        $num++;
    }
    return [$text, $num];
}

# The rows whose field a decode changes; a field without an ampersand holds no entity and is never read
function getProfileRows(Database $db, string $col): array {
    $res = $db->getSqlQuery('SELECT id, '.$col.' FROM '.PREFIX_DB.'_users WHERE '.$col.' LIKE \'%&%\' ORDER BY id');
    if ($res === false) throw new RuntimeException($col.': the fields cannot be read');
    $out = [];
    while ($row = $db->getSqlRow($res)) {
        [$text, $num] = getProfileText((string)$row[1]);
        if ($num) $out[] = ['id' => intval($row[0]), 'old' => (string)$row[1], 'new' => $text, 'num' => $num];
    }
    return $out;
}

# The columns already decoded on this site; a mark file that cannot be read stops the tool, as an empty list would decode twice
function getProfileMarks(): array {
    $file = BACKUP_DIR.'/profile.json';
    if (!is_file($file)) return [];
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data)) throw new RuntimeException('storage/backup/profile.json cannot be read');
    return $data;
}

# Write the marks whole through a temporary file, so a broken write never leaves half a list
function setProfileMarks(array $data): bool {
    $file = BACKUP_DIR.'/profile.json';
    $temp = $file.'.'.bin2hex(random_bytes(6));
    if (file_put_contents($temp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", LOCK_EX) === false) return false;
    if (rename($temp, $file)) return true;
    unlink($temp);
    return false;
}

# Decode one column in one transaction and mark it before the commit; a row saved since the read keeps its new value
function setProfileRows(Database $db, string $col, array $rows, array $marks): int {
    if (!$db->setSqlBegin()) throw new RuntimeException($col.': the transaction cannot be started');
    $done = 0;
    foreach ($rows as $one) {
        $sql = 'UPDATE '.PREFIX_DB.'_users SET '.$col.' = :new WHERE id = :id AND '.$col.' = :old';
        $res = $db->getSqlQuery($sql, ['new' => $one['new'], 'id' => $one['id'], 'old' => $one['old']]);
        if ($res === false) {
            $db->setSqlRollback();
            throw new RuntimeException($col.': row '.$one['id'].' cannot be written, nothing was changed');
        }
        $done += $res->rowCount();
    }
    if (!setProfileMarks($marks + [$col => ['time' => date('Y-m-d H:i:s'), 'rows' => $done]])) {
        $db->setSqlRollback();
        throw new RuntimeException($col.': storage/backup/profile.json cannot be written, nothing was changed');
    }
    if ($db->setSqlCommit()) return $done;
    setProfileMarks($marks);
    throw new RuntimeException($col.': the commit failed, nothing was changed');
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['report', 'fix'], true)) {
    fwrite(STDERR, "Usage: php tools/profile.php report|fix\n");
    exit(1);
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
ob_start();
require BASE_DIR.'/core/system.php';
ob_end_clean();

$todo = 0;
try {
    $marks = getProfileMarks();
    foreach (['occ', 'origin', 'interest', 'website'] as $col) {
        $rows = getProfileRows($db, $col);
        if (isset($marks[$col])) {
            echo $col, ': decoded ', $marks[$col]['time'], ', ', count($rows), ' rows hold an entity now, fix leaves the column alone', PHP_EOL;
            continue;
        }
        $deep = array_count_values(array_column($rows, 'num'));
        ksort($deep);
        $bits = [];
        foreach ($deep as $num => $sum) $bits[] = $sum.' of '.$num;
        $from = array_sum(array_map(fn($v) => mb_strlen($v['old'], 'utf-8'), $rows));
        $into = array_sum(array_map(fn($v) => mb_strlen($v['new'], 'utf-8'), $rows));
        echo $col, ': ', count($rows), ' rows to decode', $rows ? ', by layers '.implode(', ', $bits).', '.$from.' characters become '.$into : '', PHP_EOL;
        $todo += count($rows);
        if ($mode === 'report') continue;
        $done = setProfileRows($db, $col, $rows, $marks);
        $marks = getProfileMarks();
        echo $col, ': ', $done, ' rows decoded and the column marked', PHP_EOL;
    }
} catch (RuntimeException $err) {
    fwrite(STDERR, $err->getMessage().PHP_EOL);
    exit(1);
}
if ($mode === 'report' && $todo) echo 'report: nothing was written, run fix to decode', PHP_EOL;
exit(0);
