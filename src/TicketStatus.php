<?php

namespace GlpiPlugin\Ajuda;

/**
 * Status de chamados pelo assistente: por número ("status do chamado 1097", "#52052"), por cliente/área
 * ("chamados abertos da Cliente A", "pendentes do Cliente B", "SLA vencido da Cliente C") ou "meus chamados".
 *
 * Sempre com as permissões do GLPI: só entra chamado que a pessoa logada pode ver (Ticket::can READ, nas entidades
 * ativas dela). Mostra status, última atualização, quem atuou por último, técnicos/grupos, pendência (motivo da
 * Central de Chamados ou do moreticket, se houver) e o prazo do SLA (vencido ou não).
 */
class TicketStatus
{
    private const CLOSED = [\CommonITILObject::SOLVED, \CommonITILObject::CLOSED];

    /**
     * A pergunta é uma consulta de chamado? Devolve o pedido entendido ou null.
     * @return array{type:string, id?:int, filter?:string, entities?:int[], entity_name?:string, mine?:bool}|null
     */
    public static function detect(string $text): ?array
    {
        $t = Text::fold($text);
        // número: "chamado 1097", "ticket #52052", "status 1097", "#1097", "nº 1097"
        if (preg_match('/(?:chamados?|tickets?|status|situac\w*|andamento|#|n[o°º]\.?)\s*(?:n[o°º]\.?\s*)?#?\s*(\d{2,8})\b/u', $t, $m)
            || preg_match('/^\s*#?(\d{3,8})\s*\??\s*$/u', $t, $m)) {
            return ['type' => 'one', 'id' => (int) $m[1]];
        }
        if (!preg_match('/\bchamados?\b|\btickets?\b|\bsla\b|\bpendentes?\b|\batrasad\w*|\bvencid\w*/u', $t)) {
            return null;
        }
        // abrir/criar chamado é outro fluxo
        if (preg_match('/\b(abrir|abro|abra|criar|novo|nova|registrar)\b[^.?!]{0,20}\bchamado/u', $t)) {
            return null;
        }
        $filter = match (true) {
            (bool) preg_match('/\bsla\b.*\b(vencid\w*|estourad\w*|atrasad\w*)|\b(vencid\w*|estourad\w*|atrasad\w*)\b/u', $t) => 'late',
            (bool) preg_match('/\bpendente|\bem espera|\baguardando/u', $t) => 'pending',
            (bool) preg_match('/\babert\w*|\bem andamento|\bem atendimento|\bstatus|\bsituac\w*|\bandamento/u', $t) => 'open',
            default => '',
        };
        $mine = (bool) preg_match('/\bmeus?\b|\bminhas?\b/u', $t);
        $ent = $mine ? null : self::entityFromText($t);
        if ($filter === '' && !$mine && !$ent) {
            return null;
        }
        return ['type' => 'list', 'filter' => $filter ?: 'open', 'mine' => $mine, 'entities' => $ent['ids'] ?? [], 'entity_name' => $ent['name'] ?? ''];
    }

    /** Entidade citada no texto (entre as que a pessoa pode ver), com as filhas. */
    private static function entityFromText(string $folded): ?array
    {
        global $DB;
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        if (!$active) {
            return null;
        }
        $q = Text::terms($folded);
        $generic = Text::terms('chamado chamados ticket tickets status sla vencido vencidos atrasado atrasados pendente pendentes aberto abertos cliente clientes area entidade do da dos das de quais quantos meus minhas como esta estao andamento situacao');
        $q = array_values(array_diff($q, $generic));
        if (!$q) {
            return null;
        }
        $best = null;
        $bestScore = 0.0;
        foreach ($DB->request(['SELECT' => ['id', 'name', 'completename', 'level'], 'FROM' => 'glpi_entities', 'WHERE' => ['id' => $active]]) as $e) {
            $name = array_values(array_diff(Text::terms((string) $e['name']), ['oakmont']));
            if (!$name) {
                continue;
            }
            $hit = count(array_intersect($q, $name));
            if (!$hit) {
                continue;
            }
            // mais termos em comum, nome mais curto (o cliente, não a filha "726") e nível mais alto ganham
            $score = $hit / count($name) + $hit * 0.5 - ((int) $e['level']) * 0.01;
            if ($score > $bestScore) {
                $best = $e;
                $bestScore = $score;
            }
        }
        if (!$best || $bestScore < 0.6) {
            return null;
        }
        $ids = array_values(array_intersect(array_map('intval', getSonsOf('glpi_entities', (int) $best['id'])), $active));
        return ['ids' => $ids ?: [(int) $best['id']], 'name' => Forms::pretty((string) $best['name'])];
    }

    /** Dados de um chamado, ou null se não existe / a pessoa não pode ver. */
    public static function one(int $id): ?array
    {
        $t = new \Ticket();
        if ($id <= 0 || !$t->getFromDB($id) || !$t->can($id, READ)) {
            return null;
        }
        return self::describe([$t->fields])[$id] ?? null;
    }

    /**
     * Chamados que a pessoa pode ver: $filter open|pending|late; $entities (com filhas) ou $mine (requerente ou técnico).
     * @return array{items: array, total: int, counts: array{open:int, pending:int, late:int}}
     */
    public static function list(string $filter, array $entities = [], bool $mine = false, int $limit = 5): array
    {
        global $DB;
        $uid = (int) \Session::getLoginUserID();
        $where = ['is_deleted' => 0, 'NOT' => ['status' => self::CLOSED]];
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        $ents = $entities ? array_values(array_intersect($entities, $active)) : $active;
        if (!$ents) {
            return ['items' => [], 'total' => 0, 'counts' => ['open' => 0, 'pending' => 0, 'late' => 0]];
        }
        $where['entities_id'] = $ents;
        if ($mine) {
            $mineIds = [];
            foreach ($DB->request(['SELECT' => ['tickets_id'], 'FROM' => 'glpi_tickets_users', 'WHERE' => ['users_id' => $uid]]) as $r) {
                $mineIds[] = (int) $r['tickets_id'];
            }
            if (!$mineIds) {
                return ['items' => [], 'total' => 0, 'counts' => ['open' => 0, 'pending' => 0, 'late' => 0]];
            }
            $where['id'] = array_values(array_unique($mineIds));
        }
        // candidatos (mais recentes primeiro); a permissão de cada um é conferida pelo GLPI
        $rows = [];
        $t = new \Ticket();
        $now = date('Y-m-d H:i:s');
        $counts = ['open' => 0, 'pending' => 0, 'late' => 0];
        foreach ($DB->request(['FROM' => 'glpi_tickets', 'WHERE' => $where, 'ORDER' => 'date_mod DESC', 'LIMIT' => 400]) as $r) {
            if (!$t->can((int) $r['id'], READ)) {
                continue;
            }
            $late = !empty($r['time_to_resolve']) && $r['time_to_resolve'] < $now;
            $pend = (int) $r['status'] === \CommonITILObject::WAITING;
            $counts['open']++;
            $counts['pending'] += $pend ? 1 : 0;
            $counts['late'] += $late ? 1 : 0;
            if (($filter === 'pending' && !$pend) || ($filter === 'late' && !$late)) {
                continue;
            }
            $rows[] = $r;
        }
        $total = count($rows);
        if ($filter === 'late') {
            usort($rows, fn ($a, $b) => strcmp((string) $a['time_to_resolve'], (string) $b['time_to_resolve']));
        }
        return ['items' => array_values(self::describe(array_slice($rows, 0, $limit))), 'total' => $total, 'counts' => $counts];
    }

    /** Monta as informações dos chamados: status, atualização, quem atuou, atribuídos, pendência, SLA, link. */
    private static function describe(array $rows): array
    {
        global $DB;
        if (!$rows) {
            return [];
        }
        $ids = array_map(fn ($r) => (int) $r['id'], $rows);
        $names = [];
        $userName = function (int $uid) use (&$names): string {
            if ($uid <= 0) {
                return '';
            }
            return $names[$uid] ??= (string) (getUserName($uid) ?: '#' . $uid);
        };
        // técnicos e grupos atribuídos
        $assign = [];
        foreach ($DB->request(['FROM' => 'glpi_tickets_users', 'WHERE' => ['tickets_id' => $ids, 'type' => \CommonITILActor::ASSIGN]]) as $r) {
            $assign[(int) $r['tickets_id']][] = $userName((int) $r['users_id']);
        }
        foreach ($DB->request(['SELECT' => ['glpi_groups_tickets.tickets_id', 'glpi_groups.name'], 'FROM' => 'glpi_groups_tickets',
            'INNER JOIN' => ['glpi_groups' => ['ON' => ['glpi_groups_tickets' => 'groups_id', 'glpi_groups' => 'id']]],
            'WHERE' => ['glpi_groups_tickets.tickets_id' => $ids, 'glpi_groups_tickets.type' => \CommonITILActor::ASSIGN]]) as $r) {
            $assign[(int) $r['tickets_id']][] = (string) $r['name'] . ' (grupo)';
        }
        // última ação de alguém: acompanhamento, tarefa ou solução
        $lastAct = [];
        $acts = [
            ['glpi_itilfollowups', ['itemtype' => 'Ticket', 'items_id' => $ids], 'items_id', 'acompanhamento'],
            ['glpi_tickettasks', ['tickets_id' => $ids], 'tickets_id', 'tarefa'],
            ['glpi_itilsolutions', ['itemtype' => 'Ticket', 'items_id' => $ids], 'items_id', 'solução'],
        ];
        foreach ($acts as [$table, $w, $col, $kind]) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            foreach ($DB->request(['SELECT' => [$col, 'users_id', 'date_creation'], 'FROM' => $table, 'WHERE' => $w, 'ORDER' => 'date_creation DESC']) as $r) {
                $tid = (int) $r[$col];
                if (!isset($lastAct[$tid]) || $r['date_creation'] > $lastAct[$tid]['date']) {
                    $lastAct[$tid] = ['user' => $userName((int) $r['users_id']), 'date' => (string) $r['date_creation'], 'kind' => $kind];
                }
            }
        }
        // pendência (Central de Chamados / moreticket)
        $pend = [];
        $pc = '\\GlpiPlugin\\Chamados\\Pending';
        if (class_exists($pc) && \Plugin::isPluginActive('chamados')) {
            try {
                foreach ($pc::current($ids) as $tid => $row) {
                    $info = $pc::info($row);
                    $pend[(int) $tid] = ['reason' => (string) $info[0], 'since' => $pc::ago((int) $info[3]), 'return' => $info[4],
                        'comment' => Text::excerpt(strip_tags((string) ($row['comment'] ?? '')), 140)];
                }
            } catch (\Throwable $e) {
                // sem pendência detalhada
            }
        }
        $ents = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_entities', 'WHERE' => ['id' => array_unique(array_map(fn ($r) => (int) $r['entities_id'], $rows))]]) as $e) {
            $ents[(int) $e['id']] = str_replace(' > ', ' › ', (string) $e['completename']);
        }
        $now = date('Y-m-d H:i:s');
        $chamados = \Plugin::isPluginActive('chamados');
        global $CFG_GLPI;
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $ttr = (string) ($r['time_to_resolve'] ?? '');
            $closed = in_array((int) $r['status'], self::CLOSED, true);
            $out[$id] = [
                'id' => $id, 'title' => (string) $r['name'], 'status' => (int) $r['status'], 'status_label' => (string) \Ticket::getStatus((int) $r['status']),
                'entity' => $ents[(int) $r['entities_id']] ?? '', 'opened' => (string) $r['date'], 'updated' => (string) $r['date_mod'],
                'assigned' => array_values(array_unique(array_filter($assign[$id] ?? []))), 'last' => $lastAct[$id] ?? null,
                'pending' => $pend[$id] ?? null, 'sla_due' => $ttr, 'sla_late' => $ttr !== '' && !$closed && $ttr < $now,
                'url' => $chamados ? ($CFG_GLPI['root_doc'] ?? '') . '/plugins/chamados/front/ficha.php?id=' . $id : \Ticket::getFormURLWithID($id),
            ];
        }
        return $out;
    }

    private static function date(string $d): string
    {
        return $d !== '' && !str_starts_with($d, '0000') ? date('d/m/Y H:i', strtotime($d)) : '—';
    }

    /** Texto de um chamado para o chat. */
    public static function oneText(array $c): string
    {
        $t = "Chamado #{$c['id']}: " . $c['title'] . "\n"
            . 'Status: ' . $c['status_label'] . ($c['sla_late'] ? ' · SLA VENCIDO' : '') . "\n"
            . 'Área: ' . $c['entity'] . "\n"
            . 'Aberto em ' . self::date($c['opened']) . ' · última atualização em ' . self::date($c['updated']) . "\n";
        if ($c['last']) {
            $t .= 'Última ação: ' . $c['last']['kind'] . ' de ' . $c['last']['user'] . ' em ' . self::date($c['last']['date']) . "\n";
        }
        $t .= 'Atribuído a: ' . ($c['assigned'] ? implode(', ', $c['assigned']) : 'ninguém ainda') . "\n";
        if ($c['pending']) {
            $t .= 'Pendente: ' . $c['pending']['reason'] . ' (' . $c['pending']['since'] . ')'
                . ($c['pending']['return'] ? ' · retorno previsto ' . self::date((string) $c['pending']['return']) : '')
                . ($c['pending']['comment'] !== '' ? ' — ' . $c['pending']['comment'] : '') . "\n";
        }
        if ($c['sla_due'] !== '') {
            $t .= 'Prazo de solução (SLA): ' . self::date($c['sla_due']) . ($c['sla_late'] ? ' (vencido)' : '') . "\n";
        }
        return rtrim($t);
    }

    /** Linha curta de um chamado numa lista. */
    public static function lineText(array $c): string
    {
        return "#{$c['id']} " . Text::excerpt($c['title'], 60) . ' — ' . $c['status_label']
            . ($c['pending'] ? ' (' . $c['pending']['reason'] . ')' : '') . ($c['sla_late'] ? ' · SLA vencido' : '')
            . ' · atualizado ' . self::date($c['updated'])
            . ($c['last'] ? ' por ' . $c['last']['user'] : '');
    }

    /**
     * Resposta do assistente para a consulta. @return array{0:string, 1:array} texto e ações (botões)
     */
    public static function answer(array $req): array
    {
        if ($req['type'] === 'one') {
            $c = self::one((int) $req['id']);
            if (!$c) {
                return ["Não encontrei o chamado #{$req['id']} entre os que você pode ver. Confira o número ou se você está na área (entidade) certa.", []];
            }
            return [self::oneText($c), [['kind' => 'app', 'label' => "Abrir o chamado #{$c['id']}", 'icon' => 'ti-ticket', 'url' => $c['url']]]];
        }
        $r = self::list($req['filter'], $req['entities'] ?? [], !empty($req['mine']));
        $what = ['open' => 'em aberto', 'pending' => 'pendentes', 'late' => 'com SLA vencido'][$req['filter']] ?? 'em aberto';
        $who = !empty($req['mine']) ? 'Seus chamados' : (($req['entity_name'] ?? '') !== '' ? 'Chamados de ' . $req['entity_name'] : 'Chamados das suas áreas');
        $c = $r['counts'];
        $head = "$who: {$c['open']} em aberto · {$c['pending']} pendentes · {$c['late']} com SLA vencido.";
        if (!$r['total']) {
            return [$head . "\nNenhum chamado $what" . ' para mostrar.', []];
        }
        $text = $head . "\n\n" . ($r['total'] > count($r['items']) ? 'Os ' . count($r['items']) . ' mais recentes ' : 'Os chamados ') . "$what:\n"
            . implode("\n", array_map(fn ($x) => '• ' . self::lineText($x), $r['items']))
            . "\n\nPergunte \"status do chamado <número>\" para ver os detalhes de um deles.";
        $actions = array_map(fn ($x) => ['kind' => 'app', 'label' => "#{$x['id']}", 'icon' => 'ti-ticket', 'url' => $x['url']], $r['items']);
        if (\Plugin::isPluginActive('chamados')) {
            global $CFG_GLPI;
            $actions[] = ['kind' => 'app', 'label' => 'Ver todos na Central de Chamados', 'icon' => 'ti-list-details', 'url' => ($CFG_GLPI['root_doc'] ?? '') . '/plugins/chamados/front/painel.php'];
        }
        return [$text, $actions];
    }
}
