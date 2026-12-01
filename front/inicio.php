<?php

/** Destino logo após o login: portal da Central de Ajuda ou a página inicial normal, conforme o perfil (Configuração → Página inicial). */

use GlpiPlugin\Ajuda\Landing;

Session::checkLoginUser();
Html::redirect(Landing::target());
