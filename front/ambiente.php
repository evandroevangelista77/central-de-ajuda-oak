<?php

/**
 * Leitura do ambiente: o que a Central de Ajuda encontrou no GLPI (entidades, catálogo ITIL, formulários, perfis,
 * usuários, base nativa), o que fez sozinha e o que sugere criar (categorias do Portal a partir do catálogo ITIL).
 * Roda na instalação e todo dia (ação automática "ajudaambiente"); o botão roda agora.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Environment;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$r = Environment::read();
$last = Environment::last();
$props = Environment::categoryProposals();

Menu::header('Leitura do ambiente', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('ambiente');
echo Ui::title('Leitura do ambiente', 'O que a Central encontrou neste GLPI e preparou sozinha. Roda ao instalar e todo dia; nada que alguém editou é apagado.',
    "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='m-0'>" . Menu::csrf()
    . "<input type='hidden' name='do' value='env_apply'><button class='btn btn-primary' type='submit'><i class='ti ti-refresh me-1'></i>Ler o ambiente agora</button></form>");

// o que foi lido
$card = function (string $icon, string $color, string $label, string $value, string $hint, string $link = '') use ($e): string {
    $in = "<span class='ic' style='--c:$color'><i class='ti $icon'></i></span><div><span class='l'>" . $e($label) . "</span><b>$value</b><small>" . $e($hint) . '</small></div>';
    return $link !== '' ? "<a class='aj-envc' href='" . $e($link) . "'>$in</a>" : "<div class='aj-envc'>$in</div>";
};
$fmt = fn (int $n) => number_format($n, 0, ',', '.');
echo "<h3 class='aj-envh'><i class='ti ti-eye me-1'></i>O que foi lido do GLPI</h3><div class='aj-envg'>"
    . $card('ti-sitemap', '#3b82f6', 'Entidades (áreas)', $fmt($r['entities']), 'menu "Trocar de área" lê ao vivo')
    . $card('ti-list-tree', '#8b5cf6', 'Catálogo ITIL', $fmt($r['itil']), $fmt($r['itil_helpdesk']) . ' visíveis ao usuário', Menu::url('/front/categorias.php'))
    . $card('ti-forms', '#f59e0b', 'Formulários', $fmt($r['forms_active']) . ' ativos', $r['forms_new'] . ' novos · ' . $r['forms_with_rules'] . ' com regras', Menu::url('/front/formularios.php'))
    . $card('ti-users', '#22c55e', 'Usuários ativos', $fmt($r['users']), 'o assistente chama cada um pelo primeiro nome')
    . $card('ti-id-badge-2', '#06b6d4', 'Perfis', $fmt($r['profiles']), $r['profiles_access'] . ' de ' . $r['profiles_central'] . ' perfis padrão com acesso à gestão; ' . $r['profiles_helpdesk'] . ' simplificados usam o Portal')
    . $card('ti-books', '#ec4899', 'Base do GLPI', $fmt($r['kb']), $r['kb_pending'] ? $r['kb_pending'] . ' ainda não importados' : 'todos já estão na Central', Menu::url('/front/base.php'))
    . $card('ti-apps', '#64748b', 'Sistemas no Portal', $fmt($r['apps']), 'vitrine montada pelos plugins ativos', Menu::url('/front/home.php'))
    . '</div>';

// o que foi feito sozinho
echo "<h3 class='aj-envh'><i class='ti ti-wand me-1'></i>O que a Central fez sozinha</h3>";
if ($last) {
    echo "<div class='card mb-3'><div class='list-group list-group-flush'>"
        . "<div class='list-group-item'><i class='ti ti-clock me-1 text-secondary'></i>Última leitura: <b>" . $e(date('d/m/Y H:i', strtotime($last['when']))) . '</b>'
        . (($tot = Environment::total()) ? " · <span class='text-secondary'>desde " . $e(date('d/m/Y', strtotime($tot['since']))) . ' (' . (int) $tot['runs'] . ' leituras): '
            . '<b>' . (int) $tot['rules'] . '</b> orientações de formulário, <b>' . (int) $tot['profiles'] . '</b> perfis ajustados, <b>' . (int) $tot['kb'] . '</b> artigos importados</span>' : '')
        . '</div>'
        . "<div class='list-group-item'><i class='ti ti-book-2 me-1 text-primary'></i>Regras dos formulários: <b>" . (int) $last['rules'] . '</b> orientações em rascunho criadas ou atualizadas'
        . " · <a href='" . $e(Menu::url('/front/regras.php')) . "'>revisar</a></div>"
        . "<div class='list-group-item'><i class='ti ti-id-badge-2 me-1 text-info'></i>Perfis novos com acesso padrão: <b>" . count($last['profiles']) . '</b>'
        . ($last['profiles'] ? ' (' . $e(implode(', ', $last['profiles'])) . ')' : '') . '</div>'
        . "<div class='list-group-item'><i class='ti ti-books me-1 text-pink'></i>Artigos importados da base do GLPI: <b>" . (int) $last['kb'] . "</b> (ficam \"em revisão\" em Base do GLPI (importados))</div>"
        . ($last['errors'] ? "<div class='list-group-item text-danger'><i class='ti ti-alert-triangle me-1'></i>" . $e(implode(' · ', $last['errors'])) . '</div>' : '')
        . '</div></div>';
} else {
    echo "<div class='alert alert-info'>Ainda não houve leitura. Clique em \"Ler o ambiente agora\".</div>";
}

// sugestões: categorias do Portal a partir do catálogo ITIL
echo "<h3 class='aj-envh'><i class='ti ti-bulb me-1'></i>Sugestões para confirmar</h3>";
if ($props) {
    echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-3'>" . Menu::csrf() . "<input type='hidden' name='do' value='env_categories'>"
        . "<div class='card-header'><div><h4 class='card-title m-0'>Assuntos do Portal a partir do catálogo ITIL</h4>"
        . "<div class='small text-secondary'>Categorias do 1º nível visíveis ao usuário, de áreas internas (as de clientes do NOC e as inativas ficam de fora). Cada uma vira um assunto do Portal ligado à categoria de chamado.</div></div></div>"
        . "<div class='list-group list-group-flush'>";
    foreach ($props as $p) {
        echo "<label class='list-group-item d-flex align-items-center gap-2'><input class='form-check-input m-0' type='checkbox' name='itil[]' value='{$p['id']}' checked>"
            . "<span class='aj-fic' style='--c:#3b82f6'><i class='ti " . $e($p['icon']) . "'></i></span><span class='flex-fill'><b>" . $e($p['name']) . '</b>'
            . "<br><small class='text-secondary'>" . $e(str_replace(' > ', ' › ', $p['entity'])) . ($p['children'] ? ' · ' . $p['children'] . ' subcategorias' : '') . '</small></span></label>';
    }
    echo "</div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-check me-1'></i>Criar os assuntos marcados</button></div></form>";
} else {
    echo "<div class='text-secondary mb-3'>Nada a sugerir agora: as categorias visíveis do catálogo já estão ligadas a assuntos do Portal.</div>";
}
echo '</div>';
Html::footer();
