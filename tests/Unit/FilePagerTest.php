<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

# The file browser of the panel answers one page of a directory, and its sort, its search and its unused filter read the whole directory behind that page
final class FilePagerTest extends TestCase
{
    # Run one scenario of tests/Support/files_probe.php over a scratch upload tree and answer its report
    private function getProbe(array $case): array
    {
        $script = dirname(__DIR__).'/Support/files_probe.php';
        $work = str_replace('\\', '/', sys_get_temp_dir()).'/slaed_files_'.md5((string)json_encode($case)).'_'.getmypid();
        $cmd = escapeshellarg(PHP_BINARY).' -d opcache.enable_cli=0 '.escapeshellarg($script).' '.escapeshellarg($work)
            .' '.escapeshellarg(base64_encode((string)json_encode($case)));
        $out = (string)shell_exec($cmd.' 2>&1');
        $this->deleteTree($work);
        $data = json_decode($out, true);
        $this->assertIsArray($data, 'The probe did not return JSON: '.$out);
        $this->assertSame('', $data['error'], 'The probe failed');
        return $data['data'];
    }

    # Remove the scratch tree of one scenario
    private function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $file) {
            if (is_dir($dir.'/'.$file)) $this->deleteTree($dir.'/'.$file);
            else unlink($dir.'/'.$file);
        }
        rmdir($dir);
    }

    # A directory of 120 files and two folders: f001 the largest and the oldest, every tenth a picture, each a week old or more but the last
    private static function getTree(): array
    {
        $files = [];
        for ($i = 1; $i <= 120; $i++) $files[sprintf('f%03d.%s', $i, ($i % 10 === 0) ? 'png' : 'txt')] = [200 - $i, 400 - $i];
        $files['f120.png'][1] = 0;
        return ['files' => $files, 'dirs' => ['beta', 'alpha']];
    }

    # The query of one address the shell printed, as the route would read it
    private function getQuery(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $out);
        return $out;
    }

    # A page holds the rows of the panel and no more: the folders lead, the pager counts the whole directory and only the rows of the page are read in full
    #[Test]
    public function aDirectoryOpensByPages(): void
    {
        $data = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box']]);
        $this->assertCount(50, $data['rows'], 'The first page is not the rows of the panel');
        $this->assertSame(['box/alpha', 'box/beta', 'box/f001.txt'], array_slice($data['rows'], 0, 3), 'The page does not start with the folders and the first name');
        $this->assertSame('box/f048.txt', $data['rows'][49]);
        $this->assertSame(['num' => 1, 'pages' => 3], array_intersect_key($data['pager'], ['num' => 0, 'pages' => 0]));
        $meta = array_intersect_key($data['pager']['meta'], ['count' => 0, 'limit' => 0]);
        $this->assertSame(['count' => 122, 'limit' => 50], $meta, 'The pager does not count the whole directory');
        $this->assertSame('slfmbody', $data['pager']['two']['target_id'], 'A page of the pager does not swap the body of the browser');
        $this->assertSame(['go' => '5', 'op' => 'getAdminFileList', 'ctx' => 'uploads', 'dir' => 'box', 'num' => '2'], $this->getQuery($data['pager']['two']['query']));
        $this->assertSame('pager', $data['list']['pager_html'], 'The list is handed no pager');
        $this->assertSame(str_repeat('r', 50), $data['list']['rows_html']);
        $this->assertSame(str_repeat('t', 50), $data['list']['tiles_html'], 'The tiles do not show the rows of the page');
        $this->assertStringContainsString(': 122 ', $data['shell']['info_text'], 'The foot does not count the whole directory');
        $this->assertSame(50, $data['full'], 'A full descriptor was read for an object outside the page');
        $this->assertSame(122, $data['tree'], 'The tree was not handed the list the shell had read');
        $this->assertSame(123, $data['short'], 'The directory was listed a second time');
        $last = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'num' => 3]]);
        $this->assertSame(['box/f099.txt', 'box/f120.png'], [$last['rows'][0], $last['rows'][21]], 'The last page holds other rows than the rest of the directory');
        $this->assertCount(22, $last['rows']);
        $this->assertSame([['nameattr' => 'num', 'valueattr' => 3]], $last['shell']['keep'], 'The form of an operation does not carry the page');
        $this->assertSame('3', $this->getQuery($last['shell']['self_url'])['num'], 'A reload leaves the page');
        $past = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'num' => 99]]);
        $this->assertSame(3, $past['pager']['num'], 'A page past the last one is not the last one');
        $this->assertCount(22, $past['rows']);
    }

    # The rows a page holds follow the choice of the panel: the cookie rows, and "all" while the directory fits the cap of a list
    #[Test]
    public function thePageFollowsTheRowsOfThePanel(): void
    {
        $ten = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box'], 'rows' => '10']);
        $this->assertCount(10, $ten['rows']);
        $this->assertSame(13, $ten['pager']['pages']);
        $all = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box'], 'rows' => 'all']);
        $this->assertCount(122, $all['rows'], 'The choice "all" does not show a directory that fits the cap whole');
        $this->assertSame('', $all['list']['pager_html'], 'A directory on one page draws a pager');
    }

    # A sort orders the whole directory before the page is cut, the folders stay first, and the titles, the pager and the form carry it
    #[Test]
    public function aSortReadsTheWholeDirectory(): void
    {
        $data = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'sort' => 'size', 'num' => 3]]);
        $this->assertSame('box/f022.txt', $data['rows'][0], 'The third page by size is not the rest of the whole order');
        $this->assertSame('box/f001.txt', $data['rows'][21], 'The largest file does not close the ascending order');
        $data = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'sort' => 'size', 'desc' => 1]]);
        $this->assertSame(['box/alpha', 'box/beta', 'box/f001.txt', 'box/f002.txt'], array_slice($data['rows'], 0, 4), 'The folders left the head of a descending order');
        $cols = array_column($data['list']['cols'], null, 'name');
        $this->assertSame(['none', 'none', 'descending', 'none'], array_column($data['list']['cols'], 'state'), 'The titles name another sort than the rows');
        $keys = ['sort' => 0, 'desc' => 0, 'num' => 0];
        $this->assertSame(['sort' => 'size'], array_intersect_key($this->getQuery($cols['_size']['url']), $keys), 'The active title does not turn its order');
        $this->assertSame(['sort' => 'date', 'desc' => '1'], array_intersect_key($this->getQuery($cols['_date']['url']), $keys));
        $this->assertSame(['sort' => 'name'], array_intersect_key($this->getQuery($cols['_name']['url']), $keys));
        $next = array_intersect_key($this->getQuery($data['pager']['two']['query']), $keys);
        $this->assertSame(['sort' => 'size', 'desc' => '1', 'num' => '2'], $next, 'The next page forgets the sort');
        $this->assertSame([['nameattr' => 'sort', 'valueattr' => 'size'], ['nameattr' => 'desc', 'valueattr' => 1]], $data['shell']['keep']);
        $kind = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'sort' => 'kind']]);
        $this->assertSame(['box/f010.png', 'box/f020.png'], array_slice($kind['rows'], 2, 2), 'A sort by type does not gather a type from the whole directory');
        $date = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'sort' => 'date', 'desc' => 1]]);
        $this->assertSame('box/f120.png', $date['rows'][2], 'The newest file of the directory does not lead the order by date');
        $odd = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'sort' => 'realpath', 'desc' => 1]]);
        $this->assertSame('box/f120.png', $odd['rows'][2], 'An unknown sort key was not read as the name');
    }

    # A search and the unused filter choose from the whole directory, and the count, the pager and every address agree with the rows
    #[Test]
    public function aFilterReadsTheWholeDirectory(): void
    {
        $find = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'find' => '.PNG']]);
        $this->assertSame(['box/f010.png', 'box/f120.png'], [$find['rows'][0], $find['rows'][11]], 'The search did not reach the files of the other pages');
        $this->assertCount(12, $find['rows']);
        $this->assertSame(12, $find['pager']['meta']['count'], 'The pager counts more than the search found');
        $this->assertStringContainsString(': 12 ', $find['shell']['info_text']);
        $this->assertSame('.PNG', $this->getQuery($find['shell']['self_url'])['find']);
        $this->assertSame('.PNG', $this->getQuery($find['pager']['two']['query'])['find'], 'The next page forgets the search');
        $this->assertSame([['nameattr' => 'find', 'valueattr' => '.PNG']], $find['shell']['keep']);
        $refs = ['refs' => array_map(static fn(int $i): string => sprintf('f%03d.txt', $i), range(1, 39))];
        $idle = $this->getProbe(self::getTree() + $refs + ['get' => ['dir' => 'box', 'unused' => 1, 'num' => 2]]);
        $this->assertSame(83, $idle['pager']['meta']['count'], 'The filter counts a used file, a folder or a file younger than a day');
        $this->assertSame(['box/f087.txt', 'box/f119.txt'], [$idle['rows'][0], $idle['rows'][32]], 'The second page of the unused files is not the rest of them');
        $this->assertSame(['num' => 2, 'pages' => 2], array_intersect_key($idle['pager'], ['num' => 0, 'pages' => 0]));
        $this->assertSame(['unused' => '1', 'num' => '2'], array_intersect_key($this->getQuery($idle['pager']['two']['query']), ['unused' => 0, 'num' => 0, 'find' => 0]));
        $this->assertTrue($idle['shell']['is_unused']);
        $this->assertStringEndsWith(': 83', $idle['shell']['unused_text']);
        $this->assertArrayNotHasKey('unused', $this->getQuery($idle['shell']['unused_url']), 'The chip of the filter does not lead out of it');
        $this->assertArrayNotHasKey('num', $this->getQuery($idle['shell']['unused_url']), 'Leaving the filter keeps the page of the filtered list');
        $both = $this->getProbe(self::getTree() + $refs + ['get' => ['dir' => 'box', 'unused' => 1, 'find' => 'png', 'sort' => 'size']]);
        $this->assertSame(['box/f110.png', 'box/f010.png'], [$both['rows'][0], $both['rows'][10]], 'Search, filter and sort together do not read one directory');
        $this->assertSame(11, $both['pager']['meta']['count']);
        $none = $this->getProbe(self::getTree() + ['get' => ['dir' => 'box', 'find' => 'no-such-name', 'num' => 4]]);
        $this->assertSame([], $none['rows']);
        $this->assertTrue($none['list']['empty']['is_found'] ?? false, 'A search with no rows does not offer the way back');
    }

    # An operation comes back to the page, the sort, the search and the filter it was started from, and a refused extension says so and leaves the file
    #[Test]
    public function anOperationReturnsToItsPage(): void
    {
        $post = ['op' => 'fmrename', 'file' => 'box/f001.txt', 'back' => 'box', 'unused' => 1, 'find' => 'f0', 'sort' => 'size', 'desc' => 1, 'num' => 3];
        $data = $this->getProbe(self::getTree() + ['post' => $post + ['arg' => 'renamed.md']]);
        $this->assertFalse($data['warn'], 'A rename into an extension the folder takes was refused: '.$data['text']);
        $this->assertSame('admin.php?name=uploads&dir=box&unused=1&find=f0&sort=size&desc=1&num=3', $data['url']);
        $this->assertContains('renamed.md', $data['left']);
        $data = $this->getProbe(self::getTree() + ['post' => $post + ['arg' => 'f001.php']]);
        $this->assertTrue($data['warn'], 'A rename into .php was taken');
        $this->assertSame('_error_file', $data['text'], 'A refused extension is answered with another message');
        $this->assertSame('type', $data['log']['result'], 'The journal does not name the refused extension');
        $this->assertContains('f001.txt', $data['left'], 'The refused rename took the file from its name');
        $this->assertNotContains('f001.php', $data['left']);
        foreach (['fmcopy' => 'box/copy.php', 'fmmove' => 'box/alpha/moved.phtml'] as $op => $arg) {
            $data = $this->getProbe(self::getTree() + ['post' => ['op' => $op, 'file' => 'box/f001.txt', 'arg' => $arg, 'back' => 'box']]);
            $this->assertSame(['_error_file', true, 'admin.php?name=uploads&dir=box'], [$data['text'], $data['warn'], $data['url']], $op.' under a new extension was taken');
        }
        $data = $this->getProbe(self::getTree() + ['post' => $post + ['arg' => 'renamed.md'], 'token' => false]);
        $this->assertSame('_tokenmiss', $data['text']);
        $this->assertContains('f001.txt', $data['left'], 'A post without its token renamed the file');
    }
}
