<?php

namespace GlpiPlugin\Ajuda;

/**
 * Entidades: em que entidade o chamado nasce e quais categorias de chamado valem nela.
 * Segue a mesma regra do GLPI: categoria da própria entidade ou de uma entidade acima marcada como recursiva;
 * na interface simplificada, só as categorias visíveis nela.
 */
class Scope
{
    private static array $cache = [];

    /** Entidades em que o usuário está trabalhando agora (as ativas na sessão), id => nome completo. */
    public static function entities(): array
    {
        $out = [];
        foreach (array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? [])) as $id) {
            $out[$id] = (string) \Dropdown::getDropdownName('glpi_entities', $id);
        }
        asort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /** Entidade padrão do chamado: a entidade ativa (a "de cima" quando a pessoa vê várias). */
    public static function current(): int
    {
        return (int) ($_SESSION['glpiactive_entity'] ?? 0);
    }

    /** Entidade pedida, se a pessoa trabalha nela; senão, a ativa. */
    public static function target(int $requested): int
    {
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        return ($requested >= 0 && in_array($requested, $active, true)) ? $requested : self::current();
    }

    /** A pessoa precisa escolher a entidade? (vê mais de uma) */
    public static function needsChoice(): bool
    {
        return count((array) ($_SESSION['glpiactiveentities'] ?? [])) > 1;
    }

    /**
     * Categorias de chamado válidas numa entidade (ou em qualquer uma das ativas, com $entity = null).
     *
     * @return array<int, true>
     */
    public static function itilVisible(?int $entity = null): array
    {
        global $DB;
        $entities = $entity === null ? array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? [0])) : [$entity];
        $helpdesk = Access::isHelpdesk();
        $key = implode(',', $entities) . ($helpdesk ? 'h' : 'c');
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $where = getEntitiesRestrictCriteria('glpi_itilcategories', '', $entities, true);
        if ($helpdesk) {
            $where[] = ['is_helpdeskvisible' => 1];
        }
        $ids = [];
        foreach ($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_itilcategories', 'WHERE' => $where]) as $r) {
            $ids[(int) $r['id']] = true;
        }
        return self::$cache[$key] = $ids;
    }

    public static function itilAllowed(int $itil, ?int $entity = null): bool
    {
        return $itil > 0 && isset(self::itilVisible($entity)[$itil]);
    }

    /** Campo "Entidade" para os formulários (só quando a pessoa vê mais de uma). */
    public static function field(int $selected = -1): string
    {
        if (!self::needsChoice()) {
            return '';
        }
        $selected = $selected >= 0 ? $selected : self::current();
        return Ui::field('Entidade', Ui::select('entities_id', array_map('strval', self::entities()), (string) $selected), 'col-md-8')
            . "<div class='col-md-4 small text-secondary d-flex align-items-end'>Você trabalha em mais de uma entidade: escolha onde o chamado deve ser aberto.</div>";
    }

    /** Para os testes: esquece as categorias já calculadas. */
    public static function reset(): void
    {
        self::$cache = [];
    }
}
