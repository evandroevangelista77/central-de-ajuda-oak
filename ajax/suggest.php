<?php

/**
 * Sugestões no formulário de chamado (JSON): artigos que podem resolver e, se o texto indicar outra categoria
 * com confiança suficiente, a sugestão de troca. POST text, cat (categoria do portal), itil (categoria de chamado).
 */

use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Classifier;
use GlpiPlugin\Ajuda\Search;
use GlpiPlugin\Ajuda\Stats;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sessão expirada.']);
    return;
}
$text = mb_substr(trim((string) ($_POST['text'] ?? $_GET['text'] ?? '')), 0, 5000);
$cat = (int) ($_POST['cat'] ?? $_GET['cat'] ?? 0);
$itil = (int) ($_POST['itil'] ?? $_GET['itil'] ?? 0) ?: ($cat ? Category::itilFor($cat) : 0);
// com o assunto escolhido: artigos dele primeiro (pelo texto, se houver; senão os mais úteis do assunto), depois os demais
$catIds = $cat && Category::get($cat) ? Category::descendants($cat) : [];
$mode = 'text';
$results = [];
if (mb_strlen($text) >= 4) {
    $seen = [];
    foreach (array_merge($catIds ? Search::query($text, 5, $catIds) : [], Search::query($text, 5)) as $r) {
        if (!isset($seen[(int) $r['id']]) && count($results) < 5) {
            $seen[(int) $r['id']] = true;
            $results[] = $r;
        }
    }
}
if (!$results && $catIds) {
    $results = \GlpiPlugin\Ajuda\Article::popular(5, $catIds);
    $mode = 'cat';
}
$sug = mb_strlen($text) >= 12 ? Classifier::suggest($text, $itil) : ['suggest' => false];
if (!empty($sug['suggest']) && ($_POST['log'] ?? '1') === '1') {
    // registra uma vez por categoria sugerida e usuário a cada 10 minutos
    global $DB;
    $recent = countElementsInTable('glpi_plugin_ajuda_events', ['type' => 'cat_suggested', 'users_id' => (int) Session::getLoginUserID(), 'suggested_id' => (int) $sug['best'],
        'date_creation' => ['>', date('Y-m-d H:i:s', time() - 600)]]);
    if (!$recent) {
        Stats::event('cat_suggested', ['itilcategories_id' => $itil, 'suggested_id' => (int) $sug['best'], 'channel' => (string) ($_POST['channel'] ?? 'portal')]);
    }
}
$catName = $catIds ? (string) (Category::get($cat)['name'] ?? '') : '';
echo json_encode(['ok' => true, 'mode' => $mode, 'category' => $catName, 'results' => array_map(function ($r) use ($catIds) {
    return Search::brief($r) + ['in_cat' => in_array((int) $r['categories_id'], $catIds, true)];
}, $results), 'suggestion' => $sug], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
