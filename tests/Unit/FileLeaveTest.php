<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# A stored file leaves with its row over real requests, driven by tests/Support/route_probe.php leave: a refused save, a replaced resource, an avatar and a deleted member
final class FileLeaveTest extends TestCase
{
    # The raw answer of each probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run tests/Support/route_probe.php leave once and memoize it; the routes may write no PHP and no SQL error
    private function getRun(): array
    {
        if (self::$probe === []) {
            $script = dirname(__DIR__).'/Support/route_probe.php';
            $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_leave_route';
            $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($work).' leave 2>&1');
            $data = json_decode($out, true);
            $this->assertIsArray($data, 'The probe did not return JSON: '.substr($out, 0, 600));
            $this->assertSame('', $data['error'], 'The probe failed');
            $this->assertTrue($data['clean'], 'The probe left a disposable database on the server');
            $this->assertSame(['error_php.log' => [], 'error_sql.log' => []], $data['logs'], 'The routes wrote PHP or SQL errors');
            self::$probe = $data['runs']['leave'];
        }
        return self::$probe;
    }

    # A submission the public form refuses stores no file, and the form it shows again names none; a preview keeps its file for the submission that follows
    #[Test]
    public function aRefusedSubmissionLeavesNoFile(): void
    {
        $run = $this->getRun();
        $this->assertSame([422, [], ''], $run['site'], 'The refused submission left its file in the folder of the type, or the form still names it');
        $this->assertSame([200, 1, true], $run['preview'], 'A preview lost the file the next submission binds');
    }

    # The panel takes back the file of a refused new material and of a refused edit, and the edit form shows the stored file of the slot again, which stays on disk
    #[Test]
    public function aRefusedPanelSaveLeavesNoFile(): void
    {
        $run = $this->getRun();
        $this->assertSame([422, [], ''], $run['panel'], 'The refused new material left its file, or the form still names it');
        $this->assertSame([303, true, true], $run['made']);
        $this->assertSame([422, [], true, true], $run['edit'], 'The refused edit left its file, lost the stored one or shows another source in the slot');
    }

    # A saved replacement removes the file it replaced and keeps one row; the delete of the material removes the file that was left
    #[Test]
    public function aReplacedAndADeletedResourceTakeTheirFile(): void
    {
        $run = $this->getRun();
        $this->assertSame([303, true, false, true, 1], $run['swap'], 'The replaced file stayed on disk, or the new one is missing');
        $this->assertSame([303, 0, false, true], $run['drop'], 'The file of a deleted material stayed on disk');
    }

    # An upload over a picture of the shared gallery keeps that picture, as two members carry it and the upload service did not name it
    # The next upload removes the avatar it replaces, and a save without a new picture keeps the current one
    #[Test]
    public function aNewAvatarRemovesTheOneItReplaces(): void
    {
        $run = $this->getRun();
        $this->assertSame([303, true, true, true, true], $run['legacy'], 'A picture of the shared gallery was removed, or the upload was not stored for its member');
        $this->assertSame([303, true, false, true], $run['replace'], 'The replaced avatar stayed on disk, or the new one is missing');
        $this->assertSame([303, true, true], $run['plain'], 'A save without a new picture touched the avatar');
    }

    # A preset removes the uploaded avatar unless another member carries the same file; the preset is a file of the theme and is never removed
    #[Test]
    public function aPresetRemovesTheUploadAndStaysItself(): void
    {
        $run = $this->getRun();
        $this->assertSame([200, true, true], $run['shared'], 'An avatar another member carries was removed');
        $this->assertSame([200, true, false, true], $run['preset'], 'The avatar a preset replaced stayed on disk, or the preset changed');
        $this->assertSame([303, true, true], $run['after'], 'An upload over a preset touched the preset of the theme');
    }

    # The panel delete of a member removes the avatar the member uploaded and keeps a picture of the shared gallery
    #[Test]
    public function aDeletedMemberTakesTheAvatar(): void
    {
        $run = $this->getRun();
        $this->assertSame([303, 0, false], $run['member'], 'The avatar of a deleted member stayed on disk');
        $this->assertSame([303, 0, ['gallery.png']], $run['gallery'], 'A picture of the shared gallery left with a member, or an uploaded avatar is left');
    }

    # The avatar is removed in one place, after the row is written, and only under a name the upload service gave
    #[Test]
    public function theAvatarIsRemovedInOnePlace(): void
    {
        $root = dirname(__DIR__, 2);
        $core = (string)file_get_contents($root.'/core/system.php');
        $from = strpos($core, "\nfunction deleteUserAvatar(");
        $this->assertNotFalse($from, 'deleteUserAvatar() is missing from core/system.php, which the site and the panel both load');
        $body = substr($core, $from, strpos($core, "\n}\n", $from) - $from);
        $this->assertStringContainsString('FileManager::checkFileName($ava)', $body, 'A name the upload service did not give may be removed');
        $this->assertStringContainsString('WHERE avatar = :ava', $body, 'An avatar another member carries may be removed');
        $this->assertStringContainsString('getUploadService()->deleteStoredFile(', $body);
        $this->assertStringContainsString('Logger::addFile(\'error\'', $body, 'A failed removal is not logged');
        $site = (string)file_get_contents($root.'/modules/account/index.php');
        $panel = (string)file_get_contents($root.'/modules/account/admin/index.php');
        $this->assertSame(2, substr_count($site, 'deleteUserAvatar($olda);'), 'The cabinet save or the preset choice does not remove the replaced avatar');
        $this->assertSame(1, substr_count($panel, 'if ($ok) deleteUserAvatar($ava);'), 'The panel delete removes the avatar before its transaction is stored');
        $this->assertSame(1, substr_count($panel, 'deleteUserAvatar($olda);'), 'The panel save does not remove the replaced avatar');
        foreach ([$site, $panel] as $code) $this->assertSame(0, preg_match('/\bunlink\(/', $code), 'The account code removes a file by itself');
    }
}
