<?php
/**
 * modules/7_reports/api/ReporteEjecutivoPdf.php
 *
 * Generador mínimo de PDF 1.4 para reportes ejecutivos de ventas y entregas (HU15).
 * Sin librerías externas ni Composer (cumple agents.md).
 */

final class ReporteEjecutivoPdf
{
    private const ANCHO_PAGINA = 595.28;
    private const ALTO_PAGINA = 841.89;
    private const MARGEN = 48.0;
    private const ANCHO_UTIL = 499.28;

    /** @var array<int, string> */
    private array $paginas = [];
    private string $contenido = '';
    private float $y;
    private bool $paginaIniciada = false;

    public function __construct(private string $titulo = 'Reporte de pedidos y ventas')
    {
        $this->y = self::ALTO_PAGINA - self::MARGEN;
    }

    public function agregarTitulo(string $texto, float $tamano = 18): void
    {
        $this->agregarTexto($texto, $tamano, true, 10);
    }

    public function agregarSubtitulo(string $texto): void
    {
        $this->agregarTexto($texto, 11, false, 12);
    }

    public function agregarTexto(
        string $texto,
        float $tamano = 9.5,
        bool $negrita = false,
        float $espacioDespues = 5
    ): void {
        $this->asegurarPagina();
        $maximo = max(24, (int)floor(self::ANCHO_UTIL / ($tamano * 0.5)));
        $lineas = explode("\n", wordwrap($texto, $maximo, "\n", true));

        foreach ($lineas as $linea) {
            if ($this->y - $tamano < self::MARGEN) {
                $this->nuevaPagina();
            }
            $this->escribirLinea($linea, $tamano, $negrita, self::MARGEN, $this->y);
            $this->y -= $tamano * 1.35;
        }

        $this->y -= $espacioDespues;
    }

    public function agregarCampo(string $etiqueta, string $valor, bool $destacado = false): void
    {
        $this->asegurarPagina();
        $tamano = $destacado ? 10.5 : 9.5;

        if ($this->y - $tamano < self::MARGEN) {
            $this->nuevaPagina();
        }

        $anchoValor = $this->anchoTexto($valor, $tamano, $destacado);
        $xValor = max(self::MARGEN + 180, self::ANCHO_PAGINA - self::MARGEN - $anchoValor);

        $this->escribirLinea($etiqueta, $tamano, $destacado, self::MARGEN, $this->y);
        $this->escribirLinea($valor, $tamano, $destacado, $xValor, $this->y);
        $this->y -= $tamano * 1.5;
    }

    public function agregarSeparador(float $espacioAntes = 4, float $espacioDespues = 8): void
    {
        $this->asegurarPagina();
        $this->y -= $espacioAntes;

        if ($this->y < self::MARGEN + 10) {
            $this->nuevaPagina();
        }

        $this->contenido .= sprintf(
            "0.65 G 0.6 w %.2F %.2F m %.2F %.2F l S\n",
            self::MARGEN,
            $this->y,
            self::ANCHO_PAGINA - self::MARGEN,
            $this->y
        );
        $this->y -= $espacioDespues;
    }

    public function generar(): string
    {
        $this->cerrarPagina();

        $totalPaginas = count($this->paginas);
        $pieBase = $this->escapar($this->titulo);
        foreach ($this->paginas as $indice => $contenido) {
            $this->paginas[$indice] = $contenido . sprintf(
                "0.4 0.4 0.4 rg BT /F1 8 Tf %.2F 28 Td (%s - Pagina %d de %d) Tj ET\n",
                self::MARGEN,
                $pieBase,
                $indice + 1,
                $totalPaginas
            );
        }

        $numeroFuenteNormal = 3 + $totalPaginas * 2;
        $numeroFuenteNegrita = $numeroFuenteNormal + 1;
        $objetos = [];
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $hijos = [];

        foreach ($this->paginas as $indice => $contenido) {
            $numeroPagina = 3 + $indice * 2;
            $numeroContenido = $numeroPagina + 1;
            $hijos[] = $numeroPagina . ' 0 R';
            $objetos[$numeroPagina] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] '
                . '/Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                self::ANCHO_PAGINA,
                self::ALTO_PAGINA,
                $numeroFuenteNormal,
                $numeroFuenteNegrita,
                $numeroContenido
            );
            $objetos[$numeroContenido] = '<< /Length ' . strlen($contenido) . " >>\nstream\n"
                . $contenido . 'endstream';
        }

        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $hijos) . '] /Count '
            . $totalPaginas . ' >>';
        $objetos[$numeroFuenteNormal] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica '
            . '/Encoding /WinAnsiEncoding >>';
        $objetos[$numeroFuenteNegrita] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold '
            . '/Encoding /WinAnsiEncoding >>';
        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $desplazamientos = [];

        foreach ($objetos as $numero => $objeto) {
            $desplazamientos[$numero] = strlen($pdf);
            $pdf .= $numero . " 0 obj\n" . $objeto . "\nendobj\n";
        }

        $inicioXref = strlen($pdf);
        $totalObjetos = count($objetos);
        $pdf .= "xref\n0 " . ($totalObjetos + 1) . "\n0000000000 65535 f \n";

        for ($numero = 1; $numero <= $totalObjetos; $numero++) {
            $pdf .= sprintf("%010d 00000 n \n", $desplazamientos[$numero]);
        }

        $pdf .= "trailer\n<< /Size " . ($totalObjetos + 1) . " /Root 1 0 R >>\n"
            . "startxref\n" . $inicioXref . "\n%%EOF";

        return $pdf;
    }

    private function asegurarPagina(): void
    {
        if ($this->paginaIniciada) {
            return;
        }
        $this->paginaIniciada = true;
        $this->contenido = '';
        $this->y = self::ALTO_PAGINA - self::MARGEN;
    }

    private function nuevaPagina(): void
    {
        $this->cerrarPagina();
        $this->asegurarPagina();
    }

    private function cerrarPagina(): void
    {
        if (!$this->paginaIniciada) {
            return;
        }
        $this->paginas[] = $this->contenido;
        $this->paginaIniciada = false;
        $this->contenido = '';
    }

    private function escribirLinea(string $texto, float $tamano, bool $negrita, float $x, float $y): void
    {
        $this->contenido .= sprintf(
            "BT 0 0 0 rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $negrita ? 'F2' : 'F1',
            $tamano,
            $x,
            $y,
            $this->escapar($texto)
        );
    }

    private function anchoTexto(string $texto, float $tamano, bool $negrita): float
    {
        return strlen($texto) * $tamano * ($negrita ? 0.54 : 0.5);
    }

    private function escapar(string $texto): string
    {
        $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
        if ($convertido === false) {
            $convertido = preg_replace('/[^\x20-\x7E]/', '?', $texto) ?? $texto;
        }
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $convertido);
    }
}
