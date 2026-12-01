<?php

namespace GlpiPlugin\Ajuda;

/**
 * Treino do assistente: o administrador diz o destino certo de uma pergunta (um artigo, um sistema, um sinônimo
 * ou "ignorar") e o assistente passa a usar esse destino para ela e para as perguntas parecidas.
 *
 * Cada ensino guarda a "chave" da pergunta: os termos normalizados (sem acento, sem palavras vazias, verbos no
 * infinitivo) em ordem alfabética. "Onde eu peço férias?" e "pedir as férias, onde?" têm a mesma chave.
 * Pergunta parecida = termos em comum com uma chave ensinada (índice de Jaccard ≥ 0,6, com pelo menos 2 termos).
 */
class Teach
{
    public const TYPES = [
        'article' => ['Leva a um artigo', '#3b82f6', 'ti-file-text'],
        'app'     => ['Leva a um sistema', '#8b5cf6', 'ti-apps'],
        'synonym' => ['Virou sinônimo', '#14b8a6', 'ti-arrows-left-right'],
        'ignore'  => ['Ignorada', '#94a3b8', 'ti-eye-off'],
    ];
    public const SIMILAR = 0.6;

    private static ?array $rules = null;

    /** Chave de uma pergunta. */
    public static function key(string $text): string
    {
        $t = Apps::norm($text);
        sort($t);
        return mb_substr(implode(' ', $t), 0, 255);
    }

    /** Todos os ensinos (chave => linha). */
    public static function rules(): array
    {
        if (self::$rules === null) {
            self::$rules = [];
            foreach (Db::rows('teach') as $r) {
                self::$rules[(string) $r['qkey']] = $r;
            }
        }
        return self::$rules;
    }

    public static function reset(): void
    {
        self::$rules = null;
    }

    /** Ensino que vale para a pergunta (exato ou parecido), ou null. Sinônimos não entram: já agem na busca. */
    public static function find(string $text): ?array
    {
        $key = self::key($text);
        if ($key === '') {
            return null;
        }
        $rules = self::rules();
        if (isset($rules[$key]) && $rules[$key]['target_type'] !== 'synonym') {
            return $rules[$key];
        }
        $mine = explode(' ', $key);
        if (count($mine) < 2) {
            return null;
        }
        $best = null;
        $bestScore = 0.0;
        foreach ($rules as $k => $r) {
            if ($r['target_type'] === 'synonym') {
                continue;
            }
            $theirs = explode(' ', (string) $k);
            if (count($theirs) < 2) {
                continue;
            }
            $inter = count(array_intersect($mine, $theirs));
            $score = $inter / count(array_unique(array_merge($mine, $theirs)));
            if ($score > $bestScore) {
                $best = $r;
                $bestScore = $score;
            }
        }
        return $bestScore >= self::SIMILAR ? $best : null;
    }

    /** Registra que o ensino foi usado (para mostrar na tela quantas vezes ajudou). */
    public static function used(array $rule): void
    {
        global $DB;
        $DB->update(Db::t('teach'), ['hits' => new \Glpi\DBAL\QueryExpression('`hits` + 1')], ['id' => (int) $rule['id']]);
    }

    /**
     * Grava (ou troca) o destino de uma pergunta.
     *
     * @param string $type   article | app | synonym | ignore
     * @param string $target id do artigo, "chave do sistema" ou "chave|Atalho", ou o grupo de sinônimos
     */
    public static function save(string $question, string $type, string $target): array
    {
        $question = Db::text($question, 255);
        $key = self::key($question);
        if ($key === '') {
            throw new RuleException('A pergunta não tem palavras que o assistente reconheça.');
        }
        if (!isset(self::TYPES[$type])) {
            throw new RuleException('Escolha o que fazer com a pergunta.');
        }
        if ($type === 'article') {
            $a = Article::get((int) $target);
            if (!$a || $a['status'] !== 'published') {
                throw new RuleException('Escolha um artigo publicado.');
            }
            $target = (string) (int) $a['id'];
        } elseif ($type === 'app') {
            [$app, $sc] = array_pad(explode('|', $target, 2), 2, '');
            $cat = Apps::catalog();
            if (!isset($cat[$app])) {
                throw new RuleException('Escolha um sistema do catálogo.');
            }
            if ($sc !== '' && !in_array($sc, array_column($cat[$app]['shortcuts'], 'label'), true)) {
                $sc = '';
            }
            $target = $app . ($sc !== '' ? '|' . $sc : '');
        } elseif ($type === 'synonym') {
            $terms = array_values(array_unique(array_filter(array_map(fn ($t) => Db::text($t, 60), explode(',', $target)))));
            if (count($terms) < 2) {
                throw new RuleException('Um sinônimo precisa de pelo menos duas palavras separadas por vírgula (ex.: lento, travando).');
            }
            $target = implode(', ', $terms);
            Db::insert('synonyms', ['terms' => $target, 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
            Search::resetSynonyms();
        } else {
            $target = '';
        }
        $row = Db::rows('teach', ['qkey' => $key], ['id ASC'], 1)[0] ?? null;
        $data = ['query' => $question, 'target_type' => $type, 'target' => $target, 'users_id' => (int) \Session::getLoginUserID(), 'date_mod' => Db::now()];
        if ($row) {
            Db::update('teach', (int) $row['id'], $data);
            $id = (int) $row['id'];
        } else {
            $id = Db::insert('teach', $data + ['qkey' => $key, 'hits' => 0, 'date_creation' => Db::now()]);
        }
        self::reset();
        Db::insert('audit', ['action' => 'teach_' . $type, 'itemtype' => 'teach', 'items_id' => $id, 'users_id' => (int) \Session::getLoginUserID(),
            'details' => mb_substr($question . ' → ' . $target, 0, 1000), 'date_creation' => Db::now()]);
        return Db::row('teach', $id);
    }

    public static function delete(int $id): void
    {
        Db::delete('teach', ['id' => $id]);
        self::reset();
    }

    /** Texto curto do destino ("RH › Férias", "Artigo: Como ...", "lento, travando"). */
    public static function label(array $rule): string
    {
        switch ($rule['target_type']) {
            case 'article':
                $a = Article::get((int) $rule['target']);
                return 'Artigo: ' . ($a['title'] ?? '#' . (int) $rule['target'] . ' (apagado)');
            case 'app':
                [$app, $sc] = array_pad(explode('|', (string) $rule['target'], 2), 2, '');
                $cat = Apps::catalog();
                return ($cat[$app]['name'] ?? $app) . ($sc !== '' ? ' › ' . $sc : '');
            case 'synonym':
                return 'Sinônimos: ' . $rule['target'];
            default:
                return 'Ignorada';
        }
    }

    /** Ensino de sistema no formato de Apps::match() (para o assistente e a busca), se o sistema estiver liberado para o usuário. */
    public static function appHit(array $rule): ?array
    {
        [$app, $sc] = array_pad(explode('|', (string) $rule['target'], 2), 2, '');
        $vis = Apps::visible();
        if (!isset($vis[$app])) {
            return null;
        }
        $short = null;
        foreach ($vis[$app]['shortcuts'] as $s) {
            if ($s['label'] === $sc) {
                $short = $s;
            }
        }
        return ['app' => $vis[$app], 'score' => 99, 'shortcut' => $short];
    }

    /** Ensino de artigo no formato de Search::query(), se o artigo estiver publicado e visível para o usuário. */
    public static function articleHit(array $rule): ?array
    {
        $a = Article::get((int) $rule['target']);
        if (!$a || $a['status'] !== 'published' || !Access::canRead($a)) {
            return null;
        }
        return $a + ['score' => 999, 'coverage' => 1.0];
    }

    /** O que o assistente responderia hoje para a pergunta (sem gravar nada): para a tela de treino. */
    public static function preview(string $q): array
    {
        $rule = self::find($q);
        if ($rule && $rule['target_type'] !== 'ignore') {
            return ['taught', self::label($rule)];
        }
        if (Apps::isCatalogQuestion($q)) {
            return ['app', 'Lista os sistemas liberados'];
        }
        $m = Apps::match($q, 1);
        if ($m) {
            return ['app', $m[0]['app']['name'] . ($m[0]['shortcut'] ? ' › ' . $m[0]['shortcut']['label'] : '')];
        }
        $r = array_values(array_filter(Search::query($q, 3), fn ($x) => $x['coverage'] >= 0.34));
        if ($r) {
            return ['article', 'Artigo: ' . $r[0]['title']];
        }
        return ['none', 'Não encontra nada'];
    }

    public const STATUS = [
        'pending'  => ['Sem resposta', '#ef4444'],
        'answered' => ['Respondidas (conferir)', '#f59e0b'],
        'taught'   => ['Ensinadas', '#22c55e'],
        'ignored'  => ['Ignoradas', '#94a3b8'],
    ];
    public const CHANNELS = ['assistant' => 'Assistente', 'portal' => 'Busca do portal', 'native' => 'Formulário nativo de chamado'];

    /**
     * Perguntas e buscas do período, agrupadas pela chave: quantas vezes, quantas pessoas, última vez, como foram
     * respondidas e a situação no treino.
     *
     * @param array $f from, to (Y-m-d), channel, status, q
     */
    public static function questions(array $f): array
    {
        global $DB;
        $where = ['type' => ['assist', 'search', 'search_empty'], 'NOT' => ['query' => null], 'date_creation' => ['>=', $f['from'] . ' 00:00:00'],
            ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]];
        if ($f['channel'] === 'assistant') {
            $where['type'] = 'assist';
        } elseif (isset(self::CHANNELS[$f['channel']])) {
            $where['type'] = ['search', 'search_empty'];
            $where['channel'] = $f['channel'];
        }
        $groups = [];
        foreach ($DB->request(['FROM' => Db::t('events'), 'WHERE' => $where, 'ORDER' => ['id DESC'], 'LIMIT' => 20000]) as $e) {
            $key = self::key((string) $e['query']);
            if ($key === '') {
                continue;
            }
            $out = (string) ($e['outcome'] ?? '');
            if ($out === '') {
                $out = $e['type'] === 'search_empty' ? 'none' : ((int) $e['hits'] > 0 ? 'article' : 'none');
            }
            $g = &$groups[$key];
            if (!isset($g)) {
                $g = ['key' => $key, 'query' => (string) $e['query'], 'n' => 0, 'users' => [], 'last' => $e['date_creation'], 'last_outcome' => $out, 'none' => 0,
                    'channels' => [], 'conv' => (int) $e['conversations_id']];
            }
            $g['n']++;
            $g['users'][(int) $e['users_id']] = true;
            $g['none'] += $out === 'none' ? 1 : 0;
            $g['channels'][$e['type'] === 'assist' ? 'assistant' : (string) $e['channel']] = true;
            unset($g);
        }
        $rules = self::rules();
        $out = [];
        foreach ($groups as $key => $g) {
            $rule = $rules[$key] ?? null;
            $similar = $rule ? null : self::find($g['query']);
            if ($rule) {
                $g['status'] = $rule['target_type'] === 'ignore' ? 'ignored' : 'taught';
            } elseif ($similar && $similar['target_type'] !== 'ignore') {
                $g['status'] = 'taught';
            } else {
                $g['status'] = $g['last_outcome'] === 'none' ? 'pending' : 'answered';
            }
            $g['rule'] = $rule;
            $g['similar'] = $similar;
            if ($f['status'] !== '' && $g['status'] !== $f['status']) {
                continue;
            }
            if ($f['q'] !== '' && !str_contains(Text::fold($g['query']), Text::fold($f['q']))) {
                continue;
            }
            $out[] = $g;
        }
        $order = ['pending' => 0, 'answered' => 1, 'taught' => 2, 'ignored' => 3];
        usort($out, fn ($a, $b) => [$order[$a['status']], -$a['n'], $b['last']] <=> [$order[$b['status']], -$b['n'], $a['last']]);
        return $out;
    }

    /** Opções de destino "sistema" para os formulários: chave => nome, chave|atalho => nome › atalho. */
    public static function appOptions(): array
    {
        $opt = [];
        foreach (Apps::catalog() as $k => $a) {
            if ($a['plugin'] !== null && !\Plugin::isPluginActive((string) $a['plugin'])) {
                continue;
            }
            $opt[$k] = $a['name'];
            foreach ($a['shortcuts'] as $sc) {
                $opt[$k . '|' . $sc['label']] = $a['name'] . ' › ' . $sc['label'];
            }
        }
        return $opt;
    }

    /** Artigos publicados (id => título) para os formulários. */
    public static function articleOptions(): array
    {
        $opt = [];
        foreach (Db::rows('articles', ['status' => 'published'], ['title ASC']) as $a) {
            $opt[(int) $a['id']] = $a['title'];
        }
        return $opt;
    }

    /** Grava as palavras-chave dos sistemas (vazio ou igual ao catálogo = volta ao padrão). */
    public static function saveKeywords(array $in): int
    {
        $cat = Apps::catalog();
        $cur = json_decode((string) Settings::get('apps_kw'), true);
        $cur = is_array($cur) ? $cur : [];
        $n = 0;
        foreach ($in as $k => $text) {
            if (!isset($cat[$k])) {
                continue;
            }
            $words = array_values(array_unique(array_filter(array_map(fn ($w) => mb_strtolower(Db::text($w, 80)), explode(',', (string) $text)))));
            $default = array_map('mb_strtolower', $cat[$k]['keywords_default'] ?? $cat[$k]['keywords']);
            if (!$words || $words == $default) {
                unset($cur[$k]);
            } else {
                $cur[$k] = $words;
                $n++;
            }
        }
        Settings::set(['apps_kw' => $cur ? json_encode($cur, JSON_UNESCAPED_UNICODE) : '']);
        return $n;
    }
}
