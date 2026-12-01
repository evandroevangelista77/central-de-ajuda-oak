<?php

/**
 * Modelos de artigo (aba da Configuração): o padrão dos artigos novos — perfil (quem vê), tema (cor, ícone, capa)
 * e layout (seções e texto inicial). Os assuntos podem sugerir um modelo.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Illustration;
use GlpiPlugin\Ajuda\Landing;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Template;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
Template::seed();
$e = fn ($v) => Ui::e($v);
$editId = (int) ($_GET['id'] ?? 0);
$isNew = isset($_GET['new']);
$t = $editId ? Template::get($editId) : null;
$used = [];
foreach (Db::rows('articles', ['template_id' => ['>', 0]]) as $r) {
    $used[(int) $r['template_id']] = ($used[(int) $r['template_id']] ?? 0) + 1;
}

Menu::header('Modelos de artigo', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('modelos');
echo Ui::title('Modelos de artigo', 'O padrão dos artigos novos: quem vê (perfil), o tema (cor, ícone e capa) e o layout (as seções e o texto inicial). No "Novo artigo" a pessoa escolhe o modelo, e o assunto já sugere um.',
    Ui::button('Novo modelo', Menu::url('/front/modelos.php?new=1#editor')));

// ---------------------------------------------------------------- lista (cartões)
echo "<div class='aj-tpl-grid'>";
foreach (Template::all() as $id => $m) {
    $lay = Template::layout($m);
    $prof = Template::profileNames((string) $m['profiles']);
    $cats = array_values(array_filter(array_map(fn ($c) => Category::get($c)['name'] ?? '', $m['categories_ids'])));
    echo "<a class='aj-tpl-card" . ((int) $m['is_active'] ? '' : ' off') . ($id === $editId ? ' on' : '') . "' style='--c:" . $e($m['color']) . "' href='" . $e(Menu::url('/front/modelos.php?id=' . $id)) . "#editor'>"
        . "<div class='cv'>" . (Template::cover($m, [], 'sm') ?: "<span class='aj-tpl-ic'><i class='ti " . $e($m['icon']) . "'></i></span>") . '</div>'
        . "<div class='b'><b><i class='ti " . $e($m['icon']) . " me-1'></i>" . $e($m['name']) . '</b>' . ((int) $m['is_active'] ? '' : " <span class='badge bg-secondary-lt'>desligado</span>")
        . "<small><i class='ti " . $e($lay[1]) . " me-1'></i>" . $e($lay[0]) . ' · ' . ($m['audience'] === 'tech' ? 'técnicos' : 'usuário final') . '</small>'
        . '<small>' . ($prof ? 'Perfis: ' . $e(implode(', ', $prof)) : 'Todos os perfis') . '</small>'
        . ($cats ? '<small>Sugerido em: ' . $e(implode(', ', $cats)) . '</small>' : '')
        . '<small>' . (int) ($used[$id] ?? 0) . ' artigo(s)</small></div></a>';
}
echo "<a class='aj-tpl-card add' href='" . $e(Menu::url('/front/modelos.php?new=1')) . "#editor'><span class='aj-tpl-ic'><i class='ti ti-plus'></i></span><div class='b'><b>Novo modelo</b><small>Crie outro padrão de artigo</small></div></a>";
echo '</div>';

// ---------------------------------------------------------------- editor
if ($t || $isNew) {
    $v = $t ?? ['id' => 0, 'name' => '', 'icon' => 'ti-file-text', 'color' => '#3b82f6', 'layout' => 'passos', 'audience' => 'user', 'profiles_ids' => [], 'cover' => 'scene:',
        'intro' => '', 'steps' => [], 'outro' => '', 'categories_ids' => [], 'rank' => 100, 'is_active' => 1];
    $kind = $v['cover'] === 'none' ? 'none' : (str_starts_with((string) $v['cover'], 'scene:') ? 'scene' : 'image');
    $scene = $kind === 'scene' ? substr((string) $v['cover'], 6) : '';
    $prof = '';
    foreach (Landing::profileOptions() as $pid => $pn) {
        $prof .= "<option value='$pid'" . (in_array($pid, $v['profiles_ids'], true) ? ' selected' : '') . '>' . $e($pn) . '</option>';
    }
    $cats = '';
    foreach (Category::options() as $cid => $cn) {
        $cats .= "<option value='$cid'" . (in_array((int) $cid, $v['categories_ids'], true) ? ' selected' : '') . '>' . $e($cn) . '</option>';
    }
    $layOpts = [];
    foreach (Template::LAYOUTS as $k => $l) {
        $layOpts[$k] = $l[0];
    }
    $icons = ['ti-file-text', 'ti-tool', 'ti-alert-triangle', 'ti-speakerphone', 'ti-help-circle', 'ti-book', 'ti-shield-lock', 'ti-key', 'ti-wifi', 'ti-mail', 'ti-printer', 'ti-device-desktop',
        'ti-device-mobile', 'ti-cloud', 'ti-database', 'ti-server', 'ti-users', 'ti-briefcase', 'ti-calendar', 'ti-receipt', 'ti-truck', 'ti-bulb', 'ti-rocket', 'ti-heart'];
    $iconPick = implode('', array_map(fn ($i) => "<label class='aj-tpl-icon'><input type='radio' name='icon' value='$i'" . ($i === $v['icon'] ? ' checked' : '') . "><i class='ti $i'></i></label>", $icons));
    $colors = ['#3b82f6', '#0ea5e9', '#14b8a6', '#22c55e', '#84cc16', '#f59e0b', '#f97316', '#ef4444', '#ec4899', '#a855f7', '#6366f1', '#64748b'];
    $colorPick = implode('', array_map(fn ($c) => "<label class='aj-tpl-color' style='--c:$c'><input type='radio' name='color' value='$c'" . (strtolower($c) === strtolower($v['color']) ? ' checked' : '') . '><span></span></label>', $colors));
    $lay = Template::layout($v);
    echo "<form method='post' enctype='multipart/form-data' action='" . $e(Menu::url('/front/action.php')) . "' class='card mt-3' id='editor'>" . Menu::csrf()
        . "<input type='hidden' name='do' value='template_save'><input type='hidden' name='id' value='" . (int) $v['id'] . "'>"
        . "<div class='card-header'><h3 class='card-title m-0'><i class='ti ti-template me-1'></i>" . ($t ? 'Modelo: ' . $e($t['name']) : 'Novo modelo') . '</h3></div><div class=\'card-body\'><div class=\'row g-3\'>'
        // perfil
        . "<div class='col-12'><div class='aj-tpl-sec'><i class='ti ti-user-shield me-1'></i>Perfil: quem vê os artigos deste modelo</div></div>"
        . Ui::field('Nome do modelo', Ui::input('name', $v['name'], 'text', "maxlength='80' required placeholder='Ex.: Passo a passo da TI'"), 'col-md-4')
        . Ui::field('Público', Ui::select('audience', ['user' => 'Usuário final', 'tech' => 'Técnicos'], $v['audience']), 'col-md-3')
        . Ui::field('Perfis do GLPI que podem ver (nenhum marcado = todos)', "<select class='form-select' name='profiles[]' multiple size='4'>$prof</select>", 'col-md-5')
        // tema
        . "<div class='col-12'><div class='aj-tpl-sec'><i class='ti ti-palette me-1'></i>Tema: cor, ícone e imagem de capa</div></div>"
        . "<div class='col-md-6'><label class='form-label'>Cor</label><div class='aj-tpl-colors'>$colorPick</div></div>"
        . "<div class='col-md-6'><label class='form-label'>Ícone</label><div class='aj-tpl-icons'>$iconPick</div></div>"
        . "<div class='col-md-6'><label class='form-label'>Imagem de capa</label>"
        . "<label class='form-check'><input class='form-check-input' type='radio' name='cover_kind' value='scene'" . ($kind === 'scene' ? ' checked' : '') . "><span class='form-check-label'>Ilustração da Central</span></label>"
        . Ui::select('scene', Illustration::options(), $scene, "style='max-width:320px;margin:0 0 .5rem 1.5rem'")
        . "<label class='form-check'><input class='form-check-input' type='radio' name='cover_kind' value='image'" . ($kind === 'image' ? ' checked' : '') . "><span class='form-check-label'>Imagem própria (PNG, JPG, WEBP ou GIF, até 3 MB)</span></label>"
        . "<input class='form-control form-control-sm ms-4 mb-2' style='max-width:320px' type='file' name='cover' accept='image/png,image/jpeg,image/webp,image/gif'>"
        . "<label class='form-check'><input class='form-check-input' type='radio' name='cover_kind' value='none'" . ($kind === 'none' ? ' checked' : '') . "><span class='form-check-label'>Sem capa</span></label></div>"
        . "<div class='col-md-6'><label class='form-label'>Capa atual</label><div class='aj-tpl-cvprev' style='--c:" . $e($v['color']) . "'>" . (Template::cover($v, ['title' => $v['name']], 'md') ?: "<span class='text-secondary small'>Sem capa</span>") . '</div></div>'
        // layout
        . "<div class='col-12'><div class='aj-tpl-sec'><i class='ti ti-layout me-1'></i>Layout: as seções e o texto que o editor já traz</div></div>"
        . Ui::field('Layout', Ui::select('layout', $layOpts, $v['layout']), 'col-md-4')
        . "<div class='col-md-8 small text-secondary'>" . implode('<br>', array_map(fn ($l) => '<b>' . $e($l[0]) . ':</b> ' . $e($l[6]) . ' Seções: ' . $e($l[2] . ' · ' . $l[3] . ' · ' . $l[4]) . '.', Template::LAYOUTS)) . '</div>'
        . Ui::field('Texto inicial da 1ª seção (' . $e($lay[2]) . ')', "<textarea class='form-control' name='intro' rows='2'>" . $e($v['intro']) . '</textarea>', 'col-md-6')
        . Ui::field('Texto inicial da última seção (' . $e($lay[4]) . ')', "<textarea class='form-control' name='outro' rows='2'>" . $e($v['outro']) . '</textarea>', 'col-md-6')
        . Ui::field('Itens que já vêm prontos em "' . $e($lay[3]) . '" (um por linha)', "<textarea class='form-control' name='steps' rows='3'>" . $e(implode("\n", $v['steps'])) . '</textarea>', 'col-md-6')
        . Ui::field('Sugerido nos assuntos (o artigo novo desses assuntos já vem com este modelo)', "<select class='form-select' name='categories[]' multiple size='5'>$cats</select>", 'col-md-6')
        . Ui::field('Ordem', Ui::input('rank', (string) $v['rank'], 'number', "min='0' max='9999'"), 'col-md-2')
        . "<div class='col-md-4 d-flex align-items-end'><label class='form-check'><input class='form-check-input' type='checkbox' name='is_active' value='1'" . ((int) $v['is_active'] ? ' checked' : '') . "><span class='form-check-label'>Ligado (aparece no Novo artigo)</span></label></div>"
        . "</div></div><div class='card-footer d-flex gap-2'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar modelo</button>"
        . "<a class='btn btn-ghost-secondary' href='" . $e(Menu::url('/front/modelos.php')) . "'>Fechar</a></div></form>";
    if ($t) {
        echo Menu::actionForm('template_delete', ['id' => (int) $t['id']], "<button class='btn btn-outline-danger btn-sm mt-2' type='submit'><i class='ti ti-trash me-1'></i>Excluir modelo</button>", 'd-inline',
            'Excluir o modelo "' . $t['name'] . '"? Os artigos feitos com ele continuam, só sem o modelo.');
    }
}
echo "<div class='card mt-3'><div class='card-body small text-secondary'><b class='text-body'><i class='ti ti-info-circle me-1'></i>Como o modelo é usado.</b> "
    . 'Em Artigos → Novo artigo, escolhe-se o modelo (o do assunto vem sugerido). O editor abre com o público, os perfis, os rótulos das seções e o texto inicial do modelo. '
    . 'Na leitura, o artigo segue a cor, o ícone, a capa e os rótulos do modelo. Os perfis podem ser mudados em cada artigo; quem mantém a base sempre vê todos.</div></div>';
echo '</div>';
Html::footer();
