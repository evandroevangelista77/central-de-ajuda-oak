<?php

namespace GlpiPlugin\Ajuda;

/**
 * Assistente da Central de Ajuda dentro de telas de outros plugins (ex.: "Novo chamado" da Central de Chamados),
 * sem depender deles: o outro plugin só chama, se a Central estiver ativa,
 *
 *   if (Plugin::isPluginActive('ajuda') && class_exists(\GlpiPlugin\Ajuda\Embed::class)) {
 *       echo \GlpiPlugin\Ajuda\Embed::assistant(['inline_ticket' => true]);
 *   }
 *
 * e ganha o botão flutuante "Precisa de ajuda?" com o chat em janela. Com 'inline_ticket', os botões
 * "abrir chamado" do chat voltam ao formulário da própria tela (fecham a janela) em vez de ir ao chamado guiado.
 * Qualquer elemento com data-aj-ask-chat="pergunta" abre o chat já perguntando.
 * Com 'context' => ['ticket' => N, ...], o chat manda esse contexto em cada pergunta e as integrações o leem em
 * Integrations::context() (ex.: a Central de Chamados responde com os dados do chamado aberto na tela).
 * Uma ação com 'event' dispara um CustomEvent no documento (detail = 'data'); se a tela tratar (preventDefault), o chat
 * fecha e não navega; senão, segue para a 'url'.
 * Com 'context' => ['subject' => 'crm'], o chat abre "fechado" nesse assunto (integração ajuda_assist com 'subject'): só responde
 * sobre ele, mostra "Assunto: CRM" no topo e a saudação traz as dúvidas do assunto. Se o assunto não existe ou está desligado
 * em Configuração, o botão nem aparece (a tela não ganha um assistente geral por engano).
 * Busca de artigos para formulários: ajax/search.php?q=...&itil=N (artigos do assunto primeiro; sem texto, os mais úteis dele).
 */
class Embed
{
    public static function assistant(array $opt = []): string
    {
        if (!\Session::getLoginUserID()) {
            return '';
        }
        $ctx = is_array($opt['context'] ?? null) ? $opt['context'] : [];
        $subject = null;
        if (!empty($ctx['subject'])) {
            $subject = Integrations::subjectInfo((string) $ctx['subject']);
            if (!$subject) {
                return '';
            }
        }
        $cfg = json_encode(['ajax' => Menu::url('/ajax/'), 'front' => Menu::url('/front/'), 'bot' => Settings::get('bot_name')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $label = (string) ($opt['label'] ?? ($subject ? 'Dúvida sobre ' . $subject['name'] . '?' : 'Precisa de ajuda?'));
        return Menu::script('ajuda.js') . "<script>window.AJ=window.AJ||$cfg;</script>"
            . "<button type='button' class='aj-fab' data-aj-fab><i class='ti ti-message-chatbot'></i><span>" . Ui::e($label) . "</span></button>"
            . "<div class='aj-pop' data-aj-pop hidden><div class='aj-chat' data-aj-chat data-channel='" . (!empty($opt['inline_ticket']) ? "form' data-inline-ticket='1'" : "widget'")
            . ($ctx ? " data-ctx='" . Ui::e(json_encode($ctx, JSON_UNESCAPED_UNICODE)) . "'" : '')
            . ($subject ? " data-subject='" . Ui::e($subject['subject']) . "' data-subject-name='" . Ui::e($subject['name']) . "' data-subject-icon='" . Ui::e($subject['icon']) . "' data-subject-color='" . Ui::e($subject['color']) . "'" : '')
            . '></div></div>';
    }
}
