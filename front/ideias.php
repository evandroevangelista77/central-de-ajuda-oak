<?php

/**
 * Ideias de melhoria (aba da Configuração): liga/desliga a requisição de inovação, quem pode enviar, os textos do
 * banner e da página, os tipos de ganho, os prazos, os campos opcionais, o "o que acontece depois" e se o assistente
 * oferece a ideia quando não encontra resposta. As ideias vão para o VMO (Requisições de Iniciativa → "Ideias do Portal").
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Innovation;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$c = Innovation::cfg();
$on = Settings::get('innovation_on') === '1';
$vmo = Innovation::vmoActive();

Menu::header('Ideias de melhoria', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('ideias');
echo Ui::title('Ideias de melhoria', 'A requisição de inovação: quem pode enviar, o que o formulário pergunta e para onde a ideia vai.',
    Ui::button('Ver a tela do usuário', Menu::url('/front/inovacao.php'), 'ti-eye', 'btn-outline-secondary')
    . ($vmo ? Ui::button('Requisições no VMO', Innovation::vmoUrl(), 'ti-external-link', 'btn-outline-secondary') : ''));

echo "<div class='alert " . ($vmo ? 'alert-info' : 'alert-warning') . "'><div><i class='ti " . ($vmo ? 'ti-plug-connected' : 'ti-plug-off') . " me-1'></i>"
    . ($vmo ? 'Conectado ao <b>VMO</b>: as ideias vão direto para <i>Requisições de Iniciativa</i>, grupo "Ideias do Portal", sem abrir chamado.'
        : 'O <b>VMO</b> não está ativo: a ideia de melhoria fica escondida no portal, no menu e no assistente até ele ser ativado.') . '</div></div>';

$profiles = '';
foreach (\GlpiPlugin\Ajuda\Landing::profileOptions() as $id => $name) {
    $profiles .= "<option value='$id'" . (in_array($id, $c['profiles'], true) ? ' selected' : '') . '>' . $e($name) . '</option>';
}
$area = fn (string $name, array $lines, int $rows = 5) => "<textarea class='form-control' name='$name' rows='$rows'>" . $e(implode("\n", $lines)) . '</textarea>';
$chk = fn (string $name, bool $v, string $label) => "<label class='form-check'><input class='form-check-input' type='checkbox' name='$name' value='1'" . ($v ? ' checked' : '') . "><span class='form-check-label'>$label</span></label>";

echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "'>" . Menu::csrf() . "<input type='hidden' name='do' value='innovation_cfg_save'>";
echo "<div class='row g-3'><div class='col-xl-6'>";
// acesso
echo "<div class='card mb-3' id='acesso'><div class='card-body'><h3 class='card-title'><i class='ti ti-lock-open me-1'></i>Acesso</h3><div class='row g-3'>"
    . "<div class='col-12'>" . $chk('innovation_on', $on, '<b>Requisição de inovação ligada</b> (banner no Portal, item no menu, botão "Tenho uma ideia" no assistente)') . '</div>'
    . Ui::field('Quem pode enviar ideias', Ui::select('who', ['all' => 'Todos os usuários', 'profiles' => 'Só os perfis escolhidos'], $c['who']), 'col-md-6')
    . Ui::field('Perfis (quando "Só os perfis escolhidos")', "<select class='form-select' name='profiles[]' multiple size='6'>$profiles</select>", 'col-md-6')
    . "<div class='col-12'>" . $chk('offer_none', (bool) $c['offer_none'], 'O assistente oferece <b>"Enviar sugestão de melhoria"</b> quando não encontra resposta (já com a pergunta da pessoa)') . '</div>'
    . '</div></div></div>';
// textos
echo "<div class='card mb-3' id='textos'><div class='card-body'><h3 class='card-title'><i class='ti ti-typography me-1'></i>Textos</h3><div class='row g-3'>"
    . Ui::field('Título do banner (Portal OAK e base de conhecimento)', Ui::input('banner_title', $c['banner_title'], 'text', "maxlength='120'"), 'col-12')
    . Ui::field('Texto do banner', "<textarea class='form-control' name='banner_text' rows='2' maxlength='400'>" . $e($c['banner_text']) . '</textarea>', 'col-12')
    . Ui::field('Título da página', Ui::input('page_title', $c['page_title'], 'text', "maxlength='120'"), 'col-12')
    . Ui::field('Texto de apoio da página', "<textarea class='form-control' name='page_text' rows='3' maxlength='800'>" . $e($c['page_text']) . '</textarea>', 'col-12')
    . Ui::field('"O que acontece depois" (um passo por linha)', $area('after', $c['after'], 4), 'col-12')
    . '</div></div></div>';
echo "</div><div class='col-xl-6'>";
// formulário
echo "<div class='card mb-3' id='formulario'><div class='card-body'><h3 class='card-title'><i class='ti ti-forms me-1'></i>O que o formulário pergunta</h3>"
    . "<div class='small text-secondary mb-2'>Nome da ideia, problema e proposta são sempre pedidos. O resto você escolhe.</div><div class='row g-3'>"
    . Ui::field('Tipos de ganho (um por linha)', $area('gains', $c['gains'], 6), 'col-md-6')
    . Ui::field('Prazos (um por linha; o último é o padrão)', $area('horizons', $c['horizons'], 6), 'col-md-6')
    . "<div class='col-12'><label class='form-label'>Campos opcionais</label>"
    . $chk('show_benefit', (bool) $c['show_benefit'], 'Como medir o ganho')
    . $chk('show_area', (bool) $c['show_area'], 'Área beneficiada')
    . $chk('show_horizon', (bool) $c['show_horizon'], 'Prazo desejado') . '</div>'
    . '</div></div></div>';
echo "<div class='card mb-3'><div class='card-body small text-secondary'><h3 class='card-title text-body'><i class='ti ti-route me-1'></i>Para onde a ideia vai</h3>"
    . 'A ideia não vira chamado. Ela entra no VMO como pedido de iniciativa, com a conversa do assistente quando vem de lá. O time do VMO registra a iniciativa ou encerra com um motivo, e quem enviou acompanha em "Suas ideias enviadas". '
    . 'Os envios aparecem no Painel de indicadores (cartão "Ideias enviadas").</div></div>';
echo "</div></div><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button></form>";
echo '</div>';
Html::footer();
