<?php

namespace GlpiPlugin\Ajuda;

use Config;

/** Configuração do plugin (tabela glpi_configs, contexto plugin:ajuda). */
class Settings
{
    public const CONTEXT = 'plugin:ajuda';

    public const DEFAULTS = [
        'portal_title'      => 'Como podemos ajudar?',
        'portal_subtitle'   => 'Pesquise na nossa base, navegue pelos assuntos ou converse com o assistente. Se não resolver, abrimos o chamado já com tudo preenchido.',
        'bot_name'          => 'Assistente OAK',
        'hub_title'         => 'Portal OAK',
        'hub_subtitle'      => 'Todos os seus sistemas num só lugar. Escolha um abaixo ou pergunte ao assistente: ele leva você ao lugar certo ou à resposta na base de conhecimento.',
        'apps_kw'           => '',       // palavras-chave dos sistemas editadas na tela de treino (JSON chave => [palavras])
        'train_init'        => '0',      // direito "Treinar o assistente" já distribuído
        'apps_hidden'       => '',       // sistemas escondidos da vitrine (chaves separadas por vírgula)
        'review_months'     => '6',      // prazo padrão de revalidação de um artigo publicado
        'inject_native'     => '1',      // aviso com artigos sugeridos nos formulários nativos de chamado
        'brand_favicon'     => '1',      // ícone da aba do navegador: logo do OAK One no lugar do logo do GLPI
        'entity_nav'        => '1',      // troca de área em menu em camadas no lugar da árvore de entidades do GLPI
        'nudge_on'          => '1',      // assistente oferece ajuda se, depois do login, a pessoa não mexeu em nenhuma área
        'nudge_secs'        => '60',     // quanto tempo (segundos) sem mexer em área até o assistente aparecer
        'env_last'          => '',       // último resumo da Leitura do ambiente (JSON)
        'env_profiles'      => '',       // perfis já vistos pela Leitura do ambiente (ids)
        'env_total'         => '',       // acumulado das leituras (JSON)
        'moods'             => '',       // expressões do assistente (JSON; ver Moods)
        // resposta quando a pergunta não tem nada a ver com a empresa ({nome} = primeiro nome de quem pergunta)
        'offtopic_text'     => "Esse assunto não faz parte do contexto da empresa, {nome}. Procurei na base de conhecimento, nos chamados e no GLPI e não encontrei nada sobre isso.\n\nAqui eu ajudo com os sistemas, as solicitações, os chamados e as dúvidas do seu trabalho. Se for algo do trabalho, me conte com outras palavras: o sistema, a tela ou a mensagem de erro.",
        'assist_plugins'    => 'chamados', // plugins com que o assistente conversa (chaves separadas por vírgula; ver Integrations)
        'forms_auto'        => '1',      // formulário novo do GLPI aparece no Portal sozinho (com o visual da área) ou espera ser configurado
        'suggest_min'       => '55',     // confiança mínima (%) para sugerir outra categoria
        'suggest_gap'       => '20',     // diferença mínima (pontos) entre a sugerida e a escolhida
        'clf_months'        => '24',     // chamados solucionados usados no aprendizado (meses)
        'clf_last'          => '', 'clf_last_result' => '', 'clf_vocab' => '0',
        'ticket_type'       => '0',      // 0 = deduz pela categoria; 1 = incidente; 2 = requisição
        'ai_provider'       => 'none',   // none | anthropic
        'ai_key'            => '',       // criptografada com a chave do GLPI (Claude)
        'ai_key_openai'     => '', 'ai_key_gemini' => '', 'ai_key_grok' => '', 'ai_key_azure' => '', 'ai_key_custom' => '',   // chaves dos outros provedores (criptografadas)
        'ai_model_openai'   => 'gpt-4o-mini', 'ai_model_gemini' => 'gemini-2.5-flash', 'ai_model_grok' => 'grok-3-mini', 'ai_model_custom' => '',
        'ai_endpoint'       => '',       // Azure: https://<recurso>.openai.azure.com · compatível: endereço completo do chat/completions
        'ai_deployment'     => '',       // Azure: nome da implantação do modelo
        'ai_api_version'    => '2024-10-21',   // Azure: versão da API
        'ai_model'          => 'claude-opus-5-5',
        'ai_effort'         => 'low',    // chat: respostas rápidas
        'ai_max_articles'   => '4',
        'ai_last_error'     => '',
        'esc_on'            => '1',
        'landing_mode'      => 'all',      // página inicial após o login: helpdesk | all | custom | off
        'landing_profiles'  => '',         // perfis (ids) do modo custom
        'home_replace'      => '1',        // "Início" do GLPI (central.php e /Helpdesk) abre o portal, para os mesmos perfis
        'innovation_on'     => '1',      // requisição de inovação (ideias para o VMO)
        'innovation_itil'   => '0',
        'innovation_cfg'    => '',       // ideias de melhoria: quem envia, textos, ganhos, prazos, campos (JSON; ver Innovation::DEFAULTS)      // categoria de chamado das inovações (0 = cria "Requisição de inovação" no primeiro uso)
    ];

    public static function init(): void
    {
        $cur = Config::getConfigurationValues(self::CONTEXT);
        $missing = array_diff_key(self::DEFAULTS, $cur);
        if ($missing) {
            Config::setConfigurationValues(self::CONTEXT, $missing);
        }
    }

    private static ?array $cache = null;

    public static function all(): array
    {
        return self::$cache ??= Config::getConfigurationValues(self::CONTEXT) + self::DEFAULTS;
    }

    public static function reset(): void
    {
        self::$cache = null;
    }

    public static function get(string $key, ?string $default = null): string
    {
        $all = self::all();
        return (string) ($all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? ''));
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function set(array $values): void
    {
        Config::setConfigurationValues(self::CONTEXT, $values);
        self::$cache = null;
    }

    /** Chave da API de IA do provedor (Claude usa "ai_key"; os outros "ai_key_<provedor>"), criptografada com a chave do GLPI. */
    public static function aiKey(?string $provider = null): string
    {
        $provider ??= self::get('ai_provider');
        $raw = self::get($provider === 'anthropic' || $provider === 'none' || $provider === '' ? 'ai_key' : 'ai_key_' . $provider);
        if ($raw === '') {
            return '';
        }
        try {
            return (string) (new \GLPIKey())->decrypt($raw);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function setAiKey(string $plain, string $provider = 'anthropic'): void
    {
        self::set([($provider === 'anthropic' ? 'ai_key' : 'ai_key_' . $provider) => $plain === '' ? '' : (new \GLPIKey())->encrypt($plain)]);
    }

    /** IA ligada: provedor escolhido e com chave (o "compatível" pode não ter chave, mas precisa do endereço). */
    public static function aiEnabled(): bool
    {
        $p = self::get('ai_provider');
        if (!isset(Ai::PROVIDERS[$p])) {
            return false;
        }
        if ($p === 'custom') {
            return self::get('ai_endpoint') !== '' && self::get('ai_model_custom') !== '';
        }
        return self::aiKey($p) !== '';
    }
}
