<?php

namespace Tests\Feature;

use App\Mail\ResultadosDisponiblesMail;
use App\Models\Cuestionario;
use App\Models\DocumentoEvaluado;
use App\Models\Empresa;
use App\Models\EvaluadoOrden;
use App\Models\Orden;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesRolesAndPermissions;
use Tests\TestCase;

class Fase2DocumentacionTest extends TestCase
{
    use RefreshDatabase, WithFaker, CreatesRolesAndPermissions;

    protected User $adminUser;
    protected User $empresaUser;
    protected Empresa $empresa;
    protected Orden $orden;
    protected EvaluadoOrden $evaluado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRolesAndPermissions();
        Mail::fake();
        Storage::fake('local');

        $this->empresa = Empresa::factory()->create();

        $this->adminUser = User::factory()->create(['role_as' => 3, 'estado' => 1]);
        $this->adminUser->roles()->attach(Role::where('name', 'admin')->first());

        $this->empresaUser = User::factory()->create([
            'role_as' => 1,
            'estado' => 1,
            'empresa_id' => $this->empresa->id,
        ]);
        $this->empresaUser->roles()->attach(Role::where('name', 'empresa')->first());

        $this->orden = Orden::factory()->create([
            'empresa_id' => $this->empresa->id,
            'creado_por' => $this->adminUser->id,
        ]);

        $this->evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $this->orden->id,
            'tipo_servicio' => 'poligrafo',
            'tipo_formulario' => 'preempleo',
        ]);
    }

    // ══════════════════════════════════════════
    // DOCUMENTOS EVALUADO
    // ══════════════════════════════════════════

    public function test_modelo_documento_evaluado_tiene_tipos(): void
    {
        $tipos = DocumentoEvaluado::tiposDocumento();

        $this->assertIsArray($tipos);
        $this->assertArrayHasKey('dpi_archivo', $tipos);
        $this->assertArrayHasKey('antecedentes_penales', $tipos);
        $this->assertArrayHasKey('cv', $tipos);
        $this->assertArrayHasKey('foto_tatuaje', $tipos);
        $this->assertSame('Tatuajes', $tipos['foto_tatuaje']);
    }

    public function test_modelo_documento_evaluado_tiene_estados(): void
    {
        $estados = DocumentoEvaluado::estadosVerificacion();

        $this->assertIsArray($estados);
        $this->assertArrayHasKey('pendiente', $estados);
        $this->assertArrayHasKey('aprobado', $estados);
        $this->assertArrayHasKey('rechazado', $estados);
    }

    public function test_admin_puede_subir_documento_evaluado(): void
    {
        $archivo = UploadedFile::fake()->create('documento.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->adminUser)->post(route('documentos-evaluado.store'), [
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_documento' => 'dpi_archivo',
            'archivo' => $archivo,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('documento_evaluados', [
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_documento' => 'dpi_archivo',
            'subido_por_tipo' => 'repro',
        ]);
    }

    public function test_subir_documento_valida_tipo_invalido(): void
    {
        $archivo = UploadedFile::fake()->create('doc.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->adminUser)->post(route('documentos-evaluado.store'), [
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_documento' => 'tipo_inexistente',
            'archivo' => $archivo,
        ]);

        $response->assertSessionHasErrors('tipo_documento');
    }

    public function test_subir_documento_valida_tamano_maximo(): void
    {
        $archivo = UploadedFile::fake()->create('grande.pdf', 11000, 'application/pdf');

        $response = $this->actingAs($this->adminUser)->post(route('documentos-evaluado.store'), [
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_documento' => 'cv',
            'archivo' => $archivo,
        ]);

        $response->assertSessionHasErrors('archivo');
    }

    public function test_admin_puede_verificar_documento(): void
    {
        $doc = DocumentoEvaluado::factory()->create([
            'evaluado_orden_id' => $this->evaluado->id,
            'estado_verificacion' => 'pendiente',
        ]);

        $response = $this->actingAs($this->adminUser)->patch(
            route('documentos-evaluado.verificar', $doc),
            ['estado_verificacion' => 'aprobado', 'notas_verificacion' => 'Todo correcto']
        );

        $response->assertRedirect();
        $doc->refresh();
        $this->assertEquals('aprobado', $doc->estado_verificacion);
        $this->assertEquals('Todo correcto', $doc->notas_verificacion);
        $this->assertEquals($this->adminUser->id, $doc->verificado_por);
    }

    public function test_empresa_no_puede_verificar_documento(): void
    {
        $doc = DocumentoEvaluado::factory()->create([
            'evaluado_orden_id' => $this->evaluado->id,
            'estado_verificacion' => 'pendiente',
        ]);

        $response = $this->actingAs($this->empresaUser)->patch(
            route('documentos-evaluado.verificar', $doc),
            ['estado' => 'aprobado']
        );

        $response->assertForbidden();
    }

    public function test_admin_puede_eliminar_documento(): void
    {
        $doc = DocumentoEvaluado::factory()->create([
            'evaluado_orden_id' => $this->evaluado->id,
        ]);

        $response = $this->actingAs($this->adminUser)->delete(
            route('documentos-evaluado.destroy', $doc)
        );

        $response->assertRedirect();
        $this->assertDatabaseMissing('documento_evaluados', ['id' => $doc->id]);
    }

    public function test_evaluado_orden_tiene_relacion_documentos(): void
    {
        $doc = DocumentoEvaluado::factory()->create([
            'evaluado_orden_id' => $this->evaluado->id,
        ]);

        $this->evaluado->refresh();
        $this->assertCount(1, $this->evaluado->documentos);
        $this->assertEquals($doc->id, $this->evaluado->documentos->first()->id);
    }

    // ══════════════════════════════════════════
    // SUBIDA DOCUMENTOS DESDE CUESTIONARIO (EVALUADO)
    // ══════════════════════════════════════════

    public function test_evaluado_puede_subir_documento_desde_cuestionario(): void
    {
        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
        ]);

        $archivo = UploadedFile::fake()->create('mi_dpi.pdf', 500, 'application/pdf');

        $response = $this->post(route('cuestionario.subir-documento', $this->evaluado->token_unico), [
            'tipo_documento' => 'dpi_archivo',
            'archivo' => $archivo,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('documento_evaluados', [
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_documento' => 'dpi_archivo',
            'subido_por_tipo' => 'evaluado',
        ]);
    }

    // ══════════════════════════════════════════
    // TÉRMINOS Y CONDICIONES
    // ══════════════════════════════════════════

    public function test_pagina_terminos_se_muestra(): void
    {
        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
            'instrucciones_leidas_at' => now(),
            'acepta_terminos' => false,
        ]);

        $response = $this->get(route('cuestionario.terminos', $this->evaluado->token_unico));

        $response->assertOk();
        $response->assertViewIs('cuestionario.terminos');
        $response->assertSee('Autorización y Términos');
    }

    public function test_aceptar_terminos_guarda_datos(): void
    {
        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
            'instrucciones_leidas_at' => now(),
            'acepta_terminos' => false,
        ]);

        $response = $this->post(route('cuestionario.aceptar-terminos', $this->evaluado->token_unico), [
            'acepta_terminos' => '1',
            'tipo_proceso' => 'socioeconomico',
            'firma_digital' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        ]);

        $response->assertRedirect();
        $cuestionario->refresh();
        $this->assertTrue($cuestionario->acepta_terminos);
        $this->assertNotNull($cuestionario->acepta_terminos_at);
        $this->assertNotNull($cuestionario->ip_terminos);
    }

    public function test_aceptar_terminos_requiere_checkbox(): void
    {
        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
            'instrucciones_leidas_at' => now(),
        ]);

        $response = $this->post(route('cuestionario.aceptar-terminos', $this->evaluado->token_unico), [
            // Sin checkbox de aceptación
        ]);

        $response->assertSessionHasErrors('acepta_terminos');
    }

    public function test_redirige_a_seccion_si_ya_acepto_terminos(): void
    {
        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $this->evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
            'instrucciones_leidas_at' => now(),
            'acepta_terminos' => true,
            'acepta_terminos_at' => now(),
            'acepta_infornet' => true,
            'acepta_infornet_at' => now(),
        ]);

        $response = $this->get(route('cuestionario.terminos', $this->evaluado->token_unico));

        $response->assertRedirect(route('cuestionario.seccion', [
            'token' => $this->evaluado->token_unico,
            'numero' => 1,
        ]));
    }

    // ══════════════════════════════════════════
    // ARCHIVOS RESULTADO (PRELIMINAR / FINAL)
    // ══════════════════════════════════════════

    public function test_admin_puede_subir_resultado_preliminar(): void
    {
        $archivo = UploadedFile::fake()->create('resultado_prelim.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'preliminar', 'archivo' => $archivo]
        );

        $response->assertRedirect();
        $this->evaluado->refresh();
        $this->assertNotNull($this->evaluado->archivo_resultado_preliminar);
        $this->assertNotNull($this->evaluado->resultado_preliminar_at);
        $this->assertTrue($this->evaluado->tieneResultadoPreliminar());
    }

    public function test_informe_final_rechaza_word_y_el_preliminar_lo_acepta(): void
    {
        $html = $this->actingAs($this->adminUser)
            ->get(route('ordenes.show', $this->orden))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/name="tipo_resultado" value="final"[\s\S]{0,500}accept="\.pdf,application\/pdf"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/name="tipo_resultado" value="preliminar"[\s\S]{0,500}accept="\.pdf,\.doc,\.docx/',
            $html
        );
        $this->assertStringContainsString('solo PDF', $html);

        $docx = UploadedFile::fake()->create(
            'informe.docx',
            100,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        );

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $docx]
        )->assertSessionHasErrors([
            'archivo' => 'El informe final solo se puede subir en PDF.',
        ]);

        $doc = UploadedFile::fake()->create('informe.doc', 80, 'application/msword');

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $doc]
        )->assertSessionHasErrors('archivo');

        $this->evaluado->refresh();
        $this->assertNull($this->evaluado->archivo_resultado_final);

        $preliminar = UploadedFile::fake()->create(
            'preliminar.docx',
            80,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        );

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'preliminar', 'archivo' => $preliminar]
        )->assertSessionDoesntHaveErrors('archivo');

        $this->evaluado->refresh();
        $this->assertNotNull($this->evaluado->archivo_resultado_preliminar);
        $this->assertStringEndsWith('.docx', $this->evaluado->archivo_resultado_preliminar);
    }

    public function test_admin_puede_subir_resultado_final(): void
    {
        $archivo = UploadedFile::fake()->create('resultado_final.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $archivo]
        );

        $response->assertRedirect();
        $this->evaluado->refresh();
        $this->assertNotNull($this->evaluado->archivo_resultado_final);
        $this->assertNotNull($this->evaluado->resultado_final_at);
        $this->assertTrue($this->evaluado->tieneResultadoFinal());
        $this->assertEquals($this->adminUser->id, $this->evaluado->informe_final_subido_por);
    }

    public function test_empresa_no_puede_subir_resultado(): void
    {
        $archivo = UploadedFile::fake()->create('resultado.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($this->empresaUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'preliminar', 'archivo' => $archivo]
        );

        $response->assertForbidden();
    }

    public function test_admin_puede_eliminar_resultado(): void
    {
        $this->evaluado->update([
            'archivo_resultado_preliminar' => 'resultados/1/test.pdf',
            'resultado_preliminar_at' => now(),
        ]);

        $response = $this->actingAs($this->adminUser)->delete(
            route('evaluados.eliminar-resultado-archivo', [$this->evaluado->id, 'preliminar'])
        );

        $response->assertRedirect();
        $this->evaluado->refresh();
        $this->assertNull($this->evaluado->archivo_resultado_preliminar);
        $this->assertNull($this->evaluado->resultado_preliminar_at);
    }

    public function test_evaluado_orden_tiene_metodos_resultado(): void
    {
        $this->assertFalse($this->evaluado->tieneResultadoPreliminar());
        $this->assertFalse($this->evaluado->tieneResultadoFinal());

        $this->evaluado->update([
            'archivo_resultado_preliminar' => 'resultados/1/prelim.pdf',
            'archivo_resultado_final' => 'resultados/1/final.pdf',
        ]);
        $this->evaluado->refresh();

        $this->assertTrue($this->evaluado->tieneResultadoPreliminar());
        $this->assertTrue($this->evaluado->tieneResultadoFinal());
    }

    // ══════════════════════════════════════════
    // EMAIL NOTIFICACIÓN RESULTADOS
    // ══════════════════════════════════════════

    public function test_toggle_resultados_visibles_envia_email(): void
    {
        $this->orden->update(['resultados_visibles_empresa' => false]);

        $response = $this->actingAs($this->adminUser)->patch(
            route('ordenes.toggle-resultados-visibles', $this->orden)
        );

        $response->assertRedirect();
        $this->orden->refresh();
        $this->assertTrue($this->orden->resultados_visibles_empresa);

        Mail::assertQueued(ResultadosDisponiblesMail::class, function ($mail) {
            return $mail->orden->id === $this->orden->id;
        });
    }

    public function test_ocultar_resultados_no_envia_email(): void
    {
        $this->orden->update(['resultados_visibles_empresa' => true]);

        $response = $this->actingAs($this->adminUser)->patch(
            route('ordenes.toggle-resultados-visibles', $this->orden)
        );

        $response->assertRedirect();
        $this->orden->refresh();
        $this->assertFalse($this->orden->resultados_visibles_empresa);

        Mail::assertNotSent(ResultadosDisponiblesMail::class);
    }

    public function test_resultados_disponibles_mail_tiene_datos_orden(): void
    {
        $mail = new ResultadosDisponiblesMail($this->orden);

        $this->assertEquals($this->orden->id, $mail->orden->id);
        $this->assertStringContainsString($this->orden->codigo_orden, $mail->envelope()->subject);
    }

    // ══════════════════════════════════════════
    // REHABILITACIÓN CUESTIONARIO
    // ══════════════════════════════════════════

    public function test_admin_puede_rehabilitar_cuestionario(): void
    {
        $evaluadoCompletado = EvaluadoOrden::factory()->completado()->create([
            'orden_id' => $this->orden->id,
        ]);

        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $evaluadoCompletado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 5,
            'total_secciones' => 5,
            'progreso_porcentaje' => 100,
            'completado' => true,
            'bloqueado' => true,
            'acepta_terminos' => true,
            'acepta_terminos_at' => now()->subDays(3),
            'firma_autorizacion' => 'data:image/png;base64,...',
            'firma_digital' => 'data:image/png;base64,...',
            'completado_at' => now()->subDay(),
        ]);

        $tokenAnterior = $evaluadoCompletado->token_unico;

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.rehabilitar-cuestionario', $evaluadoCompletado->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $evaluadoCompletado->refresh();
        $cuestionario->refresh();

        // Evaluado reseteado — Fase 18: formulario vuelve a link_pendiente; evaluacion no cambia
        $this->assertFalse($evaluadoCompletado->cuestionario_completado);
        $this->assertNull($evaluadoCompletado->completado_at);
        $this->assertEquals('link_pendiente', $evaluadoCompletado->estado_formulario);
        $this->assertNotEquals($tokenAnterior, $evaluadoCompletado->token_unico);

        // Cuestionario reseteado
        $this->assertFalse($cuestionario->completado);
        $this->assertFalse($cuestionario->bloqueado);
        $this->assertEquals(0, $cuestionario->progreso_porcentaje);
        $this->assertNull($cuestionario->completado_at);
        $this->assertNull($cuestionario->firma_digital);
        $this->assertFalse($cuestionario->acepta_terminos);
        $this->assertNull($cuestionario->instrucciones_leidas_at);
        $this->assertNull($cuestionario->datos_precarga_json);
    }

    public function test_empresa_no_puede_rehabilitar_cuestionario(): void
    {
        $evaluadoCompletado = EvaluadoOrden::factory()->completado()->create([
            'orden_id' => $this->orden->id,
        ]);

        $response = $this->actingAs($this->empresaUser)->post(
            route('evaluados.rehabilitar-cuestionario', $evaluadoCompletado->id)
        );

        $response->assertForbidden();
    }

    public function test_no_se_puede_rehabilitar_cuestionario_no_completado(): void
    {
        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.rehabilitar-cuestionario', $this->evaluado->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('warning');
    }

    public function test_admin_puede_habilitar_enlace_formulario_vencido(): void
    {
        $evaluadoVencido = EvaluadoOrden::factory()->expirado()->create([
            'orden_id' => $this->orden->id,
            'cuestionario_completado' => false,
        ]);

        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $evaluadoVencido->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 2,
            'total_secciones' => 5,
            'progreso_porcentaje' => 20,
            'completado' => false,
            'bloqueado' => false,
        ]);

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.habilitar-enlace-formulario', $evaluadoVencido->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $evaluadoVencido->refresh();
        $cuestionario->refresh();

        $this->assertEquals('pendiente_de_llenar', $evaluadoVencido->estado_formulario);
        $this->assertTrue($evaluadoVencido->token_expira_at->isFuture());
        $this->assertFalse($cuestionario->bloqueado);
        $this->assertSame(20, (int) $cuestionario->progreso_porcentaje);
    }

    public function test_admin_puede_invalidar_enlace_formulario(): void
    {
        $evaluadoPendiente = EvaluadoOrden::factory()->create([
            'orden_id' => $this->orden->id,
            'cuestionario_completado' => false,
            'estado_formulario' => 'pendiente_de_llenar',
        ]);

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.invalidar-enlace-formulario', $evaluadoPendiente->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $evaluadoPendiente->refresh();

        $this->assertEquals('vencido', $evaluadoPendiente->estado_formulario);
        $this->assertTrue($evaluadoPendiente->token_expira_at->lte(now()));
    }

    // ══════════════════════════════════════════
    // DESHABILITAR CUESTIONARIO
    // ══════════════════════════════════════════

    public function test_admin_puede_deshabilitar_cuestionario(): void
    {
        // Crear evaluado pendiente con cuestionario (como si se hubiera rehabilitado)
        $evaluadoPendiente = EvaluadoOrden::factory()->create([
            'orden_id' => $this->orden->id,
            'cuestionario_completado' => false,
            'estado_formulario'  => 'link_pendiente',
        ]);

        $cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $evaluadoPendiente->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
        ]);

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.deshabilitar-cuestionario', $evaluadoPendiente->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $evaluadoPendiente->refresh();
        $cuestionario->refresh();

        $this->assertTrue($evaluadoPendiente->cuestionario_completado);
        // Fase 18: deshabilitar bloquea el formulario como completado
        $this->assertEquals('formulario_completado_y_recibido', $evaluadoPendiente->estado_formulario);
        $this->assertTrue($cuestionario->completado);
        $this->assertTrue($cuestionario->bloqueado);
    }

    public function test_empresa_no_puede_deshabilitar_cuestionario(): void
    {
        $evaluadoPendiente = EvaluadoOrden::factory()->create([
            'orden_id' => $this->orden->id,
            'cuestionario_completado' => false,
        ]);

        Cuestionario::create([
            'evaluado_orden_id' => $evaluadoPendiente->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 5,
            'completado' => false,
            'bloqueado' => false,
        ]);

        $response = $this->actingAs($this->empresaUser)->post(
            route('evaluados.deshabilitar-cuestionario', $evaluadoPendiente->id)
        );

        $response->assertForbidden();
    }

    public function test_no_se_puede_deshabilitar_cuestionario_ya_completado(): void
    {
        $evaluadoCompletado = EvaluadoOrden::factory()->completado()->create([
            'orden_id' => $this->orden->id,
        ]);

        $response = $this->actingAs($this->adminUser)->post(
            route('evaluados.deshabilitar-cuestionario', $evaluadoCompletado->id)
        );

        $response->assertRedirect();
        $response->assertSessionHas('warning');
    }

    // ══════════════════════════════════════════
    // MIGRACIONES Y ESTRUCTURA DE DATOS
    // ══════════════════════════════════════════

    public function test_tabla_documento_evaluados_existe(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable('documento_evaluados')
        );
    }

    public function test_tabla_cuestionarios_tiene_campos_terminos(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('cuestionarios', 'acepta_terminos')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('cuestionarios', 'firma_autorizacion')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('cuestionarios', 'ip_terminos')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('cuestionarios', 'instrucciones_leidas_at')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('cuestionarios', 'ip_instrucciones')
        );
    }

    public function test_tabla_evaluados_orden_tiene_campos_resultado(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('evaluados_orden', 'archivo_resultado_preliminar')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('evaluados_orden', 'archivo_resultado_final')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('evaluados_orden', 'resultado_preliminar_at')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasColumn('evaluados_orden', 'resultado_final_at')
        );
    }

    // ══════════════════════════════════════════
    // C5 — AUTO-LIBERAR RESULTADOS AL SUBIR
    // ══════════════════════════════════════════

    public function test_subir_resultado_final_auto_libera_para_cliente(): void
    {
        Mail::fake();
        $this->orden->update(['estado' => 'en_proceso', 'resultados_visibles_empresa' => false]);
        $archivo = UploadedFile::fake()->create('informe_final.pdf', 1000, 'application/pdf');

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $archivo]
        );

        $this->evaluado->refresh();
        $this->orden->refresh();

        $this->assertEquals('informe_final_enviado', $this->evaluado->estado_evaluacion);
        $this->assertEquals('entregado', $this->orden->estado);
        $this->assertTrue((bool) $this->orden->resultados_visibles_empresa);
    }

    public function test_subir_resultado_final_envia_notificacion_empresa(): void
    {
        Mail::fake();
        $this->orden->update(['estado' => 'en_proceso', 'resultados_visibles_empresa' => false]);
        // Crear usuario empresa para que reciba el mail
        User::factory()->create([
            'role_as' => 1,
            'estado' => 1,
            'empresa_id' => $this->empresa->id,
            'email' => 'notif@empresa.com',
        ]);
        $archivo = UploadedFile::fake()->create('informe_final.pdf', 1000, 'application/pdf');

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $archivo]
        );

        Mail::assertQueued(ResultadosDisponiblesMail::class);
    }

    // Fase 18: no existe estado 'preliminar'; la orden se mantiene 'en_proceso' al subir preliminar
    public function test_subir_resultado_preliminar_libera_visibilidad_sin_cambiar_estado_orden(): void
    {
        $this->orden->update(['estado' => 'en_proceso', 'resultados_visibles_empresa' => false]);
        $archivo = UploadedFile::fake()->create('informe_prelim.pdf', 1000, 'application/pdf');

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'preliminar', 'archivo' => $archivo]
        );

        $this->orden->refresh();
        $this->evaluado->refresh();
        $this->assertEquals('en_proceso', $this->orden->estado);
        $this->assertEquals('resultado_preliminar', $this->evaluado->estado_evaluacion);
        $this->assertTrue((bool) $this->orden->resultados_visibles_empresa);
    }

    public function test_subir_resultado_preliminar_no_modifica_estado_avanzado(): void
    {
        $this->orden->update(['estado' => 'entregado', 'resultados_visibles_empresa' => true]);
        $archivo = UploadedFile::fake()->create('informe_prelim.pdf', 1000, 'application/pdf');

        $this->actingAs($this->adminUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'preliminar', 'archivo' => $archivo]
        );

        $this->orden->refresh();
        $this->assertEquals('entregado', $this->orden->estado);
        $this->assertTrue((bool) $this->orden->resultados_visibles_empresa);
    }

    /** @group co3 */
    public function test_co3_no_se_puede_subir_informe_final_si_orden_entregada(): void
    {
        $reproUser = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $reproUser->roles()->attach(Role::where('name', 'repro')->first());

        $this->orden->update(['estado' => 'entregado']);
        $archivo = UploadedFile::fake()->create('informe_final.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($reproUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $archivo]
        );

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    /** @group co3 */
    public function test_co3_con_permiso_puede_reemplazar_informe_final_entregado(): void
    {
        $reproUser = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $reproUser->roles()->attach(Role::where('name', 'repro')->first());
        $permiso = \App\Models\Permission::firstOrCreate(
            ['name' => 'resultados.reemplazar'],
            ['display_name' => 'Reemplazar informe final de una orden entregada', 'module' => 'resultados']
        );
        $personal = Role::firstOrCreate(
            ['name' => 'user_'.$reproUser->id],
            ['display_name' => 'Permisos de '.$reproUser->name, 'level' => 2]
        );
        $personal->givePermission($permiso);
        $reproUser->roles()->attach($personal);

        $this->orden->update(['estado' => 'entregado']);
        $this->evaluado->update(['archivo_resultado_final' => 'resultados/1/anterior.pdf']);
        foreach (\App\Support\InformeWordBloquesEvaluador::BLOQUES as $bloque) {
            \App\Models\EvaluadorNota::guardarNota($this->evaluado->id, $bloque['slug'], '', 'Bloque '.$bloque['slug'], $reproUser->id);
        }
        $archivo = UploadedFile::fake()->create('informe_nuevo.pdf', 1000, 'application/pdf');

        $response = $this->actingAs($reproUser)->post(
            route('evaluados.subir-resultado-archivo', $this->evaluado->id),
            ['tipo_resultado' => 'final', 'archivo' => $archivo]
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertNotSame('resultados/1/anterior.pdf', $this->evaluado->fresh()->archivo_resultado_final);
    }

    /** @group co3 */
    public function test_co3_no_se_puede_eliminar_informe_final_si_orden_entregada(): void
    {
        $reproUser = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $reproUser->roles()->attach(Role::where('name', 'repro')->first());

        $this->orden->update(['estado' => 'entregado']);
        $this->evaluado->update(['archivo_resultado_final' => 'resultados/1/informe.pdf']);

        $response = $this->actingAs($reproUser)->delete(
            route('evaluados.eliminar-resultado-archivo', [$this->evaluado->id, 'final'])
        );

        $response->assertRedirect();
        $response->assertSessionHas('error');
        // El archivo no fue eliminado del registro
        $this->assertNotNull($this->evaluado->fresh()->archivo_resultado_final);
    }
}

