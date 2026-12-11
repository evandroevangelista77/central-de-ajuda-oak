<?php

/**
 * Ações de formulário da Central de Ajuda (POST). O CSRF é validado pelo GLPI.
 * Atenção (GLPI 12): Html::redirect() lança exceção; o destino é guardado em $go e o redirecionamento acontece fora do try/catch.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Ai;
use GlpiPlugin\Ajuda\Article;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Classifier;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Importer;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\RuleException;
use GlpiPlugin\Ajuda\Search;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ticketing;

Session::checkLoginUser();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$do = (string) ($_POST['do'] ?? '');
$back = (string) ($_POST['back'] ?? '');
$go = (str_starts_with($back, '/') && str_contains($back, '/plugins/ajuda/') && !str_contains($back, '//')) ? $back : Menu::url('/front/portal.php');
$msg = '';
$type = INFO;
$id = (int) ($_POST['id'] ?? 0);

try {
    switch ($do) {
        // ------------------------------------------------------------ chamado (qualquer usuário logado)
        case 'ticket_create':
            $tid = Ticketing::create($_POST);
            $msg = "Chamado #$tid aberto. Você pode acompanhar por aqui; o atendente já recebe o que você descreveu e os artigos que consultou.";
            $go = Ticketing::url($tid);
            break;

        case 'innovation_create':
            $kid = \GlpiPlugin\Ajuda\Innovation::create($_POST);
            $msg = 'Ideia enviada ao VMO. O time avalia e você acompanha a situação em "Suas ideias enviadas".';
            $go = Menu::url('/front/inovacao.php?enviada=' . $kid);
            break;

        // ------------------------------------------------------------ artigos
        case 'article_save':
            Access::require($id ? Access::canUpdate() : Access::canCreate());
            $steps = [];
            foreach ((array) ($_POST['step_body'] ?? []) as $i => $body) {
                $steps[] = ['title' => (string) ($_POST['step_title'][$i] ?? ''), 'body' => (string) $body];
            }
            $action = in_array($_POST['action'] ?? '', ['draft', 'review', 'publish'], true) ? $_POST['action'] : 'draft';
            if ($action === 'publish') {
                Access::require(Access::canPublish());
            }
            $new = Article::save($id, $_POST, $steps, $action);
            $msg = ['draft' => 'Artigo salvo.', 'review' => 'Artigo enviado para revisão.', 'publish' => 'Artigo publicado: já aparece no portal e no assistente.'][$action];
            $go = Menu::url('/front/editar.php?id=' . $new);
            break;
        case 'article_status':
            $status = (string) ($_POST['status'] ?? '');
            Access::require(in_array($status, ['published', 'archived'], true) ? Access::canPublish() : (Access::canPublish() || Access::canUpdate()));
            Article::setStatus($id, $status, Db::text($_POST['note'] ?? '', 500));
            Search::index($id);
            $msg = 'Artigo agora está: ' . Article::statusLabel($status) . '.';
            break;
        case 'article_revalidate':
            Access::require(Access::canPublish() || Access::canUpdate());
            Article::revalidate($id);
            $msg = 'Artigo revalidado: próxima revisão em ' . Settings::int('review_months') . ' meses.';
            break;
        case 'article_delete':
            Access::require(Access::canPurge());
            Article::delete($id);
            $msg = 'Artigo excluído.';
            $go = Menu::url('/front/base.php');
            break;
        case 'from_ticket':
            Access::require(Access::canCreate());
            $new = Article::fromTicket((int) ($_POST['tickets_id'] ?? 0));
            $msg = 'Rascunho criado a partir da solução do chamado. Revise o texto, complete as palavras-chave e publique.';
            $go = Menu::url('/front/editar.php?id=' . $new);
            break;

        // ------------------------------------------------------------ categorias
        case 'env_apply':
            Access::require(Access::canConfigure());
            $r = \GlpiPlugin\Ajuda\Environment::apply();
            $msg = 'Ambiente lido: ' . $r['rules'] . ' regras em rascunho, ' . count($r['profiles']) . ' perfis ajustados, ' . $r['kb'] . ' artigos importados.';
            $go = Menu::url('/front/ambiente.php');
            break;
        case 'env_categories':
            Access::require(Access::canConfigure());
            $n = \GlpiPlugin\Ajuda\Environment::createCategories((array) ($_POST['itil'] ?? []));
            $msg = $n ? "$n " . ($n === 1 ? 'assunto criado' : 'assuntos criados') . ' no Portal.' : 'Nenhum assunto marcado.';
            $go = Menu::url('/front/ambiente.php');
            break;
        case 'formrules_save':
            Access::require(Access::canConfigure());
            $n = \GlpiPlugin\Ajuda\FormRules::save($id, $_POST);
            $msg = $n ? "Regras salvas ($n " . ($n === 1 ? 'campo alterado' : 'campos alterados') . ').' : 'Nada mudou.';
            $go = Menu::url('/front/regras.php?id=' . $id);
            break;
        case 'formrules_draft':
            Access::require(Access::canConfigure());
            $n = \GlpiPlugin\Ajuda\FormRules::draft($id);
            $msg = $n ? "Rascunho gerado: $n " . ($n === 1 ? 'orientação' : 'orientações') . ' (o que foi editado à mão foi mantido).' : 'O rascunho já estava em dia.';
            $go = Menu::url('/front/regras.php?id=' . $id);
            break;
        case 'formrules_draft_all':
            Access::require(Access::canConfigure());
            $n = 0;
            foreach (\GlpiPlugin\Ajuda\Forms::adminList() as $f) {
                $n += \GlpiPlugin\Ajuda\FormRules::draft((int) $f['id']);
            }
            $msg = "Rascunho gerado para todos os formulários: $n " . ($n === 1 ? 'orientação' : 'orientações') . '.';
            $go = Menu::url('/front/regras.php');
            break;
        case 'formrules_import':
            Access::require(Access::canConfigure());
            $tmp = (string) ($_FILES['file']['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp) || (int) ($_FILES['file']['size'] ?? 0) > 5 * 1024 * 1024) {
                throw new RuleException('Escolha o arquivo .json exportado (até 5 MB).');
            }
            $n = \GlpiPlugin\Ajuda\FormRules::import((string) file_get_contents($tmp));
            $msg = "Regras importadas: $n " . ($n === 1 ? 'alteração' : 'alterações') . '.';
            $go = Menu::url('/front/regras.php');
            break;
        case 'form_portal_save':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Forms::saveConfig($id, $_POST);
            $msg = 'Visual do formulário no Portal salvo.';
            $go = Menu::url('/front/formularios.php?id=' . $id);
            break;
        case 'moods_save':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Moods::saveBuiltin($_POST);
            $msg = 'Expressões prontas salvas. Vale na próxima página aberta (em até 1 minuto para quem já está no GLPI).';
            $go = Menu::url('/front/expressoes.php');
            break;
        case 'mood_save':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Moods::saveCustom($_POST);
            $msg = 'Expressão salva.';
            $go = Menu::url('/front/expressoes.php');
            break;
        case 'mood_delete':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Moods::delete((string) ($_POST['mood'] ?? ''));
            $msg = 'Expressão excluída.';
            $go = Menu::url('/front/expressoes.php');
            break;
        case 'category_save':
            Access::require(Access::canConfigure());
            $cid = Category::save($id, $_POST);
            $msg = 'Categoria salva.';
            $go = Menu::url('/front/categorias.php' . ($id ? '' : '?id=' . $cid));
            break;
        case 'category_delete':
            Access::require(Access::canConfigure());
            Category::delete($id);
            $msg = 'Categoria excluída.';
            $go = Menu::url('/front/categorias.php');
            break;

        // ------------------------------------------------------------ configuração
        case 'knowledge_sync':
            Access::require(Access::canConfigure());
            [$okSync, $msg] = \GlpiPlugin\Ajuda\Integrations::syncKnowledge((string) ($_POST['key'] ?? ''));
            if (!$okSync) {
                throw new RuleException($msg);
            }
            $go = Menu::url('/front/config.php#base-assuntos');
            break;
        case 'config_save':
            Access::require(Access::canConfigure());
            $assistBefore = array_filter(explode(',', Settings::get('assist_plugins')));
            Settings::set([
                'portal_title' => Db::text($_POST['portal_title'] ?? '', 150) ?: Settings::DEFAULTS['portal_title'],
                'portal_subtitle' => Db::text($_POST['portal_subtitle'] ?? '', 400),
                'bot_name' => Db::text($_POST['bot_name'] ?? '', 60) ?: 'Assistente',
                'review_months' => (string) Db::int($_POST['review_months'] ?? 6, 1, 36, 6),
                'inject_native' => empty($_POST['inject_native']) ? '0' : '1',
                'entity_nav' => empty($_POST['entity_nav']) ? '0' : '1',
                'nudge_on' => empty($_POST['nudge_on']) ? '0' : '1',
                'forms_auto' => empty($_POST['forms_auto']) ? '0' : '1',
                'offtopic_text' => Db::text($_POST['offtopic_text'] ?? '', 1000),
                'assist_plugins' => implode(',', array_values(array_intersect(\GlpiPlugin\Ajuda\Integrations::readyKeys(), array_map('strval', (array) ($_POST['assist_plugins'] ?? []))))),
                'nudge_secs' => (string) Db::int($_POST['nudge_secs'] ?? 60, 15, 600, 60),
                'suggest_min' => (string) Db::int($_POST['suggest_min'] ?? 55, 30, 95, 55),
                'suggest_gap' => (string) Db::int($_POST['suggest_gap'] ?? 20, 0, 80, 20),
                'clf_months' => (string) Db::int($_POST['clf_months'] ?? 24, 1, 120, 24),
                'ticket_type' => (string) Db::int($_POST['ticket_type'] ?? 0, 0, 2, 0),
                'esc_on' => empty($_POST['esc_on']) ? '0' : '1',
                'landing_mode' => isset(\GlpiPlugin\Ajuda\Landing::MODES[$_POST['landing_mode'] ?? '']) ? $_POST['landing_mode'] : 'helpdesk',
                'home_replace' => empty($_POST['home_replace']) ? '0' : '1',
                'landing_profiles' => implode(',', array_map('intval', (array) ($_POST['landing_profiles'] ?? []))),
            ]);
            $msg = 'Configuração salva.';
            // assunto recém-ligado que consome a base e ainda não tem artigos: gera a base na hora (o assistente passa a consumir)
            foreach (array_diff(array_filter(explode(',', Settings::get('assist_plugins'))), $assistBefore) as $newKey) {
                $ki = \GlpiPlugin\Ajuda\Integrations::knowledgeInfo($newKey);
                if ($ki && $ki['sync'] && $ki['articles'] === 0) {
                    [$okSync, $syncMsg] = \GlpiPlugin\Ajuda\Integrations::syncKnowledge($newKey);
                    $msg .= ' ' . $syncMsg;
                }
            }
            $go = Menu::url('/front/config.php');
            break;
        case 'ai_save':
            Access::require(Access::canConfigure());
            $provider = isset(Ai::PROVIDERS[$_POST['ai_provider'] ?? '']) ? (string) $_POST['ai_provider'] : 'none';
            $model = (string) ($_POST['ai_model'] ?? 'claude-opus-5-5');
            $set = [
                'ai_provider' => $provider, 'ai_model' => isset(Ai::MODELS[$model]) ? $model : 'claude-opus-5-5',
                'ai_effort' => in_array($_POST['ai_effort'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['ai_effort'] : 'low',
                'ai_max_articles' => (string) Db::int($_POST['ai_max_articles'] ?? 4, 1, 8, 4),
                'ai_deployment' => Db::text($_POST['ai_deployment'] ?? '', 120), 'ai_api_version' => Db::text($_POST['ai_api_version'] ?? '', 30) ?: '2024-10-21',
            ];
            foreach (['openai', 'gemini', 'grok', 'custom'] as $p) {
                $set['ai_model_' . $p] = Db::text($_POST['ai_model_' . $p] ?? '', 120);
            }
            // o endereço vale para o Azure ou para o compatível (o que estiver escolhido)
            $ep = trim((string) ($_POST[$provider === 'azure' ? 'ai_endpoint_azure' : 'ai_endpoint_custom'] ?? ''));
            if (in_array($provider, ['azure', 'custom'], true)) {
                if ($ep !== '' && !preg_match('#^https?://#i', $ep)) {
                    throw new RuleException('O endereço do provedor precisa começar com https://');
                }
                $set['ai_endpoint'] = Db::text($ep, 500);
            }
            Settings::set($set);
            foreach (array_keys(Ai::PROVIDERS) as $p) {
                $key = trim((string) ($_POST['ai_key_' . $p] ?? ''));
                if ($key !== '') {
                    Settings::setAiKey($key, $p);
                }
                if (!empty($_POST['ai_key_clear_' . $p])) {
                    Settings::setAiKey('', $p);
                }
            }
            $on = Settings::aiEnabled();
            $msg = $provider === 'none' ? 'IA desligada: o assistente responde só com a busca na base.'
                : ($on ? 'IA ligada no assistente: ' . Ai::providerName($provider) . '. Use "Testar conexão com a IA" para conferir.' : 'Complete a chave' . (in_array($provider, ['azure', 'custom'], true) ? ', o endereço' : '') . ' e o modelo para ligar ' . Ai::providerName($provider) . '.');
            $type = $provider !== 'none' && !$on ? WARNING : INFO;
            $go = Menu::url('/front/config.php#ia');
            break;
        case 'ai_test':
            Access::require(Access::canConfigure());
            $msg = Ai::ping();
            $type = str_starts_with($msg, 'Falhou') ? ERROR : INFO;
            $go = Menu::url('/front/config.php#ia');
            break;
        case 'synonyms_save':
            Access::require(Access::canConfigure());
            global $DB;
            $DB->doQuery('TRUNCATE TABLE `' . Db::t('synonyms') . '`');
            $n = 0;
            foreach (preg_split('/\r?\n/', (string) ($_POST['synonyms'] ?? '')) as $line) {
                $line = Db::text($line, 1000);
                if (substr_count($line, ',') >= 1) {
                    Db::insert('synonyms', ['terms' => $line, 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
                    $n++;
                }
            }
            Search::resetSynonyms();
            $msg = "$n grupo(s) de sinônimos salvos.";
            $go = Menu::url('/front/config.php#sinonimos');
            break;
        case 'classifier_train':
            Access::require(Access::canConfigure());
            $r = Classifier::train();
            $msg = 'Sugestão de categoria reaprendida: ' . $r['text'] . '.';
            $go = Menu::url('/front/config.php#classificador');
            break;
        case 'reindex':
            Access::require(Access::canConfigure());
            $msg = Search::reindexAll() . ' artigo(s) reindexados.';
            $go = Menu::url('/front/config.php');
            break;
        case 'import_glpi':
            Access::require(Access::canConfigure());
            $r = Importer::run((int) ($_POST['categories_id'] ?? 0), (string) ($_POST['status'] ?? 'review'), (string) ($_POST['audience'] ?? 'user'));
            $msg = $r['imported'] . ' artigo(s) importado(s) da base do GLPI' . ($r['skipped'] ? ' (' . $r['skipped'] . ' já tinham sido importados)' : '') . '.';
            $go = Menu::url('/front/base.php');
            break;
        // ------------------------------------------------------------ treino do assistente
        case 'teach_save':
            Access::require(Access::canTrain());
            $rule = \GlpiPlugin\Ajuda\Teach::save((string) ($_POST['question'] ?? ''), (string) ($_POST['type'] ?? ''), (string) ($_POST['target'] ?? ''));
            $msg = $rule['target_type'] === 'ignore' ? 'Pergunta ignorada no treino.' : 'Ensinado: "' . $rule['query'] . '" → ' . \GlpiPlugin\Ajuda\Teach::label($rule) . '. Vale também para as perguntas parecidas.';
            $go = str_contains($go, '/front/treinar.php') ? $go : Menu::url('/front/treinar.php');
            break;
        case 'teach_delete':
            Access::require(Access::canTrain());
            \GlpiPlugin\Ajuda\Teach::delete($id);
            $msg = 'Ensino desfeito: o assistente volta a responder essa pergunta sozinho.';
            $go = str_contains($go, '/front/treinar.php') ? $go : Menu::url('/front/treinar.php');
            break;
        case 'template_save':
            Access::require(Access::canConfigure());
            $tid = \GlpiPlugin\Ajuda\Template::save($id, $_POST, (array) ($_FILES['cover'] ?? []));
            $msg = 'Modelo salvo.';
            $go = Menu::url('/front/modelos.php?id=' . $tid) . '#editor';
            break;
        case 'template_delete':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Template::delete($id);
            $msg = 'Modelo excluído. Os artigos feitos com ele continuam.';
            $go = Menu::url('/front/modelos.php');
            break;
        case 'package_import':
            Access::require(Access::canConfigure());
            $tmp = (string) ($_FILES['file']['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp) || (int) ($_FILES['file']['size'] ?? 0) > 30 * 1024 * 1024) {
                throw new RuleException('Escolha o pacote .json exportado (até 30 MB).');
            }
            $_SESSION['aj_package_result'] = \GlpiPlugin\Ajuda\Package::import((string) file_get_contents($tmp), array_map('strval', (array) ($_POST['s'] ?? [])), ($_POST['mode'] ?? '') === 'update');
            $msg = 'Pacote importado. Veja o resultado de cada parte.';
            $go = Menu::url('/front/transferir.php');
            break;
        case 'training_build':
            Access::require(Access::canConfigure());
            $res = \GlpiPlugin\Ajuda\Training::build();
            $msg = $res ? 'Artigos de ensino gerados: ' . implode('; ', array_map(fn ($p, $r) => (\GlpiPlugin\Ajuda\Training::PLUGINS[$p][0] ?? $p) . ' ' . $r['artigos'] . ' guias + trilha', array_keys($res), $res)) . '.' : 'Nenhum plugin com assistente ativo para gerar artigos.';
            $go = Menu::url('/front/transferir.php');
            break;
        case 'innovation_cfg_save':
            Access::require(Access::canConfigure());
            \GlpiPlugin\Ajuda\Innovation::saveCfg($_POST);
            $msg = 'Ideias de melhoria salvas.';
            $go = Menu::url('/front/ideias.php');
            break;
        case 'apps_portal_save':
            Access::require(Access::canConfigure());
            Settings::set([
                'hub_title' => Db::text($_POST['hub_title'] ?? '', 80) ?: 'Portal OAK',
                'hub_subtitle' => Db::text($_POST['hub_subtitle'] ?? '', 400),
                'apps_hidden' => implode(',', array_diff(array_keys(\GlpiPlugin\Ajuda\Apps::catalog()), array_map('strval', (array) ($_POST['apps_show'] ?? [])))),
            ]);
            $msg = 'Vitrine dos sistemas salva.';
            $go = Menu::url('/front/sistemas.php');
            break;
        case 'apps_keywords_save':
            Access::require(Access::canConfigure() || Access::canTrain());
            $n = \GlpiPlugin\Ajuda\Teach::saveKeywords((array) ($_POST['kw'] ?? []));
            $msg = 'Palavras-chave salvas' . ($n ? " ($n sistema(s) com palavras próprias)" : ' (todos no padrão)') . '.';
            $go = Menu::url('/front/sistemas.php#palavras');
            break;
        default:
            throw new RuleException('Ação desconhecida.');
    }
} catch (RuleException $e) {
    $msg = $e->getMessage();
    $type = ERROR;
    if ($do === 'innovation_create') {
        $_SESSION['aj_innovation_form'] = array_intersect_key($_POST, array_flip(['title', 'problem', 'proposal', 'benefit', 'area', 'horizon', 'gains', 'conversations_id', 'entities_id']));
        $go = Menu::url('/front/inovacao.php');
    } elseif ($do === 'ticket_create') {
        // devolve o que a pessoa já tinha escrito
        $_SESSION['aj_ticket_form'] = array_intersect_key($_POST, array_flip(['title', 'description', 'categories_id', 'urgency', 'seen', 'conversations_id', 'entities_id']));
        $go = Menu::url('/front/abrir.php' . ((int) ($_POST['conversations_id'] ?? 0) ? '?conv=' . (int) $_POST['conversations_id'] : ''));
    } elseif ($do === 'article_save') {
        $go = Menu::url('/front/editar.php' . ($id ? '?id=' . $id : ''));
    } elseif ($back === '' && isset($_SERVER['HTTP_REFERER']) && str_contains((string) $_SERVER['HTTP_REFERER'], '/plugins/ajuda/')) {
        $go = (string) $_SERVER['HTTP_REFERER'];
    }
}

if ($msg !== '') {
    Session::addMessageAfterRedirect(htmlspecialchars($msg, ENT_QUOTES), false, $type);
}
Html::redirect($go);
