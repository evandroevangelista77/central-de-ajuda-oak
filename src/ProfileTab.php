<?php

namespace GlpiPlugin\Ajuda;

use CommonGLPI;
use Html;
use Profile;
use Session;

/** Aba "Central de Ajuda" em Administração → Perfis: direitos do plugin por perfil. */
class ProfileTab extends CommonGLPI
{
    public static function getRights($interface = 'central')
    {
        return [
            READ => __('Read'),
            CREATE => __('Create'),
            UPDATE => __('Update'),
            PURGE => __('Delete permanently'),
            Access::PUBLISH => 'Publicar e arquivar artigos',
            Access::CONFIGURE => 'Categorias, sinônimos, IA e configuração',
            Access::REPORTS => 'Indicadores e relatório PDF',
            Access::TRAIN => 'Treinar o assistente',
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Profile && $item->getField('interface') === 'central') {
            return self::createTabEntry('Central de Ajuda', 0, null, 'ti ti-lifebuoy');
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Profile) {
            return false;
        }
        $canedit = Session::haveRightsOr('profile', [CREATE, UPDATE, PURGE]);
        echo "<div class='spaced'>";
        if ($canedit) {
            echo "<form method='post' action='" . htmlspecialchars(Profile::getFormURL(), ENT_QUOTES) . "'>";
        }
        $item->displayRightsChoiceMatrix(
            [['itemtype' => self::class, 'label' => 'Central de Ajuda', 'field' => Access::$rightname]],
            ['canedit' => $canedit, 'default_class' => 'tab_bg_2', 'title' => 'Central de Ajuda']
        );
        echo "<div class='small text-secondary mt-2'>O <b>portal</b>, o <b>assistente</b> e a <b>abertura de chamado</b> ficam disponíveis a todo usuário logado, "
            . "inclusive na interface simplificada. <b>Ler</b>: artigos técnicos e aba no chamado. <b>Criar/Atualizar/Excluir</b>: escrever e manter artigos. "
            . "<b>Publicar</b>: aprovar e publicar. <b>Configuração</b> e <b>Indicadores</b>: gestão da Central.</div>";
        if ($canedit) {
            echo "<div class='center mt-2'><input type='hidden' name='id' value='" . (int) $item->getID() . "'>";
            echo "<button type='submit' name='update' value='1' class='btn btn-primary'>" . _x('button', 'Save') . "</button></div>";
            Html::closeForm();
        }
        echo "</div>";
        return true;
    }
}
