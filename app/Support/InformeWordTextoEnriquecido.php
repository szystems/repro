<?php

namespace App\Support;

/**
 * Pasa al Word la negrita y el fondo amarillo que el evaluador marca
 * en la columna Observaciones del preliminar. El resto del informe sigue en texto plano.
 */
class InformeWordTextoEnriquecido
{
    public static function observacionesDesdePreliminar(?string $html): ?string
    {
        if ($html === null || stripos($html, 'observacion') === false) {
            return null;
        }

        $interno = self::htmlColumnaObservaciones($html);
        if ($interno === null || ! self::tieneMarcas($interno)) {
            return null;
        }

        $plano = trim(html_entity_decode(strip_tags(str_replace(
            ['<br>', '<br/>', '<br />'],
            "\n",
            $interno
        )), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($plano === '' || $plano === '—') {
            return null;
        }

        return $interno;
    }

    public static function tieneMarcas(string $html): bool
    {
        if (preg_match('/<(?:b|strong)\b/i', $html) === 1
            || preg_match('/font-weight\s*:\s*(?:bold|[7-9]00)\b/i', $html) === 1) {
            return true;
        }

        if (preg_match_all('/background-color\s*:\s*([^;"\']+)/i', $html, $colores) < 1) {
            return false;
        }

        foreach ($colores[1] as $color) {
            if (self::esAmarillo($color)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<list<array{texto: string, negrita: bool, amarillo: bool}>>
     */
    public static function parrafos(string $html): array
    {
        $documento = new \DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        $raiz = $documento->getElementsByTagName('div')->item(0);
        if (! $raiz instanceof \DOMElement) {
            return [];
        }

        $parrafos = [];
        $actual = [];
        self::recorrer($raiz, false, false, $actual, $parrafos);
        if ($actual !== []) {
            $parrafos[] = $actual;
        }

        $parrafos = array_values(array_filter(
            $parrafos,
            static fn (array $runs): bool => $runs !== []
        ));

        return $parrafos !== [] ? $parrafos : [[]];
    }

    private static function htmlColumnaObservaciones(string $html): ?string
    {
        $documento = new \DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        $tablas = $documento->getElementsByTagName('table');
        if ($tablas->length === 0) {
            return null;
        }

        $partes = [];
        foreach ($tablas as $tabla) {
            if (! $tabla instanceof \DOMElement) {
                continue;
            }
            $filas = $tabla->getElementsByTagName('tr');
            $columna = null;
            $esEncabezado = true;
            foreach ($filas as $fila) {
                if (! $fila instanceof \DOMElement) {
                    continue;
                }
                $celdas = [];
                foreach ($fila->childNodes as $nodo) {
                    if ($nodo instanceof \DOMElement && in_array(strtolower($nodo->tagName), ['td', 'th'], true)) {
                        $celdas[] = $nodo;
                    }
                }
                if ($celdas === []) {
                    continue;
                }
                if ($esEncabezado) {
                    $esEncabezado = false;
                    foreach ($celdas as $indice => $celda) {
                        $texto = trim(preg_replace('/\s+/u', ' ', $celda->textContent) ?? '');
                        if (preg_match('/^observaciones\b/iu', $texto) === 1) {
                            $columna = $indice;
                            break;
                        }
                    }
                    if ($columna === null) {
                        break;
                    }

                    continue;
                }
                if (! isset($celdas[$columna])) {
                    continue;
                }
                $interno = '';
                foreach ($celdas[$columna]->childNodes as $hijo) {
                    $interno .= $documento->saveHTML($hijo);
                }
                if (trim(strip_tags($interno)) !== '') {
                    $partes[] = $interno;
                }
            }
        }

        return $partes === [] ? null : implode('<br>', $partes);
    }

    /**
     * @param  list<array{texto: string, negrita: bool, amarillo: bool}>  $actual
     * @param  list<list<array{texto: string, negrita: bool, amarillo: bool}>>  $parrafos
     */
    private static function recorrer(\DOMNode $nodo, bool $negrita, bool $amarillo, array &$actual, array &$parrafos): void
    {
        if ($nodo instanceof \DOMText) {
            if ($nodo->nodeValue !== '') {
                self::agregarRun($actual, $nodo->nodeValue, $negrita, $amarillo);
            }

            return;
        }

        if (! $nodo instanceof \DOMElement) {
            foreach ($nodo->childNodes as $hijo) {
                self::recorrer($hijo, $negrita, $amarillo, $actual, $parrafos);
            }

            return;
        }

        $etiqueta = strtolower($nodo->tagName);
        if (in_array($etiqueta, ['script', 'style'], true)) {
            return;
        }

        $negrita = $negrita || in_array($etiqueta, ['b', 'strong'], true);
        $estilo = $nodo->getAttribute('style');
        if (preg_match('/font-weight\s*:\s*(?:bold|[7-9]00)\b/i', $estilo) === 1) {
            $negrita = true;
        }
        if (preg_match('/background-color\s*:\s*([^;]+)/i', $estilo, $color) === 1 && self::esAmarillo($color[1])) {
            $amarillo = true;
        }

        if ($etiqueta === 'br') {
            $parrafos[] = $actual;
            $actual = [];

            return;
        }

        if (in_array($etiqueta, ['p', 'div', 'li', 'tr'], true)) {
            if ($actual !== []) {
                $parrafos[] = $actual;
                $actual = [];
            }
            foreach ($nodo->childNodes as $hijo) {
                self::recorrer($hijo, $negrita, $amarillo, $actual, $parrafos);
            }
            if ($actual !== []) {
                $parrafos[] = $actual;
                $actual = [];
            }

            return;
        }

        foreach ($nodo->childNodes as $hijo) {
            self::recorrer($hijo, $negrita, $amarillo, $actual, $parrafos);
        }
    }

    /**
     * @param  list<array{texto: string, negrita: bool, amarillo: bool}>  $actual
     */
    private static function agregarRun(array &$actual, string $texto, bool $negrita, bool $amarillo): void
    {
        $ultimo = array_key_last($actual);
        if ($ultimo !== null && $actual[$ultimo]['negrita'] === $negrita && $actual[$ultimo]['amarillo'] === $amarillo) {
            $actual[$ultimo]['texto'] .= $texto;

            return;
        }

        $actual[] = ['texto' => $texto, 'negrita' => $negrita, 'amarillo' => $amarillo];
    }

    public static function colorEsAmarillo(string $color): bool
    {
        return self::esAmarillo($color);
    }

    private static function esAmarillo(string $color): bool
    {
        $color = strtolower(str_replace(' ', '', trim($color)));
        if (in_array($color, ['yellow', '#ff0', '#ffff00', '#ffff00ff'], true)) {
            return true;
        }

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color, $hex) === 1) {
            $valor = $hex[1];
            if (strlen($valor) === 3) {
                $valor = $valor[0].$valor[0].$valor[1].$valor[1].$valor[2].$valor[2];
            }
            $rojo = hexdec(substr($valor, 0, 2));
            $verde = hexdec(substr($valor, 2, 2));
            $azul = hexdec(substr($valor, 4, 2));

            return $rojo >= 240 && $verde >= 240 && $azul <= 40;
        }

        if (preg_match('/^rgba?\((\d+),(\d+),(\d+)/', $color, $rgb) === 1) {
            return (int) $rgb[1] >= 240 && (int) $rgb[2] >= 240 && (int) $rgb[3] <= 40;
        }

        return false;
    }
}
