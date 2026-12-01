<?php

namespace GlpiPlugin\Ajuda;

/**
 * Modelos de artigo (Configuração → Modelos de artigo): o padrão de cada tipo de artigo da base.
 *
 * Um modelo junta:
 *  - perfil: quem vê (público usuário/técnico + perfis do GLPI; vazio = todos);
 *  - tema: cor, ícone e imagem de capa (enviada ou uma das cenas de ilustração);
 *  - layout: as seções do artigo (passo a passo, problema e solução, comunicado, perguntas e respostas), com
 *    os rótulos e o texto inicial que o editor já traz preenchido.
 * No "Novo artigo" escolhe-se o modelo (o assunto sugere um); o artigo guarda o modelo e os perfis, e a leitura
 * segue o tema e os rótulos do layout.
 */
class Template
{
    /** Layouts: chave => [nome, ícone, rótulo da introdução, rótulo dos passos, rótulo das observações, rótulo de cada item, descrição]. */
    public const LAYOUTS = [
        'passos' => ['Passo a passo', 'ti-list-numbers', 'Quando usar', 'Passo a passo', 'Observações', 'Passo', 'Introdução curta e passos numerados, um por ação.'],
        'problema' => ['Problema e solução', 'ti-alert-triangle', 'Sintoma (o que a pessoa vê)', 'Como resolver', 'Causa e como evitar', 'Passo', 'Para erros: o que aparece, como resolver e por que acontece.'],
        'comunicado' => ['Comunicado', 'ti-speakerphone', 'Comunicado', 'O que você precisa fazer', 'Dúvidas e contatos', 'Ação', 'Aviso da área, com capa grande e as ações esperadas.'],
        'faq' => ['Perguntas e respostas', 'ti-help-circle', 'Sobre o assunto', 'Perguntas e respostas', 'Ainda com dúvida?', 'Pergunta', 'Várias perguntas curtas sobre o mesmo assunto.'],
    ];

    /** Modelos criados na instalação. */
    public const SEED = [
        ['name' => 'Passo a passo', 'icon' => 'ti-tool', 'color' => '#3b82f6', 'layout' => 'passos', 'audience' => 'user', 'cover' => 'scene:',
            'intro' => 'Use este artigo quando...', 'steps' => ['Abra ...', 'Clique em ...', 'Confira se ...'], 'outro' => 'Se não resolver, abra um chamado informando o que já tentou.'],
        ['name' => 'Problema e solução', 'icon' => 'ti-alert-triangle', 'color' => '#f59e0b', 'layout' => 'problema', 'audience' => 'tech', 'cover' => 'scene:',
            'intro' => 'Aparece a mensagem "..." quando...', 'steps' => ['Confirme o sintoma', 'Aplique a correção', 'Teste se voltou ao normal'], 'outro' => 'Causa: ... Para evitar: ...'],
        ['name' => 'Comunicado', 'icon' => 'ti-speakerphone', 'color' => '#a855f7', 'layout' => 'comunicado', 'audience' => 'user', 'cover' => 'scene:',
            'intro' => 'A partir de ..., ...', 'steps' => ['O que você precisa fazer'], 'outro' => 'Dúvidas: fale com ...'],
        ['name' => 'Perguntas e respostas', 'icon' => 'ti-help-circle', 'color' => '#14b8a6', 'layout' => 'faq', 'audience' => 'user', 'cover' => 'scene:',
            'intro' => 'Respostas rápidas sobre ...', 'steps' => ['Pergunta 1?', 'Pergunta 2?'], 'outro' => 'Não achou sua dúvida? Pergunte ao assistente.'],
    ];

    private static ?array $all = null;

    public static function reset(): void
    {
        self::$all = null;
    }

    /** Cria os modelos iniciais (só se não houver nenhum). */
    public static function seed(): void
    {
        if (Db::rows('templates', [], ['id ASC'], 1)) {
            return;
        }
        foreach (self::SEED as $i => $t) {
            Db::insert('templates', ['name' => $t['name'], 'icon' => $t['icon'], 'color' => $t['color'], 'layout' => $t['layout'], 'audience' => $t['audience'],
                'profiles' => '', 'cover' => $t['cover'], 'intro' => $t['intro'], 'steps' => json_encode($t['steps'], JSON_UNESCAPED_UNICODE), 'outro' => $t['outro'],
                'categories' => '', 'rank' => ($i + 1) * 10, 'is_active' => 1, 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
        }
    }

    /** @return array<int, array> */
    public static function all(bool $activeOnly = false): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (Db::rows('templates', [], ['rank ASC', 'name ASC']) as $t) {
                $t['steps'] = json_decode((string) $t['steps'], true) ?: [];
                $t['profiles_ids'] = self::ids((string) $t['profiles']);
                $t['categories_ids'] = self::ids((string) $t['categories']);
                self::$all[(int) $t['id']] = $t;
            }
        }
        return $activeOnly ? array_filter(self::$all, fn ($t) => (int) $t['is_active']) : self::$all;
    }

    public static function get(int $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    public static function ids(string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)))));
    }

    /** Layout: [nome, ícone, rótulo intro, rótulo passos, rótulo observações, item, descrição]. */
    public static function layout(?array $t): array
    {
        return self::LAYOUTS[$t['layout'] ?? 'passos'] ?? self::LAYOUTS['passos'];
    }

    /** Modelo sugerido para um assunto (o assunto ou um acima dele); null se nenhum. */
    public static function forCategory(int $catId): ?array
    {
        $chain = array_reverse(array_map(fn ($c) => (int) $c['id'], $catId ? Category::path($catId) : []));
        foreach ($chain as $cid) {
            foreach (self::all(true) as $t) {
                if (in_array($cid, $t['categories_ids'], true)) {
                    return $t;
                }
            }
        }
        return null;
    }

    // ---------------------------------------------------------------- capa

    private static function dir(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/ajuda/covers';
    }

    /** HTML da capa de um modelo (imagem enviada, cena de ilustração ou nada), no tamanho pedido. */
    public static function cover(?array $t, array $article = [], string $size = 'lg'): string
    {
        $c = (string) ($t['cover'] ?? '');
        if ($c === '' || $c === 'none') {
            return '';
        }
        if (str_starts_with($c, 'scene:')) {
            $key = substr($c, 6);
            if ($key === '' && trim((string) ($article['title'] ?? '')) === '') {
                return '';   // automática sem artigo: quem chama mostra o ícone do modelo
            }
            $art = $article + ['illustration' => $key, 'categories_id' => 0, 'title' => '', 'keywords' => ''];
            if ($key !== '') {
                $art['illustration'] = $key;
            }
            return Illustration::render($art, $size);
        }
        return "<div class='aj-cover aj-cover-$size' style='--c:" . Ui::e((string) ($t['color'] ?? '#3b82f6')) . "'><img src='" . Ui::e(Menu::url('/ajax/cover.php?f=' . rawurlencode($c))) . "' alt=''></div>";
    }

    /** Caminho do arquivo de capa (para ajax/cover.php), ou '' se inválido. */
    public static function coverPath(string $name): string
    {
        if (!preg_match('/^[a-f0-9]{16}\.(png|jpe?g|webp|gif)$/', $name)) {
            return '';
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : '';
    }

    private static function storeCover(array $file): string
    {
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return '';
        }
        if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
            throw new RuleException('A imagem de capa pode ter até 3 MB.');
        }
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][(string) (@getimagesize($tmp)['mime'] ?? '')] ?? '';
        if ($ext === '') {
            throw new RuleException('A capa precisa ser uma imagem PNG, JPG, WEBP ou GIF.');
        }
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        $name = substr(bin2hex(random_bytes(8)), 0, 16) . '.' . $ext;
        if (!move_uploaded_file($tmp, self::dir() . '/' . $name)) {
            throw new RuleException('Não consegui guardar a imagem de capa.');
        }
        return $name;
    }

    /** Grava a capa vinda de um pacote (imagem em base64) e liga ao modelo. */
    public static function setCoverData(int $id, string $ext, string $b64): void
    {
        $ext = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true) ? $ext : 'png';
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) > 3 * 1024 * 1024 || !@getimagesizefromstring($bin)) {
            return;
        }
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        $name = substr(bin2hex(random_bytes(8)), 0, 16) . '.' . $ext;
        if (@file_put_contents(self::dir() . '/' . $name, $bin) !== false) {
            Db::update('templates', $id, ['cover' => $name]);
            self::reset();
        }
    }

    // ---------------------------------------------------------------- salvar

    public static function save(int $id, array $in, array $file = []): int
    {
        $name = Db::text($in['name'] ?? '', 80);
        if ($name === '') {
            throw new RuleException('Dê um nome ao modelo.');
        }
        $icon = (string) ($in['icon'] ?? 'ti-file-text');
        $color = (string) ($in['color'] ?? '#3b82f6');
        $old = $id ? self::get($id) : null;
        $cover = (string) ($in['cover_kind'] ?? 'scene') === 'none' ? 'none'
            : ((string) ($in['cover_kind'] ?? '') === 'image' ? (self::storeCover($file) ?: (string) ($old['cover'] ?? '')) : 'scene:' . preg_replace('/[^a-z0-9_]/', '', (string) ($in['scene'] ?? '')));
        if ((string) ($in['cover_kind'] ?? '') === 'image' && ($cover === '' || str_starts_with($cover, 'scene:') || $cover === 'none')) {
            throw new RuleException('Escolha a imagem de capa (PNG, JPG, WEBP ou GIF, até 3 MB).');
        }
        $steps = array_values(array_filter(array_map(fn ($l) => Db::text($l, 255), preg_split('/\R/', (string) ($in['steps'] ?? ''))), 'strlen'));
        $data = [
            'name' => $name, 'icon' => preg_match('/^ti-[a-z0-9-]{1,50}$/', $icon) ? $icon : 'ti-file-text', 'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#3b82f6',
            'layout' => isset(self::LAYOUTS[$in['layout'] ?? '']) ? $in['layout'] : 'passos', 'audience' => ($in['audience'] ?? 'user') === 'tech' ? 'tech' : 'user',
            'profiles' => implode(',', array_map('intval', (array) ($in['profiles'] ?? []))), 'cover' => $cover,
            'intro' => Db::text($in['intro'] ?? '', 4000), 'steps' => json_encode($steps, JSON_UNESCAPED_UNICODE), 'outro' => Db::text($in['outro'] ?? '', 4000),
            'categories' => implode(',', array_map('intval', (array) ($in['categories'] ?? []))), 'rank' => Db::int($in['rank'] ?? 100, 0, 9999, 100),
            'is_active' => empty($in['is_active']) ? 0 : 1, 'date_mod' => Db::now(),
        ];
        if ($id) {
            Db::update('templates', $id, $data);
        } else {
            $id = Db::insert('templates', $data + ['date_creation' => Db::now()]);
        }
        self::reset();
        Db::audit('template_save', 'template', $id, ['name' => $name]);
        return $id;
    }

    public static function delete(int $id): void
    {
        Db::delete('templates', ['id' => $id]);
        global $DB;
        $DB->update(Db::t('articles'), ['template_id' => 0], ['template_id' => $id]);
        self::reset();
        Db::audit('template_delete', 'template', $id);
    }

    /** Valores iniciais de um artigo novo pelo modelo. */
    public static function defaults(array $t): array
    {
        return ['template_id' => (int) $t['id'], 'audience' => $t['audience'], 'profiles' => (string) $t['profiles'], 'intro' => (string) $t['intro'],
            'outro' => (string) $t['outro'], 'steps' => array_map(fn ($s) => ['title' => $s, 'body' => ''], $t['steps'])];
    }

    /** Nomes dos perfis de um artigo/modelo (para mostrar). */
    public static function profileNames(string $csv): array
    {
        $all = Landing::profileOptions();
        return array_values(array_filter(array_map(fn ($id) => $all[$id] ?? '', self::ids($csv))));
    }
}
