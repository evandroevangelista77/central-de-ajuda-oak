<?php

/** Base de conhecimento (gestão): Tabela principal agrupada por situação, indicadores e gaveta com resumo e ações. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Drawer;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Search;
use GlpiPlugin\Ajuda\Text;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canView() || Access::canWrite());
global $DB;
$e = fn ($v) => Ui::e($v);

$f = [
    'q' => trim((string) ($_GET['q'] ?? '')), 'status' => (string) ($_GET['status'] ?? ''), 'cat' => (int) ($_GET['cat'] ?? 0),
    'audience' => (string) ($_GET['audience'] ?? ''), 'owner' => (int) ($_GET['owner'] ?? 0), 'due' => !empty($_GET['due']) ? 1 : 0,
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = [];
if (isset(Article::STATUS[$f['status']])) {
    $where['status'] = $f['status'];
}
if ($f['cat']) {
    $where['categories_id'] = Category::descendants($f['cat']);
}
if (isset(Article::AUDIENCE[$f['audience']])) {
    $where['audience'] = $f['audience'];
}
if ($f['owner']) {
    $where['owner_users_id'] = $f['owner'];
}
if ($f['due']) {
    $where['status'] = 'published';
    $where['review_at'] = ['<', Db::today()];
}
if ($f['q'] !== '') {
    $ids = array_column(Search::query($f['q'], 500, null, false), 'id');
    $where['id'] = $ids ?: [0];
}
$rows = iterator_to_array($DB->request(['FROM' => Db::t('articles'), 'WHERE' => $where, 'ORDER' => ['date_mod DESC']]), false);

Menu::header('Base de conhecimento', 'base');
echo "<div class='aj-dash'>";
$actions = (Access::canCreate() ? Ui::button('Novo artigo', Menu::url('/front/editar.php')) : '')
    . Ui::button('Ver o portal', Menu::url('/front/portal.php'), 'ti-lifebuoy', 'btn-outline-secondary')
    . (Access::canConfigure() ? Ui::button('Importar da base do GLPI', Menu::url('/front/config.php#importar'), 'ti-file-import', 'btn-outline-secondary') : '');
echo Ui::title('Base de conhecimento', 'Artigos da Central de Ajuda, independentes da base nativa do GLPI: escrita em passos, revisão, publicação e revalidação periódica.', $actions);

// ---------------------------------------------------------------- indicadores (base inteira, não filtrada)
$all = Db::rows('articles');
$by = fn (callable $fn) => array_values(array_filter($all, $fn));
$sets = [
    'pub' => ['Publicados', '#22c55e', 'ti-circle-check', $by(fn ($a) => $a['status'] === 'published'), 'Artigos visíveis no portal.'],
    'rev' => ['Em revisão', '#f59e0b', 'ti-eye-check', $by(fn ($a) => $a['status'] === 'review'), 'Aguardando quem tem o direito de publicar.'],
    'dra' => ['Rascunhos', '#94a3b8', 'ti-pencil', $by(fn ($a) => $a['status'] === 'draft'), 'Ainda em escrita.'],
    'due' => ['Revalidação vencida', '#ef4444', 'ti-calendar-exclamation', $by(fn ($a) => $a['status'] === 'published' && $a['review_at'] && $a['review_at'] < Db::today()), 'O responsável precisa confirmar que continuam certos.'],
    'bad' => ['Mal avaliados', '#ec4899', 'ti-thumb-down', $by(fn ($a) => (int) $a['helpful_no'] >= 3 && (int) $a['helpful_no'] > (int) $a['helpful_yes']), 'Mais "não ajudou" do que "ajudou".'],
];
echo "<div class='aj-kpis'>";
foreach ($sets as $k => [$label, $color, $icon, $list, $lead]) {
    $items = array_map(fn ($a) => [$a['title'], Category::pathName((int) $a['categories_id']) . ' · ' . Ui::userName((int) $a['owner_users_id']), Ui::badge(Article::statusLabel($a['status']), Article::statusColor($a['status'])), Menu::url('/front/editar.php?id=' . (int) $a['id']), $color], array_slice($list, 0, 100));
    Drawer::add('k-' . $k, $label, $icon, $color, Drawer::list($items, $lead, 'Total', (string) count($list)));
    echo Ui::kpi($label, (string) count($list), $lead, $color, 'k-' . $k);
}
echo "</div>";

// ---------------------------------------------------------------- filtros
$users = [];
foreach ($DB->request(['SELECT' => ['owner_users_id'], 'DISTINCT' => true, 'FROM' => Db::t('articles'), 'WHERE' => ['owner_users_id' => ['>', 0]]]) as $r) {
    $users[(int) $r['owner_users_id']] = Ui::userName((int) $r['owner_users_id']);
}
asort($users);
echo "<form method='get' class='card mb-3'><div class='card-body aj-filters'>"
    . Ui::filter('Pesquisar', "<input class='form-control' name='q' value='" . $e($f['q']) . "' placeholder='título, palavra-chave, passo...'>", 'min-width:240px;flex:1')
    . Ui::filter('Situação', Ui::select('status', array_map(fn ($s) => $s[0], Article::STATUS), $f['status'], '', 'Todas'))
    . Ui::filter('Categoria', Ui::select('cat', Category::options(), $f['cat'] ?: '', '', 'Todas'), 'min-width:220px')
    . Ui::filter('Público', Ui::select('audience', Article::AUDIENCE, $f['audience'], '', 'Todos'))
    . Ui::filter('Responsável', Ui::select('owner', $users, $f['owner'] ?: '', '', 'Todos'))
    . "<div><label class='lbl'>&nbsp;</label><label class='form-check mb-0 mt-1'><input class='form-check-input' type='checkbox' name='due' value='1'" . ($f['due'] ? ' checked' : '') . "><span class='form-check-label'>Só vencidos</span></label></div>"
    . "<div><button class='btn btn-primary' type='submit'><i class='ti ti-search me-1'></i>Filtrar</button></div></div></form>";

// ---------------------------------------------------------------- Tabela principal
$per = 50;
$total = count($rows);
$rows = array_slice($rows, ($page - 1) * $per, $per);
$order = ['review' => 0, 'draft' => 1, 'published' => 2, 'archived' => 3];
usort($rows, fn ($a, $b) => [$order[$a['status']] ?? 9, $b['date_mod']] <=> [$order[$b['status']] ?? 9, $a['date_mod']]);
$groups = [];
foreach ($rows as $a) {
    $s = $a['status'];
    $groups[$s] ??= ['title' => Article::statusLabel($s), 'color' => Article::statusColor($s), 'rows' => []];
    $id = (int) $a['id'];
    $votes = (int) $a['helpful_yes'] + (int) $a['helpful_no'];
    $rate = $votes ? (int) $a['helpful_yes'] / $votes * 100 : 0;
    $late = $s === 'published' && $a['review_at'] && $a['review_at'] < Db::today();
    $owner = Ui::userName((int) $a['owner_users_id']);
    $steps = (int) countElementsInTable(Db::t('steps'), ['articles_id' => $id]);

    // gaveta da linha: resumo e ações
    $btns = [['Abrir ficha', Menu::url('/front/editar.php?id=' . $id), 'ti-pencil', 'btn-primary'], ['Ver no portal', Article::url($id), 'ti-eye', 'btn-outline-secondary']];
    $acts = '';
    if (Access::canPublish()) {
        if ($s !== 'published') {
            $acts .= Menu::actionForm('article_status', ['id' => $id, 'status' => 'published', 'back' => $_SERVER['REQUEST_URI'] ?? ''], "<button class='btn btn-success' type='submit'><i class='ti ti-send me-1'></i>Publicar</button>");
        }
        if ($s === 'published') {
            $acts .= Menu::actionForm('article_revalidate', ['id' => $id, 'back' => $_SERVER['REQUEST_URI'] ?? ''], "<button class='btn btn-outline-success' type='submit'><i class='ti ti-calendar-check me-1'></i>Revalidar</button>")
                . Menu::actionForm('article_status', ['id' => $id, 'status' => 'archived', 'back' => $_SERVER['REQUEST_URI'] ?? ''], "<button class='btn btn-outline-secondary' type='submit'><i class='ti ti-archive me-1'></i>Arquivar</button>", 'd-inline', 'Arquivar este artigo? Ele sai do portal.');
        }
    }
    Drawer::add('a' . $id, $a['title'], 'ti-file-text', Article::statusColor($s),
        Drawer::lead(Category::pathName((int) $a['categories_id']) . ' · ' . Article::AUDIENCE[$a['audience']])
        . "<div class='mb-2'>" . $e(Text::excerpt($a['summary'] ?: $a['intro'], 400)) . "</div>"
        . Drawer::section('Situação')
        . Drawer::item('Situação', $s === 'review' && $a['review_note'] ? $a['review_note'] : 'Versão ' . (int) $a['version'], Ui::badge(Article::statusLabel($s), Article::statusColor($s)))
        . Drawer::item('Responsável', 'Revalidar até ' . Ui::date($a['review_at']), Ui::avatar($owner), '', $late ? '#ef4444' : '#3b82f6')
        . Drawer::item('Uso', (int) $a['views'] . ' leituras · ' . $steps . ' passo(s)', '<b>' . (int) $a['deflected'] . '</b> chamado(s) evitado(s)', '', '#22c55e')
        . Drawer::item('Avaliação', 'Ajudou ' . (int) $a['helpful_yes'] . ' × não ajudou ' . (int) $a['helpful_no'], $votes ? '<b>' . round($rate) . '%</b>' : '—', '', '#f59e0b')
        . Drawer::actions($btns) . ($acts !== '' ? "<div class='aj-dr-actions'>$acts</div>" : ''));

    $groups[$s]['rows'][] = [
        'name' => $a['title'], 'sub' => Category::pathName((int) $a['categories_id']) . ($a['audience'] === 'tech' ? ' · técnico' : '') . ($a['source'] !== 'manual' ? ' · origem: ' . ($a['source'] === 'glpi' ? 'base do GLPI' : 'chamado #' . (int) $a['source_id']) : ''),
        'url' => Menu::url('/front/editar.php?id=' . $id), 'drawer' => 'a' . $id, 'late' => $late,
        'cells' => [
            [Ui::avatar($owner), 'aj-cell-av'],
            [Ui::stCell(Article::statusLabel($s), Article::statusColor($s)), 'aj-cell-st'],
            [$votes ? Ui::timeline($rate) : "<small class='text-secondary'>sem votos</small>", 'aj-cell-tl'],
            ['<b>' . (int) $a['views'] . '</b>', 'aj-cell-val'],
            [Ui::date($a['review_at']), 'aj-cell-dl' . ($late ? ' late' : '')],
            [Ui::stars($votes ? (int) max(1, round($rate / 20)) : 0, $votes ? round($rate) . '% acharam útil' : 'sem avaliações'), 'aj-cell-pr'],
        ],
    ];
}
echo Ui::mainTable([['Responsável', '96px'], ['Situação', '140px'], ['Ajudou', '150px'], ['Leituras', '90px'], ['Revalidar até', '120px'], ['Avaliação', '120px']], array_values($groups),
    $f === ['q' => '', 'status' => '', 'cat' => 0, 'audience' => '', 'owner' => 0, 'due' => 0] ? 'A base ainda está vazia. Clique em "Novo artigo" ou importe os artigos da base do GLPI.' : 'Nenhum artigo com esses filtros.');
echo Ui::pager($total, $page, $per, $f);
echo "</div>";
Menu::footer();
