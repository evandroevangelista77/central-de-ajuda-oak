<?php

namespace GlpiPlugin\Ajuda;

use GlpiPlugin\Escalations\Api;

/**
 * Integração opcional com o plugin Escalations (sem ele, a Central funciona igual; a falta dele nunca quebra nada).
 * Hierarquia e níveis são definidos pelo administrador em Escalations → Hierarquias → Regras.
 */
class Escalation
{
    public const PLUGIN = 'ajuda';

    /** tipo => [rótulo, severidade padrão, descrição] */
    public const TYPES = [
        'artigo_vencido' => ['Artigo da base com revalidação vencida', 2, 'Artigo publicado cuja data de revalidação passou sem o responsável confirmar que continua certo.'],
        'artigo_reprovado' => ['Artigo com avaliação ruim', 2, 'Artigo publicado com muitas avaliações "não ajudou" no último mês.'],
    ];

    public static function enabled(): bool
    {
        return Settings::get('esc_on', '1') === '1' && class_exists(Api::class) && Api::available();
    }

    public static function registerTypes(): void
    {
        if (!self::enabled()) {
            return;
        }
        foreach (self::TYPES as $type => [$label, $sev, $desc]) {
            Api::registerType(self::PLUGIN, $type, $label, $sev, $desc);
        }
    }

    public static function resolve(string $type, string $key): void
    {
        if (self::enabled()) {
            try {
                Api::resolve(self::PLUGIN, $type, $key, 'Situação encerrada na Central de Ajuda.');
            } catch (\Throwable $e) {
            }
        }
    }

    /** Pede ao motor do Escalations para acompanhar o prazo de revalidação do artigo (escala ao consumir X% do prazo). */
    public static function track(int $articleId): void
    {
        if (!self::enabled()) {
            return;
        }
        $a = Db::row('articles', $articleId);
        if (!$a || $a['status'] !== 'published' || !$a['review_at']) {
            return;
        }
        try {
            self::registerTypes();
            Api::track(['plugin' => self::PLUGIN, 'type' => 'artigo_vencido', 'key' => (string) $articleId, 'title' => 'Revalidar artigo: ' . $a['title'], 'severity' => 2,
                'summary' => 'Prazo de revalidação do artigo A' . $articleId, 'facts' => ['Artigo' => 'A' . $articleId . ' · ' . $a['title'], 'Responsável' => Ui::userName((int) $a['owner_users_id'])],
                'url' => '/plugins/ajuda/front/editar.php?id=' . $articleId, 'entities_id' => 0, 'label' => self::TYPES['artigo_vencido'][0],
                'start_at' => $a['published_at'] ?: Db::now(), 'due_at' => $a['review_at'] . ' 23:59:59']);
        } catch (\Throwable $e) {
        }
    }

    /** Roda todo dia: artigos vencidos e mal avaliados. @return int escalonamentos abertos */
    public static function sync(): int
    {
        if (!self::enabled()) {
            return 0;
        }
        self::registerTypes();
        global $DB;
        $open = 0;
        foreach ($DB->request(['FROM' => Db::t('articles'), 'WHERE' => ['status' => 'published', 'review_at' => ['<', Db::today()]]]) as $a) {
            $days = (int) floor((time() - strtotime($a['review_at'])) / 86400);
            $open += self::escalate('artigo_vencido', (string) $a['id'], 'Revalidar artigo: ' . $a['title'], $days > 60 ? 3 : 2, [
                'Artigo' => 'A' . $a['id'] . ' · ' . $a['title'], 'Responsável' => Ui::userName((int) $a['owner_users_id']),
                'Revalidar até' => Ui::date($a['review_at']), 'Leituras' => (string) $a['views'],
            ], '/front/editar.php?id=' . $a['id'], (int) $a['owner_users_id']);
        }
        // mal avaliados: 5+ "não ajudou" e maioria negativa nos últimos 30 dias
        $f = ['from' => date('Y-m-d', strtotime('-30 days')), 'to' => Db::today(), 'cat' => 0];
        $yes = [];
        foreach (Stats::rows($f, 'helpful', 5000) as $r) {
            $yes[(int) $r['articles_id']] = ($yes[(int) $r['articles_id']] ?? 0) + 1;
        }
        $no = [];
        foreach (Stats::rows($f, 'not_helpful', 5000) as $r) {
            $no[(int) $r['articles_id']] = ($no[(int) $r['articles_id']] ?? 0) + 1;
        }
        foreach ($no as $id => $n) {
            $a = Db::row('articles', $id);
            if (!$a) {
                continue;
            }
            if ($n >= 5 && $n > ($yes[$id] ?? 0)) {
                $open += self::escalate('artigo_reprovado', (string) $id, 'Artigo mal avaliado: ' . $a['title'], 2, [
                    'Não ajudou (30 dias)' => (string) $n, 'Ajudou (30 dias)' => (string) ($yes[$id] ?? 0), 'Responsável' => Ui::userName((int) $a['owner_users_id']),
                ], '/front/editar.php?id=' . $id, (int) $a['owner_users_id']);
            } else {
                self::resolve('artigo_reprovado', (string) $id);
            }
        }
        return $open;
    }

    private static function escalate(string $type, string $key, string $title, int $sev, array $facts, string $url, int $owner = 0): int
    {
        try {
            $r = Api::escalate(['plugin' => self::PLUGIN, 'type' => $type, 'key' => $key, 'title' => $title, 'severity' => max(1, min(5, $sev)), 'summary' => $title,
                'facts' => $facts, 'url' => '/plugins/ajuda' . $url, 'entities_id' => 0, 'label' => self::TYPES[$type][0]] + ($owner ? ['users_id' => $owner] : []));
            return !empty($r['created']) ? 1 : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
