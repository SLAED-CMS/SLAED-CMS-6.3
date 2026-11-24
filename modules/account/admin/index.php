<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !is_admin_modul('account')) die('Illegal file access');

function getAccountTabs(): array {
    return [
        'ops' => ['name=account', 'name=account&op=add', 'name=account&op=newuser', 'name=account&op=pointreset', 'name=account&op=config',
            'name=account&op=info'],
        'tabs' => [_HOME, _ADD, _NEW, _NULLPOINTS, _PREFERENCES, _MANUAL],
    ];
}

function getAccountSearch(string $op = ''): string {
    global $afile, $db, $tpl;
    $kinds = match ($op) {
        'newuser' => [2 => _NICKNAME, 3 => _EMAIL],
        'oauthlist' => [1 => _ID, 2 => _NICKNAME, 3 => _EMAIL, 8 => _OAUTH_PROVIDER],
        default => [1 => _ID, 2 => _NICKNAME, 3 => _EMAIL, 4 => _IP, 5 => _URL, 7 => _POINTS],
    };
    $search = getVar('get', 'search', 'num', 2);
    $opts = [];
    foreach ($kinds as $key => $label) $opts[] = ['value_attr' => (string)$key, 'label_text' => $label, 'is_selected' => $search === $key];
    $fields = [['field_id' => 'sl-acc-in', 'label' => _SEARCH, 'name_attr' => 'search', 'options' => $opts, 'find_id' => 'sl-acc-q', 'find_name' => 'chng',
        'find_value' => trim(getVar('get', 'chng'))]];
    if ($op === '') {
        $grp = getVar('get', 'grp', 'num', 0);
        $grps = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => !$grp]];
        $res = $db->getSqlQuery('SELECT id, name FROM '.PREFIX_DB.'_groups WHERE extra = 1 ORDER BY name');
        while ([$gid, $gname] = $db->getSqlRow($res)) $grps[] = ['value_attr' => (string)$gid, 'label_text' => (string)$gname, 'is_selected' => $grp === (int)$gid];
        $fields[] = ['field_id' => 'sl-acc-grp', 'label' => _SPEC_GROUP, 'name_attr' => 'grp', 'options' => $grps, 'is_now' => true];
        $sets = [
            'mail' => [_EMAIL, ['1' => _ACCOUNT_DEAD]],
            'seen' => [_LAST_VISIT, ['1' => _ACCOUNT_VISYEAR, '5' => sprintf(_ACCOUNT_VISYEARS, 5), '10' => sprintf(_ACCOUNT_VISYEARS, 10), 'never' => _NEVER]],
            'deed' => [_ACCOUNT_DEED, ['none' => _NO, '5' => sprintf(_ACCOUNT_UPTO, 5), '20' => sprintf(_ACCOUNT_UPTO, 20)]],
            'pmax' => [_POINTS, ['100' => sprintf(_ACCOUNT_UPTO, 100), '500' => sprintf(_ACCOUNT_UPTO, 500), '1000' => sprintf(_ACCOUNT_UPTO, 1000)]],
        ];
        foreach ($sets as $key => [$label, $list]) {
            $cur = getVar('get', $key, 'var');
            $opts = [['value_attr' => '', 'label_text' => _ALL, 'is_selected' => !isset($list[$cur])]];
            foreach ($list as $val => $text) $opts[] = ['value_attr' => (string)$val, 'label_text' => $text, 'is_selected' => $cur === (string)$val];
            $fields[] = ['field_id' => 'sl-acc-'.$key, 'label' => $label, 'name_attr' => $key, 'options' => $opts, 'is_now' => true];
        }
    }
    return $tpl->getHtmlFrag('list-filter', [
        'action_url' => $afile.'.php',
        'label' => _SEARCH,
        'is_part' => true,
        'hidden' => array_values(array_filter([['nameattr' => 'name', 'valueattr' => 'account'], ($op !== '') ? ['nameattr' => 'op', 'valueattr' => $op] : null])),
        'fields' => $fields,
    ]);
}

# The table, condition, values and order of accounts, new accounts or OAuth links by the request; a dead address is matched as Mail::filterDeadMail() stores it
function getAccountScope(string $op, string $src = 'get'): array {
    global $com;
    $search = getVar($src, 'search', 'num', 2);
    $chng = trim(getVar($src, 'chng'));
    if ($op === 'newuser') {
        $where = ($chng !== '') ? ' WHERE '.(($search === 3) ? 'email' : 'name').' LIKE :search' : '';
        return [PREFIX_DB.'_users_temp', $where, ($where !== '') ? ['search' => '%'.$chng.'%'] : [], 'id DESC'];
    }
    if ($op === 'oauthlist') {
        $cols = [1 => 'o.uid = :search', 2 => 'u.name LIKE :search', 3 => 'o.email LIKE :search', 8 => 'o.provider LIKE :search'];
        $where = ($chng !== '' && isset($cols[$search])) ? ' WHERE '.$cols[$search] : '';
        $pars = ($where !== '') ? ['search' => ($search === 1) ? intval($chng) : '%'.$chng.'%'] : [];
        return [PREFIX_DB.'_user_oauth AS o LEFT JOIN '.PREFIX_DB.'_users AS u ON (u.id = o.uid)', $where, $pars, 'o.id DESC'];
    }
    $from = PREFIX_DB.'_users AS u';
    $cols = [1 => 'id', 2 => 'name', 3 => 'email', 4 => 'ip', 5 => 'website'];
    $grp = getVar($src, 'grp', 'num', 0);
    [$cond, $pars, $order] = [$grp ? ['u.grp = :grp'] : [], $grp ? ['grp' => $grp] : [], 'u.id DESC'];
    if ($chng !== '' && isset($cols[$search])) [$cond[], $pars['search'], $order] = ['u.'.$cols[$search].' LIKE :search', '%'.$chng.'%', 'u.'.$cols[$search].' ASC'];
    if ($chng !== '' && $search === 7) [$cond[], $pars['pts'], $order] = ['u.points >= :pts', intval($chng), 'u.id ASC'];
    [$mail, $seen, $deed, $pmax] = array_map(static fn(string $key): string => getVar($src, $key, 'var'), ['mail', 'seen', 'deed', 'pmax']);
    $norm = Mail::getDeadForm('u.email');
    $sums = $com->getAuthorCount('u.id').' + (SELECT COUNT(*) FROM '.PREFIX_DB.'_forum AS f WHERE f.uid = u.id)'
        .' + (SELECT COUNT(*) FROM '.PREFIX_DB.'_nodes AS n WHERE n.uid = u.id)';
    if ($mail === '1') $cond[] = 'EXISTS (SELECT 1 FROM '.PREFIX_DB.'_maildead AS m WHERE m.email = '.$norm.')';
    if ($seen === 'never') $cond[] = 'u.lastvis IS NULL';
    if (in_array($seen, ['1', '5', '10'], true)) [$cond[], $pars['seen']] = ['COALESCE(u.lastvis, u.regdate) < NOW() - INTERVAL :seen YEAR', intval($seen)];
    if (in_array($deed, ['none', '5', '20'], true)) [$cond[], $pars['deed']] = ['('.$sums.') <= :deed', intval($deed)];
    if (in_array($pmax, ['100', '500', '1000'], true)) [$cond[], $pars['pmax']] = ['u.points <= :pmax', intval($pmax)];
    return [$from, $cond ? ' WHERE '.implode(' AND ', $cond) : '', $pars, $order];
}

function account(): void {
    global $db, $afile, $conf;
    $search = getVar('get', 'search', 'num', 2);
    $chng = trim(getVar('get', 'chng'));
    $grp = getVar('get', 'grp', 'num', 0);
    $keep = (($chng !== '') ? ['search' => $search, 'chng' => $chng] : []) + ($grp ? ['grp' => $grp] : [])
        + array_filter(['mail' => getVar('get', 'mail', 'var'), 'seen' => getVar('get', 'seen', 'var'), 'deed' => getVar('get', 'deed', 'var'),
            'pmax' => getVar('get', 'pmax', 'var')]);
    [$from, $where, $pars, $order] = getAccountScope('');
    [$count, $upto] = array_map('intval', $db->getSqlQuery('SELECT COUNT(u.id), MAX(u.id) FROM '.$from.$where, $pars)->fetch(PDO::FETCH_NUM));
    $anum = getListLimit($count);
    $pages = max(1, (int)ceil($count / $anum));
    $num = min(max(1, getVar('get', 'num', 'num', 1)), $pages);
    $sql = 'SELECT u.id, u.name, u.email, u.website, u.regdate, u.lastvis, u.points, u.ip, u.gender, u.agent, g.name FROM '.$from
        .' LEFT JOIN '.PREFIX_DB.'_groups AS g ON (g.id = u.grp)'.$where.' ORDER BY '.$order.' LIMIT '.(($num - 1) * $anum).', '.$anum;
    $res = $db->getSqlQuery($sql, $pars);
    setHead();
    $back = 'name=account'.($keep ? '&'.http_build_query($keep) : '');
    $esc = static fn(string $text): string => filterTextHighlight(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $chng);
    $rows = [];
    while ([$uid, $name, $mail, $site, $reg, $last, $point, $ip, $gender, $agent, $gname] = $db->getSqlRow($res)) {
        $dial = [
            ['href' => $afile.'.php?name=account&op=add&id='.$uid, 'icon_name' => 'pencil', 'title' => _FULLEDIT, 'is_edit' => true],
            ['href' => $afile.'.php?name=account&op=oauthlist&search=1&chng='.$uid, 'icon_name' => 'key', 'title' => _OAUTHLIST],
        ];
        if ($ip) $dial[] = ['href' => $afile.'.php?name=security&op=banlist&new_ip='.rawurlencode((string)$ip), 'icon_name' => 'ban', 'title' => _BANIPSENDER];
        $drop = getTplPostAction(['name' => 'account', 'op' => 'delete', 'id[]' => $uid, 'num' => $num] + $keep, 'trash', _ONDELETE);
        $rows[] = ['name' => (string)$name, 'drop' => $drop, 'details' => [
            ['label' => _HASH, 'value' => md5((string)$agent)],
            ['label' => _LAST_VISIT, 'value' => format_time($last, _TIMESTRING)],
            ['label' => _SPEC_GROUP, 'has_value_text' => true, 'value_text' => $gname ?: _NO],
            ['label' => _SITE, 'value' => $site ? filterTextHighlight(domain($site, 40), $chng) : _NO],
            ['label' => _GENDER, 'value' => getGenderText($gender)],
            ['label' => _POINTS, 'value' => (string)$point],
        ], 'cells' => [
            ['is_col_id' => true, 'content_html' => filterTextHighlight((string)$uid, $chng)],
            ['is_truncate' => true, 'title_text' => (string)$name, 'text_html' => $esc((string)$name)]
                + ($gname ? ['chip' => ['label' => (string)$gname, 'title' => _SPEC_GROUP.': '.$gname]] : []),
            ['class_name' => 'sl-col-ip', 'content_html' => $ip ? filterTextHighlight(Geoip::getIpHtml($ip), $chng) : _NO],
            ['is_truncate' => true, 'title_text' => (string)$mail, 'content_html' => $esc((string)$mail)],
            ['is_col_date' => true, 'moment' => $reg],
            ['is_col_actions' => true, 'dial' => $dial],
        ]];
    }
    echo getTplAdminList([
        'head_html' => getTplAdminTabs(getAccountTabs() + ['part' => [0, 2], 'subtitle_html' => getAccountSearch()]),
        'is_fixed' => true,
        'key' => 'account',
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _NICKNAME, 'is_truncate' => true],
            ['content' => _IP, 'class_name' => 'sl-col-ip'],
            ['content' => _EMAIL, 'is_truncate' => true],
            ['content' => _REG, 'is_col_date' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'href' => $afile.'.php?'.$back.'&',
        'page' => $num,
        'pages' => $pages,
        'count' => $count,
        'limit' => $anum,
        'upto' => $upto,
        'reset_url' => ($where !== '') ? $afile.'.php?name=account' : '',
    ]);
    setFoot();
}

function add(bool $fresh = false): void {
    global $db, $afile, $conf, $stop, $tpl;
    $id = getVar('req', 'id', 'num');
    if ($id > 0) {
        $result = $db->getSqlQuery('SELECT id, name, `rank`, email, website, avatar, regdate, occ, origin, interest, sig, viewmail, password, blockon, block, theme,'
            .' newslet, lang, points, warnings, access, grp, birthday, gender, field FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $id]);
        [
            $uid,
            $uname,
            $rank,
            $email,
            $site,
            $avatar,
            $reg,
            $occ,
            $from,
            $inter,
            $sig,
            $view,
            $pass,
            $blockon,
            $block,
            $theme,
            $news,
            $lang,
            $point,
            $warn,
            $access,
            $group,
            $birth,
            $gender,
            $field
        ] = $db->getSqlRow($result) ?: setRedirect($afile.'.php?name=account', false, 302, _NONE_FOUND, true);
        $warn = ($warn) ? explode('|', $warn) : [];
    } else {
        $uid = getVar('post', 'uid', 'num', 0);
        $uname = getVar('post', 'uname', 'name', '');
        $rank = getVar('post', 'rank');
        $email = getVar('post', 'email', 'text', '');
        $site = filterWebUrl(getVar('post', 'site'));
        $avatar = getVar('post', 'avatar', 'text', '');
        $reg = getVar('post', 'reg', 'time', date('Y-m-d H:i:s'));
        $occ = getVar('post', 'occ', 'title', '');
        $from = getVar('post', 'from', 'title', '');
        $inter = getVar('post', 'inter', 'title', '');
        $sig = filterSourceText(getVar('post', 'sig', 'raw', ''), isAdmin(true));
        $view = getVar('post', 'view', 'num', 0);
        $pass = getVar('post', 'pass', 'text', '');
        $blockon = getVar('post', 'blockon', 'num', 0);
        $block = filterSourceText(getVar('post', 'block', 'raw', ''), isAdmin(true));
        $theme = getVar('post', 'theme', 'text', '');
        $news = getVar('post', 'news', 'num', 0);
        $lang = getVar('post', 'lang', 'text', '');
        $point = $uid ? ($db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid]))['points'] ?? 0) : 0;
        $warn = getVar('post', 'warn[]', '', []);
        $access = getVar('post', 'access', 'num', 0);
        $group = getVar('post', 'group', 'num', 0);
        $birth = getVar('post', 'birth', 'date', '');
        $gender = getVar('post', 'gender', 'num', 0);
        $field = '';
    }
    $uname = (string)$uname;
    $rank = (string)$rank;
    $email = (string)$email;
    $site = preg_match('#^https?://$#i', (string)$site) ? '' : (string)$site;
    $avatar = (string)$avatar;
    $reg = (string)$reg;
    $occ = (string)$occ;
    $from = (string)$from;
    $inter = (string)$inter;
    $sig = (string)$sig;
    $pass = (string)$pass;
    $block = (string)$block;
    $theme = (string)$theme;
    $lang = (string)$lang;
    $point = (string)$point;
    $birth = (string)$birth;
    $field = (string)$field;
    $warn = is_array($warn) ? $warn : [];
    setHead();
    $cont = getTplAdminTabs(getAccountTabs() + ['subtitle_html' => getAccountSearch(), 'tab' => 1]);
    if ($stop) $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'messages' => (array)$stop]);
    $main[] = [
        'label_for' => 'f-uname',
        'label_html' => _NICKNAME,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text',
            'name_attr' => 'uname',
            'input_id' => 'f-uname',
            'value_attr' => $uname,
            'maxlength_num' => 25,
            'placeholder_text' => _NICKNAME,
            'is_required' => true,
        ]),
    ];
    $main[] = [
        'label_for' => 'f-email',
        'label_html' => _EMAIL,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'email',
            'name_attr' => 'email',
            'input_id' => 'f-email',
            'value_attr' => $email,
            'maxlength_num' => 255,
            'placeholder_text' => _EMAIL,
            'is_required' => true,
        ]),
    ];
    $main[] = [
        'label_for' => 'f-pass',
        'label_html' => _PASSWORD,
        'field_html' => $tpl->getHtmlFrag('input', ['itype' => 'password', 'name_attr' => 'pass', 'input_id' => 'f-pass', 'value_attr' => '', 'maxlength_num' => 25,
            'placeholder_text' => _PASSWORD, 'autocomplete_attr' => 'new-password']),
    ];
    $main[] = [
        'label_for' => 'f-pass2',
        'label_html' => _RETYPEPASSWORD,
        'field_html' => $tpl->getHtmlFrag('input', ['itype' => 'password', 'name_attr' => 'pass2', 'input_id' => 'f-pass2', 'value_attr' => '', 'maxlength_num' => 25,
            'placeholder_text' => _RETYPEPASSWORD, 'autocomplete_attr' => 'new-password']),
    ];
    $main[] = [
        'label_for' => 'f-rank',
        'label_html' => _URANK,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text',
            'name_attr' => 'rank',
            'input_id' => 'f-rank',
            'value_attr' => $rank,
            'maxlength_num' => 25,
            'placeholder_text' => _URANK,
        ]),
    ];
    $grpopts = [['value_attr' => '0', 'label_text' => _NO]];
    $result = $db->getSqlQuery('SELECT id, name FROM '.PREFIX_DB.'_groups WHERE extra = :extra', ['extra' => '1']);
    while ([$grid, $grname] = $db->getSqlRow($result)) {
        $grpopts[] = [
            'value_attr' => (string)$grid,
            'label_text' => $grname,
            'is_selected' => $grid == $group,
        ];
    }
    $main[] = [
        'label_for' => 'f-group',
        'label_html' => _SPEC_GROUP,
        'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'group', 'selectid' => 'f-group', 'options' => $grpopts]),
    ];
    $main[] = [
        'label_html' => _REG,
        'field_html' => getTplAddDateTime(['name' => 'reg', 'label' => _REG, 'time' => (string)($reg ?? ''), 'with' => true, 'max' => 16, 'is_config' => true]),
    ];
    $prof[] = [
        'label_for' => 'f-site',
        'label_html' => _SITEURL,
        'field_html' => $tpl->getHtmlFrag('input', [
            'name_attr' => 'site',
            'input_id' => 'f-site',
            'value_attr' => $site,
            'maxlength_num' => 255,
            'placeholder_text' => _SITEURL,
        ]),
    ];
    if ($avatar !== '') {
        $prof[] = [
            'label_for' => 'f-avatar',
            'label_html' => _AVATAR,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'avatar',
                'input_id' => 'f-avatar',
                'value_attr' => $avatar,
                'maxlength_num' => 255,
                'placeholder_text' => _AVATAR,
            ]),
        ];
    }
    $prof[] = [
        'label_for' => 'f-occ',
        'label_html' => _OCCUPATION,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text',
            'name_attr' => 'occ',
            'input_id' => 'f-occ',
            'value_attr' => $occ,
            'maxlength_num' => 100,
            'placeholder_text' => _OCCUPATION,
        ]),
    ];
    $prof[] = [
        'label_for' => 'f-from',
        'label_html' => _LOCATION,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text',
            'name_attr' => 'from',
            'input_id' => 'f-from',
            'value_attr' => $from,
            'maxlength_num' => 100,
            'placeholder_text' => _LOCATION,
        ]),
    ];
    $prof[] = [
        'label_for' => 'f-inter',
        'label_html' => _INTERESTS,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text',
            'name_attr' => 'inter',
            'input_id' => 'f-inter',
            'value_attr' => $inter,
            'maxlength_num' => 150,
            'placeholder_text' => _INTERESTS,
        ]),
    ];
    $prof[] = [
        'label_html' => _BIRTHDAY,
        'field_html' => getTplAddDateTime(['name' => 'birth', 'label' => _BIRTHDAY, 'time' => (string)$birth, 'with' => false, 'max' => 10, 'is_config' => true]),
    ];
    $gender = intval($gender ?? 0);
    $genderopts = [];
    foreach ([_NO_INFO, _MAN, _WOMAN] as $key => $val) {
        $genderopts[] = [
            'value_attr' => (string)$key,
            'label_text' => $val,
            'is_selected' => $key == $gender,
        ];
    }
    $prof[] = [
        'label_for' => 'f-gender',
        'label_html' => _GENDER,
        'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'gender', 'selectid' => 'f-gender', 'is_config' => true, 'options' => $genderopts]),
    ];
    $prof = array_merge($prof, getTplAddFieldRows(['field' => $field, 'mod' => 'account', 'new' => !$uid]));
    $prof[] = [
        'label_html' => _SIGNATURE, 'hint_html' => _SIGNATURE_TEXT,
        'label_id' => ($fids = getFieldIds('', 'sig'))['label'], 'hint_id' => $fids['hint'],
        'field_html' => getTplTextarea(['describedby' => $fids['hint'], 'labelledby' => $fids['label'], 'label' => _SIGNATURE,
            'id' => '1', 'name' => 'sig', 'value' => $sig, 'mod' => 'profile', 'store' => 'users.sig', 'rows' => '5', 'placeholder' => _SIGNATURE, 'required' => '',
            'autofocus' => true,
        ]),
    ];
    $sets[] = [
        'label_html' => _ALLOWUSERS,
        'label_id' => $labid = getFieldIds('', 'view')['label'],
        'field_html' => getTplRadioGroup([
            'labelledby' => $labid,
            'name' => 'view',
            'value' => $view ? '1' : '0',
            'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
        ]),
    ];
    $sets[] = [
        'label_html' => _RNEWSLETTER,
        'label_id' => $labid = getFieldIds('', 'news')['label'],
        'field_html' => getTplRadioGroup([
            'labelledby' => $labid,
            'name' => 'news',
            'value' => (string)$news,
            'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
        ]),
    ];
    if ($conf['users']['theme']) {
        $themeopts = [];
        $themecount = 0;
        foreach (scandir(PUBLIC_DIR.'/templates') as $file) {
            if (!preg_match('/\./', $file) && $file != 'admin' && checkThemeAssets($file)) {
                $themeopts[] = [
                    'value_attr' => $file,
                    'label_text' => $file,
                    'is_selected' => $file == $theme,
                ];
                $themecount++;
            }
        }
        if ($themecount > 1) {
            $sets[] = [
                'label_for' => 'f-theme',
                'label_html' => _THEME,
                'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'theme', 'selectid' => 'f-theme', 'options' => $themeopts]),
            ];
        }
    }
    if ($conf['multilingual'] == 1) {
        $sets[] = [
            'label_for' => 'f-lang',
            'label_html' => _LANGUAGE,
            'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'lang', 'selectid' => 'f-lang', 'options' => getTplLanguageOptions($lang)]),
        ];
    }
    $sets[] = [
        'label_html' => _ACTIVATEPERSONAL,
        'label_id' => $labid = getFieldIds('', 'blockon')['label'],
        'field_html' => getTplRadioGroup([
            'labelledby' => $labid,
            'name' => 'blockon',
            'value' => (string)$blockon,
            'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
        ]),
    ];
    $sets[] = [
        'label_html' => _OWNMENU, 'hint_html' => _MENUINFO,
        'label_id' => ($fids = getFieldIds('', 'block'))['label'], 'hint_id' => $fids['hint'],
        'field_html' => getTplTextarea(['describedby' => $fids['hint'], 'labelledby' => $fids['label'], 'label' => _OWNMENU,
            'id' => '2', 'name' => 'block', 'value' => $block, 'mod' => 'profile', 'store' => 'users.block', 'rows' => '5', 'placeholder' => _OWNMENU, 'required' => '',
        ]),
    ];
    $marks[] = [
        'label_for' => 'f-point',
        'label_html' => _POINTS,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'number', 'name_attr' => 'point', 'input_id' => 'f-point', 'value_attr' => $point, 'placeholder_text' => _POINTS, 'is_readonly' => true,
        ]),
    ];
    if ($uid) $marks[] = [
        'label_for' => 'f-pdiff',
        'label_html' => _POINTS_DIFF,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text', 'name_attr' => 'pdiff', 'input_id' => 'f-pdiff', 'value_attr' => getVar('post', 'pdiff', 'text', ''),
            'maxlength_num' => 8, 'placeholder_text' => _POINTS_DIFF,
        ]),
    ];
    if ($uid) $marks[] = [
        'label_for' => 'f-pnote',
        'label_html' => _POINTS_NOTE,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text', 'name_attr' => 'pnote', 'input_id' => 'f-pnote', 'value_attr' => getVar('post', 'pnote', 'text', ''),
            'maxlength_num' => 255, 'placeholder_text' => _POINTS_NOTE,
        ]),
    ];
    for ($i = 0; $i < 5; $i++) {
        $a = $i + 1;
        $marks[] = [
            'label_for' => 'f-warn-'.$i,
            'label_html' => _UWARN.' - '.$a,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'input_id' => 'f-warn-'.$i,
                'name_attr' => 'warn[]',
                'value_attr' => empty($warn[$i]) ? '' : filterText((string)$warn[$i]),
                'placeholder_text' => _UWARN.' - '.$a,
            ]),
        ];
    }
    $marks[] = [
        'label_html' => _UACESS,
        'label_id' => $labid = getFieldIds('', 'access')['label'],
        'field_html' => getTplRadioGroup([
            'labelledby' => $labid,
            'name' => 'access',
            'value' => (string)$access,
            'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
        ]),
    ];
    $note[] = [
        'label_for' => 'f-mail',
        'label_html' => _MAIL_SENDE,
        'field_html' => $tpl->getHtmlFrag('checkbox', [
            'name_attr' => 'mail',
            'input_id' => 'f-mail',
            'value_attr' => '1',
            'is_checked' => false,
            'input_attr' => 'data-sl-toggle-control="sl_form_account_mail"',
        ]),
    ];
    $note[] = [
        'label_html' => '',
        'field_html' => $tpl->getHtmlPart('div', [
            'id' => 'sl_form_account_mail',
            'is_collapsible' => true,
            'content_html' => $tpl->getHtmlPart('div', ['rows' => [[
                'label_html' => _MAIL_TEXT, 'hint_html' => _MAIL_PASS_INFO,
                'label_id' => ($fids = getFieldIds('', 'mailtext'))['label'], 'hint_id' => $fids['hint'],
                'field_html' => getTplTextarea(['describedby' => $fids['hint'], 'labelledby' => $fids['label'], 'label' => _MAIL_TEXT,
                    'id' => '3', 'name' => 'mailtext',
                    'value' => replace_break(str_replace('[text]', _FOLLOWINGMEM."\n\n"._NICKNAME.': [login]'."\n"._PASSWORD.': [pass]', $conf['mtemp'])), 'mod' => 'all',
                    'store' => 'config', 'rows' => '10', 'placeholder' => _MAIL_TEXT, 'required' => '',
                ]),
            ]]]),
        ]),
        'is_full' => true,
    ];
    $hidden = [
        ['nameattr' => 'uid', 'valueattr' => (string)$uid],
        ['nameattr' => 'name', 'valueattr' => 'account'],
        ['nameattr' => 'op', 'valueattr' => 'addsave'],
        ['nameattr' => 'token', 'valueattr' => getSiteToken('account')],
    ];
    $pkey = $fresh ? '' : getVar('post', 'pkey', 'raw', '');
    if ($uid) $hidden[] = ['nameattr' => 'pkey', 'valueattr' => preg_match('/^[0-9a-f]{32}$/D', $pkey) ? $pkey : bin2hex(random_bytes(16))];
    $boxes = $tpl->getHtmlFrag('pane', ['icon' => 'person', 'title' => _USER, 'facts' => $uid ? [['text' => $uname]] : [],
        'content_html' => $tpl->getHtmlPart('div', ['rows' => $main])]);
    foreach ([['person-vcard', _ACCOUNT, $prof], ['sliders', _CHANGE, $sets], ['coin', _ACCOUNT_POINTS, $marks], ['envelope', _ACCOUNT_NOTICE, $note]] as [$icon, $title, $rows]) {
        $boxes .= $tpl->getHtmlFrag('pane', ['icon' => $icon, 'title' => $title, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]);
    }
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => $hidden,
        'content_html' => $boxes,
        'submit_label' => _SAVE,
    ])]);
    echo $cont;
    setFoot();
}

function addsave(): void {
    global $db, $afile, $stop, $pnt, $admin;
    $stop = [];
    $uid = getVar('post', 'uid', 'num');
    if (!checkAdminPost('account')) setRedirect($afile.'.php?name=account&op=add'.($uid ? '&id='.$uid : ''), false, 302, _TOKENMISS, true);
    $uname = getVar('post', 'uname', 'name');
    $rank = filterCutText(getVar('post', 'rank'), 25);
    $email = getVar('post', 'email');
    $site = mb_substr(filterWebUrl(getVar('post', 'site')), 0, 255, 'utf-8');
    $avatar = filterCutText(getVar('post', 'avatar', '', ''), 255);
    $reg = getVar('req', 'reg', 'time');
    $occ = mb_substr(getVar('post', 'occ', 'title'), 0, 100, 'utf-8');
    $from = mb_substr(getVar('post', 'from', 'title'), 0, 100, 'utf-8');
    $inter = mb_substr(getVar('post', 'inter', 'title'), 0, 150, 'utf-8');
    $sig = filterSourceText(getVar('post', 'sig', 'raw', ''), isAdmin(true));
    $view = getVar('post', 'view', 'num');
    $pass = getVar('post', 'pass');
    $pass2 = getVar('post', 'pass2');
    $blockon = getVar('post', 'blockon', 'num');
    $block = filterSourceText(getVar('post', 'block', 'raw', ''), isAdmin(true));
    $theme = getVar('post', 'theme');
    if ($theme !== '' && !checkThemeAssets($theme)) $theme = '';
    $news = getVar('post', 'news', 'num');
    $lang = getVar('post', 'lang');
    if (!isset(getLanguageList()[$lang])) $lang = '';
    $pdiff = trim(getVar('post', 'pdiff', 'raw', ''));
    $pnote = trim(getVar('post', 'pnote', 'raw', ''));
    $pkey = getVar('post', 'pkey', 'raw', '');
    $warnvals = getVar('post', 'warn[]', 'num');
    $warnings = is_array($warnvals) ? filterText(implode('|', str_replace('|', '', $warnvals))) : 0;
    $access = getVar('post', 'access', 'num');
    $group = getVar('post', 'group');
    $birth = getVar('req', 'birth', 'date', null);
    $gender = getVar('post', 'gender');
    [$fold] = $uid ? ($db->getSqlRow($db->getSqlQuery('SELECT field FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid])) ?: ['']) : [''];
    $flds = getFieldsPost('account', (string)$fold);
    $field = $flds['json'];
    $olda = $uid ? (string)($db->getSqlRow($db->getSqlQuery('SELECT avatar FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $uid]))['avatar'] ?? '') : '';
    $mail = getVar('post', 'mail', 'num');
    if (!$uid && (!$uname || !$email)) $stop[] = _ERROR_ALL;
    $stop = array_merge((array)$stop, $flds['stop']);
    if ($uname) {
        [$existId, $existName] = $db->getSqlRow($db->getSqlQuery('SELECT id, name FROM '.PREFIX_DB.'_users WHERE name = :name', ['name' => $uname]));
        [$tempId, $tempName] = $db->getSqlRow($db->getSqlQuery('SELECT id, name FROM '.PREFIX_DB.'_users_temp WHERE name = :name', ['name' => $uname]));
        if (($uid != $existId && $uname == $existName) || ($uid != $tempId && $uname == $tempName)) $stop[] = _USEREXIST;
        [$mid] = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_users WHERE email = :email', ['email' => $email])) ?: [0];
        [$tmid] = $db->getSqlRow($db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_users_temp WHERE email = :email', ['email' => $email])) ?: [0];
        if (($mid && $uid != $mid) || ($tmid && $uid != $tmid)) $stop[] = _ERROR_EMAIL;
    } else {
        $stop[] = _ERROR_ALL;
    }
    if (!analyze_name($uname)) $stop[] = _ERRORINVNICK;
    checkemail($email);
    $chg = $pass !== '' || $pass2 !== '';
    if ((!$uid || $chg) && ($rule = checkPassRule($pass, $pass2)) !== '') $stop[] = $rule;
    $pbad = !$uid || !preg_match('/^-?[1-9][0-9]{0,6}$/D', $pdiff) || abs(intval($pdiff)) > 1000000 || $pnote === '' || !$pnt->checkNote($pnote);
    if ($pdiff !== '' && ($pbad || !preg_match('/^[0-9a-f]{32}$/D', $pkey))) $stop[] = _POINTS_BADDIFF;
    $sql = 'SELECT COUNT(*) FROM '.PREFIX_DB.'_points WHERE uid = :uid AND action = \'adjust\' AND scope = \'account\' AND source = :src';
    $twice = $pdiff !== '' && !$pbad && preg_match('/^[0-9a-f]{32}$/D', $pkey) && ($res = $db->getSqlQuery($sql, ['uid' => $uid, 'src' => 'adjust:'.$pkey]))
        && $res->fetchColumn();
    if ($twice) $stop[] = _POINTS_TWICE;
    if ($room = checkEditorTextRoom($sig, 'users.sig')) $stop[] = $room;
    if ($room = checkEditorTextRoom($block, 'users.block')) $stop[] = $room;
    if (!$stop) {
        $text = _SUCCSAVE;
        $open = $db->setSqlBegin();
        if ($uid) {
            if ($pass && $pass == $pass2) {
                $saltpass = getPassHash($pass);
                $ok = $db->getSqlQuery('UPDATE '.PREFIX_DB.'_users SET name = :name, `rank` = :rank, email = :email, website = :website, avatar = :avatar, regdate = :regdate,'
                    .' occ = :occ, origin = :from, interest = :interests, sig = :sig, viewmail = :viewemail, password = :password,'
                    .' blockon = :blockon, block = :block, theme = :theme, newslet = :newsletter, lang = :lang, warnings = :warnings, access = :access,'
                    .' grp = :group, birthday = :birthday, gender = :gender, field = :field WHERE id = :id', [
                    'name' => $uname, 'rank' => $rank, 'email' => $email, 'website' => $site, 'avatar' => $avatar, 'regdate' => $reg, 'occ' => $occ, 'from' => $from,
                    'interests' => $inter, 'sig' => $sig, 'viewemail' => $view, 'password' => $saltpass, 'blockon' => $blockon, 'block' => $block,
                    'theme' => $theme, 'newsletter' => $news, 'lang' => $lang, 'warnings' => $warnings, 'access' => $access, 'group' => $group, 'birthday' => $birth,
                    'gender' => $gender, 'field' => $field, 'id' => $uid
                ]);
            } else {
                $ok = $db->getSqlQuery('UPDATE '.PREFIX_DB.'_users SET name = :name, `rank` = :rank, email = :email, website = :website, avatar = :avatar, regdate = :regdate,'
                    .' occ = :occ, origin = :from, interest = :interests, sig = :sig, viewmail = :viewemail,'
                    .' blockon = :blockon, block = :block, theme = :theme, newslet = :newsletter, lang = :lang, warnings = :warnings, access = :access, grp = :group,'
                    .' birthday = :birthday, gender = :gender, field = :field WHERE id = :id', [
                    'name' => $uname, 'rank' => $rank, 'email' => $email, 'website' => $site, 'avatar' => $avatar, 'regdate' => $reg, 'occ' => $occ, 'from' => $from,
                    'interests' => $inter, 'sig' => $sig, 'viewemail' => $view, 'blockon' => $blockon, 'block' => $block, 'theme' => $theme,
                    'newsletter' => $news, 'lang' => $lang, 'warnings' => $warnings, 'access' => $access, 'group' => $group, 'birthday' => $birth, 'gender' => $gender,
                    'field' => $field, 'id' => $uid
                ]);
            }
        } else {
            $saltpass = getPassHash($pass);
            $ok = $db->getSqlQuery('INSERT INTO '.PREFIX_DB.'_users (name, `rank`, email, website, avatar, regdate, occ, origin, interest, sig, viewmail, password,'
                .' blockon, block, theme, newslet, lang, warnings, access, grp, birthday, gender, field) VALUES (:name, :rank, :email, :website, :avatar, :regdate, :occ,'
                .' :from, :interests, :sig, :viewemail, :password, :blockon, :block, :theme, :newsletter, :lang,'
                .' :warnings, :access, :group, :birthday, :gender, :field)', [
                'name' => $uname, 'rank' => $rank, 'email' => $email, 'website' => $site, 'avatar' => $avatar, 'regdate' => $reg, 'occ' => $occ, 'from' => $from,
                'interests' => $inter, 'sig' => $sig, 'viewemail' => $view, 'password' => $saltpass, 'blockon' => $blockon, 'block' => $block,
                'theme' => $theme, 'newsletter' => $news, 'lang' => $lang, 'warnings' => $warnings, 'access' => $access, 'group' => $group, 'birthday' => $birth,
                'gender' => $gender, 'field' => $field
            ]);
        }
        $twin = $ok ? '' : $db->getSqlTwin();
        $rid = $uid ? intval($uid) : ($ok ? intval($db->getSqlLastId()) : 0);
        $ok = $open && $ok && (new Route($db))->setRouteName('user', $rid, 'users', $uname, $uname) !== '' && $db->setSqlCommit();
        if ($open && !$ok) $db->setSqlRollback();
        if (!$ok) {
            $stop[] = match ($twin) { 'email' => _ERROR_EMAIL, 'name' => _USEREXIST, default => _ERROR };
            add($twice);
            return;
        }
        deleteUserAvatar($olda);
        $data = ['aid' => intval(substr($admin[0], 0, 11)), 'note' => $pnote, 'points' => intval($pdiff)];
        if ($pdiff !== '' && !$pnt->addEvent('adjust', 'account', 'adjust:'.$pkey, (int)$uid, $data)) {
            setRedirect($afile.'.php?name=account&op=add&id='.$uid, false, 302, _POINTS_BADSAVE, true);
        }
        if ($mail && $chg && addFormMail('account', $email, _USERPASSWORD.' '.$uname, ['[login]' => $uname, '[pass]' => $pass])) $text = _MAIL_SEND;
        setRedirect($afile.'.php?name=account', false, 302, $text);
    } else {
        add($twice);
    }
}

function newuser(): void {
    global $db, $afile, $conf;
    $search = getVar('get', 'search', 'num', 2);
    $chng = trim(getVar('get', 'chng'));
    [$from, $where, $pars, $order] = getAccountScope('newuser');
    [$count, $upto] = array_map('intval', $db->getSqlQuery('SELECT COUNT(id), MAX(id) FROM '.$from.$where, $pars)->fetch(PDO::FETCH_NUM));
    $anum = getListLimit($count);
    $pages = max(1, (int)ceil($count / $anum));
    $num = min(max(1, getVar('get', 'num', 'num', 1)), $pages);
    $res = $db->getSqlQuery('SELECT id, name, email, regdate, code FROM '.$from.$where.' ORDER BY '.$order.' LIMIT '.(($num - 1) * $anum).', '.$anum, $pars);
    setHead();
    $back = 'name=account&op=newuser'.(($chng !== '') ? '&search='.$search.'&chng='.urlencode($chng) : '');
    $esc = static fn(string $text): string => filterTextHighlight(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $chng);
    $rows = [];
    while ([$uid, $name, $mail, $reg, $check] = $db->getSqlRow($res)) {
        $drop = getTplPostAction(['name' => 'account', 'op' => 'newdrop', 'id[]' => $uid, 'num' => $num] + ($chng !== '' ? ['search' => $search, 'chng' => $chng] : []),
            'trash', _ONDELETE);
        $rows[] = ['name' => (string)$name, 'drop' => $drop, 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $uid],
            ['is_truncate' => true, 'title_text' => (string)$name, 'content_html' => $esc((string)$name)],
            ['is_truncate' => true, 'title_text' => (string)$mail, 'content_html' => $esc((string)$mail)],
            ['is_truncate' => true, 'title_text' => (string)$check, 'has_content_text' => true, 'content_text' => (string)$check],
            ['is_col_date' => true, 'moment' => $reg],
            ['is_col_actions' => true, 'dial' => [
                ['href' => $conf['homeurl'].'/index.php?name=account&op=activate&user='.urlencode((string)$name).'&num='.urlencode((string)$check), 'icon_name' => 'power',
                    'title' => _ACTIVATE],
            ]],
        ]];
    }
    echo getTplAdminList([
        'head_html' => getTplAdminTabs(getAccountTabs() + ['tab' => 2, 'part' => [0, 2], 'subtitle_html' => getAccountSearch('newuser')]),
        'is_fixed' => true,
        'key' => 'account-new',
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _NICKNAME, 'is_truncate' => true],
            ['content' => _EMAIL, 'is_truncate' => true],
            ['content' => _CODE, 'is_truncate' => true],
            ['content' => _REG, 'is_col_date' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'href' => $afile.'.php?'.$back.'&',
        'page' => $num,
        'pages' => $pages,
        'count' => $count,
        'limit' => $anum,
        'upto' => $upto,
        'reset_url' => ($where !== '') ? $afile.'.php?name=account&op=newuser' : '',
        'is_calm' => $where === '',
    ]);
    setFoot();
}

function pointreset(): void {
    global $afile, $tpl;
    setHead();
    $cont = getTplAdminTabs(getAccountTabs() + ['subtitle_html' => getAccountSearch(), 'tab' => 3]);
    $rows = [
        [
            'label_html' => _POINTS,
            'label_id' => $labid = getFieldIds('', 'points')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid,
                'name' => 'points',
                'value' => '0',
                'options' => [
                    ['value' => '1', 'label' => _YES],
                    ['value' => '0', 'label' => _NO],
                ],
            ]),
        ],
        [
            'label_html' => _SIGNATURE,
            'label_id' => $labid = getFieldIds('', 'sig')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid,
                'name' => 'sig',
                'value' => '0',
                'options' => [
                    ['value' => '1', 'label' => _YES],
                    ['value' => '0', 'label' => _NO],
                ],
            ]),
        ],
        [
            'label_html' => _UWARNS,
            'label_id' => $labid = getFieldIds('', 'warnings')['label'],
            'field_html' => getTplRadioGroup(['labelledby' => $labid,
                'name' => 'warnings',
                'value' => '0',
                'options' => [
                    ['value' => '1', 'label' => _YES],
                    ['value' => '0', 'label' => _NO],
                ],
            ]),
        ],
    ];
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'account'],
            ['nameattr' => 'op', 'valueattr' => 'resave'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('account')],
        ],
        'content_html' => $tpl->getHtmlFrag('pane', ['icon' => 'arrow-counterclockwise', 'title' => _NULLPOINTS, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]),
        'submit_label' => _SAVE,
    ])]);
    echo $cont;
    setFoot();
}

# Debit every positive balance in batches; the operation id in the admin session is part of the event key, so a repeat resumes at the cursor and Point skips a written debit
function setPointsReset(): bool {
    global $db, $conf, $pnt, $admin;
    $skey = $conf['admin_c'].'-reset';
    $_SESSION[$skey] ??= ['id' => bin2hex(random_bytes(8)), 'cur' => 0];
    $aid = intval(substr($admin[0], 0, 11));
    $start = time();
    do {
        $list = [];
        $res = $db->getSqlQuery('SELECT id FROM '.PREFIX_DB.'_users WHERE id > :cur AND points > 0 ORDER BY id ASC LIMIT 500', ['cur' => $_SESSION[$skey]['cur']]);
        while ([$uid] = $db->getSqlRow($res)) $list[] = intval($uid);
        foreach ($list as $uid) {
            if (time() - $start > 20 || !$db->setSqlBegin()) return false;
            for ($part = 1, $done = true; $done && $part <= 5000; $part++) {
                [$bal] = $db->getSqlRow($db->getSqlQuery('SELECT points FROM '.PREFIX_DB.'_users WHERE id = :id FOR UPDATE', ['id' => $uid]));
                if ($bal < 1) break;
                $data = ['aid' => $aid, 'note' => 'reset', 'points' => -min(intval($bal), 1000000)];
                $done = $pnt->addEvent('adjust', 'account', 'reset:'.$_SESSION[$skey]['id'].':'.$uid.':'.$part, $uid, $data);
            }
            if (!$done || !$db->setSqlCommit()) {
                $db->setSqlRollback();
                return false;
            }
            $_SESSION[$skey]['cur'] = $uid;
        }
    } while (count($list) === 500);
    unset($_SESSION[$skey]);
    return true;
}

function resave(): void {
    global $db, $afile;
    $warn = !checkAdminPost('account');
    $points = getVar('post', 'points', 'num');
    $warnings = getVar('post', 'warnings', 'num');
    $sig = getVar('post', 'sig', 'num');
    if (!$warn) {
        if ($points == 1 && !setPointsReset()) setRedirect($afile.'.php?name=account&op=pointreset', false, 302, _POINTS_RESETMORE, true);
        if ($warnings == 1) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_users SET warnings = :zero', ['zero' => '0']);
        if ($sig == 1) $db->getSqlQuery('UPDATE '.PREFIX_DB.'_users SET sig = :empty', ['empty' => '']);
    }
    setRedirect($afile.'.php?name=account', false, 302, $warn ? _TOKENMISS : _SUCCSAVE, $warn);
}

function config(): void {
    global $afile, $conf, $tpl;
    setHead();
    $cont = getTplAdminTabs(getAccountTabs() + ['subtitle_html' => getAccountSearch(), 'tab' => 4]);
    $cont .= checkPerms(CONFIG_DIR.'/users.php');
    $minpassopts = [];
    for ($n = 3; $n <= 10; $n++) {
        $minpassopts[] = [
            'value_attr' => (string)$n,
            'label_text' => (string)$n,
            'is_selected' => $n == $conf['users']['minpass'],
        ];
    }
    $mega = static fn(int $size): string => rtrim(rtrim(number_format($size / 1048576, 2, '.', ''), '0'), '.');
    $face = [
        [
            'label_html' => _AUPLOAD,
            'label_id' => $labid = getFieldIds('', 'aupload')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'aupload',
                'value' => (string)$conf['users']['aupload'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_for' => 'f-adirectory',
            'label_html' => _ACCOUNT_ADIR,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'adirectory',
                'input_id' => 'f-adirectory',
                'value_attr' => (string)$conf['users']['adirectory'],
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-atypefile',
            'label_html' => _ATYPE,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'atypefile',
                'input_id' => 'f-atypefile',
                'value_attr' => (string)$conf['users']['atypefile'],
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-amaxsize',
            'label_html' => _FSIZE._FIN,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'amaxsize',
                'input_id' => 'f-amaxsize',
                'value_attr' => $mega((int)$conf['users']['amaxsize']),
                'input_attr' => 'min="0.01" step="0.01"',
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-awidth',
            'label_html' => _AWIDTH._AIN,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'awidth',
                'input_id' => 'f-awidth',
                'value_attr' => (string)$conf['users']['awidth'],
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-aheight',
            'label_html' => _AHEIGHT._AIN,
            'hint_html' => _UPLOADS_FIT,
            'hint_id' => 'f-aheight-hint',
            'field_html' => $tpl->getHtmlFrag('input', [
                'describedby' => 'f-aheight-hint',
                'itype' => 'number',
                'name_attr' => 'aheight',
                'input_id' => 'f-aheight',
                'value_attr' => (string)$conf['users']['aheight'],
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-aquota',
            'label_html' => _FSIZEALL._FIN,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'aquota',
                'input_id' => 'f-aquota',
                'value_attr' => $mega((int)($conf['users']['aquota'] ?? 536870912)),
                'input_attr' => 'min="0.01" step="0.01"',
                'is_config' => true,
            ]),
        ],
    ];
    $rows = [
        [
            'label_for' => 'f-minpass',
            'label_html' => _PASSWDLEN,
            'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'minpass', 'selectid' => 'f-minpass', 'options' => $minpassopts, 'is_config' => true]),
        ],
        [
            'label_for' => 'f-enter',
            'label_html' => _LOGINFL,
            'field_html' => $tpl->getHtmlFrag('select', [
                'name_attr' => 'enter',
                'selectid' => 'f-enter',
                'options' =>
                    [['value_attr' => '0', 'label_text' => _LOGINL, 'is_selected' => $conf['users']['enter'] == '0'],
                    ['value_attr' => '1', 'label_text' => _LOGINF, 'is_selected' => $conf['users']['enter'] == '1']],
                'is_config' => true,
            ]),
        ],
        [
            'label_html' => _NO_MAIL_REG,
            'label_id' => $labid = getFieldIds('', 'nomail')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'nomail',
                'value' => (string)$conf['users']['nomail'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _USERIPCHECK,
            'label_id' => $labid = getFieldIds('', 'check')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'check',
                'value' => (string)$conf['users']['check'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _REGACT,
            'label_id' => $labid = getFieldIds('', 'reg')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'reg',
                'value' => (string)$conf['users']['reg'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _SELTHEME,
            'label_id' => $labid = getFieldIds('', 'theme')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'theme',
                'value' => (string)$conf['users']['theme'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _PROFACT,
            'label_id' => $labid = getFieldIds('', 'prof')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'prof',
                'value' => (string)$conf['users']['prof'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _RULACT,
            'label_id' => $labid = getFieldIds('', 'rule')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid,
                'name' => 'rule',
                'value' => (string)$conf['users']['rule'],
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_for' => 'f-rules',
            'label_html' => _RULES,
            'field_html' => $tpl->getHtmlFrag('textarea', [
                'name_attr' => 'rules',
                'input_id' => 'f-rules',
                'value_text' => (string)$conf['users']['rules'],
                'rows_num' => 6,
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-nameb',
            'label_html' => _NAME_BLOCK,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text', 'name_attr' => 'nameb', 'input_id' => 'f-nameb', 'value_attr' => (string)$conf['users']['name_b'], 'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-mail',
            'label_html' => _MAIL_BLOCK,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'mail',
                'input_id' => 'f-mail',
                'value_attr' => (string)$conf['users']['mail_b'],
                'is_config' => true,
            ]),
        ],
    ];
    $boxes = $tpl->getHtmlFrag('pane', ['id' => 'acb-avatar', 'icon' => 'person-bounding-box', 'title' => _ACCOUNT_AVATAR,
        'content_html' => $tpl->getHtmlPart('div', ['rows' => $face])]);
    $boxes .= $tpl->getHtmlFrag('pane', ['id' => 'acb-entry', 'icon' => 'person-check', 'title' => _ACCOUNT_ENTRY, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]);
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'account'],
            ['nameattr' => 'op', 'valueattr' => 'save'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('account')],
        ],
        'content_html' => $boxes,
        'submit_label' => _SAVE,
    ])]);
    echo $cont;
    setFoot();
}

function save(): void {
    global $afile, $conf;
    $iswarn = !checkAdminPost('account');
    $text = $iswarn ? _TOKENMISS : _SUCCSAVE;
    $note = $iswarn ? '' : checkNumPost(['amaxsize' => [_FSIZE._FIN, 0.01, 1000000.0], 'aquota' => [_FSIZEALL._FIN, 0.01, 1000000.0], 'awidth' => [_AWIDTH._AIN, 1, 10000],
        'aheight' => [_AHEIGHT._AIN, 1, 10000]]);
    if ($note !== '') [$iswarn, $text] = [true, $note];
    if (!$iswarn) {
        $protect =['\n' => '', '\t' => '', '\r' => '', ' ' => ''];
        $types = implode(',', array_filter(explode(',', preg_replace('/[^a-z0-9,]/', '', strtolower(getVar('post', 'atypefile', 'raw', ''))) ?? '')));
        $bytes = static function (mixed $val, int $back): int {
            $num = (int)round(min((float)str_replace(',', '.', is_string($val) ? $val : '0'), 1e9) * 1048576);
            return ($num > 0) ? $num : $back;
        };
        $cont = [
            'adirectory' => getVar('post', 'adirectory', 'var', $conf['users']['adirectory'] ?? ''),
            'atypefile' => ($types !== '') ? $types : 'gif,jpg,jpeg,png',
            'amaxsize' => $bytes(getVar('post', 'amaxsize', 'raw', ''), 5242880),
            'aquota' => $bytes(getVar('post', 'aquota', 'raw', ''), 536870912),
            'awidth' => getVar('post', 'awidth', 'num', 256),
            'aheight' => getVar('post', 'aheight', 'num', 256),
            'minpass' => getVar('post', 'minpass', 'num'),
            'enter' => getVar('post', 'enter', 'num'),
            'aupload' => getVar('post', 'aupload', 'num'),
            'nomail' => getVar('post', 'nomail', 'num'),
            'check' => getVar('post', 'check', 'num'),
            'reg' => getVar('post', 'reg', 'num'),
            'theme' => getVar('post', 'theme', 'num'),
            'prof' => getVar('post', 'prof', 'num'),
            'rule' => getVar('post', 'rule', 'num'),
            'rules' => getVar('post', 'rules', 'text'),
            'name_b' => strtolower(strtr(getVar('post', 'nameb', 'text'), $protect)),
            'mail_b' => strtolower(strtr(getVar('post', 'mail', 'text'), $protect)),
        ];
        $iswarn = !setConfigFile('users.php', $cont);
        if ($iswarn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=account&op=config', false, 302, $text, $iswarn);
}

function newdrop(): void {
    global $db, $afile;
    $iswarn = !checkAdminPost('account');
    $act = static function (int $id) use ($db): bool {
        $res = $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_users_temp WHERE id = :id', ['id' => $id]);
        return $res && $res->rowCount() > 0;
    };
    [$from, $where, $pars] = getAccountScope('newuser', 'post');
    if (!$iswarn && setListPortion('id', $from, $where, $pars, $act)) exit;
    $ids = getVar('post', 'id[]', 'num');
    $done = !$iswarn && $ids;
    foreach ($done ? $ids : [] as $id) {
        if (!$act(intval($id))) $done = false;
    }
    $keep = array_filter(['op' => 'newuser', 'search' => getVar('post', 'search', 'num', 0), 'chng' => trim(getVar('post', 'chng')), 'num' => getVar('post', 'num', 'num', 0)]);
    setRedirect($afile.'.php?name=account&'.http_build_query($keep), false, 302, $iswarn ? _TOKENMISS : ($done ? _SUCCDELETE : _ERROR), !$done);
}

function delete(): void {
    global $db, $afile, $com, $prv;
    $iswarn = !checkAdminPost('account');
    $act = static function (int $id) use ($db, $com, $prv): bool {
        $ava = (string)($db->getSqlRow($db->getSqlQuery('SELECT avatar FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $id]))['avatar'] ?? '');
        $open = $db->setSqlBegin();
        $gone = $open ? $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_users WHERE id = :id', ['id' => $id]) : false;
        $ok = $gone && $gone->rowCount() > 0
            && $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_favorites WHERE uid = :id', ['id' => $id]) !== false
            && $db->getSqlQuery('DELETE FROM '.PREFIX_DB.'_user_oauth WHERE uid = :id', ['id' => $id]) !== false
            && (new Route($db))->deleteRoute('user', $id)
            && $com->deleteUser($id)
            && $prv->deleteUser($id)
            && $db->setSqlCommit();
        if ($open && !$ok) $db->setSqlRollback();
        if ($ok) deleteUserAvatar($ava);
        return $ok;
    };
    [$from, $where, $pars] = getAccountScope('', 'post');
    if (!$iswarn && setListPortion('u.id', $from, $where, $pars, $act)) exit;
    $ids = getVar('post', 'id[]', 'num');
    $done = !$iswarn && $ids;
    foreach ($done ? array_map('intval', $ids) : [] as $id) {
        if (!$act($id)) $done = false;
    }
    $keep = array_filter(['search' => getVar('post', 'search', 'num', 0), 'chng' => trim(getVar('post', 'chng')), 'grp' => getVar('post', 'grp', 'num', 0),
        'mail' => getVar('post', 'mail', 'var'), 'seen' => getVar('post', 'seen', 'var'), 'deed' => getVar('post', 'deed', 'var'),
        'pmax' => getVar('post', 'pmax', 'var'), 'num' => getVar('post', 'num', 'num', 0)]);
    setRedirect($afile.'.php?name=account&'.http_build_query($keep), false, 302, $iswarn ? _TOKENMISS : ($done ? _SUCCDELETE : _ERROR), !$done);
}

function oauthlist(): void {
    global $db, $afile, $conf, $tpl;
    $search = getVar('get', 'search', 'num', 2);
    $chng = trim(getVar('get', 'chng'));
    [$from, $where, $pars, $order] = getAccountScope('oauthlist');
    [$count, $upto] = array_map('intval', $db->getSqlQuery('SELECT COUNT(o.id), MAX(o.id) FROM '.$from.$where, $pars)->fetch(PDO::FETCH_NUM));
    $anum = getListLimit($count);
    $pages = max(1, (int)ceil($count / $anum));
    $num = min(max(1, getVar('get', 'num', 'num', 1)), $pages);
    $res = $db->getSqlQuery('SELECT o.id, o.uid, o.provider, o.puid, o.email, o.linked, o.lastlog, u.name FROM '.$from.$where.' ORDER BY '.$order
        .' LIMIT '.(($num - 1) * $anum).', '.$anum, $pars);
    setHead();
    $back = 'name=account&op=oauthlist'.(($chng !== '') ? '&search='.$search.'&chng='.urlencode($chng) : '');
    $esc = static fn(string $text): string => filterTextHighlight(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $chng);
    $rows = [];
    while ([$oid, $uid, $prov, $puid, $mail, $linked, $lastlog, $name] = $db->getSqlRow($res)) {
        $prov = (string)$prov;
        $drop = getTplPostAction(['name' => 'account', 'op' => 'oauthunlink', 'id[]' => $oid, 'num' => $num] + ($chng !== '' ? ['search' => $search, 'chng' => $chng] : []),
            'trash', _ONDELETE);
        $rows[] = ['name' => ucfirst($prov).(($name !== null) ? ' · '.$name : ''), 'drop' => $drop, 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $uid],
            ['is_truncate' => true, 'title_text' => (string)$name, 'content_html' => ($name !== null)
                ? $tpl->getHtmlFrag('link', ['href' => $afile.'.php?name=account&op=add&id='.$uid, 'title' => _FULLEDIT, 'label_html' => $esc((string)$name)]) : _NO],
            ['content_html' => $esc(ucfirst($prov))],
            ['is_truncate' => true, 'title_text' => (string)$puid, 'has_content_text' => true, 'content_text' => (string)$puid],
            ['is_truncate' => true, 'title_text' => (string)$mail, 'content_html' => $esc((string)$mail)],
            ['is_col_date' => true, 'moment' => $linked],
            ['is_col_date' => true, 'moment' => $lastlog],
            ['is_col_actions' => true, 'dial' => []],
        ]];
    }
    echo getTplAdminList([
        'head_html' => getTplAdminTabs(getAccountTabs() + ['tab' => -1, 'part' => [0, 2], 'subtitle_html' => getAccountSearch('oauthlist')]),
        'is_fixed' => true,
        'key' => 'account-oauth',
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _NICKNAME, 'is_truncate' => true],
            ['content' => _OAUTH_PROVIDER],
            ['content' => 'ID', 'is_truncate' => true],
            ['content' => _EMAIL, 'is_truncate' => true],
            ['content' => _REG, 'is_col_date' => true],
            ['content' => _LAST_VISIT, 'is_col_date' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'href' => $afile.'.php?'.$back.'&',
        'page' => $num,
        'pages' => $pages,
        'count' => $count,
        'limit' => $anum,
        'upto' => $upto,
        'reset_url' => ($where !== '') ? $afile.'.php?name=account&op=oauthlist' : '',
    ]);
    setFoot();
}

function oauthunlink(): void {
    global $db, $afile, $admin;
    $iswarn = !checkAdminPost('account');
    $act = static function (int $id) use ($db, $admin): bool {
        $link = $db->getSqlRow($db->getSqlQuery('SELECT uid, provider FROM '.PREFIX_DB.'_user_oauth WHERE id = :id', ['id' => $id]));
        if (!$link || Oauth::deleteLink(intval($link['uid']), (string)$link['provider'], true) !== '') return false;
        Logger::addOauth('info', 'oauth_admin_unlink', ['prov' => (string)$link['provider'], 'uid' => intval($link['uid']), 'actor' => (int)($admin[0] ?? 0)]);
        return true;
    };
    [$from, $where, $pars] = getAccountScope('oauthlist', 'post');
    if (!$iswarn && setListPortion('o.id', $from, $where, $pars, $act)) exit;
    $ids = getVar('post', 'id[]', 'num');
    $done = !$iswarn && $ids;
    foreach ($done ? array_map('intval', $ids) : [] as $id) {
        if (!$act($id)) $done = false;
    }
    $keep = array_filter(['op' => 'oauthlist', 'search' => getVar('post', 'search', 'num', 0), 'chng' => trim(getVar('post', 'chng')), 'num' => getVar('post', 'num', 'num', 0)]);
    setRedirect($afile.'.php?name=account&'.http_build_query($keep), false, 302, $iswarn ? _TOKENMISS : ($done ? _SUCCDELETE : _ERROR), !$done);
}

function info(): void {
    setTplAdminInfoPage(getAccountTabs() + ['subtitle_html' => getAccountSearch()]);
}

switch ($op) {
    default: account(); break;
    case 'add': add(); break;
    case 'addsave': addsave(); break;
    case 'newuser': newuser(); break;
    case 'newdrop': newdrop(); break;
    case 'delete': delete(); break;
    case 'pointreset': pointreset(); break;
    case 'resave': resave(); break;
    case 'config': config(); break;
    case 'save': save(); break;
    case 'oauthlist': oauthlist(); break;
    case 'oauthunlink': oauthunlink(); break;
    case 'info': info(); break;
}
