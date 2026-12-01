<?php

namespace GlpiPlugin\Ajuda;

/**
 * Regras e orientações dos formulários do GLPI, para o assistente guiar o preenchimento campo a campo.
 *
 * Guardadas numa tabela própria (formrules), pela chave NOME do formulário + seção + campo (+ ocorrência, quando o mesmo
 * nome se repete na seção): os ids e uuids mudam de um ambiente para outro (exportar/importar regera tudo), os nomes não.
 * Assim as regras passam da produção para o lab (e de volta) por um arquivo JSON, sem redigitar.
 *
 * O rascunho é gerado a partir do próprio GLPI: tipo do campo, obrigatoriedade, opções das listas, quando o campo
 * aparece (condições) e as regras do chamado gerado (título, categoria, aprovação). O que foi editado à mão não é
 * sobrescrito por um novo rascunho.
 */
class FormRules
{
    /** Chave normalizada de um nome (sem acento, minúsculo, espaços simples). */
    public static function key(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', Text::fold($s)));
    }

    /** Estrutura de um formulário do GLPI: seções e campos na ordem da tela, com a ocorrência de nomes repetidos. */
    public static function structure(int $formId): ?array
    {
        global $DB;
        $form = $DB->request(['FROM' => 'glpi_forms_forms', 'WHERE' => ['id' => $formId], 'LIMIT' => 1])->current();
        if (!$form) {
            return null;
        }
        $sections = [];
        foreach ($DB->request(['FROM' => 'glpi_forms_sections', 'WHERE' => ['forms_forms_id' => $formId], 'ORDER' => 'rank']) as $s) {
            $sections[(int) $s['id']] = $s;
        }
        $fields = [];
        $seen = [];
        $byUuid = [];
        if ($sections) {
            $rows = iterator_to_array($DB->request(['FROM' => 'glpi_forms_questions', 'WHERE' => ['forms_sections_id' => array_keys($sections)]]));
            $rank = array_flip(array_keys($sections));
            usort($rows, fn ($a, $b) => ($rank[(int) $a['forms_sections_id']] <=> $rank[(int) $b['forms_sections_id']])
                ?: ((int) $a['vertical_rank'] <=> (int) $b['vertical_rank']) ?: ((int) ($a['horizontal_rank'] ?? 0) <=> (int) ($b['horizontal_rank'] ?? 0)));
            foreach ($rows as $q) {
                $sec = (string) $sections[(int) $q['forms_sections_id']]['name'];
                $k = self::key($sec) . '|' . self::key((string) $q['name']);
                $seen[$k] = ($seen[$k] ?? 0) + 1;
                $fields[(int) $q['id']] = $q + ['section_name' => $sec, 'occurrence' => $seen[$k]];
                $byUuid[(string) $q['uuid']] = (int) $q['id'];
            }
        }
        return ['form' => $form, 'sections' => $sections, 'fields' => $fields, 'by_uuid' => $byUuid];
    }

    /** Regras gravadas de um formulário (pelo nome), indexadas pela chave seção|campo|ocorrência ('' = regras gerais). */
    public static function stored(string $formName): array
    {
        $out = [];
        foreach (Db::rows('formrules', ['form_key' => self::key($formName)]) as $r) {
            $out[$r['section_key'] . '|' . $r['question_key'] . '|' . (int) $r['occurrence']] = $r;
        }
        return $out;
    }

    /**
     * Orientações prontas para o assistente usar no formulário: regras gerais + uma entrada por campo (id do campo
     * neste GLPI => nome, seção, orientação, regra, exemplo, obrigatório).
     */
    public static function forForm(int $formId): array
    {
        $st = self::structure($formId);
        if (!$st) {
            return ['form' => null, 'fields' => []];
        }
        $rules = self::stored((string) $st['form']['name']);
        $general = $rules['||1'] ?? null;
        $fields = [];
        foreach ($st['fields'] as $qid => $q) {
            $r = $rules[self::key($q['section_name']) . '|' . self::key((string) $q['name']) . '|' . $q['occurrence']] ?? null;
            if (!$r || trim($r['guide'] . $r['rule'] . $r['example']) === '') {
                continue;
            }
            $fields[$qid] = ['id' => $qid, 'name' => (string) $q['name'], 'section' => $q['section_name'], 'mandatory' => (bool) (int) $q['is_mandatory'],
                'guide' => (string) $r['guide'], 'rule' => (string) $r['rule'], 'example' => (string) $r['example']];
        }
        return ['form' => ['id' => $formId, 'name' => (string) $st['form']['name'], 'rules' => (string) ($general['rule'] ?? ''), 'guide' => (string) ($general['guide'] ?? '')],
            'fields' => $fields];
    }

    /** Grava as regras de um formulário vindas da tela (rules[chave][guide|rule|example]). */
    public static function save(int $formId, array $in): int
    {
        $st = self::structure($formId);
        if (!$st) {
            throw new RuleException('Formulário não encontrado.');
        }
        $fk = self::key((string) $st['form']['name']);
        $n = 0;
        foreach ((array) ($in['rules'] ?? []) as $k => $v) {
            [$sk, $qk, $occ] = array_pad(explode('|', (string) $k, 3), 3, '1');
            $n += self::upsert($fk, (string) $st['form']['name'], $sk, $qk, (int) $occ, [
                'guide' => Db::text($v['guide'] ?? '', 4000), 'rule' => Db::text($v['rule'] ?? '', 4000), 'example' => Db::text($v['example'] ?? '', 500),
                'label' => Db::text($v['label'] ?? '', 255),
            ], 'manual');
        }
        Db::audit('formrules_save', 'form', $formId, ['fields' => $n]);
        return $n;
    }

    /** Insere ou atualiza uma regra. Rascunho automático nunca sobrescreve o que foi editado à mão. */
    private static function upsert(string $fk, string $formName, string $sk, string $qk, int $occ, array $data, string $source): int
    {
        $row = Db::rows('formrules', ['form_key' => $fk, 'section_key' => $sk, 'question_key' => $qk, 'occurrence' => max(1, $occ)])[0] ?? null;
        if ($row) {
            if ($source === 'auto' && $row['source'] === 'manual') {
                return 0;
            }
            $same = (string) $row['guide'] === $data['guide'] && (string) $row['rule'] === $data['rule'] && (string) $row['example'] === $data['example'];
            if ($same) {
                return 0;
            }
            Db::update('formrules', (int) $row['id'], $data + ['source' => $source, 'users_id' => (int) \Session::getLoginUserID(), 'date_mod' => Db::now()]);
            return 1;
        }
        if (trim($data['guide'] . $data['rule'] . $data['example']) === '') {
            return 0;
        }
        Db::insert('formrules', $data + ['form_key' => $fk, 'form_name' => Db::text($formName, 255), 'section_key' => $sk, 'question_key' => $qk,
            'occurrence' => max(1, $occ), 'source' => $source, 'users_id' => (int) \Session::getLoginUserID(), 'date_creation' => Db::now(), 'date_mod' => Db::now()]);
        return 1;
    }

    // ------------------------------------------------------------------ rascunho a partir do GLPI

    /** Gera (ou atualiza) o rascunho das orientações de um formulário. Devolve quantas regras mudaram. */
    public static function draft(int $formId): int
    {
        $st = self::structure($formId);
        if (!$st) {
            return 0;
        }
        $name = (string) $st['form']['name'];
        $fk = self::key($name);
        $n = self::upsert($fk, $name, '', '', 1, ['guide' => self::formIntro($st), 'rule' => self::formRules($st), 'example' => '', 'label' => $name], 'auto');
        foreach ($st['fields'] as $q) {
            [$guide, $rule, $example] = self::fieldDraft($q, $st);
            $n += self::upsert($fk, $name, self::key($q['section_name']), self::key((string) $q['name']), (int) $q['occurrence'],
                ['guide' => $guide, 'rule' => $rule, 'example' => $example, 'label' => (string) $q['name']], 'auto');
        }
        return $n;
    }

    private static function plain(?string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    private static function formIntro(array $st): string
    {
        $desc = self::plain($st['form']['description'] ?? '');
        $secs = array_map(fn ($s) => Forms::pretty((string) $s['name']), array_values($st['sections']));
        $mand = count(array_filter($st['fields'], fn ($q) => (int) $q['is_mandatory']));
        return trim(($desc !== '' ? rtrim($desc, '.') . '. ' : '')
            . (count($secs) > 1 ? 'O formulário tem ' . count($secs) . ' partes: ' . implode(', ', $secs) . '. ' : '')
            . ($mand ? "Os campos com * são obrigatórios ($mand no total)." : ''));
    }

    /** Regras do chamado que o formulário gera (lidas da configuração do destino no GLPI). */
    private static function formRules(array $st): string
    {
        global $DB;
        $lines = [];
        $dests = iterator_to_array($DB->request(['FROM' => 'glpi_forms_destinations_formdestinations', 'WHERE' => ['forms_forms_id' => (int) $st['form']['id']]]));
        if (count($dests) > 1) {
            $lines[] = 'Gera um chamado conforme as respostas (' . count($dests) . ' regras de destino).';
        }
        foreach (array_slice($dests, 0, 1) as $d) {
            $cfg = json_decode((string) ($d['config'] ?? ''), true) ?: [];
            $title = $cfg['glpi-form-destination-commonitilfield-titlefield']['value'] ?? '';
            if ($title !== '') {
                $lines[] = 'O chamado é aberto com o título "' . self::plain($title) . '".';
            }
            $cat = $cfg['glpi-form-destination-commonitilfield-itilcategoryfield'] ?? [];
            if (($cat['strategy'] ?? '') === 'specific_answer' && isset($st['fields'][(int) ($cat['specific_question_id'] ?? 0)])) {
                $lines[] = 'A categoria do chamado vem do campo "' . $st['fields'][(int) $cat['specific_question_id']]['name'] . '".';
            }
            $val = $cfg['glpi-form-destination-commonitilfield-validationfield']['strategy_configs'][0]['strategy'] ?? '';
            if ($val !== '' && $val !== 'no_validation') {
                $lines[] = 'O pedido passa por aprovação antes de ser atendido.';
            }
        }
        foreach ($dests as $d) {
            foreach (json_decode((string) ($d['conditions'] ?? ''), true) ?: [] as $c) {
                $src = $st['by_uuid'][$c['item_uuid'] ?? ''] ?? 0;
                if ($src && isset($st['fields'][$src])) {
                    $lines[] = 'O destino do chamado depende da resposta em "' . $st['fields'][$src]['name'] . '".';
                    break 2;
                }
            }
        }
        return implode("\n", array_unique($lines));
    }

    /** Orientação, regra e exemplo de um campo, pelo tipo, nome, opções e condições. @return array{0:string,1:string,2:string} */
    private static function fieldDraft(array $q, array $st): array
    {
        $type = (string) preg_replace('/^.*\\\\/', '', (string) $q['type']);
        $name = (string) $q['name'];
        $n = Text::fold($name);
        $extra = json_decode((string) ($q['extra_data'] ?? ''), true) ?: [];
        $desc = self::plain($q['description'] ?? '');
        $lower = mb_strtolower(Forms::pretty($name));
        $guide = '';
        $example = '';

        // pelo nome (vale para qualquer tipo de texto)
        if (preg_match('/\bcpf\b/', $n)) {
            [$guide, $example] = ['CPF da pessoa, só os 11 números (pode ser com ou sem pontos e traço).', '123.456.789-09'];
        } elseif (preg_match('/\brg\b/', $n)) {
            [$guide, $example] = ['Número do RG com o órgão emissor e o estado.', '12.345.678-9 SSP/SP'];
        } elseif (preg_match('/\bcnpj\b/', $n)) {
            [$guide, $example] = ['CNPJ da empresa, 14 números.', '12.345.678/0001-90'];
        } elseif (preg_match('/e-?mail/', $n)) {
            [$guide, $example] = ['Endereço de e-mail.', 'nome.sobrenome@oakmontgroup.com.br'];
        } elseif (preg_match('/telefone|celular|whats/', $n)) {
            [$guide, $example] = ['Número com DDD.', '(11) 98765-4321'];
        } elseif (preg_match('/\bnome\b/', $n)) {
            [$guide, $example] = ["Escreva o $lower completo, igual ao documento.", 'Maria da Silva Souza'];
        } elseif (preg_match('/motivo|justificativa/', $n)) {
            [$guide, $example] = ['Explique em poucas palavras por que o pedido é necessário (cliente, projeto, reunião...).', 'Visita técnica ao cliente Cliente A para implantação'];
        } elseif (preg_match('/itinerario|destino|trecho/', $n)) {
            [$guide, $example] = ['Cidade de origem e de destino (e escalas, se houver).', 'São Paulo (GRU) → Rio de Janeiro (SDU)'];
        } elseif (preg_match('/observa|detalh|descri/', $n)) {
            $guide = 'Informações que ajudam a atender o pedido: preferências, restrições, horários, contato.';
        }

        switch ($type) {
            case 'QuestionTypeShortText':
                $guide = $guide ?: "Escreva $lower.";
                break;
            case 'QuestionTypeLongText':
                $guide = $guide ?: "Descreva $lower com os detalhes que a equipe precisa para atender.";
                break;
            case 'QuestionTypeNumber':
                $guide = preg_match('/prazo|dias|permanencia/', $n) ? 'Quantidade de dias (só o número).' : "Informe $lower (só números).";
                $example = $example ?: (preg_match('/hora/', $n) ? '8' : '3');
                break;
            case 'QuestionTypeDateTime':
                $d = !empty($extra['is_date_enabled']);
                $t = !empty($extra['is_time_enabled']);
                $guide = $d && $t ? 'Escolha a data e o horário no calendário.' : ($t ? 'Escolha o horário.' : 'Escolha a data no calendário.');
                $example = $d && $t ? '15/12/2026 08:00' : ($t ? '08:00' : '15/12/2026');
                break;
            case 'QuestionTypeRadio':
            case 'QuestionTypeCheckbox':
            case 'QuestionTypeDropdown':
                $opts = array_values(array_filter(array_map('strval', (array) ($extra['options'] ?? []))));
                $many = $type === 'QuestionTypeCheckbox' || !empty($extra['is_multiple_dropdown']);
                $list = $opts ? (count($opts) > 1 ? implode(', ', array_slice($opts, 0, -1)) . ' ou ' . end($opts) : $opts[0]) : '';
                $guide = ($many ? 'Marque uma ou mais opções' : 'Escolha uma opção') . ($list !== '' ? ": $list." : '.');
                break;
            case 'QuestionTypeItem':
            case 'QuestionTypeItemDropdown':
                $it = (string) ($extra['itemtype'] ?? '');
                $guide = match ($it) {
                    'Contract' => 'Selecione o contrato/centro de custo que vai pagar o pedido. Se não souber, pergunte ao seu gestor.',
                    'ITILCategory' => 'Escolha o tipo do pedido na lista' . (!empty($extra['root_items_id']) && !is_numeric($extra['root_items_id']) ? ' (' . Forms::pretty(explode(' > ', (string) $extra['root_items_id'])[0]) . ')' : '') . '.',
                    'Location' => 'Escolha o local (cidade/escritório).',
                    'User' => 'Escolha a pessoa na lista (digite parte do nome para procurar).',
                    'Group' => 'Escolha a equipe/grupo.',
                    default => "Escolha $lower na lista.",
                };
                break;
            case 'QuestionTypeFile':
                $guide = 'Anexe o arquivo (PDF, imagem ou planilha).';
                break;
            case 'QuestionTypeUrgency':
                $guide = 'Quão urgente é: escolha "Alta" só se algo parou ou tem prazo curto.';
                break;
            case 'QuestionTypeUserDevice':
                $guide = 'Escolha o equipamento seu que tem relação com o pedido (se houver).';
                break;
            case 'QuestionTypeObserver':
            case 'QuestionTypeRequester':
            case 'QuestionTypeAssignee':
                $guide = 'Escolha as pessoas que devem acompanhar o chamado.';
                break;
            default:
                $guide = $guide ?: "Preencha $lower.";
        }
        if ($desc !== '') {
            $guide = rtrim($desc, '.') . '. ' . $guide;
        }

        // regra: obrigatório e quando o campo aparece
        $rule = [];
        if ((int) $q['is_mandatory']) {
            $rule[] = 'Obrigatório.';
        }
        $conds = json_decode((string) ($q['conditions'] ?? ''), true) ?: [];
        if ($conds && in_array((string) ($q['visibility_strategy'] ?? ''), ['visible_if', 'hidden_if'], true)) {
            $parts = [];
            foreach ($conds as $c) {
                $src = $st['fields'][$st['by_uuid'][$c['item_uuid'] ?? ''] ?? 0] ?? null;
                if (!$src) {
                    continue;
                }
                $opts = (array) ((json_decode((string) ($src['extra_data'] ?? ''), true) ?: [])['options'] ?? []);
                $val = is_scalar($c['value'] ?? null) && isset($opts[(string) $c['value']]) ? $opts[(string) $c['value']] : (is_scalar($c['value'] ?? null) ? (string) $c['value'] : '');
                $parts[] = '"' . Forms::pretty((string) $src['name']) . '"' . ($val !== '' ? ' = ' . $val : ' preenchido');
            }
            if ($parts) {
                $rule[] = ((string) $q['visibility_strategy'] === 'hidden_if' ? 'Some quando ' : 'Só aparece quando ') . implode(' e ', $parts) . '.';
            }
        }
        return [$guide, implode(' ', $rule), $example];
    }

    // ------------------------------------------------------------------ assistente

    /** O texto fala de algum campo deste formulário? Devolve a orientação do campo mais provável. */
    public static function matchField(int $formId, string $text): ?array
    {
        $g = self::forForm($formId);
        $q = Text::terms($text);
        if (!$g['fields'] || !$q) {
            return null;
        }
        $best = null;
        $bestScore = 0;
        foreach ($g['fields'] as $f) {
            $name = Text::terms($f['name']);
            if (!$name) {
                continue;
            }
            $hit = count(array_intersect($name, $q));
            $score = $hit / count($name);
            if ($hit && $score > $bestScore) {
                $best = $f;
                $bestScore = $score;
            }
        }
        return $bestScore >= 0.5 ? $best : null;
    }

    /** Texto de orientação de um campo para o chat. */
    public static function answerText(array $f): string
    {
        $t = 'Campo "' . Forms::pretty($f['name']) . '"' . ($f['section'] !== '' ? ' (' . Forms::pretty($f['section']) . ')' : '') . ":\n" . $f['guide'];
        if ($f['rule'] !== '') {
            $t .= "\nRegra: " . $f['rule'];
        }
        if ($f['example'] !== '') {
            $t .= "\nExemplo: " . $f['example'];
        }
        return $t;
    }

    // ------------------------------------------------------------------ exportar / importar

    /** Todas as regras em JSON (para levar a outro ambiente). */
    public static function export(): string
    {
        $rows = array_map(fn ($r) => ['form' => $r['form_name'], 'form_key' => $r['form_key'], 'section_key' => $r['section_key'], 'question_key' => $r['question_key'],
            'occurrence' => (int) $r['occurrence'], 'label' => $r['label'], 'guide' => $r['guide'], 'rule' => $r['rule'], 'example' => $r['example'], 'source' => $r['source']],
            Db::rows('formrules', [], ['form_key ASC', 'id ASC']));
        return json_encode(['type' => 'oak-central-ajuda-regras-formularios', 'version' => 1, 'exported_at' => date('c'), 'rules' => $rows],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** Importa um arquivo exportado. O que vem no arquivo vale (inclusive sobre rascunhos); devolve quantas regras mudaram. */
    public static function import(string $json): int
    {
        $d = json_decode($json, true);
        if (!is_array($d) || ($d['type'] ?? '') !== 'oak-central-ajuda-regras-formularios' || !is_array($d['rules'] ?? null)) {
            throw new RuleException('Arquivo inválido: use um arquivo exportado em "Regras dos formulários".');
        }
        $n = 0;
        foreach ($d['rules'] as $r) {
            $fk = self::key((string) ($r['form'] ?? $r['form_key'] ?? ''));
            if ($fk === '') {
                continue;
            }
            $n += self::upsert($fk, (string) ($r['form'] ?? ''), (string) ($r['section_key'] ?? ''), (string) ($r['question_key'] ?? ''), (int) ($r['occurrence'] ?? 1), [
                'guide' => Db::text($r['guide'] ?? '', 4000), 'rule' => Db::text($r['rule'] ?? '', 4000), 'example' => Db::text($r['example'] ?? '', 500),
                'label' => Db::text($r['label'] ?? '', 255),
            ], ($r['source'] ?? '') === 'auto' ? 'auto' : 'manual');
        }
        Db::audit('formrules_import', 'form', 0, ['rules' => $n]);
        return $n;
    }
}
