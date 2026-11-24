<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !is_admin_modul('forum')) die('Illegal file access');

# Repair the forum totals and reply counts, computed in full before any write so a forum in order costs none; the last message comes from getForumLast()
function updateForumSync(): array {
    global $db;
    $query = $db->getSqlQuery('SELECT id, parent, topics, posts, lpost FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\' ORDER BY ordern');
    $cats = [];
    $kids = [];
    while ([$id, $parent, $topics, $posts, $lpost] = $db->getSqlRow($query)) {
        $cats[$id] = ['up' => (int)$parent, 'had' => [(int)$topics, (int)$posts, (int)$lpost], 'want' => [0, 0, 0]];
        $kids[(int)$parent][] = (int)$id;
    }
    foreach ($cats as $catid => $row) {
        [$topics] = $db->getSqlRow($db->getSqlQuery('SELECT Count(id) FROM '.PREFIX_DB.'_forum WHERE pid = \'0\' AND cid = :catid', ['catid' => $catid]));
        [$posts] = $db->getSqlRow($db->getSqlQuery('SELECT Count(id) FROM '.PREFIX_DB.'_forum WHERE pid != \'0\' AND cid = :catid', ['catid' => $catid]));
        $cats[$catid]['want'][0] += (int)$topics;
        $cats[$catid]['want'][1] += (int)$posts;
        $upcat = $row['up'];
        while ($upcat != 0 && isset($cats[$upcat])) {
            $cats[$upcat]['want'][0] += (int)$topics;
            $cats[$upcat]['want'][1] += (int)$posts;
            $upcat = $cats[$upcat]['up'];
        }
    }
    foreach ($cats as $catid => $row) {
        $sub = [$catid];
        for ($num = 0; $num < count($sub); $num++) {
            foreach ($kids[$sub[$num]] ?? [] as $one) $sub[] = $one;
        }
        $cats[$catid]['want'][2] = getForumLast($sub);
    }
    $done = 0;
    foreach ($cats as $catid => $row) {
        if ($row['had'] === $row['want']) continue;
        $sql = 'UPDATE '.PREFIX_DB.'_categories SET topics = :topics, posts = :posts, lpost = :lid WHERE id = :catid AND modul = \'forum\'';
        if ($db->getSqlQuery($sql, ['topics' => $row['want'][0], 'posts' => $row['want'][1], 'lid' => $row['want'][2], 'catid' => $catid]) !== false) $done++;
    }
    $bent = getForumDrift();
    $fixt = 0;
    foreach ($bent as $tid) {
        if (setForumCount($tid)) $fixt++;
    }
    return ['cats' => $done, 'topics' => $fixt];
}

function forum(): void {
    global $db;
    setHead();
    $rows = [];
    $query = $db->getSqlQuery('SELECT id, title, intro, status, topics, posts FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\' ORDER BY ordern');
    while ([$id, $title, $intro, $state, $topics, $posts] = $db->getSqlRow($query)) {
        $rows[] = ['name' => (string)$title, 'details' => [['label' => _DESCRIPTION, 'value' => $intro ?: _NO]], 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => (string)$id],
            ['is_col_title' => true, 'is_truncate' => true, 'title_text' => (string)$title, 'has_content_text' => true, 'content_text' => (string)$title],
            ['is_col_count' => true, 'has_content_text' => true, 'content_text' => (string)$topics],
            ['is_col_count' => true, 'has_content_text' => true, 'content_text' => (string)$posts],
            ['is_col_status' => true, 'stat' => ['is_on' => intval($state) === 1]],
        ]];
    }
    echo getTplAdminList([
        'head_html' => getTplAdminTabs([
            'ops' => ['name=forum', 'name=forum&op=sync', 'name=forum&op=config', 'name=forum&op=info'],
            'tabs' => [_HOME, _SYNCH, _PREFERENCES, _MANUAL],
            'post' => [1 => 'forum'],
            'part' => [0],
        ]),
        'is_fixed' => true,
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _FORUM, 'is_col_title' => true, 'is_truncate' => true],
            ['content' => _NEWTOPICS, 'is_col_count' => true],
            ['content' => _MESSAGES, 'is_col_count' => true],
            ['content' => _STATUS, 'is_col_status' => true, 'is_head_status' => true],
        ],
        'rows' => $rows,
        'count' => count($rows),
    ]);
    setFoot();
}

function config(): void {
    global $afile, $conf, $db, $tpl;
    setHead();
    $cont = getTplAdminTabs(['ops' => ['name=forum', 'name=forum&op=sync', 'name=forum&op=config', 'name=forum&op=info'], 'tabs' => [_HOME, _SYNCH, _PREFERENCES, _MANUAL],
        'post' => [1 => 'forum'], 'tab' => 2]);
    $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => false, 'text' => _SYNCHINF]);
    $cont .= checkPerms(CONFIG_DIR.'/forum.php');
    $sortopts =
        [['value_attr' => '1', 'label_text' => _ASC, 'is_selected' => ($conf['forum']['sort'] ?? null) == '1'],
        ['value_attr' => '0', 'label_text' => _DESC, 'is_selected' => ($conf['forum']['sort'] ?? null) == '0']];
    $anonopts =
        [['value_attr' => '0', 'label_text' => _APOSTMOD, 'is_selected' => ($conf['forum']['anonpost'] ?? null) == '0'],
        ['value_attr' => '1', 'label_text' => _APOSTNOMOD, 'is_selected' => ($conf['forum']['anonpost'] ?? null) == '1']];
    $recycleopts = [['value_attr' => '0', 'label_text' => _NO, 'is_selected' => !($conf['forum']['recycle'] ?? 0)]];
    $catres = $db->getSqlQuery('SELECT id, title FROM '.PREFIX_DB.'_categories WHERE modul = \'forum\' ORDER BY ordern ASC');
    while ([$catid, $cattitle] = $db->getSqlRow($catres)) {
        $recycleopts[] = [
            'value_attr' => (string)$catid,
            'label_text' => $cattitle,
            'is_selected' => (int)($conf['forum']['recycle'] ?? 0) === (int)$catid,
        ];
    }
    $yesno = [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]];
    $lists = [
        [
            'label_for' => 'f-defis',
            'label_html' => _CDEFIS,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'defis',
                'input_id' => 'f-defis',
                'value_attr' => urldecode($conf['forum']['defis'] ?? ''),
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-listnum',
            'label_html' => _FO_1,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'listnum',
                'input_id' => 'f-listnum',
                'value_attr' => (string)($conf['forum']['listnum'] ?? 0),
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-pop',
            'label_html' => _FO_2,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'pop',
                'input_id' => 'f-pop',
                'value_attr' => (string)($conf['forum']['pop'] ?? 0),
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-letter',
            'label_html' => _COMLETTER,
            'hint_html' => _CONFINES,
            'hint_id' => $hntid = getFieldIds('f-letter')['hint'],
            'field_html' => $tpl->getHtmlFrag('input', [
                'describedby' => $hntid,
                'itype' => 'number',
                'name_attr' => 'letter',
                'input_id' => 'f-letter',
                'value_attr' => (string)($conf['forum']['letter'] ?? 0),
                'is_config' => true,
            ]),
        ],
        ...getTplPagerFields($conf['forum']),
        [
            'label_for' => 'f-recycle',
            'label_html' => _FO_5,
            'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'recycle', 'selectid' => 'f-recycle', 'is_config' => true, 'options' => $recycleopts]),
        ],
        [
            'label_for' => 'f-sort',
            'label_html' => _SORT,
            'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'sort', 'selectid' => 'f-sort', 'is_config' => true, 'options' => $sortopts]),
        ],
    ];
    $post = [
        [
            'label_for' => 'f-anonpost',
            'label_html' => _FO_6,
            'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'anonpost', 'selectid' => 'f-anonpost', 'is_config' => true, 'options' => $anonopts]),
        ],
        [
            'label_html' => _FO_7,
            'label_id' => $labid = getFieldIds('', 'add')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'add', 'value' => (string)($conf['forum']['add'] ?? 0), 'options' => $yesno]),
        ],
        [
            'label_html' => _FO_8,
            'label_id' => $labid = getFieldIds('', 'qreply')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'qreply', 'value' => (string)($conf['forum']['qreply'] ?? 0), 'options' => $yesno]),
        ],
        [
            'label_html' => _FO_9,
            'label_id' => $labid = getFieldIds('', 'ledit')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'ledit', 'value' => (string)($conf['forum']['ledit'] ?? 0), 'options' => $yesno]),
        ],
        [
            'label_html' => _FO_10,
            'label_id' => $labid = getFieldIds('', 'addmail')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'addmail', 'value' => (string)($conf['forum']['addmail'] ?? 0), 'options' => $yesno]),
        ],
    ];
    $btns = [
        [
            'label_html' => _VPRIVAT,
            'label_id' => $labid = getFieldIds('', 'privat')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'privat', 'value' => (string)($conf['forum']['privat'] ?? 0), 'options' => $yesno]),
        ],
        [
            'label_html' => _VPROFIL,
            'label_id' => $labid = getFieldIds('', 'profil')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'profil', 'value' => (string)($conf['forum']['profil'] ?? 0), 'options' => $yesno]),
        ],
        [
            'label_html' => _VWEB,
            'label_id' => $labid = getFieldIds('', 'web')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid, 'name' => 'web', 'value' => (string)($conf['forum']['web'] ?? 0), 'options' => $yesno]),
        ],
    ];
    $boxes = '';
    foreach ([['list-ul', _FORUM_LISTS, $lists], ['pencil-square', _FORUM_POST, $post], ['person-lines-fill', _FORUM_BUTTONS, $btns]] as [$icon, $title, $rows]) {
        $boxes .= $tpl->getHtmlFrag('pane', ['icon' => $icon, 'title' => $title, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]);
    }
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php?name=forum&op=configsave',
        'hidden' => [['nameattr' => 'token', 'valueattr' => getSiteToken('forum')]],
        'content_html' => $boxes,
        'submit_label' => _SAVE,
    ])]);
    echo $cont;
    setFoot();
}

function configsave(): void {
    global $afile;
    $iswarn = !checkAdminPost('forum');
    $text = $iswarn ? _TOKENMISS : _SUCCSAVE;
    $note = $iswarn ? '' : checkNumPost(['listnum' => [_FO_1, 1, 1000], 'pop' => [_FO_2, 1, 100000], 'letter' => [_COMLETTER, 0, 1000]], true);
    if ($note !== '') [$iswarn, $text] = [true, $note];
    if (!$iswarn) {
        $cont = [
            'defis' => urlencode(getVar('post', 'defis', 'let', '>')),
            'listnum' => getVar('post', 'listnum', 'num', 10),
            'pop' => getVar('post', 'pop', 'num', 10),
            'letter' => getVar('post', 'letter', 'num', 0),
            ...getPagerPost(),
            'recycle' => getVar('post', 'recycle', 'num', 0),
            'sort' => getVar('post', 'sort', 'num', 1),
            'anonpost' => getVar('post', 'anonpost', 'num', 0),
            'add' => getVar('post', 'add', 'num', 0),
            'qreply' => getVar('post', 'qreply', 'num', 0),
            'ledit' => getVar('post', 'ledit', 'num', 0),
            'addmail' => getVar('post', 'addmail', 'num', 0),
            'privat' => getVar('post', 'privat', 'num', 0),
            'profil' => getVar('post', 'profil', 'num', 0),
            'web' => getVar('post', 'web', 'num', 0),
        ];
        $iswarn = !setConfigFile('forum.php', $cont);
        if ($iswarn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=forum&op=config', false, 302, $text, $iswarn);
}

function sync(): void {
    global $afile;
    $iswarn = !checkAdminPost('forum');
    $note = _TOKENMISS;
    if (!$iswarn) {
        $sync = updateForumSync();
        $iswarn = $sync['cats'] || $sync['topics'];
        $note = $iswarn ? sprintf(_SYNCHFIX, $sync['cats'], $sync['topics']) : _SYNCHOK;
    }
    setRedirect($afile.'.php?name=forum', false, 302, $note, $iswarn);
}

function info(): void {
    setTplAdminInfoPage([
        'ops' => ['name=forum', 'name=forum&op=sync', 'name=forum&op=config', 'name=forum&op=info'],
        'tabs' => [_HOME, _SYNCH, _PREFERENCES, _MANUAL],
        'post' => [1 => 'forum'],
    ]);
}

switch ($op) {
    default: forum(); break;
    case 'config': config(); break;
    case 'configsave': configsave(); break;
    case 'sync': sync(); break;
    case 'info': info(); break;
}
