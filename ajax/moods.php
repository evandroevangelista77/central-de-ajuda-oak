<?php

/** Expressões do assistente para o mascote (JSON). Lido uma vez por sessão do navegador por public/js/mascote.js. */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ((int) Session::getLoginUserID() <= 0) {
    echo json_encode(null);
    return;
}
echo json_encode(\GlpiPlugin\Ajuda\Moods::forClient(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
