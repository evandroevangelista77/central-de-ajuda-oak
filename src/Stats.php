<?php

namespace GlpiPlugin\Ajuda;

/**
 * Eventos de uso e indicadores.
 *  search / search_empty: busca com e sem resultado      view: leitura de artigo
 *  helpful / not_helpful: "foi útil?"                    deflected: resolveu sem abrir chamado
 *  ticket: chamado aberto pela Central                   assist: pergunta ao assistente
 *  cat_suggested / cat_accepted / cat_kept: sugestão de categoria mostrada, aceita ou recusada
 */
class Stats
{
    public const TYPES = ['search', 'search_empty', 'view', 'helpful', 'not_helpful', 'deflected', 'ticket', 'assist', 'cat_suggested', 'cat_accepted', 'cat_kept', 'innovation'];

    public static function event(string $type, array $data = []): void
    {
        try {
            Db::insert('events', [
                'type' => $type, 'users_id' => (int) (\Session::getLoginUserID() ?: 0),
                'articles_id' => (int) ($data['articles_id'] ?? 0), 'categories_id' => (int) ($data['categories_id'] ?? 0),
                'itilcategories_id' => (int) ($data['itilcategories_id'] ?? 0), 'suggested_id' => (int) ($data['suggested_id'] ?? 0),
                'tickets_id' => (int) ($data['tickets_id'] ?? 0), 'conversations_id' => (int) ($data['conversations_id'] ?? 0),
                'hits' => (int) ($data['hits'] ?? 0), 'query' => isset($data['query']) ? mb_substr(Db::text($data['query']), 0, 255) : null,
                'channel' => isset($data['channel']) ? mb_substr((string) $data['channel'], 0, 10) : null, 'date_creation' => Db::now(),
            ] + (isset($data['outcome']) ? ['outcome' => mb_substr((string) $data['outcome'], 0, 10)] : []));
        } catch (\Throwable $e) {
        }
    }

    /** Busca do portal registrada (no máximo uma por termo/usuário a cada 2 minutos, porque a busca é ao vivo). */
    public static function search(string $q, int $hits, string $channel): void
    {
        $q = trim(mb_strtolower($q));
        if (mb_strlen($q) < 3) {
            return;
        }
        $uid = (int) \Session::getLoginUserID();
        global $DB;
        // a busca ao vivo manda "impr", "impre", "impressora": guarda só a mais completa
        $last = $DB->request(['FROM' => Db::t('events'), 'WHERE' => ['type' => ['search', 'search_empty'], 'users_id' => $uid, 'date_creation' => ['>', date('Y-m-d H:i:s', time() - 120)]],
            'ORDER' => ['id DESC'], 'LIMIT' => 1])->current();
        if ($last && (str_starts_with($q, (string) $last['query']) || str_starts_with((string) $last['query'], $q))) {
            Db::update('events', (int) $last['id'], ['query' => mb_substr($q, 0, 255), 'hits' => $hits, 'type' => $hits ? 'search' : 'search_empty', 'date_creation' => Db::now()]);
            return;
        }
        self::event($hits ? 'search' : 'search_empty', ['query' => $q, 'hits' => $hits, 'channel' => $channel]);
    }

    /** Filtros do painel: período (de/até) e categoria do portal. */
    public static function filters(array $in): array
    {
        $to = Db::date($in['to'] ?? '') ?? Db::today();
        $from = Db::date($in['from'] ?? '') ?? date('Y-m-d', strtotime($to . ' -29 days'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return ['from' => $from, 'to' => $to, 'cat' => (int) ($in['cat'] ?? 0)];
    }

    private static function where(array $f, array $extra = []): array
    {
        $w = ['date_creation' => ['>=', $f['from'] . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]] + $extra;
        if ($f['cat']) {
            $ids = [];
            foreach (Category::descendants($f['cat']) as $c) {
                $ids[] = $c;
            }
            $arts = array_map(fn ($r) => (int) $r['id'], Db::rows('articles', ['categories_id' => $ids]));
            $itil = array_filter(array_map(fn ($c) => (int) (Category::get($c)['itilcategories_id'] ?? 0), $ids));
            $w[] = ['OR' => [['articles_id' => $arts ?: [-1]], ['categories_id' => $ids], ['itilcategories_id' => $itil ?: [-1]]]];
        }
        return $w;
    }

    public static function count(array $f, string|array $type): int
    {
        return (int) countElementsInTable(Db::t('events'), self::where($f, ['type' => $type]));
    }

    public static function rows(array $f, string|array $type, int $limit = 200): array
    {
        global $DB;
        return iterator_to_array($DB->request(['FROM' => Db::t('events'), 'WHERE' => self::where($f, ['type' => $type]), 'ORDER' => ['id DESC'], 'LIMIT' => $limit]), false);
    }

    /** Indicadores principais do período. */
    public static function kpis(array $f): array
    {
        $k = [];
        foreach (self::TYPES as $t) {
            $k[$t] = self::count($f, $t);
        }
        $k['searches'] = $k['search'] + $k['search_empty'];
        $k['deflection'] = ($k['deflected'] + $k['ticket']) ? $k['deflected'] / ($k['deflected'] + $k['ticket']) * 100 : null;
        $k['helpful_rate'] = ($k['helpful'] + $k['not_helpful']) ? $k['helpful'] / ($k['helpful'] + $k['not_helpful']) * 100 : null;
        $k['empty_rate'] = $k['searches'] ? $k['search_empty'] / $k['searches'] * 100 : null;
        $k['accept_rate'] = ($k['cat_accepted'] + $k['cat_kept']) ? $k['cat_accepted'] / ($k['cat_accepted'] + $k['cat_kept']) * 100 : null;
        global $DB;
        $k['conversations'] = (int) countElementsInTable(Db::t('conversations'), ['date_creation' => ['>=', $f['from'] . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]]);
        $k['published'] = (int) countElementsInTable(Db::t('articles'), ['status' => 'published']);
        $k['overdue'] = (int) countElementsInTable(Db::t('articles'), ['status' => 'published', 'review_at' => ['<', Db::today()]]);
        $k['pending'] = (int) countElementsInTable(Db::t('articles'), ['status' => 'review']);
        return $k;
    }

    /** Buscas sem resultado agrupadas por texto (lacunas da base). */
    public static function gaps(array $f, int $limit = 30): array
    {
        $by = [];
        foreach (self::rows($f, 'search_empty', 2000) as $r) {
            $q = (string) $r['query'];
            $by[$q] ??= ['query' => $q, 'n' => 0, 'last' => $r['date_creation'], 'users' => []];
            $by[$q]['n']++;
            $by[$q]['users'][(int) $r['users_id']] = true;
        }
        usort($by, fn ($a, $b) => $b['n'] <=> $a['n']);
        return array_slice($by, 0, $limit);
    }

    /** Artigos com mais eventos de um tipo no período. */
    public static function topArticles(array $f, string $type, int $limit = 10): array
    {
        $by = [];
        foreach (self::rows($f, $type, 5000) as $r) {
            if ((int) $r['articles_id']) {
                $by[(int) $r['articles_id']] = ($by[(int) $r['articles_id']] ?? 0) + 1;
            }
        }
        arsort($by);
        $out = [];
        foreach (array_slice($by, 0, $limit, true) as $id => $n) {
            if ($a = Db::row('articles', $id)) {
                $out[] = $a + ['n' => $n];
            }
        }
        return $out;
    }

    /** Série diária: chamados evitados × chamados abertos. */
    public static function daily(array $f): array
    {
        $days = [];
        for ($d = strtotime($f['from']); $d <= strtotime($f['to']); $d += 86400) {
            $days[date('Y-m-d', $d)] = ['deflected' => 0, 'ticket' => 0];
        }
        foreach (self::rows($f, ['deflected', 'ticket'], 20000) as $r) {
            $day = substr((string) $r['date_creation'], 0, 10);
            if (isset($days[$day])) {
                $days[$day][$r['type']]++;
            }
        }
        return $days;
    }
}
