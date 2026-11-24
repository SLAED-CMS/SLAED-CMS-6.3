<?php
# Author: Eduard Laas
# 2005 - 2026 SLAED
# License: MIT
# Website: slaed.net

if (!defined('MODULE_FILE') && !defined('ADMIN_FILE')) {
    header('Location: ../../index.php');
    exit;
}

# The one public entry point of every registered Node type: the list, the material, the public form, the resource and the report of a resource

# The closed public operations of a type and the methods each one answers; the extension support adds its one operation, no other extension adds any
function getNodeOps(string $ext = ''): array {
    $ops = ['' => ['GET', 'HEAD', 'POST'], 'view' => ['GET', 'HEAD'], 'add' => ['GET', 'HEAD', 'POST'], 'asset' => ['GET', 'HEAD'], 'report' => ['POST']];
    return ($ext === 'support') ? $ops + ['support' => ['POST']] : $ops;
}

# The safe text of a refusal by its code; the message of the exception never reaches the page, only the label of a refused source field or resource
function getNodeFault(NodeException $err): string {
    global $conf;
    $text = match ($err->getCode()) {
        NodeException::NOTFOUND => _NODE_GONE,
        NodeException::DENIED => _ACCESSDENIED,
        NodeException::INVALID => _NODE_INVALID,
        NodeException::CONFLICT => _NODE_BUSY,
        NodeException::LIMITED => sprintf(_CERROR5, $conf['node']['limits']['send']),
        default => _NODE_FAILED,
    };
    $labs = ['url' => _NODE_SOURCE, 'refresh' => _NODE_PERIOD, 'starts' => _NODE_STARTS, 'ends' => _ENDS, 'place' => _NODE_PLACE];
    if ($err->getCode() === NodeException::INVALID && preg_match('/: (?:ext\.(url|refresh|starts|ends|place)|assets\.([0-9]+)\.src)$/D', $err->getMessage(), $hit)) {
        $text .= ' ('.(($hit[1] === '') ? _NODE_ASSETS.' '.(intval($hit[2]) + 1) : $labs[$hit[1]]).')';
    }
    return $text;
}

# The HTTP status of a refusal by its code
function getNodeStatus(NodeException $err): int {
    return [NodeException::NOTFOUND => 404, NodeException::DENIED => 403, NodeException::INVALID => 422, NodeException::CONFLICT => 409,
        NodeException::LIMITED => 429][$err->getCode()] ?? 500;
}

# The field codes of a refused field value, when the refusal names one; the service reports the first error by the path fields.<name>.<code>
function getNodeFieldErrors(NodeException $err): array {
    return preg_match('/: fields\.([a-z][a-z0-9_]{0,31})\.([a-z]+)$/D', $err->getMessage(), $hit) ? [$hit[1] => $hit[2]] : [];
}

# One date of a form as a canonical database date, null when it was left empty and false when it is no date
function getNodeFormDate(string $text): string|false|null {
    $text = trim(str_replace('T', ' ', $text));
    if ($text === '') return null;
    $time = strtotime($text);
    return ($time !== false && date('Y-m-d H:i', $time) === substr($text, 0, 16)) ? date('Y-m-d H:i:00', $time) : false;
}

# The kind a file name or an address suggests by its extension, fitted to the kinds the display mode of the role accepts
function getNodeAssetKind(string $src, array $def): string {
    $ext = strtolower(pathinfo((string)parse_url($src, PHP_URL_PATH), PATHINFO_EXTENSION));
    $kind = match (true) {
        in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp'], true) => 'image',
        in_array($ext, ['mp3', 'wav', 'ogg', 'oga', 'flac', 'm4a', 'aac', 'opus'], true) => 'audio',
        in_array($ext, ['mp4', 'webm', 'ogv', 'mov', 'm4v'], true) => 'video',
        default => 'file',
    };
    $allow = array_values(array_intersect(NodeQuery::RMODES[$def['mode']], $def['kinds'] ?: NodeQuery::KINDS));
    if (in_array($kind, $allow, true)) return $kind;
    return in_array('file', $allow, true) ? 'file' : ($allow[0] ?? 'file');
}

# The rows of the resource form: every stored resource of an active role, then empty rows up to the limit of the role, at most four new ones for each
function getNodeAssetList(NodeType $type, array $list): array {
    $out = [];
    foreach ($type->settings['assets'] as $role => $def) {
        if (!$def['active']) continue;
        $have = array_values(array_filter($list, fn(array $v): bool => $v['role'] === $role));
        foreach ($have as $one) $out[] = $one;
        for ($i = count($have); $i < min($def['max'], count($have) + 4); $i++) {
            $out[] = ['id' => null, 'role' => $role, 'kind' => '', 'src' => '', 'name' => '', 'title' => '', 'intro' => ''];
        }
    }
    return $out;
}

# Read the resource rows of a posted form and name the files this request stored; a file is stored only where the writer would take it, so a refused one never reaches the quota
function getNodeAssetPost(NodeType $type, array $was, bool $upload): array {
    $rule = getUploadPlaceRule($type->name.'.attach');
    $may = checkEditorUploadAccess($type->name, $rule);
    $cap = $rule['maxfiles'] ?? 0;
    $rows = getVar('post', 'asset[]', '', []);
    $keep = [];
    foreach ($was as $one) $keep[$one->id] = $one;
    $list = [];
    $show = [];
    $errs = [];
    $used = [];
    $fresh = [];
    $sent = 0;
    foreach (is_array($rows) ? $rows : [] as $idx => $row) {
        if (!is_int($idx) || !is_array($row)) continue;
        $role = is_string($row['role'] ?? null) ? $row['role'] : '';
        $def = $type->settings['assets'][$role] ?? null;
        if ($def === null) continue;
        $aid = (int)($row['id'] ?? 0);
        $src = '';
        $file = $_FILES['afile'.$idx] ?? null;
        if ($upload && is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (!$may || !$def['active'] || $def['mode'] === 'link') {
                $errs[] = _ACCESSDENIED;
            } elseif ($cap > 0 && $sent >= $cap) {
                $errs[] = getUploadFailText('count', $rule);
            } elseif (($used[$role] ?? 0) >= $def['max']) {
                $errs[] = getUploadFailText('count', ['maxfiles' => $def['max']]);
            } else {
                $res = getUploadService()->addUploadedFile($file, $rule, (string)$rule['store'], (string)$rule['mod'], getEditorFileOwner($type->name));
                $sent += $res['ok'] ? 1 : 0;
                if ($res['ok']) $fresh[] = $src = (string)$res['file'];
                else $errs[] = getUploadFailText((string)$res['error'], $rule);
            }
        }
        if ($src === '') $src = trim(getVar('post', 'apath'.$idx, 'raw', ''));
        if ($src === '') $src = trim(getVar('post', 'aurl'.$idx, 'raw', ''));
        $text = fn(string $key): string => is_string($row[$key] ?? null) ? trim($row[$key]) : '';
        $one = ['id' => $aid ?: null, 'role' => $role, 'kind' => '', 'src' => $src, 'name' => $text('name'), 'title' => $text('title'), 'intro' => $text('intro')];
        $show[] = $one;
        if ($src === '') continue;
        $used[$role] = ($used[$role] ?? 0) + 1;
        $old = $keep[$aid] ?? null;
        $one['kind'] = ($old !== null && $old->src === $src && $old->role === $role) ? $old->kind : getNodeAssetKind($src, $def);
        $one['sort'] = count($list);
        $list[] = $one;
    }
    return [$list, $show, $errs, $fresh];
}

# Take back the files a refused save stored in this request; each leaves the disk unless a row names it, and its form row shows the source stored before it
function deleteNodeUploads(NodeType $type, array $vals, array $fresh, ?Node $old = null): array {
    if (!$fresh) return $vals;
    getNodeWriter($type)->deleteNodeFiles($type, $fresh);
    $room = UPLOADS_DIR.'/'.getUploadFolder($type->name, true);
    $keep = [];
    foreach ($old?->assets ?? [] as $one) $keep[$one->id] = $one->src;
    foreach ($vals['assets'] as $i => $one) {
        if (in_array($one['src'], $fresh, true) && !is_file($room.'/'.$one['src'])) $vals['assets'][$i]['src'] = $keep[$one['id']] ?? '';
    }
    return $vals;
}

# The resources of a stored material as form rows
function getNodeAssetRows(?Node $node): array {
    $out = [];
    foreach ($node?->assets ?? [] as $one) {
        $out[] = ['id' => $one->id, 'role' => $one->role, 'kind' => $one->kind, 'src' => $one->src, 'name' => $one->name, 'title' => $one->title, 'intro' => $one->intro];
    }
    return $out;
}

# Read the posted content of a material; a refused captcha reads it without upload, and a form with no starred main category takes the first checked
function getNodeFormPost(NodeType $type, bool $moder, ?Node $old, bool $upload = true): array {
    $feat = $type->settings['features'];
    $sync = $type->ext === 'sync';
    $ext = [];
    $src = [];
    if ($sync) {
        $src = ['url' => trim(getVar('post', 'source', 'raw', '')), 'refresh' => trim(getVar('post', 'refresh', 'raw', ''))];
        $ext = ['url' => $src['url'], 'refresh' => preg_match('/^(?:0|[1-9][0-9]{0,8})$/D', $src['refresh']) ? (int)$src['refresh'] : -1];
    }
    $from = $till = null;
    if ($type->ext === 'event') {
        $src = ['starts' => trim(getVar('post', 'starts', 'raw', '')), 'ends' => trim(getVar('post', 'ends', 'raw', '')), 'place' => getVar('post', 'place', 'raw', '')];
        $from = getNodeFormDate($src['starts']);
        $till = getNodeFormDate($src['ends']);
        $ext = ['starts' => is_string($from) ? $from : '', 'ends' => is_string($till) ? $till : '', 'place' => $src['place']];
    }
    $cats = array_values(array_unique(array_filter(array_map('intval', getVar('post', 'cids[]', '', [])), fn(int $v): bool => $v > 0)));
    $main = getVar('post', 'cid', 'num', 0);
    if (!$main) $main = $cats[0] ?? 0;
    $rels = [];
    if ($feat['related']) {
        foreach (preg_split('/[\s,;]+/', getVar('post', 'relrel', 'raw', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $i => $rid) {
            if (ctype_digit($rid) && $rid > 0) $rels[] = ['rid' => (int)$rid, 'type' => 'related', 'sort' => $i];
        }
    }
    $up = getVar('post', 'relparent', 'num', 0);
    if ($feat['tree'] && $up > 0) $rels[] = ['rid' => $up, 'type' => 'parent', 'sort' => 0];
    [$assets, $show, $errs, $fresh] = getNodeAssetPost($type, $old?->assets ?? [], $upload);
    $pub = $moder ? getNodeFormDate(getVar('post', 'pubdate', 'raw', '')) : null;
    $end = ($moder && $feat['schedule']) ? getNodeFormDate(getVar('post', 'expires', 'raw', '')) : null;
    if ($pub === false || $end === false || $from === false || $till === false) $errs[] = _NODE_BADDATE;
    $mode = CommentMode::tryFrom(getVar('post', 'comon', 'num', CommentMode::Open->value)) ?? CommentMode::Disabled;
    if (!$feat['comments']) $mode = CommentMode::Disabled;
    elseif (!$moder) $mode = CommentMode::Open;
    $vals = [
        'cid' => $feat['categories'] ? $main : 0,
        'cids' => $feat['categories'] ? $cats : [],
        'aname' => (getNodeContext()->uid > 0 || $old !== null) ? ($old?->aname ?? '') : trim(getVar('post', 'aname', 'raw', '')),
        'title' => trim(getVar('post', 'title', 'raw', '')),
        'intro' => getVar('post', 'intro', 'raw', ''),
        'body' => $sync ? ($old?->body ?? '') : getVar('post', 'body', 'raw', ''),
        'fields' => getVar('post', 'field[]', '', []),
        'poll' => ($moder && $feat['poll']) ? getVar('post', 'poll', 'num', 0) : ($old?->poll ?? 0),
        'home' => $moder && $feat['home'] && getVar('post', 'home', 'num', 0) === 1,
        'comon' => $mode,
        'pinned' => $moder && $feat['pinned'] && getVar('post', 'pinned', 'num', 0) === 1,
        'pubdate' => is_string($pub) ? $pub : null,
        'expires' => is_string($end) ? $end : null,
        'rels' => $rels,
        'assets' => $show,
        'ext' => $src,
        'route' => $old?->path ?? '',
        'path' => ($moder && $old?->path !== null) ? filterCutText(trim(getVar('post', 'path', 'raw', '')), 255) : '',
    ];
    $input = new NodeInput($vals['cid'], $vals['cids'], $vals['aname'], $vals['title'], $vals['intro'], $vals['body'], $vals['fields'], $vals['poll'], $vals['home'],
        $vals['comon'], $vals['pinned'], $vals['pubdate'], $vals['expires'], $rels, $assets, $ext, $vals['path']);
    return [$input, $vals, $errs, $fresh];
}

# The values a form shows for a stored material, or the empty values of a new one; the source of an external material comes from its extension
function getNodeFormVals(?Node $node, array $ext = []): array {
    $rels = $node?->rels ?? [];
    $near = array_values(array_filter($rels, fn(NodeRelation $v): bool => $v->type === 'related'));
    $up = array_values(array_filter($rels, fn(NodeRelation $v): bool => $v->type === 'parent'));
    return [
        'cid' => $node?->cid ?? 0,
        'cids' => $node?->cids ?? [],
        'aname' => $node?->aname ?? '',
        'title' => $node?->title ?? '',
        'intro' => $node?->intro ?? '',
        'body' => $node?->body ?? '',
        'fields' => $node?->fields ?? [],
        'poll' => $node?->poll ?? 0,
        'home' => $node?->home ?? false,
        'comon' => $node?->comon ?? CommentMode::Disabled,
        'pinned' => $node?->pinned ?? false,
        'pubdate' => $node?->pubdate,
        'expires' => $node?->expires,
        'rels' => array_merge(array_map(fn(NodeRelation $v): array => ['rid' => $v->rid, 'type' => 'related', 'sort' => $v->sort], $near),
            array_map(fn(NodeRelation $v): array => ['rid' => $v->rid, 'type' => 'parent', 'sort' => 0], $up)),
        'assets' => getNodeAssetRows($node),
        'ext' => $ext,
        'route' => $node?->path ?? '',
        'path' => substr((string)strrchr('/'.($node?->path ?? ''), '/'), 1),
    ];
}

# The categories of the type with their depth in tree order; a lost branch or a loop still shows once, so an edit never loses its stored category
function getNodeCatItems(NodeType $type, array $allow): array {
    $map = getCategoryMap($type->name);
    $out = [];
    $seen = [];
    $walk = function (array $kids, int $deep) use (&$walk, &$out, &$seen, $map, $allow): void {
        uasort($kids, fn(array $a, array $b): int => [$a['ordern'], $a['title']] <=> [$b['ordern'], $b['title']]);
        foreach ($kids as $cid => $one) {
            if (isset($seen[$cid])) continue;
            $seen[$cid] = true;
            $show = in_array($cid, $allow, true);
            if ($show) $out[] = ['value_attr' => $cid, 'label_text' => getConst($one['title']), 'depth' => $deep];
            $walk(array_filter($map, fn(array $v): bool => $v['parent'] === $cid), $show ? $deep + 1 : $deep);
        }
    };
    $walk(array_filter($map, fn(array $v): bool => !isset($map[$v['parent']])), 0);
    $walk(array_diff_key($map, $seen), 0);
    return $out;
}

# The editor of one text of the material: the active editor of the site with the upload place and the storage of the column
function getNodeEditor(NodeType $type, string $key, string $value, string $label): string {
    $base = ['name' => $key, 'value' => $value, 'mod' => $type->name, 'label' => $label, 'placeholder' => $label];
    if ($key === 'intro') return getTplTextarea(['id' => '1', 'store' => 'nodes.intro', 'rows' => 5] + $base);
    return getTplTextarea(['id' => '2', 'store' => 'nodes.body', 'rows' => 12] + $base);
}

# One form row per active resource role, its add plus before the label; the role of a download is offered as files, the link input only to a trusted writer
function getNodeAssetFields(NodeType $type, array $list, bool $link): array {
    global $tpl;
    $out = [];
    $idx = 0;
    $rows = getNodeAssetList($type, $list);
    foreach ($type->settings['assets'] as $role => $def) {
        if (!$def['active']) continue;
        $group = [];
        foreach ($rows as $one) {
            if ($one['role'] !== $role) continue;
            $fid = 'f-asset-'.$idx;
            $ext = str_starts_with($one['src'], 'http://') || str_starts_with($one['src'], 'https://');
            $cell = $tpl->getHtmlFrag('hidden', ['name_attr' => 'asset['.$idx.'][role]', 'value_attr' => $role, 'input_attr' => ''])
                .$tpl->getHtmlFrag('hidden', ['name_attr' => 'asset['.$idx.'][id]', 'value_attr' => $one['id'] ?? '', 'input_attr' => ''])
                .getFileManagerField(['id' => $fid, 'place' => $type->name.'.attach', 'name' => 'afile'.$idx, 'path' => 'apath'.$idx, 'url' => 'aurl'.$idx,
                    'path_value' => $ext ? '' : $one['src'], 'url_value' => $ext ? $one['src'] : '', 'is_nolink' => !$link])
                .$tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'asset['.$idx.'][title]', 'aria_label' => _TITLE, 'value_attr' => $one['title'],
                    'maxlength_num' => 100,
                    'placeholder_text' => _TITLE]);
            $group[] = ['is_empty' => $one['src'] === '', 'content_html' => $cell];
            $idx++;
        }
        $gid = 'f-role-'.count($out);
        $label = ($def['mode'] === 'download') ? _FILELIST : getConst($def['title']);
        $out[] = ['label' => $label, 'hint' => getConst($def['intro']), 'hint_id' => $gid.'-hint',
            'label_html' => $tpl->getHtmlFrag('repeat', ['add_for' => $gid, 'add_label' => _ADD]).htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
            'field' => $tpl->getHtmlFrag('repeat', ['group_id' => $gid, 'rows' => $group])];
    }
    return $out;
}

# The shared rows of a material form as neutral data for the public and admin templates; only the controls the type and the right of the visitor allow are built
function getNodeFormRows(NodeType $type, array $vals, array $errs, bool $moder, bool $admin): array {
    global $tpl, $fld;
    $feat = $type->settings['features'];
    $rows = [];
    $rows[] = ['label' => _TITLE, 'for' => 'f-title', 'field' => $tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'title', 'input_id' => 'f-title',
        'value_attr' => $vals['title'], 'maxlength_num' => 100, 'is_required' => true])];
    if (getNodeContext()->uid < 1 && !$admin) {
        $rows[] = ['label' => _YOURNAME, 'for' => 'f-aname', 'field' => $tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'aname', 'input_id' => 'f-aname',
            'value_attr' => $vals['aname'], 'maxlength_num' => 25])];
    }
    if ($feat['categories']) {
        $cats = getNodeCatItems($type, getNodeReader()->getNodePostCats($type));
        $boxes = array_map(fn(array $v): array => $v + ['name_attr' => 'cids[]', 'main_name' => 'cid', 'main_label' => _NODE_MAINCAT, 'sub_label' => _NODE_SUBCAT,
            'is_main' => $v['value_attr'] === $vals['cid'], 'is_checked' => $v['value_attr'] === $vals['cid'] || in_array($v['value_attr'], $vals['cids'], true)], $cats);
        $rows[] = ['label' => _CATEGORIES, 'label_id' => 'f-cids-label', 'field' => $tpl->getHtmlFrag('check-list', ['labelledby' => 'f-cids-label', 'items' => $boxes])];
    }
    if ($type->ext === 'event') {
        $date = fn(string $key): string => str_replace(' ', 'T', substr((string)($vals['ext'][$key] ?? ''), 0, 16));
        foreach (['starts' => _NODE_STARTS, 'ends' => _ENDS] as $key => $label) {
            $rows[] = ['label' => $label, 'for' => 'f-'.$key, 'field' => $tpl->getHtmlFrag('input', ['itype' => 'datetime-local', 'name_attr' => $key, 'input_id' => 'f-'.$key,
                'value_attr' => $date($key), 'is_required' => $key === 'starts'])];
        }
        $rows[] = ['label' => _NODE_PLACE, 'for' => 'f-place', 'field' => $tpl->getHtmlFrag('input', ['itype' => 'text', 'name_attr' => 'place', 'input_id' => 'f-place',
            'value_attr' => $vals['ext']['place'] ?? '', 'maxlength_num' => 255])];
    }
    $rows[] = ['label' => _NODE_INTRO, 'field' => getNodeEditor($type, 'intro', $vals['intro'], _NODE_INTRO), 'full' => true];
    if ($type->ext !== 'sync') {
        $rows[] = ['label' => _TEXT, 'field' => getNodeEditor($type, 'body', $vals['body'], _TEXT), 'full' => true];
    } elseif ($admin) {
        $rows[] = ['label' => _NODE_SOURCE, 'for' => 'f-source', 'field' => $tpl->getHtmlFrag('input', ['itype' => 'url', 'name_attr' => 'source', 'input_id' => 'f-source',
            'value_attr' => $vals['ext']['url'] ?? '', 'maxlength_num' => 2048, 'placeholder_text' => 'https://example.com/feed.xml', 'is_required' => true])];
        $rows[] = ['label' => _NODE_PERIOD, 'for' => 'f-refresh', 'hint' => _NODE_PERHINT, 'hint_id' => 'f-refresh-hint', 'field' => $tpl->getHtmlFrag('input', [
            'describedby' => 'f-refresh-hint', 'itype' => 'number', 'name_attr' => 'refresh', 'input_id' => 'f-refresh', 'value_attr' => $vals['ext']['refresh'] ?? 3600,
            'is_required' => true, 'input_attr' => 'min="0" max="31536000"'])];
    }
    foreach ($fld->getFieldForm($tpl, $type->fields, $vals['fields'], $errs) as $one) {
        $rows[] = ['label' => $one['label_text'], 'for' => $one['label_for'], 'label_id' => $one['label_id'], 'hint' => trim($one['hint_text'].' '.$one['error_text']),
            'hint_id' => $one['hint_id'], 'field' => $one['field_html']];
    }
    if ($feat['related'] && $moder) {
        $near = implode(', ', array_column(array_filter($vals['rels'], fn(array $v): bool => $v['type'] === 'related'), 'rid'));
        $rows[] = ['label' => _NODE_RELATED, 'for' => 'f-relrel', 'hint' => _NODE_RELHINT, 'hint_id' => 'f-relrel-hint', 'field' => $tpl->getHtmlFrag('input', [
            'describedby' => 'f-relrel-hint', 'itype' => 'text', 'name_attr' => 'relrel', 'input_id' => 'f-relrel', 'value_attr' => $near, 'maxlength_num' => 4000])];
    }
    if ($feat['tree']) {
        $up = array_values(array_filter($vals['rels'], fn(array $v): bool => $v['type'] === 'parent'))[0]['rid'] ?? '';
        $rows[] = ['label' => _NODE_PARENT, 'for' => 'f-relparent', 'field' => $tpl->getHtmlFrag('input', ['itype' => 'number', 'name_attr' => 'relparent',
            'input_id' => 'f-relparent', 'value_attr' => $up])];
    }
    if ($type->settings['assets'] && array_filter($type->settings['assets'], fn(array $v): bool => $v['active'])) {
        $rows = array_merge($rows, getNodeAssetFields($type, $vals['assets'], $moder || getNodeFlowState($type) === NodeStatus::Pending));
    }
    return $rows;
}

# One material or light target of the type prepared by the shared view preparer; the unsaved material of a preview goes the same way
function getNodeViewData(NodeType $type, Node|NodeTarget $node, string $mode): array {
    global $prs, $fld;
    return (new NodeView($prs, $fld))->getNodeView($type, $node, $mode);
}

# The labels of the states and the priorities of a request of support, keyed by the numbers the two maps of config/node.php store
# The panel reads a state as one word, the author on the site the whole phrase
function getNodeSupportLabels(bool $short = false): array {
    global $conf;
    $slab = $short ? ['staff' => _WAITING, 'author' => _NODE_WDONE, 'closed' => _NODE_WCLOSE]
        : ['staff' => _NODE_WSTAFF, 'author' => _NODE_WUSER, 'closed' => _NODE_WCLOSE];
    $plab = ['low' => _NODE_PLOW, 'normal' => _NODE_PNORM, 'high' => _NODE_PHIGH, 'urgent' => _NODE_PURGE];
    $out = ['state' => [], 'prio' => []];
    foreach ((array)($conf['node']['support']['state'] ?? []) as $key => $val) $out['state'][$val] = $slab[$key] ?? (string)$key;
    foreach ((array)($conf['node']['support']['prio'] ?? []) as $key => $val) $out['prio'][$val] = $plab[$key] ?? (string)$key;
    return $out;
}

# The data the extension prepared for one material with the labels of a support request or the leaf of an event; the state names come from the support maps of config/node.php
function getNodeExtVars(NodeType $type, Node|NodeTarget $node, array $data): array {
    global $conf, $afile;
    if ($type->ext === 'event' && $data !== []) {
        $from = strtotime($data['starts']);
        $till = ($data['ends'] === null) ? strtotime(substr($data['starts'], 0, 10).' +1 day') : strtotime($data['ends']);
        $when = fn(string $val): string => format_time($val, _DATESTRING.((substr($val, 11, 5) === '00:00') ? '' : ' H:i'));
        return $data + [
            'starts_iso' => date('c', $from),
            'starts_text' => $when($data['starts']),
            'ends_text' => ($data['ends'] === null) ? '' : $when($data['ends']),
            'day' => date('j', $from),
            'month' => explode(',', _MONTHS)[date('n', $from) - 1] ?? '',
            'time' => (date('H:i', $from) === '00:00') ? '' : date('H:i', $from),
            'is_past' => $till <= time(),
            'starts_label' => _NODE_STARTS,
            'place_label' => _NODE_PLACE,
            'past_label' => _NODE_ARCHIVE,
        ];
    }
    if ($type->ext !== 'support' || $data === []) return $data;
    $maps = $conf['node']['support'];
    $labs = getNodeSupportLabels();
    $skey = (string)array_search($data['state'], $maps['state'], true);
    $shut = $skey === 'closed';
    $owner = getNodeContext()->uid > 0 && getNodeContext()->uid === $node->uid;
    return $data + [
        'state_label' => $labs['state'][$data['state']] ?? '',
        'prio_label' => $labs['prio'][$data['prio']] ?? '',
        'is_closed' => $shut,
        'is_author' => $skey === 'author',
        'state_title' => _NODE_STATE,
        'prio_title' => _PRIORITY,
        'is_owner' => $owner,
        'action' => $owner ? getSeoUrl(['name' => $type->name, 'op' => 'support', 'id' => $node->id]) : '',
        'token' => $owner ? getSiteToken('node') : '',
        'next' => $shut ? $maps['state']['staff'] : $maps['state']['closed'],
        'switch_label' => $shut ? _NODE_REOPEN : _CLOSE,
        'card_href' => checkNodeModer($type) ? HOME_PATH.$afile.'.php?name=node&op=support&id='.$node->id : '',
    ];
}

# The labels and switches the standard templates of a material read beside the prepared data; a mode without a file of its own is drawn by the base file from its flag
function getNodeViewVars(NodeType $type): array {
    $show = $type->settings['list']['show'];
    $mode = $type->settings['view']['mode'];
    return [
        'is_date' => in_array('date', $show, true),
        'is_author' => in_array('author', $show, true),
        'is_category' => in_array('category', $show, true),
        'is_views' => in_array('views', $show, true),
        'is_docs' => $mode === 'docs',
        'is_faq' => $mode === 'faq',
        'is_files' => $mode === 'files',
        'is_media' => $mode === 'media',
        'is_support' => $mode === 'support',
        'is_event' => $mode === 'event',
        'date_label' => _DATE,
        'views_label' => _READS,
        'author_label' => _POSTEDBY,
        'read_label' => _READMORE,
        'download_label' => _DOWNLOAD,
        'hits_label' => _HITS,
    ];
}

# The cover of the card of a prepared material: the first image of the standard role poster, which the player shows as well, then of the roles shown as an image or a gallery
function getNodeCover(NodeType $type, array $view): string {
    $roles = array_keys(array_filter($type->settings['assets'], fn(array $v): bool => in_array($v['mode'], ['image', 'gallery'], true)));
    foreach (array_unique(['poster', ...$roles]) as $role) {
        foreach ($view['assets'][$role] ?? [] as $one) if ($one['href'] !== '' && $one['kind'] === 'image') return $one['href'];
    }
    return '';
}

# The first resource of a prepared material among the roles shown as a download or a link, which a card offers directly with its count; an empty array when there is none
function getNodeDownload(NodeType $type, array $view): array {
    foreach ($type->settings['assets'] as $role => $def) {
        if (in_array($def['mode'], ['download', 'link'], true) && isset($view['assets'][$role][0])) return $view['assets'][$role][0];
    }
    return [];
}

# The facts the view and card show around a stored material; every piece comes from the row or the request caches, so a list adds no statement per material
function getNodeMetaVars(NodeType $type, Node $node): array {
    global $tpl;
    $feat = $type->settings['features'];
    $live = $node->id > 0;
    $comm = $live && $feat['comments'] && $node->comon !== CommentMode::Disabled;
    $cat = ($node->cid > 0) ? (getCategoryMap($type->name)[$node->cid] ?? []) : [];
    $past = $node->pubdate !== null && strtotime($node->pubdate) <= time();
    return [
        'is_live' => $live,
        'is_comm' => $comm,
        'comm_label' => _COMMENTS,
        'chips' => $comm ? [['tone' => 'neutral', 'icon' => 'chat-text', 'label' => $node->comnum, 'title' => _COMMENTS]] : [],
        'mark_html' => $live ? $tpl->getHtmlFrag('link', ['href' => '#node-'.$node->id, 'title' => $node->id, 'label' => $node->id, 'is_num_anchor' => true]) : '',
        'fresh_html' => ($past && $node->status === NodeStatus::Published) ? getTplNewGraphic($node->pubdate) : '',
        'cicon_html' => getCategoryIcon((string)($cat['img'] ?? '')),
        'ctone' => intval($cat['ordern'] ?? 0) % 6,
        'fav_html' => ($live && $feat['favorites']) ? getFavoriteButton($node->id, $type->name) : '',
        'rating_html' => ($live && $feat['rating']) ? getRatingAsync(1, $node->id, 'node.'.$type->name, $node->ratings, $node->score) : '',
        'moder_html' => ($live && checkNodeModer($type)) ? getActionMenu(getNodeModerDial($type, $node, true)) : '',
    ];
}

# Render the resources of a prepared material by the display mode of each role, the downloads apart for the foot; the first poster image goes to the player
function getNodeAssetView(NodeType $type, array $view): array {
    global $tpl;
    $out = ['', ''];
    $poster = (string)($view['assets']['poster'][0]['href'] ?? '');
    foreach ($type->settings['assets'] as $role => $def) {
        $items = $view['assets'][$role] ?? [];
        if (!$items || $def['mode'] === 'none') continue;
        foreach ($items as $i => $one) $items[$i] += ['is_video' => $one['kind'] === 'video', 'is_audio' => $one['kind'] === 'audio'];
        $out[($def['mode'] === 'download') ? 1 : 0] .= $tpl->getHtmlFrag(getNodeTplName('fragments', $def['mode'], $type), [
            'items' => $items,
            'role_title' => getConst($def['title']),
            'poster' => $poster,
            'token' => getSiteToken('node'),
            'report_label' => _NODE_REPORT,
            'download_label' => _DOWNLOAD,
            'visit_label' => _NODE_VISIT,
            'hits_label' => _HITS,
        ]);
    }
    return $out;
}

# Render one prepared material through the view part of its display mode; the poll and the tree branch are rendered apart and handed in
function getNodeViewHtml(NodeType $type, Node $node, array $view, string $rels, array $ext = [], array $live = []): string {
    global $tpl, $conf;
    $rows = '';
    foreach ($view['fields'] as $one) $rows .= $tpl->getHtmlFrag('field-value', ['label' => $one['label_text'], 'value_html' => $one['value_html'],
        'value_text' => $one['value_text']]);
    $open = $node->id > 0 && $type->ext !== 'support';
    $who = ($node->id > 0 && $view['ahref'] !== '') ? [
        !empty($conf['privat']['act'])
            ? ['href' => getSeoUrl(['name' => 'account', 'op' => 'privat', 'uname' => rawurlencode($view['author'])]), 'title' => _SENDMES, 'icon_name' => 'envelope'] : [],
        ['href' => $view['ahref'], 'title' => _PERSONALINFO, 'icon_name' => 'person'],
    ] : [];
    $meta = getNodeMetaVars($type, $node);
    $ask = getNodeContext();
    $moder = $node->id > 0 && checkNodeModer($type);
    $own = !$moder && $type->ext === '' && $node->id > 0 && $ask->uid > 0 && $node->uid === $ask->uid && (getNodeWriter()->getTextSource($node->id)['allow'] ?? false);
    if ($moder) $meta['moder_html'] = getActionMenu(getNodeModerDial($type, $node, true, true));
    elseif ($own) $meta['moder_html'] = getActionMenu(getNodeQuickItems($type, $node));
    [$assets, $files] = getNodeAssetView($type, $view);
    $tools = $meta['fresh_html'].$meta['fav_html'];
    if ($open) $tools .= $tpl->getHtmlFrag('share', ['share_url' => getPublicUrl(['name' => $type->name, 'op' => 'view', 'id' => $node->id, 'route' => $node->path]),
        'share_title' => $node->title]);
    $tools .= getActionMenu($who, true).$meta['moder_html'].$meta['mark_html'];
    return $tpl->getHtmlPart(getNodeTplName('partials', 'view', $type), $view + getNodeViewVars($type) + $meta + [
        'head' => [
            'icon' => getIconName($type->name),
            'title' => $node->title,
            'hint' => $node->title,
            'level' => empty($view['is_preview']) ? 1 : 3,
            'chips' => $meta['chips'],
            'tools_html' => $tools,
        ],
        'rels_head' => ['icon' => 'collection', 'title' => _NODE_RELATED, 'level' => 2],
        'fields_html' => $rows,
        'assets_html' => $assets,
        'files_html' => $files,
        'rels_html' => $rels,
        'poll_html' => $live['poll'] ?? '',
        'tree_html' => $live['tree'] ?? '',
        'ext' => $ext,
    ]);
}

# Answer the refusal of a request with its status: an unknown operation, a wrong method with the allowed ones, a bad parameter or a held type
function setNodeDeny(int $code, array $allow = []): never {
    if ($allow) header('Allow: '.implode(', ', $allow));
    if ($code === 503) header('Retry-After: 60');
    setError($code);
}

# One positive whole number of the query, 0 when it is absent; any other value refuses the request
function getNodeNumber(string $key, int $code = 400): int {
    $raw = getVar('get', $key, 'raw', '');
    if (!is_string($raw) || $raw === '') return 0;
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', $raw) || $raw > 4294967295) setNodeDeny($code);
    return $raw;
}

# The type of the route, from the shared registry of the request; a missing, broken or, for this visitor, disabled type is not found
function getNodeRoute(): NodeType {
    global $conf;
    return getNodeTypeMap()[$conf['name']] ?? setNodeDeny(404);
}

# The list of a type with its filters, sort and page; both answers vary by HX-Request, a page past the end is not found, the home type's first page names the root
function setNodeList(): void {
    global $conf, $tpl, $home, $layout;
    $cat = getNodeNumber('cat');
    $num = getNodeNumber('page') ?: 1;
    $let = getVar('get', 'let', 'raw', '');
    $sort = getVar('get', 'order', 'raw', '');
    $dir = getVar('get', 'dir', 'raw', '');
    $new = getVar('get', 'new', 'raw', '');
    $fav = getVar('get', 'fav', 'raw', '');
    $arch = getVar('get', 'archive', 'raw', '');
    $part = strtolower($_SERVER['HTTP_HX_REQUEST'] ?? '') === 'true';
    header('Vary: HX-Request');
    if ($let !== '' && !preg_match('/^[\p{L}\p{N}]$/Du', $let)) setNodeDeny(400);
    if ($sort !== '' && !in_array($sort, ['published', 'updated', 'title', 'views', 'rating'], true)) setNodeDeny(400);
    if ($dir !== '' && !in_array($dir, ['asc', 'desc'], true)) setNodeDeny(400);
    if (!in_array($new, ['', '1'], true) || !in_array($fav, ['', '1'], true) || !in_array($arch, ['', '1'], true)) setNodeDeny(400);
    $page = '';
    try {
        $type = getNodeRoute();
        $priv = $type->ext === 'support';
        $event = $type->ext === 'event';
        $uid = getNodeContext()->uid;
        if ($priv && $uid < 1 && !checkNodeModer($type)) setNodeDeny(403);
        if ($event ? ($sort !== '' || $dir !== '') : $arch !== '') setNodeDeny(400);
        $set = $type->settings['list'];
        if ($let !== '' && !$set['alpha']) setNodeDeny(400);
        if ($sort !== '' && $sort !== 'published' && !in_array($sort, $set['orders'], true)) setNodeDeny(400);
        if ($fav !== '' && !$type->settings['features']['favorites']) setNodeDeny(400);
        if ($cat && !$type->settings['features']['categories']) setNodeDeny(404);
        $key = $sort ?: $set['order'];
        $way = $dir ?: getNodeSortWay($type, $key);
        $since = getUserLastVisit($uid);
        $mine = (($new !== '' && $since !== '') ? ['new' => 1] : []) + (($fav !== '' && $uid > 0) ? ['fav' => 1] : []);
        $base = ['name' => $type->name] + ($cat ? ['cat' => $cat] : []) + ($let !== '' ? ['let' => rawurlencode($let)] : []) + $mine
            + (($arch !== '') ? ['archive' => 1] : []);
        $link = static fn(int $i): array => ['href' => getSeoUrl($base + (($sort !== '' || $dir !== '') ? ['order' => $key, 'dir' => $way] : [])
            + ['page' => $i])];
        $mode = $type->settings['view']['mode'];
        $views = $set['views'] ?: [NodeQuery::MODEVIEW[$mode]];
        $cats = getCategoryMap($type->name);
        $query = getNodeReader($type)->setNodeType($type);
        if ($event) $query->setNodeArgs(['archive' => $arch !== '']);
        if ($cat && (!isset($cats[$cat]) || !$query->checkNodeCategory($type, $cat))) setNodeDeny(404);
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $pick = getVar('post', 'view', 'var', '');
            if (checkAdminPost('view') && in_array($pick, $views, true)) setCookies('view-'.$type->name, time() + 31536000, $pick);
            setRedirect($link($num)['href'], false, 303);
        }
        $look = getCookies('view-'.$type->name);
        if (!in_array($look, $views, true)) $look = $views[0];
        $tally = getNodeCountMap($type, $query);
        if ($cat) $query->setNodeCategory($cat);
        $lets = ($cat && $set['alpha']) ? $query->getNodeLetters() : $tally['lets'];
        if ($let !== '') $query->setNodeLetter($let);
        $own = ($uid > 0) ? $query->getNodeOwnCount($since, $type->settings['features']['favorites'] ? $uid : 0) : [];
        if (isset($mine['new'])) $query->setNodePublished($since, null);
        if (isset($mine['fav'])) $query->setNodeFavorite($uid);
        if ($sort !== '' || $dir !== '') $query->setNodeOrder($key, $way);
        $count = $query->getNodeCount();
        $pages = max(1, (int)ceil($count / $set['limit']));
        if ($num > $pages) setNodeDeny(404);
        $query->setNodePage($num, $set['limit']);
        if (($sort !== '' || $dir !== '') && $key === $set['order'] && $way === $set['dir']) setRedirect(getSeoUrl($base + ['page' => $num]), false, 301);
        $list = $count ? $query->getNodeList() : [];
        $hand = $list ? getNodeHandler($type) : null;
        $extm = $hand ? $hand->getNodeData($type, $list, 'list') : [];
        $card = ['list' => 'node/docs/card', 'accordion' => 'node/faq/card', 'tiles' => 'node/media/card'][$look]
            ?? ((NodeQuery::MODEVIEW[$mode] === 'cards') ? getNodeTplName('fragments', 'card', $type) : 'node/card');
        $dated = in_array($look, ['cards', 'compact'], true) && ($event || $key === 'published');
        $months = explode(',', _MONTHS);
        $groups = [];
        $rail = [];
        $slot = null;
        foreach ($list as $node) {
            $view = getNodeViewData($type, $node, 'list');
            if ($look === 'rail') {
                $rail[] = ['id' => $node->id, 'href' => $view['href'], 'title' => $view['title'], 'date' => $view['date'], 'date_iso' => $view['date_iso'],
                    'intro_html' => $view['intro_html'], 'is_first' => $rail === []];
                continue;
            }
            $when = $event ? ($extm[$node->id]['starts'] ?? $node->updated) : ($node->pubdate ?? $node->updated);
            $month = $dated ? substr($when, 0, 7) : '';
            if ($month !== $slot) $groups[] = ['label' => $dated ? $months[substr($when, 5, 2) - 1].' '.substr($when, 0, 4) : '', 'count' => 0, 'items_html' => ''];
            $slot = $month;
            $last = array_key_last($groups);
            $groups[$last]['count']++;
            $meta = getNodeMetaVars($type, $node);
            $head = ($look === 'cards') ? ['head' => ['icon' => getIconName($type->name), 'title' => $view['title'], 'href' => $view['href'], 'hint' => $view['title'],
                'level' => 2, 'chips' => $meta['chips'], 'tools_html' => $meta['fresh_html'].$meta['fav_html'].$meta['moder_html'].$meta['mark_html']]] : [];
            $groups[$last]['items_html'] .= $tpl->getHtmlFrag($card, $view + getNodeViewVars($type) + $meta + $head
                + ['cover' => getNodeCover($type, $view), 'download' => getNodeDownload($type, $view), 'ext' => getNodeExtVars($type, $node, $extm[$node->id] ?? []),
                'is_play' => $mode === 'media']);
        }
        $title = getModuleName($type->name);
        $ctitle = $cat ? getConst($cats[$cat]['title']) : '';
        $page = $tpl->getHtmlPart(getNodeTplName('partials', 'list', $type), [
            'head_html' => getNodeHead($type, $base, $key, $way, ['count' => $count, 'total' => $tally['total']] + $own, [
                'cats' => $type->settings['features']['categories'] ? setCategories($type->name, $cat, $tally['cats'], $tally['total']) : '',
                'cat' => $ctitle,
                'lets' => $set['alpha'] ? getLetterNavi($type->name, $cat, $lets, $let) : '',
                'let' => $let,
            ], ['now' => $look, 'all' => $views, 'action' => $link($num)['href']]),
            'intro' => ($cat || $num > 1 || $let !== '' || $mine) ? '' : getConst($type->intro),
            'groups' => $groups,
            'rail' => $rail,
            'rail_name' => 'sl-node-rail-'.$type->name,
            'title' => $title,
            'is_compact' => $look === 'compact',
            'is_row' => $look === 'list',
            'is_tiles' => $look === 'tiles',
            'date_label' => _DATE,
            'read_label' => _READMORE,
            'pager_html' => getTplPagerView($num, $pages, getPageSpan(), $link, ['count' => $count, 'limit' => $set['limit']]),
            'more_href' => ($look !== 'rail' && $num < $pages) ? $link($num + 1)['href'] : '',
            'more_label' => _MORE,
            'empty' => ($let !== '' || $mine)
                ? ['is_found' => true, 'act_url' => getSeoUrl(['name' => $type->name] + ($cat ? ['cat' => $cat] : []) + (($arch !== '') ? ['archive' => 1] : []))]
                : ['act_url' => ($arch === '' && checkNodeFlow($type)) ? getSeoUrl(['name' => $type->name, 'op' => 'add']) : ''],
        ]);
        $plain = $sort === '' && $dir === '' && $let === '' && $new === '' && $fav === '';
        $spot = ($cat ? ['cat' => $cat] : []) + ($num > 1 ? ['page' => $num] : []) + (($arch !== '') ? ['archive' => 1] : []);
        $hkey = ($layout instanceof Layout) ? $layout->getHomeKey() : 0;
        $hslot = $hkey ? $layout->getSlotName($hkey) : '';
        $front = $home || (($hslot === '') ? trim(explode(',', (string)($conf['module'] ?? ''))[0]) : (string)$hslot) === $type->name;
        $seo = ['title' => ($ctitle !== '') ? $ctitle : $title, 'ctitle' => ($ctitle !== '') ? $title : '', 'cid' => $cat, 'kind' => 'collection',
            'robots' => $priv ? 'noindex, nofollow' : ($plain ? '' : 'noindex, follow'),
            'canon' => ($front && !$spot) ? getPublicUrl() : getSeoUrl(['name' => $type->name] + $spot)]
            + ($home ? [] : ['desc' => $cat ? null : getConst($type->intro)]);
        if (!$part) setHead($seo);
    } catch (NodeException $err) {
        if (getNodeStatus($err) === 500) throw $err;
        setNodeDeny(getNodeStatus($err));
    }
    if ($part) {
        echo $tpl->getHtmlFrag('head-title', ['title' => getHeadTitle($seo)]).$page;
        return;
    }
    echo $page;
    setFoot();
}

# Whether the context moderates the type: the main administrator or a moderator named by the type
function checkNodeModer(NodeType $type): bool {
    $ask = getNodeContext();
    return $ask->super || in_array($type->name, $ask->mods, true);
}

# Whether the visitor may use the public form of the type; the writer decides it again on every write, this only decides whether the form is offered
function checkNodeFlow(NodeType $type): bool {
    $ask = getNodeContext();
    $flow = $type->settings['workflow'];
    $user = $ask->uid > 0;
    $open = match ($flow['access']) {
        'all' => true,
        'user' => $user,
        default => $user && array_intersect($flow['groups'], $ask->groups) !== [],
    };
    return $type->active && $type->settings['features']['submit'] && ($open || checkNodeModer($type));
}

# The state a public submission is created in: published without moderation, for a group of direct publication or for a moderator, pending otherwise
function getNodeFlowState(NodeType $type): NodeStatus {
    $ask = getNodeContext();
    $direct = $ask->uid > 0 && array_intersect($type->settings['workflow']['publish'], $ask->groups) !== [];
    return (!$type->settings['features']['moderation'] || $direct || checkNodeModer($type)) ? NodeStatus::Published : NodeStatus::Pending;
}

# The default direction of one sort of a type: the stored one for its default sort, ascending for the title, descending for every other key
function getNodeSortWay(NodeType $type, string $key): string {
    $set = $type->settings['list'];
    return ($key === $set['order']) ? $set['dir'] : (($key === 'title') ? 'asc' : 'desc');
}

# The header of a list, a section of the home page there; the default sort and direction leave the address clean, as the list sends them back there
function getNodeHead(NodeType $type, array $base, string $key, string $way, array $nums, array $wins, array $look): string {
    global $tpl, $home;
    $set = $type->settings['list'];
    $cells = [];
    $names = ['cards' => [_NODE_VCARDS, 'card-text'], 'compact' => [_NODE_VCOMPACT, 'view-list'], 'list' => [_LIST, 'list-ul'], 'accordion' => [_NODE_VACCORD,
        'chevron-bar-expand'], 'tiles' => [_NODE_VTILES, 'grid-3x2-gap'], 'rail' => [_NODE_VRAIL, 'layout-sidebar']];
    foreach ($look['all'] as $one) $cells[] = ['key' => $one, 'title' => $names[$one][0], 'icon_name' => $names[$one][1], 'is_now' => $one === $look['now']];
    $token = $tpl->getHtmlFrag('hidden', ['name_attr' => 'token', 'value_attr' => getSiteToken('view'), 'input_attr' => '']);
    $url = static function (array $pars, string $one, string $dir) use ($set): string {
        $pars = array_filter(array_replace(array_fill_keys(['name', 'cat', 'let', 'new', 'fav', 'archive'], null), $pars), fn($v) => $v !== null);
        return getSeoUrl($pars + (($one === $set['order'] && $dir === $set['dir']) ? [] : ['order' => $one, 'dir' => $dir]));
    };
    $event = $type->ext === 'event';
    $sorts = [];
    $named = '';
    foreach ($event ? [] : ['published' => [_NEW, 'clock-history'], 'updated' => [_NODE_UPDATED, 'arrow-repeat'], 'title' => [_TITLE, 'sort-alpha-down'], 'views' => [_POP, 'eye'],
        'rating' => [_BEST, 'star']] as $one => [$label, $icon]) {
        if ($one !== 'published' && !in_array($one, $set['orders'], true)) continue;
        if ($one === $key) $named = $label;
        $sorts[] = ['href' => $url($base, $one, ($one === $key) ? $way : getNodeSortWay($type, $one)), 'label' => $label, 'icon_name' => $icon, 'is_current' => $one === $key];
    }
    $mine = [];
    foreach (['new' => [_NODE_SINCE, 'stars'], 'fav' => [_NODE_INFAV, 'star-fill']] as $flag => [$label, $icon]) {
        $on = isset($base[$flag]);
        if (!$on && ($nums[$flag] ?? 0) < 1) continue;
        $mine[] = ['href' => $url($on ? array_diff_key($base, [$flag => 0]) : $base + [$flag => 1], $key, $way), 'label' => $label, 'icon_name' => $icon,
            'count' => $nums[$flag] ?? 0, 'is_on' => $on];
    }
    $narrow = count(array_diff_key($base, ['archive' => 0])) > 1;
    $clean = !$narrow && $key === $set['order'] && $way === $set['dir'];
    $feed = isset(getRssFeeds()[$type->name]) ? HOME_PATH.'index.php?go=rss&name='.$type->name.(isset($base['cat']) ? '&cat='.$base['cat'] : '') : '';
    $asc = $way === 'asc';
    return $tpl->getHtmlPart('node/head', [
        'title' => getModuleName($type->name),
        'is_home' => !empty($home),
        'count_title' => _ALLMATERIALS,
        'view_html' => (count($cells) > 1) ? $tpl->getHtmlFrag('mode-switch', ['action' => $look['action'], 'hidden' => $token, 'modes' => $cells, 'field' => 'view',
            'is_view' => true, 'label' => _NODE_VIEW]) : '',
        'count_text' => $narrow ? sprintf(getPluralForm($nums['total'], _MATERIALSOF), $nums['count'], $nums['total'])
            : sprintf(getPluralForm($nums['count'], _MATERIALS), $nums['count']),
        'filters_label' => _NODE_FILTERS,
        'cats_html' => $wins['cats'],
        'cats_label' => _CATEGORIES,
        'cat_name' => ($wins['cat'] !== '') ? $wins['cat'] : _CATEGORIES,
        'is_cat' => $wins['cat'] !== '',
        'lets_html' => $wins['lets'],
        'lets_label' => _NODE_LETTERS,
        'lets_hint' => _NODE_LETHINT,
        'let_name' => ($wins['let'] !== '') ? sprintf(_NODE_ONLETTER, mb_strtoupper($wins['let'])) : _NODE_ABC,
        'is_let' => $wins['let'] !== '',
        'sort_name' => ($named !== '') ? $named : _SHOW,
        'sort_label' => _SORT,
        'show_label' => _SHOW,
        'sorts' => $sorts,
        'mine' => $mine,
        'is_new' => isset($base['new']),
        'is_fav' => isset($base['fav']),
        'new_label' => _NODE_SINCE,
        'fav_label' => _NODE_INFAV,
        'dir_href' => $event ? '' : $url($base, $key, $asc ? 'desc' : 'asc'),
        'arch_href' => $event ? $url(isset($base['archive']) ? array_diff_key($base, ['archive' => 0]) : $base + ['archive' => 1], $key, $way) : '',
        'arch_label' => _NODE_ARCHIVE,
        'is_arch' => isset($base['archive']),
        'dir_label' => $asc ? _ASCENDING : _DESCENDING,
        'dir_title' => $asc ? _ASC : _DESC,
        'is_asc' => $asc,
        'reset_href' => $clean ? '' : getSeoUrl(['name' => $type->name]),
        'reset_label' => _FRESET,
        'find_mod' => (is_active('search') && $type->settings['integrations']['search']) ? $type->name : '',
        'find_label' => _NODE_FIND,
        'hint_href' => HOME_PATH.'index.php?go=1&op=getNodeHint&name='.$type->name,
        'search_label' => _SEARCH,
        'rss_href' => $feed,
        'rss_title' => _RSS,
        'top_label' => _PAGETOP,
        'add_href' => checkNodeFlow($type) ? getSeoUrl(['name' => $type->name, 'op' => 'add']) : '',
        'add_label' => _ADD,
    ]);
}

# The branch of the document tree around one material; the tree is read in batches of getNodeTree() until one comes back short, never one query per row
function getNodeTreeData(NodeQuery $query, NodeType $type, Node $node): array {
    $rows = [];
    $after = 0;
    do {
        $part = $query->setNodeType($type)->getNodeTree($after);
        foreach ($part as $row) $rows[$row['id']] = $row;
        $after = $part ? $part[count($part) - 1]['id'] : 0;
    } while (count($part) === NodeQuery::TREEPART);
    $kids = [];
    foreach ($rows as $id => $row) $kids[isset($rows[$row['parent'] ?? 0]) ? $row['parent'] : 0][] = $id;
    $rank = fn(int $id): array => [$rows[$id]['sort'], mb_strtolower($rows[$id]['title']), $id];
    foreach (array_keys($kids) as $key) usort($kids[$key], fn(int $a, int $b): int => $rank($a) <=> $rank($b));
    $order = [];
    $stack = array_reverse($kids[0] ?? []);
    while ($stack) {
        $id = array_pop($stack);
        if (isset($order[$id])) continue;
        $order[$id] = count($order);
        foreach (array_reverse($kids[$id] ?? []) as $sub) $stack[] = $sub;
    }
    if (!isset($order[$node->id]) || count($order) < 2) return [];
    $link = fn(int $id): array => ['href' => getSeoUrl(['name' => $type->name, 'op' => 'view', 'id' => $id, 'route' => $rows[$id]['path']]), 'title' => $rows[$id]['title']];
    $up = isset($rows[$rows[$node->id]['parent'] ?? 0]) ? $rows[$node->id]['parent'] : 0;
    $trail = [];
    for ($cur = $up; $cur && !isset($trail[$cur]); $cur = isset($rows[$rows[$cur]['parent'] ?? 0]) ? $rows[$cur]['parent'] : 0) $trail[$cur] = $link($cur);
    $level = $kids[$up];
    $pos = array_search($node->id, $level, true);
    $from = max(0, $pos - 10);
    $down = $kids[$node->id] ?? [];
    $items = [];
    foreach (array_slice($level, $from, $pos - $from + 11) as $id) {
        $here = $id === $node->id;
        $items[] = $link($id) + ['is_current' => $here, 'kids' => $here ? array_map($link, array_slice($down, 0, 20)) : [], 'is_more' => $here && count($down) > 20];
    }
    $seq = array_keys($order);
    $prev = $seq[$order[$node->id] - 1] ?? 0;
    $next = $seq[$order[$node->id] + 1] ?? 0;
    return [
        'title' => $node->title,
        'trail' => array_reverse(array_values($trail)),
        'items' => $items,
        'first' => $from,
        'is_before' => $from > 0,
        'is_after' => count($level) > $pos + 11,
        'prev_href' => $prev ? $link($prev)['href'] : '',
        'prev_title' => $prev ? $rows[$prev]['title'] : '',
        'next_href' => $next ? $link($next)['href'] : '',
        'next_title' => $next ? $rows[$next]['title'] : '',
        'toc_label' => _CONTENT,
        'prev_label' => _BACK,
        'next_label' => _NEXT,
    ];
}

# One material of the type by its global id; a view is counted after the answer and never for HEAD, and a support request is refused to a guest before any read
function setNodeView(): void {
    global $conf, $tpl, $com;
    $id = getNodeNumber('id', 404);
    if (!$id) setNodeDeny(404);
    $type = getNodeRoute();
    $priv = $type->ext === 'support';
    if ($priv && getNodeContext()->uid < 1 && !checkNodeModer($type)) setNodeDeny(403);
    try {
        $query = getNodeReader($type);
        $node = $query->getNode($id, $type);
        if ($node === null) {
            $move = getNodeLegacyUrl($type->name, 'view', $id, 0);
            if ($move !== '') setSeoMove(['url' => $move]);
            setNodeDeny(404);
        }
        setSeoMove(['route' => $node->path]);
        $view = getNodeViewData($type, $node, 'view');
        $refs = [];
        foreach ($node->rels ?? [] as $rel) if ($rel->type === 'related') $refs[$rel->rid] = $type->name;
        $rels = '';
        $tgts = [];
        foreach (array_chunk($refs, $query->getTargetSize(), true) as $part) $tgts += $query->getNodeTargetList($part);
        foreach ($tgts as $tgt) {
            $card = ['is_views' => false, 'cover' => '', 'is_play' => $type->settings['view']['mode'] === 'media'] + getNodeViewData($type, $tgt, 'card') + getNodeViewVars($type);
            $card['head'] = ['icon' => getIconName($type->name), 'title' => $card['title'], 'href' => $card['href'], 'hint' => $card['title'], 'level' => 3];
            $rels .= $tpl->getHtmlFrag(getNodeTplName('fragments', 'card', $type), $card);
        }
        $own = ['node', $node->id];
        $pic = getImgText($node->intro, 'full', false, $type->name, $own) ?: getImgText($node->body ?? '', 'full', false, $type->name, $own);
        $cover = getNodeCover($type, $view) ?: ($pic ?: '');
        $hand = getNodeHandler($type);
        $ext = getNodeExtVars($type, $node, $hand ? ($hand->getNodeData($type, [$node], 'view')[$node->id] ?? []) : []);
        $talk = $type->settings['features']['comments'] && $node->comon !== CommentMode::Disabled;
        $feat = $type->settings['features'];
        $tree = $feat['tree'] ? getNodeTreeData($query, $type, $node) : [];
        $poll = ($feat['poll'] && $node->poll) ? getVotingView($node->poll, $type->name) : '';
        $live = [
            'poll' => ($poll !== '') ? $tpl->getHtmlFrag('block-content', ['id' => 'rep'.$type->name, 'is_section' => true, 'content' => $poll, 'has_hr' => true]) : '',
            'tree' => $tree ? $tpl->getHtmlFrag(getNodeTplName('fragments', 'tree', $type), $tree) : '',
        ];
    } catch (NodeException $err) {
        if (getNodeStatus($err) === 500) throw $err;
        setNodeDeny(getNodeStatus($err));
    }
    setHead([
        'title' => $node->title,
        'robots' => $priv ? 'noindex, nofollow' : '',
        'canon' => $view['href'],
        'route' => $node->path,
        'ctitle' => $view['ctitle'],
        'cid' => $node->cid,
        'kind' => $type->settings['integrations']['seo'],
        'desc' => mb_substr($view['intro'], 0, 160),
        'author' => $view['author'],
        'time' => (string)$node->pubdate,
        'mtime' => $node->updated,
        'img' => ($cover === '') ? '' : getPublicUrl($cover),
    ]);
    echo getNodeViewHtml($type, $node, $view, $rels, $ext, $live)
        .($talk ? setComShow($node->id, $com->getTargetMode($type->name, $node->id)->value, $node->path) : '');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        addDeferredTask(static function () use ($id, $type): void {
            try {
                getNodeWriter($type)->updateNodeViews($id, $type);
            } catch (NodeException $err) {
                if ($err->getCode() !== NodeException::NOTFOUND) Logger::addSite('error', 'Node: a view could not be counted', ['nid' => $id, 'code' => $err->getCode()]);
            }
        });
    }
    setFoot();
}

# The public form of a type with preview and submission; every post of a guest passes the captcha of comments first, and a refused one stores nothing
function setNodeForm(): void {
    global $conf, $tpl;
    $type = getNodeRoute();
    if (!$type->settings['features']['submit']) setNodeDeny(404);
    if (!checkNodeFlow($type)) setNodeDeny(403);
    $vals = getNodeFormVals(null);
    $errs = [];
    $note = '';
    $prev = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $act = getVar('post', 'action', 'var', '');
        if (!in_array($act, ['preview', 'submit'], true)) setNodeDeny(400);
        if (!checkSitePost('node')) setNodeDeny(403);
        $human = !checkCaptcha('comment');
        [$input, $vals, $bad, $fresh] = getNodeFormPost($type, checkNodeModer($type), null, $human);
        $state = getNodeFlowState($type);
        if (!$human) $bad = [_SECCODEINCOR];
        if ($bad) {
            $note = implode(' ', $bad);
            http_response_code(422);
        } else {
            try {
                if ($act === 'preview') {
                    $node = getNodeWriter($type)->getNodePreview($type, $input, $state);
                    $one = ($type->ext === 'event') ? ['starts' => $input->ext['starts'], 'ends' => ($input->ext['ends'] === '') ? null : $input->ext['ends'],
                        'place' => trim($input->ext['place'])] : [];
                    $prev = $tpl->getHtmlPart('preview', ['icon' => 'eye', 'title' => _PREVIEW, 'level' => 2, 'content_html' => getNodeViewHtml($type, $node,
                        ['is_preview' => true] + getNodeViewData($type, $node, 'view'), '', getNodeExtVars($type, $node, $one))]);
                } else {
                    $node = getNodeWriter($type)->addNode($type, $input, $state);
                    if ($state === NodeStatus::Pending && $type->settings['workflow']['notify']['pending']) {
                        addAdminMail(true, 'node-'.$type->name, ($node->uid > 0) ? (string)$node->uname : $node->aname, $node->title);
                    }
                    $done = getSeoUrl(['name' => $type->name, 'op' => 'view', 'id' => $node->id, 'route' => $node->path]);
                    if ($state === NodeStatus::Published) setRedirect($done, false, 302, _NODE_ADDED);
                    setRedirect(getSeoUrl(['name' => $type->name]), false, 302, _NODE_PENDING);
                }
            } catch (NodeException $err) {
                $note = getNodeFault($err);
                $errs = getNodeFieldErrors($err);
                http_response_code(getNodeStatus($err));
            }
        }
        if ($note !== '') $vals = deleteNodeUploads($type, $vals, $fresh);
    }
    setHead(['title' => _ADD, 'ctitle' => getModuleName($type->name)]);
    $rows = '';
    foreach (getNodeFormRows($type, $vals, $errs, checkNodeModer($type), false) as $one) {
        $rows .= $tpl->getHtmlFrag('form-field-row', ['label' => $one['label'], 'label_html' => $one['label_html'] ?? '', 'label_for' => $one['for'] ?? '',
            'label_id' => $one['label_id'] ?? '', 'hint' => $one['hint'] ?? '', 'hint_id' => $one['hint_id'] ?? '', 'field_html' => $one['field']]);
    }
    $send = $tpl->getHtmlFrag('hidden', ['name_attr' => 'token', 'value_attr' => getSiteToken('node'), 'input_attr' => ''])
        .$tpl->getHtmlFrag('form-submit', ['acts' => [['name' => 'action', 'value' => 'preview', 'icon' => 'eye', 'label' => _PREVIEW],
            ['name' => 'action', 'value' => 'submit', 'icon' => 'send', 'label' => _SEND]]]);
    $title = getModuleName($type->name).' - '._ADD;
    echo $prev.$tpl->getHtmlPart('form-add', ['icon' => getIconName($type->name), 'title' => $title, 'hint' => $title, 'level' => 1,
        'note_html' => ($note !== '') ? $tpl->getHtmlFrag('alert', ['text' => htmlspecialchars($note, ENT_QUOTES, 'UTF-8'), 'is_warn' => true]) : '',
        'action' => getSeoUrl(['name' => $type->name, 'op' => 'add']), 'form_name' => 'nodeadd', 'fields' => $rows, 'captcha' => getCaptcha('comment'), 'submit' => $send]);
    setFoot();
}

# The canonical file of one stored resource inside the directory of its type, outside thumb, or an empty string for anything else
function getNodeAssetPath(NodeType $type, string $src): string {
    $root = realpath(UPLOADS_DIR.'/'.getUploadFolder($type->name, true));
    $full = ($root === false || $src === '') ? false : realpath($root.'/'.$src);
    if ($root === false || $full === false || !is_file($full)) return '';
    $root = str_replace('\\', '/', $root).'/';
    $full = str_replace('\\', '/', $full);
    return (str_starts_with($full, $root) && !str_starts_with(substr($full, strlen($root)), 'thumb/')) ? $full : '';
}

# One structured resource of the type through the controlled answer; only an allowed GET is counted, right before the body or the redirect
function setNodeAsset(): void {
    $id = getNodeNumber('id', 404);
    if (!$id) setNodeDeny(404);
    $type = getNodeRoute();
    $one = getNodeReader($type)->getNodeAsset($id, $type) ?? setNodeDeny(404);
    $mode = $type->settings['assets'][$one->role]['mode'];
    $count = in_array($mode, ['download', 'link'], true) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
    $hits = static function () use ($id, $type): void {
        try {
            getNodeWriter($type)->updateNodeAssetHits($id, $type);
        } catch (NodeException $err) {
            Logger::addSite('error', 'Node: a download could not be counted', ['aid' => $id, 'code' => $err->getCode()]);
        }
    };
    if (str_starts_with($one->src, 'http://') || str_starts_with($one->src, 'https://')) {
        if (!in_array($mode, ['download', 'link'], true)) setNodeDeny(404);
        if ($count) $hits();
        header('Location: '.$one->src, true, 302);
        exit;
    }
    $path = getNodeAssetPath($type, $one->src);
    if ($path === '') setNodeDeny(404);
    getFileStream($path, ($one->name !== '') ? $one->name : basename($one->src), $one->mime ?? 'application/octet-stream', $mode !== 'download', 'private', $count ? $hits : null);
    exit;
}

# A report that a resource does not work, one a minute for a visitor; the answer returns to the material, the page the report came from
function setNodeReport(): void {
    global $conf, $db;
    $id = getNodeNumber('id', 404);
    if (!$id) setNodeDeny(404);
    if (!checkSitePost('node')) setNodeDeny(403);
    $type = getNodeRoute();
    $key = $conf['user_c'].'-report';
    $wait = (int)($_SESSION[$key] ?? 0) + 60 - time();
    if ($wait > 0) {
        header('Retry-After: '.$wait);
        setNodeDeny(429);
    }
    try {
        getNodeWriter($type)->updateNodeAssetReport($id, $type);
    } catch (NodeException $err) {
        setNodeDeny(in_array($err->getCode(), [NodeException::NOTFOUND, NodeException::INVALID], true) ? 404 : getNodeStatus($err));
    }
    $_SESSION[$key] = time();
    try {
        $nid = getNodeReader($type)->getNodeAsset($id, $type)?->nid ?? 0;
    } catch (NodeException) {
        $nid = 0;
    }
    $path = $nid ? ((new Route($db))->getRouteList('node', [$nid])[$nid] ?? null) : null;
    setRedirect(getSeoUrl(['name' => $type->name] + ($nid ? ['op' => 'view', 'id' => $nid, 'route' => $path] : [])), true, 302, _NODE_REPORTED);
}

# The owner closes or reopens one support request; the assignment and the priority are read from its card, never from the request body
function setNodeSupport(): void {
    global $conf;
    $id = getNodeNumber('id', 404);
    if (!$id) setNodeDeny(404);
    if (!checkSitePost('node')) setNodeDeny(403);
    $type = getNodeRoute();
    $hand = getNodeHandler($type);
    if (!$hand instanceof NodeSupport) setNodeDeny(404);
    $raw = getVar('post', 'state', 'raw', '');
    if (!ctype_digit($raw)) setNodeDeny(422);
    $tgt = getNodeReader($type)->getNodeTarget($type->name, $id) ?? setNodeDeny(404);
    $maps = $conf['node']['support']['state'] ?? [];
    if ($tgt->uid < 1 || $tgt->uid !== getNodeContext()->uid || !in_array((int)$raw, [$maps['staff'] ?? -1, $maps['closed'] ?? -1], true)) setNodeDeny(403);
    $card = $hand->getNodeData($type, [$tgt], 'view')[$id] ?? setNodeDeny(404);
    try {
        $hand->updateNodeSupport($id, $card['aid'], $raw, $card['prio'], getVar('post', 'version', 'num', 0));
    } catch (NodeException $err) {
        setNodeDeny(getNodeStatus($err));
    }
    setRedirect(getSeoUrl(['name' => $type->name, 'op' => 'view', 'id' => $id, 'route' => null]), false, 302, _NODE_SSAVED);
}

if (!defined('ADMIN_FILE')) {
    $njour = getConfigJournal();
    if ($njour && ($njour['why'] === 'journal' || in_array($conf['name'], $njour['types'], true))) setNodeDeny(503);
    $nops = getNodeOps(($op === 'support') ? getNodeRoute()->ext : '');
    $nway = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!isset($nops[$op])) {
        $nmove = getNodeLegacyUrl($conf['name'], $op, getVar('get', 'id', 'num', 0), getVar('get', 'cat', 'num', 0));
        if ($nmove !== '') setSeoMove(['url' => $nmove]);
        setNodeDeny(404);
    }
    if (!in_array($nway, $nops[$op], true)) setNodeDeny(405, $nops[$op]);
    switch ($op) {
        default: setNodeList(); break;
        case 'view': setNodeView(); break;
        case 'add': setNodeForm(); break;
        case 'asset': setNodeAsset(); break;
        case 'report': setNodeReport(); break;
        case 'support': setNodeSupport(); break;
    }
}
