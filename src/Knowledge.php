<?php

namespace GlpiPlugin\Ajuda;

/**
 * Conhecimento dos assuntos do assistente: duas peças que qualquer plugin (assunto próprio) reaproveita.
 *
 *  1. Motor de perguntas e respostas escritas (topics): casa a pergunta com um assunto pelas palavras (radicais parecidos, qualquer ordem,
 *     frases valem mais que palavras soltas), responde com o texto, botões de tela e atalhos de "outras dúvidas", e, quando não há acerto exato,
 *     o parecido ("Acho que você quer saber isto").
 *       Knowledge::answer($topics, $groups, $pergunta, $estrito, fn ($caminho) => $url)
 *     $topics: chave => [grupo, pergunta (título), palavras-chave[], texto, botões [[rótulo, ícone, caminho], ...]].
 *
 *  2. Consumo da base de artigos do assunto: integração com 'knowledge' => ['categories' => ['Nome da categoria', ...], 'sync' => callable]
 *     passa a responder também com os artigos publicados nessas categorias (os gerados pelo plugin e os que o administrador criar à mão):
 *       Knowledge::fromBase($categorias, $pergunta)  → resposta montada do artigo mais aderente, com botão para abri-lo.
 *     Em Configuração → "O assistente conversa com", o administrador vê quantos artigos o assunto consome e pode sincronizar (callable 'sync').
 */
class Knowledge
{
    private const STOP = ['a', 'o', 'as', 'os', 'um', 'uma', 'uns', 'umas', 'de', 'do', 'da', 'dos', 'das', 'para', 'pra', 'pro', 'por', 'no', 'na', 'nos', 'nas', 'meu', 'minha', 'meus', 'minhas',
        'e', 'ou', 'esse', 'essa', 'este', 'esta', 'esses', 'essas', 'ao', 'aos', 'pelo', 'pela', 'em', 'eu', 'me', 'se', 'que', 'com', 'sem', 'ja', 'so', 'mais', 'muito', 'tem', 'ter', 'sao', 'ser', 'foi', 'vai', 'estao'];

    /** Radicais (5 letras) das palavras úteis: "registrar", "registro" e "registrei" se encontram. */
    public static function stems(string $s): array
    {
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', Text::fold($s)) ?: [] as $w) {
            if ($w === '' || in_array($w, self::STOP, true)) {
                continue;
            }
            $out[] = strlen($w) > 5 ? substr($w, 0, 5) : (strlen($w) === 5 && str_ends_with($w, 's') ? substr($w, 0, 4) : $w);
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
        return $c >= 4 || ($c >= 3 && $n <= 5);
    }

    /** Atalhos (rótulo, ícone, pergunta) das perguntas indicadas. */
    public static function chips(array $topics, array $groups, array $keys, int $max = 6): array
    {
        $out = [];
        foreach ($keys as $k) {
            if (isset($topics[$k]) && count($out) < $max) {
                $out[] = ['label' => mb_substr($topics[$k][1], 0, 48), 'icon' => $groups[$topics[$k][0]][1] ?? 'ti-help-circle', 'ask' => $topics[$k][1]];
            }
        }
        return $out;
    }

    /** Resposta de um assunto com botões e "outras dúvidas do mesmo grupo". @return array{0:string,1:array,2:array} */
    public static function render(array $topics, array $groups, string $key, callable $url): array
    {
        [$group, $title, , $text, $buttons] = $topics[$key];
        $actions = [];
        foreach ($buttons as [$label, $icon, $path]) {
            $actions[] = ['kind' => 'app', 'label' => $label, 'icon' => $icon, 'url' => $url($path)];
        }
        $sibs = array_values(array_filter(array_keys($topics), fn ($k) => $k !== $key && $topics[$k][0] === $group));
        // as vizinhas mais próximas na lista (estável), não aleatórias
        $pos = array_search($key, array_keys($topics), true);
        usort($sibs, fn ($a, $b) => abs(array_search($a, array_keys($topics), true) - $pos) <=> abs(array_search($b, array_keys($topics), true) - $pos));
        return [$title . "\n\n" . $text, $actions, self::chips($topics, $groups, array_slice($sibs, 0, 3), 3)];
    }

    /**
     * Melhor assunto para a pergunta. Em tela do assunto ($strict) qualquer acerto vale e, sem acerto exato, vale o parecido;
     * na conversa geral só vale frase de 2+ palavras (ou 1 palavra numa pergunta de "como/onde").
     * @return array{0:string,1:array,2:array}|null
     */
    public static function answer(array $topics, array $groups, string $q, bool $strict, callable $url, bool $lenient = true): ?array
    {
        $qs = self::stems($q);
        if (!$qs) {
            return null;
        }
        $f = Text::fold($q);
        $howto = (bool) preg_match('/\b(como|onde|o que|oque|por que|porque|posso|consigo|preciso|devo|para que|significa|quando|qual|quais)\b/', $f);
        $best = '';
        $bestScore = 0;
        foreach ($topics as $key => [, $title, $words]) {
            $score = 0;
            foreach (array_merge($words, [$title]) as $i => $w) {
                $ws = self::stems($w);
                if (!$ws || array_diff($ws, $qs)) {
                    continue;
                }
                $score = max($score, count($ws) * 2 + ($i === count($words) ? 2 : 0));
            }
            if ($score > $bestScore) {
                [$best, $bestScore] = [$key, $score];
            }
        }
        if ($best === '' && $strict && $lenient && ($len = self::lenient($topics, $qs))) {
            [$key, $others] = $len;
            [$text, $actions, $chips] = self::render($topics, $groups, $key, $url);
            return ['Acho que você quer saber isto:' . "\n\n" . $text, $actions, array_merge(self::chips($topics, $groups, $others, 2), array_slice($chips, 0, 2))];
        }
        if ($best === '' || (!$strict && $bestScore < 4 && !($bestScore >= 2 && $howto))) {
            return null;
        }
        return self::render($topics, $groups, $best, $url);
    }

    /** Melhor assunto por vocabulário parecido. @return array{0:string,1:array}|null chave e os parecidos */
    private static function lenient(array $topics, array $qs): ?array
    {
        $qs = array_values(array_filter($qs, fn ($w) => strlen($w) >= 3));
        if (count($qs) < 2) {
            return null;
        }
        $scored = [];
        foreach ($topics as $key => [, $title, $words]) {
            $bag = [];
            foreach (array_merge($words, [$title]) as $w) {
                $bag = array_merge($bag, self::stems($w));
            }
            $bag = array_unique($bag);
            $hits = 0;
            foreach ($qs as $q) {
                foreach ($bag as $b) {
                    if (self::same($q, $b)) {
                        $hits++;
                        break;
                    }
                }
            }
            if ($hits >= 2 && $hits / count($qs) >= 0.6) {
                $scored[$key] = $hits / count($qs) + $hits / 100 - count($bag) / 10000;
            }
        }
        if (!$scored) {
            return null;
        }
        arsort($scored);
        $keys = array_keys($scored);
        return [$keys[0], array_slice($keys, 1, 2)];
    }

    // ------------------------------------------------------------------ base de artigos do assunto

    /** Ids das categorias (e das filhas) com esses nomes. @return int[] */
    public static function categoryIds(array $names): array
    {
        $ids = [];
        foreach ($names as $n) {
            foreach (Db::rows('categories', ['name' => (string) $n]) as $c) {
                $ids[] = (int) $c['id'];
                $ids = array_merge($ids, Category::descendants((int) $c['id']));
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /** Quantos artigos publicados o assunto consome. */
    public static function articleCount(array $names): int
    {
        $ids = self::categoryIds($names);
        return $ids ? (int) countElementsInTable(Db::t('articles'), ['categories_id' => $ids, 'status' => 'published']) : 0;
    }

    /**
     * Responde com o artigo publicado (nas categorias do assunto) que melhor cobre a pergunta; lista os parecidos.
     * @return array{0:string,1:array,2:array}|null texto, botões, atalhos
     */
    public static function fromBase(array $names, string $q): ?array
    {
        $ids = self::categoryIds($names);
        if (!$ids) {
            return null;
        }
        $found = array_values(array_filter(Search::query($q, 5, $ids), fn ($r) => (float) $r['coverage'] >= 0.34));
        if (!$found) {
            return null;
        }
        $best = Article::get((int) $found[0]['id']);
        if (!$best) {
            return null;
        }
        $t = $best['title'] . "\n";
        if (trim((string) $best['summary']) !== '') {
            $t .= trim($best['summary']) . "\n";
        }
        if (trim((string) $best['intro']) !== '') {
            $t .= "\n" . Text::excerpt($best['intro'], 420) . "\n";
        }
        foreach (array_slice($best['steps'], 0, 5) as $s) {
            $body = Text::excerpt((string) $s['body'], 260);
            $t .= "\n• " . ($s['title'] !== '' ? $s['title'] . ($body !== '' ? ': ' : '') : '') . $body;
        }
        if (count($best['steps']) > 5) {
            $t .= "\n• … (mais no artigo)";
        }
        $actions = [['kind' => 'app', 'label' => 'Abrir o artigo', 'icon' => 'ti-book', 'url' => Article::url((int) $best['id'])]];
        $chips = [];
        foreach (array_slice($found, 1, 3) as $r) {
            $chips[] = ['label' => mb_substr((string) $r['title'], 0, 44), 'icon' => 'ti-file-text', 'ask' => (string) $r['title']];
        }
        return [rtrim($t), $actions, $chips];
    }
}
