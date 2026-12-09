<?php

namespace App\Support;

/**
 * Negrita y resaltado amarillo de la redacción del informe Word.
 * El texto plano que ya estaba guardado se deja igual.
 */
class InformeRedaccionHtml
{
    /** @return list<string> */
    public static function secciones(): array
    {
        $secciones = [];
        foreach (InformeWordBloquesEvaluador::BLOQUES as $bloque) {
            $secciones[] = $bloque['slug'];
        }
        $secciones[] = InformeWordBloquesEvaluador::NOTA_OBSERVACIONES;
        $secciones[] = InformeWordBloquesEvaluador::NOTA_RECOMENDACIONES;

        return $secciones;
    }

    public static function esHtml(string $texto): bool
    {
        return preg_match('/<\/?[a-z][a-z0-9]*\b/i', $texto) === 1;
    }

    public static function sanitizar(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $html = trim(str_replace("\0", '', $html));
        if ($html === '') {
            return null;
        }

        if (! self::esHtml($html)) {
            return $html;
        }

        $documento = new \DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML(
            '<?xml encoding="UTF-8"><div id="repro-raiz">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        $raiz = $documento->getElementsByTagName('div')->item(0);
        if (! $raiz instanceof \DOMElement) {
            $plano = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $plano !== '' ? $plano : null;
        }

        $bloques = self::hijosABloques($raiz);
        if ($bloques === []) {
            return null;
        }

        return implode('', $bloques);
    }

    /** HTML listo para mostrar en el editor o en la ficha. */
    public static function htmlVisible(string $valor): string
    {
        $limpio = self::sanitizar($valor);
        if ($limpio === null || $limpio === '') {
            return '';
        }

        if (! self::esHtml($limpio)) {
            return nl2br(e($limpio), false);
        }

        return $limpio;
    }

    public static function aTextoPlano(string $html): string
    {
        if (! self::esHtml($html)) {
            return $html;
        }

        $conSaltos = preg_replace('/<(?:br\s*\/?|\/p|\/div|\/li)\s*>/i', "\n", $html) ?? $html;
        $plano = html_entity_decode(strip_tags($conSaltos), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plano = preg_replace("/[ \t]+\n/u", "\n", $plano) ?? $plano;
        $plano = preg_replace("/\n{3,}/u", "\n\n", $plano) ?? $plano;

        return trim($plano);
    }

    /**
     * @return list<string>
     */
    public static function lineas(string $texto): array
    {
        $texto = trim($texto);
        if ($texto === '' || $texto === '—') {
            return ['—'];
        }

        $lineas = preg_split("/\r\n|\r|\n/", $texto) ?: [];
        $lineas = array_values(array_filter(array_map(
            static fn (string $linea): string => trim($linea),
            $lineas
        ), static fn (string $linea): bool => $linea !== ''));

        return $lineas !== [] ? $lineas : ['—'];
    }

    /**
     * @return list<string>
     */
    private static function hijosABloques(\DOMNode $padre): array
    {
        $bloques = [];
        $inline = '';
        $vaciar = static function () use (&$inline, &$bloques): void {
            $plano = trim(html_entity_decode(strip_tags(str_replace(
                ['<br>', '<br/>', '<br />'],
                ' ',
                $inline
            )), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plano !== '') {
                $bloques[] = '<p>'.$inline.'</p>';
            }
            $inline = '';
        };

        foreach ($padre->childNodes as $hijo) {
            if ($hijo instanceof \DOMElement && self::esBloque(strtolower($hijo->tagName))) {
                $vaciar();
                foreach (self::hijosABloques($hijo) as $bloque) {
                    $bloques[] = $bloque;
                }

                continue;
            }

            if ($hijo instanceof \DOMElement && strtolower($hijo->tagName) === 'br') {
                $vaciar();

                continue;
            }

            $inline .= self::inlineDe($hijo);
        }

        $vaciar();

        return $bloques;
    }

    private static function esBloque(string $etiqueta): bool
    {
        return in_array($etiqueta, [
            'p', 'div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'ul', 'ol', 'table', 'blockquote', 'tr',
        ], true);
    }

    private static function inlineDe(\DOMNode $nodo): string
    {
        if ($nodo instanceof \DOMText) {
            return htmlspecialchars($nodo->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (! $nodo instanceof \DOMElement) {
            return '';
        }

        $etiqueta = strtolower($nodo->tagName);
        if (in_array($etiqueta, ['script', 'style', 'img', 'iframe', 'object', 'svg'], true)) {
            return '';
        }

        if ($etiqueta === 'br') {
            return '<br>';
        }

        $interno = '';
        foreach ($nodo->childNodes as $hijo) {
            $interno .= self::inlineDe($hijo);
        }

        if ($interno === '' || trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], '', $interno))) === '') {
            return $etiqueta === 'br' ? '<br>' : '';
        }

        if (in_array($etiqueta, ['b', 'strong'], true) || self::tieneNegrita($nodo)) {
            $interno = '<strong>'.$interno.'</strong>';
        }

        if (self::tieneAmarillo($nodo)) {
            $interno = '<span style="background-color:#ffff00">'.$interno.'</span>';
        }

        return $interno;
    }

    private static function tieneNegrita(\DOMElement $nodo): bool
    {
        return preg_match('/font-weight\s*:\s*(?:bold|[7-9]00)\b/i', $nodo->getAttribute('style')) === 1;
    }

    private static function tieneAmarillo(\DOMElement $nodo): bool
    {
        $estilo = $nodo->getAttribute('style');
        if (preg_match('/background(?:-color)?\s*:\s*([^;]+)/i', $estilo, $color) !== 1) {
            return false;
        }

        return InformeWordTextoEnriquecido::colorEsAmarillo($color[1]);
    }
}
