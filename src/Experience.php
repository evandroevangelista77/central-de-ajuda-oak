<?php

namespace GlpiPlugin\Ajuda;

/**
 * Experiência dos usuários com o assistente (Painel de indicadores → "Experiência dos usuários").
 *
 * 1) Nota da conversa (0 a 100), calculada no fim de cada interação: quando a pessoa diz que resolveu, quando a
 *    conversa vira chamado ou ideia, ou depois de 30 minutos sem mensagem nova. Leva em conta se resolveu sozinha,
 *    se o assistente achou o que ela pedia, quantas tentativas foram, se travou no passo a passo e se precisou de chamado.
 * 2) Nível de cada pessoa com o GLPI (Iniciante, Em adaptação, Autônomo, Avançado), pelas conversas dos últimos
 *    180 dias: quanto ela se vira sozinha, quanto pergunta de navegação básica (onde fica, trocar de área) e quanto
 *    usa recursos avançados (status de chamado, formulários, atalhos dos sistemas).
 */
class Experience
{
    /** Minutos sem mensagem para a conversa contar como encerrada. */
    public const IDLE_MIN = 30;

    /** Faixas da nota da conversa: [mínimo, rótulo, cor]. */
    public const BANDS = [[80, 'Ótima', '#22c55e'], [60, 'Boa', '#3b82f6'], [40, 'Regular', '#f59e0b'], [0, 'Ruim', '#ef4444']];

    /** Níveis com o GLPI: [mínimo, rótulo, cor, o que significa]. */
    public const LEVELS = [
        [75, 'Avançado', '#22c55e', 'Resolve sozinho e usa recursos avançados (status de chamados, formulários, atalhos dos sistemas).'],
        [55, 'Autônomo', '#3b82f6', 'Acha o que precisa com o assistente e raramente depende de chamado.'],
        [35, 'Em adaptação', '#f59e0b', 'Ainda pergunta como navegar e às vezes não encontra o que procura.'],
        [0, 'Iniciante', '#ef4444', 'Muitas dúvidas de navegação básica (onde fica, trocar de área); vale um treinamento.'],
    ];

    private const ADVANCED = ['status', 'form', 'field', 'app', 'catalog'];
    private const FOUND = ['article', 'app', 'form', 'field', 'status', 'taught', 'catalog', 'thanks', 'plugin'];

    /** Pergunta de navegação básica do GLPI? */
    public static function isNavigation(string $q): bool
    {
        return (bool) preg_match('/\b(troc\w*|mud\w*|escolh\w*|selecion\w*)\b.{0,15}\b(area|entidade|perfil|cliente)\b|\bonde (fica|ficam|acho|encontro|esta|estao)\b|'
            . '\bnao (acho|encontro|consigo achar)\b.{0,20}\b(area|tela|menu|entidade|opcao|botao)\b|\bo que e (uma )?(area|entidade)\b|\b(menu|tela inicial|pagina inicial|sair do glpi|meu perfil)\b|'
            . '\bpartes do sistema\b|\bcomo (navego|uso o glpi|acesso o glpi|entro)\b/u', Text::fold($q));
    }

    /** Faixa da nota: [rótulo, cor]. */
    public static function band(?int $score): array
    {
        if ($score === null) {
            return ['Em andamento', '#94a3b8'];
        }
        foreach (self::BANDS as [$min, $label, $color]) {
            if ($score >= $min) {
                return [$label, $color];
            }
        }
        return ['Ruim', '#ef4444'];
    }

    /** Nível: [rótulo, cor, significado]. */
    public static function level(int $p): array
    {
        foreach (self::LEVELS as [$min, $label, $color, $desc]) {
            if ($p >= $min) {
                return [$label, $color, $desc];
            }
        }
        return ['Iniciante', '#ef4444', self::LEVELS[3][3]];
    }

    /**
     * Calcula a nota de uma conversa. @return array{score:int, reasons:string[], nav:bool, adv:bool, none:int, questions:int}
     */
    public static function compute(int $convId): array
    {
        global $DB;
        $c = Db::row('conversations', $convId);
        $outcomes = [];
        foreach ($DB->request(['SELECT' => ['outcome'], 'FROM' => Db::t('events'), 'WHERE' => ['conversations_id' => $convId, 'type' => 'assist'], 'ORDER' => 'id']) as $r) {
            $outcomes[] = (string) $r['outcome'];
        }
        $questions = [];
        foreach (Db::rows('messages', ['conversations_id' => $convId, 'role' => 'user'], ['id']) as $m) {
            $questions[] = (string) $m['text'];
        }
        $score = 60;
        $why = [];
        $status = (string) ($c['status'] ?? 'open');
        if ($status === 'resolved') {
            $score += 30;
            $why[] = '+30 resolveu sem chamado';
        } elseif ($status === 'idea') {
            $score += 10;
            $why[] = '+10 virou ideia de melhoria';
        } elseif ($status === 'ticket' || (int) ($c['tickets_id'] ?? 0) > 0) {
            $score -= 10;
            $why[] = '-10 precisou de chamado';
        }
        $found = count(array_filter($outcomes, fn ($o) => in_array($o, self::FOUND, true)));
        if ($found) {
            $b = min(15, $found * 5);
            $score += $b;
            $why[] = "+$b o assistente achou o que foi pedido ($found vez(es))";
        }
        $none = count(array_filter($outcomes, fn ($o) => $o === 'none'));
        if ($none) {
            $p = min(36, $none * 12);
            $score -= $p;
            $why[] = "-$p não encontrou resposta ($none vez(es))";
        }
        $nq = count($questions);
        if ($nq > 6) {
            $score -= 10;
            $why[] = "-10 muitas tentativas ($nq mensagens)";
        }
        $gs = (string) ($c['guide_state'] ?? '');
        if ($gs === 'done') {
            $score += 5;
            $why[] = '+5 seguiu o passo a passo até o fim';
        } elseif ($gs === 'failed') {
            $score -= 10;
            $why[] = '-10 travou num passo do passo a passo';
        }
        $nav = (bool) array_filter($questions, [self::class, 'isNavigation']);
        $adv = (bool) array_intersect($outcomes, self::ADVANCED);
        return ['score' => max(0, min(100, $score)), 'reasons' => $why, 'nav' => $nav, 'adv' => $adv, 'none' => $none, 'questions' => $nq];
    }

    /** Fim de uma interação: calcula e guarda a nota da conversa. */
    public static function finish(int $convId): void
    {
        if ($convId <= 0 || !Db::row('conversations', $convId)) {
            return;
        }
        $r = self::compute($convId);
        Db::update('conversations', $convId, ['xp_score' => $r['score'], 'xp_reasons' => mb_substr(implode(' · ', $r['reasons']), 0, 500),
            'xp_nav' => $r['nav'] ? 1 : 0, 'xp_adv' => $r['adv'] ? 1 : 0, 'xp_at' => Db::now()]);
    }

    /** Encerra as conversas paradas há mais de 30 minutos (painel e ação automática). Devolve quantas. */
    public static function finishIdle(int $limit = 2000): int
    {
        global $DB;
        $n = 0;
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => Db::t('conversations'), 'WHERE' => ['xp_at' => null, 'messages' => ['>', 0],
            'date_mod' => ['<', date('Y-m-d H:i:s', time() - self::IDLE_MIN * 60)]], 'LIMIT' => $limit]) as $r) {
            self::finish((int) $r['id']);
            $n++;
        }
        return $n;
    }

    /** Chave de agrupamento de uma dúvida (sem acento, sem palavras vazias, em ordem). */
    public static function doubtKey(string $q): string
    {
        $t = array_unique(Text::terms($q));
        sort($t);
        return implode(' ', array_slice($t, 0, 6));
    }

    /**
     * Usuários com conversas no período: nota média, nível, principais dúvidas e as conversas.
     * @return array<int, array> por users_id, ordenado do nível mais baixo para o mais alto
     */
    public static function users(array $f, int $limit = 200): array
    {
        global $DB;
        self::finishIdle();
        $inPeriod = [];
        foreach ($DB->request(['SELECT' => ['users_id'], 'DISTINCT' => true, 'FROM' => Db::t('conversations'),
            'WHERE' => ['users_id' => ['>', 0], 'messages' => ['>', 0], 'date_creation' => ['>=', $f['from'] . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]]]) as $r) {
            $inPeriod[] = (int) $r['users_id'];
        }
        if (!$inPeriod) {
            return [];
        }
        $since = date('Y-m-d', strtotime($f['to'] . ' -180 days'));
        $out = [];
        foreach ($DB->request(['FROM' => Db::t('conversations'), 'WHERE' => ['users_id' => array_slice($inPeriod, 0, $limit), 'messages' => ['>', 0],
            'date_creation' => ['>=', $since . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]], 'ORDER' => 'date_creation DESC']) as $c) {
            $u = (int) $c['users_id'];
            $out[$u] ??= ['uid' => $u, 'convs' => [], 'period' => []];
            $out[$u]['convs'][] = $c;
            if ($c['date_creation'] >= $f['from'] . ' 00:00:00') {
                $out[$u]['period'][] = $c;
            }
        }
        foreach ($out as $u => &$x) {
            $all = $x['convs'];
            $scored = array_filter($all, fn ($c) => $c['xp_score'] !== null);
            $n = max(1, count($scored));
            $good = count(array_filter($scored, fn ($c) => (int) $c['xp_score'] >= 70));
            $nav = count(array_filter($scored, fn ($c) => (int) $c['xp_nav']));
            $adv = count(array_filter($scored, fn ($c) => (int) $c['xp_adv']));
            $bad = count(array_filter($scored, fn ($c) => (int) $c['xp_score'] < 40));
            $p = 50 + 30 * ($good / $n - 0.5) - 35 * ($nav / $n) - 15 * ($bad / $n) + 20 * ($adv / $n) + min(10, count($scored));
            $x['proficiency'] = (int) round(max(0, min(100, $p)));
            $x['level'] = self::level($x['proficiency']);
            $x['few'] = count($scored) < 3;
            $ps = array_filter($x['period'], fn ($c) => $c['xp_score'] !== null);
            $x['avg'] = $ps ? (int) round(array_sum(array_map(fn ($c) => (int) $c['xp_score'], $ps)) / count($ps)) : null;
            $x['n'] = count($x['period']);
            $x['resolved'] = count(array_filter($x['period'], fn ($c) => $c['status'] === 'resolved'));
            $x['tickets'] = count(array_filter($x['period'], fn ($c) => $c['status'] === 'ticket' || (int) $c['tickets_id'] > 0));
            $x['last'] = (string) ($x['period'][0]['date_creation'] ?? '');
            // principais dúvidas da pessoa no período
            $d = [];
            foreach ($x['period'] as $c) {
                $q = trim((string) $c['first_question']);
                if ($q === '') {
                    continue;
                }
                $k = self::doubtKey($q) ?: mb_strtolower($q);
                $d[$k] ??= ['text' => $q, 'n' => 0];
                $d[$k]['n']++;
            }
            uasort($d, fn ($a, $b) => $b['n'] <=> $a['n']);
            $x['doubts'] = array_slice(array_values($d), 0, 3);
            $x['name'] = Ui::userName($u);
        }
        unset($x);
        uasort($out, fn ($a, $b) => [$a['proficiency'], $b['n']] <=> [$b['proficiency'], $a['n']]);
        return $out;
    }

    /** Principais dúvidas do período (todas as pessoas). @return array<int, array{text:string,n:int,users:int,avg:?int,none:int}> */
    public static function doubts(array $f, int $limit = 10): array
    {
        global $DB;
        $d = [];
        foreach ($DB->request(['SELECT' => ['users_id', 'first_question', 'xp_score', 'status'], 'FROM' => Db::t('conversations'), 'WHERE' => ['messages' => ['>', 0],
            'date_creation' => ['>=', $f['from'] . ' 00:00:00'], ['date_creation' => ['<=', $f['to'] . ' 23:59:59']]]]) as $c) {
            $q = trim((string) $c['first_question']);
            if ($q === '') {
                continue;
            }
            $k = self::doubtKey($q) ?: mb_strtolower($q);
            $d[$k] ??= ['text' => $q, 'n' => 0, 'users' => [], 'scores' => [], 'ticket' => 0];
            $d[$k]['n']++;
            $d[$k]['users'][(int) $c['users_id']] = true;
            if ($c['xp_score'] !== null) {
                $d[$k]['scores'][] = (int) $c['xp_score'];
            }
            $d[$k]['ticket'] += $c['status'] === 'ticket' ? 1 : 0;
        }
        uasort($d, fn ($a, $b) => [$b['n'], count($b['users'])] <=> [$a['n'], count($a['users'])]);
        return array_map(fn ($x) => ['text' => $x['text'], 'n' => $x['n'], 'users' => count($x['users']), 'ticket' => $x['ticket'],
            'avg' => $x['scores'] ? (int) round(array_sum($x['scores']) / count($x['scores'])) : null], array_slice(array_values($d), 0, $limit));
    }
}
