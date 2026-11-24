<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# The refusals of the forms over route_probe.php refuse: the room of a contact message, the number fields of the settings forms and the status of the pages of setExit()
final class FormRefuseTest extends TestCase
{
    # The raw answer of the probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run the probe once in its refuse mode and memoize the run; no request may write a PHP or SQL error
    private function getRun(): array
    {
        if (self::$probe === []) {
            $script = dirname(__DIR__).'/Support/route_probe.php';
            $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_refuse_route';
            $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($work).' refuse 2>&1');
            $data = json_decode($out, true);
            $this->assertIsArray($data, 'The probe did not return JSON: '.substr($out, 0, 600));
            $this->assertSame('', $data['error'], 'The probe failed');
            $this->assertTrue($data['clean'], 'The probe left a disposable database on the server');
            $this->assertSame(['error_php.log' => [], 'error_sql.log' => []], $data['logs'], 'The forms wrote PHP or SQL errors');
            self::$probe = $data['runs']['refuse'];
        }
        return self::$probe;
    }

    # Each answer is the status, the mails queued, the refusal shown and the typed text kept in the form; the room counts bytes, so 32768 Cyrillic letters are past it
    #[Test]
    public function aContactMessagePastTheRoomOfATextIsRefusedAndKept(): void
    {
        $run = $this->getRun()['contact'];
        $this->assertSame([200, 0, true, true], $run['over'], 'a message of 65536 bytes was queued, or the form lost it');
        $this->assertSame([200, 0, true, true], $run['wide'], 'a message of 65536 bytes in two-byte letters was queued, or the form lost it');
        $this->assertSame([200, 1, false, false], $run['fit'], 'a message of 65535 bytes was not queued');
    }

    # A form the probe did not find would pass with no field, so the count of the forms and of their number fields is held too
    #[Test]
    public function aNumberFieldOfASettingsFormRefusesATextAMinusAndALongNumber(): void
    {
        $forms = $this->getRun()['forms'];
        $this->assertCount(19, $forms);
        $this->assertSame(87, array_sum(array_map(static fn(array $v): int => count($v['nums']), $forms)), 'the settings forms carry another set of number fields');
        foreach ($forms as $key => $one) {
            $this->assertNotSame([], $one['nums'], 'the form '.$key.' showed no number field');
            $this->assertSame([], $one['lost'], 'the form '.$key.' stored a value that is no number of its field');
            $this->assertSame(($key === 'limit') ? ['limit'] : [], $one['mute'], 'the form '.$key.' refused without naming the field and its bounds');
        }
    }

    # The scratch configuration is a copy of the shipped one, so a form sent back as it came holds every shipped number inside the bounds of its field
    #[Test]
    public function theShippedNumbersLieInsideTheBoundsOfTheirFields(): void
    {
        foreach ($this->getRun()['forms'] as $key => $one) $this->assertTrue($one['pass'], 'the form '.$key.' refuses the numbers it shows');
    }

    # Each entry answers whether the configuration stayed as it was: a second, a count, a page size, a megabyte with three decimals and a lock under a minute
    #[Test]
    public function aNumberOutsideTheBoundsIsRefused(): void
    {
        $this->assertSame([true, true, true, true, true, true], $this->getRun()['bound']);
    }

    # Two fields that bound each other: a feed minimum over its maximum is refused and one equal to it stored, a live interval of 4 seconds refused, 0 and 5 stored
    #[Test]
    public function aNumberAgainstItsNeighbourIsRefused(): void
    {
        $this->assertSame([true, false, true, false, true, false, true], $this->getRun()['cross']);
    }

    # Each pair is the configuration left as it was and the stored value found: a number inside the bounds, a fraction with a comma and an empty own pager
    #[Test]
    public function aNumberInsideTheBoundsIsStored(): void
    {
        $this->assertSame(array_fill(0, 5, [false, true]), $this->getRun()['saved']);
    }

    # A page of setExit() nobody gave a status is a refusal, while an error page and the closed site keep the status their callers set before it
    #[Test]
    public function aRefusalPageAnswers403AndAnotherPageKeepsItsStatus(): void
    {
        $run = $this->getRun()['exit'];
        $this->assertSame([[403, true], [403, true], [403, true]], [$run['hack'], $run['warn'], $run['ban']], 'the hack, warning or ban page lost its status or its text');
        $this->assertSame([404, 503, 200, 503], [$run['lost'], $run['down'], $run['home'], $run['closed']], 'an error page, the home page or the closed site changed its status');
    }
}
