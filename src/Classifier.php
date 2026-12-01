<?php

namespace GlpiPlugin\Ajuda;

/**
 * Sugestão de categoria ("isso parece ser X, não Y"): classificador Naive Bayes multinomial treinado com
 *  - chamados solucionados/fechados (título conta em dobro), com peso dobrado para os que o técnico RECLASSIFICOU
 *    (o log do GLPI guarda a troca de categoria: é exatamente o erro que o usuário costuma cometer);
 *  - nome, descrição e palavras-chave das categorias do portal e os artigos publicados (para já funcionar antes de
 *    haver histórico).
 * Roda todo dia (cron ajudaclassifier) e pode ser disparado em Configuração.
 */
class Classifier
{
    private const MAX_TICKETS = 20000;

    public static function train(): array
    {
        global $DB;
        $cnt = [];
        $docs = [];
        $words = [];
        $add = function (int $cat, string $text, float $w) use (&$cnt, &$docs, &$words) {
            if ($cat <= 0) {
                return;
            }
            $tf = array_count_values(Text::terms($text));
            if (!$tf) {
                return;
            }
            $docs[$cat] = ($docs[$cat] ?? 0) + $w;
            foreach ($tf as $t => $n) {
                $v = min(3, $n) * $w;   // texto longo não domina
                $cnt[$t][$cat] = ($cnt[$t][$cat] ?? 0) + $v;
                $words[$cat] = ($words[$cat] ?? 0) + $v;
            }
        };

        // 1) chamados solucionados/fechados
        $since = date('Y-m-d H:i:s', strtotime('-' . max(1, Settings::int('clf_months')) . ' months'));
        $tickets = iterator_to_array($DB->request([
            'SELECT' => ['id', 'name', 'content', 'itilcategories_id'], 'FROM' => 'glpi_tickets',
            'WHERE' => ['is_deleted' => 0, 'status' => [\CommonITILObject::SOLVED, \CommonITILObject::CLOSED], 'itilcategories_id' => ['>', 0], 'date' => ['>=', $since]],
            'ORDER' => ['id DESC'], 'LIMIT' => self::MAX_TICKETS,
        ]), false);
        $reclass = [];
        foreach (array_chunk(array_column($tickets, 'id'), 1000) as $chunk) {
            foreach ($DB->request(['SELECT' => ['items_id'], 'DISTINCT' => true, 'FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => 'Ticket', 'id_search_option' => 7, 'items_id' => $chunk]]) as $l) {
                $reclass[(int) $l['items_id']] = true;
            }
        }
        foreach ($tickets as $t) {
            $w = isset($reclass[(int) $t['id']]) ? 2.0 : 1.0;
            $add((int) $t['itilcategories_id'], $t['name'] . ' ' . $t['name'] . ' ' . Text::excerpt($t['content'], 3000), $w);
        }

        // 2) categorias do portal e artigos publicados
        $boot = 0;
        foreach (Category::all() as $c) {
            $itil = Category::itilFor((int) $c['id']);
            if ($itil && (int) $c['is_active']) {
                $add($itil, $c['name'] . ' ' . $c['name'] . ' ' . $c['description'] . ' ' . $c['keywords'] . ' ' . $c['keywords'], 3.0);
                $boot++;
            }
        }
        foreach (Db::rows('articles', ['status' => 'published']) as $a) {
            $itil = Category::itilFor((int) $a['categories_id']);
            if ($itil) {
                $add($itil, $a['title'] . ' ' . $a['title'] . ' ' . $a['keywords'] . ' ' . $a['summary'], 2.0);
                $boot++;
            }
        }

        $DB->doQuery('TRUNCATE TABLE `' . Db::t('clfterms') . '`');
        $DB->doQuery('TRUNCATE TABLE `' . Db::t('clfcats') . '`');
        $rows = [];
        foreach ($cnt as $t => $byCat) {
            foreach ($byCat as $c => $v) {
                $rows[] = [(string) $t, (int) $c, round((float) $v, 3)];
            }
        }
        Db::bulkInsert('clfterms', ['term', 'itilcategories_id', 'cnt'], $rows);
        $rows = [];
        foreach ($docs as $c => $d) {
            $rows[] = [(int) $c, (float) $d, (float) ($words[$c] ?? 0)];
        }
        Db::bulkInsert('clfcats', ['itilcategories_id', 'docs', 'words'], $rows);
        $result = sprintf('%d chamados (%d reclassificados), %d itens da base, %d categorias, %d termos', count($tickets), count($reclass), $boot, count($docs), count($cnt));
        Settings::set(['clf_last' => Db::now(), 'clf_last_result' => $result, 'clf_vocab' => (string) count($cnt)]);
        return ['tickets' => count($tickets), 'reclassified' => count($reclass), 'categories' => count($docs), 'terms' => count($cnt), 'text' => $result];
    }

    /**
     * Probabilidade de cada categoria de chamado para o texto (soma 1), da maior para a menor.
     * 'known' = quantos termos do texto o classificador conhece.
     */
    public static function predict(string $text): array
    {
        global $DB;
        $tf = array_count_values(Text::terms($text));
        if (!$tf) {
            return ['probs' => [], 'known' => 0];
        }
        $cats = [];
        foreach (Db::rows('clfcats', [], ['itilcategories_id ASC']) as $r) {
            $cats[(int) $r['itilcategories_id']] = $r;
        }
        if (count($cats) < 2) {
            return ['probs' => [], 'known' => 0];
        }
        $counts = [];
        foreach ($DB->request(['FROM' => Db::t('clfterms'), 'WHERE' => ['term' => array_keys($tf)]]) as $r) {
            $counts[(string) $r['term']][(int) $r['itilcategories_id']] = (float) $r['cnt'];
        }
        if (!$counts) {
            return ['probs' => [], 'known' => 0];
        }
        $V = max(1, (int) Settings::get('clf_vocab', '1000'));
        $totalDocs = array_sum(array_column($cats, 'docs'));
        $log = [];
        foreach ($cats as $c => $r) {
            $lp = log(max(1e-9, (float) $r['docs'] / $totalDocs));
            foreach ($tf as $t => $n) {
                if (!isset($counts[$t])) {
                    continue;   // termo nunca visto: não informa nada
                }
                $lp += min(3, $n) * log((($counts[$t][$c] ?? 0) + 0.5) / ((float) $r['words'] + 0.5 * $V));
            }
            $log[$c] = $lp;
        }
        $max = max($log);
        $sum = 0;
        foreach ($log as $c => $lp) {
            $log[$c] = exp($lp - $max);
            $sum += $log[$c];
        }
        foreach ($log as $c => $v) {
            $log[$c] = $v / $sum;
        }
        arsort($log);
        return ['probs' => $log, 'known' => count($counts)];
    }

    /**
     * Sugestão para o formulário: devolve a categoria provável e, se for diferente da escolhida com confiança
     * suficiente, 'suggest' = true.
     */
    public static function suggest(string $text, int $chosenItil, ?int $entity = null): array
    {
        $p = self::predict($text);
        // só categorias válidas na entidade (a do chamado, ou as entidades em que o usuário está trabalhando)
        if ($p['probs']) {
            $p['probs'] = array_intersect_key($p['probs'], Scope::itilVisible($entity));
        }
        if (!$p['probs'] || $p['known'] < 2) {
            return ['suggest' => false, 'best' => 0, 'confidence' => 0];
        }
        $best = (int) array_key_first($p['probs']);
        $conf = (float) $p['probs'][$best];
        $chosenConf = $chosenItil ? (float) ($p['probs'][$chosenItil] ?? 0) : 0.0;
        $ok = $best !== $chosenItil && $conf * 100 >= Settings::int('suggest_min') && ($conf - $chosenConf) * 100 >= Settings::int('suggest_gap');
        $f = Category::friendly($best);
        return ['suggest' => $ok, 'best' => $best, 'portal_id' => $f['id'], 'name' => $f['name'], 'icon' => $f['icon'], 'color' => $f['color'],
            'confidence' => (int) min(99, round($conf * 100)), 'chosen_confidence' => (int) round($chosenConf * 100)];
    }
}
