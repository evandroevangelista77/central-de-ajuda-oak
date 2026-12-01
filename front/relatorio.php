<?php

/** Baixa o relatório executivo da Central de Ajuda em PDF (logo da OAK em todas as páginas). Exige o direito de indicadores. */

use GlpiPlugin\Ajuda\Access;
use GlpiPlugin\Ajuda\ExecutiveReport;
use GlpiPlugin\Ajuda\Menu;
use GlpiPlugin\Ajuda\Stats;

Menu::guard(Access::canReports());
$f = Stats::filters($_GET);
$pdf = ExecutiveReport::pdf(ExecutiveReport::data($f), (string) getUserName((int) Session::getLoginUserID()));
$name = 'relatorio-central-de-ajuda-' . str_replace('-', '', $f['from']) . '-' . str_replace('-', '', $f['to']) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
