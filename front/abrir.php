<?php

/**
 * Abertura de chamado guiada: escolha do assunto em cartões com ícone, checklist do que informar, artigos sugeridos
 * ao vivo enquanto o usuário escreve e aviso quando o texto indica outra categoria ("parece ser X, não Y").
 */

use GlpiPlugin\Ajuda\Assistant;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ticketing;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$e = fn ($v) => Ui::e($v);

// pré-preenchimento: conversa do assistente, categoria, categoria de chamado sugerida e artigos já vistos
$conv = Assistant::conversation((int) ($_GET['conv'] ?? 0));
$catId = (int) ($_GET['cat'] ?? 0);
$itil = (int) ($_GET['itil'] ?? 0);
if (!$catId && $itil && ($p = Category::byItil($itil))) {
    $catId = (int) $p['id'];
}
if ($catId && !Category::get($catId)) {
    $catId = 0;
}
$title = '';
$desc = '';
$seen = array_filter(array_map('intval', explode(',', (string) ($_GET['seen'] ?? ''))));
if ($conv) {
    $draft = Assistant::ticketDraft((int) $conv['id']);
    $title = $draft['title'];
    $desc = $draft['description'];
    if (!$catId && $draft['category'] && Category::get($draft['category'])) {
        $catId = $draft['category'];
    }
    foreach (Assistant::history((int) $conv['id']) as $m) {
        foreach (array_filter(array_map('intval', explode(',', (string) $m['articles']))) as $aid) {
            $seen[] = $aid;
        }
    }
}
$urgency = 3;
if (!empty($_SESSION['aj_ticket_form'])) {
    // volta de um erro: mantém o que já foi escrito
    $old = $_SESSION['aj_ticket_form'];
    unset($_SESSION['aj_ticket_form']);
    $title = (string) ($old['title'] ?? $title);
    $desc = (string) ($old['description'] ?? $desc);
    $catId = (int) ($old['categories_id'] ?? $catId);
    $urgency = (int) ($old['urgency'] ?? 3);
    $seen = array_merge($seen, array_filter(array_map('intval', explode(',', (string) ($old['seen'] ?? '')))));
}
$seen = array_values(array_unique($seen));
$check = [];
foreach (Category::all() as $c) {
    $lines = Category::checklist((int) $c['id']);
    if ($lines) {
        $check[(int) $c['id']] = $lines;
    }
}
$itilMap = [];
foreach (Category::all() as $c) {
    $itilMap[(int) $c['id']] = Category::itilFor((int) $c['id']);
}

Menu::header('Abrir chamado', 'abrir');
echo "<div class='aj-portal'>";
echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><span>Abrir chamado</span></div>";
echo Ui::title('Abrir chamado', 'Escolha o assunto e descreva o que está acontecendo. Enquanto você escreve, mostramos artigos que podem resolver na hora.');

if ($seen) {
    $rows = Db::rows('articles', ['id' => $seen]);
    if ($rows) {
        echo "<div class='alert alert-info py-2'><i class='ti ti-info-circle me-1'></i>Vamos informar ao atendente que você já consultou: " . implode(', ', array_map(fn ($r) => '<b>' . $e($r['title']) . '</b>', $rows)) . ".</div>";
    }
}

echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' data-aj-ticket data-check='" . $e(json_encode($check, JSON_UNESCAPED_UNICODE)) . "' data-itil='" . $e(json_encode($itilMap)) . "'>";
echo Menu::csrf() . "<input type='hidden' name='do' value='ticket_create'>"
    . "<input type='hidden' name='conversations_id' value='" . (int) ($conv['id'] ?? 0) . "'>"
    . "<input type='hidden' name='seen' value='" . $e(implode(',', $seen)) . "' data-aj-seen>"
    . "<input type='hidden' name='sug_itil' value='0' data-aj-sug>";
echo "<div class='aj-layout'><div>";

// 1. assunto
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title mb-1'>1. Sobre o que é?</h3><div class='small text-secondary mb-2'>Escolha o assunto mais próximo. Se não souber, deixe em \"Não sei\": a Central sugere pela sua descrição.</div>";
echo "<div class='aj-catpick'>";
echo "<label style='--c:#64748b'><input type='radio' name='categories_id' value='0'" . (!$catId ? ' checked' : '') . "><i class='ti ti-help-circle'></i><span>Não sei</span></label>";
foreach (Category::options(true) as $id => $name) {
    $c = Category::get($id);
    $mapped = Category::itilFor((int) $id);
    if ($mapped && !\GlpiPlugin\Ajuda\Scope::itilAllowed($mapped)) {
        continue;   // assunto ligado a uma categoria que não vale nas entidades da pessoa
    }
    echo "<label style='--c:" . $e($c['color']) . "' title='" . $e($c['description'] ?? '') . "'><input type='radio' name='categories_id' value='" . (int) $id . "'" . ($id === $catId ? ' checked' : '') . "><i class='ti " . $e($c['icon']) . "'></i><span>" . $e($name) . "</span></label>";
}
echo "</div></div></div>";

// 2. descrição
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title mb-2'>2. O que está acontecendo?</h3>";
echo "<div class='aj-suggest' data-aj-catsug hidden><i class='ti ti-bulb'></i><div class='flex-grow-1'><div data-aj-catsug-text></div><div class='acts'>"
    . "<button type='button' class='btn btn-sm btn-primary' data-aj-catsug-accept><i class='ti ti-arrows-exchange me-1'></i>Trocar de assunto</button>"
    . "<button type='button' class='btn btn-sm btn-outline-secondary' data-aj-catsug-keep>Manter o que escolhi</button></div></div></div>";
echo "<div class='row g-3'>"
    . Ui::field('Título (resuma em uma frase)', "<input class='form-control' name='title' maxlength='250' required value='" . $e($title) . "' placeholder='Ex.: Não consigo conectar na VPN de casa' data-aj-text>", 'col-12')
    . Ui::field('Descrição', "<textarea class='form-control' name='description' rows='6' required placeholder='Conte o que tentou fazer, o que aconteceu e se apareceu alguma mensagem de erro.' data-aj-text>" . $e($desc) . "</textarea>", 'col-12')
    . Ui::field('Urgência', Ui::select('urgency', Ticketing::URGENCY, $urgency), 'col-md-4')
    . \GlpiPlugin\Ajuda\Scope::field((int) ($old['entities_id'] ?? -1))
    . "</div>";
echo "<div class='mt-3' data-aj-checklist></div>";
echo "</div></div>";
echo "<div class='d-flex gap-2 flex-wrap'><button type='submit' class='btn btn-primary btn-lg'><i class='ti ti-send me-1'></i>Abrir chamado</button>"
    . "<a class='btn btn-outline-secondary btn-lg' href='" . $e(Menu::url('/front/home.php')) . "'>Voltar ao início</a></div>";
echo "</div><aside class='aj-side'>";
echo "<div class='aj-box aj-live' data-aj-live><h3><i class='ti ti-sparkles me-1 text-primary'></i><span data-aj-live-title>Pode ser que isto resolva</span> <small>(atualiza conforme o assunto e o que você escreve)</small></h3>"
    . "<div class='small text-secondary' data-aj-live-list>Escolha o assunto ou comece a descrever o problema para ver sugestões da base.</div></div>";
echo "<div class='aj-box'><h3><i class='ti ti-shield-lock me-1'></i>Importante</h3><div class='small text-secondary'>Nunca informe senhas no chamado. O atendente nunca vai pedir a sua senha.</div></div>";
echo "</aside></div></form></div>";
Menu::footer();
