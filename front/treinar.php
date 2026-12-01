<?php

/**
 * Treinar o assistente: as perguntas e buscas das pessoas, agrupadas, com o que o assistente respondeu.
 * Para cada uma, quem treina diz o destino certo (artigo, sistema, sinônimo) ou manda ignorar; o assistente passa
 * a usar esse destino para ela e para as parecidas. As palavras-chave dos sistemas ficam em Configuração → Sistemas do portal.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Apps;
use GlpiPlugin\Ajuda\Drawer;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Teach;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canTrain());
$e = fn ($v) => Ui::e($v);
if (($_GET['aba'] ?? '') === 'sistemas') {
    Html::redirect(Menu::url('/front/sistemas.php#palavras'));   // as palavras-chave moraram para Configuração → Sistemas do portal
}
$back = (string) ($_SERVER['REQUEST_URI'] ?? Menu::url('/front/treinar.php'));

$cfgTab = Access::canConfigure();
Menu::header('Treinar o assistente', $cfgTab ? 'config' : 'treinar');
echo "<div class='aj-dash'>" . ($cfgTab ? Menu::configNav('treinar') : '');
echo Ui::title('Treinar o assistente', 'O que as pessoas perguntaram e procuraram, e o que o assistente respondeu. Diga o destino certo de cada pergunta: ele passa a acertar essa e as parecidas.',
    Ui::button('Painel de indicadores', Menu::url('/front/painel.php'), 'ti-chart-donut-3', 'btn-outline-secondary'));
// ---------------------------------------------------------------- perguntas
$f = [
    'from' => Ui::parseDate($_GET['from'] ?? '') ?? date('Y-m-d', strtotime('-90 days')),
    'to' => Ui::parseDate($_GET['to'] ?? '') ?? date('Y-m-d'),
    'channel' => isset(Teach::CHANNELS[$_GET['channel'] ?? '']) ? $_GET['channel'] : '',
    'status' => isset(Teach::STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '',
    'q' => trim((string) ($_GET['q'] ?? '')),
];
$all = Teach::questions(['status' => '', 'q' => ''] + $f);
$rows = array_values(array_filter($all, fn ($g) => ($f['status'] === '' || $g['status'] === $f['status']) && ($f['q'] === '' || str_contains(\GlpiPlugin\Ajuda\Text::fold($g['query']), \GlpiPlugin\Ajuda\Text::fold($f['q'])))));

// indicadores
$by = [];
foreach ($all as $g) {
    $by[$g['status']][] = $g;
}
$events = array_sum(array_column($all, 'n'));
$noneEv = array_sum(array_column($all, 'none'));
$hit = $events ? round(($events - $noneEv) / $events * 100) : null;
echo "<div class='aj-kpis'>";
foreach (Teach::STATUS as $s => [$label, $color]) {
    $list = $by[$s] ?? [];
    Drawer::add('k-' . $s, $label, 'ti-message-question', $color, Drawer::list(array_map(fn ($g) => ['"' . $g['query'] . '"', count($g['users']) . ' pessoa(s) · última em ' . date('d/m H:i', strtotime($g['last'])),
        '<b>' . $g['n'] . '×</b>', Menu::url('/front/treinar.php?' . http_build_query(['status' => $s, 'q' => $g['query'], 'from' => $f['from'], 'to' => $f['to']])), $color], array_slice($list, 0, 60)),
        ['pending' => 'Perguntas em que o assistente não achou nada: ensine o destino ou escreva um artigo.', 'answered' => 'O assistente respondeu sozinho. Confira se acertou; se não, ensine o destino certo.',
            'taught' => 'Já têm destino ensinado (ou são parecidas com uma ensinada).', 'ignored' => 'Marcadas para ignorar (testes, perguntas sem sentido).'][$s], 'Total', (string) count($list)));
    $hint = ['pending' => 'para ensinar', 'answered' => 'confira se acertou', 'taught' => 'com destino certo', 'ignored' => 'fora do treino'][$s];
    echo Ui::kpi($label, (string) count($list), $hint, $color, 'k-' . $s);
}
echo Ui::kpi('Taxa de acerto', $hit === null ? '—' : $hit . '%', ($events - $noneEv) . ' de ' . $events . ' perguntas com resposta', $hit === null ? '#94a3b8' : ($hit >= 80 ? '#22c55e' : ($hit >= 60 ? '#f59e0b' : '#ef4444')), 'k-pending');
echo "</div>";

// testar uma pergunta
$test = trim((string) ($_GET['teste'] ?? ''));
echo "<div class='row g-3 mb-3'><div class='col-xl-5'><form method='get' class='card h-100'><div class='card-body'><h3 class='card-title mb-2'><i class='ti ti-flask me-1'></i>Testar uma pergunta</h3>"
    . "<div class='input-group'><input class='form-control' name='teste' value='" . $e($test) . "' placeholder='Ex.: onde eu peço férias?'><button class='btn btn-primary' type='submit'>Testar</button></div>";
if ($test !== '') {
    [$kind, $label] = Teach::preview($test);
    $c = ['taught' => '#22c55e', 'app' => '#8b5cf6', 'article' => '#3b82f6', 'none' => '#ef4444'][$kind];
    echo "<div class='mt-2'>Hoje o assistente " . ($kind === 'none' ? '' : 'leva a ') . "<b style='color:$c'>" . $e($label) . "</b>" . ($kind === 'taught' ? ' (ensinado)' : '') . ".</div>";
}
echo "</div></form></div>";

// filtros
echo "<div class='col-xl-7'><form method='get' class='card h-100'><div class='card-body aj-filters'>"
    . Ui::filter('Pesquisar', "<input class='form-control' name='q' value='" . $e($f['q']) . "' placeholder='trecho da pergunta'>", 'min-width:180px;flex:1')
    . Ui::filter('De', "<input class='form-control' type='date' name='from' value='" . $e($f['from']) . "'>")
    . Ui::filter('Até', "<input class='form-control' type='date' name='to' value='" . $e($f['to']) . "'>")
    . Ui::filter('Canal', Ui::select('channel', Teach::CHANNELS, $f['channel'], '', 'Todos'))
    . Ui::filter('Situação', Ui::select('status', array_map(fn ($s) => $s[0], Teach::STATUS), $f['status'], '', 'Todas'))
    . "<div><button class='btn btn-primary' type='submit'><i class='ti ti-search me-1'></i>Filtrar</button></div></div></form></div></div>";

// Tabela principal
$per = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = count($rows);
$rows = array_slice($rows, ($page - 1) * $per, $per);
$artOpts = Teach::articleOptions();
$appOpts = Teach::appOptions();
$groups = [];
foreach ($rows as $i => $g) {
    $s = $g['status'];
    $groups[$s] ??= ['title' => Teach::STATUS[$s][0], 'color' => Teach::STATUS[$s][1], 'rows' => []];
    [$kind, $now] = Teach::preview($g['query']);
    $rule = $g['rule'] ?: $g['similar'];
    $key = 'q' . $i;
    $hid = ['question' => $g['query'], 'back' => $back];
    $form = fn (string $type, string $control, string $btn, string $cls = 'btn-primary') => Menu::actionForm('teach_save', $hid + ['type' => $type],
        "<div class='input-group input-group-sm'>$control<button class='btn $cls' type='submit'>" . $btn . "</button></div>", 'd-block mb-2');
    $terms = Apps::norm($g['query']);
    $html = Drawer::lead('"' . $g['query'] . '"')
        . Drawer::item('Vezes', count($g['users']) . ' pessoa(s) · última em ' . date('d/m/Y H:i', strtotime($g['last'])), '<b>' . $g['n'] . '×</b>')
        . Drawer::item('Onde perguntaram', implode(', ', array_map(fn ($c) => Teach::CHANNELS[$c] ?? $c, array_keys($g['channels']))))
        . Drawer::item('Hoje o assistente', $now, Ui::badge(['taught' => 'ensinado', 'app' => 'sistema', 'article' => 'artigo', 'none' => 'sem resposta'][$kind], ['taught' => '#22c55e', 'app' => '#8b5cf6', 'article' => '#3b82f6', 'none' => '#ef4444'][$kind]));
    if ($rule) {
        $html .= Drawer::item($g['rule'] ? 'Ensinado' : 'Parecida com uma ensinada', Teach::label($rule) . ($g['rule'] ? '' : ' (de "' . $rule['query'] . '")'),
            (int) $rule['hits'] . '× usado', '', Teach::TYPES[$rule['target_type']][1]);
    }
    $html .= Drawer::section('Ensinar o destino certo')
        . $form('article', Ui::select('target', $artOpts, $rule && $rule['target_type'] === 'article' ? $rule['target'] : '', '', 'Escolha o artigo...'), "<i class='ti ti-file-text me-1'></i>Levar ao artigo")
        . $form('app', Ui::select('target', $appOpts, $rule && $rule['target_type'] === 'app' ? $rule['target'] : '', '', 'Escolha o sistema ou a tela...'), "<i class='ti ti-apps me-1'></i>Levar ao sistema")
        . $form('synonym', "<input class='form-control' name='target' value='" . $e(implode(', ', $terms)) . "' title='Palavras que querem dizer a mesma coisa, separadas por vírgula'>", "<i class='ti ti-arrows-left-right me-1'></i>Criar sinônimo", 'btn-outline-primary')
        . "<div class='small text-secondary mb-2'>Sinônimo: deixe só as palavras equivalentes (ex.: \"travando, lento\"). Vale para todas as buscas.</div>";
    $btns = [];
    if (Access::canCreate()) {
        $btns[] = ['Escrever artigo novo', Menu::url('/front/editar.php?' . http_build_query(['titulo' => $g['query']])), 'ti-pencil-plus', 'btn-outline-primary'];
    }
    $html .= Drawer::actions($btns) . "<div class='aj-dr-actions'>"
        . ($g['rule'] ? Menu::actionForm('teach_delete', ['id' => (int) $g['rule']['id'], 'back' => $back], "<button class='btn btn-outline-danger' type='submit'><i class='ti ti-arrow-back-up me-1'></i>Desfazer ensino</button>", 'd-inline', 'Desfazer o que foi ensinado para esta pergunta?')
            : Menu::actionForm('teach_save', $hid + ['type' => 'ignore', 'target' => ''], "<button class='btn btn-outline-secondary' type='submit'><i class='ti ti-eye-off me-1'></i>Ignorar</button>"))
        . "</div>";
    Drawer::add($key, 'Pergunta', 'ti-message-question', Teach::STATUS[$s][1], $html);

    $groups[$s]['rows'][] = [
        'name' => $g['query'], 'sub' => implode(' · ', array_map(fn ($c) => Teach::CHANNELS[$c] ?? $c, array_keys($g['channels']))) . ($rule ? ' · ' . Teach::label($rule) : ''),
        'url' => '', 'drawer' => $key,   // sem link: clicar na linha abre a gaveta 'late' => $s === 'pending' && $g['n'] >= 3,
        'cells' => [
            ['<b>' . $g['n'] . '×</b>', 'aj-cell-val'],
            ['<b>' . count($g['users']) . '</b>', 'aj-cell-val'],
            [Ui::stCell(Teach::STATUS[$s][0], Teach::STATUS[$s][1]), 'aj-cell-st'],
            ["<small>" . $e($now) . "</small>", 'aj-cell-txt'],
            [date('d/m/Y', strtotime($g['last'])), 'aj-cell-dl'],
        ],
    ];
}
echo Ui::mainTable([['Vezes', '80px'], ['Pessoas', '80px'], ['Situação', '170px'], ['Hoje o assistente', 'minmax(160px, 1fr)'], ['Última', '110px']], array_values($groups),
    'Nenhuma pergunta no período com esses filtros.');
echo Ui::pager($total, $page, $per, $f);
echo "</div>";
Menu::footer();
