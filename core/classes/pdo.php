<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('FUNC_FILE')) die('Illegal file access');

class Database {
    public ?PDO $sqlconnid = null;
    public PDOStatement|false|null $qresult = null;
    public array $qrow = [];
    public array $qrowset = [];
    public array $qlog = [];
    public int $qnum = 0;
    public int $qpos = 0;
    public float $sqltime = 0;
    public string $qtime = '';
    public ?string $qid = null;
    public ?PDOException $laste = null;

    # Opens the PDO connection in the collation, one SQL mode and the PHP zone, by name where MariaDB refuses the offset; a refusal is logged, thrown for setup, bare for the API
    public function __construct(string $server, string $user, string $pass, string $dbname, string $collate) {
        $dsn = 'mysql:host='.$server.';dbname='.$dbname.';charset=utf8mb4';
        $mode = 'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
        try {
            $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_BOTH, PDO::ATTR_EMULATE_PREPARES => false];
            $this->sqlconnid = new PDO($dsn, $user, $pass, $opts);
            $this->sqlconnid->exec('SET NAMES utf8mb4 COLLATE '.$this->sqlconnid->quote($collate).', sql_mode = \''.$mode.'\'');
            try {
                $this->sqlconnid->exec('SET time_zone = '.$this->sqlconnid->quote(date('P')));
            } catch (PDOException) {
                $this->getSqlQuery('SET time_zone = '.$this->sqlconnid->quote(date_default_timezone_get()));
            }
        } catch (PDOException $e) {
            $this->sqlconnid = null;
            global $conf;
            $detail = _SQLERRORCON.' - '._ERROR.': '.$e->getCode().' - '.$e->getMessage();
            Logger::addSql('error', $detail, ['http_code' => 500]);
            if (defined('SETUP_FILE')) throw new RuntimeException($detail);
            if (!defined('API_FILE') && (int)($conf['security']['error'] ?? 0) > 0) {
                http_response_code(500);
                setExit($detail);
            }
            setError(500);
        }
    }

    # Universal SQL Interpolator. Named (:name) and positional (?) placeholders
    private function filterSqlQuery(string $query, array $params): string {
        if (empty($params) || !$query) return $query;
        if (preg_match_all('/:[a-zA-Z0-9_]+/', $query, $matches)) {
            $norm = [];
            foreach ($params as $k => $v) {
                $key = (strpos((string)$k, ':') === 0) ? (string)$k : ':'.(string)$k;
                $norm[$key] = $v;
            }
            uksort($norm, function($a, $b) { return strlen($b) <=> strlen($a); });
            foreach ($norm as $ph => $val) {
                $pattern = '/'.preg_quote($ph, '/').'(?![a-zA-Z0-9_])/u';
                $query = preg_replace($pattern, $this->filterSqlValue($val), $query, 1) ?? $query;
            }
        }
        if (strpos($query, '?') !== false) {
            $vals = array_values($params);
            foreach ($vals as $v) {
                if (strpos($query, '?') === false) break;
                $query = preg_replace('/\?/', $this->filterSqlValue($v), $query, 1) ?? $query;
            }
        }
        return $query;
    }

    # Quote a value for SQL output; a binary value becomes a hex literal, as raw bytes would leave the interpolation a subject no UTF-8 pattern matches
    private function filterSqlValue(mixed $value): string {
        if (is_null($value)) return 'NULL';
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value) || is_float($value)) return (string)$value;
        if (is_string($value) && $value !== '' && !mb_check_encoding($value, 'UTF-8')) return '0x'.bin2hex($value);
        if ($this->sqlconnid instanceof PDO) {
            $q = $this->sqlconnid->quote((string)$value);
            return ($q !== false) ? $q : ('\''.str_replace('\'', '\'\'', (string)$value).'\'');
        }
        return '\''.str_replace('\'', '\'\'', (string)$value).'\'';
    }

    # Public wrapper for safe SQL value quoting (used outside this class, e.g. backup)
    public function getSqlValue(mixed $value): string {
        return $this->filterSqlValue($value);
    }

    # Store one SQL debug row and render pending rows only when debug output is visible
    private function addSqlTrace(float $etime, string $ttime, string $type, string $query, array $params): void {
        global $tpl;
        $this->qlog[] = ['etime' => $etime, 'ttime' => $ttime, 'type' => $type, 'query' => $query, 'params' => $params];
        if ($tpl instanceof Template && function_exists('checkDebugView') && checkDebugView()) $this->addSqlTraceHtml();
    }

    # Render pending SQL debug rows into the legacy qtime HTML buffer
    private function addSqlTraceHtml(): void {
        global $tpl;
        if (!$tpl instanceof Template) return;
        while (isset($this->qlog[$this->qpos])) {
            $row = $this->qlog[$this->qpos];
            $sql = $this->filterSqlQuery($row['query'], $row['params']);
            $this->qtime .= $tpl->getHtmlFrag('span', [
                'text' => $row['ttime'].' '._SEC.'.',
                'is_success' => $row['etime'] <= 0.01,
                'is_danger' => $row['etime'] > 0.01,
            ]).$tpl->getHtmlFrag('span', [
                'text' => ' - ['.$row['type'].'] - '.$sql.';',
                'is_line_break' => true,
            ]);
            unset($this->qlog[$this->qpos]);
            $this->qpos++;
        }
    }

    # Return rendered SQL debug rows after flushing deferred trace entries
    public function getSqlTraceHtml(): string {
        if (function_exists('checkDebugView') && checkDebugView()) $this->addSqlTraceHtml();
        return $this->qtime;
    }

    # Closes the connection
    function getSqlClose(): bool {
        $this->sqlconnid = null;
        return true;
    }

    # Executes SQL query (raw or with parameters). Supports: Named (:name) or Positional (?) placeholders
    function getSqlQuery(string $query = '', array $params = []): PDOStatement|false {
        global $conf, $tpl;
        $this->qresult = null;
        if (!$query) return false;
        $this->qid = uniqid('', true);
        $stime = microtime(true);
        $type = 'PDO'.(($params) ? (preg_match('/:([a-zA-Z0-9_]+)/', $query) ? ' with :name' : ((str_contains($query, '?')) ? ' with ?' : '')) : '');
        try {
            if ($params) {
                $stmt = $this->sqlconnid->prepare($query);
                $stmt->execute($params);
                $this->qresult = $stmt;
            } else {
                $this->qresult = $this->sqlconnid->query($query);
            }
        } catch (PDOException $e) {
            $this->qresult = false;
            $this->laste = $e;
        }
        $etime = microtime(true) - $stime;
        $ttime = sprintf('%.5f', $etime);
        $this->sqltime += $etime;
        $cvar = explode(',', $conf['variables'] ?? '');
        $trace = !empty($cvar[8]);
        $log = !$this->qresult && $conf['security']['error_log'] && function_exists('addSqlLog');
        $sql = $log ? $this->filterSqlQuery($query, $params) : '';
        if ($trace) $this->addSqlTrace($etime, $ttime, $type, $query, $params);
        if ($this->qresult) {
            $this->qnum++;
            unset($this->qrow[$this->qid], $this->qrowset[$this->qid]);
            return $this->qresult;
        }
        if (!$conf['security']['error_log']) return false;
        $error = $this->getSqlError();
        $errinfo = $error['sqlstate'].' / '.$error['code'];
        if ($tpl instanceof Template) {
            $this->qtime .= $tpl->getHtmlFrag('span', [
                'text' => _ERROR.': '.$errinfo.' - '.$error['message'],
                'is_danger' => true,
            ]);
        }
        if ($log) addSqlLog($ttime.' '._SEC.'. - ['.$type.'] - '.$error['sqlstate'].'/'.$error['code'], $error['message'], $sql);
        return false;
    }

    # Returns the number of rows (not reliable for SELECT with MySQL)
    function getSqlRowCount(PDOStatement|int $query_id = 0): int|false {
        if (!$query_id) $query_id = $this->qresult;
        return ($query_id) ? $query_id->rowCount() : false;
    }

    # Returns number of affected rows (INSERT/UPDATE/DELETE)
    function getSqlAffected(): int|false {
        return ($this->qresult) ? $this->qresult->rowCount() : false;
    }

    # Returns number of columns
    function getSqlFieldCount(PDOStatement|int $query_id = 0): int|false {
        if (!$query_id) $query_id = $this->qresult;
        return ($query_id) ? $query_id->columnCount() : false;
    }

    # Returns column name by offset
    function getSqlFieldName(int $offset, PDOStatement|int $query_id = 0): string|false {
        if (!$query_id) $query_id = $this->qresult;
        $meta = $query_id->getColumnMeta($offset);
        return $meta['name'] ?? false;
    }

    # Returns column type
    function getSqlFieldType(int $offset, PDOStatement|int $query_id = 0): string {
        if (!$query_id) $query_id = $this->qresult;
        $meta = $query_id->getColumnMeta($offset);
        return $meta['native_type'] ?? 'unknown';
    }

    # Fetches a single row, or null past the last one so that a destructuring loop ends without a warning
    function getSqlRow(PDOStatement|int $query_id = 0): ?array {
        if (!$query_id) $query_id = $this->qresult;
        if ($query_id) {
            $this->qrow[$this->qid] = $query_id->fetch(PDO::FETCH_BOTH) ?: null;
            return $this->qrow[$this->qid];
        }
        return null;
    }

    # Fetches all rows
    function getSqlRows(PDOStatement|int $query_id = 0): array|false {
        if (!$query_id) $query_id = $this->qresult;
        if ($query_id) {
            $result = $query_id->fetchAll(PDO::FETCH_BOTH);
            $this->qrowset[$this->qid] = $result;
            return $result;
        }
        return false;
    }

    # Fetches a single field from a query result. Safer: avoids unexpected cursor moves
    function getSqlField(string|int $field, int $rownum = 0, PDOStatement|int $query_id = 0): mixed {
        if (!$query_id) $query_id = $this->qresult;
        if (!$query_id) return false;
        if ($rownum === 0 && !empty($this->qrow[$this->qid])) return $this->qrow[$this->qid][$field] ?? false;
        if (!isset($this->qrowset[$this->qid])) $this->qrowset[$this->qid] = $query_id->fetchAll(PDO::FETCH_BOTH);
        $rows = $this->qrowset[$this->qid];
        if ($rownum >= 0 && isset($rows[$rownum][$field])) {
            return $rows[$rownum][$field];
        } elseif (isset($rows[0][$field])) {
            return $rows[0][$field];
        }
        return false;
    }

    # Rowseek (PDO does not support direct seek)
    function getSqlSeek(int $rownum, PDOStatement|int $query_id = 0): bool {
        return false;
    }

    # Last insert ID
    function getSqlLastId(): string|false {
        return ($this->sqlconnid) ? $this->sqlconnid->lastInsertId() : false;
    }

    # Starts a transaction on the shared connection so a multi-statement unit either commits whole or rolls back whole
    function setSqlBegin(): bool {
        if (!$this->sqlconnid instanceof PDO) return false;
        try {
            return !$this->sqlconnid->inTransaction() && $this->sqlconnid->beginTransaction();
        } catch (PDOException $error) {
            $this->laste = $error;
            return false;
        }
    }

    # Answers whether a transaction is already open on the shared connection, so a unit that may run inside another one knows whether it owns the transaction or joins it
    function checkSqlActive(): bool {
        return ($this->sqlconnid instanceof PDO) && $this->sqlconnid->inTransaction();
    }

    # Commits the active transaction
    function setSqlCommit(): bool {
        if (!$this->sqlconnid instanceof PDO) return false;
        try {
            return $this->sqlconnid->inTransaction() && $this->sqlconnid->commit();
        } catch (PDOException $error) {
            $this->laste = $error;
            return false;
        }
    }

    # Rolls back the active transaction; safe to call when no transaction is open
    function setSqlRollback(): bool {
        if (!$this->sqlconnid instanceof PDO) return false;
        try {
            return $this->sqlconnid->inTransaction() && $this->sqlconnid->rollBack();
        } catch (PDOException $error) {
            $this->laste = $error;
            return false;
        }
    }

    # Free result memory
    function getSqlFree(PDOStatement|int $query_id = 0): bool {
        if (!$query_id) $query_id = $this->qresult;
        if ($query_id && $query_id instanceof PDOStatement) {
            unset($this->qrow[$this->qid], $this->qrowset[$this->qid]);
            $query_id->closeCursor();
            if ($query_id === $this->qresult) $this->qresult = null;
            return true;
        }
        return false;
    }

    # Last error information (robust)
    function getSqlError(): array {
        if ($this->laste instanceof PDOException) {
            $ei = $this->laste->errorInfo ?? null;
            if (is_array($ei) && isset($ei[0])) {
                return ['sqlstate' => (string)($ei[0] ?? '00000'), 'code' => (int)($ei[1] ?? 0), 'message' => (string)($ei[2] ?? $this->laste->getMessage())];
            }
            return ['sqlstate' => (string)$this->laste->getCode(), 'code' => 0, 'message' => $this->laste->getMessage()];
        }
        if ($this->sqlconnid instanceof PDO) {
            $ei = $this->sqlconnid->errorInfo();
            return ['sqlstate' => (string)($ei[0] ?? '00000'), 'code' => (int)($ei[1] ?? 0), 'message' => (string)($ei[2] ?? '')];
        }
        return ['sqlstate' => 'HY000', 'code' => 0, 'message' => 'Unknown SQL error'];
    }

    # The unique key a duplicate entry refused the last query on, without the table MySQL names in front of it; empty after any other outcome
    function getSqlTwin(): string {
        if ($this->qresult !== false) return '';
        $error = $this->getSqlError();
        return ($error['code'] === 1062 && preg_match('/for key \'(?:[^\']*\.)?([^\'.]+)\'$/', $error['message'], $hit)) ? $hit[1] : '';
    }
}
