<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('MODULE_FILE')) {
    header('Location: ../../index.php');
    exit;
}

function contact(): void {
    global $db, $conf, $locale, $stop, $tpl, $prs, $mailer, $user, $pnt;
    if (is_user()) {
        $userinfo = getUserInfo();
        $sname = getVar('post', 'sname', 'name', $userinfo['name']);
        $semail = getVar('post', 'semail', 'text', $userinfo['email']);
    } else {
        $sname = getVar('post', 'sname', 'name');
        $semail = getVar('post', 'semail', 'text');
    }
    $message = getVar('post', 'message', 'text');
    $asend = [];
    if ($conf['contact']['admins']) {
        $wlang = '';
        $params = [];
        if ($conf['multilingual']) {
            $wlang = 'AND (lang = :locale OR lang = \'\')';
            $params['locale'] = $locale;
        }
        $result = $db->getSqlQuery('SELECT id, name, title FROM '.PREFIX_DB.'_admins WHERE smail = \'1\' '.$wlang.' ORDER BY id', $params);
        if ($db->getSqlRowCount($result) > 0) {
            while ([$id, $aname, $atitle] = $db->getSqlRow($result)) {
                $aname = substr($aname, 0, 25);
                $atitle = substr($atitle, 0, 50);
                $asend[] = ['value_attr' => (string)$id, 'label_text' => $aname.' - '.$atitle, 'is_selected' => false];
            }
        }
    }
    if ($conf['contact']['info']) {
        $title = _CONTACT;
        $info = $prs->filterContent($conf['contact']['info'], true, $conf['name'], 0, 'breaks', [], true);
    } else {
        $title = _FEEDBACK;
        $info = '';
    }
    setHead(['title' => $title]);
    $fields = $asend ? $tpl->getHtmlFrag('form-field-row', [
        'label_for' => 'f-id',
        'label' => _TO,
        'field_html' => $tpl->getHtmlFrag('select', ['name_attr' => 'id', 'selectid' => 'f-id', 'options' => $asend]),
    ]) : '';
    $fields .= $tpl->getHtmlFrag('form-field-row', [
        'label_for' => 'f-sname',
        'label' => _YOURNAME,
        'field_html' => $tpl->getHtmlFrag('input', [
            'itype' => 'text', 'name_attr' => 'sname', 'input_id' => 'f-sname', 'value_attr' => $sname, 'placeholder_text' => _YOURNAME, 'is_required' => true,
        ]),
    ]);
    $fields .= $tpl->getHtmlFrag('form-field-row', [
        'label_for' => 'f-semail',
        'label' => _YOUREMAIL,
        'field_html' => $tpl->getHtmlFrag('input', [
            'name_attr' => 'semail', 'input_id' => 'f-semail', 'value_attr' => $semail, 'placeholder_text' => _YOUREMAIL, 'is_required' => true,
        ]),
    ]);
    $fields .= $tpl->getHtmlFrag('form-field-row', [
        'label_for' => 'f-message',
        'label' => _MESSAGE,
        'field_html' => $tpl->getHtmlFrag('textarea', [
            'name_attr' => 'message', 'input_id' => 'f-message', 'rows_num' => 10, 'value_text' => $message, 'placeholder_text' => _MESSAGE, 'is_required' => true,
        ]),
    ]);
    $sent = false;
    $note = '';
    if (getVar('post', 'send', 'num') == '1') {
        $id = getVar('post', 'id', 'num');
        $sname = getVar('post', 'sname', 'name');
        $semail = getVar('post', 'semail', 'text');
        $message = nl2br(getVar('post', 'message', 'text'), false);
        $stop = [];
        if (!checkSitePost('contact')) $stop[] = _ERROR;
        if (!$sname) $stop[] = _CERROR3;
        if (!$message) $stop[] = _CERROR1;
        if ($room = checkEditorTextRoom(getVar('post', 'message', 'raw', ''), 'contact.message')) $stop[] = $room;
        checkemail($semail);
        if (checkCaptcha('contact')) $stop[] = _SECCODEINCOR;
        if (!$stop) {
            if ($conf['contact']['admins'] && $id) {
                [$adminmail] = $db->getSqlRow($db->getSqlQuery('SELECT email FROM '.PREFIX_DB.'_admins WHERE id = :id AND smail = \'1\'', ['id' => $id]));
                $to = $adminmail;
            } else {
                $to = $conf['adminmail'];
            }
            $subject = $conf['sitename'].' - '._FEEDBACK;
            $msg = $tpl->getHtmlPart('message-block', [
                'title' => $subject,
                'lines' => [
                    ['label' => _SENDERNAME, 'value' => $sname],
                    ['label' => _SENDEREMAIL, 'value' => $semail],
                ],
                'body_label' => _MESSAGE,
                'body_html' => $message,
            ]);
            $mailer->addQueue(['kind' => 'contact', 'email' => $to, 'title' => $subject, 'body' => $msg, 'sender' => $semail, 'prio' => 1, 'client' => true]);
            if (is_user()) $pnt->addEvent('message', 'contact', 'req:'.bin2hex(random_bytes(16)), intval($user[0]));
            $sent = true;
        } else {
            $note = $tpl->getHtmlFrag('alert', ['is_warn' => true, 'messages' => (array)$stop]);
        }
    }
    if ($sent) {
        $meta = $tpl->getHtmlFrag('meta-refresh', ['url' => HOME_PATH, 'secs' => 5]);
        echo $tpl->getHtmlFrag('title', ['title' => $title, 'is_level_one' => true]).$tpl->getHtmlFrag('alert', ['is_warn' => false, 'text' => _FBMAILSENT, 'meta' => $meta]);
    } else {
        echo $tpl->getHtmlPart('form-add', [
            'icon' => 'envelope',
            'title' => $title,
            'hint' => $title,
            'level' => 1,
            'note_html' => $note.($info ? $tpl->getHtmlFrag('block-content', ['is_section' => true, 'content' => $info]) : ''),
            'action' => getSeoUrl(['name' => $conf['name']]),
            'method' => 'post',
            'form_name' => 'post',
            'no_enctype' => true,
            'fields' => $tpl->getHtmlFrag('hidden', ['name_attr' => 'token', 'value_attr' => getSiteToken('contact')]).$fields,
            'captcha' => getCaptcha('contact'),
            'submit' => $tpl->getHtmlFrag('form-submit', ['button_type' => 'submit',
                'extra' => $tpl->getHtmlFrag('hidden', ['name_attr' => 'send', 'value_attr' => '1']),
                'op' => 'contact',
                'label' => _SEND,
                'icon_name' => 'send',
            ]),
        ]);
    }
    setFoot();
}

switch ($op) {
    default: contact(); break;
}
