<?php

namespace GlpiPlugin\Ajuda;

/**
 * Abertura de chamado pela Central: cria o chamado nativo do GLPI com a categoria escolhida no portal
 * (ou a sugerida), o checklist respondido, a conversa com o assistente e os artigos que o usuário já viu,
 * e registra se a sugestão de categoria foi aceita.
 */
class Ticketing
{
    public const URGENCY = [2 => 'Baixa', 3 => 'Média', 4 => 'Alta', 5 => 'Muito alta'];

    /** @return int id do chamado criado */
    public static function create(array $in): int
    {
        $title = Db::text($in['title'] ?? '', 250);
        $desc = Db::text($in['description'] ?? '', 20000);
        if (mb_strlen($title) < 5) {
            throw new RuleException('Escreva um título que resuma o problema (pelo menos 5 caracteres).');
        }
        if (mb_strlen($desc) < 10) {
            throw new RuleException('Descreva o que está acontecendo (pelo menos 10 caracteres).');
        }
        $entity = Scope::target((int) ($in['entities_id'] ?? -1));
        $portal = (int) ($in['categories_id'] ?? 0);
        $itil = (int) ($in['itilcategories_id'] ?? 0);
        if ($itil && !Scope::itilAllowed($itil, $entity)) {
            throw new RuleException('A categoria escolhida não está disponível na entidade ' . \Dropdown::getDropdownName('glpi_entities', $entity) . '. Escolha outro assunto ou outra entidade.');
        }
        if ($portal && !$itil) {
            $itil = Category::itilFor($portal);
        }
        if (!$portal && !$itil) {
            // "Não sei": a Central decide pela descrição, se tiver confiança suficiente
            $sug = Classifier::suggest($title . ' ' . $desc, 0, $entity);
            if ($sug['best'] && $sug['confidence'] >= Settings::int('suggest_min')) {
                $itil = (int) $sug['best'];
            }
        }
        if ($itil && !Scope::itilAllowed($itil, $entity)) {
            $itil = 0;   // o assunto aponta para uma categoria de outra entidade: as regras do GLPI decidem
        }
        if (!$portal && $itil && ($p = Category::byItil($itil))) {
            $portal = (int) $p['id'];
        }
        $urgency = (int) ($in['urgency'] ?? 3);
        $urgency = isset(self::URGENCY[$urgency]) ? $urgency : 3;
        $uid = (int) \Session::getLoginUserID();

        // checklist respondido
        $checks = [];
        foreach ((array) ($in['check'] ?? []) as $i => $answer) {
            $q = Category::checklist($portal)[(int) $i] ?? null;
            $answer = Db::text($answer, 500);
            if ($q && $answer !== '') {
                $checks[] = [$q, $answer];
            }
        }
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $html = '<p>' . nl2br($e($desc)) . '</p>';
        if ($checks) {
            $html .= '<p><b>Informações complementares</b></p><ul>';
            foreach ($checks as [$q, $a]) {
                $html .= '<li><b>' . $e($q) . ':</b> ' . $e($a) . '</li>';
            }
            $html .= '</ul>';
        }
        $seen = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($in['seen'] ?? ''))))));
        if ($seen) {
            $titles = [];
            foreach (Db::rows('articles', ['id' => $seen]) as $a) {
                $titles[] = $e($a['title']) . ' (A' . (int) $a['id'] . ')';
            }
            if ($titles) {
                $html .= '<p><i>Artigos consultados antes de abrir o chamado: ' . implode('; ', $titles) . '.</i></p>';
            }
        }
        $conv = Assistant::conversation((int) ($in['conversations_id'] ?? 0));
        if ($conv) {
            $html .= '<p><b>Conversa com o assistente</b></p><blockquote>' . nl2br($e(Assistant::transcript((int) $conv['id']))) . '</blockquote>';
        }
        $html .= '<p><small>Aberto pela Central de Ajuda.</small></p>';

        $type = Settings::int('ticket_type');
        if (!$type) {
            $type = \Ticket::INCIDENT_TYPE;
            if ($itil) {
                $c = new \ITILCategory();
                if ($c->getFromDB($itil) && !(int) $c->fields['is_incident'] && (int) $c->fields['is_request']) {
                    $type = \Ticket::DEMAND_TYPE;
                }
            }
        }
        $ticket = new \Ticket();
        $id = (int) $ticket->add([
            'name' => $title, 'content' => $html, 'itilcategories_id' => $itil, 'type' => $type, 'urgency' => $urgency,
            'entities_id' => $entity, '_users_id_requester' => $uid,
        ]);
        if ($id <= 0) {
            throw new RuleException('O GLPI não aceitou o chamado. Confira os campos obrigatórios da sua entidade ou fale com a TI.');
        }

        Stats::event('ticket', ['tickets_id' => $id, 'itilcategories_id' => $itil, 'categories_id' => $portal, 'conversations_id' => $conv ? (int) $conv['id'] : 0,
            'query' => $title, 'channel' => $conv ? 'assistant' : 'portal']);
        $sug = (int) ($in['sug_itil'] ?? 0);
        if ($sug) {
            Stats::event($sug === $itil ? 'cat_accepted' : 'cat_kept', ['tickets_id' => $id, 'itilcategories_id' => $itil, 'suggested_id' => $sug]);
        }
        if ($conv) {
            Db::update('conversations', (int) $conv['id'], ['status' => 'ticket', 'tickets_id' => $id, 'date_mod' => Db::now()]);
            Experience::finish((int) $conv['id']);
        }
        return $id;
    }

    public static function url(int $id): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/front/ticket.form.php?id=' . $id;
    }
}
