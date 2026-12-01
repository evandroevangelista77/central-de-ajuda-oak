<?php

namespace GlpiPlugin\Ajuda;

/**
 * Busca da base própria: índice invertido (termo normalizado → artigo, com peso por onde o termo aparece),
 * expansão por sinônimos, busca por início de palavra e pontuação TF-IDF com bônus de cobertura da pergunta.
 */
class Search
{
    /** Peso de cada parte do artigo no índice. */
    private const W = ['title' => 4.0, 'keywords' => 3.5, 'summary' => 2.0, 'category' => 1.5, 'step_title' => 1.5, 'intro' => 1.0, 'step' => 1.0, 'outro' => 0.5];

    private static ?array $syn = null;

    public static function index(int $id): void
    {
        $a = Article::get($id);
        Db::delete('terms', ['articles_id' => $id]);
        if (!$a) {
            return;
        }
        $acc = [];
        $add = function (string $text, float $w) use (&$acc) {
            foreach (Text::terms($text) as $t) {
                $acc[$t] = ($acc[$t] ?? 0) + $w;
            }
        };
        $add((string) $a['title'], self::W['title']);
        $add((string) $a['keywords'], self::W['keywords']);
        $add((string) $a['summary'], self::W['summary']);
        $add((string) $a['intro'], self::W['intro']);
        $add((string) $a['outro'], self::W['outro']);
        foreach ($a['steps'] as $s) {
            $add((string) $s['title'], self::W['step_title']);
            $add((string) $s['body'], self::W['step']);
        }
        foreach (Category::path((int) $a['categories_id']) as $c) {
            $add($c['name'] . ' ' . $c['keywords'], self::W['category']);
        }
        // termo vazio ou com caractere quebrado (texto colado de outro sistema) não entra no índice; termos longos são
        // cortados em 40 letras e, se dois ficarem iguais depois do corte, viram um só (somando o peso)
        $cut = [];
        foreach ($acc as $term => $w) {
            $term = mb_substr((string) $term, 0, 40);
            if ($term === '' || !mb_check_encoding($term, 'UTF-8')) {
                continue;
            }
            $cut[$term] = ($cut[$term] ?? 0) + $w;
        }
        $rows = [];
        foreach ($cut as $term => $w) {
            // amortece repetição: dez menções não valem dez vezes uma
            $rows[] = [$term, $id, round(1 + log($w + 1, 2) * 2, 3)];
        }
        Db::bulkInsert('terms', ['term', 'articles_id', 'weight'], $rows);
    }

    public static function reindexAll(): int
    {
        global $DB;
        $DB->doQuery('TRUNCATE TABLE `' . Db::t('terms') . '`');
        $n = 0;
        foreach (Db::rows('articles') as $a) {
            self::index((int) $a['id']);
            $n++;
        }
        return $n;
    }

    /** Grupos de sinônimos: termo → [termos equivalentes]. */
    public static function synonyms(): array
    {
        if (self::$syn !== null) {
            return self::$syn;
        }
        self::$syn = [];
        foreach (Db::rows('synonyms') as $g) {
            $words = [];
            foreach (explode(',', (string) $g['terms']) as $piece) {
                foreach (Text::terms($piece) as $t) {
                    $words[$t] = true;
                }
            }
            $words = array_keys($words);
            foreach ($words as $w) {
                self::$syn[$w] = array_values(array_unique(array_merge(self::$syn[$w] ?? [], array_diff($words, [$w]))));
            }
        }
        return self::$syn;
    }

    public static function resetSynonyms(): void
    {
        self::$syn = null;
    }

    /**
     * Pesquisa. Devolve artigos visíveis ao usuário, do mais relevante ao menos, com 'score' e 'coverage' (0 a 1:
     * quanto da pergunta foi encontrado no artigo).
     *
     * @param int[]|null $categories restringe a estas categorias
     */
    public static function query(string $q, int $limit = 8, ?array $categories = null, bool $publishedOnly = true): array
    {
        global $DB;
        $qterms = Text::uniq($q);
        if (!$qterms) {
            return [];
        }
        $qterms = array_slice($qterms, 0, 25);
        // termo pesquisado → [termo original, fator]
        $want = [];
        $syn = self::synonyms();
        foreach ($qterms as $t) {
            $want[$t] = [$t, 1.0];
            foreach ($syn[$t] ?? [] as $s) {
                $want[$s] ??= [$t, 0.6];
            }
        }
        $or = [['term' => array_keys($want)]];
        foreach ($qterms as $t) {
            if (strlen($t) >= 5) {
                $or[] = ['term' => ['LIKE', substr($t, 0, max(5, strlen($t) - 2)) . '%']];
            }
        }
        $hits = [];
        $df = [];
        foreach ($DB->request(['FROM' => Db::t('terms'), 'WHERE' => ['OR' => $or]]) as $r) {
            $term = (string) $r['term'];
            if (isset($want[$term])) {
                [$orig, $factor] = $want[$term];
            } else {
                // casou só pelo início da palavra: menos valor
                $orig = null;
                foreach ($qterms as $t) {
                    if (strlen($t) >= 5 && str_starts_with($term, substr($t, 0, max(5, strlen($t) - 2)))) {
                        $orig = $t;
                        break;
                    }
                }
                if ($orig === null) {
                    continue;
                }
                $factor = 0.7;
            }
            $aid = (int) $r['articles_id'];
            $df[$orig][$aid] = true;
            $hits[$aid][$orig] = max($hits[$aid][$orig] ?? 0, (float) $r['weight'] * $factor);
        }
        if (!$hits) {
            return [];
        }
        $N = max(1, (int) countElementsInTable(Db::t('articles')));
        $scores = [];
        foreach ($hits as $aid => $byTerm) {
            $s = 0.0;
            foreach ($byTerm as $orig => $w) {
                $s += $w * log(1 + $N / max(1, count($df[$orig])));
            }
            $cov = count($byTerm) / count($qterms);
            // best = maior peso de uma palavra casada (título/palavras-chave pesam mais que o corpo); matched = quantas palavras casaram
            $scores[$aid] = ['score' => $s * (0.4 + 0.6 * $cov), 'coverage' => $cov, 'best' => max($byTerm), 'matched' => count($byTerm)];
        }
        uasort($scores, fn ($a, $b) => $b['score'] <=> $a['score']);
        $ids = array_slice(array_keys($scores), 0, 200);
        $where = ['id' => $ids];
        if ($publishedOnly) {
            $where += Article::visibleWhere();
        }
        if ($categories !== null) {
            $where['categories_id'] = $categories ?: [0];
        }
        $rows = [];
        foreach ($DB->request(['FROM' => Db::t('articles'), 'WHERE' => $where]) as $r) {
            $rows[(int) $r['id']] = $r + $scores[(int) $r['id']];
        }
        uasort($rows, fn ($a, $b) => [$b['score'], $b['views']] <=> [$a['score'], $a['views']]);
        return array_slice(array_values($rows), 0, $limit);
    }

    /** Resultado resumido para JSON (busca ao vivo, formulário de chamado, assistente). */
    public static function brief(array $r): array
    {
        $cat = Category::get((int) $r['categories_id']);
        return [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'summary' => Text::excerpt($r['summary'] ?: $r['intro'], 160),
            'category' => Category::pathName((int) $r['categories_id']), 'icon' => $cat['icon'] ?? 'ti-file-text', 'color' => $cat['color'] ?? '#3b82f6',
            'url' => Article::url((int) $r['id']), 'coverage' => round((float) ($r['coverage'] ?? 0), 2),
            'ill' => Illustration::render($r, 'sm'),
        ];
    }

    /** Categorias do portal cujo nome ou palavras-chave casam com a pergunta (para sugerir caminhos). */
    public static function categories(string $q, int $limit = 4): array
    {
        $qt = array_flip(Text::uniq($q));
        if (!$qt) {
            return [];
        }
        $syn = self::synonyms();
        foreach (array_keys($qt) as $t) {
            foreach ($syn[$t] ?? [] as $s) {
                $qt[$s] = true;
            }
        }
        $out = [];
        foreach (Category::all() as $c) {
            if (!(int) $c['is_active']) {
                continue;
            }
            $ct = Text::uniq($c['name'] . ' ' . $c['description'] . ' ' . $c['keywords']);
            $hit = count(array_intersect_key(array_flip($ct), $qt));
            if ($hit) {
                $out[] = ['id' => (int) $c['id'], 'name' => Category::pathName((int) $c['id']), 'icon' => $c['icon'], 'color' => $c['color'],
                    'url' => Menu::url('/front/portal.php?cat=' . (int) $c['id']), 'hit' => $hit + count(Category::path((int) $c['id'])) * 0.1];
            }
        }
        usort($out, fn ($a, $b) => $b['hit'] <=> $a['hit']);
        return array_slice($out, 0, $limit);
    }
}
