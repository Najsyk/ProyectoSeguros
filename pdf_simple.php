<?php
// Generador de PDF mínimo (texto y tablas en fuente monoespaciada). No necesita librerías externas.
class PdfSimple {
    private array $paginas = [];
    private string $actual = '';
    private float $y = 0;
    private float $ancho = 842;     // A4 apaisado
    private float $alto = 595;
    private float $margen = 36;
    private string $titulo;

    public function __construct(string $titulo = '') {
        $this->titulo = $titulo;
        $this->y = $this->alto - $this->margen;
    }

    private function codificar(string $s): string {
        $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private function nuevaPagina(): void {
        $this->paginas[] = $this->actual;
        $this->actual = '';
        $this->y = $this->alto - $this->margen;
    }

    private function maxChars(int $tam): int {
        return (int)floor(($this->ancho - 2 * $this->margen) / (0.6 * $tam));
    }

    private function escribir(string $t, bool $negrita, int $tam): void {
        if ($this->y < $this->margen + 18) $this->nuevaPagina();
        $this->actual .= sprintf("BT /%s %d Tf %.2f %.2f Td (%s) Tj ET\n", $negrita ? 'F2' : 'F1', $tam, $this->margen, $this->y, $this->codificar($t));
        $this->y -= $tam + 4;
    }

    public function linea(string $t, bool $negrita = false, int $tam = 9): void {
        $max = $this->maxChars($tam);
        foreach (explode("\n", $t) as $p) {
            if ($p === '') { $this->escribir('', $negrita, $tam); continue; }
            while (mb_strlen($p) > $max) {
                $this->escribir(mb_substr($p, 0, $max), $negrita, $tam);
                $p = mb_substr($p, $max);
            }
            $this->escribir($p, $negrita, $tam);
        }
    }

    public function espacio(int $puntos = 8): void { $this->y -= $puntos; }

    // $anchos: ancho de cada columna en caracteres (la suma debe entrar en la hoja)
    public function tabla(array $cabeceras, array $filas, array $anchos, int $tam = 8): void {
        $dar = function (array $celdas) use ($anchos): string {
            $l = '';
            foreach ($anchos as $i => $w) {
                $v = str_replace(["\r", "\n"], ' ', (string)($celdas[$i] ?? ''));
                if (mb_strlen($v) > $w - 1) $v = mb_substr($v, 0, $w - 2) . '…';
                $l .= $v . str_repeat(' ', $w - mb_strlen($v));
            }
            return rtrim($l);
        };
        $encabezado = function () use ($cabeceras, $dar, $anchos, $tam): void {
            $this->escribir($dar($cabeceras), true, $tam);
            $this->escribir(str_repeat('-', array_sum($anchos)), false, $tam);
        };
        $encabezado();
        if (!$filas) { $this->escribir('(sin datos)', false, $tam); return; }
        foreach ($filas as $f) {
            if ($this->y < $this->margen + 18 + ($tam + 4) * 2) { $this->nuevaPagina(); $encabezado(); }
            $this->escribir($dar($f), false, $tam);
        }
    }

    public function salida(): string {
        $paginas = $this->paginas;
        $paginas[] = $this->actual;
        $n = count($paginas);

        $objs = [];
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];
        for ($i = 0; $i < $n; $i++) $kids[] = (5 + 2 * $i) . " 0 R";
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count $n >>";
        $objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";
        $objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>";
        for ($i = 0; $i < $n; $i++) {
            $pie = sprintf("BT /F1 8 Tf %.2f 20 Td (%s) Tj ET\n", $this->margen, $this->codificar($this->titulo . '  -  Página ' . ($i + 1) . ' de ' . $n));
            $contenido = $paginas[$i] . $pie;
            $objs[5 + 2 * $i] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->ancho} {$this->alto}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents " . (6 + 2 * $i) . " 0 R >>";
            $objs[6 + 2 * $i] = "<< /Length " . strlen($contenido) . " >>\nstream\n" . $contenido . "endstream";
        }

        ksort($objs);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $num => $cont) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "$num 0 obj\n$cont\nendobj\n";
        }
        $xref = strlen($pdf);
        $total = count($objs) + 1;
        $pdf .= "xref\n0 $total\n0000000000 65535 f \n";
        foreach ($objs as $num => $_) $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        $pdf .= "trailer\n<< /Size $total /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
?>
