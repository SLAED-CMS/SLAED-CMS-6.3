<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !isAdmin(true)) die('Illegal file access');

# Resolve one campaign state to the word an operator reads for it, in the vocabulary the queue uses everywhere else
function getCampState(int $stat): string {
    $map = [0 => _DRAFT, 1 => _PREPARING, 2 => _QUEUED, 3 => _NLSTCANAR, 4 => _NLSTHELD, 5 => _NLSTRUN, 6 => _NLSTDONE, 7 => _NLSTSTOP];
    return $map[$stat] ?? _DRAFT;
}

# Describe the stored audience criterion of one mailing, because the addresses it expanded to are no longer kept anywhere
function getCampAudit(string $audit, string $apar): string {
    global $db;
    if ($audit === 'group') {
        $row = $db->getSqlRow($db->getSqlQuery('SELECT name FROM '.PREFIX_DB.'_groups WHERE id = :id', ['id' => intval($apar)]));
        return _GROUP.' "'.($row ? (string)$row['name'] : $apar).'"';
    }
    $map = ['all' => _MASSMAIL, 'subs' => _ANEWSLETTER, 'active' => _NLACTIVE];
    if ($audit === 'active') return _NLACTIVE.' - '.intval($apar);
    if ($audit === 'list') return _NLSTLIST;
    return $map[$audit] ?? $audit;
}

# Read the hard failure rate each audience produced the last time it was used, so the next choice is made on a result rather than on a rule of thumb
function getCampRates(): array {
    global $db;
    $rows = $db->getSqlRows($db->getSqlQuery('SELECT audit, apar, send, fails FROM '.PREFIX_DB.'_newsletter WHERE send + fails > 0 ORDER BY id ASC')) ?: [];
    $rate = [];
    foreach ($rows as $row) {
        $num = intval($row['send']) + intval($row['fails']);
        if ($num < 1 || (string)$row['audit'] === '') continue;
        $rate[$row['audit'].'-'.$row['apar']] = round(intval($row['fails']) * 100 / $num, 1);
    }
    return $rate;
}

# Build one audience option carrying the recipients it currently resolves to and the failure rate it produced last time
function getCampOption(string $audit, string $apar, string $label, string $pick): array {
    static $rate = null;
    $rate ??= getCampRates();
    $key = $audit.'-'.$apar;
    $text = $label.' - '.getMailAudienceNum($audit, $apar);
    if (isset($rate[$key])) $text .= ' ('._NLRATE.' '.$rate[$key].'%)';
    return ['value_attr' => $key, 'label_text' => $text, 'is_selected' => $key === $pick];
}

# Build the tab strip every screen of this module shows, with only its own index and the filter of a list changed; the three lists redraw in place
function getCampTabs(int $tab, string $find = ''): string {
    $ops = ['name=newsletter', 'name=newsletter&op=add', 'name=newsletter&op=queue', 'name=newsletter&op=dead', 'name=newsletter&op=mailconf', 'name=newsletter&op=config',
        'name=newsletter&op=info'];
    return getTplAdminTabs(['ops' => $ops, 'tabs' => [_HOME, _ADD, _NLQUEUE, _MAIL_DEAD, _MAIL_TRANS, _PREFERENCES, _MANUAL], 'tab' => $tab,
        'part' => in_array($tab, [0, 2, 3], true) ? [0, 2, 3] : [], 'subtitle_html' => $find, 'find' => ($tab === 4) ? _ADM_SETFIND : '']);
}

# Audiences as criteria, never address lists; the activity window is deliberately not the default, as only the owner knows whether dormant accounts are dead weight
function getCampOptions(string $pick, int $days): array {
    global $db;
    $opts = [getCampOption('all', '', _MASSMAIL, $pick), getCampOption('subs', '', _ANEWSLETTER, $pick), getCampOption('active', (string)$days, _NLACTIVE, $pick)];
    $rows = $db->getSqlRows($db->getSqlQuery('SELECT id, name, extra FROM '.PREFIX_DB.'_groups ORDER BY id')) ?: [];
    foreach ($rows as $row) {
        $name = (intval($row['extra']) === 1) ? _SPEC_GROUP : _GROUP;
        $opts[] = getCampOption('group', (string)$row['id'], $name.' "'.$row['name'].'"', $pick);
    }
    return $opts;
}

# The fan of one campaign in the state it is in: a draft and a finished one with an empty queue are edited and launched, and launch, release and stop ask first
function getCampActions(array $camp, int $left): array {
    global $afile;
    static $nums = [];
    $id = intval($camp['id']);
    $stat = intval($camp['status']);
    $keys = ['name' => 'newsletter', 'id' => $id];
    $link = $afile.'.php?name=newsletter&op=add&id='.$id;
    $open = $stat === 0 || (in_array($stat, [6, 7], true) && $left < 1);
    $acts = [];
    if ($open) $acts[] = ['href' => $link, 'icon_name' => 'pencil', 'title' => _FULLEDIT, 'is_edit' => true];
    if ($open && (string)$camp['audit'] !== '') {
        $nums[$camp['audit'].'-'.$camp['apar']] ??= getMailAudienceNum((string)$camp['audit'], (string)$camp['apar']);
        $whom = getCampAudit((string)$camp['audit'], (string)$camp['apar']).' - '.$nums[$camp['audit'].'-'.$camp['apar']];
        $name = ($stat === 0) ? _LAUNCH : _NLRERUN;
        $acts[] = getTplPostAction(['op' => 'launch'] + $keys, ($stat === 0) ? 'send' : 'arrow-repeat', $name, $name.' "'.$camp['title'].'"? '.$whom);
    }
    if (in_array($stat, [4, 7], true)) $acts[] = getTplPostAction(['op' => 'release'] + $keys, 'play', _NLFREE, _NLFREE.' "'.$camp['title'].'"?');
    if (in_array($stat, [1, 3, 4, 5], true)) $acts[] = getTplPostAction(['op' => 'stop'] + $keys, 'pause', _NLSTOP, _NLSTOP.' "'.$camp['title'].'"?');
    if ($stat !== 0) $acts[] = ['href' => $link.'&copy=1', 'icon_name' => 'files', 'title' => _NLCLONE];
    return $acts;
}

# The filter of the campaigns as the request carries it: one of the eight states getCampState() names and a part of the title, and the query that keeps it
function getCampFilter(string $src = 'get'): array {
    $status = trim(getVar($src, 'status', 'raw', ''));
    if (!in_array($status, ['0', '1', '2', '3', '4', '5', '6', '7'], true)) $status = '';
    $chng = trim(getVar($src, 'chng'));
    $cond = [];
    $pars = [];
    if ($status !== '') {
        $cond[] = 'status = :stat';
        $pars['stat'] = intval($status);
    }
    if ($chng !== '') {
        $cond[] = 'title LIKE :find';
        $pars['find'] = '%'.$chng.'%';
    }
    $keys = array_filter(['status' => $status, 'chng' => $chng], static fn($v) => $v !== '');
    return ['status' => $status, 'chng' => $chng, 'where' => $cond ? ' WHERE '.implode(' AND ', $cond) : '', 'pars' => $pars,
        'base' => 'name=newsletter'.($keys ? '&'.http_build_query($keys, '', '&', PHP_QUERY_RFC3986) : '')];
}

# The filter bar of the campaigns: the state and the title
function getCampSearch(array $flt): string {
    global $afile, $tpl;
    $stats = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => $flt['status'] === '']];
    for ($i = 0; $i <= 7; $i++) $stats[] = ['value_attr' => (string)$i, 'label_text' => getCampState($i), 'is_selected' => $flt['status'] === (string)$i];
    return $tpl->getHtmlFrag('list-filter', [
        'action_url' => $afile.'.php',
        'label' => _SEARCH,
        'is_part' => true,
        'hidden' => [['nameattr' => 'name', 'valueattr' => 'newsletter']],
        'fields' => [
            ['field_id' => 'sl-camp-stat', 'label' => _STATUS, 'name_attr' => 'status', 'options' => $stats, 'is_now' => true],
            ['field_id' => 'sl-camp-q', 'label' => _TITLE, 'name_attr' => 'chng', 'itype' => 'search', 'value' => $flt['chng']],
        ],
    ]);
}

function newsletter(): void {
    global $db, $conf, $tpl, $afile;
    $flt = getCampFilter();
    parse_str($flt['base'], $keep);
    $note = (intval($conf['scheduler']['jobs']['newsletter']['active'] ?? 0) !== 1) ? $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _NLNOJOB]) : '';
    $left = [];
    $rows = $db->getSqlRows($db->getSqlQuery('SELECT ref, COUNT(id) AS num FROM '.PREFIX_DB.'_mail WHERE kind = \'newsletter\' AND status = 0 GROUP BY ref')) ?: [];
    foreach ($rows as $row) $left[intval($row['ref'])] = intval($row['num']);
    $sql = 'SELECT id, title, audit, apar, send, fails, total, expect, status, note, time, endtime FROM '.PREFIX_DB.'_newsletter'.$flt['where'].' ORDER BY id';
    $list = [];
    foreach ($db->getSqlRows($db->getSqlQuery($sql, $flt['pars'])) ?: [] as $camp) {
        $id = intval($camp['id']);
        $num = intval($camp['send']) + intval($camp['fails']);
        $cst = intval($camp['status']);
        $rate = ($num > 0) ? round(intval($camp['fails']) * 100 / $num, 1) : 0;
        $span = ($camp['endtime'] > $camp['time']) ? strtotime((string)$camp['endtime']) - strtotime((string)$camp['time']) : 0;
        $list[] = ['name' => (string)$camp['title'], 'details' => [
            ['label' => _DATE, 'value' => format_time((string)$camp['time'], _TIMESTRING)],
            ['label' => _TIMENL, 'value' => getDuration($span)],
            ['label' => _NLNOTE, 'value' => (string)$camp['note']],
        ], 'drop' => (($left[$id] ?? 0) < 1) ? getTplPostAction($keep + ['op' => 'delete', 'id[]' => $id], 'trash', _ONDELETE) : [], 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $id],
            ['is_truncate' => true, 'title_text' => (string)$camp['title'],
                'text_html' => filterTextHighlight(htmlspecialchars((string)$camp['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $flt['chng'])],
            ['is_truncate' => true, 'has_content_text' => true, 'content_text' => getCampAudit((string)$camp['audit'], (string)$camp['apar'])],
            ['class_name' => 'sl-col-sent', 'is_col_count' => true] + ((intval($camp['expect']) > 0)
                ? ['content_html' => getTplMeter(_NLPROGRESS, intval($camp['total']), intval($camp['expect']), '', 'ok', $camp['total'].' / '.$camp['expect'], true)]
                : ['has_content_text' => true, 'content_text' => $camp['total'].' / '.$camp['expect']]),
            ['class_name' => 'sl-col-sent', 'is_col_count' => true, 'has_content_text' => true, 'content_text' => $camp['send']],
            ['is_col_count' => true, 'has_content_text' => true, 'content_text' => $camp['fails'].' ('.$rate.'%)'],
            ['is_col_status' => true, 'stat' => ['text' => getCampState($cst), 'is_on' => $cst === 6, 'is_wait' => in_array($cst, [1, 2, 3, 4, 5], true)]],
            ['is_col_actions' => true, 'dial' => getCampActions($camp, $left[$id] ?? 0)],
        ]];
    }
    setHead();
    echo getTplAdminList([
        'head_html' => getCampTabs(0, getCampSearch($flt)),
        'note_html' => $note,
        'is_fixed' => true,
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _TITLE, 'is_truncate' => true],
            ['content' => _NLRECIP, 'is_truncate' => true],
            ['content' => _NLPROGRESS, 'class_name' => 'sl-col-sent', 'is_col_count' => true],
            ['content' => _NLEND, 'class_name' => 'sl-col-sent', 'is_col_count' => true],
            ['content' => _NLFAILS, 'is_col_count' => true],
            ['content' => _STATUS, 'is_col_status' => true, 'is_head_status' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $list,
        'count' => count($list),
        'reset_url' => ($flt['where'] !== '') ? $afile.'.php?name=newsletter' : '',
        'add_url' => $afile.'.php?name=newsletter&op=add',
    ]);
    setFoot();
}

function add(): void {
    global $db, $afile, $stop, $tpl, $mailer;
    $id = getVar('req', 'id', 'num');
    $nid = getVar('post', 'nid', 'num', 0);
    $title = getVar('post', 'title', 'title', '');
    $body = filterSourceText(getVar('post', 'body', 'raw', ''), isAdmin(true));
    $pick = getVar('post', 'audit', 'var', 'subs-');
    $days = getVar('post', 'days', 'num', 365);
    $lock = false;
    $again = false;
    $facts = [];
    if ($id) {
        $sql = 'SELECT title, body, audit, apar, status FROM '.PREFIX_DB.'_newsletter WHERE id = :id';
        $camp = $db->getSqlRow($db->getSqlQuery($sql, ['id' => $id])) ?: setRedirect($afile.'.php?name=newsletter', false, 302, _NONE_FOUND, true);
        $title = (string)$camp['title'];
        $body = (string)$camp['body'];
        $pick = ((string)$camp['audit'] === '') ? 'subs-' : $camp['audit'].'-'.$camp['apar'];
        if ((string)$camp['audit'] === 'active') $days = intval($camp['apar']);
        $stat = intval($camp['status']);
        $copy = getVar('get', 'copy', 'num') > 0;
        $open = $stat === 0 || (in_array($stat, [6, 7], true) && $mailer->getCampLeft($id) < 1);
        $lock = !$open && !$copy;
        $again = $open && !$copy && $stat !== 0;
        $nid = ($open && !$copy) ? $id : 0;
        if ($nid) $facts[] = ['text' => $title];
    }
    if (str_starts_with($pick, 'active-')) $pick = 'active-'.$days;
    setHead();
    $cont = getCampTabs(1);
    if ($stop) $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'messages' => (array)$stop]);
    if ($lock) $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _NLLOCKED]);
    if ($again) $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _NLREOPEN]);
    if ($body) $cont .= getTplPreviewContent(['title' => $title, 'texta' => $body, 'mod' => 'all', 'mail' => true]);
    $form = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'nid', 'valueattr' => (string)$nid],
            ['nameattr' => 'name', 'valueattr' => 'newsletter'],
            ['nameattr' => 'op', 'valueattr' => 'save'],
            ['nameattr' => 'posttype', 'valueattr' => 'save'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('newsletter')],
        ],
        'content_html' => $tpl->getHtmlFrag('pane', ['icon' => 'envelope-paper', 'title' => _NEWSLETTER_JOB, 'facts' => $facts, 'content_html' => $tpl->getHtmlPart('div', [
        'rows' => [
            ['label_for' => 'f-title', 'label_html' => _TITLE, 'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'title',
                'input_id' => 'f-title',
                'value_attr' => $title,
                'maxlength_num' => 50,
                'placeholder_text' => _TITLE,
                'is_required' => true,
            ])],
            [
                'label_for' => 'f-audit',
                'label_html' => _NLWHERE,
                'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'audit', 'selectid' => 'f-audit', 'options' => getCampOptions($pick, $days)]),
            ],
            [
                'label_for' => 'f-days',
                'label_html' => _NLDAYS,
                'hint_html' => _NLDAYSI,
                'hint_id' => $hntid = getFieldIds('f-days')['hint'],
                'field_html' => $tpl->getHtmlFrag('input', [
                    'describedby' => $hntid,
                    'itype' => 'number',
                    'name_attr' => 'days',
                    'input_id' => 'f-days',
                    'value_attr' => (string)$days,
                    'is_config' => true,
                ]),
                'attr' => 'data-sl-show-when="audit" data-sl-show-value="active-'.$days.'"',
            ],
            [
                'label_html' => _TEXT,
                'label_id' => $labid = getFieldIds('', 'body')['label'],
                'field_html' => getTplTextarea([
                    'labelledby' => $labid,
                    'label' => _TEXT,
                    'id' => '1',
                    'name' => 'body',
                    'value' => $body,
                    'mod' => 'all',
                    'store' => 'newsletter.body',
                    'rows' => '10',
                    'placeholder' => _TEXT,
                    'required' => '1',
                ]),
                'is_full' => true,
                'field_unwrapped' => true,
            ],
        ],
        ])]),
        'actions_html' => $tpl->getHtmlFrag('button', ['button_type' => 'submit', 'name_attr' => 'launch', 'value_attr' => '1', 'label' => _LAUNCH, 'icon_name' => 'send',
            'is_green' => true, 'button_attr' => 'data-sl-confirm="'.htmlspecialchars(_LAUNCH.'?', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"']),
        'submit_label' => _SAVE,
    ]);
    echo $cont.$tpl->getHtmlPart('box', ['content_html' => $form]);
    setFoot();
}

# Store a mailing as a draft, nothing queued here; a campaign is rewritten only as a draft or once its queue is empty, because pending rows still refer to its body
function save(): void {
    global $db, $afile, $stop, $mailer;
    $stop = [];
    $nid = getVar('post', 'nid', 'num', 0);
    $title = mb_substr(getVar('post', 'title', 'title'), 0, 50, 'utf-8');
    $body = filterSourceText(getVar('post', 'body', 'raw', ''), isAdmin(true));
    $pick = getVar('post', 'audit', 'var', '');
    $days = max(1, getVar('post', 'days', 'num', 365));
    $part = explode('-', $pick, 2);
    $audit = $part[0] ?? '';
    $apar = match ($audit) {
        'active' => (string)$days,
        'group' => (string)intval($part[1] ?? 0),
        default => '',
    };
    $warn = !checkAdminPost('newsletter');
    if (!$title) $stop[] = _CERROR;
    if (!$body) $stop[] = _CERROR1;
    if ($room = checkEditorTextRoom($body, 'newsletter.body')) $stop[] = $room;
    if (!getMailAudience($audit, $apar)) $stop[] = _NLNOAUDIT;
    if (!$warn && !$stop && getVar('post', 'posttype') == 'save') {
        $pars = ['title' => $title, 'body' => $body, 'audit' => $audit, 'apar' => $apar, 'num' => getMailAudienceNum($audit, $apar)];
        if ($nid) {
            $row = $db->getSqlRow($db->getSqlQuery('SELECT status FROM '.PREFIX_DB.'_newsletter WHERE id = :id', ['id' => $nid]));
            $stat = intval($row['status'] ?? -1);
            $open = $stat === 0 || (in_array($stat, [6, 7], true) && $mailer->getCampLeft($nid) < 1);
            if (!$open) setRedirect($afile.'.php?name=newsletter', false, 302, _NLLOCKED, true);
            $sql = 'UPDATE '.PREFIX_DB.'_newsletter SET title = :title, body = :body, audit = :audit, apar = :apar, expect = :num, status = 0,'
                .' `cursor` = 0, total = 0, send = 0, fails = 0, note = \'\', time = NOW(), endtime = NULL WHERE id = :id AND status IN (0, 6, 7)';
            $db->getSqlQuery($sql, $pars + ['id' => $nid]);
        } else {
            $sql = 'INSERT INTO '.PREFIX_DB.'_newsletter (title, body, audit, apar, expect, status, time) VALUES (:title, :body, :audit, :apar, :num, 0, NOW())';
            $db->getSqlQuery($sql, $pars);
        }
        $sid = $nid ?: intval($db->getSqlLastId());
        if (getVar('post', 'launch', 'num') && !setCampLaunch($sid)) setRedirect($afile.'.php?name=newsletter', false, 302, _ERROR, true);
        setRedirect($afile.'.php?name=newsletter', false, 302, _SUCCSAVE);
    } elseif ($warn) {
        setRedirect($afile.'.php?name=newsletter&op=add'.($nid ? '&id='.$nid : ''), false, 302, _TOKENMISS, true);
    } else {
        add();
    }
}

# Hand a draft, or a finished campaign whose queue is empty, to the producer with the audience size it has now and counters from zero; one in work is refused
function setCampLaunch(int $id): bool {
    global $db, $mailer;
    $camp = $db->getSqlRow($db->getSqlQuery('SELECT audit, apar FROM '.PREFIX_DB.'_newsletter WHERE id = :id AND status IN (0, 6, 7)', ['id' => $id]));
    if (!$camp || $mailer->getCampLeft($id) > 0 || !getMailAudience((string)$camp['audit'], (string)$camp['apar'])) return false;
    $sql = 'UPDATE '.PREFIX_DB.'_newsletter SET expect = :num, status = 1, `cursor` = 0, total = 0, send = 0, fails = 0, note = \'\', time = NOW(), endtime = NULL'
        .' WHERE id = :id AND status IN (0, 6, 7)';
    $res = $db->getSqlQuery($sql, ['num' => getMailAudienceNum((string)$camp['audit'], (string)$camp['apar']), 'id' => $id]);
    return $res && $res->rowCount() > 0;
}

function launch(): void {
    global $afile;
    $id = getVar('post', 'id', 'num');
    $warn = !checkAdminPost('newsletter');
    $done = !$warn && $id && setCampLaunch($id);
    setRedirect($afile.'.php?name=newsletter', false, 302, $warn ? _TOKENMISS : ($done ? _SUCCSAVE : _ERROR), !$done);
}

# Remove a campaign only while nothing in the queue still points at its body, because those rows would then be refused one by one for a reason nobody caused
function delete(): void {
    global $db, $afile, $mailer;
    $ids = getVar('post', 'id[]', 'num');
    $warn = !checkAdminPost('newsletter');
    $done = !$warn && $ids;
    $busy = false;
    foreach ($done ? array_map('intval', $ids) : [] as $id) {
        $held = $mailer->getCampLeft($id) > 0;
        $res = $held ? false : $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_newsletter WHERE id = :id', ['id' => $id]);
        if ($held) $busy = true;
        if (!$res || $res->rowCount() < 1) $done = false;
    }
    setRedirect($afile.'.php?'.getCampFilter('post')['base'], false, 302, $warn ? _TOKENMISS : ($done ? _SUCCDELETE : ($busy ? _NLBUSY : _ERROR)), !$done);
}

# Release the audience a sample or an abort left holding, which is the transition no measured rate is allowed to perform on its own
function release(): void {
    global $afile, $mailer;
    $id = getVar('post', 'id', 'num');
    $warn = !checkAdminPost('newsletter');
    if (!$warn && $id) $mailer->setCampFree($id);
    setRedirect($afile.'.php?name=newsletter', false, 302, $warn ? _TOKENMISS : _SUCCSAVE, $warn);
}

# Hold back everything a mailing has not sent yet, on the operator's decision rather than on a measurement
function stop(): void {
    global $afile, $mailer;
    $id = getVar('post', 'id', 'num');
    $warn = !checkAdminPost('newsletter');
    if (!$warn && $id) $mailer->setCampAbort($id, _NLSTOPPED);
    setRedirect($afile.'.php?name=newsletter', false, 302, $warn ? _TOKENMISS : _SUCCSAVE, $warn);
}

# Warn when nobody drains the queue: the job is off, or it has not run within its lock timeout, five minutes at least
function getQueueAlarm(): string {
    global $conf, $tpl;
    $job = $conf['scheduler']['jobs']['maildrain'] ?? [];
    if (intval($job['active'] ?? 0) !== 1) return $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _MAIL_NODRAIN]);
    $last = intval(getSchedulerState('maildrain')['last_run'] ?? 0);
    $wait = max(300, intval($job['lock_timeout'] ?? 0) ?: 900);
    if ($last > 0 && (time() - $last) < $wait) return '';
    $text = ($last > 0) ? _MAIL_STALE.' '.format_time(date('Y-m-d H:i:s', $last), _TIMESTRING) : _MAIL_STALE;
    return $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => $text]);
}

# Render the filter bar of the queue, whose selected state is what the list, the count and the pager all read
function getQueueSearch(string $kind, string $stat): string {
    global $afile, $tpl;
    $kinds = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => $kind === '']];
    foreach (getQueueKinds() as $name) $kinds[] = ['value_attr' => $name, 'label_text' => $name, 'is_selected' => $name === $kind];
    $stats = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => $stat === '']];
    foreach ([_QUEUED, _MAIL_ACCEPT, _MAIL_FAILED] as $num => $label) {
        $stats[] = ['value_attr' => (string)$num, 'label_text' => $label, 'is_selected' => $stat === (string)$num];
    }
    return $tpl->getHtmlFrag('list-filter', [
        'action_url' => $afile.'.php',
        'label' => _SEARCH,
        'is_part' => true,
        'hidden' => [['nameattr' => 'name', 'valueattr' => 'newsletter'], ['nameattr' => 'op', 'valueattr' => 'queue']],
        'fields' => [
            ['field_id' => 'sl-queue-kind', 'label' => _MODUL, 'name_attr' => 'kind', 'options' => $kinds],
            ['field_id' => 'sl-queue-stat', 'label' => _STATUS, 'name_attr' => 'status', 'options' => $stats],
        ],
    ]);
}

# List the kinds the queue actually holds, so the filter offers what is there rather than a table of names kept by hand
function getQueueKinds(): array {
    global $db;
    $rows = $db->getSqlRows($db->getSqlQuery('SELECT kind FROM '.PREFIX_DB.'_mail GROUP BY kind ORDER BY kind')) ?: [];
    $out = [];
    foreach ($rows as $row) {
        if ((string)$row['kind'] !== '') $out[] = (string)$row['kind'];
    }
    return $out;
}

# The fan of one queue row: a retry of a failed one reloads the list; the removal is the drop of its row
function getQueueActions(array $row, string $back): array {
    $keys = ['name' => 'newsletter', 'id' => $row['id'], 'back' => $back];
    return (intval($row['status']) === 2) ? [getTplPostAction(['op' => 'requeue'] + $keys, 'arrow-clockwise', _MAIL_RETRY)] : [];
}

# Show what the queue holds and what happened to it, in the vocabulary the system can stand behind: accepted, failed, pending, never delivered
function queue(): void {
    global $afile, $mailer, $tpl;
    $kind = getVar('get', 'kind', 'var');
    $stat = trim(getVar('get', 'status', 'raw', ''));
    if (!in_array($stat, ['0', '1', '2'], true)) $stat = '';
    $data = $mailer->getList(['kind' => $kind, 'status' => $stat, 'page' => getVar('get', 'num', 'num', 1)]);
    $back = 'kind='.rawurlencode($kind).'&status='.$stat.'&num='.$data['page'];
    $tally = $mailer->getStats();
    $items = [];
    $parts = [[_QUEUED, 'pend', 'hourglass-split'], [_MAIL_HELD, 'hold', 'pause-circle'], [_MAIL_ACCEPT, 'sent', 'check2-circle'], [_MAIL_FAILED, 'fail', 'x-circle']];
    foreach ($parts as [$label, $key, $icon]) $items[] = ['label' => $label, 'value' => filterDecimal($tally[$key], 0), 'icon' => $icon];
    $rows = [];
    foreach ($data['rows'] as $row) {
        $note = trim((string)$row['phase'].' '.$row['code'].' '.$row['error']);
        $qst = intval($row['status']);
        $rows[] = ['name' => '#'.$row['id'], 'drop' => getTplPostAction(['name' => 'newsletter', 'op' => 'drop', 'id[]' => $row['id'], 'back' => $back], 'trash', _ONDELETE),
            'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $row['id']],
            ['has_content_text' => true, 'content_text' => (string)$row['kind']],
            ['is_truncate' => true, 'has_content_text' => true, 'content_text' => (string)$row['email']] + getTplLongCell((string)$row['email'], _EMAIL),
            ['is_truncate' => true, 'has_content_text' => true, 'content_text' => (string)$row['title']] + getTplLongCell((string)$row['title'], _TITLE),
            ['is_col_count' => true, 'has_content_text' => true, 'content_text' => (string)$row['tries']],
            ['is_col_date' => true, 'moment' => $row['time']],
            ['is_col_status' => true, 'stat' => ($note === '') ? ['text' => _NO] : ['text' => $note, 'is_fail' => true]],
            ['is_col_status' => true, 'stat' => ['text' => getQueueState($row), 'is_on' => $qst === 1, 'is_fail' => $qst === 2, 'is_wait' => $qst === 0]],
            ['is_col_actions' => true, 'dial' => getQueueActions($row, $back)],
        ]];
    }
    setHead();
    echo getTplAdminList([
        'head_html' => getCampTabs(2, getQueueSearch($kind, $stat)),
        'key' => 'newsletter-queue',
        'note_html' => getQueueAlarm().$tpl->getHtmlFrag('metric-list', ['items' => $items]),
        'is_fixed' => true,
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _MODUL],
            ['content' => _EMAIL, 'is_truncate' => true],
            ['content' => _TITLE, 'is_truncate' => true],
            ['content' => _MAIL_TRY, 'is_col_count' => true],
            ['content' => _DATE, 'is_col_date' => true],
            ['content' => _ERROR, 'is_col_status' => true, 'is_head_error' => true],
            ['content' => _STATUS, 'is_col_status' => true, 'is_head_status' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'href' => $afile.'.php?name=newsletter&op=queue&kind='.rawurlencode($kind).'&status='.$stat.'&',
        'page' => $data['page'],
        'pages' => $data['pages'],
        'count' => $data['total'],
        'limit' => $data['limit'],
        'upto' => $data['upto'],
        'reset_url' => ($kind !== '' || $stat !== '') ? $afile.'.php?name=newsletter&op=queue' : '',
    ]);
    setFoot();
}

# Name the state of one queue row, keeping a held campaign row apart from one the drain simply has not reached yet
function getQueueState(array $row): string {
    $stat = intval($row['status']);
    if ($stat === 1) return _MAIL_ACCEPT;
    if ($stat === 2) return _MAIL_FAILED;
    return (intval($row['hold']) === 1) ? _MAIL_HELD : _QUEUED;
}

# Make one failed row due again after whatever refused it has been fixed
function requeue(): void {
    global $afile, $mailer;
    $id = getVar('post', 'id', 'num');
    $back = getVar('post', 'back', 'raw');
    $warn = !checkAdminPost('newsletter');
    if (!$warn && $id) $mailer->setQueueRetry([$id]);
    setRedirect($afile.'.php?name=newsletter&op=queue&'.getQueueQuery($back), false, 302, $warn ? _TOKENMISS : _SUCCSAVE, $warn);
}

# Remove the picked rows from the queue, which is the only way out of it other than delivery or pruning
function drop(): void {
    global $afile, $mailer;
    $ids = getVar('post', 'id[]', 'num');
    $back = getVar('post', 'back', 'raw');
    $warn = !checkAdminPost('newsletter');
    parse_str(getQueueQuery($back), $filt);
    [$from, $where, $pars] = $mailer->getQueueScope($filt);
    if (!$warn && setListPortion('id', $from, $where, $pars, static fn(int $id): bool => $mailer->deleteQueueRows([$id]) > 0)) exit;
    $done = !$warn && $ids && $mailer->deleteQueueRows(array_map('intval', $ids)) > 0;
    setRedirect($afile.'.php?name=newsletter&op=queue&'.getQueueQuery($back), false, 302, $warn ? _TOKENMISS : ($done ? _SUCCDELETE : _ERROR), !$done);
}

# Rebuild the filter state of the list an action was started from, taking only the three keys it may carry
function getQueueQuery(string $back): string {
    $vars = [];
    parse_str($back, $vars);
    $kind = filterVar((string)($vars['kind'] ?? ''));
    $stat = (string)intval($vars['status'] ?? 0);
    if (!in_array((string)($vars['status'] ?? ''), ['0', '1', '2'], true)) $stat = '';
    return 'kind='.rawurlencode($kind).'&status='.$stat.'&num='.max(1, intval($vars['num'] ?? 1));
}

# The filter of the dead addresses as the request carries it, by the names Mail::getDeadScope() reads, and the query that keeps it
function getDeadFilter(string $src = 'get'): array {
    $phase = getVar($src, 'phase', 'var');
    $user = getVar($src, 'user', 'var');
    $chng = trim(getVar($src, 'chng'));
    $keys = array_filter(['phase' => $phase, 'user' => $user, 'chng' => $chng], static fn($v) => $v !== '');
    return ['phase' => $phase, 'user' => $user, 'chng' => $chng, 'base' => 'name=newsletter&op=dead'.($keys ? '&'.http_build_query($keys, '', '&', PHP_QUERY_RFC3986) : '')];
}

# The filter bar of the dead addresses: the phases their rows hold, an account holding the address and a part of it
function getDeadSearch(array $flt): string {
    global $afile, $db, $tpl;
    $owns = array_map(static fn(array $v): array => ['value_attr' => $v[0], 'label_text' => $v[1], 'is_selected' => $flt['user'] === $v[0]],
        [['', _ALL], ['some', _YES], ['none', _NO]]);
    $opts = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => $flt['phase'] === '']];
    foreach ($db->getSqlRows($db->getSqlQuery('SELECT DISTINCT phase FROM '.PREFIX_DB.'_maildead WHERE phase != \'\' ORDER BY phase')) ?: [] as $row) {
        $opts[] = ['value_attr' => (string)$row['phase'], 'label_text' => (string)$row['phase'], 'is_selected' => $flt['phase'] === $row['phase']];
    }
    return $tpl->getHtmlFrag('list-filter', [
        'action_url' => $afile.'.php',
        'label' => _SEARCH,
        'is_part' => true,
        'hidden' => [['nameattr' => 'name', 'valueattr' => 'newsletter'], ['nameattr' => 'op', 'valueattr' => 'dead']],
        'fields' => [
            ['field_id' => 'sl-dead-phase', 'label' => _ERROR, 'name_attr' => 'phase', 'options' => $opts, 'is_now' => true],
            ['field_id' => 'sl-dead-user', 'label' => _USER, 'name_attr' => 'user', 'options' => $owns, 'is_now' => true],
            ['field_id' => 'sl-dead-q', 'label' => _EMAIL, 'name_attr' => 'chng', 'itype' => 'search', 'value' => $flt['chng']],
        ],
    ]);
}

# Name the reason of a refusal by its enhanced status code; a reply code of the SMTP dialogue and every other class stay a permanent failure
function getDeadReason(string $code): string {
    return match (true) {
        $code === '5.1.1' => _MAIL_WHYUSER,
        in_array($code, ['5.1.2', '5.1.10'], true) => _MAIL_WHYHOST,
        $code === '5.2.1' => _MAIL_WHYOFF,
        $code === '5.2.2' => _MAIL_WHYFULL,
        str_starts_with($code, '5.7.') => _MAIL_WHYDENY,
        default => _MAIL_WHYELSE,
    };
}

function dead(): void {
    global $afile, $mailer;
    $flt = getDeadFilter();
    $data = $mailer->getDeadList($flt + ['page' => getVar('get', 'num', 'num', 1)]);
    parse_str($flt['base'].'&num='.$data['page'], $keep);
    $rows = [];
    foreach ($data['rows'] as $row) {
        $note = trim((string)$row['phase'].' '.$row['code']);
        $why = getDeadReason((string)$row['code']);
        $drop = getTplPostAction(['op' => 'revive', 'id[]' => $row['id']] + $keep, 'arrow-counterclockwise', _MAIL_REVIVE);
        $mail = filterTextHighlight(htmlspecialchars((string)$row['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $flt['chng']);
        $tips = [['label' => _REASON, 'value' => $why], ['label' => _ERROR, 'value' => $note], ['label' => _DATE, 'value' => format_time((string)$row['time'], _TIMESTRING)],
            ['label' => _NLFAILS, 'value' => (string)$row['fails']]];
        if ((string)$row['note'] !== '') $tips[] = ['label' => _MAIL_WHYSAID, 'has_value_text' => true, 'value_text' => (string)$row['note']];
        $rows[] = ['name' => (string)$row['email'], 'details' => $tips, 'drop' => $drop + ['later' => 'gone move'], 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $row['id']],
            ['is_truncate' => true, 'title_text' => (string)$row['email'], 'text_html' => $mail],
            ['is_col_author' => true, 'content_html' => ((string)$row['uname'] !== '') ? user_info((string)$row['uname'], null) : _NO],
            ['is_truncate' => true, 'title_text' => $why, 'has_content_text' => true, 'content_text' => $why],
            ['is_col_count' => true, 'has_content_text' => true, 'content_text' => (string)$row['fails']],
            ['is_col_date' => true, 'moment' => $row['time']],
            ['is_col_status' => true, 'stat' => ($note === '') ? ['text' => _NO] : ['text' => $note, 'is_fail' => true]],
            ['is_col_actions' => true, 'dial' => []],
        ]];
    }
    setHead();
    echo getTplAdminList([
        'head_html' => getCampTabs(3, getDeadSearch($flt)),
        'key' => 'newsletter-dead',
        'is_fixed' => true,
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _EMAIL, 'is_truncate' => true],
            ['content' => _USER, 'is_col_author' => true],
            ['content' => _REASON, 'is_truncate' => true],
            ['content' => _NLFAILS, 'is_col_count' => true],
            ['content' => _DATE, 'is_col_date' => true],
            ['content' => _ERROR, 'is_col_status' => true, 'is_head_error' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'href' => $afile.'.php?'.$flt['base'].'&',
        'page' => $data['page'],
        'pages' => $data['pages'],
        'count' => $data['total'],
        'limit' => $data['limit'],
        'upto' => $data['upto'],
        'reset_url' => ($flt['phase'] !== '' || $flt['user'] !== '' || $flt['chng'] !== '') ? $afile.'.php?name=newsletter&op=dead' : '',
    ]);
    setFoot();
}

function revive(): void {
    global $afile, $mailer;
    $ids = getVar('post', 'id[]', 'num');
    $page = getVar('post', 'num', 'num', 1);
    $warn = !checkAdminPost('newsletter');
    $flt = getDeadFilter('post');
    [$from, $where, $pars] = $mailer->getDeadScope($flt);
    if (!$warn && setListPortion('id', $from, $where, $pars, static fn(int $id): bool => $mailer->deleteDeadMail([$id]) > 0)) exit;
    $done = !$warn && $ids && $mailer->deleteDeadMail(array_map('intval', $ids)) > 0;
    setRedirect($afile.'.php?'.$flt['base'].'&num='.$page, false, 302, $warn ? _TOKENMISS : ($done ? _SUCCSAVE : _ERROR), !$done);
}

# Render one mail settings row whose caption labels its control, carrying the transport the value hook shows it for
function getMailRow(string $label, string $field, string $trans = '', string $hint = '', array $ids = []): array {
    return [
        'label_for' => (string)($ids['input'] ?? ''),
        'label_html' => $label,
        'label_id' => (string)($ids['label'] ?? ''),
        'hint_html' => $hint,
        'hint_id' => (string)($ids['hint'] ?? ''),
        'field_html' => $field,
        'attr' => ($trans !== '') ? 'data-sl-show-when="mailtrans" data-sl-show-value="'.$trans.'"' : '',
    ];
}

# Render the mail settings; an extension the host lacks is reported beside the control it disables, so a choice that cannot work does not look like one that can
function getMailPanel(): string {
    global $conf, $tpl;
    $mail = is_array($conf['mail'] ?? null) ? $conf['mail'] : [];
    $trans = (string)($mail['transport'] ?? 'php');
    $secur = (string)($mail['secure'] ?? 'none');
    $yesno = [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]];
    $tlist = [['value_attr' => 'php', 'label_text' => 'PHP mail()'], ['value_attr' => 'sendmail', 'label_text' => 'Sendmail'], ['value_attr' => 'smtp', 'label_text' => 'SMTP']];
    foreach ($tlist as $key => $item) $tlist[$key]['is_selected'] = $item['value_attr'] === $trans;
    $slist = [['value_attr' => 'none', 'label_text' => _NONE], ['value_attr' => 'tls', 'label_text' => 'STARTTLS'], ['value_attr' => 'ssl', 'label_text' => 'SSL/TLS']];
    foreach ($slist as $key => $item) $slist[$key]['is_selected'] = $item['value_attr'] === $secur;
    $nossl = function_exists('stream_socket_enable_crypto') ? '' : $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _MAIL_NOSSL]);
    $noprc = function_exists('proc_open') ? '' : $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _MAIL_NOPROC]);
    $fids = getFieldIds('', 'mailtrans');
    $wire[] = getMailRow(_MAIL_TRANS, $tpl->getHtmlFrag('select', [
        'name_attr' => 'mailtrans',
        'selectid' => $fids['input'],
        'options' => $tlist,
        'is_config' => true,
    ]), '', '', $fids);
    $fids = getFieldIds('', 'mailfname');
    $mess[] = getMailRow(_SENDERNAME, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailfname',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['fromname'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), '', _MAIL_NAMEINFO, $fids);
    $fids = getFieldIds('', 'mailfmail');
    $mess[] = getMailRow(_MAIL_FROMMAIL, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailfmail',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['frommail'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), '', _MAIL_MAILINFO, $fids);
    $fids = getFieldIds('', 'mailreply');
    $mess[] = getMailRow(_MAIL_REPLYTO, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailreply',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['replyto'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), '', _MAIL_REPLYINFO, $fids);
    $fids = getFieldIds('', 'mailbounce');
    $back[] = getMailRow(_MAIL_BOUNCE, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailbounce',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['bounce'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), '', _MAIL_BOUNCEI, $fids);
    $fids = getFieldIds('', 'mailpophost');
    $back[] = getMailRow(_MAIL_POPHOST, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailpophost',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['pophost'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), '', _MAIL_POPINFO, $fids);
    $fids = getFieldIds('', 'mailpopport');
    $back[] = getMailRow(_MAIL_POPPORT, $tpl->getHtmlFrag('input', [
        'itype' => 'number',
        'name_attr' => 'mailpopport',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['popport'] ?? '995'),
        'is_config' => true,
    ]), '', '', $fids);
    $plist = $slist;
    foreach ($plist as $key => $item) $plist[$key]['is_selected'] = $item['value_attr'] === (string)($mail['popsecure'] ?? 'ssl');
    $fids = getFieldIds('', 'mailpopsec');
    $back[] = getMailRow(_MAIL_POPSEC, $tpl->getHtmlFrag('select', [
        'name_attr' => 'mailpopsec',
        'selectid' => $fids['input'],
        'options' => $plist,
        'is_config' => true,
    ]).$nossl, '', '', $fids);
    $fids = getFieldIds('', 'mailpopuser');
    $back[] = getMailRow(_MAIL_POPUSER, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailpopuser',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['popuser'] ?? ''),
        'maxlength_num' => 100,
        'autocomplete_attr' => 'off',
        'is_config' => true,
    ]), '', '', $fids);
    $fids = getFieldIds('', 'mailpoppass');
    $back[] = getMailRow(_MAIL_POPPASS, $tpl->getHtmlFrag('input', [
        'itype' => 'password',
        'name_attr' => 'mailpoppass',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => '',
        'maxlength_num' => 100,
        'autocomplete_attr' => 'new-password',
        'is_config' => true,
    ]), '', _MAIL_PASSINFO, $fids);
    $fids = getFieldIds('', 'mailhost');
    $wire[] = getMailRow(_MAIL_HOST, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailhost',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['host'] ?? ''),
        'maxlength_num' => 100,
        'is_config' => true,
    ]), 'smtp', '', $fids);
    $fids = getFieldIds('', 'mailport');
    $wire[] = getMailRow(_MAIL_PORT, $tpl->getHtmlFrag('input', [
        'itype' => 'number',
        'name_attr' => 'mailport',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['port'] ?? '587'),
        'is_config' => true,
    ]), 'smtp', '', $fids);
    $fids = getFieldIds('', 'mailsecure');
    $wire[] = getMailRow(_MAIL_SECURE, $tpl->getHtmlFrag('select', [
        'name_attr' => 'mailsecure',
        'selectid' => $fids['input'],
        'options' => $slist,
        'is_config' => true,
    ]).$nossl, 'smtp', '', $fids);
    $fids = getFieldIds('', 'mailauth');
    $wire[] = getMailRow(
        _MAIL_AUTH,
        getTplRadioGroup(['labelledby' => $fids['label'], 'name' => 'mailauth', 'value' => (string)(int)($mail['auth'] ?? 0), 'options' => $yesno]),
        'smtp',
        '',
        ['label' => $fids['label']]
    );
    $fids = getFieldIds('', 'mailuser');
    $wire[] = getMailRow(_USER, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailuser',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['user'] ?? ''),
        'maxlength_num' => 100,
        'autocomplete_attr' => 'off',
        'is_config' => true,
    ]), 'smtp', '', $fids);
    $fids = getFieldIds('', 'mailpass');
    $wire[] = getMailRow(_PASSWORD, $tpl->getHtmlFrag('input', [
        'itype' => 'password',
        'name_attr' => 'mailpass',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => '',
        'maxlength_num' => 100,
        'autocomplete_attr' => 'new-password',
        'is_config' => true,
    ]), 'smtp', _MAIL_PASSINFO, $fids);
    $fids = getFieldIds('', 'mailtime');
    $wire[] = getMailRow(_MAIL_TIMEOUT, $tpl->getHtmlFrag('input', [
        'itype' => 'number',
        'name_attr' => 'mailtime',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['timeout'] ?? '10'),
        'is_config' => true,
    ]), 'smtp', '', $fids);
    $fids = getFieldIds('', 'mailpath');
    $wire[] = getMailRow(_MAIL_SENDPATH, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailpath',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => (string)($mail['sendmail'] ?? ''),
        'maxlength_num' => 255,
        'is_config' => true,
    ]).$noprc, 'sendmail', _MAIL_PATHINFO, $fids);
    foreach ([['mailbatch', _MAIL_BATCH, 'batch', '25'], ['mailrate', _MAIL_RATE, 'rate', '60'], ['mailtries', _MAIL_TRIES, 'tries', '5'],
        ['mailback', _MAIL_BACKOFF, 'backoff', '300'], ['mailkeep', _MAIL_KEEP, 'keep', '30'], ['mailbulk', _MAIL_KEEPBULK, 'keepbulk', '3']] as $item) {
        $fids = getFieldIds('', $item[0]);
        $queue[] = getMailRow($item[1], $tpl->getHtmlFrag('input', [
            'itype' => 'number',
            'name_attr' => $item[0],
            'input_id' => $fids['input'],
            'value_attr' => (string)($mail[$item[2]] ?? $item[3]),
            'is_config' => true,
        ]), '', '', $fids);
    }
    $fids = getFieldIds('', 'mailverify');
    $check[] = getMailRow(_MAIL_VERIFY, getTplRadioGroup([
        'labelledby' => $fids['label'],
        'describedby' => $fids['hint'],
        'name' => 'mailverify',
        'value' => (string)(int)($mail['verify'] ?? 1),
        'options' => $yesno,
    ]), '', _MAIL_VERIFYI, ['label' => $fids['label'], 'hint' => $fids['hint']]);
    $fids = getFieldIds('', 'mailttl');
    $check[] = getMailRow(_MAIL_DNSTTL, $tpl->getHtmlFrag('input', [
        'itype' => 'number',
        'name_attr' => 'mailttl',
        'input_id' => $fids['input'],
        'value_attr' => (string)($mail['dnsttl'] ?? '604800'),
        'is_config' => true,
    ]), '', '', $fids);
    $fids = getFieldIds('', 'mailto');
    $wire[] = getMailRow(_MAIL_TEST, $tpl->getHtmlFrag('input', [
        'itype' => 'text',
        'name_attr' => 'mailto',
        'input_id' => $fids['input'],
        'describedby' => $fids['hint'],
        'value_attr' => '',
        'maxlength_num' => 100,
        'placeholder_text' => (string)$conf['adminmail'],
        'is_config' => true,
    ]).$tpl->getHtmlFrag('button', ['button_type' => 'submit', 'name_attr' => 'op', 'value_attr' => 'mailtest', 'label' => _SEND, 'icon_name' => 'send',
        'is_green' => true]), '', _MAIL_TESTINFO, $fids);
    $fids = getFieldIds('', 'mtemp');
    $mess[] = getMailRow(_MAILTEMP, $tpl->getHtmlFrag('textarea', [
        'name_attr' => 'mtemp',
        'input_id' => $fids['input'],
        'value_text' => (string)$conf['mtemp'],
        'cols_num' => 65,
        'rows_num' => 10,
        'is_required' => true,
        'is_config' => true,
        'describedby' => $fids['hint'],
    ]), '', _MAILTEMPINFO, $fids);
    $html = '';
    foreach ([['envelope', _MAIL_LETTER, $mess], ['send', _MAIL_TRANS, $wire], ['arrow-return-left', _MAIL_RETURNS, $back], ['hourglass-split', _NLQUEUE, $queue],
        ['patch-check', _MAIL_CHECK, $check]] as [$icon, $title, $rows]) {
        $html .= $tpl->getHtmlFrag('pane', ['icon' => $icon, 'title' => $title, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]);
    }
    return $html;
}

function mailconf(): void {
    global $afile, $tpl;
    setHead();
    $cont = getCampTabs(4).checkPerms(CONFIG_DIR.'/global.php').checkPerms(CONFIG_DIR.'/mail.php');
    $form = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'content_html' => getMailPanel(),
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'newsletter'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('newsletter')],
        ],
        'is_valid' => true,
        'name_attr' => 'op',
        'value_attr' => 'mailsave',
        'submit_label' => _SAVE,
    ]);
    echo $cont.$tpl->getHtmlPart('box', ['content_html' => $form]);
    setFoot();
}

# Store the transport in mail.php and the frame of a letter in global.php, where its readers take it; the source is read so the save of one key keeps the others
function mailsave(): void {
    global $afile, $conf;
    $warn = !checkAdminPost('newsletter');
    $text = $warn ? _TOKENMISS : _SUCCSAVE;
    $note = $warn ? '' : checkNumPost(['mailpopport' => [_MAIL_POPPORT, 1, 65535], 'mailport' => [_MAIL_PORT, 1, 65535], 'mailtime' => [_MAIL_TIMEOUT, 1, 600],
        'mailbatch' => [_MAIL_BATCH, 1, 10000], 'mailrate' => [_MAIL_RATE, 0, 100000], 'mailtries' => [_MAIL_TRIES, 1, 100], 'mailback' => [_MAIL_BACKOFF, 1, 86400],
        'mailkeep' => [_MAIL_KEEP, 1, 3650], 'mailbulk' => [_MAIL_KEEPBULK, 1, 3650], 'mailttl' => [_MAIL_DNSTTL, 60, 31536000]]);
    if ($note !== '') [$warn, $text] = [true, $note];
    if (!$warn) {
        $mtrans =getVar('post', 'mailtrans', 'var', 'php');
        if (!in_array($mtrans, ['php', 'sendmail', 'smtp'], true)) $mtrans = 'php';
        $msecur = getVar('post', 'mailsecure', 'var', 'none');
        if (!in_array($msecur, ['none', 'tls', 'ssl'], true)) $msecur = 'none';
        $psecur = getVar('post', 'mailpopsec', 'var', 'ssl');
        if (!in_array($psecur, ['none', 'tls', 'ssl'], true)) $psecur = 'ssl';
        $mfrom = trim(getVar('post', 'mailfmail', 'raw'));
        $mreply = trim(getVar('post', 'mailreply', 'raw'));
        $mbounce = trim(getVar('post', 'mailbounce', 'raw'));
        foreach ([$mfrom, $mreply, $mbounce] as $addr) {
            if ($addr !== '' && !filter_var($addr, FILTER_VALIDATE_EMAIL)) setRedirect($afile.'.php?name=newsletter&op=mailconf', false, 302, _MAIL_BADMAIL, true);
        }
        $mpass = getVar('post', 'mailpass', 'raw');
        $mail = [
            'transport' => $mtrans,
            'fromname' => trim(getVar('post', 'mailfname', 'raw')),
            'frommail' => $mfrom,
            'replyto' => $mreply,
            'bounce' => $mbounce,
            'pophost' => trim(getVar('post', 'mailpophost', 'raw')),
            'popport' => getVar('post', 'mailpopport', 'num', 995),
            'popsecure' => $psecur,
            'popuser' => trim(getVar('post', 'mailpopuser', 'raw')),
            'sendmail' => trim(getVar('post', 'mailpath', 'raw')),
            'host' => trim(getVar('post', 'mailhost', 'raw')),
            'port' => getVar('post', 'mailport', 'num', 587),
            'secure' => $msecur,
            'auth' => getVar('post', 'mailauth', 'num'),
            'user' => trim(getVar('post', 'mailuser', 'raw')),
            'timeout' => getVar('post', 'mailtime', 'num', 10),
            'batch' => getVar('post', 'mailbatch', 'num', 25),
            'rate' => getVar('post', 'mailrate', 'num', 60),
            'tries' => getVar('post', 'mailtries', 'num', 5),
            'backoff' => getVar('post', 'mailback', 'num', 300),
            'keep' => getVar('post', 'mailkeep', 'num', 30),
            'keepbulk' => getVar('post', 'mailbulk', 'num', 3),
            'verify' => getVar('post', 'mailverify', 'num'),
            'dnsttl' => getVar('post', 'mailttl', 'num', 604800),
        ];
        if ($mpass !== '') $mail['pass'] = $mpass;
        $ppass = getVar('post', 'mailpoppass', 'raw');
        if ($ppass !== '') $mail['poppass'] = $ppass;
        $file = CONFIG_DIR.'/global.php';
        if (function_exists('opcache_invalidate')) opcache_invalidate($file, true);
        $glob = is_file($file) ? require $file : [];
        $warn = !is_array($glob) || !$glob || !setConfigFile('global.php', ['mtemp' => filterTrustedTags(getVar('post', 'mtemp', 'raw'), isAdmin(true))], $glob);
        $warn = !setConfigFile('mail.php', $mail, is_array($conf['mail'] ?? null) ? $conf['mail'] : []) || $warn;
        if ($warn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=newsletter&op=mailconf', false, 302, $text, $warn);
}

# Queue a test message and drain the queue in this request; a run that sent nothing says so, as the rate window or the time budget can end it first
function mailtest(): void {
    global $afile, $conf, $mailer;
    $warn = !checkAdminPost('newsletter');
    $text = _TOKENMISS;
    if (!$warn) {
        $mail = trim(getVar('post', 'mailto', 'raw')) ?: (string)$conf['adminmail'];
        $body = getMailFrame(_MAIL_TEST.': '.$conf['homeurl']);
        $data = ['sent' => 0, 'fail' => 0, 'stop' => ''];
        if ($mailer->addQueue(['kind' => 'test', 'email' => $mail, 'sender' => (string)$conf['adminmail'], 'title' => _MAIL_TEST, 'body' => $body, 'prio' => 1])) {
            $data = $mailer->updateQueue();
        } else {
            $data['fail'] = 1;
        }
        $warn = $data['sent'] < 1;
        $bad = ($data['fail'] > 0 || $data['stop'] === 'transport');
        $text = $bad ? _ERROR.': '.$mailer->getError() : (($data['sent'] > 0) ? _MAIL_TESTOK : _MAIL_TESTWAIT);
    }
    setRedirect($afile.'.php?name=newsletter&op=mailconf', false, 302, $text, $warn);
}

function config(): void {
    global $afile, $conf, $tpl;
    setHead();
    $cont = getCampTabs(5);
    $cont .= checkPerms(CONFIG_DIR.'/newsletter.php');
    $rule = is_array($conf['newsletter'] ?? null) ? $conf['newsletter'] : [];
    $rows = [];
    foreach ([['canary', _NLCANARY, _NLCANARYI, '100'], ['canarymin', _NLCANMIN, _NLCANMINI, '500'], ['breakwin', _NLBREAK, _NLBREAKI, '100'],
        ['abort', _NLABORT, _NLABORTI, '10'], ['bouncemax', _NLBOUNCE, _NLBOUNCEI, '2']] as $item) {
        $rows[] = [
            'label_for' => ($fids = getFieldIds('', $item[0]))['input'],
            'label_html' => $item[1],
            'hint_html' => $item[2],
            'hint_id' => $fids['hint'],
            'field_html' => $tpl->getHtmlFrag('input', [
                'describedby' => $fids['hint'],
                'itype' => 'number',
                'input_id' => $fids['input'],
                'name_attr' => $item[0],
                'value_attr' => (string)($rule[$item[0]] ?? $item[3]),
                'is_config' => true,
            ]),
        ];
    }
    $fids = getFieldIds('', 'unsub');
    $rows[] = [
        'label_html' => _NLUNSUB,
        'label_id' => $fids['label'],
        'hint_html' => _NLUNSUBI,
        'hint_id' => $fids['hint'],
        'field_html' => getTplRadioGroup([
            'labelledby' => $fids['label'],
            'describedby' => $fids['hint'],
            'name' => 'unsub',
            'value' => (string)intval($rule['unsub'] ?? 1),
            'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
        ]),
    ];
    $form = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'newsletter'],
            ['nameattr' => 'op', 'valueattr' => 'configsave'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('newsletter')],
        ],
        'content_html' => $tpl->getHtmlFrag('pane', ['icon' => 'sliders', 'title' => _GENPREF, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]),
        'submit_label' => _SAVE,
    ]);
    echo $cont.$tpl->getHtmlPart('box', ['content_html' => $form]);
    setFoot();
}

# Store campaign policy, validating each field rather than trusting it: a window of zero divides by zero and a bounce cap of zero suppresses every address on its first result
function configsave(): void {
    global $afile;
    $warn = !checkAdminPost('newsletter');
    $text = $warn ? _TOKENMISS : _SUCCSAVE;
    $note = $warn ? '' : checkNumPost(['abort' => [_NLABORT, 1, 100], 'bouncemax' => [_NLBOUNCE, 1, 100], 'breakwin' => [_NLBREAK, 1, 1000000],
        'canary' => [_NLCANARY, 0, 1000000], 'canarymin' => [_NLCANMIN, 0, 10000000]]);
    if ($note !== '') [$warn, $text] = [true, $note];
    if (!$warn) {
        $content = [
            'abort' => getVar('post', 'abort', 'num', 10),
            'bouncemax' => getVar('post', 'bouncemax', 'num', 2),
            'breakwin' => getVar('post', 'breakwin', 'num', 100),
            'canary' => getVar('post', 'canary', 'num', 100),
            'canarymin' => getVar('post', 'canarymin', 'num', 500),
            'unsub' => min(1, max(0, getVar('post', 'unsub', 'num', 1))),
        ];
        $warn = !setConfigFile('newsletter.php', $content);
        if ($warn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=newsletter&op=config', false, 302, $text, $warn);
}

function info(): void {
    setTplAdminInfoPage([
        'ops' => ['name=newsletter', 'name=newsletter&op=add', 'name=newsletter&op=queue', 'name=newsletter&op=dead', 'name=newsletter&op=mailconf', 'name=newsletter&op=config',
            'name=newsletter&op=info'],
        'tabs' => [_HOME, _ADD, _NLQUEUE, _MAIL_DEAD, _MAIL_TRANS, _PREFERENCES, _MANUAL],
    ]);
}

switch ($op) {
    default: newsletter(); break;
    case 'add': add(); break;
    case 'save': save(); break;
    case 'launch': launch(); break;
    case 'delete': delete(); break;
    case 'release': release(); break;
    case 'stop': stop(); break;
    case 'queue': queue(); break;
    case 'requeue': requeue(); break;
    case 'drop': drop(); break;
    case 'dead': dead(); break;
    case 'revive': revive(); break;
    case 'mailconf': mailconf(); break;
    case 'mailsave': mailsave(); break;
    case 'mailtest': mailtest(); break;
    case 'config': config(); break;
    case 'configsave': configsave(); break;
    case 'info': info(); break;
}
