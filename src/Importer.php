<?php

namespace GlpiPlugin\Ajuda;

/**
 * Importa, uma única vez, os artigos da base nativa do GLPI (glpi_knowbaseitems) para a base própria.
 * Idempotente: um artigo já importado (origem "glpi" + id) é ignorado. Listas numeradas viram passos.
 * A partir daí a base oficial é a da Central; a nativa fica como histórico.
 */
class Importer
{
    public static function pending(): int
    {
        global $DB;
        $done = array_map(fn ($r) => (int) $r['source_id'], Db::rows('articles', ['source' => 'glpi']));
        $w = $done ? ['NOT' => ['id' => $done]] : [];
        return (int) countElementsInTable('glpi_knowbaseitems', $w);
    }

    /** @return array{imported:int, skipped:int} */
    public static function run(int $categoryId, string $status = 'review', string $audience = 'user'): array
    {
        global $DB;
        if (!Category::get($categoryId)) {
            throw new RuleException('Escolha a categoria do portal que vai receber os artigos importados (depois você os move).');
        }
        $status = in_array($status, ['draft', 'review', 'published'], true) ? $status : 'review';
        $done = array_flip(array_map(fn ($r) => (int) $r['source_id'], Db::rows('articles', ['source' => 'glpi'])));
        $imported = $skipped = 0;
        foreach ($DB->request(['FROM' => 'glpi_knowbaseitems', 'ORDER' => ['id ASC']]) as $k) {
            if (isset($done[(int) $k['id']])) {
                $skipped++;
                continue;
            }
            [$intro, $steps] = self::split((string) $k['answer']);
            $title = trim(Text::excerpt((string) $k['name'], 255));
            if (mb_strlen($title) < 5) {
                $title = 'Artigo da base do GLPI: ' . ($title !== '' ? $title : '#' . $k['id']);
            }
            try {
            $id = Article::save(0, [
                'title' => $title, 'categories_id' => $categoryId, 'audience' => $audience,
                'summary' => Text::excerpt((string) ($k['description'] ?? ''), 300), 'intro' => $intro ?: ($steps ? '' : 'Conteúdo importado.'),
                'keywords' => (int) $k['is_faq'] ? 'faq' : '', 'source' => 'glpi', 'source_id' => (int) $k['id'],
            ], $steps, 'draft');
            if ($status !== 'draft') {
                Article::setStatus($id, $status, 'Importado da base nativa do GLPI (#' . $k['id'] . ').');
            }
            Db::update('articles', $id, ['views' => (int) $k['view']]);
            $imported++;
            } catch (\Throwable $e) {
                // um artigo com problema (sem conteúdo, texto quebrado...) não impede os outros
                $skipped++;
            }
        }
        Db::audit('import_glpi', 'article', 0, ['imported' => $imported, 'skipped' => $skipped]);
        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /** HTML da resposta → [introdução em texto, passos] (a primeira lista numerada vira passos). */
    public static function split(string $html): array
    {
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $steps = [];
        if (preg_match('#<ol[^>]*>(.*?)</ol>#is', $html, $m)) {
            preg_match_all('#<li[^>]*>(.*?)</li>#is', $m[1], $li);
            foreach ($li[1] as $item) {
                $t = self::text($item);
                if ($t !== '') {
                    $steps[] = ['title' => '', 'body' => $t];
                }
            }
            $html = str_replace($m[0], "\n", $html);
        }
        return [self::text($html), $steps];
    }

    private static function text(string $html): string
    {
        $html = preg_replace(['#<br\s*/?>#i', '#</p>#i', '#</div>#i', '#<li[^>]*>#i', '#</h[1-6]>#i'], ["\n", "\n\n", "\n", "\n• ", "\n"], $html);
        $t = strip_tags($html);
        $t = preg_replace("/[ \t]+/", ' ', $t);
        $t = preg_replace("/\n{3,}/", "\n\n", $t);
        return trim($t);
    }
}
