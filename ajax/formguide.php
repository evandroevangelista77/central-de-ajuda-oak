<?php

/**
 * Orientações de um formulário do GLPI para o assistente (JSON): GET form=ID.
 * Resposta: {ok, form: {name, guide, rules}, fields: [{id, name, section, mandatory, guide, rule, example}]}.
 */

use GlpiPlugin\Ajuda\FormRules;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    return;
}
$g = FormRules::forForm((int) ($_GET['form'] ?? 0));
echo json_encode(['ok' => (bool) $g['form'], 'form' => $g['form'], 'fields' => array_values($g['fields']), 'user' => \GlpiPlugin\Ajuda\Ui::firstName()],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
