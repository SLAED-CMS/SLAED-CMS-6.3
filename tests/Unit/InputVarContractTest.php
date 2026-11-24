<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# Contract tests for the real getVar() helper, covering production code in an isolated CLI process instead of a replica
final class InputVarContractTest extends TestCase
{
    # The raw answer of each probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run the getVar probe of tests/Support/contract_probe.php once and memoize its report for every scenario in this class
    private function getProbe(): array
    {
        if (self::$probe !== []) return self::$probe;
        $script = dirname(__DIR__).'/Support/contract_probe.php';
        $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' getvar 2>&1');
        $data = json_decode($out, true);
        $this->assertIsArray($data, 'Probe getvar did not return JSON: '.$out);
        return self::$probe = $data;
    }

    # A typed array key keeps dropping empty values, an untyped one returns the payload untouched so index alignment survives
    #[Test]
    public function arrayKeyKeepsIndexesOnlyWithoutType(): void
    {
        $data = $this->getProbe();
        $this->assertSame(['red', '', 'blue'], $data['all_raw']);
        $this->assertSame(['red', 'blue'], $data['all_typed']);
        $this->assertSame(['one', 'three'], $data['branch_untouched']);
    }

    # A single element is addressed by index, missing and empty elements fall back to the default
    #[Test]
    public function indexedKeyReturnsOneElement(): void
    {
        $data = $this->getProbe();
        $this->assertSame('blue', $data['idx_one']);
        $this->assertSame('fallback', $data['idx_empty']);
        $this->assertSame('fallback', $data['idx_missing']);
    }

    # Nested form fields are addressable through leading path segments, for the whole branch and for one element
    #[Test]
    public function nestedKeysWalkTheFormPath(): void
    {
        $data = $this->getProbe();
        $this->assertSame(['_A' => 'Привет', 'plain' => ''], $data['nest_all']);
        $this->assertSame('Привет', $data['nest_named']);
        $this->assertSame('Hallo', $data['nest_other']);
        $this->assertSame('found', $data['nest_deep']);
        $this->assertSame(['c' => 'found'], $data['nest_deep_all']);
    }

    # A missing branch yields an empty array, and the get/req sources honour the same nested syntax
    #[Test]
    public function nestedKeysRespectSourceAndMissingBranch(): void
    {
        $data = $this->getProbe();
        $this->assertSame([], $data['nest_missing']);
        $this->assertSame('from get', $data['nest_get']);
        $this->assertSame(['red', '', 'blue'], $data['nest_req']);
    }

    # An array reached through a scalar key counts as missing, and an array default never reaches a scalar filter
    #[Test]
    public function arrayValueNeverReachesScalarFilter(): void
    {
        $data = $this->getProbe();
        $this->assertSame('fallback', $data['scalar_key_on_array']);
        $this->assertSame([], $data['array_default_scalar_filter']);
    }

    # A missing key under the default null stays null in every type, so a writer tells a field the form did not carry from a typed zero; the default '' still filters to 0
    #[Test]
    public function aMissingValueUnderTheDefaultNullStaysNull(): void
    {
        $this->assertSame([null, null, null, 1234, 0, 0], $this->getProbe()['absent'], 'A filter made a value of a field that was not sent, or the default \'\' lost its zero');
    }

    # A scalar is read from $_POST and $_GET themselves, so a key the core writes there, as the resolution of a path does, reaches every reader
    #[Test]
    public function scalarKeysReadTheArraysTheCoreWrites(): void
    {
        $this->assertSame(['scalar value', 'get scalar', 'scalar value', 101, 'view', 1234, 7, 'fallback'], $this->getProbe()['scalar'],
            'A scalar key misses a value written into $_GET, or the source, the filter or the default changed');
    }
}
