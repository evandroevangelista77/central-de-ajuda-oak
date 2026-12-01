<?php

namespace GlpiPlugin\Ajuda;

use CommonGLPI;
use Ticket;

/**
 * Aba "Central de Ajuda" no chamado (técnicos): artigos que provavelmente resolvem, a categoria provável
 * segundo o classificador e o botão "Transformar a solução em artigo".
 */
class TicketTab extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Ticket && !$item->isNewItem() && Access::canView()) {
            return self::createTabEntry('Central de Ajuda', 0, null, 'ti ti-lifebuoy');
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Ticket || !Access::canView()) {
            return false;
        }
        $id = (int) $item->getID();
        $text = $item->fields['name'] . ' ' . Text::excerpt($item->fields['content'], 3000);
        $results = Search::query($text, 6);
        $sug = Classifier::suggest($text, (int) $item->fields['itilcategories_id'], (int) $item->fields['entities_id']);
        echo "<link rel='stylesheet' href='" . Ui::e(Menu::url('/css/ajuda.css')) . "'>";
        echo "<div class='p-2'>";
        if ($sug['suggest']) {
            echo "<div class='aj-suggest'><i class='ti ti-bulb'></i><div><b>Categoria provável: " . Ui::e($sug['name']) . " (" . (int) $sug['confidence'] . "%)</b>"
                . "<div class='small text-secondary'>A categoria atual é " . Ui::e(Category::itilName((int) $item->fields['itilcategories_id'])) . ". A sugestão vem do histórico de chamados solucionados e da base.</div></div></div>";
        }
        echo "<h4 class='mb-2'><i class='ti ti-books me-1'></i>Artigos que podem resolver</h4>";
        if (!$results) {
            echo "<div class='text-secondary mb-3'>Nenhum artigo da base parece tratar deste assunto. Se a solução servir para outros casos, transforme-a em artigo.</div>";
        } else {
            echo "<div class='aj-arts mb-3'>";
            foreach ($results as $r) {
                $b = Search::brief($r);
                echo "<a class='aj-art' style='--c:" . Ui::e($b['color']) . "' href='" . Ui::e($b['url']) . "' target='_blank' rel='noopener'><i class='ti " . Ui::e($b['icon']) . " ic'></i><div class='b'><div class='t'>"
                    . Ui::e($b['title']) . "</div><div class='m'>" . Ui::e($b['category'] . ' · ' . $b['summary']) . "</div></div><span class='r'>" . (int) round($b['coverage'] * 100) . "% da descrição</span></a>";
            }
            echo "</div>";
        }
        if (Access::canCreate()) {
            $existing = Db::rows('articles', ['source' => 'ticket', 'source_id' => $id], ['id ASC'], 1);
            if ($existing) {
                echo "<a class='btn btn-outline-primary' href='" . Ui::e(Menu::url('/front/editar.php?id=' . (int) $existing[0]['id'])) . "'><i class='ti ti-pencil me-1'></i>Abrir o artigo criado a partir deste chamado</a>";
            } else {
                echo Menu::actionForm('from_ticket', ['tickets_id' => $id], "<button class='btn btn-outline-primary' type='submit'><i class='ti ti-file-plus me-1'></i>Transformar a solução em artigo (rascunho)</button>");
            }
        }
        echo "</div>";
        return true;
    }
}
