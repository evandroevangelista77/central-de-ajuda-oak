<?php

namespace GlpiPlugin\Ajuda;

/**
 * Ilustração de cada caso da base: uma cena montada com ícones (esfera 3D do assunto, selo do problema e ícones de
 * apoio flutuando), na cor da categoria. Não usa imagem externa: segue o tema claro/escuro e pesa quase nada.
 *
 * Cada artigo usa a cena escolhida no editor (coluna `illustration`) ou, em "Automática", a que mais combina com o
 * título e as palavras-chave. "none" = sem ilustração. Os passos ganham um ícone pelo verbo ("Clique", "Apague"...).
 */
class Illustration
{
    /**
     * Cenas: chave => [rótulo, ícone principal, ícone do selo, tom do selo, [ícones de apoio], [frases que indicam a cena]].
     * Uma frase vale quando todas as palavras dela estão no título ou nas palavras-chave.
     */
    public const SCENES = [
        'mail_full'      => ['E-mail: caixa cheia', 'ti-inbox', 'ti-alert-triangle', 'warning', ['ti-paperclip', 'ti-trash', 'ti-archive'], ['caixa cheia', 'espaco email', 'limite caixa', 'caixa correio cheia']],
        'mail_bounce'    => ['E-mail: não chega ou volta', 'ti-mail-forward', 'ti-x', 'danger', ['ti-clock', 'ti-send', 'ti-mail'], ['devolucao', 'mensagem chega', 'email atraso', 'email voltou']],
        'mail_mobile'    => ['E-mail no celular', 'ti-device-mobile', 'ti-mail', 'success', ['ti-settings', 'ti-refresh', 'ti-at'], ['email celular', 'configurar email celular', 'outlook celular']],
        'signature'      => ['Assinatura de e-mail', 'ti-signature', 'ti-check', 'success', ['ti-mail', 'ti-id', 'ti-brush'], ['assinatura']],
        'teams_av'       => ['Reunião sem áudio ou câmera', 'ti-video', 'ti-microphone-off', 'danger', ['ti-headphones', 'ti-camera', 'ti-volume'], ['audio', 'camera', 'microfone', 'som reuniao']],
        'meeting'        => ['Agendar reunião', 'ti-calendar-event', 'ti-plus', 'success', ['ti-users', 'ti-video', 'ti-clock'], ['agendar reuniao', 'marcar reuniao', 'convite reuniao']],
        'printer_off'    => ['Impressora não imprime', 'ti-printer', 'ti-alert-triangle', 'danger', ['ti-file', 'ti-plug', 'ti-list'], ['impressora imprime', 'nao imprime', 'fila impressao']],
        'printer_jam'    => ['Papel atolado', 'ti-printer', 'ti-hand-stop', 'warning', ['ti-file', 'ti-file', 'ti-alert-circle'], ['papel atolado', 'atolamento', 'atolado']],
        'toner'          => ['Toner ou impressão falhada', 'ti-printer', 'ti-droplet', 'warning', ['ti-color-swatch', 'ti-file', 'ti-droplet-half'], ['toner', 'impressao falhada', 'cartucho']],
        'printer_add'    => ['Instalar impressora', 'ti-printer', 'ti-download', 'success', ['ti-network', 'ti-settings', 'ti-device-laptop'], ['instalar impressora', 'adicionar impressora']],
        'vpn_fail'       => ['VPN não conecta', 'ti-world', 'ti-plug-connected-x', 'danger', ['ti-home', 'ti-building', 'ti-lock'], ['vpn conectar', 'vpn casa', 'vpn conecta']],
        'vpn_folders'    => ['VPN sem acesso às pastas', 'ti-folders', 'ti-lock', 'warning', ['ti-world', 'ti-network', 'ti-folder'], ['vpn pasta', 'pastas rede vpn', 'vpn acesso pasta']],
        'vpn_install'    => ['Instalar a VPN', 'ti-world', 'ti-download', 'success', ['ti-device-laptop', 'ti-shield-lock', 'ti-settings'], ['instalar vpn', 'cliente vpn']],
        'wifi'           => ['Conectar no Wi-Fi', 'ti-wifi', 'ti-check', 'success', ['ti-building', 'ti-device-laptop', 'ti-key'], ['conectar wi fi', 'wifi escritorio', 'conectar wifi']],
        'wifi_noint'     => ['Wi-Fi sem internet', 'ti-wifi', 'ti-world-off', 'danger', ['ti-router', 'ti-refresh', 'ti-device-laptop'], ['sem internet', 'wi fi sem internet', 'wifi sem internet']],
        'net_slow'       => ['Internet lenta', 'ti-gauge', 'ti-hourglass', 'warning', ['ti-wifi', 'ti-world', 'ti-router'], ['internet lenta', 'rede lenta', 'conexao lenta']],
        'password'       => ['Esqueci a senha', 'ti-key', 'ti-refresh', 'info', ['ti-lock', 'ti-mail', 'ti-device-mobile'], ['esqueci senha', 'senha expirou', 'redefinir senha', 'resetar senha']],
        'pwd_expire'     => ['Senha expirando', 'ti-key', 'ti-calendar-time', 'warning', ['ti-lock', 'ti-refresh', 'ti-clock'], ['senha expira', 'trocar senha', 'senha vencendo']],
        'pwd_strong'     => ['Senha forte', 'ti-password', 'ti-shield-check', 'success', ['ti-key', 'ti-lock', 'ti-bulb'], ['senha forte', 'criar senha']],
        'locked'         => ['Conta bloqueada', 'ti-lock', 'ti-ban', 'danger', ['ti-user', 'ti-key', 'ti-clock'], ['conta bloqueada', 'usuario bloqueado', 'bloqueada', 'bloqueado']],
        'mfa'            => ['Autenticador (MFA)', 'ti-fingerprint', 'ti-device-mobile', 'info', ['ti-shield-check', 'ti-qrcode', 'ti-key'], ['mfa', 'autenticador', 'dois fatores', 'authenticator', 'autenticador celular', 'mfa celular']],
        'phishing'       => ['E-mail suspeito (phishing)', 'ti-mail', 'ti-fish-hook', 'danger', ['ti-link', 'ti-spy', 'ti-alert-octagon'], ['phishing', 'email suspeito', 'golpe']],
        'antivirus'      => ['Antivírus e ameaças', 'ti-shield', 'ti-virus', 'danger', ['ti-bug', 'ti-device-laptop', 'ti-shield-check'], ['antivirus', 'ameaca', 'virus', 'malware']],
        'pc_slow'        => ['Computador lento', 'ti-device-laptop', 'ti-hourglass', 'warning', ['ti-cpu', 'ti-refresh', 'ti-gauge'], ['computador lento', 'travando', 'lento', 'lentidao']],
        'pc_crash'       => ['Tela azul ou reinício', 'ti-device-desktop', 'ti-mood-sad', 'danger', ['ti-refresh', 'ti-alert-triangle', 'ti-cpu'], ['tela azul', 'reinicia sozinho', 'reiniciando']],
        'monitor'        => ['Segundo monitor', 'ti-device-desktop', 'ti-plug', 'info', ['ti-device-laptop', 'ti-arrows-left-right', 'ti-settings'], ['monitor', 'segunda tela', 'tela extra']],
        'equipment'      => ['Equipamento novo ou troca', 'ti-device-laptop', 'ti-arrows-exchange', 'info', ['ti-package', 'ti-mouse', 'ti-keyboard'], ['equipamento novo', 'troca equipamento', 'pedir equipamento']],
        'install'        => ['Instalar programa', 'ti-apps', 'ti-download', 'success', ['ti-device-laptop', 'ti-settings', 'ti-shield-check'], ['instalar programa', 'instalar software', 'instalacao programa']],
        'license'        => ['Licença e ativação', 'ti-certificate', 'ti-key', 'warning', ['ti-file-text', 'ti-apps', 'ti-check'], ['licenca', 'ativacao', 'power bi', 'adobe']],
        'erp_error'      => ['Erro no sistema', 'ti-report-analytics', 'ti-alert-triangle', 'danger', ['ti-database', 'ti-file-text', 'ti-refresh'], ['erro erp', 'erro relatorio', 'gerar relatorio']],
        'erp_task'       => ['Lançamento no sistema', 'ti-file-invoice', 'ti-check', 'success', ['ti-database', 'ti-calculator', 'ti-file-text'], ['lancar nota', 'nota erp', 'lancamento']],
        'ticket'         => ['Chamado no GLPI', 'ti-ticket', 'ti-eye', 'info', ['ti-message', 'ti-clock', 'ti-user'], ['chamado glpi', 'abrir chamado', 'acompanhar chamado']],
        'file_recover'   => ['Recuperar arquivo', 'ti-file', 'ti-restore', 'success', ['ti-trash', 'ti-history', 'ti-cloud'], ['recuperar arquivo', 'apaguei', 'arquivo apagado', 'lixeira']],
        'file_share'     => ['Compartilhar arquivo', 'ti-cloud', 'ti-share', 'success', ['ti-file', 'ti-users', 'ti-link'], ['compartilhar arquivo', 'compartilhar onedrive', 'onedrive']],
        'net_folder'     => ['Pasta da rede', 'ti-folder', 'ti-question-mark', 'warning', ['ti-network', 'ti-server', 'ti-device-laptop'], ['pasta rede', 'unidade rede', 'mapear pasta']],
        'phone_transfer' => ['Transferir ligação', 'ti-phone', 'ti-arrow-forward-up', 'info', ['ti-headset', 'ti-user', 'ti-phone-call'], ['transferir ligacao', 'transferir chamada']],
        'voicemail'      => ['Correio de voz', 'ti-phone', 'ti-microphone', 'info', ['ti-message', 'ti-headset', 'ti-clock'], ['correio voz', 'caixa postal']],
        'mobile_new'     => ['Celular novo', 'ti-device-mobile', 'ti-settings', 'success', ['ti-mail', 'ti-apps', 'ti-fingerprint'], ['celular novo', 'configurar celular']],
        'mobile_lost'    => ['Celular perdido ou roubado', 'ti-device-mobile', 'ti-map-pin', 'danger', ['ti-lock', 'ti-alert-triangle', 'ti-phone'], ['perdi celular', 'roubaram', 'celular roubado', 'celular perdido']],
        'access'         => ['Pedir acesso', 'ti-door-enter', 'ti-key', 'info', ['ti-folder', 'ti-apps', 'ti-user-check'], ['pedir acesso', 'acesso pasta', 'acesso sistema', 'liberar acesso']],
        'new_hire'       => ['Colaborador novo', 'ti-user-plus', 'ti-id', 'success', ['ti-device-laptop', 'ti-mail', 'ti-key'], ['colaborador novo', 'novo colaborador', 'admissao']],
        'mfa_reset'      => ['Reset de MFA (técnico)', 'ti-fingerprint', 'ti-refresh', 'warning', ['ti-user', 'ti-shield-lock', 'ti-device-mobile'], ['reset mfa', 'resetar mfa']],
        'areas'          => ['Trocar de área (entidade)', 'ti-sitemap', 'ti-arrows-exchange', 'info', ['ti-folder', 'ti-building', 'ti-search'], ['trocar area', 'trocar entidade', 'mudar entidade', 'mudar area', 'subareas', 'entidade']],
        'find_menu'      => ['Encontrar as partes do sistema', 'ti-compass', 'ti-search', 'info', ['ti-apps', 'ti-layout-dashboard', 'ti-keyboard'], ['onde fica', 'encontrar menu', 'localizar sistema', 'portal oak', 'achar tela']],
    ];

    /** Tons do selo (variáveis do Tabler, seguem o tema). */
    private const TONES = ['info' => 'var(--tblr-blue)', 'success' => 'var(--tblr-green)', 'warning' => 'var(--tblr-orange)', 'danger' => 'var(--tblr-red)'];

    /** Ícone de cada passo pelo verbo do início do título (termos normalizados). */
    private const VERBS = [
        'clique' => 'ti-click', 'clicar' => 'ti-click', 'selecione' => 'ti-pointer', 'escolha' => 'ti-pointer', 'marque' => 'ti-checkbox',
        'abra' => 'ti-external-link', 'acesse' => 'ti-login', 'entre' => 'ti-login', 'veja' => 'ti-eye', 'confira' => 'ti-list-check', 'verifique' => 'ti-list-check',
        'apague' => 'ti-trash', 'exclua' => 'ti-trash', 'esvazie' => 'ti-trash', 'remova' => 'ti-trash', 'limpe' => 'ti-eraser',
        'ative' => 'ti-toggle-right', 'ligue' => 'ti-power', 'desligue' => 'ti-power', 'reinicie' => 'ti-refresh', 'atualize' => 'ti-refresh', 'reconecte' => 'ti-plug-connected',
        'conecte' => 'ti-plug-connected', 'instale' => 'ti-download', 'baixe' => 'ti-download', 'salve' => 'ti-device-floppy', 'pesquise' => 'ti-search', 'procure' => 'ti-search',
        'digite' => 'ti-keyboard', 'informe' => 'ti-forms', 'preencha' => 'ti-forms', 'troque' => 'ti-arrows-exchange', 'altere' => 'ti-pencil', 'configure' => 'ti-settings',
        'defina' => 'ti-settings', 'teste' => 'ti-flask', 'aguarde' => 'ti-hourglass', 'envie' => 'ti-send', 'encaminhe' => 'ti-mail-forward', 'compartilhe' => 'ti-share',
        'copie' => 'ti-copy', 'cole' => 'ti-clipboard', 'retire' => 'ti-hand-grab', 'puxe' => 'ti-hand-grab', 'feche' => 'ti-x', 'ligue-se' => 'ti-phone',
        'ligue para' => 'ti-phone', 'abra chamado' => 'ti-ticket', 'peca' => 'ti-message-plus', 'solicite' => 'ti-message-plus', 'avise' => 'ti-bell', 'bloqueie' => 'ti-lock',
        'escaneie' => 'ti-qrcode', 'leia' => 'ti-qrcode', 'aprove' => 'ti-circle-check', 'confirme' => 'ti-circle-check', 'use' => 'ti-hand-finger', 'mova' => 'ti-arrows-move',
        'arraste' => 'ti-drag-drop', 'imprima' => 'ti-printer', 'mapeie' => 'ti-folder-plus', 'crie' => 'ti-plus', 'adicione' => 'ti-plus', 'anote' => 'ti-notes',
        'identifique' => 'ti-zoom-question', 'descubra' => 'ti-zoom-question', 'nao' => 'ti-ban', 'nunca' => 'ti-ban', 'evite' => 'ti-ban',
    ];

    /** Opções para o editor (chave => rótulo). */
    public static function options(): array
    {
        $o = ['' => 'Automática (pelo título e palavras-chave)', 'none' => 'Sem ilustração'];
        foreach (self::SCENES as $k => $s) {
            $o[$k] = $s[0];
        }
        return $o;
    }

    /** Cena do artigo: a escolhida no editor ou a que mais combina com o texto. '' = sem cena específica (usa a da categoria). */
    public static function sceneFor(array $a): string
    {
        $chosen = (string) ($a['illustration'] ?? '');
        if ($chosen === 'none' || isset(self::SCENES[$chosen])) {
            return $chosen;
        }
        return self::guess((string) ($a['title'] ?? ''), (string) ($a['keywords'] ?? ''));
    }

    /** Cena que mais combina com o título (vale o dobro) e as palavras-chave. */
    public static function guess(string $title, string $keywords = ''): string
    {
        // "e-mail" vira "mail" na normalização; "email" também
        $norm = fn (string $t) => array_map(fn ($w) => $w === 'email' ? 'mail' : $w, Text::uniq($t));
        $tt = array_flip($norm($title));
        $kt = array_flip($norm($keywords));
        $best = '';
        $bestScore = 0.0;
        foreach (self::SCENES as $key => $s) {
            $score = 0.0;
            foreach ($s[5] as $phrase) {
                $p = $norm($phrase);
                if (!$p) {
                    continue;
                }
                $inTitle = !array_diff_key(array_flip($p), $tt);
                $inAll = $inTitle || !array_diff_key(array_flip($p), $tt + $kt);
                if ($inAll) {
                    // frases mais longas são mais específicas
                    $score = max($score, count($p) * ($inTitle ? 2.0 : 1.0));
                }
            }
            if ($score > $bestScore) {
                $best = $key;
                $bestScore = $score;
            }
        }
        return $best;
    }

    /**
     * Cena em HTML. $size: 'lg' (topo do artigo), 'md' (cartão), 'sm' (miniatura de lista).
     * Sem cena específica, monta uma genérica com o ícone da categoria.
     */
    public static function render(array $a, string $size = 'md'): string
    {
        $scene = self::sceneFor($a);
        if ($scene === 'none') {
            return $size === 'sm' ? self::fallbackThumb($a) : '';
        }
        return self::scene($scene, $a, $size);
    }

    /** Monta a cena $key (ou a genérica da categoria, se vazia). $a precisa de categories_id. */
    public static function scene(string $key, array $a, string $size = 'md'): string
    {
        $cat = Category::get((int) ($a['categories_id'] ?? 0)) ?? [];
        $color = self::color((string) ($cat['color'] ?? '#3b82f6'));
        if (isset(self::SCENES[$key])) {
            [$label, $main, $badge, $tone, $chips] = self::SCENES[$key];
        } else {
            $label = (string) ($cat['name'] ?? 'Artigo');
            $main = (string) ($cat['icon'] ?? 'ti-file-text');
            $badge = 'ti-bulb';
            $tone = 'info';
            $chips = ['ti-help-circle', 'ti-list-check', 'ti-sparkles'];
        }
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $ic = fn ($i) => preg_replace('/[^a-z0-9-]/', '', (string) $i);
        $h = "<div class='aj-ill aj-ill-" . $e($size) . "' style='--c:" . $e($color) . ";--t:" . (self::TONES[$tone] ?? self::TONES['info']) . "' role='img' aria-label='" . $e('Ilustração: ' . $label) . "'>"
            . "<span class='aj-ill-glow' aria-hidden='true'></span>";
        if ($size !== 'sm') {
            foreach (array_slice($chips, 0, 3) as $i => $chip) {
                $h .= "<span class='aj-ill-chip k" . ($i + 1) . "' aria-hidden='true'><i class='ti " . $ic($chip) . "'></i></span>";
            }
        }
        $h .= "<span class='aj-ill-orb' aria-hidden='true'><i class='ti " . $ic($main) . "'></i></span>"
            . "<span class='aj-ill-badge' aria-hidden='true'><i class='ti " . $ic($badge) . "'></i></span>"
            . '</div>';
        return $h;
    }

    /** Miniatura simples (sem cena), para artigos marcados "Sem ilustração". */
    private static function fallbackThumb(array $a): string
    {
        $cat = Category::get((int) ($a['categories_id'] ?? 0)) ?? [];
        return "<i class='ti " . preg_replace('/[^a-z0-9-]/', '', (string) ($cat['icon'] ?? 'ti-file-text')) . " ic'></i>";
    }

    /** Ícone do passo pelo verbo inicial do título (ou do texto). '' quando não reconhece. */
    public static function stepIcon(string $title, string $body = ''): string
    {
        foreach ([$title, $body] as $txt) {
            $words = preg_split('/[^a-z0-9-]+/', Text::fold($txt), -1, PREG_SPLIT_NO_EMPTY);
            if (!$words) {
                continue;
            }
            $two = ($words[0] ?? '') . ' ' . ($words[1] ?? '');
            if (isset(self::VERBS[$two])) {
                return self::VERBS[$two];
            }
            if (isset(self::VERBS[$words[0]])) {
                return self::VERBS[$words[0]];
            }
        }
        return '';
    }

    /** Todos os ícones usados (para o teste conferir se existem na versão do Tabler do GLPI). */
    public static function icons(): array
    {
        $all = array_values(self::VERBS);
        foreach (self::SCENES as $s) {
            $all[] = $s[1];
            $all[] = $s[2];
            array_push($all, ...$s[4]);
        }
        return array_values(array_unique($all));
    }

    private static function color(string $c): string
    {
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : '#3b82f6';
    }
}
