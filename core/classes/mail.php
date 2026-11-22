<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('FUNC_FILE')) die('Illegal file access');

# Outgoing mail service: the queue every message is stored in, the drain that delivers it, sender identity, MIME header assembly, encoding, address validation and the error channel
class Mail {

    public const CHARSET = 'UTF-8';
    public const CRLF = "\r\n";
    private const ERRLEN = 255;
    private const MAXLINE = 100;
    private const MAXWAIT = 86400;
    private const KINDLEN = 20;
    private const FROMLEN = 100;
    private const MAILLEN = 255;
    private const SUBJLEN = 255;
    private const PRUNENUM = 1000;
    private const DEADCAP = 255;
    private const BOUNCELEN = 1048576;
    private const BOUNCENUM = 50;
    private const RATEKEY = 'mailrate';
    private const DEADCODE = ['5.1.1', '5.1.2', '5.1.10', '5.2.1'];

    private ?Database $db;
    private array $conf;
    private array $rule;
    private string $site;
    private string $admin;
    private string $home;
    private string $bounce;
    private string $dest = '';
    private string $bound;
    private int $wait;
    private string $error = '';
    private bool $fback = false;
    private bool $ftry = false;
    private mixed $sock = null;
    private mixed $pop = null;
    private string $warn = '';
    private string $phase = '';
    private string $code = '';
    private string $unsub = '';
    private string $repl = '';
    private string $mask = '';
    private string $lock = '';
    private array $refs = [];
    private array $camp = [];
    private array $dns = [];
    private int $rsec = 0;
    private int $rnum = 0;

    # Build the service from the site config; the MIME boundary starts with "=_", which no base64 line can contain, so one boundary serves every message
    public function __construct(?Database $db, array $conf) {
        $this->db = $db;
        $this->conf = is_array($conf['mail'] ?? null) ? $conf['mail'] : [];
        $this->rule = is_array($conf['newsletter'] ?? null) ? $conf['newsletter'] : [];
        $this->site = $conf['sitename'] ?? '';
        $this->admin = $conf['adminmail'] ?? '';
        $this->home = $conf['homeurl'] ?? '';
        $this->bounce = $this->filterAddress($this->conf['bounce'] ?? '');
        $this->bound = '=_'.bin2hex(random_bytes(12));
        $job = $conf['scheduler']['jobs']['maildrain'] ?? [];
        $this->wait = max(60, intval(is_array($job) ? ($job['lock_timeout'] ?? 0) : 0) ?: 900);
    }

    # Close an open relay or mailbox session when the service goes away, because a request or a drain run may end while a connection is still held
    public function __destruct() {
        $this->deleteSmtpLink();
        $this->deletePopLink();
    }

    # Store one message as a queue row, answering queued and not delivered; every value is bounded by its column, as strict SQL mode refuses an oversized write whole
    public function addQueue(array $mesg): bool {
        $kind = substr($this->filterHeader($mesg['kind'] ?? ''), 0, self::KINDLEN);
        $rcpt = $this->filterAddress($mesg['email'] ?? '');
        if ($rcpt === '' || strlen($rcpt) > self::MAILLEN) return $this->setError('rejected recipient address', ['kind' => $kind]);
        $smail = $this->filterAddress($mesg['sender'] ?? '');
        if ($this->getSender($smail) === '' || strlen($smail) > self::FROMLEN) return $this->setError('rejected sender address', ['kind' => $kind]);
        $subj = $this->filterHeader($mesg['title'] ?? '');
        if (mb_strlen($subj) > self::SUBJLEN) return $this->setError('rejected subject, longer than '.self::SUBJLEN.' characters', ['kind' => $kind]);
        if (!$this->db instanceof Database) return $this->setError('the queue is unreachable, there is no database connection', ['kind' => $kind]);
        $ref = max(0, intval($mesg['ref'] ?? 0));
        $body = ($ref > 0) ? '' : (string)($mesg['body'] ?? '');
        if ($ref === 0 && !empty($mesg['client'])) $body .= $this->getClientBlock();
        $sql = 'INSERT INTO '.PREFIX_DB.'_mail (kind, sender, email, title, body, ref, prio, camp, hold, time, ntime)'
            .' VALUES (:kind, :from, :mail, :subj, :body, :ref, :prio, :camp, :hold, NOW(), UNIX_TIMESTAMP())';
        $pars = ['kind' => $kind, 'from' => $smail, 'mail' => $rcpt, 'subj' => $subj, 'body' => $body, 'ref' => $ref, 'prio' => (intval($mesg['prio'] ?? 0) ?: 3)];
        $pars += ['camp' => empty($mesg['camp']) ? 0 : 2, 'hold' => empty($mesg['hold']) ? 0 : 1];
        if (!$this->db->getSqlQuery($sql, $pars)) return $this->setError('the message could not be stored in the queue', ['kind' => $kind, 'mail' => $this->getMaskedMail($rcpt)]);
        return true;
    }

    # Claim one batch of due rows under a fresh lock id in one conditional UPDATE; the predicate is what the claim index leads with, a marker column in it adds a filesort
    public function getBatch(int $num): array {
        if (!$this->db instanceof Database || $num < 1) return [];
        $this->deleteClaim();
        $this->lock = bin2hex(random_bytes(16));
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET locked = UNIX_TIMESTAMP(), lockid = :lock, ntime = UNIX_TIMESTAMP() + :wait'
            .' WHERE hold = 0 AND status = 0 AND ntime <= UNIX_TIMESTAMP() ORDER BY prio ASC, ntime ASC, id ASC LIMIT '.intval($num);
        if (!$this->db->getSqlQuery($sql, ['lock' => $this->lock, 'wait' => $this->wait]) || intval($this->db->getSqlAffected()) < 1) return [];
        $sql = 'SELECT id, kind, sender, email, title, body, ref, prio, tries, camp FROM '.PREFIX_DB.'_mail WHERE lockid = :lock ORDER BY prio ASC, id ASC';
        return $this->db->getSqlRows($this->db->getSqlQuery($sql, ['lock' => $this->lock])) ?: [];
    }

    # Record what one attempt answered; a sent mail of the kinds that carry a password keeps no body, and every value is cut here, as the write of a failure must never fail itself
    public function setResult(int $id, bool $sent, string $mesg = '', bool $hard = false): bool {
        if (!$this->db instanceof Database || $id < 1) return false;
        if ($sent) {
            $sql = 'UPDATE '.PREFIX_DB.'_mail SET status = 1, tries = tries + 1, locked = 0, lockid = \'\', phase = \'\', code = \'\', error = \'\','
                .' body = IF(kind IN (\'account\', \'admins\'), \'\', body) WHERE id = :id';
            return (bool)$this->db->getSqlQuery($sql, ['id' => $id]);
        }
        $row = $this->db->getSqlRow($this->db->getSqlQuery('SELECT tries FROM '.PREFIX_DB.'_mail WHERE id = :id', ['id' => $id]));
        $try = intval($row['tries'] ?? 0) + 1;
        $cap = max(1, intval($this->conf['tries'] ?? 0) ?: 5);
        $back = max(1, intval($this->conf['backoff'] ?? 0) ?: 300);
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET status = :stat, tries = tries + 1, ntime = UNIX_TIMESTAMP() + :wait, locked = 0, lockid = \'\','
            .' phase = :phase, code = :code, error = :err WHERE id = :id';
        $pars = [
            'stat' => ($hard || $try >= $cap) ? 2 : 0,
            'wait' => min(self::MAXWAIT, $back * (2 ** min($try - 1, 10))),
            'phase' => mb_substr($this->phase, 0, 10),
            'code' => mb_substr($this->code, 0, 20),
            'err' => mb_substr($this->filterHeader($mesg), 0, self::ERRLEN),
            'id' => $id,
        ];
        return (bool)$this->db->getSqlQuery($sql, $pars);
    }

    # Drain the queue within a time budget rather than a count, because under pseudo-cron the run executes inside a web request and has to end before it is killed
    public function updateQueue(): array {
        $out = ['sent' => 0, 'fail' => 0, 'kept' => 0, 'left' => 0, 'stop' => 'empty'];
        if (!$this->db instanceof Database) {
            $this->setError('the queue is unreachable, there is no database connection');
            $out['stop'] = 'database';
            return $out;
        }
        $cli = PHP_SAPI === 'cli';
        if ($cli && function_exists('set_time_limit')) set_time_limit(0);
        $tend = microtime(true) + $this->getBudget($cli);
        $num = (max(1, intval($this->conf['batch'] ?? 0) ?: 25)) * ($cli ? 10 : 1);
        $this->getRateWindow();
        while (true) {
            if (microtime(true) >= $tend) {
                $out['stop'] = 'time';
                break;
            }
            $rows = $this->getBatch($num);
            if (!$rows) break;
            $this->refs = [];
            foreach ($rows as $row) {
                if (microtime(true) >= $tend) {
                    $out['stop'] = 'time';
                    break 2;
                }
                if (!$this->checkRate()) {
                    $out['stop'] = 'rate';
                    break 2;
                }
                $this->rnum++;
                $done = $this->setQueueSend($row);
                if ($done === 'stop') {
                    $out['stop'] = 'transport';
                    break 2;
                }
                if ($done === 'sent') $out['sent']++;
                else $out['fail']++;
            }
            $this->setRateWindow();
        }
        $this->deleteLock();
        $this->setRateWindow();
        $this->updateCampState();
        $out['kept'] = $this->deleteQueue();
        $out['left'] = $this->getPending();
        return $out;
    }

    # Prune accepted rows past their retention window, mailings sooner than transactional mail; a failed row is never pruned, as the admin view exists to show it
    public function deleteQueue(): int {
        if (!$this->db instanceof Database) return 0;
        $keep = max(1, intval($this->conf['keep'] ?? 0) ?: 30);
        $bulk = max(1, intval($this->conf['keepbulk'] ?? 0) ?: 3);
        $num = 0;
        $sql = 'DELETE FROM '.PREFIX_DB.'_mail WHERE status = 1 AND kind = \'newsletter\' AND time < DATE_SUB(NOW(), INTERVAL :days DAY) LIMIT '.self::PRUNENUM;
        if ($this->db->getSqlQuery($sql, ['days' => $bulk])) $num += intval($this->db->getSqlAffected());
        $sql = 'DELETE FROM '.PREFIX_DB.'_mail WHERE status = 1 AND kind <> \'newsletter\' AND time < DATE_SUB(NOW(), INTERVAL :days DAY) LIMIT '.self::PRUNENUM;
        if ($this->db->getSqlQuery($sql, ['days' => $keep])) $num += intval($this->db->getSqlAffected());
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET body = \'\' WHERE status = 2 AND kind IN (\'account\', \'admins\') AND body <> \'\''
            .' AND time < DATE_SUB(NOW(), INTERVAL :days DAY) LIMIT '.self::PRUNENUM;
        $this->db->getSqlQuery($sql, ['days' => $keep]);
        return $num;
    }

    # Deliver one claimed row and record the result; phase, code and unsubscribe link are cleared first, so no row is recorded or sent with what the previous row left
    private function setQueueSend(array $row): string {
        $id = intval($row['id']);
        $body = (string)$row['body'];
        $ref = intval($row['ref']);
        $this->phase = '';
        $this->code = '';
        $this->unsub = '';
        if ($ref > 0) {
            $text = $this->getRefBody((string)$row['kind'], $ref);
            if ($text === null) {
                $this->setResult($id, false, 'the shared body this message refers to no longer exists', true);
                $this->setCampResult($row, false, 'message');
                return 'fail';
            }
            $this->unsub = $this->getUnsubUrl((string)$row['email']);
            $body = $text.$this->getUnsubBlock();
        }
        $sent = $this->setDelivery((string)$row['email'], (string)$row['sender'], (string)$row['title'], $body);
        if ($sent) {
            $this->setResult($id, true);
            $this->setCampResult($row, true, '');
            return 'sent';
        }
        $scope = $this->getFailScope();
        if ($scope === 'transport') {
            Logger::addSite('error', 'Mail: the run was stopped, the transport refused before any message was accepted', ['phase' => $this->phase, 'code' => $this->code]);
            return 'stop';
        }
        $this->setResult($id, false, $this->error, $scope !== 'temp');
        if ($scope === 'rcpt') $this->addDeadMail((string)$row['email'], $this->error);
        if ($scope === 'campaign' && (string)$row['kind'] === 'newsletter') $this->setCampAbort(intval($row['ref']), 'the relay refused the sender of this mailing');
        $this->setCampResult($row, false, $scope);
        return 'fail';
    }

    # Classify one refusal by the step it happened at; a refusal without a code is temporary, because nothing answered and so nothing was decided
    private function getFailScope(): string {
        if ($this->code === '' || $this->code[0] !== '5') return 'temp';
        return match ($this->phase) {
            'connect', 'ehlo', 'tls', 'auth' => 'transport',
            'from' => 'campaign',
            'rcpt' => 'rcpt',
            default => 'message',
        };
    }

    # Record one campaign result against its mailing; the counters are written per result, because retention later removes the rows they could be recounted from
    private function setCampResult(array $row, bool $sent, string $scope): void {
        if ((string)$row['kind'] !== 'newsletter') return;
        $ref = intval($row['ref']);
        if ($ref < 1) return;
        $dead = ($scope !== '' && $scope !== 'temp');
        $this->camp[$ref] = true;
        if ($sent) $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET send = send + 1 WHERE id = :id', ['id' => $ref]);
        elseif ($dead) $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET fails = fails + 1 WHERE id = :id', ['id' => $ref]);
        if ($scope === 'rcpt') $this->checkCampBreak($ref);
    }

    # Stop a mailing whose recent recipient verdicts cross the abort rate, read only once a full window of its results exists
    private function checkCampBreak(int $ref): void {
        $win = max(1, intval($this->rule['breakwin'] ?? 0) ?: 100);
        $bad = max(1, min(100, intval($this->rule['abort'] ?? 0) ?: 10));
        $sql = 'SELECT status, phase FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND ref = :id AND status IN (1, 2)'
            .' AND time >= (SELECT time FROM '.PREFIX_DB.'_newsletter WHERE id = :cid) ORDER BY id DESC LIMIT '.$win;
        $rows = $this->db->getSqlRows($this->db->getSqlQuery($sql, ['id' => $ref, 'cid' => $ref])) ?: [];
        if (count($rows) < $win) return;
        $num = 0;
        foreach ($rows as $one) {
            if (intval($one['status']) === 2 && (string)$one['phase'] === 'rcpt') $num++;
        }
        if (($num * 100 / $win) < $bad) return;
        $this->setCampAbort($ref, 'the hard failure rate of this mailing crossed the configured limit');
    }

    # Hold back everything a mailing has not sent yet, the sample included, and say why; the rows stay held and only a release decides what runs again
    public function setCampAbort(int $ref, string $mesg): bool {
        if ($ref < 1 || !$this->db instanceof Database) return false;
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET hold = 1 WHERE kind = \'newsletter\' AND ref = :id AND camp > 0 AND status = 0';
        $this->db->getSqlQuery($sql, ['id' => $ref]);
        $sql = 'UPDATE '.PREFIX_DB.'_newsletter SET status = 7, note = :note WHERE id = :id AND status IN (1, 3, 4, 5)';
        $this->db->getSqlQuery($sql, ['note' => mb_substr($mesg, 0, self::ERRLEN), 'id' => $ref]);
        Logger::addSite('warning', 'Mail: '.$mesg, ['kind' => 'newsletter', 'ref' => $ref]);
        return true;
    }

    # Release the audience a held or aborted mailing still holds; a release that frees nothing finishes the mailing, as suppression can leave nothing beyond the sample
    public function setCampFree(int $ref): bool {
        if ($ref < 1 || !$this->db instanceof Database) return false;
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET hold = 0, ntime = UNIX_TIMESTAMP() WHERE kind = \'newsletter\' AND ref = :id AND camp = 2 AND status = 0';
        $this->db->getSqlQuery($sql, ['id' => $ref]);
        $sql = ($this->getCampLeft($ref) > 0)
            ? 'UPDATE '.PREFIX_DB.'_newsletter SET status = 5, note = \'\' WHERE id = :id AND status IN (4, 7)'
            : 'UPDATE '.PREFIX_DB.'_newsletter SET status = 6, note = \'\', endtime = NOW() WHERE id = :id AND status IN (4, 7)';
        return (bool)$this->db->getSqlQuery($sql, ['id' => $ref]);
    }

    # Close the expansion of one mailing with a sample or the whole audience, decided on the frozen audience size, so a restart takes the branch it started on
    public function setCampReady(int $ref, int $size): int {
        if ($ref < 1 || !$this->db instanceof Database) return 0;
        $num = max(0, intval($this->rule['canary'] ?? 0));
        $min = max(0, intval($this->rule['canarymin'] ?? 0));
        $stat = ($num > 0 && $size > 0 && $size >= $min) ? 3 : 5;
        $own = $this->db->setSqlBegin();
        if ($stat === 3) $this->setCampSample($ref, $num);
        else $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_mail SET hold = 0 WHERE kind = \'newsletter\' AND ref = :id AND status = 0', ['id' => $ref]);
        $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET status = :stat WHERE id = :id', ['stat' => $stat, 'id' => $ref]);
        if ($own) $this->db->setSqlCommit();
        return $stat;
    }

    # Draw the sample one address per recipient domain first and top it up at random, so the first results measure the list and not one provider
    private function setCampSample(int $ref, int $num): void {
        $sql = 'SELECT MIN(id) AS id FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND ref = :id AND status = 0'
            .' GROUP BY SUBSTRING_INDEX(email, \'@\', -1) ORDER BY RAND() LIMIT '.$num;
        $rows = $this->db->getSqlRows($this->db->getSqlQuery($sql, ['id' => $ref])) ?: [];
        $list = [];
        foreach ($rows as $one) $list[] = intval($one['id']);
        if (count($list) < $num) {
            $skip = $list ? ' AND id NOT IN ('.implode(', ', $list).')' : '';
            $sql = 'SELECT id FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND ref = :id AND status = 0'.$skip.' ORDER BY RAND() LIMIT '.($num - count($list));
            foreach ($this->db->getSqlRows($this->db->getSqlQuery($sql, ['id' => $ref])) ?: [] as $one) $list[] = intval($one['id']);
        }
        if (!$list) return;
        $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_mail SET camp = 1, hold = 0 WHERE id IN ('.implode(', ', $list).')');
    }

    # Count what a mailing still holds in the queue, which is what refuses to delete a campaign whose rows would then refer to a body that is gone
    public function getCampLeft(int $ref): int {
        if ($ref < 1 || !$this->db instanceof Database) return 0;
        $sql = 'SELECT COUNT(id) AS num FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND ref = :id AND status = 0';
        $row = $this->db->getSqlRow($this->db->getSqlQuery($sql, ['id' => $ref]));
        return intval($row['num'] ?? 0);
    }

    # Move every campaign this run touched to the state its rows describe; a finished sample parks for an operator and never releases the rest by itself
    private function updateCampState(): void {
        foreach (array_keys($this->camp) as $ref) {
            $sql = 'SELECT SUM(camp = 1 AND status = 0) AS wait, SUM(status = 0) AS live FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND ref = :id';
            $row = $this->db->getSqlRow($this->db->getSqlQuery($sql, ['id' => $ref]));
            if (!$row) continue;
            if (intval($row['wait'] ?? 0) === 0) {
                $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET status = 4 WHERE id = :id AND status = 3', ['id' => $ref]);
            }
            if (intval($row['live'] ?? 0) === 0) {
                $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET status = 6, endtime = NOW() WHERE id = :id AND status = 5', ['id' => $ref]);
            }
        }
        $this->camp = [];
    }

    # Report whether one address may enter a bulk audience; a check that cannot answer, an unreachable resolver or a missing extension, means send it
    public function checkAddress(string $mail): bool {
        if ($this->filterAddress($mail) === '') return false;
        if ($this->checkDeadMail($mail)) return false;
        return $this->checkMailDomain($mail);
    }

    # Produce the form the unique key of the registry stores: the domain lowered and in ASCII, the local part as it came, because its case is significant by RFC
    private function filterDeadMail(string $mail): string {
        $mail = trim($mail);
        if ($mail === '' || preg_match('/[\x00-\x1F\x7F]/', $mail)) return '';
        $cut = strrpos($mail, '@');
        if ($cut === false || $cut < 1 || $cut === strlen($mail) - 1) return '';
        $user = substr($mail, 0, $cut);
        $host = mb_strtolower(substr($mail, $cut + 1), self::CHARSET);
        if (preg_match('/[^\x20-\x7E]/', $host)) {
            if (!function_exists('idn_to_ascii')) return '';
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (!is_string($host) || $host === '') return '';
        }
        $mail = $user.'@'.$host;
        return (strlen($mail) > self::MAILLEN) ? '' : $mail;
    }

    # Report whether an address left bulk audiences: at once on a code that names the mailbox itself, else at the configured count; transactional mail never asks
    private function checkDeadMail(string $mail): bool {
        $mail = $this->filterDeadMail($mail);
        if ($mail === '' || !$this->db instanceof Database) return false;
        $cap = max(1, intval($this->rule['bouncemax'] ?? 0) ?: 2);
        $row = $this->db->getSqlRow($this->db->getSqlQuery('SELECT fails, code FROM '.PREFIX_DB.'_maildead WHERE email = :mail', ['mail' => $mail]));
        return $row && (intval($row['fails'] ?? 0) >= $cap || in_array((string)($row['code'] ?? ''), self::DEADCODE, true));
    }

    # Count one permanent recipient verdict against its address; every placeholder is named once, because native prepares refuse a repeated name and the write fails
    private function addDeadMail(string $mail, string $note = ''): void {
        $mail = $this->filterDeadMail($mail);
        if ($mail === '' || !$this->db instanceof Database) return;
        $phase = mb_substr($this->phase, 0, 10);
        $code = mb_substr($this->code, 0, 20);
        $note = mb_substr($this->filterHeader($note), 0, self::ERRLEN);
        $sql = 'INSERT INTO '.PREFIX_DB.'_maildead (email, fails, phase, code, note, time) VALUES (:mail, 1, :phase, :code, :note, NOW())'
            .' ON DUPLICATE KEY UPDATE fails = LEAST('.self::DEADCAP.', fails + 1), phase = :uphase, code = :ucode, note = :unote, time = NOW()';
        $this->db->getSqlQuery($sql, ['mail' => $mail, 'phase' => $phase, 'code' => $code, 'note' => $note, 'uphase' => $phase, 'ucode' => $code, 'unote' => $note]);
    }

    # Ask whether the domain of an address accepts mail, caching only a verdict the resolver gave; a failed lookup accepts and stores nothing
    private function checkMailDomain(string $mail): bool {
        if (empty($this->conf['verify']) || !function_exists('dns_get_record')) return true;
        $cut = strrpos($mail, '@');
        if ($cut === false) return true;
        $host = mb_strtolower(trim(substr($mail, $cut + 1)), self::CHARSET);
        if ($host === '' || !preg_match('/^[a-z0-9.\-]+$/', $host)) return true;
        if (isset($this->dns[$host])) return $this->dns[$host];
        $file = $this->getDnsFile($host);
        $ttl = max(60, intval($this->conf['dnsttl'] ?? 0) ?: 604800);
        if ($file !== '' && Cache::isFresh($file, $ttl)) {
            $live = trim(Cache::getBody($file)) !== '0';
            return $this->dns[$host] = $live;
        }
        $rows = $this->getDnsRecords($host, DNS_MX);
        if ($rows === []) $rows = $this->getDnsRecords($host, DNS_A);
        if ($rows === null) return $this->dns[$host] = true;
        $live = $rows !== [];
        if ($file !== '') Cache::setBody($file, $live ? '1' : '0');
        return $this->dns[$host] = $live;
    }

    # Return the records of one type, null when the lookup failed; seam, and dns_get_record() because checkdnsrr() answers a failure as it answers a name without records
    protected function getDnsRecords(string $host, int $type): ?array {
        set_error_handler(static fn(): bool => true);
        try {
            $rows = dns_get_record($host, $type);
        } finally {
            restore_error_handler();
        }
        return is_array($rows) ? $rows : null;
    }

    # Locate the cache entry one domain verdict is stored in, or report that this installation has no cache to store it in
    private function getDnsFile(string $host): string {
        if (!class_exists('Cache') || !defined('CACHE_DIR')) return '';
        return Cache::getFile(['maildns', $host], 'json');
    }

    # Resolve the shared body of a bulk message once per batch, framed by the site mail template like every other letter; the queue rows carry only the reference to it
    private function getRefBody(string $kind, int $ref): ?string {
        global $prs;
        if (isset($this->refs[$ref])) return $this->refs[$ref];
        if ($kind !== 'newsletter') return null;
        $row = $this->db->getSqlRow($this->db->getSqlQuery('SELECT body FROM '.PREFIX_DB.'_newsletter WHERE id = :id', ['id' => $ref]));
        if (!$row) return null;
        $body = (string)$row['body'];
        $this->refs[$ref] = getMailFrame(($prs instanceof Parser) ? $prs->filterContent($body, true, 'all', 0, '', [], true) : $body);
        return $this->refs[$ref];
    }

    # Release the claims of a run that died before it recorded a result, so its rows become claimable again once the lock window of the drain job has passed
    private function deleteClaim(): void {
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET locked = 0, lockid = \'\' WHERE status = 0 AND locked > 0 AND locked < UNIX_TIMESTAMP() - :wait';
        $this->db->getSqlQuery($sql, ['wait' => $this->wait]);
    }

    # Give the rows this run still holds back to the queue, due at once rather than after the lock window the claim moved them behind
    private function deleteLock(): void {
        if ($this->lock === '') return;
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET locked = 0, lockid = \'\', ntime = UNIX_TIMESTAMP() WHERE lockid = :lock AND status = 0';
        $this->db->getSqlQuery($sql, ['lock' => $this->lock]);
        $this->lock = '';
    }

    # Count what is still waiting, as a drain reports it; $age counts only rows waiting longer, how the cockpit tells a stalled queue from a busy one
    public function getPending(int $age = 0): int {
        if (!$this->db instanceof Database) return 0;
        $sql = 'SELECT COUNT(id) AS num FROM '.PREFIX_DB.'_mail WHERE status = 0 AND hold = 0'.(($age > 0) ? ' AND time < NOW() - INTERVAL :age SECOND' : '');
        $row = $this->db->getSqlRow($this->db->getSqlQuery($sql, ($age > 0) ? ['age' => $age] : []));
        return intval($row['num'] ?? 0);
    }

    # Size the run against the context it was started in: a CLI run may use the lock window of its job, a run inside a web request only part of what the request itself has
    private function getBudget(bool $cli): int {
        if ($cli) return max(60, $this->wait - 60);
        $max = intval(ini_get('max_execution_time'));
        return ($max > 0) ? max(10, intval($max * 0.6)) : 120;
    }

    # Read the rate window the runs share from a state of its own: the end of a scheduler run keeps only the contract fields in the state of the job maildrain
    private function getRateWindow(): void {
        $state = function_exists('getSchedulerState') ? getSchedulerState(self::RATEKEY) : [];
        $this->rsec = intval($state['rate_start'] ?? 0);
        $this->rnum = intval($state['rate_count'] ?? 0);
    }

    # Persist the window this run leaves behind, which is what the next run resumes instead of opening a window of its own and doubling the cap
    private function setRateWindow(): void {
        if (function_exists('setSchedulerState')) setSchedulerState(self::RATEKEY, ['rate_start' => $this->rsec, 'rate_count' => $this->rnum]);
    }

    # Report whether one more message may leave inside the current minute, opening a fresh window when the last one has expired; a spent window stops the run rather than slowing it
    private function checkRate(): bool {
        $time = time();
        if ($time - $this->rsec >= 60) {
            $this->rsec = $time;
            $this->rnum = 0;
        }
        $cap = max(0, intval($this->conf['rate'] ?? 0));
        return $cap < 1 || $this->rnum < $cap;
    }

    # Count what the queue holds; held rows apart from pending ones, because a campaign waiting for an operator is not a queue waiting for a drain
    public function getStats(): array {
        $out = ['pend' => 0, 'sent' => 0, 'fail' => 0, 'hold' => 0];
        if (!$this->db instanceof Database) return $out;
        $sql = 'SELECT SUM(status = 0 AND hold = 0) AS pend, SUM(status = 1) AS sent, SUM(status = 2) AS fail, SUM(status = 0 AND hold = 1) AS hold FROM '.PREFIX_DB.'_mail';
        $row = $this->db->getSqlRow($this->db->getSqlQuery($sql));
        if (!$row) return $out;
        foreach ($out as $key => $num) $out[$key] = intval($row[$key] ?? 0);
        return $out;
    }

    # Read one page of the queue for the panel by kind and status; one predicate builds the page and the count, so list, pager and filter describe one set
    public function getList(array $filt): array {
        $out = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'limit' => 20, 'upto' => 0];
        if (!$this->db instanceof Database) return $out;
        [, $where, $pars] = $this->getQueueScope($filt);
        $row = $this->db->getSqlRow($this->db->getSqlQuery('SELECT COUNT(id) AS num, MAX(id) AS top FROM '.PREFIX_DB.'_mail'.$where, $pars));
        $out['total'] = intval($row['num'] ?? 0);
        $out['upto'] = intval($row['top'] ?? 0);
        $out['limit'] = $lim = getListLimit($out['total']);
        $out['pages'] = max(1, (int)ceil($out['total'] / $lim));
        $out['page'] = max(1, min($out['pages'], intval($filt['page'] ?? 1)));
        $sql = 'SELECT id, kind, email, title, ref, prio, tries, status, hold, camp, phase, code, error, time, ntime FROM '.PREFIX_DB.'_mail'.$where
            .' ORDER BY id DESC LIMIT '.(($out['page'] - 1) * $lim).', '.$lim;
        $out['rows'] = $this->db->getSqlRows($this->db->getSqlQuery($sql, $pars)) ?: [];
        return $out;
    }

    # The table, condition and values of the queue list by kind and status, which its count and a sweep of the panel read as well
    public function getQueueScope(array $filt): array {
        $kind = substr($this->filterHeader((string)($filt['kind'] ?? '')), 0, self::KINDLEN);
        $stat = (string)($filt['status'] ?? '');
        $cond = [];
        $pars = [];
        if ($kind !== '') {
            $cond[] = 'kind = :kind';
            $pars['kind'] = $kind;
        }
        if ($stat !== '') {
            $cond[] = 'status = :stat';
            $pars['stat'] = max(0, min(2, intval($stat)));
        }
        return [PREFIX_DB.'_mail', $cond ? ' WHERE '.implode(' AND ', $cond) : '', $pars];
    }

    # Make named rows due again, which is what an operator asks for after fixing whatever refused them; the attempt count starts over because the reason it stopped is gone
    public function setQueueRetry(array $list): int {
        $list = $this->getIdList($list);
        if ($list === '' || !$this->db instanceof Database) return 0;
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET status = 0, tries = 0, ntime = UNIX_TIMESTAMP(), locked = 0, lockid = \'\', phase = \'\', code = \'\', error = \'\''
            .' WHERE status = 2 AND (body <> \'\' OR ref > 0) AND id IN ('.$list.')';
        if (!$this->db->getSqlQuery($sql)) return 0;
        return intval($this->db->getSqlAffected());
    }

    # Remove named rows from the queue, which is the only way anything leaves it other than by being delivered or pruned
    public function deleteQueueRows(array $list): int {
        $list = $this->getIdList($list);
        if ($list === '' || !$this->db instanceof Database) return 0;
        if (!$this->db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_mail WHERE id IN ('.$list.')')) return 0;
        return intval($this->db->getSqlAffected());
    }

    # List the addresses the registry holds with the account of each, newest verdict first; accounts come by their own index, which ignores the case the registry keeps
    public function getDeadList(array $filt): array {
        $out = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'limit' => 20, 'upto' => 0];
        if (!$this->db instanceof Database) return $out;
        [, $where, $pars] = $this->getDeadScope($filt);
        $row = $this->db->getSqlRow($this->db->getSqlQuery('SELECT COUNT(id) AS num, MAX(id) AS top FROM '.PREFIX_DB.'_maildead'.$where, $pars));
        $out['total'] = intval($row['num'] ?? 0);
        $out['upto'] = intval($row['top'] ?? 0);
        $out['limit'] = $lim = getListLimit($out['total']);
        $out['pages'] = max(1, (int)ceil($out['total'] / $lim));
        $out['page'] = max(1, min($out['pages'], intval($filt['page'] ?? 1)));
        $sql = 'SELECT id, email, fails, phase, code, note, time FROM '.PREFIX_DB.'_maildead'.$where.' ORDER BY time DESC, id DESC LIMIT '.(($out['page'] - 1) * $lim).', '.$lim;
        $out['rows'] = $this->db->getSqlRows($this->db->getSqlQuery($sql, $pars)) ?: [];
        $keys = [];
        foreach ($out['rows'] as $i => $row) $keys['e'.$i] = (string)$row['email'];
        $names = [];
        $sql = 'SELECT email, name FROM '.PREFIX_DB.'_users WHERE email IN (:'.implode(', :', array_keys($keys)).')';
        $found = $keys ? ($this->db->getSqlRows($this->db->getSqlQuery($sql, $keys)) ?: []) : [];
        foreach ($found as $one) $names[mb_strtolower((string)$one['email'], self::CHARSET)] = $one['name'];
        foreach ($out['rows'] as $i => $row) $out['rows'][$i]['uname'] = (string)($names[mb_strtolower((string)$row['email'], self::CHARSET)] ?? '');
        return $out;
    }

    # The SQL of an address column in the form filterDeadMail() stores, so a join meets the unique key of the registry; a Unicode domain misses its ASCII form
    public static function getDeadForm(string $col): string {
        $host = 'SUBSTRING_INDEX('.$col.', \'@\', -1)';
        return 'CONCAT(LEFT('.$col.', CHAR_LENGTH('.$col.') - CHAR_LENGTH('.$host.')), LOWER('.$host.'))';
    }

    # The dead addresses by phase, by an account holding the address and by a part of it; the column compares bytes and keeps the local case, so a search lowers both sides
    public function getDeadScope(array $filt): array {
        $phase = mb_substr(trim((string)($filt['phase'] ?? '')), 0, 10, self::CHARSET);
        $find = mb_strtolower(trim((string)($filt['chng'] ?? '')), self::CHARSET);
        $user = $filt['user'] ?? '';
        $owns = 'SELECT o.id FROM '.PREFIX_DB.'_users AS u JOIN '.PREFIX_DB.'_maildead AS o ON o.email = '.self::getDeadForm('u.email');
        $cond = in_array($user, ['some', 'none'], true) ? ['id '.(($user === 'none') ? 'NOT IN' : 'IN').' ('.$owns.')'] : [];
        $pars = [];
        if ($phase !== '') {
            $cond[] = 'phase = :phase';
            $pars['phase'] = $phase;
        }
        if ($find !== '') {
            $cond[] = 'LOWER(email) LIKE :find';
            $pars['find'] = '%'.$find.'%';
        }
        return [PREFIX_DB.'_maildead', $cond ? ' WHERE '.implode(' AND ', $cond) : '', $pars];
    }

    # Forget the verdicts held against named addresses, which is what an operator does once a mailbox is known to work again; the next failure counts from one
    public function deleteDeadMail(array $list): int {
        $list = $this->getIdList($list);
        if ($list === '' || !$this->db instanceof Database) return 0;
        if (!$this->db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_maildead WHERE id IN ('.$list.')')) return 0;
        return intval($this->db->getSqlAffected());
    }

    # Count every permanent failure one delivery report names; only a report quoting a Message-ID signed for that recipient counts, so a forged mail removes nobody
    public function addBounce(string $raw): array {
        $out = ['dead' => [], 'skip' => 0];
        foreach ($this->getBounceDead($raw, $out['skip']) as [$mail, $code, $text]) {
            $this->setBounceDead($mail, $code, $text);
            $out['dead'][] = $mail;
        }
        return $out;
    }

    # Read the believable permanent failures out of one report as address, status and the text of the server, counting into skip every recipient block that does not qualify
    private function getBounceDead(string $raw, int &$skip = 0): array {
        $out = [];
        $raw = str_replace(["\r\n", "\r"], "\n", substr($raw, 0, self::BOUNCELEN));
        $cut = strpos($raw, "\n\n");
        $body = ($cut === false) ? '' : substr($raw, $cut + 2);
        preg_match_all('/^Message-ID:\s*<([0-9a-f]{32})\.([0-9a-f]{16})@[^>\s]+>/mi', $body, $ids, PREG_SET_ORDER);
        foreach (preg_split('/\n[ \t]*\n/', $body) ?: [] as $part) {
            if (!preg_match('/^Final-Recipient:\s*rfc822\s*;\s*<?([^\s<>;]+@[^\s<>;]+)>?/mi', $part, $rcpt)) continue;
            $act = preg_match('/^Action:\s*(\S+)/mi', $part, $mtch) ? strtolower($mtch[1]) : '';
            $code = preg_match('/^Status:\s*(\d\.\d{1,3}\.\d{1,3})/mi', $part, $mtch) ? $mtch[1] : '';
            $text = preg_match('/^Diagnostic-Code:\s*(?:[a-z0-9.\-]+\s*;\s*)?(.+(?:\n[ \t]+.+)*)/mi', $part, $mtch) ? $this->filterHeader($mtch[1]) : '';
            $mail = $this->filterDeadMail($rcpt[1]);
            if ($act === 'failed' && str_starts_with($code, '5.') && $mail !== '' && $this->checkBounceId($ids, $mail)) $out[] = [$mail, $code, $text];
            else $skip++;
        }
        return $out;
    }

    # Write one believed failure into the registry, and turn the last accepted mailing letter of that address into a refusal that moves from the sent to the failed of its campaign
    private function setBounceDead(string $mail, string $code, string $text = ''): void {
        $this->phase = 'dsn';
        $this->code = $code;
        $this->addDeadMail($mail, $text);
        if (!$this->db instanceof Database) return;
        $sql = 'SELECT id, ref FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND status = 1 AND email = :mail ORDER BY id DESC LIMIT 1';
        $row = $this->db->getSqlRow($this->db->getSqlQuery($sql, ['mail' => $mail]));
        if (!$row) return;
        $sql = 'UPDATE '.PREFIX_DB.'_mail SET status = 2, phase = \'dsn\', code = :code, error = :err WHERE id = :id AND status = 1';
        $text = mb_substr(($text !== '') ? $text : 'returned by a delivery report', 0, self::ERRLEN);
        $this->db->getSqlQuery($sql, ['code' => mb_substr($code, 0, 20), 'err' => $text, 'id' => intval($row['id'])]);
        if (intval($this->db->getSqlAffected()) < 1 || intval($row['ref']) < 1) return;
        $this->db->getSqlQuery('UPDATE '.PREFIX_DB.'_newsletter SET send = GREATEST(send, 1) - 1, fails = fails + 1 WHERE id = :id', ['id' => intval($row['ref'])]);
    }

    # Read the bounce mailbox over POP3 and delete what was read; verdicts are written only after QUIT commits the deletions, so a broken session counts nothing
    public function updateBounce(): array {
        $out = ['read' => 0, 'dead' => 0, 'error' => ''];
        if ($this->filterHeader($this->conf['pophost'] ?? '') === '') return $out;
        if (!$this->checkPopLink()) {
            $out['error'] = $this->error;
            return $out;
        }
        $stat = $this->getPopAnswer('STAT');
        $num = preg_match('/^\+OK\s+(\d+)/', $stat, $mtch) ? min(intval($mtch[1]), self::BOUNCENUM) : -1;
        if ($num < 0) $this->setPopFail('the mailbox refused to report its size: '.$stat);
        $list = [];
        for ($i = 1; $i <= $num; $i++) {
            $raw = $this->getPopMessage($i);
            if ($raw === null) break;
            $dead = $this->getBounceDead($raw);
            if (!str_starts_with($this->getPopAnswer('DELE '.$i), '+OK')) break;
            $out['read']++;
            $list = array_merge($list, $dead);
        }
        if (!$this->checkPopQuit()) {
            $out['error'] = $this->error;
            return $out;
        }
        foreach ($list as [$mail, $code, $text]) {
            $this->setBounceDead($mail, $code, $text);
            $out['dead']++;
        }
        return $out;
    }

    # Open the bounce mailbox with the configured encryption and log in; the certificate is verified and the password never enters a failure message
    private function checkPopLink(): bool {
        $this->deletePopLink();
        $host = $this->filterHeader($this->conf['pophost'] ?? '');
        $encr = $this->conf['popsecure'] ?? 'ssl';
        if ($encr !== 'none' && !function_exists('stream_socket_enable_crypto')) return $this->setPopFail('pop3 encryption is unavailable, openssl is missing on this host');
        $port = (int)($this->conf['popport'] ?? 0) ?: (($encr === 'ssl') ? 995 : 110);
        $tout = (int)($this->conf['timeout'] ?? 0) ?: 10;
        $opts = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $this->setWarnCatch();
        $sock = stream_socket_client((($encr === 'ssl') ? 'ssl://' : 'tcp://').$host.':'.$port, $ecod, $etxt, $tout, STREAM_CLIENT_CONNECT, $opts);
        $warn = $this->getWarnText();
        if (!is_resource($sock)) return $this->setPopFail('the mailbox could not be reached: '.($this->filterHeader($etxt ?? '') ?: $warn));
        $this->pop = $sock;
        stream_set_timeout($sock, $tout);
        if (!str_starts_with($line = $this->getPopAnswer(''), '+OK')) return $this->setPopFail('the mailbox did not greet: '.$line);
        if ($encr === 'tls') {
            if (!str_starts_with($line = $this->getPopAnswer('STLS'), '+OK')) return $this->setPopFail('the mailbox refused STLS: '.$line);
            $this->setWarnCatch();
            $done = stream_socket_enable_crypto($this->pop, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $warn = $this->getWarnText();
            if ($done !== true) return $this->setPopFail('the tls handshake with the mailbox failed'.(($warn !== '') ? ': '.$warn : ''));
        }
        $user = $this->filterHeader($this->conf['popuser'] ?? '');
        $pass = $this->filterHeader($this->conf['poppass'] ?? '');
        if ($user === '' || $pass === '') return $this->setPopFail('the bounce mailbox is configured without a user or a password');
        if (!str_starts_with($line = $this->getPopAnswer('USER '.$user), '+OK')) return $this->setPopFail('the mailbox refused the user: '.$line);
        if (!str_starts_with($line = $this->getPopAnswer('PASS '.$pass), '+OK')) return $this->setPopFail('the mailbox refused the login: '.$line);
        return true;
    }

    # Retrieve one message, undoing the dot-stuffing of the multi-line answer and keeping no more than BOUNCELEN of it, or null when the mailbox stopped answering
    private function getPopMessage(int $num): ?string {
        $line = $this->getPopAnswer('RETR '.$num);
        if (!str_starts_with($line, '+OK')) {
            $this->setPopFail('the mailbox refused to hand out a message: '.$line);
            return null;
        }
        $raw = '';
        while (is_resource($this->pop) && ($line = fgets($this->pop, 8192)) !== false) {
            if (rtrim($line, "\r\n") === '.') return $raw;
            if (str_starts_with($line, '..')) $line = substr($line, 1);
            if (strlen($raw) < self::BOUNCELEN) $raw .= $line;
        }
        $this->setPopFail('the mailbox closed the connection in the middle of a message');
        return null;
    }

    # Send one command when there is one and read the single status line that answers it, cleaned of control characters; an empty answer means the connection is gone
    private function getPopAnswer(string $cmnd): string {
        if (!is_resource($this->pop)) return '';
        $this->setWarnCatch();
        $sent = $cmnd === '' || fwrite($this->pop, $cmnd.self::CRLF) === strlen($cmnd) + 2;
        $line = $sent ? fgets($this->pop, 1024) : false;
        $this->getWarnText();
        return ($line === false) ? '' : $this->filterHeader($line);
    }

    # Record one mailbox failure and drop the connection, which leaves every message the server has not been told to delete in the box for the next run
    private function setPopFail(string $mesg): bool {
        if (is_resource($this->pop)) fclose($this->pop);
        $this->pop = null;
        return $this->setError($mesg, ['transport' => 'pop3']);
    }

    # End the session with QUIT and report whether the server confirmed it, because only a confirmed QUIT carries out the deletions of the session
    private function checkPopQuit(): bool {
        if (!is_resource($this->pop)) return false;
        $line = $this->getPopAnswer('QUIT');
        fclose($this->pop);
        $this->pop = null;
        if (str_starts_with($line, '+OK')) return true;
        return $this->setError('the mailbox did not confirm the end of the session: '.$line, ['transport' => 'pop3']);
    }

    # Drop the mailbox session on any other way out without QUIT, so an abandoned session never carries out a deletion whose verdict was not written
    private function deletePopLink(): void {
        if (is_resource($this->pop)) fclose($this->pop);
        $this->pop = null;
    }

    # Report whether one of the returned Message-IDs was signed by this site for exactly this recipient, which is what makes a report about it believable
    private function checkBounceId(array $ids, string $mail): bool {
        foreach ($ids as $one) {
            $key = $this->getBounceKey($one[1], $mail);
            if ($key !== '' && hash_equals($key, strtolower($one[2]))) return true;
        }
        return false;
    }

    # Sign the random part of a Message-ID for one recipient, or nothing when there is no recipient or no site secret to sign with
    private function getBounceKey(string $rand, string $mail): string {
        $mail = $this->filterDeadMail($mail);
        if ($mail === '' || !function_exists('getSecret')) return '';
        return substr(hash_hmac('sha256', strtolower($rand).'|'.$mail, getSecret('bounce')), 0, 16);
    }

    # Build the local part of a Message-ID: random, and signed for the recipient being delivered to, so a delivery report quoting it can be traced back to that address
    private function getMessageId(): string {
        $rand = bin2hex(random_bytes(16));
        $key = $this->getBounceKey($rand, $this->dest);
        return ($key === '') ? $rand : $rand.'.'.$key;
    }

    # Resolve the envelope sender: the configured bounce address when there is one, so delivery reports reach the mailbox that reads them, else the From address
    private function getEnvelope(string $smail): string {
        return ($this->bounce !== '') ? $this->bounce : $this->getSender($smail);
    }

    # Turn a submitted set of row identifiers into a list no statement can be reshaped by, because an IN list cannot be a placeholder
    private function getIdList(array $list): string {
        $ids = [];
        foreach ($list as $one) {
            $num = intval($one);
            if ($num > 0) $ids[$num] = $num;
        }
        return implode(', ', $ids);
    }

    # Return the description of the last failure
    public function getError(): string {
        return $this->error;
    }

    # Record the last failure in the site log and return false; the text is cut in characters, so a multibyte relay answer is never split mid-character
    private function setError(string $mesg, array $ctx = []): bool {
        $this->error = mb_substr($mesg, 0, self::ERRLEN);
        Logger::addSite('error', 'Mail: '.$mesg, $ctx);
        return false;
    }

    # Capture warnings instead of letting them print, because an unhandled warning inside a pseudo-cron request leaks into the response body a visitor receives
    private function setWarnCatch(): void {
        $this->warn = '';
        set_error_handler(function (int $code, string $text): bool {
            $this->warn = $text;
            return true;
        }, E_WARNING);
    }

    # Stop capturing and return the last warning cleaned; entities are decoded first, as html_errors under a web SAPI escapes the quotes before the handler sees them
    private function getWarnText(): string {
        restore_error_handler();
        return $this->filterHeader(html_entity_decode($this->warn, ENT_QUOTES | ENT_HTML5, self::CHARSET));
    }

    # Mask an address for the log; a value that does not validate is logged as the mask alone, so nothing appended behind an address is copied into the log
    private function getMaskedMail(string $mail): string {
        $mail = $this->filterAddress($mail);
        if ($mail === '') return '***';
        return substr($mail, 0, 1).'***'.substr($mail, strpos($mail, '@'));
    }

    # Validate one address for header and envelope use; control characters are refused before whitespace is trimmed, so a trailing CRLF cannot be trimmed into a valid address
    private function filterAddress(string $mail): string {
        if (preg_match('/[\x00-\x1F\x7F]/', $mail)) return '';
        $mail = trim($mail);
        return (filter_var($mail, FILTER_VALIDATE_EMAIL) === false) ? '' : $mail;
    }

    # Replace control characters in a header value with a space; the match is bytewise on purpose, as a UTF-8 pattern returns null on a malformed byte
    private function filterHeader(string $text): string {
        return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '');
    }

    # Resolve the From address: the configured identity, else the site address, the caller's only when the site has neither, as a visitor's domain fails SPF and DMARC
    private function getSender(string $smail): string {
        foreach ([$this->conf['frommail'] ?? '', $this->admin, $smail] as $one) {
            $mail = $this->filterAddress($one);
            if ($mail !== '') return $mail;
        }
        return '';
    }

    # Resolve Reply-To: a caller sending on behalf of someone else, a form visitor, is answered directly, and the site's own mail goes to the configured reply address
    private function getReplyTo(string $smail): string {
        $smail = $this->filterAddress($smail);
        $own = array_map('strtolower', [$this->filterAddress($this->conf['frommail'] ?? ''), $this->filterAddress($this->admin)]);
        if ($smail !== '' && !in_array(strtolower($smail), $own, true)) return $smail;
        $reply = $this->filterAddress($this->conf['replyto'] ?? '');
        return ($reply !== '') ? $reply : $smail;
    }

    # Encode a display name as an RFC 2047 encoded word, or quote it when it is plain ASCII, because an encoded word inside a quoted string is never decoded
    private function getSenderName(string $name): string {
        $name = $this->filterHeader($name);
        if ($name === '') return '';
        if (preg_match('/[^\x20-\x7E]/', $name)) return mb_encode_mimeheader($name, self::CHARSET, 'B', self::CRLF, 6);
        return '"'.addcslashes($name, '"\\').'"';
    }

    # Encode a subject as an RFC 2047 header value folded inside the 75-character encoded-word limit; the indent accounts for the Subject label
    private function getSubject(string $text): string {
        return mb_encode_mimeheader($this->filterHeader($text), self::CHARSET, 'B', self::CRLF, 9);
    }

    # Encode a body as base64 wrapped at 76 characters, because an unwrapped line breaks the 1000-octet transport limit
    private function getBody(string $text): string {
        return chunk_split(base64_encode($text), 76, self::CRLF);
    }

    # Build the multipart/alternative body with the text part first and the HTML part last, because a client shows the last part it can render
    private function getMimeBody(string $html): string {
        $out = '';
        foreach (['text/plain' => $this->getPlainText($html), 'text/html' => $html] as $type => $text) {
            $out .= '--'.$this->bound.self::CRLF.'Content-Type: '.$type.'; charset='.self::CHARSET.self::CRLF;
            $out .= 'Content-Transfer-Encoding: base64'.self::CRLF.self::CRLF.$this->getBody($text);
        }
        return $out.'--'.$this->bound.'--'.self::CRLF;
    }

    # Derive the plain-text part from the HTML: a paragraph ends in a blank line, a break or another block end in a line, a link keeps its address, a list item takes a dash
    private function getPlainText(string $html): string {
        $text = preg_replace('#<(script|style)\b.*?</\1\s*>#si', '', $html) ?? $html;
        $text = preg_replace('#[ \t\r\n]+#', ' ', $text) ?? $text;
        $text = preg_replace_callback('#<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#si', static function (array $link): string {
            $href = trim($link[2]);
            $name = trim(strip_tags($link[3]));
            return ($name === '' || html_entity_decode($name) === html_entity_decode($href)) ? $href : $name.' ('.$href.')';
        }, $text) ?? $text;
        $text = preg_replace('#<li\b[^>]*>#i', "\n- ", $text) ?? $text;
        $text = preg_replace('#</p\s*>#i', "\n\n", $text) ?? $text;
        $text = preg_replace('#<br\s*/?>|<hr\b[^>]*>|</(div|ul|ol|tr|h[1-6]|blockquote|table)\s*>#i', "\n", $text) ?? $text;
        $rows = explode("\n", html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, self::CHARSET));
        $text = implode("\n", array_map(static fn(string $row): string => trim(preg_replace('#[ \t]+#', ' ', $row) ?? $row), $rows));
        return str_replace("\n", self::CRLF, trim(preg_replace('#\n{3,}#', "\n\n", $text) ?? $text));
    }

    # Build the originating IP, browser and agent hash block a caller asks for with client, keeping the template form when a template is available and the plain form when it is not
    private function getClientBlock(): string {
        global $tpl;
        $agent = getAgent();
        if ($tpl instanceof Template) {
            return $tpl->getHtmlPart('message-block', [
                'title' => '',
                'lines' => [
                    ['label' => _IP, 'value' => getIp()],
                    ['label' => _BROWSER, 'value' => $agent],
                    ['label' => _HASH, 'value' => md5($agent)],
                ],
            ]);
        }
        return "\n"._IP.': '.getIp()."\n"._BROWSER.': '.$agent."\n"._HASH.': '.md5($agent);
    }

    # Build the unsubscribe address of one mailing recipient, signed for that address, or nothing when it is switched off or the site has no address to send the reader to
    private function getUnsubUrl(string $mail): string {
        if ($this->home === '' || !intval($this->rule['unsub'] ?? 1) || !function_exists('getUnsubKey')) return '';
        return getPublicUrl(['name' => 'account', 'op' => 'unsub', 'key' => getUnsubKey($mail), 'mail' => rawurlencode($mail)]);
    }

    # Build the unsubscribe line appended to a mailing body, keeping the template form when a template is available and the plain form when it is not
    private function getUnsubBlock(): string {
        global $tpl;
        if ($this->unsub === '') return '';
        if ($tpl instanceof Template) {
            $link = $tpl->getHtmlFrag('link', ['href' => $this->unsub, 'title' => _MAIL_UNSUB, 'label' => _MAIL_UNSUB]);
            return $tpl->getHtmlPart('message-block', ['title' => '', 'content_html' => $link]);
        }
        return "\n\n"._MAIL_UNSUB.': '.$this->unsub;
    }

    # Assemble the MIME header block; an empty recipient or subject leaves To and Subject to PHP mail(), which writes its own and would duplicate them
    private function getHeaders(string $rcpt, string $smail, string $subj): string {
        $rcpt = $this->filterAddress($rcpt);
        $from = $this->getSender($smail);
        $name = $this->filterHeader((string)($this->conf['fromname'] ?? ''));
        $name = $this->getSenderName(($name !== '') ? $name : $this->site);
        $reply = $this->getReplyTo($smail);
        $host = ($from !== '') ? substr($from, strrpos($from, '@') + 1) : 'localhost';
        $head = ['Date: '.date('r'), 'Message-ID: <'.$this->getMessageId().'@'.$host.'>', 'MIME-Version: 1.0'];
        $head[] = 'Content-Type: multipart/alternative; boundary="'.$this->bound.'"';
        $head[] = 'From: '.(($name !== '') ? $name.' ' : '').'<'.$from.'>';
        if ($rcpt !== '') $head[] = 'To: <'.$rcpt.'>';
        if ($reply !== '') $head[] = 'Reply-To: <'.$reply.'>';
        if ($subj !== '') $head[] = 'Subject: '.$subj;
        if ($this->unsub !== '') {
            $head[] = 'List-Unsubscribe: <'.$this->unsub.'>';
            $head[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
            $head[] = 'List-Id: <newsletter.'.(parse_url($this->home, PHP_URL_HOST) ?: $host).'>';
            $head[] = 'Precedence: bulk';
        } else {
            $head[] = 'Auto-Submitted: auto-generated';
        }
        $head[] = 'X-Priority: 3';
        $head[] = 'X-Mailer: SLAED CMS';
        return implode(self::CRLF, $head);
    }

    # Encode one message and hand it to the configured transport; an unset or unknown transport sends through PHP mail(), so an unconfigured site keeps sending
    private function setDelivery(string $rcpt, string $smail, string $text, string $body): bool {
        $this->phase = '';
        $this->code = '';
        $this->dest = $rcpt;
        $subj = $this->getSubject($text);
        $body = $this->getMimeBody($body);
        return match ($this->conf['transport'] ?? '') {
            'sendmail' => $this->addSendMail($rcpt, $smail, $subj, $body),
            'smtp' => $this->addSmtpMail($rcpt, $smail, $subj, $body),
            default => $this->addPhpMail($rcpt, $smail, $subj, $body),
        };
    }

    # Deliver through PHP mail() with the envelope sender; a refused fifth parameter is retried without it once per run, and dropped for the run when that succeeds
    private function addPhpMail(string $rcpt, string $smail, string $subj, string $body): bool {
        $head = $this->getHeaders('', $smail, '');
        $from = $this->getEnvelope($smail);
        $args = ($from !== '' && !$this->fback) ? '-f'.$from : '';
        $back = false;
        $this->setWarnCatch();
        $sent = ($args !== '') ? mail($rcpt, $subj, $body, $head, $args) : mail($rcpt, $subj, $body, $head);
        if (!$sent && $args !== '' && !$this->ftry) {
            $this->ftry = true;
            $this->warn = '';
            $sent = mail($rcpt, $subj, $body, $head);
            $back = $sent;
        }
        $warn = $this->getWarnText();
        if ($back) {
            $this->fback = true;
            Logger::addSite('warning', 'Mail: the host refused the envelope sender, delivered without it', ['transport' => 'php']);
        }
        if ($sent) return true;
        $mesg = 'php mail() refused the message'.(($warn !== '') ? ': '.$warn : '');
        return $this->setError($mesg, ['transport' => 'php', 'mail' => $this->getMaskedMail($rcpt)]);
    }

    # Pipe the message into Sendmail through proc_open() with an argument array, so no shell runs; a short write fails even when the binary exits zero
    private function addSendMail(string $rcpt, string $smail, string $subj, string $body): bool {
        $ctx = ['transport' => 'sendmail', 'mail' => $this->getMaskedMail($rcpt)];
        if (!function_exists('proc_open')) return $this->setError('sendmail is unavailable, proc_open is disabled on this host', $ctx);
        $path = $this->filterHeader($this->conf['sendmail'] ?? '');
        if ($path === '' || !is_file($path) || !is_executable($path)) return $this->setError('the configured sendmail path is not an executable file', $ctx);
        $from = $this->getEnvelope($smail);
        $args = [$path, '-t', '-i'];
        if ($from !== '') $args[] = '-f'.$from;
        $proc = proc_open($args, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipe);
        if (!is_resource($proc)) return $this->setError('the sendmail binary could not be started', $ctx);
        $mesg = $this->getHeaders($rcpt, $smail, $subj).self::CRLF.self::CRLF.$body;
        $this->setWarnCatch();
        $done = fwrite($pipe[0], $mesg) ?: 0;
        fclose($pipe[0]);
        $warn = $this->getWarnText();
        stream_get_contents($pipe[1]);
        $note = stream_get_contents($pipe[2]);
        fclose($pipe[1]);
        fclose($pipe[2]);
        $stat = proc_close($proc);
        $note = ($note === false) ? '' : $this->filterHeader($note);
        if ($stat !== 0) return $this->setError('sendmail exited with status '.$stat.(($note !== '') ? ': '.$note : ''), $ctx);
        if ($done === strlen($mesg)) return true;
        $text = 'sendmail closed its input after '.$done.' of '.strlen($mesg).' octets';
        return $this->setError($text.(($warn !== '') ? ': '.$warn : ''), $ctx);
    }

    # Deliver over a raw SMTP dialogue on the connection kept for the run; recipient and sender passed the address filter, so no injected line reaches the envelope
    private function addSmtpMail(string $rcpt, string $smail, string $subj, string $body): bool {
        $this->mask = $this->getMaskedMail($rcpt);
        if (!$this->checkSmtpLink()) return false;
        if (!$this->checkSmtpStep('MAIL FROM:<'.$this->getEnvelope($smail).'>', '2', 'from')) return false;
        if (!$this->checkSmtpStep('RCPT TO:<'.$rcpt.'>', '2', 'rcpt')) return false;
        if (!$this->checkSmtpStep('DATA', '354', 'data')) return false;
        $mesg = $this->getHeaders($rcpt, $smail, $subj).self::CRLF.self::CRLF.$body;
        if (!$this->setSmtpText($this->getSmtpData($mesg))) return $this->setSmtpFail('the connection was closed while the message was being written');
        return $this->checkSmtpStep('', '2', 'data');
    }

    # Keep the open connection or open a new one; encryption is refused rather than skipped when openssl is missing, so the transport never sends in clear unasked
    private function checkSmtpLink(): bool {
        if (is_resource($this->sock) && !feof($this->sock)) return true;
        $this->deleteSmtpLink();
        $this->phase = 'connect';
        $this->code = '';
        $host = $this->filterHeader($this->conf['host'] ?? '');
        if ($host === '') return $this->setSmtpFail('no smtp host is configured');
        $encr = $this->conf['secure'] ?? 'none';
        if ($encr !== 'none' && !function_exists('stream_socket_enable_crypto')) return $this->setSmtpFail('smtp encryption is unavailable, openssl is missing on this host');
        $port = (int)($this->conf['port'] ?? 0) ?: 25;
        $tout = (int)($this->conf['timeout'] ?? 0) ?: 10;
        $opts = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $this->setWarnCatch();
        $sock = stream_socket_client((($encr === 'ssl') ? 'ssl://' : 'tcp://').$host.':'.$port, $ecod, $etxt, $tout, STREAM_CLIENT_CONNECT, $opts);
        $warn = $this->getWarnText();
        if (!is_resource($sock)) return $this->setSmtpFail('the relay could not be reached: '.($this->filterHeader($etxt ?? '') ?: $warn));
        $this->sock = $sock;
        stream_set_timeout($sock, $tout);
        return $this->checkSmtpGreet();
    }

    # Run the opening dialogue; the second EHLO after STARTTLS is required, because the mechanisms AUTH may use are read from the encrypted capability list
    private function checkSmtpGreet(): bool {
        if (!$this->checkSmtpStep('', '2', 'connect')) return false;
        $name = $this->getSmtpName();
        if (!$this->isSmtpAnswer('EHLO '.$name, '2', 'ehlo') && !$this->checkSmtpStep('HELO '.$name, '2', 'ehlo')) return false;
        if (($this->conf['secure'] ?? 'none') === 'tls') {
            if (!$this->checkSmtpStep('STARTTLS', '2', 'tls')) return false;
            if (!$this->setSmtpCrypto()) return false;
            if (!$this->isSmtpAnswer('EHLO '.$name, '2', 'ehlo') && !$this->checkSmtpStep('HELO '.$name, '2', 'ehlo')) return false;
        }
        return empty($this->conf['auth']) || $this->checkSmtpAuth();
    }

    # Raise TLS on the open socket with peer and peer-name verification left on, because the option to disable it exists mainly to make a broken configuration look like it works
    private function setSmtpCrypto(): bool {
        $this->phase = 'tls';
        $this->setWarnCatch();
        $done = stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $warn = $this->getWarnText();
        if ($done === true) return true;
        return $this->setSmtpFail('the tls handshake failed'.(($warn !== '') ? ': '.$warn : ''));
    }

    # Authenticate with a mechanism the relay advertised; neither the password nor its encoded form ever reaches a failure message, which keeps them out of the log
    private function checkSmtpAuth(): bool {
        $this->phase = 'auth';
        $user = $this->filterHeader($this->conf['user'] ?? '');
        $pass = $this->filterHeader($this->conf['pass'] ?? '');
        if ($user === '' || $pass === '') return $this->setSmtpFail('smtp authentication is configured without a user or a password');
        $mech = $this->getSmtpMech();
        if ($mech === 'PLAIN') return $this->checkSmtpStep('AUTH PLAIN '.base64_encode("\0".$user."\0".$pass), '2', 'auth');
        if ($mech !== 'LOGIN') return $this->setSmtpFail('the relay advertises no supported authentication mechanism');
        if (!$this->checkSmtpStep('AUTH LOGIN', '334', 'auth')) return false;
        if (!$this->checkSmtpStep(base64_encode($user), '334', 'auth')) return false;
        return $this->checkSmtpStep(base64_encode($pass), '2', 'auth');
    }

    # Pick PLAIN or LOGIN from the capability list of the last EHLO; the match stops at the next reply code, as a multi-line answer is read into one string
    private function getSmtpMech(): string {
        if (!preg_match('/AUTH[ =]([A-Za-z0-9 \-]+?)(?= \d\d\d[ -]|$)/i', $this->repl, $mtch)) return '';
        $list = array_map('strtoupper', explode(' ', $mtch[1]));
        if (in_array('PLAIN', $list, true)) return 'PLAIN';
        return in_array('LOGIN', $list, true) ? 'LOGIN' : '';
    }

    # Name this host in EHLO, taking the system name when it looks like one, because a relay may refuse a greeting carrying anything else
    private function getSmtpName(): string {
        $name = gethostname() ?: '';
        return preg_match('/^[A-Za-z0-9.\-]+$/', $name) ? $name : 'localhost';
    }

    # Send one command when there is one, read the answer and report whether it carries the expected reply code, without deciding what a mismatch means
    private function isSmtpAnswer(string $cmnd, string $want, string $step): bool {
        $this->phase = $step;
        if ($cmnd !== '' && !$this->setSmtpLine($cmnd)) {
            $this->code = '';
            $this->repl = 'the connection was closed before the command was written';
            return false;
        }
        $this->getSmtpReply();
        return str_starts_with($this->code, $want);
    }

    # Require the expected reply code and abort with the relay's own text when it answers anything else, so no unexpected code is ever read as an acceptance
    private function checkSmtpStep(string $cmnd, string $want, string $step): bool {
        if ($this->isSmtpAnswer($cmnd, $want, $step)) return true;
        return $this->setSmtpFail(($this->code === '') ? $this->repl.' at '.$step : 'the relay refused at '.$step.': '.$this->repl);
    }

    # Read one reply with its continuation lines, bounded, because a reply read a line at a time desynchronises the whole dialogue
    private function getSmtpReply(): string {
        $this->repl = '';
        $this->code = '';
        if (!is_resource($this->sock)) {
            $this->repl = 'the connection was closed';
            return $this->repl;
        }
        for ($i = 0; $i < self::MAXLINE; $i++) {
            $line = fgets($this->sock, 1024);
            if ($line === false) {
                $meta = stream_get_meta_data($this->sock);
                $this->repl = empty($meta['timed_out']) ? 'the relay closed the connection' : 'the relay did not answer within the timeout';
                return $this->repl;
            }
            $line = $this->filterHeader($line);
            $this->code = substr($line, 0, 3);
            $this->repl = ($this->repl !== '') ? $this->repl.' '.$line : $line;
            if (strlen($line) < 4 || $line[3] !== '-') return $this->repl;
        }
        $this->code = '';
        $this->repl = 'the relay sent more continuation lines than one reply may carry';
        return $this->repl;
    }

    # Prepare the message for DATA: CRLF line ends and a leading dot doubled, so the terminating sequence is the only bare dot on the wire
    private function getSmtpData(string $mesg): string {
        $mesg = str_replace("\n", self::CRLF, str_replace(["\r\n", "\r"], "\n", $mesg));
        if (str_starts_with($mesg, '.')) $mesg = '.'.$mesg;
        $mesg = str_replace(self::CRLF.'.', self::CRLF.'..', $mesg);
        if (!str_ends_with($mesg, self::CRLF)) $mesg .= self::CRLF;
        return $mesg.'.'.self::CRLF;
    }

    # Write one command line, which is the only form a command may take: a line that lost its terminator would be read as part of the next one
    private function setSmtpLine(string $line): bool {
        return $this->setSmtpText($line.self::CRLF);
    }

    # Write one block and confirm every octet left, because a half-written command desynchronises the dialogue and a closed socket must never be read as a delivery
    private function setSmtpText(string $text): bool {
        if (!is_resource($this->sock)) return false;
        $this->setWarnCatch();
        $done = fwrite($this->sock, $text) ?: 0;
        $this->getWarnText();
        return $done === strlen($text);
    }

    # Record one failure with its phase and reply code and drop the connection, because a dialogue that failed mid-step is in no known state
    private function setSmtpFail(string $mesg): bool {
        $ctx = ['transport' => 'smtp', 'phase' => $this->phase, 'code' => $this->code, 'mail' => $this->mask];
        $this->deleteSmtpLink();
        return $this->setError($mesg, $ctx);
    }

    # Close the session, saying QUIT while the socket is still usable, so a relay is not left holding a connection on any exit path
    private function deleteSmtpLink(): void {
        if (is_resource($this->sock)) {
            $this->setSmtpLine('QUIT');
            fclose($this->sock);
        }
        $this->sock = null;
    }
}
