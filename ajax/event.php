<?php

/** Avaliação "isso resolveu?" de um artigo (JSON, POST id + yes). */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sessão expirada.']);
    return;
}
$a = Article::get((int) ($_POST['id'] ?? 0));
if (!$a || !Access::canRead($a) || $a['status'] !== 'published') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Artigo não encontrado.']);
    return;
}
$yes = ($_POST['yes'] ?? '0') === '1';
Article::feedback((int) $a['id'], $yes, (string) ($_POST['channel'] ?? 'portal'));
echo json_encode(['ok' => true, 'text' => $yes ? 'Ótimo! Registramos que este artigo resolveu. Obrigado por avisar.' : 'Obrigado pelo retorno: o responsável pelo artigo vai rever o texto.'], JSON_UNESCAPED_UNICODE);
