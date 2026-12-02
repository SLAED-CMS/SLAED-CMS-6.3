<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('MODULE_FILE') && !defined('ADMIN_FILE')) die('Illegal file access');

define('BLOCK_FILE', true);
define('FUNC_FILE', true);
require_once BASE_DIR.'/core/version.php';

# Sentinel baked into cached HTML and replaced with live generation timing right before output
define('GEN_MARK', "\x02SLGEN\x02");
define('DBG_MARK', "\x02SLDBG\x02");
define('LOAD_MARK', "\x02SLLOAD:");

# The most rows one page of a panel list carries: the cap of an own number and of "all", and the ceiling of the reads of the panel
define('LIST_MAX', 1000);

# The characters from which a value of a narrow column counts as cut: shorter ones fit it, and a mark on every row would say nothing
define('CELL_LONG', 16);

# The versions of the theme contract this release accepts, as the `api` of a theme.json names them; a release that leaves the contract alone leaves the list alone
define('THEME_API', ['8.0']);

# Frozen salt for verifying legacy md5 password hashes; never change it or stored legacy hashes stop matching
define('PASS_SALT', 'IFNMQUVELiBBbGwgcmlnaHRzIHJlc2VydmVkLg==');

# Configuration directory; every directory constant below keeps a value a test probe or a tool defined before the core loads
if (!defined('CONFIG_DIR')) define('CONFIG_DIR', BASE_DIR.'/config');

# Storage directories for internal data
if (!defined('BACKUP_DIR')) define('BACKUP_DIR', BASE_DIR.'/storage/backup');
if (!defined('CACHE_DIR')) define('CACHE_DIR', BASE_DIR.'/storage/cache');
if (!defined('COUNTER_DIR')) define('COUNTER_DIR', BASE_DIR.'/storage/counter');
if (!defined('LOGS_DIR')) define('LOGS_DIR', BASE_DIR.'/storage/logs');
if (!defined('SITEMAP_DIR')) define('SITEMAP_DIR', BASE_DIR.'/storage/sitemap');
if (!defined('CAPTCHA_DIR')) define('CAPTCHA_DIR', BASE_DIR.'/storage/captcha');
if (!defined('UPDATE_DIR')) define('UPDATE_DIR', BASE_DIR.'/storage/update');
if (!defined('LAYOUT_DIR')) define('LAYOUT_DIR', BASE_DIR.'/storage/layout');

# The public part a browser fetches, the document root; an entry of public/ defines it, and a tool or a test without one reads the folder of the project
if (!defined('PUBLIC_DIR')) define('PUBLIC_DIR', BASE_DIR.'/public');

# The one upload root, its public folders and the one sender of every file, which the light path of index.php loads before anything of this file
require_once BASE_DIR.'/core/stream.php';

# Upload root of the Node types below the upload directory, one folder per type
if (!defined('NODE_DIR')) define('NODE_DIR', UPLOADS_DIR.'/node');

# Load the runtime config from local.php or rebuild it under the shared lock; asset maps, SEO graph and logo sizes are derived there, so an asset change needs a rebuild
function getConfig(bool $fresh = false): array {
    $local = CONFIG_DIR.'/local.php';
    $read = static function () use ($local): array {
        if (!is_file($local) || !is_readable($local)) return [];
        $cache = require $local;
        $valid = is_array($cache) && isset($cache['_meta'], $cache['_config']) && is_array($cache['_meta']) && is_array($cache['_config']);
        return ($valid && (($cache['_meta']['cache_version'] ?? 0) === 5)) ? $cache['_config'] : [];
    };
    if (!$fresh && ($conf = $read())) return $conf;
    require_once BASE_DIR.'/core/classes/filemanager.php';
    require_once BASE_DIR.'/core/classes/template.php';
    $lock = FileManager::getPathLock(CONFIG_DIR);
    try {
        if (!$fresh && $lock !== false && ($conf = $read())) return $conf;
        $jour = $fresh ? [] : getConfigJournal();
        $swap = ($jour && !in_array($jour['why'], ['journal', 'backup'], true)) ? $jour['files'] : [];
        $side = $swap ? BACKUP_DIR.'/config/'.$jour['op'].'/'.(($jour['phase'] === 'committed') ? 'new' : 'old') : '';
        $files = glob(CONFIG_DIR.'/*.php') ?: [];
        foreach (array_keys($swap) as $name) $files[] = CONFIG_DIR.'/'.$name;
        $files = array_unique($files);
        sort($files);
        $skip = ['local.php', 'header.php', 'chmod.php'];
        $hash = '';
        $conf = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $skip, true)) continue;
            if (isset($swap[$name])) $file = $side.'/'.$name;
            if (!is_file($file)) continue;
            $data = require $file;
            if (is_array($data)) $conf = array_merge($conf, $data);
            $fhash = sha1_file($file);
            if ($fhash !== false) $hash .= $name.$fhash;
        }
        $conf['dev_mode'] ??= false;
        unset($conf['style']);
        $conf['derived'] = ['version' => Template::getAssetVersions()];
        foreach (glob(PUBLIC_DIR.'/templates/*', GLOB_ONLYDIR) ?: [] as $tdir) {
            $tname = basename($tdir);
            $conf['derived']['assets'][$tname] = [
                'css' => getAssetList($tname, 'css', $conf['css_f'] ?? ''),
                'js' => getAssetList($tname, 'js', $conf['script_f'] ?? ''),
                'font' => getIconFont($tname),
            ];
            $conf['derived']['logo'][$tname] = getImageBox($tdir.'/images/logos/'.($conf['site_logo'] ?? ''));
        }
        if (!empty($conf['graph'])) $conf['derived']['graph'] = getSeoGraph((string)$conf['graph'], []);
        if (!empty($conf['schema'])) {
            try {
                $conf['derived']['schema'] = getSeoJsonItems((string)$conf['schema']);
            } catch (Throwable) {
            }
        }
        $done = false;
        if ($lock !== false && !$jour) {
            $data = [
                '_meta' => [
                    'base_fingerprint' => sha1($hash),
                    'cache_version' => 5,
                    'generated_at' => time(),
                ],
                '_config' => $conf,
            ];
            $fnew = !file_exists($local);
            $done = setConfigSource($local, getConfigCode($data));
            if ($done && $fnew) chmod($local, 0640);
        }
        return ($fresh && !$done) ? [] : $conf;
    } finally {
        FileManager::deletePathLock($lock);
    }
}

# The editor loads before security.php, whose request analysis may consult it; the API takes its router instead, which writes the refusals of security.php too
if (defined('API_FILE')) require_once BASE_DIR.'/core/classes/api/router.php';
else require_once BASE_DIR.'/core/classes/editor.php';
require_once BASE_DIR.'/core/classes/logger.php';

# Load the generated runtime config cache; the version comes from the code, never from a setting the site saved
$conf = getConfig();
$conf['version'] = SL_VERSION.' '.SL_CODENAME;

# The path of the site below its host, from homeurl, with both slashes: every address the core builds starts here, so a page opened at any depth resolves it
if (!defined('HOME_PATH')) define('HOME_PATH', rtrim('/'.trim((string)parse_url((string)($conf['homeurl'] ?? ''), PHP_URL_PATH), '/'), '/').'/');

# Outgoing mail service; the class loads here and is instantiated inside core/security.php, where the database connection is created
require_once BASE_DIR.'/core/classes/mail.php';

# System file include
require_once BASE_DIR.'/core/security.php';

# Server metrics shared by the admin monitor, the scheduler sampler and the presentation module
require_once BASE_DIR.'/core/monitor.php';

require_once BASE_DIR.'/core/classes/geoip.php';
require_once BASE_DIR.'/core/classes/cache.php';
require_once BASE_DIR.'/core/classes/route.php';
# Only the closed class map of Node is registered here; its classes load when a request really uses one of them
require_once BASE_DIR.'/core/classes/node/load.php';

# Helpers include
require_once BASE_DIR.'/core/helpers.php';

# The light core of the API and the light mode of the panel end here, so no part of a page reaches the JSON and no table but the administrators is read on the old schema
if (!defined('API_FILE') && !defined('UPDATE_FILE')) {
    $theme = getTheme();
    if (is_file(PUBLIC_DIR.'/templates/'.$theme.'/index.php')) require_once PUBLIC_DIR.'/templates/'.$theme.'/index.php';
    require_once BASE_DIR.'/core/classes/template.php';
    require_once BASE_DIR.'/core/classes/layout.php';
    require_once BASE_DIR.'/core/classes/parser.php';
    require_once BASE_DIR.'/core/classes/captcha.php';
    require_once BASE_DIR.'/core/classes/oauth.php';
    require_once BASE_DIR.'/core/classes/field.php';
    require_once BASE_DIR.'/core/classes/point.php';
    require_once BASE_DIR.'/core/classes/rating.php';
    require_once BASE_DIR.'/core/classes/comment.php';
    require_once BASE_DIR.'/core/classes/quick.php';
    require_once BASE_DIR.'/core/classes/privat.php';
    $tpl = new Template($theme);
    $prs = new Parser();
    $fld = new Field();
    $pnt = new Point($db, ($conf['update']['points'] ?? '') === '8.0.0' ? ($conf['points'] ?? []) : []);
    $com = new Comment($db, $prs, $pnt, $conf);
    $prv = new Privat($db, $conf);
    if (defined('MODULE_FILE')) {
        require_once BASE_DIR.'/core/user.php';
    } elseif (defined('ADMIN_FILE')) {
        require_once BASE_DIR.'/core/admin.php';
    }
}

# Call an optional theme hook and return only array payloads
function getThemeHookVars(string $hook): array {
    if (!function_exists($hook)) return [];
    $vars = $hook();
    return is_array($vars) ? $vars : [];
}

# Returns a normalized 5-part cron schedule or an empty string when invalid
function getSchedulerSchedule(array|string $job): string {
    $schedule = is_array($job) ? (string)($job['schedule'] ?? '') : (string)$job;
    $schedule = trim(preg_replace('#\s+#', ' ', $schedule));
    if ($schedule === '') return '';
    $parts = explode(' ', $schedule);
    if (count($parts) !== 5) return '';
    [$min, $hour, $mday, $mon, $wday] = $parts;
    if (!checkSchedulerCronField($min, 0, 59)) return '';
    if (!checkSchedulerCronField($hour, 0, 23)) return '';
    if (!checkSchedulerCronField($mday, 1, 31)) return '';
    if (!checkSchedulerCronField($mon, 1, 12)) return '';
    if (!checkSchedulerCronField($wday, 0, 7)) return '';
    return implode(' ', [$min, $hour, $mday, $mon, $wday]);
}

# Returns whether a cron field contains only supported segments in range
function checkSchedulerCronField(string $field, int $min, int $max): bool {
    if ($field === '') return false;
    foreach (explode(',', $field) as $part) {
        $part = trim($part);
        if ($part === '') return false;
        $step = 1;
        if (str_contains($part, '/')) {
            [$part, $steps] = explode('/', $part, 2);
            if (!ctype_digit($steps) || (int)$steps < 1) return false;
            $step = (int)$steps;
        }
        if ($part === '*') continue;
        if (str_contains($part, '-')) {
            [$from, $to] = explode('-', $part, 2);
            if (!ctype_digit($from) || !ctype_digit($to)) return false;
            $from = (int)$from;
            $to = (int)$to;
            if ($from < $min || $to > $max || $from > $to || $step < 1) return false;
            continue;
        }
        if (!ctype_digit($part)) return false;
        $num = (int)$part;
        if ($num < $min || $num > $max) return false;
    }
    return true;
}

# Returns whether a value matches a cron field
function checkSchedulerCronValue(string $field, int $value, int $min, int $max): bool {
    foreach (explode(',', $field) as $part) {
        $part = trim($part);
        if ($part === '') continue;
        $step = 1;
        if (str_contains($part, '/')) {
            [$part, $steps] = explode('/', $part, 2);
            $step = max(1, (int)$steps);
        }
        if ($part === '*') {
            if ((($value - $min) % $step) === 0) return true;
            continue;
        }
        if (str_contains($part, '-')) {
            [$from, $to] = explode('-', $part, 2);
            $from = (int)$from;
            $to = (int)$to;
            if ($value >= $from && $value <= $to && (($value - $from) % $step) === 0) return true;
            continue;
        }
        if ((int)$part === $value) return true;
    }
    return false;
}

# Returns whether a unix timestamp matches an already normalized scheduler cron expression from getSchedulerSchedule
function checkSchedulerCronMatch(string $schedule, int $time): bool {
    $parts = explode(' ', $schedule);
    if (count($parts) !== 5) return false;
    [$min, $hour, $mday, $mon, $wday] = $parts;
    $mins = (int)date('i', $time);
    $hourn = (int)date('G', $time);
    $mdayn = (int)date('j', $time);
    $monn = (int)date('n', $time);
    $wdayn = (int)date('w', $time);
    if (!checkSchedulerCronValue($min, $mins, 0, 59)) return false;
    if (!checkSchedulerCronValue($hour, $hourn, 0, 23)) return false;
    $domany = ($mday === '*');
    $dowany = ($wday === '*');
    $domok = checkSchedulerCronValue($mday, $mdayn, 1, 31);
    $dowok = checkSchedulerCronValue($wday, $wdayn, 0, 7) || ($wdayn === 0 && checkSchedulerCronValue($wday, 7, 0, 7));
    if (!checkSchedulerCronValue($mon, $monn, 1, 12)) return false;
    if ($domany && $dowany) return true;
    if ($domany) return $dowok;
    if ($dowany) return $domok;
    if (!$domok && !$dowok) return false;
    return true;
}

# Returns the current planned run timestamp for a scheduler job based on last execution or current time
function getSchedulerPlannedTime(array $job, array $state = []): int {
    $schedule = getSchedulerSchedule($job);
    if ($schedule === '') return 0;
    $last = (int)($state['last_run'] ?? 0);
    $next = ($last > 0 ? $last : time());
    $next = $next - ($next % 60) + 60;
    $max = $next + (60 * 60 * 24 * 366 * 5);
    while ($next <= $max) {
        if (checkSchedulerCronMatch($schedule, $next)) return $next;
        $next += 60;
    }
    return 0;
}

# Read a scheduler job from config or normalise the given one; built-in jobs get their canonical type and legacy keys drop, so a stale config heals itself
function getSchedulerJob(string $name, ?array $job = null): array {
    global $conf;
    static $map = ['dbbackup' => 'backup', 'filescan' => 'filescan', 'maildrain' => 'maildrain', 'newsletter' => 'newsletter', 'selfcheck' => 'selfcheck', 'sitemap' => 'sitemap',
        'cachegc' => 'cachegc', 'monitor' => 'monitor', 'updatecheck' => 'updatecheck',
        'nodepublish' => 'nodepublish', 'nodesync' => 'nodesync'];
    $read = $job === null;
    if ($read) $job = $conf['scheduler']['jobs'][$name] ?? [];
    if (!is_array($job)) $job = [];
    unset($job['handler']);
    if (isset($map[$name])) {
        $job['type'] = 'system';
        $job['system'] = $map[$name];
    } elseif (isset(getSchedulerModuleJobs()[$name])) {
        $job['type'] = 'system';
        $job['system'] = $name;
    }
    if ($read) $job += ['name' => $name];
    return $job;
}

# Returns all scheduler jobs normalized and sorted by priority and key
function getSchedulerJobs(): array {
    global $conf;
    $arr = [];
    foreach ($conf['scheduler']['jobs'] ?? [] as $key => $val) {
        if (!is_string($key) || $key === '' || !is_array($val)) continue;
        $arr[$key] = getSchedulerJob($key);
    }
    uasort($arr, static function (array $aaa, array $bbb): int {
        $one = (int)($aaa['priority'] ?? 100);
        $two = (int)($bbb['priority'] ?? 100);
        if ($one === $two) return strcmp((string)($aaa['name'] ?? ''), (string)($bbb['name'] ?? ''));
        return $one <=> $two;
    });
    return $arr;
}

# Returns the fields every job state carries; anything else in a state file belongs to the last run of that job and is replaced by it
function getSchedulerFields(): array {
    return ['running' => 0, 'started_at' => 0, 'last_run' => 0, 'last_success' => 0, 'last_status' => 'idle', 'last_message' => '', 'last_error' => '',
        'last_duration' => 0, 'last_trigger' => '', 'fail_count' => 0, 'next_run' => 0, 'next_schedule' => '', 'next_last_run' => 0];
}

# Returns the runtime state for a scheduler job merged with defaults
function getSchedulerState(string $name): array {
    $file = LOGS_DIR.'/scheduler/'.$name.'.json';
    $state = getSchedulerFields();
    if (!is_file($file) || filesize($file) === 0) return $state;
    $json = file_get_contents($file);
    if ($json === false || $json === '') return $state;
    $data = json_decode($json, true);
    if (!is_array($data)) return $state;
    return array_replace($state, $data);
}

# Writes the runtime state for a scheduler job atomically
function setSchedulerState(string $name, array $state): bool {
    $file = LOGS_DIR.'/scheduler/'.$name.'.json';
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) return false;
    return Cache::setBody($file, $json);
}

# Returns the path of the operating system lock file of one job; the file is created once and never deleted, because deleting it would break the lock for a process still holding it
function getSchedulerLockPath(string $name): string {
    return CACHE_DIR.'/locks/scheduler/'.$name.'.lock';
}

# Takes the operating system lock of one job without waiting and returns the open handle, which the caller must hold for as long as it owns the job
function getSchedulerLockHandle(string $name): mixed {
    $file = getSchedulerLockPath($name);
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) return false;
    $lock = fopen($file, 'cb');
    if ($lock === false) return false;
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return false;
    }
    return $lock;
}

# Releases the operating system lock of one job
function deleteSchedulerHandle(mixed $lock): void {
    if (!is_resource($lock)) return;
    flock($lock, LOCK_UN);
    fclose($lock);
}

# Returns whether a process currently owns the job; the operating system lock is the only authority on this, because a crashed process releases it while its JSON still says running
function checkSchedulerLock(string $name): bool {
    $lock = getSchedulerLockHandle($name);
    if ($lock === false) return true;
    deleteSchedulerHandle($lock);
    return false;
}

# Reconcile the state a crashed run left; last_run keeps its value so the job resumes at its next slot, and null means the repair could not be stored
function updateSchedulerCrash(string $name, array $state): ?array {
    $state['running'] = 0;
    $state['started_at'] = 0;
    $state['last_status'] = 'crashed';
    $state['fail_count'] = (int)($state['fail_count'] ?? 0) + 1;
    $state['last_error'] = 'Run ended without releasing the job';
    return setSchedulerState($name, $state) ? $state : null;
}

# Return whether a scheduler job is due; its cached planned time is written only under the lock, because job state is never mutated from a read path
function checkSchedulerDue(string $name, array $job = [], array $state = []): bool {
    if ($job === []) $job = getSchedulerJob($name);
    if ($state === []) $state = getSchedulerState($name);
    if (checkSchedulerLock($name)) return false;
    return checkSchedulerSlot($name, $job, $state);
}

# Return whether the schedule alone puts a job in the past, for a caller already holding the lock whose earlier answer may have been acted on meanwhile
function checkSchedulerSlot(string $name, array $job, array $state): bool {
    if ((int)($job['active'] ?? 0) !== 1) return false;
    $schedule = getSchedulerSchedule($job);
    if ($schedule === '') return false;
    $last = (int)($state['last_run'] ?? 0);
    $cached = ($state['next_schedule'] ?? '') === $schedule && (int)($state['next_last_run'] ?? 0) === $last;
    if ($cached) return ((int)($state['next_run'] ?? 0)) > 0 && (int)$state['next_run'] <= time();
    $next = getSchedulerPlannedTime($job, $state);
    $lock = getSchedulerLockHandle($name);
    if ($lock !== false) {
        $live = getSchedulerState($name);
        if (empty($live['running'])) setSchedulerState($name, array_replace($live, ['next_run' => $next, 'next_schedule' => $schedule, 'next_last_run' => $last]));
        deleteSchedulerHandle($lock);
    }
    return $next > 0 && $next <= time();
}

# Records the start of a run; the caller must already hold the operating system lock of the job, which is what makes this write safe
function setSchedulerStart(string $name, string $type, array $state): bool {
    $state['running'] = 1;
    $state['started_at'] = time();
    $state['last_run'] = time();
    $state['last_trigger'] = $type;
    $state['last_status'] = 'running';
    $state['last_message'] = '';
    $state['last_error'] = '';
    return setSchedulerState($name, $state);
}

# Record the end of a run under the lock; only the state contract and the metrics of this run survive, so numbers of a previous run never linger
function setSchedulerDone(string $name, string $stat, string $mess = '', array $extra = []): bool {
    $state = array_replace(array_intersect_key(getSchedulerState($name), getSchedulerFields()), $extra);
    $done = time();
    $start = (int)($state['started_at'] ?? 0);
    $state['running'] = 0;
    $state['started_at'] = 0;
    $state['last_status'] = $stat;
    $state['last_message'] = $mess;
    $state['last_duration'] = ($start > 0) ? round($done - $start, 2) : 0;
    if ($stat === 'success') {
        $state['last_success'] = $done;
        $state['fail_count'] = 0;
        $state['last_error'] = '';
    } elseif ($stat === 'failed' || $stat === 'crashed') {
        $state['fail_count'] = (int)($state['fail_count'] ?? 0) + 1;
        if ($mess !== '') $state['last_error'] = $mess;
    } else {
        $state['last_error'] = $mess;
    }
    return setSchedulerState($name, $state);
}

# Writes a scheduler heartbeat marker for cron, pseudo-cron, or manual triggers
function addSchedulerHeartbeat(string $type): void {
    $json = json_encode(['trigger' => $type, 'time' => time()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (is_string($json)) Cache::setBody(LOGS_DIR.'/scheduler/heartbeat.json', $json);
}

# Returns whether a recent cron heartbeat exists within the configured timeout
function checkSchedulerCronAlive(): bool {
    global $conf;
    $file = LOGS_DIR.'/scheduler/heartbeat.json';
    if (!is_file($file) || filesize($file) === 0) return false;
    $json = file_get_contents($file);
    if ($json === false || $json === '') return false;
    $data = json_decode($json, true);
    if (!is_array($data) || (($data['trigger'] ?? '') !== 'cron')) return false;
    return (time() - (int)($data['time'] ?? 0)) < max(60, (int)($conf['scheduler']['cron_timeout'] ?? 600));
}

# Return whether the request may run the scheduler; each trigger carries its own credential and an admin session is none, the admin path runs via its module
function checkSchedulerAccess(string $type, string $stok): bool {
    global $conf;
    if ($stok === '') return false;
    if ($type === 'pseudo') return checkSiteToken($stok, 'scheduler');
    if ($type !== 'cron') return false;
    $stkn = (string)($conf['scheduler']['token'] ?? '');
    return $stkn !== '' && hash_equals($stkn, $stok);
}

# Return the endpoint and credential of the async pseudo trigger when a job is due; the credential is separate because a token in a query string leaks into logs
function addSchedulerTrigger(): array {
    global $conf;
    if ((int)($conf['scheduler']['active'] ?? 0) !== 1 || (int)($conf['scheduler']['pseudo'] ?? 0) !== 1) return [];
    if (checkSchedulerCronAlive()) return [];
    $file = LOGS_DIR.'/scheduler/trigger.json';
    $last = 0;
    if (is_file($file) && filesize($file) !== 0) {
        $json = file_get_contents($file);
        $data = $json ? json_decode($json, true) : [];
        if (is_array($data)) $last = (int)($data['time'] ?? 0);
    }
    $cool = max(15, (int)($conf['scheduler']['trigger_cooldown'] ?? 15));
    if ($last > 0 && (time() - $last) < $cool) return [];
    $job = getSchedulerNextJob();
    if (!$job) return [];
    $json = json_encode(['time' => time(), 'job' => (string)($job['name'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || !Cache::setBody($file, $json)) return [];
    return ['url' => HOME_PATH.'index.php?go=3&op=scheduler', 'token' => rawurlencode(getSiteToken('scheduler'))];
}

# Fetches a remote scheduler target through a safe GET request and captures transport errors
function getSchedulerFetch(string $url): array {
    $head = "User-Agent: SLAED Scheduler\r\nAccept: application/json, text/plain, */*\r\n";
    $opts = [
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'ignore_errors' => true,
            'header' => $head,
        ],
    ];
    $ctx = stream_context_create($opts);
    $errs = [];
    set_error_handler(static function (int $errno, string $errstr) use (&$errs): bool {
        $errs[] = $errstr;
        return true;
    });
    $link = fopen($url, 'rb', false, $ctx);
    $body = ($link !== false) ? stream_get_contents($link) : false;
    $meta = ($link !== false) ? stream_get_meta_data($link) : [];
    if (is_resource($link)) fclose($link);
    restore_error_handler();
    $code = 0;
    $wrap = (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) ? $meta['wrapper_data'] : [];
    foreach ($wrap as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$line, $mat)) {
            $code = (int)$mat[1];
            break;
        }
    }
    return [
        'ok' => ($body !== false),
        'code' => $code,
        'body' => ($body === false) ? '' : (string)$body,
        'error' => implode('; ', $errs),
    ];
}

# Executes a custom scheduler job by requesting its configured URL target
function addSchedulerCustom(array $job): array {
    global $conf;
    $url = trim((string)($job['settings']['url'] ?? ''));
    if ($url === '') return ['status' => 'failed', 'message' => 'Custom job URL is empty'];
    if (!preg_match('#^https?://#i', $url)) {
        $base = rtrim((string)($conf['homeurl'] ?? ''), '/');
        if ($base !== '') $url = $base.'/'.ltrim($url, '/');
    }
    $data = getSchedulerFetch($url);
    if (!$data['ok']) {
        $text = ($data['error'] !== '') ? $data['error'] : 'Custom job request failed';
        return ['status' => 'failed', 'message' => $text];
    }
    $text = ($data['code'] > 0) ? 'HTTP '.$data['code'] : 'Request completed';
    return [
        'status' => ($data['code'] >= 400) ? 'failed' : 'success',
        'message' => $text,
        'extra' => [
            'last_remote_code' => $data['code'],
            'last_remote_url' => $url,
        ],
    ];
}

# The roots the self-check watches by address path: the project proves the document root, the four folders hold the secrets
function getPrivateRoots(): array {
    return ['' => BASE_DIR, 'storage' => BASE_DIR.'/storage', 'config' => CONFIG_DIR, 'uploads' => UPLOADS_DIR, 'admin/info' => BASE_DIR.'/admin/info'];
}

# Return the random marker check.txt of a folder, written under a lock when missing or damaged, or an empty string when it cannot be written
function setPrivateMark(string $dir): string {
    $file = $dir.'/check.txt';
    $mark = is_file($file) ? trim((string)file_get_contents($file)) : '';
    if (preg_match('#^[0-9a-f]{32}$#D', $mark)) return $mark;
    $hand = is_dir($dir) ? fopen($file, 'c+b') : false;
    if ($hand === false) return '';
    flock($hand, LOCK_EX);
    $mark = trim((string)stream_get_contents($hand));
    if (!preg_match('#^[0-9a-f]{32}$#D', $mark)) {
        $mark = bin2hex(random_bytes(16));
        if (!ftruncate($hand, 0) || !rewind($hand) || fwrite($hand, $mark) !== 32) $mark = '';
    }
    flock($hand, LOCK_UN);
    fclose($hand);
    return $mark;
}

# Ask each root for its marker over HTTP and judge by the body, never the status: open, closed or unknown; $fetch is the transport seam for tests
function checkPrivateRoots(?array $roots = null, ?callable $fetch = null): array {
    global $conf;
    $fetch ??= 'getSchedulerFetch';
    $base = rtrim((string)($conf['homeurl'] ?? ''), '/');
    $web = (bool)preg_match('#^https?://#i', $base);
    $out = [];
    foreach ($roots ?? getPrivateRoots() as $root => $dir) {
        $url = $base.'/'.ltrim($root.'/check.txt', '/');
        $mark = $web ? setPrivateMark($dir) : '';
        $res = ($mark !== '') ? $fetch($url) : ['ok' => false, 'body' => '', 'error' => $web ? 'The marker cannot be written' : 'The site address is no http(s) URL'];
        $state = empty($res['ok']) ? 'unknown' : (str_contains((string)($res['body'] ?? ''), $mark) ? 'open' : 'closed');
        $out[$root] = ['url' => $url, 'state' => $state, 'error' => ($state === 'unknown') ? (string)($res['error'] ?? '') : ''];
    }
    return $out;
}

# Scheduler job selfcheck: keep the verdict of every root in the job state and fail when a root is not closed
function addSelfCheckTask(): array {
    $list = checkPrivateRoots();
    $bad = array_filter($list, fn(array $v): bool => $v['state'] !== 'closed');
    $mess = implode('; ', array_map(fn(array $v): string => $v['state'].': '.$v['url'].(($v['error'] !== '') ? ' ('.$v['error'].')' : ''), $bad));
    return ['status' => $bad ? 'failed' : 'success', 'message' => $bad ? $mess : count($list).' closed', 'extra' => ['roots' => $list]];
}

# The verdict of the last self-check: none when no check ran within a day, otherwise the addresses of the open and the unknown roots and the time of the run
function getSelfCheckState(): array {
    $state = getSchedulerState('selfcheck');
    $list = is_array($state['roots'] ?? null) ? $state['roots'] : [];
    $out = ['none' => !$list || time() - (int)$state['last_run'] > 86400, 'time' => (int)$state['last_run']];
    foreach (['open', 'unknown'] as $key) $out[$key] = array_column(array_filter($list, fn(mixed $v): bool => is_array($v) && ($v['state'] ?? '') === $key), 'url');
    return $out;
}

# Alerts of the last self-check for the security section: a verdict older than a day counts as none, a clean one gives the all-clear
function getSelfCheckAlert(): string {
    global $tpl;
    $check = getSelfCheckState();
    if ($check['none']) return $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _SEC_CHECK_NONE]);
    $cont = '';
    foreach (['open' => _SEC_CHECK_OPEN, 'unknown' => _SEC_CHECK_UNK] as $key => $text) {
        if ($check[$key]) $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => $text, 'messages' => $check[$key]]);
    }
    if ($cont === '') $cont = $tpl->getHtmlFrag('alert', ['is_warn' => false, 'text' => sprintf(_SEC_CHECK_DONE, date(_TIMESTRING, $check['time']))]);
    return $cont;
}

# Returns the next due scheduler job or null when nothing can run
function getSchedulerNextJob(?string $name = null): ?array {
    if ($name !== null && $name !== '') {
        $job = getSchedulerJob($name);
        if (($job['type'] ?? '') !== 'custom' && ($job['system'] ?? '') === '') return null;
        return checkSchedulerDue($name, $job) ? $job : null;
    }
    foreach (getSchedulerJobs() as $job) {
        $name = (string)($job['name'] ?? '');
        if ($name === '' || (($job['type'] ?? '') !== 'custom' && ($job['system'] ?? '') === '')) continue;
        if (checkSchedulerDue($name, $job)) return $job;
    }
    return null;
}

# Runs the database backup through the Backup class; the class is required here rather than globally, because there is no autoloader for core/classes and this job runs once a day
function addBackupJob(): array {
    global $db, $conf;
    if (empty($conf['security']['log_b'])) return ['status' => 'disabled', 'message' => 'Database backup is disabled in the form of this job'];
    require_once BASE_DIR.'/core/classes/backup.php';
    $sett = $conf['scheduler']['jobs']['dbbackup']['settings'] ?? [];
    return (new Backup($db, ['name' => (string)($conf['db']['name'] ?? '')], is_array($sett) ? $sett : [], BACKUP_DIR))->addDatabaseBackup();
}

# Dispatches a named system scheduler job by key and returns runtime metadata
function addSchedulerSystemJob(string $name): array {
    return match ($name) {
        'backup' => addBackupJob(),
        'filescan' => addFilescanTask(),
        'sitemap' => addSitemapTask(),
        'maildrain' => addMailTask(),
        'newsletter' => updateNewsletter(),
        'cachegc' => addCacheGcTask(),
        'monitor' => addMonitorSample(),
        'nodepublish' => addNodePublishTask(),
        'nodesync' => addNodeSyncTask(),
        'selfcheck' => addSelfCheckTask(),
        'updatecheck' => addUpdateTask(),
        default => addSchedulerModuleJob($name),
    };
}

# Return the jobs modules declare in modules/<name>/scheduler.php, read once per request; the core knows no module job by name
function getSchedulerModuleJobs(): array {
    static $list = null;
    if ($list !== null) return $list;
    $list = [];
    foreach (glob(BASE_DIR.'/modules/*/scheduler.php') ?: [] as $file) {
        $jobs = require $file;
        if (!is_array($jobs)) continue;
        foreach ($jobs as $name => $job) {
            if (is_string($name) && is_array($job) && ($job['run'] ?? null) instanceof Closure && !isset($list[$name])) $list[$name] = ['mod' => basename(dirname($file))] + $job;
        }
    }
    return $list;
}

# Run a job a module declares; while the module is inactive the job is disabled, never failed, so a site that carries its row counts no fault
function addSchedulerModuleJob(string $name): array {
    global $conf;
    $job = getSchedulerModuleJobs()[$name] ?? null;
    if ($job === null) return ['status' => 'failed', 'message' => 'Unknown system job: '.$name];
    if (intval($conf['modules'][$job['mod']]['active'] ?? 0) !== 1) return ['status' => 'disabled', 'message' => 'The module '.$job['mod'].' is not active'];
    return ($job['run'])();
}

# Run the job updatecheck at the minute of this site: with the daily check switched off it is disabled, and only the button of the panel asks the master
function addUpdateTask(): array {
    global $db, $conf;
    if (intval($conf['update']['check']['upcheck'] ?? 1) !== 1) return ['status' => 'disabled', 'message' => 'The daily update check is switched off'];
    $state = getUpdateSite();
    $res = Update::addCheck($db, $conf, $state);
    if (!$res['ok']) return ['status' => 'failed', 'message' => 'The update check failed: '.$res['error']];
    return ['status' => 'success', 'message' => ($res['found'] !== '') ? 'Version '.$res['found'].' is available' : 'No newer version'];
}

# The update state of this site with its id; a new id, of a copied site or a lost state, moves the minute of updatecheck in config/scheduler.php with it
function getUpdateSite(): array {
    global $conf;
    require_once BASE_DIR.'/core/classes/update.php';
    $state = Update::getSite((string)($conf['homeurl'] ?? ''));
    if (empty($state['new']) || !isset($conf['scheduler']['jobs']['updatecheck'])) return $state;
    $data = $conf['scheduler'];
    $data['jobs']['updatecheck']['schedule'] = Update::getCheckTime($state['sid']);
    if (setConfigFile('scheduler.php', $data)) $conf['scheduler'] = $data;
    return $state;
}

# Run the next due or a named scheduler job; none runs during an update install, and a scheduled run asks again under the lock since its due check came before it
function addSchedulerRun(?string $name = null, string $type = 'manual'): array {
    global $conf;
    if ((int)($conf['scheduler']['active'] ?? 0) !== 1) return ['status' => 'disabled', 'message' => 'Scheduler is disabled'];
    if (is_file(UPDATE_DIR.'/client/apply.lock')) return ['status' => 'paused', 'message' => 'An update is being installed'];
    if ($name !== null && $name !== '' && $type === 'manual') {
        $job = getSchedulerJob($name);
        if (($job['system'] ?? '') === '' && ($job['type'] ?? '') !== 'custom') $job = null;
    } else {
        $job = getSchedulerNextJob($name);
    }
    if (!$job) return ['status' => 'idle', 'message' => 'No due jobs'];
    $name = (string)$job['name'];
    $lock = getSchedulerLockHandle($name);
    if ($lock === false) return ['status' => 'locked', 'message' => 'Job is already running', 'job' => $name];
    try {
        $state = getSchedulerState($name);
        if (!empty($state['running'])) {
            $state = updateSchedulerCrash($name, $state);
            if ($state === null) return ['status' => 'failed', 'message' => 'Job state cannot be written, the crashed run was not reconciled', 'job' => $name];
        }
        if ($type !== 'manual' && !checkSchedulerSlot($name, $job, $state)) return ['status' => 'idle', 'message' => 'Another run already covered this slot', 'job' => $name];
        if (!setSchedulerStart($name, $type, $state)) return ['status' => 'failed', 'message' => 'Job state cannot be written, the run was not started', 'job' => $name];
        addSchedulerHeartbeat($type);
        try {
            if (($job['type'] ?? '') === 'custom') {
                $data = addSchedulerCustom($job);
            } else {
                $data = addSchedulerSystemJob($job['system'] ?? '');
            }
            if (!is_array($data)) $data = ['status' => 'failed', 'message' => 'Invalid handler result'];
        } catch (Throwable $error) {
            $data = ['status' => 'failed', 'message' => $error->getMessage()];
        }
        $stat = (string)($data['status'] ?? 'failed');
        $mess = (string)($data['message'] ?? '');
        $extra = (isset($data['extra']) && is_array($data['extra'])) ? $data['extra'] : [];
        if (!setSchedulerDone($name, $stat, $mess, $extra)) {
            $data['status'] = 'failed';
            $data['message'] = trim($mess.' | job state could not be written after the run');
        }
    } finally {
        deleteSchedulerHandle($lock);
    }
    $data['job'] = $name;
    return $data;
}

# Run every due job of one cron or pseudo call once in priority order within the time budget, as a job due every minute would otherwise take every call
function addSchedulerBatch(string $type): array {
    global $conf;
    if ((int)($conf['scheduler']['active'] ?? 0) !== 1) return ['status' => 'disabled', 'message' => 'Scheduler is disabled', 'jobs' => []];
    $exec = intval(ini_get('max_execution_time'));
    $tend = microtime(true) + ((PHP_SAPI === 'cli' || $exec <= 0) ? 120 : max(10, intval($exec * 0.6)));
    $runs = [];
    foreach (getSchedulerJobs() as $job) {
        if (microtime(true) >= $tend) break;
        $name = (string)($job['name'] ?? '');
        if ($name === '' || !checkSchedulerDue($name, $job)) continue;
        $data = addSchedulerRun($name, $type);
        if (($data['status'] ?? '') !== 'idle') $runs[] = ['job' => $name, 'status' => (string)($data['status'] ?? ''), 'message' => (string)($data['message'] ?? '')];
    }
    if (!$runs) return ['status' => 'idle', 'message' => 'No due jobs', 'jobs' => []];
    return ['status' => 'done', 'message' => count($runs).' job(s) run', 'jobs' => $runs];
}

# Render the blocks of one column by weight; the admin block stands first in its column whatever its weight
function getBlocks(string $side, string $fly = ''): void {
    global $db, $conf, $locale, $pos, $bfile, $prs;
    static $barr;
    if ($conf['multilingual'] == 1) {
        $qlang = "AND (lang = :loc OR lang = '')";
        $qargs = ['loc' => $locale];
    } else {
        $qlang = '';
        $qargs = [];
    }
    $pos = strtolower($side[0]);
    $side = $pos;
    if (!isset($barr)) {
        $barr = [];
        Parser::$freeoff = true;
        $sql = 'SELECT id, bkey, title, content, url, bfile, view, expire, action, bpos, which, param FROM '.PREFIX_DB."_blocks WHERE status = '1' ".$qlang;
        $result = $db->getSqlQuery($sql.' ORDER BY weight ASC', $qargs);
        while ([$bid, $bkey, $title, $content, $url, $bfile, $view, $expire, $action, $bpos, $which, $param] = $db->getSqlRow($result)) {
            $bid = intval($bid);
            $content = ($url == '') ? $prs->filterContent($content, true, 'all', 2, '', [], true) : '';
            $view = intval($view);
            $where = explode(',', $which);
            $barr[] = [$bid, $bkey, $title, $content, $url, $bfile, $view, $expire, $action, $bpos, $where, (string)$param];
        }
        usort($barr, static fn(array $one, array $two): int => ($two[1] === 'admin') <=> ($one[1] === 'admin'));
        Parser::$freeoff = false;
    }
    if ($fly != '') {
        $fid = 0;
        $flag = 0;
        $bfile = '';
        if (false === strpos($fly, '-')) {
            $fid = intval($fly);
        } else {
            $bfile = trim($fly);
        }
        $ci = count($barr);
        for ($i = 0; $i < $ci; $i++) {
            if (($fid != 0 && $barr[$i][0] == $fid) || ($bfile != '' && $barr[$i][5] == $bfile)) {
                [$bid, $bkey, $title, $content, $url, $bfile, $view, $expire, $action, $bpos, $where, $param] = $barr[$i];
                $flag = 1;
                break;
            }
        }
        if ($flag == 1) {
            $show = !in_array('flyfix', $where, true) || isBlockShown(array_values(array_diff($where, ['infly'])));
            if ($show && Layout::isViewShown($view, is_user() > 0, is_moder() > 0)) {
                setBlockView($side, $bfile, $title, $content, $bid, $url, $param, (string)$bkey); return;
            }
        }
    } else {
        $ci = count($barr);
        for ($i = 0; $i < $ci; $i++) {
            if ($barr[$i][9] != $side) continue;
            if (isBlockShown($barr[$i][10])) {
                [$bid, $bkey, $title, $content, $url, $bfile, $view, $expire, $action, $bpos, $where, $param] = $barr[$i];
                if ($expire && strtotime($expire) < time()) {
                    if ($action == 'd') {
                        $db->getSqlQuery('UPDATE '.PREFIX_DB."_blocks SET status = '0', expire = NULL WHERE id = :bid", ['bid' => $bid]);
                        continue;
                    } elseif ($action == 'r') {
                        $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_blocks WHERE id = :bid', ['bid' => $bid]);
                        continue;
                    }
                }
                switch ($bkey) {
                    case 'admin':
                    echo adminblock();
                    break;
                    case 'userbox':
                    echo getUserBlock();
                    break;
                    default:
                    if (Layout::isViewShown($view, is_user() > 0, is_moder() > 0)) setBlockView($side, $bfile, $title, $content, $bid, $url, $param, (string)$bkey);
                    break;
                }
            }
        }
    }
}

# Read _blocks.which as the columns read it: all or empty everywhere, home on the home page, ihome there and on its pages, the pages by name elsewhere, otricanie turning it
function isBlockShown(array $where): bool {
    global $name, $home;
    $show = match ($where[0] ?? '') {
        'all', '' => true,
        'infly' => false,
        'home' => $home == 1,
        default => ($where[0] === 'ihome' && $home == 1) || (empty($home) && in_array((string)$name, $where, true)),
    };
    return in_array('otricanie', $where, true) ? !$show : $show;
}

# Get admin module names (stored as names)
function getAdminModuleNames(string $modules): array {
    $list = array_filter(array_map('trim', explode(',', $modules)), 'strlen');
    return array_values(array_unique($list));
}

# Queue one post-response task or return and clear the queue when called without arguments; the shutdown hook backstops exits that skip an explicit drain
function addDeferredTask(?callable $task = null): array {
    static $queue = [];
    static $init = false;
    if ($task !== null) {
        $queue[] = $task;
        if (!$init) {
            $init = true;
            register_shutdown_function('setDeferredTasks');
        }
        return [];
    }
    $out = $queue;
    $queue = [];
    return $out;
}

# Run all queued post-response tracking tasks, releasing the session lock first so the tasks never block the visitor's next request
function setDeferredTasks(): void {
    $tasks = addDeferredTask();
    if ($tasks === []) return;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($tasks as $task) {
        try {
            $task();
        } catch (Throwable $err) {
            if (class_exists('Logger')) Logger::addSite('error', 'Deferred task failed', ['error' => $err->getMessage()]);
        }
    }
}

# Resolve the visitor identity for tracking and queue the session bookkeeping writes for the post-response phase
function updateSessionTrack(int $ctime, string $request, string $name): array {
    global $user, $admin;
    $ip = getIp();
    $url = substr(urlencode($request), 0, 2048);
    $guest = 0;
    $uname = '';
    if (isAdmin()) {
        $uname = filterCutText(filterText($admin[1], 1), 25);
        $guest = 3;
    } elseif (!defined('ADMIN_FILE') && is_user()) {
        $uname = filterCutText(filterText($user[1], 1), 25);
        $guest = 2;
    } elseif (!defined('ADMIN_FILE') && !is_user()) {
        $bname = getVisitBot()['name'];
        if ($bname) {
            $uname = filterCutText(filterText($bname, 1), 25);
            $guest = 1;
        } else {
            $uname = $ip;
            $guest = 0;
        }
    }
    $uid = (!defined('ADMIN_FILE') && is_user()) ? intval($user[0]) : 0;
    $uagent = ($uid) ? filterCutText(getAgent(), 255) : '';
    if ($uid) getUserLastVisit($uid);
    addDeferredTask(static function() use ($ctime, $uname, $guest, $ip, $url, $name, $uid, $uagent): void {
        global $db, $conf;
        $sessf = COUNTER_DIR.'/session.log';
        $sesst = (file_exists($sessf) && filesize($sessf) != 0) ? file_get_contents($sessf) : 0;
        $past = $ctime - intval($conf['sess_t']);
        if ($sesst < $past && (is_dir(COUNTER_DIR) || mkdir(COUNTER_DIR, 0755, true) || is_dir(COUNTER_DIR))) {
            $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_session WHERE time < :past', ['past' => $past]);
            if (file_exists($sessf)) unlink($sessf);
            $fp = fopen($sessf, 'wb');
            fwrite($fp, $ctime);
            fclose($fp);
        }
        if ($uname !== '') {
            if ($uid) {
                $db->getSqlQuery(
                    'UPDATE '.PREFIX_DB.'_users SET ip = :ip, lastvis = NOW(), agent = :agent WHERE id = :uid AND (lastvis IS NULL OR lastvis < NOW() - INTERVAL 60 SECOND)',
                    ['ip' => $ip, 'agent' => $uagent, 'uid' => $uid]
                );
            }
            $sql = 'INSERT INTO '.PREFIX_DB.'_session (uname, time, ip, guest, modul, url) VALUES (:uname, :time, :ip, :guest, :modul, :url)'
                .' ON DUPLICATE KEY UPDATE time = VALUES(time), ip = VALUES(ip), guest = VALUES(guest), modul = VALUES(modul), url = VALUES(url)';
            $db->getSqlQuery($sql, ['uname' => $uname, 'time' => $ctime, 'ip' => $ip, 'guest' => $guest, 'modul' => $name, 'url' => $url]);
        }
    });
    return ['uname' => $uname, 'guest' => $guest];
}

# The last visit of an account as the session found it, read once and kept in the session before a visit or a login moves the column
function getUserLastVisit(int $uid): string {
    global $db, $conf;
    if ($uid < 1) return '';
    $key = $conf['user_c'].'-lastvis';
    $keep = $_SESSION[$key] ?? null;
    if (is_array($keep) && ($keep['uid'] ?? 0) === $uid && is_string($keep['time'] ?? null)) return $keep['time'];
    $res = $db->getSqlQuery('SELECT lastvis FROM '.PREFIX_DB.'_users WHERE id = :uid', ['uid' => $uid]);
    $time = $res ? $res->fetchColumn() : false;
    $_SESSION[$key] = ['uid' => $uid, 'time' => is_string($time) ? $time : ''];
    return $_SESSION[$key]['time'];
}

# Counts the rows of one system table behind an optional WHERE clause; the table comes from the caller's own list, never from input, the clause binds named placeholders
function getTableCount(string $table, string $where = '', array $bind = []): int {
    global $db;
    [$num] = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(id) FROM '.PREFIX_DB.'_'.$table.($where !== '' ? ' WHERE '.$where : ''), $bind));
    return (int)$num;
}

# Reads the running day of statistic.log into named counters, hits and the page load sums (ms, queries, KB) as twenty-four integers each and the session maps parsed
function getStatsToday(): array {
    $file = COUNTER_DIR.'/statistic.log';
    $line = (is_file($file) && is_readable($file)) ? trim((string)file_get_contents($file)) : '';
    $con = ($line !== '') ? explode('|', $line) : [];
    $hrs = static fn(string $field): array => array_map('intval', array_pad(array_slice(($field !== '') ? explode(',', $field) : [], 0, 24), 24, 0));
    return [
        'date' => $con[0] ?? '',
        'hosts' => (int)($con[1] ?? 0),
        'visits' => (int)($con[2] ?? 0),
        'total' => (int)($con[3] ?? 0),
        'home' => (int)($con[6] ?? 0),
        'hours' => $hrs($con[13] ?? ''),
        'session' => getCounterField($con[14] ?? ''),
        'depth' => getCounterField($con[15] ?? ''),
        'gen' => $hrs($con[17] ?? ''),
        'sql' => $hrs($con[18] ?? ''),
        'mem' => $hrs($con[19] ?? ''),
    ];
}

# Reads the last days of the visit history oldest first: one row per archived day from days.log plus the running day from statistic.log, each with its date, unique hosts and visits
function getStatsDays(int $days): array {
    $file = COUNTER_DIR.'/days.log';
    $lines = (is_file($file) && is_readable($file)) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $rows = [];
    foreach ($lines ?: [] as $line) {
        $con = explode('|', trim($line));
        if (count($con) < 3) continue;
        $rows[] = ['date' => $con[0], 'hosts' => (int)$con[1], 'visits' => (int)$con[2]];
    }
    $today = getStatsToday();
    if ($today['date'] !== '') $rows[] = ['date' => $today['date'], 'hosts' => $today['hosts'], 'visits' => $today['visits']];
    return array_slice($rows, -max($days, 1));
}

# The pages of the last sixty minutes from the hits by hour: the part of the hour gone counts from the hour before, which the first hour of a day takes from itself
function getStatsHourRate(array $hours, int $time): float {
    $hour = (int)date('G', $time);
    $part = (int)date('i', $time) / 60;
    $prev = ($hour > 0) ? $hours[$hour - 1] : $hours[0] / max($part, 0.25);
    return $hours[$hour] + $prev * (1 - $part);
}

# Parse a key count field into a normalized map
function getCounterField(string $field): array {
    $vals = [];
    if ($field === '') return $vals;
    foreach (explode(',', $field) as $part) {
        $part = trim($part);
        if ($part === '') continue;
        $bits = explode(':', $part, 2);
        $key = trim((string)($bits[0] ?? ''));
        if ($key === '') continue;
        $val = (int)trim((string)($bits[1] ?? '0'));
        $vals[$key] = ($vals[$key] ?? 0) + $val;
    }
    return $vals;
}

# One counter field of a day: past $max keys the rarest yields to a new one and joins the overflow, as a key kept out could never rise and any client may send a burst of keys
function updateCounterField(string $field, string $key, int $max = 10): string {
    if ($key === '') return $field;
    $vals = array_filter(getCounterField($field), static fn(int $val): bool => $val > 0);
    $oth = $vals['Other'] ?? 0;
    unset($vals['Other']);
    arsort($vals, SORT_NUMERIC);
    if ($key === 'Other') $oth++;
    if ($key !== 'Other' && !isset($vals[$key]) && count($vals) >= $max) $oth += array_pop($vals);
    if ($key !== 'Other') $vals[$key] = ($vals[$key] ?? 0) + 1;
    arsort($vals, SORT_NUMERIC);
    $out = array_map(static fn(int|string $name, int $val): string => $name.':'.$val, array_keys($vals), $vals);
    if ($oth > 0) $out[] = 'Other:'.$oth;
    return implode(',', $out);
}

# Update the 24 hour field, adding $by to one hour: a hit by default, or the figures of the page for the load fields
function updateHoursField(string $field, int $hour, int $by = 1): string {
    $hrs = ($field === '') ? [] : explode(',', $field);
    $hrs = array_pad(array_slice($hrs, 0, 24), 24, 0);
    $hour = max(0, min(23, $hour));
    $hrs[$hour] = (int)$hrs[$hour] + $by;
    foreach ($hrs as $key => $val) {
        $hrs[$key] = (string)((int)$val);
    }
    return implode(',', $hrs);
}

# Return the session depth bucket
function getSessionDepthBucket(int $depth): string {
    if ($depth <= 1) return '1';
    if ($depth <= 3) return '2-3';
    if ($depth <= 7) return '4-7';
    return '8+';
}

# Return the session duration bucket
function getSessionDurationBucket(int $secs): string {
    if ($secs < 30) return '<30s';
    if ($secs <= 180) return '30s-3m';
    if ($secs <= 900) return '3m-15m';
    return '15m+';
}

# The host of a referer as the lists and the counter read it, without www. and m.; none for what a counter field could not hold, as a client sends whatever it likes
function getRefHost(string $ref): string {
    $host = preg_replace('#^(www|m)\.#', '', strtolower((string)parse_url(str_contains($ref, '://') ? $ref : '//'.$ref, PHP_URL_HOST)));
    return preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)+$#D', $host) ? $host : '';
}

# Whether a host is on a list of the settings: an entry with a dot is the end of the domain, one without is a whole part of it, so google is google.fr and t.co is not microsoft.com
function checkHostList(string $host, array $list): bool {
    $parts = explode('.', $host);
    foreach ($list as $key) {
        if (str_contains($key, '.') ? ($host === $key || str_ends_with($host, '.'.$key)) : in_array($key, $parts, true)) return true;
    }
    return false;
}

# The page a visitor enters by as a key of its counter: the marks of an ad and of a highlighted word go, so one page counts once; what the field could not hold is the overflow
function getRefPage(string $uri): string {
    [$path, $line] = array_pad(explode('?', substr($uri, 0, 1024), 2), 2, '');
    parse_str($line, $args);
    $mark = '#^(word|utm_\w+|gclid|fbclid|yclid|ysclid|msclkid|_openstat)$#';
    $args = array_filter($args, static fn(int|string $key): bool => !preg_match($mark, (string)$key), ARRAY_FILTER_USE_KEY);
    $page = (!$args && in_array($path, ['/index.php', '/index.html'], true)) ? '/' : $path.($args ? '?'.http_build_query($args) : '');
    return (strlen($page) <= 100 && preg_match('#^/[\w./%?&=~+-]*$#D', $page)) ? $page : 'Other';
}

# The source of a visit by the lists of the settings of the statistics, AI first as gemini.google.com is no search; a host that is no host or the site itself is direct
function getRefCategory(string $ref): string {
    global $conf;
    $host = getRefHost($ref);
    if ($host === '' || $host === getRefHost((string)($conf['homeurl'] ?? ''))) return 'direct';
    if (checkHostList($host, $conf['statistic']['ai'] ?? [])) return 'ai';
    if (checkHostList($host, $conf['statistic']['search'] ?? [])) return 'search';
    return checkHostList($host, $conf['statistic']['social'] ?? []) ? 'social' : 'referrer';
}

# Parse the user agent into browser with its major version, the family of the browser alone, operating system and device
function getAgentInfo(string $ua, int $guest): array {
    if ($guest === 1 || getBotInfo($ua)['name'] !== '') {
        return ['browser' => 'Bot', 'family' => 'Bot', 'os' => 'Bot', 'device' => 'bot'];
    }
    $browser = 'Other';
    if (preg_match('#(?:edg|edge)/(\d+)#i', $ua, $out)) {
        $browser = 'Edge '.$out[1];
    } elseif (preg_match('#opr/(\d+)#i', $ua, $out)) {
        $browser = 'Opera '.$out[1];
    } elseif (preg_match('#chrome/(\d+)#i', $ua, $out)) {
        $browser = 'Chrome '.$out[1];
    } elseif (preg_match('#firefox/(\d+)#i', $ua, $out)) {
        $browser = 'Firefox '.$out[1];
    } elseif (preg_match('#version/(\d+).*safari#i', $ua, $out) && !preg_match('#(?:chrome|chromium|crios|crmo|edg|edge|opr)/#i', $ua)) {
        $browser = 'Safari '.$out[1];
    } elseif (preg_match('#(?:msie |rv:)(\d+)#i', $ua, $out) && (stripos($ua, 'msie') !== false || stripos($ua, 'trident') !== false)) {
        $browser = 'IE '.$out[1];
    }
    $os = 'Other';
    if (preg_match('#windows nt|windows phone#i', $ua)) {
        $os = 'Windows';
    } elseif (preg_match('#android#i', $ua)) {
        $os = 'Android';
    } elseif (preg_match('#iphone|ipad|ipod#i', $ua)) {
        $os = 'iOS';
    } elseif (preg_match('#mac os x|macintosh#i', $ua)) {
        $os = 'macOS';
    } elseif (preg_match('#linux#i', $ua)) {
        $os = 'Linux';
    }
    $device = 'desktop';
    if (preg_match('#(?:iphone|ipod|windows phone|android.*mobile)#i', $ua)) {
        $device = 'mobile';
    } elseif (preg_match('#ipad#i', $ua) || (preg_match('#android#i', $ua) && !preg_match('#mobile#i', $ua))) {
        $device = 'tablet';
    }
    return ['browser' => $browser, 'family' => explode(' ', $browser)[0], 'os' => $os, 'device' => $device];
}

# Refresh the signed v2 visitor stats cookie in the pre-output phase; it carries only approximate session metrics and the country cache, exact unique counts never read client state
function updateStatsCookie(int $guest): array {
    global $conf;
    $state = ['sess' => null, 'country' => ''];
    if ($guest === 1 || $guest === 3) return $state;
    $ip = getIp();
    $key = getSecret('stats');
    $iph = substr(hash_hmac('sha256', $ip, $key), 0, 16);
    $now = time();
    $sid = '';
    $fst = 0;
    $lst = 0;
    $hits = 0;
    $cc = '';
    $cts = 0;
    $raw = (string)($_COOKIE[$conf['user_c'].'-stats'] ?? '');
    if ($raw !== '' && preg_match('#^[A-Za-z0-9_-]+$#', $raw)) {
        $data = base64_decode(strtr($raw, '-_', '+/'), true);
        $pos = ($data !== false) ? strrpos($data, '|') : false;
        if ($pos !== false && hash_equals(hash_hmac('sha256', substr($data, 0, $pos), $key), substr($data, $pos + 1))) {
            $part = array_pad(explode('|', substr($data, 0, $pos)), 8, '');
            if ($part[0] === 'v2' && preg_match('#^[a-f0-9]{16}$#', $part[1])) {
                [, $sid, $fst, $lst, $hits, $cc, $cts, $oiph] = $part;
                $fst = (int)$fst;
                $lst = (int)$lst;
                $hits = (int)$hits;
                $cts = (int)$cts;
                if ($oiph !== $iph) {
                    $cc = '';
                    $cts = 0;
                }
            }
        }
    }
    if ($sid === '') {
        try {
            $sid = bin2hex(random_bytes(8));
        } catch (Exception) {
            return $state;
        }
    }
    $isnew = ($lst < $now - 1800);
    if ($isnew) {
        $fst = $now;
        $hits = 1;
    } else {
        $hits++;
    }
    $lst = $now;
    $state['sess'] = ['is_new' => $isnew, 'depth' => $hits, 'duration' => max(0, $lst - $fst)];
    if ($cc === '' || $cts < $now - 86400) {
        $cc = class_exists('Geoip') ? Geoip::getCountry($ip) : '';
        $cts = $now;
    }
    $state['country'] = $cc;
    if (!headers_sent()) {
        $body = implode('|', ['v2', $sid, $fst, $lst, $hits, $cc, $cts, $iph]);
        $val = rtrim(strtr(base64_encode($body.'|'.hash_hmac('sha256', $body, $key)), '+/', '-_'), '=');
        setCookies('stats', $now + 31536000, $val);
    }
    return $state;
}

# Write daily statistics under one exclusive statistic.lock; statistic.log is written atomically, unique counters derive from the ips/user sets, rollover aborts on any failure
function updateStatsTrack(string $request, int $guest, array $state): void {
    global $conf, $user;
    $load = getLoadStats();
    $sreferer = getReferer();
    $sreqhom = filterText($request);
    $spath = COUNTER_DIR.'/';
    $slog = $spath.'statistic.log';
    $info = getAgentInfo(getAgent(), $guest);
    $cc = ($state['country'] !== '') ? $state['country'] : (class_exists('Geoip') ? Geoip::getCountry(getIp()) : '');
    $sess = $state['sess'];
    $safeOpen = static function(string $file, string $mode) {
        set_error_handler(static function(): bool {
            return true;
        });
        try {
            $handle = fopen($file, $mode);
        } finally {
            restore_error_handler();
        }
        return $handle ?: false;
    };
    if (!is_dir(COUNTER_DIR) && !mkdir(COUNTER_DIR, 0755, true) && !is_dir(COUNTER_DIR)) return;
    $flk = $safeOpen($spath.'statistic.lock', 'c');
    if ($flk === false) return;
    if (!flock($flk, LOCK_EX)) {
        fclose($flk);
        return;
    }
    try {
        $data = is_file($slog) ? file_get_contents($slog) : '';
        if ($data === false) {
            addErrorFile(_ERR_READ.': '.$slog);
            return;
        }
        $line = trim($data);
        $con = ($line !== '') ? explode('|', $line) : [];
        $today = date('d.m.Y');
        $reqhom = ($sreqhom == '/' || $sreqhom == '/index.html' || $sreqhom == '/index.php') ? 1 : 0;
        $isday = ($con !== [] && $con[0] === $today);
        if (!$isday && $con !== []) {
            $rotate = preg_match('#^\d{2}\.\d{2}\.\d{4}$#', $con[0]) === 1 && substr($con[0], 3) != date('m.Y');
            $sdir = $spath.'statistic';
            $dest = $rotate ? $sdir.'/statistic_'.substr($con[0], 6).'-'.substr($con[0], 3, 2).'.log' : '';
            $done = false;
            if ($rotate && file_exists($dest) && (!is_file($spath.'days.log') || !filesize($spath.'days.log'))) {
                $arch = file_get_contents($dest);
                if ($arch === false || !preg_match('#^'.preg_quote($line, '#').'\r?$#m', $arch)) {
                    addErrorFile('Statistic rotation failed: existing archive misses day '.$con[0]);
                    return;
                }
                $done = true;
            }
            if (!$done) {
                $keep = $line."\n";
                $saved = false;
                $why = 'days.log append';
                $fpd = $safeOpen($spath.'days.log', 'c+');
                if ($fpd) {
                    if (flock($fpd, LOCK_EX)) {
                        $dlog = stream_get_contents($fpd);
                        if ($dlog !== false && $dlog !== '' && !str_ends_with($dlog, "\n")) {
                            $cut = strrpos($dlog, "\n");
                            $len = ($cut === false) ? 0 : $cut + 1;
                            $dlog = ftruncate($fpd, $len) ? substr($dlog, 0, $len) : false;
                        }
                        if ($dlog !== false && preg_match('#^'.preg_quote($line, '#').'\r?$#m', $dlog)) {
                            $saved = true;
                        } elseif ($dlog !== false && preg_match('#^'.preg_quote($con[0], '#').'\|#m', $dlog)) {
                            $why = 'days.log day conflict for '.$con[0];
                        } elseif ($dlog !== false) {
                            fseek($fpd, 0, SEEK_END);
                            $pos = (int)ftell($fpd);
                            if (fwrite($fpd, $keep) === strlen($keep) && fflush($fpd)) {
                                $saved = true;
                            } else {
                                ftruncate($fpd, $pos);
                            }
                        }
                        flock($fpd, LOCK_UN);
                    }
                    fclose($fpd);
                }
                if (!$saved) {
                    addErrorFile('Statistic rollover failed: '.$why);
                    return;
                }
                if ($rotate) {
                    if (!is_dir($sdir) && !mkdir($sdir, 0755, true) && !is_dir($sdir)) {
                        addErrorFile('Statistic rotation failed: archive directory');
                        return;
                    }
                    if (file_exists($dest)) {
                        addErrorFile('Statistic rotation failed: archive already exists for day '.$con[0]);
                        return;
                    }
                    if (!rename($spath.'days.log', $dest)) {
                        addErrorFile('Statistic rotation failed: archive move for day '.$con[0]);
                        return;
                    }
                }
            }
        }
        if (!$isday) {
            if (file_exists($spath.'ips.log') && !unlink($spath.'ips.log')) {
                addErrorFile('Statistic rollover failed: reset ips.log');
                return;
            }
            if (file_exists($spath.'user.log') && !unlink($spath.'user.log')) {
                addErrorFile('Statistic rollover failed: reset user.log');
                return;
            }
        }
        $ip = getIp();
        $uname = ($conf['session'] && $guest == 2 && is_user()) ? filterText(substr((string)($user[1] ?? ''), 0, 25), 1) : '';
        $iplog = is_file($spath.'ips.log') ? file_get_contents($spath.'ips.log') : '';
        if ($iplog === false) {
            addErrorFile(_ERR_READ.': '.$spath.'ips.log');
            return;
        }
        $unlog = is_file($spath.'user.log') ? file_get_contents($spath.'user.log') : '';
        if ($unlog === false) {
            addErrorFile(_ERR_READ.': '.$spath.'user.log');
            return;
        }
        $ipnew = !str_contains(','.$iplog, ','.$ip.',');
        if ($ipnew && !addFile($spath.'ips.log', $ip.',', 'a')) $ipnew = false;
        $unew = $uname !== '' && !str_contains(','.$unlog, ','.$uname.',');
        if ($unew && !addFile($spath.'user.log', $uname.',', 'a')) $unew = false;
        $shost = substr_count($iplog, ',') + ($ipnew ? 1 : 0);
        $suser = substr_count($unlog, ',') + ($unew ? 1 : 0);
        if ($isday) {
            $sengine = ($ipnew && $guest == 1) ? intval(($con[4] ?? 0) + 1) : ($con[4] ?? 0);
            $srefer = ($ipnew && $sreferer && $guest != 1) ? intval(($con[5] ?? 0) + 1) : ($con[5] ?? 0);
            $shome = ($reqhom) ? intval(($con[6] ?? 0) + 1) : ($con[6] ?? 0);
            $wc = $con[0].'|'.$shost.'|'.intval(($con[2] ?? 0) + 1).'|'.intval(($con[3] ?? 0) + 1).'|'.$sengine.'|'.$srefer.'|'.$shome.'|'.$suser;
            $prev = $con;
        } else {
            $ahits = ($con[3] ?? 0) ? intval(($con[3] ?? 0) + 1) : 1;
            $sengine = ($guest == 1) ? 1 : 0;
            $srefer = ($sreferer && $guest != 1) ? 1 : 0;
            $wc = $today.'|'.$shost.'|1|'.$ahits.'|'.$sengine.'|'.$srefer.'|'.$reqhom.'|'.$suser;
            $prev = [];
        }
        $ext = explode('|', $wc);
        $ext[8] = updateCounterField($prev[8] ?? '', $info['family']);
        $ext[9] = updateCounterField($prev[9] ?? '', $info['os']);
        $ext[10] = updateCounterField($prev[10] ?? '', $info['device']);
        $ext[11] = ($cc !== '') ? updateCounterField($prev[11] ?? '', $cc) : ($prev[11] ?? '');
        $ext[12] = ($sess !== null && $sess['is_new']) ? updateCounterField($prev[12] ?? '', getRefCategory($sreferer)) : ($prev[12] ?? '');
        $hour = (int)date('G');
        $ext[13] = updateHoursField($prev[13] ?? '', $hour);
        $ext[14] = ($sess !== null) ? updateCounterField($prev[14] ?? '', $sess['is_new'] ? 'new' : 'returning') : ($prev[14] ?? '');
        $ext[15] = ($sess !== null) ? updateCounterField($prev[15] ?? '', getSessionDepthBucket($sess['depth'])) : ($prev[15] ?? '');
        $ext[16] = ($sess !== null) ? updateCounterField($prev[16] ?? '', getSessionDurationBucket($sess['duration'])) : ($prev[16] ?? '');
        $ext[17] = updateHoursField($prev[17] ?? '', $hour, (int)round($load['gen'] * 1000));
        $ext[18] = updateHoursField($prev[18] ?? '', $hour, $load['qnum']);
        $ext[19] = updateHoursField($prev[19] ?? '', $hour, intdiv($load['mem'], 1024));
        $from = ($sess !== null && $sess['is_new']) ? getRefHost($sreferer) : '';
        $ext[20] = updateCounterField($prev[20] ?? '', $from);
        $ext[21] = ($from !== '') ? updateCounterField($prev[21] ?? '', getRefPage($request), 20) : ($prev[21] ?? '');
        $robot = getVisitBot();
        $ext[22] = updateCounterField($prev[22] ?? '', str_replace(['|', ',', ':'], ' ', $robot['name']), 20);
        $ext[23] = updateCounterField($prev[23] ?? '', $robot['type']);
        $wc = implode('|', $ext);
        if (!Cache::setBody($slog, $wc)) {
            addErrorFile('Statistic counter write failed: statistic.log');
            return;
        }
    } finally {
        flock($flk, LOCK_UN);
        fclose($flk);
    }
}

# Normalize current request parameters for public SEO URLs
function filterCanonicalParams(): array {
    $vars = [];
    $name = getVar('get', 'name', 'var');
    if ($name !== '') $vars['name'] = $name;
    $op = getVar('get', 'op', 'var');
    if ($op !== '') $vars['op'] = $op;
    $id = getVar('get', 'id', 'num');
    if ($id) $vars['id'] = (string)$id;
    $cat = getVar('get', 'cat', 'num');
    if ($cat) $vars['cat'] = (string)$cat;
    $page = getVar('get', 'page', 'num');
    if ($page > 1) $vars['page'] = (string)$page;
    $let = getVar('get', 'let', 'let');
    if ($let !== '') $vars['let'] = $let;
    $uname = getVar('get', 'uname', 'name');
    if ($uname !== '') $vars['uname'] = rawurlencode($uname);
    return $vars;
}

# The absolute address of a page from its route keys, or of an address of the site given from its root or relative to it; an absolute one is answered as it is
function getPublicUrl(array|string $vars = []): string {
    global $conf;
    $base = rtrim((string)($conf['homeurl'] ?? ''), '/');
    if ($vars === []) return $base.'/';
    if (is_string($vars) && preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $vars)) return $vars;
    $path = is_string($vars) ? $vars : getSeoUrl($vars);
    return $base.'/'.(str_starts_with($path, HOME_PATH) ? substr($path, strlen(HOME_PATH)) : ltrim($path, '/'));
}

# One 301 to the address of a page of index.php that answers a GET or HEAD for every reason at once: path, query, num, page 1, scheme, host; url is a _node_legacy target
function setSeoMove(array $seo = []): void {
    global $db, $conf;
    $way = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (PHP_SAPI === 'cli' || defined('ADMIN_FILE') || !in_array($way, ['GET', 'HEAD'], true) || !empty($_SERVER['HTTP_HX_REQUEST']) || http_response_code() >= 400) return;
    if (!isset($_SERVER['REQUEST_URI']) || basename(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''))) !== 'index.php') return;
    if (getVar('req', 'go', 'var') !== '' || !in_array(getVar('req', 'file', 'var'), ['', 'index'], true)) return;
    $keys = array_intersect_key(filterCanonicalParams(), array_flip(['name', 'op', 'id', 'cat', 'uname']));
    $name = $keys['name'] ?? '';
    $op = $keys['op'] ?? '';
    if (array_key_exists('route', $seo)) $keys['route'] = $seo['route'];
    $known = $name === '' || isset($conf['node']['types'][$name]) || isset($conf['modules'][$name]) || (preg_match(Layout::PAGE, $name) === 1 && ($seo['route'] ?? '') !== '');
    $bare = $op !== '' && ($keys['route'] ?? '') === '' && ($name === '' || !(new Route($db))->isRouteReserved($name, $op));
    if (!isset($seo['url']) && (!$known || $bare)) return;
    $drop = ['name', 'op', 'id', 'cat', 'uname'];
    [$path, $query] = array_pad(explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2), 2, '');
    $list = array_values(array_filter(explode('&', $query), fn(string $v): bool => $v !== ''));
    $turn = !($name === 'account' && $op === 'activate');
    if ($turn && in_array('page', array_map(fn(string $v): string => urldecode(explode('=', $v, 2)[0]), $list), true)) $drop[] = 'num';
    $rest = [];
    foreach ($list as $pair) {
        [$raw, $val] = array_pad(explode('=', $pair, 2), 2, '');
        $key = urldecode($raw);
        if ($key === 'num' && $turn && !in_array('num', $drop, true)) [$key, $pair] = ['page', 'page='.$val];
        if (!in_array($key, $drop, true) && ($key !== 'page' || intval(urldecode($val)) > 1)) $rest[] = $pair;
    }
    $want = (string)($seo['url'] ?? getSeoUrl($keys));
    if ($rest) $want .= (str_contains($want, '?') ? '&' : '?').implode('&', $rest);
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $home = parse_url((string)($conf['homeurl'] ?? '')) ?: [];
    $chost = strtolower((string)($home['host'] ?? '')).(isset($home['port']) ? ':'.$home['port'] : '');
    $ssl = !empty($conf['forcessl']) || $secure;
    $site = (!empty($conf['forcehost']) && $chost !== '') ? $chost : $host;
    if ($want === $path.(($query !== '') ? '?'.$query : '') && $ssl === $secure && $site === $host) return;
    setRedirect((($site !== '') ? ($ssl ? 'https' : 'http').'://'.$site : '').$want, false, 301);
}

# Resolve canonical URL and robots defaults for the current frontend request; a page read from the draft of the layout is never indexed
function getSeoRoute(array $seo = []): array {
    global $layout;
    $vars = filterCanonicalParams();
    if (array_key_exists('route', $seo) || http_response_code() >= 400) $vars['route'] = $seo['route'] ?? null;
    $name = $vars['name'] ?? '';
    $op = $vars['op'] ?? '';
    $robot = trim((string)($seo['robots'] ?? ''));
    $canon = trim((string)($seo['canon'] ?? ''));
    $services = ['contact', 'recommend', 'search'];
    $forms = [
        'add', 'activate', 'broc', 'check', 'client', 'edithome', 'favorites',
        'partner', 'passlost', 'preview', 'privat', 'send', 'upload',
    ];
    $noindex = in_array($name, $services, true) || in_array($op, $forms, true) || $op === 'liste' || ($name === 'account' && $op !== 'view');
    if (getVar('get', 'status', 'num') || ($layout instanceof Layout && $layout->isDraft())) $noindex = true;
    $status = http_response_code();
    if ($status >= 400) $noindex = true;
    $iscanon = !$noindex;
    if ($robot === '') {
        $robot = $noindex ? 'noindex, follow' : 'index, follow';
    }
    if (stripos($robot, 'noindex') !== false) $iscanon = false;
    if ($canon !== '') {
        $canon = getPublicUrl($canon);
    } elseif ($iscanon) {
        $canon = getPublicUrl($vars);
    }
    return [
        'robot' => $robot,
        'canon' => $canon,
        'iscanon' => $iscanon && $canon !== '',
        'siteurl' => getPublicUrl($vars),
        'kind' => $noindex ? 'utility' : (($name === 'account' && $op === 'view') ? 'profile' : ''),
    ];
}

# One line of the head; a title is plain text and keeps a typed tag as words, so markup is cut only from a text marked $html
function filterSeoText(string $text, bool $html = false): string {
    if ($html) $text = strip_tags(preg_replace('#<[^>]+>#u', ' ', $text) ?? $text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
}

# Join unique non-empty title segments while preserving their first occurrence and display order
function getSeoTitle(array $parts, string $sep): string {
    $out = [];
    $seen = [];
    foreach ($parts as $part) {
        $part = filterSeoText((string)$part);
        if ($part === '') continue;
        $key = function_exists('mb_strtolower') ? mb_strtolower($part, 'UTF-8') : strtolower($part);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $out[] = $part;
    }
    return implode(' '.$sep.' ', $out);
}

# The title of a site page: the site and its slogan at the start, else the page with its category, the asked word, letter, pages and operation, the module and the site
function getHeadTitle(array $seo): string {
    global $home, $conf, $op;
    $sep = urldecode($conf['defis']);
    $site = filterSeoText((string)($conf['sitename'] ?? ''));
    $slogan = filterSeoText((string)($conf['slogan'] ?? ''));
    $headline = filterSeoText((string)($seo['title'] ?? $site));
    if ($home) return getSeoTitle(mb_strlen($slogan, 'UTF-8') <= 60 ? [$site, $slogan] : [$site], $sep);
    if (!$conf['ltitle']) return $headline;
    $ctitle = filterSeoText((string)($seo['ctitle'] ?? ''));
    $parts = $headline !== $site ? [$headline, $ctitle] : [$ctitle];
    $word = getVar('get', 'word', 'word');
    if ($word !== '') $parts[] = $word;
    $let = getVar('get', 'let', 'let');
    if ($let !== '') $parts[] = $let;
    $page = getVar('get', 'page', 'num');
    if ($page) $parts[] = _PAGE.' '.$page;
    $com = getVar('get', 'com', 'num');
    if ($com) $parts[] = _COMMENTS.' '.$com;
    $ops = ['best' => _BEST, 'pop' => _POP, 'liste' => _LIST, 'add' => _ADD];
    if (isset($ops[$op ?? ''])) $parts[] = $ops[$op];
    $parts[] = getModuleName($conf['name']);
    $parts[] = $site;
    return getSeoTitle($parts, $sep);
}

# Encode one structured-data object without unsafe HTML-significant JSON characters
function getSeoJson(array $data): string {
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    $flags |= JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
    return json_encode($data, $flags);
}

# Decode every JSON-LD object from one configurable script template for safe re-encoding
function getSeoJsonItems(string $html): array {
    $pat = '#<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is';
    $hits = preg_match_all($pat, $html, $rows);
    if (!$hits) throw new UnexpectedValueException('Schema template does not contain JSON-LD');
    $rest = preg_replace($pat, '', $html);
    if (trim((string)$rest) !== '') throw new UnexpectedValueException('Schema template contains markup outside JSON-LD scripts');
    $items = [];
    foreach ($rows[1] as $json) {
        $data = json_decode(trim($json), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)) throw new UnexpectedValueException('Schema JSON-LD must decode to an object');
        $items[] = $data;
    }
    return $items;
}

# Replace legacy placeholders only in decoded structured-data string values
function setSeoJsonVars(array $data, array $vars): array {
    foreach ($data as $key => $val) {
        if (is_array($val)) {
            $data[$key] = setSeoJsonVars($val, $vars);
        } elseif (is_string($val)) {
            $data[$key] = str_replace(array_keys($vars), array_values($vars), $val);
        }
    }
    return $data;
}

# Decode configurable Open Graph meta tags into property values for safe template rendering
function getSeoGraph(string $html, array $vars): array {
    preg_match_all('#<meta\b[^>]*>#is', $html, $rows);
    $data = [];
    foreach ($rows[0] ?? [] as $tag) {
        if (!preg_match('#\bproperty\s*=\s*(["\'])(og:[^"\']+)\1#i', $tag, $prop)) continue;
        if (!preg_match('#\bcontent\s*=\s*(["\'])(.*?)\1#is', $tag, $cont)) continue;
        $valu = html_entity_decode($cont[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $data[$prop[2]] = str_replace(array_keys($vars), array_values($vars), $valu);
    }
    return $data;
}

# Build the route-level structured-data object from explicit page facts
function getSeoSchema(string $kind, array $seo, bool $ishome = false): array {
    $types = [
        'website' => $ishome ? 'WebSite' : 'WebPage',
        'collection' => 'CollectionPage',
        'article' => 'Article',
        'news' => 'NewsArticle',
        'product' => 'WebPage',
        'forum' => 'WebPage',
        'profile' => 'WebPage',
        'utility' => 'WebPage',
    ];
    $data = [
        '@context' => 'https://schema.org',
        '@type' => $types[$kind] ?? 'WebPage',
        'name' => $seo['title'],
        'url' => $seo['url'],
    ];
    if ($seo['desc'] !== '') $data['description'] = $seo['desc'];
    if ($seo['img'] !== '') $data['image'] = $seo['img'];
    if (in_array($kind, ['article', 'news'], true)) {
        $data['headline'] = $seo['title'];
        if ($seo['time'] !== '') $data['datePublished'] = $seo['time'];
        if ($seo['mtime'] !== '') $data['dateModified'] = $seo['mtime'];
        if ($seo['author'] !== '') {
            $isorg = strcasecmp($seo['author'], $seo['site']) === 0;
            $data['author'] = ['@type' => $isorg ? 'Organization' : 'Person', 'name' => $seo['author']];
            if ($isorg) $data['author']['url'] = $seo['home'];
        }
        $data['publisher'] = [
            '@type' => 'Organization',
            'name' => $seo['site'],
            'url' => $seo['home'],
            'logo' => ['@type' => 'ImageObject', 'url' => $seo['logo']],
        ];
        $data['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $seo['url']];
    }
    return $data;
}

# Return the category map of one or all modules from the data cache plus a request copy; titles are raw, callers apply getConst() and escaping at their boundary
function getCategoryMap(string $mod = ''): array {
    global $db;
    static $maps = [];
    $key = ($mod === '') ? '*' : $mod;
    if (isset($maps[$key])) return $maps[$key];
    $file = Cache::getFile(['catmap', 'path', $key], 'json');
    if (Cache::isFresh($file, 86400)) {
        $data = json_decode(Cache::getBody($file), true);
        if (is_array($data)) return $maps[$key] = $data;
    }
    $where = ($mod !== '') ? ' WHERE c.modul = :modul' : '';
    $pars = ($mod !== '') ? ['modul' => $mod] : [];
    $res = $db->getSqlQuery('SELECT c.id, c.title, c.parent, c.ordern, c.img, r.path FROM '.PREFIX_DB.'_categories AS c'
        .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'cat\' AND r.oid = c.id AND r.cur = 1'.$where, $pars);
    $map = [];
    while ([$cid, $title, $parent, $ordern, $img, $path] = $db->getSqlRow($res)) {
        $map[(int)$cid] = ['title' => (string)$title, 'parent' => (int)$parent, 'ordern' => (int)$ordern, 'img' => (string)$img, 'path' => (string)$path];
    }
    Cache::setBody($file, json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $maps[$key] = $map;
}

# Drop the stored category maps of one module and of all modules with the Node counts built on them; every writer of a category title, parent, order, icon or path calls it
function deleteCategoryMap(string $mod): void {
    foreach (array_unique([$mod, '*']) as $key) {
        $file = Cache::getFile(['catmap', 'path', $key], 'json');
        if ($file !== '' && is_file($file)) unlink($file);
    }
    deleteNodeCountMap($mod);
}

# The counts of the header of a Node list for its reader, kept per type and readable set until a write, a type change or the next publication or expiry
function getNodeCountMap(NodeType $type, NodeQuery $query): array {
    $set = $query->getNodeReadSet($type);
    if ($set === '') return $query->getNodeTally($type);
    $file = Cache::getFile(['nodecount', $type->name], 'json');
    $data = Cache::isFresh($file, 86400) ? json_decode(Cache::getBody($file), true) : null;
    $good = is_array($data) && ($data['ver'] ?? 0) === $type->version && is_int($data['until'] ?? null) && ($data['until'] === 0 || time() < $data['until']);
    if ($good && is_array($data['sets'][$set] ?? null)) return $data['sets'][$set];
    $out = $query->getNodeTally($type);
    $data = $good ? $data : ['ver' => $type->version, 'until' => 0, 'sets' => []];
    $ends = array_filter([$data['until'], $out['until']]);
    $data['until'] = $ends ? min($ends) : 0;
    $data['sets'][$set] = $out;
    Cache::setBody($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $out;
}

# Drop the stored counts of one Node list; every writer of a material of the type and every drop of its category map calls it
function deleteNodeCountMap(string $mod): void {
    $file = Cache::getFile(['nodecount', $mod], 'json');
    if ($file !== '' && is_file($file)) unlink($file);
}

# Build a visible module/category/page breadcrumb trail as BreadcrumbList data
function getSeoBreadcrumbSchema(string $name, int $cid, string $title, string $url): array {
    if ($name === '' || $cid < 1) return [];
    $cats = getCategoryMap($name);
    $chain = [];
    $cur = $cid;
    $guard = 0;
    while ($cur && isset($cats[$cur]) && $guard++ < 50) {
        $chain[] = $cur;
        $cur = $cats[$cur]['parent'];
    }
    $chain = array_reverse($chain);
    if (!$chain) return [];
    $items = [];
    $pos = 1;
    $items[] = [
        '@type' => 'ListItem',
        'position' => $pos++,
        'name' => filterSeoText(getModuleName($name)),
        'item' => getPublicUrl(['name' => $name]),
    ];
    foreach ($chain as $id) {
        $items[] = [
            '@type' => 'ListItem',
            'position' => $pos++,
            'name' => filterSeoText(getConst($cats[$id]['title'])),
            'item' => getPublicUrl(['name' => $name, 'cat' => $id]),
        ];
    }
    if ($title !== '' && $title !== filterSeoText(getConst($cats[$cid]['title']))) {
        $items[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $title, 'item' => $url];
    }
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
}

# Sweep cache files older than Cache::KEEP and logins older than 90 days, a thousand rows a statement, as a scheduler job and report what it removed
function addCacheGcTask(): array {
    global $db;
    $num = Cache::deleteStale(CACHE_DIR.'/data', Cache::KEEP) + Cache::deleteStale(CACHE_DIR.'/templates', Cache::KEEP);
    $rows = 0;
    do {
        $del = $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_login_log WHERE time < NOW() - INTERVAL 90 DAY LIMIT 1000') ? intval($db->getSqlAffected()) : 0;
        $rows += $del;
    } while ($del === 1000);
    return ['status' => 'success', 'message' => 'Removed '.$num.' cache files and '.$rows.' logins'];
}

# Keep the server sample going once a minute while no panel polls it; a sample older than the interval of the panel and a minute means the writer is stuck or failing
function addMonitorSample(): array {
    $snap = getMonitorSample(true);
    $mess = 'Monitor sample of '.($snap['sampled_at'] > 0 ? date('Y-m-d H:i:s', $snap['sampled_at']) : 'never').': CPU '.$snap['cpu_p'].'%, RAM '.$snap['mem']['percent'].'%';
    return ['status' => (time() - $snap['sampled_at'] > getLiveEvery('panel') + 60) ? 'failed' : 'success', 'message' => $mess];
}

# Return the RSS feeds of the site by name, every active Node type with the rss integration; feed links read this list, so none names a feed the route refuses
function getRssFeeds(): array {
    $out = [];
    foreach (getNodeTypeMap() as $key => $type) if ($type->active && $type->settings['integrations']['rss']) $out[$key] = getModuleName($key);
    return $out;
}

# Render the page head, the icon font preloaded at its @font-face address, and track the visit once, though a 404 renders a head again; a category title shows only to its readers
function setHead(array $seo = []): void {
    global $db, $home, $conf, $user, $name, $theme, $tpl, $afile, $adminpage, $adminvars, $sitepage, $sitevars, $locale, $layout, $prs;
    static $kept = false;
    setSeoMove($seo);
    $name = $name ?? '';
    $ctime = time();
    $request = $_SERVER['REQUEST_URI'] ?? getenv('REQUEST_URI') ?: '';
    if (!$kept) {
        $kept = true;
        $guest = $conf['session'] ? updateSessionTrack($ctime, $request, $name)['guest'] : ((getVisitBot()['name'] !== '') ? 1 : 0);
        if ($conf['statistic']['stat']) {
            $stats = updateStatsCookie($guest);
            addDeferredTask(static fn() => updateStatsTrack($request, $guest, $stats));
        }
    }
    $hcid = (int)($seo['cid'] ?? getVar('get', 'cat', 'num', 0));
    if (!isset($seo['cid']) && $hcid > 0 && !defined('ADMIN_FILE')) {
        $ntype = getNodeTypeMap()[$name] ?? null;
        try {
            $lang = $conf['multilingual'] ? " AND (lang = :lang OR lang = '')" : '';
            $pars = ['id' => $hcid, 'mod' => $name] + ($conf['multilingual'] ? ['lang' => $locale] : []);
            $res = $ntype ? null : $db->getSqlQuery('SELECT pread FROM '.PREFIX_DB.'_categories WHERE id = :id AND modul = :mod'.$lang, $pars);
            $pread = $res ? $res->fetchColumn() : false;
            $open = $ntype ? getNodeReader($ntype)->checkNodeCategory($ntype, $hcid) : (is_string($pread) && is_acess($pread));
        } catch (NodeException) {
            $open = false;
        }
        if (!$open) $hcid = 0;
    }
    $licens = getLicenseHtml();
    $strmeta = '<meta charset="'._CHARSET.'">'."\n".$tpl->getHtmlFrag('head-meta', ['name' => 'sl-token', 'content' => getSiteToken()]);
    $strlink = $stscript = '';
    if (!defined('ADMIN_FILE')) {
        $seomap = getSeoRoute($seo);
        $site = filterSeoText((string)($conf['sitename'] ?? ''));
        $slogan = filterSeoText((string)($conf['slogan'] ?? ''));
        $headline = filterSeoText((string)($seo['title'] ?? $site));
        $ctitle = filterSeoText((string)($seo['ctitle'] ?? ''));
        $desc = array_key_exists('desc', $seo) ? filterSeoText((string)$seo['desc'], true) : ($home ? $slogan : '');
        $author = filterSeoText((string)($seo['author'] ?? ''));
        $time = trim((string)($seo['time'] ?? ''));
        $mtime = trim((string)($seo['mtime'] ?? ''));
        $tstamp = $time !== '' ? strtotime($time) : false;
        $mstamp = $mtime !== '' ? strtotime($mtime) : false;
        $tiso = $tstamp !== false ? date('c', $tstamp) : '';
        $miso = $mstamp !== false ? date('c', $mstamp) : '';
        $tbase = rtrim((string)$conf['homeurl'], '/').'/templates/'.$theme.'/images/';
        $logo = $tbase.'logos/'.$conf['site_logo'];
        $share = (preg_match('#\.svgz?$#i', $logo) && is_file(PUBLIC_DIR.'/templates/'.$theme.'/images/share.png')) ? $tbase.'share.png' : $logo;
        $simg = trim((string)($seo['img'] ?? ''));
        $img = ($simg !== '' && !preg_match('#\.svgz?(?:[?&\#]|$)#i', $simg)) ? $simg : $share;
        $kind = $home ? 'website' : trim((string)($seo['kind'] ?? ($seomap['kind'] ?: 'website')));
        $ogmap = ['article' => 'article', 'news' => 'article', 'forum' => 'article', 'product' => 'product', 'profile' => 'profile'];
        $type = $ogmap[$kind] ?? 'website';
        $purl = $seomap['iscanon'] ? $seomap['canon'] : $seomap['siteurl'];
        $title = getHeadTitle($seo);
        $strmeta .= $tpl->getHtmlFrag('head-title', ['title' => $title]);
        if ($author !== '') $strmeta .= $tpl->getHtmlFrag('head-meta', ['name' => 'author', 'content' => $author]);
        if ($desc !== '') $strmeta .= $tpl->getHtmlFrag('head-meta', ['name' => 'description', 'content' => $desc]);
        $strmeta .= $tpl->getHtmlFrag('head-meta', ['name' => 'robots', 'content' => $seomap['robot']]);
        $strmeta .= $tpl->getHtmlFrag('head-meta', ['name' => 'generator', 'content' => 'SLAED CMS']);
        $from = ['[homeurl]', '[site]', '[logo]', '[loc]', '[time]', '[mtime]', '[title]', '[desc]', '[img]', '[ctitle]', '[type]', '[url]', '[headline]', '[author]'];
        $raw = [$conf['homeurl'], $site, $logo, _LOCALE, $tiso, $miso, $title, $desc, $img, $ctitle, $type, $purl, $headline, $author];
        $gvars = array_combine($from, array_map('strval', $raw)) ?: [];
        $jvars = $gvars;
        if (!empty($conf['agraph'])) {
            $graph = ['og:site_name' => $site, 'og:locale' => _LOCALE, 'og:title' => $title, 'og:image' => $img, 'og:type' => $type, 'og:url' => $purl];
            if ($desc !== '') $graph['og:description'] = $desc;
            if (!empty($conf['graph'])) {
                $gset = $conf['derived']['graph'] ?? getSeoGraph((string)$conf['graph'], []);
                foreach ($gset as $gkey => $gval) $gset[$gkey] = str_replace(array_keys($gvars), array_values($gvars), $gval);
                $graph = array_replace($graph, $gset);
            }
            foreach ($graph as $prop => $value) {
                $strmeta .= $tpl->getHtmlFrag('head-meta', [
                    'is_property' => true,
                    'property' => $prop,
                    'content' => $value,
                ]);
            }
        }
        if ($seomap['iscanon']) $strlink .= $tpl->getHtmlFrag('head-link', ['rel' => 'canonical', 'href' => $seomap['canon'], 'type' => '', 'title' => '']);
        if ($conf['rss']['act']) {
            $feeds = getRssFeeds();
            $rmod = isset($feeds[$conf['name'] ?? '']) ? $conf['name'] : trim(explode(',', $conf['module'])[0]);
            if (isset($feeds[$rmod])) {
                $rurl = $conf['homeurl'].'/index.php?go=rss&name='.$rmod;
                $strlink .= $tpl->getHtmlFrag('head-link', ['rel' => 'alternate', 'href' => $rurl, 'type' => 'application/rss+xml', 'title' => $conf['sitename'].' - '._RSS]);
            }
            $fieldc = explode('||', $conf['rss']['rss']);
            foreach ($fieldc as $val) {
                if ($val != '') {
                    $out = explode('|', $val);
                    if ($out[0] != '0' && $out[1] != '0' && $out[2] == '1') $strlink .= $tpl->getHtmlFrag('head-link', [
                        'rel' => 'alternate',
                        'href' => $out[1],
                        'type' => 'application/rss+xml',
                        'title' => $out[0],
                    ]);
                }
            }
        }
        $strlink .= $tpl->getHtmlFrag('head-link', [
            'rel' => 'search',
            'href' => $conf['homeurl'].'/index.php?go=search',
            'type' => 'application/opensearchdescription+xml',
            'title' => $conf['sitename'].' - '._SEARCH,
        ]);
        if (!empty($conf['aschema'])) {
            $sdata = [
                'title' => $home ? $site : $headline, 'desc' => $desc, 'url' => $purl, 'img' => $simg, 'author' => $author,
                'time' => $tiso, 'mtime' => $miso, 'site' => $site, 'home' => rtrim((string)$conf['homeurl'], '/'), 'logo' => $logo,
            ];
            $items = [getSeoSchema($kind, $sdata, (bool)$home)];
            if ($home) $items[] = getSeoSchema('website', $sdata);
            $bread = getSeoBreadcrumbSchema($name, $hcid, $headline, $purl);
            if ($bread) $items[] = $bread;
            if (!empty($conf['schema'])) {
                try {
                    $custom = $conf['derived']['schema'] ?? getSeoJsonItems((string)$conf['schema']);
                    foreach ($custom as $item) $items[] = setSeoJsonVars($item, $jvars);
                } catch (Throwable $e) {
                    static $bad = [];
                    $hash = sha1((string)$conf['schema']);
                    if (!isset($bad[$hash]) && class_exists('Logger')) Logger::addSite('error', 'Invalid Schema.org template', ['error' => $e->getMessage()]);
                    $bad[$hash] = true;
                }
            }
            $extra = $seo['jsonld'] ?? [];
            if (is_array($extra) && isset($extra['@type'])) $extra = [$extra];
            if (is_array($extra)) {
                foreach ($extra as $item) if (is_array($item)) $items[] = $item;
            }
            foreach ($items as $item) {
                $stscript .= $tpl->getHtmlFrag('head-script-inline', [
                    'is_jsonld' => true,
                    'json_html' => getSeoJson($item),
                ]);
            }
        }
    }
    $favicon = 'templates/'.(defined('ADMIN_FILE') ? 'admin' : $theme).'/images/favicon.svg';
    if (is_file(PUBLIC_DIR.'/'.$favicon)) {
        $strlink .= $tpl->getHtmlFrag('head-link', ['rel' => 'shortcut icon', 'href' => HOME_PATH.$favicon, 'type' => 'image/svg+xml', 'title' => '']);
    }
    $font = $conf['derived']['assets'][$theme]['font'] ?? getIconFont($theme);
    if ($font !== '') {
        $strlink .= $tpl->getHtmlFrag('head-link', [
            'rel' => 'preload', 'href' => HOME_PATH.$font, 'type' => 'font/woff2', 'title' => '', 'as' => 'font', 'crossorigin' => 'anonymous',
        ]);
    }
    $strlink .= doCss();
    $script = doScript().$stscript;
    if (defined('ADMIN_FILE')) {
        $adlogo = basename((string)($conf['admin_logo'] ?? 'slaed-logo-wordmark-gradient-blue.svg'));
        $adpath = getThemeFilePath('images/logos/'.$adlogo);
        if (!is_file(PUBLIC_DIR.'/'.$adpath)) $adpath = getThemeFilePath('images/logos/slaed-logo-wordmark-gradient-blue.svg');
        $adminvars = [
            'theme' => getTheme(),
            'mode' => getThemeMode(),
            'is_still' => isThemeFlag('still'),
            'is_rail' => isThemeFlag('rail'),
            'is_dock_off' => isThemeFlag('dock-off'),
            'sound_url' => getThemeFileUrl('sound/'),
            'live_note' => getLiveEvery('note'),
            'release' => implode('.', array_slice(explode('.', SL_VERSION), 0, 2)),
            'codename' => SL_CODENAME,
            'lang' => substr(_LOCALE, 0, 2),
            'sitename' => $conf['sitename'] ?? '',
            'homeurl' => $conf['homeurl'] ?? '',
            'slogan' => $conf['slogan'] ?? '',
            'meta' => $strmeta,
            'links' => $strlink,
            'scripts' => $script,
            'license' => $licens,
            'head_html' => '',
            'menu' => '',
            'mode_html' => '',
            'admin_blocks' => '',
            'login' => '',
            'content' => '',
            'foot_html' => '',
            'blocks_left' => '',
            'blocks_right' => '',
            'blocks_down' => '',
            'debug_html' => '',
            'adlogo' => HOME_PATH.$adpath,
            'adhome' => HOME_PATH.$afile.'.php',
            'section' => $adminvars['section'] ?? '',
            'view' => $adminvars['view'] ?? '',
            'is_home' => false,
            'adalt' => $conf['sitename'] ?? 'SLAED CMS',
            'adtitle' => $conf['sitename'] ?? 'SLAED CMS',
        ];
        $adminvars = array_replace($adminvars, getAdminLayoutVars(), getThemeHookVars('getAdminHeadVars'));
        $adminpage = isAdmin() ? 'admin' : 'login';
        ob_start();
        return;
    }
    $strig = addSchedulerTrigger();
    if ($strig) {
        $body = 'body:"trigger=pseudo&token='.$strig['token'].'"';
        $init = '{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},'.$body.'}';
        $call = 'window.addEventListener("load",function(){window.setTimeout(function(){fetch("'.$strig['url'].'",'.$init.');},1);});';
        $script .= $tpl->getHtmlFrag('head-script-inline', ['js' => $call]);
    }
    $login = '';
    if (is_user()) {
        $uname = htmlspecialchars(substr((string)$user[1], 0, 25), ENT_QUOTES, 'UTF-8');
        $userinfo = getUserInfo();
        $avatar = getUserAvatarUrl($userinfo);
        $items = [
            $tpl->getHtmlFrag('link', [
                'href' => getSeoUrl(['name' => 'account']),
                'title' => _ACCOUNT,
                'img_src' => $avatar,
                'img_alt' => _ACCOUNT,
                'label' => $uname,
                'is_login_profile' => true,
                'is_login_avatar' => true,
                'is_bold_label' => true,
            ]),
            $tpl->getHtmlFrag('link', ['href' => getSeoUrl(['name' => 'account', 'op' => 'logout', 'refer' => 1]), 'title' => _LOGOUT, 'label' => _LOGOUT,
                'link_attr' => 'data-sl-post="'.getSiteToken('account').'"']),
        ];
        $html = '';
        foreach ($items as $item) {
            $html .= $tpl->getHtmlFrag('list-item', ['content_html' => $item]);
        }
        $login = $tpl->getHtmlFrag('list', ['is_unordered' => true, 'is_login_top' => true, 'is_logged' => true, 'items_html' => $html]);
    } elseif ($conf['users']['enter']) {
        $captcha = getCaptcha('login');
        $atok = htmlspecialchars(getSiteToken('account'), ENT_QUOTES, 'UTF-8');
        $login = $tpl->getHtmlPart('login-nav', [
            'login'    => _LOGIN,
            'nickname' => _NICKNAME,
            'password' => _PASSWORD,
            'captcha'  => $captcha,
            'token'    => $atok,
            'lost'     => _PASSFOR,
            'register' => _REG,
            'name_field' => ['itype' => 'text', 'name_attr' => 'user_name', 'value_attr' => '', 'maxlength_num' => 25, 'placeholder_text' => _NICKNAME, 'is_required' => true],
            'password_field' => [
                'itype' => 'password',
                'name_attr' => 'user_password',
                'value_attr' => '',
                'maxlength_num' => 72,
                'placeholder_text' => _PASSWORD,
                'is_required' => true,
            ],
            'submit_button' => ['button_type' => 'submit', 'label' => _LOGIN, 'title' => _LOGIN],
            'lost_link' => ['href' => getSeoUrl(['name' => 'account', 'op' => 'passlost']), 'title' => _PASSFOR, 'label' => _PASSFOR],
            'register_link' => ['href' => getSeoUrl(['name' => 'account', 'op' => 'newuser']), 'title' => _REG, 'label' => _REG, 'icon_name' => 'person-plus',
                'is_account_button' => true],
            'token_field' => ['name_attr' => 'token', 'value_attr' => $atok],
            'back_field' => ['name_attr' => 'back', 'value_attr' => getBackUrl()],
            'op_field' => ['name_attr' => 'op', 'value_attr' => 'login'],
            'oauth_html' => Oauth::getButtons(),
        ]);
    } else {
        $item = $tpl->getHtmlFrag('link', ['href' => getLoginUrl(), 'title' => _BREG, 'label' => _BREG, 'is_login_button' => true, 'is_bold_label' => true]);
        $login = $tpl->getHtmlFrag('list', ['is_unordered' => true, 'is_login_top' => true, 'items_html' => $tpl->getHtmlFrag('list-item', ['content_html' => $item])]);
    }
    [$logo_w, $logo_h] = $conf['derived']['logo'][$theme] ?? getImageBox(PUBLIC_DIR.'/templates/'.$theme.'/images/logos/'.($conf['site_logo'] ?? ''));
    $parts = [];
    $menus = [];
    if ($layout instanceof Layout && $prs instanceof Parser) {
        $parts = $layout->getThemeData($prs);
        foreach (array_keys($layout->getThemePlaces()['menus']) as $key) $menus[$key] = $layout->getMenu((string)$key);
    }
    $sitevars = [
        'theme' => getTheme(),
        'mode' => getThemeMode(),
        'is_still' => isThemeFlag('still'),
        'sound_url' => getThemeFileUrl('sound/'),
        'live_note' => getLiveEvery('note'),
        'pm_poll' => (is_user() && $conf['privat']['act']) ? HOME_PATH.'index.php?go=1&op=getPrivateCountData' : '',
        'mode_html' => getThemeModeSwitch(HOME_PATH.'index.php'),
        'lang' => substr(_LOCALE, 0, 2),
        'sitename' => $conf['sitename'] ?? '',
        'logo' => $conf['site_logo'] ?? '',
        'logo_w' => $logo_w ?: '',
        'logo_h' => $logo_h ?: '',
        'homeurl' => $conf['homeurl'] ?? '',
        'slogan' => $conf['slogan'] ?? '',
        'parts' => $parts,
        'menus' => $menus,
        'is_build' => $layout instanceof Layout && $layout->isBuildMode(),
        'license' => $licens,
        'meta' => $strmeta,
        'links' => $strlink,
        'scripts' => $script,
        'content' => '',
        'head_html' => $login,
        'head_cid' => $hcid,
        'head_item' => (string)($seo['title'] ?? ''),
        'foot_html' => '',
        'blocks_left' => '',
        'blocks_right' => '',
        'blocks_down' => '',
        'login' => $login,
        'home' => _HOME,
        'account' => _ACCOUNT,
        'album' => _ALBUM,
        'feedback' => _FEEDBACK,
        'content_label' => _CONTENT,
        'faq' => _FAQ,
        'files' => _FILES,
        'forum' => _FORUM,
        'help' => _HELP,
        'radio' => _RADIO,
        'jokes' => _JOKES,
        'links_label' => _LINKS,
        'media' => _MEDIA,
        'users' => _USERS,
        'news' => _NEWS,
        'pages' => _PAGES,
        'recommend' => _RECOMMEND,
        'rss' => _RSS,
        'search' => _SEARCH,
        'topusers' => _TOPUSERS,
        'voting' => _VOTING,
        'homepage' => _S_STARTSEITE,
    ];
    $sitevars = array_replace($sitevars, getThemeHookVars('getThemeHeadVars'));
    $sitepage = $home ? 'home' : 'module';
    ob_start();
    return;
}

# Render the page foot: a panel X-SL-Part gets title and content, a lost session reloads, a notice is cleared, a draft is marked unless edit=1, a page no pager reached is 404
function setFoot(): void {
    global $home, $name, $conf, $tpl, $adminpage, $adminvars, $sitepage, $sitevars, $blocks, $blocks_c, $foot, $layout, $lkey, $prs, $pgmax;
    if (defined('ADMIN_FILE')) {
        $vars = is_array($adminvars ?? null) ? $adminvars : [];
        $page = (is_string($adminpage ?? '') && $adminpage !== '') ? $adminpage : 'admin';
        $head = getSeoTitle([$vars['section'] ?? '', $vars['view'] ?? '', _ADMIN, $conf['sitename'] ?? ''], urldecode($conf['defis']));
        $body = (ob_get_level() > 0) ? (string)ob_get_clean() : '';
        $part = isset($_SERVER['HTTP_X_SL_PART']);
        if ($part && $page === 'admin') {
            echo $tpl->getHtmlFrag('head-title', ['title' => $head]).$body;
            unset($adminpage, $adminvars);
            return;
        }
        if ($part) header('HX-Refresh: true');
        $vars['content'] = getFlashHtml().$body;
        $time = ($conf['db_t'] == '1') ? GEN_MARK : '';
        $debug = checkDebugView() ? getVariables() : '';
        $vars = array_replace($vars, [
            'time_html' => $time,
            'foot_html' => getFootControls(_PAGETOP, '', '', true, $debug !== ''),
            'debug_html' => $debug,
            'windows_html' => getWindowSet(true),
        ]);
        $vars['meta'] = ($vars['meta'] ?? '').$tpl->getHtmlFrag('head-title', ['title' => $head]);
        echo getTimedHtml($tpl->getHtmlPage($page, $vars, $page === 'login' ? 'bare' : 'admin'));
        unset($adminpage, $adminvars);
        return;
    }
    $vars = is_array($sitevars ?? null) ? $sitevars : [];
    $body = (ob_get_level() > 0) ? (string)ob_get_clean() : '';
    if (!empty($lkey) && $layout instanceof Layout) {
        $draft = $layout->isDraft() && getVar('get', 'edit', 'num', 0) !== 1;
        $mark = $draft ? $tpl->getHtmlFrag('alert', ['text' => _LAYOUT_DRAFT, 'meta' => '', 'type' => 'warn', 'is_warn' => true]) : '';
        $body = $mark.$layout->getPageHtml($lkey, $body, $tpl, $prs);
        [$blocks, $blocks_c] = $layout->getPageColumns($lkey) ?? [$blocks, $blocks_c];
    }
    if (http_response_code() < 400 && getVar('get', 'page', 'num', 0) > max(1, (int)($pgmax ?? 0))) setError(404);
    $flash = getFlashHtml();
    $time = ($conf['db_t'] == '1') ? GEN_MARK : '';
    $license = !empty($vars['license']) ? (string)$vars['license'] : '';
    if ($blocks == '' || $blocks == '0' || $blocks == '1') {
        ob_start(); getBlocks('l'); $left = ob_get_clean();
    } else {
        $left = '';
    }
    if ($blocks == '' || $blocks == '0' || $blocks == '2') {
        ob_start(); getBlocks('r'); $right = ob_get_clean();
    } else {
        $right = '';
    }
    if ($blocks_c == '' || $blocks_c == '0' || $blocks_c == '1') {
        ob_start(); getBlocks('c'); $center = ob_get_clean();
    } else {
        $center = '';
    }
    if ($blocks_c == '' || $blocks_c == '0' || $blocks_c == '2') {
        ob_start(); getBlocks('d'); $down = ob_get_clean();
    } else {
        $down = '';
    }
    $vars = array_replace($vars, [
        'content' => $flash.$center.$body,
        'blocks_left' => $left,
        'blocks_right' => $right,
        'blocks_down' => $down,
    ]);
    $vars = array_replace($vars, getThemeHookVars('getThemeFootVars'));
    $debug = checkDebugView() ? getVariables() : '';
    $foot = getFootControls(_PAGETOP, $time, $license, false, $debug !== '');
    $vars = array_replace($vars, [
        'foot_html' => $foot,
        'debug_html' => $debug,
        'windows_html' => getWindowSet(),
        'dock_html' => (isAdmin() && !isThemeFlag('dock-site-off') && empty($vars['is_build'])) ? getAdminDock() : '',
        'build_html' => empty($vars['is_build']) ? '' : $tpl->getHtmlFrag('builder'),
    ]);
    $page = (is_string($sitepage ?? '') && $sitepage !== '') ? $sitepage : ($home ? 'home' : 'module');
    $html = $tpl->getHtmlPage($page, $vars, $page === 'home' ? 'home' : 'app');
    unset($sitepage, $sitevars);
    echo getTimedHtml($html);
    while (ob_get_level() > 0) ob_end_flush();
    flush();
    setDeferredTasks();
    exit;
}

# Store one-time flash message in session
function setFlash(string $text, bool $warn = false): void {
    global $conf;
    if ($text === '' || session_status() !== PHP_SESSION_ACTIVE) return;
    $_SESSION[$conf['user_c'].'-flash'] = ['text' => $text, 'warn' => $warn ? 1 : 0];
}

# Render and clear one-time flash message: a refusal warns, anything else confirms that the action went through
function getFlashHtml(): string {
    global $conf, $tpl;
    if (session_status() !== PHP_SESSION_ACTIVE) return '';
    $data = $_SESSION[$conf['user_c'].'-flash'] ?? null;
    if (!is_array($data)) return '';
    unset($_SESSION[$conf['user_c'].'-flash']);
    $text = (string)($data['text'] ?? '');
    if ($text === '') return '';
    return $tpl->getHtmlFrag('alert', [
        'type' => !empty($data['warn']) ? 'warn' : 'success',
        'is_flash' => true,
        'alert_attr' => 'data-sl-autohide="5000"',
        'text' => $text,
    ]);
}

# Redirect safely with an optional referer fallback; a relative target is taken from the site root, since a browser would resolve it against the page path
function setRedirect(string $url, bool $refer = false, int $code = 302, string $text = '', bool $warn = false): never {
    setAdminLog(['result' => $warn ? 'refused' : 'done']);
    if (getVar('post', 'later', 'num')) {
        http_response_code($warn ? 409 : 204);
        exit;
    }
    if (!in_array($code, [301, 302, 303, 307, 308], true)) $code = 302;
    if ($code === 302 && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') $code = 303;
    if ($text !== '') setFlash($text, $warn);
    $target = trim(str_replace(["\r", "\n"], '', $url));
    if ($refer && (isset($_GET['refer']) || isset($_POST['refer']))) {
        $ref = trim(str_replace(["\r", "\n"], '', (string)($_SERVER['HTTP_REFERER'] ?? getenv('HTTP_REFERER') ?? '')));
        $valid = $ref !== '' && !preg_match('#^unknown#i', $ref) && !preg_match('#^bookmark#i', $ref);
        if ($valid) {
            $is_rel = str_starts_with($ref, '/') && !str_starts_with($ref, '//');
            if ($is_rel) {
                $target = $ref;
            } else {
                $rschm = strtolower((string)(parse_url($ref, PHP_URL_SCHEME) ?? ''));
                $rhost = (string)(parse_url($ref, PHP_URL_HOST) ?? '');
                $chost = (string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
                $is_same = in_array($rschm, ['http', 'https'], true) && $rhost !== '' && $chost !== '' && strcasecmp($rhost, $chost) === 0;
                if ($is_same) $target = $ref;
            }
        }
    }
    if (!preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $target)) $target = HOME_PATH.$target;
    header('Location: '.$target, true, $code);
    exit;
}

# A return address after a login is a path of this site alone: no scheme, no host, no "//" a browser would read as one, no space, control byte or backslash
function filterBackUrl(string $raw): string {
    if (strlen($raw) > 512 || preg_match('/[\x00-\x20\x7F\\\\]/', $raw)) return '';
    return (str_starts_with($raw, HOME_PATH) && !str_starts_with($raw, '//')) ? $raw : '';
}

# The page a login returns to: a back a form or link carries decides even when refused, else this page on a plain GET; an htmx answer is never a page
function getBackUrl(): string {
    $raw = getVar('req', 'back', 'raw', '');
    if ($raw !== '' || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET' || isset($_SERVER['HTTP_HX_REQUEST'])) return filterBackUrl(is_string($raw) ? $raw : '');
    return filterBackUrl((string)($_SERVER['REQUEST_URI'] ?? ''));
}

# The login page of the site with the way back to this one
function getLoginUrl(): string {
    $back = getBackUrl();
    return getSeoUrl(['name' => 'account'] + (($back !== '') ? ['back' => rawurlencode($back)] : []));
}

# Highlight the terms in the text between the tags of HTML: a run is matched decoded, so an entity is never split and a typed "Q&A" finds its text
function filterTextHighlight(string $sourse, string $word): string {
    global $tpl;
    $word = filterWord(urldecode($word));
    if (!$word) return $sourse;
    $parts = array_values(array_unique(array_filter(array_map('trim', explode(' ', preg_replace('/\s+/', ' ', trim($word)))))));
    if (!$parts) return $sourse;
    usort($parts, static fn(string $a, string $b): int => strlen($b) - strlen($a));
    $pattern = '/('.implode('|', array_map(static fn(string $p): string => preg_quote($p, '/'), $parts)).')/iu';
    $runs = preg_split('#(<[^>]*>)#', $sourse, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$sourse];
    foreach ($runs as $i => $run) {
        $bits = ($i % 2 || $run === '') ? false : preg_split($pattern, html_entity_decode($run, ENT_QUOTES | ENT_HTML5, 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!$bits || count($bits) < 2) continue;
        foreach ($bits as $k => $bit) $bits[$k] = ($k % 2) ? $tpl->getHtmlFrag('span', ['is_highlight' => true, 'text' => $bit]) : htmlspecialchars($bit, ENT_QUOTES, 'UTF-8');
        $runs[$i] = implode('', $bits);
    }
    return implode('', $runs);
}

# Write or append exactly the given data; a short write fails and an incomplete append is rolled back, so no partial record counts as success
function addFile(string $file, string $data, string $mode = 'w'): bool {
    $done = false;
    if ($mode === 'a') {
        $hand = fopen($file, 'ab');
        if ($hand !== false) {
            if (flock($hand, LOCK_EX)) {
                fseek($hand, 0, SEEK_END);
                $pos = (int)ftell($hand);
                $put = fwrite($hand, $data);
                $done = ($put === strlen($data) && fflush($hand));
                if (!$done) ftruncate($hand, $pos);
                flock($hand, LOCK_UN);
            }
            fclose($hand);
        }
    } else {
        $done = (file_put_contents($file, $data, LOCK_EX) === strlen($data));
    }
    if (!$done) addErrorFile(_ERR_WRITE.': '.$file);
    return $done;
}

# Secure recursive directory deletion
function deleteDir(string $dir): bool {
    if (!file_exists($dir)) return false;
    if (!is_dir($dir)) return unlink($dir);
    $files = scandir($dir);
    if ($files === false) return false;
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') continue;
        $path = realpath($dir.DIRECTORY_SEPARATOR.$file);
        if ($path === false || !deleteDir($path)) return false;
    }
    return rmdir($dir);
}

# Check which compression methods are available
function checkCompress(): array {
    return ['zip' => class_exists('ZipArchive'), 'gz' => function_exists('gzopen'), 'bz2' => function_exists('bzopen')];
}

# Compress a folder, a file or a string; zip takes all three, gz and bz2 take a single file only, and the source is deleted afterwards when asked
function addCompress(string $dir, string $src, string $name, string $mode = 'auto', bool $del = false, bool $bak = false): bool {
    if (!is_dir($dir) || !is_writable($dir)) {
        addErrorFile(_ERR_DIR.': '.$dir);
        return false;
    }
    if (empty($src) || empty($name)) {
        addErrorFile(_ERR_PARAM);
        return false;
    }
    $name = basename($name);
    $avail = checkCompress();
    $algo = match (strtolower($mode)) {
        'auto' => $avail['zip'] ? 'zip' : ($avail['gz'] ? 'gz' : ($avail['bz2'] ? 'bz2' : 'none')),
        'zip' => 'zip',
        'gz', 'gzip' => 'gz',
        'bz2', 'bzip2' => 'bz2',
        default => 'invalid'
    };
    if ($algo === 'none') {
        if ($bak && is_file($src)) return rename($src, rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name.'.bak');
        addErrorFile(_ERR_NOCOMP);
        return false;
    }
    if ($algo === 'invalid') {
        addErrorFile(_ERR_INVMODE.': '.$mode);
        return false;
    }
    if (!$avail[$algo]) {
        addErrorFile(sprintf(_ERR_NA, ['zip' => 'ZIP', 'gz' => 'GZIP', 'bz2' => 'BZIP2'][$algo]));
        return false;
    }
    $exts = match($algo) {'zip' => '.zip', 'gz' => '.gz', 'bz2' => '.bz2' };
    $nbase = preg_replace('/\.(zip|gz|bz2)$/i', '', $name);
    $file = rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$nbase.$exts;
    if ($algo === 'zip') {
        $zip = new ZipArchive();
        $res = $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($res !== true) {
            addErrorFile(_ERR_ZOPEN.': '.$file);
            return false;
        }
        if (is_dir($src)) {
            $rit = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            $base = strlen(rtrim($src, DIRECTORY_SEPARATOR)) + 1;
            foreach ($rit as $info) {
                $path = $info->getRealPath();
                $local = substr($path, $base);
                if (!$zip->addFile($path, $local)) {
                    $zip->close();
                    addErrorFile(_ERR_ZADD.': '.$path);
                    return false;
                }
            }
        } elseif (is_file($src)) {
            if (!$zip->addFile($src, basename($src))) {
                $zip->close();
                addErrorFile(_ERR_ZADD.': '.$src);
                return false;
            }
        } else {
            $iname = $nbase.'.txt';
            if (!$zip->addFromString($iname, $src)) {
                $zip->close();
                addErrorFile(_ERR_ZADD.': '.$iname);
                return false;
            }
        }
        $zip->close();
        if ($del) {
            if (is_file($src)) {
                if (!unlink($src)) addErrorFile(_ERR_DELETE.': '.$src);
            } elseif (is_dir($src)) {
                if (!deleteDir($src)) {
                    addErrorFile(_ERR_DELETE.': '.$src);
                    return false;
                }
            }
        }
        return true;
    }
    if (!is_file($src)) {
        addErrorFile(_ERR_FILE.': '.$src);
        return false;
    }
    $srcf = fopen($src, 'rb');
    if (!$srcf) {
        addErrorFile(_ERR_OPEN.': '.$src);
        return false;
    }
    if ($algo === 'gz') {
        $zipf = gzopen($file, 'wb');
        if (!$zipf) {
            fclose($srcf);
            addErrorFile(sprintf(_ERR_PACK, 'gzip').': '.$file);
            return false;
        }
        while (!feof($srcf)) {
            $chunk = fread($srcf, 65536);
            if ($chunk === false) {
                gzclose($zipf);
                fclose($srcf);
                addErrorFile(_ERR_READ.': '.$src);
                return false;
            }
            if (gzwrite($zipf, $chunk) === false) {
                gzclose($zipf);
                fclose($srcf);
                addErrorFile(sprintf(_ERR_PACK, 'gzip').': Write failed');
                return false;
            }
        }
        gzclose($zipf);
        fclose($srcf);
    } elseif ($algo === 'bz2') {
        $zipf = bzopen($file, 'w');
        if (!$zipf) {
            fclose($srcf);
            addErrorFile(sprintf(_ERR_PACK, 'bzip2').': '.$file);
            return false;
        }
        while (!feof($srcf)) {
            $chunk = fread($srcf, 65536);
            if ($chunk === false) {
                bzclose($zipf);
                fclose($srcf);
                addErrorFile(_ERR_READ.': '.$src);
                return false;
            }
            if (bzwrite($zipf, $chunk) === false) {
                bzclose($zipf);
                fclose($srcf);
                addErrorFile(sprintf(_ERR_PACK, 'bzip2').': Write failed');
                return false;
            }
        }
        bzclose($zipf);
        fclose($srcf);
    } else {
        fclose($srcf);
        addErrorFile(_ERR_TYPE.': '.$algo);
        return false;
    }
    if ($del) {
        if (!unlink($src)) addErrorFile(_ERR_DELETE.': '.$src);
    }
    return true;
}

# Add file errors to error_file.log
function addErrorFile(string $msg): bool {
    return class_exists('Logger') ? Logger::addFile('error', $msg) : false;
}

# Verify a captcha submission for the given action; true means the request must be blocked
function checkCaptcha(string $act): bool {
    return Captcha::check($act);
}

# The category tiles of a module: all materials, then the top level with its count and subcategory chips, the chosen one marked, an unreadable one dimmed
function setCategories(string $mod, int $cur = 0, array $nums = [], int $total = 0): string {
    global $db, $conf, $locale, $tpl;
    if (!filterVar($mod)) return '';
    $params = ['mod' => $mod];
    $where = 'WHERE modul = :mod';
    if ($conf['multilingual']) {
        $where .= " AND (lang = :loc OR lang = '')";
        $params['loc'] = $locale;
    }
    $massiv = [];
    $result = $db->getSqlQuery('SELECT id, title, intro, img, parent, pview, pread, ordern FROM '.PREFIX_DB.'_categories '.$where.' ORDER BY ordern, title', $params);
    while ([$cid, $title, $intro, $img, $parentid, $pview, $pread, $ordern] = $db->getSqlRow($result)) {
        $massiv[] = [$cid, $title, $intro, $img, $parentid, $pview, $pread, $ordern];
    }
    $cont = '';
    foreach ($massiv as $val) {
        if ($val[4] == 0 && is_acess($val[5])) {
            $name = getConst($val[1]);
            $hidden = !is_acess($val[6]);
            $subs = [];
            foreach ($massiv as $sval) {
                if ($val[0] == $sval[4] && is_acess($sval[5]) && is_acess($sval[6])) {
                    $sname = getConst($sval[1]);
                    $subs[] = ['href' => getSeoUrl(['name' => $mod, 'cat' => $sval[0]]), 'title' => $sname, 'name' => $sname, 'is_current' => $sval[0] == $cur];
                }
            }
            $cont .= $tpl->getHtmlFrag('category-row', [
                'is_hidden' => $hidden,
                'is_current' => $val[0] == $cur,
                'tone' => (int)$val[7] % 6,
                'href' => $hidden ? '' : getSeoUrl(['name' => $mod, 'cat' => $val[0]]),
                'title' => $hidden ? $name.' - '._CCLOSED : $name,
                'name' => $name,
                'icon_name' => preg_match('/^[a-z0-9-]+$/', (string)$val[3]) ? $val[3] : 'folder',
                'count' => $hidden ? '' : ($nums[$val[0]] ?? ''),
                'count_title' => _ALLMATERIALS,
                'description' => getConst($val[2]),
                'subs' => $subs,
            ]);
        }
    }
    if (!$cont) return '';
    return $tpl->getHtmlFrag('category-row', ['is_current' => !$cur, 'tone' => 0, 'href' => getSeoUrl(['name' => $mod]), 'title' => _ALLMATERIALS,
        'name' => _ALLMATERIALS, 'icon_name' => 'collection', 'count' => $total, 'count_title' => _ALLMATERIALS, 'description' => '', 'subs' => []]).$cont;
}

# Load configuration file or directory and return chmod warning if needed
function checkPerms(string $fp): string {
    global $tpl;
    $perm = is_dir($fp) ? 777 : 666;
    $info = checkFileChmod($fp, $perm);
    return ($info !== '') ? $tpl->getHtmlFrag('alert', ['text' => $info, 'meta' => '', 'type' => 'warn', 'is_warn' => true]) : '';
}

# Check file chmod permission and try to fix it (Linux only)
function checkFileChmod(string $dir, int $chm): string {
    $out = '';
    if (file_exists($dir) && $chm > 0) {
        $per=substr(decoct(fileperms($dir)), -3);
        if (php_uname('s') === 'Linux' && $per != $chm) {
            $tdir = CONFIG_DIR.'/chmod.php';
            $mode = octdec((string)$chm);
            $uid = function_exists('posix_geteuid') ? (int)posix_geteuid() : -1;
            if (file_put_contents($tdir, '') !== false) {
                $own = (int)fileowner($tdir);
                $can = ($uid > -1) ? ($own === $uid) : is_writable($tdir);
                if ($can && is_writable($tdir)) chmod($tdir, $mode);
                $tper = substr(decoct(fileperms($tdir)), -3);
                if ($tper == $chm) {
                    $down = (int)fileowner($dir);
                    $cdir = ($uid > -1) ? ($down === $uid) : is_writable($dir);
                    if ($cdir && is_writable($dir)) chmod($dir, $mode);
                    $per = substr(decoct(fileperms($dir)),-3);
                }
                unlink($tdir);
            }
        }
        $out = ($per != $chm) ? $dir.' '._ERRORPERM.' CHMOD - '.$chm : '';
    }
    return $out;
}

# Return the text of one config file with one value per line however long, as it is stored data; the output is deterministic, so a resave is byte for byte
function getConfigCode(array $data): string {
    $export = function (array $arr, int $dep = 0) use (&$export): string {
        $pad = str_repeat('    ', $dep);
        $ind = $pad.'    ';
        $out = '['."\n";
        foreach ($arr as $key => $val) {
            $body = is_array($val) ? $export($val, $dep + 1) : var_export($val, true);
            $out .= $ind.var_export($key, true).' => '.$body.','."\n";
        }
        return $out.$pad.']';
    };
    return '<?php'."\n"
    .'# Author: Eduard Laas'."\n"
    .'# 2005 - '.date('Y').' SLAED'."\n"
    .'# License: MIT'."\n"
    .'# Website: slaed.net'."\n\n"
    .'return '.$export($data).';'."\n";
}

# Replace one config file whole or not at all through a renamed temp file dropped from OPcache; the rename retries because a Windows reader holds the target open
function setConfigSource(string $file, string $code): bool {
    if ($code !== '' && str_ends_with($file, '.php')) {
        try {
            token_get_all($code, TOKEN_PARSE);
        } catch (ParseError) {
            return false;
        }
    }
    $done = ($code === '') ? (!is_file($file) || unlink($file)) : false;
    if ($code !== '') {
        $temp = $file.'.tmp';
        $fh = fopen($temp, 'wb');
        if ($fh === false) return false;
        $done = fwrite($fh, $code) === strlen($code) && fflush($fh) && fsync($fh);
        fclose($fh);
        for ($i = 0; $done && $i < 5; $i++) {
            if (rename($temp, $file)) break;
            usleep(20000);
            if ($i === 4) $done = false;
        }
        if (!$done && is_file($temp)) unlink($temp);
    }
    if ($done && function_exists('opcache_invalidate')) opcache_invalidate($file, true);
    clearstatcache(true, $file);
    return $done;
}

# Return the unfinished config operation with the hashes of every touched file; verdict names the snapshot a restore applies, else why says what is missing
function getConfigJournal(): array {
    $root = BACKUP_DIR.'/config';
    if (!is_file($root.'/marker.json')) return [];
    $mark = json_decode((string)file_get_contents($root.'/marker.json'), true);
    $op = (is_array($mark) && preg_match('#^[a-z0-9-]{1,40}$#D', (string)($mark['op'] ?? ''))) ? (string)$mark['op'] : '';
    $jour = ($op !== '' && is_file($root.'/'.$op.'/journal.json')) ? json_decode((string)file_get_contents($root.'/'.$op.'/journal.json'), true) : null;
    $out = ['op' => $op, 'phase' => '', 'time' => 0, 'types' => [], 'proof' => [], 'files' => [], 'verdict' => '', 'why' => 'journal'];
    if (!is_array($jour) || ($jour['op'] ?? '') !== $op || !is_array($jour['files'] ?? null) || !$jour['files'] || $jour['files'] !== ($mark['files'] ?? null)) return $out;
    $out['phase'] = (($jour['phase'] ?? '') === 'committed') ? 'committed' : 'prepared';
    $out['time'] = (int)($jour['time'] ?? 0);
    $out['types'] = is_array($mark['types'] ?? null) ? $mark['types'] : [];
    $out['proof'] = is_array($jour['proof'] ?? null) ? $jour['proof'] : [];
    $why = $out['proof'] ? 'proof' : '';
    $list = [];
    foreach ($jour['files'] as $name => $pair) {
        if (!is_string($name) || !preg_match('#^[a-z][a-z0-9_]*\.php$#D', $name) || !is_string($pair['old'] ?? null) || !is_string($pair['new'] ?? null)) return $out;
        $now = is_file(CONFIG_DIR.'/'.$name) ? (string)sha1_file(CONFIG_DIR.'/'.$name) : '';
        $state = ($now === $pair['new']) ? 'new' : (($now === $pair['old']) ? 'old' : 'other');
        if ($state === 'other' && $why !== 'backup') $why = 'source';
        foreach (['old', 'new'] as $side) {
            $snap = $root.'/'.$op.'/'.$side.'/'.$name;
            $good = ($pair[$side] === '') ? !is_file($snap) : (is_file($snap) && sha1_file($snap) === $pair[$side]);
            if (!$good) $why = 'backup';
        }
        $list[$name] = ['old' => $pair['old'], 'new' => $pair['new'], 'now' => $now, 'state' => $state];
    }
    $out['files'] = $list;
    $out['why'] = $why;
    $out['verdict'] = ($why === '') ? (($out['phase'] === 'committed') ? 'new' : 'old') : '';
    return $out;
}

# Finish the unfinished config operation under the shared lock; a Node operation proves its side by a locking read of the type row, a publication of the layout by its witness row
function setConfigRestore(string $force = ''): bool {
    global $db;
    require_once BASE_DIR.'/core/classes/filemanager.php';
    $lock = FileManager::getPathLock(CONFIG_DIR);
    if ($lock === false) return false;
    try {
        $root = BACKUP_DIR.'/config';
        $jour = getConfigJournal();
        $done = !$jour;
        $side = ($jour && in_array($force, ['old', 'new'], true) && in_array($jour['why'], ['', 'proof'], true)) ? $force : ($jour['verdict'] ?? '');
        $proof = ($jour && $force === '' && $jour['why'] === 'proof') ? $jour['proof'] : [];
        $name = (string)($proof['name'] ?? '');
        $now = -1;
        $good = $proof && preg_match('/^[a-z][a-z0-9]{0,19}$/D', $name) && in_array($proof['kind'] ?? '', ['add', 'update', 'status', 'delete'], true);
        $good = $good && is_int($proof['id'] ?? null) && is_int($proof['old'] ?? null) && is_int($proof['new'] ?? null) && $db instanceof Database;
        if ($good && $db->setSqlBegin()) {
            $res = $db->getSqlQuery('SELECT id, version FROM '.PREFIX_DB.'_node_types WHERE name = :name FOR UPDATE', ['name' => $name]);
            $row = ($res !== false) ? $res->fetch(PDO::FETCH_ASSOC) : null;
            if ($res !== false) $now = !$row ? 0 : ((intval($row['id']) === $proof['id']) ? intval($row['version']) : -1);
            $db->setSqlRollback();
            $side = ($now === $proof['new']) ? 'new' : (($now === $proof['old'] && $now > -1) ? 'old' : '');
        }
        $wit = $proof && ($proof['kind'] ?? '') === 'layout' && in_array($proof['table'] ?? '', ['blocks', 'routes'], true) && is_int($proof['id'] ?? null);
        $wit = $wit && is_string($proof['old'] ?? null) && is_string($proof['new'] ?? null) && $proof['old'] !== $proof['new'] && $db instanceof Database;
        if ($wit) require_once BASE_DIR.'/core/classes/layout.php';
        if ($wit && $db->setSqlBegin()) {
            $hash = Layout::getWitnessHash($db, $proof['table'], $proof['id']);
            $db->setSqlRollback();
            $side = ($hash === $proof['new']) ? 'new' : (($hash === $proof['old']) ? 'old' : '');
        }
        if ($side !== '') {
            $done = true;
            foreach ($jour['files'] as $file => $one) {
                if ($one['now'] === $one[$side]) continue;
                $code = ($one[$side] === '') ? '' : file_get_contents($root.'/'.$jour['op'].'/'.$side.'/'.$file);
                if ($code === false || ($code === '' && $one[$side] !== '') || !setConfigSource(CONFIG_DIR.'/'.$file, $code)) $done = false;
            }
            $pub = $done ? getConfig(true) : [];
            $done = $pub !== [] && (!$good || (($pub['node']['types'][$name]['version'] ?? 0) === $now));
            if ($done && $force === '') Cache::deleteAll();
            foreach ($jour['files'] as $file => $one) {
                $hash = is_file(CONFIG_DIR.'/'.$file) ? (string)sha1_file(CONFIG_DIR.'/'.$file) : '';
                if ($hash !== $one[$side]) $done = false;
            }
            if ($done) $done = unlink($root.'/marker.json');
        }
        if ($done) {
            foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                foreach (array_merge(glob($dir.'/*/*') ?: [], glob($dir.'/*.json*') ?: []) as $file) unlink($file);
                foreach (glob($dir.'/*', GLOB_ONLYDIR) ?: [] as $sub) rmdir($sub);
                rmdir($dir);
            }
        }
        return $done;
    } finally {
        FileManager::deletePathLock($lock);
    }
}

# Save config sources and publish local.php under the shared lock; the string form stores scalars as strings with LF endings, because a textarea posts CRLF
function setConfigFile(string|Closure $fp, array $arr = [], array $act = []): bool {
    static $reserved = ['header.php', 'chmod.php', 'local.php'];
    static $shared = ['node', 'fields', 'uploads', 'ratings', 'layout'];
    static $busy = false;
    $call = $fp instanceof Closure;
    if ($busy || ($call && ($arr || $act))) return false;
    if (!$call && (!preg_match('#^[a-z][a-z0-9_]*\.php$#D', $fp) || in_array($fp, $reserved, true) || in_array(substr($fp, 0, -4), $shared, true))) return false;
    require_once BASE_DIR.'/core/classes/filemanager.php';
    $lock = FileManager::getPathLock(CONFIG_DIR);
    if ($lock === false) return false;
    if (is_file(BACKUP_DIR.'/config/marker.json')) {
        FileManager::deletePathLock($lock);
        return false;
    }
    $busy = true;
    try {
        $state = ['called' => false, 'saved' => false, 'jour' => [], 'proof' => []];
        $json = static fn(array $data): string => (string)json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $publish = static function (array $files, array $proof) use (&$state, $json): bool {
            $list = [];
            $codes = [];
            $olds = [];
            foreach ($files as $name => $data) {
                $path = CONFIG_DIR.'/'.$name;
                $old = is_file($path) ? file_get_contents($path) : '';
                if ($old === false) return $state['saved'] = false;
                $code = getConfigCode($data);
                if ($old === $code) continue;
                $list[$name] = ['old' => ($old === '') ? '' : sha1($old), 'new' => sha1($code)];
                $codes[$name] = $code;
                $olds[$name] = $old;
            }
            if (!$list) return $state['saved'] = true;
            $op = date('Ymd-His').'-'.bin2hex(random_bytes(4));
            $root = BACKUP_DIR.'/config/'.$op;
            $done = mkdir($root.'/old', 0750, true) && mkdir($root.'/new', 0750, true);
            foreach ($codes as $name => $code) {
                $done = $done && ($olds[$name] === '' || setConfigSource($root.'/old/'.$name, $olds[$name])) && setConfigSource($root.'/new/'.$name, $code);
            }
            $jour = ['op' => $op, 'phase' => 'prepared', 'time' => time(), 'proof' => $proof, 'files' => $list];
            $mark = ['op' => $op, 'types' => isset($proof['name']) ? [(string)$proof['name']] : [], 'files' => $list];
            $jtext = $json($jour);
            $mtext = $json($mark);
            $done = $done && $jtext !== '' && $mtext !== '' && setConfigSource($root.'/journal.json', $jtext) && setConfigSource(BACKUP_DIR.'/config/marker.json', $mtext);
            if ($done) $state['jour'] = $jour;
            if ($done) $state['proof'] = $proof;
            foreach ($codes as $name => $code) $done = $done && setConfigSource(CONFIG_DIR.'/'.$name, $code);
            if (!$done) setConfigRestore('old');
            if (!$done) $state['jour'] = [];
            return $state['saved'] = $done;
        };
        $base = [];
        $save = null;
        $key = '';
        if ($call) {
            foreach ($shared as $one) {
                $path = CONFIG_DIR.'/'.$one.'.php';
                if (function_exists('opcache_invalidate')) opcache_invalidate($path, true);
                $data = is_file($path) ? require $path : [];
                $base[$one] = (is_array($data) && is_array($data[$one] ?? null)) ? $data[$one] : [];
            }
            $check = static function (mixed $val) use (&$check): bool {
                if (!is_array($val)) return is_string($val) || is_int($val) || is_bool($val) || $val === null;
                foreach ($val as $one) if (!$check($one)) return false;
                return true;
            };
            $save = static function (array $pack, array $proof = []) use (&$state, $base, $shared, $check, $publish): bool {
                if ($state['called']) return false;
                $state['called'] = true;
                if (count($pack) !== count($shared) || !$check($pack) || !$check($proof)) return false;
                $files = [];
                foreach ($shared as $one) {
                    if (!is_array($pack[$one] ?? null)) return false;
                    if ($pack[$one] !== $base[$one]) $files[$one.'.php'] = [$one => $pack[$one]];
                }
                return $publish($files, $proof);
            };
        } else {
            if ($act) $arr = array_replace_recursive($act, $arr);
            ksort($arr);
            $norm = static function (mixed $val) use (&$norm): array|string {
                if (is_array($val)) return array_map($norm, $val);
                return is_bool($val) ? (string)(int)$val : str_replace(["\r\n", "\r"], "\n", (string)$val);
            };
            $arr = array_map($norm, $arr);
            $key = substr($fp, 0, -4);
        }
        try {
            $res = $call ? $fp($base, $save) : ($publish([$fp => ($key === 'global') ? $arr : [$key => $arr]], []) ? 'committed' : 'aborted');
        } catch (Throwable) {
            $res = $state['proof'] ? 'uncertain' : 'aborted';
        }
        $done = false;
        if ($res === 'committed' && $state['saved'] && !$state['jour']) {
            $done = getConfig(true) !== [];
        } elseif ($res === 'committed' && $state['saved']) {
            $jour = ['phase' => 'committed'] + $state['jour'];
            $text = $json($jour);
            $kept = $text !== '' && setConfigSource(BACKUP_DIR.'/config/'.$jour['op'].'/journal.json', $text);
            if ($kept) {
                $done = setConfigRestore('new');
            } elseif ($state['proof']) {
                $done = setConfigRestore();
            } else {
                setConfigRestore('old');
            }
        } elseif ($state['jour'] && ($res !== 'uncertain' || !$state['proof'])) {
            setConfigRestore('old');
        }
        return $done;
    } finally {
        $busy = false;
        FileManager::deletePathLock($lock);
    }
}

# Return the asset files of one theme package in link order, vendor directories first; they are found below PUBLIC_DIR and answered relative to it
function getThemeAssets(string $theme, string $ext): array {
    $base = PUBLIC_DIR.'/templates/'.$theme.'/assets/';
    $dirs = [];
    foreach (glob($base.'vendor/*/', GLOB_ONLYDIR) ?: [] as $sub) array_push($dirs, $sub, ...(glob($sub.'*/', GLOB_ONLYDIR) ?: []));
    $dirs[] = $base.$ext.'/';
    $out = [];
    foreach ($dirs as $dir) array_push($out, ...(glob($dir.'*.'.$ext) ?: []));
    return array_map(static fn(string $v): string => substr($v, strlen(PUBLIC_DIR) + 1), $out);
}

# Return the stylesheets or scripts a page links, from css_f or script_f with [theme] read as the theme, then the package; a theme with sound/ adds sound.js
function getAssetList(string $theme, string $ext, string $list): array {
    $out = [];
    foreach (explode(',', str_replace('[theme]', $theme, $list)) as $entry) {
        $entry = rtrim(trim($entry), '/\\');
        if ($entry === '') continue;
        $full = PUBLIC_DIR.'/'.$entry;
        if (is_dir($full)) array_push($out, ...array_map(static fn(string $v): string => $entry.'/'.basename($v), glob($full.'/*.'.$ext) ?: []));
        if (is_file($full) && strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === $ext) $out[] = $entry;
    }
    $out = array_merge($out, getThemeAssets($theme, $ext));
    if ($ext === 'js' && is_dir(PUBLIC_DIR.'/templates/'.$theme.'/sound')) $out[] = 'plugins/system/sound.js';
    return array_values(array_unique($out));
}

# The deferred script tags of the head: getAssetList(), dock.js for an administrator or builder.js in the frame of the builder, the site head of config/header.php
function doScript(): string {
    global $theme, $conf, $tpl, $layout;
    $array = $conf['derived']['assets'][$theme]['js'] ?? getAssetList($theme, 'js', $conf['script_f']);
    $build = !defined('ADMIN_FILE') && $layout instanceof Layout && $layout->isBuildMode();
    if ($build) $array[] = 'plugins/system/builder.js';
    elseif (isAdmin() && (defined('ADMIN_FILE') || !isThemeFlag('dock-site-off'))) $array[] = 'plugins/system/dock.js';
    $arr = [];
    foreach ($array as $file) $arr[] = $tpl->getHtmlFrag('head-script-src', ['src' => Template::getAssetUrl($file), 'attr' => 'defer']);
    $cont = implode('', $arr);
    if (!defined('ADMIN_FILE') && file_exists(CONFIG_DIR.'/header.php')) {
        ob_start();
        include CONFIG_DIR.'/header.php';
        $cont .= ob_get_clean();
    }
    return $cont;
}

# The icon font of a theme at the address its icon stylesheet asks for, the query kept, so a preload and the stylesheet fetch one file; '' without one
function getIconFont(string $theme): string {
    $css = 'templates/'.$theme.'/assets/vendor/bootstrap-icons/css/bootstrap-icons.min.css';
    $text = is_file(PUBLIC_DIR.'/'.$css) ? (string)file_get_contents(PUBLIC_DIR.'/'.$css) : '';
    if (!preg_match('/url\(\s*["\']?([^"\')]+\.woff2(?:\?[^"\')]*)?)/', $text, $m)) return '';
    return dirname($css).'/'.$m[1];
}

# The stylesheet links of the page head: the versioned files of getAssetList() in their order
function doCss(): string {
    global $theme, $conf, $tpl;
    $array = $conf['derived']['assets'][$theme]['css'] ?? getAssetList($theme, 'css', $conf['css_f']);
    $arr = [];
    foreach ($array as $file) $arr[] = $tpl->getHtmlFrag('head-link', ['rel' => 'stylesheet', 'href' => Template::getAssetUrl($file), 'type' => '', 'title' => '']);
    return implode('', $arr);
}

# Create the sitemap by streaming XML, a new file every 50000 URLs joined by an index, and the data of its page; materials are read in cursor batches as a guest, never held whole
function addSitemapTask(bool $force = false): array {
    global $db, $conf, $fld;
    $sm = $conf['sitemap'];
    $auto = !$force && !defined('ADMIN_FILE');
    if ($auto && empty($sm['auto'])) return ['status' => 'idle', 'message' => 'Sitemap generation was skipped'];
    $sfile = PUBLIC_DIR.'/sitemap.xml';
    $stime = (file_exists($sfile) && filesize($sfile) != 0) ? filemtime($sfile) : 0;
    if ($auto && $stime >= time() - intval($sm['auto_t'] ?? 0)) return ['status' => 'idle', 'message' => 'Sitemap generation was skipped'];
    $date = date('Y-m-d');
    $info = $map = $cd = $buf = [];
    $top = max(1, intval($sm['top'] ?? 5));
    $stamp = uniqid();
    $fail = ['status' => 'failed', 'message' => 'Sitemap storage directory is unavailable'];
    if ($sm['txt'] && !is_dir(SITEMAP_DIR) && !mkdir(SITEMAP_DIR, 0777, true) && !is_dir(SITEMAP_DIR)) return $fail;
    $dump = static function () use (&$buf, $stamp): void {
        foreach ($buf as $name => $text) file_put_contents(SITEMAP_DIR.'/'.$stamp.'-'.$name.'.rows', $text, FILE_APPEND);
        $buf = [];
    };
    $note = static function (string $name, string $sort, string $title, string $href, string $date) use (&$buf, $dump): void {
        static $size = 0;
        $line = json_encode([$sort, $title, $href, $date], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        $buf[$name] = ($buf[$name] ?? '').$line;
        $size += strlen($line);
        if ($size < 1048576) return;
        $dump();
        $size = 0;
    };
    $mod = array_values(array_filter(array_map('trim', explode(',', (string)($sm['mod'] ?? ''))), static fn(string $one): bool => $one !== '' && $one !== '0'));
    $types = [];
    foreach (getNodeTypeMap() as $type) if ($type->active && $type->settings['integrations']['sitemap']) $types[$type->name] = $type;
    if (!$mod && !$types) return ['status' => 'disabled', 'message' => 'Sitemap has no modules selected, the existing map was left untouched'];
    $guest = static function (string $ids): bool {
        [$lvl, $gids] = array_pad(explode('|', $ids, 2), 2, '');
        return $ids !== '' && 0 >= intval($lvl) && !$gids;
    };
    for ($i = 0; $i < count($mod); $i++) {
        if ($mod[$i] == 'account' && is_active($mod[$i], '0')) {
            $result = $db->getSqlQuery('SELECT u.id, u.name, u.lastvis, r.path FROM '.PREFIX_DB.'_users AS u'
                .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'user\' AND r.oid = u.id AND r.cur = 1');
            while ([$id, $title, $time, $path] = $db->getSqlRow($result)) $info[$mod[$i]][] = [$id, '', $title, $time, $mod[$i], $path];
        } elseif ($mod[$i] == 'forum' && is_active($mod[$i], '0')) {
            $result = $db->getSqlQuery('SELECT f.id, f.cid, f.title, f.time, c.pread, r.path FROM '.PREFIX_DB.'_forum AS f LEFT JOIN '.PREFIX_DB.'_categories AS c ON c.id = f.cid'
                .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'topic\' AND r.oid = f.id AND r.cur = 1'." WHERE f.pid = '0' AND f.time <= NOW() AND f.status > '1'");
            while ([$id, $cat, $title, $time, $pread, $path] = $db->getSqlRow($result)) if ($guest((string)$pread)) $info[$mod[$i]][] = [$id, $cat, $title, $time, $mod[$i], $path];
        } elseif ($mod[$i] == 'voting' && is_active($mod[$i], '0')) {
            $result = $db->getSqlQuery('SELECT v.id, v.title, v.time, r.path FROM '.PREFIX_DB.'_voting AS v'
                .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'poll\' AND r.oid = v.id AND r.cur = 1'
                ." WHERE v.modul = '' AND v.time <= NOW() AND (v.enddate >= NOW() AND v.status = '0' OR v.status = '1')");
            while ([$id, $title, $time, $path] = $db->getSqlRow($result)) $info[$mod[$i]][] = [$id, '', getDecodedText($title), $time, $mod[$i], $path];
        } elseif (is_active($mod[$i], '0')) {
            $info[$mod[$i]][] = ['', '', '', '', $mod[$i], null];
        }
    }
    $ncats = [];
    foreach ($types as $name => $type) {
        $ncats[$name] = [];
        if (!$type->settings['features']['categories']) continue;
        $lang = $conf['multilingual'] ? " AND (lang = :lang OR lang = '')" : '';
        $pars = ['mod' => $name] + ($conf['multilingual'] ? ['lang' => $conf['language']] : []);
        $result = $db->getSqlQuery('SELECT id, title, pread FROM '.PREFIX_DB.'_categories WHERE modul = :mod'.$lang.' ORDER BY ordern', $pars);
        while ([$cid, $ctitle, $pread] = $db->getSqlRow($result)) {
            [$lvl, $gids] = array_pad(explode('|', (string)$pread, 2), 2, '');
            $open = ctype_digit($lvl) && intval($lvl) === 0 && !array_filter(array_map('intval', explode(',', $gids)), static fn(int $v): bool => $v > 0);
            if ($open) $ncats[$name][intval($cid)] = (string)$ctitle;
        }
    }
    $lout = new Layout($conf['layout'] ?? [], getTheme(), false, false);
    $lkeys = array_filter($lout->getAddressKeys(), fn(int $v): bool => $lout->isPageShown($v) && empty($lout->getPage($v)['noindex']));
    $paths = (new Route($db))->getRouteList('page', $lkeys);
    $home = $conf['homeurl'];
    $head = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .(($sm['xsl'] && file_exists(SITEMAP_DIR.'/sitemap.xsl')) ? '<?xml-stylesheet type="text/xsl" href="'.$home.'/index.php?go=xsl"?>'."\n" : '');
    $opt = static fn(string $tag, mixed $val): string => (!empty($val) && $val !== '0') ? '<'.$tag.'>'.$val.'</'.$tag.'>' : '';
    $line = static fn(string $loc, string $last, string $key): string => '<url><loc>'.htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
        .($last !== '' && !empty($sm['dat_'.$key]) ? '<lastmod>'.$last.'</lastmod>' : '').$opt('changefreq', $sm['fr_'.$key] ?? '').$opt('priority', $sm['pr_'.$key] ?? '')
        .'</url>'."\n";
    $files = [];
    $fh = null;
    $inset = 0;
    $total = 0;
    $put = static function (string $url) use (&$files, &$fh, &$inset, &$total, $head): void {
        if ($fh !== null && $inset >= 50000) {
            fwrite($fh, '</urlset>');
            fclose($fh);
            $fh = null;
        }
        if ($fh === null) {
            $files[] = PUBLIC_DIR.'/sitemap-'.(count($files) + 1).'.xml';
            $fh = fopen(end($files), 'wb');
            if ($fh === false) throw new RuntimeException('a sitemap file cannot be opened');
            fwrite($fh, $head.'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n");
            $inset = 0;
        }
        fwrite($fh, $url);
        $inset++;
        $total++;
    };
    try {
        if ($sm['gen_h']) $put($line(getPublicUrl(), $date, 'h'));
        if ($sm['gen_m']) foreach (array_merge(array_keys($info), array_keys($types)) as $key) $put($line(getPublicUrl(['name' => $key]), $date, 'm'));
        if ($sm['gen_m']) foreach ($paths as $key => $path) $put($line(getPublicUrl(['name' => 'page-'.$key, 'route' => $path]), $date, 'm'));
        foreach (array_keys($info) as $key) {
            $result = $db->getSqlQuery('SELECT id, modul, title, parent, pview FROM '.PREFIX_DB.'_categories WHERE modul = :mod', ['mod' => $key]);
            while ([$cid, $cmodul, $title, $parent, $pview] = $db->getSqlRow($result)) {
                if ($cmodul === 'forum' && !$guest((string)$pview)) continue;
                $cd[$cid] = [$cid, $parent, $title, $cmodul];
                if ($sm['gen_c']) $put($line(getPublicUrl(['name' => $cmodul, 'cat' => $cid]), $date, 'c'));
            }
        }
        if ($sm['gen_c']) foreach ($ncats as $key => $cats) foreach (array_keys($cats) as $cid) $put($line(getPublicUrl(['name' => $key, 'cat' => $cid]), $date, 'c'));
        foreach ($info as $key => $val) {
            $map[$key] = [];
            foreach ($val as $one) {
                if (!$one[0]) continue;
                $link = ['name' => $key, 'op' => 'view', 'id' => $one[0], 'route' => $one[5]];
                if ($sm['gen_p']) $put($line(getPublicUrl($link), format_time($one[3], 'Y-m-d'), 'p'));
                $cid = isset($cd[$one[1]]) ? $one[1] : 0;
                $map[$key][$cid] = true;
                if ($sm['txt']) $note($key.'-'.$cid, (string)$one[3], (string)$one[2], getSeoUrl($link), ($key === 'account') ? '' : (string)$one[3]);
            }
        }
        foreach ($ncats as $key => $cats) $map[$key] = array_fill_keys(array_keys($cats), true);
        if (($sm['gen_p'] || $sm['txt']) && $types) {
            $query = new NodeQuery($db, new NodeContext(0, [], 0, [], false, false, '', $conf['multilingual'] ? (string)$conf['language'] : ''), $fld);
            $after = 0;
            $size = $query->getTargetSize();
            do {
                $rows = $query->getNodeSitemap($after, $size);
                foreach ($rows as $row) {
                    $link = ['name' => $row['name'], 'op' => 'view', 'id' => $row['id'], 'route' => $row['path']];
                    $time = (string)$row['published'];
                    if ($sm['gen_p']) $put($line(getPublicUrl($link), substr($row['updated'], 0, 10), 'p'));
                    $cid = isset($ncats[$row['name']][$row['cid']]) ? $row['cid'] : 0;
                    $map[$row['name']][$cid] = true;
                    if ($sm['txt']) $note($row['name'].'-'.$cid, $time, (string)$row['title'], getSeoUrl($link), $time);
                    $after = $row['id'];
                }
            } while (count($rows) === $size);
        }
        if ($fh !== null) {
            fwrite($fh, '</urlset>');
            fclose($fh);
            $fh = null;
        }
    } catch (Throwable $err) {
        if ($fh !== null) fclose($fh);
        foreach (array_merge($files, glob(SITEMAP_DIR.'/'.$stamp.'-*.rows') ?: []) as $file) if (is_file($file)) unlink($file);
        Logger::addSite('error', 'Sitemap: the generation failed', ['error' => $err->getMessage()]);
        return ['status' => 'failed', 'message' => 'Sitemap generation failed'];
    }
    if ($sm['txt']) {
        $dump();
        $secs = [];
        foreach ($map as $key => $cats) {
            $list = [];
            foreach (array_keys($cats) as $cid) {
                $file = SITEMAP_DIR.'/'.$stamp.'-'.$key.'-'.$cid.'.rows';
                $rows = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
                rsort($rows);
                if ($rows) file_put_contents($file, implode("\n", $rows)."\n");
                $name = isset($ncats[$key][$cid]) ? getConst($ncats[$key][$cid]) : (string)($cd[$cid][2] ?? '');
                $list[] = ['id' => $cid, 'title' => $name, 'href' => ($name !== '') ? getSeoUrl(['name' => $key, 'cat' => $cid]) : '', 'count' => count($rows),
                    'rows' => array_map(static fn(string $v): array => json_decode($v, true), array_slice($rows, 0, $top))];
            }
            $secs[] = ['name' => $key, 'title' => getModuleName($key), 'href' => getSeoUrl(['name' => $key]), 'cats' => $list];
        }
        $rows = [];
        foreach ($paths as $key => $path) $rows[] = ['', (string)($lout->getPage($key)['title'] ?? '') ?: $path, getSeoUrl(['name' => 'page-'.$key, 'route' => $path]), ''];
        $list = [['id' => 0, 'title' => '', 'href' => '', 'count' => count($rows), 'rows' => $rows]];
        if ($rows) $secs[] = ['name' => 'page', 'icon' => 'file-text', 'title' => _PAGENAV, 'href' => '', 'cats' => $list];
        file_put_contents(SITEMAP_DIR.'/sitemap.json', json_encode(['stamp' => $stamp, 'secs' => $secs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach (glob(SITEMAP_DIR.'/*.rows') ?: [] as $old) if (!str_starts_with(basename($old), $stamp.'-')) unlink($old);
    }
    $keep = [];
    if (count($files) > 1) {
        $links = '';
        foreach ($files as $file) {
            if (filesize($file) >= 10485760 && checkCompress()['gz'] && addCompress(dirname($file), $file, basename($file), 'gz', true)) $file .= '.gz';
            $keep[] = basename($file);
            $links .= '<sitemap><loc>'.$home.'/'.basename($file).'</loc><lastmod>'.$date.'</lastmod></sitemap>'."\n";
        }
        file_put_contents(PUBLIC_DIR.'/sitemap.xml', $head.'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".$links.'</sitemapindex>');
    } elseif ($files) {
        rename($files[0], PUBLIC_DIR.'/sitemap.xml');
    } else {
        file_put_contents(PUBLIC_DIR.'/sitemap.xml', $head.'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".'</urlset>');
    }
    foreach (glob(PUBLIC_DIR.'/sitemap-*.xml*') ?: [] as $old) {
        if (preg_match('/^sitemap-[1-9][0-9]*\.xml(?:\.gz)?$/D', basename($old)) && !in_array(basename($old), $keep, true)) unlink($old);
    }
    $robot = PUBLIC_DIR.'/robots.txt';
    $rtext = is_file($robot) ? (string)file_get_contents($robot) : '';
    $rline = 'Sitemap: '.getPublicUrl('sitemap.xml');
    $rpat = '#^Sitemap:[ \t]*(?:\S*/)?sitemap\.xml[ \t]*(\r?)$#mi';
    $rnew = preg_match($rpat, $rtext) ? (string)preg_replace_callback($rpat, fn(array $v): string => $rline.$v[1], $rtext) : rtrim($rtext)."\n\n".$rline."\n";
    if ($rnew !== $rtext) file_put_contents($robot, ltrim($rnew));
    return [
        'status' => 'success',
        'message' => 'Sitemap generation completed',
        'extra' => [
            'last_map_size' => file_exists(PUBLIC_DIR.'/sitemap.xml') ? (int)filesize(PUBLIC_DIR.'/sitemap.xml') : 0,
            'last_url_count' => $total,
            'last_output' => 'sitemap.xml',
        ],
    ];
}

# Navigation tabs (compact, synchronized & sequential IDs)
function getNaviTabs(int $id = 0, string $pref = '', array $tabs = [], array $conts = []): string {
    global $tpl;
    $tabs = is_array($tabs) ? $tabs : [];
    $conts = is_array($conts) ? $conts : [];
    $cnt = 0;
    $pairs = array_filter(array_map(
        function($k, $t, $c) use (&$cnt) {
            if (!empty($t) && !empty($c)) {
                $p = ['id' => $cnt, 'tab' => $t, 'cont' => $c];
                $cnt++;
                return $p;
            }
            return null;
        },
        array_keys($tabs),
        $tabs,
        $conts
    ));
    if (!$pairs) return '';
    static $seq = 0;
    $gid = 'sl-tabs-'.preg_replace('/[^a-z0-9_-]/i', '', $pref.$id).'-'.(++$seq);
    $tlinks = implode('', array_map(static function($p) use ($tpl, $gid): string {
        $args = [
            'href' => '#',
            'is_active' => $p['id'] === 0,
            'rel' => $gid.'-'.$p['id'],
            'title' => strip_tags((string)$p['tab']),
        ];
        $key = preg_match('/<[^>]+>/', (string)$p['tab']) ? 'label_html' : 'label';
        $args[$key] = (string)$p['tab'];
        return $tpl->getHtmlFrag('tabs-link', $args);
    }, $pairs));
    $cdivs = implode('', array_map(static fn($p): string => $tpl->getHtmlFrag('tabs-panel', ['panel_id' => $gid.'-'.$p['id'], 'content_html' => $p['cont']]), $pairs));
    return $tpl->getHtmlPart('tabs', ['id' => $gid, 'is_runtime' => true, 'tabs_html' => $tlinks, 'content_html' => $cdivs]);
}

# Render the captcha block for a form action (empty when not required)
function getCaptcha(string $act): string {
    return Captcha::html($act);
}

# Serve a captcha challenge as JSON for the given action
function getCaptchaChallenge(string $act): void {
    Captcha::challenge($act);
}

# Resolve intrinsic [width, height] for CLS-safe image attributes; [0, 0] when unknown
function getImageBox(string $file): array {
    if (!is_file($file)) return [0, 0];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        $svg = (string)file_get_contents($file);
        if (preg_match('/viewBox\s*=\s*"\s*[\d.eE+-]+\s+[\d.eE+-]+\s+([\d.eE+-]+)\s+([\d.eE+-]+)/', $svg, $m)) {
            $w = (int)round((float)$m[1]);
            $h = (int)round((float)$m[2]);
            if ($w > 0 && $h > 0) return [$w, $h];
        }
        return [0, 0];
    }
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif'], true)) return [0, 0];
    $info = getimagesize($file);
    return (is_array($info) && $info[0] > 0 && $info[1] > 0) ? [(int)$info[0], (int)$info[1]] : [0, 0];
}

# Voting view
function getVotingView(int $id = 0, string $votid = '', bool $force = false, array $more = []): string {
    global $db, $afile, $user, $locale, $conf, $tpl;
    if (!$id) $id = getVar('get', 'id', 'num', 0);
    if (!$votid) $votid = filterVar(getVar('get', 'votid', 'text'));
    if (!$votid) $votid = filterVar(getVar('post', 'votid', 'text', 'voting')) ?: 'voting';
    $ispage = !$force && $votid === 'voting';
    $iswidget = !$force && $votid === 'blockvoting';
    $issection = !$ispage && !$iswidget;

    if ($force) {
        $qwhere = '1 = 1';
        $qpars = [];
    } else {
        $qwhere = "time <= NOW() AND (enddate >= NOW() AND status = '0' OR status = '1')";
        $qpars = [];
        if ($conf['multilingual'] == 1) {
            $qwhere = "(lang = :locale OR lang = '') AND ".$qwhere;
            $qpars = ['locale' => $locale];
        }
    }

    $result = $db->getSqlQuery(
        'SELECT v.modul, v.title, v.body, v.answer, v.enddate, v.multi, v.comments, v.acomm, v.typ, r.path FROM '.PREFIX_DB.'_voting AS v'
        .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'poll\' AND r.oid = v.id AND r.cur = 1 WHERE v.id = :id AND '.$qwhere,
        array_merge(['id' => $id], $qpars)
    );
    if ($db->getSqlRowCount($result) < 1) {
        return $tpl->getHtmlFrag('empty', ['is_small' => true]);
    }

    [$modul, $title, $body, $answer, $end, $multi, $comm, $acomm, $typ, $route] = $db->getSqlRow($result);
    $page = getSeoUrl(['name' => 'voting', 'op' => 'view', 'id' => $id, 'route' => $route]);
    $cmod = substr('voting', 0, 2).'-'.$id;
    $cook = isset($_COOKIE[$cmod]) ? intval($_COOKIE[$cmod]) : 0;
    $uid = is_user() ? intval(substr($user[0], 0, 11)) : 0;

    $db->getSqlQuery('DELETE FROM '.PREFIX_DB."_rating WHERE time < :past AND modul = 'voting'", ['past' => time() - intval($conf['voting']['voting_t'])]);
    [$num] = $db->getSqlRow($db->getSqlQuery(
        'SELECT COUNT(id) FROM '.PREFIX_DB."_rating WHERE (mid = :id AND modul = 'voting' AND ip = :ip)"
        ." OR (mid = :id2 AND modul = 'voting' AND uid = :uid AND uid != '0')",
        ['id' => $id, 'ip' => getIp(), 'id2' => $id, 'uid' => $uid]
    ));
    $rate = $force || $cook == $id || $num > 0 || strtotime($end) <= time();
    if (!$force && !$typ && $rate) {
        return $tpl->getHtmlFrag('alert', ['text' => _VCLINFO, 'meta' => '', 'type' => 'info', 'is_warn' => false]);
    }

    $body = explode('|', $body);
    $answer = explode('|', $answer);
    $vote = array_sum($answer);
    $ints = array_map('intval', $answer);
    $top = ($rate && $vote > 0) ? array_search(max($ints), $ints) : -1;
    $items = '';
    foreach ($body as $idx => $text) {
        $ord = $idx + 1;
        $pn = $idx % 5 + 1;
        $cnt = intval($answer[$idx] ?? 0);
        $perc = ($vote > 0) ? number_format(100 * $cnt / $vote, 2) : '0.00';

        if ($rate) {
            $items .= $tpl->getHtmlFrag('voting-view', [
                'text' => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'text_safe' => $text,
                'n' => $ord,
                'pn' => $pn,
                'percent' => $perc,
                'votes_label' => _VOTES,
                'votes' => $cnt,
                'is_lead' => ($idx === $top),
            ]);
            continue;
        }

        $field = $multi
            ? $tpl->getHtmlFrag('checkbox', ['name_attr' => 'body[]', 'value_attr' => (string)$ord, 'label_text' => $text, 'is_plain' => true])
            : $tpl->getHtmlFrag('radio', ['name_attr' => 'body[]', 'value_attr' => (string)$ord, 'label_text' => $text]);
        $items .= $tpl->getHtmlFrag('list-item', ['content_html' => $field]);
    }

    [$vnum] = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(id) FROM '.PREFIX_DB.'_voting WHERE '.$qwhere, $qpars));
    $dial = [];
    if (!$force && is_moder('voting')) {
        $edit = HOME_PATH.$afile.'.php?name=voting&op=';
        $dial = getTplEditMenu($edit.'add&id='.$id, $edit.'delete&id[]='.$id.'&refer=1', $title, 'voting')['dial'];
    }
    $dial = $force ? [] : array_merge($dial, $more);
    $admin = $dial ? $tpl->getHtmlFrag('dial', ['dial_title' => _EDITOR, 'dial' => $dial]) : '';

    $post = (!$force && !$rate) ? $tpl->getHtmlFrag('link', [
        'href' => HOME_PATH.'index.php?go=1&op=updateVotingResult&votid='.$votid,
        'is_post' => true,
        'hx_target' => '#rep'.$votid,
        'hx_include' => '#form'.$votid,
        'title' => _VOTE,
        'label' => _VOTE,
        'icon_name' => 'check2-square',
        'is_button_blue' => true,
    ]) : '';
    $polls = (!$force && $vnum > 1) ? $tpl->getHtmlFrag('link', [
        'href' => getSeoUrl(['name' => 'voting']),
        'title' => _POLLS,
        'label' => _POLLS,
        'icon_name' => 'card-checklist',
        'chip_tone' => 'accent',
    ]) : '';
    $votes = $force ? '' : $tpl->getHtmlFrag('span', ['is_votes' => true, 'text' => _VOTES.': '.$vote]);
    if (!$force && !$modul && $votid != 'voting') {
        $votes = $tpl->getHtmlFrag('link', ['href' => $page, 'title' => _VOTES, 'label' => _VOTES.': '.$vote, 'is_votes' => true]);
    }
    $com = (!$force && !$modul && $acomm) ? $tpl->getHtmlFrag('link', [
        'href' => $page.'#comm',
        'title' => _COMMENTS,
        'label' => _COMMENTS.': '.$comm,
        'is_comments' => true,
        'chip_tone' => 'info',
    ]) : '';

    return $tpl->getHtmlPart('voting-widget', [
        'has_form'   => !$rate,
        'is_view'    => $votid === 'voting',
        'is_page'    => $ispage,
        'is_section' => $issection,
        'is_widget'  => $iswidget,
        'form_id'    => 'form'.$votid,
        'poll_id'    => $id,
        'token'      => getSiteToken(),
        'title'      => $title,
        'items_html' => $items,
        'admin_html' => $admin,
        'post_html'  => $post,
        'polls_html' => $polls,
        'votes_html' => $votes,
        'comm_html'  => $com,
        'live_every' => (!$force && $rate && strtotime($end) > time()) ? getLiveEvery('site') : 0,
        'live_query' => 'go=1&op=getVotingView&id='.$id.'&votid='.$votid,
        'is_closed' => (!$force && $rate && strtotime($end) <= time()),
        'end_label' => _VOTING_END,
    ]);
}

# Converts PHP memory_limit to bytes
function getMemoryLimitBytes(bool $safe = false): int {
    $limit = ini_get('memory_limit');
    if ($limit === false || $limit === '' || $limit === '-1') return ($safe) ? max(memory_get_usage(true) * 2, 134217728) : 0;
    $limit = trim($limit);
    if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([KMG])?$/i', $limit, $matches)) return max(0, (int)$limit);
    $value = (float)$matches[1];
    $unit = strtoupper($matches[2] ?? '');
    if ($unit === 'G') return (int)($value * 1024 * 1024 * 1024);
    if ($unit === 'M') return (int)($value * 1024 * 1024);
    if ($unit === 'K') return (int)($value * 1024);
    return (int)$value;
}

# Return one final request metrics snapshot for footer and debug panel formatting
function getLoadStats(): array {
    global $db, $sgtime;
    $qnum = (int)$db->qnum;
    $sql = (float)$db->sqltime;
    return [
        'mem' => memory_get_peak_usage(),
        'gen' => microtime(true) - $sgtime,
        'qnum' => $qnum,
        'sql' => $sql,
        'avg' => ($qnum > 0) ? ($sql / $qnum) : 0.0,
    ];
}

# The average page of the running hour from the load fields of statistic.log, or of the hour before while this one has none; a page counts only once the statistic is on
function getLoadAverage(): array {
    $stat = getStatsToday();
    $hour = (int)date('G');
    $day = $stat['date'] === date('d.m.Y');
    if ($day && $stat['gen'][$hour] === 0 && $hour > 0) $hour--;
    $num = ($day && $stat['gen'][$hour] > 0) ? $stat['hours'][$hour] : 0;
    return ['num' => $num, 'gen' => $num ? $stat['gen'][$hour] / 1000 / $num : null, 'sql' => $num ? $stat['sql'][$hour] / $num : null,
        'mem' => $num ? $stat['mem'][$hour] * 1024 / $num : null];
}

# Turn a per cent into a tone on the one ladder every gauge and ring uses; the names are the tone classes of both themes, and a value past an end takes that end
function getPercentTone(float $part): string {
    if ($part > 95) return 'danger';
    if ($part > 75) return 'warn';
    if ($part > 50) return 'info';
    return 'ok';
}

# The four ceilings every load gauge is measured against: memory limit, two seconds of generation, fifty queries, ten milliseconds per query; debug panel and presentation agree
function getLoadLimits(): array {
    return ['mem' => getMemoryLimitBytes(), 'gen' => 2.0, 'qnum' => 50, 'qtime' => 0.010];
}

# Returns rendered system debug information
function getDebugSystemInfo(array $stats = []): string {
    global $tpl;
    if ($stats === []) $stats = getLoadStats();
    $max = getLoadLimits();
    $metric = static function (float $value, float $max): array {
        $percent = ($max > 0) ? ($value * 100 / $max) : 0.0;
        $percent = min(100.0, max(0.0, $percent));
        $state = getPercentTone($percent);
        return [
            'percent' => number_format($percent, 1, '.', ''),
            'progress' => ['ok' => '2', 'info' => '1', 'warn' => '3', 'danger' => '4'][$state],
            'is_success' => $state === 'ok',
            'is_info' => $state === 'info',
            'is_warn' => $state === 'warn',
            'is_danger' => $state === 'danger',
        ];
    };
    $memuse = (int)($stats['mem'] ?? memory_get_peak_usage());
    $gentime = (float)($stats['gen'] ?? 0.0);
    $sqltime = (float)($stats['sql'] ?? 0.0);
    $qnum = (int)($stats['qnum'] ?? 0);
    $avg = (float)($stats['avg'] ?? (($qnum > 0) ? ($sqltime / $qnum) : 0.0));
    $mem = $metric($memuse, $max['mem']);
    $gen = $metric($gentime, $max['gen']);
    $queries = $metric($qnum, $max['qnum']);
    $sql = $metric($avg, $max['qtime']);
    $data = [
        'lbl_meml' => _MEMUSAGE,
        'mem_title' => ($max['mem'] > 0) ? $mem['percent'].'%' : _NO_INFO,
        'mem_value' => filterSize($memuse),
        'mem_limit' => ($max['mem'] > 0) ? filterSize($max['mem']) : _NO_INFO,
        'generation_label' => _PAGETIME,
        'generation_text' => sprintf('%.3f', $gentime).' '._SEC.'.',
        'generation_title' => $gen['percent'].'%',
        'db_queries_label' => _DBQUERY,
        'db_queries_text' => $qnum,
        'db_queries_title' => $qnum.' / '.$max['qnum'],
        'db_time_label' => _DBQTIME,
        'db_text' => sprintf('%.3f', $sqltime).' '._SEC.'. / Ø '.sprintf('%.4f', $avg).' '._SEC.'.',
        'db_title' => 'Ø '.sprintf('%.4f', $avg).' '._SEC.'.',
    ];
    foreach (['mem' => $mem, 'generation' => $gen, 'db_queries' => $queries, 'db' => $sql] as $name => $item) {
        $data[$name.'_is_success'] = $item['is_success'];
        $data[$name.'_is_info'] = $item['is_info'];
        $data[$name.'_is_warn'] = $item['is_warn'];
        $data[$name.'_is_danger'] = $item['is_danger'];
        $data[$name.'_percent'] = $item['percent'];
        $data[$name.'_progress'] = $item['progress'];
    }
    return $tpl->getHtmlFrag('debug-stats', $data);
}

# Returns recent PHP and SQL debug log entries
function getDebugErrors(): string {
    global $tpl;
    $logs = [
        'PHP' => LOGS_DIR.'/error_php.log',
        'SQL' => LOGS_DIR.'/error_sql.log',
    ];
    $rows = [];
    foreach ($logs as $chan => $file) {
        if (!is_file($file) || !is_readable($file)) continue;
        $size = filesize($file);
        if (!$size) continue;
        $open = fopen($file, 'rb');
        if (!$open) continue;
        $text = '';
        $pos = $size;
        while ($pos > 0 && substr_count($text, "\n") <= 4) {
            $step = min(8192, $pos);
            $pos -= $step;
            if (fseek($open, $pos) !== 0) break;
            $read = fread($open, $step);
            if ($read === false) break;
            $text = $read.$text;
        }
        fclose($open);
        $list = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn($line) => $line !== ''));
        if (!$list) continue;
        foreach (array_slice($list, -4) as $line) {
            $data = json_decode($line, true);
            $time = is_array($data) ? (string)($data['ts'] ?? '') : '';
            $msg = is_array($data) ? (string)($data['msg'] ?? $line) : $line;
            $url = is_array($data) ? (string)($data['url'] ?? '') : '';
            $rows[] = ['time' => $time, 'chan' => $chan, 'msg' => cutstr($msg, 180), 'url' => cutstr($url, 80)];
        }
    }
    if (!$rows) return '';
    usort($rows, static fn($one, $two) => strcmp($two['time'], $one['time']));
    $html = '';
    foreach (array_slice($rows, 0, 4) as $row) {
        $dt = ($row['time'] !== '') ? date_create($row['time']) : false;
        $time = $dt ? $dt->format(_TIMESTRING) : '';
        $text = (($time !== '') ? $time.' ' : '').$row['chan'].': '.$row['msg'].(($row['url'] !== '') ? ' - '.$row['url'] : '');
        $html .= $tpl->getHtmlFrag('list-item', ['content_html' => $tpl->getHtmlFrag('span', ['text' => $text])]);
    }
    return $tpl->getHtmlFrag('list', ['is_unordered' => true, 'items_html' => $html]);
}

# Variable analyzer; self-guarded so direct calls follow the configured debug visibility, and every printed value is escaped whatever the source
function getVariables(): string {
    global $db, $conf, $tpl;
    if (!checkDebugView()) return '';
    $cont = '';
    $cvar = explode(',', $conf['variables']);
    $rows = [];
    if ($cvar[1]) {
        $rows[] = ['icon' => 'speedometer2', 'title' => _SYSTEM_INFO, 'content_html' => DBG_MARK];
        if (isAdmin()) {
            $errors = getDebugErrors();
            if ($errors !== '') $rows[] = ['icon' => 'bug', 'title' => _ERRLOG, 'content_html' => $errors];
        }
    }
    $vars = [
        2 => ['POST', 'box-arrow-in-down', $_POST],
        3 => ['GET', 'link-45deg', $_GET],
        4 => ['COOKIE', 'cookie', $_COOKIE],
        5 => ['FILES', 'paperclip', $_FILES],
        6 => ['SESSION', 'key', $_SESSION],
        7 => ['SERVER', 'hdd-rack', $_SERVER],
    ];
    foreach ($vars as $key => $var) {
        if (!$cvar[$key] || !$var[2]) continue;
        $rows[] = [
            'icon' => $var[1],
            'title' => _AVARIABLES.': '.$var[0],
            'content_html' => htmlspecialchars(print_r($var[2], true)),
        ];
    }
    if ($cvar[8]) $rows[] = ['icon' => 'database', 'title' => _AQUERY_DB, 'content_html' => $db->getSqlTraceHtml()];
    foreach ($rows as $row) $cont .= $tpl->getHtmlFrag('pane', ['is_debug' => true] + $row);
    return $cont;
}

# Random password generation
function getRandomString(int $m): string {
    $m = intval($m);
    $pass = '';
    for ($i = 0; $i < $m; $i++) {
        $te = random_int(48, 122);
        if (($te > 57 && $te < 65) || ($te > 90 && $te < 97)) $te = $te - 9;
        $pass .= chr($te);
    }
    return $pass;
}

# The meta image of a text, [attach] before a Markdown image, never a data URI; a caller rendering another module names it, or the request module decides the path
function getImgText(string $text, string $type = '', bool $check = true, string $mod = '', array $own = []): string|false {
 global $conf;
    $mod = filterVar(($mod !== '') ? $mod : (string)($conf['name'] ?? ''));
    if (preg_match('#\[attach=(.*?)\s(.*?)\]#i', $text, $match)) {
        $fname = basename(trim($match[1]));
        $thumb = !$type && stripos($match[0], ' size=full]') === false;
        $img = $own ? getFileService()->getFileUrl($own[0], $mod, $own[1], $fname, $thumb) : getUploadUrl(getUploadFolder($mod).'/'.($thumb ? 'thumb/' : '').$fname);
    } elseif (preg_match('#!\[(?:\\\\.|[^\]\\\\])*\]\(\s*(?:<([^<>\n]+)>|([^\s<>()]+))#', $text, $match)) {
        $img = trim($match[1] !== '' ? $match[1] : $match[2]);
    } else {
        $img = '';
    }
    if ($img !== '' && stripos($img, 'data:') === 0) $img = '';
    $rel = str_replace('\\', '/', rawurldecode($img));
    $rel = str_starts_with($rel, HOME_PATH) ? substr($rel, strlen(HOME_PATH)) : ltrim($rel, '/');
    $path = empty($img) ? '' : (str_starts_with($rel, 'uploads/') ? UPLOADS_DIR.substr($rel, 7) : PUBLIC_DIR.'/'.$rel);
    $img = empty($img) ? false : ($check ? (file_exists($path) ? $img : false) : $img);
    return $img;
}

# The address of a page from the root: the passed or category path absorbs its keys, else module, operation and id; sorted query; a missing route is logged with its caller
function getSeoUrl(array $params): string {
    $name = (string)($params['name'] ?? '');
    $op = (string)($params['op'] ?? '');
    $cat = intval($params['cat'] ?? 0);
    $has = array_key_exists('route', $params);
    $path = (string)($params['route'] ?? '');
    if (!$has && $cat > 0 && $name !== '' && $op === '') [$path, $has] = [getCategoryMap($name)[$cat]['path'] ?? '', true];
    if (!$has && $op === 'view' && (isset($params['id']) || isset($params['uname']))) {
        $line = array_map(fn(array $v): string => basename($v['file'] ?? '').':'.($v['line'] ?? 0), array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2), 0, 2));
        Logger::addSite('warning', 'getSeoUrl: an entity link without its route', ['name' => $name, 'caller' => implode(' < ', $line)]);
    }
    $drop = ['route', 'name', 'op', 'id'];
    if ($path !== '') {
        $drop = array_merge($drop, ['cat', 'uname']);
        if ($op !== '' && $op !== 'view') unset($drop[2]);
    } elseif ($name !== '') {
        $id = (string)($params['id'] ?? '');
        $path = $name.(($op !== '') ? '/'.$op.(ctype_digit($id) ? '/'.$id : '') : '');
        if ($op === '' || !ctype_digit($id)) unset($drop[3]);
    }
    $rest = array_diff_key($params, array_flip($drop));
    if (intval($rest['page'] ?? 2) < 2) unset($rest['page']);
    ksort($rest, SORT_STRING);
    $query = implode('&', array_map(fn(int|string $k, mixed $v): string => $k.'='.$v, array_keys($rest), $rest));
    return HOME_PATH.$path.(($query !== '') ? '?'.$query : '');
}

# The name of an address from a stored, escaped title of any of the six locales in one Latin table, its locale being unknown; hyphens, cut to 80 at a hyphen
function filterSlug(string $text): string {
    static $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'i',
        'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f',
        'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'і' => 'i', 'ї' => 'yi', 'є' => 'ye', 'ґ' => 'g',
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        'à' => 'a', 'â' => 'a', 'æ' => 'ae', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o',
        'œ' => 'oe', 'ù' => 'u', 'û' => 'u', 'ÿ' => 'y',
        '\'' => '', '’' => '', 'ʼ' => '',
    ];
    $text = strtr(mb_strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8'), $map);
    $text = trim(preg_replace('/[^a-z0-9]+/', '-', $text) ?? '', '-');
    if (strlen($text) <= 80) return $text;
    $cut = strrpos(substr($text, 0, 81), '-');
    return substr($text, 0, ($cut === false) ? 80 : $cut);
}

# Give each entity due an address and lacking one its first path, hubs before pages and oldest first so collisions resolve alike; answers the paths given per kind
function addRouteBacklog(): array {
    global $db;
    $rte = new Route($db);
    $live = implode(', ', [NodeStatus::Published->value, NodeStatus::Disabled->value, NodeStatus::Deleted->value]);
    $cats = 'SELECT id, title FROM '.PREFIX_DB.'_categories WHERE modul = :mod ORDER BY id';
    $list = [['type', '', 'SELECT id, name AS title FROM '.PREFIX_DB.'_node_types ORDER BY id', []]];
    $res = $db->getSqlQuery('SELECT id, name, ext FROM '.PREFIX_DB.'_node_types ORDER BY id');
    if ($res === false) throw new RuntimeException('Route: the types cannot be read');
    foreach ($db->getSqlRows($res) ?: [] as $row) {
        $list[] = ['cat', $row['name'], $cats, ['mod' => $row['name']]];
        $sql = 'SELECT id, title FROM '.PREFIX_DB.'_nodes WHERE tid = :tid AND status IN ('.$live.') AND published <= NOW() ORDER BY id';
        if ($row['ext'] !== 'support') $list[] = ['node', $row['name'], $sql, ['tid' => intval($row['id'])]];
    }
    $list[] = ['cat', 'forum', $cats, ['mod' => 'forum']];
    $list[] = ['topic', 'forum', 'SELECT id, title FROM '.PREFIX_DB.'_forum WHERE pid = 0 ORDER BY id', []];
    $list[] = ['user', 'users', 'SELECT id, name AS title FROM '.PREFIX_DB.'_users ORDER BY id', []];
    $list[] = ['poll', 'voting', 'SELECT id, title FROM '.PREFIX_DB.'_voting WHERE modul = \'\' ORDER BY id', []];
    $out = array_fill_keys(['type', 'cat', 'node', 'topic', 'user', 'poll'], 0);
    foreach ($list as [$kind, $pref, $sql, $pars]) {
        $res = $db->getSqlQuery($sql, $pars);
        $got = $db->getSqlQuery('SELECT oid FROM '.PREFIX_DB.'_routes WHERE kind = :kind AND cur = 1', ['kind' => $kind]);
        if ($res === false || $got === false) throw new RuntimeException('Route: the entities of '.$kind.' cannot be read');
        $have = array_flip(array_map('intval', array_column($db->getSqlRows($got) ?: [], 'oid')));
        $todo = array_filter($db->getSqlRows($res) ?: [], fn(array $v): bool => !isset($have[intval($v['id'])]));
        foreach (array_chunk($todo, 500) as $part) {
            if (!$db->setSqlBegin()) throw new RuntimeException('Route: the transaction of '.$kind.' cannot be started');
            try {
                foreach ($part as $row) {
                    if ($rte->addRoute($kind, intval($row['id']), $pref, (string)$row['title']) === '') throw new RuntimeException('Route: '.$kind.' '.$row['id'].' got no path');
                }
                if (!$db->setSqlCommit()) throw new RuntimeException('Route: the commit of '.$kind.' failed');
            } catch (Throwable $err) {
                $db->setSqlRollback();
                throw $err;
            }
            $out[$kind] += count($part);
        }
        if ($kind === 'cat' && $todo) deleteCategoryMap($pref);
    }
    return $out;
}

# Answer the theme of the request; the panel keeps its own, as site themes lack its partials such as the login form, and ADMIN_FILE counts only where set before boot
function getTheme(): string {
    static $cached = null;
    if ($cached !== null) return $cached;
    global $user, $conf;
    $default = defined('ADMIN_FILE') ? 'admin' : ($conf['theme'] ?? 'default');
    if (is_user() && !defined('ADMIN_FILE')) {
        $utheme = $user[4] ?? '';
        if ($utheme !== '' && checkThemeAssets($utheme)) return $cached = $utheme;
    }
    if (!checkThemeAssets($default)) {
        $why = implode(', ', array_map(static fn($v) => $v['code'].' '.$v['name'], getThemeFaults($default)));
        Logger::addSite('error', 'Active theme incomplete: '.$default, ['theme' => $default, 'faults' => $why]);
    }
    return $cached = $default;
}

# Return the colour mode of the mode cookie; auto answers everything unrecognised, an absent cookie included, because it follows the operating system
function getThemeMode(): string {
    $mode = getCookies('mode');
    return in_array($mode, ['light', 'dark'], true) ? $mode : 'auto';
}

# Store the colour mode a toggle asked for; anything but light or dark drops the cookie and hands the page back to the operating system
function setThemeMode(string $mode): void {
    if (in_array($mode, ['light', 'dark'], true)) setCookies('mode', time() + 31536000, $mode);
    else setCookiesDelete('mode');
}

# Whether a shell flag of the panel options is on: still motion or the folded rail, read before the first byte, so the first paint carries it
function isThemeFlag(string $key): bool {
    return getCookies($key) === '1';
}

# Render the colour mode control; it posts with a token because setCookies() marks the cookie httponly, and auto stands between light and dark as on a scale
function getThemeModeSwitch(string $action): string {
    global $tpl;
    $icon = ['auto' => 'circle-half', 'light' => 'sun', 'dark' => 'moon'];
    $name = ['auto' => _MODE_AUTO, 'light' => _MODE_LIGHT, 'dark' => _MODE_DARK];
    $mode = getThemeMode();
    $html = '';
    foreach (['op' => 'mode', 'refer' => '1', 'token' => getSiteToken('mode')] as $key => $val) {
        $html .= $tpl->getHtmlFrag('hidden', ['name_attr' => $key, 'value_attr' => $val, 'input_attr' => '']);
    }
    $list = [];
    foreach (['light', 'auto', 'dark'] as $step) {
        $list[] = ['key' => $step, 'title' => $name[$step], 'icon_name' => $icon[$step], 'is_now' => $step === $mode ? '1' : ''];
    }
    return $tpl->getHtmlFrag('mode-switch', ['action' => $action, 'hidden' => $html, 'modes' => $list, 'field' => 'mode']);
}

# Whether the runtime accepts a theme folder, remembered for the request; the reasons of a refusal are getThemeFaults()
function checkThemeAssets(string $name): bool {
    static $cache = [];
    return $cache[$name] ??= getThemeFaults($name) === [];
}

# List why a theme folder is refused, as rows of code and name in the order an author mends them; the skeleton of tools/ui-contract.php mirrors every name asked here
function getThemeFaults(string $name): array {
    $base = PUBLIC_DIR.'/templates/'.$name.'/';
    $out = [];
    $man = is_file($base.'theme.json') ? json_decode((string)file_get_contents($base.'theme.json'), true) : null;
    if (!is_array($man)) $out[] = ['code' => 'manifest', 'name' => 'theme.json'];
    foreach (is_array($man) ? ['api', 'version'] : [] as $key) {
        if (!is_string($man[$key] ?? null) || $man[$key] === '') $out[] = ['code' => 'field', 'name' => $key];
    }
    $api = is_array($man) ? ($man['api'] ?? '') : '';
    if (is_string($api) && $api !== '' && !in_array($api, THEME_API, true)) $out[] = ['code' => 'api', 'name' => $api];
    $need = [
        'assets/css/base.css',
        'assets/css/theme.css',
        'assets/vendor/bootstrap-icons/css/bootstrap-icons.min.css',
        'assets/vendor/bootstrap-icons/css/fonts/bootstrap-icons.woff2',
        'images/avatars/system/user.svg',
        'images/avatars/system/guest.svg',
        'images/avatars/system/deleted.svg',
    ];
    foreach ($need as $file) {
        if (!is_file($base.$file)) $out[] = ['code' => 'file', 'name' => $file];
    }
    if (!is_dir($base.'images/avatars/presets')) $out[] = ['code' => 'file', 'name' => 'images/avatars/presets'];
    foreach (glob(PUBLIC_DIR.'/plugins/editors/*/manifest.json') ?: [] as $file) {
        $edit = Editor::getManifest(basename(dirname($file)));
        $dec = (array)($edit['theme'] ?? []);
        if (!$dec) continue;
        $skin = 'assets/editors/'.$edit['id'].'/skin.css';
        if (!empty($dec['skin']) && !is_file($base.$skin)) $out[] = ['code' => 'file', 'name' => $skin];
        foreach ((array)($dec['partials'] ?? []) as $part) {
            if (!is_file($base.'partials/'.$part.'.html')) $out[] = ['code' => 'file', 'name' => 'partials/'.$part.'.html'];
        }
    }
    return $out;
}

# Return the line of page generation time and database query count and time for the foot
function getTimeLoads(array $stats = []): string {
    if ($stats === []) $stats = getLoadStats();
    $ttime = sprintf('%.3f', (float)($stats['gen'] ?? 0.0));
    $qnums = (int)($stats['qnum'] ?? 0);
    $sqltime = sprintf('%.3f', (float)($stats['sql'] ?? 0.0));
    $cont = _GENERATION.': '.$ttime.' '._SEC.'. '._AND.' '.$qnums.' '._GENERATION_DB.' '.$sqltime.' '._SEC.'.';
    return $cont;
}

# Return the marker of one figure of the final request snapshot; getTimedHtml() writes the figure in its place, so a page that prints it agrees with the foot
function getLoadMark(string $key): string {
    return LOAD_MARK.$key."\x02";
}

# Replace footer, debug and load markers, a load marker in JSON too, with one final request snapshot; the debug block takes the indent of its line
function getTimedHtml(string $html): string {
    global $conf;
    $hgen = str_contains($html, GEN_MARK);
    $hdbg = str_contains($html, DBG_MARK);
    $hload = str_contains($html, substr(LOAD_MARK, 1));
    if (!$hgen && !$hdbg && !$hload) return $html;
    $stats = getLoadStats();
    $maps = [];
    if ($hgen) $maps[GEN_MARK] = ($conf['db_t'] == '1') ? getTimeLoads($stats) : '';
    if ($hload) {
        $max = getLoadLimits();
        $part = static fn(float $val, float $top): string => (string)(($top > 0) ? (int)min(100, max(0, round($val * 100 / $top))) : 0);
        $figs = [
            'gen_ms' => (string)(int)round($stats['gen'] * 1000), 'qnum' => (string)$stats['qnum'],
            'sql' => filterDecimal($stats['sql'], 4), 'avg' => filterDecimal($stats['avg'], 4), 'mem' => filterDecimal($stats['mem'] / 1048576, 1),
            'gen_part' => $part($stats['gen'], $max['gen']), 'qnum_part' => $part($stats['qnum'], $max['qnum']),
            'mem_part' => $part($stats['mem'], $max['mem']), 'avg_part' => $part($stats['avg'], $max['qtime']),
        ];
        foreach ($figs as $key => $val) {
            $mark = getLoadMark($key);
            $maps[$mark] = $val;
            $maps[substr((string)json_encode($mark), 1, -1)] = $val;
        }
    }
    if ($hdbg) {
        $info = checkDebugView() ? getDebugSystemInfo($stats) : '';
        $line = '/^([ \t]*)'.preg_quote(DBG_MARK, '/').'[ \t]*(\r?\n)?/m';
        $html = (string)preg_replace_callback($line, static fn(array $row): string => Template::getPad($info, $row[1], isset($row[2])), $html);
        $maps[DBG_MARK] = $info;
    }
    return strtr($html, $maps);
}

# Wrap one HTML text into the plain-text mtemp: a block between blank lines is a paragraph with <br> for its lines, and [text] alone keeps the markup it carries
function getMailFrame(string $html): string {
    global $conf, $tpl;
    $parts = [];
    foreach (preg_split('#\R[ \t]*\R\s*#', trim((string)$conf['mtemp'])) ?: [] as $part) {
        $part = trim($part);
        if ($part === '') continue;
        $parts[] = ($part === '[text]') ? ['is_body' => true, 'content_html' => $html] : ['is_body' => false, 'content_html' => str_replace('[text]', $html, nl2br($part, false))];
    }
    return trim($tpl->getHtmlPart('mail-frame', ['parts' => $parts]));
}

# Sign one address for the unsubscribe link of a mailing: the link carries no session, so this key is what proves its holder received a mailing at that address
function getUnsubKey(string $mail): string {
    return substr(hash_hmac('sha256', mb_strtolower(trim($mail)), getSecret('unsub')), 0, 32);
}

# Mail the admins subscribed to a module about new content; the stored module list is only read here, and the title is escaped for the body and plain in the subject
function addAdminMail(bool $enab, string $mod, string $username = '', string $title = '', bool $iscmt = false, string $text = ''): void {
    global $db, $conf, $locale, $mailer;
    $mod = filterVar($mod);
    if (isset($conf['node']['types'][$mod])) $mod = 'node-'.$mod;
    if ($enab && $mod) {
        $kind = $iscmt ? 'comment' : 'content';
        $subject = $iscmt ? $conf['sitename'].' - '.$title.' - '._COMMENT : $conf['sitename'].' - '.$title;
        $puname  = $username ? filterText(substr($username, 0, 25)) : _ANONYM;
        $safe = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $message = $iscmt
            ? getMailFrame(sprintf(_ADDMAILC, $puname, $safe, $text))
            : getMailFrame(sprintf(_ADDMAIL, $puname, $safe));
        $params = [];
        $where = " WHERE smail = '1'";
        if ($conf['multilingual']) {
            $where .= " AND (lang = :lang OR lang = '')";
            $params['lang'] = $locale;
        }
        $result = $db->getSqlQuery('SELECT email, super, modules FROM '.PREFIX_DB.'_admins'.$where.' ORDER BY id', $params);
        while ($row = $db->getSqlRow($result)) {
            [$email, $super, $modules] = $row;
            if ($super) {
                $mailer->addQueue(['kind' => $kind, 'email' => $email, 'title' => $subject, 'body' => $message, 'sender' => $conf['adminmail'], 'prio' => 1, 'client' => true]);
            } else {
                foreach (getAdminModuleNames($modules) as $val) {
                    if ($val !== '' && $val === $mod) {
                        $mailer->addQueue([
                            'kind' => $kind,
                            'email' => $email,
                            'title' => $subject,
                            'body' => $message,
                            'sender' => $conf['adminmail'],
                            'prio' => 1,
                            'client' => true,
                        ]);
                        break;
                    }
                }
            }
        }
    }
}

# A number in the language of the page: a comma in the fraction but for en, without intl, which is only recommended; with no digits round() decides them and nothing is grouped
function filterDecimal(int|float $num, ?int $digits = null): string {
    $mark = (defined('_LOCALE') && in_array(substr(_LOCALE, 0, 2), ['ru', 'uk', 'de', 'fr', 'pl'], true)) ? ',' : '.';
    return ($digits === null) ? str_replace('.', $mark, (string)$num) : number_format($num, $digits, $mark, "\u{00A0}");
}

# Size value filter (bytes to human-readable unit)
function filterSize(mixed $size): string {
    $val = (float)$size;
    if ($val <= 0) return intval($size).' Bytes';
    $unit = ['Bytes', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];
    for ($idx = 0, $max = count($unit) - 1; $val >= 1024 && $idx < $max; $idx++) $val /= 1024;
    return filterDecimal(round($val, 2)).' '.$unit[$idx];
}

# Drain the mail queue as a scheduler job; a run that refused without delivering fails, an empty queue succeeds, and the bounce box is read in the same run
function addMailTask(): array {
    global $mailer;
    if (!$mailer instanceof Mail) return ['status' => 'failed', 'message' => 'Mail service is unavailable'];
    $data = $mailer->updateQueue();
    if ($data['stop'] === 'database') return ['status' => 'failed', 'message' => 'The mail queue is unreachable'];
    $fail = ($data['stop'] === 'transport') ? $mailer->getError() : '';
    $back = $mailer->updateBounce();
    $note = ($back['error'] !== '') ? '; bounce mailbox: '.$back['error'] : (($back['read'] > 0) ? '; bounce reports '.$back['read'].', undeliverable '.$back['dead'] : '');
    if ($fail !== '') return ['status' => 'failed', 'message' => 'The transport refused before any message left: '.$fail.$note];
    if ($data['sent'] === 0 && $data['fail'] === 0) return ['status' => 'success', 'message' => 'Nothing to send, pending '.$data['left'].$note];
    return [
        'status' => ($data['sent'] === 0 && $data['fail'] > 0) ? 'failed' : 'success',
        'message' => 'Sent '.$data['sent'].', failed '.$data['fail'].', pending '.$data['left'].$note,
        'extra' => [
            'last_mail_sent' => $data['sent'],
            'last_mail_failed' => $data['fail'],
            'last_mail_pending' => $data['left'],
            'last_mail_pruned' => $data['kept'],
            'last_mail_stop' => $data['stop'],
        ],
    ];
}

# Resolve one mailing audience into its paged and count queries; accounts are ordered by primary key so the cursor resumes, and all is the forced admin-only send
function getMailAudience(string $audit, string $apar): array {
    global $db;
    $cond = '';
    $pars = [];
    switch ($audit) {
        case 'all': $cond = '1'; break;
        case 'subs': $cond = 'newslet = 1'; break;
        case 'group':
            $grup = $db->getSqlRow($db->getSqlQuery('SELECT points, extra FROM '.PREFIX_DB.'_groups WHERE id = :id', ['id' => intval($apar)]));
            if (!$grup) return [];
            if (intval($grup['extra']) === 1) {
                $cond = 'newslet = 1 AND grp = :grp';
                $pars['grp'] = intval($apar);
            } else {
                $cond = 'newslet = 1 AND points >= :pts';
                $pars['pts'] = intval($grup['points']);
            }
            break;
        case 'active':
            $cond = 'newslet = 1 AND lastvis >= DATE_SUB(NOW(), INTERVAL :day DAY)';
            $pars['day'] = max(1, intval($apar));
            break;
        default: return [];
    }
    $cond .= ' AND email != \'\'';
    $list = 'SELECT id, email FROM '.PREFIX_DB.'_users WHERE '.$cond.' AND id > :cur ORDER BY id ASC LIMIT ';
    $nums = 'SELECT COUNT(id) AS num FROM '.PREFIX_DB.'_users WHERE '.$cond;
    return ['list' => $list, 'nums' => $nums, 'pars' => $pars];
}

# Count the recipients one audience criterion resolves to right now, which is the number every option of the selector carries
function getMailAudienceNum(string $audit, string $apar): int {
    global $db;
    $data = getMailAudience($audit, $apar);
    if (!$data) return 0;
    $row = $db->getSqlRow($db->getSqlQuery($data['nums'], $data['pars']));
    return intval($row['num'] ?? 0);
}

# Expand the audience of the preparing mailing into queue rows one time-boxed slice at a time; every address is checked first and the cursor saved per slice
function updateNewsletter(): array {
    global $db, $conf, $mailer;
    $sql = 'SELECT id, title, audit, apar, `cursor`, expect FROM '.PREFIX_DB.'_newsletter WHERE status = 1 ORDER BY id ASC LIMIT 1';
    $camp = $db->getSqlRow($db->getSqlQuery($sql));
    if (!$camp) return ['status' => 'success', 'message' => 'No mailing is being prepared'];
    $id = intval($camp['id']);
    $data = getMailAudience((string)$camp['audit'], (string)$camp['apar']);
    if (!$data) {
        $note = 'the audience of this mailing can no longer be resolved';
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET status = 7, note = :note WHERE id = :id', ['note' => $note, 'id' => $id]);
        return ['status' => 'failed', 'message' => 'Newsletter '.$id.': '.$note];
    }
    $cli = PHP_SAPI === 'cli';
    if ($cli && function_exists('set_time_limit')) set_time_limit(0);
    $lock = max(60, intval($conf['scheduler']['jobs']['newsletter']['lock_timeout'] ?? 0) ?: 900);
    $exec = intval(ini_get('max_execution_time'));
    $tend = microtime(true) + ($cli ? $lock - 60 : (($exec > 0) ? max(10, intval($exec * 0.6)) : 120));
    $slice = 500;
    $cur = intval($camp['cursor']);
    $num = 0;
    $skip = 0;
    $over = false;
    while (microtime(true) < $tend) {
        $rows = $db->getSqlRows($db->getSqlQuery($data['list'].$slice, $data['pars'] + ['cur' => $cur])) ?: [];
        if (!$rows) {
            $over = true;
            break;
        }
        foreach ($rows as $one) {
            $cur = intval($one['id']);
            $mail = trim((string)$one['email']);
            if (!$mailer->checkAddress($mail)) {
                $skip++;
                continue;
            }
            $mesg = ['kind' => 'newsletter', 'email' => $mail, 'title' => (string)$camp['title'], 'sender' => (string)$conf['adminmail']];
            if ($mailer->addQueue($mesg + ['ref' => $id, 'prio' => 3, 'camp' => true, 'hold' => true])) $num++;
            else $skip++;
        }
        $sql = 'UPDATE '.PREFIX_DB.'_newsletter SET `cursor` = :cur, total = total + :num WHERE id = :id';
        $db->getSqlQuery($sql, ['cur' => $cur, 'num' => $num, 'id' => $id]);
        $num = 0;
    }
    $stat = $over ? $mailer->setCampReady($id, intval($camp['expect'])) : 1;
    return [
        'status' => 'success',
        'message' => 'Newsletter '.$id.': expanded to cursor '.$cur.', skipped '.$skip.($over ? ', audience complete' : ', more to come'),
        'extra' => [
            'last_newsletter_id' => $id,
            'last_newsletter_cursor' => $cur,
            'last_newsletter_skipped' => $skip,
            'last_newsletter_state' => $stat,
        ],
    ];
}

# Resolve a label: a defined name with a leading underscore is a language constant and answers its text, any other text is returned as it is
function getConst(string $con): string {
    return ($con !== '' && $con[0] === '_' && defined($con)) ? constant($con) : $con;
}

# Return the name of a module from its config row, or of a Node type, which has no row there and stands in the panel as a module
function getModuleLabel(string $mod): string {
    global $conf;
    if (isset($conf['node']['types'][$mod])) return getModuleName($mod);
    $con = trim((string)($conf['modules'][$mod]['lang'] ?? ''));
    if ($con === '') return $mod;
    if ($con[0] === '_' && !defined($con)) getLang((($conf['modules'][$mod]['type'] ?? 1) == 0) ? 'admin' : $mod, defined('ADMIN_FILE'));
    return getConst($con);
}

# One of the forms a text carries separated by |, picked for the number by the plural rule of the locale: three forms for ru, uk and pl, two for the others
function getPluralForm(int $num, string $forms): string {
    $list = explode('|', $forms);
    $tail = $num % 10;
    $hund = $num % 100;
    $few = $tail >= 2 && $tail <= 4 && ($hund < 12 || $hund > 14);
    $pick = match (substr(_LOCALE, 0, 2)) {
        'ru', 'uk' => ($tail === 1 && $hund !== 11) ? 0 : ($few ? 1 : 2),
        'pl' => ($num === 1) ? 0 : ($few ? 1 : 2),
        'fr' => ($num < 2) ? 0 : 1,
        default => ($num === 1) ? 0 : 1,
    };
    return $list[min($pick, count($list) - 1)];
}

# Resolve a module key to its localised name: a Node type and a page of the layout answer their title, a site module the map lacks its config row name, a panel module its key
function getModuleName(string $con): string {
    global $conf, $layout;
    if (class_exists('Layout', false) && preg_match(Layout::PAGE, $con, $hit) === 1) {
        $data = ($layout instanceof Layout) ? $layout->getData() : Layout::getLayoutData($conf['layout'] ?? []);
        return (string)($data['pages'][(int)$hit[1]]['title'] ?? '');
    }
    if (isset($conf['node']['types'][$con])) {
        $type = getNodeTypeMap()[$con] ?? null;
        return ($type !== null) ? getConst($type->title) : $con;
    }
    $map = [
        'account' => _ACCOUNT,
        'album' => _ALBUM,
        'all' => _ALL,
        'contact' => _FEEDBACK,
        'content' => _CONTENT,
        'faq' => _FAQ,
        'files' => _FILES,
        'forum' => _FORUM,
        'gallery' => _ALBUM,
        'help' => _HELP,
        'info' => _INFO,
        'jokes' => _JOKES,
        'links' => _LINKS,
        'media' => _MEDIA,
        'members' => _USERS,
        'news' => _NEWS,
        'pages' => _PAGES,
        'presentation' => _PRESENTATION,
        'radio' => _RADIO,
        'recommend' => _RECOMMEND,
        'rss' => _RSS,
        'rss_info' => _RSS,
        'search' => _SEARCH,
        'sitemap' => _SITEMAP,
        'users' => _TOPUSERS,
        'voting' => _VOTING,
    ];
    return $map[$con] ?? ((intval($conf['modules'][$con]['type'] ?? 0) === 1) ? getModuleLabel($con) : $con);
}

# The module a record belongs to as a list names it: a Node type is the module Node and its type, never a module of its own; another module its name, never its key
function getModuleTitle(string $mod): string {
    global $conf;
    if (isset($conf['node']['types'][$mod])) return getModuleName('node').' - '.getModuleName($mod);
    $name = trim(getModuleName($mod));
    return ($name !== '') ? $name : $mod;
}

# Resolve a module or concept key to its Bootstrap Icons glyph from the one icon map; an unnamed module takes the icon of its config, puzzle stands for the unknown
function getIconName(string $con): string {
    global $conf;
    $map = [
        'comm' => 'chat-text', 'faq' => 'question-circle', 'files' => 'file-earmark-arrow-down', 'forum' => 'window-stack', 'help' => 'life-preserver',
        'jokes' => 'emoji-smile', 'links' => 'link-45deg', 'media' => 'camera-reels', 'news' => 'newspaper', 'pages' => 'file-text',
        'account' => 'person', 'activity' => 'activity', 'all' => 'grid', 'blocks' => 'grid-3x3-gap', 'bookmark' => 'bookmark-fill', 'cabinet' => 'house',
        'categories' => 'folder', 'commits' => 'journal-text', 'delete' => 'trash', 'download' => 'download', 'editor' => 'pencil-square', 'favorites' => 'star',
        'fields' => 'plus-square-dotted', 'fmcompress' => 'file-zip', 'fmcopy' => 'files', 'fmdelete' => 'trash3', 'fmedit' => 'pencil-square',
        'fmmove' => 'folder-symlink', 'fmrename' => 'input-cursor-text', 'focus' => 'lightning-charge', 'groups' => 'people', 'home' => 'house-door',
        'hub' => 'grid', 'image' => 'image', 'images' => 'images', 'items' => 'grid', 'keys' => 'key', 'language' => 'translate', 'logins' => 'box-arrow-in-right',
        'logout' => 'box-arrow-right', 'mail' => 'envelope-paper', 'messages' => 'envelope', 'module' => 'puzzle', 'modules' => 'gpu-card', 'oauth' => 'diagram-3',
        'password' => 'shield-plus', 'person' => 'person', 'personal' => 'person-lines-fill', 'privacy' => 'shield-lock',
        'profile' => 'person-vcard', 'rating' => 'star-fill', 'read' => 'envelope-open', 'renew' => 'arrow-clockwise', 'rss' => 'rss', 'save' => 'archive', 'search' => 'search',
        'settings' => 'gear', 'site' => 'globe2', 'system' => 'pc-display', 'tags' => 'tags', 'terms' => 'hourglass-split', 'unread' => 'envelope', 'unsave' => 'bookmark-dash',
        'visit' => 'clock-history', 'warn' => 'exclamation-triangle', 'work' => 'briefcase', 'write' => 'pencil-square',
    ];
    return $map[$con] ?? (trim((string)($conf['modules'][$con]['icon'] ?? '')) ?: 'puzzle');
}

# Resolve a language code to its localised name constant
function getLangName(string $con): string {
    $map = ['en' => _ENGLISH, 'fr' => _FRENCH, 'de' => _GERMAN, 'pl' => _POLISH, 'ru' => _RUSSIAN, 'uk' => _UKRAINIAN];
    return $map[$con] ?? $con;
}

# Resolve a language code to an existing SVG flag in the current theme
function getLanguageFlagSrc(string $lang): string {
    $map = ['en' => 'gb', 'uk' => 'ua'];
    $code = $map[$lang] ?? $lang;
    $path = 'images/flags/'.$code.'.svg';
    return file_exists(PUBLIC_DIR.'/'.getThemeFilePath($path)) ? getThemeFileUrl($path) : getThemeFileUrl('images/flags/unknown.svg');
}

# Hash a user password with bcrypt
function getPassHash(string $pass): string {
    return password_hash($pass, PASSWORD_BCRYPT);
}

# Verify a user password against a bcrypt or a legacy md5 hash; md5 stays until every stored hash has been rehashed
function checkPassHash(string $pass, string $hash): bool {
    if (password_verify($pass, $hash)) return true;
    if (strlen($hash) === 32 && ctype_xdigit($hash)) return md5(md5(PASS_SALT).md5($pass)) === $hash;
    return false;
}

# Format a moment with the default or given pattern; a moment never recorded formats as empty
function format_time(?string $time, string $string = ''): string {
    if (!$time) return '';
    $string = ($string) ? $string : _DATESTRING;
    $cont = date($string, strtotime($time));
    return $cont;
}

# Replace break
function getEditorKey(): string {
 global $admin, $conf;
    $role = defined('ADMIN_FILE') ? 'admin' : 'user';
    if ($role === 'admin') {
        $key = (string)($admin[3] ?? '');
        if ($key !== '' && Editor::isValidEditor($key, 'admin')) return $key;
        $key = (string)($conf['editor']['admin'] ?? 'plain');
        if (Editor::isValidEditor($key, 'admin')) return $key;
        return 'plain';
    }
    $key = (string)($conf['editor']['user'] ?? 'plain');
    if (Editor::isValidEditor($key, 'user')) return $key;
    return 'plain';
}

# Check whether the active content editor stores trusted HTML
function checkHtmlEditor(?string $key = null): bool {
    return getEditorMode($key) === 'html';
}

# Resolve content storage format for the selected editor
function getEditorMode(?string $key = null): string {
    $key ??= getEditorKey();
    return Editor::getFormat($key);
}

# Replace break
function replace_break(string $text): string {
    if ($text) {
        $out = !checkHtmlEditor() ? preg_replace('#<br\s*/?>#i', '', $text) : $text;
        return $out;
    }
    return '';
}

# Counts the live sessions in one query a request as administrators, members, bots and all rows; the raw bot figure is returned and the caller decides whether bots are shown
function getSessionCounts(): array {
    global $db;
    static $out = null;
    if ($out !== null) return $out;
    [$adm, $mem, $bots, $all] = $db->getSqlRow($db->getSqlQuery(
        'SELECT COUNT(CASE WHEN guest = 3 THEN 1 END), COUNT(CASE WHEN guest = 2 THEN 1 END), COUNT(CASE WHEN guest = 1 THEN 1 END), COUNT(*) FROM '.PREFIX_DB.'_session'
    ));
    return $out = ['admins' => (int)$adm, 'users' => (int)$mem, 'bots' => (int)$bots, 'all' => (int)$all];
}

# User information for user
function getUserSessionInfo(string $id = ''): string {
 global $db, $conf, $tpl;
    if ($conf['session']) {
        $cnt = getSessionCounts();
        $mem = $cnt['users'];
        $bot = ($conf['botsact']) ? $cnt['bots'] : 0;
        $all = $cnt['all'];
        $gst = $all - $mem - $bot;
        $mper = ($all > 0) ? intval(round($mem / $all * 100)) : 0;
        $bend = ($all > 0) ? intval(round(($mem + $bot) / $all * 100)) : 0;
        $gper = ($all > 0) ? intval(round($gst / $all * 100)) : 0;
        $content = $tpl->getHtmlPart('session-summary', [
            'members_label' => _BMEM,
            'members_count' => $mem,
            'members_pct' => $mper,
            'show_bots' => $conf['botsact'],
            'bots_label' => _BOTS,
            'bots_count' => $bot,
            'bots_end_pct' => $bend,
            'visitors_label' => _BVIS,
            'visitors_count' => $gst,
            'visitors_pct' => $gper,
            'overall_label' => _OVERALL,
            'overall_count' => $all,
            'online_label' => _ONLINE,
            'show_online_chip' => !is_user(),
            'update_title' => _UPDATE,
            'update_label' => _UPDATE,
            'toggle_title' => _READMORE,
            'toggle_label' => _READMORE,
            'has_rows' => ($mem > 0 || $bot > 0),
            'rows_query' => 'go=1&op=getUserSessionRows',
            'toggle_id' => 'u-block',
            'live_every' => getLiveEvery('site'),
            'update_target' => 'sinfo',
            'update_query' => 'go=1&op=getUserSessionInfo',
        ]);
        if ($id) { return $content; } else { echo $content; }
    }
    return '';
}

# Output the detailed online visitor rows (users and bots) for the sidebar session block; requested lazily via htmx on first expand
function getUserSessionRows(): void {
 global $db, $conf, $tpl;
    if (!$conf['session']) return;
    $where = ($conf['botsact']) ? 'guest IN (1, 2)' : 'guest = 2';
    $rows = '';
    $result = $db->getSqlQuery('SELECT s.uname, s.time, s.ip, s.guest, s.modul, r.path FROM '.PREFIX_DB.'_session AS s'
        .' LEFT JOIN '.PREFIX_DB.'_users AS u ON s.guest = 2 AND u.name = s.uname LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'user\' AND r.oid = u.id AND r.cur = 1'
        .' WHERE s.'.$where.' ORDER BY s.uname');
    while ([$uname, $time, $host, $guest, $module, $route] = $db->getSqlRow($result)) {
        $time = time() - $time;
        $strip = cutstr($uname, 15);
        $module = getModuleName($module);
        $lstrip = cutstr($module, 15);
        if ($guest == 2) {
            $rows .= $tpl->getHtmlFrag('session-row', [
                'geo_html' => Geoip::getFlagHtml($host),
                'name_link' => ['href' => getSeoUrl(['name' => 'account', 'op' => 'view', 'uname' => rawurlencode($uname), 'route' => $route]), 'title' => getDuration($time),
                    'label' => $strip],
                'module_title' => $module,
                'module_text' => $lstrip,
            ]);
        } else {
            $rows .= $tpl->getHtmlFrag('session-row', [
                'geo_html' => Geoip::getFlagHtml($host),
                'name_title' => getDuration($time),
                'name_text' => $strip,
                'is_name_note' => true,
                'module_title' => $module,
                'module_text' => $lstrip,
            ]);
        }
    }
    echo $rows;
}

# The summary of the admin block as one ring of shares; administration is its own share for a super administrator and a guest to anyone else
function getUserSessionAdminInfo(string $id = ''): string {
    global $conf, $tpl;
    if (!$conf['session'] || !isAdmin()) return '';
    $cnt = getSessionCounts();
    $all = $cnt['all'];
    $adm = isAdmin(true) ? $cnt['admins'] : 0;
    $mem = $cnt['users'];
    $bot = $cnt['bots'];
    $cont = $tpl->getHtmlPart('session-summary', [
        'show_admins' => isAdmin(true),
        'admins_label' => _ADMINS,
        'admins_count' => $adm,
        'admins_pct' => ($all > 0) ? intval(round($adm / $all * 100)) : 0,
        'members_label' => _BMEM,
        'members_count' => $mem,
        'members_pct' => ($all > 0) ? intval(round(($adm + $mem) / $all * 100)) : 0,
        'show_bots' => true,
        'bots_label' => _BOTS,
        'bots_count' => $bot,
        'bots_end_pct' => ($all > 0) ? intval(round(($adm + $mem + $bot) / $all * 100)) : 0,
        'visitors_label' => _BVIS,
        'visitors_count' => $all - $adm - $mem - $bot,
        'overall_label' => _OVERALL,
        'overall_count' => $all,
        'ring_label' => _ONLINE,
        'stats_id' => isAdmin(true) ? 'sl-stats' : '',
    ]);
    if ($id) return $cont;
    echo $cont;
    return '';
}

# The one interval of the live polls of a kind in seconds: the blocks of the site (0 stops them), of the panel and the notices; a given number keeps the same bounds
function getLiveEvery(string $kind, ?int $num = null): int {
    global $conf;
    [$def, $min, $max] = ['site' => [10, 5, 300], 'panel' => [10, 10, 300], 'note' => [60, 30, 600]][$kind];
    $num ??= intval($conf['live'][$kind] ?? $def);
    return ($kind === 'site' && $num <= 0) ? 0 : max($min, min($max, $num));
}

# Answer the watch window of a super administrator: the kinds as a filter that polls itself, the figures, the shares, who is where, the pages and the countries
function getSessionStats(): void {
    global $db, $conf, $tpl;
    if (!$conf['session'] || !isAdmin(true)) return;
    $every = getLiveEvery('panel');
    $kind = getVar('get', 'kind', 'var', 'all');
    $map = [3 => 'admin', 2 => 'user', 1 => 'bot', 0 => 'guest'];
    if ($kind !== 'all' && !in_array($kind, $map, true)) $kind = 'all';
    $icon = ['admin' => 'person-gear', 'user' => 'person-fill', 'bot' => 'robot', 'guest' => 'people-fill'];
    $text = ['all' => _ALL, 'admin' => _ADMINS, 'user' => _BMEM, 'bot' => _BOTS, 'guest' => _BVIS];
    $nums = ['all' => 0, 'admin' => 0, 'user' => 0, 'bot' => 0, 'guest' => 0];
    $rows = $pages = $lands = [];
    $href = static fn(string $link): string => preg_match('#^/(?![/\\\\])#', $link) ? $link : '';
    $result = $db->getSqlQuery('SELECT s.uname, s.time, s.ip, s.guest, s.url, u.avatar, r.path FROM '.PREFIX_DB.'_session AS s'
        .' LEFT JOIN '.PREFIX_DB.'_users AS u ON s.guest IN (2, 3) AND u.name = s.uname'
        .' LEFT JOIN '.PREFIX_DB.'_routes AS r ON s.guest = 2 AND r.kind = \'user\' AND r.oid = u.id AND r.cur = 1 ORDER BY s.time DESC');
    while ([$uname, $time, $host, $guest, $url, $ava, $route] = $db->getSqlRow($result)) {
        $one = $map[intval($guest)] ?? 'guest';
        $link = urldecode((string)$url);
        $nums['all']++;
        $nums[$one]++;
        if ($link !== '') $pages[$link] = ($pages[$link] ?? 0) + 1;
        $geo = Geoip::getInfo((string)$host);
        if ($geo['country'] !== '') {
            $code = $geo['country'];
            $lands[$code] ??= ['name' => $geo['country_name'] ?: $code, 'flag_html' => Geoip::getFlagHtml((string)$host), 'num' => 0];
            $lands[$code]['num']++;
        }
        if (($kind !== 'all' && $one !== $kind) || count($rows) >= 100) continue;
        $rows[] = [
            'kind' => $one,
            'icon' => $icon[$one],
            'kind_label' => $text[$one],
            'avatar' => getUserAvatarUrl(in_array($one, ['admin', 'user'], true) ? ['avatar' => (string)$ava] : []),
            'name' => ($one === 'guest') ? _ANONYM : $uname,
            'name_url' => ($one === 'user') ? getSeoUrl(['name' => 'account', 'op' => 'view', 'uname' => rawurlencode($uname), 'route' => $route]) : '',
            'url' => $link,
            'href' => $href($link),
            'ip' => $host,
            'ip_url' => $conf['ip_link'].$host,
            'flag_html' => Geoip::getFlagHtml((string)$host),
            'ago' => getDuration(max(0, time() - intval($time))),
        ];
    }
    arsort($pages);
    usort($lands, static fn(array $one, array $two): int => $two['num'] <=> $one['num']);
    $top = max($pages ?: [1]);
    $base = HOME_PATH.'index.php?go='.(defined('ADMIN_FILE') ? '5' : '1').'&op=getSessionStats&kind=';
    $all = max(1, $nums['all']);
    echo $tpl->getHtmlPart('session-stats', [
        'every' => $every,
        'kinds' => array_map(static fn(string $key): array => ['key' => $key, 'label' => $text[$key], 'icon' => $icon[$key] ?? '', 'num' => $nums[$key],
            'url' => $base.$key, 'is_now' => $key === $kind], array_keys($nums)),
        'tiles' => ['items' => [
            ['label' => _ADM_NOW, 'value' => $nums['all'], 'icon' => 'people', 'note' => implode(' · ', array_map(static fn(string $key): string => $text[$key].' '.$nums[$key],
                array_filter(array_values($map), static fn(string $key): bool => $nums[$key] > 0)))],
            ['label' => _ADM_PAGES, 'value' => count($pages), 'icon' => 'file-earmark-text', 'note' => $pages ? _FAVOR_TOP.': '.$top : ''],
            ['label' => _COUNTRIES, 'value' => $lands ? count($lands) : '—', 'icon' => 'globe2', 'note' => $lands ? $lands[0]['name'].' · '.$lands[0]['num'] : ''],
        ]],
        'shares' => array_map(static fn(string $key): array => ['key' => $key, 'pct' => intval(round($nums[$key] / $all * 100))], array_values($map)),
        'rows' => $rows,
        'rows_num' => ($kind === 'all') ? $nums['all'] : $nums[$kind],
        'pages' => array_map(static fn(string $link, int $num): array => ['url' => $link, 'href' => $href($link), 'num' => $num, 'pct' => intval(round($num / $top * 100))],
            array_slice(array_keys($pages), 0, 10), array_slice(array_values($pages), 0, 10)),
        'lands' => array_map(static fn(array $one): array => $one + ['pct' => intval(round($one['num'] / $all * 100))], array_slice($lands, 0, 10)),
    ]);
}

# Answer the queues this administrator may open, the fullest first: the one source of the bell, the block, the chips and the poll
function getAdminQueues(): array {
    global $conf, $com, $afile;
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    if (!isAdmin()) return $rows;
    $base = HOME_PATH.$afile.'.php?';
    if (is_active('account') && is_admin_modul('account')) {
        $rows[] = ['key' => 'account', 'mod' => 'account', 'label' => getConst('_USERS'), 'title' => getConst('_NEW_USER'), 'icon' => 'person-plus',
            'href' => $base.'name=account&op=newuser', 'num' => getTableCount('users_temp')];
    }
    if (isAdmin(true)) {
        $rows[] = ['key' => 'comments', 'mod' => 'comments', 'label' => _COMMENTS, 'title' => _COMMENTS, 'icon' => 'chat-dots',
            'href' => $base.'name=comments&status=1', 'num' => $com->getStatusCount(CommentStatus::Pending)];
    }
    $ctx = getNodeContext();
    $mine = $pend = [];
    foreach (getNodeTypeMap() as $name => $type) {
        if (!$ctx->super && !in_array($name, $ctx->mods, true)) continue;
        try {
            $mine[$name] = [$type, getNodeHandler($type)];
        } catch (NodeException $err) {
            Logger::addSite('error', 'Admin: the waiting Node materials cannot be counted', ['type' => $name, 'code' => $err->getCode()]);
            continue;
        }
        if ($type->ext !== 'support') $pend[$name] = $type;
    }
    try {
        $one = (count($pend) === 1) ? $mine[array_key_first($pend)][1] : null;
        $nums = $pend ? getNodeReader()->setNodeTypes(array_values($pend))->setNodeExtension($one)->setNodeStatus(NodeStatus::Pending)->getNodeCountList() : [];
    } catch (NodeException $err) {
        Logger::addSite('error', 'Admin: the waiting Node materials cannot be counted', ['type' => implode(',', array_keys($pend)), 'code' => $err->getCode()]);
        $nums = [];
    }
    foreach ($mine as $name => [$type, $hand]) {
        try {
            if ($type->ext === 'support') {
                $num = $hand->getNodeSupportCount($type, (int)($conf['node']['support']['state']['staff'] ?? 0));
                $href = $base.'name=node&type='.$name;
            } elseif (isset($nums[$type->id])) {
                $num = $nums[$type->id];
                $href = $base.'name=node&type='.$name.'&status='.NodeStatus::Pending->value;
            } else {
                continue;
            }
        } catch (NodeException $err) {
            Logger::addSite('error', 'Admin: the waiting Node materials cannot be counted', ['type' => $name, 'code' => $err->getCode()]);
            continue;
        }
        $label = getModuleName($name);
        $rows[] = ['key' => $name, 'mod' => $name, 'label' => $label, 'title' => $label, 'icon' => getIconName($name), 'href' => $href, 'num' => $num];
    }
    usort($rows, static fn(array $one, array $two): int => $two['num'] <=> $one['num']);
    return $rows;
}

# Render the admin block: the summary of the visitors, the keys of the panel, the links a super administrator keeps in the admin row of _blocks
function adminblock(): string {
    global $afile, $tpl;
    if (!isAdmin()) return '';
    $own = getAdminBlockLinks();
    $links = $own['links'];
    $sum = getUserSessionAdminInfo('1');
    $cont = $tpl->getHtmlFrag('admin-block', [
        'summary_html' => $sum,
        'home_url' => HOME_PATH.$afile.'.php',
        'stats_id' => (isAdmin(true) && $sum !== '') ? 'sl-stats' : '',
        'fresh_query' => ($sum !== '') ? (defined('ADMIN_FILE') ? 'go=5' : 'go=1').'&op=getUserSessionAdminInfo' : '',
        'site_url' => defined('ADMIN_FILE') ? HOME_PATH : '',
        'page' => getAdminPageLink(),
        'logout_url' => HOME_PATH.$afile.'.php?op=logout',
        'logout_token' => getSiteToken('logout'),
        'links' => $links,
        'links_num' => count($links),
        'is_dead' => in_array(true, array_map(static fn(array $row): bool => $row['dead_title'] !== '', $links), true),
    ]);
    return $tpl->getHtmlPart('block-sidebar', ['title' => $own['title'] ?: _ADMINS, 'icon_name' => 'person-gear', 'content_html' => $cont, 'id' => '7', 'close' => _OPCL]);
}

# Read the admin row of _blocks once a request for a super administrator: its links, an a tag or a Markdown one, [homeurl], [host] and [admin] of this site, a missing file marked
function getAdminBlockLinks(): array {
    global $db, $conf, $afile;
    static $out = null;
    if ($out !== null) return $out;
    $out = ['title' => '', 'links' => []];
    if (!isAdmin(true)) return $out;
    [$head, $html] = $db->getSqlRow($db->getSqlQuery('SELECT title, content FROM '.PREFIX_DB."_blocks WHERE bkey = 'admin'")) ?: ['', ''];
    $rows = [];
    $site = strtolower((string)parse_url((string)($conf['homeurl'] ?? ''), PHP_URL_HOST));
    $html = str_replace(['[homeurl]', '[host]', '[admin]'], [rtrim((string)($conf['homeurl'] ?? ''), '/'), $site, HOME_PATH.$afile.'.php'], (string)$html);
    $mask = '#<a\b([^>]*)>(.*?)</a>|(?<!!)\[([^\]\n]+)\]\(\s*<?([^\s<>()]+)>?(?:\s+(["\'])(.*?)\5)?\s*\)#is';
    preg_match_all($mask, $html, $hits, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
    foreach ($hits as $hit) {
        $ismd = isset($hit[4]);
        $text = $hit[2] ?? $hit[3];
        $href = $ismd ? $hit[4] : (preg_match('#\bhref\s*=\s*(["\'])(.*?)\1#is', $hit[1], $one) ? $one[2] : '');
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (preg_match('#^javascript:#i', $href)) $href = preg_match('#\(\s*(["\'])(.*?)\1#s', $href, $one) ? trim($one[2]) : '';
        if ($href === '' || $href[0] === '#') continue;
        $host = strtolower((string)parse_url($href, PHP_URL_HOST));
        $local = !preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $href) || $host === $site;
        if ($local && $host === '' && $href[0] !== '/') $href = HOME_PATH.$href;
        $path = $local ? (string)parse_url($href, PHP_URL_PATH) : '';
        $rel = str_starts_with($path, HOME_PATH) ? substr($path, strlen(HOME_PATH)) : '';
        $dead = $rel !== '' && pathinfo($rel, PATHINFO_EXTENSION) !== '' && !is_file(PUBLIC_DIR.'/'.rawurldecode($rel));
        $label = trim(preg_replace('#\s+#u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $title = $ismd ? (string)$hit[6] : (preg_match('#\btitle\s*=\s*(["\'])(.*?)\1#is', $hit[1], $one) ? $one[2] : '');
        $title = trim(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $rows[] = ['href' => $href, 'label' => ($label !== '') ? $label : $href, 'title' => ($title !== '') ? $title : $label,
            'icon' => $local ? 'link-45deg' : 'box-arrow-up-right', 'dead_title' => $dead ? _NOFILE.': '.$rel : ''];
    }
    $out = ['title' => (string)$head, 'links' => $rows];
    return $out;
}

# The sections this administrator may open, by key: panel modules for a super administrator, site modules with an admin part, the Node types they moderate
function getAdminSectionList(): array {
    global $conf, $afile;
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    if (!isAdmin()) return $rows;
    foreach ([0, 1] as $typ) {
        foreach ($conf['modules'] as $key => $mod) {
            if (($mod['type'] ?? 1) != $typ) continue;
            if (($typ === 0) ? !isAdmin(true) : (!is_admin_modul($key) || !is_file(BASE_DIR.'/modules/'.$key.'/admin/index.php'))) continue;
            $rows[$key] = ['key' => $key, 'is_panel' => $typ === 0, 'href' => HOME_PATH.$afile.'.php?name='.$key,
                'icon' => preg_match('/^[a-z0-9-]+$/', $mod['icon'] ?? '') ? $mod['icon'] : 'puzzle'];
        }
    }
    if (!empty($conf['node']['types'])) {
        $ctx = getNodeContext();
        foreach (getNodeTypeMap() as $key => $type) {
            if (isset($rows[$key]) || (!$ctx->super && !in_array($key, $ctx->mods, true))) continue;
            $rows[$key] = ['key' => $key, 'is_panel' => false, 'href' => HOME_PATH.$afile.'.php?name=node&type='.$key, 'icon' => getIconName($key), 'node' => $type];
        }
    }
    $seat = array_flip(explode('-', getCookies('menu')));
    uasort($rows, static fn(array $one, array $two): int => [!$one['is_panel'], $seat[$one['key']] ?? PHP_INT_MAX] <=> [!$two['is_panel'], $seat[$two['key']] ?? PHP_INT_MAX]);
    return $rows;
}

# The section of the panel behind the open page of the site: the editor of a material its moderator may change, the list of its Node type, the panel of its module
function getAdminPageLink(): array {
    global $conf, $afile, $op;
    $key = (string)($conf['name'] ?? '');
    if (defined('ADMIN_FILE') || !isAdmin() || $key === '') return [];
    $base = HOME_PATH.$afile.'.php?name=';
    if (isset(getNodeTypeMap()[$key])) {
        $ctx = getNodeContext();
        if (!$ctx->super && !in_array($key, $ctx->mods, true)) return [];
        $id = ($op === 'view') ? intval(getVar('get', 'id', 'num', 0)) : 0;
        if ($id > 0) return ['href' => $base.'node&op=edit&id='.$id.'&type='.$key, 'label' => getModuleName($key).' · '._FULLEDIT, 'icon' => 'pencil-square'];
        return ['href' => $base.'node&type='.$key, 'label' => getModuleName($key), 'icon' => getIconName($key)];
    }
    $row = getAdminSectionList()[$key] ?? null;
    return $row ? ['href' => $row['href'], 'label' => getModuleLabel($key), 'icon' => $row['icon']] : [];
}

# Render the floating menu of an administrator in the theme of the page: the home, this page and the queue on the site, the pins, the watch, the own links, the card, the tools
function getAdminDock(): string {
    global $afile, $tpl, $conf, $admin, $name, $panel, $lkey, $op, $file;
    $own = getAdminBlockLinks();
    $list = getAdminSectionList();
    $pins = [];
    foreach (array_unique(explode('-', getCookies('pins'))) as $key) {
        if (!isset($list[$key]) || count($pins) === 8) continue;
        $here = defined('ADMIN_FILE') && $key === $name;
        $pins[] = ['key' => $key, 'href' => $list[$key]['href'], 'label' => getModuleLabel($key), 'is_here' => $here, 'icon_name' => $list[$key]['icon']];
    }
    $queue = [];
    $shown = 0;
    foreach (getAdminQueues() as $row) {
        $show = $row['num'] > 0 && $shown < 4;
        $shown += $show ? 1 : 0;
        $queue[] = $row + ['is_shown' => $show];
    }
    $cnt = ($conf['session'] && isAdmin(true)) ? getSessionCounts() : [];
    $all = $cnt['all'] ?? 0;
    $pct = static fn(int $num): int => ($all > 0) ? intval(round($num / $all * 100)) : 0;
    $seen = $_SESSION[$conf['admin_c'].'-seen'] ?? [];
    $sid = hash('sha256', session_id());
    if (!is_array($seen) || ($seen['sid'] ?? '') !== $sid || !is_array($seen['time'] ?? null)) {
        $rows = getLoginLog(['uid' => intval($admin[0] ?? 0), 'admin' => true, 'result' => ['ok']], 1, 2)['rows'];
        $seen = ['sid' => $sid, 'time' => array_map(static fn(array $row): string => (string)$row['time'], $rows)];
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION[$conf['admin_c'].'-seen'] = $seen;
    }
    $log = $seen['time'];
    $stamp = static fn(int $i): array => isset($log[$i]) ? ['stamp' => format_time($log[$i], 'c'), 'text' => format_time($log[$i], _TIMESTRING)] : [];
    $idle = max(0, getAdminIdle() - time() + intval($_SESSION[$conf['admin_c'].'-time'] ?? 0));
    $links = $own['links'];
    $mod = $conf['modules'][(string)$name] ?? [];
    $front = !empty($name) && empty($op) && ($file ?? 'index') === 'index';
    $front = $front && (isset($conf['node']['types'][$name]) || ($name !== 'node' && !empty($mod['active']) && intval($mod['type'] ?? 1) === 1));
    $bpar = defined('ADMIN_FILE') ? [] : (!empty($lkey) ? ['page' => intval($lkey)] : ($front ? ['mod' => (string)$name] : []));
    return $tpl->getHtmlFrag('dock', [
        'home_url' => HOME_PATH.$afile.'.php',
        'is_home' => defined('ADMIN_FILE') && !empty($panel),
        'mark_src' => getThemeFileUrl('images/logos/slaed-logo-mark-gradient-blue.svg'),
        'logout_url' => HOME_PATH.$afile.'.php?op=logout',
        'logout_token' => getSiteToken('logout'),
        'option_url' => HOME_PATH.$afile.'.php',
        'option_token' => getSiteToken('option'),
        'page' => getAdminPageLink(),
        'build' => isAdmin(true) ? ['href' => HOME_PATH.$afile.'.php?'.http_build_query(['name' => 'layout'] + $bpar), 'label' => _LAYOUT_BUILDER,
            'icon' => 'layers-half', 'is_here' => defined('ADMIN_FILE') && $name === 'layout'] : [],
        'queue' => $queue,
        'queue_sum' => array_sum(array_column($queue, 'num')),
        'queue_url' => HOME_PATH.'index.php?go=5&op=getAdminQueueData',
        'sections_url' => HOME_PATH.'index.php?go=5&op=getAdminSectionData',
        'star_note' => sprintf(_ADM_STARTIP, 8),
        'pins' => $pins,
        'pin_max' => sprintf(_ADM_PINMAX, 8),
        'is_watch' => $cnt !== [],
        'watch_num' => $all,
        'admins_pct' => $pct($cnt['admins'] ?? 0),
        'members_pct' => $pct(($cnt['admins'] ?? 0) + ($cnt['users'] ?? 0)),
        'bots_pct' => $pct(($cnt['admins'] ?? 0) + ($cnt['users'] ?? 0) + ($cnt['bots'] ?? 0)),
        'me_name' => (string)($admin[1] ?? ''),
        'me_role' => isAdmin(true) ? _SUPERUSER : _ADMIN,
        'sign_in' => $stamp(0),
        'last_in' => $stamp(1),
        'me_ip' => getIp(),
        'sess_left' => intdiv($idle, 60).':'.str_pad($idle % 60, 2, '0', STR_PAD_LEFT),
        'links' => $links,
        'links_num' => count($links),
        'is_dead' => in_array(true, array_map(static fn(array $row): bool => $row['dead_title'] !== '', $links), true),
    ]);
}

# The link to a profile on the path its reader joined; $icon is off beside an info tip, whose "i" already marks the user block
function user_info(string $name, ?string $route, bool $icon = true): string {
    global $conf, $tpl;
    if (!$name) return '';
    if ($conf['users']['prof'] != 1 || ($conf['users']['prof'] == 1 && is_user()) || is_moder('account')) {
        return $tpl->getHtmlFrag('link', [
            'href' => getSeoUrl(['name' => 'account', 'op' => 'view', 'uname' => rawurlencode($name), 'route' => $route]),
            'title' => (string)_PERSONALINFO,
            'is_author' => $icon,
            'label' => $name,
        ]);
    }
    return htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

# Write the live reply count into one forum topic, counted inside the statement and not moved by a delta, so a drifted topic comes back correct
function setForumCount(int $tid): bool {
    global $db;
    if ($tid < 1) return false;
    $live = 'SELECT COUNT(*) FROM '.PREFIX_DB.'_forum AS r WHERE r.pid = :pid';
    return $db->getSqlQuery('UPDATE '.PREFIX_DB.'_forum SET comments = ('.$live.') WHERE id = :tid', ['pid' => $tid, 'tid' => $tid]) !== false;
}

# Queue the reply count of one topic for after the response, because its subquery is a locking read and two people answering one topic would wait on each other
function addForumCount(int $tid): void {
    if ($tid < 1) return;
    addDeferredTask(static function() use ($tid): void {
        setForumCount($tid);
    });
}

# Answer the forum topics whose stored reply count disagrees with their replies; a topic with no counter and no reply is never examined
function getForumDrift(): array {
    global $db;
    $live = 'SELECT COUNT(*) FROM '.PREFIX_DB.'_forum AS r WHERE r.pid = t.id';
    $sql = 'SELECT x.tid, x.live FROM (SELECT t.id AS tid, t.comments AS col, ('.$live.') AS live FROM '.PREFIX_DB.'_forum AS t'
        .' WHERE t.pid = 0 AND (t.comments <> 0 OR EXISTS (SELECT 1 FROM '.PREFIX_DB.'_forum AS d WHERE d.pid = t.id))) AS x'
        .' WHERE x.col <> x.live ORDER BY x.tid ASC';
    $out = [];
    foreach ($db->getSqlRows($db->getSqlQuery($sql)) ?: [] as $row) $out[] = intval($row['tid']);
    return $out;
}

# Answer the topic of the newest visible activity across the given categories, or 0; a reply answers as its topic, because a category advertises a topic
function getForumLast(array $cats): int {
    global $db;
    $ids = array_values(array_unique(array_filter(array_map('intval', $cats), static fn(int $one): bool => $one > 0)));
    if (!$ids) return 0;
    $keys = [];
    $pars = [];
    foreach ($ids as $num => $one) {
        $keys[] = ':c'.$num;
        $pars['c'.$num] = $one;
    }
    $sql = 'SELECT id, pid FROM '.PREFIX_DB.'_forum WHERE cid IN ('.implode(', ', $keys).')'
        .' AND ((pid != 0 AND status = 1) OR (pid = 0 AND status > 1)) ORDER BY id DESC LIMIT 1';
    [$mid, $pid] = $db->getSqlRow($db->getSqlQuery($sql, $pars));
    return intval($pid) ?: intval($mid);
}

# Repair the last topic forum categories advertise after a removal, matching the stored value so no child decides a parent; bounded walks end a stored cycle
function setForumLast(int $cat, int $gone = 0): void {
    global $db;
    $rows = $db->getSqlRows($db->getSqlQuery('SELECT id, parent, lpost FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\'')) ?: [];
    $up = [];
    $kids = [];
    $had = [];
    $hit = [];
    foreach ($rows as $one) {
        $id = intval($one['id']);
        $up[$id] = intval($one['parent']);
        $had[$id] = intval($one['lpost']);
        $kids[intval($one['parent'])][] = $id;
        if ($gone > 0 && $had[$id] === $gone) $hit[$id] = $id;
    }
    for ($walk = $cat, $i = 0; $walk > 0 && isset($up[$walk]) && $i <= count($up); $walk = $up[$walk], $i++) $hit[$walk] = $walk;
    foreach ($hit as $id) {
        $sub = [$id];
        $seen = [$id => true];
        for ($num = 0; $num < count($sub); $num++) {
            foreach ($kids[$sub[$num]] ?? [] as $one) {
                if (isset($seen[$one])) continue;
                $seen[$one] = true;
                $sub[] = $one;
            }
        }
        $want = getForumLast($sub);
        if ($want === $had[$id]) continue;
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_categories SET lpost = :lid WHERE id = :id AND modul = \'forum\'', ['lid' => $want, 'id' => $id]);
    }
}

# Resolve the topic status badge flag shared by the forum list and the home forum block
function getForumTopicState(int $status, string $time, string $ltime, int $comments, int $pop, string $ulast, bool $ismod): string {
    $now = date('Y-m-d H:i:s');
    if (!$status && $ismod) return 'is_topic_moderated';
    if ($status == 1) return 'is_topic_admin';
    if ($status == 2) return 'is_topic_closed';
    if ($status == 3 && $time <= $now) {
        $ispop = $comments > $pop;
        if ($ltime > $ulast) return $ispop ? 'is_topic_popular_new' : 'is_topic_new';
        return $ispop ? 'is_topic_popular_old' : 'is_topic_old';
    }
    if ($status == 3 && $time > $now && $ismod) return 'is_topic_pending';
    if ($status == 4 || $status == 5) return ($status == 4) ? 'is_topic_hot' : 'is_topic_announcement';
    return '';
}

# Ids of the forum categories the visitor may list and read, the recycle one for the forum moderator only; empty when the module is closed to the visitor
function getForumCats(): array {
    global $db, $conf;
    static $memo = null;
    if ($memo !== null) return $memo;
    $memo = [];
    $mod = is_moder('forum');
    $view = intval($conf['modules']['forum']['view'] ?? 0);
    $open = !empty($conf['modules']['forum']['active']) && ($view === 0 || ($view === 1 && isModGroup('forum')));
    if (!$mod && !$open) return $memo;
    $rid = intval($conf['forum']['recycle'] ?? 0);
    $rows = [];
    $result = $db->getSqlQuery('SELECT id, pview, pread FROM '.PREFIX_DB.'_categories WHERE modul = :mod', ['mod' => 'forum']);
    while ([$cid, $pview, $pread] = $db->getSqlRow($result)) $rows[] = [intval($cid), (string)$pview, (string)$pread];
    foreach ($rows as [$cid, $pview, $pread]) if ($mod || ($cid !== $rid && is_acess($pview) && is_acess($pread))) $memo[] = $cid;
    return $memo;
}

# Recent root forum topics of the categories the visitor may read, for the blocks and teasers; the columns end with the paths of the topic, its author and its last poster
function getForumTopics(string $cols, string $bclos, int $limit): mixed {
    global $db;
    $cols = preg_match('/^[a-z]+(?:, [a-z]+)*$/D', $cols) ? $cols : 'id';
    $cats = array_diff(getForumCats(), array_map('intval', preg_split('/\s*,\s*/', trim($bclos), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    $where = 'cid IN ('.($cats ? implode(', ', $cats) : '0').') AND';
    $limit = max(1, $limit);
    $vis = is_moder('forum') ? '' : "AND time <= now() AND status > '1'";
    $sub = static fn(string $kind, string $col, string $as): string => '(SELECT r.path FROM '.PREFIX_DB.'_routes AS r WHERE r.kind = \''.$kind.'\' AND r.oid = f.'.$col
        .' AND r.cur = 1) AS '.$as;
    $path = $sub('topic', 'id', 'path').', '.$sub('user', 'uid', 'upath').', '.$sub('user', 'luid', 'lpath');
    return $db->getSqlQuery('SELECT '.$cols.', '.$path.' FROM '.PREFIX_DB.'_forum AS f WHERE '.$where." pid = '0' ".$vis.' ORDER BY ltime DESC LIMIT 0, '.$limit);
}

# Format user warnings
function warnings(string $warnings): string {
    global $tpl;
    if ($warnings) {
        $warns = explode('|', $warnings);
        $items = implode('', array_map(fn($v) => $v !== '' ? $tpl->getHtmlFrag('list-item', ['content_html' => $v]) : '', $warns));
        return $tpl->getHtmlFrag('list', ['items_html' => $items]);
    }
    return (string)_NO;
}

# Return JSON response for Toast UI editor endpoints
function getEditorJson(array $dat): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

# Return the upload rule of one place <mod>.<slot>, a grammar defined here alone; the module is the owner of the place, so users.avatar answers account
function getUploadPlaceRule(string $place): array {
    global $conf;
    $good = preg_match('#^[a-z0-9_]+\.[a-z0-9_]+$#', $place) === 1;
    $part = $good ? explode('.', $place) : ['', ''];
    $mod = $part[0];
    $slot = $part[1];
    if ($slot === 'attach') {
        return getUploadRuleData($mod) + [
            'place' => $place,
            'mod' => $mod,
            'store' => getUploadFolder($mod),
            'canlink' => true,
            'ops' => ['editorUpload', 'editorFiles', 'editorDelete', 'editorArchive'],
        ];
    }
    $room = '';
    $keep = [];
    if ($place === 'users.avatar') {
        $room = (string)($conf['users']['adirectory'] ?? '');
        $keep = [
            'mod' => 'account',
            'extensions' => (string)($conf['users']['atypefile'] ?? ''),
            'maxbytes' => (int)($conf['users']['amaxsize'] ?? 0),
            'maxquota' => (int)($conf['users']['aquota'] ?? 0),
            'maxwidth' => (int)($conf['users']['awidth'] ?? 0),
            'maxheight' => (int)($conf['users']['aheight'] ?? 0),
            'maxfiles' => 1,
            'moderfiles' => 250,
            'userfiles' => 100,
            'guestfiles' => 0,
            'userupload' => ((int)($conf['users']['aupload'] ?? 0) === 1) ? 1 : 0,
            'guestupload' => 0,
            'canlink' => false,
            'ops' => ['editorFiles'],
        ];
    }
    $err = $good ? 'Upload place is unknown' : 'Upload place is malformed';
    if ($keep !== []) {
        $room = trim(str_replace('\\', '/', $room), '/');
        $room = str_starts_with($room, 'uploads/') ? substr($room, 8) : (($room === 'uploads') ? '' : $room);
        $path = ($room === '') ? '' : UPLOADS_DIR.'/'.$room;
        $err = ($path === '') ? 'Upload configuration is missing' : '';
        $keep += ['dir' => ($room === '') ? '' : getUploadUrl($room), 'store' => $room, 'path' => $path];
    }
    return $keep + [
        'ok' => $err === '',
        'error' => $err,
        'place' => $place,
        'mod' => $mod,
        'dir' => '',
        'store' => '',
        'path' => '',
        'extensions' => '',
        'maxquota' => 0,
        'maxbytes' => 0,
        'maxwidth' => 0,
        'maxheight' => 0,
        'maxfiles' => 0,
        'thumbwidth' => 0,
        'moderfiles' => 0,
        'userfiles' => 0,
        'guestfiles' => 0,
        'userupload' => 0,
        'guestupload' => 0,
        'canlink' => false,
        'ops' => [],
    ];
}

# Return the folder of one upload owner relative to UPLOADS_DIR; a Node type lives below NODE_DIR, so a type never shares the folder of a module of its name
function getUploadFolder(string $mod, bool $node = false): string {
    global $conf;
    if (!$node && !isset($conf['node']['types'][$mod])) return $mod;
    return substr(NODE_DIR, strlen(UPLOADS_DIR) + 1).'/'.$mod;
}

# Split the pipe-separated upload config of one directory into named keys, all of them even when ok is false; a short rule keeps its guest limit at the user one
function getUploadRuleData(string $mod): array {
    global $conf;
    $con = (isset($conf['uploads'][$mod]) && (string)$conf['uploads'][$mod] !== '') ? explode('|', (string)$conf['uploads'][$mod]) : [];
    $err = '';
    $room = getUploadFolder($mod);
    $path = UPLOADS_DIR.'/'.$room;
    if ($mod === '' || $con === []) $err = 'Upload configuration is missing';
    return [
        'ok' => $err === '',
        'error' => $err,
        'dir' => getUploadUrl($room),
        'path' => $path,
        'extensions' => (string)($con[0] ?? ''),
        'maxquota' => (int)($con[1] ?? 0),
        'maxbytes' => (int)($con[2] ?? 0),
        'maxwidth' => (int)($con[3] ?? 0),
        'maxheight' => (int)($con[4] ?? 0),
        'maxfiles' => (int)($con[5] ?? 0),
        'thumbwidth' => (int)($con[6] ?? 0),
        'moderfiles' => (int)($con[7] ?? 0),
        'userfiles' => (int)($con[8] ?? 0),
        'userupload' => (int)($con[9] ?? 0),
        'guestupload' => (int)($con[10] ?? 0),
        'guestfiles' => (int)($con[11] ?? $con[8] ?? 0),
    ];
}

# Assemble the pipe-separated upload configuration of one directory from named rule keys, in the field order getUploadRuleData() reads
function setUploadRuleData(array $rule): string {
    $keys = [
        'extensions', 'maxquota', 'maxbytes', 'maxwidth', 'maxheight', 'maxfiles', 'thumbwidth',
        'moderfiles', 'userfiles', 'userupload', 'guestupload', 'guestfiles',
    ];
    return implode('|', array_map(static fn($v) => (string)($rule[$v] ?? ''), $keys));
}

# Return the text of one refused upload for the editor window and the catalogue alike; a missing capability of the build is told apart from a refused file
function getUploadFailText(string $code, array $rule): string {
    return match ($code) {
        'size' => _ERROR_BIG,
        'count' => _FILEUP.': '.(int)($rule['maxfiles'] ?? 0),
        'unsupported' => _ERROR_SERV,
        'extension', 'mime', 'image' => _ERROR_FILE,
        'dimensions' => _ERROR_SIZE,
        'quota' => _FSIZEALL.': '.filterSize((int)($rule['maxquota'] ?? 0)),
        'exists' => _ERROR_EXIST,
        'destination', 'write' => _ERROR_UP,
        default => _ERROR_DOWN,
    };
}

# Return the single upload service; core/classes has no autoload, so the class is required on first use, and the upload root is named here alone
function getUploadService(): Upload {
    static $upl = null;
    if ($upl === null) {
        require_once BASE_DIR.'/core/classes/upload.php';
        $upl = new Upload(UPLOADS_DIR);
    }
    return $upl;
}

# Build the delivery decision of the file route once; every closed owner grants a file through the reader of its own target, and a public folder has no route
function getFileService(): FileAccess {
    static $fac = null;
    if ($fac !== null) return $fac;
    require_once BASE_DIR.'/core/classes/access.php';
    $kind = static function (string $mod, int $id): ?NodeType {
        global $db;
        static $memo = [];
        if ($mod !== '' || $id < 1) return getNodeTypeMap()[$mod] ?? null;
        if (!array_key_exists($id, $memo)) {
            $tid = intval($db->getSqlRow($db->getSqlQuery('SELECT tid FROM '.PREFIX_DB.'_nodes WHERE id = :id', ['id' => $id]))['tid'] ?? 0);
            $memo[$id] = array_values(array_filter(getNodeTypeMap(), fn(NodeType $one): bool => $one->id === $tid))[0] ?? null;
        }
        return $memo[$id];
    };
    $node = static function (string $mod, int $id, string $key) use ($kind): bool {
        global $com;
        $type = $kind($mod, $id);
        $jour = getConfigJournal();
        if ($type === null || ($jour && ($jour['why'] === 'journal' || in_array($type->name, $jour['types'], true)))) return false;
        return getNodeWriter($type)->getNodeFile($type, $id, $key, false, $com) !== '';
    };
    $room = fn(string $mod, int $id): string => ($mod !== '') ? getUploadFolder($mod, true) : (($type = $kind('', $id)) ? getUploadFolder($type->name, true) : '');
    $forum = fn(string $mod, int $id, string $key): bool => function_exists('checkForumFile') && checkForumFile($mod, $id, $key);
    $privat = fn(string $mod, int $id, string $key): bool => function_exists('checkPrivatFile') && checkPrivatFile($mod, $id, $key);
    $profile = fn(string $mod, int $id, string $key): bool => function_exists('checkProfileFile') && checkProfileFile($mod, $id, $key);
    $note = static function (int $id): array {
        global $com;
        static $memo = [];
        return $memo[$id] ??= ($id > 0) ? $com->getComment($id) : [];
    };
    $place = static function (string $mod, int $id) use ($note): string {
        $one = getCommentPlace(($mod !== '') ? $mod : (string)($note($id)['modul'] ?? ''));
        return in_array(getUploadOwner($one), ['comment', 'profile'], true) ? getUploadFolder($one) : '';
    };
    $comment = fn(string $mod, int $id, string $key): bool => function_exists('checkCommentFile') && checkCommentFile($mod, $id, $key, $note($id));
    return $fac = new FileAccess([
        'node' => ['folder' => $room, 'grant' => $node],
        'forum' => ['folder' => fn(string $mod, int $id): string => getUploadFolder('forum'), 'grant' => $forum],
        'privat' => ['folder' => fn(string $mod, int $id): string => getUploadFolder('account'), 'grant' => $privat],
        'comment' => ['folder' => $place, 'grant' => $comment],
        'profile' => ['folder' => fn(string $mod, int $id): string => getUploadFolder('profile'), 'grant' => $profile],
        'public' => ['folder' => fn(string $mod, int $id): string => getUploadFolder($mod)],
    ]);
}

# Answer the closed owner whose route serves the folder of one upload module, or an empty string for a public folder
function getUploadOwner(string $mod): string {
    global $conf;
    if ($mod !== '' && isset($conf['node']['types'][$mod])) return 'node';
    return ['forum' => 'forum', 'account' => 'privat', 'voting' => 'comment', 'profile' => 'profile'][$mod] ?? '';
}

# Answer the upload module of the comment form of one module: a comment on a profile uploads into the folder of the account texts, any other into the folder of its module
function getCommentPlace(string $mod): string {
    return ($mod === 'account') ? 'profile' : $mod;
}

# Answer whether the file route previews one name of an upload folder; only a visitor who may list it gets one, and only for an extension the rule accepts
function checkUploadPreview(string $mod, string $key): bool {
    require_once BASE_DIR.'/core/classes/filemanager.php';
    $rule = getUploadRuleData($mod);
    $tok = getEditorFileOwner($mod);
    $mine = checkUploadModer($mod) || ($tok !== null && FileManager::getFileOwner($key) === $tok);
    $good = $rule['ok'] && in_array(strtolower(pathinfo($key, PATHINFO_EXTENSION)), explode(',', $rule['extensions']), true);
    return $good && FileManager::checkFileName($key) && checkEditorUploadAccess($mod, $rule) && $mine;
}

# Answer the refusal of the first name a text may not bind in an upload folder; a name passes when a readable text carries it, it is the own upload or a moderator writes
function checkUploadNames(string $mod, array $fresh, array $seen): string {
    if (!$fresh) return '';
    require_once BASE_DIR.'/core/classes/filemanager.php';
    $exts = explode(',', getUploadRuleData($mod)['extensions']);
    $area = new FileManager('editor', UPLOADS_DIR.'/'.getUploadFolder($mod));
    $mods = checkUploadModer($mod);
    $tok = getEditorFileOwner($mod);
    foreach ($fresh as $name) {
        if (in_array($name, $seen, true)) continue;
        $row = $area->getFileData($name);
        $good = $row && $row['kind'] !== 'dir' && $row['path'] === $name && in_array($row['extension'], $exts, true);
        if (!$good || (!$mods && ($tok === null || FileManager::getFileOwner($name) !== $tok))) return _FILE_FOREIGN.': '.$name;
    }
    return '';
}

# Check the query of one URL against a key => regex allowlist, refusing the whole query with null; keys are compared decoded, so an encoded twin cannot slip past
function getStrictQuery(string $url, array $allow): ?array {
    $cut = strpos($url, '?');
    $query = ($cut === false) ? '' : substr($url, $cut + 1);
    $vars = [];
    foreach (explode('&', $query) as $pair) {
        if ($pair === '') continue;
        $eq = strpos($pair, '=');
        $key = urldecode(($eq === false) ? $pair : substr($pair, 0, $eq));
        if (!isset($allow[$key]) || isset($vars[$key])) return null;
        $val = ($eq === false) ? '' : urldecode(substr($pair, $eq + 1));
        if (!preg_match($allow[$key], $val)) return null;
        $vars[$key] = $val;
    }
    return $vars;
}

# The file route of every owner: the query is exactly an owner with its target or the preview of an owner that has one, and every refusal is the same not found
function setFileRoute(): never {
    $url = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        setError(405);
    }
    $fac = getFileService();
    $base = ['go' => '#^file$#D', 'own' => '#^[a-z]{1,12}$#D', 'key' => '#^.{1,255}$#Ds', 'thumb' => '#^1$#D'];
    $saved = getStrictQuery($url, $base + ['id' => '#^[1-9][0-9]{0,9}$#D']);
    $fresh = getStrictQuery($url, $base + ['name' => '#^[a-z][a-z0-9]{0,19}$#D', 'preview' => '#^1$#D']);
    $id = isset($saved['own'], $saved['id'], $saved['key']) ? (int)$saved['id'] : 0;
    $view = !$id && isset($fresh['name'], $fresh['preview'], $fresh['key']) && in_array($fresh['own'] ?? '', FileAccess::PREVIEW, true);
    if (!$id && !$view) setError(404);
    $ask = $id ? $saved : $fresh;
    $path = $fac->getFilePath($ask['own'], $ask['name'] ?? '', $id, $ask['key'], isset($ask['thumb']));
    if ($path === '') setError(404);
    $info = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
    $mime = $info ? $info->file($path) : false;
    getFileStream($path, $ask['key'], is_string($mime) ? $mime : 'application/octet-stream', true, $id ? 'private' : 'none');
}

# Answer whether the admin moderates one upload place, from the stored rights and never the request; the folder profile holds the account texts, so it maps to account
function checkUploadModer(string $mod): bool {
    return $mod !== '' && is_moder(($mod === 'profile') ? 'account' : $mod) === 1;
}

# Check whether the current visitor may use the module editor upload
function checkEditorUploadAccess(string $mod, array $rule): bool {
    if (checkUploadModer($mod)) return true;
    if (is_user() && (int)($rule['userupload'] ?? 0) === 1) return true;
    return !is_user() && (int)($rule['guestupload'] ?? 0) === 1;
}

# Resolve the owner token of the visitor stored file name; a guest token is derived from the session and is never its id, as it lands in a public file name
function getEditorFileOwner(string $mod): ?string {
    global $user;
    if (is_user()) return (string)(int)($user[0] ?? 0);
    if (checkUploadModer($mod)) return null;
    $sid = (string)session_id();
    return ($sid === '') ? null : substr(hash_hmac('sha256', 'upload|'.$sid, getSecret('upload')), 0, 16);
}

# Return the file context of one upload place; the client names a file inside its directory and never a root, and the place rule decides what may be done there
function getUploadFileArea(array $rule): FileManager {
    require_once BASE_DIR.'/core/classes/filemanager.php';
    $mod = (string)$rule['mod'];
    $able = checkEditorUploadAccess($mod, $rule);
    return new FileManager('editor', (string)$rule['path'], ['upload' => $able, 'list' => $able, 'moder' => checkUploadModer($mod)]);
}

# Resolve a storage path the client sent and answer its row only when it exists in the place and belongs to the asker; a moderator is excused ownership alone
function getUploadTakenFile(array $rule, string $take): array {
    $one = getUploadFileArea($rule)->getFileData($take);
    if ($one === [] || $one['kind'] === 'dir' || $one['url'] === '') return ['ok' => false, 'error' => 'gone', 'file' => []];
    $mod = (string)$rule['mod'];
    $own = getEditorFileOwner($mod);
    if (!checkUploadModer($mod) && ($own === null || FileManager::getFileOwner($one['name']) !== $own)) return ['ok' => false, 'error' => 'owner', 'file' => []];
    return ['ok' => true, 'error' => '', 'file' => $one];
}

# Remove the stored avatar no member carries any more: only a name the upload service gave, never a preset or a picture of the shared gallery; a failure is logged
function deleteUserAvatar(string $ava): void {
    global $db;
    $room = getUploadPlaceRule('users.avatar')['store'];
    require_once BASE_DIR.'/core/classes/filemanager.php';
    if ($ava === '' || $room === '' || $ava !== basename($ava) || !FileManager::checkFileName($ava) || !is_file(UPLOADS_DIR.'/'.$room.'/'.$ava)) return;
    $res = $db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_users WHERE avatar = :ava', ['ava' => $ava]);
    if ($res === false || $res->fetchColumn() > 0) return;
    if (!getUploadService()->deleteStoredFile($room.'/'.$ava)) Logger::addFile('error', 'Avatar left without a member cannot be removed', ['path' => $room.'/'.$ava]);
}

# Answer the upload rule of one editor route or refuse with JSON; the place is read raw, because filterVar() empties a dotted string and the place grammar validates it
function getEditorRouteRule(): array {
    $rul = getUploadPlaceRule(getVar('get', 'place', 'raw', ''));
    if (!$rul['ok']) getEditorJson(['ok' => false, 'error' => $rul['error']]);
    if (!in_array(getVar('req', 'op', 'var', ''), $rul['ops'], true)) getEditorJson(['ok' => false, 'error' => _ACCESSDENIED]);
    if (!checkEditorUploadAccess((string)$rul['mod'], $rul)) getEditorJson(['ok' => false, 'error' => _ACCESSDENIED]);
    $tok = getVar('post', 'token', 'raw', '');
    if ($tok === '' || !checkSiteToken($tok, 'upload')) getEditorJson(['ok' => false, 'error' => _TOKENMISS]);
    return $rul;
}

# Return one stored editor file for JSON; a closed owner's rows carry its preview route, which answers a managed name alone, so any other name gets no address
function getEditorFileData(array $one, bool $moder = false, string $mod = ''): array {
    if ($moder) return getEditorFileData($one, false, $mod) + [
        'perms' => (string)($one['perms'] ?? ''),
        'owner' => (string)($one['owner'] ?? ''),
    ];
    $own = getUploadOwner($mod);
    $shut = $own !== '' && !FileManager::checkFileName($one['name']);
    $url = ($own !== '') ? ($shut ? '' : getFileService()->getFileUrl($own, $mod, 0, $one['name'])) : $one['url'];
    $shot = ($one['thumbnail'] === '' || $shut) ? $url : (($own !== '') ? getFileService()->getFileUrl($own, $mod, 0, $one['name'], true) : $one['thumbnail']);
    if ($shut) $one['capabilities'] = array_replace($one['capabilities'], ['preview' => false, 'download' => false]);
    return [
        'file' => $one['name'],
        'path' => $one['path'],
        'url' => $url,
        'thumb' => $shot,
        'bytag' => $own !== '',
        'kind' => $one['kind'],
        'type' => $one['extension'],
        'size' => $one['size'],
        'sizetext' => filterSize($one['size']),
        'time' => $one['mtime'],
        'timetext' => date(_TIMESTRING, $one['mtime']),
        'image' => $one['kind'] === 'image',
        'width' => (int)$one['width'],
        'height' => (int)$one['height'],
        'able' => $one['capabilities'],
    ];
}

# Publish one editor upload through the upload service; the file context is built after the write, because the first write creates the missing owner folder
function addEditorUpload(): void {
    global $admin, $user;
    $rul = getEditorRouteRule();
    $mod = (string)$rul['mod'];
    $own = getEditorFileOwner($mod);
    $who = (string)($user[1] ?? '');
    if ($who === '') $who = (string)($admin[1] ?? '');
    $out = [];
    $bad = [];
    $sent = getUploadService()->addUploadedFiles($_FILES['file'] ?? [], $rul, (string)$rul['store'], $mod, $own);
    $area = getUploadFileArea($rul);
    foreach ($sent as $res) {
        $one = $res['ok'] ? $area->getFileData((string)$res['file']) : [];
        Logger::addFile($res['ok'] ? 'notice' : 'warning', 'Editor file operation', [
            'user' => substr($who, 0, 25),
            'ctx' => 'editor',
            'op' => 'editorUpload',
            'path' => $mod,
            'target' => (string)($res['file'] ?? ''),
            'result' => $res['ok'] ? 'ok' : (string)$res['error'],
        ]);
        if ($one !== []) {
            $out[] = getEditorFileData($one, checkUploadModer($mod), $mod);
            continue;
        }
        $bad[] = getUploadFailText($res['ok'] ? 'write' : (string)$res['error'], $rul);
    }
    getEditorJson(['ok' => $out !== [], 'files' => $out, 'errors' => $bad, 'error' => $out ? '' : ($bad[0] ?? _ERROR_DOWN)]);
}

# List stored files for the editor file panel; the owner segment is alphanumeric, so it is compared as a string, as an integer cast would match every guest
function getEditorFileJson(): void {
    $rul = getEditorRouteRule();
    $mod = (string)$rul['mod'];
    $area = getUploadFileArea($rul);
    $all = checkUploadModer($mod);
    $tok = getEditorFileOwner($mod);
    $lim = $all ? $rul['moderfiles'] : (is_user() ? $rul['userfiles'] : $rul['guestfiles']);
    $row = [];
    $used = 0;
    foreach ($area->getFileList('') as $one) {
        if ($one['kind'] === 'dir') continue;
        $used += $one['size'];
        if (!$all && ($tok === null || FileManager::getFileOwner($one['name']) !== $tok)) continue;
        $row[] = getEditorFileData($one, $all, $mod);
    }
    usort($row, static fn(array $one, array $two): int => $two['time'] <=> $one['time']);
    if ($lim > 0) $row = array_slice($row, 0, $lim);
    getEditorJson([
        'ok' => true,
        'files' => $row,
        'able' => $area->getCapabilities(),
        'used' => $used,
        'quota' => $rul['maxquota'],
        'usedtext' => filterSize($used),
        'quotatext' => filterSize($rul['maxquota']),
    ]);
}

# Run delete or pack of the editor window over one path or the marked set; every path asks its own descriptor before it is touched and is journalled alone
function setEditorFileRun(string $op): void {
    global $admin, $user;
    $rul = getEditorRouteRule();
    $who = (string)($user[1] ?? '');
    if ($who === '') $who = (string)($admin[1] ?? '');
    $area = getUploadFileArea($rul);
    $mark = getVar('post', 'mark[]', 'array', []);
    $file = getVar('post', 'file', 'raw', '');
    if ($mark === [] && is_string($file) && $file !== '') $mark = [$file];
    $need = ($op === 'editorDelete') ? 'delete' : 'compress';
    $done = 0;
    $note = '';
    foreach ($mark as $path) {
        $one = is_string($path) ? $area->getFileData(mb_substr(trim($path), 0, 512)) : [];
        $shut = $one === [] || empty($one['capabilities'][$need]);
        if ($shut) $res = ['ok' => false, 'error' => 'closed', 'path' => ''];
        elseif ($need === 'delete') $res = $area->deleteFileEntry($one['path']);
        else $res = $area->addFileArchive($one['path']);
        if ($res['ok']) $done++;
        elseif ($note === '') $note = ($res['error'] === 'closed') ? _ACCESSDENIED : _ERROR_UP;
        Logger::addFile($res['ok'] ? 'notice' : 'warning', 'Editor file operation', [
            'user' => substr($who, 0, 25),
            'ctx' => 'editor',
            'op' => $op,
            'path' => is_string($path) ? $path : '',
            'target' => (string)($res['path'] ?? ''),
            'result' => $res['ok'] ? 'ok' : (string)$res['error'],
        ]);
    }
    getEditorJson(['ok' => $done > 0, 'done' => $done, 'total' => count($mark), 'error' => ($done > 0) ? '' : ($note ?: _ERROR)]);
}

# The letters of a Node list: digits, local and Latin alphabet; a letter with materials links its list in the category, each tells its count, the chosen one is marked
function getLetterNavi(string $mod, int $cat = 0, array $nums = [], string $let = ''): string {
    global $tpl;
    $rows = [range(0, 9), preg_split('//u', _ALPHABET, -1, PREG_SPLIT_NO_EMPTY)];
    if (substr(_LOCALE, 0, 2) != 'fr') $rows[] = range('A', 'Z');
    $items = '';
    foreach ($rows as $row) {
        $line = '';
        foreach ($row as $char) {
            $num = $nums[mb_strtoupper($char)] ?? 0;
            $hint = $char.' — '.sprintf(getPluralForm($num, _MATERIALS), $num);
            $label = $tpl->getHtmlFrag('span', ['text' => $char, 'title' => $num ? '' : $hint, 'is_alpha_letter' => true]);
            $line .= $num ? $tpl->getHtmlFrag('link', ['href' => getSeoUrl(['name' => $mod] + ($cat > 0 ? ['cat' => $cat] : []) + ['let' => rawurlencode($char)]),
                'title' => $hint, 'label_html' => $label, 'link_attr' => (mb_strtoupper($char) === mb_strtoupper($let)) ? 'aria-current="true"' : '']) : $label;
        }
        $items .= $tpl->getHtmlFrag('span', ['is_line_stack_item' => true, 'content_html' => $line, 'is_line_break' => true]);
    }
    return $items;
}

# Build a speed-dial action menu from structured dial items; editor gear by default, user menu with three dots when $user is true
function getActionMenu(array $items, bool $user = false): string {
    global $tpl;
    $items = array_values(array_filter($items));
    if (!$items) return '';
    return $tpl->getHtmlFrag('dial', ['is_user_menu' => $user, 'dial_title' => $user ? (string)_USER : (string)_EDITOR, 'dial' => $items]);
}

# Render the status badge of an admin list row
function ad_status(mixed $link, mixed $id, string $text = ''): string {
    global $tpl;
    if ($link) {
        $deact = ($text) ? _DEACTIVATE.': '.$text : _DEACTIVATE;
        $act = ($text) ? _ACTIVATE.': '.$text : _ACTIVATE;
        return ($id == 1)
            ? $tpl->getHtmlFrag('link', ['href' => $link, 'title' => $deact, 'label' => $deact])
            : $tpl->getHtmlFrag('link', ['href' => $link, 'title' => $act, 'label' => $act]);
    }
    return ($id == 1)
        ? $tpl->getHtmlFrag('inline-badge', ['title_text' => _ACT, 'is_status_active' => true, 'label' => ''])
        : $tpl->getHtmlFrag('inline-badge', ['title_text' => _DEACT, 'is_status_inactive' => true, 'label' => '']);
}

# The path of a file of the active theme from its root below the document root, for a file check behind PUBLIC_DIR; getThemeFileUrl() gives its address
function getThemeFilePath(string $file): string {
    static $base;
    if (!$base) $base = 'templates/'.getTheme().'/';
    return $base.$file;
}

# The address of a file of the active theme from the root of the site
function getThemeFileUrl(string $file): string {
    return HOME_PATH.getThemeFilePath($file);
}

# Render a category icon from its stored Bootstrap Icons name, empty string when no icon is set
function getCategoryIcon(string $img): string {
    global $tpl;
    return ($img !== '' && preg_match('/^[a-z0-9-]+$/', $img)) ? $tpl->getHtmlFrag('bootstrap-icon', ['icon_name' => $img]) : '';
}

# Split a stored group rank icon:lit:total:#rrggbb into its parts, empty for anything else, an old picture name included
function getRankData(string $rank): array {
    if (!preg_match('/^([a-z0-9-]+):(\d{1,2}):(\d{1,2}):(#[0-9a-f]{6})$/', $rank, $out)) return [];
    $lit = intval($out[2]);
    $total = intval($out[3]);
    if ($total < 1 || $total > 10 || $lit > $total) return [];
    return ['icon' => $out[1], 'lit' => $lit, 'total' => $total, 'color' => $out[4]];
}

# Render a group rank as its row of marks through the theme fragment; the title is the accessible name, empty when the value is no rank
function getRankView(string $rank, string $title): string {
    global $tpl;
    $data = getRankData($rank);
    if (!$data) return '';
    $marks = [];
    for ($i = 1; $i <= $data['total']; $i++) $marks[] = ['icon_name' => $data['icon'], 'is_lit' => $i <= $data['lit']];
    return $tpl->getHtmlFrag('rank', ['title' => $title, 'color' => $data['color'], 'marks' => $marks]);
}

# List the feeds of the RSS settings as the options of a select
function rss_select(): array {
    global $conf;
    $fieldc = explode('||', $conf['rss']['rss']);
    $url = getVar('post', 'url', 'url', '');
    $cont = [];
    foreach ($fieldc as $val) {
        if ($val != '') {
            preg_match("#(.*)\|(.*)\|(.*)#i", $val, $out);
            if ($out[1] != '0' && $out[2] != '0') {
                $link = (!preg_match("#http\:\/\/#i", $out[2])) ? $conf['homeurl'].'/'.$out[2] : $out[2];
                $cont[] = [
                    'value_attr' => $link,
                    'label_text' => $out[1],
                    'is_selected' => $url == $out[2],
                ];
            }
        }
    }
    return $cont;
}

# Fetch one RSS or Atom source for a block as Markdown, or null when it fails or exceeds the TEXT column; the address arrives entity-encoded and is decoded first
function getRssBody(string $url): ?string {
    global $conf;
    require_once BASE_DIR.'/core/classes/feed.php';
    $res = (new Feed($conf['rss'] ?? []))->getFeedContent(getDecodedText($url));
    return ($res['ok'] && strlen($res['body']) <= 65535) ? $res['body'] : null;
}

# Render one RSS block; a stale block fetches and stores, a failed fetch keeps the body, and the remote text is always rendered in safe mode
function getRssBlock(int $bid): void {
    global $db, $tpl, $prs;
    $sql = 'SELECT title, content, url, refresh, time FROM '.PREFIX_DB.'_blocks WHERE id = :bid';
    [$title, $content, $url, $refresh, $otime] = $db->getSqlRow($db->getSqlQuery($sql, ['bid' => $bid]));
    if ($otime < time() - $refresh) {
        $content = getRssBody($url) ?? $content;
        $db->getSqlQuery('UPDATE '.PREFIX_DB.'_blocks SET content = :content, time = :time WHERE id = :bid', ['content' => $content, 'time' => time(), 'bid' => $bid]);
    }
    $menu = getBlockMenu($bid, '', (string)$title);
    echo $tpl->getHtmlFrag('block-all', ['title' => $title, 'content' => $prs->filterContent($content, true, '', 2), 'icon' => 'rss', 'level' => 2,
        'dial_html' => $menu ? $tpl->getHtmlFrag('dial', ['dial_title' => _EDITOR, 'dial' => $menu]) : '']);
}

# Render the feed page of one address, an empty one refused like a feed that failed; the visitor's address goes through filterDoc(), outcomes cached 900 s
function getRssView(string $url): string {
    global $conf, $tpl, $prs;
    if ($url === '') return $tpl->getHtmlFrag('alert', ['text' => _RSS_PROBLEM, 'meta' => '', 'type' => 'warn', 'is_warn' => true]);
    require_once BASE_DIR.'/core/classes/feed.php';
    $url = getDecodedText($url);
    $norm = Feed::getFeedUrl($url);
    $file = $norm ? Cache::getFile(['rssview', $norm['url'], $conf['rss']['max'] ?? ''], 'json') : '';
    $keep = ($file !== '' && Cache::isFresh($file, 900)) ? json_decode(Cache::getBody($file), true) : null;
    $body = (is_array($keep) && is_string($keep['body'] ?? null)) ? $keep['body'] : null;
    if ($body === null) {
        $res = (new Feed($conf['rss'] ?? []))->getFeedContent($url);
        $body = $res['ok'] ? $res['body'] : '';
        if ($file !== '') Cache::setBody($file, (string)json_encode(['body' => $body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    if ($body === '') return $tpl->getHtmlFrag('alert', ['text' => _RSS_PROBLEM, 'meta' => '', 'type' => 'warn', 'is_warn' => true]);
    $host = parse_url($url, PHP_URL_HOST) ?: $url;
    $link = $tpl->getHtmlFrag('link', ['href' => $url, 'title' => _RSS_FROM.': '.$host, 'label' => $host, 'is_blank' => true]);
    return $tpl->getHtmlFrag('title', ['is_level_two' => true, 'title_html' => _RSS_FROM.': '.$link]).$prs->filterDoc($body, true, '', 1);
}

# Build the project copyright and license line shown in page footers
function getLicenseHtml(): string {
    global $tpl;
    $link = $tpl->getHtmlFrag('link', ['href' => 'https://slaed.net', 'title' => 'SLAED CMS', 'label' => 'SLAED CMS', 'is_blank' => true]);
    return $link.' © 2005-'.date('Y').' Eduard Laas. Released under MIT License.';
}

# Get shared footer controls through a fragment
function getFootControls(string $title, string $time = '', string $lic = '', bool $link = false, bool $dbgtog = false): string {
    global $tpl;
    return $tpl->getHtmlPart('foot-controls', [
        'brand_link' => $link ? [
            'href' => '//slaed.net',
            'title' => 'SLAED CMS',
            'label' => 'SLAED CMS',
            'isslaed' => true,
            'is_top_hidden' => true,
            'is_blank' => true,
        ] : [],
        'dbglink' => $dbgtog ? [
            'href' => '#',
            'title' => _DEBUGPANEL,
            'label' => _DEBUGPANEL,
            'is_top_hidden' => true,
            'isdebug' => true,
            'icon_name' => 'bug',
        ] : [],
        'top_link' => ['href' => '#top', 'title' => $title, 'label' => $title, 'is_top_hidden' => true],
        'time_html' => $time,
        'license_html' => $lic,
    ]);
}

# Each comma-separated URL as a link opening in a new window, labelled without http:// and www. and cut to $str characters when given
function domain(string $url, string $str = ''): string {
    global $tpl;
    $massiv = explode(',', $url);
    $str = intval($str);
    $dom = [];
    foreach ($massiv as $val) {
        $label = ($str) ? cutstr(preg_replace("/http\:\/\/|www./", '', $val), $str) : preg_replace("/http\:\/\/|www./", '', $val);
        $dom[] = $tpl->getHtmlFrag('link', [
            'href' => $val,
            'is_blank' => true,
            'label' => $label,
            'title' => _DOWNLLINK,
        ]);
    }
    return implode(', ', $dom);
}

# The name and type of a robot: by a mask of the settings, else by the word that gives it away as other; no agent is a script, a CUBOT is a phone, a person has an empty name
function getBotInfo(string $ua): array {
    global $conf;
    static $seen = [];
    if (isset($seen[$ua])) return $seen[$ua];
    if ($ua === 'unknown') return ['name' => 'Unknown', 'type' => 'other'];
    foreach ($conf['statistic']['bots'] ?? [] as $type => $list) {
        foreach ($list as $mask => $name) {
            if (stripos($ua, (string)$mask) !== false) return $seen[$ua] = ['name' => ($name !== '') ? $name : (string)$mask, 'type' => $type];
        }
    }
    $word = '(?<!cu)bot|crawl|spider|slurp|scrap|fetch|scan|archiv|monitor|preview|externalhit|headless|lighthouse|pagespeed|'
        .'curl|wget|python|httpclient|http-client|go-http|libwww|java/|okhttp|axios|perl/|ruby|(?<![a-z])php/';
    $is = preg_match('#[\w.-]*(?:'.$word.')[\w.-]*#i', substr($ua, 0, 512), $hit) === 1;
    return $seen[$ua] = ['name' => $is ? substr($hit[0], 0, 25) : '', 'type' => $is ? 'other' : ''];
}

# The robot of this request: its agent, else no language asked for, as a browser always asks and a script dressed as one rarely does; getBotInfo() alone judges a stored agent
function getVisitBot(): array {
    $info = getBotInfo(getAgent());
    if ($info['name'] !== '' || !empty($_SERVER['HTTP_ACCEPT_LANGUAGE']) || getenv('HTTP_ACCEPT_LANGUAGE')) return $info;
    return ['name' => 'No Accept-Language', 'type' => 'other'];
}

# The password proof of the member cookie: a keyed hash of the stored hash, so a read of the database alone forges no login and a new password still ends every old cookie
function getUserToken(string $hash): string {
    return hash_hmac('sha256', $hash, getSecret('user'));
}

# Check user
function is_user(string $usr = ''): int {
 global $db, $conf, $user;
    static $usertrue;
    if (!isset($usertrue) && $user) {
        $uid = intval(substr($user[0], 0, 11));
        $una = htmlspecialchars(substr($user[1], 0, 25));
        $pwd = $user[2];
        $ip = getIp();
        if ($uid != '' && $pwd != '') {
            if ($conf['users']['check'] == '0') {
                [$pass] = $db->getSqlRow($db->getSqlQuery('SELECT password FROM '.PREFIX_DB.'_users WHERE id = :uid AND name = :name', ['uid' => $uid, 'name' => $una]));
                if ($pass != '' && hash_equals(getUserToken($pass), $pwd)) {
                    $usertrue = 1;
                    return 1;
                }
            } else {
                [$pass, $userip] = $db->getSqlRow($db->getSqlQuery(
                    'SELECT password, ip FROM '.PREFIX_DB.'_users WHERE id = :uid AND name = :name',
                    ['uid' => $uid, 'name' => $una]
                ));
                if ($pass != '' && hash_equals(getUserToken($pass), $pwd) && $userip != '' && $userip == $ip) {
                    $usertrue = 1;
                    return 1;
                }
            }
        }
        $usertrue = 0;
        return 0;
    }
    if ($usertrue == 1) {
        return 1;
    } else {
        return 0;
    }
}

# Return the mail address of one existing account, or an empty string; a notice goes to the address the account stores, never one the request names
function getUserMail(int $uid): string {
    global $db;
    if ($uid < 1) return '';
    $res = $db->getSqlQuery('SELECT email FROM '.PREFIX_DB.'_users WHERE id = :uid', ['uid' => $uid]);
    $mail = $res ? $res->fetchColumn() : false;
    return is_string($mail) ? trim($mail) : '';
}

# Return the administrators holding one right key as id => name; the key is compared against the stored rights, never a pattern, so node-help names only its holders
function getAdminNames(string $key): array {
    global $db;
    $res = $db->getSqlQuery('SELECT id, name, super, modules FROM '.PREFIX_DB.'_admins ORDER BY name');
    $out = [];
    foreach ($res ? $res->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
        if (!empty($row['super']) || in_array($key, getAdminModuleNames((string)$row['modules']), true)) $out[intval($row['id'])] = (string)$row['name'];
    }
    return $out;
}

# Check whether the admin may administer a module; a Node type is read as its right node-<name> alone, so the stale key of a removed module never grants the type
function is_admin_modul(string $modul): int {
    global $db, $admin, $conf;
    $aid = intval(substr($admin[0], 0, 11));
    $modul = addslashes(trim(substr($modul, 0, 25)));
    if ($modul == '') return 0;
    if (isAdmin(true)) return 1;
    static $amodules = [];
    if (!isset($amodules[$aid])) {
        [$modules] = $db->getSqlRow($db->getSqlQuery('SELECT modules FROM '.PREFIX_DB.'_admins WHERE id = :id', ['id' => $aid]));
        $modules = $modules ?? '';
        $names = getAdminModuleNames($modules);
        $clean = implode(',', $names);
        if ($clean !== $modules) {
            $db->getSqlQuery('UPDATE '.PREFIX_DB.'_admins SET modules = :modules WHERE id = :id', ['modules' => $clean, 'id' => $aid]);
        }
        $amodules[$aid] = $names ? array_fill_keys($names, 1) : [];
    }
    if ($modul === 'node') return ($amodules[$aid] && preg_grep('/^node(?:-[a-z][a-z0-9]{0,19})?$/D', array_keys($amodules[$aid]))) ? 1 : 0;
    if (isset($conf['node']['types'][$modul])) $modul = 'node-'.$modul;
    return isset($amodules[$aid][$modul]) ? 1 : 0;
}

# Check moderator
function is_moder(string $modul = ''): int {
    $modul = ($modul) ? addslashes(trim(substr($modul, 0, 25))) : 0;
    if ((isAdmin() && isAdmin(true)) || ($modul && isAdmin() && is_admin_modul($modul))) {
        return 1;
    } else {
        return 0;
    }
}

# Answer the user name search, bounded; the card belongs only to the name that resolved exactly, so one keystroke costs one account lookup and not one per row
function getUserList(): void {
    global $db;
    $let = analyze_name(getVar('get', 'term', 'text', ''));
    $rich = getVar('get', 'rich', 'num', 0) == 1;
    $name = [];
    if ($let) {
        $sql = 'SELECT name FROM '.PREFIX_DB.'_users WHERE name LIKE :name ESCAPE \'!\' ORDER BY name ASC LIMIT '.($rich ? 10 : 50);
        $result = $db->getSqlQuery($sql, ['name' => str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $let).'%']);
        while ([$uname] = $db->getSqlRow($result)) $name[] = $uname;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($rich ? ['items' => $name, 'card' => getUserCardData($let) ?: null] : $name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

# Answer the recipient card of the private message form for an exact name only; it gives a grade and not numbers, because how full a mailbox is belongs to its owner
function getUserCardData(string $name): array {
    global $db, $conf, $prv;
    $name = filterText(mb_substr($name, 0, 25));
    if ($name === '' || !is_user() || empty($conf['privat']['act'])) return [];
    $sql = 'SELECT u.id, u.name, u.avatar, u.lastvis, g.name AS gname FROM '.PREFIX_DB.'_users AS u'
        .' LEFT JOIN '.PREFIX_DB.'_groups AS g ON ((g.extra = 1 AND u.grp = g.id) OR (g.extra != 1 AND u.points >= g.points))'
        .' WHERE u.name = :name ORDER BY g.extra DESC, g.points DESC LIMIT 1';
    $mate = $db->getSqlRow($db->getSqlQuery($sql, ['name' => $name]));
    if (!$mate) return [];
    ['has' => $has, 'max' => $max, 'part' => $part] = $prv->getBoxFill(intval($mate['id']), PrivatBox::Inbox);
    $tone = ($max > 0) ? getPercentTone($part) : '';
    $step = ($max < 1) ? 'none' : (($has >= $max) ? 'danger' : (in_array($tone, ['warn', 'danger'], true) ? 'warn' : 'ok'));
    return [
        'name' => (string)$mate['name'],
        'avatar' => getUserAvatarUrl(['avatar' => (string)($mate['avatar'] ?? '')]),
        'group' => ($mate['gname'] ?? '') ? _GROUP.': '.$mate['gname'] : (string)_RANK,
        'seen' => ($mate['lastvis'] ?? '') ? _LAST_VISIT.': '.format_time((string)$mate['lastvis'], _TIMESTRING) : '',
        'tone' => $step,
        'fill' => match ($step) {'danger' => (string)_PRBOXFULL, 'warn' => (string)_PRBOXNEAR, 'ok' => (string)_PRBOXROOM, default => ''},
    ];
}

# Analyze name
function analyze_name(mixed $name): string {
    $name = ($name) ? ((preg_match("#\"|\'|\.|\:|\;|\/|\*#", $name)) ? '' : $name) : '';
    return $name;
}

# Log files report: record every readable file below BASE_DIR under ./<relative path>; only a real folder is walked, as is_dir() follows a junction and is_link() misses it
function create_dump(string $dir, array &$log, array $skip = []): void {
    if (is_dir($dir)) {
        if ($dh = opendir($dir)) {
            while (($file = readdir($dh)) !== false) {
                if ($file == '.' || $file == '..') continue;
                $location = $dir.$file;
                $relative = substr(str_replace('\\', '/', $location), strlen(BASE_DIR) + 1);
                $ignore = false;
                foreach ($skip as $path) {
                    $path = trim(str_replace('\\', '/', (string)$path), '/');
                    if ($path === '') continue;
                    if ($relative === $path || str_starts_with($relative, $path.'/')) {
                        $ignore = true;
                        break;
                    }
                }
                if ($ignore) continue;
                if (((lstat($location)['mode'] ?? 0) & 0170000) === 0040000) {
                    create_dump($location.'/', $log, $skip);
                } elseif (is_file($location) && is_readable($location)) {
                    $log['./'.$relative] = md5_file($location);
                }
            }
            closedir($dh);
        }
    }
}

function write_dump(array $dump, string $file): bool {
    if ($fp = fopen($file, 'wb')) {
        $new = '';
        foreach ($dump as $location => $md5) $new .= $location.'||'.$md5."\n";
        flock($fp, 2);
        fwrite($fp, $new);
        flock($fp, 3);
        fclose($fp);
    }
    return ($fp) ? true : false;
}

function diff_dump(array $dump, array $old, array $skip = []): array|false {
    $log = [];
    $skip = array_map(static fn($path): string => trim(str_replace('\\', '/', (string)$path), '/'), $skip);
    foreach ($old as $string) {
        [$location, $md5] = explode('||', trim($string));
        $relative = ltrim(str_replace('\\', '/', $location), './');
        $ignore = false;
        foreach ($skip as $path) {
            if ($path === '') continue;
            if ($relative === $path || str_starts_with($relative, $path.'/')) {
                $ignore = true;
                break;
            }
        }
        if ($ignore) continue;
        $new[$location] = $md5;
    }
    foreach ($new as $location => $md5) {
        if (!isset($dump[$location])) $log[] = _D_DEL.': '.$location;
    }
    foreach ($dump as $location => $md5) {
        $relative = ltrim(str_replace('\\', '/', $location), './');
        $ignore = false;
        foreach ($skip as $path) {
            if ($path === '') continue;
            if ($relative === $path || str_starts_with($relative, $path.'/')) {
                $ignore = true;
                break;
            }
        }
        if ($ignore) continue;
        if (!isset($new[$location])) {
            $log[] = _D_NEW.': '.$location;
        } elseif ($new[$location] != $dump[$location]) {
            $log[] = _D_EDIT.': '.$location;
        }
    }
    return (count($log) > 0) ? $log : false;
}

# Run the file scan as a scheduler job; storage and node_modules are excluded, the one runtime data the site rewrites, the other a dependency a site never ships
function addFilescanTask(): array {
 global $conf, $tpl, $mailer;
    if (empty($conf['security']['log_d'])) return ['status' => 'failed', 'message' => 'File scan is disabled'];
    $sess_f = LOGS_DIR.'/filescan.json';
    $state = [];
    if (file_exists($sess_f) && filesize($sess_f) != 0) {
        $json = file_get_contents($sess_f);
        $state = $json ? json_decode($json, true) : [];
        if (!is_array($state)) $state = [];
    }
    $now = time();
    $state['running'] = 1;
    $state['started_at'] = $now;
    if (!isset($state['last_run'])) $state['last_run'] = 0;
    Cache::setBody($sess_f, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $safe = ini_get('safe_mode') == '1' ? 1 : 0;
    if (!$safe && function_exists('set_time_limit')) set_time_limit(600);

    $dump = [];
    $skip = ['storage', 'node_modules'];
    foreach ([LOGS_DIR.'/filescan_tree.log', LOGS_DIR.'/filescan.log'] as $path) {
        $skip[] = ltrim(str_replace('\\', '/', str_replace(BASE_DIR, '', $path)), '/');
    }
    $rawskip = str_replace(["\r\n", "\r"], "\n", (string)($conf['security']['dump_skip'] ?? ''));
    foreach (explode("\n", $rawskip) as $line) {
        $line = trim(str_replace('\\', '/', (string)$line));
        $line = preg_replace('#/+#', '/', $line);
        $line = preg_replace('#^\./#', '', (string)$line);
        $line = trim((string)$line, " \t\n\r\0\x0B");
        if ($line === '' || $line === '.' || $line === './') continue;
        if (str_contains($line, '..')) continue;
        $skip[] = $line;
    }
    $skip = array_values(array_unique($skip));
    create_dump(BASE_DIR.'/', $dump, $skip);
    $dumpp = LOGS_DIR.'/filescan_tree.log';
    if (file_exists($dumpp) && filesize($dumpp) != 0) {
        if ($log = diff_dump($dump, file($dumpp), $skip)) sort($log);
    } else {
        $log = false;
    }
    foreach (is_array($log) ? $log : [] as $line) Logger::addFilescan('notice', $line);
    Logger::addFilescan('info', 'File scan', ['files' => count($dump), 'changes' => is_array($log) ? count($log) : 0]);
    write_dump($dump, $dumpp);
    $state['last_run'] = time();
    $state['running'] = 0;
    $state['started_at'] = 0;
    $state['last_count'] = count($dump);
    $state['last_size'] = file_exists($dumpp) ? (int)filesize($dumpp) : 0;
    $state['last_changes'] = is_array($log) ? count($log) : 0;
    Cache::setBody($sess_f, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    if ($conf['security']['mail_d']) {
        $mail = '';
        foreach (($log ?: [_NO]) as $line) {
            $mail .= $tpl->getHtmlFrag('span', ['is_line_stack_item' => true, 'text' => $line, 'is_line_break' => true]);
        }
        $subj = $conf['sitename'].' - '._SECURITY;
        $mmsg = $tpl->getHtmlPart('message-block', [
            'title' => $conf['sitename'].' - '._SECURITY,
            'content_html' => $mail,
            'lines' => [
                ['label' => _DATE, 'value' => date(_TIMESTRING)],
            ],
        ]);
        $mailer->addQueue(['kind' => 'security', 'email' => $conf['adminmail'], 'title' => $subj, 'body' => $mmsg, 'sender' => $conf['adminmail'], 'prio' => 1]);
    }
    return [
        'status' => 'success',
        'message' => 'File scan completed',
        'extra' => [
            'last_count' => count($dump),
            'last_size' => file_exists($dumpp) ? (int)filesize($dumpp) : 0,
            'last_changes' => is_array($log) ? count($log) : 0,
        ],
    ];
}

# Record one login attempt, never its password: a row of _login_log always, and an event of admin.log or user.log while log_a or log_u is on
function addLoginLog(int $uid, bool $adm, string $res, string $login, string $way = 'login'): void {
    global $admin, $conf, $db, $user;
    $pars = ['uid' => $uid, 'adm' => (int)$adm, 'res' => $res, 'way' => $way, 'ip' => getIp(), 'agent' => filterCutText(getAgent(), 255)];
    $db->getSqlQuery('INSERT INTO '.PREFIX_DB.'_login_log (uid, admin, result, way, ip, agent) VALUES (:uid, :adm, :res, :way, :ip, :agent)', $pars);
    if (!($adm ? $conf['security']['log_a'] : $conf['security']['log_u'])) return;
    $levl = ($res === 'ok') ? 'info' : 'warning';
    $mesg = ($res === 'ok') ? 'Login accepted' : 'Login refused';
    $ctx = ['event' => 'login', 'result' => $res, 'way' => $way, 'uid' => $uid, 'login' => substr($login, 0, 25),
        'admin' => substr((string)($admin[1] ?? ''), 0, 25), 'user' => substr((string)($user[1] ?? ''), 0, 25)];
    if ($adm) Logger::addAdmin($levl, $mesg, $ctx);
    else Logger::addUser($levl, $mesg, $ctx);
}

# Read the logins a filter of uid, admin, result, way and a period from/to selects, newest first, with their total; $num 0 reads the total alone
function getLoginLog(array $filt, int $page, int $num): array {
    global $db;
    $where = [];
    $pars = [];
    if (isset($filt['uid'])) [$where[], $pars['uid']] = ['l.uid = :uid', intval($filt['uid'])];
    if (isset($filt['admin'])) [$where[], $pars['adm']] = ['l.admin = :adm', $filt['admin'] ? 1 : 0];
    if (!empty($filt['result'])) {
        $res = [];
        foreach (array_values((array)$filt['result']) as $i => $val) [$res[], $pars['r'.$i]] = [':r'.$i, (string)$val];
        $where[] = 'l.result IN ('.implode(', ', $res).')';
    }
    if (!empty($filt['way'])) [$where[], $pars['way']] = ['l.way = :way', (string)$filt['way']];
    if (!empty($filt['from'])) [$where[], $pars['from']] = ['l.time >= :from', (string)$filt['from']];
    if (!empty($filt['to'])) [$where[], $pars['to']] = ['l.time < :to', (string)$filt['to']];
    $cond = $where ? ' WHERE '.implode(' AND ', $where) : '';
    [$total] = $db->getSqlRow($db->getSqlQuery('SELECT COUNT(*) FROM '.PREFIX_DB.'_login_log AS l'.$cond, $pars)) ?: [0];
    $rows = [];
    if ($num > 0 && $total > 0) {
        $sql = 'SELECT l.id, l.uid, l.admin, l.result, l.way, l.ip, l.agent, l.time, COALESCE(a.name, u.name, \'\') AS name FROM '.PREFIX_DB.'_login_log AS l'
            .' LEFT JOIN '.PREFIX_DB.'_admins AS a ON (l.admin = 1 AND a.id = l.uid)'
            .' LEFT JOIN '.PREFIX_DB.'_users AS u ON (l.admin = 0 AND u.id = l.uid)'.$cond.' ORDER BY l.time DESC, l.id DESC LIMIT :offset, :limit';
        $result = $db->getSqlQuery($sql, $pars + ['offset' => (max(1, $page) - 1) * $num, 'limit' => $num]);
        while ($result && ($row = $db->getSqlRow($result))) $rows[] = $row;
    }
    return ['rows' => $rows, 'total' => intval($total)];
}

# Check whether the visitor holds an access right; the moderator check is asked with the module name itself, never with isset() of it
function is_acess(string $ids): bool {
 global $db, $user, $conf;
    if ($ids) {
        $id = explode('|', $ids);
        if (is_moder((string)($conf['name'] ?? ''))) {
            $isa = true;
        } elseif (is_user() && $id[1]) {
            $uid = intval($user[0]);
            $mid = array_values(array_filter(array_map('intval', explode(',', (string)$id[1])), static fn($v) => $v > 0));
            if ($mid) {
                $pp = [];
                $pm = ['uid' => $uid];
                foreach ($mid as $k => $gid) {
                    $ph = 'g'.$k;
                    $pp[] = ':'.$ph;
                    $pm[$ph] = $gid;
                }
                $sql = 'SELECT COUNT(u.id) FROM '.PREFIX_DB.'_users AS u'
                    .' LEFT JOIN '.PREFIX_DB.'_groups AS g ON ((g.extra = 1 AND u.grp = g.id) OR (g.extra != 1 AND u.points >= g.points))'
                    .' WHERE u.id = :uid AND g.id IN ('.implode(', ', $pp).')';
                [$uid] = $db->getSqlRow($db->getSqlQuery($sql, $pm));
            } else {
                $uid = 0;
            }
            $isa = ($uid) ? true : false;
        } elseif (is_user() && !$id[1]) {
            $isa = (1 >= $id[0]) ? true : false;
        } else {
            $isa = (0 >= $id[0] && !$id[1]) ? true : false;
        }
    } else {
        $isa = false;
    }
    return $isa;
}

# Format categories IDs
function catids(string $mod = '', int $id = 0): string {
 global $db;
    $mod     = filterVar($mod);
    $content = '';
    if ($mod) {
        $where  = 'WHERE modul = :modul';
        $params = ['modul' => $mod];
    } else {
        $where  = '';
        $params = [];
    }
    $result = $db->getSqlQuery('SELECT id, parent FROM '.PREFIX_DB.'_categories '.$where, $params);
    if ($db->getSqlRowCount($result) > 0) {
        while ([$cid, $parentid] = $db->getSqlRow($result)) $massiv[$cid] = [$parentid];
        foreach ($massiv as $key => $val) {
            $cont[$key] = $key;
            $flag = $val[0];
            while ($flag != 0) {
                $cont[$key] = $flag.', '.$cont[$key];
                $flag = intval($massiv[$flag][0]);
            }
            if ($id == $key) $content .= $cont[$key];
        }
        return $content;
    }
    return '';
}

# Decode stored HTML entities to plain UTF-8 text for safe re-escaping at the output boundary
function getDecodedText(string $text): string {
    return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

# Length end filter
function cutstr(mixed $strip, int $size, string $type = ''): string {
    $strip = (string)$strip;
    $size = (int)$size;
    $end = match ($type) {
        '1' => '.',
        '2' => '',
        default => '...',
    };
    if (mb_strlen($strip, 'utf-8') > $size) $strip = mb_substr($strip, 0, $size, 'utf-8').$end;
    return $strip;
}

# Check module
function is_active(string $mod, string $view = ''): int {
    global $conf;
    static $list = null;
    if ($list === null) {
        $list = [];
        foreach ($conf['modules'] as $name => $item) {
            if (empty($item['active'])) continue;
            $mview = intval($item['view'] ?? 0);
            if (!isset($list[$mview])) $list[$mview] = [];
            $list[$mview][$name] = 1;
        }
    }
    $vnum = intval($view);
    return isset($list[$vnum][$mod]) ? 1 : 0;
}

# Check an address as it was typed for its form and for the 255 characters of the columns that store it; a URL decoding here would turn its plus into a space
function checkemail(string $mail): array {
 global $stop;
    $mail = strtolower(trim($mail));
    if ((!$mail) || strlen($mail) > 255 || (!preg_match("#^[_\.a-z0-9+-]+@([a-z0-9_-]+\.)+[a-z]{2,63}$#", $mail))) $stop[] = _ERROR1.' '._ERROR2.' (email@domain.com)';
    if ((strlen($mail) >= 4) && (substr($mail, 0, 4) == 'www.')) $stop[] = _ERROR1.' '._ERROR3.' (www.)';
    if (strrpos($mail, ' ') > 0) $stop[] = _ERROR1.' '._ERROR4.'.';
    return $stop ?? [];
}

# The dial of a block for an administrator of the blocks: its form in the panel, off, and a delete for a block that is no system one
function getBlockMenu(int $bid, string $bkey, string $title): array {
    global $afile;
    if (!isAdmin() || !is_admin_modul('blocks')) return [];
    $base = HOME_PATH.$afile.'.php?name=blocks&op=';
    $menu = [
        ['href' => $base.'edit&id='.$bid, 'icon_name' => 'sliders', 'title' => _BLOCKS_SET],
        getTplPostItem($base.'change&id='.$bid.'&act=1', 'blocks', 'eye-slash', _TURNOFF),
    ];
    if ($bkey === '') $menu[] = getTplPostItem($base.'delete&id='.$bid, 'blocks', 'x-square', _DELETE, _DELETE.' "'.$title.'"?');
    return $menu;
}

# Render one block by its kind; a file block set to null shows only to the super administrator, and one that takes $bmenu into a dial of its own empties it
function setBlockView(string $side, string $bfile, string $btitle, string $content, int $bid, string $url, string $param = '', string $bkey = ''): string {
    global $tpl, $layout;
    if ($url == '') {
        $btitle = getConst($btitle);
        $bicon = '';
        $bhref = '';
        $bmenu = getBlockMenu($bid, $bkey, $btitle);
        if ($bfile != '') {
            $path = BASE_DIR.'/blocks/'.$bfile;
            if (file_exists($path)) {
                include($path);
            } else {
                $content = is_moder() ? $tpl->getHtmlFrag('block-content', ['is_center' => true, 'content' => _BLOCKPROBLEM]) : null;
            }
            if ($content === null) return '';
        }
        if (!isset($content) || empty($content)) $content = $tpl->getHtmlFrag('block-content', ['is_center' => true, 'content' => _BLOCKPROBLEM2]);
        $bdial = $bmenu ? $tpl->getHtmlFrag('dial', ['dial_title' => _EDITOR, 'dial' => $bmenu]) : '';
        switch($side) {
            case 'n':
            echo $content;
            break;
            case 'p':
            return $content;
            break;
            case 'o':
            return $tpl->getHtmlFrag('block-all', ['title' => $btitle, 'content' => $content, 'icon' => $bicon ?: 'grid-3x3-gap', 'href' => $bhref, 'dial_html' => $bdial,
                'level' => 2]);
            break;
            default:
            echo $tpl->getHtmlFrag('block-all', [
                'title' => $btitle,
                'content' => $content,
                'icon' => $bicon ?: 'grid-3x3-gap',
                'href' => $bhref,
                'dial_html' => $bdial,
                'level' => 2,
                'is_plain' => $side === 'c',
                'pick' => ($layout instanceof Layout && $layout->isBuildMode()) ? 'blk:'.$bid : '',
            ]);
            break;
        }
    } else {
        getRssBlock($bid);
    }
    return '';
}

# Build the Node context of the request once from the site user and the admin, never from query or body; only scheduler adapters build a background context
function getNodeContext(): NodeContext {
    global $db, $conf, $user, $admin, $locale;
    static $ctx = null;
    if ($ctx !== null) return $ctx;
    $uid = is_user() ? intval(substr($user[0], 0, 11)) : 0;
    $groups = [];
    if ($uid > 0) {
        $sql = 'SELECT DISTINCT g.id FROM '.PREFIX_DB.'_users AS u INNER JOIN '.PREFIX_DB.'_groups AS g'
            .' ON ((g.extra = 1 AND u.grp = g.id) OR (g.extra != 1 AND u.points >= g.points)) WHERE u.id = :uid ORDER BY g.id';
        $res = $db->getSqlQuery($sql, ['uid' => $uid]);
        if ($res === false) throw new NodeException('The groups of the user could not be read', NodeException::STORAGE, $db->laste);
        foreach ($res->fetchAll(PDO::FETCH_COLUMN) as $gid) $groups[] = intval($gid);
    }
    $aid = isAdmin() ? intval(substr($admin[0], 0, 11)) : 0;
    $super = $aid > 0 && isAdmin(true);
    $manage = $super;
    $polls = $super;
    $mods = [];
    if ($aid > 0 && !$super) {
        $res = $db->getSqlQuery('SELECT modules FROM '.PREFIX_DB.'_admins WHERE id = :id', ['id' => $aid]);
        if ($res === false) throw new NodeException('The rights of the administrator could not be read', NodeException::STORAGE, $db->laste);
        foreach (getAdminModuleNames((string)$res->fetchColumn()) as $key) {
            if ($key === 'node') $manage = true;
            elseif ($key === 'voting') $polls = true;
            elseif (preg_match('/^node-([a-z][a-z0-9]{0,19})$/D', $key, $hit)) $mods[] = $hit[1];
        }
        $mods = array_values(array_unique($mods));
        sort($mods);
    }
    $ctx = new NodeContext($uid, $groups, $aid, $mods, $manage, $super, getIp(), empty($conf['multilingual']) ? '' : (string)$locale, false, $polls);
    return $ctx;
}

# Return the Node types the request may receive; the manager and moderators also get the disabled ones they may see, and a type with broken config stays out
function getNodeTypeMap(): array {
    global $conf;
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    if (empty($conf['node']['types'])) return $map;
    try {
        foreach (getNodeReader()->getNodeTypeList() as $type) $map[$type->name] = $type;
    } catch (NodeException $err) {
        Logger::addSite('error', 'Node: the registered types cannot be read', ['code' => $err->getCode()]);
    }
    return $map;
}

# The registered extension of a type through the closed factory with the shared request context, or null for a standard type
function getNodeHandler(NodeType $type): ?NodeExtension {
    global $db;
    if ($type->ext === '') return null;
    require_once BASE_DIR.'/core/classes/node/ext/load.php';
    return getNodeExtension($type->ext, $db, getNodeContext());
}

# A reader of the request context, bound to the extension of the type when one type is read
function getNodeReader(?NodeType $type = null): NodeQuery {
    global $db, $fld;
    $query = new NodeQuery($db, getNodeContext(), $fld);
    return ($type !== null) ? $query->setNodeExtension(getNodeHandler($type)) : $query;
}

# The writer of the request context with the shared points, bound to the extension of the type a material write serves
function getNodeWriter(?NodeType $type = null): NodeService {
    global $db, $fld, $pnt;
    return new NodeService($db, getNodeContext(), $fld, $pnt, ($type !== null) ? getNodeHandler($type) : null);
}

# Queue one Node notice to every address of a list; false once a row was refused while the others are still queued, and Mail logs each refused row
function addNodeMail(array $list, string $title, string $text): bool {
    global $conf, $mailer;
    $body = getMailFrame(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
    $row = ['kind' => 'node', 'title' => $conf['sitename'].' - '.$title, 'body' => $body, 'sender' => $conf['adminmail'], 'prio' => 3];
    $done = true;
    foreach ($list as $one) $done = $mailer->addQueue(['email' => $one] + $row) && $done;
    return $done;
}

# Return the titles of the Node targets the context may read; unknown, closed and failed ids are left out, so a list shows only what its viewer may open
function getNodeTitleMap(array $refs): array {
    global $conf;
    $out = [];
    $refs = array_filter($refs, fn(mixed $v): bool => is_string($v) && isset($conf['node']['types'][$v]));
    if (!$refs) return $out;
    try {
        $query = getNodeReader();
        foreach (array_chunk($refs, $query->getTargetSize(), true) as $part) foreach ($query->getNodeTargetList($part) as $id => $tgt) $out[$id] = $tgt->title;
    } catch (NodeException $err) {
        Logger::addSite('error', 'Node: the titles of targets cannot be read', ['code' => $err->getCode()]);
    }
    return $out;
}

# Return the address a request of a removed module moved to, or an empty string; it costs one indexed read and is meant for the way to a 404
function getNodeLegacyUrl(string $mod, string $op, int $id, int $cat): string {
    $item = in_array($op, ['view', 'broken'], true);
    if (($item && $id < 1) || (!$item && !in_array($op, ['', 'liste', 'best', 'pop', 'closed'], true))) return '';
    try {
        $hit = getNodeReader()->getNodeLegacy($mod, $item ? $id : 0);
    } catch (NodeException) {
        return '';
    }
    if ($hit === null) return '';
    return getSeoUrl(['name' => $hit['type']] + ($item ? ['op' => 'view', 'id' => $hit['nid'], 'route' => $hit['path']] : ($cat > 0 ? ['cat' => $cat] : [])));
}

# The label and the icon of the move of a material into one state
function getNodeMoveLabel(NodeStatus $to): array {
    return match ($to) {
        NodeStatus::Draft => [_NODE_TODRAFT, 'file-earmark'],
        NodeStatus::Pending => [_NODE_TOPEND, 'hourglass-split'],
        NodeStatus::Published => [_PUBLISH, 'check2-circle'],
        NodeStatus::Disabled => [_NODE_TOOFF, 'eye-slash'],
        NodeStatus::Deleted => [_NODE_TODEL, 'trash'],
    };
}

# Build the quick edit dial entries of one material; the page token rides each entry's header, as the article declares none, and an extension type gets none
function getNodeQuickItems(NodeType $type, Node $node): array {
    if ($type->ext !== '' || $node->id < 1) return [];
    $out = [];
    foreach (['intro' => _NODE_INTRO, 'body' => _TEXT] as $field => $label) {
        $out[] = ['href' => HOME_PATH.'index.php?go=1&op=getQuickEdit&kind=node&id='.$node->id.'&field='.$field, 'title' => _ONEDIT.': '.$label, 'icon_name' => 'pencil-square',
            'is_htmx' => true, 'hx_target' => '#repnode'.$node->id.$field, 'hx_headers' => getSiteToken()];
    }
    return $out;
}

# Build the moderator dial of one material: its editor, then every state move the matrix allows; a public page asks for refer and for the quick edit entries
function getNodeModerDial(NodeType $type, Node $node, bool $back = false, bool $quick = false): array {
    global $afile;
    $out = $quick ? getNodeQuickItems($type, $node) : [];
    $out[] = ['href' => HOME_PATH.$afile.'.php?name=node&op=edit&id='.$node->id.'&type='.$type->name, 'icon_name' => 'pencil', 'title' => _FULLEDIT, 'is_edit' => true];
    foreach (NodeStatus::cases() as $to) {
        if (!$node->status->checkStatusMove($to)) continue;
        [$label, $icon] = getNodeMoveLabel($to);
        $hide = ['name' => 'node', 'op' => 'status', 'id' => $node->id, 'type' => $type->name, 'status' => $to->value, 'version' => $node->version];
        $out[] = getTplPostAction($hide + ($back ? ['refer' => 1] : []), $icon, $label);
    }
    return $out;
}

# The first active Node type without an extension that a theme or a showcase shows in one display mode, or null; the mode names the kind of content, never a type name
function getNodeModeType(string $mode): ?NodeType {
    foreach (getNodeTypeMap() as $type) if ($type->active && $type->ext === '' && $type->settings['view']['mode'] === $mode) return $type;
    return null;
}

# Return the template of one view part of a type, the file of its display mode when the theme has one, else the Node base, so a mode overrides list, view and block
function getNodeTplName(string $kind, string $name, NodeType $type): string {
    global $tpl;
    static $memo = [];
    $mode = $type->settings['view']['mode'];
    $key = $kind.'|'.$mode.'|'.$name;
    if (!isset($memo[$key])) $memo[$key] = ($mode !== 'default' && $tpl->checkTemplateFile($kind, 'node/'.$mode.'/'.$name)) ? 'node/'.$mode.'/'.$name : 'node/'.$name;
    return $memo[$key];
}

# The node block parameters from canonical JSON, exactly type, mode and limit, or null; type lists Node types once each, none for all, home needs that feature of each
function getNodeBlockParam(string $param): ?array {
    $data = json_decode($param, true);
    if (!is_array($data) || array_keys($data) !== ['type', 'mode', 'limit'] || !is_int($data['limit'])) return null;
    if (!is_array($data['type']) || !array_is_list($data['type'])) return null;
    if (json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !== $param || !in_array($data['mode'], ['last', 'home'], true)) return null;
    if ($data['limit'] < 1 || $data['limit'] > 50) return null;
    foreach ($data['type'] as $one) {
        $set = is_string($one) ? (getNodeTypeMap()[$one] ?? null)?->settings : null;
        if ($set === null || !$set['integrations']['blocks'] || ($data['mode'] === 'home' && !$set['features']['home'])) return null;
    }
    return (array_unique($data['type']) === $data['type']) ? $data : null;
}

# The materials of a feed the block node.php and the section of the site builder share, by types, mode and limit; one type puts pinned materials first, then the newest
function getNodeFeed(array $set, array $log): array {
    global $conf;
    $types = [];
    $size = min($set['limit'], intval($conf['node']['limits']['maxlist'] ?? 0));
    foreach (getNodeTypeMap() as $type) {
        if (!$type->active || !$type->settings['integrations']['blocks'] || ($set['type'] && !in_array($type->name, $set['type'], true))) continue;
        if ($set['mode'] === 'home' && !$type->settings['features']['home']) continue;
        $types[$type->id] = $type;
        $size = min($size, $type->settings['list']['limit']);
    }
    $list = [];
    if ($types && $size > 0) {
        try {
            $query = getNodeReader()->setNodePage(1, $size);
            if (count($types) === 1) {
                $one = reset($types);
                $query->setNodeType($one)->setNodeExtension(getNodeHandler($one))->setNodeOrder('published', 'desc');
            } else {
                $query->setNodeTypes(array_values($types));
            }
            if ($set['mode'] === 'home') $query->setNodeHome();
            $list = $query->getNodeList();
        } catch (NodeException $err) {
            Logger::addSite('error', 'Node feed: the materials cannot be read', $log + ['code' => $err->getCode()]);
        }
    }
    return [$types, $list];
}

# Deliver due Node publications as a scheduler job in a trusted background context only this adapter builds; a refusal becomes the failed status
function addNodePublishTask(): array {
    global $db, $conf, $fld, $pnt;
    $lim = intval($conf['scheduler']['jobs']['nodepublish']['settings']['limit'] ?? 50);
    try {
        $ctx = new NodeContext(0, [], 0, [], false, false, '', '', true);
        return (new NodeService($db, $ctx, $fld, $pnt))->updateNodePublishList(max(1, min(500, $lim)));
    } catch (NodeException $err) {
        return ['status' => 'failed', 'message' => 'Node publication failed with code '.$err->getCode()];
    }
}

# Check due external Node sources as a scheduler job in a trusted background context; the limit bounds the fetches of one pass and a refusal becomes failed
function addNodeSyncTask(): array {
    global $db, $conf;
    $lim = intval($conf['scheduler']['jobs']['nodesync']['settings']['limit'] ?? 10);
    try {
        require_once BASE_DIR.'/core/classes/node/ext/load.php';
        $ext = getNodeExtension('sync', $db, new NodeContext(0, [], 0, [], false, false, '', '', true));
        return ($ext instanceof NodeSync) ? $ext->updateNodeSyncList(max(1, min(50, $lim))) : ['status' => 'failed', 'message' => 'Node sync is not registered'];
    } catch (NodeException $err) {
        return ['status' => 'failed', 'message' => 'Node sync failed with code '.$err->getCode()];
    }
}

# Build the rating service once; the Node context and types are read before any transaction, because a plain read inside a vote would open its snapshot too early
function getRatingService(): Rating {
    global $db, $conf, $user, $admin;
    static $rate = null;
    if ($rate !== null) return $rate;
    $maps = [
        'account' => ['_users', 'votes', 'tvotes', 'id', '', ''],
        'forum' => ['_forum', 'ratings', 'score', 'uid', " AND pid = '0'", " AND time <= NOW() AND status > '1'"],
    ];
    $actor = ['uid' => is_user() ? intval(substr($user[0], 0, 11)) : 0, 'ip' => getIp(), 'aid' => isAdmin() ? intval(substr($admin[0], 0, 11)) : 0, 'super' => isAdmin(true)];
    $moder = is_moder('forum') === 1;
    if (!empty($conf['node']['types'])) getNodeTypeMap();
    $node = static function (string $scope, int $id, bool $lock) use ($actor): ?array {
        $type = getNodeTypeMap()[substr($scope, 5)] ?? null;
        if ($type === null || (!$type->active && !$actor['super'])) return null;
        $get = fn(bool $any): ?NodeTarget => $lock ? getNodeWriter()->getLockedTarget($id, $type, $any)
            : getNodeReader()->getNodeTarget($type->name, $id, $any);
        $tgt = $type->active ? $get(false) : null;
        $open = $tgt !== null;
        if (!$open && $actor['super']) $tgt = $get(true);
        if ($tgt === null) return null;
        $ext = getNodeHandler($type);
        $open = $open && $type->settings['features']['rating'] && ($ext === null || $ext->checkNodeAction($type, $tgt, 'rate'));
        return ['type' => $type, 'target' => $tgt, 'ext' => $ext, 'row' => ['owner' => $tgt->uid, 'score' => $tgt->score, 'ratings' => $tgt->ratings, 'enabled' => $open]];
    };
    $read = static function (string $scope, int $id, array $actor, bool $lock) use ($db, $maps, $moder, $node): ?array {
        if (str_starts_with($scope, 'node.')) return $node($scope, $id, $lock)['row'] ?? null;
        if (!isset($maps[$scope])) return null;
        [$tab, $cnt, $sum, $own, $base, $shut] = $maps[$scope];
        $open = $actor['super'] || ($scope === 'forum' && $moder);
        $sql = 'SELECT '.$cnt.' AS ratings, '.$sum.' AS score, '.$own.' AS owner'.($scope === 'forum' ? ', cid' : '').' FROM '.PREFIX_DB.$tab.' WHERE id = :id'.$base;
        $res = $db->getSqlQuery($sql.($open ? '' : $shut).($lock ? ' FOR UPDATE' : ''), ['id' => $id]);
        if ($res === false) throw new RuntimeException('the target of '.$scope.' could not be read');
        $row = $db->getSqlRow($res);
        if (!$row) return null;
        if ($scope === 'forum' && !$open) {
            $res = $db->getSqlQuery('SELECT pread FROM '.PREFIX_DB.'_categories WHERE id = :cid', ['cid' => $row['cid']]);
            if ($res === false) throw new RuntimeException('the category of a forum target could not be read');
            $cat = $db->getSqlRow($res);
            if (!$cat || !is_acess((string)$cat['pread'])) return null;
        }
        return ['owner' => intval($row['owner']), 'score' => intval($row['score']), 'ratings' => intval($row['ratings']), 'enabled' => true];
    };
    $write = static function (string $scope, int $id, int $score, int $num) use ($db, $maps, $node, $actor): bool {
        if (str_starts_with($scope, 'node.')) {
            $seen = $node($scope, $id, false);
            if ($seen === null) return false;
            getNodeWriter()->updateNodeRating($id, $seen['type'], $score, $num);
            if ($num > $seen['row']['ratings']) $seen['ext']?->updateNodeAction($seen['type'], $seen['target'], 'rate', $actor['uid']);
            return true;
        }
        if (!isset($maps[$scope]) || $score > 4294967295 || $num > 4294967295) return false;
        [$tab, $cnt, $sum] = $maps[$scope];
        return $db->getSqlQuery('UPDATE '.PREFIX_DB.$tab.' SET '.$cnt.' = :num, '.$sum.' = :score WHERE id = :id', ['num' => $num, 'score' => $score, 'id' => $id]) !== false;
    };
    $rate = new Rating($db, ($conf['update']['ratings'] ?? '') === '8.0.0' ? ($conf['ratings'] ?? []) : [], $actor, $read, $write);
    return $rate;
}

# Answer one rating vote: POST only, the site token from the body, the closed form of five fields; nothing of the address is read
function getRatingView(): void {
    global $tpl;
    $forms = [
        'mod' => '/^(?:account|forum|node\.[a-z][a-z0-9]{0,19})$/D',
        'id' => '/^[1-9][0-9]{0,9}$/D',
        'rate' => '/^[1-5]$/D',
        'request' => '/^[a-f0-9]{32}$/D',
        'typ' => '/^(?:stars|thumbs)$/D',
    ];
    $vals = [];
    foreach ($forms as $key => $form) {
        $val = getVar('post', $key, 'raw', '');
        $vals[$key] = (is_string($val) && preg_match($form, $val)) ? $val : null;
    }
    $tok = getVar('post', 'token', 'raw', '');
    $codes = ['invalid' => [422, _RATINGS_FORM], 'denied' => [403, _RATINGS_DENY], 'unavailable' => [404, _RATINGS_GONE], 'conflict' => [409, _RATINGS_TWICE]];
    $codes += ['storage' => [500, _RATINGS_FAIL], 'blocked' => [503, _RATINGS_OFF]];
    $res = [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        [$stat, $text] = [405, _ERROR];
    } elseif (!is_string($tok) || $tok === '' || !checkSiteToken($tok)) {
        [$stat, $text] = [403, _TOKENMISS];
    } elseif (in_array(null, $vals, true)) {
        [$stat, $text] = $codes['invalid'];
    } else {
        $res = getRatingService()->addRating($vals['mod'], intval($vals['id']), intval($vals['rate']), $vals['request']);
        [$stat, $text] = $res['ok'] ? [200, ''] : ($codes[$res['code']] ?? [429, sprintf(_RATINGS_WAIT, date(_DATESTRING, time() + intval($res['wait'])))]);
        if ($stat === 429) header('Retry-After: '.$res['wait']);
    }
    http_response_code($stat);
    if ($stat !== 200) echo $tpl->getHtmlFrag('alert', ['text' => $text, 'meta' => '', 'type' => 'warn', 'is_warn' => true]);
    else echo getRatingAsync(2, $vals['id'], $vals['mod'], $res['ratings'], $res['score'], '', $vals['typ'] === 'thumbs' ? '1' : '');
}

# Build the quick edit service once; every adapter takes the right, text and stamp from the stored row, and a material neither editable nor readable answers gone
function getQuickService(): QuickEdit {
    global $com;
    static $quick = null;
    if ($quick !== null) return $quick;
    $comment = [
        'fields' => ['body'],
        'stamp' => '/^[a-f0-9]{40}$/D',
        'source' => static function (int $id, string $field) use ($com): ?array {
            $row = $com->getEditSource($id);
            if (!$row) return null;
            if (!$row['allow']) return ['allow' => false];
            $edit = getTplTextarea(['label' => _TEXT, 'id' => 'quick-comment-'.$id.'-body', 'name' => 'text', 'value' => $row['body'],
                'mod' => getCommentPlace($row['mod']), 'rows' => 10, 'placeholder' => _TEXT, 'store' => 'comment.body']);
            return ['allow' => true, 'stamp' => $row['stamp'], 'editor' => $edit];
        },
        'write' => static fn(int $id, string $field, string $stamp, string $text): array => $com->updateComment($id, $text, $stamp),
        'view' => static function (int $id, string $field) use ($com): array {
            $row = $com->getComment($id);
            if (!$row) return [];
            $body = getCommentBody($row, true);
            return ['html' => $body['text'], 'mark' => $body['mark'], 'stamp' => QuickEdit::getStamp($row['body'], $row['edited'])];
        },
    ];
    $forum = [
        'fields' => ['body'],
        'stamp' => '/^[a-f0-9]{40}$/D',
        'source' => static function (int $id, string $field): ?array {
            $row = getForumSource($id);
            if (!$row) return null;
            if (!$row['allow']) return ['allow' => false];
            $edit = getTplTextarea(['label' => _TEXT, 'id' => 'quick-forum-'.$id.'-body', 'name' => 'text', 'value' => $row['body'], 'mod' => 'forum', 'rows' => 10,
                'placeholder' => _TEXT, 'store' => 'forum.body']);
            return ['allow' => true, 'stamp' => $row['stamp'], 'editor' => $edit];
        },
        'write' => static fn(int $id, string $field, string $stamp, string $text): array => updateForumBody($id, $text, $stamp),
        'view' => static function (int $id, string $field): array {
            $row = getForumSource($id);
            if (!$row) return [];
            getLang('forum');
            $body = getForumBody($id, $row['body'], $row['etime'], $row['see'], '', true);
            return ['html' => $body['text'], 'mark' => $body['mark'], 'stamp' => $row['stamp']];
        },
    ];
    $hide = static fn(?array $src, int $id): bool => $src === null || (!$src['allow'] && getNodeReader()->getNodeTarget($src['type']->name, $id) === null);
    $node = [
        'fields' => ['intro', 'body'],
        'stamp' => '/^[1-9][0-9]{0,9}$/D',
        'source' => static function (int $id, string $field) use ($hide): ?array {
            $src = getNodeWriter()->getTextSource($id);
            if ($hide($src, $id)) return null;
            if (!$src['allow']) return ['allow' => false];
            $base = ['label' => _TEXT, 'id' => 'quick-node-'.$id.'-'.$field, 'name' => 'text', 'mod' => $src['type']->name, 'placeholder' => _TEXT];
            $edit = ($field === 'intro') ? getTplTextarea(['value' => $src['node']->intro, 'rows' => 5, 'store' => 'nodes.intro'] + $base)
                : getTplTextarea(['value' => (string)$src['node']->body, 'rows' => 12, 'store' => 'nodes.body'] + $base);
            return ['allow' => true, 'stamp' => (string)$src['node']->version, 'editor' => $edit];
        },
        'write' => static function (int $id, string $field, string $stamp, string $text) use ($hide): array {
            $srv = getNodeWriter();
            try {
                $src = $srv->getTextSource($id);
                if ($hide($src, $id)) return ['code' => 'unavailable', 'error' => []];
                $was = $src['node'];
                $now = $srv->updateNodeText($id, $field, $text, intval($stamp));
            } catch (NodeException $err) {
                getLang('node');
                $codes = [NodeException::NOTFOUND => 'unavailable', NodeException::DENIED => 'denied', NodeException::INVALID => 'rules',
                    NodeException::CONFLICT => 'conflict'];
                return ['code' => $codes[$err->getCode()] ?? 'storage', 'error' => ($err->getCode() === NodeException::INVALID) ? [_NODE_INVALID] : []];
            }
            $back = $was !== null && $was->status === NodeStatus::Published && $now->status === NodeStatus::Pending;
            return ['code' => 'saved', 'error' => [], 'note' => $back ? _QUICK_WAIT : ''];
        },
        'view' => static function (int $id, string $field): array {
            global $prs, $fld;
            $src = getNodeWriter()->getTextSource($id);
            if ($src === null) return [];
            $view = (new NodeView($prs, $fld))->getNodeView($src['type'], $src['node'], 'view');
            return ['html' => $view[$field.'_html'], 'mark' => '', 'stamp' => (string)$src['node']->version];
        },
    ];
    $quick = new QuickEdit(['comment' => $comment, 'forum' => $forum, 'node' => $node]);
    return $quick;
}

# Check the transport of one quick edit request: the method, then the site token from the header alone, never a parameter, so the token reaches no log
function checkQuickRequest(string $method): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: '.$method);
        return [405, _ERROR];
    }
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return (is_string($tok) && $tok !== '' && checkSiteToken($tok)) ? [200, ''] : [403, _TOKENMISS];
}

# Answer one refusal of the quick edit with its status and an alert, which htmx does not swap: the script reads the text off it and tells it on the warning toast
function setQuickRefuse(int $stat, string $text, array $list = []): void {
    global $tpl;
    http_response_code($stat);
    echo $tpl->getHtmlFrag('alert', ($list ? ['messages' => $list] : ['text' => $text]) + ['meta' => '', 'type' => 'warn', 'is_warn' => true]);
}

# Answer the editor of one quick edit subject; the form carries the stamp and the page token in its own header, as the item around it may declare none
function getQuickEdit(): void {
    global $tpl;
    [$stat, $text] = checkQuickRequest('GET');
    if ($stat !== 200) {
        setQuickRefuse($stat, $text);
        return;
    }
    $quick = getQuickService();
    $sub = $quick->getSubject(getVar('get', 'kind', 'raw', ''), getVar('get', 'id', 'raw', ''), getVar('get', 'field', 'raw', ''));
    $res = $sub ? $quick->getEditor($sub) : ['code' => 'invalid'];
    $codes = ['invalid' => [422, _QUICK_FORM], 'denied' => [403, _QUICK_DENY], 'unavailable' => [404, _QUICK_GONE]];
    if ($res['code'] !== 'ready') {
        setQuickRefuse(...$codes[$res['code']]);
        return;
    }
    echo $tpl->getHtmlFrag('quick-edit', [
        'is_form' => true,
        'kind' => $sub['kind'],
        'id' => $sub['id'],
        'field' => $sub['field'],
        'stamp' => $res['stamp'],
        'token' => getSiteToken(),
        'editor_html' => $res['editor'],
        'save_label' => _SAVE,
        'back_label' => _BACK,
        'ask_text' => _QUICK_TWICE,
        'leave_text' => _QUICK_LEAVE,
    ]);
}

# Store one quick edit and answer the region with the fresh mark out of band; a conflict answers the current text with its stamp, which htmx does not swap
function updateQuickEdit(): void {
    global $tpl;
    [$stat, $text] = checkQuickRequest('POST');
    if ($stat !== 200) {
        setQuickRefuse($stat, $text);
        return;
    }
    $quick = getQuickService();
    $sub = $quick->getSubject(getVar('post', 'kind', 'raw', ''), getVar('post', 'id', 'raw', ''), getVar('post', 'field', 'raw', ''), getVar('post', 'stamp', 'raw', ''));
    $body = getVar('post', 'text', 'raw', '');
    $res = ($sub && is_string($body)) ? $quick->updateText($sub, trim($body)) : ['code' => 'invalid', 'error' => []];
    $codes = ['invalid' => [422, _QUICK_FORM], 'denied' => [403, _QUICK_DENY], 'unavailable' => [404, _QUICK_GONE], 'rules' => [422, _ERROR]];
    $codes += ['storage' => [500, _QUICK_FAIL]];
    if ($res['code'] === 'saved') {
        if ($res['note'] !== '') header('HX-Trigger: '.json_encode(['sl-quick-note' => $res['note']]));
        echo $res['html'].$res['mark'];
        return;
    }
    if ($res['code'] === 'conflict') {
        http_response_code(409);
        echo $tpl->getHtmlFrag('quick-edit', ['is_current' => true, 'stamp' => $res['stamp'], 'text_html' => $res['html']]);
        return;
    }
    setQuickRefuse($codes[$res['code']][0], $codes[$res['code']][1], $res['error']);
}

# Publish or hide one comment as a moderator and answer the comment; a refused move leaves the element as it was, 403 without the right and 404 without the comment
function updateCommentStatus(): void {
    global $tpl, $com;
    $id = getVar('req', 'id', 'num', 0);
    $typ = getVar('req', 'typ', 'num', 0);
    $numb = getVar('req', 'numb', 'num', 0);
    $wait = $typ ? $com->getStatusCount(CommentStatus::Pending) : 0;
    $row = $com->setStatus($id, (bool)$typ) ? $com->getComment($id) : [];
    if (!$row) {
        $mod = (string)($com->getComment($id)['modul'] ?? '');
        if ($mod === '' || !is_moder($mod)) http_response_code(($mod === '') ? 404 : 403);
        header('HX-Retarget: #repcstat');
        header('HX-Reswap: innerHTML');
        echo $tpl->getHtmlFrag('alert', ['text' => _ERROR, 'meta' => '', 'type' => 'warn', 'is_warn' => true]);
        return;
    }
    header('HX-Reswap: outerHTML');
    if ($wait && !$com->getStatusCount(CommentStatus::Pending)) header('HX-Trigger: '.json_encode(['sl-sound' => 'win']));
    echo getCommentView($row, $numb, getSiteToken());
}

# Remove one comment as a moderator and answer the new count for the chip alone; a refused delete takes no element out, 403 without the right and 404 without the comment
function deleteComment(): void {
    global $tpl, $com;
    $id = getVar('req', 'id', 'num', 0);
    $row = $com->getComment($id);
    if (!$com->deleteComment($id)) {
        if (!$row || !is_moder((string)$row['modul'])) http_response_code($row ? 403 : 404);
        header('HX-Retarget: #repcstat');
        header('HX-Reswap: innerHTML');
        echo $tpl->getHtmlFrag('alert', ['text' => _ERROR, 'meta' => '', 'type' => 'warn', 'is_warn' => true]);
        return;
    }
    header('HX-Reswap: delete');
    if ($row) echo $tpl->getHtmlFrag('swap-oob', ['id' => 'repcnum', 'is_fill' => true, 'text' => $com->getTargetCount($row['modul'], $row['cid'])]);
}

# Voting result save
function updateVotingResult(): void {
 global $db, $conf, $user, $locale, $tpl, $pnt;
    $id = getVar('post', 'id', 'num', 0);
    $body = isset($_POST['body']) && is_array($_POST['body']) ? $_POST['body'] : [];
    if ($conf['multilingual'] == 1) {
        $querylang = "(lang = :locale OR lang = '') AND time <= NOW() AND enddate >= NOW()";
        $qlang_params = ['locale' => $locale];
    } else {
        $querylang = 'time <= NOW() AND enddate >= NOW()';
        $qlang_params = [];
    }
    $result = $db->getSqlQuery('SELECT r.path FROM '.PREFIX_DB.'_voting AS v LEFT JOIN '.PREFIX_DB.'_routes AS r ON r.kind = \'poll\' AND r.oid = v.id AND r.cur = 1'
        .' WHERE v.id = :id AND '.$querylang, array_merge(['id' => $id], $qlang_params));
    if ($db->getSqlRowCount($result) > 0) {
        $page = getSeoUrl(['name' => 'voting', 'op' => 'view', 'id' => $id, 'route' => $db->getSqlRow($result)[0]]);
        if (!$body) {
            $meta = $tpl->getHtmlFrag('meta-refresh', ['secs' => '3', 'url' => $page]);
            $cont = $tpl->getHtmlFrag('alert', ['text' => _SEROR1, 'meta' => $meta, 'type' => 'warn', 'is_warn' => true]);
        } else {
            $ip = getIp();
            $past = time() - intval($conf['voting']['voting_t']);
            $cmod = substr('voting', 0, 2).'-'.$id;
            $cookies = (isset($_COOKIE[$cmod])) ? intval($_COOKIE[$cmod]) : '';
            $uid = (is_user()) ? intval(substr($user[0], 0, 11)) : 0;
            $db->getSqlQuery('DELETE FROM '.PREFIX_DB."_rating WHERE time < :past AND modul = 'voting'", ['past' => $past]);
            [$num] = $db->getSqlRow($db->getSqlQuery(
                'SELECT COUNT(id) FROM '.PREFIX_DB."_rating WHERE (mid = :id AND modul = 'voting' AND ip = :ip)"
                ." OR (mid = :id2 AND modul = 'voting' AND uid = :uid AND uid != '0')",
                ['id' => $id, 'ip' => $ip, 'id2' => $id, 'uid' => $uid]
            ));
            if ($cookies == $id || $num > 0) {
                $meta = $tpl->getHtmlFrag('meta-refresh', ['secs' => '3', 'url' => $page]);
                $cont = $tpl->getHtmlFrag('alert', ['text' => _SEROR2, 'meta' => $meta, 'type' => 'warn', 'is_warn' => true]);
            } else {
                setcookie(substr('voting', 0, 2).'-'.$id, $id, time() + intval($conf['voting']['voting_t']));
                $new = time();
                $inserted = $db->getSqlQuery(
                    'INSERT INTO '.PREFIX_DB."_rating (mid, modul, time, uid, ip) VALUES (:mid, 'voting', :time, :uid, :ip)",
                    ['mid' => $id, 'time' => $new, 'uid' => $uid, 'ip' => $ip]
                );
                if ($inserted) {
                    [$answer] = $db->getSqlRow($db->getSqlQuery('SELECT answer FROM '.PREFIX_DB.'_voting WHERE id = :id', ['id' => $id]));
                    $answer = explode('|', $answer);
                    for ($q = 0; $q < count($answer); $q++) {
                        if ($answer[$q] != '') {
                            foreach ($body as $val) {
                                if ($val != '' && $val == $q + 1) {
                                    $isansw = 1;
                                    break;
                                } else {
                                    $isansw = 0;
                                }
                            }
                            $answ[] = ($isansw) ? $answer[$q] + 1 : $answer[$q];
                        }
                    }
                    $answ = implode('|', $answ);
                    $db->getSqlQuery('UPDATE '.PREFIX_DB.'_voting SET answer = :answer WHERE id = :id', ['answer' => $answ, 'id' => $id]);
                    if ($uid) $pnt->addEvent('poll', 'voting', 'poll:'.$id, $uid);
                }
                $votid = filterVar(getVar('get', 'votid', 'text', 'voting')) ?: 'voting';
                $cont = getVotingView($id, $votid);
            }
        }
    } else {
        $meta = $tpl->getHtmlFrag('meta-refresh', ['secs' => '3', 'url' => getSeoUrl(['name' => 'voting'])]);
        $cont = $tpl->getHtmlFrag('alert', ['text' => _ERROR, 'meta' => $meta, 'type' => 'warn', 'is_warn' => true]);
    }
    echo $cont;
}

# Resample an image to the width through GD into the thumb path, in its own format or the one asked, at the quality asked; the source path when GD, the format or the write fails
function getImageThumb(string $file, string $dest, int $width, int $kind = 0, int $quality = -1): string {
    if (!function_exists('imagecreatetruecolor') || $width < 1) return $file;
    $info = getimagesize($file);
    if (!is_array($info) || $info[0] < 1 || $info[1] < 1) return $file;
    $type = $info[2];
    $simg = match ($type) {
        IMAGETYPE_GIF => function_exists('imagecreatefromgif') ? imagecreatefromgif($file) : false,
        IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? imagecreatefromjpeg($file) : false,
        IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? imagecreatefrompng($file) : false,
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($file) : false,
        IMAGETYPE_AVIF => function_exists('imagecreatefromavif') ? imagecreatefromavif($file) : false,
        default => false,
    };
    if (!$simg) return $file;
    $swid = $info[0];
    $shei = $info[1];
    $dhei = max(1, (int)round($shei * $width / $swid));
    $dimg = imagecreatetruecolor($width, $dhei);
    imagesavealpha($dimg, true);
    $back = imagecolorallocatealpha($dimg, 255, 255, 255, 127);
    imagefill($dimg, 0, 0, $back);
    imagecopyresampled($dimg, $simg, 0, 0, 0, 0, $width, $dhei, $swid, $shei);
    $done = match ($kind ?: $type) {
        IMAGETYPE_GIF => imagegif($dimg, $dest),
        IMAGETYPE_JPEG => imagejpeg($dimg, $dest, $quality),
        IMAGETYPE_PNG => imagepng($dimg, $dest),
        IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dimg, $dest, $quality) : false,
        IMAGETYPE_AVIF => function_exists('imageavif') ? imageavif($dimg, $dest, $quality) : false,
        default => false,
    };
    return $done ? $dest : $file;
}
