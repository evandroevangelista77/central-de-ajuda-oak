<?php

namespace GlpiPlugin\Ajuda;

/**
 * Página inicial após o login: leva o usuário direto ao portal da Central de Ajuda.
 *
 * No login o GLPI chama o gancho INIT_SESSION e, logo depois, redireciona para o "redirect" do formulário de login.
 * Quando não há destino (a pessoa só digitou usuário e senha), o gancho aponta para front/inicio.php, que decide
 * pelo perfil ativo: portal da Central ou a página inicial normal do GLPI. Links diretos (ex.: chamado vindo por
 * e-mail) chegam com "redirect" preenchido e não são alterados.
 */
class Landing
{
    public const MODES = [
        'helpdesk' => 'Usuários da interface simplificada (usuários finais)',
        'all' => 'Todos os usuários',
        'custom' => 'Só os perfis escolhidos abaixo',
        'off' => 'Ninguém (página inicial normal do GLPI)',
    ];

    /** Gancho do login: define o destino só quando o login não trouxe um. */
    public static function onLogin(): void
    {
        if (Settings::get('landing_mode') === 'off') {
            return;
        }
        if (($_POST['redirect'] ?? '') !== '' || ($_GET['redirect'] ?? '') !== '') {
            return;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (!str_contains($uri, '/front/login.php') && empty($_SERVER['REMOTE_USER'])) {
            return;   // sessão de API, cron ou troca de perfil: não mexe
        }
        $_POST['redirect'] = $_REQUEST['redirect'] = '/plugins/ajuda/front/inicio.php';   // $_REQUEST: o fluxo com segundo fator lê dali
    }

    /**
     * Gancho POST_INIT (a sessão já está carregada): a página inicial do GLPI, "Início" ou logo, vira o portal.
     * Só GET em front/central.php ou /Helpdesk; "?nativo=1" abre o painel do GLPI normalmente.
     */
    public static function onRequest(): void
    {
        if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || isset($_GET['nativo'])) {
            return;
        }
        global $CFG_GLPI;
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $root = (string) ($CFG_GLPI['root_doc'] ?? '');
        if ($root !== '' && str_starts_with($path, $root)) {
            $path = substr($path, strlen($root));
        }
        $path = rtrim($path, '/');
        if (!in_array($path, ['/front/central.php', '/Helpdesk', '/front/helpdesk.public.php'], true)) {
            return;
        }
        if (!\Session::getLoginUserID() || Settings::get('home_replace') !== '1' || !self::applies()) {
            return;
        }
        // Html::redirect lança exceção, e aqui ainda não há o kernel para tratá-la: redireciona direto
        header('Location: ' . Menu::url('/front/home.php'), true, 302);
        exit;
    }

    /** Endereço do painel nativo do GLPI (sem passar pelo portal). */
    public static function nativeUrl(): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . (Access::isHelpdesk() ? '/Helpdesk' : '/front/central.php') . '?nativo=1';
    }

    /** O "Início" do GLPI está sendo trocado pelo portal para este usuário? */
    public static function replacesHome(): bool
    {
        return Settings::get('home_replace') === '1' && self::applies();
    }

    /** @return int[] perfis escolhidos no modo "custom" */
    public static function profiles(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', Settings::get('landing_profiles')))));
    }

    /** O perfil ativo deve começar pelo portal? */
    public static function applies(): bool
    {
        $profile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        return match (Settings::get('landing_mode')) {
            'all' => true,
            'helpdesk' => Access::isHelpdesk(),
            'custom' => in_array($profile, self::profiles(), true),
            default => false,
        };
    }

    /** Destino depois do login. */
    public static function target(): string
    {
        global $CFG_GLPI;
        if (self::applies()) {
            return Menu::url('/front/home.php');
        }
        return $CFG_GLPI['root_doc'] . (Access::isHelpdesk() ? '/Helpdesk' : '/front/central.php');
    }

    /** Perfis do GLPI (id => nome) para a configuração. */
    public static function profileOptions(): array
    {
        global $DB;
        $out = [];
        foreach ($DB->request(['SELECT' => ['id', 'name', 'interface'], 'FROM' => 'glpi_profiles', 'ORDER' => 'name']) as $p) {
            $out[(int) $p['id']] = $p['name'] . ($p['interface'] === 'helpdesk' ? ' (simplificada)' : '');
        }
        return $out;
    }
}
