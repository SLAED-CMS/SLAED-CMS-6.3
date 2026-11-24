<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

# CLI probe for the file browser of the panel: one page of a directory with its sort, its search and its unused filter, and the way back of an operation
# It lifts getAdminFileShell() and setFileAction() out of their sources and runs them over the real file layer in a scratch upload tree and over stubs for the rest
# The scenario comes base64 encoded, since the shell of Windows strips the quotes of a JSON argument: files (name => [bytes, age in days]), dirs, get, post, rows, refs
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '0');
$pwork = str_replace('\\', '/', (string)($argv[1] ?? ''));
$pcase = json_decode((string)base64_decode((string)($argv[2] ?? '')), true);
$psite = str_replace('\\', '/', dirname(__DIR__, 2));
if ($pwork === '' || !is_array($pcase)) {
    echo json_encode(['error' => 'usage']);
    exit;
}
define('FUNC_FILE', true);
define('ADMIN_FILE', true);
define('BASE_DIR', $psite);
define('UPLOADS_DIR', $pwork.'/uploads');
define('NODE_DIR', UPLOADS_DIR.'/node');
define('CACHE_DIR', $pwork.'/cache');
define('LIST_MAX', 1000);
set_time_limit(30);
$pdone = ['error' => '', 'data' => ['rows' => [], 'full' => 0, 'short' => 0]];

# Cut one top-level function out of a shipped source, define every language constant it names as its own lowered name, and load it into this process
function setProbeLift(string $file, string $func, string $into): void {
    $code = (string)file_get_contents($file);
    $from = strpos($code, "\nfunction ".$func.'(');
    $end = ($from === false) ? false : strpos($code, "\n}\n", $from);
    if ($end === false) throw new RuntimeException('Function '.$func.' was not found');
    $body = substr($code, $from, $end - $from + 3);
    preg_match_all('#(?<![\w$\'>:])_[A-Z][A-Z0-9_]*\b#', $body, $hits);
    foreach (array_unique($hits[0]) as $name) {
        if (!defined($name)) define($name, in_array($name, ['_TIMESHORT', '_TIMESTRING', '_DATESTRING'], true) ? 'Y-m-d' : strtolower($name));
    }
    file_put_contents($into, "<?php\n".$body);
    require $into;
}

# The address of an upload, as the file layer asks it for a full descriptor
function getUploadUrl(string $path): string {
    return 'uploads/'.$path;
}

# The area of every scenario is the upload tree
function getAdminFileMode(string $set = ''): string {
    return 'uploads';
}

# The upload area carries no query of its own
function getAdminFileQuery(): string {
    return '';
}

# The name over the tree
function getAdminFileHome(): string {
    return 'uploads';
}

# The file layer of the scenario over the scratch tree, counting the descriptors it is asked for; the rule takes txt and md below the folder box
function getAdminFileManager(string $mode = ''): FileManager {
    static $man = null;
    if ($man === null) {
        $take = static fn(string $dir, string $ext): bool => str_starts_with($dir, 'box') && in_array($ext, ['txt', 'md'], true);
        $man = new class('uploads', UPLOADS_DIR, ['type' => $take]) extends FileManager {
            public function getFileData(string $path, bool $lite = false): array {
                $GLOBALS['pdone']['data'][$lite ? 'short' : 'full']++;
                return parent::getFileData($path, $lite);
            }
        };
    }
    return $man;
}

# Answer one field of the request of the scenario, a number filtered as the core filters it
function getVar(string $typ, string $name, string $filt = '', mixed $def = ''): mixed {
    $val = $GLOBALS['pcase'][($typ === 'post') ? 'post' : 'get'][$name] ?? null;
    if ($val === null || $val === '' || is_array($val)) return $def;
    return ($filt === 'num') ? (int)preg_replace('#\D#', '', (string)$val) : $val;
}

# The cookie rows of the scenario
function getCookies(string $name): string {
    return ($name === 'rows') ? (string)($GLOBALS['pcase']['rows'] ?? '') : '';
}

# The references of the scenario for the folder box, none for any other
function getAdminFileRefs(string $dir): ?array {
    return (isset($GLOBALS['pcase']['refs']) && str_starts_with($dir, 'box')) ? ['room' => 'box', 'refs' => (array)$GLOBALS['pcase']['refs']] : null;
}

# No folder of the scenario takes an upload
function getAdminUploadRule(string $dir): array {
    return ['ok' => false, 'mod' => '', 'extensions' => '', 'maxbytes' => 0];
}

# The fan of an object is not the subject of a scenario
function getAdminFileActs(array $one): string {
    return '';
}

# Record what the tree is handed instead of drawing it
function getAdminFileNodes(string $dir, ?array $list = null): string {
    $GLOBALS['pdone']['data']['tree'] = ($list === null) ? null : count($list);
    return '';
}

# The properties panel is not the subject of a scenario
function getAdminFileProps(string $path): string {
    return '';
}

# The capability row is not the subject of a scenario
function getAdminFileGrants(): string {
    return '';
}

# The quick links belong to the system area
function getAdminFileLinks(): array {
    return [];
}

# The gallery window is not the subject of a scenario
function getWindowShot(array $data): string {
    return '';
}

# An icon by its own key
function getIconName(string $key): string {
    return $key;
}

# The keys tip is not the subject of a scenario
function getFileKeysView(string $enter, bool $win): array {
    return [];
}

# One token for every scope
function getSiteToken(string $scope = ''): string {
    return 'tok';
}

# A size as its bytes
function filterSize(int|float $size): string {
    return (string)$size;
}

# Record the pager the shell asks for: the page, the pages, the meta and the address of page two
function getTplPagerView(int $num, int $pages, int $maxpg, callable $target, array $meta = []): string {
    $GLOBALS['pdone']['data']['pager'] = ['num' => $num, 'pages' => $pages, 'meta' => $meta, 'two' => $target(2)];
    return ($pages > 1) ? 'pager' : '';
}

# The token of the scenario: present unless it says otherwise
function checkAdminPost(string $scope): bool {
    return !isset($GLOBALS['pcase']['token']) || !empty($GLOBALS['pcase']['token']);
}

# Record the answer of the handler and leave it the way a redirect does
function setRedirect(string $url, bool $refer = false, int $code = 302, string $text = '', bool $warn = false): never {
    $GLOBALS['pdone']['data'] += ['url' => $url, 'text' => $text, 'warn' => $warn];
    throw new LogicException('redirect');
}

final class Logger {
    # Record the journal line of an operation
    public static function addFile(string $level, string $event, array $data = []): void {
        $GLOBALS['pdone']['data']['log'] = $data;
    }
}

final class ProbeTpl {
    # Record the rows a page draws and answer a mark for each
    public function getHtmlFrag(string $name, array $data = []): string {
        if ($name === 'file-browser-row') $GLOBALS['pdone']['data']['rows'][] = (string)$data['pick_value'];
        return ['file-browser-row' => 'r', 'file-browser-tile' => 't'][$name] ?? '';
    }

    # Record what the list and the shell are handed instead of drawing them
    public function getHtmlPart(string $name, array $data = []): string {
        $keys = ($name === 'file-browser-list') ? ['cols', 'pager_html', 'empty', 'rows_html', 'tiles_html']
            : ['dir', 'self_url', 'unused_url', 'unused_text', 'is_unused', 'info_text', 'find_text', 'keep'];
        $GLOBALS['pdone']['data'][($name === 'file-browser-list') ? 'list' : 'shell'] = array_intersect_key($data, array_flip($keys));
        return '';
    }
}

register_shutdown_function(static function (): void {
    global $pdone, $pwork;
    $pdone['data']['left'] = array_values(array_diff(scandir(UPLOADS_DIR.'/box') ?: [], ['.', '..']));
    echo json_encode($pdone);
});
try {
    foreach ([UPLOADS_DIR.'/box', CACHE_DIR, ...array_map(static fn(string $dir): string => UPLOADS_DIR.'/box/'.$dir, (array)($pcase['dirs'] ?? []))] as $dir) {
        if (!is_dir($dir)) mkdir($dir, 0777, true);
    }
    foreach ((array)($pcase['files'] ?? []) as $name => [$size, $age]) {
        file_put_contents(UPLOADS_DIR.'/box/'.$name, str_repeat('x', (int)$size));
        touch(UPLOADS_DIR.'/box/'.$name, time() - (int)$age * 86400);
    }
    require $psite.'/core/classes/filemanager.php';
    $conf = ['pager' => ['arows' => 50, 'aspan' => 10]];
    $admin = [1, 'probe'];
    $afile = 'admin';
    $tpl = new ProbeTpl();
    foreach (['getListLimit', 'getPageSpan'] as $i => $func) setProbeLift($psite.'/core/helpers.php', $func, $pwork.'/lift_h'.$i.'.php');
    foreach (['getAdminFileBack', 'getAdminFilePath', 'getAdminFileLink', 'getAdminFileShot', 'getAdminFileIcon', 'getAdminFileShell'] as $i => $func) {
        setProbeLift($psite.'/core/admin.php', $func, $pwork.'/lift_a'.$i.'.php');
    }
    foreach (['getFileNote', 'setFileAction'] as $i => $func) setProbeLift($psite.'/admin/modules/uploads.php', $func, $pwork.'/lift_u'.$i.'.php');
    try {
        if (isset($pcase['post'])) setFileAction((string)$pcase['post']['op']);
        else getAdminFileShell(!empty($pcase['full']));
    } catch (LogicException) {
    }
} catch (Throwable $err) {
    $pdone['error'] = $err->getMessage().' at '.basename($err->getFile()).':'.$err->getLine();
}
