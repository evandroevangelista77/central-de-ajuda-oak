<?php

namespace GlpiPlugin\Ajuda;

/**
 * Com quais plugins o assistente conversa (Configuração → "O assistente conversa com").
 *
 * Hoje: Chamados (status por número, por cliente/área, pendentes, SLA vencido e "meus chamados").
 * Mais pra frente, outro plugin entra sem mexer na Central, registrando em plugin_init_<nome>():
 *
 *   $PLUGIN_HOOKS['ajuda_assist']['<chave>'] = fn () => [
 *       'key' => '<chave>', 'name' => 'Nome', 'icon' => 'ti-...', 'desc' => 'O que o assistente consegue responder',
 *       'answer' => fn (string $pergunta): ?array => null | [texto, [ações]],   // null = não é com este plugin
 *   ];
 *
 * O administrador liga ou desliga cada um; o que não está ligado o assistente não consulta.
 */
class Integrations
{
    /** Integrações que já vêm na Central. */
    private const BUILTIN = [
        'chamados' => ['name' => 'Chamados', 'icon' => 'ti-ticket', 'color' => '#f59e0b',
            'desc' => 'Status de um chamado pelo número; abertos, pendentes e com SLA vencido por cliente ou área; "meus chamados". Mostra a última atualização, quem atuou e o motivo da pendência. Respeita o que cada pessoa pode ver.'],
    ];

    private static array $context = [];

    /** Contexto da tela de onde veio a pergunta (só números e textos curtos: ex. ['ticket' => 1097, 'screen' => 'ficha']). */
    public static function setContext(array $ctx): void
    {
        $clean = [];
        foreach (array_slice($ctx, 0, 10, true) as $k => $v) {
            if (is_string($k) && preg_match('/^\w{1,30}$/', $k) && (is_int($v) || (is_string($v) && mb_strlen($v) <= 60))) {
                $clean[$k] = is_string($v) && ctype_digit($v) ? (int) $v : $v;
            }
        }
        self::$context = $clean;
    }

    public static function context(): array
    {
        return self::$context;
    }

    /** Chaves ligadas pelo administrador. */
    public static function enabledKeys(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', Settings::get('assist_plugins')))));
    }

    public static function enabled(string $key): bool
    {
        return in_array($key, self::enabledKeys(), true);
    }

    /** Integrações registradas por outros plugins (gancho ajuda_assist). */
    private static function external(): array
    {
        global $PLUGIN_HOOKS;
        $out = [];
        foreach ((array) ($PLUGIN_HOOKS['ajuda_assist'] ?? []) as $plugin => $fn) {
            try {
                $d = is_callable($fn) ? $fn() : $fn;
                if (is_array($d) && !empty($d['key']) && !empty($d['name']) && is_callable($d['answer'] ?? null) && !isset(self::BUILTIN[$d['key']])) {
                    $out[(string) $d['key']] = $d + ['icon' => 'ti-plug', 'color' => '#3b82f6', 'desc' => '', 'plugin' => (string) $plugin];
                }
            } catch (\Throwable $e) {
                // registro quebrado de outro plugin não derruba o assistente
            }
        }
        return $out;
    }

    /**
     * Lista para a configuração: as que funcionam (ligáveis) e os demais sistemas do Portal ("em breve").
     * @return array<string, array{name:string, icon:string, color:string, desc:string, ready:bool, on:bool}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::BUILTIN + self::external() as $k => $d) {
            $out[$k] = ['name' => $d['name'], 'icon' => $d['icon'], 'color' => $d['color'], 'desc' => $d['desc'], 'ready' => true, 'on' => self::enabled($k)];
        }
        foreach (Apps::catalog() as $k => $a) {
            // só plugins ativos (as telas nativas do GLPI e a própria Central ficam de fora)
            $plugin = (string) ($a['plugin'] ?? '');
            if ($plugin === '' || $plugin === 'ajuda' || isset($out[$k]) || isset($out[$plugin]) || !\Plugin::isPluginActive($plugin)) {
                continue;
            }
            $out[$k] = ['name' => (string) $a['name'], 'icon' => (string) $a['icon'], 'color' => (string) $a['color'],
                'desc' => 'Ainda não conversa com o assistente: hoje ele só leva até a tela do sistema.', 'ready' => false, 'on' => false];
        }
        return $out;
    }

    /** Chaves válidas para salvar (só as que já funcionam). */
    public static function readyKeys(): array
    {
        return array_keys(self::BUILTIN + self::external());
    }

    /**
     * Pergunta feita ao assistente: alguma integração ligada responde? @return array{0:string,1:array,2:string}|null texto, ações, chave
     */
    public static function answer(string $question): ?array
    {
        // integrações marcadas 'first' (ex.: orientação de uso da ficha) respondem antes do status por número
        if (($r = self::fromExternal($question, true))) {
            return $r;
        }
        if (self::enabled('chamados') && ($tq = TicketStatus::detect($question))) {
            [$text, $actions] = TicketStatus::answer($tq);
            return [$text, $actions, 'chamados'];
        }
        return self::fromExternal($question, false);
    }

    private static function fromExternal(string $question, bool $first): ?array
    {
        foreach (self::external() as $k => $d) {
            if (!self::enabled($k) || !empty($d['first']) !== $first) {
                continue;
            }
            try {
                $r = ($d['answer'])($question);
                if (is_array($r) && isset($r[0]) && is_string($r[0]) && $r[0] !== '') {
                    return [$r[0], is_array($r[1] ?? null) ? $r[1] : [], $k];
                }
            } catch (\Throwable $e) {
                trigger_error('Central de Ajuda: integração ' . $k . ' falhou: ' . $e->getMessage(), E_USER_WARNING);
            }
        }
        return null;
    }
}
