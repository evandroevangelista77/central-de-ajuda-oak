<?php

namespace GlpiPlugin\Ajuda;

/**
 * Artigo da base própria: título, resumo, público, palavras-chave, introdução, passos numerados, observações,
 * responsável e data de revalidação. Ciclo de vida: rascunho → em revisão → publicado → arquivado;
 * cada publicação guarda uma versão (instantâneo) para o histórico.
 */
class Article
{
    public const STATUS = [
        'draft' => ['Rascunho', '#94a3b8', 'ti-pencil'],
        'review' => ['Em revisão', '#f59e0b', 'ti-eye-check'],
        'published' => ['Publicado', '#22c55e', 'ti-circle-check'],
        'archived' => ['Arquivado', '#64748b', 'ti-archive'],
    ];

    public const AUDIENCE = ['user' => 'Usuário final', 'tech' => 'Técnico (interno)'];

    public static function get(int $id): ?array
    {
        $a = Db::row('articles', $id);
        if (!$a) {
            return null;
        }
        $a['steps'] = Db::rows('steps', ['articles_id' => $id], ['rank ASC', 'id ASC']);
        return $a;
    }

    public static function url(int $id): string
    {
        return Menu::url('/front/artigo.php?id=' . $id);
    }

    public static function statusLabel(string $s): string
    {
        return self::STATUS[$s][0] ?? $s;
    }

    public static function statusColor(string $s): string
    {
        return self::STATUS[$s][1] ?? '#94a3b8';
    }

    /** Condição SQL dos artigos que o usuário atual pode ver no portal. */
    public static function visibleWhere(): array
    {
        $w = ['status' => 'published'];
        if (!Access::canSeeTech()) {
            $w['audience'] = 'user';
        }
        // perfis do GLPI que podem ver ('' = todos); quem mantém a base vê todos
        if (!Access::canWrite() && !Access::canPublish()) {
            $p = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
            $w['AND'] = ['OR' => [['profiles' => ''], ['profiles' => (string) $p], ['profiles' => ['LIKE', "$p,%"]], ['profiles' => ['LIKE', "%,$p"]], ['profiles' => ['LIKE', "%,$p,%"]]]];   // chave 'AND' (e não numérica) para não se perder ao somar com outras condições
        }
        return $w;
    }

    /** Texto completo do artigo (para índice, IA e classificador). */
    public static function fullText(array $a, bool $withSteps = true): string
    {
        $t = $a['title'] . "\n" . $a['summary'] . "\n" . $a['keywords'] . "\n" . $a['intro'];
        if ($withSteps) {
            foreach ($a['steps'] ?? Db::rows('steps', ['articles_id' => (int) $a['id']], ['rank ASC']) as $s) {
                $t .= "\n" . $s['title'] . "\n" . $s['body'];
            }
        }
        return $t . "\n" . $a['outro'];
    }

    /**
     * Cria ou altera um artigo. $steps = [['title' => .., 'body' => ..], ...].
     * $action: draft (salvar), review (enviar para revisão) ou publish (publicar, exige o direito).
     */
    public static function save(int $id, array $in, array $steps, string $action = 'draft'): int
    {
        $title = Db::text($in['title'] ?? '', 255);
        if (mb_strlen($title) < 5) {
            throw new RuleException('Dê um título claro ao artigo (pelo menos 5 caracteres), do jeito que o usuário procuraria.');
        }
        $cat = (int) ($in['categories_id'] ?? 0);
        if (!$cat || !Category::get($cat)) {
            throw new RuleException('Escolha a categoria do artigo.');
        }
        $clean = [];
        foreach ($steps as $s) {
            $st = Db::text($s['title'] ?? '', 255);
            $sb = Db::text($s['body'] ?? '', 20000);
            if ($st !== '' || $sb !== '') {
                $clean[] = ['title' => $st, 'body' => $sb];
            }
        }
        $intro = Db::text($in['intro'] ?? '', 20000);
        if (!$clean && $intro === '') {
            throw new RuleException('Escreva a introdução ou pelo menos um passo.');
        }
        $old = $id ? Db::row('articles', $id) : null;
        if ($id && !$old) {
            throw new RuleException('Artigo não encontrado.');
        }
        $uid = (int) \Session::getLoginUserID();
        $review = Db::date($in['review_at'] ?? '');
        $data = [
            'categories_id' => $cat, 'title' => $title, 'summary' => Db::text($in['summary'] ?? '', 500),
            'audience' => ($in['audience'] ?? 'user') === 'tech' ? 'tech' : 'user', 'keywords' => Db::text($in['keywords'] ?? '', 4000),
            'intro' => $intro, 'outro' => Db::text($in['outro'] ?? '', 20000), 'owner_users_id' => (int) ($in['owner_users_id'] ?? 0) ?: ($old['owner_users_id'] ?? $uid),
            'review_at' => $review, 'is_pinned' => empty($in['is_pinned']) ? 0 : 1,
            'illustration' => isset(Illustration::options()[$in['illustration'] ?? '']) ? (string) $in['illustration'] : '', 'updated_by' => $uid, 'date_mod' => Db::now(),
            'template_id' => Template::get((int) ($in['template_id'] ?? 0)) ? (int) $in['template_id'] : 0,
            'profiles' => implode(',', Template::ids(implode(',', array_map('strval', (array) ($in['profiles'] ?? []))))),
        ];
        if ($id) {
            Db::update('articles', $id, $data);
        } else {
            $id = Db::insert('articles', $data + ['status' => 'draft', 'created_by' => $uid, 'source' => (string) ($in['source'] ?? 'manual'),
                'source_id' => (int) ($in['source_id'] ?? 0), 'date_creation' => Db::now()]);
        }
        Db::delete('steps', ['articles_id' => $id]);
        foreach ($clean as $i => $s) {
            Db::insert('steps', ['articles_id' => $id, 'rank' => $i + 1, 'title' => $s['title'], 'body' => $s['body']]);
        }
        $related = array_values(array_unique(array_filter(array_map('intval', (array) ($in['related'] ?? [])), fn ($r) => $r > 0 && $r !== $id)));
        Db::delete('related', ['articles_id' => $id]);
        foreach (array_slice($related, 0, 10) as $r) {
            Db::insert('related', ['articles_id' => $id, 'related_id' => $r]);
        }

        if ($action === 'publish') {
            self::setStatus($id, 'published');
        } elseif ($action === 'review') {
            self::setStatus($id, 'review');
        } elseif ($old && $old['status'] === 'published' && !Access::canPublish()) {
            // quem não publica e altera um artigo publicado manda a alteração para revisão
            self::setStatus($id, 'review', 'Alterado por quem não publica: aguardando revisão.');
        }
        Search::index($id);
        Db::audit($old ? 'article_update' : 'article_create', 'article', $id, ['action' => $action]);
        return $id;
    }

    public static function setStatus(int $id, string $status, string $note = ''): void
    {
        $a = self::get($id);
        if (!$a || !isset(self::STATUS[$status])) {
            throw new RuleException('Artigo ou situação inválida.');
        }
        if (in_array($status, ['published', 'archived'], true) && !Access::canPublish() && !defined('AJUDA_CLI')) {
            throw new RuleException('Você não tem o direito de publicar ou arquivar artigos (Perfis → Central de Ajuda → Publicar).');
        }
        $data = ['status' => $status, 'date_mod' => Db::now(), 'review_note' => $note !== '' ? mb_substr($note, 0, 500) : null];
        if ($status === 'published') {
            $hadVersion = (int) countElementsInTable(Db::t('versions'), ['articles_id' => $id]);
            $data['version'] = $hadVersion ? (int) $a['version'] + 1 : 1;
            $data['published_at'] = Db::now();
            if (!$a['review_at'] || $a['review_at'] <= Db::today()) {
                $data['review_at'] = date('Y-m-d', strtotime('+' . max(1, Settings::int('review_months')) . ' months'));
            }
            $snap = $a;
            unset($snap['views'], $snap['helpful_yes'], $snap['helpful_no'], $snap['deflected']);
            Db::insert('versions', ['articles_id' => $id, 'version' => $data['version'], 'data' => json_encode($snap, JSON_UNESCAPED_UNICODE),
                'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'users_id' => (int) \Session::getLoginUserID(), 'date_creation' => Db::now()]);
            Escalation::resolve('artigo_vencido', (string) $id);
        }
        Db::update('articles', $id, $data);
        if ($status === 'published') {
            Escalation::track($id);
        } elseif ($a['status'] === 'published') {
            Escalation::resolve('artigo_vencido', (string) $id);   // saiu de publicado: não há mais o que revalidar
        }
        Db::audit('article_status', 'article', $id, ['status' => $status, 'note' => $note]);
    }

    /** Revalidar: o responsável confirma que o artigo continua certo (empurra a data de revalidação). */
    public static function revalidate(int $id): void
    {
        $a = Db::row('articles', $id);
        if (!$a) {
            throw new RuleException('Artigo não encontrado.');
        }
        Db::update('articles', $id, ['review_at' => date('Y-m-d', strtotime('+' . max(1, Settings::int('review_months')) . ' months')), 'date_mod' => Db::now(), 'updated_by' => (int) \Session::getLoginUserID()]);
        Escalation::resolve('artigo_vencido', (string) $id);
        Escalation::track($id);
        Db::audit('article_revalidate', 'article', $id);
    }

    public static function delete(int $id): void
    {
        foreach (['steps', 'versions', 'terms'] as $t) {
            Db::delete($t, ['articles_id' => $id]);
        }
        Db::delete('related', ['OR' => [['articles_id' => $id], ['related_id' => $id]]]);
        Db::delete('articles', ['id' => $id]);
        Escalation::resolve('artigo_vencido', (string) $id);
        Db::audit('article_delete', 'article', $id);
    }

    /** Leitura registrada (uma por usuário a cada 30 minutos). */
    public static function view(int $id, string $channel = 'portal'): void
    {
        global $DB;
        $uid = (int) \Session::getLoginUserID();
        $recent = countElementsInTable(Db::t('events'), ['type' => 'view', 'articles_id' => $id, 'users_id' => $uid, 'date_creation' => ['>', date('Y-m-d H:i:s', time() - 1800)]]);
        if ($recent) {
            return;
        }
        $DB->update(Db::t('articles'), ['views' => new \Glpi\DBAL\QueryExpression('`views` + 1')], ['id' => $id]);
        Stats::event('view', ['articles_id' => $id, 'channel' => $channel]);
    }

    /** "Foi útil?" sim/não; "sim" também conta como chamado evitado. */
    public static function feedback(int $id, bool $yes, string $channel = 'portal'): void
    {
        global $DB;
        $col = $yes ? 'helpful_yes' : 'helpful_no';
        $set = [$col => new \Glpi\DBAL\QueryExpression("`$col` + 1")];
        if ($yes) {
            $set['deflected'] = new \Glpi\DBAL\QueryExpression('`deflected` + 1');
        }
        $DB->update(Db::t('articles'), $set, ['id' => $id]);
        Stats::event($yes ? 'helpful' : 'not_helpful', ['articles_id' => $id, 'channel' => $channel]);
        if ($yes) {
            Stats::event('deflected', ['articles_id' => $id, 'channel' => $channel]);
        }
    }

    /** Relacionados: os escolhidos pelo autor e, para completar, os mais vistos da mesma categoria. */
    public static function related(array $a, int $limit = 5): array
    {
        global $DB;
        $ids = array_map(fn ($r) => (int) $r['related_id'], Db::rows('related', ['articles_id' => (int) $a['id']]));
        $out = [];
        if ($ids) {
            foreach ($DB->request(['FROM' => Db::t('articles'), 'WHERE' => ['id' => $ids] + self::visibleWhere()]) as $r) {
                $out[(int) $r['id']] = $r;
            }
        }
        if (count($out) < $limit) {
            foreach ($DB->request(['FROM' => Db::t('articles'), 'WHERE' => ['categories_id' => (int) $a['categories_id'], 'NOT' => ['id' => array_merge([(int) $a['id']], array_keys($out))]] + self::visibleWhere(),
                'ORDER' => ['views DESC'], 'LIMIT' => $limit - count($out)]) as $r) {
                $out[(int) $r['id']] = $r;
            }
        }
        return array_values($out);
    }

    /** Mais vistos (portal). */
    public static function popular(int $limit = 8, ?array $categories = null): array
    {
        global $DB;
        $w = self::visibleWhere();
        if ($categories !== null) {
            $w['categories_id'] = $categories ?: [0];
        }
        return iterator_to_array($DB->request(['FROM' => Db::t('articles'), 'WHERE' => $w, 'ORDER' => ['is_pinned DESC', 'views DESC', 'helpful_yes DESC'], 'LIMIT' => $limit]), false);
    }

    public static function recent(int $limit = 5): array
    {
        global $DB;
        return iterator_to_array($DB->request(['FROM' => Db::t('articles'), 'WHERE' => self::visibleWhere(), 'ORDER' => ['published_at DESC'], 'LIMIT' => $limit]), false);
    }

    /** Rascunho a partir da solução de um chamado (o técnico revisa e publica). */
    public static function fromTicket(int $ticketId): int
    {
        global $DB;
        $t = new \Ticket();
        if (!$t->getFromDB($ticketId)) {
            throw new RuleException('Chamado não encontrado.');
        }
        $exists = Db::rows('articles', ['source' => 'ticket', 'source_id' => $ticketId], ['id ASC'], 1);
        if ($exists) {
            return (int) $exists[0]['id'];
        }
        $sol = $DB->request(['FROM' => 'glpi_itilsolutions', 'WHERE' => ['itemtype' => 'Ticket', 'items_id' => $ticketId], 'ORDER' => ['id DESC'], 'LIMIT' => 1])->current();
        $content = $sol ? Text::excerpt($sol['content'], 20000) : '';
        $portal = Category::byItil((int) $t->fields['itilcategories_id']);
        $cat = $portal ? (int) $portal['id'] : (int) (array_key_first(Category::options()) ?? 0);
        if (!$cat) {
            throw new RuleException('Cadastre ao menos uma categoria do portal antes (Central de Ajuda → Categorias).');
        }
        $steps = [];
        foreach (preg_split('/(?:\r?\n)+|(?<=\.)\s+(?=\d+[\.\)]\s)/', $content) as $line) {
            $line = trim(preg_replace('/^\d+[\.\)]\s*/', '', $line));
            if ($line !== '') {
                $steps[] = ['title' => '', 'body' => $line];
            }
        }
        return self::save(0, [
            'title' => Text::excerpt($t->fields['name'], 255), 'categories_id' => $cat, 'audience' => 'user',
            'summary' => 'Criado a partir do chamado #' . $ticketId . '. Revise o texto antes de publicar.',
            'intro' => Text::excerpt($t->fields['content'], 2000), 'keywords' => '', 'source' => 'ticket', 'source_id' => $ticketId,
        ], array_slice($steps ?: [['title' => '', 'body' => $content ?: 'Descreva aqui a solução.']], 0, 30), 'draft');
    }
}
