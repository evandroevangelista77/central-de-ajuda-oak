<?php

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Settings;

/** Tabelas do plugin na ordem de criação (nomes sem o prefixo glpi_plugin_ajuda_). */
const PLUGIN_AJUDA_TABLES = [
    'categories', 'articles', 'steps', 'versions', 'related', 'synonyms', 'terms',
    'clfterms', 'clfcats', 'conversations', 'messages', 'events', 'audit', 'teach', 'templates',
];

function plugin_ajuda_install(): bool
{
    global $DB;

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();
    $opts      = "ENGINE=InnoDB DEFAULT CHARSET=$charset COLLATE=$collation ROW_FORMAT=DYNAMIC";
    $int       = "int $sign NOT NULL DEFAULT 0";
    $ts        = '`date_creation` timestamp NULL DEFAULT NULL, `date_mod` timestamp NULL DEFAULT NULL';
    $id        = "`id` int $sign NOT NULL AUTO_INCREMENT";

    $tables = [
        // categorias do portal (árvore), com ícone, cor, descrição e ligação com a categoria de chamado do GLPI
        'categories' => "$id, `parent_id` $int, `name` varchar(150) NOT NULL, `description` varchar(500) DEFAULT NULL, `icon` varchar(60) NOT NULL DEFAULT 'ti-folder',
            `color` varchar(9) NOT NULL DEFAULT '#3b82f6', `rank` int NOT NULL DEFAULT 100, `itilcategories_id` $int, `checklist` text, `keywords` text,
            `is_active` tinyint NOT NULL DEFAULT 1, `is_demo` tinyint NOT NULL DEFAULT 0, $ts,
            PRIMARY KEY (`id`), KEY `parent_id` (`parent_id`), KEY `itilcategories_id` (`itilcategories_id`)",
        // artigo: cabeçalho estruturado; os passos ficam em `steps`
        'articles' => "$id, `categories_id` $int, `title` varchar(255) NOT NULL, `summary` varchar(500) DEFAULT NULL, `audience` varchar(8) NOT NULL DEFAULT 'user',
            `status` varchar(10) NOT NULL DEFAULT 'draft', `keywords` text, `intro` mediumtext, `outro` mediumtext, `owner_users_id` $int, `review_at` date DEFAULT NULL,
            `version` int NOT NULL DEFAULT 1, `views` int NOT NULL DEFAULT 0, `helpful_yes` int NOT NULL DEFAULT 0, `helpful_no` int NOT NULL DEFAULT 0, `deflected` int NOT NULL DEFAULT 0,
            `is_pinned` tinyint NOT NULL DEFAULT 0, `source` varchar(12) NOT NULL DEFAULT 'manual', `source_id` $int, `review_note` varchar(500) DEFAULT NULL,
            `published_at` timestamp NULL DEFAULT NULL, `created_by` $int, `updated_by` $int, `is_demo` tinyint NOT NULL DEFAULT 0, $ts,
            PRIMARY KEY (`id`), KEY `categories_id` (`categories_id`), KEY `status_idx` (`status`), KEY `review_at` (`review_at`), KEY `source_idx` (`source`,`source_id`)",
        'steps' => "$id, `articles_id` $int, `rank` int NOT NULL DEFAULT 0, `title` varchar(255) DEFAULT NULL, `body` mediumtext,
            PRIMARY KEY (`id`), KEY `articles_id` (`articles_id`,`rank`)",
        // histórico de versões publicadas (instantâneo em JSON)
        'versions' => "$id, `articles_id` $int, `version` int NOT NULL DEFAULT 1, `data` mediumtext, `note` varchar(255) DEFAULT NULL, `users_id` $int, `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`), KEY `articles_id` (`articles_id`)",
        'related' => "$id, `articles_id` $int, `related_id` $int, PRIMARY KEY (`id`), UNIQUE KEY `pair` (`articles_id`,`related_id`)",
        // grupos de sinônimos ("impressora, printer, imprimir")
        'synonyms' => "$id, `terms` varchar(1000) NOT NULL, $ts, PRIMARY KEY (`id`)",
        // índice de busca: termo normalizado → artigo, com peso
        'terms' => "`term` varchar(40) NOT NULL, `articles_id` $int, `weight` float NOT NULL DEFAULT 0,
            PRIMARY KEY (`term`,`articles_id`), KEY `articles_id` (`articles_id`)",
        // classificador de categoria (Naive Bayes): contagens por termo e por categoria de chamado
        'clfterms' => "`term` varchar(40) NOT NULL, `itilcategories_id` $int, `cnt` float NOT NULL DEFAULT 0,
            PRIMARY KEY (`term`,`itilcategories_id`), KEY `cat` (`itilcategories_id`)",
        'clfcats' => "`itilcategories_id` $int, `docs` float NOT NULL DEFAULT 0, `words` float NOT NULL DEFAULT 0, PRIMARY KEY (`itilcategories_id`)",
        // assistente: conversas e mensagens
        'conversations' => "$id, `users_id` $int, `channel` varchar(10) NOT NULL DEFAULT 'portal', `status` varchar(10) NOT NULL DEFAULT 'open', `tickets_id` $int,
            `messages` int NOT NULL DEFAULT 0, `ai_used` tinyint NOT NULL DEFAULT 0, `first_question` varchar(500) DEFAULT NULL, $ts,
            PRIMARY KEY (`id`), KEY `users_id` (`users_id`), KEY `status_idx` (`status`), KEY `date_creation` (`date_creation`)",
        'messages' => "$id, `conversations_id` $int, `role` varchar(4) NOT NULL, `text` mediumtext, `articles` varchar(255) DEFAULT NULL, `ai` tinyint NOT NULL DEFAULT 0,
            `date_creation` timestamp NULL DEFAULT NULL, PRIMARY KEY (`id`), KEY `conversations_id` (`conversations_id`)",
        // eventos para os indicadores (busca, leitura, útil, chamado evitado, chamado aberto, sugestão de categoria...)
        'events' => "$id, `type` varchar(20) NOT NULL, `users_id` $int, `articles_id` $int, `categories_id` $int, `itilcategories_id` $int, `suggested_id` $int,
            `tickets_id` $int, `conversations_id` $int, `hits` int NOT NULL DEFAULT 0, `query` varchar(255) DEFAULT NULL, `channel` varchar(10) DEFAULT NULL, `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`), KEY `type_date` (`type`,`date_creation`), KEY `articles_id` (`articles_id`), KEY `tickets_id` (`tickets_id`)",
        'audit' => "$id, `action` varchar(40) NOT NULL, `itemtype` varchar(40) DEFAULT NULL, `items_id` $int, `users_id` $int, `details` text, `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`), KEY `item_idx` (`itemtype`,`items_id`)",
        // formulários do catálogo do GLPI no Portal: ícone, cor, modelo do cartão, exibir, destaque, ordem e palavras extras
        'forms' => "$id, `forms_forms_id` $int, `icon` varchar(60) NOT NULL DEFAULT '', `color` varchar(9) NOT NULL DEFAULT '', `model` varchar(12) NOT NULL DEFAULT 'card',
            `is_visible` tinyint NOT NULL DEFAULT 1, `is_featured` tinyint NOT NULL DEFAULT 0, `rank` int NOT NULL DEFAULT 100, `keywords` text, `users_id` $int, $ts,
            PRIMARY KEY (`id`), UNIQUE KEY `forms_forms_id` (`forms_forms_id`)",
        // regras e orientações dos formulários do GLPI (pelo NOME do formulário/seção/campo: vale em qualquer ambiente)
        'formrules' => "$id, `form_key` varchar(190) NOT NULL, `form_name` varchar(255) NOT NULL DEFAULT '', `section_key` varchar(150) NOT NULL DEFAULT '',
            `question_key` varchar(190) NOT NULL DEFAULT '', `occurrence` int NOT NULL DEFAULT 1, `label` varchar(255) NOT NULL DEFAULT '',
            `guide` text, `rule` text, `example` varchar(500) DEFAULT NULL, `source` varchar(8) NOT NULL DEFAULT 'auto', `users_id` $int, $ts,
            PRIMARY KEY (`id`), UNIQUE KEY `field_key` (`form_key`,`section_key`,`question_key`,`occurrence`)",
        // modelos de artigo: perfil (público + perfis do GLPI), tema (cor, ícone, capa) e layout (seções e texto inicial)
        'templates' => "$id, `name` varchar(80) NOT NULL, `icon` varchar(60) NOT NULL DEFAULT 'ti-file-text', `color` varchar(9) NOT NULL DEFAULT '#3b82f6',
            `layout` varchar(12) NOT NULL DEFAULT 'passos', `audience` varchar(8) NOT NULL DEFAULT 'user', `profiles` varchar(255) NOT NULL DEFAULT '', `cover` varchar(80) NOT NULL DEFAULT '',
            `intro` text, `steps` text, `outro` text, `categories` varchar(500) NOT NULL DEFAULT '', `rank` int NOT NULL DEFAULT 100, `is_active` tinyint NOT NULL DEFAULT 1, $ts,
            PRIMARY KEY (`id`)",
        // treino do assistente: pergunta (chave normalizada) → destino certo (artigo, sistema, sinônimo ou ignorar)
        'teach' => "$id, `qkey` varchar(255) NOT NULL, `query` varchar(255) NOT NULL, `target_type` varchar(10) NOT NULL, `target` varchar(1000) NOT NULL DEFAULT '',
            `hits` int NOT NULL DEFAULT 0, `users_id` $int, $ts, PRIMARY KEY (`id`), UNIQUE KEY `qkey` (`qkey`)",
    ];

    foreach ($tables as $name => $cols) {
        $tbl = Db::t($name);
        if (!$DB->tableExists($tbl)) {
            $DB->doQuery("CREATE TABLE `$tbl` ($cols) $opts");
        }
    }

    // como cada pergunta foi respondida (artigo, sistema, ensinada, nada...), para a tela de treino
    if (!$DB->fieldExists(Db::t('events'), 'outcome')) {
        $DB->doQuery('ALTER TABLE `' . Db::t('events') . "` ADD `outcome` varchar(10) DEFAULT NULL AFTER `channel`");
    }
    // índice da busca refeito a cada atualização (a normalização do texto pode ter mudado; a base é pequena)
    if ($DB->tableExists(Db::t('terms'))) {
        try {
            \GlpiPlugin\Ajuda\Search::reindexAll();
        } catch (\Throwable $e) {
            // o índice também é refeito em Configuração → Reindexar
        }
    }
    // passo a passo do assistente: artigo, passo atual e situação (active, failed, done)
    // artigo: modelo e perfis do GLPI que podem ver ('' = todos)
    if (!$DB->fieldExists(Db::t('articles'), 'template_id')) {
        $DB->doQuery('ALTER TABLE `' . Db::t('articles') . "` ADD `template_id` int unsigned NOT NULL DEFAULT 0, ADD `profiles` varchar(255) NOT NULL DEFAULT ''");
    }
    // experiência da conversa (nota 0-100 no fim da interação; Experience)
    if (!$DB->fieldExists(Db::t('conversations'), 'xp_score')) {
        $DB->doQuery('ALTER TABLE `' . Db::t('conversations') . "` ADD `xp_score` tinyint unsigned DEFAULT NULL, ADD `xp_reasons` varchar(500) DEFAULT NULL,"
            . " ADD `xp_nav` tinyint NOT NULL DEFAULT 0, ADD `xp_adv` tinyint NOT NULL DEFAULT 0, ADD `xp_at` timestamp NULL DEFAULT NULL, ADD KEY `xp_at` (`xp_at`)");
    }
    if (!$DB->fieldExists(Db::t('conversations'), 'guide_state')) {
        $DB->doQuery('ALTER TABLE `' . Db::t('conversations') . "` ADD `guide_articles_id` int unsigned NOT NULL DEFAULT 0, ADD `guide_step` int NOT NULL DEFAULT 0, ADD `guide_state` varchar(10) NOT NULL DEFAULT ''");
    }
    // ilustração do caso: '' = automática, 'none' = sem, ou a chave da cena (Illustration::SCENES)
    if (!$DB->fieldExists(Db::t('articles'), 'illustration')) {
        $DB->doQuery('ALTER TABLE `' . Db::t('articles') . "` ADD `illustration` varchar(40) NOT NULL DEFAULT '' AFTER `is_pinned`");
    }

    // direito do plugin: administrador = tudo; demais perfis "central" = só leitura (ver o painel e os artigos técnicos)
    $all = READ | CREATE | UPDATE | PURGE | Access::PUBLISH | Access::CONFIGURE | Access::REPORTS | Access::TRAIN;
    if (!countElementsInTable(ProfileRight::getTable(), ['name' => Access::$rightname])) {
        ProfileRight::addProfileRights([Access::$rightname]);
        foreach ($DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['interface' => 'central']]) as $row) {
            $config = ProfileRight::getProfileRights($row['id'], ['config'])['config'] ?? 0;
            $DB->update(ProfileRight::getTable(), ['rights' => ($config & UPDATE) ? $all : READ], ['profiles_id' => $row['id'], 'name' => Access::$rightname]);
        }
    }
    // "Treinar o assistente" (novo): quem já configura a Central ganha o direito, uma única vez
    \GlpiPlugin\Ajuda\Settings::init();
    if (\GlpiPlugin\Ajuda\Settings::get('train_init') !== '1') {
        foreach ($DB->request(['FROM' => ProfileRight::getTable(), 'WHERE' => ['name' => Access::$rightname]]) as $r) {
            if (((int) $r['rights']) & Access::CONFIGURE) {
                $DB->update(ProfileRight::getTable(), ['rights' => ((int) $r['rights']) | Access::TRAIN], ['id' => (int) $r['id']]);
            }
        }
        \GlpiPlugin\Ajuda\Settings::set(['train_init' => '1']);
    }
    if (isset($_SESSION['glpiactiveprofile']['id'])) {
        $current = ProfileRight::getProfileRights($_SESSION['glpiactiveprofile']['id'], [Access::$rightname]);
        $_SESSION['glpiactiveprofile'][Access::$rightname] = (int) ($current[Access::$rightname] ?? 0);
    }

    CronTask::register('GlpiPlugin\\Ajuda\\Jobs', 'ajudaclassifier', DAY_TIMESTAMP, [
        'comment' => 'Central de Ajuda: reaprende a sugestão de categoria com os chamados solucionados', 'mode' => CronTask::MODE_INTERNAL, 'state' => CronTask::STATE_WAITING,
    ]);
    CronTask::register('GlpiPlugin\\Ajuda\\Jobs', 'ajudaambiente', DAY_TIMESTAMP, [
        'comment' => 'Central de Ajuda: lê o ambiente do GLPI (regras dos formulários, perfis novos, base nativa)', 'mode' => CronTask::MODE_INTERNAL, 'state' => CronTask::STATE_WAITING,
    ]);
    CronTask::register('GlpiPlugin\\Ajuda\\Jobs', 'ajudareview', DAY_TIMESTAMP, [
        'comment' => 'Central de Ajuda: artigos com revalidação vencida (aviso e escalonamento)', 'mode' => CronTask::MODE_INTERNAL, 'state' => CronTask::STATE_WAITING,
    ]);

    // sinônimos iniciais (só na primeira instalação)
    if (!countElementsInTable(Db::t('synonyms'))) {
        foreach ([
            'senha, password, acesso, login, logon, credencial',
            'impressora, imprimir, impressão, printer, toner',
            'vpn, acesso remoto, home office, fortclient, forticlient',
            'email, e-mail, outlook, correio, caixa postal',
            'internet, rede, wifi, wi-fi, conexão, cabo',
            'computador, pc, notebook, desktop, máquina',
            'lento, travando, devagar, lentidão, congelando',
            'erro, falha, problema, mensagem, defeito',
            'teams, reunião, videochamada, chamada de vídeo',
        ] as $t) {
            Db::insert('synonyms', ['terms' => $t, 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
        }
    }
    Settings::init();
    \GlpiPlugin\Ajuda\Template::seed();   // modelos de artigo iniciais (só se não houver nenhum)

    // leitura do ambiente: ao instalar (na produção, por exemplo) a Central já se popula com o que o GLPI tem
    // (regras dos formulários, perfis, base nativa). Nunca impede a instalação.
    try {
        \GlpiPlugin\Ajuda\Environment::apply();
    } catch (\Throwable $e) {
        trigger_error('Central de Ajuda (leitura do ambiente): ' . $e->getMessage(), E_USER_WARNING);
    }
    return true;
}

/** Desinstalar NÃO apaga a base de conhecimento por padrão: só retira direitos e rotinas. Para expurgar use AJUDA_PURGE=1. */
function plugin_ajuda_uninstall(): bool
{
    global $DB;
    CronTask::unregister('ajuda');
    ProfileRight::deleteProfileRights([Access::$rightname]);
    unset($_SESSION['glpimenu']);
    if (getenv('AJUDA_PURGE') === '1') {
        foreach (array_reverse(PLUGIN_AJUDA_TABLES) as $name) {
            $DB->dropTable(Db::t($name), true);
        }
        Config::deleteConfigurationValues(Settings::CONTEXT);
    }
    return true;
}
