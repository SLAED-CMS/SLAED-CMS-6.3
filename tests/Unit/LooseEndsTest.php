<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# The loose ends of the live test over route_probe.php loose: a journal page, the address of a job, a legacy name in the file window, a forged moderation and forms of the panel
final class LooseEndsTest extends TestCase
{
    # The raw answer of the probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run the probe once in its loose mode and memoize the run; no request may write a PHP or SQL error
    private function getRun(): array
    {
        if (self::$probe === []) {
            $script = dirname(__DIR__).'/Support/route_probe.php';
            $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_loose_route';
            $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($work).' loose 2>&1');
            $data = json_decode($out, true);
            $this->assertIsArray($data, 'The probe did not return JSON: '.substr($out, 0, 600));
            $this->assertSame('', $data['error'], 'The probe failed');
            $this->assertTrue($data['clean'], 'The probe left a disposable database on the server');
            $this->assertSame(['error_php.log' => [], 'error_sql.log' => []], $data['logs'], 'The requests wrote PHP or SQL errors');
            self::$probe = $data['runs']['loose'];
        }
        return self::$probe;
    }

    # The journal holds thirty lines, one page of the list; a page number past the last is read again as the last and never shown empty
    #[Test]
    public function aJournalPagePastTheLastShowsTheLast(): void
    {
        $this->assertSame([30, 30], $this->getRun()['logs'], 'the journal answered a page number past the last with an empty list');
    }

    # The hint of the field and save() take a path of the site, which a browser refuses in a field of the type url before the form leaves
    #[Test]
    public function theAddressOfAJobIsATextFieldThatTakesAPath(): void
    {
        $this->assertSame(['text', 303, '/index.php?name=news'], $this->getRun()['job'], 'the address field of a job refuses a path, or the save lost it');
    }

    # Each row is found, the status of its address and of its thumb (0 for none), preview, download and insert; the preview route answers a managed name alone
    #[Test]
    public function aLegacyNameOfAClosedFolderGetsNoPreviewAddress(): void
    {
        [$old, $new] = $this->getRun()['legacy'];
        $this->assertSame([true, 0, 0, false, false, true], $old, 'the file window hands a legacy name an address the file route answers with 404');
        $this->assertSame([true, 200, 200, true, true, true], $new, 'a managed name lost its preview in the file window');
    }

    # A member with a valid token and no right gets 403 for a delete and a hide, a missing comment 404, and the comment stays; a moderator then removes it
    #[Test]
    public function aForgedModerationOfACommentIsRefusedWithAStatus(): void
    {
        $this->assertSame([403, 403, 404, 1, 404, 200, 0], $this->getRun()['forged'], 'a refused moderation of a comment answered 200, or the comment moved');
    }

    # Two controls named op in one form send two values, and PHP takes the last by the order of the markup alone; each button carries its own op instead
    #[Test]
    public function theMailFormCarriesOneOperationPerButton(): void
    {
        $this->assertSame(['button:mailtest', 'button:mailsave'], $this->getRun()['mail'], 'the mail form sends two values of op with one request again');
    }

    # The row is the status, the stored address and the one the form shows, two more saves of the form as it came, then a refused form and that it stored nothing
    #[Test]
    public function theAddressOfAnAdministratorIsStoredPlainAndNeverGrows(): void
    {
        $run = $this->getRun()['admin'];
        $plain = 'https://example.com/a?x=1&y=2';
        $this->assertSame([303, $plain, $plain], array_slice($run, 0, 3), 'the address of an administrator is stored escaped, or the form shows another one');
        $this->assertSame([[303, $plain], [303, $plain]], array_slice($run, 3, 2), 'a save of the form as it came changed the stored address');
        $this->assertSame(['http://example.com/?q=1&r=2', 0], $run[5], 'a refused form of an administrator lost or escaped the typed address');
    }

    # A refused member form returns the rank as typed and stores nothing; the save stores it plain, and the form of the stored member shows the same text
    #[Test]
    public function theRankOfARefusedMemberFormComesBackAsTyped(): void
    {
        $this->assertSame(['R&D "lead"', '', 303, 'R&D "lead"', 'R&D "lead"'], $this->getRun()['rank'], 'the member form of the panel escapes the rank it returns');
    }

    # The form of a block with a running term carries an empty term field: left empty it keeps the term, a number sets a new one and a zero takes it off
    #[Test]
    public function aBlockWithARunningTermCanChangeOrDropIt(): void
    {
        $this->assertSame([['', 303], true, 1, null], $this->getRun()['term'], 'the form of a block with a running term cannot keep, change or drop it');
    }

    # The first administrator replaces the member of the same name: the address is stored plain, the own avatar of that member leaves, a shared one stays
    #[Test]
    public function theFirstAdministratorTakesTheAvatarOfTheReplacedMember(): void
    {
        $this->assertSame([303, 1, 'http://example.com/?a=1&b=2', false, '', 303, true], $this->getRun()['first']);
    }
}
