<?php

namespace GlpiPlugin\Ajuda;

/**
 * Leitura do ambiente: ao instalar na produção (e todo dia), a Central lê o GLPI e se popula sozinha.
 *
 * Lê ao vivo (não copia): entidades, catálogo ITIL, formulários, perfis, usuários, base de conhecimento nativa.
 * Faz sozinha (sempre como rascunho, nunca apaga o que alguém editou):
 *  - rascunho das regras de todos os formulários (inclusive os que aparecerem depois);
 *  - acesso padrão para perfis criados depois da instalação (leitura; tudo para quem configura o GLPI);
 *  - importação dos artigos da base nativa do GLPI como "em revisão".
 * Propõe (um clique para confirmar): categorias do Portal a partir do catálogo ITIL visível ao usuário.
 */
class Environment
{
    /** Retrato do ambiente (só leitura). */
    public static function read(): array
    {
        global $DB;
        $count = fn (string $t, array $w = []) => $DB->tableExists($t) ? countElementsInTable($t, $w) : 0;
        $forms = Forms::enabled() ? Forms::adminList() : [];
        $profiles = iterator_to_array($DB->request(['SELECT' => ['id', 'name', 'interface'], 'FROM' => 'glpi_profiles']));
        $rights = [];
        foreach ($DB->request(['FROM' => \ProfileRight::getTable(), 'WHERE' => ['name' => Access::$rightname]]) as $r) {
            $rights[(int) $r['profiles_id']] = (int) $r['rights'];
        }
        $central = array_filter($profiles, fn ($p) => $p['interface'] === 'central');
        $withAccess = array_filter($central, fn ($p) => ($rights[(int) $p['id']] ?? 0) & READ);
        $kb = $count('glpi_knowbaseitems');
        return [
            'entities' => $count('glpi_entities'),
            'itil' => $count('glpi_itilcategories'),
            'itil_helpdesk' => $count('glpi_itilcategories', ['is_helpdeskvisible' => 1]),
            'forms' => count($forms), 'forms_active' => count(array_filter($forms, fn ($f) => $f['is_active'])),
            'forms_new' => count(array_filter($forms, fn ($f) => $f['is_new'] && $f['is_active'])),
            'forms_with_rules' => count(array_unique(array_column(Db::rows('formrules'), 'form_key'))),
            'profiles' => count($profiles), 'profiles_central' => count($central), 'profiles_access' => count($withAccess),
            'profiles_helpdesk' => count($profiles) - count($central),
            'users' => $count('glpi_users', ['is_active' => 1, 'is_deleted' => 0]),
            'kb' => $kb, 'kb_pending' => $kb ? Importer::pending() : 0,
            'portal_categories' => $count(Db::t('categories')),
            'articles' => $count(Db::t('articles')),
            'apps' => count(Apps::visible()),
        ];
    }

    /**
     * Faz o que é automático. Devolve o resumo do que foi feito (também gravado em Settings 'env_last').
     * $withKb = importar a base nativa do GLPI (padrão: sim).
     */
    public static function apply(bool $withKb = true): array
    {
        $done = ['when' => date('Y-m-d H:i:s'), 'rules' => 0, 'profiles' => [], 'kb' => 0, 'errors' => []];

        // 1) regras dos formulários: rascunho de tudo o que ainda não tem (o editado à mão fica como está)
        try {
            if (Forms::enabled()) {
                foreach (Forms::adminList() as $f) {
                    $done['rules'] += FormRules::draft((int) $f['id']);
                }
            }
        } catch (\Throwable $e) {
            $done['errors'][] = 'Regras dos formulários: ' . $e->getMessage();
        }

        // 2) perfis criados depois da instalação: acesso padrão (uma vez só por perfil)
        try {
            $done['profiles'] = self::profileDefaults();
        } catch (\Throwable $e) {
            $done['errors'][] = 'Perfis: ' . $e->getMessage();
        }

        // 3) base de conhecimento nativa do GLPI → Central, como "em revisão" (idempotente)
        if ($withKb) {
            try {
                if (Importer::pending() > 0) {
                    $r = Importer::run(self::kbCategory(), 'review');
                    $done['kb'] = (int) $r['imported'];
                }
            } catch (\Throwable $e) {
                $done['errors'][] = 'Base do GLPI: ' . $e->getMessage();
            }
        }

        $tot = json_decode((string) Settings::get('env_total'), true) ?: ['since' => $done['when'], 'rules' => 0, 'profiles' => 0, 'kb' => 0, 'runs' => 0];
        $tot['rules'] += $done['rules'];
        $tot['profiles'] += count($done['profiles']);
        $tot['kb'] += $done['kb'];
        $tot['runs']++;
        Settings::set(['env_last' => json_encode($done, JSON_UNESCAPED_UNICODE), 'env_total' => json_encode($tot, JSON_UNESCAPED_UNICODE)]);
        Db::audit('environment_read', 'environment', 0, ['rules' => $done['rules'], 'profiles' => count($done['profiles']), 'kb' => $done['kb']]);
        return $done;
    }

    /** Acumulado de todas as leituras desde a primeira. */
    public static function total(): ?array
    {
        $j = json_decode((string) Settings::get('env_total'), true);
        return is_array($j) ? $j : null;
    }

    /** Último resumo gravado. */
    public static function last(): ?array
    {
        $j = json_decode((string) Settings::get('env_last'), true);
        return is_array($j) ? $j : null;
    }

    /**
     * Perfis novos (ainda não vistos pela Central) da interface padrão sem nenhum direito na Central: leitura;
     * se o perfil configura o GLPI, todos os direitos. Perfil já visto não é mexido (respeita o que o admin decidiu).
     * @return string[] nomes dos perfis ajustados
     */
    public static function profileDefaults(): array
    {
        global $DB;
        $seen = array_filter(array_map('intval', explode(',', (string) Settings::get('env_profiles'))));
        $first = !$seen;
        $all = READ | CREATE | UPDATE | PURGE | Access::PUBLISH | Access::CONFIGURE | Access::REPORTS | Access::TRAIN;
        $changed = [];
        $ids = [];
        foreach ($DB->request(['SELECT' => ['id', 'name', 'interface'], 'FROM' => 'glpi_profiles']) as $p) {
            $pid = (int) $p['id'];
            $ids[] = $pid;
            if ($first || in_array($pid, $seen, true) || $p['interface'] !== 'central') {
                continue;   // na primeira leitura só registra os perfis (a instalação já deu os direitos)
            }
            $row = $DB->request(['FROM' => \ProfileRight::getTable(), 'WHERE' => ['profiles_id' => $pid, 'name' => Access::$rightname], 'LIMIT' => 1])->current();
            if ($row && (int) $row['rights'] !== 0) {
                continue;
            }
            $config = \ProfileRight::getProfileRights($pid, ['config'])['config'] ?? 0;
            $val = ($config & UPDATE) ? $all : READ;
            if ($row) {
                $DB->update(\ProfileRight::getTable(), ['rights' => $val], ['id' => (int) $row['id']]);
            } else {
                $DB->insert(\ProfileRight::getTable(), ['profiles_id' => $pid, 'name' => Access::$rightname, 'rights' => $val]);
            }
            $changed[] = (string) $p['name'];
        }
        Settings::set(['env_profiles' => implode(',', array_unique($ids))]);
        return $changed;
    }

    /** Categoria do Portal que recebe os artigos importados da base nativa do GLPI. */
    private static function kbCategory(): int
    {
        $row = Db::rows('categories', ['name' => 'Base do GLPI (importados)', 'parent_id' => 0])[0] ?? null;
        return $row ? (int) $row['id'] : Category::save(0, ['name' => 'Base do GLPI (importados)', 'icon' => 'ti-books', 'color' => '#64748b',
            'description' => 'Artigos que vieram da base de conhecimento nativa do GLPI. Revise e mova para o assunto certo.', 'rank' => 900, 'is_active' => 1]);
    }

    /**
     * Categorias do Portal sugeridas a partir do catálogo ITIL: as do 1º nível visíveis na interface simplificada,
     * de entidades internas (fora de "clientes" do NOC e de "inativos"), que ainda não estão ligadas a uma categoria do Portal.
     * @return array<int, array{id:int, name:string, entity:string, children:int, icon:string}>
     */
    public static function categoryProposals(int $limit = 40): array
    {
        global $DB;
        $linked = array_flip(array_map(fn ($c) => (int) $c['itilcategories_id'], Db::rows('categories')));
        $ents = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_entities']) as $e) {
            $ents[(int) $e['id']] = (string) $e['completename'];
        }
        $children = [];
        foreach ($DB->request(['SELECT' => ['itilcategories_id'], 'FROM' => 'glpi_itilcategories', 'WHERE' => ['itilcategories_id' => ['>', 0]]]) as $c) {
            $children[(int) $c['itilcategories_id']] = ($children[(int) $c['itilcategories_id']] ?? 0) + 1;
        }
        // raízes (1º nível) que são visíveis ao usuário ou têm alguma subcategoria visível
        $parent = [];
        $visible = [];
        $roots = [];
        foreach ($DB->request(['SELECT' => ['id', 'itilcategories_id', 'is_helpdeskvisible', 'name', 'entities_id', 'comment'], 'FROM' => 'glpi_itilcategories']) as $c) {
            $parent[(int) $c['id']] = (int) $c['itilcategories_id'];
            if ((int) $c['is_helpdeskvisible']) {
                $visible[] = (int) $c['id'];
            }
            if ((int) $c['itilcategories_id'] === 0) {
                $roots[(int) $c['id']] = $c;
            }
        }
        $wanted = [];
        foreach ($visible as $id) {
            $guard = 0;
            while (($parent[$id] ?? 0) > 0 && $guard++ < 20) {
                $id = $parent[$id];
            }
            $wanted[$id] = true;
        }
        uasort($roots, fn ($a, $b) => strcmp((string) $a['name'], (string) $b['name']));
        $out = [];
        foreach ($roots as $id => $c) {
            $ent = $ents[(int) $c['entities_id']] ?? '';
            $name = Forms::pretty((string) $c['name']);
            if (!isset($wanted[$id]) || isset($linked[$id]) || preg_match('/\b(NOC|CLIENTES|INATIVOS?)\b/u', mb_strtoupper($ent))
                || preg_match('/^(nao categorizad|sem categoria|teste|demonstrac|demo\b|linux$|outros?$)/', Text::fold($name))) {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name, 'entity' => $ent, 'children' => $children[$id] ?? 0, 'icon' => self::iconFor($name)];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** Cria as categorias do Portal escolhidas, ligadas à categoria ITIL. @return int quantas foram criadas */
    public static function createCategories(array $itilIds): int
    {
        global $DB;
        $props = [];
        foreach (self::categoryProposals(500) as $p) {
            $props[$p['id']] = $p;
        }
        $n = 0;
        $colors = Category::COLORS;
        foreach (array_map('intval', $itilIds) as $i => $id) {
            if (!isset($props[$id])) {
                continue;
            }
            $p = $props[$id];
            $c = $DB->request(['FROM' => 'glpi_itilcategories', 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
            Category::save(0, ['name' => $p['name'], 'icon' => $p['icon'], 'color' => $colors[$i % count($colors)], 'itilcategories_id' => $id,
                'description' => Text::excerpt(strip_tags((string) ($c['comment'] ?? '')), 300), 'rank' => 100, 'is_active' => 1,
                'keywords' => mb_strtolower($p['name'])]);
            $n++;
        }
        Db::audit('environment_categories', 'category', 0, ['created' => $n]);
        return $n;
    }

    private static function iconFor(string $name): string
    {
        $n = Text::fold($name);
        return match (true) {
            (bool) preg_match('/senha|acesso|login|conta/', $n) => 'ti-key',
            (bool) preg_match('/rede|vpn|internet|wi.?fi/', $n) => 'ti-wifi',
            (bool) preg_match('/e.?mail|teams|outlook/', $n) => 'ti-mail',
            (bool) preg_match('/impress/', $n) => 'ti-printer',
            (bool) preg_match('/hardware|computador|notebook|equipamento|estacao/', $n) => 'ti-device-laptop',
            (bool) preg_match('/software|sistema|aplica/', $n) => 'ti-apps',
            (bool) preg_match('/telefon|celular|ramal/', $n) => 'ti-phone',
            (bool) preg_match('/compra|transporte|viagem/', $n) => 'ti-shopping-cart',
            (bool) preg_match('/seguran/', $n) => 'ti-shield-lock',
            (bool) preg_match('/servidor|banco de dados|infra/', $n) => 'ti-server',
            (bool) preg_match('/arquivo|pasta|onedrive/', $n) => 'ti-folder',
            default => 'ti-lifebuoy',
        };
    }
}
