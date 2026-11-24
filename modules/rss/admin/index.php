<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('ADMIN_FILE') || !is_admin_modul('rss')) die('Illegal file access');

function rss(): void {
    global $afile, $conf, $tpl;
    setHead();
    $tab = getVar('get', 'tab', 'num', 0);
    if ($tab < 0 || $tab > 1) $tab = 0;
    $ops = ['name=rss&tab=0', 'name=rss&tab=1', 'name=rss&op=info'];
    $tabs = [_HOME, _PREFERENCES, _MANUAL];
    $cont = getTplAdminTabs(['ops' => $ops, 'tabs' => $tabs, 'tab' => $tab]);
    $cont .= checkPerms(CONFIG_DIR.'/rss.php');
    $rows = [];
    $fieldc = explode('||', (string)($conf['rss']['rss'] ?? ''));
    for ($c = 0; $c < 50; $c++) {
        preg_match('#(.*)\|(.*)\|(.*)#i', $fieldc[$c] ?? '', $out);
        $name = ($out[1] ?? '') === '0' ? '' : ($out[1] ?? '');
        $addr = ($out[2] ?? '') === '0' ? '' : ($out[2] ?? '');
        $uses = (int)($out[3] ?? 0);
        $indx = $c + 1;
        $opts =
            [['value_attr' => '0', 'label_text' => _RSSSITE, 'is_selected' => $uses === 0],
            ['value_attr' => '1', 'label_text' => _RSSHOME, 'is_selected' => $uses === 1]];
        $block = $tpl->getHtmlPart('div', ['rows' => [
            [
                'label_for' => 'f-field1-'.$c,
                'label_html' => _NAME,
                'field_html' => $tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'field1[]', 'input_id' => 'f-field1-'.$c, 'value_attr' => $name,
                    'placeholder_text' => _NAME]),
            ],
            [
                'label_for' => 'f-field2-'.$c,
                'label_html' => _ADDRESS,
                'field_html' => $tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'field2[]', 'input_id' => 'f-field2-'.$c, 'value_attr' => $addr,
                    'placeholder_text' => _ADDRESS]),
            ],
            [
                'label_for' => 'f-field3-'.$c,
                'label_html' => _USES,
                'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'field3[]', 'selectid' => 'f-field3-'.$c, 'options' => $opts]),
            ],
        ]]);
        $rows[] = $tpl->getHtmlFrag('pane', [
            'id' => 'rss'.$c,
            'is_hidden' => $name === '' && $c !== 0,
            'next_id' => 'rss'.$indx,
            'plus_text' => _ADD,
            'icon' => 'rss',
            'title' => _RSSC.' '.$indx,
            'content_html' => $block,
        ]);
    }
    $sourcehtml = implode('', $rows);
    $prefs = [
        [
            'label_for' => 'f-min', 'label_html' => _RSSMIN,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number', 'name_attr' => 'min', 'input_id' => 'f-min', 'value_attr' => (string)($conf['rss']['min'] ?? 10), 'is_required' => true,
            ]),
        ],
        [
            'label_for' => 'f-max', 'label_html' => _RSSMAX,
            'field_html' => $tpl->getHtmlFrag('input', [
                'itype' => 'number', 'name_attr' => 'max', 'input_id' => 'f-max', 'value_attr' => (string)($conf['rss']['max'] ?? 100), 'is_required' => true,
            ]),
        ],
        [
            'label_html' => _RSSACT, 'label_id' => $labid = getFieldIds('', 'act')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid, 'name' => 'act', 'value' => (string)($conf['rss']['act'] ?? 0),
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
        [
            'label_html' => _RSSUSE, 'label_id' => $labid = getFieldIds('', 'use')['label'],
            'field_html' => getTplRadioGroup([
                'labelledby' => $labid, 'name' => 'use', 'value' => (string)($conf['rss']['use'] ?? 0),
                'options' => [['value' => '1', 'label' => _YES], ['value' => '0', 'label' => _NO]],
            ]),
        ],
    ];
    $content = $tab === 1 ? $tpl->getHtmlFrag('pane', ['icon' => 'sliders', 'title' => _GENPREF, 'content_html' => $tpl->getHtmlPart('div', ['rows' => $prefs])]) : $sourcehtml;
    $form = $tpl->getHtmlPart('form', [
        'action_url' => $afile.'.php?name=rss&op=save',
        'hidden' => [
            ['nameattr' => 'token', 'valueattr' => getSiteToken('rss')],
            ['nameattr' => 'tab', 'valueattr' => (string)$tab],
        ],
        'content_html' => $tpl->getHtmlFrag('alert', ['is_warn' => false, 'text' => _RSSDESC]).$content,
        'submit_label' => _SAVE,
    ]);
    $cont .= $tpl->getHtmlPart('box', ['content_html' => $form]);
    echo $cont;
    setFoot();
}

function save(): void {
    global $afile, $conf;
    $tab = getVar('post', 'tab', 'num', 0);
    if ($tab < 0 || $tab > 1) $tab = 0;
    $iswarn = !checkAdminPost('rss');
    $text = $iswarn ? _TOKENMISS : _SUCCSAVE;
    $note = ($iswarn || $tab !== 1) ? '' : checkNumPost(['min' => [_RSSMIN, 1, 1000], 'max' => [_RSSMAX, 1, 1000]]);
    if ($note === '' && !$iswarn && $tab === 1) $note = checkNumPost(['min' => [_RSSMIN, 1, getVar('post', 'max', 'num', 100)]]);
    if ($note !== '') [$iswarn, $text] = [true, $note];
    if (!$iswarn) {
        $cont = [];
        if ($tab === 1) {
            $cont['min'] = getVar('post', 'min', 'num', 10);
            $cont['max'] = getVar('post', 'max', 'num', 100);
            $cont['act'] = getVar('post', 'act', 'bool', 0);
            $cont['use'] = getVar('post', 'use', 'bool', 0);
        } else {
            $rss = '';
            $feed = getVar('post', 'field1[]', '');
            $link = getVar('post', 'field2[]', '');
            $uses = getVar('post', 'field3[]', '');
            $clean = static fn(mixed $val): string => str_replace(['|', "\r", "\n"], '', trim((string)$val));
            for ($i = 0; $i < 50; $i++) {
                $part = $i == 0 ? '' : '||';
                $one = $clean($feed[$i] ?? '');
                $two = $clean($link[$i] ?? '');
                $rss .= $part.($one !== '' ? $one : '0').'|'.($two !== '' ? $two : '0').'|'.(int)($uses[$i] ?? 0);
            }
            $cont['rss'] = $rss;
        }
        $iswarn = !setConfigFile('rss.php', $cont, $conf['rss'] ?? []);
        if ($iswarn) $text = getConfigJournal() ? _CONFIG_PENDING : _ERROR_UP;
    }
    setRedirect($afile.'.php?name=rss&tab='.$tab, false, 302, $text, $iswarn);
}

function info(): void {
    setTplAdminInfoPage([
        'ops' => ['name=rss&tab=0', 'name=rss&tab=1', 'name=rss&op=info'],
        'tabs' => [_HOME, _PREFERENCES, _MANUAL],
    ]);
}

switch ($op) {
    default: rss(); break;
    case 'save': save(); break;
    case 'info': info(); break;
}
