<?php

/**
 * Levar para outro ambiente (aba da Configuração): exporta um pacote .json com o que foi montado neste GLPI
 * (assuntos, artigos, visual dos formulários, regras, treino, expressões, ideias, sistemas e ajustes) e importa
 * o pacote de outro GLPI. Tudo é casado pelo nome (veja src/Package.php).
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Package;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);

// exportar: baixa o arquivo (antes de qualquer saída)
if (isset($_GET['export'])) {
    $secs = array_map('strval', (array) ($_GET['s'] ?? []));
    $json = Package::export($secs, !empty($_GET['demo']), (string) ($_GET['only'] ?? ''));
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="central-ajuda-' . (($_GET['only'] ?? '') === 'ensino' ? 'ensino-plugins' : 'pacote') . '-' . date('Y-m-d-His') . '.json"');
    echo $json;
    return;
}

$result = $_SESSION['aj_package_result'] ?? null;
unset($_SESSION['aj_package_result']);
$counts = Package::counts(false);

Menu::header('Levar para outro ambiente', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('transferir');
echo Ui::title('Levar para outro ambiente', 'Exporte daqui o que foi montado (por exemplo, no laboratório) e importe no outro GLPI (por exemplo, na produção). Tudo é casado pelo nome, porque os números internos mudam de um GLPI para outro.');

if ($result) {
    echo "<div class='card mb-3 border-success'><div class='card-body'><h3 class='card-title'><i class='ti ti-circle-check text-success me-1'></i>Resultado da importação</h3>"
        . "<table class='table table-sm mb-0'><thead><tr><th>Parte</th><th class='text-end'>Criados</th><th class='text-end'>Atualizados</th><th class='text-end'>Mantidos</th><th>Avisos</th></tr></thead><tbody>";
    foreach ($result as $k => $r) {
        echo '<tr><td><b>' . $e(Package::SECTIONS[$k][0] ?? $k) . "</b></td><td class='text-end'>{$r['criados']}</td><td class='text-end'>{$r['atualizados']}</td><td class='text-end'>{$r['mantidos']}</td><td class='small'>"
            . ($r['avisos'] ? implode('<br>', array_map($e, array_slice($r['avisos'], 0, 12))) . (count($r['avisos']) > 12 ? '<br>… mais ' . (count($r['avisos']) - 12) : '') : "<span class='text-secondary'>—</span>") . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}

$boxes = function (string $prefix, bool $withCounts) use ($e, $counts): string {
    $h = "<div class='list-group mb-3'>";
    foreach (Package::SECTIONS as $k => [$label, $icon, $desc]) {
        $h .= "<label class='list-group-item d-flex align-items-start gap-2'><input class='form-check-input mt-1' type='checkbox' name='s[]' value='" . $e($k) . "' checked>"
            . "<i class='ti $icon mt-1 text-primary'></i><span class='flex-fill'><b>" . $e($label) . '</b>' . ($withCounts && in_array($k, ['assuntos', 'artigos', 'formularios', 'regras', 'treino', 'expressoes'], true) ? " <span class='badge bg-secondary-lt ms-1'>{$counts[$k]}</span>" : '')
            . "<br><small class='text-secondary'>" . $e($desc) . '</small></span></label>';
    }
    return $h . '</div>';
};

echo "<div class='row g-3'><div class='col-xl-6'>";
// exportar
echo "<form method='get' action='" . $e(Menu::url('/front/transferir.php')) . "' class='card'><input type='hidden' name='export' value='1'><div class='card-body'>"
    . "<h3 class='card-title'><i class='ti ti-download me-1'></i>1. Exportar deste GLPI</h3><div class='small text-secondary mb-2'>Escolha o que levar. O arquivo .json é baixado no seu computador.</div>"
    . $boxes('exp', true)
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='demo' value='1'><span class='form-check-label'>Incluir dados de demonstração <span class='text-secondary'>(assuntos e artigos marcados como [Demo])</span></span></label>"
    . "</div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-download me-1'></i>Baixar pacote</button></div></form>";
// ensino dos plugins
$teach = [];
foreach (\GlpiPlugin\Ajuda\Training::PLUGINS as $pk => [$pn]) {
    if (\GlpiPlugin\Ajuda\Training::knowledge($pk)) {
        $teach[] = $pn . ' (' . count(\GlpiPlugin\Ajuda\Training::articles($pk)) . ' artigos publicados)';
    }
}
echo "<div class='card mt-3'><div class='card-body'><h3 class='card-title'><i class='ti ti-school me-1'></i>Artigos de ensino dos plugins</h3>"
    . "<div class='small text-secondary mb-2'>Guias passo a passo (um por grupo de assuntos, mais a trilha de aprendizado) gerados a partir do que o assistente de cada plugin sabe: " . $e(implode(', ', $teach) ?: 'nenhum plugin com assistente ativo') . ". Gere ou atualize aqui e leve só estes artigos para a produção.</div>"
    . "<div class='d-flex flex-wrap gap-2'><form method='post' action='" . $e(Menu::url('/front/action.php')) . "'>" . Menu::csrf() . "<input type='hidden' name='do' value='training_build'><button class='btn btn-outline-primary' type='submit'><i class='ti ti-refresh me-1'></i>Gerar / atualizar os artigos de ensino</button></form>"
    . "<a class='btn btn-primary' href='" . $e(Menu::url('/front/transferir.php?export=1&only=ensino')) . "'><i class='ti ti-download me-1'></i>Baixar só os artigos de ensino (.json)</a></div></div></div>";
echo "</div><div class='col-xl-6'>";
// importar
echo "<form method='post' enctype='multipart/form-data' action='" . $e(Menu::url('/front/action.php')) . "' class='card'>" . Menu::csrf() . "<input type='hidden' name='do' value='package_import'><div class='card-body'>"
    . "<h3 class='card-title'><i class='ti ti-upload me-1'></i>2. Importar no outro GLPI</h3><div class='small text-secondary mb-2'>Escolha o pacote exportado e o que trazer dele.</div>"
    . "<input class='form-control mb-3' type='file' name='file' accept='.json,application/json' required>"
    . $boxes('imp', false)
    . "<label class='form-label'>O que já existe aqui</label>"
    . "<label class='form-check'><input class='form-check-input' type='radio' name='mode' value='create' checked><span class='form-check-label'><b>Só criar o que falta</b> <span class='text-secondary'>(não mexe no que já existe com o mesmo nome)</span></span></label>"
    . "<label class='form-check'><input class='form-check-input' type='radio' name='mode' value='update'><span class='form-check-label'><b>Criar e atualizar</b> <span class='text-secondary'>(o que tem o mesmo nome fica igual ao do pacote)</span></span></label>"
    . "</div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-upload me-1'></i>Importar</button></div></form>";
echo "<div class='card mt-3'><div class='card-body small text-secondary'><h3 class='card-title text-body'><i class='ti ti-link me-1'></i>Como as coisas são encontradas no destino</h3><ul class='mb-0 ps-3'>"
    . '<li><b>Assunto</b> pelo caminho ("Rede e VPN › VPN e acesso remoto"); a <b>categoria de chamado</b> pelo nome completo no catálogo ITIL.</li>'
    . '<li><b>Artigo</b> pelo título; o <b>responsável</b> pelo login; os <b>relacionados</b> pelo título.</li>'
    . '<li><b>Formulário</b> pelo nome; <b>regras</b> pelo nome do formulário, da seção e do campo.</li>'
    . '<li><b>Perfis</b> (página inicial, ideias) pelo nome.</li>'
    . '<li>O que não existir no destino aparece em <b>Avisos</b> e fica em branco: nada é inventado. Importe os assuntos junto com os artigos.</li>'
    . '<li>A <b>chave da IA</b> nunca vai no arquivo; os <b>indicadores</b>, conversas e leituras não são levados.</li></ul></div></div>';
echo '</div></div></div>';
Html::footer();
