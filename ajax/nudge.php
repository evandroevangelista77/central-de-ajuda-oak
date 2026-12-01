<?php

/**
 * Aviso "Precisa de ajuda?" depois do login (JSON). GET touched=1 quando a pessoa abriu a troca de área.
 * Resposta: {show: bool, wait?: segundos, name?: primeiro nome, bot?: nome do assistente, ask?: pergunta, url?: tela do assistente}.
 */

use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Nudge;
use GlpiPlugin\Ajuda\Settings;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    echo json_encode(['show' => false]);
    return;
}
$r = Nudge::check(!empty($_GET['touched']));
if ($r['show']) {
    $name = \GlpiPlugin\Ajuda\Ui::firstName();
    $ask = 'Como encontro as partes do sistema e troco de área?';
    $r += ['name' => $name, 'bot' => Settings::get('bot_name'), 'ask' => $ask,
        'url' => Menu::url('/front/assistente.php') . '?q=' . rawurlencode($ask)];
}
echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
