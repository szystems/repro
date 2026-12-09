<?php

namespace Tests\Unit;

use App\Support\InformeRedaccionHtml;
use App\Support\InformeWordRelleno;
use App\Support\InformeWordXml;
use Tests\TestCase;

class InformeRedaccionHtmlTest extends TestCase
{
    public function test_el_texto_plano_se_queda_igual(): void
    {
        $this->assertSame("Primera línea\nSegunda", InformeRedaccionHtml::sanitizar("Primera línea\nSegunda"));
        $this->assertNull(InformeRedaccionHtml::sanitizar('   '));
        $this->assertNull(InformeRedaccionHtml::sanitizar('<p><br></p>'));
    }

    public function test_deja_negrita_y_amarillo_y_quita_lo_demas(): void
    {
        $html = '<p>Hola <strong>mundo</strong> '
            .'<span style="background-color: rgb(255, 255, 0);">marcado</span> '
            .'<span style="background-color:red" onclick="alert(1)">rojo</span>'
            .'<script>alert(1)</script></p>';

        $limpio = InformeRedaccionHtml::sanitizar($html);

        $this->assertStringContainsString('<strong>mundo</strong>', (string) $limpio);
        $this->assertStringContainsString('background-color:#ffff00', (string) $limpio);
        $this->assertStringContainsString('marcado', (string) $limpio);
        $this->assertStringContainsString('rojo', (string) $limpio);
        $this->assertStringNotContainsString('script', (string) $limpio);
        $this->assertStringNotContainsString('onclick', (string) $limpio);
        $this->assertStringNotContainsString('background-color:red', (string) $limpio);
        $this->assertSame($limpio, InformeRedaccionHtml::sanitizar($limpio));
    }

    public function test_la_celda_plana_sigue_en_parrafos_sin_marcas(): void
    {
        $celda = '<w:tc><w:tcPr><w:tcW w:w="2400"/></w:tcPr><w:p><w:r><w:t>viejo</w:t></w:r></w:p></w:tc>';

        $nuevo = InformeWordXml::establecerCeldaNarrativa($celda, "Primera\nSegunda");

        $this->assertStringContainsString('w:w="2400"', $nuevo);
        $this->assertStringContainsString('Primera', $nuevo);
        $this->assertStringContainsString('Segunda', $nuevo);
        $this->assertSame(2, substr_count($nuevo, '<w:p>'));
        $this->assertStringNotContainsString('<w:b', $nuevo);
        $this->assertStringNotContainsString('w:val="yellow"', $nuevo);
    }

    public function test_la_celda_html_conserva_negrita_amarillo_y_el_ancho(): void
    {
        $celda = '<w:tc><w:tcPr><w:tcW w:w="2400"/></w:tcPr><w:p><w:r><w:t>viejo</w:t></w:r></w:p></w:tc>';

        $nuevo = InformeWordXml::establecerCeldaNarrativa(
            $celda,
            '<p>Se <strong>recomienda</strong> <span style="background-color:#ffff00">validar</span>.</p>',
            'Observaciones:'
        );

        $this->assertStringContainsString('w:w="2400"', $nuevo);
        $this->assertStringContainsString('Observaciones:', $nuevo);
        $this->assertStringContainsString('<w:b/>', $nuevo);
        $this->assertStringContainsString('w:val="yellow"', $nuevo);
        $this->assertStringContainsString('recomienda', $nuevo);
        $this->assertStringContainsString('validar', $nuevo);
        $this->assertStringNotContainsString('viejo', $nuevo);
        $this->assertStringNotContainsString('<strong>', $nuevo);
    }

    public function test_el_cuadro_de_habitos_del_word_recibe_el_formato(): void
    {
        $xml = '<w:document><w:tbl>'
            .'<w:tr><w:tc><w:p><w:r><w:t>HÁBITOS PERSONALES</w:t></w:r></w:p></w:tc></w:tr>'
            .'<w:tr><w:tc><w:tcPr><w:tcW w:w="5000"/></w:tcPr><w:p><w:r><w:t>viejo</w:t></w:r></w:p></w:tc></w:tr>'
            .'</w:tbl></w:document>';
        $metodo = new \ReflectionMethod(InformeWordRelleno::class, 'rellenarNarrativaTablaFila1');
        $metodo->setAccessible(true);

        $nuevo = $metodo->invoke(
            null,
            $xml,
            'HÁBITOS PERSONALES',
            '<p>Consume <strong>alcohol</strong> los <span style="background-color:#ffff00">viernes</span>.</p>'
        );

        $this->assertStringContainsString('<w:b/>', $nuevo);
        $this->assertStringContainsString('w:val="yellow"', $nuevo);
        $this->assertStringContainsString('alcohol', $nuevo);
        $this->assertStringContainsString('viernes', $nuevo);
        $this->assertStringContainsString('w:w="5000"', $nuevo);
        $this->assertStringNotContainsString('>viejo<', $nuevo);
    }
}
