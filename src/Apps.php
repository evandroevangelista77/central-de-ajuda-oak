<?php

namespace GlpiPlugin\Ajuda;

/**
 * Catálogo dos sistemas (plugins) da OAK no GLPI: a vitrine do portal e o roteamento do assistente
 * ("onde eu faço isso?"). Cada pessoa vê só os plugins ativos a que tem acesso, pelo direito de cada um.
 *
 * Um plugin pode se registrar (ou corrigir o próprio cartão) sem depender da Central:
 *   $PLUGIN_HOOKS['ajuda_apps']['<chave>'] = fn () => [[ 'key' => '<chave>', 'name' => ..., 'desc' => ..., 'url' => '/plugins/<chave>/front/x.php',
 *       'icon' => 'ti-...', 'color' => '#hex', 'group' => 'operacao', 'right' => 'plugin_<chave>', 'keywords' => [...], 'shortcuts' => [['label' => ..., 'url' => ..., 'keywords' => [...]]] ]];
 */
class Apps
{
    public const GROUPS = [
        'atendimento' => 'Atendimento e conhecimento',
        'operacao'    => 'Operação e TI',
        'projetos'    => 'Projetos, demandas e inovação',
        'clientes'    => 'Clientes e comercial',
        'gestao'      => 'Pessoas, finanças e indicadores',
    ];

    /** Ícone, cor e frase de cada área (cabeçalho dos painéis do portal). */
    public const GROUP_META = [
        'atendimento' => ['icon' => 'ti-headset', 'color' => '#0ea5e9', 'desc' => 'Suporte, chamados e respostas rápidas'],
        'operacao'    => ['icon' => 'ti-server-cog', 'color' => '#14b8a6', 'desc' => 'Infraestrutura, segurança e operação'],
        'projetos'    => ['icon' => 'ti-target-arrow', 'color' => '#8b5cf6', 'desc' => 'Portfólio, demandas, eventos e valor'],
        'clientes'    => ['icon' => 'ti-briefcase', 'color' => '#10b981', 'desc' => 'Relacionamento, vendas e satisfação'],
        'gestao'      => ['icon' => 'ti-chart-pie', 'color' => '#f59e0b', 'desc' => 'Pessoas, horas, finanças e metas'],
    ];

    /** Catálogo dos plugins já criados. 'plugin' = chave no GLPI (null = sempre presente); 'right' = direito(s), qualquer um com leitura libera. */
    private const CATALOG = [
        ['key' => 'kb', 'plugin' => null, 'group' => 'atendimento', 'name' => 'Base de conhecimento', 'icon' => 'ti-books', 'color' => '#3b82f6', 'helpdesk' => true,
            'url' => '/plugins/ajuda/front/portal.php', 'desc' => 'Artigos e passo a passo para resolver as dúvidas do dia a dia sem abrir chamado.',
            'keywords' => ['base de conhecimento', 'tutorial', 'manual', 'passo a passo']],
        ['key' => 'tickets', 'plugin' => null, 'group' => 'atendimento', 'name' => 'Chamados', 'icon' => 'ti-ticket', 'color' => '#0ea5e9', 'helpdesk' => true,
            'url' => '/front/ticket.php', 'desc' => 'Abra um chamado guiado ou acompanhe os que você já abriu.',
            'keywords' => ['meus chamados', 'acompanhar chamado', 'status do chamado', 'chamado aberto', 'ver chamado'],
            'shortcuts' => [['label' => 'Abrir chamado guiado', 'url' => '/plugins/ajuda/front/abrir.php', 'keywords' => ['abrir chamado', 'novo chamado', 'criar chamado', 'registrar chamado', 'solicitar chamado', 'abrir ticket']]]],
        ['key' => 'glpi', 'plugin' => null, 'group' => 'atendimento', 'name' => 'Painel do GLPI', 'icon' => 'ti-layout-dashboard', 'color' => '#64748b', 'central' => true,
            'url' => '/front/central.php?nativo=1', 'desc' => 'Dashboard e visões nativas do GLPI (pessoal, grupo e global).',
            'keywords' => ['painel do glpi', 'dashboard do glpi', 'visao pessoal', 'visao global']],
        ['key' => 'avisos', 'plugin' => 'avisos', 'group' => 'atendimento', 'name' => 'Avisos', 'icon' => 'ti-speakerphone', 'color' => '#f59e0b',
            'url' => '/plugins/avisos/front/avisos.php', 'desc' => 'Comunicados e avisos da empresa para você.',
            'keywords' => ['aviso', 'comunicado', 'meus avisos', 'informativo']],

        ['key' => 'datacenter360', 'plugin' => 'datacenter360', 'group' => 'operacao', 'name' => 'NOC 360', 'icon' => 'ti-server-2', 'color' => '#06b6d4', 'right' => 'plugin_datacenter360',
            'url' => '/plugins/datacenter360/front/painel.php', 'desc' => 'Monitoramento do datacenter e da rede em tempo real: alertas, disponibilidade e topologia.',
            'keywords' => ['noc', 'monitoramento', 'zabbix', 'alerta do zabbix', 'datacenter', 'disponibilidade', 'topologia', 'link caiu'],
            'shortcuts' => [['label' => 'Topologia', 'url' => '/plugins/datacenter360/front/topologia.php', 'keywords' => ['topologia', 'mapa da rede']]]],
        ['key' => 'sistemasinternos', 'plugin' => 'sistemasinternos', 'group' => 'operacao', 'name' => 'Sistemas Internos 360', 'icon' => 'ti-shield-check', 'color' => '#8b5cf6',
            'right' => 'plugin_sistemasinternos_painel', 'url' => '/plugins/sistemasinternos/front/painel.php', 'desc' => 'Saúde, segurança e vulnerabilidades dos sistemas internos (Wazuh).',
            'keywords' => ['sistemas internos', 'vulnerabilidade', 'wazuh', 'seguranca da informacao', 'conformidade'],
            'shortcuts' => [['label' => 'Vulnerabilidades', 'url' => '/plugins/sistemasinternos/front/vulnerabilidades.php', 'keywords' => ['vulnerabilidade', 'cve']]]],
        ['key' => 'operacional360', 'plugin' => 'operacional360', 'group' => 'operacao', 'name' => 'Operacional 360', 'icon' => 'ti-chart-dots-3', 'color' => '#14b8a6', 'right' => 'plugin_operacional360',
            'url' => '/plugins/operacional360/front/painel.php', 'desc' => 'Indicadores do atendimento: SLA, backlog, produtividade e KPIs da operação.',
            'keywords' => ['sla', 'backlog', 'produtividade', 'operacional', 'fila de atendimento', 'kpi da operacao']],
        ['key' => 'escalations', 'plugin' => 'escalations', 'group' => 'operacao', 'name' => 'Escalations', 'icon' => 'ti-alarm', 'color' => '#ef4444', 'right' => 'plugin_escalations',
            'url' => '/plugins/escalations/front/painel.php', 'desc' => 'Escalonamento de prazos e riscos críticos pela hierarquia, com regras e níveis.',
            'keywords' => ['escalonamento', 'escalar', 'escalonar', 'prazo vencido', 'risco critico', 'hierarquia']],
        ['key' => 'controleequipamentos', 'plugin' => 'controleequipamentos', 'group' => 'operacao', 'name' => 'Controle de Equipamentos', 'icon' => 'ti-device-laptop', 'color' => '#64748b',
            'right' => 'plugin_controleequipamentos', 'url' => '/plugins/controleequipamentos/front/painel.php', 'desc' => 'Entrega e devolução de notebooks, celulares e outros equipamentos.',
            'keywords' => ['entrega de equipamento', 'devolucao', 'devolver notebook', 'termo de responsabilidade', 'emprestimo de equipamento', 'controle de equipamento'],
            'shortcuts' => [['label' => 'Registrar entrega', 'url' => '/plugins/controleequipamentos/front/entrega.form.php', 'keywords' => ['entrega de equipamento', 'entregar notebook']],
                ['label' => 'Registrar devolução', 'url' => '/plugins/controleequipamentos/front/devolucao.form.php', 'keywords' => ['devolucao', 'devolver notebook', 'devolver equipamento']]]],

        ['key' => 'pmo', 'plugin' => 'pmo', 'group' => 'projetos', 'name' => 'PMO', 'icon' => 'ti-briefcase', 'color' => '#2563eb', 'right' => 'plugin_pmo',
            'url' => '/plugins/pmo/front/portfolio.php', 'desc' => 'Portfólio de projetos, cronogramas, riscos, horas e relatórios executivos.',
            'keywords' => ['projeto', 'portfolio', 'cronograma', 'risco do projeto', 'status report', 'pmo', 'gerente de projeto'],
            'shortcuts' => [['label' => 'Meu trabalho', 'url' => '/plugins/pmo/front/mywork.php', 'keywords' => ['minhas tarefas', 'meu trabalho', 'tarefa do projeto']]]],
        ['key' => 'vmo', 'plugin' => 'vmo', 'group' => 'projetos', 'name' => 'VMO', 'icon' => 'ti-rocket', 'color' => '#a855f7', 'right' => 'plugin_vmo',
            'url' => '/plugins/vmo/front/dashboard.php', 'desc' => 'Iniciativas de valor: captura, priorização no comitê, benefícios e roadmap.',
            'keywords' => ['iniciativa', 'beneficio', 'roadmap', 'comite', 'priorizacao', 'vmo', 'captura de valor'],
            'shortcuts' => [['label' => 'Iniciativas', 'url' => '/plugins/vmo/front/initiatives.php', 'keywords' => ['iniciativa', 'minhas iniciativas']],
                ['label' => 'Requisições de iniciativa', 'url' => '/plugins/vmo/front/request.php', 'keywords' => ['requisicao de iniciativa', 'requisicoes de inovacao']]]],
        ['key' => 'marketing', 'plugin' => 'marketing', 'group' => 'projetos', 'name' => 'Gestão de Demandas', 'icon' => 'ti-layout-kanban', 'color' => '#ec4899', 'right' => 'plugin_marketing',
            'url' => '/plugins/marketing/front/dashboard.php', 'desc' => 'Demandas de marketing e das áreas: kanban, prazos, aprovações e entregas.',
            'keywords' => ['demanda', 'marketing', 'campanha', 'peca', 'arte', 'briefing', 'kanban', 'aprovar demanda', 'material grafico'],
            'shortcuts' => [['label' => 'Demandas', 'url' => '/plugins/marketing/front/demands.php', 'keywords' => ['demanda', 'minhas demandas', 'aprovar demanda']],
                ['label' => 'Kanban', 'url' => '/plugins/marketing/front/kanban.php', 'keywords' => ['kanban']]]],
        ['key' => 'gestaoeventos', 'plugin' => 'gestaoeventos', 'group' => 'projetos', 'name' => 'Gestão de Eventos', 'icon' => 'ti-calendar-event', 'color' => '#f97316', 'right' => 'plugin_gestaoeventos',
            'url' => '/plugins/gestaoeventos/front/painel.php', 'desc' => 'Planejamento e execução de eventos: logística, compras, viagens e checklists.',
            'keywords' => ['evento', 'logistica', 'viagem', 'feira', 'convencao', 'checklist do evento'],
            'shortcuts' => [['label' => 'Calendário de eventos', 'url' => '/plugins/gestaoeventos/front/calendario.php', 'keywords' => ['calendario de eventos', 'agenda de eventos']]]],

        ['key' => 'crm', 'plugin' => 'crm', 'group' => 'clientes', 'name' => 'CRM', 'icon' => 'ti-message-2', 'color' => '#10b981', 'right' => 'plugin_crm_conversas',
            'url' => '/plugins/crm/front/dashboard.php', 'desc' => 'Leads, oportunidades, funil de vendas e conversas com clientes.',
            'keywords' => ['lead', 'oportunidade', 'funil', 'venda', 'proposta comercial', 'prospeccao', 'negociacao', 'crm'],
            'shortcuts' => [['label' => 'Funil de vendas', 'url' => '/plugins/crm/front/funil.php', 'keywords' => ['funil', 'pipeline de vendas']],
                ['label' => 'Leads', 'url' => '/plugins/crm/front/leads.php', 'keywords' => ['lead', 'leads']]]],
        ['key' => 'customer360', 'plugin' => 'customer360', 'group' => 'clientes', 'name' => 'Customer 360', 'icon' => 'ti-building-community', 'color' => '#0891b2', 'right' => 'plugin_customer360',
            'url' => '/plugins/customer360/front/painel.php', 'desc' => 'Contas e contratos dos clientes, Health Score e renovações.',
            'keywords' => ['conta do cliente', 'ficha do cliente', 'carteira de clientes', 'contrato', 'renovacao', 'health score', 'churn', 'customer'],
            'shortcuts' => [['label' => 'Contratos', 'url' => '/plugins/customer360/front/contratos.php', 'keywords' => ['contrato', 'contratos']],
                ['label' => 'Renovações', 'url' => '/plugins/customer360/front/renovacoes.php', 'keywords' => ['renovacao', 'renovar contrato']]]],
        ['key' => 'skus', 'plugin' => 'skus', 'group' => 'clientes', 'name' => 'Catálogo de SKUs', 'icon' => 'ti-barcode', 'color' => '#84cc16', 'right' => 'plugin_skus',
            'url' => '/plugins/skus/front/catalogo.php', 'desc' => 'Produtos e serviços (SKUs) com descrição e preço.',
            'keywords' => ['sku', 'catalogo de produto', 'tabela de preco', 'preco do produto']],
        ['key' => 'satisfacao', 'plugin' => 'satisfacao', 'group' => 'clientes', 'name' => 'Pesquisa de Satisfação', 'icon' => 'ti-mood-happy', 'color' => '#eab308', 'right' => 'plugin_satisfacao',
            'url' => '/plugins/satisfacao/front/painel.php', 'desc' => 'Pesquisas de satisfação, CSAT, NPS e eNPS.',
            'keywords' => ['satisfacao', 'pesquisa de satisfacao', 'csat', 'nps', 'enps']],

        ['key' => 'rh', 'plugin' => 'rh', 'group' => 'gestao', 'name' => 'RH', 'icon' => 'ti-users', 'color' => '#f43f5e', 'right' => ['plugin_rh_ferias', 'plugin_rh_recrutamento'],
            'url' => '/plugins/rh/front/dashboard.php', 'desc' => 'Vagas, recrutamento, admissões e férias.',
            'keywords' => ['ferias', 'vaga', 'recrutamento', 'candidato', 'admissao', 'contratacao', 'rh'],
            'shortcuts' => [['label' => 'Férias', 'url' => '/plugins/rh/front/feria.php', 'keywords' => ['ferias', 'pedir ferias', 'solicitar ferias']],
                ['label' => 'Vagas', 'url' => '/plugins/rh/front/vaga.php', 'keywords' => ['vaga', 'abrir vaga', 'recrutamento']]]],
        ['key' => 'oaktracking', 'plugin' => 'oaktracking', 'group' => 'gestao', 'name' => 'OAK Tracking', 'icon' => 'ti-clock-hour-4', 'color' => '#f59e0b', 'right' => 'plugin_oaktracking',
            'url' => '/plugins/oaktracking/front/mytime.php', 'desc' => 'Apontamento de horas e rateio por centro de custo.',
            'keywords' => ['apontar hora', 'horas trabalhadas', 'apontamento', 'timesheet', 'rateio', 'centro de custo', 'banco de hora']],
        ['key' => 'ciclo', 'plugin' => 'ciclo', 'group' => 'gestao', 'name' => 'Ciclo Financeiro', 'icon' => 'ti-recycle', 'color' => '#22c55e', 'right' => 'plugin_ciclo',
            'url' => '/plugins/ciclo/front/painel.php', 'desc' => 'Ciclos financeiros por etapa, com documentos e acompanhamento.',
            'keywords' => ['ciclo financeiro', 'financeiro', 'faturamento', 'nota fiscal', 'cobranca']],
        ['key' => 'medicaoeletronica', 'plugin' => 'medicaoeletronica', 'group' => 'gestao', 'name' => 'Medição Eletrônica', 'icon' => 'ti-file-check', 'color' => '#0284c7', 'right' => 'plugin_medicaoeletronica',
            'url' => '/plugins/medicaoeletronica/front/dashboard.php', 'desc' => 'Medições de serviços, orçamentos, parceiros e fluxo de aprovação.',
            'keywords' => ['medicao', 'orcamento', 'parceiro', 'boletim de medicao']],
        ['key' => 'indicadores', 'plugin' => 'indicadores', 'group' => 'gestao', 'name' => 'Indicadores', 'icon' => 'ti-target', 'color' => '#6366f1', 'right' => 'plugin_indicadores',
            'url' => '/plugins/indicadores/front/painel.php', 'desc' => 'Metas e KPIs por área, lançamentos e auditorias.',
            'keywords' => ['indicador', 'meta', 'kpi', 'auditoria', 'lancamento de resultado']],
    ];

    private static ?array $cache = null;

    /** Todos os sistemas do catálogo (com os registrados por outros plugins), sem filtrar acesso. */
    public static function catalog(): array
    {
        global $PLUGIN_HOOKS;
        $all = [];
        foreach (self::CATALOG as $a) {
            $all[$a['key']] = $a;
        }
        foreach ((array) ($PLUGIN_HOOKS['ajuda_apps'] ?? []) as $plugin => $fn) {
            try {
                $list = is_callable($fn) ? $fn() : $fn;
                foreach ((array) $list as $a) {
                    if (is_array($a) && !empty($a['key']) && !empty($a['name']) && !empty($a['url'])) {
                        $a['plugin'] ??= (string) $plugin;
                        $all[(string) $a['key']] = array_merge($all[(string) $a['key']] ?? [], $a);
                    }
                }
            } catch (\Throwable $e) {
                // um plugin com registro quebrado não derruba o portal
            }
        }
        // palavras-chave editadas na tela "Treinar o assistente" substituem as do catálogo
        $kw = json_decode((string) Settings::get('apps_kw'), true);
        foreach (is_array($kw) ? $kw : [] as $k => $words) {
            if (isset($all[$k]) && is_array($words)) {
                $all[$k]['keywords_default'] = $all[$k]['keywords'] ?? [];
                $all[$k]['keywords'] = array_values(array_filter(array_map('strval', $words)));
            }
        }
        foreach ($all as $k => &$a) {
            $a += ['group' => 'gestao', 'icon' => 'ti-apps', 'color' => '#3b82f6', 'desc' => '', 'keywords' => [], 'shortcuts' => [], 'right' => null, 'helpdesk' => false, 'central' => false];
            if (!isset(self::GROUPS[$a['group']])) {
                $a['group'] = 'gestao';
            }
        }
        unset($a);
        return $all;
    }

    /** Chaves escondidas pelo administrador. */
    public static function hidden(): array
    {
        return array_values(array_filter(explode(',', Settings::get('apps_hidden'))));
    }

    /** Sistemas que o usuário atual pode abrir, na ordem do catálogo. */
    public static function visible(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $helpdesk = Access::isHelpdesk();
        $hidden = array_flip(self::hidden());
        $out = [];
        foreach (self::catalog() as $k => $a) {
            if (isset($hidden[$k])) {
                continue;
            }
            if ($a['plugin'] !== null && !\Plugin::isPluginActive((string) $a['plugin'])) {
                continue;
            }
            if ($helpdesk ? !$a['helpdesk'] : false) {
                continue;
            }
            if ($a['central'] && $helpdesk) {
                continue;
            }
            if ($a['right'] && !self::allowed((array) $a['right'])) {
                continue;
            }
            $out[$k] = $a;
        }
        return self::$cache = $out;
    }

    /** O perfil ativo tem leitura em algum destes direitos? (lê do banco quando a sessão ainda não carregou o direito) */
    public static function allowed(array $rights): bool
    {
        global $DB;
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        foreach ($rights as $r) {
            if (isset($_SESSION['glpiactiveprofile'][$r])) {
                if ((int) $_SESSION['glpiactiveprofile'][$r] > 0) {
                    return true;
                }
                continue;
            }
            $row = $profile ? $DB->request(['SELECT' => 'rights', 'FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $profile, 'name' => $r], 'LIMIT' => 1])->current() : null;
            if ($row && (int) $row['rights'] > 0) {
                return true;
            }
        }
        return false;
    }

    public static function url(string $path): string
    {
        global $CFG_GLPI;
        return preg_match('#^https?://#', $path) ? $path : $CFG_GLPI['root_doc'] . $path;
    }

    /** Verbos conjugados → infinitivo (o usuário escreve "abro", "vejo", "aprovo"; as palavras-chave usam "abrir", "ver", "aprovar"). */
    private const VERBS = [
        'abro' => 'abrir', 'abre' => 'abrir', 'abra' => 'abrir', 'abrimo' => 'abrir', 'abrem' => 'abrir',
        'vejo' => 'ver', 'veja' => 'ver', 've' => 'ver', 'visualizo' => 'ver', 'visualizar' => 'ver', 'consulto' => 'ver', 'consultar' => 'ver',
        'aprovo' => 'aprovar', 'aprova' => 'aprovar', 'aprove' => 'aprovar',
        'aponto' => 'apontar', 'aponta' => 'apontar', 'aponte' => 'apontar', 'lanco' => 'apontar', 'lancar' => 'apontar',
        'crio' => 'criar', 'crie' => 'criar', 'cria' => 'criar', 'cadastro' => 'criar', 'cadastrar' => 'criar',
        'solicito' => 'solicitar', 'solicita' => 'solicitar', 'solicite' => 'solicitar', 'peco' => 'pedir', 'pede' => 'pedir',
        'acompanho' => 'acompanhar', 'acompanha' => 'acompanhar', 'registro' => 'registrar', 'registra' => 'registrar',
        'devolvo' => 'devolver', 'entrego' => 'entregar', 'renovo' => 'renovar',
    ];

    /** Termos normalizados (mesma normalização da busca, com os verbos no infinitivo). */
    public static function norm(string $text): array
    {
        return array_values(array_unique(array_map(fn ($t) => self::VERBS[$t] ?? $t, Text::uniq($text))));
    }

    /** Termos de uma palavra-chave. */
    private static function kwTerms(string $kw): array
    {
        static $memo = [];
        return $memo[$kw] ??= self::norm($kw);
    }

    /**
     * Sistemas que combinam com o texto (o "onde eu faço isso?" do assistente e da busca).
     * Uma palavra-chave conta quando todos os termos dela aparecem no texto; frases valem mais que palavras soltas.
     *
     * @return array<int, array{app:array, score:int, shortcut:?array}>
     */
    public static function match(string $text, int $limit = 3): array
    {
        $terms = array_flip(self::norm($text));
        if (!$terms) {
            return [];
        }
        $hit = function (array $keywords) use ($terms): int {
            $s = 0;
            foreach ($keywords as $kw) {
                $t = self::kwTerms($kw);
                if ($t && !array_diff($t, array_keys($terms))) {
                    $s += 2 * count($t);
                }
            }
            return $s;
        };
        $out = [];
        foreach (self::visible() as $a) {
            $score = $hit($a['keywords']) + $hit([$a['name']]);
            $best = null;
            $bestScore = 0;
            foreach ($a['shortcuts'] as $sc) {
                $ss = $hit((array) ($sc['keywords'] ?? [])) + $hit([$sc['label']]);
                if ($ss > $bestScore) {
                    $best = $sc;
                    $bestScore = $ss;
                }
            }
            $score += $bestScore;
            if ($score >= 2) {
                $out[] = ['app' => $a, 'score' => $score, 'shortcut' => $best];
            }
        }
        usort($out, fn ($x, $y) => $y['score'] <=> $x['score']);
        return array_slice($out, 0, $limit);
    }

    /** Versão curta para JSON (busca ao vivo). */
    public static function brief(array $m): array
    {
        $a = $m['app'];
        $sc = $m['shortcut'] ?? null;
        return ['key' => $a['key'], 'name' => $a['name'], 'desc' => $a['desc'], 'icon' => $a['icon'], 'color' => $a['color'],
            'url' => self::url($sc['url'] ?? $a['url']), 'label' => $sc ? $a['name'] . ' › ' . $sc['label'] : $a['name']];
    }

    /** O usuário quer saber o que pode acessar? ("quais sistemas", "o que posso acessar") */
    public static function isCatalogQuestion(string $text): bool
    {
        return (bool) preg_match('/\b(quais (sao )?(os )?(sistemas|plugins|ferramentas|modulos|aplicativos)|o que (eu )?(posso|consigo) acessar|lista de sistemas|onde fica cada|meus sistemas)\b/u', Text::fold($text));
    }
}
