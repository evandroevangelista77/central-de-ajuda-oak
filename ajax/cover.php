<?php

/** Imagem de capa de um modelo de artigo (Template). Só para quem está logado. */

use GlpiPlugin\Ajuda\Template;

if ((int) Session::getLoginUserID() <= 0) {
    http_response_code(403);
    return;
}
$path = Template::coverPath((string) ($_GET['f'] ?? ''));
if ($path === '') {
    http_response_code(404);
    return;
}
$mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
