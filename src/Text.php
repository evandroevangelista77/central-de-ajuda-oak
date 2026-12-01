<?php

namespace GlpiPlugin\Ajuda;

/**
 * Normalização de texto em português para a busca e o classificador: minúsculas, sem acentos, sem palavras vazias,
 * plural simplificado ("impressoras" → "impressora", "conexões" → "conexao").
 */
class Text
{
    private const STOP = [
        'a', 'o', 'as', 'os', 'um', 'uma', 'uns', 'umas', 'de', 'do', 'da', 'dos', 'das', 'no', 'na', 'nos', 'nas', 'em', 'por', 'para', 'pra', 'pro', 'com', 'sem',
        'e', 'ou', 'que', 'se', 'nao', 'sim', 'mas', 'como', 'mais', 'menos', 'muito', 'muita', 'ja', 'ainda', 'tambem', 'so', 'quando', 'onde', 'qual', 'quais',
        'eu', 'me', 'meu', 'minha', 'meus', 'minhas', 'voce', 'voces', 'ele', 'ela', 'eles', 'elas', 'nos', 'seu', 'sua', 'seus', 'suas', 'isso', 'isto', 'esse',
        'essa', 'este', 'esta', 'aquele', 'aquela', 'ao', 'aos', 'pelo', 'pela', 'pelos', 'pelas', 'num', 'numa', 'lhe', 'te', 'ti', 'la', 'lo', 'ha', 'foi', 'ser',
        'esta', 'estou', 'estao', 'estava', 'tem', 'tenho', 'ter', 'fazer', 'faz', 'fiz', 'consigo', 'consegue', 'conseguir', 'preciso', 'precisa', 'gostaria',
        'favor', 'bom', 'boa', 'dia', 'tarde', 'noite', 'ola', 'oi', 'obrigado', 'obrigada', 'att', 'atenciosamente', 'pois', 'entao', 'agora', 'hoje', 'aqui',
        'ai', 'todo', 'toda', 'todos', 'todas', 'algum', 'alguma', 'cada', 'outro', 'outra', 'mesmo', 'mesma', 'apos', 'ate', 'sobre', 'entre', 'sua', 'pode',
        'posso', 'podem', 'deve', 'vai', 'vou', 'esta', 'sao', 'era', 'fica', 'ficou', 'dar', 'deu', 'ver', 'vez', 'the', 'of', 'to', 'and', 'is', 'in', 'on', 'it',
        // verbos genéricos de reclamação: não dizem qual é o problema ("meu e-mail não funciona")
        'funciona', 'funcionar', 'funcionando', 'funcionou', 'funcione', 'problema', 'problemas',
    ];

    private static ?array $stop = null;

    public static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        return $s;
    }

    /** Plural simples do português (e do inglês) → singular aproximado. */
    public static function stem(string $w): string
    {
        $n = strlen($w);
        if ($n <= 3 || ctype_digit($w)) {
            return $w;
        }
        foreach ([['oes', 'ao'], ['aes', 'ao'], ['ais', 'al'], ['eis', 'el'], ['ois', 'ol'], ['uis', 'ul']] as [$suf, $rep]) {
            if (str_ends_with($w, $suf) && $n > 4) {
                return substr($w, 0, -3) . $rep;
            }
        }
        if (str_ends_with($w, 'ns')) {
            return substr($w, 0, -2) . 'm';
        }
        if ($n > 4 && (str_ends_with($w, 'res') || str_ends_with($w, 'zes') || str_ends_with($w, 'ses'))) {
            return substr($w, 0, -2);
        }
        if (str_ends_with($w, 's') && !str_ends_with($w, 'ss') && !str_ends_with($w, 'us') && !str_ends_with($w, 'is')) {
            return substr($w, 0, -1);
        }
        return $w;
    }

    /**
     * Termos de um texto (normalizados, sem palavras vazias, com repetição).
     *
     * @return string[]
     */
    public static function terms(string $text): array
    {
        self::$stop ??= array_flip(self::STOP);
        $text = self::fold(html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $parts = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($parts as $p) {
            if (strlen($p) < 2 || isset(self::$stop[$p]) || (ctype_digit($p) && strlen($p) < 3)) {
                continue;
            }
            // "email" e "e-mail" (que vira "mail") são a mesma palavra
            $out[] = $p === 'email' || $p === 'emails' ? 'mail' : substr(self::stem($p), 0, 40);
        }
        return $out;
    }

    /** Termos únicos, na ordem em que aparecem. */
    public static function uniq(string $text): array
    {
        return array_values(array_unique(self::terms($text)));
    }

    /** Resumo curto para listas (sem HTML). */
    public static function excerpt(?string $s, int $max = 160): string
    {
        $s = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
    }
}
