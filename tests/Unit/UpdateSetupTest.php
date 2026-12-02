<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# The 8.0 update: the module registry, the removal of unregistered Node types and the preflight of update.php, beside the preflight and the order of checks of setup.php
final class UpdateSetupTest extends TestCase
{
    # The raw answer of each probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # The registry keeps the switches of the 6.2 _modules table over config/modules.php on the first run and leaves the switches of the owner alone after it
    # The types of config/node.php leave their four areas unless the type table registers them
    # The preflight refuses an old server and an update without users and admins tables
    # It also refuses an update whose admins and newsletter tables are not InnoDB
    # The probe tests/Support/update_probe.php lifts the functions out of update.php by name onto a scratch site and a disposable schema, never the stand
    # Run the probe once in its setup mode and memoize the report for every test in this class
    private function getRun(): array
    {
        if (self::$probe === []) {
            $script = dirname(__DIR__).'/Support/update_probe.php';
            $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_update_setup';
            $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($work).' setup 2>&1');
            $data = json_decode($out, true);
            $this->assertIsArray($data, 'The probe did not return JSON: '.$out);
            $this->assertSame('', $data['error'], 'The probe failed');
            $this->assertTrue($data['clean'], 'The probe left its schema on the server');
            self::$probe = $data['runs']['clean'];
        }
        return self::$probe;
    }

    # A module switched off, shown to a group and placed in blocks by the 6.2 site keeps that after the update, although the shipped record says otherwise
    # A module without a row keeps the shipped record, a module without a record gets the default, and node gets the record of a clean installation
    # The record of a module that left the tree is dropped and named, the numbered rights become names, and a repeat changes nothing
    #[Test]
    public function theSiteRegistryWinsOverTheRelease(): void
    {
        $run = $this->getRun()['site'];
        $ship = $run['ship'];
        $this->assertSame(['1', '0', '0'], [$ship['forum']['active'], $ship['forum']['view'], $ship['forum']['group']], 'The shipped forum record no longer differs from the site');
        $this->assertSame(['config', 'extra', 'forum', 'node', 'voting'], $run['names']);
        $this->assertSame(['active' => 0, 'view' => 1, 'menu' => 0, 'group' => 3, 'side' => 1, 'top' => 1, 'lang' => '_FORUM', 'icon' => $ship['forum']['icon']],
            $run['mods']['forum']);
        $this->assertSame(['active' => 1, 'view' => 2, 'menu' => 1, 'group' => 0, 'side' => 2, 'top' => 0], array_slice($run['mods']['voting'], 0, 6));
        $this->assertSame(['active' => 0, 'view' => 0, 'menu' => 1, 'group' => 0, 'side' => 0, 'top' => 0, 'lang' => '_EXTRA', 'icon' => 'puzzle'], $run['mods']['extra']);
        $this->assertSame(['active' => 1, 'view' => 0, 'menu' => 0, 'group' => 0, 'side' => 2, 'top' => 0], array_slice($run['mods']['node'], 0, 6));
        $this->assertStringContainsString('records of removed modules dropped:', $run['text']);
        $this->assertStringContainsString(' news,', $run['text']);
        $this->assertSame('forum,news,voting', $run['rights']);
        $again = $this->getRun()['again'];
        $this->assertSame([$run['mods'], $run['rights'], ''], [$again['mods'], $again['rights'], $again['text']], 'A repeat changed the registry');
    }

    # A site without the _modules table keeps the records of its config/modules.php, as before the change
    #[Test]
    public function aSiteWithoutTheTableKeepsItsRecords(): void
    {
        $run = $this->getRun()['plain'];
        $ship = $run['ship'];
        foreach (['forum', 'voting', 'config'] as $name) {
            $want = array_map('intval', array_intersect_key($ship[$name], array_flip(['active', 'view', 'menu', 'group', 'side', 'top'])));
            $this->assertSame($want, array_slice($run['mods'][$name], 0, 6), 'The record of '.$name.' changed');
        }
        $this->assertSame('', $run['rights']);
    }

    # The section of the files takes the caption of the release over the old one, and the core file of an old site leaves the way of the loader with its code kept
    #[Test]
    public function theRegistryRenamesTheSectionAndMovesTheOldFile(): void
    {
        $run = $this->getRun()['renamed'];
        $this->assertSame('_EUPLOAD', $run['lang'], 'The section kept the old caption');
        $this->assertFalse($run['stub'], 'config/system.php stays where getConfig() would require it');
        $this->assertSame("<?php\n# own\n", $run['kept'], 'The code of the old file was not kept');
        $this->assertStringContainsString('config/system.php is read no more', $run['text'], 'The answer does not name the move');
        $stuck = $this->getRun()['stuck'];
        $this->assertTrue($stuck['red'] && $stuck['stub'], 'A file that could not be moved passed for moved, and the loader would run it');
    }

    # The update needs both the users and the admins table of its prefix
    #[Test]
    public function thePreflightRefusesAWrongBase(): void
    {
        $run = $this->getRun();
        $this->assertSame('', $run['update']['real']);
        $this->assertStringStartsWith('The tables free_users and free_admins are not both in the database', $run['update']['none']);
        $this->assertStringStartsWith('The tables probe_users and probe_admins are not both in the database', $run['update']['half']);
        $want = 'These tables are not InnoDB, convert them and start the update again: ALTER TABLE `probe_admins` ENGINE=InnoDB;'
            .' ALTER TABLE `probe_newsletter` ENGINE=InnoDB;';
        $this->assertSame($want, $run['update']['engine']);
    }

    # A clean installation needs a prefix no table of the database carries: one that only starts like a taken one, or holds the _ LIKE would take for any character, is free
    # The server has to be MariaDB 10.5.2 or MySQL 8.0.16 or newer, and answers without a database name are refused before any connection
    # The probe lifts getSetupProbe() out of setup.php onto the disposable schema, with a facade that can name another server version
    #[Test]
    public function theInstallerPreflightRefusesAWrongBase(): void
    {
        $run = $this->getRun()['fresh'];
        $this->assertStringStartsWith('The database already holds tables of the prefix probe_,', $run['taken']);
        $this->assertSame(['', '', ''], [$run['free'], $run['near'], $run['wild']]);
        $this->assertSame('The database server 10.5.1-MariaDB is older than 10.5.2.', $run['server']['10.5.1-MariaDB']);
        $this->assertSame('The database server 8.0.15 is older than 8.0.16.', $run['server']['8.0.15']);
        $this->assertSame(['', ''], [$run['server']['10.5.2-MariaDB'], $run['server']['8.0.16']]);
        $this->assertSame('Problem establishing a connection to the database!', $run['none']);
    }

    # Every connection runs in the zone of PHP, the configured collation and one SQL mode: a setup.php session at +13 and at +14, which MariaDB refuses, writes NOW() as date()
    # The installer and the update set the zone of the site before they connect, the core no longer sets it after booting, and no configuration carries the switch sync
    #[Test]
    public function theConnectionRunsInTheZoneOfPhp(): void
    {
        $mode = ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION'];
        sort($mode);
        foreach ($this->getRun()['fresh']['link'] as $name => $link) {
            $this->assertLessThanOrEqual(1, $link['skew'], 'NOW() of the session and date() of PHP differ in '.$name);
            $this->assertSame($link['want'], $link['coll'], 'The session does not run in the configured collation');
            sort($link['mode']);
            $this->assertSame($mode, $link['mode'], 'The session does not run in the SQL mode of the connection contract');
        }
        $root = dirname(__DIR__, 2);
        $setup = (string)file_get_contents($root.'/public/setup.php');
        $zone = strpos($setup, "\ndate_default_timezone_set(\$conf['gtime']);\n");
        $this->assertNotFalse($zone, 'setup.php does not set the zone of the site');
        $this->assertLessThan(strpos($setup, "\nif (checkSetupDone(\$setup))"), $zone, 'setup.php connects before it sets the zone');
        $update = (string)file_get_contents($root.'/public/update.php');
        $zone = strpos($update, "date_default_timezone_set((string)(getUpdateSource(CONFIG_DIR.'/config_global.php')['gtime'] ?? \$conf['gtime']));");
        $this->assertNotFalse($zone, 'update.php does not set the zone of the site');
        $this->assertLessThan(strpos($update, 'setUpdatePage((($_POST'), $zone, 'update.php runs the update before it sets the zone');
        $this->assertStringNotContainsString('time_zone', (string)file_get_contents($root.'/core/system.php'), 'The core sets the zone a second time');
        foreach ([$setup, $update, (string)file_get_contents($root.'/tools/node-profile.php')] as $code) $this->assertStringNotContainsString("'sync' => '", $code);
    }

    # The installer writes utf8mb4_unicode_520_ci, under which 😀 and 😃 are two names of _users, while _maildead keeps two addresses apart only in case
    #[Test]
    public function theReleaseCollationTellsApartWhatItStores(): void
    {
        $text = $this->getRun()['text'];
        $this->assertSame('utf8mb4_unicode_520_ci', $text['coll']);
        $this->assertSame([true, true], $text['names'], 'Two emoji names collide in _users.name');
        $this->assertSame([1, 1], $text['found'], 'An emoji name finds another one');
        $this->assertSame([true, true], $text['mails'], '_maildead.email no longer tells apart the case of an address');
    }

    # The installer reads the request only through getSetupVar(), prints no password back, never changes permissions and declares no function the core declares
    # Install checks the grammar of prefix and panel, the writable configuration, a pending journal and both schema files before it asks the database
    # The marks of config/update.php are written in one place, after the statements of a part ran
    #[Test]
    public function theInstallerChecksBeforeItWrites(): void
    {
        $root = dirname(__DIR__, 2);
        $code = (string)file_get_contents($root.'/public/setup.php');
        $this->assertStringNotContainsString('chmod(', $code, 'The installer changes permissions');
        $this->assertStringContainsString('sprintf(_SETUP_OPENDIR, $user)', $code, 'A refused folder no longer names the account PHP runs under');
        $this->assertStringNotContainsString('chmod -R 755', (string)file_get_contents($root.'/README.md'), 'The README tells to close the folders PHP has to create files in');
        foreach (['$_GET', '$_REQUEST'] as $one) $this->assertStringNotContainsString($one, $code);
        $this->assertSame([1, 1], [substr_count($code, '$_POST'), substr_count($code, '$_COOKIE')], 'The request is read outside getSetupVar()');
        foreach (['xpass', 'apwd', 'apwd2'] as $one) $this->assertMatchesRegularExpression("/\\['".$one."', [A-Z_0-9]+, '', /", $code, 'The form prints the password '.$one);
        $from = strpos($code, 'function checkSetupRun(array $state): string {');
        $body = substr($code, $from, strpos($code, "\n}\n", $from) - $from);
        $want = ['checkSetupPrefix(', 'checkSetupPanel(', 'checkSetupWrite(', "is_file(BACKUP_DIR.'/config/marker.json')", 'getSetupSql(', 'getSetupProbe('];
        $at = array_map(fn($v) => strpos($body, $v), $want);
        $this->assertNotContains(false, $at, 'Install lost a check');
        $sorted = $at;
        sort($sorted);
        $this->assertSame($sorted, $at, 'Install asks the database before it checks the answers, the files or the journal');
        $this->assertSame(1, substr_count($code, "setSetupFile('update.php', "), 'The marks are written in more than one place');
        $mark = strpos($code, "setSetupFile('update.php', ");
        $this->assertLessThan($mark, strpos($code, 'if ($db->getSqlQuery($sql) === false) return'), 'The marks are written before the statements of their part ran');
        preg_match_all('/^function ([a-zA-Z]+)\(/m', $code, $own);
        $core = [];
        foreach (getTreeFiles($root.'/core') as $file) {
            if (str_ends_with($file->getFilename(), '.php') && preg_match_all('/^function ([a-zA-Z_]+)\(/m', (string)file_get_contents($file->getPathname()), $hit)) {
                $core = array_merge($core, $hit[1]);
            }
        }
        $this->assertNotEmpty($own[1]);
        $this->assertSame([], array_values(array_intersect($own[1], $core)), 'setup.php declares a function the core declares');
    }

    # The templates compile into storage/, so while PHP cannot write it the installer answers its failed server rows as text before the first page renders
    #[Test]
    public function theInstallerSpeaksWithoutTemplates(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 2).'/public/setup.php');
        $from = strpos($code, 'function setSetupText(): never {');
        $this->assertNotFalse($from, 'The installer lost its answer without templates');
        $body = substr($code, $from, strpos($code, "\n}\n", $from) - $from);
        $this->assertStringContainsString('getSetupChecks()', $body, 'The text answer no longer lists the failed rows of the server stop');
        $this->assertStringNotContainsString('$tpl', $body, 'The text answer renders a template');
        $tail = substr($code, (int)strpos($code, "\nif (checkSetupDone(\$setup))"));
        $at = array_map(fn($v) => strpos($tail, $v), ['checkSetupDone(', "is_writable(BASE_DIR.'/storage')) setSetupText();", 'setSetupStep($setup);']);
        $this->assertNotContains(false, $at, 'The flow of the installer lost a branch');
        $sorted = $at;
        sort($sorted);
        $this->assertSame($sorted, $at, 'The installer renders a page before it asks whether storage/ is writable');
    }

    # A repeat after the mark modules reads the _modules table of 6.2 no more: forum, which the owner switched on between the runs, stays on, the rights stay names
    # The answer says the switches were carried by the first run
    #[Test]
    public function aRepeatKeepsTheSwitchesOfTheOwner(): void
    {
        $run = $this->getRun();
        $this->assertSame(['active' => 1] + $run['site']['mods']['forum'], $run['owned']['mods']['forum']);
        $this->assertSame(array_diff_key($run['site']['mods'], ['forum' => 0]), array_diff_key($run['owned']['mods'], ['forum' => 0]));
        $this->assertSame('forum,news,voting', $run['owned']['rights']);
        $this->assertStringContainsString('switches of the 6.2 table probe_modules were carried by the first run', $run['owned']['text']);
    }

    # The update takes every type of config/node.php its type table does not register out of node.types, fields.node, uploads and ratings and names them
    # A registered type keeps its areas, every other area stays, and a repeat has nothing left to take
    #[Test]
    public function theUpdateDropsUnregisteredTypes(): void
    {
        $run = $this->getRun()['types'];
        $this->assertSame(['content', 'news'], $run['gone']);
        $this->assertSame([['docs'], ['account', 'node'], ['docs'], ['all', 'docs'], ['account', 'node.docs']],
            [$run['node'], $run['fields'], $run['node.fields'], $run['uploads'], $run['ratings']]);
        $this->assertSame([], $run['again']);
    }

    # A registry step that cannot read the admins table answers a red row naming it and leaves config/modules.php alone
    # The update then stops before the schema, and the next run still counts as the first
    # A type step that cannot write uploads.php answers false and keeps node.php, so a repeat finds the types again
    #[Test]
    public function aRegistryOrTypeFaultStopsTheUpdate(): void
    {
        $run = $this->getRun();
        $this->assertTrue($run['fault']['red']);
        $this->assertStringContainsString('module registry: probe_admins could not be read or written, the update stops before the schema', $run['fault']['text']);
        $this->assertTrue($run['fault']['same'], 'A failed registry step still wrote config/modules.php');
        $this->assertSame([false, ['content', 'docs', 'news'], ['content', 'news']], $run['types']['locked']);
    }

    # A read-only config/ratings.php is a red row: the manifest stays at applying and no mark is written
    # Once the file is writable again the repeat publishes the rules, seals the manifest and writes the mark
    #[Test]
    public function aReadOnlyRulesFileHoldsTheMark(): void
    {
        $run = $this->getRun()['locked'];
        $this->assertFalse($run['first']['done']);
        $this->assertStringContainsString('ratings: config/ratings.php could not be written, the rules are not published', $run['first']['text']);
        $this->assertSame('applying', $run['first']['state']);
        $this->assertArrayNotHasKey('ratings', $run['first']['mark'] ?? []);
        $this->assertTrue($run['again']['done'], $run['again']['text']);
        $this->assertSame(['verified', true, '8.0.0'], [$run['again']['state'], $run['again']['sealed'], $run['again']['mark']['ratings'] ?? null]);
        $this->assertNotSame($run['first']['rules'], $run['again']['rules'], 'The repeat did not publish the rules');
    }

    # The update never changes permissions and runs the schema file without the zero date modes of MySQL 8, giving the session its mode back
    # It checks the writable configuration and a pending configuration journal before it connects, and the preflight before the first write
    # It writes the mark modules only while no row failed, and the units run only after the schema file ran without a failed statement
    #[Test]
    public function theUpdateChecksBeforeItWrites(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 2).'/public/update.php');
        $this->assertStringNotContainsString('chmod(', $code, 'The update changes permissions');
        $sql = (string)file_get_contents(dirname(__DIR__, 2).'/storage/update/sql/table_update6_3.sql');
        $mode = "SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_IN_DATE', ''), 'NO_ZERO_DATE', '')";
        $text = 'The schema file does not leave the zero date modes of MySQL 8 before its first ALTER';
        $this->assertLessThan(strpos($sql, 'CREATE PROCEDURE rencol'), strpos($sql, $mode), $text);
        $this->assertStringEndsWith("SET SESSION sql_mode = @SLAED_MODE;\n", $sql, 'The schema file does not give the session its mode back');
        $save = strpos($code, 'function setUpdateRun(bool $dry = false): array {');
        $conn = strpos($code, 'new Database(', $save);
        $head = substr($code, $save, $conn - $save);
        foreach (['checkUpdateWrite($name)', "is_file(BACKUP_DIR.'/config/marker.json')"] as $one) $this->assertStringContainsString($one, $head);
        $this->assertStringContainsString("\$done = !\$first || checkUpdateFail(\$rows) || setUpdateFile('update.php', ['modules' => '8.0.0'] + \$mark);", $code);
        $step = strpos($code, "['steps' => [SL_VERSION => ", $save);
        $this->assertGreaterThan(strpos($code, 'if ($ddl === [] || checkUpdateFail($ddl))', $save), $step, 'The step mark of the code comes before the schema file');
        $ddl = strpos($code, "\$ddl = setUpdateSql(\$db, 'table_update6_3.sql', \$pref);");
        $unit = strpos($code, 'setUpdatePoints($db, $pref)', $save);
        $this->assertNotFalse($ddl, 'The run lost its schema file');
        $this->assertStringContainsString('if ($ddl === [] || checkUpdateFail($ddl)) return', substr($code, $ddl, $unit - $ddl), 'The units do not wait for the schema file');
    }
}
