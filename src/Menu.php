<?php

namespace GlpiPlugin\Ajuda;

use Session;

/** Seção do menu lateral, endereços e cabeçalho/rodapé das telas (interface padrão e simplificada). */
class Menu
{
    public const SECTOR = 'ajuda';

    public static function url(string $path): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/ajuda' . $path;
    }

    /** Endereço relativo, como o menu do GLPI espera. */
    public static function page(string $path): string
    {
        return '/plugins/ajuda' . $path;
    }

    public static function content(): array
    {
        if (!Access::logged()) {
            return [];
        }
        $items = [];
        $items['home'] = ['title' => 'Início (Portal OAK)', 'page' => self::page('/front/home.php'), 'icon' => 'ti ti-apps'];
        $items['portal'] = ['title' => 'Base de conhecimento', 'page' => self::page('/front/portal.php'), 'icon' => 'ti ti-books'];
        $items['assistente'] = ['title' => 'Assistente', 'page' => self::page('/front/assistente.php'), 'icon' => 'ti ti-message-chatbot'];
        if (Forms::enabled()) {
            $items['solicitacoes'] = ['title' => 'Solicitações', 'page' => self::page('/front/solicitacoes.php'), 'icon' => 'ti ti-forms'];
        }
        $items['abrir'] = ['title' => 'Abrir chamado guiado', 'page' => self::page('/front/abrir.php'), 'icon' => 'ti ti-ticket'];
        if (Innovation::enabled()) {
            $items['inovacao'] = ['title' => 'Requisição de inovação', 'page' => self::page('/front/inovacao.php'), 'icon' => 'ti ti-bulb'];
        }
        if (Access::canView() || Access::canWrite()) {
            $items['base'] = ['title' => 'Artigos (gestão)', 'page' => self::page('/front/base.php'), 'icon' => 'ti ti-table'];
        }
        if (Access::canReports()) {
            $items['painel'] = ['title' => 'Painel de indicadores', 'page' => self::page('/front/painel.php'), 'icon' => 'ti ti-chart-donut-3'];
        }
        if (Access::canTrain() && !Access::canConfigure()) {   // quem configura treina pela aba da Configuração
            $items['treinar'] = ['title' => 'Treinar o assistente', 'page' => self::page('/front/treinar.php'), 'icon' => 'ti ti-school'];
        }
        if (Access::canConfigure()) {
            // categorias, formulários, regras, expressões e leitura do ambiente ficam em abas dentro da Configuração
            $items['config'] = ['title' => 'Configuração', 'page' => self::page('/front/config.php'), 'icon' => 'ti ti-settings'];
        }
        return $items;
    }

    /** Abas da Configuração: tudo o que é ajuste da Central num lugar só. @return array<string, array{0:string,1:string,2:string}> */
    public static function configTabs(): array
    {
        $t = ['geral' => ['Geral', '/front/config.php', 'ti-adjustments'], 'assuntos' => ['Assuntos do portal', '/front/categorias.php', 'ti-category'],
            'modelos' => ['Modelos de artigo', '/front/modelos.php', 'ti-template'],
            'sistemas' => ['Sistemas do portal', '/front/sistemas.php', 'ti-apps']];
        if (Forms::enabled()) {
            $t['formularios'] = ['Formulários no Portal', '/front/formularios.php', 'ti-palette'];
            $t['regras'] = ['Regras dos formulários', '/front/regras.php', 'ti-book-2'];
        }
        $t['expressoes'] = ['Expressões do assistente', '/front/expressoes.php', 'ti-mood-happy'];
        if (Access::canTrain()) {
            $t['treinar'] = ['Treinar o assistente', '/front/treinar.php', 'ti-school'];
        }
        $t['ideias'] = ['Ideias de melhoria', '/front/ideias.php', 'ti-bulb'];
        $t['ambiente'] = ['Leitura do ambiente', '/front/ambiente.php', 'ti-radar'];
        $t['transferir'] = ['Levar para outro ambiente', '/front/transferir.php', 'ti-transfer'];
        return $t;
    }

    /** Barra de abas da Configuração (no topo de cada tela de configuração). */
    public static function configNav(string $active): string
    {
        $h = "<nav class='aj-cfgnav' aria-label='Configuração'><span class='aj-cfgnav-t'><i class='ti ti-settings me-1'></i>Configuração</span>";
        foreach (self::configTabs() as $k => [$label, $path, $icon]) {
            $h .= "<a class='aj-cfgnav-i" . ($k === $active ? ' on' : '') . "' href='" . Ui::e(self::url($path)) . "'" . ($k === $active ? " aria-current='page'" : '')
                . "><i class='ti $icon me-1'></i>" . Ui::e($label) . '</a>';
        }
        return $h . '</nav>';
    }

    /** Menu lateral: uma só entrada. As telas do plugin ficam em abas no topo de cada página (padrão do NOC 360). */
    public static function sideContent(): array
    {
        $items = self::content();
        if (!$items) {
            return [];
        }
        $first = reset($items);
        return [self::SECTOR => ['title' => 'Central de Ajuda', 'page' => $first['page'], 'icon' => $first['icon']]];
    }

    /** Barra do plugin no topo: marca + abas (padrão OAK; ver AppBar). Sem $active, acha a aba pelo endereço. */
    public static function tabs(string $active = ''): string
    {
        $items = self::content();
        return count($items) < 2 ? '' : AppBar::render($items, $active, ['key' => 'ajuda', 'name' => 'Central de Ajuda', 'icon' => 'ti ti-lifebuoy', 'color' => '#0a959b']);
    }

    public static function header(string $title, string $item): void
    {
        if (Access::isHelpdesk()) {
            \Html::helpHeader($title, 'plugins', 'ajuda');
        } else {
            \Html::header($title, '', self::SECTOR, self::SECTOR);
        }
        $css = dirname(__DIR__) . '/public/css/ajuda.css';
        echo "<link rel='stylesheet' href='" . Ui::e(self::url('/css/ajuda.css') . '?v=' . PLUGIN_AJUDA_VERSION . '-' . @filemtime($css)) . "'>";
        echo self::script('drawer.js') . self::script('ajuda.js');
        echo "<script>window.AJ=" . json_encode([
            'ajax' => self::url('/ajax/'), 'front' => self::url('/front/'), 'bot' => Settings::get('bot_name'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";</script>";
        echo self::tabs($item);
    }

    public static function script(string $file): string
    {
        $f = dirname(__DIR__) . '/public/js/' . $file;
        return \Html::script(self::url('/js/' . $file), ['version' => PLUGIN_AJUDA_VERSION . '-' . (is_file($f) ? filemtime($f) : 0)], false);
    }

    /** Fecha a página: imprime as gavetas registradas e o rodapé do GLPI. */
    public static function footer(): void
    {
        echo Drawer::flush();
        if (Access::isHelpdesk()) {
            \Html::helpFooter();
        } else {
            \Html::footer();
        }
    }

    public static function csrf(): string
    {
        return \Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
    }

    /** Formulário POST de uma ação (botão) enviado a front/action.php; $confirm vira data-confirm (sem JS inline, por causa da CSP). */
    public static function actionForm(string $do, array $hidden, string $buttonHtml, string $class = 'd-inline', string $confirm = ''): string
    {
        $h = '';
        foreach ($hidden as $k => $v) {
            $h .= "<input type='hidden' name='" . Ui::e($k) . "' value='" . Ui::e($v) . "'>";
        }
        return "<form method='post' action='" . Ui::e(self::url('/front/action.php')) . "' class='$class'" . ($confirm !== '' ? " data-confirm='" . Ui::e($confirm) . "'" : '') . '>'
            . self::csrf() . "<input type='hidden' name='do' value='" . Ui::e($do) . "'>$h$buttonHtml</form>";
    }

    /** Página protegida por uma condição de direito (exige login). */
    public static function guard(bool $cond = true): void
    {
        Session::checkLoginUser();
        Access::require($cond);
    }
}
