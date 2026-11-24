<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# Safety net for the input filters in core/security.php and the search mark of core/system.php, asserted on the shipped functions rather than on a replica
final class InputFilterTest extends TestCase
{
    # The raw answer of each probe run, kept before any assertion so a failed probe is not started again by the next test
    private static array $outs = [];

    private static array $probe = [];

    # Run the filter probe of tests/Support/contract_probe.php against the booted core once and memoize its report for every scenario in this class
    private function getProbe(): array
    {
        if (self::$probe !== []) return self::$probe;
        $script = dirname(__DIR__).'/Support/contract_probe.php';
        $out = self::$outs[__FUNCTION__] ??= (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' filters 2>&1');
        $data = json_decode($out, true);
        $this->assertIsArray($data, 'Probe filters did not return JSON: '.$out);
        return self::$probe = $data;
    }

    # filterNum() keeps digits only and always yields an int, so a sign or letters can never reach a query
    #[Test]
    public function numFilterExtractsDigitsOnly(): void
    {
        $this->assertSame([123, 123, 0, 0, 5, 999999999], $this->getProbe()['num']);
    }

    # filterWord() keeps letters, digits and a small punctuation set; angle brackets and quotes are dropped
    #[Test]
    public function wordFilterStripsMarkupAndQuotes(): void
    {
        $word = $this->getProbe()['word'];
        $this->assertSame('hello123', $word[0]);
        $this->assertSame('a%b&c/d', $word[1]);
        $this->assertStringNotContainsString('<', $word[2]);
        $this->assertStringNotContainsString('>', $word[2]);
        $this->assertSame('Привет', $word[3]);
        $this->assertStringNotContainsString('"', $word[4]);
        $this->assertStringNotContainsString("'", $word[4]);
        $this->assertSame('hello world', $word[5]);
    }

    # filterVar() passes a strict identifier through and blanks anything else; a single space is enough to reject
    #[Test]
    public function varFilterAcceptsIdentifiersOnly(): void
    {
        $this->assertSame(['hello-world_123', '', '', ''], $this->getProbe()['var']);
    }

    # An array keeps its type: a clean list survives, a list holding one bad element collapses to an empty array
    #[Test]
    public function varFilterReturnsArrayForArrayInput(): void
    {
        $this->assertSame([['one', 'two-three'], []], $this->getProbe()['vararr']);
    }

    # filterText() strips tags by default, escapes quotes, keeps escaped markup for type 2 and drops the trusted tokens an author without the super capability may not store
    #[Test]
    public function textFilterEscapesAndStripsMarkup(): void
    {
        $text = $this->getProbe()['text'];
        $this->assertSame('bold', $text[0]);
        $this->assertStringContainsString('&quot;', $text[1]);
        $this->assertSame('&lt;b&gt;tag&lt;/b&gt;', $text[2]);
        $this->assertStringNotContainsString('[usehtml]', $text[3]);
        $this->assertStringNotContainsString('[usephp]', $text[3]);
        $this->assertStringContainsString('normal text', $text[3]);
        $this->assertSame('hello', $text[4]);
    }

    # filterWebUrl() forces a scheme, keeps an existing https one and blanks a bare protocol
    # Only scheme and host lose their case, because a feed or site path with capitals is another address on most servers
    #[Test]
    public function urlFilterNormalizesScheme(): void
    {
        $this->assertSame(['http://example.com', 'https://example.com', '', '', 'https://feeds.example.com/News/RSS.xml?Id=A', 'http://example.com/Path'],
            $this->getProbe()['url']);
    }

    # filterWebUrl() returns the typed address for a store of plain text, and the type url of getVar() escapes the same address for the stores that still keep it so
    #[Test]
    public function urlFilterEscapesNothing(): void
    {
        $this->assertSame(['http://example.com/a?b=1&c="d"', 'http://example.com/a?b=1&amp;c=&quot;d&quot;'], $this->getProbe()['urlraw']);
    }

    # filterHtml() encodes the dollar sign and quotes; a lone backslash is consumed by stripslashes before the encoding runs
    #[Test]
    public function htmlFilterEncodesTemplateCharacters(): void
    {
        $html = $this->getProbe()['html'];
        $this->assertStringContainsString('&#036;', $html[0]);
        $this->assertSame('backslash', $html[1]);
        $this->assertStringContainsString('&quot;', $html[2]);
        $this->assertStringContainsString('&#039;', $html[2]);
        $this->assertSame('', $html[3]);
    }

    # The name filter of getVar() cuts after the escape: 25 characters with & stay 25 once escaped, and a cut through an entity drops the whole entity
    #[Test]
    public function cutKeepsTheColumnAndNeverSplitsAnEntity(): void
    {
        $cut = $this->getProbe()['cut'];
        $this->assertSame(str_repeat('я', 20).'&amp;', $cut[0]);
        $this->assertSame(25, mb_strlen($cut[0]));
        $this->assertSame(str_repeat('я', 22), $cut[1]);
        $this->assertSame('short', $cut[2]);
    }

    # A title is stored as typed and escaped on output alone: no entity, no cut tag, a typed entity kept; only the trusted tags of an author without the super capability go
    #[Test]
    public function titleKeepsTheTypedText(): void
    {
        $this->assertSame(['Q&A "x" <b>', 'x &amp;'], $this->getProbe()['title']);
    }

    # The search mark matches the text between the tags: a typed "Q&A" finds its escaped text, a tag stays whole, and amp, lt or gt never split an entity
    #[Test]
    public function highlightMatchesTextAndNoEntity(): void
    {
        $mark = preg_replace('#<span[^>]*\bsl-highlight\b[^>]*>(.*?)</span>#', '[$1]', $this->getProbe()['mark']);
        $this->assertSame(['[Q&amp;A] <b title="Q&amp;A">and</b> &quot;[quot]&quot;', 'Q&amp;A &lt;b&gt; x'], $mark);
    }

    # The detector of GET and COOKIE bounds an SQL keyword by letters, as \b misses the digit in /*!50000UNION*/: a file name with a keyword inside is no attack
    #[Test]
    public function theDetectorBoundsSqlKeywordsByLetters(): void
    {
        $body = (string)file_get_contents(dirname(__DIR__, 2).'/core/security.php');
        preg_match_all('/\$word = (\'\(\?<!\[a-z\]\).+?);\R/s', $body, $found);
        $this->assertCount(1, $found[1], 'The detector of GET and COOKIE no longer bounds a keyword by letters');
        foreach ($found[1] as $line) {
            $find = '#'.(string)eval('return '.$line.';').'probe_admins|probe_users#i';
            foreach (['Eyedropper-zpE6uHS4K9.gif', 'Reunion', 'selection', 'truncated', 'backdrop'] as $val) {
                $this->assertSame(0, preg_match($find, $val), 'A harmless value counts as an attack: '.$val);
            }
            $hits = ['1 UNION SELECT 1', 'drop table x', '1/**/union/**/all', 'UNION(SELECT(1))', '/*!50000UNION*/', '/*!12345SELECT*/1', '1UNION(1)', '.1UNION'];
            foreach ([...$hits, 'x_SELECT_y', 'probe_admins', 'admins_show'] as $val) {
                $this->assertSame(1, preg_match($find, $val), 'An attack went through: '.$val);
            }
        }
    }

    # An agent longer than _users.agent is stored cut to the column, while getAgent() stays whole, so the blocker still matches the hash of the full agent
    #[Test]
    public function aLongAgentIsStoredCutAndBlockedWhole(): void
    {
        [$full, $kept, $same] = $this->getProbe()['agent'];
        $this->assertGreaterThan(255, $full);
        $this->assertLessThanOrEqual(255, $kept);
        $this->assertTrue($same, 'getAgent() no longer answers the full escaped agent the blocker hashes');
    }

    # A return address after a login stays a path of this site: a scheme, a host, "//", a backslash, a control byte, a space and an overflow all give none
    #[Test]
    public function backUrlStaysOnThisSite(): void
    {
        $data = $this->getProbe();
        $home = $data['home'];
        $this->assertSame([$home.'index.php?name=news&id=2', '', '', '', '', '', '', '', '', ''], $data['back']);
    }

    # The page of a plain GET is its own way back, a refused back gives none rather than the page, a fragment of htmx and a POST without a back field have none
    #[Test]
    public function backUrlComesFromTheFormOrThePage(): void
    {
        $data = $this->getProbe();
        $home = $data['home'];
        $forum = $home.'index.php?name=forum';
        $this->assertSame([$home.'admin.php?name=node&op=edit&id=5', '', '', '', '', '', $forum, $home.'account?back='.rawurlencode($forum)], $data['backget']);
    }
}
