<?php

/**
 * Plugin "Central de Ajuda" para GLPI 11 e 12.
 *
 * Base de conhecimento própria (independente da base nativa do GLPI), portal de autoatendimento com busca e
 * categorias com ícones, assistente (chat) que responde a partir da base, abertura de chamado orientada
 * (artigos sugeridos, checklist e sugestão da categoria correta) e indicadores de desvio de chamados.
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Menu;

define('PLUGIN_AJUDA_VERSION', '0.36.7');
define('PLUGIN_AJUDA_MIN_GLPI', '11.0.0');
define('PLUGIN_AJUDA_MAX_GLPI', '12.0.99');

function plugin_init_ajuda(): void
{
    global $PLUGIN_HOOKS, $CFG_GLPI;

    $PLUGIN_HOOKS['csrf_compliant']['ajuda'] = true;

    // aba do plugin em Administração → Perfis (regra do CLAUDE.md dos plugins)
    Plugin::registerClass(GlpiPlugin\Ajuda\ProfileTab::class, ['addtabon' => [Profile::class]]);
    // aba "Central de Ajuda" no chamado: artigos sugeridos e "transformar solução em artigo"
    Plugin::registerClass(GlpiPlugin\Ajuda\TicketTab::class, ['addtabon' => [Ticket::class]]);
    Plugin::registerClass(Access::class);

    // sessões abertas antes da instalação (ou de uma atualização que trouxe direito novo) recarregam o direito do plugin
    if (isset($_SESSION['glpiactiveprofile']['id'])
        && (!isset($_SESSION['glpiactiveprofile'][Access::$rightname]) || ($_SESSION['aj_rights_ver'] ?? '') !== PLUGIN_AJUDA_VERSION)) {
        $rights = ProfileRight::getProfileRights($_SESSION['glpiactiveprofile']['id'], [Access::$rightname]);
        $_SESSION['glpiactiveprofile'][Access::$rightname] = (int) ($rights[Access::$rightname] ?? 0);
        $_SESSION['aj_rights_ver'] = PLUGIN_AJUDA_VERSION;
    }

    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['ajuda']     = [Menu::SECTOR => [Access::class]];
    $PLUGIN_HOOKS[Hooks::REDEFINE_MENUS]['ajuda'] = 'plugin_ajuda_redefine_menus';

    // página inicial após o login: portal da Central (Configuração → Página inicial)
    $PLUGIN_HOOKS[Hooks::INIT_SESSION]['ajuda'] = 'plugin_ajuda_init_session';
    // "Início" do GLPI (painel dos técnicos e home da interface simplificada) abre o portal
    $PLUGIN_HOOKS[Hooks::POST_INIT]['ajuda'] = 'plugin_ajuda_post_init';

    // interface simplificada (usuário final): entrada "Central de Ajuda" no menu
    $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY]['ajuda']      = '/front/home.php';
    $PLUGIN_HOOKS[Hooks::HELPDESK_MENU_ENTRY_ICON]['ajuda'] = 'ti ti-apps';

    // aviso com artigos sugeridos nos formulários nativos de abertura de chamado e navegador de áreas (entidades)
    try {
        $active = Plugin::isPluginActive('ajuda');
        $inject = $active && GlpiPlugin\Ajuda\Settings::get('inject_native') === '1';
        $entNav = $active && GlpiPlugin\Ajuda\Settings::get('entity_nav') === '1';
        $nudge = $active && GlpiPlugin\Ajuda\Settings::get('nudge_on') === '1';
        $brand = $active && GlpiPlugin\Ajuda\Settings::get('brand_favicon') === '1';
    } catch (\Throwable $e) {
        $active = $inject = $entNav = $nudge = $brand = false;
    }
    if ($brand) {
        // nome da aplicação (título da aba, e-mails, 2FA): "OAK One" no lugar de "GLPI"; vale também na tela de login
        $CFG_GLPI['app_name'] = 'OAK One';
    }
    $css = $js = [];
    if ($inject) {
        $css[] = 'css/ajuda.css';
        $js[]  = 'js/inject.js';
    }
    if ($entNav) {
        $css[] = 'css/entidades.css';
        $js[]  = 'js/entidades.js';
    }
    if ($active) {
        // mascote do assistente (aviso "precisa de ajuda?" e tela do Assistente)
        $css[] = 'css/mascote.css';
        $js[]  = 'js/mascote.js';
        $js[]  = 'js/formassist.js';   // assistente no preenchimento dos formulários do GLPI
        $js[]  = 'js/auto.js';         // botão de dúvidas nas telas dos plugins com leitura automática ligada
    }
    if ($brand) {
        $css[] = 'css/marca.css';
        $js[] = 'js/marca-oakone.js';   // ícone da aba do navegador
    }
    if ($nudge) {
        $js[] = 'js/aviso.js';
    }
    if ($css) {
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['ajuda']        = $css;
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['ajuda'] = $js;
    }
}

/** Login: se não houver destino, leva ao portal da Central (decidido pelo perfil em front/inicio.php). Nunca impede o login. */
function plugin_ajuda_init_session(): void
{
    try {
        GlpiPlugin\Ajuda\Landing::onLogin();
    } catch (\Throwable $e) {
    }
    try {
        GlpiPlugin\Ajuda\Nudge::start();   // "precisa de ajuda?" se em 1 min a pessoa não mexer em nenhuma área
    } catch (\Throwable $e) {
    }
}

function plugin_ajuda_post_init(): void
{
    try {
        if (Plugin::isPluginActive('ajuda')) {
            GlpiPlugin\Ajuda\Landing::onRequest();
        }
    } catch (\Throwable $e) {
    }
}

/** Seção "Central de Ajuda" no menu lateral, logo abaixo de Assistência (helpdesk) quando existir. */
function plugin_ajuda_redefine_menus(array $menu): array
{
    $content = Menu::sideContent();
    unset($menu[Menu::SECTOR]);
    if (!$content) {
        return $menu;
    }
    $section = [Menu::SECTOR => [
        'title'   => 'Central de Ajuda',
        'icon'    => 'ti ti-lifebuoy',
        'types'   => [Access::class],
        'content' => $content,
        'default' => reset($content)['page'],
    ]];
    foreach (['helpdesk', 'assets', 'dashboard'] as $after) {
        if (isset($menu[$after])) {
            $out = [];
            foreach ($menu as $key => $value) {
                $out[$key] = $value;
                if ($key === $after) {
                    $out += $section;
                }
            }
            return $out;
        }
    }
    return $section + $menu;
}

function plugin_version_ajuda(): array
{
    return [
        'name'         => 'Central de Ajuda',
        'version'      => PLUGIN_AJUDA_VERSION,
        'author'       => 'Evandro Evangelista',
        'license'      => 'GPLv3+',
        'homepage'     => 'https://github.com/evandroevangelista77',
        'requirements' => [
            'glpi' => ['min' => PLUGIN_AJUDA_MIN_GLPI, 'max' => PLUGIN_AJUDA_MAX_GLPI],
            'php'  => ['min' => '8.1'],
        ],
    ];
}

function plugin_ajuda_check_prerequisites(): bool
{
    return true;
}

function plugin_ajuda_check_config($verbose = false): bool
{
    return true;
}
