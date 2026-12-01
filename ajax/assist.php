<?php

/** Assistente (JSON). GET ?greet=1 → saudação; POST do=ask|resolved (CSRF no cabeçalho X-Glpi-Csrf-Token). */

use GlpiPlugin\Ajuda\Assistant;
use GlpiPlugin\Ajuda\RuleException;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$reply = function (int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};
if ((int) Session::getLoginUserID() <= 0) {
    $reply(401, ['ok' => false, 'error' => 'Sua sessão expirou. Recarregue a página.']);
    return;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $ctx = json_decode((string) ($_GET['ctx'] ?? ''), true);
    \GlpiPlugin\Ajuda\Integrations::setContext(is_array($ctx) ? $ctx : []);
    $reply(200, ['ok' => true] + Assistant::greeting());
    return;
}
try {
    $conv = (int) ($_POST['conv'] ?? 0);
    switch ((string) ($_POST['do'] ?? '')) {
        case 'ask':
            $channel = in_array($_POST['channel'] ?? '', ['portal', 'widget', 'form'], true) ? $_POST['channel'] : 'portal';
            // contexto da tela (ex.: ['ticket' => 1097] na ficha da Central de Chamados) para as integrações
            $ctx = json_decode((string) ($_POST['ctx'] ?? ''), true);
            \GlpiPlugin\Ajuda\Integrations::setContext(is_array($ctx) ? $ctx : []);
            $r = Assistant::ask($conv, (string) ($_POST['q'] ?? ''), $channel, (int) ($_POST['form'] ?? 0));
            // cara do mascote: susto quando não achou nada, sorriso quando achou
            $r['mood'] = match (true) {
                str_starts_with((string) $r['text'], 'De nada') => 'smile',
                str_starts_with((string) $r['text'], 'Esse assunto não faz parte') => 'wink',
                (bool) preg_match('/^(Não encontrei|Não achei|Entendi, não é nenhum)/u', (string) $r['text']) => 'scared',
                ($r['sources'] ?? []) || ($r['actions'] ?? []) => 'smile',
                default => '',
            };
            $reply(200, ['ok' => true] + $r);
            break;
        case 'resolved':
            Assistant::resolved($conv);
            $reply(200, ['ok' => true, 'text' => 'Que bom que resolveu! Se precisar, é só chamar de novo.']);
            break;
        default:
            $reply(400, ['ok' => false, 'error' => 'Ação desconhecida.']);
    }
} catch (RuleException $e) {
    $reply(422, ['ok' => false, 'error' => $e->getMessage()]);
} catch (\Throwable $e) {
    trigger_error('Central de Ajuda (assistente): ' . $e->getMessage(), E_USER_WARNING);
    $reply(500, ['ok' => false, 'error' => 'Não consegui responder agora. Tente de novo ou abra um chamado.']);
}
