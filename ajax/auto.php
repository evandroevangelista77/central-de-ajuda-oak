<?php

/**
 * Botão de dúvidas das telas de plugins com leitura automática (JSON). GET ?plugin=<chave>.
 * Devolve os dados para o public/js/auto.js montar o botão e o chat; vazio se o assunto não está ligado ou a pessoa não pode usar.
 */

use GlpiPlugin\Ajuda\Integrations;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Reader;
use GlpiPlugin\Ajuda\Settings;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    return;
}
$plugin = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($_GET['plugin'] ?? '')));
$info = $plugin !== '' && $plugin !== 'ajuda' && Integrations::enabled(Reader::PREFIX . $plugin) ? Integrations::subjectInfo($plugin) : null;
if (!$info || empty($info['integration']['auto'])) {
    echo json_encode(['ok' => true, 'show' => false]);
    return;
}
echo json_encode([
    'ok' => true, 'show' => true,
    'cfg' => ['ajax' => Menu::url('/ajax/'), 'front' => Menu::url('/front/'), 'bot' => Settings::get('bot_name')],
    'script' => Menu::url('/js/ajuda.js') . '?v=' . PLUGIN_AJUDA_VERSION . '-' . @filemtime(dirname(__DIR__) . '/public/js/ajuda.js'),
    'label' => 'Dúvida sobre ' . $info['name'] . '?',
    'ctx' => ['subject' => $plugin, 'screen' => 'auto'],
    'subject' => ['key' => $plugin, 'name' => $info['name'], 'icon' => $info['icon'], 'color' => $info['color']],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
