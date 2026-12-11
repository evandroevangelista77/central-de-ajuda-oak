<?php

/**
 * Solicitações: os formulários do catálogo de serviços do GLPI que a pessoa pode abrir, agrupados pela categoria
 * do catálogo (Compras, Sistemas Internos, Suporte › cliente...), com busca e destaques (fixados e mais usados).
 * A lista e as permissões vêm do próprio GLPI (src/Forms.php).
 */

use GlpiPlugin\Ajuda\Forms;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$e = fn ($v) => Ui::e($v);

Menu::header('Solicitações', 'solicitacoes');
echo "<div class='aj-portal aj-forms-page'>";
echo Ui::title('Solicitações', 'Formulários para pedir serviços às áreas: Compras, TI, Controladoria e outras. Escolha o pedido, preencha e acompanhe como chamado.',
    "<a class='btn btn-outline-secondary btn-sm' href='" . $e(($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/ServiceCatalog') . "'><i class='ti ti-layout-grid me-1'></i>Catálogo do GLPI</a>",
    'Portal OAK');

$all = Forms::available();
if (!$all) {
    echo "<div class='card'><div class='card-body text-center py-5'><i class='ti ti-forms fs-1 text-secondary'></i>"
        . '<h3 class="mt-2">Nenhum formulário disponível para você</h3>'
        . "<p class='text-secondary mb-0'>Quando a sua área publicar formulários no catálogo de serviços do GLPI, eles aparecem aqui. "
        . "Enquanto isso, <a href='" . $e(Menu::url('/front/abrir.php')) . "'>abra um chamado guiado</a>.</p></div></div></div>";
    Html::footer();
    return;
}

$card = fn (array $f): string => Forms::card($f);
$look = fn (string $c): array => Forms::look($c);

// busca
echo "<div class='card mb-3'><div class='card-body aj-filters'>"
    . Ui::filter('Procurar pedido', "<input type='search' class='form-control' data-aj-forms-q placeholder='Ex.: passagem, coffee break, mouse, centro de custo' autocomplete='off'>", 'flex:1 1 320px')
    . "<div class='small text-secondary align-self-end' data-aj-forms-count>" . count($all) . ' ' . (count($all) === 1 ? 'formulário' : 'formulários') . '</div>'
    . '</div></div>';

// destaques: só quando há mais pedidos do que cabem na "vitrine" (senão repetiria o catálogo inteiro)
$top = Forms::top(6);
if (count($all) > count($top)) {
    echo "<section class='aj-forms-sec aj-forms-top' data-aj-forms-group><h3 class='aj-forms-h'><i class='ti ti-star me-1'></i>Mais pedidos</h3><div class='aj-forms-grid'>";
    foreach ($top as $f) {
        echo $card($f);
    }
    echo '</div></section>';
}

// por categoria: blocos lado a lado (colunas que se ajustam à largura; nunca mais colunas que blocos), cada bloco com a lista compacta
$cats = Forms::byCategory();
echo "<div class='aj-forms-cats' style='columns:340px " . max(1, count($cats)) . "'>";
foreach ($cats as $cat => $list) {
    [$icon, $color] = $look($cat);
    echo "<details class='aj-forms-sec aj-forms-cat' open data-aj-forms-group style='--c:$color'><summary class='aj-forms-h'><span class='aj-fic'><i class='ti $icon'></i></span>"
        . '<span class="nm">' . $e($cat) . "</span> <span class='n'>" . count($list) . '</span></summary><div class="aj-forms-list">';
    foreach ($list as $f) {
        echo Forms::card($f, 'lista');
    }
    echo '</div></details>';
}
echo '</div>';
echo "<div class='aj-forms-empty' data-aj-forms-empty hidden><i class='ti ti-mood-empty'></i> Nenhum pedido com esse nome. "
    . "<a href='#' data-aj-open-chat>Pergunte ao assistente</a> ou <a href='" . $e(Menu::url('/front/abrir.php')) . "'>abra um chamado guiado</a>.</div>";

echo '</div>';
echo "<button type='button' class='aj-fab' data-aj-fab><i class='ti ti-message-chatbot'></i><span>Precisa de ajuda?</span></button>";
echo "<div class='aj-pop' data-aj-pop hidden><div class='aj-chat' data-aj-chat data-channel='widget'></div></div>";
Html::footer();
