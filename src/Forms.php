<?php

namespace GlpiPlugin\Ajuda;

/**
 * Formulários do catálogo de serviços do GLPI (GLPI 11 e 12, Glpi\Form) no Portal OAK e no assistente.
 * A lista vem do próprio catálogo do GLPI (FormProvider + controle de acesso de cada formulário), então cada
 * pessoa só vê os formulários que o GLPI deixaria ela abrir: área (entidade), perfil, grupo ou usuário.
 */
class Forms
{
    /** @var array<int, array>|null */
    private static ?array $cache = null;
    /** @var array<int, array>|null */
    private static ?array $cfgCache = null;

    /** Modelos de cartão no Portal. */
    public const MODELS = [
        'card'     => ['Cartão', 'Ícone, nome e descrição curta (padrão).'],
        'destaque' => ['Destaque', 'Cartão largo e colorido, ocupa duas colunas: para os pedidos mais importantes.'],
        'compacto' => ['Compacto', 'Uma linha só, com ícone e nome: bom para listas longas.'],
    ];

    public static function enabled(): bool
    {
        return class_exists(\Glpi\Form\ServiceCatalog\Provider\FormProvider::class)
            && class_exists(\Glpi\Form\ServiceCatalog\ItemRequest::class)
            && method_exists(\Session::class, 'getCurrentSessionInfo');
    }

    /**
     * Formulários que a pessoa logada pode abrir.
     * @return array<int, array{id:int, name:string, desc:string, category:string, category_id:int, pinned:bool, uses:int, url:string}>
     */
    public static function available(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        self::$cache = [];
        if (!self::enabled() || !\Session::getLoginUserID()) {
            return self::$cache;
        }
        try {
            $session = \Session::getCurrentSessionInfo();
            if ($session === null) {
                return self::$cache;
            }
            $request = new \Glpi\Form\ServiceCatalog\ItemRequest(
                access_parameters: new \Glpi\Form\AccessControl\FormAccessParameters(session_info: $session),
                items_per_page: 1000,
            );
            $forms = \Glpi\Form\ServiceCatalog\Provider\FormProvider::getInstance()->getItems($request);
        } catch (\Throwable $e) {
            return self::$cache;
        }
        if (!$forms) {
            return self::$cache;
        }
        global $DB, $CFG_GLPI;
        $ids = array_map(fn ($f) => (int) $f->getID(), $forms);
        $uses = [];
        foreach ($DB->request(['SELECT' => ['forms_forms_id', 'COUNT' => '* AS n'], 'FROM' => 'glpi_forms_answerssets',
            'WHERE' => ['forms_forms_id' => $ids], 'GROUPBY' => 'forms_forms_id']) as $r) {
            $uses[(int) $r['forms_forms_id']] = (int) $r['n'];
        }
        $cats = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename', 'name'], 'FROM' => 'glpi_forms_categories']) as $c) {
            $cats[(int) $c['id']] = (string) ($c['completename'] ?: $c['name']);
        }
        $cfgs = self::configs();
        $auto = Settings::get('forms_auto') !== '0';
        foreach ($forms as $f) {
            $id = (int) $f->getID();
            $cfg = $cfgs[$id] ?? null;
            // configurado como oculto, ou formulário novo quando o Portal espera a configuração: não aparece
            if (($cfg && !(int) $cfg['is_visible']) || (!$cfg && !$auto)) {
                continue;
            }
            $cid = (int) ($f->fields['forms_categories_id'] ?? 0);
            $category = $cats[$cid] ?? 'Outros';
            [$icon, $color] = self::look($category);
            self::$cache[$id] = [
                'id' => $id, 'name' => (string) $f->fields['name'],
                'desc' => Text::excerpt(strip_tags(html_entity_decode((string) ($f->fields['description'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 220),
                'category' => $category, 'category_id' => $cid,
                'pinned' => !empty($f->fields['is_pinned']) || ($cfg && (int) $cfg['is_featured']),
                'uses' => $uses[$id] ?? 0, 'url' => ($CFG_GLPI['root_doc'] ?? '') . '/Form/Render/' . $id,
                'icon' => ($cfg['icon'] ?? '') ?: $icon, 'color' => ($cfg['color'] ?? '') ?: $color,
                'model' => isset(self::MODELS[$cfg['model'] ?? '']) ? $cfg['model'] : 'card',
                'rank' => (int) ($cfg['rank'] ?? 100), 'keywords' => (string) ($cfg['keywords'] ?? ''),
            ];
        }
        return self::$cache;
    }

    /** Os mais úteis para a página inicial: fixados primeiro, depois os mais usados. */
    public static function top(int $limit = 6): array
    {
        $all = array_values(self::available());
        usort($all, fn ($a, $b) => ($b['pinned'] <=> $a['pinned']) ?: ($a['rank'] <=> $b['rank']) ?: ($b['uses'] <=> $a['uses']) ?: strcmp($a['name'], $b['name']));
        return array_slice($all, 0, $limit);
    }

    /** Nome legível: categorias da produção vêm em CAIXA ALTA ("REQUISIÇÃO DE TRANSPORTE" → "Requisição de transporte"). */
    public static function pretty(string $s): string
    {
        $s = trim($s);
        if ($s === '' || mb_strtoupper($s) !== $s || !preg_match('/\p{Lu}{3}/u', $s)) {
            return $s;
        }
        $small = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'as', 'os', 'para', 'com', 'em', 'no', 'na', 'nos', 'nas', 'ao', 'aos', 'um', 'uma', 'por', 'ou', 'se', 'sem'];
        $words = explode(' ', mb_strtolower($s));
        foreach ($words as $i => &$w) {
            if (mb_strlen($w) <= 3 && !in_array($w, $small, true) && !in_array($w, ['não', 'sim', 'seu', 'sua', 'via', 'uso', 'dia', 'mês', 'ano', 'cor', 'gás', 'luz', 'rede'], true) && preg_match('/^\p{L}+$/u', $w)) {
                $w = mb_strtoupper($w);   // siglas: PMO, TI, POC, VMO
            } elseif ($i === 0 || !in_array($w, $small, true)) {
                $w = mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
            }
        }
        return implode(' ', $words);
    }

    /** Área principal (1º nível da categoria) e o resto do caminho. @return array{0:string,1:string} */
    public static function area(string $category): array
    {
        $parts = array_map([self::class, 'pretty'], explode(' > ', $category));
        return [array_shift($parts) ?: 'Outros', implode(' › ', $parts)];
    }

    /** Agrupados pela área principal da categoria do catálogo (ordem alfabética). */
    public static function byCategory(): array
    {
        $g = [];
        foreach (self::available() as $f) {
            $g[self::area($f['category'])[0]][] = $f;
        }
        ksort($g, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($g as &$list) {
            usort($list, fn ($a, $b) => ($b['pinned'] <=> $a['pinned']) ?: ($a['rank'] <=> $b['rank']) ?: strcmp($a['name'], $b['name']));
        }
        return $g;
    }

    /**
     * Formulários que combinam com o texto (para o assistente): termos da pergunta no nome, na descrição
     * ou na categoria; o nome pesa mais. Só devolve com confiança razoável.
     * @return array<int, array> com 'score'
     */
    public static function search(string $text, int $limit = 2): array
    {
        $q = array_values(array_unique(Text::terms($text)));
        if (!$q) {
            return [];
        }
        // palavras que aparecem no nome de quase todo formulário não decidem nada
        $generic = Text::terms('solicitação solicitações requisição requisições serviço serviços abertura abrir chamado chamados registro '
            . 'formulário criação pedido pedidos outros geral novo nova antigo incidentes solicitar pedir preciso precisar quero fazer');
        $out = [];
        foreach (self::available() as $f) {
            $name = array_values(array_diff(Text::terms($f['name']), $generic));
            $rest = Text::terms($f['desc'] . ' ' . $f['category'] . ' ' . $f['keywords']);
            $name = array_values(array_unique(array_merge($name, array_diff(Text::terms($f['keywords']), $generic))));
            $hitName = array_values(array_intersect($q, $name));
            if ($hitName) {
                // um termo próprio do nome basta ("passagem", "coffee", "uber"); mais termos, mais certeza
                $hits = count($hitName);
                $out[] = $f + ['score' => 0.6 + 0.25 * min($hits, 3) / 3 + 0.15 * $hits / max(1, count($name)), 'by_name' => true];
                continue;
            }
            $hitRest = array_intersect($q, $rest);
            $score = count($hitRest) / count($q);
            if ($score >= 0.6 && count($hitRest) >= 2) {
                $out[] = $f + ['score' => $score * 0.9, 'by_name' => false];
            }
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($out, 0, $limit);
    }

    /** Ícone e cor pela categoria (primeiro nível). @return array{0:string,1:string} */
    public static function look(string $category): array
    {
        $top = mb_strtolower(explode(' > ', $category)[0]);
        return match (true) {
            str_contains($top, 'compra') => ['ti-shopping-cart', '#f59e0b'],
            str_contains($top, 'sistemas internos') => ['ti-device-desktop', '#3b82f6'],
            str_contains($top, 'controladoria'), str_contains($top, 'financ') => ['ti-calculator', '#10b981'],
            str_contains($top, 'suporte') => ['ti-headset', '#8b5cf6'],
            str_contains($top, 'pmo'), str_contains($top, 'projeto') => ['ti-briefcase', '#06b6d4'],
            str_contains($top, 'ativo') => ['ti-package', '#64748b'],
            str_contains($top, 'contrato') => ['ti-file-certificate', '#ec4899'],
            default => ['ti-forms', '#0ea5e9'],
        };
    }

    /** Cartão de um formulário (Portal e página Solicitações). */
    /** @param string $as '' = o visual escolhido para o formulário; 'lista' = linha compacta dos blocos de categoria */
    public static function card(array $f, string $as = ''): string
    {
        [$icon, $color] = self::look($f['category']);
        $icon = preg_match('/^ti-[a-z0-9-]{1,50}$/', (string) ($f['icon'] ?? '')) ? $f['icon'] : $icon;
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($f['color'] ?? '')) ? $f['color'] : $color;
        $model = $as === 'lista' ? 'lista' : (isset(self::MODELS[$f['model'] ?? '']) ? $f['model'] : 'card');
        $e = fn ($v) => Ui::e($v);
        $text = mb_strtolower($f['name'] . ' ' . $f['desc'] . ' ' . $f['category'] . ' ' . ($f['keywords'] ?? ''));
        return "<a class='aj-form-card m-$model' style='--c:$color' href='" . $e($f['url']) . "' data-aj-form data-text='" . $e($text) . "'>"
            . "<span class='ic'><i class='ti $icon'></i></span><span class='tx'>"
            . (($sub = self::area($f['category'])[1]) !== '' ? "<span class='sub'>" . $e($sub) . '</span>' : '')
            . '<b>' . $e($f['name']) . '</b>'
            . ($f['desc'] !== '' ? '<small>' . $e($f['desc']) . '</small>' : '') . '</span>'
            . ($f['pinned'] ? "<span class='pin' title='Em destaque'><i class='ti ti-pin'></i></span>" : '')
            . "<span class='go'>Abrir <i class='ti ti-arrow-right'></i></span></a>";
    }

    /** Configuração gravada de cada formulário (forms_forms_id => linha). */
    public static function configs(): array
    {
        if (self::$cfgCache === null) {
            self::$cfgCache = [];
            foreach (Db::rows('forms') as $r) {
                self::$cfgCache[(int) $r['forms_forms_id']] = $r;
            }
        }
        return self::$cfgCache;
    }

    /**
     * Todos os formulários do GLPI (tela de configuração, sem filtro de permissão), com a configuração e o visual efetivo.
     * 'is_new' = ainda não foi configurado no Portal.
     */
    public static function adminList(): array
    {
        if (!self::enabled()) {
            return [];
        }
        global $DB, $CFG_GLPI;
        $cats = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename', 'name'], 'FROM' => 'glpi_forms_categories']) as $c) {
            $cats[(int) $c['id']] = (string) ($c['completename'] ?: $c['name']);
        }
        $ents = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_entities']) as $en) {
            $ents[(int) $en['id']] = (string) $en['completename'];
        }
        $cfgs = self::configs();
        $auto = Settings::get('forms_auto') !== '0';
        $out = [];
        foreach ($DB->request(['FROM' => 'glpi_forms_forms', 'WHERE' => ['is_deleted' => 0], 'ORDER' => 'name']) as $f) {
            $id = (int) $f['id'];
            $cfg = $cfgs[$id] ?? null;
            $category = $cats[(int) $f['forms_categories_id']] ?? 'Outros';
            [$icon, $color] = self::look($category);
            $out[$id] = [
                'id' => $id, 'name' => (string) $f['name'], 'desc' => Text::excerpt(strip_tags(html_entity_decode((string) ($f['description'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 220),
                'category' => $category, 'entity' => $ents[(int) $f['entities_id']] ?? '', 'is_active' => (int) $f['is_active'] === 1,
                'is_new' => $cfg === null, 'on_portal' => $cfg ? (bool) (int) $cfg['is_visible'] : $auto, 'is_visible' => $cfg ? (int) $cfg['is_visible'] : 1,
                'is_featured' => (int) ($cfg['is_featured'] ?? 0), 'pinned' => (bool) (int) ($cfg['is_featured'] ?? 0), 'rank' => (int) ($cfg['rank'] ?? 100),
                'icon' => ($cfg['icon'] ?? '') ?: $icon, 'color' => ($cfg['color'] ?? '') ?: $color, 'model' => $cfg['model'] ?? 'card',
                'keywords' => (string) ($cfg['keywords'] ?? ''), 'url' => ($CFG_GLPI['root_doc'] ?? '') . '/Form/Render/' . $id,
                'date_creation' => (string) ($f['date_creation'] ?? ''),
            ];
        }
        return $out;
    }

    /** Grava ícone, cor, modelo, exibição, destaque, ordem e palavras extras de um formulário. */
    public static function saveConfig(int $formId, array $in): void
    {
        global $DB;
        if ($formId <= 0 || !countElementsInTable('glpi_forms_forms', ['id' => $formId])) {
            throw new RuleException('Formulário não encontrado.');
        }
        $icon = (string) ($in['icon'] ?? '');
        $color = (string) ($in['color'] ?? '');
        $data = [
            'icon' => preg_match('/^ti-[a-z0-9-]{1,50}$/', $icon) ? $icon : '',
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '',
            'model' => isset(self::MODELS[$in['model'] ?? '']) ? (string) $in['model'] : 'card',
            'is_visible' => empty($in['is_visible']) ? 0 : 1, 'is_featured' => empty($in['is_featured']) ? 0 : 1,
            'rank' => Db::int($in['rank'] ?? 100, 0, 9999, 100), 'keywords' => Db::text($in['keywords'] ?? '', 2000),
            'users_id' => (int) \Session::getLoginUserID(), 'date_mod' => Db::now(),
        ];
        $row = Db::rows('forms', ['forms_forms_id' => $formId])[0] ?? null;
        if ($row) {
            Db::update('forms', (int) $row['id'], $data);
        } else {
            Db::insert('forms', $data + ['forms_forms_id' => $formId, 'date_creation' => Db::now()]);
        }
        Db::audit('form_portal_save', 'form', $formId, $data);
        self::reset();
    }

    /** Quantos formulários ativos ainda não foram configurados no Portal. */
    public static function newCount(): int
    {
        return count(array_filter(self::adminList(), fn ($f) => $f['is_new'] && $f['is_active']));
    }

    /** Para os testes. */
    public static function reset(): void
    {
        self::$cache = null;
        self::$cfgCache = null;
    }
}
