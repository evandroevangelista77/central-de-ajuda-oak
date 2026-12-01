<?php

/** Leitura de um artigo: passo a passo, "isso resolveu?", relacionados e saída para o chamado já preenchido. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Template;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$id = (int) ($_GET['id'] ?? 0);
$a = Article::get($id);
if (!$a || !Access::canRead($a)) {
    throw new \Glpi\Exception\Http\NotFoundHttpException('Artigo não encontrado ou não disponível para você.');
}
if ($a['status'] === 'published') {
    Article::view($id, (string) ($_GET['from'] ?? 'portal'));
}
$e = fn ($v) => Ui::e($v);
$cat = Category::get((int) $a['categories_id']);

Menu::header($a['title'], 'portal');
echo "<div class='aj-portal'>";
echo "<div class='aj-crumbs'><a href='" . $e(Menu::url('/front/home.php')) . "'><i class='ti ti-home'></i> " . $e(\GlpiPlugin\Ajuda\Settings::get('hub_title')) . "</a><span>›</span><a href='" . $e(Menu::url('/front/portal.php')) . "'>Base de conhecimento</a>";
foreach (Category::path((int) $a['categories_id']) as $p) {
    echo "<span>›</span><a href='" . $e(Menu::url('/front/portal.php?cat=' . (int) $p['id'])) . "'>" . $e($p['name']) . "</a>";
}
echo "</div>";

if ($a['status'] !== 'published') {
    echo "<div class='alert alert-warning'><i class='ti ti-alert-triangle me-1'></i>Este artigo está <b>" . $e(Article::statusLabel($a['status'])) . "</b>: só quem mantém a base consegue vê-lo.</div>";
}

// tema e layout do modelo do artigo (cor, ícone, capa e rótulos das seções)
$tpl = Template::get((int) ($a['template_id'] ?? 0));
$lay = Template::layout($tpl);
$tc = $tpl['color'] ?? ($cat['color'] ?? '#3b82f6');
echo "<div class='aj-layout'><div><article class='aj-article" . ($tpl ? ' themed layout-' . $e($tpl['layout']) : '') . "' style='--tc:" . $e($tc) . "'>";
$cv = (string) ($tpl['cover'] ?? '');
if ($tpl && $cv !== '' && $cv !== 'none' && !str_starts_with($cv, 'scene:')) {
    $ill = Template::cover($tpl, $a, 'lg');                                           // imagem própria do modelo
} elseif ($tpl && str_starts_with($cv, 'scene:') && substr($cv, 6) !== '' && (string) ($a['illustration'] ?? '') === '') {
    $ill = Template::cover($tpl, $a, 'lg');                                           // cena escolhida no modelo
} elseif ($tpl && $cv === 'none' && (string) ($a['illustration'] ?? '') === '') {
    $ill = '';
} else {
    $ill = \GlpiPlugin\Ajuda\Illustration::render($a, 'lg');
}
echo "<header class='aj-art-head" . ($ill !== '' ? ' has-ill' : '') . "'><div class='txt'>";
echo "<h1>" . ($tpl ? "<i class='ti " . $e($tpl['icon']) . " me-2'></i>" : '') . $e($a['title']) . "</h1>";
if ($a['summary']) {
    echo "<div class='lead'>" . $e($a['summary']) . "</div>";
}
echo "<div class='aj-meta'><span><i class='ti " . $e($cat['icon'] ?? 'ti-folder') . " me-1'></i>" . $e(Category::pathName((int) $a['categories_id'])) . "</span>"
    . "<span><i class='ti ti-calendar me-1'></i>Atualizado em " . $e(Ui::date(substr((string) $a['date_mod'], 0, 10))) . "</span>"
    . "<span><i class='ti ti-versions me-1'></i>Versão " . (int) $a['version'] . "</span>"
    . "<span><i class='ti ti-eye me-1'></i>" . (int) $a['views'] . " leituras</span>"
    . ($a['audience'] === 'tech' ? "<span class='badge aj-badge' style='--c:#a855f7'>Público técnico</span>" : '') . "</div>";
echo "</div>" . $ill . "</header>";
if (trim((string) $a['intro']) !== '') {
    echo ($tpl ? "<div class='aj-sec-label'>" . $e($lay[2]) . '</div>' : '') . "<div class='aj-intro'>" . $e($a['intro']) . "</div>";
}
if ($a['steps']) {
    echo ($tpl ? "<div class='aj-sec-label'><i class='ti " . $e($lay[1]) . "'></i>" . $e($lay[3]) . '</div>' : '') . "<ol class='aj-steps'>";
    foreach ($a['steps'] as $s) {
        $si = \GlpiPlugin\Ajuda\Illustration::stepIcon((string) $s['title'], (string) $s['body']);
        $sic = $si !== '' ? "<span class='aj-step-ic' style='--c:" . $e($tc) . "' aria-hidden='true'><i class='ti " . $e($si) . "'></i></span>" : '';
        echo "<li>" . ($s['title'] !== '' ? "<h4>" . $sic . $e($s['title']) . "</h4>" : $sic) . "<div class='body'>" . $e($s['body']) . "</div></li>";
    }
    echo "</ol>";
}
if (trim((string) $a['outro']) !== '') {
    echo "<div class='aj-outro'><b><i class='ti ti-info-circle me-1'></i>" . $e($tpl ? $lay[4] : 'Observações') . "</b>\n" . $e($a['outro']) . "</div>";
}
$ticketUrl = Menu::url('/front/abrir.php?cat=' . (int) $a['categories_id'] . '&seen=' . $id);
echo "<div class='aj-helpful' data-aj-helpful='" . $id . "'><div><b>Isso resolveu seu problema?</b><div class='small text-secondary'>Sua resposta ajuda a melhorar a base.</div></div>"
    . "<div class='d-flex gap-2 flex-wrap' data-aj-helpful-btns><button type='button' class='btn btn-success' data-yes='1'><i class='ti ti-thumb-up me-1'></i>Sim, resolveu</button>"
    . "<button type='button' class='btn btn-outline-secondary' data-yes='0'><i class='ti ti-thumb-down me-1'></i>Não resolveu</button></div>"
    . "<div class='w-100' data-aj-helpful-done hidden></div>"
    . "<div class='w-100' data-aj-helpful-no hidden><div class='d-flex flex-wrap gap-2 align-items-center'><span>Que pena. Podemos seguir de outro jeito:</span>"
    . "<button type='button' class='btn btn-outline-primary btn-sm' data-aj-open-chat><i class='ti ti-message-chatbot me-1'></i>Perguntar ao assistente</button>"
    . "<a class='btn btn-primary btn-sm' href='" . $e($ticketUrl) . "'><i class='ti ti-ticket me-1'></i>Abrir chamado (já com este artigo)</a></div></div></div>";
echo "</article></div><aside class='aj-side'>";

if (Access::canWrite()) {
    echo "<div class='aj-box'><h3>Manutenção</h3><div class='d-flex gap-2 flex-wrap'>" . Ui::badge(Article::statusLabel($a['status']), Article::statusColor($a['status']))
        . " <a class='btn btn-sm btn-outline-primary' href='" . $e(Menu::url('/front/editar.php?id=' . $id)) . "'><i class='ti ti-pencil me-1'></i>Editar</a></div>"
        . "<div class='small text-secondary mt-2'>Responsável: " . $e(Ui::userName((int) $a['owner_users_id'])) . " · revalidar até " . $e(Ui::date($a['review_at'])) . "<br>"
        . "Ajudou " . (int) $a['helpful_yes'] . " × não ajudou " . (int) $a['helpful_no'] . " · " . (int) $a['deflected'] . " chamado(s) evitado(s)</div></div>";
}
$rel = Article::related($a);
if ($rel) {
    echo "<div class='aj-box'><h3>Artigos relacionados</h3><div class='aj-arts'>";
    foreach ($rel as $r) {
        $c = Category::get((int) $r['categories_id']);
        echo "<a class='aj-art' style='--c:" . $e($c['color'] ?? '#3b82f6') . "' href='" . $e(Article::url((int) $r['id'])) . "'>" . \GlpiPlugin\Ajuda\Illustration::render($r, 'sm') . "<div class='b'><div class='t'>" . $e($r['title']) . "</div></div></a>";
    }
    echo "</div></div>";
}
echo "<div class='aj-box cta'><h3>Ainda com dúvida?</h3><div class='d-grid gap-2'><button type='button' class='btn btn-primary' data-aj-open-chat><i class='ti ti-message-chatbot me-1'></i>Perguntar ao assistente</button>"
    . "<a class='btn btn-outline-primary' href='" . $e($ticketUrl) . "'><i class='ti ti-ticket me-1'></i>Abrir chamado</a></div></div>";
echo "</aside></div></div>";

echo "<button type='button' class='aj-fab' data-aj-fab><i class='ti ti-message-chatbot'></i><span>Precisa de ajuda?</span></button>";
echo "<div class='aj-pop' data-aj-pop hidden><div class='aj-chat' data-aj-chat data-channel='widget'></div></div>";
Menu::footer();
