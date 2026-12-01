<?php

namespace GlpiPlugin\Ajuda;

use Session;

/**
 * Direitos da Central de Ajuda.
 *
 *  - Qualquer usuário logado (inclusive da interface simplificada): usa o portal, lê artigos para o usuário final,
 *    conversa com o assistente e abre chamado.
 *  - Direito "plugin_ajuda" (Perfis → Central de Ajuda):
 *      READ: vê os artigos técnicos e a aba no chamado;
 *      CREATE / UPDATE / PURGE: escreve e mantém artigos (rascunho e revisão);
 *      PUBLISH (1024): publica, arquiva e aprova revisões;
 *      CONFIGURE (2048): categorias, sinônimos, importação, IA e configuração;
 *      REPORTS (4096): painel de indicadores e relatório PDF;
 *      TRAIN (8192): treinar o assistente (destino das perguntas, sinônimos e palavras-chave dos sistemas).
 */
class Access extends Base
{
    public const PUBLISH = 1024;
    public const CONFIGURE = 2048;
    public const REPORTS = 4096;
    public const TRAIN = 8192;

    public static function getTypeName($nb = 0)
    {
        return 'Central de Ajuda';
    }

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_ajuda_articles';
    }

    public static function logged(): bool
    {
        return (int) Session::getLoginUserID() > 0;
    }

    public static function isHelpdesk(): bool
    {
        return Session::getCurrentInterface() === 'helpdesk';
    }

    private static function has(int $bit): bool
    {
        return self::logged() && !self::isHelpdesk() && (bool) Session::haveRight(self::$rightname, $bit);
    }

    public static function canView(): bool
    {
        return self::has(READ);
    }

    public static function canCreate(): bool
    {
        return self::has(CREATE);
    }

    public static function canUpdate(): bool
    {
        return self::has(UPDATE);
    }

    public static function canPurge(): bool
    {
        return self::has(PURGE);
    }

    public static function canWrite(): bool
    {
        return self::canCreate() || self::canUpdate();
    }

    public static function canPublish(): bool
    {
        return self::has(self::PUBLISH);
    }

    public static function canConfigure(): bool
    {
        return self::has(self::CONFIGURE);
    }

    public static function canReports(): bool
    {
        return self::has(self::REPORTS);
    }

    public static function canTrain(): bool
    {
        return self::has(self::TRAIN);
    }

    /** Pode ler artigos de público "técnico". */
    public static function canSeeTech(): bool
    {
        return self::canView();
    }

    /** Pode ver o artigo (publicado para o seu público, ou qualquer estado para quem edita). */
    public static function canRead(array $a): bool
    {
        if (!self::logged()) {
            return false;
        }
        if ($a['status'] !== 'published') {
            return self::canWrite() || self::canPublish();
        }
        if ($a['audience'] === 'tech' && !self::canSeeTech()) {
            return false;
        }
        // perfis do GLPI escolhidos no artigo ('' = todos); quem mantém a base vê todos
        $profiles = Template::ids((string) ($a['profiles'] ?? ''));
        return !$profiles || self::canWrite() || self::canPublish() || in_array((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0), $profiles, true);
    }

    /** Exige a condição ou responde 403. */
    public static function require(bool $cond): void
    {
        if (!$cond) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
    }
}
