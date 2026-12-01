<?php

/** Busca ao vivo do portal e do aviso nos formulários nativos (JSON). */

use GlpiPlugin\Ajuda\Search;
use GlpiPlugin\Ajuda\Stats;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sessão expirada.']);
    return;
}
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 300);
$channel = in_array($_GET['channel'] ?? '', ['portal', 'native'], true) ? $_GET['channel'] : 'portal';
$limit = (int) ($_GET['limit'] ?? 6) ?: 6;
// formulário de chamado de outro plugin: com a categoria de chamado (itil), os artigos do assunto vêm primeiro;
// sem texto, os mais úteis do assunto
$itil = (int) ($_GET['itil'] ?? 0);
$pcat = $itil ? \GlpiPlugin\Ajuda\Category::byItil($itil) : null;
$catIds = $pcat ? \GlpiPlugin\Ajuda\Category::descendants((int) $pcat['id']) : [];
$mode = 'text';
if ($q !== '' && $catIds) {
    $res = [];
    foreach (array_merge(Search::query($q, $limit, $catIds), Search::query($q, $limit)) as $r) {
        if (!isset($res[(int) $r['id']]) && count($res) < $limit) {
            $res[(int) $r['id']] = $r;
        }
    }
    $res = array_values($res);
} else {
    $res = $q !== '' ? Search::query($q, $limit) : [];
}
if (!$res && $catIds) {
    $res = \GlpiPlugin\Ajuda\Article::popular($limit, $catIds);
    $mode = 'cat';
}
$apps = ($channel === 'portal' && $q !== '') ? array_map([\GlpiPlugin\Ajuda\Apps::class, 'brief'], \GlpiPlugin\Ajuda\Apps::match($q, 3)) : [];
// o que foi ensinado na tela "Treinar o assistente" vem primeiro
$rule = $q !== '' ? \GlpiPlugin\Ajuda\Teach::find($q) : null;
if ($rule && $rule['target_type'] === 'app' && $channel === 'portal' && ($hit = \GlpiPlugin\Ajuda\Teach::appHit($rule))) {
    $b = \GlpiPlugin\Ajuda\Apps::brief($hit);
    $apps = array_merge([$b], array_values(array_filter($apps, fn ($a) => $a['url'] !== $b['url'])));
} elseif ($rule && $rule['target_type'] === 'article' && ($hit = \GlpiPlugin\Ajuda\Teach::articleHit($rule))) {
    $res = array_merge([$hit], array_values(array_filter($res, fn ($r) => (int) $r['id'] !== (int) $hit['id'])));
}
if (($_GET['log'] ?? '1') === '1' && $q !== '') {
    Stats::search($q, count($res) + count($apps), $channel);   // achou artigo ou sistema = não é lacuna
}
echo json_encode(['ok' => true, 'mode' => $mode, 'category' => $pcat ? (string) $pcat['name'] : '', 'apps' => $apps,
    'results' => array_map(fn ($r) => Search::brief($r) + ['in_cat' => in_array((int) $r['categories_id'], $catIds, true)], $res), 'categories' => $q !== '' ? Search::categories($q, 3) : []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
