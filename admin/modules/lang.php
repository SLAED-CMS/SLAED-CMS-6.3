<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !isAdmin(true)) die('Illegal file access');


function getLangPath(string $mod = '', string $typ = ''): string {
    $base = BASE_DIR;
    $module = $mod ? '/modules/'.$mod : '';
    $type = $typ ? '/'.$typ : '';
    return $base.$module.$type.'/lang';
}

function getLangConstants(string $file): array {
    if (!is_file($file)) return [];
    preg_match_all('#define\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1\s*,\s*([\'"])((?:\\\\.|(?!\3).)*)\3\s*\);#s', (string)file_get_contents($file), $found);
    $unesc = static fn(string $val): string => strtr($val, ['\\\\' => '\\', '\\\'' => '\'', '\\"' => '"']);
    $list = [];
    $ci = count($found[2]);
    for ($i = 0; $i < $ci; $i++) {
        $list[$unesc($found[2][$i])] = $unesc($found[4][$i]);
    }
    return $list;
}

function lang(): void {
    global $conf, $afile, $tpl;
    $modbase = [];
    $who_view = [];
    foreach ($conf['modules'] as $ttl => $info) {
        $modbase[$ttl] = !empty($info['active']) ? 1 : 0;
        $view = (int)($info['view'] ?? 0);
        if ($view === 0) {
            $who_view[$ttl] = _MVALL;
        } elseif ($view === 1) {
            $who_view[$ttl] = _MVUSERS;
        } elseif ($view === 2) {
            $who_view[$ttl] = _MVADMIN;
        }
    }
    $rows = [['name' => _SYSTEM, 'cells' => [
        ['is_col_id' => true, 'has_content_text' => true, 'content_text' => '1'],
        ['has_content_text' => true, 'content_text' => _SYSTEM],
        ['has_content_text' => true, 'content_text' => _ALL],
        ['has_content_text' => true, 'content_text' => _MVALL],
        ['is_col_status' => true, 'stat' => ['is_on' => true]],
        ['is_col_actions' => true, 'content_html' => $tpl->getHtmlFrag('dial', ['dial_title' => _FUNCTIONS, 'dial' => [
            ['href' => $afile.'.php?name=lang&op=fileedit&typ=admin', 'icon_name' => 'person-gear', 'title' => _FULLEDIT.': '._ADMIN],
            ['href' => $afile.'.php?name=lang&op=fileedit', 'icon_name' => 'puzzle', 'title' => _FULLEDIT.': '._MODUL, 'is_edit' => true],
        ]])],
    ]]];
    $mod = [];
    foreach (scandir(BASE_DIR.'/modules') as $file) {
        if ($file !== '.' && $file !== '..' && is_dir(BASE_DIR.'/modules/'.$file) && is_file(BASE_DIR.'/modules/'.$file.'/index.php')) $mod[] = $file;
    }
    sort($mod);
    foreach ($mod as $i => $one) {
        $path = BASE_DIR.'/modules/'.$one;
        $items = [];
        $link = $afile.'.php?name=lang&op=fileedit&mod='.$one;
        if (is_dir($path.'/admin/lang')) $items[] = ['href' => $link.'&typ=admin', 'icon_name' => 'person-gear', 'title' => _FULLEDIT.': '._ADMIN];
        if (is_dir($path.'/lang')) $items[] = ['href' => $link, 'icon_name' => 'puzzle', 'title' => _FULLEDIT.': '._MODUL, 'is_edit' => true];
        $rows[] = ['name' => getModuleName($one), 'cells' => [
            ['is_col_id' => true, 'has_content_text' => true, 'content_text' => $i + 2],
            ['is_truncate' => true, 'title_text' => getModuleName($one), 'has_content_text' => true, 'content_text' => getModuleName($one)],
            ['is_truncate' => true, 'title_text' => $one, 'has_content_text' => true, 'content_text' => $one],
            ['has_content_text' => true, 'content_text' => $who_view[$one] ?? _MVALL],
            ['is_col_status' => true, 'stat' => ['is_on' => !empty($modbase[$one])]],
            ['is_col_actions' => true, 'content_html' => $tpl->getHtmlFrag('dial', ['dial_title' => _FUNCTIONS, 'dial' => $items])],
        ]];
    }
    setHead();
    echo getTplAdminList([
        'head_html' => getTplAdminTabs(['ops' => ['name=lang', 'name=lang&op=config', 'name=lang&op=info'], 'tabs' => [_HOME, _PREFERENCES, _MANUAL], 'part' => [0]]),
        'note_html' => $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _UPDATE_LANGS]),
        'is_fixed' => true,
        'head' => [
            ['content' => _ID, 'is_col_id' => true],
            ['content' => _NAME, 'is_truncate' => true],
            ['content' => _MODUL, 'is_truncate' => true],
            ['content' => _ACCESS],
            ['content' => _STATUS, 'is_col_status' => true, 'is_head_status' => true],
            ['content' => _FUNCTIONS, 'is_col_actions' => true, 'nosort' => true],
        ],
        'rows' => $rows,
        'count' => count($rows),
    ]);
    setFoot();
}

function fileedit(): void {
    global $afile, $conf, $tpl;
    $mod = getVar('get', 'mod', 'var', '');
    $typ = getVar('get', 'typ', 'var', '');
    $page = getVar('get', 'page', 'num', 1);
    $per_page = $conf['lang']['per_page'] ?? 100;
    $lng_cn = [];
    $cnst_arr = [];
    $lang_path = getLangPath($mod, $typ);
    if (!is_dir($lang_path)) setRedirect($afile.'.php?name=lang', false, 302, _NONE_FOUND, true);
    setHead();
    $cont = getTplAdminTabs(['ops' => ['name=lang', 'name=lang&op=config', 'name=lang&op=info'], 'tabs' => [_HOME, _PREFERENCES, _MANUAL]]);
    $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => _UPDATE_LANGS]);
    foreach (scandir($lang_path) as $file) {
        if (preg_match('#^(.+)\.php#', $file, $matches)) $lng_cn[] = $matches[1];
    }
    $cj = count($lng_cn);
    for ($j = 0; $j < $cj; $j++) {
        $lng_src = $lang_path.'/'.$lng_cn[$j].'.php';
        $cont .= checkPerms($lng_src);
        $vals = getLangConstants($lng_src);
        $lng_arr[$lng_cn[$j]] = $vals;
        $cnst_arr = array_merge($cnst_arr, array_fill_keys(array_keys($vals), ''));
    }
    $cnst_arr = array_keys($cnst_arr);
    sort($cnst_arr);
    $total = count($cnst_arr);
    $total_pages = max(1, (int)ceil($total / $per_page));
    $page = max(1, min($page, $total_pages));
    $offset = ($page - 1) * $per_page;
    $groups = [];
    $ci = min($per_page, $total - $offset);
    for ($i = 0; $i < $ci; $i++) {
        $idx = $offset + $i;
        $n = $idx + 1;
        $valc = isset($cnst_arr[$idx]) ? $cnst_arr[$idx] : '';
        $rows = [[
            'label_for' => 'f-cnst-'.$i,
            'label_html' => _CONST,
            'is_lang_edit' => true,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'input_id' => 'f-cnst-'.$i,
                'name_attr' => 'cnst['.$i.']',
                'value_attr' => $valc,
                'placeholder_text' => _CONST,
                'is_form_control' => true,
            ]),
        ]];
        $cj = count($lng_cn);
        for ($j = 0; $j < $cj; $j++) {
            $val = $valc ? trim((string)($lng_arr[$lng_cn[$j]][$valc] ?? '')) : '';
            if ($lng_cn[$j] == $conf['lang']['lang']) {
                $class = 'from_'.$i;
                $btn = '';
            } else {
                $class = 'to_'.$i.'-'.$j;
                $floc = substr($conf['lang']['lang'], 0, 2);
                $tloc = substr($lng_cn[$j], 0, 2);
                $btn = $tpl->getHtmlFrag('button', [
                    'label' => _OK,
                    'icon_name' => 'translate',
                    'button_attr' => ' title="'.htmlspecialchars(_EAUTOTR, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        .'" onclick="TranslateLang(\'from_'.$i.'\', \'to_'.$i.'-'.$j.'\', \''.$floc.'-'.$tloc.'\', \''._ERRORTR.'\', \''.$conf['lang']['key'].'\');"',
                ]);
            }
            $rows[] = [
                'label_for' => 'f-lng-'.$j.'-'.$i,
                'label_html' => getLangName($lng_cn[$j]),
                'is_lang_edit' => true,
                'field_html' => $tpl->getHtmlFrag('input', [
                    'itype' => 'text',
                    'input_id' => 'f-lng-'.$j.'-'.$i,
                    'name_attr' => 'lng['.$lng_cn[$j].']['.$i.']',
                    'value_attr' => $val,
                    'placeholder_text' => getLangName($lng_cn[$j]),
                    'is_form_control' => true,
                    'translate_target' => $class,
                ]).$btn,
            ];
        }
        $groups[] = $tpl->getHtmlFrag('pane', ['icon' => 'translate', 'title' => _CONST.' '.$n, 'facts' => $valc ? [['text' => $valc]] : [],
            'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]);
    }
    $pager = getPageNumbers('', $total, $total_pages, $per_page, 'name=lang&op=fileedit&mod='.urlencode($mod).'&typ='.urlencode($typ).'&', 0, $page, '', 'page');
    $form = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => array_merge(
            array_map(static fn($code) => ['nameattr' => 'lcn[]', 'valueattr' => $code], $lng_cn),
            [
                ['nameattr' => 'typ', 'valueattr' => $typ],
                ['nameattr' => 'mod', 'valueattr' => $mod],
                ['nameattr' => 'rows', 'valueattr' => (string)$ci],
                ['nameattr' => 'page', 'valueattr' => (string)$page],
                ['nameattr' => 'name', 'valueattr' => 'lang'],
                ['nameattr' => 'op', 'valueattr' => 'save'],
                ['nameattr' => 'refer', 'valueattr' => '1'],
                ['nameattr' => 'token', 'valueattr' => getSiteToken('lang')],
            ]
        ),
        'content_html' => implode('', $groups).$pager,
        'submit_label' => _SAVE,
    ]);
    echo $cont.$tpl->getHtmlPart('box', ['content_html' => $form]);
    setFoot();
}

function save(): void {
    global $afile;
    $warn = !checkAdminPost('lang');
    $mod = getVar('post', 'mod', 'var', '');
    $typ = getVar('post', 'typ', 'var', '');
    $locs = getVar('post', 'lcn[]', 'var', []);
    $page = getVar('post', 'page', 'num', 1);
    $rows = getVar('post', 'rows', 'num', 0);
    $path = getLangPath($mod, $typ);
    $gone = [];
    $fail = [];
    if (!$warn && $rows) {
        foreach ($locs as $loc) {
            $file = $path.'/'.$loc.'.php';
            $keep = getLangConstants($file);
            for ($i = 0; $i < $rows; $i++) {
                $cons = getVar('post', 'cnst['.$i.']', 'var', '');
                $cont = getVar('post', 'lng['.$loc.']['.$i.']', '', '');
                if ($cons !== '' && $cont === '' && ($keep[trim($cons)] ?? '') !== '') $gone[] = trim($cons).' ('.$loc.')';
                if ($cons === '' || $cont === '') continue;
                $keep[trim($cons)] = trim(str_replace(['<?php', '?>', "\r", "\n"], ['&lt;?php', '?&gt;', '', ''], $cont));
            }
            $body = '<?php'."\n".'# Author: Eduard Laas'."\n".'# 2005 - '.date('Y').' SLAED'."\n".'# License: MIT'."\n".'# Website: slaed.net'."\n\n";
            foreach ($keep as $cons => $cont) {
                $body .= 'define(\''.addcslashes((string)$cons, "\\'").'\',\''.addcslashes((string)$cont, "\\'").'\');'."\n";
            }
            if (!setConfigSource($file, $body)) $fail[] = $loc;
        }
    }
    $text = implode(' ', array_filter([$fail ? sprintf(_LANG_NOWRITE, implode(', ', $fail)) : '', $gone ? sprintf(_LANG_EMPTY, implode(', ', $gone)) : '']));
    $url = $afile.'.php?name=lang&op=fileedit&mod='.urlencode($mod).'&typ='.urlencode($typ).'&page='.$page;
    setRedirect($url, false, 302, $warn ? _TOKENMISS : (($text !== '') ? $text : _SUCCSAVE), $warn || $text !== '');
}

function config(): void {
    global $afile, $conf, $tpl;
    setHead();
    $cont = getTplAdminTabs(['ops' => ['name=lang', 'name=lang&op=config', 'name=lang&op=info'], 'tabs' => [_HOME, _PREFERENCES, _MANUAL], 'tab' => 1]);
    $cont .= checkPerms(CONFIG_DIR.'/lang.php');
    $s_lang = $tpl->getHtmlFrag('select', ['name_attr' => 'lang', 'selectid' => 'f-lang', 'options' => getTplLanguageOptions($conf['lang']['lang'], 1), 'is_config' => true]);
    $rows = [
        [
            'label_for' => 'f-key',
            'label_html' => _LANGKEY,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'text',
                'name_attr' => 'key',
                'input_id' => 'f-key',
                'value_attr' => (string)$conf['lang']['key'],
                'is_config' => true,
            ]),
        ],
        ['label_for' => 'f-lang', 'label_html' => _LANGTR, 'field_html' => $s_lang],
        [
            'label_for' => 'f-count',
            'label_html' => _LANGCOUNT,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'count',
                'input_id' => 'f-count',
                'value_attr' => (string)$conf['lang']['count'],
                'is_config' => true,
            ]),
        ],
        [
            'label_for' => 'f-per-page',
            'label_html' => _LANG_PERPAGE,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number',
                'name_attr' => 'per_page',
                'input_id' => 'f-per-page',
                'value_attr' => (string)($conf['lang']['per_page'] ?? 100),
                'is_config' => true,
            ]),
        ],
    ];
    $confv = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'lang'],
            ['nameattr' => 'op', 'valueattr' => 'configsave'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('lang')],
        ],
        'content_html' => $tpl->getHtmlFrag('pane', ['icon' => 'sliders', 'title' => _GENPREF, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $rows])]),
        'submit_label' => _SAVE,
    ]);
    echo $cont.$tpl->getHtmlPart('box', ['content_html' => $confv]);
    setFoot();
}

function configsave(): void {
    global $afile, $conf;
    $warn = !checkAdminPost('lang');
    $text = $warn ? _TOKENMISS : _SUCCSAVE;
    $note = $warn ? '' : checkNumPost(['count' => [_LANGCOUNT, 0, 1000], 'per_page' => [_LANG_PERPAGE, 1, 1000]]);
    if ($note !== '') [$warn, $text] = [true, $note];
    if (!$warn) {
        $cont = [
            'key' => getVar('post', 'key', 'text', ''),
            'lang' => getVar('post', 'lang', 'var', $conf['lang']['lang']),
            'count' => getVar('post', 'count', 'num', 0),
            'per_page' => getVar('post', 'per_page', 'num', 100)
        ];
        $warn = !setConfigFile('lang.php', $cont, $conf['lang']);
        if ($warn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=lang&op=config', false, 302, $text, $warn);
}

function info(): void {
    setTplAdminInfoPage([
        'ops' => ['name=lang', 'name=lang&op=config', 'name=lang&op=info'],
        'tabs' => [_HOME, _PREFERENCES, _MANUAL],
    ]);
}

switch ($op) {
    default: lang(); break;
    case 'fileedit': fileedit(); break;
    case 'save': save(); break;
    case 'config': config(); break;
    case 'configsave': configsave(); break;
    case 'info': info(); break;
}
