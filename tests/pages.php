<?php
/**
 * Testes da Central de Ajuda: texto, busca (sinônimos, plural, início de palavra), ciclo de vida do artigo, versões,
 * classificador, assistente, abertura de chamado, importação, PDF e renderização de todas as telas.
 * Cria e remove os próprios dados (prefixo "Teste AJ").
 *   sudo -u www-data env GLPI_ROOT=/var/www/glpi php plugins/ajuda/tests/pages.php
 */
require dirname(__DIR__) . '/tools/cli.php';

use GlpiPlugin\Ajuda\{Access, Apps, Scope, Teach, Article, Assistant, Category, Classifier, Db, ExecutiveReport, Illustration, Importer, Nudge, RuleException, Search, Settings, Stats, Text, Ticketing, TicketStatus, Experience};

$fail = 0;
$ok = function (string $label, bool $v) use (&$fail): void { echo ($v ? 'OK   ' : 'FALHA') . " $label\n"; $fail += $v ? 0 : 1; };
$throws = function (callable $fn): ?string { try { $fn(); return null; } catch (RuleException $e) { return $e->getMessage(); } };
$root = getenv('GLPI_ROOT') ?: '/var/www/glpi';

// ---------------------------------------------------------------- texto
$ok('plural: impressoras → impressora, conexões → conexao, senhas → senha', Text::stem('impressoras') === 'impressora' && Text::stem('conexoes') === 'conexao' && Text::stem('senhas') === 'senha');
$ok('"email" e "e-mail" são a mesma palavra e "não funciona" não pesa', Text::terms('meu email') === Text::terms('meu e-mail') && Text::terms('meu email não funciona') === ['mail']);
$ok('termos sem acento e sem palavras vazias', Text::terms('Não consigo acessar a VPN de casa!') === ['acessar', 'vpn', 'casa']);
$ok('direitos do administrador carregados', Access::canPublish() && Access::canConfigure() && Access::canReports());

// ---------------------------------------------------------------- categorias e artigos
$tag = 'Teste AJ ' . random_int(1000, 9999);
$itil1 = (int) (new ITILCategory())->add(['name' => "$tag Rede", 'entities_id' => 0, 'is_recursive' => 1, 'comment' => 'teste']);
$itil2 = (int) (new ITILCategory())->add(['name' => "$tag Impressão", 'entities_id' => 0, 'is_recursive' => 1, 'comment' => 'teste', 'is_incident' => 0, 'is_request' => 1]);
$c1 = Category::save(0, ['name' => "$tag Rede", 'icon' => 'ti-wifi', 'color' => '#0ea5e9', 'itilcategories_id' => $itil1, 'keywords' => 'vpn, rede, conexão remota, quixotrede, quixotrede', 'checklist' => "Onde você está\nCabo ou Wi-Fi", 'is_active' => 1]);
$c1b = Category::save(0, ['name' => "$tag VPN", 'parent_id' => $c1, 'icon' => 'ti-world', 'color' => '#0ea5e9', 'is_active' => 1]);
$c2 = Category::save(0, ['name' => "$tag Impressão", 'icon' => 'ti-printer', 'color' => '#f59e0b', 'itilcategories_id' => $itil2, 'keywords' => 'impressora, toner, papel', 'is_active' => 1]);
$ok('subcategoria herda a categoria de chamado do pai', Category::itilFor($c1b) === $itil1);
$ok('subcategoria herda o checklist do pai', Category::checklist($c1b) === ['Onde você está', 'Cabo ou Wi-Fi']);
$ok('categoria não pode ficar dentro dela mesma', $throws(fn () => Category::save($c1, ['name' => "$tag Rede", 'parent_id' => $c1b, 'is_active' => 1])) !== null);
$ok('artigo sem título é recusado', $throws(fn () => Article::save(0, ['title' => 'oi', 'categories_id' => $c1], [['title' => '', 'body' => 'x']])) !== null);
$ok('artigo sem conteúdo é recusado', $throws(fn () => Article::save(0, ['title' => 'Título válido', 'categories_id' => $c1], [])) !== null);

$a1 = Article::save(0, ['title' => "$tag Não consigo conectar na VPN", 'categories_id' => $c1b, 'summary' => 'Testes rápidos para a VPN do home office', 'keywords' => 'forticlient, acesso remoto',
    'intro' => 'Faça os testes na ordem.', 'audience' => 'user'], [['title' => 'Teste a internet', 'body' => 'Abra um site.'], ['title' => 'Reinicie o cliente', 'body' => 'Feche e abra o FortiClient.']], 'publish');
$a2 = Article::save(0, ['title' => "$tag Impressora não imprime", 'categories_id' => $c2, 'summary' => 'Fila travada e papel', 'keywords' => 'imprimir, toner',
    'intro' => 'Confira o visor.', 'audience' => 'user'], [['title' => 'Limpe a fila', 'body' => 'Cancele todos os documentos.']], 'publish');
$a3 = Article::save(0, ['title' => "$tag Procedimento interno de VPN", 'categories_id' => $c1b, 'intro' => 'Só para técnicos.', 'audience' => 'tech', 'keywords' => 'vpn'], [], 'draft');
$art = Article::get($a1);
$ok('artigo publicado com versão 1, passos e data de revalidação', $art['status'] === 'published' && (int) $art['version'] === 1 && count($art['steps']) === 2 && $art['review_at'] > Db::today());
Article::save($a1, ['title' => "$tag Não consigo conectar na VPN", 'categories_id' => $c1b, 'summary' => 'Testes rápidos para a VPN', 'keywords' => 'forticlient, acesso remoto', 'intro' => 'Faça os testes na ordem.'],
    [['title' => 'Teste a internet', 'body' => 'Abra um site.'], ['title' => 'Reinicie', 'body' => 'Feche e abra.'], ['title' => 'Segundo fator', 'body' => 'Aprove no celular.']], 'publish');
$ok('republicar gera a versão 2 e guarda o histórico', (int) Db::row('articles', $a1)['version'] === 2 && countElementsInTable(Db::t('versions'), ['articles_id' => $a1]) === 2);

// ---------------------------------------------------------------- busca
$ids = fn (string $q) => array_map('intval', array_column(Search::query($q, 10), 'id'));
$ok('busca pelo título', in_array($a1, $ids('conectar vpn'), true));
$ok('busca no plural acha o singular ("impressoras")', in_array($a2, $ids('impressoras travadas'), true));
$ok('busca por sinônimo ("printer" → impressora)', in_array($a2, $ids('printer'), true));
$ok('busca por início de palavra ("forticli")', in_array($a1, $ids('forticli'), true));
$ok('rascunho não aparece no portal', !in_array($a3, $ids('procedimento interno vpn'), true));
$ok('busca sem sentido não acha nada', $ids('xyzzy quokka') === []);
$ok('sugestão de assunto pela pergunta', in_array($c1, array_column(Search::categories('problema na vpn'), 'id'), true) || in_array($c1b, array_column(Search::categories('problema na vpn'), 'id'), true));

// ---------------------------------------------------------------- ciclo de vida
$ok('arquivar tira do portal', (function () use ($a2, $ids) { Article::setStatus($a2, 'archived'); $r = !in_array($a2, $ids('impressora'), true); Article::setStatus($a2, 'published'); return $r; })());
Article::revalidate($a1);
$ok('revalidar empurra a data de revalidação', Db::row('articles', $a1)['review_at'] >= date('Y-m-d', strtotime('+' . (Settings::int('review_months') - 1) . ' months')));
Article::feedback($a1, true);
Article::feedback($a1, false);
$row = Db::row('articles', $a1);
$ok('"foi útil" conta sim, não e chamado evitado', (int) $row['helpful_yes'] === 1 && (int) $row['helpful_no'] === 1 && (int) $row['deflected'] === 1);

// ---------------------------------------------------------------- classificador
$r = Classifier::train();
$ok('classificador treinou (' . $r['text'] . ')', $r['categories'] >= 2 && $r['terms'] > 0);
$p = Classifier::predict('quixotrede quixotrede conexão remota parou');
$ok('texto de VPN → categoria Rede', (int) array_key_first($p['probs']) === $itil1);
$s = Classifier::suggest('quixotrede quixotrede conexão remota parou', $itil2);
$ok("sugere trocar Impressão por Rede ({$s['confidence']}%)", $s['suggest'] && $s['best'] === $itil1 && $s['portal_id'] === $c1);
$s2 = Classifier::suggest('quixotrede quixotrede conexão remota parou', $itil1);
$ok('não sugere quando a categoria escolhida já é a certa', !$s2['suggest']);

// palavra "null" no texto (ex.: comandos PowerShell com $null) não quebra o índice de busca (GLPI 11)
$nullArt = Article::save(0, ['title' => "$tag Encaminhar e-mail com PowerShell", 'categories_id' => $c1, 'summary' => 'Use $null para limpar o campo.', 'audience' => 'tech',
    'keywords' => 'null, NULL, powershell'], [['title' => 'Comando', 'body' => 'Set-Mailbox -ForwardingAddress $null']], 'draft');
$ok('artigo com a palavra "null" é indexado (GLPI 11 não troca por vazio)', $nullArt > 0 && countElementsInTable(Db::t('terms'), ['articles_id' => $nullArt, 'term' => ['LIKE', 'nul_']]) === 1);
Article::delete($nullArt);

// ---------------------------------------------------------------- assistente
$ans = Assistant::ask(0, "$tag não consigo conectar na minha vpn", 'portal');
$conv = (int) $ans['conversation'];
$ok('assistente respondeu com o artigo da VPN', $conv > 0 && in_array($a1, array_column($ans['sources'], 'id'), true) && str_contains($ans['text'], 'Encontrei'));
$ok('assistente oferece "resolveu" e "abrir chamado" com categoria', count($ans['actions']) === 2 && str_contains($ans['actions'][1]['url'], 'conv=' . $conv));
$ans2 = Assistant::ask($conv, 'xyzzy quokka plimblorg impressão', 'portal');
$ok('sem artigo: assistente diz que não encontrou e oferece chamado', !$ans2['sources'] && str_contains($ans2['text'], 'Não encontrei') && in_array('ticket', array_column($ans2['actions'], 'kind'), true));
if (\GlpiPlugin\Ajuda\Innovation::enabled()) {
    $ideaBtn = array_values(array_filter($ans2['actions'], fn ($a) => $a['kind'] === 'idea'))[0] ?? [];
    $ok('sem resposta, recomenda enviar sugestão de melhoria (com a conversa)', str_contains($ans2['text'], 'sugestão de melhoria') && str_contains((string) ($ideaBtn['url'] ?? ''), 'inovacao.php?conv=' . $conv . '&from=none'));
}
// pergunta fora do contexto da empresa: diz isso com clareza (não puxa artigo por uma palavra solta)
foreach (['quanto é 2 mais 2', 'quanto é 15+7?', 'me conta uma piada', 'receita de bolo de chocolate', 'quem ganhou a copa de 2022', 'previsão do tempo amanhã', 'xyzzy quokka plimblorg zuntarvex'] as $offq) {
    $offa = Assistant::ask(0, $offq, 'portal');
    $ok("fora do contexto: \"$offq\"", str_starts_with($offa['text'], 'Esse assunto não faz parte do contexto da empresa') && !$offa['sources'] && count($offa['chips']) === 3);
    Db::delete('messages', ['conversations_id' => (int) $offa['conversation']]);
    Db::delete('conversations', ['id' => (int) $offa['conversation']]);
}
foreach (['esqueci minha senha', 'vpn não conecta', 'minha conta está bloqueada'] as $inq) {
    $ina = Assistant::ask(0, $inq, 'portal');
    $ok("do contexto continua respondendo: \"$inq\"", !str_starts_with($ina['text'], 'Esse assunto') && ($ina['sources'] || $ina['chips'] || $ina['actions']));
    Db::delete('messages', ['conversations_id' => (int) $ina['conversation']]);
    Db::delete('conversations', ['id' => (int) $ina['conversation']]);
}
$ok('frase de fora do contexto usa o primeiro nome', !str_contains(\GlpiPlugin\Ajuda\Topic::answer(), '{nome}'));
$ok('conversa guardada (4 mensagens)', (int) Db::row('conversations', $conv)['messages'] === 4 && count(Assistant::history($conv)) === 4);

// ---------------------------------------------------------------- chamado
$ok('chamado sem descrição é recusado', $throws(fn () => Ticketing::create(['title' => 'VPN não conecta', 'description' => 'curto'])) !== null);
$tid = Ticketing::create(['title' => "$tag VPN não conecta", 'description' => 'Desde ontem a VPN não conecta de casa.', 'categories_id' => $c1b, 'urgency' => 4,
    'check' => ['Em casa', 'Wi-Fi'], 'seen' => (string) $a1, 'conversations_id' => $conv, 'sug_itil' => $itil1]);
$t = new Ticket();
$t->getFromDB($tid);
$ok("chamado #$tid criado na categoria de chamado herdada", (int) $t->fields['itilcategories_id'] === $itil1 && (int) $t->fields['urgency'] === 4);
$ok('chamado leva checklist, artigos vistos e a conversa', str_contains($t->fields['content'], 'Cabo ou Wi-Fi') && str_contains($t->fields['content'], 'A' . $a1) && str_contains($t->fields['content'], 'Conversa com o assistente'));
$ok('conversa marcada como "virou chamado"', Db::row('conversations', $conv)['status'] === 'ticket');
$ok('sugestão aceita registrada', countElementsInTable(Db::t('events'), ['type' => 'cat_accepted', 'tickets_id' => $tid]) === 1);
$tid2 = Ticketing::create(['title' => "$tag Pedido de impressora", 'description' => 'Preciso instalar a impressora do andar.', 'categories_id' => $c2]);
$t2 = new Ticket();
$t2->getFromDB($tid2);
$ok('categoria só de requisição → chamado do tipo requisição', (int) $t2->fields['type'] === Ticket::DEMAND_TYPE);
$tid3 = Ticketing::create(['title' => "$tag forticlient vpn", 'description' => 'A quixotrede parou de funcionar, a quixotrede dá erro.', 'categories_id' => 0]);
$t3 = new Ticket();
$t3->getFromDB($tid3);
$ok('"Não sei": a Central escolhe a categoria pela descrição', (int) $t3->fields['itilcategories_id'] === $itil1);
(new ITILSolution())->add(['itemtype' => 'Ticket', 'items_id' => $tid, 'content' => "1. Reinstale o cliente de VPN.\n2. Reinicie o computador.", '_disablenotif' => true]);
$draft = Article::fromTicket($tid);
$da = Article::get($draft);
$ok('solução do chamado vira rascunho com passos', $da['status'] === 'draft' && $da['source'] === 'ticket' && count($da['steps']) === 2);
$ok('não duplica o rascunho do mesmo chamado', Article::fromTicket($tid) === $draft);

// ---------------------------------------------------------------- requisição de inovação (VMO)
$ok('ideia sem proposta é recusada', $throws(fn () => \GlpiPlugin\Ajuda\Innovation::create(['title' => 'Ideia de teste', 'problem' => 'Processo manual demorado e sujeito a erro.', 'proposal' => 'curta'])) !== null);
$ok('ideia de melhoria disponível (VMO ativo)', \GlpiPlugin\Ajuda\Innovation::enabled());
$ticketsBefore = (int) countElementsInTable('glpi_tickets');
$ikI = \GlpiPlugin\Ajuda\Innovation::create(['title' => "$tag Aprovação pelo celular", 'problem' => 'Aprovações atrasam porque dependem do computador.', 'proposal' => 'Aprovar pelo aplicativo no celular.',
    'gains' => [array_search('Produtividade / tempo', \GlpiPlugin\Ajuda\Innovation::gains(), true), array_search('Experiência do cliente', \GlpiPlugin\Ajuda\Innovation::gains(), true)],
    'benefit' => 'Reduzir de 3 para 1 dia.', 'area' => 'Financeiro', 'horizon' => array_search('Até 3 meses', \GlpiPlugin\Ajuda\Innovation::horizons(), true)]);
$ik = \GlpiPlugin\Vmo\Intake::get($ikI);
$ok("ideia vai para o VMO como pedido #$ikI, sem chamado", $ik && $ik['status'] === 'new' && $ik['source'] === 'ajuda' && str_contains((string) $ik['gains'], 'Produtividade')
    && $ik['area'] === 'Financeiro' && (int) countElementsInTable('glpi_tickets') === $ticketsBefore);
$ok('ideia aparece em "Suas ideias enviadas"', in_array($ikI, array_map('intval', array_column(\GlpiPlugin\Ajuda\Innovation::mine(), 'id')), true));
$ok('VMO lista a ideia em Requisições de Iniciativa', in_array($ikI, array_map('intval', array_column(\GlpiPlugin\Vmo\Intake::open(), 'id')), true));
$ok('time do VMO é avisado em Meu Painel', (int) countElementsInTable('glpi_plugin_vmo_outbox', ['itemtype' => 'Intake', 'items_id' => $ikI]) >= 1);
$errDecl = null;
try { \GlpiPlugin\Vmo\Intake::decline($ikI, ''); } catch (\Throwable $e) { $errDecl = $e->getMessage(); }
$ok('encerrar exige motivo', $errDecl !== null);
\GlpiPlugin\Vmo\Intake::decline($ikI, 'Já existe iniciativa parecida.');
$mineI = array_values(array_filter(\GlpiPlugin\Ajuda\Innovation::mine(), fn ($r) => (int) $r['id'] === $ikI))[0] ?? [];
$ok('quem enviou vê "Não seguirá" com o motivo', ($mineI['status'] ?? '') === 'declined' && ($mineI['reason'] ?? '') === 'Já existe iniciativa parecida.');
$ok('ideia decidida sai da triagem do VMO', !in_array($ikI, array_map('intval', array_column(\GlpiPlugin\Vmo\Intake::open(), 'id')), true));

if (Plugin::isPluginActive('escalations') && class_exists(\GlpiPlugin\Escalations\Notice::class) && \GlpiPlugin\Escalations\Notice::enabled()) {
    $me = (int) Session::getLoginUserID();
    $ok('pop-up do Escalations avisa o time do VMO da ideia nova', (int) countElementsInTable('glpi_plugin_escalations_notices', ['plugin_key' => 'vmo', 'type_key' => 'ideia_nova', 'ref_key' => 'intake:' . $ikI]) >= 1);
    $ok('pop-up do Escalations avisa quem enviou que a ideia não seguirá', (int) countElementsInTable('glpi_plugin_escalations_notices', ['plugin_key' => 'vmo', 'ref_key' => 'intake:' . $ikI . ':declined', 'users_id' => $me]) === 1);
    $pend = \GlpiPlugin\Escalations\Notice::pending($me, 50);
    $mineN = array_values(array_filter($pend, fn ($n) => str_contains($n['title'], 'não seguirá') && str_contains($n['title'], 'Aprovação pelo celular')));
    $ok('aviso aparece na consulta de pop-ups e leva à Central', $mineN && str_ends_with($mineN[0]['url'], '/plugins/ajuda/front/inovacao.php'));
    if ($mineN) {
        \GlpiPlugin\Escalations\Notice::read((int) substr($mineN[0]['id'], 1), $me);
        $ok('"Ciente" tira o aviso do pop-up', !array_filter(\GlpiPlugin\Escalations\Notice::pending($me, 50), fn ($n) => $n['id'] === $mineN[0]['id']));
    }
}

$ok('reconhece ideia × problema', Assistant::isIdea('Tenho uma ideia: automatizar o reembolso') && Assistant::isIdea('seria bom se o ponto fosse pelo celular') && !Assistant::isIdea('minha vpn não conecta'));
$ai1 = Assistant::ask(0, 'Tenho uma ideia', 'portal');
$ai2 = Assistant::ask((int) $ai1['conversation'], "$tag aprovar reembolso pelo celular para não depender do computador", 'portal');
$ok('assistente pede detalhes e depois oferece a requisição de inovação', str_contains($ai1['text'], 'Conte em poucas linhas') && $ai2['actions'][0]['kind'] === 'idea'
    && str_contains($ai2['actions'][0]['url'], 'inovacao.php?conv=' . $ai1['conversation']));
$ikI2 = \GlpiPlugin\Ajuda\Innovation::create(['title' => "$tag Reembolso pelo celular", 'problem' => 'Aprovação depende do computador e atrasa.', 'proposal' => 'Aprovar pelo celular.',
    'conversations_id' => $ai1['conversation']]);
$ik2 = \GlpiPlugin\Vmo\Intake::get($ikI2);
$ok('ideia vinda do assistente leva a conversa e marca a conversa como ideia', str_contains((string) $ik2['transcript'], 'Tenho uma ideia') && Db::row('conversations', (int) $ai1['conversation'])['status'] === 'idea');
\GlpiPlugin\Vmo\Intake::registered($ikI2, 999999);
$ok('ideia registrada aparece como "Virou iniciativa"', (\GlpiPlugin\Vmo\Intake::get($ikI2)['status'] ?? '') === 'registered');

// ---------------------------------------------------------------- página inicial após o login
$saveMode = Settings::get('landing_mode');
$_SERVER['REQUEST_URI'] = '/front/login.php';
$_POST = [];
Settings::set(['landing_mode' => 'all']);
\GlpiPlugin\Ajuda\Landing::onLogin();
$ok('login sem destino vai para o início da Central', ($_POST['redirect'] ?? '') === '/plugins/ajuda/front/inicio.php');
$_POST = ['redirect' => 'ticket_5'];
\GlpiPlugin\Ajuda\Landing::onLogin();
$ok('link direto (chamado por e-mail) é respeitado', $_POST['redirect'] === 'ticket_5');
$ok('modo "todos" leva ao portal', str_ends_with(\GlpiPlugin\Ajuda\Landing::target(), '/plugins/ajuda/front/home.php'));
Settings::set(['landing_mode' => 'helpdesk']);
$ok('modo "interface simplificada": técnico vai ao painel normal', str_ends_with(\GlpiPlugin\Ajuda\Landing::target(), '/front/central.php'));
$ok('modo "interface simplificada": técnico mantém o Início nativo', !\GlpiPlugin\Ajuda\Landing::replacesHome());
Settings::set(['landing_mode' => 'all']);
$ok('Início do GLPI trocado pelo portal no modo "todos"', \GlpiPlugin\Ajuda\Landing::replacesHome());
$ok('botão "Painel do GLPI" abre o painel nativo', str_ends_with(\GlpiPlugin\Ajuda\Landing::nativeUrl(), '/front/central.php?nativo=1'));
Settings::set(['home_replace' => '0']);
$ok('troca do Início pode ser desligada', !\GlpiPlugin\Ajuda\Landing::replacesHome());
Settings::set(['home_replace' => '1']);
Settings::set(['landing_mode' => 'custom', 'landing_profiles' => (string) $_SESSION['glpiactiveprofile']['id']]);
$ok('modo "perfis escolhidos" com o perfil ativo leva ao portal', str_ends_with(\GlpiPlugin\Ajuda\Landing::target(), '/plugins/ajuda/front/home.php'));
$_POST = [];
$_SERVER['REQUEST_URI'] = '/apirest.php/initSession';
\GlpiPlugin\Ajuda\Landing::onLogin();
$ok('sessão da API não é redirecionada', !isset($_POST['redirect']));
Settings::set(['landing_mode' => $saveMode, 'landing_profiles' => '']);
$_POST = [];
$_SERVER['REQUEST_URI'] = '/plugins/ajuda/front/x.php';

// ---------------------------------------------------------------- sistemas do portal (catálogo e roteamento)
$vis = Apps::visible();
$ok('vitrine traz a base de conhecimento e os chamados', isset($vis['kb'], $vis['tickets']));
$ok('vitrine traz só plugins ativos (' . count($vis) . ' sistemas)', !array_filter($vis, fn ($a) => $a['plugin'] !== null && !Plugin::isPluginActive($a['plugin'])));
$route = fn (string $q) => array_map(fn ($m) => $m['app']['key'], Apps::match($q));
if (isset($vis['rh'])) {
    $m = Apps::match('como faço para pedir férias');
    $ok('"pedir férias" leva ao RH › Férias', ($m[0]['app']['key'] ?? '') === 'rh' && ($m[0]['shortcut']['label'] ?? '') === 'Férias');
}
if (isset($vis['marketing'])) {
    $ok('"aprovar uma demanda" leva à Gestão de Demandas', ($route('onde aprovo uma demanda de marketing')[0] ?? '') === 'marketing');
}
if (isset($vis['oaktracking'])) {
    $ok('"apontar horas" leva ao OAK Tracking', ($route('preciso apontar minhas horas da semana')[0] ?? '') === 'oaktracking');
}
$m = Apps::match('onde eu abro um chamado ?');
// com o plugin Central de Chamados ativo, o atalho "Abrir chamado" dele pode vir primeiro
$ok('"onde eu abro um chamado" leva ao chamado guiado', in_array(($m[0]['app']['key'] ?? '') . '|' . ($m[0]['shortcut']['label'] ?? ''), ['tickets|Abrir chamado guiado', 'chamados|Abrir chamado'], true));
$ok('problema técnico não vira sistema', $route("$tag minha vpn não conecta de casa") === []);
$ok('pergunta "quais sistemas posso acessar" reconhecida', Apps::isCatalogQuestion('Quais sistemas posso acessar?'));
$cat1 = Assistant::ask(0, 'Quais sistemas posso acessar?', 'portal');
$ok('assistente lista os sistemas liberados', count(array_filter($cat1['actions'], fn ($a) => $a['kind'] === 'app')) === count($vis));
$probe = ['rh' => 'como peço férias', 'marketing' => 'onde aprovo uma demanda', 'oaktracking' => 'onde aponto minhas horas', 'pmo' => 'onde vejo o cronograma do projeto'];
$pk = array_key_first(array_intersect_key($probe, $vis));
if ($pk) {
    $r = Assistant::ask((int) $cat1['conversation'], $probe[$pk], 'portal');
    $ok("assistente leva ao sistema certo (\"{$probe[$pk]}\")", str_contains($r['text'], 'Você faz isso em') && ($r['actions'][0]['kind'] ?? '') === 'app' && str_contains($r['actions'][0]['url'], '/plugins/'));
}
// depois de uma ideia, uma pergunta sobre sistema volta a guiar entre os plugins (não fica preso no modo ideia)
$id1 = Assistant::ask(0, 'Tenho uma ideia', 'portal');
$nm = array_values(array_filter($vis, fn ($a) => $a['plugin'] !== null))[0]['name'] ?? 'Chamados';
$id2 = Assistant::ask((int) $id1['conversation'], "onde eu abro o $nm?", 'portal');
$ok("depois de uma ideia, \"onde eu abro o $nm?\" leva ao sistema", ($id2['actions'][0]['kind'] ?? '') === 'app' && str_contains($id2['text'], 'Você faz isso em'));
$id3 = Assistant::ask((int) $id1['conversation'], 'seria bom automatizar a aprovação de reembolso', 'portal');
$ok('ideia explícita continua indo para a requisição de inovação', ($id3['actions'][0]['kind'] ?? '') === 'idea');
foreach (['messages' => 'conversations_id', 'events' => 'conversations_id'] as $tb => $col) {
    $DB->delete(Db::t($tb), [$col => (int) $id1['conversation']]);
}
$DB->delete(Db::t('conversations'), ['id' => (int) $id1['conversation']]);
$r = Assistant::ask((int) $cat1['conversation'], 'xyzzy quokka plimblorg impressão', 'portal');
$ok('sem resposta, o assistente oferece abrir a base de conhecimento', (bool) array_filter($r['actions'], fn ($a) => $a['kind'] === 'kb'));
Settings::set(['apps_hidden' => 'tickets']);
(function () { $p = new ReflectionProperty(Apps::class, 'cache'); $p->setValue(null, null); })();
$ok('sistema escondido pelo administrador sai da vitrine', !isset(Apps::visible()['tickets']));
Settings::set(['apps_hidden' => '']);
(function () { $p = new ReflectionProperty(Apps::class, 'cache'); $p->setValue(null, null); })();
$DB->delete(Db::t('messages'), ['conversations_id' => (int) $cat1['conversation']]);
$DB->delete(Db::t('events'), ['conversations_id' => (int) $cat1['conversation']]);
$DB->delete(Db::t('conversations'), ['id' => (int) $cat1['conversation']]);

// ---------------------------------------------------------------- treinar o assistente
$ok('quem configura ganhou o direito de treinar', Access::canTrain());
$ok('mesma chave para frases equivalentes', Teach::key('Onde eu peço férias?') === Teach::key('pedir as férias, onde'));
$qT = "zorbitex quarkplim vexdrom";
$before = Teach::preview($qT);
$ok('pergunta desconhecida: assistente não acha nada', $before[0] === 'none');
$appKey = array_key_first(array_filter(Apps::visible(), fn ($a) => $a['plugin'] !== null)) ?? 'tickets';
$rT = Teach::save($qT, 'app', $appKey);
$ok('ensinar: pergunta → sistema', $rT['target_type'] === 'app' && Teach::preview($qT)[0] === 'taught');
$askT = Assistant::ask(0, $qT, 'portal');
$ok('assistente usa o que foi ensinado', ($askT['actions'][0]['kind'] ?? '') === 'app' && str_contains($askT['text'], Apps::visible()[$appKey]['name']));
$ok('pergunta parecida também vai para o destino ensinado', (Teach::find("vexdrom zorbitex quarkplim hoje")['id'] ?? 0) === (int) $rT['id']);
$ok('assistente registra o desfecho "ensinado"', (int) countElementsInTable(Db::t('events'), ['conversations_id' => (int) $askT['conversation'], 'outcome' => 'taught']) === 1);
$rT2 = Teach::save($qT, 'article', (string) $a1);
$askT2 = Assistant::ask(0, $qT, 'portal');
$ok('trocar o ensino para um artigo', ($askT2['sources'][0]['id'] ?? 0) === $a1);
$synBefore = (int) countElementsInTable(Db::t('synonyms'));
Teach::save("$tag travadão", 'synonym', 'travadao, lento');
$ok('ensinar sinônimo cria o grupo de sinônimos', (int) countElementsInTable(Db::t('synonyms')) === $synBefore + 1);
$errT = $throws(fn () => Teach::save("$tag x y", 'synonym', 'sozinho'));
$ok('sinônimo exige duas palavras', $errT !== null);
Teach::save("$tag teste asdf", 'ignore', '');
$qs = Teach::questions(['from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d'), 'channel' => '', 'status' => '', 'q' => 'zorbitex']);
$ok('tela de treino agrupa as perguntas e mostra as ensinadas', (bool) array_filter($qs, fn ($g) => $g['status'] === 'taught' && str_contains($g['query'], 'zorbitex')));
Teach::saveKeywords([$appKey => 'quantumflux, ' . implode(', ', Apps::catalog()[$appKey]['keywords'])]);
(function () { $p = new ReflectionProperty(Apps::class, 'cache'); $p->setValue(null, null); })();
$ok('palavra-chave editada leva ao sistema', ($route('abrir o quantumflux')[0] ?? '') === $appKey);
Teach::saveKeywords([$appKey => '']);
(function () { $p = new ReflectionProperty(Apps::class, 'cache'); $p->setValue(null, null); })();
$ok('palavras-chave voltam ao padrão', ($route('abrir o quantumflux')[0] ?? '') !== $appKey && \GlpiPlugin\Ajuda\Settings::get('apps_kw') === '');
foreach (Db::rows('teach', ['OR' => [['query' => ['LIKE', "%$tag%"]], ['query' => ['LIKE', '%zorbitex%']]]]) as $r) {
    Teach::delete((int) $r['id']);
}
$DB->delete(Db::t('synonyms'), ['terms' => 'travadao, lento']);
\GlpiPlugin\Ajuda\Search::resetSynonyms();
foreach ([$askT, $askT2] as $x) {
    $DB->delete(Db::t('messages'), ['conversations_id' => (int) $x['conversation']]);
    $DB->delete(Db::t('events'), ['conversations_id' => (int) $x['conversation']]);
    $DB->delete(Db::t('conversations'), ['id' => (int) $x['conversation']]);
}
$DB->delete(Db::t('audit'), ['action' => ['LIKE', 'teach_%'], 'OR' => [['details' => ['LIKE', "%$tag%"]], ['details' => ['LIKE', '%zorbitex%']]]]);

// ---------------------------------------------------------------- entidades
$entA = (int) (new Entity())->add(['name' => "$tag Entidade A", 'entities_id' => 0]);
$entB = (int) (new Entity())->add(['name' => "$tag Entidade B", 'entities_id' => 0]);
$catA = (int) (new ITILCategory())->add(['name' => "$tag Só da A", 'entities_id' => $entA, 'is_recursive' => 0, 'is_helpdeskvisible' => 1, 'is_incident' => 1, 'is_request' => 1]);
Scope::reset();
$ok('categoria da entidade A vale na A', Scope::itilAllowed($catA, $entA));
$ok('categoria da entidade A não vale na B', !Scope::itilAllowed($catA, $entB));
$ok('categoria recursiva da raiz vale nas filhas', Scope::itilAllowed($itil1, $entB));
$saveEnt = [$_SESSION['glpiactive_entity'], $_SESSION['glpiactiveentities']];
$_SESSION['glpiactiveentities'] = [0 => 0, $entA => $entA, $entB => $entB];
$ok('entidade pedida é respeitada só se a pessoa trabalha nela', Scope::target($entB) === $entB && Scope::target(999999) === (int) $_SESSION['glpiactive_entity']);
$ok('formulário pergunta a entidade quando há mais de uma', str_contains(Scope::field(), "$tag Entidade B"));
$errEnt = $throws(fn () => Ticketing::create(['title' => "$tag entidade errada", 'description' => 'teste de categoria fora da entidade', 'itilcategories_id' => $catA, 'entities_id' => $entB]));
$ok('chamado recusa categoria de outra entidade', $errEnt !== null && str_contains($errEnt, 'não está disponível'));
$tidE = Ticketing::create(['title' => "$tag na entidade B", 'description' => 'chamado aberto na entidade escolhida', 'entities_id' => $entB]);
$tE = new Ticket();
$tE->getFromDB($tidE);
$ok('chamado nasce na entidade escolhida', (int) $tE->fields['entities_id'] === $entB);
$tE->delete(['id' => $tidE], true);
[$_SESSION['glpiactive_entity'], $_SESSION['glpiactiveentities']] = $saveEnt;
$DB->delete(Db::t('events'), ['tickets_id' => $tidE]);
(new ITILCategory())->delete(['id' => $catA], true);
(new Entity())->delete(['id' => $entB], true);
(new Entity())->delete(['id' => $entA], true);
Scope::reset();

// ---------------------------------------------------------------- importação e indicadores
[$intro, $steps] = Importer::split('<p>Antes de tudo:</p><ol><li>Abra o <b>menu</b></li><li>Clique em sair</li></ol><p>Fim.</p>');
$ok('importador: lista numerada vira passos', count($steps) === 2 && $steps[0]['body'] === 'Abra o menu' && str_contains($intro, 'Antes de tudo'));
Stats::search('xyzzy quokka', 0, 'portal');
$k = Stats::kpis(Stats::filters([]));
$ok('indicadores calculados (desvio ' . round((float) $k['deflection']) . '%)', $k['ticket'] >= 3 && $k['deflected'] >= 1 && $k['deflection'] !== null);
$ok('busca sem resultado aparece nas lacunas', in_array('xyzzy quokka', array_column(Stats::gaps(Stats::filters([])), 'query'), true));
$pdf = ExecutiveReport::pdf(ExecutiveReport::data(Stats::filters([])), 'Teste');
$ok('relatório PDF gerado (' . round(strlen($pdf) / 1024) . ' KB)', str_starts_with($pdf, '%PDF') && strlen($pdf) > 5000);
@file_put_contents(sys_get_temp_dir() . '/ajuda-relatorio-teste.pdf', $pdf);

// ---------------------------------------------------------------- ilustrações e sugestão por assunto
$ok('cena automática: caixa cheia, impressora, VPN', Illustration::guess('Caixa de e-mail cheia') === 'mail_full' && Illustration::guess("$tag Impressora não imprime") === 'printer_off'
    && Illustration::guess("$tag Não consigo conectar na VPN", 'forticlient, acesso remoto') === 'vpn_fail');
$ok('cena: e-mail e MFA no celular não viram "celular novo"', Illustration::guess('Como configurar o e-mail no celular') === 'mail_mobile' && Illustration::guess('Como configurar o autenticador (MFA) no celular') === 'mfa');
$ok('cena pelas palavras-chave quando o título não diz', Illustration::guess('Procedimento 12', 'phishing, golpe') === 'phishing');
$ok('artigo renderiza a cena com selo', str_contains(Illustration::render(Article::get($a1), 'lg'), 'ti-plug-connected-x') && str_contains(Illustration::render(Article::get($a1), 'sm'), 'aj-ill-sm'));
$a4 = Article::save(0, ['title' => "$tag Rascunho com cena", 'categories_id' => $c2, 'intro' => 'x', 'illustration' => 'toner'], [], 'draft');
$a5 = Article::save(0, ['title' => "$tag Rascunho cena inválida", 'categories_id' => $c2, 'intro' => 'x', 'illustration' => 'nao-existe'], [], 'draft');
$ok('cena escolhida no editor é salva (e a inválida vira automática)', Db::row('articles', $a4)['illustration'] === 'toner' && Db::row('articles', $a5)['illustration'] === ''
    && str_contains(Illustration::render(Db::row('articles', $a4), 'md'), 'ti-droplet'));
Db::update('articles', $a5, ['illustration' => 'none']);
$ok('"Sem ilustração" não mostra cena', Illustration::render(Db::row('articles', $a5), 'lg') === '');
$ok('ícone do passo pelo verbo', Illustration::stepIcon('Esvazie Itens Excluídos') === 'ti-trash' && Illustration::stepIcon('Teste a internet') === 'ti-flask' && Illustration::stepIcon('Qualquer coisa', 'Clique em OK') === 'ti-click');
$css = (string) @file_get_contents($root . '/public/lib/tabler.css');
$missing = array_values(array_filter(Illustration::icons(), fn ($i) => $css !== '' && !str_contains($css, '.' . $i . ':before')));
$ok('ícones das cenas existem no Tabler deste GLPI' . ($missing ? ' — faltam ' . implode(', ', $missing) : ''), !$missing);
$suggest = function (array $post) use ($root): array {
    $_POST = $post;
    ob_start();
    include $root . '/plugins/ajuda/ajax/suggest.php';
    $_POST = [];
    return json_decode((string) ob_get_clean(), true) ?: [];
};
$sg = $suggest(['text' => '', 'cat' => $c1, 'log' => '0']);
$ok('ao escolher o assunto (sem texto) sugere os artigos dele, com ilustração', ($sg['mode'] ?? '') === 'cat' && in_array($a1, array_column($sg['results'] ?? [], 'id'), true)
    && !in_array($a2, array_column($sg['results'] ?? [], 'id'), true) && str_contains((string) ($sg['results'][0]['ill'] ?? ''), 'aj-ill'));
$sg = $suggest(['text' => 'minha vpn não conecta e a impressora não imprime', 'cat' => $c1, 'log' => '0']);
$ids = array_column($sg['results'] ?? [], 'id');
$ok('com texto, artigos do assunto vêm primeiro e os demais depois', ($sg['mode'] ?? '') === 'text' && ($ids[0] ?? 0) === $a1 && in_array($a2, $ids, true)
    && ($sg['results'][0]['in_cat'] ?? false) === true);

// ---------------------------------------------------------------- assistente: pedido de chamado sugere a base antes
$ok('reconhece o pedido de chamado (e não confunde com acompanhar)', Assistant::isTicketRequest('Quero abrir um chamado') && Assistant::isTicketRequest('abrir chamado: a vpn não conecta')
    && Assistant::isTicketRequest('preciso de um chamado') && !Assistant::isTicketRequest('quero acompanhar meu chamado') && !Assistant::isTicketRequest('a impressora não imprime'));
$tk1 = Assistant::ask(0, 'Quero abrir um chamado', 'portal');
$tkConv = (int) $tk1['conversation'];
$ok('"quero abrir um chamado" pergunta o problema e mostra os assuntos', !$tk1['sources'] && str_starts_with($tk1['text'], 'Claro, eu abro o chamado')
    && in_array("Chamado sobre $tag Rede", array_column($tk1['chips'], 'ask'), true));
$tk2 = Assistant::ask($tkConv, "$tag minha vpn não conecta de casa", 'portal');
$ok('a resposta seguinte traz os artigos da base antes do chamado', in_array($a1, array_column($tk2['sources'], 'id'), true) && str_contains($tk2['text'], 'Antes de abrir o chamado')
    && in_array('resolved', array_column($tk2['actions'], 'kind'), true) && str_contains((string) end($tk2['actions'])['url'], 'conv=' . $tkConv)
    && str_contains((string) ($tk2['sources'][0]['ill'] ?? ''), 'aj-ill'));
$ok('chamado da conversa ignora o "quero abrir um chamado" no título', Assistant::ticketDraft($tkConv)['title'] === "$tag minha vpn não conecta de casa");
$tk3 = Assistant::ask(0, "Chamado sobre $tag Rede", 'portal');
$ok('atalho do assunto sugere os artigos dele e leva o assunto ao formulário', in_array($a1, array_column($tk3['sources'], 'id'), true) && !in_array($a2, array_column($tk3['sources'], 'id'), true)
    && str_contains((string) end($tk3['actions'])['url'], 'cat=' . $c1) && Assistant::ticketDraft((int) $tk3['conversation'])['category'] === $c1);
$tk4 = Assistant::ask(0, "abrir chamado $tag impressora não imprime", 'portal');
$ok('pedido com o problema na mesma frase já sugere o artigo', ($tk4['sources'][0]['id'] ?? 0) === $a2);
$ok('título do chamado fica só com o problema', Assistant::ticketDraft((int) $tk4['conversation'])['title'] === "$tag impressora não imprime");
$ok('tira o pedido do começo do problema', Assistant::ticketProblem('quero abrir um chamado, minha caixa de email está cheia') === 'Minha caixa de email está cheia'
    && Assistant::ticketProblem('abrir chamado porque a impressora não imprime') === 'A impressora não imprime' && Assistant::ticketProblem('Quero abrir um chamado') === '');
$tk5 = Assistant::ask(0, 'quero abrir um chamado: zorbitex quarkplim vexdrom', 'portal');
$ok('sem artigo na base, vai direto ao chamado preenchido', !$tk5['sources'] && ($tk5['actions'][0]['kind'] ?? '') === 'ticket_go');
$ok('pedido de chamado sem artigo também oferece a sugestão de melhoria', !\GlpiPlugin\Ajuda\Innovation::enabled() || in_array('idea', array_column($tk5['actions'], 'kind'), true));
// busca para formulários de outros plugins (Central de Chamados): pela categoria de chamado
$searchGet = function (array $get) use ($root): array {
    $_GET = $get;
    ob_start();
    include $root . '/plugins/ajuda/ajax/search.php';
    $_GET = [];
    return json_decode((string) ob_get_clean(), true) ?: [];
};
$sx = $searchGet(['q' => '', 'itil' => $itil1, 'channel' => 'native', 'limit' => 4, 'log' => '0']);
$ok('busca com só a categoria de chamado traz os artigos do assunto', ($sx['mode'] ?? '') === 'cat' && in_array($a1, array_column($sx['results'] ?? [], 'id'), true)
    && !in_array($a2, array_column($sx['results'] ?? [], 'id'), true) && str_contains((string) ($sx['results'][0]['ill'] ?? ''), 'aj-ill'));
$sx = $searchGet(['q' => "$tag impressora não imprime e a vpn não conecta", 'itil' => $itil1, 'channel' => 'native', 'limit' => 4, 'log' => '0']);
$ok('com texto, os da categoria vêm primeiro', ($sx['results'][0]['id'] ?? 0) === $a1 && in_array($a2, array_column($sx['results'] ?? [], 'id'), true));
$emb = \GlpiPlugin\Ajuda\Embed::assistant(['inline_ticket' => true]);
$ok('assistente embutível em outro plugin', str_contains($emb, 'data-aj-fab') && str_contains($emb, "data-channel='form' data-inline-ticket='1'") && str_contains($emb, 'ajuda.js'));
$tk6 = Assistant::ask(0, "Chamado sobre $tag Rede", 'form');
$ok('no formulário de outro plugin, o texto manda continuar ali', str_contains($tk6['text'], 'continuar o chamado no formulário'));
$tkConvs = [(int) $tk6['conversation'], $tkConv, (int) $tk3['conversation'], (int) $tk4['conversation'], (int) $tk5['conversation']];

// ---------------------------------------------------------------- assistente: pergunta qual é o caso e guia passo a passo
$ok('caso claro não gera pergunta', Assistant::ambiguous([['id' => 1, 'score' => 10, 'coverage' => 1.0], ['id' => 2, 'score' => 9, 'coverage' => 0.5]]) === []
    && count(Assistant::ambiguous([['id' => 1, 'score' => 10, 'coverage' => 0.67], ['id' => 2, 'score' => 9, 'coverage' => 0.67], ['id' => 3, 'score' => 2, 'coverage' => 0.34]])) === 2);
// palavra só dos artigos de teste (o lab tem artigos reais de VPN que também combinariam)
Db::update('articles', $a1, ['keywords' => 'forticlient, acesso remoto, zorbavpn']);
Search::index($a1);
$g1 = Assistant::ask(0, "$tag zorbavpn não conecta", 'portal');
$gConv = (int) $g1['conversation'];
$ok('caso claro começa o passo a passo [' . mb_substr($g1['text'], 0, 60) . ']', str_contains($g1['text'], 'Passo 1 de 3: Teste a internet') && ($g1['chips'][0]['ask'] ?? '') === Assistant::STEP_NEXT
    && ($g1['sources'][0]['id'] ?? 0) === $a1 && count($g1['actions']) === 2);
$g2 = Assistant::ask($gConv, Assistant::STEP_NEXT, 'portal');
$g2b = Assistant::ask($gConv, 'ok', 'portal');
$ok('"feito" e "ok" avançam os passos', str_contains($g2['text'], 'Passo 2 de 3: Reinicie') && str_contains($g2b['text'], 'Passo 3 de 3: Segundo fator')
    && ($g2b['chips'][0]['label'] ?? '') === 'Feito, terminei');
$g3 = Assistant::ask($gConv, 'pronto', 'portal');
$ok('"pronto" no último passo pergunta se resolveu', str_contains($g3['text'], 'fizemos os 3 passos') && in_array('resolved', array_column($g3['actions'], 'kind'), true));
$g4 = Assistant::ask(0, "$tag zorbavpn não conecta", 'portal');
$g4Conv = (int) $g4['conversation'];
$g5 = Assistant::ask($g4Conv, 'não funcionou', 'portal');
$draft4 = Assistant::ticketDraft($g4Conv);
$ok('"não funcionou" para no passo e o chamado diz onde parou', str_contains($g5['text'], 'paramos no passo 1') && ($g5['actions'][0]['kind'] ?? '') === 'ticket_go'
    && str_contains($draft4['description'], 'parou no passo 1 (Teste a internet)') && $draft4['category'] === $c1b && ($g5['chips'][0]['ask'] ?? '') === Assistant::STEP_NEXT);
$g5f = Assistant::ask($g4Conv, 'não funcionou', 'form');
$ok('no formulário de outro plugin, manda seguir ali', str_contains($g5f['text'], 'Siga com o chamado no formulário'));
$a6 = Article::save(0, ['title' => "$tag VPN cai toda hora", 'categories_id' => $c1b, 'summary' => 'Conexão que derruba', 'keywords' => 'vpn, queda, zorbavpn',
    'intro' => 'Quando a VPN conecta e cai.', 'audience' => 'user'], [['title' => 'Use o cabo', 'body' => 'O Wi-Fi fraco derruba a VPN.']], 'publish');
$c1q = Assistant::ask(0, "$tag zorbavpn", 'portal');
$cConv = (int) $c1q['conversation'];
$asks = array_column($c1q['chips'], 'ask');
$ok('vários casos parecidos: pergunta qual é', str_starts_with($c1q['text'], 'Encontrei mais de um caso parecido') && in_array(Assistant::PICK . "$tag VPN cai toda hora", $asks, true)
    && in_array(Assistant::PICK . "$tag Não consigo conectar na VPN", $asks, true) && in_array(Assistant::NONE, $asks, true) && !$c1q['sources']);
$c2q = Assistant::ask($cConv, Assistant::PICK . "$tag VPN cai toda hora", 'portal');
$ok('escolher o caso mostra o artigo (1 passo: sem passo a passo) [' . mb_substr($c2q['text'], 0, 50) . ']', str_contains($c2q['text'], 'Certo') && ($c2q['sources'][0]['id'] ?? 0) === $a6 && !$c2q['chips']);
$c3q = Assistant::ask($cConv, Assistant::PICK . "$tag Não consigo conectar na VPN", 'portal');
$ok('escolher um caso com passos começa o passo a passo [' . mb_substr($c3q['text'], 0, 50) . ']', str_contains($c3q['text'], 'Passo 1 de 3'));
$c4q = Assistant::ask($cConv, Assistant::NONE, 'portal');
$ok('"nenhum destes" também recomenda a sugestão de melhoria', !\GlpiPlugin\Ajuda\Innovation::enabled() || in_array('idea', array_column($c4q['actions'], 'kind'), true));
$ok('"nenhum destes" pede outras palavras e oferece o chamado', str_contains($c4q['text'], 'outras palavras') && in_array('ticket', array_column($c4q['actions'], 'kind'), true));
$c5q = Assistant::ask(0, "$tag zorbavpn", 'portal');
$c6q = Assistant::ask((int) $c5q['conversation'], "$tag zorbavpn", 'portal');
$ok('não pergunta duas vezes seguidas', !str_starts_with($c6q['text'], 'Encontrei mais de um caso'));
$tkPick = Assistant::ask(0, "abrir chamado $tag vpn não conecta", 'portal');
$ok('no pedido de chamado, cada artigo vira atalho para o passo a passo', in_array(Assistant::PICK . "$tag Não consigo conectar na VPN", array_column($tkPick['chips'], 'ask'), true));
$tkConvs = array_merge($tkConvs, [$gConv, $g4Conv, $cConv, (int) $c5q['conversation'], (int) $tkPick['conversation']]);

// ---------------------------------------------------------------- telas
$render = function (string $file, array $get = []) use ($root): array {
    $_GET = $get;
    ob_start();
    $err = null;
    try { include $root . '/plugins/ajuda/front/' . $file; } catch (Throwable $e) { $err = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); }
    return [ob_get_clean(), $err];
};
$pages = [
    'home.php' => [[], 'Todos os sistemas'], 'treinar.php' => [[], 'Testar uma pergunta'], 'portal.php' => [[], 'Navegue por assunto'], 'portal.php?cat' => [['cat' => $c1], "$tag VPN"], 'portal.php?q' => [['q' => 'vpn não conecta'], 'resultado'],
    'artigo.php' => [['id' => $a1], 'Isso resolveu'], 'assistente.php' => [[], 'Dicas para uma boa resposta'], 'abrir.php' => [['cat' => $c1b], 'data-aj-live-title'], 'artigo.php?ill' => [['id' => $a1], 'aj-ill aj-ill-lg'], 'editar.php?ill' => [['id' => $a1], 'data-aj-ill-pick'],
    'abrir.php?conv' => [['conv' => $conv], 'minha vpn'], 'abrir.php?tk' => [['conv' => $tkConv], "$tag minha vpn não conecta de casa"], 'base.php' => [[], 'Tabela'], 'base.php?filtro' => [['q' => 'vpn', 'status' => 'published'], "$tag"],
    'editar.php' => [['id' => $a1], 'Passo a passo'], 'editar.php?novo' => [['modelo' => 0], 'Boas práticas'], 'editar.php?pick' => [[], 'escolha o modelo'], 'modelos.php' => [[], 'Novo modelo'], 'categorias.php' => [[], "$tag Rede"], 'categorias.php?id' => [['id' => $c1], 'Prévia no portal'],
    'painel.php' => [[], 'Ideias enviadas'], 'config.php' => [[], 'Sistemas do portal'], 'expressoes.php' => [[], 'Expressões prontas'], 'painel.php?xp' => [[], 'Experiência dos usuários'], 'sistemas.php' => [[], 'Salvar palavras-chave'], 'ideias.php' => [[], 'O que o formulário pergunta'], 'transferir.php' => [[], 'Baixar pacote'], 'inovacao.php' => [[], 'O que acontece depois'], 'inovacao.php?conv' => [['conv' => $ai1['conversation']], 'Trouxemos o que você contou'],
];
foreach ($pages as $key => [$get, $needle]) {
    $file = explode('?', $key)[0];
    [$html, $err] = $render($file, $get);
    if ($needle === 'Tabela') {
        $needle = 'aj-table-main';
    }
    $bad = $err || preg_match('/(Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Stack trace)/', $html) || stripos($html, $needle) === false;
    $ok("tela $key" . ($err ? " — $err" : (stripos($html, $needle) === false ? " — falta \"$needle\"" : '')), !$bad);
}
ob_start();
$ticketTab = (new \GlpiPlugin\Ajuda\TicketTab())->getTabNameForItem($t);
\GlpiPlugin\Ajuda\TicketTab::displayTabContentForItem($t);
$tab = ob_get_clean();
$ok('aba "Central de Ajuda" no chamado sugere o artigo', $ticketTab !== '' && str_contains($tab, "$tag Não consigo conectar"));

// ---------------------------------------------------------------- limpeza
$DB->delete('glpi_plugin_vmo_outbox', ['itemtype' => 'Intake', 'items_id' => [$ikI, $ikI2]]);
$DB->delete('glpi_plugin_vmo_audit_events', ['itemtype' => 'Intake', 'items_id' => [$ikI, $ikI2]]);
$DB->delete('glpi_plugin_vmo_intakes', ['id' => [$ikI, $ikI2]]);
if ($DB->tableExists('glpi_plugin_escalations_notices')) {
    $DB->delete('glpi_plugin_escalations_notices', ['plugin_key' => 'vmo', 'OR' => [['ref_key' => ['LIKE', 'intake:' . $ikI . '%']], ['ref_key' => ['LIKE', 'intake:' . $ikI2 . '%']]]]);
}
$DB->delete(Db::t('events'), ['type' => 'innovation', 'query' => ['LIKE', "%$tag%"]]);
foreach ([$tid, $tid2, $tid3] as $x) {
    (new Ticket())->delete(['id' => $x], true);
}
foreach ([$a1, $a2, $a3, $draft, $a4, $a5, $a6] as $x) {
    Article::delete($x);
}
$DB->delete(Db::t('messages'), ['conversations_id' => $tkConvs]);
$DB->delete(Db::t('conversations'), ['id' => $tkConvs]);
$DB->delete(Db::t('events'), ['conversations_id' => $tkConvs]);
$DB->delete(Db::t('messages'), ['conversations_id' => [$conv, (int) $ai1['conversation']]]);
$DB->delete(Db::t('conversations'), ['id' => [$conv, (int) $ai1['conversation']]]);
$DB->delete(Db::t('events'), ['conversations_id' => (int) $ai1['conversation']]);
$DB->delete(Db::t('events'), ['OR' => [['tickets_id' => [$tid, $tid2, $tid3]], ['articles_id' => [$a1, $a2, $a3]], ['conversations_id' => $conv], ['query' => 'xyzzy quokka']]]);
$DB->delete(Db::t('categories'), ['id' => [$c1b, $c1, $c2]]);
Category::reset();
(new ITILCategory())->delete(['id' => $itil1], true);
(new ITILCategory())->delete(['id' => $itil2], true);
Classifier::train();

// ---------------------------------------------------------------- aviso "precisa de ajuda?" (1 min após o login)
Nudge::reset();
$ok('aviso: sem login de verdade não aparece', Nudge::check() === ['show' => false]);
Nudge::reset(time());
$r = Nudge::check();
$ok('aviso: antes de 1 min só diz quanto falta', $r['show'] === false && ($r['wait'] ?? 0) > 50);
Nudge::reset(time() - 61);
$ok('aviso: depois de 1 min sem mexer na área, aparece', Nudge::check()['show'] === true);
$ok('aviso: aparece uma vez só', Nudge::check() === ['show' => false]);
Nudge::reset(time() - 61);
$ok('aviso: abrir a troca de área cancela', Nudge::check(true) === ['show' => false] && Nudge::check() === ['show' => false]);
Nudge::reset(time() - 30);
Nudge::check();
$_SESSION['glpiactive_entity_recursive'] = (int) !($_SESSION['glpiactive_entity_recursive'] ?? 0);
$ok('aviso: trocar de entidade cancela', Nudge::check() === ['show' => false]);
$_SESSION['glpiactive_entity_recursive'] = (int) !$_SESSION['glpiactive_entity_recursive'];
Nudge::reset();
$ok('ilustrações de navegação existem', isset(Illustration::options()['areas'], Illustration::options()['find_menu']));


// ---------------------------------------------------------------- saudação: navegação no GLPI primeiro, compacta
$gr = Assistant::greeting();
$ok('saudação começa pelo grupo "Navegar no GLPI" com troca de área e telas', ($gr['groups'][0]['title'] ?? '') === 'Navegar no GLPI'
    && in_array('Trocar de área', array_column($gr['groups'][0]['chips'], 'label'), true)
    && in_array('Onde ficam as telas', array_column($gr['groups'][0]['chips'], 'label'), true));
$ok('saudação curta (cabe na primeira tela)', mb_strlen($gr['text']) < 160 && count($gr['chips']) <= 10);

$conv0 = Assistant::ask(0, 'Como trocar de área (entidade) no GLPI', 'portal');
$ok('pergunta igual ao título de um artigo vai direto a ele (sem "qual destes?")', !str_starts_with((string) $conv0['text'], 'Encontrei mais de um caso parecido')
    && str_contains((string) $conv0['text'], 'Como trocar de área'));


// ---------------------------------------------------------------- solicitações: formulários do catálogo do GLPI
if (GlpiPlugin\Ajuda\Forms::enabled()) {
    $ftag = 'Teste AJ ' . random_int(1000, 9999);
    $fid = (int) (new Glpi\Form\Form())->add(['name' => "$ftag Passagem zorbatrip", 'description' => 'Peça passagem zorbatrip para viagem a trabalho.',
        'entities_id' => 0, 'is_recursive' => 1, 'is_active' => 1]);
    $DB->update('glpi_forms_accesscontrols_formaccesscontrols', ['is_active' => 1, 'config' => json_encode(['user_ids' => ['all'], 'group_ids' => [], 'profile_ids' => []])],
        ['forms_forms_id' => $fid, 'strategy' => 'Glpi\\Form\\AccessControl\\ControlType\\AllowList']);
    GlpiPlugin\Ajuda\Forms::reset();
    $av = GlpiPlugin\Ajuda\Forms::available();
    $ok('solicitações: formulário ativo e liberado aparece na lista (pelo catálogo do GLPI)', isset($av[$fid]) && str_ends_with($av[$fid]['url'], '/Form/Render/' . $fid));
    $fs = GlpiPlugin\Ajuda\Forms::search('preciso de uma passagem zorbatrip');
    $ok('solicitações: busca acha o formulário pelo nome', ($fs[0]['id'] ?? 0) === $fid && !empty($fs[0]['by_name']));
    $fa = Assistant::ask(0, 'preciso de uma passagem zorbatrip para amanhã', 'portal');
    $ok('assistente oferece "Abrir formulário" do catálogo', str_contains((string) $fa['text'], 'formulário') && in_array('Abrir formulário: ' . "$ftag Passagem zorbatrip", array_column($fa['actions'], 'label'), true));
    $fq = Assistant::ask(0, 'Quais solicitações posso fazer?', 'portal');
    $ok('"quais solicitações posso fazer?" lista os formulários', in_array('Ver todas as solicitações', array_column($fq['actions'], 'label'), true));
    // regras dos formulários: rascunho do GLPI, orientação por campo, edição manual preservada, exportar/importar
    $sec = $DB->request(['FROM' => 'glpi_forms_sections', 'WHERE' => ['forms_forms_id' => $fid], 'LIMIT' => 1])->current();
    $qCpf = (int) (new Glpi\Form\Question())->add(['forms_sections_id' => (int) $sec['id'], 'name' => 'CPF', 'type' => Glpi\Form\QuestionType\QuestionTypeShortText::class, 'is_mandatory' => 1, 'vertical_rank' => 0]);
    GlpiPlugin\Ajuda\FormRules::draft($fid);
    $fg = GlpiPlugin\Ajuda\FormRules::forForm($fid);
    $ok('regras dos formulários: rascunho orienta o campo pelo tipo, nome e obrigatoriedade', str_contains($fg['fields'][$qCpf]['guide'] ?? '', '11 números') && str_contains($fg['fields'][$qCpf]['rule'] ?? '', 'Obrigatório'));
    $ok('regras dos formulários: o assistente acha o campo pela pergunta', (GlpiPlugin\Ajuda\FormRules::matchField($fid, 'o que eu coloco no cpf?')['id'] ?? 0) === $qCpf);
    $fa2 = Assistant::ask(0, 'o que eu coloco no cpf?', 'form', $fid);
    $ok('regras dos formulários: no formulário, o chat responde com a orientação do campo', str_contains((string) $fa2['text'], 'Campo "CPF"'));
    $secKey = GlpiPlugin\Ajuda\FormRules::key((string) $sec['name']) . '|cpf|1';
    GlpiPlugin\Ajuda\FormRules::save($fid, ['rules' => [$secKey => ['guide' => 'Texto da área de negócio', 'rule' => 'Só para colaboradores', 'example' => '000.000.000-00']]]);
    GlpiPlugin\Ajuda\FormRules::draft($fid);
    $ok('regras dos formulários: novo rascunho não apaga o que foi editado à mão', (GlpiPlugin\Ajuda\FormRules::forForm($fid)['fields'][$qCpf]['guide'] ?? '') === 'Texto da área de negócio');
    $json = GlpiPlugin\Ajuda\FormRules::export();
    Db::delete('formrules', ['form_key' => GlpiPlugin\Ajuda\FormRules::key("$ftag Passagem zorbatrip")]);
    $ok('regras dos formulários: sem regras, o campo fica sem orientação', !isset(GlpiPlugin\Ajuda\FormRules::forForm($fid)['fields'][$qCpf]));
    GlpiPlugin\Ajuda\FormRules::import($json);
    $ok('regras dos formulários: importar o arquivo exportado devolve as regras (pelo nome, vale em outro ambiente)', (GlpiPlugin\Ajuda\FormRules::forForm($fid)['fields'][$qCpf]['rule'] ?? '') === 'Só para colaboradores');
    Db::delete('formrules', ['form_key' => GlpiPlugin\Ajuda\FormRules::key("$ftag Passagem zorbatrip")]);

    // configuração no Portal: formulário novo aparece na lista como "Novo"; ícone, cor, modelo e destaque valem no cartão
    $adm = GlpiPlugin\Ajuda\Forms::adminList();
    $ok('formulários no Portal: formulário novo do GLPI aparece na configuração como "Novo"', !empty($adm[$fid]['is_new']));
    GlpiPlugin\Ajuda\Forms::saveConfig($fid, ['is_visible' => 1, 'is_featured' => 1, 'model' => 'destaque', 'icon' => 'ti-plane', 'color' => '#123456', 'keywords' => 'zorbavoo, zorbaporto', 'rank' => 5]);
    $av = GlpiPlugin\Ajuda\Forms::available();
    $card = GlpiPlugin\Ajuda\Forms::card($av[$fid]);
    $ok('formulários no Portal: ícone, cor e modelo configurados aparecem no cartão', str_contains($card, 'm-destaque') && str_contains($card, 'ti-plane') && str_contains($card, '#123456'));
    $ok('formulários no Portal: destaque vem primeiro em "Mais pedidos"', (GlpiPlugin\Ajuda\Forms::top(1)[0]['id'] ?? 0) === $fid);
    $ok('formulários no Portal: palavras extras ajudam o assistente', (GlpiPlugin\Ajuda\Forms::search('qual o zorbaporto do zorbavoo')[0]['id'] ?? 0) === $fid);
    GlpiPlugin\Ajuda\Forms::saveConfig($fid, ['is_visible' => 0, 'model' => 'card']);
    $ok('formulários no Portal: oculto não aparece no Portal nem no assistente', !isset(GlpiPlugin\Ajuda\Forms::available()[$fid]));
    Db::delete('forms', ['forms_forms_id' => $fid]);
    GlpiPlugin\Ajuda\Forms::reset();
    Settings::set(['forms_auto' => '0']);
    GlpiPlugin\Ajuda\Forms::reset();
    $ok('formulários no Portal: com "esperar configuração", formulário novo não aparece', !isset(GlpiPlugin\Ajuda\Forms::available()[$fid]));
    Settings::set(['forms_auto' => '1']);
    GlpiPlugin\Ajuda\Forms::reset();
    $DB->update('glpi_forms_forms', ['is_active' => 0], ['id' => $fid]);
    GlpiPlugin\Ajuda\Forms::reset();
    $ok('solicitações: formulário inativo some', !isset(GlpiPlugin\Ajuda\Forms::available()[$fid]));
    (new Glpi\Form\Form())->delete(['id' => $fid], true);
    GlpiPlugin\Ajuda\Forms::reset();
}

$ok('solicitações: categorias em caixa alta ficam legíveis e siglas continuam siglas', GlpiPlugin\Ajuda\Forms::pretty('REQUISIÇÃO DE TRANSPORTE') === 'Requisição de Transporte'
    && GlpiPlugin\Ajuda\Forms::area('PMO > LANÇAMENTO DE HORAS EXTRAS DE PROJETO') === ['PMO', 'Lançamento de Horas Extras de Projeto']);


// ---------------------------------------------------------------- primeiro nome do usuário logado
$utag = 'teste.aj' . random_int(1000, 9999);
$uidA = (int) (new User())->add(['name' => "$utag.sobrenome", 'firstname' => 'mariana luiza', 'realname' => 'Souza']);
$uidB = (int) (new User())->add(['name' => "joaquim.$utag", 'realname' => 'Pereira']);
$ok('primeiro nome: usa o "Primeiro nome" do cadastro (só a 1ª palavra, com maiúscula)', GlpiPlugin\Ajuda\Ui::firstName($uidA) === 'Mariana');
$ok('primeiro nome: sem primeiro nome, usa a 1ª parte do login (não o sobrenome)', GlpiPlugin\Ajuda\Ui::firstName($uidB) === 'Joaquim');
$ok('saudação do assistente chama pelo primeiro nome do usuário logado', str_starts_with(Assistant::greeting()['text'], 'Olá, ' . GlpiPlugin\Ajuda\Ui::firstName() . '!'));
(new User())->delete(['id' => $uidA], true);
(new User())->delete(['id' => $uidB], true);


// ---------------------------------------------------------------- leitura do ambiente
$env = GlpiPlugin\Ajuda\Environment::read();
$ok('leitura do ambiente: lê entidades, catálogo ITIL, formulários, perfis, usuários e base do GLPI',
    $env['entities'] > 0 && $env['itil'] >= 0 && isset($env['forms'], $env['profiles'], $env['users'], $env['kb']) && $env['users'] > 0);
GlpiPlugin\Ajuda\Environment::profileDefaults();   // registra os perfis atuais
$ptag = 'Teste AJ perfil ' . random_int(1000, 9999);
$pid = (int) (new Profile())->add(['name' => $ptag, 'interface' => 'central']);
$DB->update(ProfileRight::getTable(), ['rights' => 0], ['profiles_id' => $pid, 'name' => GlpiPlugin\Ajuda\Access::$rightname]);
$changed = GlpiPlugin\Ajuda\Environment::profileDefaults();
$pr = (int) (ProfileRight::getProfileRights($pid, [GlpiPlugin\Ajuda\Access::$rightname])[GlpiPlugin\Ajuda\Access::$rightname] ?? 0);
$ok('leitura do ambiente: perfil criado depois da instalação ganha acesso de leitura', in_array($ptag, $changed, true) && ($pr & READ));
$DB->update(ProfileRight::getTable(), ['rights' => 0], ['profiles_id' => $pid, 'name' => GlpiPlugin\Ajuda\Access::$rightname]);
GlpiPlugin\Ajuda\Environment::profileDefaults();
$pr2 = (int) (ProfileRight::getProfileRights($pid, [GlpiPlugin\Ajuda\Access::$rightname])[GlpiPlugin\Ajuda\Access::$rightname] ?? 0);
$ok('leitura do ambiente: perfil já visto não é mexido (respeita o que o administrador tirou)', $pr2 === 0);
(new Profile())->delete(['id' => $pid], true);
$a1 = GlpiPlugin\Ajuda\Environment::apply(false);
$a2 = GlpiPlugin\Ajuda\Environment::apply(false);
$ok('leitura do ambiente: rodar de novo não duplica nada', $a2['rules'] === 0 && !$a2['profiles'] && !$a2['errors']);

// ---------------------------------------------------------------- status de chamados pelo assistente
$ok('status: entende número ("status do chamado 1097", "#52052", "ticket 77")', (TicketStatus::detect('qual o status do chamado 1097?')['id'] ?? 0) === 1097
    && (TicketStatus::detect('#52052')['id'] ?? 0) === 52052 && (TicketStatus::detect('andamento do ticket nº 77')['id'] ?? 0) === 77);
$ok('status: entende listas (abertos, pendentes, SLA vencido, meus) e não confunde com abrir chamado',
    (TicketStatus::detect('chamados pendentes')['filter'] ?? '') === 'pending' && (TicketStatus::detect('quais chamados estão com SLA vencido?')['filter'] ?? '') === 'late'
    && !empty(TicketStatus::detect('meus chamados abertos')['mine']) && TicketStatus::detect('quero abrir um chamado') === null && TicketStatus::detect('como trocar de área') === null);
$etag = 'Zorbacliente ' . random_int(1000, 9999);
$eid = (int) (new Entity())->add(['name' => $etag, 'entities_id' => 0]);
$_SESSION['glpiactiveentities'][] = $eid;
$_SESSION['glpiactiveentities_string'] = ($_SESSION['glpiactiveentities_string'] ?? '') . ",'$eid'";
$tk = new Ticket();
$tid1 = (int) $tk->add(['name' => 'Teste AJ impressora zorba', 'content' => 'teste', 'entities_id' => $eid, '_users_id_assign' => Session::getLoginUserID(), 'status' => CommonITILObject::ASSIGNED]);
$DB->update('glpi_tickets', ['time_to_resolve' => date('Y-m-d H:i:s', time() - 7200), 'status' => CommonITILObject::ASSIGNED], ['id' => $tid1]);
$tid2 = (int) $tk->add(['name' => 'Teste AJ acesso zorba', 'content' => 'teste', 'entities_id' => $eid]);
$DB->update('glpi_tickets', ['status' => CommonITILObject::WAITING, 'time_to_resolve' => date('Y-m-d H:i:s', time() + 86400)], ['id' => $tid2]);
(new ITILFollowup())->add(['itemtype' => 'Ticket', 'items_id' => $tid1, 'content' => 'Fui até o local e troquei o toner.']);
$one = TicketStatus::one($tid1);
$me = getUserName((int) Session::getLoginUserID());
$ok('status por número: status, área, atribuído, última ação (quem e quando) e SLA vencido', $one && $one['sla_late'] && str_contains($one['entity'], $etag)
    && ($one['last']['kind'] ?? '') === 'acompanhamento' && ($one['last']['user'] ?? '') === $me && in_array($me, $one['assigned'], true));
$res = Assistant::ask(0, "status do chamado $tid1", 'portal');
$ok('status no chat: responde com o status, a última atualização, quem atuou e o link do chamado', str_contains($res['text'], "Chamado #$tid1") && str_contains($res['text'], 'SLA VENCIDO')
    && str_contains($res['text'], 'Última ação: acompanhamento de') && str_contains($res['text'], 'última atualização em') && str_contains($res['actions'][0]['url'] ?? '', (string) $tid1));
$res = Assistant::ask(0, "chamados abertos da $etag", 'portal');
$ok('status por cliente: conta abertos, pendentes e SLA vencido só daquela área', str_contains($res['text'], "Chamados de") && str_contains($res['text'], '2 em aberto · 1 pendentes · 1 com SLA vencido')
    && str_contains($res['text'], "#$tid1") && str_contains($res['text'], "#$tid2"));
$res = Assistant::ask(0, "chamados com SLA vencido da $etag", 'portal');
$ok('status por cliente: filtro de SLA vencido lista só os vencidos', str_contains($res['text'], "#$tid1") && !str_contains($res['text'], "#$tid2"));
$res = Assistant::ask(0, 'status do chamado 99999999', 'portal');
$ok('status: chamado que não existe ou que a pessoa não pode ver não vaza nada', str_contains($res['text'], 'Não encontrei o chamado #99999999'));
$keep = Settings::get('assist_plugins');
Settings::set(['assist_plugins' => '']);
$res = Assistant::ask(0, "status do chamado $tid1", 'portal');
$ok('configuração: com Chamados desligado em "O assistente conversa com", ele não consulta chamados', !str_contains($res['text'], "Chamado #$tid1:"));
Settings::set(['assist_plugins' => $keep]);
$opts = GlpiPlugin\Ajuda\Integrations::options();
$ok('configuração: Chamados aparece ligável e os demais sistemas do Portal como "em breve" ou "leitura automática"', !empty($opts['chamados']['ready'])
    && (count(array_filter($opts, fn ($o) => !$o['ready'])) > 0 || count(array_filter($opts, fn ($o) => !empty($o['auto']))) > 0 || count(GlpiPlugin\Ajuda\Apps::catalog()) <= 1));
$c0 = Assistant::ask(0, "chamados abertos da $etag", 'portal');
$r2 = Assistant::ask((int) $c0['conversation'], 'zorbaqwe xptoleque', 'portal');
$ok('assunto novo e curto não herda a pergunta anterior (só quando o assistente perguntou algo)', !str_contains($r2['text'], 'Chamados de') && !str_starts_with($r2['text'], 'Você faz isso em'));
$tk->delete(['id' => $tid1], true);
$tk->delete(['id' => $tid2], true);
(new Entity())->delete(['id' => $eid], true);

// ---------------------------------------------------------------- expressões do assistente
$keepMoods = Settings::get('moods');
$mid = GlpiPlugin\Ajuda\Moods::saveCustom(['emoji' => '🎉', 'name' => 'Teste AJ comemorar', 'face' => 'smile', 'move' => 'jump', 'when' => 'words', 'words' => 'Obrigado, Valeu', 'secs' => '2,5', 'on' => 1]);
$cli = GlpiPlugin\Ajuda\Moods::forClient();
$mine = array_values(array_filter($cli['custom'], fn ($c) => $c['id'] === $mid))[0] ?? null;
$ok('expressões: nova expressão por emoji chega ao mascote com as palavras normalizadas', $mine && $mine['emoji'] === '🎉' && $mine['words'] === ['obrigado', 'valeu'] && $mine['secs'] === 2.5);
GlpiPlugin\Ajuda\Moods::saveBuiltin(['b_smile' => 1, 'b_scared' => 1, 'b_sleep' => 1, 'smile_min' => 30, 'smile_max' => 10, 'sleep_after' => 90, 'doze_after' => 4]);
$cli = GlpiPlugin\Ajuda\Moods::forClient();
$ok('expressões: prontas liga/desliga e tempos (com sono desligado, sorriso de 30 a 30 s, sono em 90 s)', $cli['builtin']['sleepy'] === 0 && $cli['builtin']['smile'] === 1 && $cli['smile'] === [30, 30] && $cli['sleep'] === 90);
$threw = $throws(fn () => GlpiPlugin\Ajuda\Moods::saveCustom(['emoji' => '', 'name' => 'x']));
$ok('expressões: sem emoji não salva', $threw !== null);
GlpiPlugin\Ajuda\Moods::delete($mid);
$ok('expressões: excluir tira do mascote', !GlpiPlugin\Ajuda\Moods::custom($mid));
Settings::set(['moods' => $keepMoods]);
$th = Assistant::ask(0, 'Obrigado, resolveu!', 'portal');
$ok('agradecimento: "Obrigado, resolveu!" responde "De nada" e não vira chamado nem busca', str_starts_with($th['text'], 'De nada, ') && !$th['actions']);
$th2 = Assistant::ask(0, 'obrigado mas a impressora continua sem imprimir', 'portal');
$ok('agradecimento: frase com problema continua sendo tratada como pergunta', !str_starts_with($th2['text'], 'De nada'));

// ---------------------------------------------------------------- configuração em abas
$menu = GlpiPlugin\Ajuda\Menu::content();
$nav = GlpiPlugin\Ajuda\Menu::configNav('assuntos');
$ok('configuração: assuntos, formulários, regras, expressões e leitura do ambiente saíram do menu e viraram abas da Configuração',
    isset($menu['config']) && !array_intersect(['categorias', 'formularios', 'regras', 'expressoes', 'ambiente', 'treinar'], array_keys($menu))
    && str_contains($nav, 'categorias.php') && str_contains($nav, 'expressoes.php') && str_contains($nav, 'ambiente.php') && str_contains($nav, 'treinar.php') && str_contains($nav, 'ideias.php') && substr_count($nav, "class='aj-cfgnav-i on'") === 1);

// ---------------------------------------------------------------- ideias de melhoria configuráveis
$keepIc = Settings::get('innovation_cfg');
$keepOn = Settings::get('innovation_on');
GlpiPlugin\Ajuda\Innovation::saveCfg(['innovation_on' => 1, 'who' => 'all', 'offer_none' => 0, 'banner_title' => 'Teste AJ zorbaideia', 'gains' => "Ganho zorba A\nGanho zorba B", 'horizons' => "Já\nDepois", 'after' => "um\ndois", 'show_area' => 1]);
$okCfg = GlpiPlugin\Ajuda\Innovation::cfg();
$ok('ideias: textos, ganhos e prazos vêm da configuração', $okCfg['banner_title'] === 'Teste AJ zorbaideia' && array_values(GlpiPlugin\Ajuda\Innovation::gains()) === ['Ganho zorba A', 'Ganho zorba B']
    && array_values(GlpiPlugin\Ajuda\Innovation::horizons()) === ['Já', 'Depois'] && !$okCfg['show_benefit']);
$ok('ideias: sem a oferta ligada, o assistente não oferece a sugestão quando não acha nada', !GlpiPlugin\Ajuda\Innovation::offerOnNone());
$ok('ideias: "só os perfis escolhidos" sem perfil não salva', $throws(fn () => GlpiPlugin\Ajuda\Innovation::saveCfg(['who' => 'profiles'])) !== null);
GlpiPlugin\Ajuda\Innovation::saveCfg(['innovation_on' => 1, 'who' => 'profiles', 'profiles' => [999999]]);
$ok('ideias: perfil fora da lista não vê a ideia de melhoria', !GlpiPlugin\Ajuda\Innovation::enabled() || !GlpiPlugin\Ajuda\Innovation::vmoActive());
Settings::set(['innovation_cfg' => $keepIc, 'innovation_on' => $keepOn]);

// ---------------------------------------------------------------- experiência dos usuários
$xr = Assistant::ask(0, 'zorbaqwe xptoleque blorbo plimbo senha', 'portal');
$xc = (int) $xr['conversation'];
Experience::finish($xc);
$x1 = Db::row('conversations', $xc);
$ok('experiência: conversa que não achou nada fica com nota baixa e o motivo', $x1['xp_score'] !== null && (int) $x1['xp_score'] < 60 && str_contains((string) $x1['xp_reasons'], 'não encontrou'));
Assistant::ask($xc, 'obrigado, resolveu!', 'portal');
$x2 = Db::row('conversations', $xc);
$ok('experiência: "obrigado, resolveu!" encerra a interação e a nota sobe', $x2['status'] === 'resolved' && (int) $x2['xp_score'] > (int) $x1['xp_score'] && $x2['xp_at'] !== null);
$ok('experiência: pergunta de navegação básica é reconhecida', Experience::isNavigation('como troco de área no glpi?') && Experience::isNavigation('onde fica o menu de chamados') && !Experience::isNavigation('impressora não imprime'));
$xf = ['from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d'), 'cat' => 0];
$xu = Experience::users($xf);
$me = $xu[(int) Session::getLoginUserID()] ?? null;
$ok('experiência: o painel lista a pessoa com nível, nota média e principais dúvidas', $me && in_array($me['level'][0], ['Iniciante', 'Em adaptação', 'Autônomo', 'Avançado'], true) && $me['avg'] !== null && $me['doubts']);
$ok('experiência: principais dúvidas do período agrupam a mesma pergunta', (bool) array_filter(Experience::doubts($xf, 5000), fn ($d) => str_contains($d['text'], 'zorbaqwe')));
$DB->delete(Db::t('messages'), ['conversations_id' => $xc]);
$DB->delete(Db::t('events'), ['conversations_id' => $xc]);
$DB->delete(Db::t('conversations'), ['id' => $xc]);

// ---------------------------------------------------------------- levar para outro ambiente (pacote)
$ptag = 'Teste AJ pacote ' . random_int(1000, 9999);
$pitil = (int) (new ITILCategory())->add(['name' => $ptag, 'entities_id' => 0, 'is_recursive' => 1]);
$pc = Category::save(0, ['name' => $ptag, 'icon' => 'ti-wifi', 'color' => '#0ea5e9', 'itilcategories_id' => $pitil, 'keywords' => 'zorbapacote', 'is_active' => 1]);
$pcs = Category::save(0, ['name' => "$ptag sub", 'parent_id' => $pc, 'is_active' => 1]);
$pa = Article::save(0, ['title' => "$ptag artigo", 'categories_id' => $pcs, 'summary' => 'resumo', 'intro' => 'intro'], [['title' => 'Passo um', 'body' => 'faça isso'], ['title' => 'Passo dois', 'body' => 'e isso']], 'publish');
$pjson = GlpiPlugin\Ajuda\Package::export(['assuntos', 'artigos', 'expressoes', 'ajustes']);
$pk = json_decode($pjson, true);
$ok('pacote: exporta assuntos pelo caminho e artigos com passos (casando pelo nome)', (bool) array_filter($pk['data']['assuntos'], fn ($c) => $c['path'] === "$ptag > $ptag sub")
    && (bool) array_filter($pk['data']['artigos'], fn ($a) => $a['title'] === "$ptag artigo" && count($a['steps']) === 2 && $a['category'] === "$ptag > $ptag sub") && !isset($pk['data']['ajustes']['ai_key']));
$r1 = GlpiPlugin\Ajuda\Package::import($pjson, ['assuntos', 'artigos'], false);
$ok('pacote: importar no mesmo GLPI não duplica nada (só mantém)', $r1['assuntos']['criados'] === 0 && $r1['artigos']['criados'] === 0 && $r1['artigos']['mantidos'] > 0);
Article::delete($pa);
$DB->delete(Db::t('articles'), ['title' => "$ptag artigo"]);
Category::delete($pcs);
Category::delete($pc);
Category::reset();
$r2 = GlpiPlugin\Ajuda\Package::import($pjson, ['assuntos', 'artigos'], false);
Category::reset();
$nc = Db::rows('categories', ['name' => $ptag])[0] ?? null;
$na = Db::rows('articles', ['title' => "$ptag artigo"])[0] ?? null;
$ok('pacote: em outro GLPI recria assunto (com a categoria de chamado pelo nome), subassunto e artigo publicado com os passos',
    $nc && (int) $nc['itilcategories_id'] === $pitil && $na && $na['status'] === 'published' && count(Db::rows('steps', ['articles_id' => (int) $na['id']])) === 2 && $r2['artigos']['criados'] === 1);
$ok('pacote: arquivo que não é pacote é recusado', $throws(fn () => GlpiPlugin\Ajuda\Package::import('{"type":"outro"}', ['assuntos'], false)) !== null);
if ($na) {
    $DB->delete(Db::t('steps'), ['articles_id' => (int) $na['id']]);
    $DB->delete(Db::t('articles'), ['id' => (int) $na['id']]);
}
foreach (Db::rows('categories', ['name' => ['LIKE', "$ptag%"]]) as $c) {
    $DB->delete(Db::t('categories'), ['id' => (int) $c['id']]);
}
Category::reset();
(new ITILCategory())->delete(['id' => $pitil], true);

$longC = Category::save(0, ['name' => 'Teste AJ termo longo', 'is_active' => 1]);
$longA = Article::save(0, ['title' => 'Teste AJ termo longo zorba', 'categories_id' => $longC, 'intro' => str_repeat('a', 45) . 'xyz ' . str_repeat('a', 45) . 'wvu'], [], 'draft');
$ok('busca: dois termos longos iguais nas 40 primeiras letras não quebram o índice', countElementsInTable(Db::t('terms'), ['articles_id' => $longA]) > 0);
Article::delete($longA);
Category::delete($longC);

// ---------------------------------------------------------------- modelos de artigo (perfil, tema e layout)
GlpiPlugin\Ajuda\Template::seed();
$ok('modelos: a instalação traz os modelos iniciais (passo a passo, problema e solução, comunicado, perguntas e respostas)', count(GlpiPlugin\Ajuda\Template::all()) >= 4);
$mc = Category::save(0, ['name' => 'Teste AJ modelo assunto', 'is_active' => 1]);
$mcs = Category::save(0, ['name' => 'Teste AJ modelo sub', 'parent_id' => $mc, 'is_active' => 1]);
$selfProfile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
$otherProfile = (int) ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['NOT' => ['id' => $selfProfile]], 'LIMIT' => 1])->current()['id'] ?? 0);
$mt = GlpiPlugin\Ajuda\Template::save(0, ['name' => 'Teste AJ modelo', 'icon' => 'ti-wifi', 'color' => '#ef4444', 'layout' => 'problema', 'audience' => 'tech', 'profiles' => [$otherProfile],
    'cover_kind' => 'scene', 'scene' => '', 'intro' => 'Aparece o erro X', 'steps' => "Confirme\nCorrija", 'outro' => 'Causa: Y', 'categories' => [$mc], 'is_active' => 1]);
$sugT = GlpiPlugin\Ajuda\Template::forCategory($mcs);
$ok('modelos: o assunto (ou o de cima) sugere o modelo no Novo artigo', $sugT && (int) $sugT['id'] === $mt);
$defT = GlpiPlugin\Ajuda\Template::defaults(GlpiPlugin\Ajuda\Template::get($mt));
$ok('modelos: o artigo novo já vem com público, perfis, seções e texto do modelo', $defT['audience'] === 'tech' && $defT['profiles'] === (string) $otherProfile && count($defT['steps']) === 2 && $defT['intro'] === 'Aparece o erro X');
$ma = Article::save(0, ['title' => 'Teste AJ artigo com modelo', 'categories_id' => $mcs, 'intro' => 'x', 'outro' => 'Causa: y', 'template_id' => $mt, 'profiles' => [$otherProfile]], [['title' => 'Confirme', 'body' => 'a']], 'publish');
$maa = Article::get($ma);
$ok('modelos: o artigo guarda o modelo e os perfis', (int) $maa['template_id'] === $mt && $maa['profiles'] === (string) $otherProfile);
[$html] = $render('artigo.php', ['id' => $ma]);
$ok('modelos: a leitura segue o tema (cor e ícone) e os rótulos do layout', str_contains($html, 'themed layout-problema') && str_contains($html, '#ef4444') && str_contains($html, 'Como resolver') && str_contains($html, 'Causa e como evitar'));
// visibilidade: alguém só com leitura, num perfil fora da lista, não vê
$keepRight = $_SESSION['glpiactiveprofile'][Access::$rightname] ?? null;
$_SESSION['glpiactiveprofile'][Access::$rightname] = READ;
$hidden = !Access::canRead($maa) && !array_filter(Db::rows('articles', ['id' => $ma] + Article::visibleWhere()));
$maa2 = $maa;
$maa2['profiles'] = (string) $selfProfile;
$_SESSION['glpiactiveprofile'][Access::$rightname] = $keepRight;
$ok('perfis: artigo de outro perfil não aparece para quem só lê (nem na leitura, nem na busca)', $hidden);
$_SESSION['glpiactiveprofile'][Access::$rightname] = READ;
$shown = Access::canRead(['audience' => 'user'] + $maa2);
$_SESSION['glpiactiveprofile'][Access::$rightname] = $keepRight;
$ok('perfis: artigo do próprio perfil aparece', $shown);
$pkT = json_decode(GlpiPlugin\Ajuda\Package::export(['modelos', 'artigos']), true);
$ok('pacote: leva os modelos e o modelo/perfis de cada artigo pelo nome', (bool) array_filter($pkT['data']['modelos'], fn ($m) => $m['name'] === 'Teste AJ modelo' && $m['layout'] === 'problema')
    && (bool) array_filter($pkT['data']['artigos'], fn ($x) => $x['title'] === 'Teste AJ artigo com modelo' && $x['template'] === 'Teste AJ modelo'));
Article::delete($ma);
GlpiPlugin\Ajuda\Template::delete($mt);
Category::delete($mcs);
Category::delete($mc);
Category::reset();

// ---------------------------------------------------------------- provedores de IA (sem chamar a internet)
$keepAi = [];
foreach (['ai_provider', 'ai_endpoint', 'ai_deployment', 'ai_api_version', 'ai_key_openai', 'ai_key_azure', 'ai_model_custom', 'ai_key_custom'] as $k) {
    $keepAi[$k] = Settings::get($k);
}
$ok('IA: provedores cadastrados (Claude, ChatGPT, Gemini, Grok, Copilot/Azure OpenAI e compatível)', count(array_intersect(['anthropic', 'openai', 'gemini', 'grok', 'azure', 'custom'], array_keys(GlpiPlugin\Ajuda\Ai::PROVIDERS))) === 6);
Settings::set(['ai_provider' => 'openai']);
Settings::setAiKey('sk-teste-zorba', 'openai');
[$u1, $h1] = GlpiPlugin\Ajuda\Ai::openAiTarget('openai');
$ok('IA: ChatGPT usa a chave própria (criptografada) e o endereço da OpenAI', Settings::aiEnabled() && $u1 === 'https://api.openai.com/v1/chat/completions' && ($h1['Authorization'] ?? '') === 'Bearer sk-teste-zorba' && Settings::get('ai_key_openai') !== 'sk-teste-zorba');
[$u2] = GlpiPlugin\Ajuda\Ai::openAiTarget('gemini');
[$u3] = GlpiPlugin\Ajuda\Ai::openAiTarget('grok');
$ok('IA: Gemini e Grok usam os endereços compatíveis', str_contains($u2, 'generativelanguage.googleapis.com') && str_contains($u3, 'api.x.ai'));
Settings::set(['ai_provider' => 'azure', 'ai_endpoint' => 'https://zorba.openai.azure.com/', 'ai_deployment' => 'copilot-gpt', 'ai_api_version' => '2024-10-21']);
Settings::setAiKey('az-zorba', 'azure');
[$u4, $h4] = GlpiPlugin\Ajuda\Ai::openAiTarget('azure');
$ok('IA: Copilot (Azure OpenAI) monta recurso + implantação + versão e usa o cabeçalho api-key', $u4 === 'https://zorba.openai.azure.com/openai/deployments/copilot-gpt/chat/completions?api-version=2024-10-21' && ($h4['api-key'] ?? '') === 'az-zorba');
Settings::set(['ai_provider' => 'custom', 'ai_endpoint' => '', 'ai_model_custom' => '']);
$ok('IA: provedor compatível sem endereço e modelo não liga', !Settings::aiEnabled());
Settings::setAiKey('', 'openai');
Settings::setAiKey('', 'azure');
Settings::set($keepAi);

// ---------------------------------------------------------------- assunto fechado (ex.: telas do CRM)
global $PLUGIN_HOOKS;
$keepAssist = Settings::get('assist_plugins');
$hadHook = $PLUGIN_HOOKS['ajuda_assist']['zorbasubj'] ?? null;
$PLUGIN_HOOKS['ajuda_assist']['zorbasubj'] = fn () => [
    'key' => 'zorbasubj', 'subject' => 'zorbasubj', 'subject_name' => 'Zorba', 'name' => 'Zorba: teste de assunto', 'icon' => 'ti-flask', 'color' => '#10b981', 'desc' => 'teste',
    'answer' => fn (string $q, bool $strict = false): ?array => str_contains(Text::fold($q), 'zorbaresposta') ? ['Resposta do assunto Zorba.', [['kind' => 'app', 'label' => 'Ir', 'icon' => 'ti-flask', 'url' => '/x']], [['label' => 'Outra', 'icon' => 'ti-help', 'ask' => 'zorbaresposta 2']]] : null,
    'claims' => fn (string $q): bool => str_contains(Text::fold($q), 'zorbaresposta'),
    'snapshot' => fn (): ?array => ($GLOBALS['zorbaSnap'] ?? false) ? ['SNAP TEXTO do momento', [['kind' => 'app', 'label' => 'Ver', 'icon' => 'ti-eye', 'url' => '/snap']], []] : null,
    'pulse' => fn (): string => '3 coisas acontecendo',
    'examples' => fn (): array => [['title' => 'Dúvidas de teste', 'icon' => 'ti-flask', 'chips' => [['label' => 'Pergunta 1', 'icon' => 'ti-help', 'ask' => 'zorbaresposta um']]]],
];
GlpiPlugin\Ajuda\Integrations::setContext(['subject' => 'zorbasubj']);
$ok('assunto: desligado em Configuração, o assunto não vale (conversa geral) e o botão não aparece', GlpiPlugin\Ajuda\Integrations::subject() === '' && GlpiPlugin\Ajuda\Embed::assistant(['context' => ['subject' => 'zorbasubj']]) === '');
Settings::set(['assist_plugins' => $keepAssist . ',zorbasubj']);
$ok('assunto: ligado, o contexto vira assunto fechado e a lista de assuntos o traz', GlpiPlugin\Ajuda\Integrations::subject() === 'zorbasubj' && (GlpiPlugin\Ajuda\Integrations::subjects()['zorbasubj'] ?? '') === 'Zorba');
$opt = GlpiPlugin\Ajuda\Integrations::options();
$ok('assunto: a configuração mostra a integração com "assunto próprio"', ($opt['zorbasubj']['subject'] ?? '') === 'Zorba');
$emb = GlpiPlugin\Ajuda\Embed::assistant(['context' => ['subject' => 'zorbasubj', 'screen' => 'x']]);
$ok('assunto: o botão da tela traz o rótulo, o contexto e os dados do assunto', str_contains($emb, 'Dúvida sobre Zorba?') && str_contains($emb, "data-subject='zorbasubj'") && str_contains($emb, 'data-subject-name=') && str_contains($emb, 'data-ctx='));
$g = Assistant::greeting();
$ok('assunto: a saudação é só do assunto (sem "Navegar no GLPI") e traz os atalhos dele', str_contains($g['text'], 'só sobre Zorba') && ($g['groups'][0]['chips'][0]['ask'] ?? '') === 'zorbaresposta um' && ($g['subject']['key'] ?? '') === 'zorbasubj' && count($g['groups']) === 1);
$r = Assistant::ask(0, 'zorbaresposta como faço', 'widget');
$ok('assunto: pergunta do assunto é respondida pela integração, com ações e atalhos', $r['text'] === 'Resposta do assunto Zorba.' && ($r['actions'][0]['label'] ?? '') === 'Ir' && ($r['chips'][0]['label'] ?? '') === 'Outra' && !$r['sources']);
$r = Assistant::ask(0, 'status do chamado 1097', 'widget');
$ok('assunto: pergunta de chamado recebe aviso de outro assunto e não é respondida com dados de chamado', str_starts_with($r['text'], 'Aqui eu respondo só sobre Zorba. Chamados é outro assunto') && !str_contains($r['text'], 'Chamado #1097:') && !empty(array_filter($r['actions'], fn ($a) => str_contains($a['url'], 'assistente.php'))));
$r = Assistant::ask(0, 'meus chamados abertos e pendentes', 'widget');
$ok('assunto: "meus chamados" também não é respondido', str_starts_with($r['text'], 'Aqui eu respondo só sobre Zorba.'));
$any = Search::query('impressora', 3);
$r = Assistant::ask(0, 'a impressora não imprime', 'widget');
$GLOBALS['zorbaSnap'] = true;
$r = Assistant::ask(0, 'a impressora não imprime', 'widget');
$ok('assunto: sem resposta exata, nunca em branco: mostra o que está acontecendo agora no assunto', str_starts_with($r['text'], 'Não achei exatamente isso no assunto Zorba, mas veja o que está acontecendo agora:') && str_contains($r['text'], 'SNAP TEXTO do momento') && !$r['sources']);
$r = Assistant::ask(0, 'o que está acontecendo agora?', 'widget');
$ok('assunto: "o que está acontecendo?" devolve o retrato do momento, com os botões dele', str_starts_with($r['text'], 'SNAP TEXTO do momento') && ($r['actions'][0]['label'] ?? '') === 'Ver');
foreach (['me dê um panorama', 'como está tudo?', 'resumo geral', 'me atualize'] as $mq) {
    $ok("assunto: \"$mq\" também devolve o momento", str_starts_with(Assistant::ask(0, $mq, 'widget')['text'], 'SNAP TEXTO'));
}
$ok('assunto: a saudação traz o momento (pulso) do assunto', str_contains(Assistant::greeting()['text'], 'Agora: 3 coisas acontecendo.'));
$GLOBALS['zorbaSnap'] = false;
$r = Assistant::ask(0, 'a impressora não imprime', 'widget');
$ok('assunto: pergunta que a base geral responderia NÃO usa artigos nem chamado guiado', str_starts_with($r['text'], 'Não encontrei isso no assunto Zorba') && !$r['sources'] && !array_filter($r['actions'], fn ($a) => ($a['kind'] ?? '') === 'ticket' || ($a['kind'] ?? '') === 'ticket_go') && count($r['chips']) >= 1);
$r = Assistant::ask(0, 'quanto é 2 mais 2', 'widget');
$ok('assunto: pergunta fora do contexto também fica no assunto', str_starts_with($r['text'], 'Não encontrei isso no assunto Zorba'));
$r = Assistant::ask(0, 'obrigado, resolveu!', 'widget');
$ok('assunto: agradecimento continua funcionando', str_starts_with($r['text'], 'De nada'));
GlpiPlugin\Ajuda\Integrations::setContext([]);
$ok('conversa geral: sem assunto, a saudação volta ao normal e o chamado continua respondido', str_contains(Assistant::greeting()['text'], 'Diga o que precisa fazer') && GlpiPlugin\Ajuda\Integrations::subject() === ''
    && !str_starts_with(Assistant::ask(0, 'status do chamado 99999999', 'portal')['text'], 'Aqui eu respondo só sobre'));
$r = Assistant::ask(0, 'zorbaresposta no portal', 'portal');
$ok('conversa geral: a integração do assunto também responde no Portal quando a pergunta é dela', $r['text'] === 'Resposta do assunto Zorba.');
Settings::set(['assist_plugins' => $keepAssist]);
GlpiPlugin\Ajuda\Integrations::setContext([]);
if ($hadHook === null) {
    unset($PLUGIN_HOOKS['ajuda_assist']['zorbasubj']);
} else {
    $PLUGIN_HOOKS['ajuda_assist']['zorbasubj'] = $hadHook;
}


// ---------------------------------------------------------------- leitura automática de plugins (Reader)
$cands = GlpiPlugin\Ajuda\Reader::candidates();
$ok('leitor: plugins com assistente próprio (CRM, Customer 360, Chamados) não entram na leitura automática', !array_intersect(['crm', 'customer360', 'chamados'], array_keys($cands)));
if ($cands) {
    $pl = array_key_first($cands);
    $keepAuto = Settings::get('assist_plugins');
    $opts = GlpiPlugin\Ajuda\Integrations::options();
    $ok("leitor: o plugin $pl aparece na configuração como leitura automática, desligado", !empty($opts['auto_' . $pl]['auto']) && empty($opts['auto_' . $pl]['on']) && !isset($opts[$pl]));
    $ok("leitor: desligado, o assunto $pl não existe e a tela não ganha botão", GlpiPlugin\Ajuda\Integrations::subjectInfo($pl) === null);
    Settings::set(['assist_plugins' => $keepAuto . ',auto_' . $pl]);
    GlpiPlugin\Ajuda\Integrations::setContext(['subject' => $pl]);
    $ok("leitor: ligado, $pl vira assunto próprio", GlpiPlugin\Ajuda\Integrations::subject() === $pl);
    $tabs = GlpiPlugin\Ajuda\Reader::tables($pl);
    $ok('leitor: lê as tabelas do plugin (sem as de configuração) e descobre rótulo/situação/data', count($tabs) >= 1 && !array_filter(array_keys($tabs), fn ($t) => preg_match('/_(config|settings|logs?)$/', $t)));
    $snap = GlpiPlugin\Ajuda\Reader::snapshot($pl);
    $ok('leitor: retrato do momento mostra o que existe (ou diz que ainda não há registros), com botões', $snap && (str_starts_with($snap[0], 'Agora no') || str_contains($snap[0], 'ainda não tem registros')));
    $r = Assistant::ask(0, 'o que está acontecendo agora?', 'widget');
    $ok('leitor: "o que está acontecendo?" responde com os dados do plugin', $r['text'] === $snap[0] || str_starts_with($r['text'], 'Agora no') || str_contains($r['text'], 'ainda não tem registros'));
    $r = Assistant::ask(0, 'zorbaqwe xptoleque blablabla', 'widget');
    $ok('leitor: pergunta sem sentido nunca fica em branco (devolve o retrato do plugin)', str_starts_with($r['text'], 'Não achei exatamente isso no assunto') && strlen($r['text']) > 80);
    $r = Assistant::ask(0, 'como eu uso este plugin?', 'widget');
    $ok('leitor: "como usar" ensina (descrição, artigos da base e botões)', strlen($r['text']) > 30 && !str_starts_with($r['text'], 'Não encontrei'));
    $r = Assistant::ask(0, 'onde fica cada tela?', 'widget');
    $ok('leitor: "onde fica" mostra as telas', !empty($r['actions']));
    $g = Assistant::greeting();
    $ok('leitor: a saudação traz o momento e os atalhos do plugin', str_contains($g['text'], 'Agora:') && count($g['groups'][0]['chips']) >= 3);
    $r = Assistant::ask(0, 'status do chamado 1097', 'widget');
    $ok('leitor: pergunta de chamado continua de fora', !str_contains($r['text'], 'Chamado #1097:'));
    Settings::set(['assist_plugins' => $keepAuto]);
    GlpiPlugin\Ajuda\Integrations::setContext([]);
} else {
    echo "     (nenhum plugin candidato à leitura automática neste GLPI)\n";
}



// ---------------------------------------------------------------- separação rígida de assuntos (chamados × comercial)
$sepKeep = Settings::get('assist_plugins');
$have = array_filter(['crm', 'customer360', 'chamados'], fn ($sj) => Plugin::isPluginActive($sj));
$want = array_unique(array_merge(explode(',', $sepKeep), ['chamados_guia', 'crm', 'customer360']));
Settings::set(['assist_plugins' => implode(',', array_filter($want))]);
$warn = fn (string $subject, string $q, string $name) => str_starts_with(Assistant::ask(0, $q, 'widget')['text'] ?? '', 'Aqui eu respondo só sobre ' . $name . '.');
$inSubject = function (string $subject, callable $fn) {
    GlpiPlugin\Ajuda\Integrations::setContext(['subject' => $subject, 'screen' => 'teste']);
    try {
        return $fn();
    } finally {
        GlpiPlugin\Ajuda\Integrations::setContext([]);
    }
};
if (in_array('crm', $have, true) && GlpiPlugin\Ajuda\Integrations::subjectInfo('crm')) {
    $tq = ['status do chamado 1097', 'meus chamados abertos', 'chamados com SLA vencido', 'como anexo arquivo no chamado', 'quero abrir um chamado de impressora', 'o ticket 52052 foi resolvido?', 'qual o SLA do chamado do cliente da oportunidade OP-00012'];
    $leak = array_filter($tq, fn ($q) => !$inSubject('crm', fn () => $warn('crm', $q, 'CRM')));
    $ok('separação: dentro do CRM nenhuma pergunta de chamado é respondida, só o aviso (' . implode(' | ', $leak) . ')', !$leak);
    $r = $inSubject('crm', fn () => Assistant::ask(0, 'quais chamados estão com SLA vencido?', 'widget'));
    $ok('separação: o aviso do CRM mostra o caminho certo (Central de Chamados / assistente geral) e não traz dados de chamado', !str_contains($r['text'], '#') && !empty(array_filter($r['actions'], fn ($a) => str_contains($a['url'], 'assistente.php'))));
    $ok('separação: dentro do CRM, pergunta do próprio CRM continua respondida', !$warn('crm', 'quais clientes fecharam?', 'CRM') && !$warn('crm', 'como registro uma entrada', 'CRM'));
}
if (in_array('chamados', $have, true) && GlpiPlugin\Ajuda\Integrations::subjectInfo('chamados')) {
    $cq = ['quais clientes fecharam?', 'como registro uma entrada no funil', 'quanto tenho em aberto no funil?', 'qual cliente está mais próximo de fechar?', 'como marco a venda como ganha', 'como está a carteira?', 'quais renovações vencem?', 'qual o health score das contas', 'quais contratos vencidos?', 'status do ciclo CF-00012', 'quais leads estão quentes?'];
    $leak = array_filter($cq, fn ($q) => !$inSubject('chamados', fn () => $warn('chamados', $q, 'Chamados')));
    $ok('separação: dentro de Chamados nenhuma pergunta comercial (CRM, ciclo, Customer 360) é respondida (' . implode(' | ', $leak) . ')', !$leak);
    $ok('separação: dentro de Chamados, pergunta de chamado continua respondida', !$warn('chamados', 'onde fica o anexo do chamado?', 'Chamados') && !$warn('chamados', 'quais são os meus chamados abertos?', 'Chamados'));
    $r = $inSubject('chamados', fn () => Assistant::ask(0, 'quais clientes fecharam este mês?', 'widget'));
    $ok('separação: o aviso de Chamados não traz nenhum dado comercial', !str_contains($r['text'], 'R$') && !str_contains($r['text'], 'OP-'));
}
if (in_array('customer360', $have, true) && GlpiPlugin\Ajuda\Integrations::subjectInfo('customer360')) {
    $ok('separação: dentro do Customer 360 também não se responde chamado', $inSubject('customer360', fn () => $warn('customer360', 'status do chamado 1097', 'Customer 360')) && $inSubject('customer360', fn () => $warn('customer360', 'meus chamados abertos', 'Customer 360')));
    if (in_array('crm', $have, true)) {
        $ok('separação: o Customer 360 inclui o CRM (responde, sem aviso)', !$inSubject('customer360', fn () => $warn('customer360', 'quais clientes fecharam?', 'Customer 360')) && !$inSubject('customer360', fn () => $warn('customer360', 'como está a carteira?', 'Customer 360')));
    }
    if (in_array('chamados', $have, true)) {
        $ok('separação: dentro do CRM, pergunta do Customer 360 também recebe só o aviso', $inSubject('crm', fn () => $warn('crm', 'como está o health score da carteira?', 'CRM')));
    }
}
Settings::set(['assist_plugins' => $sepKeep]);


// ---------------------------------------------------------------- assunto que consome a base (knowledge)
$keepKn = Settings::get('assist_plugins');
$hadKn = $PLUGIN_HOOKS['ajuda_assist']['zorbaknow'] ?? null;
$knCat = Category::save(0, ['name' => 'Teste AJ zorbaknow', 'icon' => 'ti-folder', 'color' => '#10b981', 'is_active' => 1]);
$knSynced = 0;
$PLUGIN_HOOKS['ajuda_assist']['zorbaknow'] = function () use (&$knSynced) {
    return ['key' => 'zorbaknow', 'subject' => 'zorbaknow', 'subject_name' => 'ZorbaKnow', 'name' => 'ZorbaKnow', 'icon' => 'ti-books', 'color' => '#10b981', 'desc' => 'teste',
        'answer' => fn (string $q, bool $strict = false): ?array => null,
        'claims' => fn (string $q): bool => false,
        'knowledge' => ['categories' => ['Teste AJ zorbaknow'], 'label' => 'Teste AJ zorbaknow', 'sync' => function () use (&$knSynced) { $knSynced++; return 'Sincronizado de teste.'; }],
    ];
};
Settings::set(['assist_plugins' => $keepKn . ',zorbaknow']);
$ki = GlpiPlugin\Ajuda\Integrations::knowledgeInfo('zorbaknow');
$ok('base do assunto: informa as categorias, 0 artigo e que dá para sincronizar', $ki && $ki['articles'] === 0 && $ki['sync'] && $ki['categories'] === ['Teste AJ zorbaknow']);
[$sOk, $sMsg] = GlpiPlugin\Ajuda\Integrations::syncKnowledge('zorbaknow');
$ok('base do assunto: sincronizar chama o plugin e devolve a mensagem', $sOk && $sMsg === 'Sincronizado de teste.' && $knSynced === 1);
$aidKn = Article::save(0, ['title' => 'Como girar a manivela zorbaknow', 'categories_id' => $knCat, 'summary' => 'Girar a manivela zorbaknow.', 'intro' => 'A manivela zorbaknow gira para a direita.', 'keywords' => 'zorbaknow manivela'],
    [['title' => 'Passo', 'body' => 'Segure a manivela zorbaknow e gire para a direita.']], 'publish');
$ok('base do assunto: conta os artigos publicados nas categorias', GlpiPlugin\Ajuda\Integrations::knowledgeInfo('zorbaknow')['articles'] === 1 && (GlpiPlugin\Ajuda\Integrations::options()['zorbaknow']['knowledge'] ?? -1) === 1);
GlpiPlugin\Ajuda\Integrations::setContext(['subject' => 'zorbaknow']);
$rk = Assistant::ask(0, 'como girar a manivela zorbaknow?', 'widget');
$ok('base do assunto: o assistente responde com o artigo da categoria (consome a base), com botão do artigo', str_contains($rk['text'], 'zorbaknow') && str_contains($rk['text'], 'direita') && (bool) array_filter($rk['actions'], fn ($a) => str_contains($a['url'], 'artigo.php?id=' . $aidKn)));
$rk2 = Assistant::ask(0, 'quanto custa o ingresso do circo?', 'widget');
$ok('base do assunto: o que não está na base não é inventado', !str_contains($rk2['text'], 'zorbaknow'));
GlpiPlugin\Ajuda\Integrations::setContext([]);
$rk3 = Assistant::ask(0, 'como girar a manivela zorbaknow?', 'portal');
$ok('base do assunto: fora da tela do assunto, a conversa geral segue com a base inteira', $rk3['text'] !== '');
Db::delete('steps', ['articles_id' => $aidKn]);
Db::delete('terms', ['articles_id' => $aidKn]);
Db::delete('articles', ['id' => $aidKn]);
Db::delete('categories', ['id' => $knCat]);
Category::reset();
Settings::set(['assist_plugins' => $keepKn]);
if ($hadKn === null) {
    unset($PLUGIN_HOOKS['ajuda_assist']['zorbaknow']);
} else {
    $PLUGIN_HOOKS['ajuda_assist']['zorbaknow'] = $hadKn;
}

// ---------------------------------------------------------------- ensino dos plugins (artigos + trilha + exportação)
$built = GlpiPlugin\Ajuda\Training::build();
$ok('ensino: gera artigos para os plugins com assistente ativo (' . implode(', ', array_keys($built)) . ')', count($built) >= 1);
foreach ($built as $plugin => $r) {
    $arts = GlpiPlugin\Ajuda\Training::articles($plugin);
    $trail = $arts[0] ?? null;
    $ok("ensino: $plugin tem a trilha primeiro e $r[artigos] guias publicados", $trail && str_contains($trail['title'], 'trilha de aprendizado') && count($arts) === $r['artigos'] + 1);
    $tr = GlpiPlugin\Ajuda\Article::get((int) $r['trilha']);
    $ok("ensino: a trilha de $plugin liga os guias (relacionados) e é fixada", $tr && (int) $tr['is_pinned'] === 1 && count(GlpiPlugin\Ajuda\Db::rows('related', ['articles_id' => (int) $r['trilha']])) === min(10, $r['artigos']));
    $g = GlpiPlugin\Ajuda\Article::get((int) ($arts[1]['id'] ?? 0));
    $ok("ensino: cada guia de $plugin tem um passo por pergunta, sem marcadores soltos", $g && count($g['steps']) >= 1 && !preg_match('/\{(status|sla|anexos|tecnico|pendencia|upload)\}/', json_encode($g['steps'])));
    $l = GlpiPlugin\Ajuda\Training::learn($plugin);
    $ok("ensino: \"como aprendo a usar\" $plugin devolve o caminho com botão por artigo", str_contains($l[0], 'este é o caminho') && count($l[1]) === min(8, count($arts)) && str_contains($l[1][0]['url'], 'artigo.php'));
}
$again = GlpiPlugin\Ajuda\Training::build();
$ok('ensino: gerar de novo não duplica (idempotente)', array_map(fn ($r) => $r['artigos'], $again) === array_map(fn ($r) => $r['artigos'], $built) && count(GlpiPlugin\Ajuda\Training::articles(array_key_first($built))) === $built[array_key_first($built)]['artigos'] + 1);
$ok('ensino: reconhece pedidos de aprendizado', GlpiPlugin\Ajuda\Training::isLearn('como eu faço para aprender sobre o CRM ?') && GlpiPlugin\Ajuda\Training::isLearn('tem tutorial?') && GlpiPlugin\Ajuda\Training::isLearn('por onde começo') && !GlpiPlugin\Ajuda\Training::isLearn('status do chamado 1097'));
$pkg = json_decode(GlpiPlugin\Ajuda\Package::export(['assuntos', 'artigos', 'formularios'], false, 'ensino'), true);
$cats = array_column($pkg['data']['assuntos'], 'name');
$titles = array_column($pkg['data']['artigos'], 'title');
$ok('exportação "só ensino": só as seções assuntos e artigos, só as categorias e artigos de ensino', $pkg['sections'] === ['assuntos', 'artigos'] && !array_diff($cats, GlpiPlugin\Ajuda\Training::categoryNames()) && count($titles) >= count($built) * 2
    && !array_filter($pkg['data']['artigos'], fn ($a) => !in_array(explode(' > ', $a['category'])[0], GlpiPlugin\Ajuda\Training::categoryNames(), true)));
$pkgAll = json_decode(GlpiPlugin\Ajuda\Package::export(['assuntos', 'artigos']), true);
$ok('exportação completa continua levando tudo (mais artigos que só o ensino)', count($pkgAll['data']['artigos']) > count($titles) || count($pkgAll['data']['artigos']) === count($titles));
$trailTitle = GlpiPlugin\Ajuda\Training::articles(array_key_first($built))[0]['title'];
$ok('exportação "só ensino" leva a trilha com os guias relacionados', (bool) array_filter($pkg['data']['artigos'], fn ($a) => $a['title'] === $trailTitle && count($a['related']) >= 1 && count($a['steps']) >= 1));

// limpeza: perguntas inventadas dos testes não ficam no treino nem no painel
foreach (Db::rows('conversations', ['first_question' => ['LIKE', '%zorbaqwe%']]) as $zc) {
    $DB->delete(Db::t('messages'), ['conversations_id' => (int) $zc['id']]);
    $DB->delete(Db::t('conversations'), ['id' => (int) $zc['id']]);
}
$DB->delete(Db::t('events'), ['query' => ['LIKE', '%zorbaqwe%']]);

echo $fail ? "\n$fail FALHA(S)\n" : "\nTudo certo.\n";
exit($fail ? 1 : 0);
