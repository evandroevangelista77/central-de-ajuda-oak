<?php

/**
 * Regras dos formulários: o lugar que guarda as regras de negócio e a orientação de cada campo dos formulários do GLPI,
 * usadas pelo assistente para guiar o preenchimento. Gera rascunho a partir do próprio GLPI, edita, exporta e importa
 * (para levar as regras da produção para o lab e de volta, sem redigitar).
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\FormRules;
use GlpiPlugin\Ajuda\Forms;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());

// exportar: arquivo JSON com todas as regras
if (isset($_GET['export'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="regras-formularios-' . date('Y-m-d') . '.json"');
    echo FormRules::export();
    return;
}

$e = fn ($v) => Ui::e($v);
$all = Forms::adminList();
$editId = (int) ($_GET['id'] ?? 0);

Menu::header('Regras dos formulários', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('regras');
echo Ui::title('Regras dos formulários', 'Regras de negócio e orientação de cada campo dos formulários do GLPI. O assistente usa este conteúdo para guiar quem está preenchendo, campo a campo.',
    Ui::button('Exportar regras', Menu::url('/front/regras.php?export=1'), 'ti-download', 'btn-outline-secondary')
    . "<button type='button' class='btn btn-outline-secondary' data-bs-toggle='collapse' data-bs-target='#aj-import'><i class='ti ti-upload me-1'></i>Importar regras</button>"
    . Ui::button('Formulários no Portal', Menu::url('/front/formularios.php'), 'ti-palette', 'btn-outline-secondary'));

echo "<div class='collapse mb-3' id='aj-import'><form method='post' enctype='multipart/form-data' action='" . $e(Menu::url('/front/action.php')) . "' class='card'>" . Menu::csrf()
    . "<input type='hidden' name='do' value='formrules_import'><div class='card-body aj-filters'>"
    . Ui::filter('Arquivo exportado (.json) de outro ambiente', "<input type='file' class='form-control' name='file' accept='.json,application/json' required>", 'flex:1 1 320px')
    . "<div><button class='btn btn-primary' type='submit'><i class='ti ti-upload me-1'></i>Importar</button></div>"
    . "<div class='small text-secondary w-100'>As regras são ligadas pelo nome do formulário, da seção e do campo: funcionam em qualquer ambiente com os mesmos formulários. O que vier no arquivo substitui o que existe aqui.</div>"
    . '</div></form></div>';

if (!Forms::enabled()) {
    echo "<div class='alert alert-warning'>Esta versão do GLPI não tem o catálogo de formulários.</div></div>";
    Html::footer();
    return;
}

// contagem por formulário
$counts = [];
foreach (Db::rows('formrules') as $r) {
    $k = $r['form_key'];
    $counts[$k]['total'] = ($counts[$k]['total'] ?? 0) + ($r['question_key'] !== '' ? 1 : 0);
    $counts[$k]['manual'] = ($counts[$k]['manual'] ?? 0) + ($r['source'] === 'manual' ? 1 : 0);
}

// ---------------------------------------------------------------- editor de um formulário
if ($editId && ($st = FormRules::structure($editId))) {
    $stored = FormRules::stored((string) $st['form']['name']);
    $val = fn (string $k, string $f) => (string) ($stored[$k][$f] ?? '');
    $src = fn (string $k) => $stored[$k]['source'] ?? '';
    echo "<div class='card mb-3'><div class='card-body d-flex flex-wrap align-items-center gap-2'>"
        . "<div class='flex-fill'><div class='aj-crumb'>Formulário</div><h3 class='m-0'>" . $e($st['form']['name']) . "</h3>"
        . "<div class='small text-secondary'>" . count($st['fields']) . ' campos · ' . count($st['sections']) . ' partes</div></div>'
        . "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='m-0'>" . Menu::csrf()
        . "<input type='hidden' name='do' value='formrules_draft'><input type='hidden' name='id' value='$editId'>"
        . "<button class='btn btn-outline-primary' type='submit' title='Lê o formulário no GLPI e preenche o que ainda não foi editado à mão'><i class='ti ti-wand me-1'></i>Gerar rascunho do GLPI</button></form>"
        . "<a class='btn btn-outline-secondary' href='" . $e(($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/Form/Render/' . $editId) . "' target='_blank' rel='noopener'><i class='ti ti-external-link me-1'></i>Ver o formulário</a>"
        . '</div></div>';

    echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "'>" . Menu::csrf()
        . "<input type='hidden' name='do' value='formrules_save'><input type='hidden' name='id' value='$editId'>";
    // regras gerais
    echo "<div class='card mb-3 aj-rule-card' style='--c:#6366f1'><div class='card-body'><h4 class='card-title'><i class='ti ti-book-2 me-1'></i>Regras gerais do formulário</h4><div class='row g-3'>"
        . Ui::field('Apresentação (o assistente diz ao abrir o formulário)', "<textarea class='form-control' rows='3' name='rules[||1][guide]'>" . $e($val('||1', 'guide')) . '</textarea>', 'col-md-6')
        . Ui::field('Regras de negócio (aprovação, prazos, quem pode pedir, o que acontece depois)', "<textarea class='form-control' rows='3' name='rules[||1][rule]'>" . $e($val('||1', 'rule')) . '</textarea>', 'col-md-6')
        . "<input type='hidden' name='rules[||1][label]' value='" . $e($st['form']['name']) . "'>"
        . '</div></div></div>';
    // campos, por seção
    $sec = null;
    foreach ($st['fields'] as $qid => $q) {
        if ($sec !== $q['section_name']) {
            if ($sec !== null) {
                echo '</div></div>';
            }
            $sec = $q['section_name'];
            echo "<div class='card mb-3'><div class='card-header'><h4 class='card-title m-0'><i class='ti ti-layout-rows me-1'></i>" . $e(Forms::pretty($sec)) . "</h4></div><div class='list-group list-group-flush'>";
        }
        $k = FormRules::key($q['section_name']) . '|' . FormRules::key((string) $q['name']) . '|' . $q['occurrence'];
        $type = preg_replace('/^.*\\\\QuestionType/', '', (string) $q['type']);
        $badge = $src($k) === 'manual' ? "<span class='badge bg-green-lt'>Editado</span>" : ($src($k) === 'auto' ? "<span class='badge bg-blue-lt'>Rascunho</span>" : "<span class='badge bg-secondary-lt'>Sem orientação</span>");
        echo "<div class='list-group-item aj-rule-row'><div class='d-flex align-items-center gap-2 mb-2'><b>" . $e($q['name']) . '</b>' . ((int) $q['is_mandatory'] ? " <span class='text-danger'>*</span>" : '')
            . " <span class='badge bg-secondary-lt'>" . $e($type) . "</span> $badge</div><div class='row g-2'>"
            . "<input type='hidden' name='rules[" . $e($k) . "][label]' value='" . $e($q['name']) . "'>"
            . "<div class='col-md-5'><label class='form-label small mb-1'>Como preencher</label><textarea class='form-control form-control-sm' rows='2' name='rules[" . $e($k) . "][guide]'>" . $e($val($k, 'guide')) . '</textarea></div>'
            . "<div class='col-md-4'><label class='form-label small mb-1'>Regra de negócio</label><textarea class='form-control form-control-sm' rows='2' name='rules[" . $e($k) . "][rule]'>" . $e($val($k, 'rule')) . '</textarea></div>'
            . "<div class='col-md-3'><label class='form-label small mb-1'>Exemplo</label><input class='form-control form-control-sm' name='rules[" . $e($k) . "][example]' value='" . $e($val($k, 'example')) . "'></div>"
            . '</div></div>';
    }
    if ($sec !== null) {
        echo '</div></div>';
    }
    echo "<div class='aj-rule-save'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar regras</button>"
        . "<a class='btn btn-outline-secondary' href='" . $e(Menu::url('/front/regras.php')) . "'>Voltar à lista</a></div></form>";
}

// ---------------------------------------------------------------- lista de formulários
if (!$editId) {
    echo "<div class='card'><div class='table-responsive'><table class='table table-hover card-table mb-0'><thead><tr><th>Formulário</th><th>Área</th><th class='text-center'>Campos com orientação</th><th class='text-center'>Editados à mão</th><th class='text-end'></th></tr></thead><tbody>";
    $empty = 0;
    foreach ($all as $f) {
        $st = FormRules::structure((int) $f['id']);
        $nf = $st ? count($st['fields']) : 0;
        $c = $counts[FormRules::key($f['name'])] ?? ['total' => 0, 'manual' => 0];
        $empty += $c['total'] ? 0 : 1;
        $pct = $nf ? min(100, (int) round(100 * $c['total'] / $nf)) : 0;
        echo "<tr><td><a class='d-flex align-items-center gap-2 text-reset' href='" . $e(Menu::url('/front/regras.php?id=' . $f['id'])) . "'><span class='aj-fic' style='--c:" . $e($f['color']) . "'><i class='ti " . $e($f['icon']) . "'></i></span><b>" . $e($f['name']) . '</b></a></td>'
            . '<td>' . $e(Forms::area($f['category'])[0]) . '</td>'
            . "<td class='text-center' style='min-width:160px'><div class='d-flex align-items-center gap-2'><div class='progress progress-sm flex-fill'><div class='progress-bar' style='width:$pct%'></div></div><span class='small text-nowrap'>" . $c['total'] . "/$nf</span></div></td>"
            . "<td class='text-center'>" . (int) $c['manual'] . '</td>'
            . "<td class='text-end'><a class='btn btn-sm btn-outline-primary' href='" . $e(Menu::url('/front/regras.php?id=' . $f['id'])) . "'><i class='ti ti-edit me-1'></i>Regras</a></td></tr>";
    }
    echo '</tbody></table></div>';
    if ($empty) {
        echo "<div class='card-footer d-flex align-items-center gap-2'><span class='small text-secondary flex-fill'>$empty " . ($empty === 1 ? 'formulário ainda sem orientação.' : 'formulários ainda sem orientação.') . ' O rascunho lê cada formulário no GLPI (tipo dos campos, obrigatórios, opções, quando cada campo aparece e as regras do chamado).</span>'
            . "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='m-0'>" . Menu::csrf() . "<input type='hidden' name='do' value='formrules_draft_all'>"
            . "<button class='btn btn-primary btn-sm' type='submit'><i class='ti ti-wand me-1'></i>Gerar rascunho de todos</button></form></div>";
    }
    echo '</div>';
}
echo '</div>';
Html::footer();
