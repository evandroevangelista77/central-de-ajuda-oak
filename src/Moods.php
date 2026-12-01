<?php

namespace GlpiPlugin\Ajuda;

/**
 * Expressões do assistente (Configuração → Expressões do assistente).
 *
 * Prontas: sorriso (de vez em quando e ao achar a resposta), susto (quando não acha), com sono, cochilo e despertar.
 * Novas: o administrador cria a partir de um emoji, escolhendo a cara, o movimento, quando aparece e por quanto tempo.
 * Tudo fica no setting "moods" (JSON) e chega ao mascote (public/js/mascote.js) por ajax/moods.php.
 */
class Moods
{
    /** Caras que o mascote sabe fazer (a nova expressão usa uma delas). */
    public const FACES = ['normal' => 'Normal', 'smile' => 'Sorriso com dentes', 'scared' => 'Susto', 'sleepy' => 'Com sono', 'wink' => 'Piscadinha', 'love' => 'Apaixonado', 'sad' => 'Triste'];

    /** Movimentos. */
    public const MOVES = ['none' => 'Parado', 'jump' => 'Pular', 'wiggle' => 'Balançar', 'shake' => 'Tremer', 'spin' => 'Girar', 'nod' => 'Acenar com a cabeça'];

    /** Quando a expressão aparece. */
    public const WHEN = [
        'random' => 'De vez em quando, sozinho',
        'found' => 'Quando acha a resposta',
        'notfound' => 'Quando não acha nada',
        'words' => 'Quando a pergunta tem certas palavras',
        'click' => 'Quando clicam nele',
        'login' => 'No aviso depois do login',
    ];

    /** Emojis sugeridos na tela (qualquer outro pode ser digitado). */
    public const EMOJIS = ['😊', '😄', '😁', '😂', '🥳', '🎉', '👏', '👍', '🙌', '💪', '❤️', '😍', '🤩', '😉', '😎', '🤔', '🧐', '😮', '😱', '😢', '😴', '🥱', '☕', '🌳', '🍃', '⭐', '🚀', '💡', '✅', '⚠️', '🔥', '🎂', '🎄', '🌞', '🌧️', '👋'];

    /** Prontas: chave => [emoji, nome, o que é, cara, movimento padrão]. */
    public const BUILTIN = [
        'smile' => ['😊', 'Sorriso', 'Sorri mostrando os dentes de vez em quando, quando acha a resposta e quando clicam nele.', 'smile'],
        'scared' => ['😱', 'Susto', 'Olhos arregalados, boca em "O", uma tremidinha e uma gota de suor quando não acha nada.', 'scared'],
        'sleepy' => ['🥱', 'Com sono', 'Depois de um tempo sem mexer o mouse, boceja com os olhos pesados.', 'sleepy'],
        'sleep' => ['😴', 'Cochilo', 'Uns segundos depois do sono, cochila com "z z Z Z" subindo.', 'sleep'],
        'wake' => ['⏰', 'Despertar', 'Quando o mouse ou o teclado voltam a mexer, arregala os olhos e se espreguiça.', 'wake'],
    ];

    private const DEFAULT = [
        'builtin' => ['smile' => 1, 'scared' => 1, 'sleepy' => 1, 'sleep' => 1, 'wake' => 1],
        'smile_min' => 20, 'smile_max' => 45, 'sleep_after' => 60, 'doze_after' => 5,
        'custom' => [],
    ];

    public static function all(): array
    {
        $d = json_decode((string) Settings::get('moods'), true);
        $d = is_array($d) ? $d : [];
        $out = array_replace(self::DEFAULT, array_intersect_key($d, self::DEFAULT));
        $out['builtin'] = array_replace(self::DEFAULT['builtin'], array_intersect_key((array) ($d['builtin'] ?? []), self::DEFAULT['builtin']));
        $out['custom'] = array_values(array_filter((array) ($d['custom'] ?? []), 'is_array'));
        return $out;
    }

    private static function store(array $d): void
    {
        Settings::set(['moods' => json_encode($d, JSON_UNESCAPED_UNICODE)]);
    }

    /** Liga/desliga as prontas e os tempos. */
    public static function saveBuiltin(array $in): void
    {
        $d = self::all();
        foreach (array_keys(self::BUILTIN) as $k) {
            $d['builtin'][$k] = empty($in['b_' . $k]) ? 0 : 1;
        }
        $d['smile_min'] = Db::int($in['smile_min'] ?? 20, 5, 600, 20);
        $d['smile_max'] = max($d['smile_min'], Db::int($in['smile_max'] ?? 45, 5, 900, 45));
        $d['sleep_after'] = Db::int($in['sleep_after'] ?? 60, 15, 1800, 60);
        $d['doze_after'] = Db::int($in['doze_after'] ?? 5, 1, 120, 5);
        self::store($d);
    }

    /** Uma expressão nova (ou a edição de uma). Devolve o id. */
    public static function saveCustom(array $in): string
    {
        $emoji = trim((string) ($in['emoji'] ?? ''));
        $name = Db::text($in['name'] ?? '', 40);
        if ($emoji === '' || mb_strlen($emoji) > 8) {
            throw new RuleException('Escolha um emoji para a expressão.');
        }
        if ($name === '') {
            throw new RuleException('Dê um nome para a expressão.');
        }
        $when = isset(self::WHEN[$in['when'] ?? '']) ? $in['when'] : 'random';
        $words = Db::text($in['words'] ?? '', 300);
        if ($when === 'words' && $words === '') {
            throw new RuleException('Escreva as palavras que fazem a expressão aparecer.');
        }
        $m = [
            'id' => preg_match('/^m[a-z0-9]{4,12}$/', (string) ($in['id'] ?? '')) ? $in['id'] : 'm' . substr(bin2hex(random_bytes(4)), 0, 8),
            'emoji' => $emoji, 'name' => $name,
            'face' => isset(self::FACES[$in['face'] ?? '']) ? $in['face'] : 'smile',
            'move' => isset(self::MOVES[$in['move'] ?? '']) ? $in['move'] : 'jump',
            'when' => $when, 'words' => $words,
            'secs' => round(max(1, min(15, (float) str_replace(',', '.', (string) ($in['secs'] ?? 3)))), 1),
            'on' => empty($in['on']) ? 0 : 1,
        ];
        $d = self::all();
        $found = false;
        foreach ($d['custom'] as $i => $c) {
            if (($c['id'] ?? '') === $m['id']) {
                $d['custom'][$i] = $m;
                $found = true;
            }
        }
        if (!$found) {
            $d['custom'][] = $m;
        }
        self::store($d);
        return $m['id'];
    }

    public static function delete(string $id): void
    {
        $d = self::all();
        $d['custom'] = array_values(array_filter($d['custom'], fn ($c) => ($c['id'] ?? '') !== $id));
        self::store($d);
    }

    public static function custom(string $id): ?array
    {
        foreach (self::all()['custom'] as $c) {
            if (($c['id'] ?? '') === $id) {
                return $c;
            }
        }
        return null;
    }

    /** O que o mascote recebe (só o necessário; palavras já normalizadas). */
    public static function forClient(): array
    {
        $d = self::all();
        $custom = [];
        foreach ($d['custom'] as $c) {
            if (empty($c['on'])) {
                continue;
            }
            $custom[] = ['id' => $c['id'], 'emoji' => $c['emoji'], 'face' => $c['face'], 'move' => $c['move'], 'when' => $c['when'], 'secs' => (float) $c['secs'],
                'words' => array_values(array_filter(array_map(fn ($w) => Text::fold(trim($w)), explode(',', (string) $c['words']))))];
        }
        return ['builtin' => $d['builtin'], 'smile' => [(int) $d['smile_min'], (int) $d['smile_max']], 'sleep' => (int) $d['sleep_after'], 'doze' => (int) $d['doze_after'], 'custom' => $custom];
    }
}
