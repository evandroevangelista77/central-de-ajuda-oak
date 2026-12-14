<?php

/**
 * Portal (página inicial): vitrine dos sistemas da OAK no GLPI a que o usuário tem acesso, com a ideia de melhoria
 * no topo e o assistente, que leva ao sistema certo ou à base de conhecimento.
 */

use GlpiPlugin\Ajuda\Apps;
use GlpiPlugin\Ajuda\Innovation;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Session::checkLoginUser();
$e = fn ($v) => Ui::e($v);
$apps = Apps::visible();

Menu::header(Settings::get('hub_title'), 'home');
echo "<div class='aj-portal'>";

// nome de tratamento: primeiro nome do usuário logado
$name = Ui::firstName();
$kbCount = countElementsInTable('glpi_plugin_ajuda_articles', ['status' => 'published']);
$byGroup = [];
foreach ($apps as $a) {
    $byGroup[$a['group']][] = $a;
}
// chamados em aberto em que o usuário é requerente
global $DB;
$open = (int) ($DB->request(['COUNT' => 'cpt', 'FROM' => 'glpi_tickets', 'WHERE' => ['is_deleted' => 0, 'status' => ['<', \CommonITILObject::SOLVED],
    'id' => new \Glpi\DBAL\QuerySubQuery(['SELECT' => 'tickets_id', 'FROM' => 'glpi_tickets_users', 'WHERE' => ['users_id' => (int) Session::getLoginUserID(), 'type' => \CommonITILActor::REQUESTER]])]])->current()['cpt'] ?? 0);
$hour = (int) date('G');
$hello = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
$dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$today = $dias[(int) date('w')] . ', ' . (int) date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');
// sugestões de busca: tarefas dos sistemas liberados e dúvidas comuns
$suggest = [];
foreach (['pedir férias' => 'rh', 'aprovar demanda' => 'marketing', 'apontar horas' => 'oaktracking', 'ver contratos' => 'customer360', 'meus projetos' => 'pmo'] as $q => $k) {
    if (isset($apps[$k]) && count($suggest) < 3) {
        $suggest[] = $q;
    }
}
$suggest = array_merge($suggest, ['VPN não conecta', 'esqueci minha senha']);
$bot = Settings::get('bot_name');

echo "<section class='aj-hero aj-top'><div class='aj-top-grid'><div class='aj-top-main'>"
    // saudação e data pelo relógio do computador de quem abre (ajuda.js); o do servidor fica como reserva
    . "<div class='aj-top-meta'><span class='brand'>" . $e(Settings::get('hub_title')) . "</span><span class='sep' aria-hidden='true'></span><span data-aj-today>" . $e($today) . "</span></div>"
    . "<h1 data-aj-greet='" . $e($name) . "'>" . $e($hello) . ($name !== '' ? ', ' . $e($name) : '') . "</h1>"
    . "<p class='aj-welcome'><strong>Bem-vindo ao OAK One</strong>, o seu portal da Oakmont: sistemas, dúvidas e chamados em um só lugar.</p>"
    . "<p>" . $e(Settings::get('hub_subtitle')) . "</p>"
    . "<form class='aj-search' method='get' action='" . $e(Menu::url('/front/portal.php')) . "' role='search'>"
    . "<div class='aj-search-box'><i class='ti ti-search'></i><input type='search' name='q' autocomplete='off' data-aj-search placeholder='Busque um sistema, uma tela ou descreva o que precisa' aria-label='Pesquisar'>"
    . "<button class='btn btn-primary' type='submit'>Pesquisar</button></div><div class='aj-results' hidden></div></form>"
    . "<div class='aj-top-suggest'><span>Experimente:</span>";
foreach ($suggest as $q) {
    echo "<a href='" . $e(Menu::url('/front/portal.php?q=' . rawurlencode($q))) . "'>" . $e($q) . "</a>";
}
echo "</div></div>"
    // lado direito: atendimento (assistente, chamado e base)
    . "<aside class='aj-top-side'><div class='aj-top-bot'><span class='av'><i class='ti ti-message-chatbot'></i></span><div><b>" . $e($bot) . "</b><small>Responde na hora, leva ao sistema certo ou abre o chamado para você.</small></div></div>"
    . "<button type='button' class='btn btn-primary w-100' data-aj-open-chat><i class='ti ti-message-chatbot me-1'></i>Perguntar ao assistente</button>"
    . "<div class='aj-top-links'><a href='" . $e(Menu::url('/front/abrir.php')) . "'><i class='ti ti-ticket'></i><span>Abrir chamado guiado</span><i class='ti ti-chevron-right go'></i></a>"
    . "<a href='" . $e(Menu::url('/front/portal.php')) . "'><i class='ti ti-books'></i><span>Base de conhecimento</span><i class='ti ti-chevron-right go'></i></a></div></aside></div>"
    // faixa de números
    . "<div class='aj-top-stats'>"
    . "<a class='st' href='#setores' style='--c:#3b82f6'><span class='ic'><i class='ti ti-apps'></i></span><span><b>" . count($apps) . "</b><small>Sistemas liberados</small></span></a>"
    . "<a class='st' href='#setores' style='--c:#8b5cf6'><span class='ic'><i class='ti ti-layout-grid'></i></span><span><b>" . count($byGroup) . "</b><small>Setores</small></span></a>"
    . "<a class='st' href='" . $e(Menu::url('/front/portal.php')) . "' style='--c:#14b8a6'><span class='ic'><i class='ti ti-books'></i></span><span><b>" . $kbCount . "</b><small>Artigos na base</small></span></a>"
    . "<a class='st' href='" . $e(Apps::url('/front/ticket.php')) . "' style='--c:#f59e0b'><span class='ic'><i class='ti ti-ticket'></i></span><span><b>" . $open . "</b><small>" . ($open === 1 ? 'Chamado seu em aberto' : 'Chamados seus em aberto') . "</small></span></a>"
    . "</div></section>";

// ideia de melhoria: no topo, acima dos sistemas
if (\GlpiPlugin\Ajuda\Innovation::enabled()) {
    echo "<a class='aj-idea' href='" . $e(Menu::url('/front/inovacao.php')) . "'><span class='ic'><i class='ti ti-bulb'></i></span><div class='flex-grow-1'><h3>" . $e(\GlpiPlugin\Ajuda\Innovation::cfg()['banner_title']) . "</h3>"
        . "<p>" . $e(\GlpiPlugin\Ajuda\Innovation::cfg()['banner_text']) . "</p></div>"
        . "<span class='btn btn-primary'><i class='ti ti-send me-1'></i>Enviar ideia</span></a>";
}

// solicitações: os formulários do catálogo de serviços do GLPI que a pessoa pode abrir (os mais pedidos)
$formsTop = \GlpiPlugin\Ajuda\Forms::top(6);
if ($formsTop) {
    $nForms = count(\GlpiPlugin\Ajuda\Forms::available());
    echo "<div class='aj-sec aj-home-forms' id='solicitacoes'><h2>Solicitações</h2><small>Pedidos mais usados · "
        . "<a href='" . $e(Menu::url('/front/solicitacoes.php')) . "'>ver todos os " . $nForms . ' ' . ($nForms === 1 ? 'formulário' : 'formulários') . ' <i class="ti ti-arrow-right"></i></a></small></div>'
        . "<div class='aj-forms-grid mb-4'>" . implode('', array_map([\GlpiPlugin\Ajuda\Forms::class, 'card'], $formsTop)) . '</div>';
}

// sistemas: um setor por área (faixa com ícone, nome e descrição) e, dentro dele, os cartões dos sistemas
echo "<div class='aj-sec' id='setores'><h2>Sistemas</h2><small>" . count($apps) . ' ' . (count($apps) === 1 ? 'sistema' : 'sistemas') . ' em ' . count($byGroup) . ' ' . (count($byGroup) === 1 ? 'setor' : 'setores') . "</small></div>";
// navegação rápida pelos setores
echo "<nav class='aj-sectors-nav' aria-label='Setores'>";
foreach (Apps::GROUPS as $g => $label) {
    if (!empty($byGroup[$g])) {
        $meta = Apps::GROUP_META[$g];
        echo "<a href='#setor-" . $e($g) . "' style='--c:" . $e($meta['color']) . "'><i class='ti " . $e($meta['icon']) . "'></i>" . $e($label) . "<span>" . count($byGroup[$g]) . "</span></a>";
    }
}
echo "</nav>";
foreach (Apps::GROUPS as $g => $label) {
    if (empty($byGroup[$g])) {
        continue;
    }
    $meta = Apps::GROUP_META[$g];
    $n = count($byGroup[$g]);
    echo "<section class='aj-sector' id='setor-" . $e($g) . "' style='--c:" . $e($meta['color']) . "'>"
        . "<header><span class='ic'><i class='ti " . $e($meta['icon']) . "'></i></span><div class='flex-grow-1'><h3>" . $e($label) . "</h3><small>" . $e($meta['desc']) . "</small></div>"
        . "<span class='n'>" . $n . ' ' . ($n === 1 ? 'sistema' : 'sistemas') . "</span></header><div class='aj-cats'>";
    foreach ($byGroup[$g] as $a) {
        $foot = $a['key'] === 'kb' ? $kbCount . ' artigo' . ($kbCount === 1 ? '' : 's') . ' ›' : 'Abrir ›';
        echo "<a class='aj-cat' style='--c:" . $e($a['color']) . "' href='" . $e(Apps::url($a['url'])) . "' data-aj-app='" . $e($a['key']) . "'>"
            . "<span class='ic'><i class='ti " . $e($a['icon']) . "'></i></span><div><h3>" . $e($a['name']) . "</h3></div>"
            . "<p>" . $e($a['desc']) . "</p><span class='n'>" . $e($foot) . "</span></a>";
    }
    echo "</div></section>";
}
// rodapé: carrossel com o ícone de cada sistema (gira sozinho; setas, arrastar ou rolar para navegar)
if (count($apps) > 1) {
    echo "<section class='aj-carousel' data-aj-carousel aria-roledescription='carrossel' aria-label='Todos os sistemas'>"
        . "<header><div><h2>Todos os sistemas</h2><small>Gire para encontrar o sistema que você procura</small></div><div class='btns'>"
        . "<button type='button' class='btn btn-icon btn-outline-secondary' data-aj-car='prev' aria-label='Anteriores'><i class='ti ti-chevron-left'></i></button>"
        . "<button type='button' class='btn btn-icon btn-outline-secondary' data-aj-car='pause' aria-label='Pausar'><i class='ti ti-player-pause'></i></button>"
        . "<button type='button' class='btn btn-icon btn-outline-secondary' data-aj-car='next' aria-label='Próximos'><i class='ti ti-chevron-right'></i></button></div></header>"
        . "<div class='aj-car-track' tabindex='0'>";
    foreach (Apps::GROUPS as $g => $label) {
        foreach ($byGroup[$g] ?? [] as $a) {
            echo "<a class='aj-car-item' style='--c:" . $e($a['color']) . "' href='" . $e(Apps::url($a['url'])) . "' title='" . $e($a['desc']) . "'>"
                . "<span class='ic'><i class='ti " . $e($a['icon']) . "'></i></span><span class='t'>" . $e($a['name']) . "</span><small>" . $e($label) . "</small></a>";
        }
    }
    echo "</div></section>";
}
if (\GlpiPlugin\Ajuda\Access::canConfigure()) {
    echo "<div class='small text-secondary mt-4'><i class='ti ti-settings me-1'></i>Para esconder um sistema da vitrine, use <a href='" . $e(Menu::url('/front/config.php#sistemas')) . "'>Configuração → Sistemas do portal</a>.</div>";
}
echo "</div>";

echo "<button type='button' class='aj-fab' data-aj-fab><i class='ti ti-message-chatbot'></i><span>Precisa de ajuda?</span></button>";
echo "<div class='aj-pop' data-aj-pop hidden><div class='aj-chat' data-aj-chat data-channel='widget'></div></div>";
Menu::footer();

