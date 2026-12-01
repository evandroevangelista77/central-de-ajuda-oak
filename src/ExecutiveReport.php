<?php

namespace GlpiPlugin\Ajuda;

/**
 * Relatório executivo da Central de Ajuda em PDF (A4 retrato): capa, sumário executivo, desvio de chamados,
 * lacunas da base, saúde da base e recomendações. Logotipo da OAK em todas as páginas (faixa no topo; a capa tem
 * o logotipo grande) e rodapé com data, usuário, "confidencial" e "Página x de y". Mesmo padrão do Customer 360.
 */
class ExecutiveReport
{
    private const NAVY = [15, 23, 42];
    private const BLUE = [37, 99, 235];
    private const MUTED = [100, 116, 139];
    private const LIGHT = [241, 245, 249];
    private const LINE = [203, 213, 225];
    private const GREEN = [22, 163, 74];
    private const RED = [220, 38, 38];
    private const AMBER = [217, 119, 6];
    private const L = 14;
    private const W = 182;

    private ReportPdf $p;
    private array $d;

    /** Reúne os dados do período. */
    public static function data(array $f): array
    {
        $k = Stats::kpis($f);
        $d = ['f' => $f, 'k' => $k, 'generated' => date('d/m/Y H:i'), 'period' => date('d/m/Y', strtotime($f['from'])) . ' a ' . date('d/m/Y', strtotime($f['to']))];
        $d['cat'] = $f['cat'] ? Category::pathName($f['cat']) : 'Todos os assuntos';
        $d['daily'] = Stats::daily($f);
        $d['gaps'] = Stats::gaps($f, 25);
        $d['topViews'] = Stats::topArticles($f, 'view', 12);
        $d['topDefl'] = Stats::topArticles($f, 'deflected', 12);
        $d['bad'] = Stats::topArticles($f, 'not_helpful', 10);
        $d['overdue'] = Db::rows('articles', ['status' => 'published', 'review_at' => ['<', Db::today()]], ['review_at ASC'], 40);
        $byCat = [];
        foreach (Stats::rows($f, ['ticket', 'deflected'], 20000) as $r) {
            $c = (int) $r['categories_id'];
            if (!$c && (int) $r['articles_id'] && ($a = Db::row('articles', (int) $r['articles_id']))) {
                $c = (int) $a['categories_id'];
            }
            $root = $c ? (int) (Category::path($c)[0]['id'] ?? 0) : 0;
            $byCat[$root][$r['type']] = ($byCat[$root][$r['type']] ?? 0) + 1;
        }
        $d['byCat'] = $byCat;
        return $d;
    }

    private static function t($v): string
    {
        $s = str_replace(['→', '≥', '≤', '−', '÷', '×', '★', '☆'], ['>', '>=', '<=', '-', '/', 'x', '*', ''], (string) $v);
        return (string) preg_replace('/[^\x{0009}\x{000A}\x{0020}-\x{00FF}\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{2022}\x{2026}]/u', '', $s);
    }

    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');
        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    private static function dt(?string $d): string
    {
        return $d ? date('d/m/Y', strtotime($d)) : '-';
    }

    private function txt(float $x, float $y, float $w, string $text, float $size = 9, bool $bold = false, array $color = self::NAVY, string $align = 'L'): void
    {
        $p = $this->p;
        $p->SetFont('helvetica', $bold ? 'B' : '', $size);
        $text = self::t($text);
        if ($p->GetStringWidth($text) > $w) {
            $cut = $text;
            while (mb_strlen($cut) > 1 && $p->GetStringWidth(rtrim($cut) . '...') > $w) {
                $cut = mb_substr($cut, 0, -1);
            }
            $text = rtrim($cut, ' ,;:-') . '...';
        }
        $p->SetTextColor(...$color);
        $p->SetXY($x, $y);
        $p->Cell($w, $size * 0.45, $text, 0, 0, $align);
    }

    private function para(float $x, float $y, float $w, string $text, float $size = 9, array $color = self::NAVY, bool $bold = false): float
    {
        $p = $this->p;
        $p->SetFont('helvetica', $bold ? 'B' : '', $size);
        $p->SetTextColor(...$color);
        $p->SetXY($x, $y);
        $p->MultiCell($w, $size * 0.5, self::t($text), 0, 'L', false, 1);
        return $p->GetY();
    }

    private function box(float $x, float $y, float $w, float $h, array $fill = [255, 255, 255], float $r = 2): void
    {
        $this->p->SetFillColor(...$fill);
        $this->p->SetDrawColor(...self::LINE);
        $this->p->SetLineWidth(0.2);
        $this->p->RoundedRect($x, $y, $w, $h, $r, '1111', 'DF');
    }

    private function page(string $title): float
    {
        $this->p->AddPage();
        $this->p->SetFillColor(...self::BLUE);
        $this->p->Rect(self::L, 28, 1.6, 8, 'F');
        $this->txt(self::L + 4, 28.6, self::W - 4, $title, 15, true);
        return 42;
    }

    private function h2(float $y, string $text): float
    {
        $this->txt(self::L, $y, self::W, $text, 10.5, true, self::BLUE);
        $this->p->SetDrawColor(...self::LINE);
        $this->p->Line(self::L, $y + 5.2, self::L + self::W, $y + 5.2);
        return $y + 8;
    }

    /** Cartão de indicador. */
    private function tile(float $x, float $y, float $w, string $label, string $value, string $hint, array $color): void
    {
        $this->box($x, $y, $w, 24);
        $this->p->SetFillColor(...$color);
        $this->p->Rect($x, $y + 1.5, 1.4, 21, 'F');
        $this->txt($x + 4, $y + 3, $w - 6, mb_strtoupper($label), 6.8, true, self::MUTED);
        $this->txt($x + 4, $y + 8.5, $w - 6, $value, 15, true, self::NAVY);
        $this->p->SetFont('helvetica', '', 6.8);
        $this->p->SetTextColor(...self::MUTED);
        $this->p->SetXY($x + 4, $y + 17);
        $this->p->MultiCell($w - 6, 3, self::t($hint), 0, 'L', false, 1, '', '', true, 0, false, true, 6.2, 'T', true);
    }

    /**
     * Tabela: $cols = [[título, largura, alinhamento], ...]; $rows = linhas de células (texto ou [texto, cor]).
     * Quebra de página repete o cabeçalho. Devolve o Y final.
     */
    private function table(float $y, array $cols, array $rows, string $empty = 'Nada a mostrar.'): float
    {
        $head = function (float $y) use ($cols) {
            $this->p->SetFillColor(...self::NAVY);
            $this->p->Rect(self::L, $y, self::W, 6.5, 'F');
            $x = self::L;
            foreach ($cols as [$t, $w, $al]) {
                $this->txt($x + 1.5, $y + 1.7, $w - 3, $t, 7.2, true, [255, 255, 255], $al);
                $x += $w;
            }
            return $y + 6.5;
        };
        $y = $head($y);
        if (!$rows) {
            $this->txt(self::L + 2, $y + 2.5, self::W - 4, $empty, 8.5, false, self::MUTED);
            return $y + 9;
        }
        foreach ($rows as $i => $row) {
            if ($y > 270) {
                $this->p->AddPage();
                $y = $head(28);
            }
            if ($i % 2 === 0) {
                $this->p->SetFillColor(...self::LIGHT);
                $this->p->Rect(self::L, $y, self::W, 6.4, 'F');
            }
            $x = self::L;
            foreach ($cols as $k => [, $w, $al]) {
                $cell = $row[$k] ?? '';
                [$text, $color, $bold] = is_array($cell) ? [$cell[0], $cell[1] ?? self::NAVY, $cell[2] ?? true] : [$cell, self::NAVY, false];
                $this->txt($x + 1.5, $y + 1.6, $w - 3, (string) $text, 8, $bold, $color, $al);
                $x += $w;
            }
            $y += 6.4;
        }
        $this->p->SetDrawColor(...self::LINE);
        $this->p->Line(self::L, $y, self::L + self::W, $y);
        return $y + 4;
    }

    private static function pct(?float $v): string
    {
        return $v === null ? '-' : number_format($v, 0, ',', '.') . '%';
    }

    public static function pdf(array $d, string $author): string
    {
        return (new self($d, $author))->build();
    }

    private function __construct(array $d, private string $author)
    {
        $this->d = $d;
        $this->p = new ReportPdf('P', 'mm', 'A4', true, 'UTF-8');
        $bytes = false;
        foreach ([dirname(__DIR__) . '/public/img/oak-tree.png'] as $file) {
            if (is_file($file) && ($bytes = @file_get_contents($file)) !== false) {
                break;
            }
        }
        if ($bytes && ($info = @getimagesizefromstring($bytes))) {
            $this->p->logoData = $bytes;
            $this->p->logoRatio = $info[0] / max(1, $info[1]);
        }
    }

    private function build(): string
    {
        $p = $this->p;
        $p->SetCreator('Central de Ajuda');
        $p->SetAuthor($this->author);
        $p->SetTitle('Relatório Executivo da Central de Ajuda');
        $p->SetMargins(self::L, 28, 14);
        $p->SetAutoPageBreak(false);
        $p->footerText = 'Oakmont Group · Central de Ajuda · ' . $this->d['generated'] . ' · ' . self::t($this->author) . ' · Confidencial';
        $p->headerRight = 'Relatório Executivo · ' . $this->d['period'];
        $p->setFontSubsetting(true);
        $this->cover();
        $this->summary();
        $this->deflection();
        $this->gaps();
        $this->health();
        $this->method();
        return $p->Output('relatorio.pdf', 'S');
    }

    private function cover(): void
    {
        $p = $this->p;
        $p->AddPage();
        $p->SetFillColor(...self::NAVY);
        $p->Rect(0, 0, 210, 297, 'F');
        $p->SetFillColor(...self::BLUE);
        $p->Rect(0, 0, 210, 3, 'F');
        if ($p->logoData !== null) {
            $h = 62;
            $p->Image('@' . $p->logoData, 105 - $h * $p->logoRatio / 2, 44, $h * $p->logoRatio, $h, 'PNG', '', '', false, 300);
        }
        $this->txt(0, 124, 210, 'OAKMONT GROUP', 13, true, [148, 163, 184], 'C');
        $p->SetDrawColor(...self::BLUE);
        $p->SetLineWidth(0.6);
        $p->Line(75, 134, 135, 134);
        $this->txt(14, 146, 182, 'Relatório Executivo', 30, true, [255, 255, 255], 'C');
        $this->txt(14, 163, 182, 'Central de Ajuda', 22, false, [255, 255, 255], 'C');
        $this->txt(14, 182, 182, 'Autoatendimento, chamados evitados e saúde da base de conhecimento', 10.5, false, [148, 163, 184], 'C');
        $this->txt(14, 236, 182, 'Período: ' . $this->d['period'] . ' · ' . $this->d['cat'], 10, true, [203, 213, 225], 'C');
        $this->txt(14, 244, 182, 'Gerado em ' . $this->d['generated'], 9, false, [148, 163, 184], 'C');
        $this->txt(14, 251, 182, 'Preparado por ' . $this->author, 9, false, [148, 163, 184], 'C');
        $this->txt(14, 280, 182, 'Documento confidencial · uso interno · Central de Ajuda', 8, false, [100, 116, 139], 'C');
    }

    private function summary(): void
    {
        $k = $this->d['k'];
        $y = $this->page('1. Sumário executivo');
        $y = $this->h2($y, 'Indicadores do período');
        $w = (self::W - 8) / 3;
        $tiles = [
            ['Taxa de desvio', self::pct($k['deflection']), $k['deflected'] . ' resolvidos pela base x ' . $k['ticket'] . ' chamados', self::GREEN],
            ['Chamados evitados', (string) $k['deflected'], 'o usuário confirmou que resolveu', self::GREEN],
            ['Chamados pela Central', (string) $k['ticket'], 'formulário guiado e assistente', self::BLUE],
            ['Buscas sem resultado', self::pct($k['empty_rate']), $k['search_empty'] . ' de ' . $k['searches'] . ' buscas', self::RED],
            ['Artigos úteis', self::pct($k['helpful_rate']), $k['helpful'] . ' ajudou x ' . $k['not_helpful'] . ' não ajudou', self::AMBER],
            ['Sugestão de categoria aceita', self::pct($k['accept_rate']), $k['cat_suggested'] . ' sugestões mostradas', [139, 92, 246]],
            ['Conversas no assistente', (string) $k['conversations'], $k['assist'] . ' perguntas', [99, 102, 241]],
            ['Leituras de artigos', (string) $k['view'], 'no período', [6, 182, 212]],
            ['Artigos publicados', (string) $k['published'], $k['overdue'] . ' com revalidação vencida', [20, 184, 166]],
        ];
        foreach ($tiles as $i => [$l, $v, $h, $c]) {
            $this->tile(self::L + ($i % 3) * ($w + 4), $y + intdiv($i, 3) * 28, $w, $l, $v, $h, $c);
        }
        $y += 3 * 28 + 4;
        $y = $this->h2($y, 'Principais destaques');
        $hl = [];
        $hl[] = $k['deflection'] !== null
            ? 'De cada 100 pessoas que chegaram a uma solução ou a um chamado pela Central, ' . round($k['deflection']) . ' resolveram sozinhas (' . $k['deflected'] . ' chamados evitados).'
            : 'Ainda não há chamados evitados nem abertos pela Central no período.';
        if ($k['searches']) {
            $hl[] = $k['searches'] . ' buscas feitas; ' . self::pct($k['empty_rate']) . ' não encontraram nada. Essas buscas mostram o que falta na base (seção 3).';
        }
        if ($k['cat_suggested']) {
            $hl[] = 'O formulário sugeriu outra categoria ' . $k['cat_suggested'] . ' vez(es); ' . self::pct($k['accept_rate']) . ' das sugestões foram aceitas, o que reduz reclassificação pelo atendimento.';
        }
        if ($k['overdue']) {
            $hl[] = $k['overdue'] . ' artigo(s) publicados estão com a revalidação vencida e precisam de confirmação do responsável (seção 4).';
        }
        if ($k['not_helpful'] > $k['helpful'] && $k['not_helpful'] >= 5) {
            $hl[] = 'Há mais avaliações "não ajudou" do que "ajudou": revise os artigos listados na seção 3.';
        }
        foreach ($hl as $t) {
            $this->p->SetFillColor(...self::BLUE);
            $this->p->Rect(self::L + 1, $y + 1.6, 1.4, 1.4, 'F');
            $y = $this->para(self::L + 5, $y, self::W - 5, $t, 9.5) + 2;
        }
    }

    private function deflection(): void
    {
        $y = $this->page('2. Desvio de chamados');
        $y = $this->h2($y, 'Resolvidos pela base x chamados abertos, por dia');
        $days = $this->d['daily'];
        $max = max(1, ...array_map(fn ($d) => max($d['deflected'], $d['ticket']), array_values($days)));
        $n = max(1, count($days));
        $h = 55;
        $base = $y + $h;
        $this->p->SetDrawColor(...self::LINE);
        $this->p->Line(self::L, $base, self::L + self::W, $base);
        $slot = self::W / $n;
        $bw = max(0.6, min(4, $slot / 2.6));
        $i = 0;
        foreach ($days as $day => $d) {
            $x = self::L + $i * $slot + 0.5;
            if ($d['deflected']) {
                $hh = $d['deflected'] / $max * ($h - 4);
                $this->p->SetFillColor(...self::GREEN);
                $this->p->Rect($x, $base - $hh, $bw, $hh, 'F');
            }
            if ($d['ticket']) {
                $hh = $d['ticket'] / $max * ($h - 4);
                $this->p->SetFillColor(...self::BLUE);
                $this->p->Rect($x + $bw + 0.3, $base - $hh, $bw, $hh, 'F');
            }
            if ($i % max(1, (int) ceil($n / 8)) === 0) {
                $this->txt($x - 2, $base + 1.5, 14, date('d/m', strtotime($day)), 6.5, false, self::MUTED);
            }
            $i++;
        }
        $this->txt(self::L, $y - 1, 20, (string) $max, 6.5, false, self::MUTED);
        $y = $base + 8;
        $this->p->SetFillColor(...self::GREEN);
        $this->p->Rect(self::L, $y + 0.6, 3, 3, 'F');
        $this->txt(self::L + 4, $y, 60, 'Resolvidos pela base', 8, false, self::MUTED);
        $this->p->SetFillColor(...self::BLUE);
        $this->p->Rect(self::L + 50, $y + 0.6, 3, 3, 'F');
        $this->txt(self::L + 54, $y, 60, 'Chamados abertos pela Central', 8, false, self::MUTED);
        $y += 10;

        $y = $this->h2($y, 'Por assunto');
        $rows = [];
        foreach ($this->d['byCat'] as $cid => $v) {
            $c = Category::get((int) $cid);
            $dd = (int) ($v['deflected'] ?? 0);
            $t = (int) ($v['ticket'] ?? 0);
            $rows[] = [$c ? $c['name'] : 'Sem assunto', [(string) $dd, self::GREEN], (string) $t, [($dd + $t) ? round($dd / ($dd + $t) * 100) . '%' : '-', self::NAVY]];
        }
        $y = $this->table($y, [['Assunto', 102, 'L'], ['Evitados', 26, 'R'], ['Abertos', 26, 'R'], ['Desvio', 28, 'R']], $rows, 'Sem chamados nem resoluções no período.');

        $y = $this->h2($y + 2, 'Artigos que mais evitaram chamados');
        $rows = array_map(fn ($a) => [$a['title'], Category::pathName((int) $a['categories_id']), [(string) $a['n'], self::GREEN]], $this->d['topDefl']);
        $this->table($y, [['Artigo', 100, 'L'], ['Assunto', 62, 'L'], ['Evitados', 20, 'R']], $rows, 'Nenhum chamado evitado no período.');
    }

    private function gaps(): void
    {
        $y = $this->page('3. Lacunas da base');
        $y = $this->para(self::L, $y, self::W, 'Buscas que não encontraram nenhum artigo. Cada linha é um candidato a artigo novo ou a um grupo de sinônimos (quando o artigo existe, mas com outras palavras).', 9, self::MUTED) + 3;
        $rows = array_map(fn ($g) => ['"' . $g['query'] . '"', (string) count($g['users']), [$g['n'] . 'x', self::RED], date('d/m/Y', strtotime($g['last']))], $this->d['gaps']);
        $y = $this->table($y, [['Busca', 112, 'L'], ['Pessoas', 22, 'R'], ['Vezes', 20, 'R'], ['Última', 28, 'R']], $rows, 'Todas as buscas encontraram algum artigo.');
        if ($y > 220) {
            $y = $this->page('3. Lacunas da base (continuação)');
        }
        $y = $this->h2($y + 2, 'Artigos com mais "não ajudou" (revisar o texto)');
        $rows = array_map(fn ($a) => [$a['title'], Ui::userName((int) $a['owner_users_id']), [(string) $a['n'], self::RED], (string) $a['helpful_yes']], $this->d['bad']);
        $this->table($y, [['Artigo', 100, 'L'], ['Responsável', 46, 'L'], ['Não', 16, 'R'], ['Sim (total)', 20, 'R']], $rows, 'Nenhuma avaliação negativa no período.');
    }

    private function health(): void
    {
        $y = $this->page('4. Saúde da base');
        $y = $this->h2($y, 'Revalidação vencida');
        $rows = array_map(fn ($a) => [$a['title'], Ui::userName((int) $a['owner_users_id']), [self::dt($a['review_at']), self::RED], (string) $a['views']], $this->d['overdue']);
        $y = $this->table($y, [['Artigo', 100, 'L'], ['Responsável', 44, 'L'], ['Venceu em', 22, 'R'], ['Leituras', 16, 'R']], $rows, 'Nenhum artigo com revalidação vencida.');
        if ($y > 200) {
            $y = $this->page('4. Saúde da base (continuação)');
        }
        $y = $this->h2($y + 2, 'Mais lidos no período');
        $rows = array_map(fn ($a) => [$a['title'], Category::pathName((int) $a['categories_id']), (string) $a['n']], $this->d['topViews']);
        $this->table($y, [['Artigo', 100, 'L'], ['Assunto', 62, 'L'], ['Leituras', 20, 'R']], $rows, 'Nenhuma leitura no período.');
    }

    private function method(): void
    {
        $y = $this->page('5. Como os números são calculados');
        $items = [
            'Chamado evitado: o usuário clicou em "Sim, resolveu" em um artigo ou em "Resolveu" no assistente.',
            'Chamado pela Central: aberto pelo formulário guiado ou a partir de uma conversa com o assistente.',
            'Taxa de desvio: evitados / (evitados + chamados pela Central). Chamados abertos fora da Central não entram na conta.',
            'Busca sem resultado: busca no portal ou no aviso dos formulários nativos que não encontrou artigo (a busca ao vivo é agrupada: "imp", "impre" e "impressora" contam uma vez).',
            'Sugestão de categoria: o classificador aprende com os chamados solucionados (os reclassificados pelo técnico valem em dobro), com as categorias do portal e com os artigos. "Aceita" = o usuário trocou para a categoria sugerida.',
            'Revalidação: todo artigo publicado tem uma data para o responsável confirmar que continua certo; vencida, entra aqui e pode ser escalonada pelo plugin Escalations.',
        ];
        foreach ($items as $t) {
            $this->p->SetFillColor(...self::BLUE);
            $this->p->Rect(self::L + 1, $y + 1.6, 1.4, 1.4, 'F');
            $y = $this->para(self::L + 5, $y, self::W - 5, $t, 9.5) + 2.5;
        }
    }
}
