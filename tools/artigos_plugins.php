<?php
/**
 * Gera (ou atualiza) os artigos de ensino do CRM, do Customer 360 e da Central de Chamados na base da Central de Ajuda
 * (categorias "Usando o CRM", "Usando o Customer 360" e "Usando a Central de Chamados"; um guia por grupo e a trilha de aprendizado).
 * Idempotente. Depois, leve só estes artigos para a produção: Central de Ajuda → Levar para outro ambiente → "Baixar só os artigos de ensino".
 *   sudo -u www-data env GLPI_ROOT=/var/www/glpi php plugins/ajuda/tools/artigos_plugins.php [crm customer360 chamados gestaoeventos]
 */
require __DIR__ . '/cli.php';

$only = array_slice($argv, 1);
foreach (GlpiPlugin\Ajuda\Training::build($only) as $plugin => $r) {
    echo str_pad($plugin, 12) . " categoria {$r['categoria']} · {$r['artigos']} guias · trilha #{$r['trilha']}\n";
}
