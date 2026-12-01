<?php

/** Categorias do portal: árvore de assuntos com ícone, cor, descrição, checklist e categoria de chamado do GLPI. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$editId = (int) ($_GET['id'] ?? 0);
$isNew = isset($_GET['new']);
$c = $editId ? Category::get($editId) : null;
$counts = Category::counts();

Menu::header('Categorias do portal', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('assuntos');
echo Ui::title('Categorias do portal', 'Os assuntos que o usuário vê no portal. Cada um aponta para a categoria de chamado do GLPI: é ela que o chamado recebe e que a sugestão de categoria aprende.',
    Ui::button('Nova categoria', Menu::url('/front/categorias.php?new=1')) . Ui::button('Ver o portal', Menu::url('/front/portal.php'), 'ti-lifebuoy', 'btn-outline-secondary'));

if ($c || $isNew) {
    $v = fn (string $k, $def = '') => $c[$k] ?? $def;
    $icon = (string) $v('icon', 'ti-folder');
    $color = (string) $v('color', '#3b82f6');
    echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-4' data-aj-catform>" . Menu::csrf()
        . "<input type='hidden' name='do' value='category_save'><input type='hidden' name='id' value='$editId'>"
        . "<div class='card-body'><h3 class='card-title'>" . ($c ? 'Editar: ' . $e($c['name']) : 'Nova categoria') . "</h3><div class='row g-3'><div class='col-lg-8'><div class='row g-3'>"
        . Ui::field('Nome', "<input class='form-control' name='name' maxlength='150' required value='" . $e($v('name')) . "' placeholder='Ex.: Acessos e senhas'>", 'col-md-6')
        . Ui::field('Dentro de', Ui::select('parent_id', array_diff_key(Category::options(), $c ? array_flip(Category::descendants($editId)) : []), $v('parent_id', (int) ($_GET['parent'] ?? 0)), '', '— (assunto principal)'), 'col-md-6')
        . Ui::field('Descrição curta (aparece no cartão)', "<input class='form-control' name='description' maxlength='500' value='" . $e($v('description')) . "'>", 'col-12')
        . Ui::field('Categoria de chamado do GLPI', Ui::select('itilcategories_id', Category::itilOptions(), $v('itilcategories_id', 0), '', '— herda do assunto acima'), 'col-md-8')
        . Ui::field('Ordem', "<input class='form-control' type='number' name='rank' min='0' max='9999' value='" . (int) $v('rank', 100) . "'>", 'col-md-2')
        . "<div class='col-md-2'><label class='form-label'>&nbsp;</label><label class='form-check'><input class='form-check-input' type='checkbox' name='is_active' value='1'" . ((int) $v('is_active', 1) ? ' checked' : '') . "><span class='form-check-label'>Ativa</span></label></div>"
        . Ui::field('Checklist ao abrir chamado (uma pergunta por linha)', "<textarea class='form-control' name='checklist' rows='4' placeholder=\"Número do patrimônio do equipamento\nMensagem de erro que aparece\">" . $e($v('checklist')) . "</textarea>", 'col-md-6')
        . Ui::field('Palavras-chave (ajudam a busca e a sugestão de categoria)', "<textarea class='form-control' name='keywords' rows='4' placeholder='vpn, acesso remoto, home office, fortclient'>" . $e($v('keywords')) . "</textarea>", 'col-md-6')
        . "</div></div><div class='col-lg-4'><label class='form-label'>Prévia no portal</label>"
        . "<div class='aj-cats' style='grid-template-columns:1fr'><div class='aj-cat' data-aj-cat-preview style='--c:" . $e($color) . "'><span class='ic'><i class='ti " . $e($icon) . "'></i></span><div><h3></h3></div><p></p><span class='n'>artigos ›</span></div></div>"
        . "<label class='form-label mt-3'>Cor</label><div class='d-flex align-items-center gap-2 flex-wrap'><input type='color' class='form-control form-control-color' name='color' value='" . $e($color) . "'>";
    echo "<span class='small text-secondary'>Sugestões: " . implode(' ', array_map(fn ($col) => "<span class='aj-swatch' style='--c:$col' title='$col'></span>", Category::COLORS)) . "</span></div>"
        . "<label class='form-label mt-3'>Ícone</label><div class='aj-icons'>";
    foreach (Category::ICONS as $ic) {
        echo "<label title='" . $e($ic) . "'><input type='radio' name='icon' value='" . $e($ic) . "'" . ($ic === $icon ? ' checked' : '') . "><i class='ti " . $e($ic) . "'></i></label>";
    }
    echo "</div></div></div></div><div class='card-footer d-flex gap-2'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button>"
        . "<a class='btn btn-outline-secondary' href='" . $e(Menu::url('/front/categorias.php')) . "'>Cancelar</a></div></form>";
}

// ---------------------------------------------------------------- árvore
$all = Category::all();
echo "<div class='card'><div class='table-responsive'><table class='table table-hover card-table aj-tree mb-0'><thead><tr><th>Assunto</th><th>Categoria de chamado</th><th class='text-center'>Artigos</th><th>Checklist</th><th class='text-end'></th></tr></thead><tbody>";
if (!$all) {
    echo "<tr><td colspan='5' class='text-center text-secondary p-4'>Nenhuma categoria ainda. Comece pelos grandes assuntos: Acessos e senhas, Rede e VPN, E-mail, Impressoras, Sistemas.</td></tr>";
}
$walk = function (int $parent, int $depth) use (&$walk, $e, $counts) {
    foreach (Category::children($parent, false) as $c) {
        $id = (int) $c['id'];
        $itil = Category::itilFor($id);
        echo "<tr" . ((int) $c['is_active'] ? '' : " class='text-secondary'") . "><td style='padding-left:" . (0.75 + $depth * 1.6) . "rem'><span class='badge aj-badge me-2' style='--c:" . $e($c['color']) . "'><i class='ti " . $e($c['icon']) . "'></i></span>"
            . "<a href='" . $e(Menu::url('/front/categorias.php?id=' . $id)) . "'><b>" . $e($c['name']) . "</b></a>" . ((int) $c['is_active'] ? '' : ' (inativa)') . "</td>"
            . "<td>" . ($itil ? $e(Category::itilName($itil)) . ((int) $c['itilcategories_id'] ? '' : " <small class='text-secondary'>(herdada)</small>") : "<span class='text-danger small'>sem categoria de chamado</span>") . "</td>"
            . "<td class='text-center'>" . (int) ($counts[$id] ?? 0) . "</td><td class='small'>" . count(array_filter(preg_split('/\r?\n/', (string) $c['checklist']))) . " pergunta(s)</td>"
            . "<td class='text-end text-nowrap'><a class='btn btn-sm btn-ghost-primary' href='" . $e(Menu::url('/front/categorias.php?new=1&parent=' . $id)) . "'><i class='ti ti-plus'></i> Subcategoria</a> "
            . Menu::actionForm('category_delete', ['id' => $id], "<button class='btn btn-sm btn-ghost-danger' type='submit' title='Excluir'><i class='ti ti-trash'></i></button>", 'd-inline', 'Excluir a categoria "' . $c['name'] . '"?') . "</td></tr>";
        $walk($id, $depth + 1);
    }
};
$walk(0, 0);
echo "</tbody></table></div></div></div>";
Menu::footer();
