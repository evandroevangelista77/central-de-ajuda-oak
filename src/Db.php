<?php

namespace GlpiPlugin\Ajuda;

/** Acesso simples às tabelas do plugin e utilidades de entrada/saída. */
class Db
{
    public const T = 'glpi_plugin_ajuda_';

    public static function t(string $name): string
    {
        return self::T . $name;
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function row(string $table, int $id): ?array
    {
        global $DB;
        $r = $DB->request(['FROM' => self::t($table), 'WHERE' => ['id' => $id]])->current();
        return $r ?: null;
    }

    public static function rows(string $table, array $where = [], array $order = ['id ASC'], int $limit = 0): array
    {
        global $DB;
        $q = ['FROM' => self::t($table), 'WHERE' => $where, 'ORDER' => $order];
        if ($limit > 0) {
            $q['LIMIT'] = $limit;
        }
        return iterator_to_array($DB->request($q), false);
    }

    public static function insert(string $table, array $data): int
    {
        global $DB;
        $DB->insert(self::t($table), $data);
        return (int) $DB->insertId();
    }

    /** Inserção em lote (índices e classificador): $rows = [[valor, valor, ...], ...] na ordem de $cols. */
    public static function bulkInsert(string $table, array $cols, array $rows, int $chunk = 500): void
    {
        global $DB;
        $head = 'INSERT INTO ' . \DBmysql::quoteName(self::t($table)) . ' (' . implode(',', array_map([\DBmysql::class, 'quoteName'], $cols)) . ') VALUES ';
        foreach (array_chunk($rows, $chunk) as $part) {
            $vals = [];
            foreach ($part as $r) {
                // texto sempre entre aspas: o quoteValue do GLPI 11 transforma a palavra "null"/"NULL" em NULL (o índice de
                // busca de um artigo com "$null" falhava com "Column 'term' cannot be null")
                $vals[] = '(' . implode(',', array_map(fn ($v) => is_int($v) || is_float($v) ? (string) $v : "'" . $DB->escape((string) $v) . "'", $r)) . ')';
            }
            $DB->doQuery($head . implode(',', $vals));
        }
    }

    public static function update(string $table, int $id, array $data): void
    {
        global $DB;
        $DB->update(self::t($table), $data, ['id' => $id]);
    }

    public static function delete(string $table, array $where): void
    {
        global $DB;
        $DB->delete(self::t($table), $where);
    }

    /** Texto limpo: sem controles, aparado, com limite de tamanho. */
    public static function text($v, int $max = 0): string
    {
        $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v));
        return $max > 0 ? mb_substr($v, 0, $max) : $v;
    }

    /** Data Y-m-d válida ou null. */
    public static function date($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $d = \DateTime::createFromFormat('Y-m-d', substr($v, 0, 10));
        return ($d && $d->format('Y-m-d') === substr($v, 0, 10)) ? substr($v, 0, 10) : null;
    }

    public static function int($v, int $min, int $max, int $default): int
    {
        return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
    }

    public static function userName(int $id): string
    {
        return $id > 0 ? (string) (getUserName($id) ?: '#' . $id) : '—';
    }




    public static function csvCell($v): string
    {
        $s = (string) $v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
            return "'" . $s;
        }
        return $s;
    }



    public static function audit(string $action, string $itemtype = '', int $id = 0, array $details = []): void
    {
        try {
            self::insert('audit', [
                'action' => $action, 'itemtype' => $itemtype, 'items_id' => $id,
                'users_id' => (int) (\Session::getLoginUserID() ?: 0), 'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'date_creation' => self::now(),
            ]);
        } catch (\Throwable $e) {
        }
    }
}
