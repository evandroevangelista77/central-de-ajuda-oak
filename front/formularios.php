<?php

/**
 * Formulários no Portal (configuração): todos os formulários do catálogo de serviços do GLPI, com o visual que cada um
 * tem no Portal OAK — ícone, cor, modelo do cartão, exibir/ocultar, destaque, ordem e palavras extras para o assistente.
 * Formulário criado no GLPI aparece aqui sozinho, marcado como "Novo" até ser configurado.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Forms;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$all = Forms::adminList();
$editId = (int) ($_GET['id'] ?? 0);
$f = $all[$editId] ?? null;
$q = trim((string) ($_GET['q'] ?? ''));
$show = (string) ($_GET['show'] ?? '');

Menu::header('Formulários no Portal', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('formularios');
echo Ui::title('Formulários no Portal', 'Os formulários do catálogo de serviços do GLPI e como cada um aparece no Portal OAK: ícone, cor, modelo do cartão e destaque. Formulário novo criado no GLPI aparece aqui sozinho.',
    Ui::button('Ver no Portal', Menu::url('/front/solicitacoes.php'), 'ti-forms', 'btn-outline-secondary')
    . Ui::button('Formulários do GLPI', ($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/front/form/form.php', 'ti-external-link', 'btn-outline-secondary'));

if (!Forms::enabled()) {
    echo "<div class='alert alert-warning'>Esta versão do GLPI não tem o catálogo de formulários (GLPI 11 ou mais novo).</div></div>";
    Html::footer();
    return;
}

// indicadores (cada um filtra a lista)
$n = count($all);
$nNew = count(array_filter($all, fn ($x) => $x['is_new'] && $x['is_active']));
$nOn = count(array_filter($all, fn ($x) => $x['on_portal'] && $x['is_active']));
$nOff = count(array_filter($all, fn ($x) => !$x['on_portal'] || !$x['is_active']));
$kpi = function (string $label, int $v, string $hint, string $color, string $key) use ($e, $show): string {
    return "<a class='aj-fkpi" . ($show === $key ? ' on' : '') . "' style='--c:$color' href='" . $e(Menu::url('/front/formularios.php' . ($key !== '' ? '?show=' . $key : ''))) . "'>"
        . "<span class='l'>" . $e($label) . "</span><b>$v</b><small>" . $e($hint) . '</small></a>';
};
echo "<div class='aj-fkpis'>" . $kpi('Formulários no GLPI', $n, 'todos, ativos e inativos', '#64748b', '')
    . $kpi('Novos', $nNew, 'ainda não configurados', '#f59e0b', 'new')
    . $kpi('No Portal', $nOn, 'aparecem para quem pode abrir', '#22c55e', 'on')
    . $kpi('Fora do Portal', $nOff, 'ocultos ou inativos no GLPI', '#ef4444', 'off') . '</div>';

if ($nNew) {
    echo "<div class='alert alert-warning d-flex align-items-center gap-2'><i class='ti ti-sparkles fs-3'></i><div><b>$nNew " . ($nNew === 1 ? 'formulário novo' : 'formulários novos') . ' no GLPI.</b> '
        . (Settings::get('forms_auto') === '0' ? 'Eles só aparecem no Portal depois de configurados aqui.' : 'Eles já aparecem no Portal com o visual da área; ajuste ícone, cor e modelo quando quiser.')
        . "</div><a class='btn btn-sm btn-warning ms-auto' href='" . $e(Menu::url('/front/formularios.php?show=new')) . "'>Ver os novos</a></div>";
}

// ---------------------------------------------------------------- edição
if ($f) {
    $model = $f['model'];
    echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-4' data-aj-formcfg>" . Menu::csrf()
        . "<input type='hidden' name='do' value='form_portal_save'><input type='hidden' name='id' value='{$f['id']}'>"
        . "<div class='card-body'><h3 class='card-title d-flex align-items-center gap-2'>Configurar: " . $e($f['name'])
        . ($f['is_new'] ? " <span class='badge bg-warning-lt'>Novo</span>" : '') . ($f['is_active'] ? '' : " <span class='badge bg-secondary-lt'>Inativo no GLPI</span>") . '</h3>'
        . "<div class='row g-4'><div class='col-lg-7'><div class='row g-3'>"
        . "<div class='col-12 d-flex flex-wrap gap-4'>"
        . "<label class='form-check form-switch m-0'><input class='form-check-input' type='checkbox' name='is_visible' value='1'" . ($f['is_visible'] ? ' checked' : '') . "><span class='form-check-label'><b>Aparece no Portal</b></span></label>"
        . "<label class='form-check form-switch m-0'><input class='form-check-input' type='checkbox' name='is_featured' value='1'" . ($f['is_featured'] ? ' checked' : '') . "><span class='form-check-label'><b>Em destaque</b> (primeiro em \"Mais pedidos\")</span></label></div>"
        . "<div class='col-12'><label class='form-label'>Modelo do cartão</label><div class='aj-fmodels'>";
    foreach (Forms::MODELS as $k => [$label, $hint]) {
        echo "<label class='aj-fmodel'><input type='radio' name='model' value='$k'" . ($k === $model ? ' checked' : '') . "><span><b>" . $e($label) . '</b><small>' . $e($hint) . '</small></span></label>';
    }
    echo "</div></div>"
        . "<div class='col-12'><label class='form-label'>Cor</label><div class='d-flex align-items-center gap-2 flex-wrap'><input type='color' class='form-control form-control-color' name='color' value='" . $e($f['color']) . "'>"
        . implode('', array_map(fn ($col) => "<button type='button' class='aj-swatch' data-aj-swatch='$col' style='--c:$col' title='$col'></button>", Category::COLORS)) . '</div></div>'
        . "<div class='col-12'><label class='form-label'>Ícone</label><div class='aj-icons'>";
    $icons = array_unique(array_merge([$f['icon']], ['ti-forms', 'ti-shopping-cart', 'ti-plane', 'ti-car', 'ti-bus', 'ti-coffee', 'ti-calculator', 'ti-cash', 'ti-briefcase', 'ti-package', 'ti-file-certificate', 'ti-signature', 'ti-clock-plus', 'ti-headset', 'ti-device-desktop'], Category::ICONS));
    foreach ($icons as $ic) {
        echo "<label title='" . $e($ic) . "'><input type='radio' name='icon' value='" . $e($ic) . "'" . ($ic === $f['icon'] ? ' checked' : '') . "><i class='ti " . $e($ic) . "'></i></label>";
    }
    echo "</div></div>"
        . Ui::field('Palavras extras para o assistente (separadas por vírgula)', "<input class='form-control' name='keywords' maxlength='2000' value='" . $e($f['keywords']) . "' placeholder='Ex.: viagem, voo, hotel, aeroporto'>", 'col-md-9')
        . Ui::field('Ordem', "<input class='form-control' type='number' name='rank' min='0' max='9999' value='" . (int) $f['rank'] . "'>", 'col-md-3')
        . "</div></div><div class='col-lg-5'><label class='form-label'>Prévia no Portal</label><div class='aj-forms-grid aj-fprev' data-aj-fprev>"
        . Forms::card($f + ['model' => $model]) . '</div>'
        . "<div class='small text-secondary mt-2'>Ao clicar no cartão, a pessoa vai direto para o formulário: <a href='" . $e($f['url']) . "' target='_blank' rel='noopener'>" . $e($f['url']) . '</a></div>'
        . "<div class='small text-secondary mt-2'><i class='ti ti-folder me-1'></i>" . $e(str_replace(' > ', ' › ', $f['category'])) . ' · <i class="ti ti-sitemap me-1"></i>' . $e($f['entity']) . '</div>'
        . "</div></div></div><div class='card-footer d-flex gap-2'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button>"
        . "<a class='btn btn-outline-secondary' href='" . $e(Menu::url('/front/formularios.php')) . "'>Voltar à lista</a></div></form>";
}

// ---------------------------------------------------------------- lista
$list = array_values(array_filter($all, function ($x) use ($show, $q) {
    if ($show === 'new' && !($x['is_new'] && $x['is_active'])) {
        return false;
    }
    if ($show === 'on' && !($x['on_portal'] && $x['is_active'])) {
        return false;
    }
    if ($show === 'off' && $x['on_portal'] && $x['is_active']) {
        return false;
    }
    return $q === '' || str_contains(mb_strtolower($x['name'] . ' ' . $x['category'] . ' ' . $x['entity']), mb_strtolower($q));
}));
usort($list, fn ($a, $b) => ($b['is_new'] <=> $a['is_new']) ?: strcmp(Forms::area($a['category'])[0], Forms::area($b['category'])[0]) ?: strcmp($a['name'], $b['name']));

echo "<form method='get' class='card mb-3'><div class='card-body aj-filters'>"
    . Ui::filter('Procurar', "<input class='form-control' name='q' value='" . $e($q) . "' placeholder='Nome, categoria ou área'>", 'flex:1 1 300px')
    . ($show !== '' ? "<input type='hidden' name='show' value='" . $e($show) . "'>" : '')
    . "<div><button class='btn btn-primary' type='submit'><i class='ti ti-search me-1'></i>Filtrar</button></div></div></form>";

echo "<div class='card'><div class='table-responsive'><table class='table table-hover card-table mb-0 aj-ftable'><thead><tr>"
    . '<th>Formulário</th><th>Área / categoria</th><th>Modelo</th><th class="text-center">Portal</th><th class="text-end"></th></tr></thead><tbody>';
if (!$list) {
    echo "<tr><td colspan='5' class='text-center text-secondary p-4'>Nenhum formulário com esse filtro.</td></tr>";
}
foreach ($list as $x) {
    [$area, $sub] = Forms::area($x['category']);
    $status = !$x['is_active'] ? "<span class='badge bg-secondary-lt'>Inativo no GLPI</span>"
        : ($x['on_portal'] ? "<span class='badge bg-green-lt'>No Portal</span>" : "<span class='badge bg-red-lt'>Oculto</span>");
    echo "<tr" . ($editId === $x['id'] ? " class='table-active'" : '') . "><td><a class='d-flex align-items-center gap-2 text-reset' href='" . $e(Menu::url('/front/formularios.php?id=' . $x['id'])) . "'>"
        . "<span class='aj-fic' style='--c:" . $e($x['color']) . "'><i class='ti " . $e($x['icon']) . "'></i></span><span><b>" . $e($x['name']) . '</b>'
        . ($x['is_new'] ? " <span class='badge bg-warning-lt ms-1'>Novo</span>" : '') . ($x['is_featured'] ? " <i class='ti ti-pin text-warning' title='Em destaque'></i>" : '')
        . ($x['desc'] !== '' ? "<br><small class='text-secondary'>" . $e(mb_strimwidth($x['desc'], 0, 90, '…')) . '</small>' : '') . '</span></a></td>'
        . '<td>' . $e($area) . ($sub !== '' ? "<br><small class='text-secondary'>" . $e($sub) . '</small>' : '') . '</td>'
        . '<td>' . $e(Forms::MODELS[$x['model']][0] ?? 'Cartão') . "</td><td class='text-center'>$status</td>"
        . "<td class='text-end text-nowrap'><a class='btn btn-sm btn-outline-primary' href='" . $e(Menu::url('/front/formularios.php?id=' . $x['id'])) . "'><i class='ti ti-palette me-1'></i>Configurar</a> "
        . "<a class='btn btn-sm btn-ghost-secondary' href='" . $e($x['url']) . "' target='_blank' rel='noopener' title='Abrir o formulário'><i class='ti ti-external-link'></i></a></td></tr>";
}
echo '</tbody></table></div></div></div>';
Html::footer();
