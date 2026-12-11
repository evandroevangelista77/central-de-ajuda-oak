<?php

namespace GlpiPlugin\Ajuda;

/**
 * Ensino dos plugins: artigos da base que ensinam a usar o CRM, o Customer 360, a Central de Chamados e o OAK Travel, gerados a partir do
 * conhecimento que cada plugin já mantém para o assistente (perguntas e respostas por grupo), e a trilha de aprendizado do assistente.
 *
 *  - Training::build() cria/atualiza (idempotente, por título) uma categoria por plugin ("Usando o CRM"...), um artigo por grupo
 *    ("CRM: Esteira de venda"), com um passo por pergunta, e o artigo "trilha" ("Como aprender a usar o CRM") ligado aos demais.
 *    Rode de novo depois de atualizar um plugin: os artigos acompanham o texto do assistente.
 *  - Training::learn() é a resposta do assistente a "como aprendo a usar...?": o caminho recomendado, com botão para cada artigo.
 *  - Os artigos entram no pacote "Levar para outro ambiente": a caixa "Só os artigos de ensino dos plugins" exporta apenas esses
 *    (Package::export com $only = 'ensino') para importar na produção.
 */
class Training
{
    /** plugin => [nome do plugin, categoria, ícone, cor, classe de conhecimento, apelido nos textos] */
    public const PLUGINS = [
        'crm' => ['CRM', 'Usando o CRM', 'ti-message-2', '#10b981', 'o CRM'],
        'customer360' => ['Customer 360', 'Usando o Customer 360', 'ti-target-arrow', '#6366f1', 'o Customer 360'],
        'gestaoeventos' => ['Gestão de Eventos', 'Usando a Gestão de Eventos', 'ti-calendar-event', '#f97316', 'a Gestão de Eventos'],
        'chamados' => ['Central de Chamados', 'Usando a Central de Chamados', 'ti-ticket', '#0ea5e9', 'a Central de Chamados'],
        'qualidade360' => ['Qualidade 360', 'Usando o Qualidade 360', 'ti-certificate', '#2f9e44', 'o Qualidade 360'],
        'oaktravel' => ['OAK Travel', 'Usando o OAK Travel', 'ti-plane-departure', '#0ea5e9', 'o OAK Travel'],
    ];

    /** Nomes das categorias de ensino (usado para exportar só estes artigos). */
    public static function categoryNames(): array
    {
        return array_column(self::PLUGINS, 1);
    }

    /** Conhecimento do plugin: ['groups' => [chave => [nome, ícone]], 'topics' => [[grupo, título, texto], ...]] ou null se o plugin não está ativo. */
    public static function knowledge(string $plugin): ?array
    {
        if (!\Plugin::isPluginActive($plugin)) {
            return null;
        }
        try {
            switch ($plugin) {
                case 'crm':
                    if (!class_exists(\GlpiPlugin\Crm\Assistente::class)) {
                        return null;
                    }
                    $K = \GlpiPlugin\Crm\Assistente::class;
                    return ['groups' => $K::GROUPS, 'topics' => array_values(array_map(fn ($t) => [$t[0], $t[1], $t[3]], $K::topics()))];
                case 'customer360':
                    if (!class_exists(\GlpiPlugin\Customer360\Assistente::class)) {
                        return null;
                    }
                    $K = \GlpiPlugin\Customer360\Assistente::class;
                    return ['groups' => $K::GROUPS, 'topics' => array_values(array_map(fn ($t) => [$t[0], $t[1], $t[3]], $K::topics()))];
                case 'gestaoeventos':
                    if (!class_exists(\GlpiPlugin\Gestaoeventos\Assistente::class)) {
                        return null;
                    }
                    $K = \GlpiPlugin\Gestaoeventos\Assistente::class;
                    return ['groups' => $K::GROUPS, 'topics' => array_values(array_map(fn ($t) => [$t[0], $t[1], $t[3]], $K::topics()))];
                case 'oaktravel':
                    if (!class_exists(\GlpiPlugin\Oaktravel\Assistente::class)) {
                        return null;
                    }
                    $K = \GlpiPlugin\Oaktravel\Assistente::class;
                    return ['groups' => $K::GROUPS, 'topics' => array_values(array_map(fn ($t) => [$t[0], $t[1], $t[3]], $K::topics()))];
                case 'qualidade360':
                    if (!class_exists(\GlpiPlugin\Qualidade360\Assistente::class)) {
                        return null;
                    }
                    $K = \GlpiPlugin\Qualidade360\Assistente::class;
                    return ['groups' => $K::GROUPS, 'topics' => array_values(array_map(fn ($t) => [$t[0], $t[1], $t[3]], $K::topics()))];
                case 'chamados':
                    if (!class_exists(\GlpiPlugin\Chamados\Guide::class)) {
                        return null;
                    }
                    $G = \GlpiPlugin\Chamados\Guide::class;
                    $topics = [];
                    foreach ($G::topics() as $k => $t) {
                        $topics[] = [$t[0], $t[1], $G::text($k, 0)];
                    }
                    return ['groups' => $G::GROUPS, 'topics' => $topics];
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    private static function articleId(string $title, int $cat): int
    {
        return (int) (Db::rows('articles', ['title' => $title, 'categories_id' => $cat, 'NOT' => ['status' => 'archived']], ['id ASC'], 1)[0]['id'] ?? 0);
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace(['{status}', '{sla}', '{anexos}', '{tecnico}', '{pendencia}', '{upload}'], '', $s)));
    }

    /**
     * Cria ou atualiza os artigos de ensino. @param string[] $plugins vazio = todos os ativos
     * @return array<string,array{categoria:int,artigos:int,trilha:int}> por plugin
     */
    public static function build(array $plugins = [], bool $publish = true): array
    {
        $out = [];
        foreach (self::PLUGINS as $plugin => [$name, $catName, $icon, $color]) {
            if ($plugins && !in_array($plugin, $plugins, true)) {
                continue;
            }
            $k = self::knowledge($plugin);
            if (!$k) {
                continue;
            }
            $catId = (int) (Db::rows('categories', ['name' => $catName, 'parent_id' => 0], ['id ASC'], 1)[0]['id'] ?? 0);
            $catId = Category::save($catId, ['name' => $catName, 'icon' => $icon, 'color' => $color, 'rank' => 6, 'is_active' => 1,
                'description' => 'Aprenda a usar ' . (self::PLUGINS[$plugin][4]) . ' passo a passo: do primeiro acesso às situações do dia a dia.',
                'keywords' => mb_strtolower($name) . ', como usar, aprender, treinamento, tutorial, manual, passo a passo, primeiros passos']);
            $ids = [];
            $groupTitles = [];
            foreach ($k['groups'] as $g => [$gName, $gIcon]) {
                $tops = array_values(array_filter($k['topics'], fn ($t) => $t[0] === $g));
                if (!$tops) {
                    continue;
                }
                $title = $name . ': ' . $gName;
                $steps = array_map(fn ($t) => ['title' => $t[1], 'body' => self::clean($t[2])], $tops);
                $kw = mb_strtolower($name . ', ' . $gName . ', ' . implode(', ', array_map(fn ($t) => rtrim($t[1], '?'), array_slice($tops, 0, 6))));
                $id = Article::save(self::articleId($title, $catId), [
                    'title' => $title, 'categories_id' => $catId, 'audience' => 'user', 'source' => 'ensino',
                    'summary' => count($tops) . ' respostas, do básico às situações de erro.',
                    'keywords' => mb_substr($kw, 0, 1000),
                    'intro' => 'Neste guia você aprende: ' . implode('; ', array_map(fn ($t) => rtrim(mb_strtolower($t[1]), '?'), array_slice($tops, 0, 5))) . (count($tops) > 5 ? '; e mais.' : '.')
                        . "\n\nDúvida em qualquer ponto? Clique no botão \"Dúvida sobre " . $name . "?\" (assistente), que responde só sobre este assunto e mostra o que está acontecendo agora.",
                ], $steps, $publish ? 'publish' : 'draft');
                $ids[$g] = $id;
                $groupTitles[$g] = [$title, $gName, count($tops)];
            }
            // trilha de aprendizado: a ordem recomendada, ligada aos guias
            $trail = 'Como aprender a usar ' . self::PLUGINS[$plugin][4] . ' (trilha de aprendizado)';
            $steps = [];
            $n = 0;
            foreach ($groupTitles as $g => [$title, $gName, $cnt]) {
                $n++;
                $steps[] = ['title' => $n . '. ' . $gName, 'body' => 'Leia o guia "' . $title . '" (' . $cnt . ' respostas). Depois, treine na própria tela e tire dúvidas no assistente.'];
            }
            $tid = Article::save(self::articleId($trail, $catId), [
                'title' => $trail, 'categories_id' => $catId, 'audience' => 'user', 'source' => 'ensino', 'is_pinned' => 1, 'related' => array_values($ids),
                'summary' => 'O caminho recomendado para quem está começando: ' . count($ids) . ' guias, na ordem.',
                'keywords' => 'aprender ' . mb_strtolower($name) . ', como aprendo, treinamento, tutorial, curso, capacitação, primeiros passos, começar, iniciante, manual',
                'intro' => 'Siga os guias na ordem. Cada um tem passos curtos e termina com as situações de erro mais comuns. Em qualquer tela, o botão "Dúvida sobre ' . $name . '?" abre o assistente: ele responde só sobre ' . $name
                    . ', mostra o que está acontecendo agora e ensina o que você perguntar.',
                'outro' => 'Dica: treine com dados de teste antes de usar com clientes reais.',
            ], $steps, $publish ? 'publish' : 'draft');
            $out[$plugin] = ['categoria' => $catId, 'artigos' => count($ids), 'trilha' => $tid];
        }
        return $out;
    }

    /** Artigos de ensino já publicados de um plugin: [['id','title','summary','url'], ...] (trilha primeiro). */
    public static function articles(string $plugin): array
    {
        if (!isset(self::PLUGINS[$plugin])) {
            return [];
        }
        $cat = (int) (Db::rows('categories', ['name' => self::PLUGINS[$plugin][1], 'parent_id' => 0], ['id ASC'], 1)[0]['id'] ?? 0);
        if (!$cat) {
            return [];
        }
        $rows = Db::rows('articles', ['categories_id' => $cat, 'status' => 'published'], ['is_pinned DESC', 'id ASC']);
        return array_map(fn ($a) => ['id' => (int) $a['id'], 'title' => (string) $a['title'], 'summary' => (string) $a['summary'], 'url' => Article::url((int) $a['id'])], $rows);
    }

    /**
     * Resposta do assistente a "como aprendo a usar o <plugin>?": o caminho recomendado e um botão por artigo.
     * Sem artigos ainda, orienta pelas perguntas do próprio assistente. @return array{0:string,1:array,2:array}
     */
    public static function learn(string $plugin): array
    {
        $name = self::PLUGINS[$plugin][0] ?? $plugin;
        $arts = self::articles($plugin);
        $actions = [];
        $text = 'Para aprender a usar ' . (self::PLUGINS[$plugin][4] ?? $name) . ", este é o caminho:\n";
        if ($arts) {
            $n = 0;
            foreach ($arts as $a) {
                $isTrail = $n === 0 && str_contains($a['title'], 'trilha');
                $text .= ($isTrail ? "\n• Comece pela trilha: " : "\n" . ($n) . '. ') . $a['title'] . ($a['summary'] !== '' && !$isTrail ? ' — ' . $a['summary'] : '');
                $actions[] = ['kind' => 'app', 'label' => mb_substr(preg_replace('/^' . preg_quote($name, '/') . ': /u', '', $a['title']) ?: $a['title'], 0, 36), 'icon' => $isTrail ? 'ti-route' : 'ti-book', 'url' => $a['url']];
                $n++;
            }
            $text .= "\n\nDepois de ler, treine na própria tela. Se travar, é só perguntar aqui: eu respondo só sobre " . $name . ' e mostro o que está acontecendo agora.';
        } else {
            $text .= "\nAinda não há artigos de ensino publicados na base. Peça ao administrador para gerar em Central de Ajuda → Levar para outro ambiente → \"Artigos de ensino dos plugins\". Enquanto isso, pergunte aqui: por exemplo, \"o que é\" e \"como faço\" sobre qualquer tela.";
        }
        return [$text, array_slice($actions, 0, 8), []];
    }

    /** A pergunta é "quero aprender / treinamento / tutorial / primeiros passos"? */
    public static function isLearn(string $question): bool
    {
        return (bool) preg_match('/\b(aprend\w*|treinament\w*|treinar|tutorial|tutoriais|capacitac\w*|curso|primeiros passos|comecar a usar|por onde comeco|iniciante|guia de uso|manual|ensin\w*)\b/', Text::fold($question));
    }
}
