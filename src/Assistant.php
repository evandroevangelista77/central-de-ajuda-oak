<?php

namespace GlpiPlugin\Ajuda;

/**
 * Assistente (chat) da Central de Ajuda. A cada pergunta:
 *  1. busca na base (com sinônimos) e nas categorias do portal;
 *  2. com IA configurada, o modelo responde só com base nos artigos encontrados e cita a fonte;
 *     sem IA (ou se ela falhar), responde com o artigo mais aderente: resumo + passos + link;
 *  3. oferece "Resolveu" (conta como chamado evitado) ou "Abrir chamado" já preenchido com a conversa
 *     e a categoria sugerida pelo classificador.
 */
class Assistant
{
    /** Começo da mensagem que pede para o usuário descrever a ideia (a próxima resposta dele é a ideia). */
    private const IDEA_PROMPT = 'Que ótimo! Ideias de melhoria';

    /** Começo da mensagem que pergunta o assunto do chamado (a próxima resposta é o problema). */
    private const TICKET_PROMPT = 'Claro, eu abro o chamado com você.';

    /** Começo da pergunta "qual destes é o seu caso?" (não pergunta duas vezes seguidas). */
    private const CLARIFY = 'Encontrei mais de um caso parecido.';

    /** Botões do passo a passo e da escolha do caso (o chat manda o texto como mensagem do usuário). */
    public const STEP_NEXT = 'Feito, próximo passo';
    public const STEP_FAIL = 'Não funcionou neste passo';
    public const PICK = 'É este: ';
    public const NONE = 'Nenhum destes';

    /** Começo do atalho de assunto ("Chamado sobre Impressoras"). */
    private const TICKET_CHIP = 'Chamado sobre ';

    /** Palavras do pedido de chamado que não descrevem o problema. */
    private const TICKET_WORDS = ['chamado', 'ticket', 'abrir', 'abro', 'abra', 'criar', 'crio', 'registrar', 'novo', 'nova', 'quero', 'queria', 'gostaria', 'solicitar',
        'solicitacao', 'suporte', 'ajuda', 'helpdesk', 'help', 'desk', 'atendimento', 'urgente', 'porque', 'pq', 'problema', 'ti', 'abertura', 'fazer', 'faco', 'um', 'abrindo'];

    public static function start(string $channel = 'portal'): int
    {
        return Db::insert('conversations', ['users_id' => (int) \Session::getLoginUserID(), 'channel' => mb_substr($channel, 0, 10), 'status' => 'open', 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
    }

    /** Conversa do usuário atual (ou null). */
    public static function conversation(int $id): ?array
    {
        $c = $id ? Db::row('conversations', $id) : null;
        return ($c && (int) $c['users_id'] === (int) \Session::getLoginUserID()) ? $c : null;
    }

    public static function history(int $id): array
    {
        return Db::rows('messages', ['conversations_id' => $id], ['id ASC'], 50);
    }

    /** Mensagem inicial: saudação e atalhos para as categorias principais. */
    public static function greeting(): array
    {
        // tela de assunto fechado (ex.: CRM): saudação só com as dúvidas do assunto
        if (($si = Integrations::subjectInfo(Integrations::subject()))) {
            $first = Ui::firstName();
            return [
                'text' => 'Olá' . ($first !== '' ? ", $first" : '') . '! Sou o ' . Settings::get('bot_name') . ".\nNesta tela eu respondo só sobre " . $si['name'] . '.'
                    . (($pulse = Integrations::pulseOf($si)) !== '' ? "\nAgora: " . $pulse . '.' : '') . "\nPergunte o que quiser (inclusive \"o que está acontecendo?\") ou comece por aqui:",
                'groups' => $si['groups'], 'chips' => $si['all_chips'],
                'subject' => ['key' => $si['subject'], 'name' => $si['name'], 'icon' => $si['icon'], 'color' => $si['color']],
            ];
        }
        // 1º grupo: navegar no GLPI (base inicial de todo mundo)
        $nav = [
            ['label' => 'Trocar de área', 'icon' => 'ti-sitemap', 'ask' => 'Como trocar de área (entidade) no GLPI'],
            ['label' => 'Onde ficam as telas', 'icon' => 'ti-compass', 'ask' => 'Como encontrar as partes do sistema (telas e menus)'],
            ['label' => 'O que é uma área', 'icon' => 'ti-info-circle', 'ask' => 'O que é uma área (entidade) e por que ela muda o que eu vejo'],
            ['label' => 'Não acho a área', 'icon' => 'ti-zoom-question', 'ask' => 'Não encontro uma área ou cliente na lista'],
        ];
        // 2º grupo: os pedidos mais comuns (sistemas liberados para a pessoa + chamado + ideia)
        $more = [];
        // [rótulo curto, pergunta enviada]
        $examples = ['marketing' => ['Minhas demandas', 'Onde acompanho minhas demandas?'], 'rh' => ['Pedir férias', 'Como peço férias?'],
            'oaktracking' => ['Apontar horas', 'Onde aponto minhas horas?'], 'pmo' => ['Meus projetos', 'Onde vejo meus projetos?'],
            'customer360' => ['Contratos de clientes', 'Onde vejo os contratos dos clientes?'], 'vmo' => ['Iniciativas', 'Onde acompanho as iniciativas?']];
        $apps = Apps::visible();
        foreach ($examples as $k => [$label, $ask]) {
            if (isset($apps[$k]) && count($more) < 2) {
                $more[] = ['label' => $label, 'icon' => $apps[$k]['icon'], 'ask' => $ask];
            }
        }
        if (Forms::enabled() && Forms::available()) {
            $more[] = ['label' => 'Solicitações', 'icon' => 'ti-forms', 'ask' => 'Quais solicitações posso fazer?'];
        }
        $more[] = ['label' => 'Abrir chamado', 'icon' => 'ti-ticket', 'ask' => 'Quero abrir um chamado'];
        $more[] = ['label' => 'Meus sistemas', 'icon' => 'ti-apps', 'ask' => 'Quais sistemas posso acessar?'];
        if (Innovation::enabled()) {
            $more[] = ['label' => 'Tenho uma ideia', 'icon' => 'ti-bulb', 'ask' => 'Tenho uma ideia de melhoria'];
        }
        $first = Ui::firstName();
        return [
            'text' => 'Olá' . ($first !== '' ? ", $first" : '') . '! Sou o ' . Settings::get('bot_name') . ".\nDiga o que precisa fazer ou o problema que está acontecendo. Ou comece por aqui:",
            'groups' => [['title' => 'Navegar no GLPI', 'icon' => 'ti-compass', 'chips' => $nav], ['title' => 'Mais pedidos', 'icon' => 'ti-star', 'chips' => $more]],
            'chips' => array_merge($nav, $more),   // compatibilidade com telas antigas
        ];
    }

    /** Resposta de "quais sistemas posso acessar?": um botão para cada sistema liberado. */
    private static function catalogAnswer(): array
    {
        $apps = array_values(Apps::visible());
        $text = $apps ? 'Você tem acesso a ' . count($apps) . ' ' . (count($apps) === 1 ? 'sistema' : 'sistemas') . ' por aqui. Clique para abrir, ou me diga o que precisa fazer que eu indico o lugar certo.'
            : 'Por enquanto não encontrei sistemas liberados para o seu perfil além da base de conhecimento.';
        $actions = array_map(fn ($a) => ['kind' => 'app', 'label' => $a['name'], 'icon' => $a['icon'], 'url' => Apps::url($a['url'])], $apps);
        return [$text, $actions];
    }

    /** A mensagem pede para abrir um chamado? ("quero abrir um chamado", "abrir chamado: impressora não imprime") */
    public static function isTicketRequest(string $text): bool
    {
        $t = Text::fold($text);
        if (preg_match('/\b(acompanh\w*|status|andamento|meus chamados|ver (o |meu |meus )?chamado|chamado aberto|fechar|cancelar)\b/u', $t)) {
            return false;
        }
        return (bool) preg_match('/\b(abr(ir|o|a|e)|abertura|cri(ar|o|e)|registr\w*|nov[oa]|solicit\w*|fazer|faco|preciso de|quero|queria|gostaria de)\b[^.?!]{0,25}\b(chamados?|tickets?)\b/u', $t)
            || (bool) preg_match('/^\s*(chamado|ticket)\b/u', $t);
    }

    /** O que sobra do pedido de chamado e descreve o problema ('' = só pediu o chamado). */
    public static function ticketProblem(string $text): string
    {
        $stop = array_flip(self::TICKET_WORDS);
        $left = array_values(array_filter(Text::uniq($text), fn ($w) => !isset($stop[$w])));
        if (!$left) {
            return '';
        }
        // tira o pedido do começo: "quero abrir um chamado, minha caixa está cheia" → "Minha caixa está cheia"
        $clean = trim((string) preg_replace('/^.*?\b(chamados?|tickets?)\b[\s,:;.\-–—]*((porque|pois|pq|sobre|para|que)\b)?[\s,:]*/iu', '', $text, 1));
        if ($clean === '' || !array_filter(Text::uniq($clean), fn ($w) => !isset($stop[$w]))) {
            return $text;
        }
        return mb_strtoupper(mb_substr($clean, 0, 1)) . mb_substr($clean, 1);
    }

    /** Categoria do portal escolhida no atalho "Chamado sobre X" (0 = não é atalho). */
    private static function ticketChipCategory(string $text): int
    {
        if (!str_starts_with($text, self::TICKET_CHIP)) {
            return 0;
        }
        $name = Text::fold(mb_substr($text, mb_strlen(self::TICKET_CHIP)));
        foreach (Category::all() as $c) {
            if ((int) $c['is_active'] && Text::fold($c['name']) === $name) {
                return (int) $c['id'];
            }
        }
        return 0;
    }

    /**
     * Pedido de chamado: antes do formulário, sugere os artigos da base sobre o problema (ou sobre o assunto escolhido).
     * Sem o problema descrito, pergunta o assunto (atalhos por categoria) e a próxima mensagem é tratada como o problema.
     *
     * @return array{0:string,1:array,2:array,3:array,4:string} texto, artigos (brief), ações, atalhos, desfecho
     */
    private static function ticketAnswer(int $convId, string $problem, int $catId = 0, bool $inForm = false): array
    {
        $catIds = $catId ? Category::descendants($catId) : [];
        $catName = $catId ? (string) (Category::get($catId)['name'] ?? '') : '';
        if ($problem === '' && !$catIds) {
            $chips = [];
            foreach (Category::children(0) as $c) {
                $chips[] = ['label' => $c['name'], 'icon' => $c['icon'], 'ask' => self::TICKET_CHIP . $c['name']];
            }
            return [self::TICKET_PROMPT . "\nAntes, me conte em uma frase o que está acontecendo (ou escolha o assunto abaixo): muitas vezes a base de conhecimento já tem a solução e você resolve na hora.",
                [], [['kind' => 'ticket', 'label' => 'Ir direto para o formulário', 'icon' => 'ti-forms', 'url' => Menu::url('/front/abrir.php?conv=' . $convId)]], $chips, 'none'];
        }
        $results = [];
        $seen = [];
        if ($problem !== '') {
            $found = array_merge($catIds ? Search::query($problem, 4, $catIds) : [], Search::query($problem, 4));
            foreach ($found as $r) {
                if (!isset($seen[(int) $r['id']]) && $r['coverage'] >= 0.34 && count($results) < 4) {
                    $seen[(int) $r['id']] = true;
                    $results[] = $r;
                }
            }
        }
        if (!$results && $catIds) {
            $results = Article::popular(4, $catIds);
        }
        $itil = $catId ? Category::itilFor($catId) : 0;
        if (!$itil && $problem !== '') {
            $itil = (int) (Classifier::suggest($problem, 0)['best'] ?? 0);
        }
        $url = Menu::url('/front/abrir.php?conv=' . $convId . ($catId ? '&cat=' . $catId : ($itil ? '&itil=' . $itil : '')));
        if (!$results) {
            $idea = self::ideaAction($convId);
            return [($inForm ? "Não encontrei na base de conhecimento um artigo sobre isso. Pode seguir com o chamado no formulário." : "Não encontrei na base de conhecimento um artigo sobre isso. Já deixei o chamado preenchido com o que você contou: é só conferir e enviar.")
                . ($idea ? "\nE se faltar algo no dia a dia (um artigo, uma tela, um processo), você também pode enviar uma sugestão de melhoria para o VMO." : ''),
                [], array_values(array_filter([['kind' => 'ticket_go', 'label' => 'Abrir o chamado', 'icon' => 'ti-ticket', 'url' => $url], $idea])), [], 'none'];
        }
        $text = 'Antes de abrir o chamado, veja se ' . (count($results) === 1 ? 'este artigo' : 'um destes artigos') . ' da base resolve'
            . ($problem === '' && $catName !== '' ? ' (os mais úteis de ' . $catName . ')' : '') . ". Muitas vezes leva menos de 5 minutos."
            . ($inForm ? "\nSe não resolver, é só continuar o chamado no formulário." : "\nSe não resolver, o chamado já abre preenchido com a nossa conversa e o atendente fica sabendo dos artigos que você viu.");
        $text .= "\nToque no seu caso abaixo e eu te guio passo a passo.";
        $pick = array_map(fn ($r) => ['label' => $r['title'], 'icon' => 'ti-route', 'ask' => self::PICK . $r['title']], $results);
        return [$text, array_map([Search::class, 'brief'], $results), [
            ['kind' => 'resolved', 'label' => 'Resolveu, obrigado!', 'icon' => 'ti-circle-check'],
            ['kind' => 'ticket', 'label' => 'Não resolveu: abrir chamado', 'icon' => 'ti-ticket', 'url' => $url],
        ], $pick, 'article'];
    }

    /** A mensagem traz uma ideia ou sugestão de melhoria (e não um problema)? */
    public static function isIdea(string $text): bool
    {
        $t = Text::fold($text);
        return (bool) preg_match('/\b(ideia|ideias|sugest\w*|sugiro|inovac\w*|melhoria|melhorias|proponho|propor|proposta de melhoria|seria (bom|legal|otimo|interessante)|'
            . 'poderiamos|podiamos|dava pra|daria para|dava para|que tal se|automatizar|criar um (app|aplicativo|sistema|painel|portal)|gostaria de sugerir)\b/u', $t);
    }

    /** Resposta para ideias: orienta e leva à requisição de inovação (VMO) preenchida com a conversa. */
    private static function ideaAnswer(int $convId, string $question, bool $first): array
    {
        $vmo = Innovation::vmoActive();
        $vague = count(Text::uniq($question)) < 4;
        if ($first && $vague) {
            $text = "Que ótimo! Ideias de melhoria vão para " . ($vmo ? 'o VMO, que avalia, prioriza e acompanha até virar resultado.' : 'a equipe responsável.')
                . "\nConte em poucas linhas: qual problema ou oportunidade você enxerga e o que propõe. Depois é só enviar, que eu já levo o que você escreveu para o formulário.";
        } else {
            $text = "Anotei a sua ideia." . ($vmo ? ' Ela pode virar uma iniciativa no VMO.' : '')
                . "\nClique em \"Enviar como requisição de inovação\": o formulário abre preenchido com o que conversamos, e você só completa o ganho esperado e a área.";
        }
        return [$text, [
            ['kind' => 'idea', 'label' => 'Enviar como requisição de inovação', 'icon' => 'ti-bulb', 'url' => Menu::url('/front/inovacao.php?conv=' . $convId)],
            ['kind' => 'ticket', 'label' => 'Na verdade é um problema: abrir chamado', 'icon' => 'ti-ticket', 'url' => Menu::url('/front/abrir.php?conv=' . $convId)],
        ]];
    }

    /**
     * Responde a uma pergunta.
     *
     * @return array{conversation:int,text:string,sources:array,categories:array,actions:array,ai:bool,chips:array}
     */
    public static function ask(int $convId, string $question, string $channel = 'portal', int $formId = 0): array
    {
        $question = Db::text($question, 1500);
        if (mb_strlen($question) < 2) {
            throw new RuleException('Escreva sua dúvida.');
        }
        $conv = self::conversation($convId);
        if (!$conv) {
            $convId = self::start($channel);
            $conv = Db::row('conversations', $convId);
        }
        $history = array_map(fn ($m) => ['role' => $m['role'], 'text' => $m['text']], self::history($convId));
        Db::insert('messages', ['conversations_id' => $convId, 'role' => 'user', 'text' => $question, 'date_creation' => Db::now()]);
        $upd = ['messages' => (int) $conv['messages'] + 1, 'date_mod' => Db::now(), 'xp_at' => null];   // a conversa continua: a nota é refeita no fim
        if (!$conv['first_question']) {
            $upd['first_question'] = mb_substr($question, 0, 500);
        }

        // preenchendo um formulário do GLPI: pergunta sobre um campo dele → orientação do campo (Regras dos formulários)
        if ($formId > 0 && ($field = FormRules::matchField($formId, $question))) {
            return self::send($convId, $upd, $question, $channel, FormRules::answerText($field), [], [], [], 'field');
        }
        if ($formId > 0 && preg_match('/\\b(regra|regras|como (funciona|preencho)|o que acontece|aprovac\\w*|prazo)\\b/u', Text::fold($question))) {
            $g = FormRules::forForm($formId);
            if ($g['form'] && trim($g['form']['rules'] . $g['form']['guide']) !== '') {
                $t = 'Sobre o formulário "' . $g['form']['name'] . '":' . ($g['form']['guide'] !== '' ? "\n" . $g['form']['guide'] : '') . ($g['form']['rules'] !== '' ? "\n\nRegras:\n" . $g['form']['rules'] : '')
                    . "\n\nPergunte sobre qualquer campo (ex.: \"o que coloco no CPF?\") que eu explico.";
                return self::send($convId, $upd, $question, $channel, $t, [], [], [], 'field');
            }
        }

        // agradecimento ("obrigado", "valeu, resolveu!"): responde e encerra como resolvido (a árvore comemora)
        if (preg_match('/^(muito |mt )?(obrigad[oa]s?|brigad[oa]|valeu|vlw|agradec\w*|resolveu|deu certo|funcionou|perfeito|show)\b[\s,!.]*((muito |mt )?(obrigad[oa]s?|valeu|resolveu|deu certo|funcionou|ajudou)[\s,!.]*)*$/u', Text::fold($question))) {
            if (preg_match('/resolv|deu certo|funcionou|ajudou/u', Text::fold($question))) {
                Db::update('conversations', $convId, ['status' => 'resolved', 'date_mod' => Db::now()]);
            }
            $thanks = self::reply($convId, $upd, $question, $channel, 'De nada, ' . Ui::firstName() . '! Fico feliz em ajudar. Se precisar de mais alguma coisa, é só chamar.', [], 'thanks');
            Experience::finish($convId);   // fim da interação: nota da conversa
            return $thanks;
        }

        // assunto fechado (ex.: telas do CRM): responde só com o que é do assunto; nada de base geral, chamados ou formulários
        if (Integrations::subject() !== '') {
            [$text, $actions, $chips, $outcome] = Integrations::answerInSubject($question);
            return self::send($convId, $upd, $question, $channel, $text, [], $actions, $chips, $outcome, 0);
        }

        // "quais solicitações posso fazer?" / "que formulários existem?"
        if (Forms::enabled() && preg_match('/\b(quais|que|lista\w*|ver|mostr\w*|onde ficam)\b.{0,30}\b(solicitac\w*|formulari\w*|pedidos)\b/u', Text::fold($question))) {
            $top = Forms::top(6);
            $n = count(Forms::available());
            $text = $top ? 'Você pode fazer ' . $n . ' ' . ($n === 1 ? 'solicitação' : 'solicitações') . ' pelos formulários. Os mais pedidos estão abaixo; para ver todos, por área, abra "Solicitações".'
                : 'Por enquanto não há formulários liberados para você. Se precisar de algo, abra um chamado guiado.';
            $actions = array_map(fn ($f) => ['kind' => 'app', 'label' => $f['name'], 'icon' => Forms::look($f['category'])[0], 'url' => $f['url']], $top);
            $actions[] = ['kind' => 'app', 'label' => 'Ver todas as solicitações', 'icon' => 'ti-layout-grid', 'url' => Menu::url('/front/solicitacoes.php')];
            return self::send($convId, $upd, $question, $channel, $text, [], $actions, [], 'form', count($top));
        }

        // status de chamado e outros plugins: "status do chamado 1097", "chamados abertos da Cliente A", "SLA vencido", "meus chamados"
        // integrações ligadas em Configuração (hoje: Chamados; outros plugins pelo gancho ajuda_assist)
        if (($ig = Integrations::answer($question))) {
            return self::reply($convId, $upd, $question, $channel, $ig[0], $ig[1], $ig[2] === 'chamados' ? 'status' : 'plugin');
        }

        // "quais sistemas posso acessar?"
        if (Apps::isCatalogQuestion($question)) {
            [$text, $actions] = self::catalogAnswer();
            return self::reply($convId, $upd, $question, $channel, $text, $actions, 'catalog');
        }

        // passo a passo em andamento ("feito", "não funcionou"), escolha de um caso ou "nenhum destes"
        $inForm = $channel === 'form';
        if (($cmd = self::guideCommand($conv, $question)) !== '') {
            [$text, $sources, $actions, $chips] = self::guideAnswer($convId, $cmd, $inForm);
            return self::send($convId, $upd, $question, $channel, $text, $sources, $actions, $chips, 'article');
        }
        // "É este: <título>" ou a pergunta é exatamente o título de um artigo (ex.: atalhos da saudação): vai direto ao artigo
        $picked = str_starts_with($question, self::PICK) ? self::articleByTitle(mb_substr($question, mb_strlen(self::PICK))) : null;
        $picked = $picked ?: self::articleByTitle(rtrim($question, " ?"));
        if ($picked) {
            [$text, $sources, $actions, $chips] = self::guideOrPlain($convId, $picked, $inForm, 'Certo: "' . $picked['title'] . '".');
            return self::send($convId, $upd, $question, $channel, $text, $sources, $actions, $chips, 'article');
        }
        if (Text::fold($question) === Text::fold(self::NONE)) {
            $text = "Entendi, não é nenhum destes. Me conte com outras palavras o que acontece (a mensagem de erro, onde você está, o que já tentou)"
                . ($inForm ? ', ou siga com o chamado no formulário.' : ', ou abra o chamado: eu deixo preenchido com a nossa conversa.');
            $actions = array_values(array_filter([['kind' => 'kb', 'label' => 'Abrir a base de conhecimento', 'icon' => 'ti-books', 'url' => Menu::url('/front/portal.php')],
                self::ideaAction($convId),
                ['kind' => 'ticket', 'label' => 'Abrir chamado', 'icon' => 'ti-ticket', 'url' => Menu::url('/front/abrir.php?conv=' . $convId)]]));
            if (Innovation::offerOnNone()) {
                $text .= self::IDEA_HINT;
            }
            return self::send($convId, $upd, $question, $channel, $text, [], $actions, [], 'none');
        }

        // pedido de chamado (ou resposta à pergunta "o que está acontecendo?"): primeiro os artigos da base
        $lastBotMsg = '';
        foreach ($history as $m) {
            if ($m['role'] === 'bot') {
                $lastBotMsg = (string) $m['text'];
            }
        }
        $chipCat = self::ticketChipCategory($question);
        $awaitingTicket = str_starts_with($lastBotMsg, self::TICKET_PROMPT);
        $ticketReq = self::isTicketRequest($question);
        if ($chipCat || $ticketReq || ($awaitingTicket && !Apps::match($question) && !Apps::isCatalogQuestion($question))) {
            $problem = $chipCat ? '' : ($ticketReq ? self::ticketProblem($question) : $question);
            [$text, $sources, $actions, $chips, $outcome] = self::ticketAnswer($convId, $problem, $chipCat, $channel === 'form');
            Stats::event('assist', ['conversations_id' => $convId, 'query' => $question, 'hits' => count($sources), 'channel' => $channel, 'outcome' => $outcome]);
            Db::insert('messages', ['conversations_id' => $convId, 'role' => 'bot', 'text' => $text, 'articles' => implode(',', array_column($sources, 'id')), 'date_creation' => Db::now()]);
            $upd['messages'] = (int) $upd['messages'] + 1;
            Db::update('conversations', $convId, $upd);
            return ['conversation' => $convId, 'text' => $text, 'sources' => $sources, 'ai' => false, 'actions' => $actions, 'categories' => [], 'chips' => $chips];
        }

        // ideia de melhoria: quando a mensagem fala de ideia, ou quando responde ao pedido "conte sua ideia".
        // Uma pergunta (ou um pedido de sistema) depois disso volta ao fluxo normal: o assistente não fica preso na ideia.
        if (Innovation::enabled()) {
            $lastBot = '';
            foreach ($history as $m) {
                if ($m['role'] === 'bot') {
                    $lastBot = (string) $m['text'];
                }
            }
            $awaiting = str_starts_with($lastBot, self::IDEA_PROMPT);
            $folded = Text::fold($question);
            $isQuestion = (bool) preg_match('/\?\s*$|^(onde|como|qual|quais|cade|quero|preciso|gostaria de (abrir|acessar|ver)|abrir|acessar|o que)\b/u', $folded);
            $asksApp = (bool) Apps::match($question);
            if ((self::isIdea($question) && !($isQuestion && $asksApp)) || ($awaiting && !$isQuestion && !$asksApp)) {
                [$text, $actions] = self::ideaAnswer($convId, $question, !$awaiting);
                return self::reply($convId, $upd, $question, $channel, $text, $actions, 'idea');
            }
        }

        // contexto da busca: a pergunta e, se for curta E responder a uma pergunta do assistente, a anterior do usuário
        // (sem pergunta do assistente, é assunto novo: "preciso de uma passagem aérea" depois de "chamados do Zabbix")
        $context = $question;
        $prevUser = array_values(array_filter($history, fn ($m) => $m['role'] === 'user'));
        $botAsked = str_ends_with(rtrim($lastBotMsg), '?') || str_starts_with($lastBotMsg, self::CLARIFY) || str_starts_with($lastBotMsg, self::TICKET_PROMPT);
        if ($prevUser && $botAsked && count(Text::uniq($question)) < 4) {
            $context = end($prevUser)['text'] . ' ' . $question;
        }
        $results = Search::query($context, 6);
        $cats = Search::categories($context, 3);
        $routing = Classifier::suggest($context, 0);
        $appHits = Apps::match($question) ?: ($context !== $question ? Apps::match($context) : []);

        // o que foi ensinado na tela "Treinar o assistente" vale antes de tudo
        $short = $context !== $question;
        $rule = Teach::find($question) ?? ($short ? Teach::find($context) : null);
        $taught = false;
        if ($rule && $rule['target_type'] === 'app' && ($hit = Teach::appHit($rule))) {
            $appHits = [$hit];
            $taught = true;
        } elseif ($rule && $rule['target_type'] === 'article' && ($hit = Teach::articleHit($rule))) {
            $results = array_merge([$hit], array_values(array_filter($results, fn ($r) => (int) $r['id'] !== (int) $hit['id'])));
            $appHits = [];
            $taught = true;
        }
        if ($taught) {
            Teach::used($rule);
        }

        // um formulário do catálogo do GLPI resolve o pedido ("preciso de passagem", "coffee break"): oferece o formulário.
        // Se só a descrição combinou e a base tem um artigo bom, o artigo vem primeiro (segue o fluxo normal).
        $formHits = (!$taught && Forms::enabled()) ? (Forms::search($question, 2) ?: ($short ? Forms::search($context, 2) : [])) : [];
        if (!$taught && !$appHits && Forms::enabled()) {
            $goodArticle = $results && (float) $results[0]['coverage'] >= 0.67;
            if ($formHits && ($formHits[0]['by_name'] || !$goodArticle)) {
                [$text, $actions] = self::formAnswer($formHits);
                $sources = $goodArticle ? [Search::brief($results[0])] : [];
                return self::send($convId, $upd, $question, $channel, $text, $sources, $actions, [], 'form', count($results));
            }
        }

        // fora do contexto da empresa (conta, piada, receita, futebol... ou nada na base, nas categorias e no catálogo):
        // diz isso com clareza em vez de puxar um artigo por uma palavra solta
        if (!$taught && !$appHits && !$formHits && Topic::offTopic($context, $results)) {
            return self::send($convId, $upd, $question, $channel, Topic::answer(), [], [], Topic::chips(), 'offtopic', 0);
        }

        // vários casos parecidos: pergunta qual é antes de responder (uma vez; a resposta seguinte não pergunta de novo)
        if (!$taught && !$appHits && !str_starts_with($lastBotMsg, self::CLARIFY) && ($cands = self::ambiguous($results))) {
            $chips = [];
            foreach ($cands as $r) {
                $chips[] = ['label' => $r['title'], 'icon' => Category::get((int) $r['categories_id'])['icon'] ?? 'ti-file-text', 'ask' => self::PICK . $r['title']];
            }
            $chips[] = ['label' => self::NONE, 'icon' => 'ti-help-circle', 'ask' => self::NONE];
            $text = self::CLARIFY . " Para eu acertar, qual destes é o seu caso?";
            return self::send($convId, $upd, $question, $channel, $text, [], [], $chips, 'article', count($results));
        }

        $useAi = false;
        $text = '';
        $sources = [];
        if (Settings::aiEnabled()) {
            $top = array_slice($results, 0, max(1, Settings::int('ai_max_articles')));
            $full = array_values(array_filter(array_map(fn ($r) => Article::get((int) $r['id']), $top)));
            $ai = Ai::answer($history, $question, $full);
            if ($ai) {
                $useAi = true;
                $upd['ai_used'] = 1;
                $byId = [];
                foreach ($results as $r) {
                    $byId[(int) $r['id']] = $r;
                }
                foreach ($ai['cited'] as $id) {
                    if (isset($byId[$id])) {
                        $sources[] = Search::brief($byId[$id]);
                    }
                }
                // tira as marcas [A12] do texto: as fontes aparecem como cartões
                $text = trim(preg_replace('/\s*\[A\d+\](?:\s*\[A\d+\])*/', '', $ai['text']));
                if (!$sources && $results && $results[0]['coverage'] >= 0.5 && !preg_match('/n[aã]o encontrei/i', $text)) {
                    $sources[] = Search::brief($results[0]);
                }
            }
        }
        if (!$useAi && !$appHits) {
            // um caso claro: guia passo a passo (ou mostra o artigo, se ele não tiver passos)
            // só guia quando o artigo responde de verdade: uma palavra solta do corpo do artigo não basta
            $good = array_values(array_filter($results, fn ($r) => $r['coverage'] >= 0.34 && ((float) ($r['best'] ?? 0) >= Topic::STRONG || (int) ($r['matched'] ?? 0) >= 2)));
            if ($good) {
                [$text, $sources, $actions, $chips] = self::guideOrPlain($convId, $good[0], $inForm, 'Encontrei isto na nossa base: "' . $good[0]['title'] . '".');
                return self::send($convId, $upd, $question, $channel, $text, $sources, $actions, $chips, $taught ? 'taught' : 'article', count($results));
            }
        }
        if (!$useAi) {
            // quando a pergunta é "onde faço isso", só entra artigo que responde de verdade (não basta uma palavra em comum)
            [$text, $sources] = self::plainAnswer($appHits ? array_values(array_filter($results, fn ($r) => $r['coverage'] >= 0.67)) : $results, $cats);
        }

        // "onde eu faço isso?": o sistema certo vem primeiro; artigos da base, se houver, ficam como apoio
        $actions = [];
        if ($appHits) {
            $main = $appHits[0];
            $where = $main['shortcut'] ? $main['app']['name'] . ' › ' . $main['shortcut']['label'] : $main['app']['name'];
            $intro = 'Você faz isso em ' . $where . '.' . "\n" . rtrim($main['app']['desc'], '.') . '.';
            if (count($appHits) > 1) {
                $intro .= "\nTambém pode estar em: " . implode(', ', array_map(fn ($m) => $m['app']['name'], array_slice($appHits, 1))) . '.';
            }
            $text = $sources ? $intro . "\n\nE encontrei na base de conhecimento um artigo que pode ajudar:\n" . $text : $intro . "\nClique abaixo para ir direto.";
            foreach ($appHits as $m) {
                $b = Apps::brief($m);
                $actions[] = ['kind' => 'app', 'label' => 'Abrir ' . $b['label'], 'icon' => $b['icon'], 'url' => $b['url']];
            }
            // e um formulário do catálogo com o nome do pedido também serve ("lançar horas extras" → formulário de horas extras)
            $byName = array_values(array_filter($formHits, fn ($f) => !empty($f['by_name'])));
            if ($byName) {
                $text .= "\nTambém há o formulário \"" . $byName[0]['name'] . '" para registrar o pedido.';
                $actions[] = ['kind' => 'app', 'label' => 'Abrir formulário: ' . $byName[0]['name'], 'icon' => 'ti-forms', 'url' => $byName[0]['url']];
            }
        } elseif (!$sources) {
            $actions[] = ['kind' => 'kb', 'label' => 'Abrir a base de conhecimento', 'icon' => 'ti-books', 'url' => Menu::url('/front/portal.php' . ($cats ? '' : '?q=' . rawurlencode($question)))];
            // não achou nada: recomenda a sugestão de melhoria (vai ao VMO já com a conversa)
            if ($idea = self::ideaAction($convId)) {
                $actions[] = $idea;
                $text .= self::IDEA_HINT;
            }
        }

        $found = (bool) $sources || (bool) $appHits;
        if ($sources) {
            $actions[] = ['kind' => 'resolved', 'label' => 'Resolveu, obrigado!', 'icon' => 'ti-circle-check'];
        }
        $ticketUrl = Menu::url('/front/abrir.php?conv=' . $convId . ($routing['best'] ? '&itil=' . (int) $routing['best'] : ''));
        if (($appHits[0]['app']['key'] ?? '') !== 'tickets') {   // quando o destino já é o chamado, não repete o botão
            $actions[] = ['kind' => 'ticket', 'label' => $sources ? 'Não resolveu: abrir chamado' : ($appHits ? 'Preciso de ajuda: abrir chamado' : 'Abrir chamado'), 'icon' => 'ti-ticket', 'url' => $ticketUrl];
        }

        Stats::event('assist', ['conversations_id' => $convId, 'query' => $question, 'hits' => count($results), 'channel' => $channel,
            'outcome' => $taught ? 'taught' : ($appHits ? 'app' : ($sources ? 'article' : 'none'))]);
        Db::insert('messages', ['conversations_id' => $convId, 'role' => 'bot', 'text' => $text, 'ai' => $useAi ? 1 : 0,
            'articles' => implode(',', array_column($sources, 'id')), 'date_creation' => Db::now()]);
        $upd['messages'] = (int) $upd['messages'] + 1;
        Db::update('conversations', $convId, $upd);

        return ['conversation' => $convId, 'text' => $text, 'sources' => $sources, 'ai' => $useAi, 'actions' => $actions,
            'categories' => $found ? [] : $cats, 'chips' => []];
    }

    /** Grava a resposta (com artigos e atalhos) e devolve no formato do chat. */
    /** Resposta com o(s) formulário(s) do catálogo que atendem o pedido. @return array{0:string,1:array} */
    private static function formAnswer(array $hits): array
    {
        $f = $hits[0];
        $text = 'Para isso existe o formulário "' . $f['name'] . '" (' . implode(' › ', array_filter(Forms::area($f['category']))) . ').'
            . "\nÉ só abrir, preencher e enviar: o pedido vira um chamado que você acompanha em \"Meus chamados\".";
        if (isset($hits[1])) {
            $text .= "\nSe não for bem isso, veja também \"" . $hits[1]['name'] . '".';
        }
        $actions = [];
        foreach ($hits as $h) {
            $actions[] = ['kind' => 'app', 'label' => 'Abrir formulário: ' . $h['name'], 'icon' => 'ti-forms', 'url' => $h['url']];
        }
        $actions[] = ['kind' => 'app', 'label' => 'Ver todas as solicitações', 'icon' => 'ti-layout-grid', 'url' => Menu::url('/front/solicitacoes.php')];
        return [$text, $actions];
    }

    private static function send(int $convId, array $upd, string $question, string $channel, string $text, array $sources, array $actions, array $chips, string $outcome, int $hits = -1): array
    {
        Stats::event('assist', ['conversations_id' => $convId, 'query' => $question, 'hits' => $hits >= 0 ? $hits : count($sources), 'channel' => $channel, 'outcome' => $outcome]);
        Db::insert('messages', ['conversations_id' => $convId, 'role' => 'bot', 'text' => $text, 'articles' => implode(',', array_column($sources, 'id')), 'date_creation' => Db::now()]);
        $upd['messages'] = (int) $upd['messages'] + 1;
        Db::update('conversations', $convId, $upd);
        return ['conversation' => $convId, 'text' => $text, 'sources' => $sources, 'ai' => false, 'actions' => $actions, 'categories' => [], 'chips' => $chips];
    }

    /**
     * Casos parecidos demais para escolher sozinho: até 3 artigos com pontuação perto da melhor.
     * Não pergunta quando o melhor cobre a pergunta inteira e os outros não.
     */
    public static function ambiguous(array $results): array
    {
        $good = array_values(array_filter($results, fn ($r) => $r['coverage'] >= 0.34));
        if (count($good) < 2) {
            return [];
        }
        $top = (float) $good[0]['score'];
        if ((float) $good[0]['coverage'] >= 0.99 && (float) $good[1]['coverage'] < 0.99) {
            return [];
        }
        $c = array_values(array_filter($good, fn ($r) => (float) $r['score'] >= 0.75 * $top));
        return count($c) >= 2 ? array_slice($c, 0, 3) : [];
    }

    /** Frase que recomenda a sugestão de melhoria quando nada foi encontrado ('' sem o VMO ativo). */
    private const IDEA_HINT = "\nSe for algo que ainda não existe (um sistema, uma tela, um processo ou um artigo que faria falta), envie uma sugestão de melhoria: ela vai para o VMO avaliar.";

    /** Botão "Enviar sugestão de melhoria" já preenchido com a conversa (null sem o VMO ativo). */
    private static function ideaAction(int $convId): ?array
    {
        return Innovation::offerOnNone()
            ? ['kind' => 'idea', 'label' => 'Enviar sugestão de melhoria', 'icon' => 'ti-bulb', 'url' => Menu::url('/front/inovacao.php?conv=' . $convId . '&from=none')]
            : null;
    }

    /** Artigo publicado (visível para o usuário) pelo título exato. */
    private static function articleByTitle(string $title): ?array
    {
        $title = trim($title);
        if ($title === '') {
            return null;
        }
        return Db::rows('articles', ['title' => $title] + Article::visibleWhere(), ['id ASC'], 1)[0] ?? null;
    }

    /** Comando do passo a passo na mensagem ('next', 'fail' ou ''), só com um passo a passo em andamento. */
    private static function guideCommand(array $conv, string $q): string
    {
        if (!in_array((string) ($conv['guide_state'] ?? ''), ['active', 'failed'], true)) {
            return '';
        }
        if ($q === self::STEP_NEXT) {
            return 'next';
        }
        if ($q === self::STEP_FAIL) {
            return 'fail';
        }
        $t = Text::fold(trim($q));
        if (mb_strlen($t) <= 60 && preg_match('/^(nao|n) (funcionou|deu( certo)?|consegui|resolveu|foi)\b|^deu (erro|errado)\b|^continua (igual|o mesmo|com (o )?(problema|erro))/u', $t)) {
            return 'fail';
        }
        if (preg_match('/^(ok|okay|feito|pronto|fiz|fiz isso|ja fiz|foi|consegui|proximo( passo)?|seguinte|continuar|vamos|beleza|certo|sim|feito proximo passo)[\s!.,]*$/u', $t)) {
            return 'next';
        }
        return '';
    }

    /** Link do chamado a partir do passo a passo (com o assunto do artigo). */
    private static function guideTicketUrl(int $convId, array $a): string
    {
        return Menu::url('/front/abrir.php?conv=' . $convId . ((int) $a['categories_id'] ? '&cat=' . (int) $a['categories_id'] : ''));
    }

    /** Um caso escolhido: com 2 ou mais passos, começa o passo a passo; senão, mostra o artigo. */
    private static function guideOrPlain(int $convId, array $row, bool $inForm, string $intro): array
    {
        $a = Article::get((int) $row['id']);
        if (!$a) {
            return ['Não encontrei mais esse artigo na base.', [], [], []];
        }
        $n = count($a['steps']);
        if ($n >= 2) {
            Db::update('conversations', $convId, ['guide_articles_id' => (int) $a['id'], 'guide_step' => 1, 'guide_state' => 'active']);
            $txt = $intro . "\nVou te guiar em $n passos: faça cada um e me diga como foi.";
            if (trim((string) $a['intro']) !== '') {
                $txt .= "\n" . Text::excerpt($a['intro'], 220);
            }
            return self::guideStep($convId, $a, 1, $txt, $inForm);
        }
        Db::update('conversations', $convId, ['guide_articles_id' => 0, 'guide_step' => 0, 'guide_state' => '']);
        [$text, $sources] = self::plainAnswer([$row + ['coverage' => 1]], []);
        $text = $intro . "\n" . (explode("\n", $text, 2)[1] ?? '');   // a primeira linha ("Encontrei isto...") vira a introdução
        return [$text, $sources, [
            ['kind' => 'resolved', 'label' => 'Resolveu, obrigado!', 'icon' => 'ti-circle-check'],
            ['kind' => 'ticket', 'label' => 'Não resolveu: abrir chamado', 'icon' => 'ti-ticket', 'url' => self::guideTicketUrl($convId, $a)],
        ], []];
    }

    /** Mostra o passo $k do artigo, com "Feito" e "Não funcionou". */
    private static function guideStep(int $convId, array $a, int $k, string $intro, bool $inForm): array
    {
        $n = count($a['steps']);
        $s = $a['steps'][$k - 1];
        $text = ($intro !== '' ? $intro . "\n\n" : '') . "Passo $k de $n" . (trim((string) $s['title']) !== '' ? ': ' . trim($s['title']) : '')
            . (trim((string) $s['body']) !== '' ? "\n" . trim($s['body']) : '');
        $chips = [
            ['label' => $k < $n ? self::STEP_NEXT : 'Feito, terminei', 'icon' => 'ti-check', 'ask' => self::STEP_NEXT],
            ['label' => self::STEP_FAIL, 'icon' => 'ti-x', 'ask' => self::STEP_FAIL],
        ];
        return [$text, [Search::brief($a)], [
            ['kind' => 'resolved', 'label' => 'Já resolveu!', 'icon' => 'ti-circle-check'],
            ['kind' => 'ticket', 'label' => 'Prefiro abrir chamado', 'icon' => 'ti-ticket', 'url' => self::guideTicketUrl($convId, $a)],
        ], $chips];
    }

    /** Avança ou registra a falha no passo a passo. */
    private static function guideAnswer(int $convId, string $cmd, bool $inForm): array
    {
        $c = Db::row('conversations', $convId);
        $a = $c ? Article::get((int) $c['guide_articles_id']) : null;
        if (!$a || !$a['steps']) {
            Db::update('conversations', $convId, ['guide_articles_id' => 0, 'guide_step' => 0, 'guide_state' => '']);
            return ['Me conte de novo o que está acontecendo, por favor.', [], [], []];
        }
        $k = max(1, (int) $c['guide_step']);
        $n = count($a['steps']);
        $url = self::guideTicketUrl($convId, $a);
        if ($cmd === 'next') {
            if ($k < $n) {
                Db::update('conversations', $convId, ['guide_step' => $k + 1, 'guide_state' => 'active']);
                return self::guideStep($convId, $a, $k + 1, '', $inForm);
            }
            Db::update('conversations', $convId, ['guide_state' => 'done']);
            return ["Pronto, fizemos os $n passos de \"" . $a['title'] . "\". Resolveu?", [Search::brief($a)], [
                ['kind' => 'resolved', 'label' => 'Resolveu, obrigado!', 'icon' => 'ti-circle-check'],
                ['kind' => 'ticket', 'label' => 'Não resolveu: abrir chamado', 'icon' => 'ti-ticket', 'url' => $url],
            ], []];
        }
        Db::update('conversations', $convId, ['guide_step' => $k, 'guide_state' => 'failed']);
        $step = trim((string) $a['steps'][$k - 1]['title']);
        $text = "Tudo bem, paramos no passo $k" . ($step !== '' ? " ($step)" : '') . '.'
            . ($inForm ? "\nSiga com o chamado no formulário e conte que parou neste passo: o atendente continua daí."
                : "\nAbra o chamado: ele já diz que você seguiu o artigo e parou no passo $k, para o atendente continuar daí.");
        return [$text, [Search::brief($a)], [['kind' => 'ticket_go', 'label' => 'Abrir chamado', 'icon' => 'ti-ticket', 'url' => $url]],
            $k < $n ? [['label' => 'Tentar o próximo passo', 'icon' => 'ti-arrow-right', 'ask' => self::STEP_NEXT]] : []];
    }

    /** Grava a resposta do assistente e devolve no formato do chat. */
    private static function reply(int $convId, array $upd, string $question, string $channel, string $text, array $actions, string $outcome): array
    {
        Stats::event('assist', ['conversations_id' => $convId, 'query' => $question, 'hits' => 0, 'channel' => $channel, 'outcome' => $outcome]);
        Db::insert('messages', ['conversations_id' => $convId, 'role' => 'bot', 'text' => $text, 'date_creation' => Db::now()]);
        $upd['messages'] = (int) $upd['messages'] + 1;
        Db::update('conversations', $convId, $upd);
        return ['conversation' => $convId, 'text' => $text, 'sources' => [], 'ai' => false, 'actions' => $actions, 'categories' => [], 'chips' => []];
    }

    /** Resposta sem IA: o artigo mais aderente resumido em passos, ou orientação quando nada foi encontrado. */
    private static function plainAnswer(array $results, array $cats): array
    {
        $good = array_values(array_filter($results, fn ($r) => $r['coverage'] >= 0.34));
        if (!$good) {
            $t = "Não encontrei um artigo sobre isso na nossa base.";
            $t .= $cats ? "\nTalvez ajude navegar por um destes assuntos, ou, se preferir, abra um chamado que eu já deixo preenchido." : "\nVocê pode tentar descrever de outro jeito ou abrir um chamado: eu já deixo preenchido com o que conversamos.";
            return [$t, []];
        }
        $best = Article::get((int) $good[0]['id']);
        $t = "Encontrei isto na nossa base: \"" . $best['title'] . "\".";
        if (trim((string) $best['summary']) !== '') {
            $t .= "\n" . trim($best['summary']);
        }
        if ($best['steps']) {
            $t .= "\n";
            foreach (array_slice($best['steps'], 0, 6) as $i => $s) {
                $line = trim($s['title'] !== '' ? $s['title'] : Text::excerpt($s['body'], 140));
                $t .= "\n" . ($i + 1) . '. ' . $line;
            }
            if (count($best['steps']) > 6) {
                $t .= "\n…";
            }
        } elseif (trim((string) $best['intro']) !== '') {
            $t .= "\n\n" . Text::excerpt($best['intro'], 400);
        }
        $t .= "\n\nAbra o artigo para ver todos os detalhes. Isso resolveu?";
        $sources = array_map([Search::class, 'brief'], array_slice($good, 0, 3));
        return [$t, $sources];
    }

    /** "Resolveu": encerra a conversa e conta como chamado evitado. */
    public static function resolved(int $convId, int $articleId = 0): void
    {
        $c = self::conversation($convId);
        if (!$c || $c['status'] !== 'open') {
            return;
        }
        if (!$articleId) {
            $last = Db::rows('messages', ['conversations_id' => $convId, 'role' => 'bot', 'NOT' => ['articles' => null], 'articles' => ['<>', '']], ['id DESC'], 1)[0] ?? null;
            $articleId = $last ? (int) explode(',', (string) $last['articles'])[0] : 0;
        }
        Db::update('conversations', $convId, ['status' => 'resolved', 'date_mod' => Db::now()]);
        Experience::finish($convId);
        if ($articleId) {
            global $DB;
            $DB->update(Db::t('articles'), ['deflected' => new \Glpi\DBAL\QueryExpression('`deflected` + 1'), 'helpful_yes' => new \Glpi\DBAL\QueryExpression('`helpful_yes` + 1')], ['id' => $articleId]);
        }
        Stats::event('deflected', ['conversations_id' => $convId, 'articles_id' => $articleId, 'channel' => 'assistant']);
    }

    /**
     * Título, descrição e assunto para o chamado aberto a partir da conversa: ignora o pedido "quero abrir um chamado"
     * e os atalhos de assunto, que não descrevem o problema.
     *
     * @return array{title:string,description:string,category:int}
     */
    public static function ticketDraft(int $convId): array
    {
        $lines = [];
        $cat = 0;
        foreach (self::history($convId) as $m) {
            if ($m['role'] !== 'user') {
                continue;
            }
            $t = trim((string) $m['text']);
            if (($c = self::ticketChipCategory($t)) > 0) {
                $cat = $c;
                continue;
            }
            if (in_array($t, [self::STEP_NEXT, self::STEP_FAIL, self::NONE], true) || str_starts_with($t, self::PICK)) {
                continue;   // botões do passo a passo e da escolha do caso
            }
            if (self::isTicketRequest($t)) {
                $t = self::ticketProblem($t);
            }
            if ($t !== '') {
                $lines[] = $t;
            }
        }
        // seguiu um artigo no passo a passo e não resolveu: o atendente sabe onde parou
        $c = Db::row('conversations', $convId);
        if ($c && in_array((string) ($c['guide_state'] ?? ''), ['failed', 'done'], true) && ($a = Article::get((int) $c['guide_articles_id']))) {
            $k = (int) $c['guide_step'];
            $step = trim((string) ($a['steps'][$k - 1]['title'] ?? ''));
            $lines[] = $c['guide_state'] === 'failed'
                ? 'Seguiu o artigo "' . $a['title'] . '" com o assistente e parou no passo ' . $k . ($step !== '' ? ' (' . $step . ')' : '') . '.'
                : 'Seguiu todos os passos do artigo "' . $a['title'] . '" com o assistente e não resolveu.';
            if (!$cat) {
                $cat = (int) $a['categories_id'];
            }
            if ($lines && count($lines) === 1) {
                array_unshift($lines, (string) $a['title']);   // só o registro do passo: o título vem do artigo
            }
        }
        return ['title' => mb_substr($lines[0] ?? '', 0, 120), 'description' => implode("\n", $lines), 'category' => $cat];
    }

    /** Transcrição da conversa para o chamado. */
    public static function transcript(int $convId): string
    {
        $out = [];
        foreach (self::history($convId) as $m) {
            $out[] = ($m['role'] === 'user' ? 'Usuário' : Settings::get('bot_name')) . ': ' . $m['text'];
        }
        return implode("\n\n", $out);
    }
}
