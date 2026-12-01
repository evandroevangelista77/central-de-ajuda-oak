<?php

/**
 * Painel de indicadores: chamados evitados × abertos (taxa de desvio), buscas sem resultado (lacunas da base),
 * avaliação dos artigos, sugestão de categoria aceita, assistente e saúde da base. Cada cartão abre a gaveta com a lista.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Drawer;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Stats;
use GlpiPlugin\Ajuda\Text;
use GlpiPlugin\Ajuda\Ticketing;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canReports());
$f = Stats::filters($_GET);
$k = Stats::kpis($f);
$e = fn ($v) => Ui::e($v);
$pct = fn ($v) => $v === null ? '—' : number_format($v, 0, ',', '.') . '%';
$dt = fn ($d) => date('d/m H:i', strtotime((string) $d));

Menu::header('Painel de indicadores', 'painel');
echo "<div class='aj-dash'>";
echo Ui::title('Painel de indicadores', 'Quanto a Central evita de chamados, o que as pessoas procuram e não acham, e a saúde da base. Clique em qualquer cartão para ver a lista.',
    Ui::button('Experiência dos usuários', '#experiencia', 'ti-mood-heart', 'btn-outline-secondary') . Ui::button('Relatório PDF', Menu::url('/front/relatorio.php?' . http_build_query(['from' => $f['from'], 'to' => $f['to'], 'cat' => $f['cat']])), 'ti-file-type-pdf', 'btn-outline-secondary'));

echo "<form method='get' class='card mb-3'><div class='card-body aj-filters'>"
    . Ui::filter('De', "<input class='form-control' type='date' name='from' value='" . $e($f['from']) . "'>")
    . Ui::filter('Até', "<input class='form-control' type='date' name='to' value='" . $e($f['to']) . "'>")
    . Ui::filter('Assunto', Ui::select('cat', Category::options(), $f['cat'] ?: '', '', 'Todos'), 'min-width:240px')
    . "<div><button class='btn btn-primary' type='submit'><i class='ti ti-search me-1'></i>Filtrar</button></div></div></form>";

// ---------------------------------------------------------------- gavetas
$artItem = fn (array $a, string $right, string $color) => [$a['title'], Category::pathName((int) $a['categories_id']), $right, Article::url((int) $a['id']), $color];
Drawer::add('defl', 'Chamados evitados', 'ti-shield-check', '#22c55e', Drawer::list(array_map(fn ($a) => $artItem($a, '<b>' . (int) $a['n'] . '</b>', '#22c55e'), Stats::topArticles($f, 'deflected', 30)),
    'Artigos que mais resolveram sem chamado (o usuário clicou em "resolveu" no artigo ou no assistente).', 'Total no período', (string) $k['deflected'], 'Nenhum chamado evitado no período.'));
$tickets = array_map(function ($r) {
    $t = new Ticket();
    $name = $t->getFromDB((int) $r['tickets_id']) ? $t->fields['name'] : 'Chamado #' . (int) $r['tickets_id'];
    return ['#' . (int) $r['tickets_id'] . ' · ' . $name, Category::itilName((int) $r['itilcategories_id']) . ' · ' . date('d/m H:i', strtotime($r['date_creation'])), $r['channel'] === 'assistant' ? Ui::badge('via assistente', '#6366f1') : '', Ticketing::url((int) $r['tickets_id']), '#3b82f6'];
}, Stats::rows($f, 'ticket', 100));
Drawer::add('tick', 'Chamados abertos pela Central', 'ti-ticket', '#3b82f6', Drawer::list($tickets, 'Chamados abertos pelo formulário guiado ou pelo assistente.', 'Total', (string) $k['ticket'], 'Nenhum chamado aberto pela Central no período.'));
$gaps = Stats::gaps($f, 50);
Drawer::add('gaps', 'Buscas sem resultado', 'ti-search-off', '#ef4444', Drawer::list(array_map(fn ($g) => ['"' . $g['query'] . '"', count($g['users']) . ' pessoa(s) · última em ' . date('d/m H:i', strtotime($g['last'])), '<b>' . $g['n'] . '×</b>',
    Access::canTrain() ? Menu::url('/front/treinar.php?' . http_build_query(['q' => $g['query'], 'status' => 'pending'])) : (Access::canCreate() ? Menu::url('/front/editar.php?' . http_build_query(['titulo' => $g['query']])) : ''), '#ef4444'], $gaps), 'O que as pessoas procuraram e não acharam: candidatos a novos artigos (ou a sinônimos).', 'Buscas sem resultado', (string) $k['search_empty'], 'Todas as buscas encontraram algo.'));
Drawer::add('help', 'Avaliação dos artigos', 'ti-thumb-up', '#f59e0b', Drawer::section('Mais "ajudou"') . Drawer::list(array_map(fn ($a) => $artItem($a, '<b>' . (int) $a['n'] . '</b>', '#22c55e'), Stats::topArticles($f, 'helpful', 10)), '', '', '', 'Nenhum voto positivo.')
    . Drawer::section('Mais "não ajudou" (revisar)') . Drawer::list(array_map(fn ($a) => $artItem($a, '<b>' . (int) $a['n'] . '</b>', '#ef4444'), Stats::topArticles($f, 'not_helpful', 10)), '', '', '', 'Nenhum voto negativo.'));
$sugRows = array_map(fn ($r) => [Category::itilName((int) $r['suggested_id']), ($r['type'] === 'cat_accepted' ? 'Aceita' : 'Mantida a escolhida: ' . Category::itilName((int) $r['itilcategories_id'])) . ' · ' . date('d/m H:i', strtotime($r['date_creation'])),
    Ui::badge($r['type'] === 'cat_accepted' ? 'aceita' : 'recusada', $r['type'] === 'cat_accepted' ? '#22c55e' : '#94a3b8'), (int) $r['tickets_id'] ? Ticketing::url((int) $r['tickets_id']) : '', $r['type'] === 'cat_accepted' ? '#22c55e' : '#94a3b8'], Stats::rows($f, ['cat_accepted', 'cat_kept'], 100));
Drawer::add('sug', 'Sugestão de categoria', 'ti-arrows-exchange', '#a855f7', Drawer::list($sugRows, 'Chamados em que o formulário sugeriu outra categoria. "Aceita" = o usuário trocou; "recusada" = manteve a dele (o técnico ainda pode reclassificar).', 'Mostradas no período', (string) $k['cat_suggested'], 'Nenhuma sugestão no período.'));
global $DB;
$convs = iterator_to_array($DB->request(['FROM' => Db::t('conversations'), 'WHERE' => ['date_creation' => ['>=', $f['from'] . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]], 'ORDER' => ['id DESC'], 'LIMIT' => 100]), false);
$cst = ['open' => ['sem desfecho', '#94a3b8'], 'resolved' => ['resolveu', '#22c55e'], 'ticket' => ['virou chamado', '#3b82f6'], 'idea' => ['virou ideia (VMO)', '#a855f7']];
Drawer::add('conv', 'Conversas com o assistente', 'ti-message-chatbot', '#6366f1', Drawer::list(array_map(fn ($c) => [(string) ($c['first_question'] ?: '(sem pergunta)'), Ui::userName((int) $c['users_id']) . ' · ' . $dt($c['date_creation']) . ' · ' . (int) $c['messages'] . ' mensagens' . ((int) $c['ai_used'] ? ' · IA' : ''),
    Ui::badge($cst[$c['status']][0] ?? $c['status'], $cst[$c['status']][1] ?? '#94a3b8'), (int) $c['tickets_id'] ? Ticketing::url((int) $c['tickets_id']) : '', $cst[$c['status']][1] ?? '#94a3b8'], $convs), 'Últimas conversas do período.', 'Total', (string) $k['conversations'], 'Ninguém conversou com o assistente no período.'));
$overdue = Db::rows('articles', ['status' => 'published', 'review_at' => ['<', Db::today()]], ['review_at ASC'], 100);
Drawer::add('due', 'Revalidação vencida', 'ti-calendar-exclamation', '#ef4444', Drawer::list(array_map(fn ($a) => [$a['title'], Ui::userName((int) $a['owner_users_id']) . ' · venceu em ' . Ui::date($a['review_at']), '', Menu::url('/front/editar.php?id=' . (int) $a['id']), '#ef4444'], $overdue),
    'Artigos publicados cujo responsável ainda não confirmou que continuam certos.', 'Total', (string) count($overdue), 'Nenhum artigo vencido.'));

$ideas = array_map(function ($r) {
    [$label, $color] = \GlpiPlugin\Ajuda\Innovation::status((string) $r['status']);
    return [$r['title'], Ui::userName((int) $r['users_id']) . ' · ' . date('d/m H:i', strtotime((string) $r['date_creation'] . ' UTC')) . ($r['status'] === 'declined' && $r['reason'] ? ' · ' . $r['reason'] : ''),
        Ui::badge($label, $color), Session::haveRight('plugin_vmo', CREATE) ? \GlpiPlugin\Ajuda\Innovation::vmoUrl() . '?intake=' . (int) $r['id'] : '', $color];
}, \GlpiPlugin\Ajuda\Innovation::sent($f['from'], $f['to'], 100));
Drawer::add('idea', 'Ideias enviadas', 'ti-bulb', '#a855f7', Drawer::list($ideas, 'Ideias enviadas pela Central direto ao VMO (sem chamado). O time do VMO registra a iniciativa ou encerra com um motivo em "Requisições de Iniciativa".', 'Total', (string) $k['innovation'], 'Nenhuma ideia enviada no período.')
    . (\GlpiPlugin\Ajuda\Innovation::vmoActive() && Session::haveRight('plugin_vmo', READ) ? Drawer::actions([['Abrir Requisições de Iniciativa (VMO)', \GlpiPlugin\Ajuda\Innovation::vmoUrl(), 'ti-external-link', 'btn-primary']]) : ''));

// ---------------------------------------------------------------- cartões
echo "<div class='aj-kpis'>"
    . Ui::kpi('Taxa de desvio', $pct($k['deflection']), $k['deflected'] . ' evitados × ' . $k['ticket'] . ' abertos', $k['deflection'] === null ? '#94a3b8' : ($k['deflection'] >= 30 ? '#22c55e' : ($k['deflection'] >= 15 ? '#f59e0b' : '#ef4444')), 'defl')
    . Ui::kpi('Chamados evitados', (string) $k['deflected'], 'resolveram pela base', '#22c55e', 'defl')
    . Ui::kpi('Chamados pela Central', (string) $k['ticket'], 'formulário guiado e assistente', '#3b82f6', 'tick')
    . Ui::kpi('Buscas sem resultado', $pct($k['empty_rate']), $k['search_empty'] . ' de ' . $k['searches'] . ' buscas', '#ef4444', 'gaps')
    . Ui::kpi('Artigos úteis', $pct($k['helpful_rate']), $k['helpful'] . ' ajudou × ' . $k['not_helpful'] . ' não', '#f59e0b', 'help')
    . Ui::kpi('Sugestão de categoria aceita', $pct($k['accept_rate']), $k['cat_suggested'] . ' sugestões mostradas', '#a855f7', 'sug')
    . Ui::kpi('Conversas no assistente', (string) $k['conversations'], $k['assist'] . ' perguntas', '#6366f1', 'conv')
    . Ui::kpi('Leituras de artigos', (string) $k['view'], 'no período', '#06b6d4')
    . Ui::kpi('Ideias enviadas', (string) $k['innovation'], 'requisições de inovação' . (\GlpiPlugin\Ajuda\Innovation::vmoActive() ? ' para o VMO' : ''), '#a855f7', 'idea')
    . Ui::kpi('Artigos publicados', (string) $k['published'], $k['pending'] . ' em revisão', '#14b8a6')
    . Ui::kpi('Revalidação vencida', (string) $k['overdue'], 'artigos para revisar', $k['overdue'] ? '#ef4444' : '#22c55e', 'due')
    . "</div>";

// ---------------------------------------------------------------- experiência dos usuários
$xu = \GlpiPlugin\Ajuda\Experience::users($f);
$xd = \GlpiPlugin\Ajuda\Experience::doubts($f, 10);
$xconv = [];
foreach ($xu as $x) {
    foreach ($x['period'] as $c) {
        $xconv[] = $c + ['uname' => $x['name']];
    }
}
$xs = array_filter($xconv, fn ($c) => $c['xp_score'] !== null);
$xavg = $xs ? (int) round(array_sum(array_map(fn ($c) => (int) $c['xp_score'], $xs)) / count($xs)) : null;
$xgood = $xs ? count(array_filter($xs, fn ($c) => (int) $c['xp_score'] >= 80)) / count($xs) * 100 : null;
$convItem = function (array $c, bool $who = false) use ($dt): array {
    [$bl, $bc] = \GlpiPlugin\Ajuda\Experience::band($c['xp_score'] === null ? null : (int) $c['xp_score']);
    $st = ['resolved' => 'resolveu', 'ticket' => 'virou chamado', 'idea' => 'virou ideia'][$c['status']] ?? 'sem desfecho';
    return [(string) ($c['first_question'] ?: '(sem pergunta)'), ($who ? $c['uname'] . ' · ' : '') . $dt($c['date_creation']) . ' · ' . (int) $c['messages'] . ' mensagens · ' . $st
        . ((string) $c['xp_reasons'] !== '' ? ' · ' . $c['xp_reasons'] : ''), '<b>' . ($c['xp_score'] === null ? '—' : (int) $c['xp_score']) . '</b> ' . Ui::e($bl), '', $bc];
};
usort($xs, fn ($a, $b) => (int) $a['xp_score'] <=> (int) $b['xp_score']);
Drawer::add('xpconv', 'Nota das conversas', 'ti-mood-smile', '#22c55e', Drawer::list(array_map(fn ($c) => $convItem($c, true), array_slice($xs, 0, 60)),
    'Cada conversa recebe uma nota de 0 a 100 no fim da interação (resolveu, virou chamado ou ideia, ou 30 minutos sem mensagem). As piores primeiro, com o motivo da nota.', 'Média', $xavg === null ? '—' : (string) $xavg, 'Nenhuma conversa avaliada no período.'));
$byLevel = [];
foreach ($xu as $x) {
    $byLevel[$x['level'][0]][] = $x;
}
foreach (\GlpiPlugin\Ajuda\Experience::LEVELS as [, $lname, $lcolor, $ldesc]) {
    Drawer::add('xpl-' . md5($lname), 'Nível ' . $lname, 'ti-user-check', $lcolor, Drawer::list(array_map(fn ($x) => [$x['name'], $x['n'] . ' conversa(s) no período · nota média ' . ($x['avg'] ?? '—')
        . ($x['doubts'] ? ' · ' . implode(' · ', array_map(fn ($d) => '"' . Text::excerpt($d['text'], 40) . '"', $x['doubts'])) : ''), '<b>' . $x['proficiency'] . '</b>', '', $lcolor], $byLevel[$lname] ?? []),
        $ldesc, 'Pessoas', (string) count($byLevel[$lname] ?? []), 'Ninguém neste nível no período.'));
}
echo "<div class='aj-sec mt-4' id='experiencia'><h2><i class='ti ti-mood-heart me-1'></i>Experiência dos usuários</h2><small>nota de cada conversa no fim da interação e nível de cada pessoa com o GLPI (últimos 180 dias)</small></div>";
$lvlKpis = '';
foreach (\GlpiPlugin\Ajuda\Experience::LEVELS as [, $lname, $lcolor]) {
    $lvlKpis .= Ui::kpi($lname, (string) count($byLevel[$lname] ?? []), 'pessoa(s)', $lcolor, 'xpl-' . md5($lname));
}
echo "<div class='aj-kpis'>"
    . Ui::kpi('Nota média das conversas', $xavg === null ? '—' : $xavg . '<small class="fs-5 text-secondary">/100</small>', count($xs) . ' conversa(s) avaliada(s)', $xavg === null ? '#94a3b8' : \GlpiPlugin\Ajuda\Experience::band($xavg)[1], 'xpconv')
    . Ui::kpi('Conversas ótimas', $pct($xgood), 'nota 80 ou mais', '#22c55e', 'xpconv')
    . $lvlKpis . '</div>';
// tabela principal: pessoas agrupadas por nível
$groups = [];
foreach (\GlpiPlugin\Ajuda\Experience::LEVELS as [, $lname, $lcolor]) {
    $rows = [];
    foreach ($byLevel[$lname] ?? [] as $x) {
        $key = 'xpu-' . $x['uid'];
        Drawer::add($key, $x['name'], 'ti-user', $x['level'][1], Drawer::lead('Nível ' . $x['level'][0] . ' (' . $x['proficiency'] . '/100)' . ($x['few'] ? ', com poucas conversas ainda' : '') . '. ' . $x['level'][2])
            . Drawer::section('Principais dúvidas') . Drawer::list(array_map(fn ($d) => [$d['text'], $d['n'] . ' vez(es)', '', '', '#6366f1'], $x['doubts']), '', '', '', 'Sem dúvidas registradas.')
            . Drawer::section('Conversas no período') . Drawer::list(array_map(fn ($c) => $convItem($c), $x['period']), '', 'Nota média', $x['avg'] === null ? '—' : (string) $x['avg']));
        [$bl, $bc] = \GlpiPlugin\Ajuda\Experience::band($x['avg']);
        $rows[] = ['name' => $x['name'], 'sub' => $x['n'] . ' conversa(s) · última em ' . ($x['last'] ? $dt($x['last']) : '—') . ($x['few'] ? ' · poucos dados' : ''), 'drawer' => $key,
            'cells' => [[Ui::avatar($x['name']), 'aj-cell-av'], [Ui::stCell($x['level'][0] . ' · ' . $x['proficiency'], $x['level'][1]), 'aj-cell-st'],
                ["<div class='d-flex align-items-center gap-2'><b>" . ($x['avg'] ?? '—') . "</b><span class='small text-secondary'>" . Ui::e($bl) . '</span></div>' . Ui::bar((float) ($x['avg'] ?? 0), $bc), 'aj-cell'],
                [($x['n'] ? round($x['resolved'] / $x['n'] * 100) : 0) . '% resolveu · ' . $x['tickets'] . ' chamado(s)', 'aj-cell small'],
                [implode('', array_map(fn ($d) => "<span class='aj-xp-doubt' title='" . Ui::e($d['text']) . "'>" . Ui::e(Text::excerpt($d['text'], 34)) . ($d['n'] > 1 ? ' <b>' . $d['n'] . '×</b>' : '') . '</span>', $x['doubts'])) ?: "<span class='text-secondary small'>—</span>", 'aj-cell']]];
    }
    if ($rows) {
        $groups[] = ['title' => $lname, 'color' => $lcolor, 'rows' => $rows];
    }
}
echo Ui::mainTable([['Pessoa', '60px'], ['Nível com o GLPI', '150px'], ['Nota média', '150px'], ['Autonomia', '170px'], ['Principais dúvidas', 'minmax(220px, 1.3fr)']], $groups,
    'Nenhuma conversa com o assistente no período.');
// principais dúvidas de todos
echo "<div class='card mt-3 mb-4'><div class='card-body'><h3 class='card-title mb-1'><i class='ti ti-help-hexagon me-1'></i>Principais dúvidas</h3><div class='small text-secondary mb-2'>Perguntas que abriram conversas no período, agrupadas pelo sentido (sem acento e sem palavras vazias). Nota baixa = a base ou o assistente precisam de reforço; use Treinar o assistente.</div>"
    . "<table class='table table-sm table-hover mb-0'><thead><tr><th>Dúvida</th><th class='text-end'>Vezes</th><th class='text-end'>Pessoas</th><th class='text-end'>Viraram chamado</th><th style='width:22%'>Nota média</th></tr></thead><tbody>";
foreach ($xd as $d) {
    [$bl, $bc] = \GlpiPlugin\Ajuda\Experience::band($d['avg']);
    echo "<tr><td>" . $e($d['text']) . "</td><td class='text-end'><b>{$d['n']}</b></td><td class='text-end'>{$d['users']}</td><td class='text-end'>{$d['ticket']}</td><td><div class='d-flex align-items-center gap-2'><span class='text-nowrap'>"
        . ($d['avg'] ?? '—') . ' ' . $e($bl) . '</span>' . Ui::bar((float) ($d['avg'] ?? 0), $bc) . '</div></td></tr>';
}
echo $xd ? '' : "<tr><td colspan='5' class='text-secondary'>Sem conversas no período.</td></tr>";
echo '</tbody></table></div></div>';

// ---------------------------------------------------------------- evitados × abertos por dia
$days = Stats::daily($f);
$max = max(1, ...array_map(fn ($d) => max($d['deflected'], $d['ticket']), array_values($days)));
$n = count($days);
$w = 900;
$h = 180;
$bw = max(2, min(22, ($w - 40) / max(1, $n) / 2.4));
$svg = "<svg viewBox='0 0 $w " . ($h + 26) . "' class='w-100' role='img' aria-label='Chamados evitados e abertos por dia'><line x1='30' y1='$h' x2='$w' y2='$h' stroke='currentColor' stroke-opacity='.2'/>";
$i = 0;
foreach ($days as $day => $d) {
    $x = 34 + $i * (($w - 40) / max(1, $n));
    $h1 = $d['deflected'] / $max * ($h - 10);
    $h2 = $d['ticket'] / $max * ($h - 10);
    $svg .= "<rect x='" . round($x, 1) . "' y='" . round($h - $h1, 1) . "' width='" . round($bw, 1) . "' height='" . round($h1, 1) . "' rx='2' fill='#22c55e'><title>" . date('d/m', strtotime($day)) . ": {$d['deflected']} evitado(s)</title></rect>"
        . "<rect x='" . round($x + $bw + 1, 1) . "' y='" . round($h - $h2, 1) . "' width='" . round($bw, 1) . "' height='" . round($h2, 1) . "' rx='2' fill='#3b82f6'><title>" . date('d/m', strtotime($day)) . ": {$d['ticket']} chamado(s)</title></rect>";
    if ($n <= 31 ? $i % max(1, (int) ceil($n / 10)) === 0 : $i % 7 === 0) {
        $svg .= "<text x='" . round($x, 1) . "' y='" . ($h + 16) . "' font-size='11' fill='currentColor' fill-opacity='.6'>" . date('d/m', strtotime($day)) . "</text>";
    }
    $i++;
}
$svg .= "<text x='0' y='12' font-size='11' fill='currentColor' fill-opacity='.6'>$max</text></svg>";
echo "<div class='row g-3'><div class='col-xl-8'><div class='card h-100'><div class='card-body'><h3 class='card-title mb-1'>Evitados × abertos por dia</h3>"
    . "<div class='small text-secondary mb-2'><span class='aj-swatch' style='--c:#22c55e'></span> resolvidos pela base &nbsp; <span class='aj-swatch' style='--c:#3b82f6'></span> chamados abertos pela Central</div>$svg</div></div></div>";

// ---------------------------------------------------------------- lacunas
echo "<div class='col-xl-4'><div class='card h-100'><div class='card-body'><h3 class='card-title mb-1'>O que procuram e não acham</h3><div class='small text-secondary mb-2'>Candidatos a novos artigos ou sinônimos.</div>";
if (!$gaps) {
    echo "<div class='text-secondary'>Nenhuma busca sem resultado no período.</div>";
}
echo "<table class='table table-sm table-hover mb-0'><tbody>";
foreach (array_slice($gaps, 0, 10) as $g) {
    echo "<tr><td>" . $e($g['query']) . "</td><td class='text-end'><b>" . (int) $g['n'] . "×</b>" . (Access::canTrain() ? " <a class='btn btn-sm btn-outline-primary ms-2' href='" . $e(Menu::url('/front/treinar.php?' . http_build_query(['q' => $g['query'], 'status' => 'pending']))) . "'><i class='ti ti-school me-1'></i>Ensinar</a>" : '') . "</td></tr>";
}
echo "</tbody></table></div></div></div></div>";

// ---------------------------------------------------------------- artigos que mais evitam e mais lidos
$top = Stats::topArticles($f, 'view', 10);
echo "<div class='row g-3 mt-1'><div class='col-lg-6'><div class='card h-100'><div class='card-body'><h3 class='card-title'>Mais lidos no período</h3><table class='table table-sm table-hover mb-0'><tbody>";
foreach ($top as $a) {
    echo "<tr class='aj-click' data-drawer='help'><td><a href='" . $e(Article::url((int) $a['id'])) . "'>" . $e($a['title']) . "</a><div class='small text-secondary'>" . $e(Category::pathName((int) $a['categories_id'])) . "</div></td><td class='text-end'><b>" . (int) $a['n'] . "</b></td></tr>";
}
echo $top ? '' : "<tr><td class='text-secondary'>Nenhuma leitura no período.</td></tr>";
echo "</tbody></table></div></div></div>";

// por assunto: chamados abertos × evitados
$byCat = [];
foreach (Stats::rows($f, ['ticket', 'deflected'], 20000) as $r) {
    $c = (int) $r['categories_id'];
    if (!$c && (int) $r['articles_id'] && ($a = Db::row('articles', (int) $r['articles_id']))) {
        $c = (int) $a['categories_id'];
    }
    $root = $c ? (Category::path($c)[0]['id'] ?? 0) : 0;
    $byCat[$root][$r['type']] = ($byCat[$root][$r['type']] ?? 0) + 1;
}
echo "<div class='col-lg-6'><div class='card h-100'><div class='card-body'><h3 class='card-title'>Por assunto</h3><table class='table table-sm mb-0'><thead><tr><th>Assunto</th><th class='text-end'>Evitados</th><th class='text-end'>Abertos</th><th style='width:30%'>Desvio</th></tr></thead><tbody>";
foreach ($byCat as $cid => $v) {
    $c = Category::get((int) $cid);
    $d = (int) ($v['deflected'] ?? 0);
    $t = (int) ($v['ticket'] ?? 0);
    $rate = ($d + $t) ? $d / ($d + $t) * 100 : 0;
    echo "<tr><td>" . ($c ? "<i class='ti " . $e($c['icon']) . " me-1' style='color:" . $e($c['color']) . "'></i>" . $e($c['name']) : "<span class='text-secondary'>Sem assunto</span>") . "</td><td class='text-end'>$d</td><td class='text-end'>$t</td><td>" . Ui::bar($rate, '#22c55e') . "</td></tr>";
}
echo $byCat ? '' : "<tr><td colspan='4' class='text-secondary'>Sem dados no período.</td></tr>";
echo "</tbody></table></div></div></div></div>";
echo "</div>";
Menu::footer();
