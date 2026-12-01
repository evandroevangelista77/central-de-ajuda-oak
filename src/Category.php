<?php

namespace GlpiPlugin\Ajuda;

/**
 * Categorias do portal (árvore de assuntos), cada uma com ícone, cor, descrição, checklist do que informar ao abrir
 * chamado e a categoria de chamado do GLPI (ITILCategory) que o chamado recebe.
 */
class Category
{
    /** Ícones do Tabler oferecidos no cadastro (o GLPI já carrega a fonte). */
    public const ICONS = [
        'ti-key', 'ti-lock', 'ti-user-circle', 'ti-users', 'ti-shield-lock', 'ti-fingerprint', 'ti-wifi', 'ti-network', 'ti-world', 'ti-router', 'ti-plug-connected',
        'ti-device-desktop', 'ti-device-laptop', 'ti-device-mobile', 'ti-printer', 'ti-keyboard', 'ti-mouse', 'ti-headset', 'ti-camera', 'ti-mail', 'ti-message',
        'ti-brand-teams', 'ti-video', 'ti-phone', 'ti-apps', 'ti-app-window', 'ti-database', 'ti-server', 'ti-cloud', 'ti-folder', 'ti-file-text', 'ti-files',
        'ti-table', 'ti-chart-bar', 'ti-shopping-cart', 'ti-receipt', 'ti-coin', 'ti-building', 'ti-truck', 'ti-tool', 'ti-settings', 'ti-bug', 'ti-alert-triangle',
        'ti-lifebuoy', 'ti-book', 'ti-school', 'ti-briefcase', 'ti-id-badge', 'ti-calendar', 'ti-clock', 'ti-rocket', 'ti-bulb', 'ti-heart-handshake', 'ti-star',
    ];

    public const COLORS = ['#3b82f6', '#6366f1', '#8b5cf6', '#a855f7', '#ec4899', '#ef4444', '#f97316', '#f59e0b', '#eab308', '#84cc16', '#22c55e', '#14b8a6', '#06b6d4', '#0ea5e9', '#64748b'];

    private static ?array $all = null;

    public static function reset(): void
    {
        self::$all = null;
    }

    /** @return array<int,array> todas as categorias por id */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (Db::rows('categories', [], ['rank ASC', 'name ASC']) as $r) {
                self::$all[(int) $r['id']] = $r;
            }
        }
        return self::$all;
    }

    public static function get(int $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /** Filhas ativas de uma categoria (0 = raiz). */
    public static function children(int $parent, bool $activeOnly = true): array
    {
        return array_values(array_filter(self::all(), fn ($c) => (int) $c['parent_id'] === $parent && (!$activeOnly || (int) $c['is_active'] === 1)));
    }

    /** Caminho da raiz até a categoria. */
    public static function path(int $id): array
    {
        $out = [];
        $guard = 0;
        while ($id > 0 && ($c = self::get($id)) && $guard++ < 10) {
            array_unshift($out, $c);
            $id = (int) $c['parent_id'];
        }
        return $out;
    }

    public static function pathName(int $id): string
    {
        return implode(' › ', array_column(self::path($id), 'name')) ?: 'Sem categoria';
    }

    /** A categoria e todas as descendentes. */
    public static function descendants(int $id): array
    {
        $ids = [$id];
        foreach (self::children($id, false) as $c) {
            $ids = array_merge($ids, self::descendants((int) $c['id']));
        }
        return $ids;
    }

    /** Lista em árvore (id => "Pai › Filha") para seletores. */
    public static function options(bool $activeOnly = false): array
    {
        $out = [];
        $walk = function (int $parent, string $prefix) use (&$walk, &$out, $activeOnly) {
            foreach (self::children($parent, $activeOnly) as $c) {
                $out[(int) $c['id']] = $prefix . $c['name'];
                $walk((int) $c['id'], $prefix . $c['name'] . ' › ');
            }
        };
        $walk(0, '');
        return $out;
    }

    /** Categoria de chamado efetiva: a própria ou a do ancestral mais próximo. */
    public static function itilFor(int $id): int
    {
        foreach (array_reverse(self::path($id)) as $c) {
            if ((int) $c['itilcategories_id'] > 0) {
                return (int) $c['itilcategories_id'];
            }
        }
        return 0;
    }

    /** Checklist (uma linha por item) da categoria ou do ancestral mais próximo que tenha. */
    public static function checklist(int $id): array
    {
        foreach (array_reverse(self::path($id)) as $c) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $c['checklist']))));
            if ($lines) {
                return $lines;
            }
        }
        return [];
    }

    /** Categoria do portal ligada a uma categoria de chamado (a mais específica). */
    public static function byItil(int $itil): ?array
    {
        $found = null;
        foreach (self::all() as $c) {
            if ((int) $c['itilcategories_id'] === $itil && (int) $c['is_active'] === 1) {
                if (!$found || count(self::path((int) $c['id'])) > count(self::path((int) $found['id']))) {
                    $found = $c;
                }
            }
        }
        return $found;
    }

    /** Categorias de chamado do GLPI visíveis (id => nome completo). */
    public static function itilOptions(): array
    {
        static $cache = null;
        if ($cache === null) {
            global $DB;
            $cache = [];
            foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_itilcategories', 'ORDER' => 'completename']) as $r) {
                $cache[(int) $r['id']] = (string) $r['completename'];
            }
        }
        return $cache;
    }

    public static function itilName(int $id): string
    {
        return $id ? (self::itilOptions()[$id] ?? '#' . $id) : '—';
    }

    /** Nome amigável de uma categoria de chamado: o da categoria do portal ligada a ela, se houver. */
    public static function friendly(int $itil): array
    {
        $c = self::byItil($itil);
        return $c ? ['name' => self::pathName((int) $c['id']), 'icon' => $c['icon'], 'color' => $c['color'], 'id' => (int) $c['id']]
            : ['name' => self::itilName($itil), 'icon' => 'ti-folder', 'color' => '#64748b', 'id' => 0];
    }

    /** Quantidade de artigos publicados por categoria (inclui as descendentes). */
    public static function counts(): array
    {
        global $DB;
        $direct = [];
        $where = ['status' => 'published'];
        if (!Access::canSeeTech()) {
            $where['audience'] = 'user';
        }
        foreach ($DB->request(['SELECT' => ['categories_id', 'COUNT' => 'id AS n'], 'FROM' => Db::t('articles'), 'WHERE' => $where, 'GROUPBY' => 'categories_id']) as $r) {
            $direct[(int) $r['categories_id']] = (int) $r['n'];
        }
        $out = [];
        foreach (self::all() as $id => $c) {
            $out[$id] = array_sum(array_map(fn ($d) => $direct[$d] ?? 0, self::descendants($id)));
        }
        return $out;
    }

    public static function save(int $id, array $in): int
    {
        $name = Db::text($in['name'] ?? '', 150);
        if ($name === '') {
            throw new RuleException('Informe o nome da categoria.');
        }
        $parent = (int) ($in['parent_id'] ?? 0);
        if ($id && ($parent === $id || in_array($parent, self::descendants($id), true))) {
            throw new RuleException('A categoria não pode ficar dentro dela mesma.');
        }
        $icon = (string) ($in['icon'] ?? 'ti-folder');
        $color = (string) ($in['color'] ?? '#3b82f6');
        $data = [
            'parent_id' => $parent, 'name' => $name, 'description' => Db::text($in['description'] ?? '', 500),
            'icon' => preg_match('/^ti-[a-z0-9-]{1,50}$/', $icon) ? $icon : 'ti-folder',
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#3b82f6',
            'rank' => Db::int($in['rank'] ?? 100, 0, 9999, 100), 'itilcategories_id' => (int) ($in['itilcategories_id'] ?? 0),
            'checklist' => Db::text($in['checklist'] ?? '', 4000), 'keywords' => Db::text($in['keywords'] ?? '', 4000),
            'is_active' => empty($in['is_active']) ? 0 : 1, 'date_mod' => Db::now(),
        ];
        if ($id) {
            Db::update('categories', $id, $data);
        } else {
            $id = Db::insert('categories', $data + ['date_creation' => Db::now()]);
        }
        self::reset();
        Db::audit('category_save', 'category', $id, ['name' => $name]);
        return $id;
    }

    public static function delete(int $id): void
    {
        if (self::children($id, false)) {
            throw new RuleException('Mova ou exclua as subcategorias antes.');
        }
        if (countElementsInTable(Db::t('articles'), ['categories_id' => $id])) {
            throw new RuleException('Há artigos nesta categoria: mova-os antes de excluir.');
        }
        Db::delete('categories', ['id' => $id]);
        self::reset();
        Db::audit('category_delete', 'category', $id);
    }
}
