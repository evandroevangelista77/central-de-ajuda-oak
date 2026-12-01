<?php

/** Assistente em página inteira: conversa que busca na base e leva o usuário ao artigo ou ao chamado preenchido. */

use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$e = fn ($v) => Ui::e($v);

Menu::header('Assistente', 'assistente');
echo "<div class='aj-portal'>";
echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><span>Assistente</span></div>";
// ?q=pergunta: o chat abre já perguntando (usado pelo aviso "precisa de ajuda?" do assistente)
$askFirst = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 300));
echo "<div class='aj-layout'><div><div class='aj-chat' data-aj-chat data-channel='portal' data-autofocus='1'" . ($askFirst !== '' ? " data-ask-first='" . htmlspecialchars($askFirst, ENT_QUOTES) . "'" : '') . "></div></div><aside class='aj-side'>"
    . "<div data-aj-mascot data-size='240' data-say='" . htmlspecialchars('Oi' . (($fn = \GlpiPlugin\Ajuda\Ui::firstName()) !== '' ? ", $fn" : '') . '!', ENT_QUOTES) . " Eu sou o assistente da OAK. Pergunte o que precisar: levo você à tela certa ou ao artigo da base. Clique em mim se quiser me ver pular.'></div>";
echo "<div class='aj-box'><h3><i class='ti ti-bulb me-1 text-warning'></i>Dicas para uma boa resposta</h3><ul class='small mb-0 ps-3'>"
    . "<li>Conte o que você estava tentando fazer e o que aconteceu.</li><li>Se apareceu uma mensagem de erro, copie o texto dela.</li>"
    . "<li>Diga onde está: no escritório, em casa (VPN), no celular...</li><li>Nunca informe senhas aqui.</li></ul></div>";
echo "<div class='aj-box'><h3>Assuntos</h3><div class='aj-cats sm' style='grid-template-columns:1fr'>";
foreach (Category::children(0) as $c) {
    echo "<a class='aj-cat' style='--c:" . $e($c['color']) . "' href='" . $e(Menu::url('/front/portal.php?cat=' . (int) $c['id'])) . "'><span class='ic'><i class='ti " . $e($c['icon']) . "'></i></span><div><h3>" . $e($c['name']) . "</h3></div></a>";
}
echo "</div></div>";
echo "<div class='small text-secondary px-1'>" . (Settings::aiEnabled() ? "Respostas geradas por IA a partir dos artigos da base, sempre com a fonte. Confira o artigo antes de seguir procedimentos sensíveis." : "O assistente responde com os artigos da base que mais combinam com a sua pergunta.") . "</div>";
echo "</aside></div></div>";
Menu::footer();
