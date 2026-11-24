<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# The profile fields occ, origin, interest and website as plain stored text over real requests, driven by tests/Support/route_probe.php profile
final class ProfileTextTest extends TestCase
{
    private const TYPED = ['https://example.com/qa?x=1&y=2', '<script>alert(1)</script>', '"\'><b>', 'Q&A, <i>, "x"'];

    private const FRESH = ['https://example.com/p?a=1&b=2', 'A&B <i>"p"</i>', 'O\'Hara & <Co>', '<b>, &amp;'];

    # The raw answer of each probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run tests/Support/route_probe.php profile once and memoize it; the routes may write no PHP and no SQL error
    private function getRun(): array
    {
        if (self::$probe === []) {
            $script = dirname(__DIR__).'/Support/route_probe.php';
            $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_profile_route';
            $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($work).' profile 2>&1');
            $data = json_decode($out, true);
            $this->assertIsArray($data, 'The probe did not return JSON: '.substr($out, 0, 600));
            $this->assertSame('', $data['error'], 'The probe failed');
            $this->assertTrue($data['clean'], 'The probe left a disposable database on the server');
            $this->assertSame(['error_php.log' => [], 'error_sql.log' => []], $data['logs'], 'The routes wrote PHP or SQL errors');
            self::$probe = $data['runs']['profile'];
        }
        return self::$probe;
    }

    # The cabinet stores what a member typed, tags, quotes and an ampersand among it, and its form shows the same text back
    #[Test]
    public function theCabinetStoresTheTypedText(): void
    {
        $this->assertSame([303, self::TYPED, self::TYPED], $this->getRun()['site'], 'The cabinet stores or shows a profile field escaped');
    }

    # A save of the form as it came back changes nothing: an escaped store grew by one layer of entities with every save until the column cut it
    #[Test]
    public function aSaveOfTheShownFormChangesNothing(): void
    {
        foreach ($this->getRun()['again'] as $num => $one) $this->assertSame([303, self::TYPED, self::TYPED], $one, 'Save '.($num + 2).' of an untouched form changed a field');
    }

    # A field is cut to its column by characters, so a typed ampersand at the edge stays and no cut ever meets an entity
    #[Test]
    public function aLongFieldIsCutByCharacters(): void
    {
        $this->assertSame([303, true, 303], $this->getRun()['cut'], 'A field longer than its column is not cut to 100 typed characters');
    }

    # The card prints each field escaped once, the address as a link, the interests as tags and the excerpt of a comment in the feed as text
    #[Test]
    public function theCardEscapesOnce(): void
    {
        [$deep, $has] = $this->getRun()['card'];
        $this->assertSame(0, $deep, 'The card shows an entity as letters');
        $this->assertSame([true, true, true, true, true, false], $has, 'The card lost a field, printed one raw or escaped the excerpt of a comment twice');
    }

    # The tip and the menu of an author on a topic page print the origin and the address of the profile escaped once
    #[Test]
    public function theTopicPageEscapesOnce(): void
    {
        $this->assertSame([0, [true, true]], $this->getRun()['topic'], 'The tip or the menu of an author shows a profile field escaped twice');
    }

    # The panel shows the text the cabinet stored and stores it back unchanged, so both writers keep one form of a value
    #[Test]
    public function thePanelKeepsWhatTheCabinetStored(): void
    {
        $this->assertSame([self::TYPED, [303, self::TYPED], [303, self::TYPED]], $this->getRun()['panel'], 'A save in the panel changed a field the cabinet stored');
    }

    # The panel stores what an administrator typed, a typed entity as its letters, and its form shows the same text back
    #[Test]
    public function thePanelStoresTheTypedText(): void
    {
        $this->assertSame([303, self::FRESH, self::FRESH], $this->getRun()['write'], 'The panel stores or shows a profile field in another form than it was typed');
    }

    # A refused save of the panel returns the typed values in the form the writer would store and leaves the row alone
    #[Test]
    public function aRefusedPanelSaveReturnsTheTypedText(): void
    {
        $back = ['http://example.com/?q=1&r=2', 'Typed & <kept>', self::FRESH[2], self::FRESH[3]];
        $this->assertSame([$back, self::FRESH], $this->getRun()['back'], 'A refused save lost the typed text or wrote the row');
    }

    # The list of the panel prints the address of a member as a link escaped once
    #[Test]
    public function thePanelListEscapesOnce(): void
    {
        $this->assertSame([0, true], $this->getRun()['list'], 'The list of members in the panel escapes the address twice');
    }
}
