<?php

namespace GlpiPlugin\Ajuda;

use CronTask;

/** Rotinas agendadas (Configurar → Ações automáticas). */
class Jobs
{
    public static function getTable($classname = null)
    {
        return 'glpi_plugin_ajuda_articles';
    }

    public static function cronInfo($name)
    {
        return ['description' => [
            'ajudaclassifier' => 'Central de Ajuda: reaprende a sugestão de categoria com os chamados solucionados',
            'ajudareview' => 'Central de Ajuda: artigos com revalidação vencida ou mal avaliados (escalonamento)',
            'ajudaambiente' => 'Central de Ajuda: lê o ambiente do GLPI (regras dos formulários, perfis novos, base nativa)',
        ][$name] ?? 'Central de Ajuda'];
    }

    public static function cronAjudaclassifier(CronTask $task): int
    {
        $r = Classifier::train();
        $task->addVolume($r['tickets']);
        $task->log($r['text']);
        return 1;
    }

    public static function cronAjudaambiente(CronTask $task): int
    {
        $r = Environment::apply();
        $xp = Experience::finishIdle();   // nota das conversas encerradas por inatividade
        $task->addVolume($r['rules'] + count($r['profiles']) + $r['kb'] + $xp);
        $task->log('Regras: ' . $r['rules'] . ' · perfis: ' . count($r['profiles']) . ' · artigos da base do GLPI: ' . $r['kb'] . ' · conversas avaliadas: ' . $xp);
        return 1;
    }

    public static function cronAjudareview(CronTask $task): int
    {
        $n = Escalation::sync();
        $task->addVolume($n);
        return $n > 0 ? 1 : 0;
    }
}
