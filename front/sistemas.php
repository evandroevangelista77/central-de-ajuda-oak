<?php

/**
 * Sistemas do portal (aba da Configuração): a vitrine do Portal OAK (nome, texto de apoio, mostrar/esconder cada
 * sistema) e as palavras-chave que fazem o assistente levar a cada sistema ("pedir férias" → RH › Férias).
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Apps;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure() || Access::canTrain());
$e = fn ($v) => Ui::e($v);
$cfg = Access::canConfigure();
$form = fn (string $do, string $inner, string $attrs = '') => "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' $attrs>" . Menu::csrf() . "<input type='hidden' name='do' value='$do'>$inner</form>";

Menu::header('Sistemas do portal', $cfg ? 'config' : 'treinar');
echo "<div class='aj-dash'>" . ($cfg ? Menu::configNav('sistemas') : '');
echo Ui::title('Sistemas do portal', 'Os sistemas da OAK no GLPI: como aparecem na vitrine do Portal OAK e quais palavras fazem o assistente levar a cada um.',
    Ui::button('Ver o Portal OAK', Menu::url('/front/home.php'), 'ti-apps', 'btn-outline-secondary'));
echo "<div class='aj-cfgsec'><span class='text-secondary small me-1'>Nesta aba:</span>"
    . ($cfg ? "<a href='#vitrine'><i class='ti ti-layout-grid me-1'></i>Vitrine</a>" : '')
    . "<a href='#palavras'><i class='ti ti-key me-1'></i>Palavras-chave</a></div>";

// ---------------------------------------------------------------- vitrine
if ($cfg) {
    $hidden = array_flip(Apps::hidden());
    $boxes = '';
    foreach (Apps::GROUPS as $g => $label) {
        $list = array_filter(Apps::catalog(), fn ($a) => $a['group'] === $g);
        if (!$list) {
            continue;
        }
        $boxes .= "<div class='col-12'><div class='small text-uppercase text-secondary fw-bold mt-2'>" . $e($label) . "</div></div>";
        foreach ($list as $k => $a) {
            $off = $a['plugin'] !== null && !\Plugin::isPluginActive((string) $a['plugin']);
            $boxes .= "<div class='col-md-4'><label class='form-check'><input class='form-check-input' type='checkbox' name='apps_show[]' value='" . $e($k) . "'" . (isset($hidden[$k]) ? '' : ' checked') . '>'
                . "<span class='form-check-label'><i class='ti " . $e($a['icon']) . " me-1' style='color:" . $e($a['color']) . "'></i>" . $e($a['name'])
                . ($off ? " <span class='text-secondary small'>(plugin inativo)</span>" : '') . '</span></label></div>';
        }
    }
    echo $form('apps_portal_save', "<div class='card mb-3' id='vitrine'><div class='card-body'><h3 class='card-title'><i class='ti ti-layout-grid me-1'></i>Vitrine do Portal OAK</h3>"
        . "<div class='small text-secondary mb-2'>Cada pessoa vê só os plugins ativos a que tem acesso (pelo direito de cada um). Desmarque para esconder um sistema de todos (por exemplo, um plugin em teste). Plugin novo entra sozinho na vitrine.</div><div class='row g-3'>"
        . Ui::field('Nome do portal', Ui::input('hub_title', Settings::get('hub_title'), 'text', "maxlength='80'"), 'col-md-4')
        . Ui::field('Texto de apoio', "<textarea class='form-control' name='hub_subtitle' rows='2' maxlength='400'>" . $e(Settings::get('hub_subtitle')) . '</textarea>', 'col-md-8')
        . $boxes . "</div></div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar vitrine</button></div></div>");
}

// ---------------------------------------------------------------- palavras-chave
echo "<h3 class='aj-envh' id='palavras'><i class='ti ti-key me-1'></i>Palavras-chave dos sistemas</h3>";
echo "<div class='aj-todo mb-3'>O assistente leva ao sistema quando <b>todas as palavras</b> de uma palavra-chave aparecem na pergunta (\"pedir férias\" exige \"pedir\" e \"férias\"). "
    . "Frases valem mais que palavras soltas. Evite palavras genéricas (\"sistema\", \"problema\"), que desviariam dúvidas da base. Separe por vírgula; deixe em branco para voltar ao padrão.</div>";
$cards = '';
foreach (Apps::GROUPS as $g => $label) {
    $list = array_filter(Apps::catalog(), fn ($a) => $a['group'] === $g && ($a['plugin'] === null || \Plugin::isPluginActive((string) $a['plugin'])));
    if (!$list) {
        continue;
    }
    $cards .= "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>" . $e($label) . "</h3><div class='row g-3'>";
    foreach ($list as $k => $a) {
        $changed = isset($a['keywords_default']);
        $cards .= "<div class='col-lg-6'><label class='form-label d-flex align-items-center gap-2'><i class='ti " . $e($a['icon']) . "' style='color:" . $e($a['color']) . "'></i><b>" . $e($a['name']) . '</b>'
            . ($changed ? Ui::badge('editado', '#f59e0b') : '') . '</label>'
            . "<textarea class='form-control' rows='2' name='kw[" . $e($k) . "]'>" . $e(implode(', ', $a['keywords'])) . '</textarea>'
            . ($a['shortcuts'] ? "<div class='small text-secondary mt-1'>Telas: " . $e(implode(' · ', array_column($a['shortcuts'], 'label'))) . ' (para levar uma pergunta a uma tela, ensine em Treinar o assistente)</div>' : '')
            . ($changed ? "<div class='small text-secondary'>Padrão: " . $e(implode(', ', $a['keywords_default'])) . '</div>' : '') . '</div>';
    }
    $cards .= '</div></div></div>';
}
echo $form('apps_keywords_save', $cards . "<button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar palavras-chave</button>");
echo '</div>';
Html::footer();
