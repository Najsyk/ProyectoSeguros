<?php
// Generador de PDF con diseño (rectángulos, colores y texto Helvetica) sin librerías externas.
// Las coordenadas están en puntos y el origen es la esquina superior izquierda (A4 vertical: 595 x 842).
// Lo usa descargar_poliza.php. Los textos se pasan en UTF-8.
class PdfPoliza {
    public const ANCHO = 595.28;
    public const ALTO = 841.89;

    // Anchos de los caracteres ASCII 32..126 (Helvetica y Helvetica-Bold, en milésimas de punto) para poder alinear y cortar líneas
    private const ANCHOS_R = '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584';
    private const ANCHOS_B = '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584';

    private static ?array $tablaR = null;
    private static ?array $tablaB = null;

    private array $paginas = [];
    private string $c = '';
    private bool $abierta = false;
    private string $pie;

    public function __construct(string $pie = '') {
        $this->pie = $pie;
    }

    // ---------- Utilidades ----------
    private static function cp(string $s): string {
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    private static function esc(string $s): string {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private static function rgb(string $hex): string {
        $hex = ltrim($hex, '#');
        return sprintf('%F %F %F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }

    private static function tabla(bool $negrita): array {
        if ($negrita) {
            if (self::$tablaB === null) self::$tablaB = array_map('intval', explode(' ', self::ANCHOS_B));
            return self::$tablaB;
        }
        if (self::$tablaR === null) self::$tablaR = array_map('intval', explode(' ', self::ANCHOS_R));
        return self::$tablaR;
    }

    // Ancho de los caracteres que no son ASCII (ya en Windows-1252): acentos, ñ, °, viñeta...
    private static function anchoExtra(int $o): int {
        static $m = [0xE1 => 556, 0xE9 => 556, 0xED => 278, 0xF3 => 556, 0xFA => 556, 0xF1 => 556, 0xFC => 556,
                     0xC1 => 667, 0xC9 => 667, 0xCD => 278, 0xD3 => 778, 0xDA => 722, 0xD1 => 722, 0xDC => 722,
                     0xE3 => 556, 0xC3 => 667, 0xE7 => 500, 0xC7 => 722, 0xEA => 556,
                     0xB0 => 400, 0xB7 => 278, 0xBA => 365, 0xAA => 370, 0xBF => 611, 0xA1 => 333, 0x85 => 1000, 0x95 => 350, 0x96 => 556, 0x97 => 1000];
        return $m[$o] ?? 556;
    }

    public function ancho(string $t, float $size, bool $negrita = false): float {
        $s = self::cp($t);
        $tab = self::tabla($negrita);
        $w = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $o = ord($s[$i]);
            $w += ($o >= 32 && $o <= 126) ? $tab[$o - 32] : self::anchoExtra($o);
        }
        return $w * $size / 1000;
    }

    // Corta el texto con «…» si no entra en el ancho indicado
    public function ajustar(string $t, float $w, float $size, bool $negrita = false): string {
        if ($this->ancho($t, $size, $negrita) <= $w) return $t;
        while ($t !== '' && $this->ancho($t . '…', $size, $negrita) > $w) $t = mb_substr($t, 0, -1);
        return $t . '…';
    }

    // Parte un texto en renglones que entren en el ancho indicado
    public function lineas(string $t, float $w, float $size = 9, bool $negrita = false): array {
        $out = [];
        foreach (preg_split('/\R/u', $t) as $parrafo) {
            $linea = '';
            foreach (preg_split('/\s+/u', trim($parrafo)) as $pal) {
                if ($pal === '') continue;
                $prueba = $linea === '' ? $pal : $linea . ' ' . $pal;
                if ($linea !== '' && $this->ancho($prueba, $size, $negrita) > $w) {
                    $out[] = $linea;
                    $linea = $pal;
                } else {
                    $linea = $prueba;
                }
            }
            $out[] = $linea;
        }
        return $out;
    }

    // ---------- Dibujo ----------
    public function nuevaPagina(): void {
        if ($this->abierta) $this->paginas[] = $this->c;
        $this->c = '';
        $this->abierta = true;
    }

    public function rect(float $x, float $y, float $w, float $h, ?string $relleno = null, ?string $borde = null, float $grosor = 0.5): void {
        if ($relleno === null && $borde === null) return;
        if ($relleno !== null) $this->c .= self::rgb($relleno) . " rg\n";
        if ($borde !== null) $this->c .= self::rgb($borde) . " RG\n" . sprintf('%.2F', $grosor) . " w\n";
        $op = ($relleno !== null && $borde !== null) ? 'B' : ($relleno !== null ? 'f' : 'S');
        $this->c .= sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, self::ALTO - $y - $h, $w, $h, $op);
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, string $color = '#000000', float $grosor = 0.5, bool $guion = false): void {
        $this->c .= self::rgb($color) . " RG\n" . sprintf('%.2F', $grosor) . " w\n";
        if ($guion) $this->c .= "[4 3] 0 d\n";
        $this->c .= sprintf("%.2F %.2F m %.2F %.2F l S\n", $x1, self::ALTO - $y1, $x2, self::ALTO - $y2);
        if ($guion) $this->c .= "[] 0 d\n";
    }

    // $y es la línea base del texto (distancia desde arriba). $align: 'L' izquierda, 'C' centrado o 'R' derecha dentro de [$x, $x + $w]
    public function texto(float $x, float $y, string $t, float $size = 9, bool $negrita = false, string $color = '#000000', string $align = 'L', float $w = 0): void {
        if ($t === '') return;
        if ($align !== 'L') {
            $tw = $this->ancho($t, $size, $negrita);
            $x += ($align === 'C') ? ($w - $tw) / 2 : ($w - $tw);
        }
        $this->c .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $negrita ? 'F2' : 'F1', $size, self::rgb($color), $x, self::ALTO - $y, self::esc(self::cp($t)));
    }

    // Párrafo con saltos de línea automáticos. Devuelve la línea base donde seguiría el próximo renglón.
    public function parrafo(float $x, float $y, float $w, string $t, float $size = 9, bool $negrita = false, string $color = '#000000', ?float $interlineado = null): float {
        $lead = $interlineado ?? $size * 1.25;
        foreach ($this->lineas($t, $w, $size, $negrita) as $l) {
            $this->texto($x, $y, $l, $size, $negrita, $color);
            $y += $lead;
        }
        return $y;
    }

    // ---------- Salida ----------
    public function salida(): string {
        $pags = $this->paginas;
        if ($this->abierta) $pags[] = $this->c;
        $n = count($pags);

        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $n; $i++) $kids[] = (5 + 2 * $i) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        for ($i = 0; $i < $n; $i++) {
            $textoPie = $this->pie . '  -  Página ' . ($i + 1) . ' de ' . $n;
            $x = (self::ANCHO - $this->ancho($textoPie, 7.5)) / 2;
            $pie = sprintf("BT /F1 7.5 Tf 0.45 0.45 0.45 rg %.2F 24 Td (%s) Tj ET\n", $x, self::esc(self::cp($textoPie)));
            $contenido = $pags[$i] . $pie;
            $objs[5 + 2 * $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . (6 + 2 * $i) . ' 0 R >>';
            $objs[6 + 2 * $i] = '<< /Length ' . strlen($contenido) . " >>\nstream\n" . $contenido . "endstream";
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
