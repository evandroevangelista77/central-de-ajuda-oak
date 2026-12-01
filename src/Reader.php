<?php

namespace GlpiPlugin\Ajuda;

use Glpi\DBAL\QueryExpression;

/**
 * Leitor genérico de plugins: liga o assistente a QUALQUER plugin ativo sem escrever código.
 *
 * Em Configuração → "O assistente conversa com", cada plugin ativo que não traz assistente próprio aparece como
 * "Leitura automática": ao ligar, o assistente passa a ler o plugin como ele está agora (tabelas glpi_plugin_<chave>_*) e a responder
 * o que existe de fato: quantos registros, por situação, os mais recentes, quais estão em tal situação, o registro de um nome citado,
 * onde fica cada tela e como usar (artigos da base). As telas do plugin ganham o botão "Dúvida sobre <plugin>?" sozinhas (public/js/auto.js + ajax/auto.php).
 *
 * Regras de segurança: só lê quem tem o direito do plugin (o mesmo do Portal); aplica a restrição de entidades quando a tabela
 * tem entities_id; nunca mostra colunas sensíveis (senha, token, chave, segredo...); valores em dinheiro só para quem pode editar o plugin.
 * Plugins com assistente próprio (CRM, Customer 360, Chamados) não usam o leitor: eles sabem mais sobre o próprio domínio.
 */
class Reader
{
    public const PREFIX = 'auto_';
    private const SKIP_TABLE = '/_(config|configs|settings|logs?|history|cache|sessions?|tokens?|keys?|queue|locks?|migrations?|snaps?|snapshots?|stats?|links?|notifications?|outbox|raci|relations?)$|audit|outbox/';
    /** Nomes de tabela comuns em inglês → português (para a pergunta "quantos projetos?" achar `projects`). */
    private const PT = ['initiatives' => 'iniciativas', 'initiative' => 'iniciativa', 'projects' => 'projetos', 'project' => 'projeto', 'risks' => 'riscos', 'tasks' => 'tarefas', 'contracts' => 'contratos', 'accounts' => 'contas',
        'events' => 'eventos', 'requests' => 'solicitações', 'items' => 'itens', 'records' => 'registros', 'minutes' => 'atas', 'documents' => 'documentos', 'approvals' => 'aprovações', 'budgets' => 'orçamentos',
        'suppliers' => 'fornecedores', 'customers' => 'clientes', 'employees' => 'colaboradores', 'vacations' => 'férias', 'trips' => 'viagens', 'tickets' => 'chamados', 'surveys' => 'pesquisas', 'responses' => 'respostas',
        'devices' => 'equipamentos', 'assets' => 'ativos', 'skus' => 'SKUs', 'renewals' => 'renovações', 'phases' => 'fases', 'stages' => 'etapas', 'alerts' => 'alertas', 'notices' => 'avisos', 'rules' => 'regras',
        'meetings' => 'reuniões', 'milestones' => 'marcos', 'deliverables' => 'entregas', 'timesheets' => 'apontamentos', 'entries' => 'lançamentos', 'cycles' => 'ciclos', 'leads' => 'leads', 'campaigns' => 'campanhas',
        'demands' => 'demandas', 'guests' => 'convidados', 'quotes' => 'cotações', 'orders' => 'pedidos', 'invoices' => 'faturas', 'readings' => 'leituras', 'measurements' => 'medições', 'indicators' => 'indicadores', 'costs' => 'custos', 'connections' => 'conexões', 'benefits' => 'benefícios', 'decisions' => 'decisões', 'committee' => 'comitê', 'catalogs' => 'catálogos', 'comments' => 'comentários', 'attachments' => 'anexos'];
    private const SENSITIVE = '/pass|secret|token|apikey|api_key|hash|cookie|session|salt|credential|private|signature|webhook/i';
    private const LABELS = ['name', 'title', 'subject', 'number', 'code', 'company', 'customer', 'summary', 'description', 'text', 'label'];
    private const STATUS = ['status', 'stage', 'state', 'situation', 'phase', 'kind', 'type', 'priority'];
    private const DATES = ['date_creation', 'created_at', 'date', 'date_mod', 'date_begin', 'event_date'];
    private const MONEY = ['value', 'value_annual', 'amount', 'total', 'price', 'atr', 'valor'];

    private static array $cache = [];

    /** Plugins ativos que o leitor pode atender (sem assistente próprio e com ao menos uma tabela). */
    public static function candidates(): array
    {
        global $PLUGIN_HOOKS, $DB;
        $own = [];
        foreach ((array) ($PLUGIN_HOOKS['ajuda_assist'] ?? []) as $plugin => $_) {
            $own[(string) $plugin] = true;
        }
        $out = [];
        foreach (Apps::catalog() as $a) {
            $p = (string) ($a['plugin'] ?? '');
            if ($p === '' || $p === 'ajuda' || isset($own[$p]) || isset($out[$p]) || !\Plugin::isPluginActive($p) || !self::tables($p)) {
                continue;
            }
            $out[$p] = $a;
        }
        return $out;
    }

    /** Dados do cartão de integração para o plugin (usado por Integrations::external()). */
    public static function registration(string $plugin, array $app): array
    {
        $name = (string) ($app['name'] ?? ucfirst($plugin));
        return [
            'key' => self::PREFIX . $plugin, 'subject' => $plugin, 'subject_name' => $name, 'name' => $name . ' (leitura automática)',
            'icon' => (string) ($app['icon'] ?? 'ti-plug'), 'color' => (string) ($app['color'] ?? '#3b82f6'), 'plugin' => $plugin, 'auto' => true,
            'desc' => 'Lê o ' . $name . ' como ele está agora (registros, situações, mais recentes) e responde o que existe de fato, mostra onde fica cada tela e ensina a usar. '
                . 'As telas do plugin ganham o botão de dúvidas sozinhas. Só lê quem tem o direito do plugin; dados sensíveis ficam de fora.',
            'answer' => fn (string $q, bool $strict = false): ?array => self::answer($plugin, $q, $strict),
            'claims' => fn (string $q): bool => self::claims($plugin, $q),
            'snapshot' => fn (): ?array => self::snapshot($plugin),
            'pulse' => fn (): string => self::pulse($plugin),
            'examples' => fn (): array => self::examples($plugin),
        ];
    }

    // ------------------------------------------------------------------ leitura do ambiente

    /** O usuário pode ler este plugin? (mesmo direito do cartão no Portal) */
    private static function allowed(string $plugin): bool
    {
        $a = Apps::catalog();
        foreach ($a as $app) {
            if (($app['plugin'] ?? null) === $plugin) {
                return empty($app['right']) || Apps::allowed((array) $app['right']);
            }
        }
        return false;
    }

    /** Tabelas do plugin com colunas úteis. @return array<string,array> */
    public static function tables(string $plugin): array
    {
        global $DB;
        if (isset(self::$cache['t'][$plugin])) {
            return self::$cache['t'][$plugin];
        }
        $out = [];
        try {
            foreach ($DB->listTables('glpi_plugin_' . $plugin . '_%') as $row) {
                $t = (string) $row['TABLE_NAME'];
                if (preg_match(self::SKIP_TABLE, $t)) {
                    continue;
                }
                $cols = array_keys($DB->listFields($t));
                $pick = fn (array $cands) => current(array_filter($cands, fn ($c) => in_array($c, $cols, true))) ?: '';
                $label = $pick(self::LABELS);
                if ($label === '') {
                    continue;   // sem coluna de nome/título não há o que mostrar ao usuário
                }
                $out[$t] = ['table' => $t, 'cols' => $cols, 'label' => $label, 'status' => $pick(self::STATUS), 'date' => $pick(self::DATES), 'money' => $pick(self::MONEY),
                    'human' => self::human($plugin, $t)];
            }
            // tabela "principal": as outras apontam para ela (coluna plugin_<chave>_<tabela>_id)
            foreach ($out as $t => $info) {
                $suffix = (string) preg_replace('/^glpi_plugin_' . preg_quote($plugin, '/') . '_/', '', $t);
                $sing = str_ends_with($suffix, 'ies') ? substr($suffix, 0, -3) . 'y' : rtrim($suffix, 's');
                $keys = ['plugin_' . $plugin . '_' . $suffix . '_id', $suffix . '_id', $sing . '_id', 'plugin_' . $plugin . '_' . $sing . '_id'];
                $out[$t]['refs'] = count(array_filter($out, fn ($o) => $o['table'] !== $t && array_intersect($keys, $o['cols'])));
            }
        } catch (\Throwable $e) {
            $out = [];
        }
        return self::$cache['t'][$plugin] = $out;
    }

    /** "glpi_plugin_vmo_iniciativas" → "iniciativas" (ou o nome da classe em português, quando existe). */
    private static function human(string $plugin, string $table): string
    {
        $class = function_exists('getItemTypeForTable') ? getItemTypeForTable($table) : '';
        if ($class && class_exists($class) && method_exists($class, 'getTypeName') && is_subclass_of($class, \CommonDBTM::class)) {
            try {
                $n = (string) $class::getTypeName(\Session::getPluralNumber());
                if ($n !== '' && !str_contains($n, 'glpi_')) {
                    return $n;
                }
            } catch (\Throwable $e) {
            }
        }
        $h = str_replace('_', ' ', (string) preg_replace('/^glpi_plugin_' . preg_quote($plugin, '/') . '_/', '', $table));
        return implode(' ', array_map(fn ($w) => self::PT[$w] ?? $w, explode(' ', $h)));
    }

    /** Importância da tabela para o retrato: nome, situação e dinheiro valem mais; muitas linhas também. */
    private static function weight(array $t, int $n): float
    {
        return 3 + ($t['status'] !== '' ? 2 : 0) + ($t['money'] !== '' ? 1 : 0) + min(3.0, log10(max(1, $n))) + min(5, 2 * (int) ($t['refs'] ?? 0));
    }

    private static function where(array $t): array
    {
        return in_array('entities_id', $t['cols'], true) ? getEntitiesRestrictCriteria($t['table']) : [];
    }

    private static function wherePlus(array $t, array $extra = []): array
    {
        $w = self::where($t);
        if (in_array('is_deleted', $t['cols'], true)) {
            $w['is_deleted'] = 0;
        }
        return $w + $extra;
    }

    private static function count(array $t, array $extra = []): int
    {
        return (int) countElementsInTable($t['table'], self::wherePlus($t, $extra));
    }

    private static function showMoney(string $plugin): bool
    {
        foreach (Apps::catalog() as $app) {
            if (($app['plugin'] ?? null) === $plugin && !empty($app['right'])) {
                foreach ((array) $app['right'] as $r) {
                    if (\Session::haveRight((string) $r, UPDATE)) {
                        return true;
                    }
                }
            }
        }
        return (bool) \Session::haveRight('config', UPDATE);
    }

    /** Situações da tabela: [valor => quantidade]. */
    private static function breakdown(array $t, int $limit = 8): array
    {
        global $DB;
        if ($t['status'] === '') {
            return [];
        }
        $out = [];
        $col = $t['status'];
        foreach ($DB->request(['SELECT' => [$col, new QueryExpression('COUNT(*) AS `n`')], 'FROM' => $t['table'], 'WHERE' => self::wherePlus($t), 'GROUPBY' => [$col], 'ORDER' => ['n DESC'], 'LIMIT' => $limit + 1]) as $r) {
            $out[(string) $r[$col]] = (int) $r['n'];
        }
        return count($out) > $limit ? [] : $out;   // coluna com valores demais não é "situação"
    }

    private static function newer(array $t, int $days = 7): int
    {
        return $t['date'] === '' ? 0 : self::count($t, [[$t['date'] => ['>=', date('Y-m-d 00:00:00', strtotime("-$days days"))]]]);
    }

    private static function latest(array $t, int $n = 5, array $extra = []): array
    {
        global $DB;
        $order = $t['date'] !== '' ? [$t['date'] . ' DESC', 'id DESC'] : ['id DESC'];
        return iterator_to_array($DB->request(['FROM' => $t['table'], 'WHERE' => self::wherePlus($t, $extra), 'ORDER' => $order, 'LIMIT' => $n]), false);
    }

    private static function rowLabel(array $t, array $r): string
    {
        $l = $t['label'] !== '' ? trim((string) preg_replace('/^\[Demo\]\s*/u', '', (string) ($r[$t['label']] ?? ''))) : '';
        return $l !== '' ? mb_substr($l, 0, 70) : ('#' . ($r['id'] ?? '?'));
    }

    private static function line(array $t, array $r, bool $money): string
    {
        $bits = [self::rowLabel($t, $r)];
        if ($t['status'] !== '' && ($r[$t['status']] ?? '') !== '') {
            $bits[] = (string) $r[$t['status']];
        }
        if ($money && $t['money'] !== '' && (float) ($r[$t['money']] ?? 0) > 0) {
            $bits[] = 'R$ ' . number_format((float) $r[$t['money']], 2, ',', '.');
        }
        if ($t['date'] !== '' && !empty($r[$t['date']]) && !str_starts_with((string) $r[$t['date']], '0000')) {
            $bits[] = date('d/m/Y', strtotime((string) $r[$t['date']]));
        }
        return implode(' · ', $bits);
    }

    // ------------------------------------------------------------------ respostas

    /** O que existe agora no plugin (sem respostas vazias: só as tabelas com registros). @return array{0:string,1:array,2:array}|null */
    public static function snapshot(string $plugin): ?array
    {
        if (!self::allowed($plugin)) {
            return null;
        }
        $money = self::showMoney($plugin);
        $rows = [];
        foreach (self::tables($plugin) as $t) {
            $n = self::count($t);
            if ($n > 0) {
                $rows[] = [$t, $n];
            }
        }
        $app = self::app($plugin);
        if (!$rows) {
            return ['O ' . ($app['name'] ?? $plugin) . ' ainda não tem registros: nada foi cadastrado até agora. Comece por uma das telas abaixo.', self::shortcuts($plugin), []];
        }
        usort($rows, fn ($a, $b) => self::weight($b[0], $b[1]) <=> self::weight($a[0], $a[1]));
        $text = 'Agora no ' . ($app['name'] ?? $plugin) . ":\n";
        $actions = [];
        foreach (array_slice($rows, 0, 6) as [$t, $n]) {
            $b = self::breakdown($t, 6);
            $new = self::newer($t);
            $text .= "\n• " . ucfirst($t['human']) . ': ' . $n . ' registro(s)' . ($new ? ', ' . $new . ' novo(s) nos últimos 7 dias' : '');
            if ($b) {
                $text .= "\n    por situação: " . implode(', ', array_map(fn ($k, $v) => ($k === '' ? '(vazio)' : $k) . ' ' . $v, array_keys($b), $b));
            }
            if ($money && $t['money'] !== '') {
                $sum = self::sum($t);
                if ($sum > 0) {
                    $text .= "\n    soma de " . $t['money'] . ': R$ ' . number_format($sum, 2, ',', '.');
                }
            }
            foreach (self::latest($t, 3) as $r) {
                $text .= "\n    - " . self::line($t, $r, $money);
            }
        }
        if (count($rows) > 6) {
            $text .= "\n\n… e mais " . (count($rows) - 6) . ' tabela(s) com registros.';
        }
        return [$text, self::shortcuts($plugin), []];
    }

    private static function sum(array $t): float
    {
        global $DB;
        $r = $DB->request(['SELECT' => [new QueryExpression('SUM(`' . $t['money'] . '`) AS `s`')], 'FROM' => $t['table'], 'WHERE' => self::wherePlus($t)])->current();
        return (float) ($r['s'] ?? 0);
    }

    /** Uma linha com o momento do plugin, para a saudação. */
    public static function pulse(string $plugin): string
    {
        if (!self::allowed($plugin)) {
            return '';
        }
        $best = null;
        foreach (self::tables($plugin) as $t) {
            $n = self::count($t);
            if ($n > 0 && (!$best || self::weight($t, $n) > self::weight($best[0], $best[1]))) {
                $best = [$t, $n];
            }
        }
        if (!$best) {
            return 'ainda sem registros';
        }
        [$t, $n] = $best;
        $new = self::newer($t);
        $b = self::breakdown($t, 4);
        return $n . ' ' . $t['human'] . ($new ? ' (' . $new . ' novo(s) na semana)' : '') . ($b ? ' · ' . implode(', ', array_map(fn ($k, $v) => "$v " . ($k === '' ? 'sem situação' : $k), array_keys($b), $b)) : '');
    }

    public static function app(string $plugin): array
    {
        foreach (Apps::catalog() as $a) {
            if (($a['plugin'] ?? null) === $plugin) {
                return $a;
            }
        }
        return [];
    }

    /** Botões das telas do plugin. */
    private static function shortcuts(string $plugin): array
    {
        $app = self::app($plugin);
        $out = [];
        if (!empty($app['url'])) {
            $out[] = ['kind' => 'app', 'label' => 'Abrir ' . ($app['name'] ?? $plugin), 'icon' => (string) ($app['icon'] ?? 'ti-apps'), 'url' => (string) $app['url']];
        }
        foreach (array_slice((array) ($app['shortcuts'] ?? []), 0, 4) as $s) {
            if (!empty($s['label']) && !empty($s['url'])) {
                $out[] = ['kind' => 'app', 'label' => (string) $s['label'], 'icon' => 'ti-arrow-right', 'url' => (string) $s['url']];
            }
        }
        return $out;
    }

    public static function examples(string $plugin): array
    {
        $chips = [['label' => 'O que está acontecendo', 'icon' => 'ti-activity', 'ask' => 'O que está acontecendo agora?']];
        $with = [];
        foreach (self::tables($plugin) as $t) {
            if (($n = self::count($t)) > 0) {
                $with[] = [$t, self::weight($t, $n)];
            }
        }
        usort($with, fn ($a, $b) => $b[1] <=> $a[1]);
        foreach (array_map(fn ($x) => $x[0], array_slice($with, 0, 3)) as $t) {
            $chips[] = ['label' => 'Quantos ' . $t['human'], 'icon' => 'ti-list-numbers', 'ask' => 'Quantos ' . $t['human'] . ' existem?'];
            $chips[] = ['label' => 'Últimos ' . $t['human'], 'icon' => 'ti-clock', 'ask' => 'Quais os últimos ' . $t['human'] . '?'];
        }
        $chips[] = ['label' => 'Como usar', 'icon' => 'ti-help-circle', 'ask' => 'Como eu uso este plugin?'];
        $chips[] = ['label' => 'Onde fica cada tela', 'icon' => 'ti-compass', 'ask' => 'Onde fica cada tela?'];
        return [['title' => 'Agora neste plugin', 'icon' => 'ti-activity', 'chips' => array_slice($chips, 0, 8)]];
    }

    // ------------------------------------------------------------------ perguntas

    private static function fold(string $s): string
    {
        return Text::fold($s);
    }

    private static function words(string $s): array
    {
        $stop = ['quais', 'quantos', 'quantas', 'qual', 'quem', 'como', 'onde', 'esta', 'estao', 'tem', 'existem', 'existe', 'para', 'sobre', 'agora', 'todos', 'todas', 'ultimos', 'ultimas', 'recentes', 'mostre', 'lista', 'listar'];
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', self::fold($s)) ?: [] as $w) {
            if (strlen($w) >= 4 && !in_array($w, $stop, true)) {
                $out[] = $w;
            }
        }
        return array_values(array_unique($out));
    }

    private static function same(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $n = min(strlen($a), strlen($b));
        $c = 0;
        while ($c < $n && $a[$c] === $b[$c]) {
            $c++;
        }
        return $c >= 5 || ($c >= 4 && $n <= 6);
    }

    public static function claims(string $plugin, string $q): bool
    {
        $app = self::app($plugin);
        $f = self::fold($q);
        foreach (array_merge([(string) ($app['name'] ?? $plugin)], (array) ($app['keywords'] ?? [])) as $k) {
            $k = self::fold((string) $k);
            if (strlen($k) >= 4 && preg_match('/\b' . preg_quote($k, '/') . '\b/', $f)) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0:string,1:array,2?:array}|null */
    public static function answer(string $plugin, string $q, bool $strict = false): ?array
    {
        if (!self::allowed($plugin)) {
            return $strict ? ['Seu perfil não tem acesso a este plugin, por isso não consigo consultar nem explicar.', []] : null;
        }
        $f = self::fold($q);
        $app = self::app($plugin);
        if (!$strict && !self::claims($plugin, $q)) {
            return null;
        }
        $tables = array_filter(self::tables($plugin), fn ($t) => true);
        $money = self::showMoney($plugin);
        $qw = self::words($q);

        // onde fica / como acesso
        if (preg_match('/\b(onde (fica|ficam|acho|encontro|vejo|abro)|como (acesso|abro|chego)|atalhos?|telas?|menu)\b/', $f) && !preg_match('/\b(quantos|quantas|quais)\b/', $f)) {
            $sc = self::shortcuts($plugin);
            $text = ($app['name'] ?? $plugin) . ': ' . ($app['desc'] ?? '') . "\n\nTelas: " . (count($sc) > 1 ? implode(', ', array_map(fn ($s) => $s['label'], $sc)) : 'use o botão abaixo (menu lateral do GLPI).');
            return [$text, $sc];
        }
        // como usar / para que serve (a base de conhecimento do plugin)
        if (preg_match('/\b(como (eu )?(uso|usar|utilizo|funciona|manuseio)|para que serve|o que e|manual|tutorial|passo a passo)\b/', $f)) {
            $name = (string) ($app['name'] ?? $plugin);
            $actions = [];
            $found = [];
            try {
                foreach (Search::query($name . ' ' . $q, 4) as $r) {
                    if ((float) $r['coverage'] >= 0.34 && count($found) < 3) {
                        $found[] = $r;
                        $actions[] = ['kind' => 'app', 'label' => mb_substr((string) $r['title'], 0, 40), 'icon' => 'ti-book', 'url' => Menu::url('/front/artigo.php?id=' . (int) $r['id'])];
                    }
                }
            } catch (\Throwable $e) {
            }
            $text = $name . ': ' . ((string) ($app['desc'] ?? '') !== '' ? $app['desc'] : 'veja as telas pelo menu lateral.')
                . ($found ? "\n\nArtigos da base que ensinam a usar:\n" . implode("\n", array_map(fn ($r) => '• ' . $r['title'], $found)) : "\n\nAinda não há artigo na base sobre este plugin: peça ao administrador para criar um em Central de Ajuda → Artigos (ou use o botão abaixo para abrir o plugin).");
            return [$text, array_merge($actions, self::shortcuts($plugin))];
        }
        // panorama
        if (preg_match('/\b(resumo|panorama|visao geral|situacao|como esta tudo|o que (esta )?acontecendo)\b/', $f)) {
            return self::snapshot($plugin);
        }
        // 1) registro de um nome citado
        $hit = self::findRecord($plugin, $qw);
        if ($hit) {
            return $hit;
        }
        // 2) tabela citada (quantos / últimos / por situação)
        foreach ($tables as $t) {
            $hw = self::words($t['human']);
            $match = false;
            foreach ($qw as $w) {
                foreach ($hw as $h) {
                    if (self::same($w, $h)) {
                        $match = true;
                    }
                }
            }
            if (!$match) {
                continue;
            }
            $n = self::count($t);
            if ($n === 0) {
                return ['Ainda não há ' . $t['human'] . ' cadastrados(as) no ' . ($app['name'] ?? $plugin) . '.', self::shortcuts($plugin)];
            }
            // situação citada?
            $b = self::breakdown($t, 12);
            foreach ($b as $val => $cnt) {
                if ($val !== '' && preg_match('/\b' . preg_quote(self::fold((string) $val), '/') . '\b/', $f)) {
                    $rows = self::latest($t, 8, [$t['status'] => $val]);
                    return [ucfirst($t['human']) . ' com situação "' . $val . '": ' . $cnt . " de $n.\n\n" . implode("\n", array_map(fn ($r) => '• ' . self::line($t, $r, $money), $rows)), self::shortcuts($plugin)];
                }
            }
            $rows = self::latest($t, 6);
            $text = ucfirst($t['human']) . ': ' . $n . ' registro(s)' . (($new = self::newer($t)) ? ', ' . $new . ' novo(s) nos últimos 7 dias' : '') . ".\n";
            if ($b) {
                $text .= 'Por situação: ' . implode(', ', array_map(fn ($k, $v) => ($k === '' ? '(vazio)' : $k) . ' ' . $v, array_keys($b), $b)) . ".\n";
            }
            if ($money && $t['money'] !== '' && ($s = self::sum($t)) > 0) {
                $text .= 'Soma de ' . $t['money'] . ': R$ ' . number_format($s, 2, ',', '.') . ".\n";
            }
            $text .= "\nMais recentes:\n" . implode("\n", array_map(fn ($r) => '• ' . self::line($t, $r, $money), $rows));
            return [$text, self::shortcuts($plugin)];
        }
        return null;
    }

    /** Registro cujo nome aparece na pergunta (entre as tabelas do plugin): mostra os campos preenchidos. */
    private static function findRecord(string $plugin, array $words): ?array
    {
        global $DB;
        if (!$words) {
            return null;
        }
        $money = self::showMoney($plugin);
        usort($words, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach (self::tables($plugin) as $t) {
            if ($t['label'] === '') {
                continue;
            }
            foreach (array_slice($words, 0, 4) as $w) {
                if (strlen($w) < 5) {
                    continue;
                }
                $rows = iterator_to_array($DB->request(['FROM' => $t['table'], 'WHERE' => self::wherePlus($t, [$t['label'] => ['LIKE', '%' . $w . '%']]), 'LIMIT' => 3]), false);
                if (!$rows) {
                    continue;
                }
                $text = '';
                foreach ($rows as $r) {
                    $text .= '• ' . ucfirst($t['human']) . ' ' . self::rowLabel($t, $r) . ":\n";
                    $n = 0;
                    foreach ($r as $col => $val) {
                        if ($n >= 9 || $col === 'id' || $col === $t['label'] || preg_match(self::SENSITIVE, (string) $col) || $val === null || $val === '' || $val === '0' || str_starts_with((string) $val, '0000')) {
                            continue;
                        }
                        if (!$money && in_array($col, self::MONEY, true)) {
                            continue;
                        }
                        $text .= '    ' . str_replace('_', ' ', (string) $col) . ': ' . mb_substr(trim(strip_tags((string) $val)), 0, 90) . "\n";
                        $n++;
                    }
                }
                return [rtrim($text), self::shortcuts($plugin)];
            }
        }
        return null;
    }
}
