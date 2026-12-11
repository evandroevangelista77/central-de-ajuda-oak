# Central de Ajuda OAK

Plugin para **GLPI 11 e 12** que transforma a página inicial do GLPI num **portal de autoatendimento**: vitrine dos
sistemas, base de conhecimento própria e um **assistente** que conversa, guia passo a passo, informa o status dos
chamados e leva a pessoa à tela certa.

Manual completo (sem prints): [`docs/Manual-Central-de-Ajuda-OAK.html`](docs/Manual-Central-de-Ajuda-OAK.html)
(baixe e abra no navegador).

## O que tem
- **Portal OAK** — página inicial com a vitrine dos sistemas liberados para cada perfil, busca e "Solicitações"
  (formulários do catálogo do GLPI, com visual configurável).
- **Base de conhecimento** — artigos estruturados em passos, modelos de artigo (perfil, tema, capa e layout),
  visibilidade por perfil do GLPI, revisão periódica, versões e importação da base nativa do GLPI.
- **Assistente** — busca com sinônimos e índice próprio, "qual destes é o seu caso?", passo a passo guiado,
  "onde eu faço isso?", status de chamados (por número, cliente, pendentes, SLA vencido), ideias de melhoria,
  resposta clara para pergunta fora do contexto da empresa, treino pela tela "Treinar o assistente" e,
  opcionalmente, IA (Claude, ChatGPT, Gemini, Grok, Copilot via Azure OpenAI ou outro compatível com OpenAI),
  sempre respondendo só com a base.
- **Mascote** com expressões configuráveis (inclusive criadas a partir de emojis).
- **Chamado guiado** e **sugestão de categoria** (classificador que aprende com os chamados solucionados).
- **Formulários do GLPI** — orientação campo a campo e regras de negócio, lidas automaticamente dos formulários.
- **Troca de área (entidade) em camadas**, perfil e área em destaque no topo, aviso pós-login.
- **Painel e relatório** — indicadores, experiência dos usuários e principais dúvidas, PDF executivo.
- **Levar para outro ambiente** — exporta e importa toda a configuração, casando tudo pelo nome.
- **Integração com outros plugins** pelos ganchos `ajuda_apps` (vitrine) e `ajuda_assist` (assistente), com
  contexto da tela e ações que destacam o lugar na própria página.

## Requisitos
- GLPI 11.0 ou 12 (testado no 11.0.4/11.0.11 e no 12.0)
- PHP 8.2+

## Instalação
1. Copie esta pasta para `plugins/ajuda` do GLPI (o nome da pasta precisa ser **`ajuda`**).
2. Em *Configurar → Plug-ins*, instale e ative a **Central de Ajuda** (ou `php bin/console plugin:install ajuda`
   e `plugin:activate ajuda`).
3. Ajuste em *Central de Ajuda → Configuração*. Na instalação o plugin já lê o ambiente (perfis, formulários e
   base nativa) e cria os direitos (administrador = tudo; demais perfis = leitura).

Direitos em *Administração → Perfis → Central de Ajuda*.

## Para quem desenvolve plugins
```php
// entrar na vitrine e no "onde eu faço isso?"
$PLUGIN_HOOKS['ajuda_apps']['minha_chave'] = fn () => [[ 'key' => 'minha_chave', 'name' => 'Nome', 'desc' => '...',
    'url' => '/plugins/minha_chave/front/painel.php', 'icon' => 'ti-...', 'color' => '#hex', 'group' => 'operacao',
    'right' => 'plugin_minha_chave', 'keywords' => ['...'], 'shortcuts' => [] ]];

// responder no assistente
$PLUGIN_HOOKS['ajuda_assist']['minha_chave'] = fn () => [ 'key' => 'minha_chave', 'name' => 'Nome',
    'answer' => fn (string $pergunta): ?array => null /* ou [texto, [ações]] */ ];
```
Detalhes no capítulo 22 do manual.

### Assunto fechado, momento e leitura automática (0.31 e 0.32)
- Um plugin pode ser um **assunto próprio** do assistente: declara `'subject'`, `'subject_name'`, `'examples'` e `'claims'` no gancho e abre o chat fechado nas suas telas com `Embed::assistant(['context' => ['subject' => 'minha_chave']])`. Nesse modo o assistente responde só com a integração (não usa artigos, chamados nem formulários) e avisa quando a pergunta é de outro assunto.
- `'snapshot'` e `'pulse'` entregam o **retrato do momento** ("o que está acontecendo?") e a linha "Agora: …" da saudação; sem resposta exata o assistente mostra o momento em vez de ficar em branco.
- **Leitura automática:** em *Configuração → O assistente conversa com*, qualquer plugin ativo sem assistente próprio pode ser ligado sem código: o assistente lê as tabelas do plugin (registros, situações, mais recentes), responde "quantos/quais/onde fica/como usar" e o botão de dúvidas aparece nas telas do plugin. Só lê quem tem o direito do plugin, respeita entidades e nunca mostra colunas sensíveis.

## Testes
```bash
sudo -u www-data env GLPI_ROOT=/var/www/glpi php plugins/ajuda/tests/pages.php
```
Os testes criam e apagam os próprios dados (prefixo "Teste AJ").

## Licença
GPLv3+.

### Ensino dos plugins e separação de assuntos (0.33)
- `src/Training.php` gera artigos de ensino (um guia por grupo e a trilha "Como aprender a usar…") a partir do conhecimento que cada plugin mantém para o assistente; `tools/artigos_plugins.php` roda de novo sem duplicar. Em *Levar para outro ambiente*, "Baixar só os artigos de ensino" exporta apenas esses artigos para a produção.
- Separação rígida: pergunta de outro assunto (por exemplo, chamado dentro do CRM) recebe só o aviso e o caminho certo; um assunto pode incluir outro (`'includes'`).

### Base do assunto e leitura automática (0.34)
- Uma integração `ajuda_assist` pode declarar `'knowledge' => ['categories' => [...], 'sync' => callable]`: o assunto passa a responder também com os artigos publicados nessas categorias (`Knowledge::fromBase`), inclusive os criados à mão. Em *Configuração → Base de conhecimento dos assuntos* o administrador vê quantos artigos o assunto consome e sincroniza; ao ligar um assunto sem artigos, a base é gerada na hora.
- `Knowledge::answer(...)` é o motor de perguntas e respostas escritas reaproveitável por qualquer plugin.

