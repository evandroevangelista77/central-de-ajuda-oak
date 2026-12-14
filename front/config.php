<?php

/** Configuração da Central de Ajuda: portal, sugestão de categoria, IA do assistente, sinônimos, importação e manutenção. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Ai;
use GlpiPlugin\Ajuda\Category;
use GlpiPlugin\Ajuda\Db;
use GlpiPlugin\Ajuda\Importer;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Settings;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$s = fn (string $k) => Settings::get($k);
$chk = fn (string $k) => $s($k) === '1' ? ' checked' : '';

Menu::header('Configuração', 'config');
echo "<div class='aj-dash'>" . Menu::configNav('geral');
echo Ui::title('Configuração', 'Tudo o que se ajusta na Central de Ajuda. Use as abas acima para assuntos, sistemas, formulários, regras, expressões e leitura do ambiente.');
// índice das seções desta aba (a página é longa)
$secs = ['portal' => ['Portal e assistente', 'ti-lifebuoy'], 'integracoes' => ['Integrações', 'ti-plug'], 'conversa' => ['O assistente conversa com', 'ti-plug-connected'], 'fora' => ['Fora do contexto', 'ti-message-off'],
    'inicio' => ['Página inicial', 'ti-home'], 'classificador' => ['Sugestão de categoria', 'ti-arrows-exchange'],
    'ia' => ['Assistente com IA', 'ti-sparkles'], 'sinonimos' => ['Sinônimos', 'ti-arrows-shuffle'], 'importar' => ['Importar da base do GLPI', 'ti-file-import'], 'manutencao' => ['Manutenção', 'ti-tool']];
echo "<div class='aj-cfgsec'><span class='text-secondary small me-1'>Nesta aba:</span>"
    . implode('', array_map(fn ($k, $v) => "<a href='#$k'><i class='ti {$v[1]} me-1'></i>" . $e($v[0]) . '</a>', array_keys($secs), $secs)) . '</div>';

echo "<div class='row g-3'><div class='col-xl-7'>";

// ---------------------------------------------------------------- geral + sugestão de categoria
echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-3'>" . Menu::csrf() . "<input type='hidden' name='do' value='config_save'>"
    . "<div class='card-body'><h3 class='card-title' id='portal'><i class='ti ti-lifebuoy me-1'></i>Portal e assistente</h3><div class='row g-3'>"
    . Ui::field('Título do portal', Ui::input('portal_title', $s('portal_title'), 'text', "maxlength='150'"), 'col-md-6')
    . Ui::field('Nome do assistente', Ui::input('bot_name', $s('bot_name'), 'text', "maxlength='60'"), 'col-md-6')
    . Ui::field('Texto de apoio do portal', "<textarea class='form-control' name='portal_subtitle' rows='2' maxlength='400'>" . $e($s('portal_subtitle')) . "</textarea>", 'col-12')
    . Ui::field('Revalidar artigos a cada (meses)', Ui::input('review_months', $s('review_months'), 'number', "min='1' max='36'"), 'col-md-4')
    . "<div class='col-md-8 small text-secondary d-flex align-items-end'>" . "Ideias de melhoria (para o VMO): quem envia, textos e campos ficam na aba <a href='" . $e(Menu::url('/front/ideias.php')) . "'>Ideias de melhoria</a>." . "</div>"
    . Ui::field('Tipo do chamado aberto pela Central', Ui::select('ticket_type', ['0' => 'Deduzir pela categoria', '1' => 'Incidente', '2' => 'Requisição'], $s('ticket_type')), 'col-md-4')
    . "<div class='col-md-4' id='integracoes'><label class='form-label'>Integrações</label>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='inject_native' value='1'" . $chk('inject_native') . "><span class='form-check-label'>Artigos sugeridos nos formulários nativos de chamado</span></label>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='entity_nav' value='1'" . $chk('entity_nav') . "><span class='form-check-label'>Cartão de Perfil e Área no topo, com troca de área em menu em camadas (no lugar da árvore de entidades do GLPI)</span></label>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='brand_favicon' value='1'" . $chk('brand_favicon') . "><span class='form-check-label'>Ícone da aba do navegador com o logo do OAK One (no lugar do logo do GLPI)</span></label>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='nudge_on' value='1'" . $chk('nudge_on') . "><span class='form-check-label'>Assistente oferece ajuda se, depois do login, a pessoa não mexer em nenhuma área</span></label>"
    . "<div class='input-group input-group-sm ms-4 mb-2' style='max-width:270px'><span class='input-group-text'>Aparecer após</span><input type='number' class='form-control' name='nudge_secs' min='15' max='600' step='5' value='" . $e($s('nudge_secs')) . "'><span class='input-group-text'>segundos</span></div>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='forms_auto' value='1'" . $chk('forms_auto') . "><span class='form-check-label'>Formulário novo do GLPI aparece no Portal sozinho (desmarcado: só depois de configurado em <a href='" . $e(\GlpiPlugin\Ajuda\Menu::url('/front/formularios.php')) . "'>Formulários no Portal</a>)</span></label>"
    . "<label class='form-check'><input class='form-check-input' type='checkbox' name='esc_on' value='1'" . $chk('esc_on') . "><span class='form-check-label'>Escalonar artigos vencidos e mal avaliados</span></label>"
    . "<div class='small text-secondary'>" . (class_exists(\GlpiPlugin\Escalations\Api::class) ? 'Plugin Escalations encontrado.' : 'Plugin Escalations não está ativo: o escalonamento fica parado até ele ser ativado.') . "</div></div>"
    . "</div><h3 class='card-title mt-4' id='conversa'><i class='ti ti-plug-connected me-1'></i>O assistente conversa com</h3>"
    . "<div class='small text-secondary mb-2'>Plugins que o assistente consulta para responder (sempre com as permissões de quem pergunta). Os marcados \"em breve\" ainda não conversam: o assistente só leva até a tela deles. Os com \"assunto próprio\" também abrem um assistente fechado dentro das telas do plugin: ele responde só sobre aquele assunto (por exemplo, o do CRM não sabe de chamados).</div>"
    . "<input type='hidden' name='assist_plugins[]' value=''><div class='list-group mb-2'>"
    . implode('', array_map(fn ($k, $o) => "<label class='list-group-item d-flex align-items-start gap-2" . ($o['ready'] ? '' : ' text-secondary') . "'>"
        . "<input class='form-check-input mt-1' type='checkbox' name='assist_plugins[]' value='" . $e($k) . "'" . ($o['on'] ? ' checked' : '') . ($o['ready'] ? '' : ' disabled') . '>'
        . "<span class='aj-fic' style='--c:" . $e($o['color']) . "'><i class='ti " . $e($o['icon']) . "'></i></span>"
        . "<span class='flex-fill'><b>" . $e($o['name']) . '</b>' . ($o['ready'] ? '' : " <span class='badge bg-secondary-lt ms-1'>em breve</span>")
            . ($o['knowledge'] !== null ? " <span class='badge bg-purple-lt ms-1' title='O assistente também responde com os artigos publicados nas categorias deste assunto'><i class='ti ti-books me-1'></i>consome a base: " . (int) $o['knowledge'] . ' artigo(s)</span>' : '')
            . (!empty($o['auto']) ? " <span class='badge bg-green-lt ms-1' title='Lê o plugin como ele está agora e responde o que existe; as telas ganham o botão de dúvidas sozinhas'><i class='ti ti-radar me-1'></i>leitura automática</span>" : '')
            . (!empty($o['subject']) && empty($o['auto']) ? " <span class='badge bg-blue-lt ms-1' title='As telas do plugin abrem o assistente fechado neste assunto: ele responde só sobre ele'><i class='ti ti-lock me-1'></i>assunto próprio: " . $e($o['subject']) . '</span>' : '')
        . "<br><small class='text-secondary'>" . $e($o['desc']) . '</small></span></label>', array_keys(\GlpiPlugin\Ajuda\Integrations::options()), \GlpiPlugin\Ajuda\Integrations::options()))
    . "</div><h3 class='card-title mt-4' id='fora'><i class='ti ti-message-off me-1'></i>Pergunta fora do contexto da empresa</h3>"
    . "<div class='small text-secondary mb-2'>Quando a pergunta não tem nada a ver com a empresa (\"quanto é 2 mais 2\", piada, receita, futebol, previsão do tempo) ou nenhuma palavra dela aparece na base, nas categorias do GLPI, nos sistemas e nos formulários, o assistente responde com esta frase e sugere o que dá para perguntar. <code>{nome}</code> vira o primeiro nome de quem perguntou.</div>"
    . "<textarea class='form-control mb-2' name='offtopic_text' rows='4'>" . $e($s('offtopic_text')) . "</textarea>"
    . "</div><h3 class='card-title mt-4' id='inicio'><i class='ti ti-home me-1'></i>Página inicial após o login</h3>"
    . "<div class='small text-secondary mb-2'>Quem entra no GLPI cai direto no portal da Central de Ajuda. Links diretos (por exemplo, o link de um chamado recebido por e-mail) continuam indo para o destino deles.</div><div class='row g-3'>"
    . Ui::field('Começar pelo portal da Central', Ui::select('landing_mode', \GlpiPlugin\Ajuda\Landing::MODES, $s('landing_mode')), 'col-md-6')
    . (function () use ($e) {
        $sel = \GlpiPlugin\Ajuda\Landing::profiles();
        $o = '';
        foreach (\GlpiPlugin\Ajuda\Landing::profileOptions() as $id => $name) {
            $o .= "<option value='$id'" . (in_array($id, $sel, true) ? ' selected' : '') . '>' . $e($name) . '</option>';
        }
        return Ui::field('Perfis (quando "Só os perfis escolhidos")', "<select class='form-select' name='landing_profiles[]' multiple size='5'>$o</select>", 'col-md-6');
    })()
    . "<div class='col-12'><label class='form-check'><input class='form-check-input' type='checkbox' name='home_replace' value='1'" . $chk('home_replace') . "><span class='form-check-label'>Trocar também o <b>Início</b> do GLPI pelo portal (painel dos técnicos e página inicial da interface simplificada)</span></label>"
    . "<div class='small text-secondary'>Vale para os mesmos usuários acima. O painel nativo continua no botão \"Painel do GLPI\" do portal.</div></div>"
    . "</div><h3 class='card-title mt-4' id='classificador'><i class='ti ti-arrows-exchange me-1'></i>Sugestão de categoria</h3>"
    . "<div class='small text-secondary mb-2'>Quando o texto do chamado indica outra categoria, o formulário sugere a troca. O aprendizado usa os chamados solucionados (os reclassificados pelo técnico valem em dobro), as categorias e os artigos.</div><div class='row g-3'>"
    . Ui::field('Confiança mínima para sugerir (%)', Ui::input('suggest_min', $s('suggest_min'), 'number', "min='30' max='95'"), 'col-md-4')
    . Ui::field('Diferença mínima para a escolhida (pontos)', Ui::input('suggest_gap', $s('suggest_gap'), 'number', "min='0' max='80'"), 'col-md-4')
    . Ui::field('Aprender com chamados dos últimos (meses)', Ui::input('clf_months', $s('clf_months'), 'number', "min='1' max='120'"), 'col-md-4')
    . "</div></div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button></div></form>";

echo "<div class='card mb-3'><div class='card-body d-flex flex-wrap gap-3 align-items-center justify-content-between'><div><b>Último aprendizado:</b> " . $e($s('clf_last') ? date('d/m/Y H:i', strtotime($s('clf_last'))) : 'nunca')
    . "<div class='small text-secondary'>" . $e($s('clf_last_result') ?: 'Roda todo dia (ação automática ajudaclassifier). Rode agora depois de cadastrar as categorias.') . "</div></div>"
    . Menu::actionForm('classifier_train', [], "<button class='btn btn-outline-primary' type='submit'><i class='ti ti-brain me-1'></i>Aprender agora</button>") . "</div></div>";

// ---------------------------------------------------------------- IA
$aiOn = Settings::aiEnabled();
// base de conhecimento dos assuntos que consomem artigos (ligados em "O assistente conversa com")
$kn = [];
foreach (\GlpiPlugin\Ajuda\Integrations::options() as $ik => $io) {
    if ($io['on'] && ($ki = \GlpiPlugin\Ajuda\Integrations::knowledgeInfo($ik))) {
        $kn[$ik] = [$io, $ki];
    }
}
if ($kn) {
    echo "<div class='card mb-3' id='base-assuntos'><div class='card-body'><h3 class='card-title'><i class='ti ti-books me-1'></i>Base de conhecimento dos assuntos</h3>"
        . "<div class='small text-secondary mb-2'>Os assuntos ligados abaixo respondem também com os artigos publicados nas categorias deles: os que o plugin gera e os que você criar à mão nessas categorias (o assistente aprende sozinho, sem configurar nada). Ao ligar um assunto sem artigos, a base é gerada na hora.</div>"
        . "<div class='list-group'>";
    foreach ($kn as $ik => [$io, $ki]) {
        echo "<div class='list-group-item d-flex align-items-center gap-2'><span class='aj-fic' style='--c:" . $e($io['color']) . "'><i class='ti " . $e($io['icon']) . "'></i></span>"
            . "<span class='flex-fill'><b>" . $e($io['subject'] ?: $io['name']) . "</b><br><small class='text-secondary'>" . (int) $ki['articles'] . ' artigo(s) publicado(s) em: ' . $e($ki['label']) . '</small></span>'
            . ($ki['sync'] ? Menu::actionForm('knowledge_sync', ['key' => $ik], "<button class='btn btn-outline-primary btn-sm' type='submit'><i class='ti ti-refresh me-1'></i>Sincronizar agora</button>") : '')
            . '</div>';
    }
    echo '</div></div></div>';
}

echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-3' id='ia'>" . Menu::csrf() . "<input type='hidden' name='do' value='ai_save'>"
    . "<div class='card-body'><h3 class='card-title'><i class='ti ti-sparkles me-1'></i>Assistente com IA " . Ui::badge($aiOn ? 'Ligada' : 'Desligada', $aiOn ? '#22c55e' : '#94a3b8') . "</h3>"
    . "<div class='small text-secondary mb-3'>Sem IA, o assistente responde com o artigo mais aderente (resumo e passos). Com IA, o modelo escreve a resposta <b>somente</b> a partir dos artigos encontrados pela busca e cita a fonte. "
    . "Só o texto da pergunta, o histórico recente da conversa e os artigos selecionados são enviados ao provedor escolhido. Cada pergunta tem custo por uso da API do provedor.</div><div class='row g-3'>"
    . Ui::field('Provedor', Ui::select('ai_provider', ['none' => 'Desligada (só busca na base)'] + array_map(fn ($p) => $p[0], Ai::PROVIDERS), $s('ai_provider'), "data-aj-ai-provider"), 'col-md-6')
    . Ui::field('Artigos por resposta', Ui::input('ai_max_articles', $s('ai_max_articles'), 'number', "min='1' max='8'"), 'col-md-3')
    . "</div>"
    . (function () use ($e, $s): string {
        $h = '';
        foreach (Ai::PROVIDERS as $p => [$name, $fmt, $url, $models, $hint, $where]) {
            $has = Settings::aiKey($p) !== '';
            $h .= "<div class='aj-ai-box row g-3 mt-1' data-aj-ai='$p'><div class='col-12'><div class='aj-tpl-sec'><i class='ti ti-plug me-1'></i>" . $e($name) . '</div></div>';
            if ($p === 'anthropic') {
                $h .= Ui::field('Modelo', Ui::select('ai_model', Ai::MODELS, $s('ai_model')), 'col-md-6')
                    . Ui::field('Esforço do modelo', Ui::select('ai_effort', ['low' => 'Baixo (rápido, recomendado para chat)', 'medium' => 'Médio', 'high' => 'Alto'], $s('ai_effort')), 'col-md-6');
            } elseif ($p === 'azure') {
                $h .= Ui::field('Endereço do recurso (ponto de extremidade)', Ui::input('ai_endpoint_azure', $s('ai_provider') === 'azure' ? $s('ai_endpoint') : '', 'url', "placeholder='https://meu-recurso.openai.azure.com'"), 'col-md-6')
                    . Ui::field('Implantação (nome do deployment)', Ui::input('ai_deployment', $s('ai_deployment'), 'text', "placeholder='ex.: gpt-4o-copilot'"), 'col-md-3')
                    . Ui::field('Versão da API', Ui::input('ai_api_version', $s('ai_api_version'), 'text'), 'col-md-3');
            } else {
                $list = $models ? "<datalist id='aj-models-$p'>" . implode('', array_map(fn ($m) => "<option value='" . $e($m) . "'>", $models)) . '</datalist>' : '';
                $h .= ($p === 'custom' ? Ui::field('Endereço do chat/completions', Ui::input('ai_endpoint_custom', $s('ai_provider') === 'custom' ? $s('ai_endpoint') : '', 'url', "placeholder='https://servidor/v1/chat/completions'"), 'col-md-6') : '')
                    . Ui::field('Modelo' . ($models ? ' (escolha ou digite o nome atual)' : ''), Ui::input('ai_model_' . $p, $s('ai_model_' . $p), 'text', "list='aj-models-$p' placeholder='nome do modelo'") . $list, 'col-md-6');
            }
            $h .= Ui::field('Chave da API' . ($has ? ' (já configurada: deixe em branco para manter)' : ''), "<input class='form-control' type='password' name='ai_key_$p' autocomplete='new-password' placeholder='" . ($has ? '••••••••••••' : $e($hint)) . "'>", 'col-md-6')
                . "<div class='col-md-6 small text-secondary d-flex align-items-end'><span><i class='ti ti-key me-1'></i>Onde obter: " . $e($where) . '</span></div>'
                . ($has ? "<div class='col-12'><label class='form-check'><input class='form-check-input' type='checkbox' name='ai_key_clear_$p' value='1'><span class='form-check-label'>Apagar a chave salva deste provedor</span></label></div>" : '')
                . '</div>';
        }
        return $h;
    })()
    . ($s('ai_last_error') !== '' ? "<div class='alert alert-warning mt-3 mb-0 py-2 small'><div><b>Último erro:</b> " . $e($s('ai_last_error')) . "</div></div>" : '')
    . "<div class='small text-secondary mt-2'>Cada provedor guarda a sua chave, criptografada com a chave do GLPI; trocar de provedor não apaga as outras. No Claude, a resposta recusada pelos filtros de segurança é desviada para outro modelo (fallback); em qualquer provedor, se falhar, o assistente responde sem IA.</div>"
    . "</div><div class='card-footer d-flex gap-2'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button></div></form>";
if ($aiOn) {
    echo "<div class='mb-3'>" . Menu::actionForm('ai_test', [], "<button class='btn btn-outline-secondary' type='submit'><i class='ti ti-plug-connected me-1'></i>Testar conexão com a IA</button>") . "</div>";
}

echo "</div><div class='col-xl-5'>";

// ---------------------------------------------------------------- sinônimos
$syn = implode("\n", array_column(Db::rows('synonyms', [], ['id ASC']), 'terms'));
echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-3' id='sinonimos'>" . Menu::csrf() . "<input type='hidden' name='do' value='synonyms_save'>"
    . "<div class='card-body'><h3 class='card-title'><i class='ti ti-arrows-shuffle me-1'></i>Sinônimos</h3><div class='small text-secondary mb-2'>Um grupo por linha, palavras separadas por vírgula. Quem pesquisar qualquer uma encontra artigos com as outras.</div>"
    . "<textarea class='form-control font-monospace' name='synonyms' rows='10'>" . $e($syn) . "</textarea></div>"
    . "<div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar sinônimos</button></div></form>";

// ---------------------------------------------------------------- importação
$pending = Importer::pending();
echo "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' class='card mb-3' id='importar'>" . Menu::csrf() . "<input type='hidden' name='do' value='import_glpi'>"
    . "<div class='card-body'><h3 class='card-title'><i class='ti ti-file-import me-1'></i>Importar da base do GLPI</h3>"
    . "<div class='small text-secondary mb-2'><b>$pending</b> artigo(s) da base nativa ainda não importado(s). A importação acontece uma vez por artigo: listas numeradas viram passos. Depois disso, a base oficial é a da Central.</div>";
if ($pending && Category::all()) {
    echo "<div class='row g-2'>" . Ui::field('Colocar na categoria', Ui::select('categories_id', Category::options(), '', 'required', 'Escolha...'), 'col-12')
        . Ui::field('Situação', Ui::select('status', ['review' => 'Em revisão (recomendado)', 'draft' => 'Rascunho', 'published' => 'Publicado'], 'review'), 'col-md-6')
        . Ui::field('Público', Ui::select('audience', \GlpiPlugin\Ajuda\Article::AUDIENCE, 'user'), 'col-md-6') . "</div></div>"
        . "<div class='card-footer'><button class='btn btn-outline-primary' type='submit'><i class='ti ti-file-import me-1'></i>Importar $pending artigo(s)</button></div></form>";
} else {
    echo "<div class='text-secondary small'>" . ($pending ? 'Cadastre as categorias do portal antes de importar.' : 'Nada a importar.') . "</div></div></form>";
}

// ---------------------------------------------------------------- manutenção
echo "<div class='card mb-3' id='manutencao'><div class='card-body'><h3 class='card-title'><i class='ti ti-tool me-1'></i>Manutenção</h3><div class='small text-secondary mb-2'>O índice de busca é atualizado a cada artigo salvo. Reindexe depois de mudar sinônimos de categorias em massa.</div>"
    . Menu::actionForm('reindex', [], "<button class='btn btn-outline-secondary' type='submit'><i class='ti ti-refresh me-1'></i>Reindexar a base</button>") . "</div></div>";

echo "</div></div></div>";
Menu::footer();
