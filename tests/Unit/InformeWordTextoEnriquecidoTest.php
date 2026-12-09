<?php

namespace Tests\Unit;

use App\Support\InformeWordTextoEnriquecido;
use App\Support\InformeWordXml;
use Tests\TestCase;

class InformeWordTextoEnriquecidoTest extends TestCase
{
    public function test_toma_solo_la_columna_de_observaciones_con_negrita_o_amarillo(): void
    {
        $html = '<table><thead><tr><th style="background-color:#e9ecef;font-weight:600;">Resultado:</th>'
            .'<th style="background-color:#e9ecef;font-weight:600;">Observaciones:</th></tr></thead>'
            .'<tbody><tr><td>Aprobado</td><td>Texto <span style="background-color:#ffff00">marcado</span></td></tr></tbody></table>';

        $columna = InformeWordTextoEnriquecido::observacionesDesdePreliminar($html);

        $this->assertNotNull($columna);
        $this->assertStringContainsString('marcado', $columna);
        $this->assertStringNotContainsString('Aprobado', $columna);
        $this->assertStringNotContainsString('Resultado', $columna);
    }

    public function test_sin_marcas_deja_la_nota_del_evaluador_como_fuente(): void
    {
        $html = '<table><tr><th>Observaciones:</th></tr><tr><td>Solo texto</td></tr></table>';

        $this->assertNull(InformeWordTextoEnriquecido::observacionesDesdePreliminar($html));
    }

    public function test_la_celda_de_word_conserva_negrita_amarillo_y_el_ancho(): void
    {
        $celda = '<w:tc><w:tcPr><w:tcW w:w="2400"/></w:tcPr><w:p><w:r><w:t>viejo</w:t></w:r></w:p></w:tc>';
        $nuevo = InformeWordXml::establecerCeldaHtml(
            $celda,
            'Se recomienda <span style="background-color: rgb(255, 255, 0);">validar</span> la <strong>constancia</strong>.'
        );

        $this->assertStringContainsString('w:w="2400"', $nuevo);
        $this->assertStringContainsString('<w:b/>', $nuevo);
        $this->assertStringContainsString('w:val="yellow"', $nuevo);
        $this->assertStringContainsString('validar', $nuevo);
        $this->assertStringContainsString('constancia', $nuevo);
        $this->assertStringNotContainsString('viejo', $nuevo);
        $this->assertStringNotContainsString('<strong>', $nuevo);
    }
}
