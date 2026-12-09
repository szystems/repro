<?php

namespace App\Support;

use App\Models\EvaluadoOrden;

/**
 * Sincroniza la 1ª hoja Word (resultado + observaciones) al informe preliminar del cliente.
 * No pisa ediciones hechas a mano en la ficha de la orden.
 * No registra fecha ni avisa al cliente: eso ocurre solo al pulsar Enviar preliminar.
 */
class InformePreliminarDesdeWord
{
    /** @deprecated usar sincronizarDesdeWord */
    public static function copiarTablaSiPreliminarVacio(EvaluadoOrden $evaluado): void
    {
        self::sincronizarDesdeWord($evaluado);
    }

    public static function sincronizarDesdeWord(EvaluadoOrden $evaluado): void
    {
        $evaluado->refresh();
        if ($evaluado->informe_preliminar_editado_manual) {
            return;
        }

        $html = self::htmlTabla($evaluado);
        if ($html === null) {
            return;
        }

        $evaluado->update([
            'texto_informe_preliminar' => $html,
            'informe_preliminar_editado_manual' => false,
        ]);
    }

    public static function htmlTabla(EvaluadoOrden $evaluado): ?string
    {
        $opciones = InformeWordResultado::opcionesInforme($evaluado);
        $resultado = trim((string) ($evaluado->resultado ?? ''));
        $etiqueta = $opciones[$resultado] ?? '';

        $detalles = InformeWordResultado::detalles($evaluado->id);
        $notas = EvaluadorNotasSupport::mapaPorSeccion($evaluado->id);
        $observaciones = trim((string) ($notas[InformeWordBloquesEvaluador::NOTA_OBSERVACIONES] ?? ''));

        $obsPartes = [];
        // Igual que en el Word: las DI de la tabla + nota manual (si aporta algo distinto).
        if ($resultado === 'no_aprobado') {
            $autoDi = InformeWordPreguntasPoligraficas::textoConclusionDi(
                InformeWordPreguntasPoligraficas::filasGuardadas($evaluado->id)
            );
            $indicacion = InformeWordPreguntasPoligraficas::textoIndicacion($autoDi, $detalles['mentira']);
            if ($indicacion !== '') {
                $obsPartes[] = InformeWordResultado::ETIQUETA_MENTIRA."\n".$indicacion;
            }
        }
        if ($resultado === 'aprobado_excepcion' && $detalles['excepcion'] !== '') {
            $obsPartes[] = InformeWordResultado::ETIQUETA_EXCEPCION.' '.$detalles['excepcion'];
        }
        $obsHtml = [];
        foreach ($obsPartes as $parte) {
            $obsHtml[] = nl2br(e($parte), false);
        }
        if ($observaciones !== '') {
            $obsHtml[] = InformeRedaccionHtml::htmlVisible($observaciones);
        }

        if ($etiqueta === '' && $obsHtml === []) {
            return null;
        }

        $celdaResultado = e($etiqueta !== '' ? $etiqueta : '—');
        $celdaObs = $obsHtml === [] ? '—' : implode('<br>', $obsHtml);

        $th = 'border: 1px solid #6c757d; padding: 6px 8px; min-width: 6rem; background-color: #e9ecef; font-weight: 600;';
        $td = 'border: 1px solid #6c757d; padding: 6px 8px; min-width: 6rem;';

        return '<table style="border-collapse: collapse; width: 100%;">'
            .'<thead><tr>'
            .'<th style="'.$th.'">Resultado:</th>'
            .'<th style="'.$th.'">Observaciones:</th>'
            .'</tr></thead>'
            .'<tbody><tr>'
            .'<td style="'.$td.'">'.$celdaResultado.'</td>'
            .'<td style="'.$td.'">'.$celdaObs.'</td>'
            .'</tr></tbody></table>';
    }
}
