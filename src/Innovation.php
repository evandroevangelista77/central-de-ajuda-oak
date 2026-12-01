<?php

namespace GlpiPlugin\Ajuda;

/**
 * Ideia de melhoria (requisição de inovação) para o VMO, sem chamado do GLPI.
 * O usuário descreve a ideia no formulário da Central (ou conversando com o assistente) e ela vai direto para o VMO
 * como pedido de iniciativa (GlpiPlugin\Vmo\Intake): aparece em "Requisições de Iniciativa", grupo "Ideias do Portal",
 * onde o time do VMO registra a iniciativa ou encerra com um motivo. Quem enviou acompanha em "Suas ideias enviadas".
 * Sem o VMO ativo, a opção some do portal e do assistente (não vira chamado).
 */
class Innovation
{
    public const GAINS = [
        'custo' => 'Redução de custo', 'receita' => 'Aumento de receita', 'produtividade' => 'Produtividade / tempo',
        'cliente' => 'Experiência do cliente', 'risco' => 'Risco, segurança ou conformidade', 'outro' => 'Outro',
    ];
    public const HORIZON = ['1m' => 'Até 1 mês', '3m' => 'Até 3 meses', '6m' => 'Até 6 meses', 'sem' => 'Sem prazo definido'];
    public const STATUS = [
        'new'        => ['Recebida pelo VMO', '#3b82f6', 'ti-inbox'],
        'registered' => ['Virou iniciativa', '#22c55e', 'ti-rocket'],
        'declined'   => ['Não seguirá', '#94a3b8', 'ti-circle-x'],
    ];

    /** Configuração padrão (Configuração → Ideias de melhoria; setting "innovation_cfg"). */
    public const DEFAULTS = [
        'who' => 'all', 'profiles' => [], 'offer_none' => 1,
        'banner_title' => 'Tem uma ideia de melhoria?',
        'banner_text' => 'Abra uma requisição de inovação para o VMO: o time avalia, prioriza e acompanha até virar resultado.',
        'page_title' => 'Requisição de inovação',
        'page_text' => 'Tem uma ideia para melhorar um processo, um produto ou o dia a dia? Conte aqui. A ideia vai direto para o VMO, que avalia, prioriza e acompanha até virar resultado.',
        'gains' => ['Redução de custo', 'Aumento de receita', 'Produtividade / tempo', 'Experiência do cliente', 'Risco, segurança ou conformidade', 'Outro'],
        'horizons' => ['Até 1 mês', 'Até 3 meses', 'Até 6 meses', 'Sem prazo definido'],
        'show_benefit' => 1, 'show_area' => 1, 'show_horizon' => 1,
        'after' => ['Sua ideia chega ao time do VMO, em Requisições de Iniciativa.', 'O time avalia: se seguir, ela vira uma iniciativa e passa por captura, avaliação e priorização no comitê.',
            'Se não seguir, o time explica o motivo.', 'Você acompanha a situação aqui, em Suas ideias enviadas.'],
    ];

    public static function cfg(): array
    {
        $d = json_decode((string) Settings::get('innovation_cfg'), true);
        $c = array_replace(self::DEFAULTS, is_array($d) ? array_intersect_key($d, self::DEFAULTS) : []);
        foreach (['gains', 'horizons', 'after'] as $k) {
            $c[$k] = array_values(array_filter(array_map('trim', (array) $c[$k]), 'strlen')) ?: self::DEFAULTS[$k];
        }
        $c['profiles'] = array_values(array_map('intval', (array) $c['profiles']));
        return $c;
    }

    /** Salva a configuração (tela Ideias de melhoria). */
    public static function saveCfg(array $in): void
    {
        $lines = fn (string $k) => array_values(array_filter(array_map(fn ($l) => Db::text($l, 120), preg_split('/\R/', (string) ($in[$k] ?? ''))), 'strlen'));
        $c = [
            'who' => ($in['who'] ?? '') === 'profiles' ? 'profiles' : 'all',
            'profiles' => array_values(array_filter(array_map('intval', (array) ($in['profiles'] ?? [])))),
            'offer_none' => empty($in['offer_none']) ? 0 : 1,
            'banner_title' => Db::text($in['banner_title'] ?? '', 120) ?: self::DEFAULTS['banner_title'],
            'banner_text' => Db::text($in['banner_text'] ?? '', 400),
            'page_title' => Db::text($in['page_title'] ?? '', 120) ?: self::DEFAULTS['page_title'],
            'page_text' => Db::text($in['page_text'] ?? '', 800),
            'gains' => $lines('gains'), 'horizons' => $lines('horizons'), 'after' => $lines('after'),
            'show_benefit' => empty($in['show_benefit']) ? 0 : 1, 'show_area' => empty($in['show_area']) ? 0 : 1, 'show_horizon' => empty($in['show_horizon']) ? 0 : 1,
        ];
        if ($c['who'] === 'profiles' && !$c['profiles']) {
            throw new RuleException('Escolha ao menos um perfil, ou deixe "Todos os usuários".');
        }
        Settings::set(['innovation_cfg' => json_encode($c, JSON_UNESCAPED_UNICODE), 'innovation_on' => empty($in['innovation_on']) ? '0' : '1']);
    }

    /** Chave estável de um item de lista (ganho, prazo). */
    private static function key(string $label): string
    {
        return substr(md5(Text::fold($label)), 0, 8);
    }

    /** Tipos de ganho: chave => rótulo. */
    public static function gains(): array
    {
        $o = [];
        foreach (self::cfg()['gains'] as $g) {
            $o[self::key($g)] = $g;
        }
        return $o;
    }

    /** Prazos: chave => rótulo (o último é o padrão). */
    public static function horizons(): array
    {
        $o = [];
        foreach (self::cfg()['horizons'] as $h) {
            $o[self::key($h)] = $h;
        }
        return $o;
    }

    /** A pessoa logada pode enviar ideias? (todos ou só os perfis escolhidos) */
    public static function allowed(): bool
    {
        $c = self::cfg();
        return $c['who'] !== 'profiles' || in_array((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0), $c['profiles'], true);
    }

    /** O assistente oferece "Enviar sugestão de melhoria" quando não encontra nada? */
    public static function offerOnNone(): bool
    {
        return self::enabled() && !empty(self::cfg()['offer_none']);
    }

    public static function vmoActive(): bool
    {
        return \Plugin::isPluginActive('vmo') && class_exists(\GlpiPlugin\Vmo\Intake::class) && \GlpiPlugin\Vmo\Intake::available();
    }

    /** A ideia de melhoria está disponível? (ligada na configuração e VMO ativo com a entrada de pedidos) */
    public static function enabled(): bool
    {
        return Settings::get('innovation_on') === '1' && self::vmoActive() && self::allowed();
    }

    /** Tela de requisições do VMO (para quem tem acesso a ela). */
    public static function vmoUrl(): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/vmo/front/request.php';
    }

    /** Envia a ideia ao VMO. Devolve o id do pedido no VMO. */
    public static function create(array $in): int
    {
        if (!self::enabled()) {
            throw new RuleException('A ideia de melhoria está indisponível no momento (o VMO não está ativo).');
        }
        $title = Db::text($in['title'] ?? '', 200);
        $problem = Db::text($in['problem'] ?? '', 8000);
        $proposal = Db::text($in['proposal'] ?? '', 8000);
        if (mb_strlen($title) < 5) {
            throw new RuleException('Dê um nome curto para a ideia (pelo menos 5 caracteres).');
        }
        if (mb_strlen($problem) < 15) {
            throw new RuleException('Conte qual problema ou oportunidade a ideia resolve (pelo menos 15 caracteres).');
        }
        if (mb_strlen($proposal) < 15) {
            throw new RuleException('Descreva o que você propõe (pelo menos 15 caracteres).');
        }
        $allG = self::gains();
        $allH = self::horizons();
        $gains = array_values(array_intersect(array_keys($allG), (array) ($in['gains'] ?? [])));
        $horizon = isset($allH[$in['horizon'] ?? '']) ? $in['horizon'] : array_key_last($allH);
        $conv = Assistant::conversation((int) ($in['conversations_id'] ?? 0));
        try {
            $id = \GlpiPlugin\Vmo\Intake::submit([
                'title' => $title, 'problem' => $problem, 'proposal' => $proposal,
                'gains' => array_map(fn ($g) => $allG[$g], $gains), 'benefit' => Db::text($in['benefit'] ?? '', 4000),
                'area' => Db::text($in['area'] ?? '', 200), 'horizon' => $allH[$horizon],
                'transcript' => $conv ? Assistant::transcript((int) $conv['id']) : '', 'source' => 'ajuda', 'source_ref' => $conv ? (int) $conv['id'] : 0,
                'entities_id' => Scope::target((int) ($in['entities_id'] ?? -1)),
            ]);
        } catch (\GlpiPlugin\Vmo\RuleException $e) {
            throw new RuleException($e->getMessage());
        }
        Stats::event('innovation', ['query' => $title, 'conversations_id' => $conv ? (int) $conv['id'] : 0]);
        if ($conv) {
            Db::update('conversations', (int) $conv['id'], ['status' => 'idea', 'date_mod' => Db::now()]);
            Experience::finish((int) $conv['id']);
        }
        return $id;
    }

    /** Ideias já enviadas pelo usuário (últimas), com a situação no VMO. */
    public static function mine(int $limit = 5): array
    {
        if (!self::vmoActive()) {
            return [];
        }
        return \GlpiPlugin\Vmo\Intake::mine((int) \Session::getLoginUserID(), $limit);
    }

    /** Ideias enviadas pela Central num período (painel de indicadores). */
    public static function sent(string $from, string $to, int $limit = 100): array
    {
        global $DB;
        if (!self::vmoActive()) {
            return [];
        }
        return iterator_to_array($DB->request(['FROM' => 'glpi_plugin_vmo_intakes', 'WHERE' => ['source' => 'ajuda', 'date_creation' => ['>=', $from . ' 00:00:00'],
            ['date_creation' => ['<=', $to . ' 23:59:59']]], 'ORDER' => ['id DESC'], 'LIMIT' => $limit]), false);
    }

    /** [rótulo, cor, ícone] da situação. */
    public static function status(string $s): array
    {
        return self::STATUS[$s] ?? [$s, '#94a3b8', 'ti-circle'];
    }
}
