<?php

/**
 * Expressões do assistente (configuração): as prontas (sorriso, susto, com sono, cochilo, despertar), com liga/desliga e
 * tempos, e as novas, criadas a partir de um emoji: cara, movimento, quando aparece e por quanto tempo. Prévia ao vivo.
 */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Moods;
use GlpiPlugin\Ajuda\Ui;

Menu::guard(Access::canConfigure());
$e = fn ($v) => Ui::e($v);
$d = Moods::all();
$edit = isset($_GET['edit']) ? Moods::custom((string) $_GET['edit']) : null;
$x = fn (array $v) => $e(json_encode($v, JSON_UNESCAPED_UNICODE));
$form = fn (string $do, string $inner, string $attrs = '') => "<form method='post' action='" . $e(Menu::url('/front/action.php')) . "' $attrs>" . Menu::csrf() . "<input type='hidden' name='do' value='$do'>$inner</form>";

Menu::header('Expressões do assistente', 'config');
echo Menu::script('expressoes.js');
echo "<div class='aj-dash'>" . Menu::configNav('expressoes');
echo Ui::title('Expressões do assistente', 'As caras e animações da árvore OAK: quando sorri, leva susto, fica com sono e cochila, e as expressões novas que você cria a partir de um emoji.',
    Ui::button('Ver no Assistente', Menu::url('/front/assistente.php'), 'ti-message-chatbot', 'btn-outline-secondary'));

echo "<div class='row g-3'><div class='col-xl-5'><div class='card aj-xp-prev'><div class='card-body'>"
    . "<h3 class='card-title'><i class='ti ti-eye me-1'></i>Prévia</h3><div class='aj-xp-stage' data-aj-xp-stage></div>"
    . "<div class='aj-xp-btns'>";
foreach (Moods::BUILTIN as $k => [$emo, $name]) {
    echo "<button type='button' class='btn btn-sm' data-aj-xp='" . $x(['builtin' => $k]) . "'>$emo " . $e($name) . '</button>';
}
foreach ($d['custom'] as $c) {
    echo "<button type='button' class='btn btn-sm' data-aj-xp='" . $x($c) . "'>" . $e($c['emoji'] . ' ' . $c['name']) . '</button>';
}
echo "<button type='button' class='btn btn-sm btn-ghost-secondary' data-aj-xp='" . $x(['builtin' => '']) . "'>Normal</button></div>"
    . "<div class='small text-secondary mt-2'>Agora: <b data-aj-xp-now>normal</b>. Clique num botão para testar; clique na árvore para ver a reação ao clique.</div>"
    . '</div></div></div>';

// ---------------------------------------------------------------- prontas
echo "<div class='col-xl-7'>" . $form('moods_save', "<div class='card mb-3'><div class='card-header'><div><h3 class='card-title m-0'><i class='ti ti-mood-smile me-1'></i>Expressões prontas</h3>"
    . "<div class='small text-secondary'>Desmarque para a árvore não fazer aquela cara. Os tempos valem para todas as telas.</div></div></div>"
    . "<div class='list-group list-group-flush'>"
    . implode('', array_map(fn ($k, $v) => "<label class='list-group-item d-flex align-items-center gap-3'><input class='form-check-input m-0' type='checkbox' name='b_$k' value='1'"
        . (!empty($d['builtin'][$k]) ? ' checked' : '') . "><span class='aj-xp-emo'>{$v[0]}</span><span class='flex-fill'><b>" . $e($v[1]) . "</b><br><small class='text-secondary'>" . $e($v[2]) . '</small></span>'
        . "<button type='button' class='btn btn-sm btn-outline-secondary' data-aj-xp='" . $x(['builtin' => $k]) . "'><i class='ti ti-player-play me-1'></i>Testar</button></label>",
        array_keys(Moods::BUILTIN), Moods::BUILTIN))
    . "</div><div class='card-body border-top'><div class='row g-3'>"
    . Ui::field('Sorriso sozinho: a cada (de, s)', Ui::input('smile_min', $d['smile_min'], 'number', "min='5' max='600'"), 'col-md-3')
    . Ui::field('até (s)', Ui::input('smile_max', $d['smile_max'], 'number', "min='5' max='900'"), 'col-md-3')
    . Ui::field('Com sono depois de (s) sem mexer', Ui::input('sleep_after', $d['sleep_after'], 'number', "min='15' max='1800'"), 'col-md-3')
    . Ui::field('Cochila depois do sono (s)', Ui::input('doze_after', $d['doze_after'], 'number', "min='1' max='120'"), 'col-md-3')
    . "</div></div><div class='card-footer'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar</button></div></div>");

// ---------------------------------------------------------------- novas
echo "<div class='card mb-3'><div class='card-header'><div><h3 class='card-title m-0'><i class='ti ti-sparkles me-1'></i>Expressões novas</h3>"
    . "<div class='small text-secondary'>Criadas a partir de um emoji. Aparecem com o emoji num balãozinho acima da árvore.</div></div></div>";
if (!$d['custom']) {
    echo "<div class='card-body text-secondary'>Nenhuma ainda. Crie a primeira no formulário abaixo (por exemplo 🎉 \"Comemorar\" quando a pessoa disser \"obrigado\").</div>";
} else {
    echo "<div class='list-group list-group-flush'>";
    foreach ($d['custom'] as $c) {
        $when = Moods::WHEN[$c['when']] ?? '';
        echo "<div class='list-group-item d-flex align-items-center gap-3" . (empty($c['on']) ? ' opacity-50' : '') . "'><span class='aj-xp-emo'>" . $e($c['emoji']) . '</span>'
            . "<span class='flex-fill'><b>" . $e($c['name']) . '</b>' . (empty($c['on']) ? " <span class='badge bg-secondary-lt'>desligada</span>" : '')
            . "<br><small class='text-secondary'>" . $e(Moods::FACES[$c['face']] ?? '') . ' · ' . $e(Moods::MOVES[$c['move']] ?? '') . ' · ' . $e($when)
            . ($c['when'] === 'words' ? ': "' . $e($c['words']) . '"' : '') . ' · ' . $e(str_replace('.', ',', (string) $c['secs'])) . ' s</small></span>'
            . "<button type='button' class='btn btn-sm btn-outline-secondary' data-aj-xp='" . $x($c) . "'><i class='ti ti-player-play'></i></button>"
            . "<a class='btn btn-sm btn-outline-secondary' href='" . $e(Menu::url('/front/expressoes.php?edit=' . rawurlencode($c['id']))) . "#nova'><i class='ti ti-pencil'></i></a>"
            . $form('mood_delete', "<input type='hidden' name='mood' value='" . $e($c['id']) . "'><button class='btn btn-sm btn-outline-danger' type='submit'><i class='ti ti-trash'></i></button>", "class='m-0' data-aj-xp-del='" . $e($c['name']) . "'")
            . '</div>';
    }
    echo '</div>';
}
echo '</div>';

// ---------------------------------------------------------------- criar / editar
$v = $edit ?? ['id' => '', 'emoji' => '🎉', 'name' => '', 'face' => 'smile', 'move' => 'jump', 'when' => 'words', 'words' => '', 'secs' => 3, 'on' => 1];
$picker = implode('', array_map(fn ($em) => "<button type='button' class='aj-xp-pick" . ($em === $v['emoji'] ? ' on' : '') . "' data-aj-xp-emoji='" . $e($em) . "'>" . $e($em) . '</button>', Moods::EMOJIS));
echo $form('mood_save', "<input type='hidden' name='id' value='" . $e($v['id']) . "'><div class='card' id='nova'><div class='card-header'><h3 class='card-title m-0'><i class='ti ti-plus me-1'></i>"
    . ($edit ? 'Editar expressão: ' . $e($edit['name']) : 'Nova expressão') . "</h3></div><div class='card-body'><div class='row g-3'>"
    . "<div class='col-12'><label class='form-label'>Emoji</label><div class='aj-xp-picker'>$picker</div>"
    . "<div class='input-group mt-2' style='max-width:260px'><span class='input-group-text'>ou digite</span><input class='form-control' name='emoji' maxlength='8' value='" . $e($v['emoji']) . "' data-aj-xp-f='emoji' required></div></div>"
    . Ui::field('Nome', Ui::input('name', $v['name'], 'text', "maxlength='40' placeholder='Ex.: Comemorar' required data-aj-xp-f='name'"), 'col-md-6')
    . Ui::field('Cara', Ui::select('face', Moods::FACES, $v['face'], "data-aj-xp-f='face'"), 'col-md-3')
    . Ui::field('Movimento', Ui::select('move', Moods::MOVES, $v['move'], "data-aj-xp-f='move'"), 'col-md-3')
    . Ui::field('Quando aparece', Ui::select('when', Moods::WHEN, $v['when'], "data-aj-xp-f='when'"), 'col-md-6')
    . Ui::field('Por quanto tempo (s)', Ui::input('secs', str_replace('.', ',', (string) $v['secs']), 'text', "inputmode='decimal' data-aj-xp-f='secs'"), 'col-md-3')
    . "<div class='col-md-3 d-flex align-items-end'><label class='form-check m-0'><input class='form-check-input' type='checkbox' name='on' value='1'" . (!empty($v['on']) ? ' checked' : '') . "><span class='form-check-label'>Ligada</span></label></div>"
    . "<div class='col-12' data-aj-xp-words>" . "<label class='form-label'>Palavras (separadas por vírgula)</label>" . Ui::input('words', $v['words'], 'text', "maxlength='300' placeholder='Ex.: obrigado, obrigada, valeu, resolveu'")
    . "<div class='small text-secondary mt-1'>Se a pergunta tiver uma delas, esta expressão aparece no lugar das outras.</div></div>"
    . "</div></div><div class='card-footer d-flex gap-2'><button class='btn btn-primary' type='submit'><i class='ti ti-device-floppy me-1'></i>Salvar expressão</button>"
    . "<button type='button' class='btn btn-outline-secondary' data-aj-xp-try><i class='ti ti-player-play me-1'></i>Testar na prévia</button>"
    . ($edit ? "<a class='btn btn-ghost-secondary' href='" . $e(Menu::url('/front/expressoes.php')) . "'>Cancelar</a>" : '') . '</div></div>', "data-aj-xp-form");

echo '</div></div></div>';
Html::footer();
