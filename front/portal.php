<?php

/**
 * Portal da Central de Ajuda (qualquer usuário logado, inclusive na interface simplificada):
 * busca ao vivo, assuntos em cartões com ícones, navegação por categoria, mais acessados e o assistente flutuante.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Search;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Stats;
use GlpiPlugin\Ajuda\Text;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();

$catId = (int) ($_GET['cat'] ?? 0);
$q = trim((string) ($_GET['q'] ?? ''));
$cat = $catId ? Category::get($catId) : null;
if ($catId && (!$cat || !(int) $cat['is_active'])) {
    $catId = 0;
    $cat = null;
}
$counts = Category::counts();
$e = fn ($v) => Ui::e($v);

Menu::header('Base de conhecimento', 'portal');
echo "<div class='aj-portal'>";

/** Cartões de categoria. */
$catCards = function (array $cats, bool $small = false) use ($counts, $e): string {
    $h = "<div class='aj-cats" . ($small ? ' sm' : '') . "'>";
    foreach ($cats as $c) {
        $n = $counts[(int) $c['id']] ?? 0;
        $h .= "<a class='aj-cat' style='--c:" . $e($c['color']) . "' href='" . $e(Menu::url('/front/portal.php?cat=' . (int) $c['id'])) . "'>"
            . "<span class='ic'><i class='ti " . $e($c['icon']) . "'></i></span><div><h3>" . $e($c['name']) . "</h3>"
            . ($small ? "<span class='n'>" . $n . ' artigo' . ($n === 1 ? '' : 's') . '</span>' : '') . "</div>"
            . (!$small ? "<p>" . $e($c['description'] ?: 'Artigos e orientações sobre ' . mb_strtolower($c['name']) . '.') . "</p><span class='n'>" . $n . ' artigo' . ($n === 1 ? '' : 's') . " ›</span>" : '')
            . "</a>";
    }
    return $h . '</div>';
};

/** Lista de artigos. */
$artList = function (array $rows, string $empty = 'Nenhum artigo por aqui ainda.') use ($e): string {
    if (!$rows) {
        return "<div class='aj-box text-secondary'>" . $e($empty) . '</div>';
    }
    $h = "<div class='aj-arts'>";
    foreach ($rows as $r) {
        $c = Category::get((int) $r['categories_id']);
        $h .= "<a class='aj-art' style='--c:" . $e($c['color'] ?? '#3b82f6') . "' href='" . $e(Article::url((int) $r['id'])) . "'>" . \GlpiPlugin\Ajuda\Illustration::render($r, 'sm')
            . "<div class='b'><div class='t'>" . $e($r['title']) . ((int) $r['is_pinned'] ? " <i class='ti ti-pin text-warning' title='Fixado'></i>" : '') . ($r['audience'] === 'tech' ? " <span class='badge aj-badge' style='--c:#a855f7'>Técnico</span>" : '') . "</div>"
            . "<div class='m'>" . $e(Category::pathName((int) $r['categories_id'])) . ($r['summary'] ? ' · ' . $e(Text::excerpt($r['summary'], 120)) : '') . "</div></div>"
            . "<span class='r'><i class='ti ti-eye me-1'></i>" . (int) $r['views'] . "</span></a>";
    }
    return $h . '</div>';
};

$searchBox = function (string $value = '') use ($e): string {
    return "<form class='aj-search' method='get' action='" . $e(Menu::url('/front/portal.php')) . "' role='search'>"
        . "<div class='aj-search-box'><i class='ti ti-search'></i><input type='search' name='q' value='" . $e($value) . "' autocomplete='off' data-aj-search placeholder='Descreva o problema: \"esqueci minha senha\", \"impressora não imprime\"...' aria-label='Pesquisar na Central de Ajuda'>"
        . "<button class='btn btn-primary' type='submit'>Pesquisar</button></div><div class='aj-results' hidden></div></form>";
};

$ctaBox = function (int $catId = 0) use ($e): string {
    return "<div class='aj-box cta'><h3><i class='ti ti-message-chatbot me-1 text-primary'></i>Não encontrou?</h3>"
        . "<p class='small text-secondary mb-2'>Converse com o " . $e(Settings::get('bot_name')) . " ou abra um chamado: ele já sai na categoria certa e com o que você já viu.</p>"
        . "<div class='d-grid gap-2'><button type='button' class='btn btn-primary' data-aj-open-chat><i class='ti ti-message-chatbot me-1'></i>Perguntar ao assistente</button>"
        . "<a class='btn btn-outline-primary' href='" . $e(Menu::url('/front/abrir.php' . ($catId ? '?cat=' . $catId : ''))) . "'><i class='ti ti-ticket me-1'></i>Abrir chamado</a></div></div>";
};

if ($q !== '') {
    // ------------------------------------------------------------------ resultados da busca
    $res = Search::query($q, 30);
    Stats::search($q, count($res), 'portal');
    $cats = Search::categories($q, 6);
    echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><a href='" . $e(Menu::url('/front/portal.php')) . "'>Base de conhecimento</a><span>›</span><span>Busca</span></div>";
    echo "<div class='mb-3'>" . $searchBox($q) . "</div>";
    echo "<div class='aj-layout'><div>";
    $appHits = \GlpiPlugin\Ajuda\Apps::match($q, 3);
    if ($appHits) {
        echo "<div class='aj-sec' style='margin-top:0'><h2>Sistemas relacionados</h2><small>isso pode ser feito direto no sistema</small></div><div class='aj-cats sm mb-3'>";
        foreach ($appHits as $m) {
            $b = \GlpiPlugin\Ajuda\Apps::brief($m);
            echo "<a class='aj-cat' style='--c:" . $e($b['color']) . "' href='" . $e($b['url']) . "'><span class='ic'><i class='ti " . $e($b['icon']) . "'></i></span><div><h3>" . $e($b['label']) . "</h3><span class='n'>" . $e($b['desc']) . "</span></div></a>";
        }
        echo "</div>";
    }
    echo "<div class='aj-sec'><h2>" . count($res) . ' resultado' . (count($res) === 1 ? '' : 's') . ' para "' . $e($q) . "\"</h2></div>";
    echo $artList($res, 'Não encontramos artigos com essas palavras. Tente descrever de outro jeito, navegue pelos assuntos ou pergunte ao assistente.');
    if ($cats) {
        echo "<div class='aj-sec'><h2>Assuntos relacionados</h2></div>" . $catCards(array_map(fn ($c) => Category::get($c['id']), $cats), true);
    }
    echo "</div><aside class='aj-side'>" . $ctaBox() . "</aside></div>";
} elseif ($cat) {
    // ------------------------------------------------------------------ uma categoria
    echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><a href='" . $e(Menu::url('/front/portal.php')) . "'>Base de conhecimento</a>";
    foreach (Category::path($catId) as $p) {
        echo "<span>›</span>" . ((int) $p['id'] === $catId ? "<span>" . $e($p['name']) . "</span>" : "<a href='" . $e(Menu::url('/front/portal.php?cat=' . (int) $p['id'])) . "'>" . $e($p['name']) . "</a>");
    }
    echo "</div>";
    echo "<div class='aj-cathead' style='--c:" . $e($cat['color']) . "'><span class='ic'><i class='ti " . $e($cat['icon']) . "'></i></span><div><h1>" . $e($cat['name']) . "</h1>"
        . ($cat['description'] ? "<p>" . $e($cat['description']) . "</p>" : '') . "</div></div>";
    echo "<div class='aj-layout'><div>";
    $subs = Category::children($catId);
    if ($subs) {
        echo "<div class='aj-sec' style='margin-top:0'><h2>Assuntos</h2></div>" . $catCards($subs, true);
    }
    $arts = Article::popular(60, Category::descendants($catId));
    echo "<div class='aj-sec'" . ($subs ? '' : " style='margin-top:0'") . "><h2>Artigos</h2><small>os mais acessados primeiro</small></div>";
    echo $artList($arts, 'Ainda não há artigos neste assunto. Pergunte ao assistente ou abra um chamado.');
    echo "</div><aside class='aj-side'>";
    echo "<div class='aj-box'><h3>Pesquisar em " . $e($cat['name']) . "</h3>" . $searchBox() . "</div>";
    echo $ctaBox($catId);
    $check = Category::checklist($catId);
    if ($check) {
        echo "<div class='aj-box'><h3><i class='ti ti-list-check me-1'></i>Ao abrir chamado, tenha em mãos</h3><ul class='aj-checklist small'>";
        foreach ($check as $line) {
            echo '<li>' . $e($line) . '</li>';
        }
        echo "</ul></div>";
    }
    echo "</aside></div>";
} else {
    // ------------------------------------------------------------------ início
    $top = [];
    global $DB;
    foreach ($DB->request(['SELECT' => ['query', 'COUNT' => 'id AS n'], 'FROM' => 'glpi_plugin_ajuda_events', 'WHERE' => ['type' => 'search', 'hits' => ['>', 0], 'date_creation' => ['>', date('Y-m-d', strtotime('-60 days'))]],
        'GROUPBY' => 'query', 'ORDER' => ['n DESC'], 'LIMIT' => 6]) as $r) {
        $top[] = (string) $r['query'];
    }
    echo "<section class='aj-hero'><div class='aj-crumbs mb-2'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(Settings::get('hub_title')) . "</a><span>›</span><span>Base de conhecimento</span></div>"
        . "<h1>" . $e(Settings::get('portal_title')) . "</h1><p>" . $e(Settings::get('portal_subtitle')) . "</p>" . $searchBox();
    if ($top) {
        echo "<div class='aj-chips'><span class='small text-secondary me-1'>Mais procurados:</span>";
        foreach ($top as $t) {
            echo "<a class='aj-chip' href='" . $e(Menu::url('/front/portal.php?q=' . rawurlencode($t))) . "'>" . $e($t) . "</a>";
        }
        echo "</div>";
    }
    echo "<div class='d-flex flex-wrap gap-2 mt-3'><button type='button' class='btn btn-outline-primary' data-aj-open-chat><i class='ti ti-message-chatbot me-1'></i>Conversar com o assistente</button>"
        . "<a class='btn btn-outline-secondary' href='" . $e(Menu::url('/front/abrir.php')) . "'><i class='ti ti-ticket me-1'></i>Abrir chamado guiado</a>"
        . (\GlpiPlugin\Ajuda\Innovation::enabled() ? "<a class='btn btn-outline-secondary' href='" . $e(Menu::url('/front/inovacao.php')) . "'><i class='ti ti-bulb me-1'></i>Tenho uma ideia</a>" : '')
        . "</div></section>";

    $roots = Category::children(0);
    echo "<div class='aj-sec'><h2>Navegue por assunto</h2><small>" . count($roots) . " assuntos</small></div>";
    echo $roots ? $catCards($roots) : "<div class='aj-box text-secondary'>Nenhum assunto cadastrado ainda." . (Access::canConfigure() ? " <a href='" . $e(Menu::url('/front/categorias.php')) . "'>Cadastrar categorias</a>." : '') . "</div>";
    if (\GlpiPlugin\Ajuda\Innovation::enabled()) {
        echo "<a class='aj-idea' href='" . $e(Menu::url('/front/inovacao.php')) . "'><span class='ic'><i class='ti ti-bulb'></i></span><div class='flex-grow-1'><h3>" . $e(\GlpiPlugin\Ajuda\Innovation::cfg()['banner_title']) . "</h3>"
            . "<p>" . $e(\GlpiPlugin\Ajuda\Innovation::cfg()['banner_text']) . "</p></div>"
            . "<span class='btn btn-primary'><i class='ti ti-send me-1'></i>Enviar ideia</span></a>";
    }
    echo "<div class='row g-4'><div class='col-lg-7'><div class='aj-sec'><h2>Mais acessados</h2></div>" . $artList(Article::popular(8)) . "</div>"
        . "<div class='col-lg-5'><div class='aj-sec'><h2>Novidades na base</h2></div>" . $artList(Article::recent(5)) . "</div></div>";
}
echo "</div>";

// assistente flutuante
echo "<button type='button' class='aj-fab' data-aj-fab><i class='ti ti-message-chatbot'></i><span>Precisa de ajuda?</span></button>";
echo "<div class='aj-pop' data-aj-pop hidden><div class='aj-chat' data-aj-chat data-channel='widget'></div></div>";
Menu::footer();
