<?php

namespace GlpiPlugin\Ajuda;

/**
 * Com quais plugins o assistente conversa (Configuração → "O assistente conversa com").
 *
 * Hoje: Chamados (status por número, por cliente/área, pendentes, SLA vencido e "meus chamados").
 * Mais pra frente, outro plugin entra sem mexer na Central, registrando em plugin_init_<nome>():
 *
 *   $PLUGIN_HOOKS['ajuda_assist']['<chave>'] = fn () => [
 *       'key' => '<chave>', 'name' => 'Nome', 'icon' => 'ti-...', 'desc' => 'O que o assistente consegue responder',
 *       'answer' => fn (string $pergunta): ?array => null | [texto, [ações]],   // null = não é com este plugin
 *   ];
 *
 * O administrador liga ou desliga cada um; o que não está ligado o assistente não consulta.
 *
 * ASSUNTO PRÓPRIO (ex.: CRM): a integração pode declarar 'subject' => '<chave>' (+ 'subject_name', 'examples').
 *   - Na conversa geral do Portal ela responde só quando a pergunta é claramente dela (chamado($q) sem o 2º argumento).
 *   - Nas telas do plugin, Embed::assistant(['context' => ['subject' => '<chave>']]) abre o assistente "fechado" nesse
 *     assunto: responde chamado($q, true) e NADA além disso (sem base de artigos, sem chamados, sem formulários). Pergunta de
 *     outro assunto (ex.: chamados) recebe um aviso e o caminho para o lugar certo.
 *   - 'includes' => ['<assunto>'] (opcional): outros assuntos que este também responde (ex.: o Customer 360 inclui o CRM).
 *   - 'knowledge' => ['categories' => [...], 'sync' => callable, 'label' => '...'] (opcional): o assunto também responde com os artigos publicados nessas
 *     categorias da base (Knowledge::fromBase); em Configuração o administrador vê quantos consome e pode sincronizar.
 *   - SEPARAÇÃO RÍGIDA: pergunta que é de outro assunto (claims dele) e não é deste não é respondida: só o aviso e o caminho certo.
 *   - 'examples' = [[rótulo, ícone, pergunta], ...] ou grupos [['title','icon','chips'=>[...]], ...] (saudação do assunto).
 */
class Integrations
{
    /** Integrações que já vêm na Central. */
    private const BUILTIN = [
        'chamados' => ['name' => 'Chamados', 'icon' => 'ti-ticket', 'color' => '#f59e0b',
            'desc' => 'Status de um chamado pelo número; abertos, pendentes e com SLA vencido por cliente ou área; "meus chamados". Mostra a última atualização, quem atuou e o motivo da pendência. Respeita o que cada pessoa pode ver.'],
    ];

    private static array $context = [];

    /** Contexto da tela de onde veio a pergunta (só números e textos curtos: ex. ['ticket' => 1097, 'screen' => 'ficha']). */
    public static function setContext(array $ctx): void
    {
        $clean = [];
        foreach (array_slice($ctx, 0, 10, true) as $k => $v) {
            if (is_string($k) && preg_match('/^\w{1,30}$/', $k) && (is_int($v) || (is_string($v) && mb_strlen($v) <= 60))) {
                $clean[$k] = is_string($v) && ctype_digit($v) ? (int) $v : $v;
            }
        }
        self::$context = $clean;
    }

    public static function context(): array
    {
        return self::$context;
    }


    // ------------------------------------------------------------------ assuntos (telas que "fecham" o assistente)

    /** Assunto da tela de onde veio a pergunta ('' = conversa geral). Só vale se a integração do assunto existe e está ligada. */
    public static function subject(): string
    {
        $s = (string) (self::$context['subject'] ?? '');
        return ($s !== '' && self::subjectInfo($s)) ? $s : '';
    }

    /**
     * Dados do assunto (integração registrada e ligada): chave, nome, ícone, cor, exemplos (grupos de atalhos) e a integração.
     * @return array{subject:string,key:string,name:string,icon:string,color:string,groups:array,chips:array,integration:array}|null
     */
    public static function subjectInfo(string $subject): ?array
    {
        if ($subject === '') {
            return null;
        }
        // 1º só os assuntos que o próprio plugin registra (barato); a leitura automática varre todos os plugins e só entra se preciso
        $found = null;
        foreach ([false, true] as $withReader) {
            foreach (self::external($withReader) as $k => $d) {
                if ((string) ($d['subject'] ?? '') === $subject && self::enabled($k)) {
                    $found = [$k, $d];
                    break 2;
                }
            }
        }
        if ($found) {
            [$k, $d] = $found;
            $ex = $d['examples'] ?? [];
            $ex = is_callable($ex) ? $ex() : $ex;
            $groups = [];
            $chips = [];
            foreach ((array) $ex as $row) {
                if (is_array($row) && isset($row['chips'])) {
                    $groups[] = ['title' => (string) ($row['title'] ?? ''), 'icon' => (string) ($row['icon'] ?? 'ti-point'), 'chips' => (array) $row['chips']];
                    $chips = array_merge($chips, (array) $row['chips']);
                } elseif (is_array($row) && count($row) >= 3) {
                    $chips[] = ['label' => (string) $row[0], 'icon' => (string) $row[1], 'ask' => (string) $row[2]];
                } elseif (is_array($row) && isset($row['label'], $row['ask'])) {
                    $chips[] = $row + ['icon' => 'ti-help-circle'];
                }
            }
            if (!$groups && $chips) {
                $groups[] = ['title' => 'Dúvidas sobre ' . ($d['subject_name'] ?? $d['name']), 'icon' => (string) $d['icon'], 'chips' => $chips];
            }
            // atalhos curtos para as respostas ("e agora?"): até 3 de cada grupo, no máximo 6
            $sample = [];
            foreach ($groups as $g) {
                $sample = array_merge($sample, array_slice($g['chips'], 0, 3));
            }
            return ['subject' => $subject, 'key' => $k, 'name' => (string) ($d['subject_name'] ?? $d['name']), 'icon' => (string) $d['icon'], 'color' => (string) $d['color'],
                'groups' => $groups, 'chips' => array_slice($sample, 0, 6), 'all_chips' => $chips, 'integration' => $d];
        }
        return null;
    }

    /** Assuntos disponíveis (integrações ligadas que declaram 'subject'): [chave => nome]. */
    public static function subjects(): array
    {
        $out = [];
        foreach (self::external() as $k => $d) {
            if (!empty($d['subject']) && self::enabled($k)) {
                $out[(string) $d['subject']] = (string) ($d['subject_name'] ?? $d['name']);
            }
        }
        return $out;
    }

    /**
     * Pergunta feita numa tela de assunto fechado: só a integração do assunto responde.
     * @return array{0:string,1:array,2:array,3:string} texto, ações, atalhos, resultado (plugin | none | offtopic)
     */
    public static function answerInSubject(string $question): array
    {
        $info = self::subjectInfo(self::subject());
        if (!$info) {
            return ['', [], [], 'none'];
        }
        $name = $info['name'];
        $snap = fn (): ?array => self::snapshotOf($info);
        $general = ['kind' => 'app', 'label' => 'Assistente geral do Portal', 'icon' => 'ti-message-chatbot', 'url' => Menu::url('/front/assistente.php')];
        // SEPARAÇÃO RÍGIDA: pergunta de outro assunto (ex.: chamado dentro do CRM, comercial dentro de Chamados) nunca é respondida aqui,
        // nem pela integração nem pelo retrato do momento: só o aviso e o caminho certo
        $other = self::otherSubject($question, $info['subject'], (array) ($info['integration']['includes'] ?? []));
        $mine = false;
        if ($other && is_callable($info['integration']['claims'] ?? null)) {
            try {
                $mine = (bool) ($info['integration']['claims'])($question);
            } catch (\Throwable $e) {
                $mine = false;
            }
        }
        if ($other && !$mine) {
            return ['Aqui eu respondo só sobre ' . $name . '. ' . $other['name'] . ' é outro assunto: ' . $other['how'], array_merge($other['actions'], [$general]), $info['chips'], 'offtopic'];
        }
        // "o que está acontecendo?": o retrato do momento, lido na hora
        if (preg_match('/\b(o que (esta |ta )?(acontecendo|rolando|mudou)|como (esta|estao|anda|andam) (tudo|as coisas|o dia|o movimento|o momento)|me atualiz\w*|me de um (resumo|panorama)|panorama( geral)?|visao geral|situacao (atual|geral|de hoje)|novidades|o que (ha|tem) de novo|resumo (do (momento|dia)|geral|de hoje))\b/', Text::fold($question)) && ($s = $snap())) {
            return [$s[0], $s[1], $s[2] ?: $info['chips'], 'plugin'];
        }
        $r = null;
        try {
            $r = ($info['integration']['answer'])($question, true);
        } catch (\Throwable $e) {
            trigger_error('Central de Ajuda: integração ' . $info['key'] . ' falhou: ' . $e->getMessage(), E_USER_WARNING);
        }
        if (is_array($r) && isset($r[0]) && is_string($r[0]) && $r[0] !== '') {
            return [$r[0], is_array($r[1] ?? null) ? $r[1] : [], is_array($r[2] ?? null) ? $r[2] : [], 'plugin'];
        }
        // artigos publicados nas categorias do assunto: o assistente consome a base (os gerados pelo plugin e os criados à mão)
        if (($kn = $info['integration']['knowledge']['categories'] ?? null) && ($b = Knowledge::fromBase((array) $kn, $question))) {
            return [$b[0], array_merge($b[1], []), $b[2] ?: $info['chips'], 'article'];
        }
        if ($other) {
            return ['Aqui eu respondo só sobre ' . $name . '. ' . $other['name'] . ' é outro assunto: ' . $other['how'], array_merge($other['actions'], [$general]), $info['chips'], 'offtopic'];
        }
        // sem resposta: não inventa nem mostra dados soltos; diz o que cabe aqui e oferece as dúvidas do assunto
        return ['Isso não parece ser do assunto ' . $name . ", ou eu não achei a resposta. Nesta tela eu respondo só sobre {$name} e não uso a base de outros assuntos."
            . "\nReformule citando a tela, o cliente ou o código, escolha uma das dúvidas abaixo ou, se a pergunta for de outro assunto, use o assistente geral do Portal.",
            [$general], $info['chips'], 'none'];
    }

    /**
     * Base de artigos que o assunto consome: ['categories' => [...], 'articles' => N, 'sync' => bool, 'label' => ...] ou null.
     * Declarada pela integração: 'knowledge' => ['categories' => ['Nome'...], 'sync' => callable, 'label' => 'texto'].
     */
    public static function knowledgeInfo(string $key): ?array
    {
        $d = self::external()[$key] ?? null;
        $k = $d['knowledge'] ?? null;
        if (!is_array($k) || empty($k['categories'])) {
            return null;
        }
        return ['categories' => array_values((array) $k['categories']), 'articles' => Knowledge::articleCount((array) $k['categories']), 'sync' => is_callable($k['sync'] ?? null),
            'label' => (string) ($k['label'] ?? implode(', ', (array) $k['categories']))];
    }

    /** Sincroniza a base do assunto (cria/atualiza os artigos que o plugin gera). @return array{0:bool,1:string} sucesso e mensagem */
    public static function syncKnowledge(string $key): array
    {
        $d = self::external()[$key] ?? null;
        $fn = $d['knowledge']['sync'] ?? null;
        if (!is_callable($fn)) {
            return [false, 'Este assunto não gera artigos sozinho.'];
        }
        try {
            $r = $fn();
            return [true, is_string($r) && $r !== '' ? $r : 'Base sincronizada.'];
        } catch (\Throwable $e) {
            return [false, 'Não consegui sincronizar: ' . $e->getMessage()];
        }
    }

    /** Retrato do momento do assunto: [texto, ações, atalhos] (callable 'snapshot' da integração) ou null. */
    private static function snapshotOf(array $info): ?array
    {
        $fn = $info['integration']['snapshot'] ?? null;
        if (!is_callable($fn)) {
            return null;
        }
        try {
            $r = $fn();
            return is_array($r) && isset($r[0]) && is_string($r[0]) && $r[0] !== '' ? [$r[0], (array) ($r[1] ?? []), (array) ($r[2] ?? [])] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Uma linha com o momento do assunto (callable 'pulse'), para a saudação. */
    public static function pulseOf(array $info): string
    {
        $fn = $info['integration']['pulse'] ?? null;
        if (!is_callable($fn)) {
            return '';
        }
        try {
            return trim((string) $fn());
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** A pergunta é de outro assunto conhecido (chamados ou outra integração com assunto próprio)? @return array{name:string,how:string,actions:array}|null */
    private static function otherSubject(string $question, string $current, array $includes = []): ?array
    {
        $f = Text::fold($question);
        if ($current !== 'chamados' && !in_array('chamados', $includes, true) && self::enabled('chamados') && (TicketStatus::detect($question) || preg_match('/\b(chamad\w*|tickets?|incidentes?)\b/u', $f))) {
            $actions = [];
            $apps = Apps::visible();
            if (isset($apps['newfront']['url'])) {
                $actions[] = ['kind' => 'app', 'label' => 'Abrir o NewFront', 'icon' => 'ti-ticket', 'url' => (string) $apps['newfront']['url']];
            }
            return ['name' => 'Chamados', 'how' => 'pergunte no assistente geral do Portal (ele informa o status e orienta) ou abra o NewFront.', 'actions' => $actions];
        }
        foreach (self::external() as $k => $d) {
            $sub = (string) ($d['subject'] ?? '');
            if ($sub === '' || $sub === $current || in_array($sub, $includes, true) || !self::enabled($k) || !is_callable($d['claims'] ?? null)) {
                continue;
            }
            try {
                if (($d['claims'])($question)) {
                    return ['name' => (string) ($d['subject_name'] ?? $d['name']), 'how' => 'pergunte no assistente geral do Portal ou na tela desse assunto.', 'actions' => []];
                }
            } catch (\Throwable $e) {
                // claims quebrado não derruba o assistente
            }
        }
        return null;
    }

    /** Chaves ligadas pelo administrador. */
    public static function enabledKeys(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', Settings::get('assist_plugins')))));
    }

    public static function enabled(string $key): bool
    {
        return in_array($key, self::enabledKeys(), true);
    }

    /** Integrações registradas por outros plugins (gancho ajuda_assist). */
    private static function external(bool $withReader = true): array
    {
        global $PLUGIN_HOOKS;
        $out = [];
        foreach ((array) ($PLUGIN_HOOKS['ajuda_assist'] ?? []) as $plugin => $fn) {
            try {
                $d = is_callable($fn) ? $fn() : $fn;
                if (is_array($d) && !empty($d['key']) && !empty($d['name']) && is_callable($d['answer'] ?? null) && !isset(self::BUILTIN[$d['key']])) {
                    $out[(string) $d['key']] = $d + ['icon' => 'ti-plug', 'color' => '#3b82f6', 'desc' => '', 'plugin' => (string) $plugin];
                }
            } catch (\Throwable $e) {
                // registro quebrado de outro plugin não derruba o assistente
            }
        }
        if (!$withReader) {
            return $out;
        }
        // leitura automática: qualquer outro plugin ativo pode ser ligado sem código (Reader)
        try {
            foreach (Reader::candidates() as $plugin => $app) {
                $d = Reader::registration($plugin, $app);
                $out[$d['key']] = $d;
            }
        } catch (\Throwable $e) {
            // sem leitura automática, o resto segue
        }
        return $out;
    }

    /**
     * Lista para a configuração: as que funcionam (ligáveis) e os demais sistemas do Portal ("em breve").
     * @return array<string, array{name:string, icon:string, color:string, desc:string, ready:bool, on:bool}>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::BUILTIN + self::external() as $k => $d) {
            $out[$k] = ['name' => $d['name'], 'icon' => $d['icon'], 'color' => $d['color'], 'desc' => $d['desc'], 'ready' => true, 'on' => self::enabled($k),
                'subject' => !empty($d['subject']) ? (string) ($d['subject_name'] ?? $d['name']) : '', 'auto' => !empty($d['auto']),
                'knowledge' => !empty($d['knowledge']['categories']) ? (int) Knowledge::articleCount((array) $d['knowledge']['categories']) : null];
        }
        foreach (Apps::catalog() as $k => $a) {
            // só plugins ativos (as telas nativas do GLPI e a própria Central ficam de fora)
            $plugin = (string) ($a['plugin'] ?? '');
            if ($plugin === '' || $plugin === 'ajuda' || $plugin === 'newfront' || isset($out[$k]) || isset($out[$plugin]) || isset($out[Reader::PREFIX . $plugin]) || !\Plugin::isPluginActive($plugin)) {
                continue;
            }
            $out[$k] = ['name' => (string) $a['name'], 'icon' => (string) $a['icon'], 'color' => (string) $a['color'],
                'desc' => 'Ainda não conversa com o assistente: hoje ele só leva até a tela do sistema.', 'ready' => false, 'on' => false];
        }
        return $out;
    }

    /** Chaves válidas para salvar (só as que já funcionam). */
    public static function readyKeys(): array
    {
        return array_keys(self::BUILTIN + self::external());
    }

    /**
     * Pergunta feita ao assistente: alguma integração ligada responde? @return array{0:string,1:array,2:string}|null texto, ações, chave
     */
    public static function answer(string $question): ?array
    {
        // integrações marcadas 'first' (ex.: orientação de uso da ficha) respondem antes do status por número
        if (($r = self::fromExternal($question, true))) {
            return $r;
        }
        if (self::enabled('chamados') && ($tq = TicketStatus::detect($question))) {
            [$text, $actions] = TicketStatus::answer($tq);
            return [$text, $actions, 'chamados'];
        }
        return self::fromExternal($question, false);
    }

    private static function fromExternal(string $question, bool $first): ?array
    {
        foreach (self::external() as $k => $d) {
            if (!self::enabled($k) || !empty($d['first']) !== $first) {
                continue;
            }
            try {
                $r = ($d['answer'])($question);
                if (is_array($r) && isset($r[0]) && is_string($r[0]) && $r[0] !== '') {
                    return [$r[0], is_array($r[1] ?? null) ? $r[1] : [], $k];
                }
            } catch (\Throwable $e) {
                trigger_error('Central de Ajuda: integração ' . $k . ' falhou: ' . $e->getMessage(), E_USER_WARNING);
            }
        }
        return null;
    }
}
