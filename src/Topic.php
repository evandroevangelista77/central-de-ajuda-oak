<?php

namespace GlpiPlugin\Ajuda;

/**
 * "Isso é assunto da empresa?" — decide quando a pergunta não tem nada a ver com o contexto da empresa
 * (conta de matemática, piada, receita, futebol, previsão do tempo...) para o assistente dizer isso com clareza
 * em vez de puxar um artigo qualquer por uma palavra solta ("quanto" do "quanto antes bloquear").
 *
 * Fora do contexto quando:
 *  - a pergunta bate num padrão claramente externo (conta, piada, receita, esportes, clima, curiosidades), ou
 *  - nenhuma palavra dela aparece com peso na base (título, palavras-chave, resumo do artigo), no nome de uma
 *    categoria do GLPI, num sistema do portal ou num formulário, e a busca não achou artigo forte.
 * Quem chama já tirou antes chamados, sistemas, formulários e o que foi ensinado em "Treinar".
 */
class Topic
{
    /** Peso mínimo no índice para a palavra "ser da empresa" (título 5,6 · palavras-chave 5,3 · resumo 4,2 · corpo 3,0). */
    public const STRONG = 4.1;

    private const EXTERNAL = '/(\b\d+\s*(\+|\-|\*|x|\/|mais|menos|vezes|dividido( por)?)\s*\d+\b)|^(quanto|qto|qnt)\s+(e|eh|da|sao|vale|faz)\s+\d'
        . '|\b(piada|charada|adivinha\w*|receita|bolo|lasanha|churrasco|horoscopo|signo|futebol|campeonato|brasileirao|copa( do mundo)?|quem (ganhou|venceu|vai ganhar)|libertadores|placar|novela|bbb|big brother'
        . '|filme|filmes|netflix|letra da musica|cantor|cantora|previsao do tempo|vai chover|temperatura (de|em|amanha|hoje)|capital d[aeo]s?|presidente d[aeo]s?|quem descobriu|quem inventou'
        . '|quantos anos tem|loteria|mega.?sena|jogo do bicho|namorad\w*|poema|poesia|conte uma historia|cante|signo d\w+|tabuada|raiz quadrada)\b/u';

    /** A pergunta bate num assunto claramente de fora (conta, piada, receita, futebol, clima...)? */
    public static function external(string $q): bool
    {
        return (bool) preg_match(self::EXTERNAL, Text::fold($q));
    }

    /** Artigo "forte": cobre metade da pergunta e alguma palavra está no título/palavras-chave/resumo (ou casou 2+ palavras). */
    public static function strong(array $r): bool
    {
        return (float) ($r['coverage'] ?? 0) >= 0.5 && ((float) ($r['best'] ?? 0) >= self::STRONG || (int) ($r['matched'] ?? 0) >= 2);
    }

    /** Palavras da pergunta que a empresa conhece: com peso na base, em categorias do GLPI ou no catálogo do portal. */
    public static function known(string $q): array
    {
        global $DB;
        $terms = Text::uniq($q);
        if (!$terms) {
            return [];
        }
        $known = [];
        foreach ($DB->request(['SELECT' => ['term'], 'DISTINCT' => true, 'FROM' => Db::t('terms'), 'WHERE' => ['term' => $terms, 'weight' => ['>=', self::STRONG]]]) as $r) {
            $known[(string) $r['term']] = true;
        }
        $long = array_values(array_filter($terms, fn ($t) => strlen($t) >= 4 && !isset($known[$t])));
        if ($long) {
            $or = array_map(fn ($t) => ['completename' => ['LIKE', '%' . $t . '%']], $long);
            foreach ($DB->request(['SELECT' => ['completename'], 'FROM' => 'glpi_itilcategories', 'WHERE' => ['OR' => $or], 'LIMIT' => 50]) as $c) {
                $f = Text::fold((string) $c['completename']);
                foreach ($long as $t) {
                    if (str_contains($f, $t)) {
                        $known[$t] = true;
                    }
                }
            }
        }
        return array_keys($known);
    }

    /** Fora do contexto da empresa? ($results = busca já feita para a pergunta) */
    public static function offTopic(string $q, array $results): bool
    {
        if (self::external($q)) {
            return true;
        }
        foreach ($results as $r) {
            if (self::strong($r)) {
                return false;
            }
        }
        return !self::known($q);
    }

    /** A frase de resposta (Configuração → Geral → "Pergunta fora do contexto"). */
    public static function answer(): string
    {
        $t = trim(Settings::get('offtopic_text')) ?: Settings::DEFAULTS['offtopic_text'];
        return str_replace('{nome}', Ui::firstName(), $t);
    }

    /** Sugestões do que dá para perguntar. */
    public static function chips(): array
    {
        return [
            ['label' => 'Quais sistemas posso acessar?', 'icon' => 'ti-apps', 'ask' => 'Quais sistemas posso acessar?'],
            ['label' => 'Quais solicitações posso fazer?', 'icon' => 'ti-forms', 'ask' => 'Quais solicitações posso fazer?'],
            ['label' => 'Meus chamados', 'icon' => 'ti-ticket', 'ask' => 'meus chamados'],
        ];
    }
}
