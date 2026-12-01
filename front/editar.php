<?php

/** Ficha do artigo: edição estruturada (passos), ciclo de vida, versões e indicadores do artigo. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Template;
use GlpiPlugin\Ajuda\Ui;

$id = (int) ($_GET['id'] ?? 0);
Menu::guard($id ? (Access::canView() || Access::canWrite()) : Access::canCreate());
$a = $id ? Article::get($id) : null;
if ($id && !$a) {
    throw new \Glpi\Exception\Http\NotFoundHttpException('Artigo não encontrado.');
}
$canSave = $id ? Access::canUpdate() : Access::canCreate();
$e = fn ($v) => Ui::e($v);
if (!Category::all()) {
    Menu::header('Novo artigo', 'base');
    echo "<div class='aj-dash'>" . Ui::title('Novo artigo') . "<div class='aj-todo'><b>Primeiro, as categorias.</b> Cadastre os assuntos do portal (ícone, cor e categoria de chamado) antes de escrever artigos."
        . (Access::canConfigure() ? " <a href='" . $e(Menu::url('/front/categorias.php')) . "'>Cadastrar categorias</a>" : ' Peça a quem configura a Central.') . "</div></div>";
    Menu::footer();
    return;
}

// novo artigo: primeiro escolhe o modelo (perfil, tema e layout); o assunto sugere um
Template::seed();
$catGet = (int) ($_GET['cat'] ?? 0);
if (!$a && !isset($_GET['modelo']) && Template::all(true)) {
    $sug = Template::forCategory($catGet);
    Menu::header('Novo artigo', 'base');
    echo "<div class='aj-dash'>" . Ui::title('Novo artigo: escolha o modelo', 'O modelo define quem vê o artigo (perfil), o tema (cor, ícone e capa) e as seções que já vêm prontas no editor.',
        Ui::button('Voltar à base', Menu::url('/front/base.php'), 'ti-arrow-left', 'btn-outline-secondary') . (Access::canConfigure() ? Ui::button('Modelos de artigo', Menu::url('/front/modelos.php'), 'ti-template', 'btn-outline-secondary') : ''));
    echo "<div class='aj-tpl-pick'>";
    $keep = array_filter(['cat' => $catGet ?: null, 'titulo' => $_GET['titulo'] ?? null]);
    foreach (Template::all(true) as $tid => $m) {
        $lay = Template::layout($m);
        $prof = Template::profileNames((string) $m['profiles']);
        echo "<a class='aj-tpl-card" . ($sug && (int) $sug['id'] === $tid ? ' sug' : '') . "' style='--c:" . $e($m['color']) . "' href='" . $e(Menu::url('/front/editar.php?' . http_build_query($keep + ['modelo' => $tid]))) . "'>"
            . "<div class='cv'>" . (Template::cover($m, [], 'sm') ?: "<span class='aj-tpl-ic'><i class='ti " . $e($m['icon']) . "'></i></span>") . '</div>'
            . "<div class='b'>" . ($sug && (int) $sug['id'] === $tid ? "<span class='sugtag'>Sugerido para o assunto</span>" : '') . "<b><i class='ti " . $e($m['icon']) . " me-1'></i>" . $e($m['name']) . '</b>'
            . "<small><i class='ti " . $e($lay[1]) . " me-1'></i>" . $e($lay[0]) . ': ' . $e($lay[2] . ' · ' . $lay[3] . ' · ' . $lay[4]) . '</small>'
            . '<small>' . ($m['audience'] === 'tech' ? 'Técnicos' : 'Usuário final') . ' · ' . ($prof ? $e(implode(', ', $prof)) : 'todos os perfis') . '</small></div></a>';
    }
    echo "<a class='aj-tpl-card add' href='" . $e(Menu::url('/front/editar.php?' . http_build_query($keep + ['modelo' => 0]))) . "'><span class='aj-tpl-ic' style='--c:#64748b'><i class='ti ti-file'></i></span><div class='b'><b>Sem modelo</b><small>Artigo em branco, no padrão da Central</small></div></a>";
    echo '</div></div>';
    Menu::footer();
    return;
}
$tpl = $a ? Template::get((int) ($a['template_id'] ?? 0)) : Template::get((int) ($_GET['modelo'] ?? 0));
$def = (!$a && $tpl) ? Template::defaults($tpl) : [];
$lay = Template::layout($tpl);
$v = fn (string $k, $def2 = '') => $a[$k] ?? ($def[$k] ?? ($k === 'title' && !$a ? Db::text($_GET['titulo'] ?? '', 255) : $def2));
$curProfiles = Template::ids((string) $v('profiles', ''));

Menu::header($a ? $a['title'] : 'Novo artigo', 'base');
echo "<div class='aj-dash'>";
$actions = Ui::button('Voltar à base', Menu::url('/front/base.php'), 'ti-arrow-left', 'btn-outline-secondary')
    . ($a ? Ui::button('Ver no portal', Article::url($id), 'ti-eye', 'btn-outline-secondary') : '');
echo Ui::title($a ? $a['title'] : 'Novo artigo', $a ? 'A' . $id . ' · ' . Article::statusLabel($a['status']) . ' · versão ' . (int) $a['version'] : 'Escreva como o usuário procuraria: título com as palavras dele, passos curtos e numerados.', $actions);

// o que falta para o artigo ficar bom
if ($a) {
    $todo = [];
    if (trim((string) $a['summary']) === '') {
        $todo[] = 'resumo de uma linha (aparece na busca e no assistente)';
    }
    if (trim((string) $a['keywords']) === '') {
        $todo[] = 'palavras-chave e sinônimos que o usuário usaria';
    }
    if (!$a['steps']) {
        $todo[] = 'passo a passo';
    }
    if (!(int) $a['owner_users_id']) {
        $todo[] = 'responsável pelo artigo';
    }
    if ($todo) {
        echo "<div class='aj-todo'><b><i class='ti ti-list-check me-1'></i>Para completar este artigo:</b> " . $e(implode('; ', $todo)) . '.</div>';
    }
    if ($a['status'] === 'review' && $a['review_note']) {
        echo "<div class='alert alert-warning py-2'>" . $e($a['review_note']) . "</div>";
    }
}

echo "<div class='row g-3'><div class='col-xl-8'>";
echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "'>" . Menu::csrf() . "<input type='hidden' name='do' value='article_save'><input type='hidden' name='id' value='$id'>";
$dis = $canSave ? '' : ' disabled';
echo "<fieldset$dis>";

echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Identificação</h3><div class='row g-3'>"
    . Ui::field('Título', "<input class='form-control' name='title' maxlength='255' required value='" . $e($v('title')) . "' placeholder='Ex.: Como redefinir minha senha de rede'>", 'col-12')
    . Ui::field('Categoria', Ui::select('categories_id', Category::options(), $v('categories_id', (int) ($_GET['cat'] ?? 0)), 'required', 'Escolha...'), 'col-md-6')
    . Ui::field('Público', Ui::select('audience', Article::AUDIENCE, $v('audience', 'user')), 'col-md-3')
    . Ui::field('Responsável', Ui::select('owner_users_id', Ui::users(), $v('owner_users_id', (int) Session::getLoginUserID()), '', '—'), 'col-md-3')
    . Ui::field('Modelo (tema e layout)', Ui::select('template_id', [0 => '— sem modelo'] + array_map(fn ($m) => $m['name'], Template::all()), (string) ($tpl['id'] ?? 0)), 'col-md-6')
    . Ui::field('Perfis do GLPI que podem ver (nenhum = todos)', "<select class='form-select' name='profiles[]' multiple size='3'>" . implode('', array_map(fn ($pid, $pn) => "<option value='$pid'" . (in_array((int) $pid, $curProfiles, true) ? ' selected' : '') . '>' . $e($pn) . '</option>',
        array_keys(\GlpiPlugin\Ajuda\Landing::profileOptions()), \GlpiPlugin\Ajuda\Landing::profileOptions())) . '</select>', 'col-md-6')
    . Ui::field('Resumo (uma linha)', "<input class='form-control' name='summary' maxlength='500' value='" . $e($v('summary')) . "' placeholder='O que o artigo resolve, em uma frase'>", 'col-12')
    . Ui::field('Palavras-chave e sinônimos (separe por vírgula)', "<input class='form-control' name='keywords' value='" . $e($v('keywords')) . "' placeholder='senha, password, esqueci, bloqueado, expirou'>", 'col-12')
    . "</div></div></div>";

// ilustração do caso: escolha com prévia (a automática usa o título e as palavras-chave salvos)
$illArt = ['categories_id' => (int) $v('categories_id', (int) ($_GET['cat'] ?? 0)), 'title' => (string) $v('title'), 'keywords' => (string) $v('keywords')];
$illAuto = \GlpiPlugin\Ajuda\Illustration::guess($illArt['title'], $illArt['keywords']);
$illMap = ['' => \GlpiPlugin\Ajuda\Illustration::scene($illAuto, $illArt, 'md'), 'none' => "<div class='aj-ill-none'><i class='ti ti-photo-off'></i>Sem ilustração</div>"];
foreach (array_keys(\GlpiPlugin\Ajuda\Illustration::SCENES) as $k) {
    $illMap[$k] = \GlpiPlugin\Ajuda\Illustration::scene($k, $illArt, 'md');
}
$illCur = (string) $v('illustration', '');
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Ilustração do caso</h3><div class='row g-3 align-items-center'>"
    . Ui::field('Cena', Ui::select('illustration', \GlpiPlugin\Ajuda\Illustration::options(), $illCur, "data-aj-ill-pick data-map='" . $e(json_encode($illMap, JSON_UNESCAPED_UNICODE)) . "'"), 'col-md-6')
    . "<div class='col-md-6'><div class='aj-ill-preview' data-aj-ill-preview>" . ($illMap[$illCur] ?? $illMap['']) . "</div></div>"
    . "</div><div class='small text-secondary mt-2'>Aparece no topo do artigo, nas listas da base e nas sugestões da abertura de chamado. Em \"Automática\", a cena é escolhida pelo título e pelas palavras-chave"
    . ($illAuto !== '' ? " (hoje: <b>" . $e(\GlpiPlugin\Ajuda\Illustration::SCENES[$illAuto][0]) . "</b>)" : ' (sem cena específica: usa o ícone da categoria)') . ".</div></div></div>";

echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Conteúdo</h3>"
    . ($tpl ? "<div class='alert alert-info py-2 mb-3' style='border-left:4px solid " . $e($tpl['color']) . "'><div><i class='ti " . $e($tpl['icon']) . " me-1'></i>Modelo <b>" . $e($tpl['name']) . '</b> · ' . $e($lay[0]) . ': a leitura segue a cor, o ícone e a capa do modelo.</div></div>' : '')
    . Ui::field($lay[2], "<textarea class='form-control' name='intro' rows='4'>" . $e($v('intro')) . "</textarea>", 'mb-3')
    . "<div data-aj-steps><label class='form-label'>" . $e($lay[3]) . "</label><div data-aj-steps-list>";
$stepTpl = fn (string $t = '', string $b = '') => "<div class='aj-step-ed'><div class='hd'><span class='num'></span><input class='form-control' name='step_title[]' maxlength='255' value='" . $e($t) . "' placeholder='Título do passo (opcional)'>"
    . "<button type='button' class='btn btn-icon btn-ghost-secondary' data-aj-step-up title='Subir'><i class='ti ti-arrow-up'></i></button>"
    . "<button type='button' class='btn btn-icon btn-ghost-secondary' data-aj-step-down title='Descer'><i class='ti ti-arrow-down'></i></button>"
    . "<button type='button' class='btn btn-icon btn-ghost-danger' data-aj-step-del title='Remover passo'><i class='ti ti-trash'></i></button></div>"
    . "<textarea class='form-control' name='step_body[]' rows='3' placeholder='O que fazer neste passo'>" . $e($b) . "</textarea></div>";
foreach ($a['steps'] ?? ($def['steps'] ?? []) as $s) {
    echo $stepTpl((string) $s['title'], (string) $s['body']);
}
if (!($a['steps'] ?? ($def['steps'] ?? []))) {
    echo $stepTpl();
}
echo "</div><template>" . $stepTpl() . "</template><button type='button' class='btn btn-outline-primary btn-sm' data-aj-step-add><i class='ti ti-plus me-1'></i>Adicionar passo</button></div>"
    . Ui::field($lay[4], "<textarea class='form-control' name='outro' rows='3'>" . $e($v('outro')) . "</textarea>", 'mt-3')
    . "</div></div>";

$others = [];
foreach (Db::rows('articles', ['status' => ['published', 'review', 'draft']], ['title ASC']) as $r) {
    if ((int) $r['id'] !== $id) {
        $others[(int) $r['id']] = $r['title'];
    }
}
$rel = $id ? array_map(fn ($r) => (int) $r['related_id'], Db::rows('related', ['articles_id' => $id])) : [];
$relOpts = '';
foreach ($others as $oid => $t) {
    $relOpts .= "<option value='$oid'" . (in_array($oid, $rel, true) ? ' selected' : '') . '>' . $e($t) . '</option>';
}
echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Publicação</h3><div class='row g-3'>"
    . Ui::field('Revalidar até', "<input class='form-control' type='date' name='review_at' value='" . $e($v('review_at')) . "'>", 'col-md-4')
    . "<div class='col-md-4'><label class='form-label'>&nbsp;</label><label class='form-check'><input class='form-check-input' type='checkbox' name='is_pinned' value='1'" . ((int) $v('is_pinned', 0) ? ' checked' : '') . "><span class='form-check-label'>Fixar no topo do portal</span></label></div>"
    . Ui::field('Artigos relacionados', "<select class='form-select' name='related[]' multiple size='5'>$relOpts</select>", 'col-12')
    . "</div><div class='small text-secondary mt-2'>Sem data, a revalidação fica para daqui a " . (int) \GlpiPlugin\Ajuda\Settings::int('review_months') . " meses ao publicar.</div></div></div>";
echo "</fieldset>";

if ($canSave) {
    echo "<div class='d-flex flex-wrap gap-2 mb-4'><button class='btn btn-outline-primary' name='action' value='draft' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar rascunho</button>";
    if (Access::canPublish()) {
        echo "<button class='btn btn-success' name='action' value='publish' type='submit'><i class='ti ti-send me-1'></i>" . ($a && $a['status'] === 'published' ? 'Salvar e publicar nova versão' : 'Publicar') . "</button>";
    } else {
        echo "<button class='btn btn-warning' name='action' value='review' type='submit'><i class='ti ti-eye-check me-1'></i>Enviar para revisão</button>";
    }
    echo "</div>";
}
echo "</form></div>";

// ---------------------------------------------------------------- coluna lateral
echo "<div class='col-xl-4'>";
if ($a) {
    $votes = (int) $a['helpful_yes'] + (int) $a['helpful_no'];
    echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Uso do artigo</h3><div class='aj-kpis aj-kpis-sm'>"
        . Ui::kpi('Leituras', (string) (int) $a['views'], '', '#3b82f6')
        . Ui::kpi('Chamados evitados', (string) (int) $a['deflected'], '', '#22c55e')
        . Ui::kpi('Ajudou', $votes ? round((int) $a['helpful_yes'] / $votes * 100) . '%' : '—', $votes . ' voto(s)', '#f59e0b')
        . "</div><div class='small text-secondary'>Criado por " . $e(Ui::userName((int) $a['created_by'])) . " em " . $e(Ui::date(substr((string) $a['date_creation'], 0, 10)))
        . ($a['source'] === 'ticket' ? " a partir do <a href='" . $e(\GlpiPlugin\Ajuda\Ticketing::url((int) $a['source_id'])) . "'>chamado #" . (int) $a['source_id'] . "</a>" : '')
        . ($a['source'] === 'glpi' ? ' (importado da base do GLPI #' . (int) $a['source_id'] . ')' : '') . ".</div></div></div>";

    echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Ciclo de vida</h3><div class='d-flex flex-wrap gap-2'>";
    $back = Menu::url('/front/editar.php?id=' . $id);
    if (Access::canPublish()) {
        if ($a['status'] === 'published') {
            echo Menu::actionForm('article_revalidate', ['id' => $id, 'back' => $back], "<button class='btn btn-outline-success' type='submit'><i class='ti ti-calendar-check me-1'></i>Revalidar (continua certo)</button>");
            echo Menu::actionForm('article_status', ['id' => $id, 'status' => 'archived', 'back' => $back], "<button class='btn btn-outline-secondary' type='submit'><i class='ti ti-archive me-1'></i>Arquivar</button>", 'd-inline', 'Arquivar? O artigo sai do portal.');
        } elseif ($a['status'] === 'archived') {
            echo Menu::actionForm('article_status', ['id' => $id, 'status' => 'published', 'back' => $back], "<button class='btn btn-outline-success' type='submit'><i class='ti ti-arrow-back-up me-1'></i>Republicar</button>");
        } else {
            echo Menu::actionForm('article_status', ['id' => $id, 'status' => 'published', 'back' => $back], "<button class='btn btn-success' type='submit'><i class='ti ti-send me-1'></i>Publicar como está</button>");
        }
    }
    if ($a['status'] === 'review' && Access::canPublish()) {
        echo Menu::actionForm('article_status', ['id' => $id, 'status' => 'draft', 'back' => $back], "<input type='text' class='form-control form-control-sm mb-1' name='note' placeholder='O que precisa mudar?' required><button class='btn btn-outline-warning btn-sm' type='submit'><i class='ti ti-arrow-back me-1'></i>Devolver ao autor</button>", 'w-100');
    }
    if (Access::canPurge()) {
        echo Menu::actionForm('article_delete', ['id' => $id], "<button class='btn btn-outline-danger' type='submit'><i class='ti ti-trash me-1'></i>Excluir</button>", 'd-inline', 'Excluir definitivamente este artigo, os passos e o histórico de versões? Não dá para desfazer.');
    }
    echo "</div></div></div>";

    $versions = Db::rows('versions', ['articles_id' => $id], ['id DESC'], 20);
    echo "<div class='card mb-3'><div class='card-body'><h3 class='card-title'>Versões publicadas</h3>";
    if (!$versions) {
        echo "<div class='text-secondary small'>Ainda não publicado.</div>";
    }
    foreach ($versions as $ver) {
        echo "<div class='d-flex justify-content-between border-bottom py-1 small'><span><b>v" . (int) $ver['version'] . "</b> · " . $e(Ui::userName((int) $ver['users_id'])) . ($ver['note'] ? ' · ' . $e($ver['note']) : '') . "</span><span class='text-secondary'>" . $e(Ui::date(substr((string) $ver['date_creation'], 0, 10))) . "</span></div>";
    }
    echo "</div></div>";
} else {
    echo "<div class='card'><div class='card-body'><h3 class='card-title'><i class='ti ti-bulb me-1 text-warning'></i>Boas práticas</h3><ul class='small mb-0 ps-3'>"
        . "<li>Título com as palavras do usuário (\"não consigo imprimir\"), não do técnico.</li><li>Um passo = uma ação. Diga onde clicar.</li>"
        . "<li>Palavras-chave com sinônimos e erros comuns de digitação.</li><li>Nas observações, diga quando é hora de abrir chamado.</li></ul></div></div>";
}
echo "</div></div></div>";
Menu::footer();
