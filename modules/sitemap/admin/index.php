<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !is_admin_modul('sitemap')) die('Illegal file access');

# The tabs of the module with their keys kept, so the active one keeps its number when the template tab drops for an admin below the superadmin
function getSitemapTabs(int $tab): array {
    $ops = ['name=sitemap', 'name=sitemap&op=xsledit', 'name=sitemap&op=config', 'name=sitemap&op=info'];
    $tabs = [_HOME, _TEMPLATE, _PREFERENCES, _MANUAL];
    if (!isAdmin(true)) unset($ops[1], $tabs[1]);
    return ['ops' => $ops, 'tabs' => $tabs, 'tab' => $tab];
}

function getSitemapFreqSelect(string $name, string $value): string {
    global $tpl;
    $opts = [];
    foreach ([
        '0' => _NO, 'always' => _ALWAYS, 'hourly' => _HOURLY, 'daily' => _DAILY, 'weekly' => _WEEKLY,
        'monthly' => _MONTHLY, 'yearly' => _YEARLY, 'never' => _NEVER,
    ] as $key => $label) {
        $opts[] = [
            'value_attr' => (string)$key,
            'label_text' => $label,
            'is_selected' => $value === (string)$key,
        ];
    }
    return $tpl->getHtmlFrag('select', [
        'name_attr' => $name,
        'selectid' => 'f-'.$name,
        'is_config' => true,
        'options' => $opts,
    ]);
}

function getSitemapPrioritySelect(string $name, string $value): string {
    global $tpl;
    $opts = [];
    foreach (['1.0', '0.9', '0.8', '0.7', '0.6', '0.5', '0.4', '0.3', '0.2', '0.1', '0'] as $val) {
        $opts[] = [
            'value_attr' => $val,
            'label_text' => $val,
            'is_selected' => $value === $val,
        ];
    }
    return $tpl->getHtmlFrag('select', [
        'name_attr' => $name,
        'selectid' => 'f-'.$name,
        'is_config' => true,
        'options' => $opts,
    ]);
}

function sitemap(): void {
    global $afile, $conf, $tpl;
    setHead();
    $file = 'sitemap.xml';
    $cont = getTplAdminTabs(getSitemapTabs(0));
    $cont .= checkPerms(PUBLIC_DIR.'/'.$file);
    $conts = is_readable(PUBLIC_DIR.'/'.$file) ? file_get_contents(PUBLIC_DIR.'/'.$file) : '';
    $f = 0;
    $asize = 0;
    $urls = 0;
    $items = [];
    foreach (glob(PUBLIC_DIR.'/sitemap*.xml*') ?: [] as $cfile) {
        $cont .= checkPerms($cfile);
        $handle = fopen($cfile, 'rb');
        $n = 0;
        if ($handle) {
            while (!feof($handle)) {
                $bufer = fread($handle, 1048576);
                $n += substr_count($bufer, '</loc>');
            }
            fclose($handle);
        }
        $size = filesize($cfile);
        $items[] = ['label' => basename($cfile), 'text' => date(_TIMESTRING, filemtime($cfile)).' · '.filterSize($size).' · '._URLS.': '.filterDecimal($n, 0)];
        $f++;
        $asize += $size;
        $urls += $n;
    }
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlFrag('metric-list', ['items' => [
        ['label' => _FILE_M, 'value' => filterDecimal($f, 0), 'icon' => 'files'],
        ['label' => _FILE_S, 'value' => filterSize($asize), 'icon' => 'hdd'],
        ['label' => _URLS, 'value' => filterDecimal($urls, 0), 'icon' => 'link-45deg'],
    ]]).$tpl->getHtmlFrag('kv-list', ['items' => array_merge([['label' => _ADDRESS, 'text' => $conf['homeurl'].'/'.$file]], $items)])]);
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'sitemap'],
            ['nameattr' => 'op', 'valueattr' => 'add'],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('sitemap')],
        ],
        'content_html' => Editor::getCode([
            'id' => 'code',
            'label' => _FILE.': '.$file,
            'lang' => 'xml',
            'text' => str_replace('&', '&amp;', $conts),
        ]),
        'submit_label' => _UPDATE,
        'icon_name' => 'arrow-repeat',
    ])]);
    echo $cont;
    setFoot();
}

function add(): void {
    global $afile;
    $iswarn = !checkAdminPost('sitemap');
    $text = $iswarn ? _TOKENMISS : _SUCCSAVE;
    if (!$iswarn) {
        $result = addSchedulerRun('sitemap', 'manual');
        if (($result['status'] ?? '') !== 'success') {
            $iswarn = true;
            $mess = trim((string)($result['message'] ?? ''));
            $text = ($mess !== '') ? $mess : (string)($result['status'] ?? '');
        }
    }
    setRedirect($afile.'.php?name=sitemap', false, 302, $text, $iswarn);
}

function getXslForm(string $text, string $ver, string $note = ''): string {
    global $afile, $tpl;
    $file = SITEMAP_DIR.'/sitemap.xsl';
    $cont = getTplAdminTabs(getSitemapTabs(1));
    $cont .= checkPerms($file);
    if ($note !== '') $cont .= $tpl->getHtmlFrag('alert', ['is_warn' => true, 'text' => $note]);
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlFrag('alert', ['is_warn' => false, 'text' => sprintf(_XSL_INFO, $file)])]);
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php',
        'hidden' => [
            ['nameattr' => 'name', 'valueattr' => 'sitemap'],
            ['nameattr' => 'op', 'valueattr' => 'xslsave'],
            ['nameattr' => 'ver', 'valueattr' => $ver],
            ['nameattr' => 'token', 'valueattr' => getSiteToken('sitemap')],
        ],
        'content_html' => Editor::getCode([
            'id' => 'code',
            'name' => 'template',
            'label' => _FILE.': '.$file,
            'lang' => 'xml',
            'text' => $text,
        ]),
        'submit_label' => _SAVE,
    ])]);
    return $cont;
}

function xsledit(): void {
    global $afile;
    if (!isAdmin(true)) setRedirect($afile.'.php?name=sitemap', false, 302, _ACCESSDENIED, true);
    $file = SITEMAP_DIR.'/sitemap.xsl';
    setHead();
    echo getXslForm(is_readable($file) ? (string)file_get_contents($file) : '', is_file($file) ? (string)sha1_file($file) : '');
    setFoot();
}

function xslsave(): void {
    global $afile;
    if (!isAdmin(true)) setRedirect($afile.'.php?name=sitemap', false, 302, _ACCESSDENIED, true);
    $iswarn = !checkAdminPost('sitemap');
    $file = SITEMAP_DIR.'/sitemap.xsl';
    $template = getVar('post', 'template', 'raw', '');
    if ($iswarn || $template === '') setRedirect($afile.'.php?name=sitemap&op=xsledit', false, 302, $iswarn ? _TOKENMISS : _CERROR1, true);
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) setRedirect($afile.'.php?name=sitemap&op=xsledit', false, 302, _ERROR_UP, true);
    $man = getAdminFileManager('system');
    $path = getAdminFileRel($file);
    $ver = getVar('post', 'ver', 'word', '');
    $res = ($ver === '') ? $man->addFileEntry($path) : ['ok' => true, 'error' => ''];
    if ($res['ok']) $res = $man->setFileBody($path, $template, ($ver === '') ? sha1('') : $ver);
    if (in_array($res['error'], ['conflict', 'exists'], true)) {
        http_response_code(409);
        setHead();
        echo getXslForm($template, (string)sha1_file($file), _UPLOADS_STALE);
        setFoot();
        return;
    }
    setRedirect($afile.'.php?name=sitemap&op=xsledit', false, 302, $res['ok'] ? _SUCCSAVE : _ERROR_UP, !$res['ok']);
}

function config(): void {
    global $afile, $conf, $tpl;
    setHead();
    $cont = getTplAdminTabs(getSitemapTabs(2));
    $cont .= checkPerms(CONFIG_DIR.'/sitemap.php');
    $yesno = static fn(string $name, int|string $value, string $lbl = ''): string => getTplRadioGroup([
        'name' => $name,
        'value' => $value,
        'labelledby' => $lbl,
        'options' => [
            ['value' => '1', 'label' => _YES],
            ['value' => '0', 'label' => _NO],
        ],
    ]);
    $types = [];
    $hidden = [
        ['nameattr' => 'name', 'valueattr' => 'sitemap'],
        ['nameattr' => 'op', 'valueattr' => 'configsave'],
        ['nameattr' => 'token', 'valueattr' => getSiteToken('sitemap')],
    ];
    foreach (getNodeTypeMap() as $name => $type) {
        $types[] = ['name_attr' => 'ntype[]', 'value_attr' => $name, 'is_checked' => $type->settings['integrations']['sitemap'],
            'label_text' => getModuleName($name)];
        $hidden[] = ['nameattr' => 'ver['.$name.']', 'valueattr' => (string)$type->version];
    }
    $mods = array_values(array_diff(scandir(BASE_DIR.'/modules') ?: [], ['.', '..', 'node']));
    $scope = [
        ['label_html' => _MODULES, 'label_id' => $labid = getFieldIds('', 'mod')['label'], 'field_html' => getTplModuleChecks('mod', $conf['sitemap']['mod'] ?? '', $mods, $labid),
            'is_full' => true],
        ...($types ? [['label_html' => _NODE, 'label_id' => $tid = getFieldIds('', 'ntype')['label'],
            'field_html' => $tpl->getHtmlFrag('check-list', ['labelledby' => $tid, 'items' => $types]), 'is_full' => true]] : []),
        ['label_html' => _MAP_GEN_H, 'label_id' => $labid = getFieldIds('', 'gen_h')['label'], 'field_html' => $yesno('gen_h', $conf['sitemap']['gen_h'] ?? 0, $labid)],
        ['label_html' => _MAP_GEN_M, 'label_id' => $labid = getFieldIds('', 'gen_m')['label'], 'field_html' => $yesno('gen_m', $conf['sitemap']['gen_m'] ?? 0, $labid)],
        ['label_html' => _MAP_GEN_C, 'label_id' => $labid = getFieldIds('', 'gen_c')['label'], 'field_html' => $yesno('gen_c', $conf['sitemap']['gen_c'] ?? 0, $labid)],
        ['label_html' => _MAP_GEN_P, 'label_id' => $labid = getFieldIds('', 'gen_p')['label'], 'field_html' => $yesno('gen_p', $conf['sitemap']['gen_p'] ?? 0, $labid)],
    ];
    $file = [
        ['label_html' => _MAP_AUTO, 'label_id' => $labid = getFieldIds('', 'auto')['label'], 'field_html' => $yesno('auto', $conf['sitemap']['auto'] ?? 0, $labid)],
        [
            'label_for' => 'f-auto-t', 'label_html' => _MAP_AUTO_T,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number', 'name_attr' => 'auto_t', 'input_id' => 'f-auto-t', 'value_attr' => (string)intval(($conf['sitemap']['auto_t'] ?? 0) / 3600),
                'is_config' => true,
            ]),
        ],
        ['label_html' => _MAP_XSL, 'label_id' => $labid = getFieldIds('', 'xsl')['label'], 'field_html' => $yesno('xsl', $conf['sitemap']['xsl'] ?? 0, $labid)],
        ['label_html' => _MAP_SITE, 'label_id' => $labid = getFieldIds('', 'txt')['label'], 'field_html' => $yesno('txt', $conf['sitemap']['txt'] ?? 0, $labid)],
        [
            'label_for' => 'f-top', 'label_html' => _MAP_TOP,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number', 'name_attr' => 'top', 'input_id' => 'f-top', 'value_attr' => (string)intval($conf['sitemap']['top'] ?? 5), 'is_config' => true,
            ]),
        ],
    ];
    $freq = [
        ['label_for' => 'f-fr_h', 'label_html' => _MAP_FR_H, 'field_html' => getSitemapFreqSelect('fr_h', (string)($conf['sitemap']['fr_h'] ?? '0'))],
        ['label_for' => 'f-fr_m', 'label_html' => _MAP_FR_M, 'field_html' => getSitemapFreqSelect('fr_m', (string)($conf['sitemap']['fr_m'] ?? '0'))],
        ['label_for' => 'f-fr_c', 'label_html' => _MAP_FR_C, 'field_html' => getSitemapFreqSelect('fr_c', (string)($conf['sitemap']['fr_c'] ?? '0'))],
        ['label_for' => 'f-fr_p', 'label_html' => _MAP_FR_P, 'field_html' => getSitemapFreqSelect('fr_p', (string)($conf['sitemap']['fr_p'] ?? '0'))],
    ];
    $prio = [
        ['label_for' => 'f-pr_h', 'label_html' => _MAP_PR_H, 'field_html' => getSitemapPrioritySelect('pr_h', (string)($conf['sitemap']['pr_h'] ?? '0'))],
        ['label_for' => 'f-pr_m', 'label_html' => _MAP_PR_M, 'field_html' => getSitemapPrioritySelect('pr_m', (string)($conf['sitemap']['pr_m'] ?? '0'))],
        ['label_for' => 'f-pr_c', 'label_html' => _MAP_PR_C, 'field_html' => getSitemapPrioritySelect('pr_c', (string)($conf['sitemap']['pr_c'] ?? '0'))],
        ['label_for' => 'f-pr_p', 'label_html' => _MAP_PR_P, 'field_html' => getSitemapPrioritySelect('pr_p', (string)($conf['sitemap']['pr_p'] ?? '0'))],
    ];
    $date = [
        ['label_html' => _MAP_DAT_H, 'label_id' => $labid = getFieldIds('', 'dat_h')['label'], 'field_html' => $yesno('dat_h', $conf['sitemap']['dat_h'] ?? 0, $labid)],
        ['label_html' => _MAP_DAT_M, 'label_id' => $labid = getFieldIds('', 'dat_m')['label'], 'field_html' => $yesno('dat_m', $conf['sitemap']['dat_m'] ?? 0, $labid)],
        ['label_html' => _MAP_DAT_C, 'label_id' => $labid = getFieldIds('', 'dat_c')['label'], 'field_html' => $yesno('dat_c', $conf['sitemap']['dat_c'] ?? 0, $labid)],
        ['label_html' => _MAP_DAT_P, 'label_id' => $labid = getFieldIds('', 'dat_p')['label'], 'field_html' => $yesno('dat_p', $conf['sitemap']['dat_p'] ?? 0, $labid)],
    ];
    $boxes = '';
    foreach ([['diagram-3', _MAP_SCOPE, $scope], ['file-earmark-text', _MAP_FILE, $file], ['clock-history', _CHANGEFREQ, $freq], ['sort-numeric-down', _PRIORITY, $prio],
        ['calendar-check', _MAP_DATE, $date]] as [$icon, $title, $rows]) {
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

function configsave(): void {
    global $afile, $conf;
    $iswarn = !checkAdminPost('sitemap');
    $text = $iswarn ? _TOKENMISS : _SUCCSAVE;
    $note = $iswarn ? '' : checkNumPost(['auto_t' => [_MAP_AUTO_T, 1, 8760], 'top' => [_MAP_TOP, 1, 1000]]);
    if ($note !== '') [$iswarn, $text] = [true, $note];
    if (!$iswarn) {
        $mod = array_values(array_filter((array)getVar('post', 'mod[]', 'var', []), fn(string $v): bool => $v !== '0' && !isset($conf['node']['types'][$v])));
        $picks = getVar('post', 'ntype[]', 'var', []);
        $parts = [];
        foreach (getNodeTypeMap() as $name => $type) $parts[$name] = array_replace($type->settings['integrations'], ['sitemap' => in_array($name, $picks, true)]);
        $cont = [
            'mod' => $mod ? implode(',', $mod) : '0',
            'auto_t' => getVar('post', 'auto_t', 'num', 1) * 3600,
            'auto' => getVar('post', 'auto', 'num', 0),
            'fr_h' => getVar('post', 'fr_h', 'var', '0'),
            'fr_m' => getVar('post', 'fr_m', 'var', '0'),
            'fr_c' => getVar('post', 'fr_c', 'var', '0'),
            'fr_p' => getVar('post', 'fr_p', 'var', '0'),
            'pr_h' => getVar('post', 'pr_h', 'var', '0'),
            'pr_m' => getVar('post', 'pr_m', 'var', '0'),
            'pr_c' => getVar('post', 'pr_c', 'var', '0'),
            'pr_p' => getVar('post', 'pr_p', 'var', '0'),
            'dat_h' => getVar('post', 'dat_h', 'num', 0),
            'dat_m' => getVar('post', 'dat_m', 'num', 0),
            'dat_c' => getVar('post', 'dat_c', 'num', 0),
            'dat_p' => getVar('post', 'dat_p', 'num', 0),
            'gen_h' => getVar('post', 'gen_h', 'num', 0),
            'gen_m' => getVar('post', 'gen_m', 'num', 0),
            'gen_c' => getVar('post', 'gen_c', 'num', 0),
            'gen_p' => getVar('post', 'gen_p', 'num', 0),
            'xsl' => getVar('post', 'xsl', 'num', 0),
            'txt' => getVar('post', 'txt', 'num', 0),
            'top' => max(1, getVar('post', 'top', 'num', 5)),
        ];
        $fail = updateNodeTypeParts(setConfigFile('sitemap.php', $cont), 'integrations', $parts, getVar('post', 'ver[]', '', []));
        if ($fail !== '') [$iswarn, $text] = [true, $fail];
    }
    setRedirect($afile.'.php?name=sitemap&op=config', false, 302, $text, $iswarn);
}

function info(): void {
    setTplAdminInfoPage(getSitemapTabs(3));
}

switch ($op) {
    default: sitemap(); break;
    case 'add': add(); break;
    case 'xsledit': xsledit(); break;
    case 'xslsave': xslsave(); break;
    case 'config': config(); break;
    case 'configsave': configsave(); break;
    case 'info': info(); break;
}
