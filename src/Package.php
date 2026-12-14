<?php

namespace GlpiPlugin\Ajuda;

/**
 * Levar a Central para outro ambiente (Configuração → Levar para outro ambiente): um arquivo .json com o que foi
 * montado aqui (assuntos, artigos, visual dos formulários, regras dos formulários, treino e sinônimos, expressões,
 * ideias de melhoria, sistemas do portal e ajustes), importado no outro GLPI.
 *
 * Tudo é casado pelo NOME, porque os números internos mudam de um GLPI para outro: assunto pelo caminho
 * ("Rede e VPN > VPN e acesso remoto"), categoria ITIL pelo nome completo, artigo pelo título, formulário pelo nome,
 * perfil pelo nome e pessoa pelo login. O que não existir no destino é avisado e fica em branco (nada é inventado).
 */
class Package
{
    public const TYPE = 'oak-central-ajuda-pacote';

    /** Partes do pacote: chave => [rótulo, ícone, o que leva]. */
    public const SECTIONS = [
        'assuntos' => ['Assuntos do portal', 'ti-category', 'Árvore de assuntos com ícone, cor, descrição, checklist, palavras-chave e a categoria de chamado (pelo nome).'],
        'modelos' => ['Modelos de artigo', 'ti-template', 'Perfil (perfis pelo nome), tema (cor, ícone e a imagem de capa) e layout de cada modelo, e os assuntos que o sugerem.'],
        'artigos' => ['Artigos da base', 'ti-books', 'Título, resumo, passos, observações, ilustração, público, situação, responsável (pelo login) e relacionados.'],
        'formularios' => ['Formulários no Portal', 'ti-palette', 'Visual de cada formulário no Portal (exibir, destaque, modelo, cor, ícone, ordem, palavras extras), pelo nome do formulário.'],
        'regras' => ['Regras dos formulários', 'ti-book-2', 'Orientação, regra de negócio e exemplo de cada campo, pelo nome do formulário, seção e campo.'],
        'treino' => ['Treino e sinônimos', 'ti-school', 'O que foi ensinado ao assistente (pergunta → artigo, sistema ou ignorar) e os grupos de sinônimos.'],
        'expressoes' => ['Expressões do assistente', 'ti-mood-happy', 'Expressões prontas ligadas/desligadas, tempos e as expressões criadas com emoji.'],
        'ideias' => ['Ideias de melhoria', 'ti-bulb', 'Liga/desliga, quem pode enviar (perfis pelo nome), textos, tipos de ganho, prazos e campos.'],
        'sistemas' => ['Sistemas do portal', 'ti-apps', 'Nome e texto da vitrine, sistemas escondidos e palavras-chave dos sistemas.'],
        'ajustes' => ['Ajustes gerais', 'ti-adjustments', 'Textos do portal e do assistente, integrações, aviso pós-login, página inicial (perfis pelo nome), "O assistente conversa com", sugestão de categoria e revalidação. A chave da IA nunca vai no arquivo.'],
    ];

    private const GENERAL = ['portal_title', 'portal_subtitle', 'bot_name', 'offtopic_text', 'review_months', 'inject_native', 'entity_nav', 'brand_favicon', 'nudge_on', 'nudge_secs', 'forms_auto',
        'suggest_min', 'suggest_gap', 'clf_months', 'ticket_type', 'esc_on', 'landing_mode', 'home_replace', 'assist_plugins', 'ai_provider', 'ai_model', 'ai_effort', 'ai_max_articles',
        'ai_model_openai', 'ai_model_gemini', 'ai_model_grok', 'ai_model_custom', 'ai_endpoint', 'ai_deployment', 'ai_api_version'];   // as chaves de IA nunca vão

    /** Quantos itens cada parte tem aqui (tela de exportação). */
    public static function counts(bool $demo = false): array
    {
        $w = $demo ? [] : ['is_demo' => 0];
        return [
            'assuntos' => count(Db::rows('categories', $w)), 'modelos' => count(Db::rows('templates')), 'artigos' => count(Db::rows('articles', $w + ['NOT' => ['status' => 'archived']])),
            'formularios' => count(Db::rows('forms')), 'regras' => count(Db::rows('formrules')),
            'treino' => count(Db::rows('teach')) + count(Db::rows('synonyms')), 'expressoes' => count(Moods::all()['custom']),
            'ideias' => 1, 'sistemas' => 1, 'ajustes' => count(self::GENERAL),
        ];
    }

    // ================================================================ exportar

    /** Monta o pacote (JSON) com as partes escolhidas. */
    /**
     * @param string $only '' = tudo; 'ensino' = só os artigos de ensino dos plugins (e os assuntos deles), para levar à produção.
     */
    public static function export(array $sections, bool $demo = false, string $only = ''): string
    {
        $sections = $only === 'ensino' ? ['assuntos', 'artigos'] : $sections;
        self::$only = $only;
        $sections = array_values(array_intersect(array_keys(self::SECTIONS), $sections));
        $p = ['type' => self::TYPE, 'version' => 1, 'plugin' => PLUGIN_AJUDA_VERSION, 'exported_at' => date('c'), 'from' => (string) ($GLOBALS['CFG_GLPI']['url_base'] ?? ''),
            'sections' => $sections, 'data' => []];
        foreach ($sections as $s) {
            $p['data'][$s] = match ($s) {
                'assuntos' => self::exportCategories($demo),
                'modelos' => self::exportTemplates(),
                'artigos' => self::exportArticles($demo),
                'formularios' => self::exportForms(),
                'regras' => json_decode(FormRules::export(), true)['rules'] ?? [],
                'treino' => self::exportTeach(),
                'expressoes' => json_decode((string) Settings::get('moods'), true) ?: null,
                'ideias' => self::exportIdeas(),
                'sistemas' => ['hub_title' => Settings::get('hub_title'), 'hub_subtitle' => Settings::get('hub_subtitle'),
                    'apps_hidden' => Settings::get('apps_hidden'), 'apps_kw' => json_decode((string) Settings::get('apps_kw'), true) ?: []],
                'ajustes' => self::exportGeneral(),
            };
        }
        Db::audit('package_export', 'package', 0, ['sections' => $sections]);
        return json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    private static function itilPath(int $id): string
    {
        global $DB;
        if ($id <= 0) {
            return '';
        }
        $r = $DB->request(['SELECT' => ['completename'], 'FROM' => 'glpi_itilcategories', 'WHERE' => ['id' => $id]])->current();
        return (string) ($r['completename'] ?? '');
    }

    private static function catPath(int $id): string
    {
        return $id > 0 ? implode(' > ', array_map(fn ($c) => $c['name'], Category::path($id))) : '';
    }

    /** Filtro da exportação em andamento ('' ou 'ensino'). */
    private static string $only = '';

    private static function exportCategories(bool $demo): array
    {
        $out = [];
        foreach (Db::rows('categories', $demo ? [] : ['is_demo' => 0], ['parent_id ASC', 'rank ASC', 'id ASC']) as $c) {
            if (self::$only === 'ensino' && !in_array($c['name'], Training::categoryNames(), true)) {
                continue;
            }
            $out[] = ['path' => self::catPath((int) $c['id']), 'name' => $c['name'], 'parent' => self::catPath((int) $c['parent_id']), 'description' => $c['description'],
                'icon' => $c['icon'], 'color' => $c['color'], 'rank' => (int) $c['rank'], 'itil' => self::itilPath((int) $c['itilcategories_id']),
                'checklist' => $c['checklist'], 'keywords' => $c['keywords'], 'is_active' => (int) $c['is_active']];
        }
        usort($out, fn ($a, $b) => substr_count($a['path'], ' > ') <=> substr_count($b['path'], ' > '));
        return $out;
    }

    private static function login(int $uid): string
    {
        $u = new \User();
        return $uid > 0 && $u->getFromDB($uid) ? (string) $u->fields['name'] : '';
    }

    private static function exportArticles(bool $demo): array
    {
        $titles = [];
        foreach (Db::rows('articles') as $a) {
            $titles[(int) $a['id']] = $a['title'];
        }
        $out = [];
        $teach = self::$only === 'ensino' ? array_map('intval', array_column(Db::rows('categories', ['name' => Training::categoryNames()]), 'id')) : [];
        $filter = self::$only === 'ensino' ? ['categories_id' => $teach ?: [0]] : [];
        foreach (Db::rows('articles', ($demo ? [] : ['is_demo' => 0]) + ['NOT' => ['status' => 'archived']] + $filter, ['id ASC']) as $a) {
            $steps = array_map(fn ($s) => ['title' => $s['title'], 'body' => $s['body']], Db::rows('steps', ['articles_id' => (int) $a['id']], ['rank ASC']));
            $rel = array_values(array_filter(array_map(fn ($r) => $titles[(int) $r['related_id']] ?? '', Db::rows('related', ['articles_id' => (int) $a['id']]))));
            $out[] = ['title' => $a['title'], 'category' => self::catPath((int) $a['categories_id']), 'summary' => $a['summary'], 'audience' => $a['audience'],
                'status' => $a['status'], 'keywords' => $a['keywords'], 'intro' => $a['intro'], 'outro' => $a['outro'], 'illustration' => $a['illustration'] ?? '',
                'is_pinned' => (int) $a['is_pinned'], 'review_at' => $a['review_at'], 'owner' => self::login((int) $a['owner_users_id']), 'steps' => $steps, 'related' => $rel,
                'template' => (string) (Template::get((int) ($a['template_id'] ?? 0))['name'] ?? ''), 'profiles' => self::profileNames(Template::ids((string) ($a['profiles'] ?? '')))];
        }
        return $out;
    }

    private static function exportForms(): array
    {
        global $DB;
        if (!Forms::enabled()) {
            return [];
        }
        $out = [];
        foreach (Db::rows('forms') as $r) {
            $f = $DB->request(['SELECT' => ['name'], 'FROM' => 'glpi_forms_forms', 'WHERE' => ['id' => (int) $r['forms_forms_id']]])->current();
            if ($f) {
                $out[] = ['form' => (string) $f['name'], 'icon' => $r['icon'], 'color' => $r['color'], 'model' => $r['model'], 'is_visible' => (int) $r['is_visible'],
                    'is_featured' => (int) $r['is_featured'], 'rank' => (int) $r['rank'], 'keywords' => $r['keywords']];
            }
        }
        return $out;
    }

    private static function exportTeach(): array
    {
        $titles = [];
        foreach (Db::rows('articles') as $a) {
            $titles[(int) $a['id']] = $a['title'];
        }
        return [
            'rules' => array_map(fn ($t) => ['query' => $t['query'], 'type' => $t['target_type'],
                'target' => $t['target_type'] === 'article' ? ($titles[(int) $t['target']] ?? '') : $t['target']], Db::rows('teach', [], ['id ASC'])),
            'synonyms' => array_map(fn ($s) => $s['terms'], Db::rows('synonyms', [], ['id ASC'])),
        ];
    }

    private static function profileNames(array $ids): array
    {
        $all = Landing::profileOptions();
        return array_values(array_filter(array_map(fn ($id) => preg_replace('/ \(simplificada\)$/', '', $all[(int) $id] ?? ''), $ids)));
    }

    private static function profileIds(array $names, array &$warn): array
    {
        global $DB;
        $ids = [];
        foreach ($names as $n) {
            $r = $DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => (string) $n]])->current();
            if ($r) {
                $ids[] = (int) $r['id'];
            } else {
                $warn[] = "Perfil \"$n\" não existe aqui.";
            }
        }
        return $ids;
    }

    private static function exportIdeas(): array
    {
        $c = Innovation::cfg();
        $c['profiles'] = self::profileNames($c['profiles']);
        return ['on' => Settings::get('innovation_on'), 'cfg' => $c];
    }

    private static function exportGeneral(): array
    {
        $o = [];
        foreach (self::GENERAL as $k) {
            $o[$k] = Settings::get($k);
        }
        $o['landing_profiles'] = self::profileNames(Landing::profiles());
        return $o;
    }

    // ================================================================ importar

    /** Lê o arquivo e devolve o pacote (para mostrar o que ele traz) ou lança erro. */
    public static function read(string $json): array
    {
        $p = json_decode($json, true);
        if (!is_array($p) || ($p['type'] ?? '') !== self::TYPE || !is_array($p['data'] ?? null)) {
            throw new RuleException('Arquivo inválido: use um pacote exportado em Configuração → Levar para outro ambiente.');
        }
        return $p;
    }

    /**
     * Importa as partes escolhidas. $update = atualizar o que já existe (senão, só cria o que falta).
     * @return array<string, array{criados:int, atualizados:int, mantidos:int, avisos:string[]}>
     */
    public static function import(string $json, array $sections, bool $update): array
    {
        $p = self::read($json);
        $res = [];
        foreach (array_keys(self::SECTIONS) as $s) {
            if (!in_array($s, $sections, true) || !array_key_exists($s, $p['data'])) {
                continue;
            }
            $r = ['criados' => 0, 'atualizados' => 0, 'mantidos' => 0, 'avisos' => []];
            $d = $p['data'][$s];
            match ($s) {
                'assuntos' => self::importCategories((array) $d, $update, $r),
                'modelos' => self::importTemplates((array) $d, $update, $r),
                'artigos' => self::importArticles((array) $d, $update, $r),
                'formularios' => self::importForms((array) $d, $update, $r),
                'regras' => self::importRules((array) $d, $r),
                'treino' => self::importTeach((array) $d, $update, $r),
                'expressoes' => self::importSettings(['moods' => json_encode($d, JSON_UNESCAPED_UNICODE)], $update, $r),
                'ideias' => self::importIdeas((array) $d, $update, $r),
                'sistemas' => self::importSettings(['hub_title' => (string) ($d['hub_title'] ?? ''), 'hub_subtitle' => (string) ($d['hub_subtitle'] ?? ''),
                    'apps_hidden' => (string) ($d['apps_hidden'] ?? ''), 'apps_kw' => json_encode($d['apps_kw'] ?? [], JSON_UNESCAPED_UNICODE)], $update, $r),
                'ajustes' => self::importGeneral((array) $d, $update, $r),
            };
            $res[$s] = $r;
        }
        Search::resetSynonyms();
        Category::reset();
        Db::audit('package_import', 'package', 0, ['sections' => array_keys($res), 'update' => $update]);
        return $res;
    }

    private static function itilId(string $path, array &$r): int
    {
        global $DB;
        if ($path === '') {
            return 0;
        }
        $row = $DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_itilcategories', 'WHERE' => ['completename' => $path]])->current();
        if (!$row) {
            $r['avisos'][] = "Categoria de chamado \"$path\" não existe aqui: o assunto ficou sem categoria.";
        }
        return (int) ($row['id'] ?? 0);
    }

    private static function catByPath(string $path): int
    {
        if ($path === '') {
            return 0;
        }
        foreach (Category::all() as $c) {
            if (self::catPath((int) $c['id']) === $path) {
                return (int) $c['id'];
            }
        }
        return 0;
    }

    private static function importCategories(array $rows, bool $update, array &$r): void
    {
        foreach ($rows as $c) {
            Category::reset();
            $id = self::catByPath((string) ($c['path'] ?? ''));
            if ($id && !$update) {
                $r['mantidos']++;
                continue;
            }
            $parent = self::catByPath((string) ($c['parent'] ?? ''));
            if (($c['parent'] ?? '') !== '' && !$parent) {
                $r['avisos'][] = "Assunto \"{$c['path']}\": o assunto de cima não foi encontrado; ficou no primeiro nível.";
            }
            Category::save($id, ['name' => $c['name'] ?? '', 'parent_id' => $parent, 'description' => $c['description'] ?? '', 'icon' => $c['icon'] ?? 'ti-folder',
                'color' => $c['color'] ?? '#3b82f6', 'rank' => $c['rank'] ?? 100, 'itilcategories_id' => self::itilId((string) ($c['itil'] ?? ''), $r),
                'checklist' => $c['checklist'] ?? '', 'keywords' => $c['keywords'] ?? '', 'is_active' => (int) ($c['is_active'] ?? 1)]);
            $r[$id ? 'atualizados' : 'criados']++;
        }
    }

    private static function articleByTitle(string $t): int
    {
        $row = Db::rows('articles', ['title' => $t, 'NOT' => ['status' => 'archived']], ['id ASC'], 1)[0] ?? null;
        return (int) ($row['id'] ?? 0);
    }

    private static function importArticles(array $rows, bool $update, array &$r): void
    {
        $done = [];
        foreach ($rows as $a) {
            $title = (string) ($a['title'] ?? '');
            $id = self::articleByTitle($title);
            if ($id && !$update) {
                $r['mantidos']++;
                $done[$title] = $id;
                continue;
            }
            Category::reset();
            $cat = self::catByPath((string) ($a['category'] ?? ''));
            if (!$cat) {
                $r['avisos'][] = "Artigo \"$title\": o assunto \"{$a['category']}\" não existe aqui (importe os assuntos junto). Artigo não importado.";
                continue;
            }
            $owner = 0;
            if (($a['owner'] ?? '') !== '') {
                $u = new \User();
                $owner = $u->getFromDBbyName((string) $a['owner']) ? (int) $u->getID() : 0;
            }
            try {
                $aid = Article::save($id, ['title' => $title, 'categories_id' => $cat, 'summary' => $a['summary'] ?? '', 'audience' => $a['audience'] ?? 'user',
                    'keywords' => $a['keywords'] ?? '', 'intro' => $a['intro'] ?? '', 'outro' => $a['outro'] ?? '', 'owner_users_id' => $owner,
                    'review_at' => $a['review_at'] ?? '', 'is_pinned' => $a['is_pinned'] ?? 0, 'illustration' => $a['illustration'] ?? '', 'source' => 'pacote',
                    'template_id' => self::templateByName((string) ($a['template'] ?? '')), 'profiles' => self::profileIds((array) ($a['profiles'] ?? []), $r['avisos'])],
                    (array) ($a['steps'] ?? []), 'draft');
                $st = (string) ($a['status'] ?? 'draft');
                if ($st !== 'draft' && ($cur = Article::get($aid)) && $cur['status'] !== $st) {
                    Article::setStatus($aid, $st, 'Importado de outro ambiente.');
                }
                $done[$title] = $aid;
                $r[$id ? 'atualizados' : 'criados']++;
            } catch (RuleException $e) {
                $r['avisos'][] = "Artigo \"$title\": " . $e->getMessage();
            }
        }
        // relacionados (depois que todos existem)
        foreach ($rows as $a) {
            $aid = $done[(string) ($a['title'] ?? '')] ?? 0;
            if (!$aid || empty($a['related'])) {
                continue;
            }
            foreach ((array) $a['related'] as $rt) {
                $rid = $done[$rt] ?? self::articleByTitle((string) $rt);
                if ($rid && $rid !== $aid && !Db::rows('related', ['articles_id' => $aid, 'related_id' => $rid])) {
                    Db::insert('related', ['articles_id' => $aid, 'related_id' => $rid]);
                }
            }
        }
    }

    private static function exportTemplates(): array
    {
        $out = [];
        foreach (Template::all() as $t) {
            $cover = (string) $t['cover'];
            $data = '';
            if ($cover !== '' && $cover !== 'none' && !str_starts_with($cover, 'scene:') && ($path = Template::coverPath($cover)) !== '') {
                $data = base64_encode((string) file_get_contents($path));   // a imagem vai junto no arquivo
            }
            $out[] = ['name' => $t['name'], 'icon' => $t['icon'], 'color' => $t['color'], 'layout' => $t['layout'], 'audience' => $t['audience'],
                'profiles' => self::profileNames($t['profiles_ids']), 'cover' => $data !== '' ? 'image:' . pathinfo($cover, PATHINFO_EXTENSION) : $cover, 'cover_data' => $data,
                'intro' => $t['intro'], 'steps' => $t['steps'], 'outro' => $t['outro'], 'categories' => array_values(array_filter(array_map(fn ($c) => self::catPath((int) $c), $t['categories_ids']))),
                'rank' => (int) $t['rank'], 'is_active' => (int) $t['is_active']];
        }
        return $out;
    }

    private static function templateByName(string $name): int
    {
        foreach (Template::all() as $id => $t) {
            if ($name !== '' && $t['name'] === $name) {
                return (int) $id;
            }
        }
        return 0;
    }

    private static function importTemplates(array $rows, bool $update, array &$r): void
    {
        foreach ($rows as $t) {
            Template::reset();
            $id = self::templateByName((string) ($t['name'] ?? ''));
            if ($id && !$update) {
                $r['mantidos']++;
                continue;
            }
            Category::reset();
            $cats = array_values(array_filter(array_map(fn ($p) => self::catByPath((string) $p), (array) ($t['categories'] ?? []))));
            $in = ['name' => $t['name'] ?? '', 'icon' => $t['icon'] ?? 'ti-file-text', 'color' => $t['color'] ?? '#3b82f6', 'layout' => $t['layout'] ?? 'passos', 'audience' => $t['audience'] ?? 'user',
                'profiles' => self::profileIds((array) ($t['profiles'] ?? []), $r['avisos']), 'intro' => $t['intro'] ?? '', 'steps' => implode("\n", (array) ($t['steps'] ?? [])),
                'outro' => $t['outro'] ?? '', 'categories' => $cats, 'rank' => $t['rank'] ?? 100, 'is_active' => (int) ($t['is_active'] ?? 1)];
            $cover = (string) ($t['cover'] ?? 'scene:');
            if (str_starts_with($cover, 'image:') && ($t['cover_data'] ?? '') !== '') {
                $in['cover_kind'] = 'scene';
                $tid = Template::save($id, $in);
                Template::setCoverData($tid, substr($cover, 6), (string) $t['cover_data']);
            } else {
                $in['cover_kind'] = $cover === 'none' ? 'none' : 'scene';
                $in['scene'] = str_starts_with($cover, 'scene:') ? substr($cover, 6) : '';
                Template::save($id, $in);
            }
            $r[$id ? 'atualizados' : 'criados']++;
        }
        Template::reset();
    }

    private static function importForms(array $rows, bool $update, array &$r): void
    {
        global $DB;
        if (!Forms::enabled()) {
            $r['avisos'][] = 'Este GLPI não tem formulários (GLPI 11 ou mais novo).';
            return;
        }
        foreach ($rows as $f) {
            $row = $DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_forms_forms', 'WHERE' => ['name' => (string) ($f['form'] ?? '')], 'ORDER' => 'id', 'LIMIT' => 1])->current();
            if (!$row) {
                $r['avisos'][] = "Formulário \"{$f['form']}\" não existe aqui.";
                continue;
            }
            $has = (bool) Db::rows('forms', ['forms_forms_id' => (int) $row['id']]);
            if ($has && !$update) {
                $r['mantidos']++;
                continue;
            }
            Forms::saveConfig((int) $row['id'], $f + ['is_visible' => (int) ($f['is_visible'] ?? 1), 'is_featured' => (int) ($f['is_featured'] ?? 0)]);
            $r[$has ? 'atualizados' : 'criados']++;
        }
    }

    private static function importRules(array $rows, array &$r): void
    {
        $r['atualizados'] = FormRules::import(json_encode(['type' => 'oak-central-ajuda-regras-formularios', 'version' => 1, 'rules' => $rows], JSON_UNESCAPED_UNICODE));
        $r['mantidos'] = max(0, count($rows) - $r['atualizados']);
    }

    private static function importTeach(array $d, bool $update, array &$r): void
    {
        $have = array_map(fn ($s) => self::normSyn((string) $s['terms']), Db::rows('synonyms'));
        foreach ((array) ($d['synonyms'] ?? []) as $terms) {
            if (in_array(self::normSyn((string) $terms), $have, true)) {
                $r['mantidos']++;
                continue;
            }
            Db::insert('synonyms', ['terms' => Db::text($terms, 1000), 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
            $have[] = self::normSyn((string) $terms);
            $r['criados']++;
        }
        foreach ((array) ($d['rules'] ?? []) as $t) {
            $exists = (bool) Db::rows('teach', ['qkey' => Teach::key((string) ($t['query'] ?? ''))]);
            if ($exists && !$update) {
                $r['mantidos']++;
                continue;
            }
            $target = (string) ($t['target'] ?? '');
            if (($t['type'] ?? '') === 'article') {
                $target = (string) self::articleByTitle($target);
                if ($target === '0') {
                    $r['avisos'][] = "Treino \"{$t['query']}\": o artigo não existe aqui (importe os artigos junto).";
                    continue;
                }
            }
            if (($t['type'] ?? '') === 'synonym') {
                $r['mantidos']++;   // o grupo de sinônimos já veio acima
                continue;
            }
            try {
                Teach::save((string) $t['query'], (string) $t['type'], $target);
                $r[$exists ? 'atualizados' : 'criados']++;
            } catch (RuleException $e) {
                $r['avisos'][] = "Treino \"{$t['query']}\": " . $e->getMessage();
            }
        }
    }

    /** Grupo de sinônimos normalizado (sem acento, em ordem) para comparar. */
    private static function normSyn(string $s): string
    {
        $t = array_values(array_filter(array_map(fn ($x) => Text::fold(trim($x)), explode(',', $s))));
        sort($t);
        return implode(',', $t);
    }

    private static function importSettings(array $values, bool $update, array &$r): void
    {
        $set = [];
        foreach ($values as $k => $v) {
            $cur = (string) Settings::get($k);
            $isDefault = $cur === (string) (Settings::DEFAULTS[$k] ?? '');
            if ($cur === (string) $v) {
                $r['mantidos']++;
            } elseif ($update || $isDefault) {
                $set[$k] = (string) $v;
                $r['atualizados']++;
            } else {
                $r['mantidos']++;
            }
        }
        if ($set) {
            Settings::set($set);
        }
    }

    private static function importIdeas(array $d, bool $update, array &$r): void
    {
        $c = (array) ($d['cfg'] ?? []);
        $c['profiles'] = self::profileIds((array) ($c['profiles'] ?? []), $r['avisos']);
        self::importSettings(['innovation_on' => (string) ($d['on'] ?? '1'), 'innovation_cfg' => json_encode($c, JSON_UNESCAPED_UNICODE)], $update, $r);
    }

    private static function importGeneral(array $d, bool $update, array &$r): void
    {
        $v = array_intersect_key($d, array_flip(self::GENERAL));
        $v['landing_profiles'] = implode(',', self::profileIds((array) ($d['landing_profiles'] ?? []), $r['avisos']));
        self::importSettings(array_map('strval', $v), $update, $r);
    }
}
