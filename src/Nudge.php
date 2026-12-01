<?php

namespace GlpiPlugin\Ajuda;

/**
 * "Precisa de ajuda?" depois do login: se a pessoa entrou e, no tempo configurado (padrão 1 minuto), não mexeu em nenhuma área
 * (não abriu a troca de área nem trocou de entidade), o assistente aparece uma única vez nesta sessão
 * oferecendo ajuda para localizar as partes do sistema.
 * O estado fica na sessão do GLPI; o navegador consulta ajax/nudge.php (public/js/entidades.js).
 */
class Nudge
{
    public const WAIT = 60;     // padrão (segundos após o login); ajustável em Configuração (nudge_secs)
    private const KEY = 'plugin_ajuda_nudge';

    /** Login de verdade (tela de login ou SSO): começa a contar. Sessão de API, cron ou troca de perfil não conta. */
    public static function start(): void
    {
        if (Settings::get('nudge_on') !== '1') {
            return;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (!str_contains($uri, '/front/login.php') && empty($_SERVER['REMOTE_USER'])) {
            return;
        }
        $_SESSION[self::KEY] = ['t' => time(), 'ent' => null, 'done' => false];
    }

    /**
     * Situação do aviso. $touched = a pessoa abriu a troca de área (conta como "mexeu").
     * @return array{show:bool, wait?:int}
     */
    public static function check(bool $touched = false): array
    {
        $s = $_SESSION[self::KEY] ?? null;
        if (!is_array($s) || !empty($s['done']) || Settings::get('nudge_on') !== '1') {
            return ['show' => false];
        }
        $ent = (int) ($_SESSION['glpiactive_entity'] ?? 0) . ':' . (int) ($_SESSION['glpiactive_entity_recursive'] ?? 0);
        if ($s['ent'] === null) {
            $s['ent'] = $ent;
        }
        if ($touched || $s['ent'] !== $ent) {
            $s['done'] = true;
            $_SESSION[self::KEY] = $s;
            return ['show' => false];
        }
        $wait = self::seconds() - (time() - (int) $s['t']);
        if ($wait > 0) {
            $_SESSION[self::KEY] = $s;
            return ['show' => false, 'wait' => $wait];
        }
        $s['done'] = true;    // aparece uma vez só
        $_SESSION[self::KEY] = $s;
        return ['show' => true];
    }

    /** Tempo configurado, entre 15 s e 10 min. */
    public static function seconds(): int
    {
        return Db::int(Settings::get('nudge_secs'), 15, 600, self::WAIT);
    }

    /** Para os testes. */
    public static function reset(?int $startedAt = null): void
    {
        if ($startedAt === null) {
            unset($_SESSION[self::KEY]);
            return;
        }
        $_SESSION[self::KEY] = ['t' => $startedAt, 'ent' => null, 'done' => false];
    }
}
