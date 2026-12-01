<?php

/** Requisição de inovação: formulário da ideia que vira chamado de requisição e entra em "Requisições de Iniciativa" do VMO. */

use GlpiPlugin\Ajuda\Innovation;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$e = fn ($v) => Ui::e($v);
$old = $_SESSION['aj_innovation_form'] ?? [];
unset($_SESSION['aj_innovation_form']);
// vindo do assistente: a conversa preenche o nome e a descrição da ideia
$conv = \GlpiPlugin\Ajuda\Assistant::conversation((int) ($_GET['conv'] ?? $old['conversations_id'] ?? 0));
if ($conv && !$old) {
    $said = array_values(array_map(fn ($m) => $m['text'], array_filter(\GlpiPlugin\Ajuda\Assistant::history((int) $conv['id']), fn ($m) => $m['role'] === 'user')));
    $useful = array_values(array_filter($said, fn ($t) => count(\GlpiPlugin\Ajuda\Text::uniq($t)) >= 4)) ?: $said;
    if (($_GET['from'] ?? '') === 'none' && $useful) {
        $useful = [end($useful)];   // veio do "não encontrei": a ideia é a última pergunta, não a conversa toda
    }
    $first = preg_replace('/^(tenho uma ideia( de melhoria)?|ideia|sugest[ãa]o)\s*[:,.-]?\s*/iu', '', (string) ($useful[0] ?? ''));
    // nome curto: até a primeira vírgula ou ponto (se sobrar algo com sentido), com inicial maiúscula
    $short = preg_split('/[,.;:!?]/u', $first)[0] ?? $first;
    $title = mb_strlen(trim($short)) >= 12 ? trim($short) : $first;
    $title = mb_strtoupper(mb_substr($title, 0, 1)) . mb_substr($title, 1);
    $old = ['title' => mb_substr($title, 0, 120), 'problem' => implode("\n", $useful), 'conversations_id' => (int) $conv['id']];
}
$v = fn (string $k) => (string) ($old[$k] ?? '');
$vmo = Innovation::vmoActive();
$ic = Innovation::cfg();
$sentId = (int) ($_GET['enviada'] ?? 0);

Menu::header($ic['page_title'], 'inovacao');
echo "<div class='aj-portal'>";
if (!Innovation::enabled()) {
    echo "<div class='aj-box mt-3'><h3><i class='ti ti-bulb-off me-1'></i>Ideias de melhoria indisponíveis</h3><p class='mb-0 text-secondary'>As ideias vão para o VMO, que não está ativo agora. Fale com a TI ou tente mais tarde.</p></div></div>";
    Menu::footer();
    return;
}
echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><span>" . $e($ic['page_title']) . "</span></div>";
echo "<div class='aj-cathead' style='--c:#a855f7'><span class='ic'><i class='ti ti-bulb'></i></span><div><h1>" . $e($ic['page_title']) . "</h1>"
    . ($ic['page_text'] !== '' ? '<p>' . $e($ic['page_text']) . '</p>' : '') . "</div></div>";
if ($sentId) {
    echo "<div class='alert alert-success'><i class='ti ti-circle-check me-1'></i><b>Ideia enviada ao VMO.</b> O time avalia e a situação aparece em \"Suas ideias enviadas\", aqui ao lado. Quer mandar outra? É só preencher de novo.</div>";
}

echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "'>" . Menu::csrf() . "<input type='hidden' name='do' value='innovation_create'>"
    . "<input type='hidden' name='conversations_id' value='" . (int) ($old['conversations_id'] ?? 0) . "'>";
if ($conv) {
    echo "<div class='alert alert-info py-2'><i class='ti ti-message-chatbot me-1'></i>Trouxemos o que você contou ao assistente. Revise, complete o que faltar e envie.</div>";
}
echo "<div class='aj-layout'><div>";
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>1. A ideia</h3><div class='row g-3'>"
    . Ui::field('Nome da ideia', "<input class='form-control' name='title' maxlength='200' required value='" . $e($v('title')) . "' placeholder='Ex.: Aprovação de reembolso pelo celular'>", 'col-12')
    . Ui::field('Qual problema ou oportunidade ela resolve?', "<textarea class='form-control' name='problem' rows='4' required placeholder='O que acontece hoje, quem é afetado e com que frequência.'>" . $e($v('problem')) . "</textarea>", 'col-12')
    . Ui::field('O que você propõe?', "<textarea class='form-control' name='proposal' rows='4' required placeholder='Como seria a solução, na sua visão.'>" . $e($v('proposal')) . "</textarea>", 'col-12')
    . "</div></div></div>";

$gains = '';
$sel = (array) ($old['gains'] ?? []);
foreach (Innovation::gains() as $k => $label) {
    $gains .= "<label class='form-check form-check-inline'><input class='form-check-input' type='checkbox' name='gains[]' value='" . $e($k) . "'" . (in_array($k, $sel, true) ? ' checked' : '') . "><span class='form-check-label'>" . $e($label) . "</span></label>";
}
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>2. Valor esperado</h3><div class='row g-3'>"
    . "<div class='col-12'><label class='form-label'>Que tipo de ganho?</label><div>$gains</div></div>"
    . (!$ic['show_benefit'] ? '' : Ui::field('Como medir o ganho (se souber)', "<textarea class='form-control' name='benefit' rows='3' placeholder='Ex.: reduzir de 5 para 1 dia o prazo de reembolso; economizar 20 horas por mês.'>" . $e($v('benefit')) . "</textarea>", 'col-12'))
    . (!$ic['show_area'] ? '' : Ui::field('Área beneficiada', "<input class='form-control' name='area' maxlength='200' value='" . $e($v('area')) . "' placeholder='Ex.: Financeiro, Comercial, toda a empresa'>", 'col-md-7'))
    . (!$ic['show_horizon'] ? '' : Ui::field('Prazo desejado', Ui::select('horizon', Innovation::horizons(), $v('horizon') ?: array_key_last(Innovation::horizons())), 'col-md-5'))
    . \GlpiPlugin\Ajuda\Scope::field((int) ($old['entities_id'] ?? -1))
    . "</div></div></div>";
echo "<div class='d-flex gap-2 flex-wrap'><button type='submit' class='btn btn-primary btn-lg'><i class='ti ti-send me-1'></i>Enviar ideia" . ($vmo ? ' ao VMO' : '') . "</button>"
    . "<a class='btn btn-outline-secondary btn-lg' href='" . $e(Menu::url('/front/home.php')) . "'>Voltar ao início</a></div>";
echo "</div><aside class='aj-side'>";
echo "<div class='aj-box cta'><h3><i class='ti ti-route me-1 text-primary'></i>O que acontece depois</h3><ol class='small mb-0 ps-3'>"
    . implode('', array_map(fn ($l) => '<li>' . $e($l) . '</li>', $ic['after'])) . '</ol></div>';
$mine = Innovation::mine(8);
if ($mine) {
    echo "<div class='aj-box'><h3>Suas ideias enviadas</h3><div class='aj-arts'>";
    foreach ($mine as $t) {
        [$label, $color, $icon] = Innovation::status((string) $t['status']);
        echo "<div class='aj-art' style='--c:$color'><i class='ti $icon ic'></i><div class='b'><div class='t'>" . $e($t['title']) . "</div><div class='m'>"
            . $e(date('d/m/Y', strtotime((string) $t['date_creation'] . ' UTC'))) . " · <b style='color:$color'>" . $e($label) . "</b>"
            . ($t['status'] === 'declined' && $t['reason'] ? '<br>' . $e($t['reason']) : '') . "</div></div></div>";
    }
    echo "</div></div>";
}
echo "</aside></div></form></div>";
Menu::footer();
