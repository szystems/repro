<?php

namespace Tests\Feature;

use App\Models\Cuestionario;
use App\Support\CuestionarioGuardadoSecuencia;
use App\Models\Empresa;
use App\Models\EvaluadoOrden;
use App\Models\EvaluadorNota;
use App\Models\Orden;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesRolesAndPermissions;
use Tests\TestCase;

class CuestionarioEvaluadorNotasTest extends TestCase
{
    use RefreshDatabase, CreatesRolesAndPermissions;

    private Cuestionario $cuestionario;

    private Empresa $empresaCliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRolesAndPermissions();

        $this->empresaCliente = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $this->empresaCliente->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'tipo_servicio' => 'poligrafo',
            'token_unico' => 'token-notas-evaluador',
            'token_expira_at' => now()->addDays(30),
            'texto_informe_preliminar' => null,
        ]);

        $this->cuestionario = Cuestionario::create([
            'evaluado_orden_id' => $evaluado->id,
            'tipo_formulario' => 'preempleo',
            'seccion_actual' => 1,
            'total_secciones' => 6,
            'progreso_porcentaje' => 10,
            'estado' => 'en_progreso',
            'completado' => false,
        ]);
    }

    private function crearAdmin(): User
    {
        $user = User::factory()->create(['role_as' => 3, 'estado' => 1]);
        $user->roles()->attach(Role::where('name', 'admin')->first());

        return $user;
    }

    private function crearRepro(): User
    {
        $user = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $user->roles()->attach(Role::where('name', 'repro')->first());

        return $user;
    }

    private function crearEmpresa(): User
    {
        $user = User::factory()->create([
            'role_as' => 1,
            'estado' => 1,
            'empresa_id' => $this->empresaCliente->id,
        ]);
        $user->roles()->attach(Role::where('name', 'empresa')->first());

        return $user;
    }

    public function test_repro_ve_ui_notas_evaluador_en_show_y_edit(): void
    {
        $repro = $this->crearRepro();

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.show', $this->cuestionario->id))
            ->assertOk()
            ->assertSee('Notas internas del evaluador')
            ->assertSee('Información Personal');

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.edit', $this->cuestionario->id))
            ->assertOk()
            ->assertSee('name="evaluador_notas[datos_personales]"', false)
            ->assertSee('Descargar borrador Word')
            ->assertSee('Recomendaciones del informe')
            ->assertSee('name="evaluador_notas[word_recomendaciones]"', false)
            ->assertSee('repro-formato-negrita', false)
            ->assertSee('repro-formato-amarillo', false)
            ->assertSee('id="word_observaciones"', false)
            ->assertSee('id="word_bloque_word_salud"', false);

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.show', $this->cuestionario->id))
            ->assertOk()
            ->assertDontSee('repro-formato-negrita', false);
    }

    public function test_guarda_negrita_y_amarillo_de_la_redaccion_y_los_muestra_en_el_preliminar(): void
    {
        $repro = $this->crearRepro();
        $html = '<p>Detalle <strong>urgente</strong> '
            .'<span style="background-color:#ffff00">hoy</span>'
            .'<script>alert(1)</script></p>';

        $this->actingAs($repro)
            ->put(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'evaluador_notas' => [
                    'word_observaciones' => $html,
                    'word_salud' => $html,
                    'datos_personales' => 'Nota interna <strong>sin</strong> editor',
                ],
            ])
            ->assertRedirect();

        $observaciones = \App\Models\EvaluadorNota::query()
            ->where('evaluado_orden_id', $this->cuestionario->evaluado_orden_id)
            ->where('seccion', 'word_observaciones')
            ->value('contenido');
        $salud = \App\Models\EvaluadorNota::query()
            ->where('evaluado_orden_id', $this->cuestionario->evaluado_orden_id)
            ->where('seccion', 'word_salud')
            ->value('contenido');
        $interna = \App\Models\EvaluadorNota::query()
            ->where('evaluado_orden_id', $this->cuestionario->evaluado_orden_id)
            ->where('seccion', 'datos_personales')
            ->value('contenido');

        $this->assertStringContainsString('<strong>urgente</strong>', (string) $observaciones);
        $this->assertStringContainsString('background-color:#ffff00', (string) $observaciones);
        $this->assertStringNotContainsString('script', (string) $observaciones);
        $this->assertStringContainsString('<strong>urgente</strong>', (string) $salud);
        $this->assertSame('Nota interna <strong>sin</strong> editor', $interna);

        $preliminar = (string) $this->cuestionario->evaluadoOrden->fresh()->texto_informe_preliminar;
        $this->assertStringContainsString('<strong>urgente</strong>', $preliminar);
        $this->assertStringContainsString('background-color:#ffff00', $preliminar);
        $this->assertStringNotContainsString('&lt;strong&gt;', $preliminar);
    }

    public function test_edit_y_show_regresan_a_la_orden_del_candidato(): void
    {
        $repro = $this->crearRepro();
        $evaluado = $this->cuestionario->evaluadoOrden;
        $destino = route('ordenes.show', $evaluado->orden_id).'#resultado-final-'.$evaluado->id;

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.edit', $this->cuestionario->id))
            ->assertOk()
            ->assertSee('Volver a la orden', false)
            ->assertSee($destino, false)
            ->assertSee(route('admin.cuestionarios.pdf', $this->cuestionario->id), false)
            ->assertSee(route('admin.cuestionarios.pdf-autorizacion', $this->cuestionario->id), false)
            ->assertSee('PDF formulario', false)
            ->assertSee('Autorización', false);

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.show', $this->cuestionario->id))
            ->assertOk()
            ->assertSee($destino, false);

        $this->actingAs($repro)
            ->get(route('ordenes.show', $evaluado->orden_id))
            ->assertOk()
            ->assertSee('id="resultado-final-'.$evaluado->id.'"', false)
            ->assertSee('resultado-final)-(\\d+)', false);
    }

    public function test_edit_separa_cuestionario_rojo_de_redaccion_word(): void
    {
        $repro = $this->crearRepro();

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.edit', $this->cuestionario->id))
            ->assertOk()
            ->assertSee('Editar contenido de cuestionario')
            ->assertSee('PDF de lo que llenó el candidato')
            ->assertSee('seccion-editar-cuestionario', false)
            ->assertSee('bg-danger', false)
            ->assertSee('Inicio de redacción de informe en Word')
            ->assertSeeInOrder([
                'Editar contenido de cuestionario',
                'Inicio de redacción de informe en Word',
                'Resultado de evaluación (primera y última hoja)',
                'Tablas para informe',
                'Redacción del informe Word',
            ]);
    }

    public function test_show_pone_tablas_informe_antes_de_redaccion_word(): void
    {
        $repro = $this->crearRepro();

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.show', $this->cuestionario->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Inicio de redacción de informe en Word',
                'Resultado de evaluación (primera y última hoja)',
                'Tablas para informe',
                'Redacción del informe Word',
            ]);
    }

    public function test_repro_guarda_notas_por_seccion(): void
    {
        $repro = $this->crearRepro();

        $this->actingAs($repro)
            ->put(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'evaluador_notas' => [
                    'datos_personales' => 'Observación sobre identidad del candidato.',
                    'informacion_familiar' => 'Familia estable, sin alertas.',
                ],
            ])
            ->assertRedirect(route('admin.cuestionarios.edit', $this->cuestionario->id));

        $this->assertDatabaseHas('evaluador_notas', [
            'evaluado_orden_id' => $this->cuestionario->evaluado_orden_id,
            'seccion' => 'datos_personales',
            'campo' => '',
            'contenido' => 'Observación sobre identidad del candidato.',
            'user_id' => $repro->id,
        ]);

        $this->assertDatabaseHas('evaluador_notas', [
            'evaluado_orden_id' => $this->cuestionario->evaluado_orden_id,
            'seccion' => 'informacion_familiar',
            'contenido' => 'Familia estable, sin alertas.',
        ]);
    }

    public function test_empresa_no_ve_notas_evaluador_en_portal(): void
    {
        EvaluadorNota::guardarNota(
            $this->cuestionario->evaluado_orden_id,
            'datos_personales',
            '',
            'Nota confidencial REPRO',
            $this->crearAdmin()->id
        );

        $evaluado = $this->cuestionario->evaluadoOrden;
        $empresaUser = $this->crearEmpresa();

        $this->actingAs($empresaUser)
            ->get(route('empresa.cuestionarios.show', $evaluado->id))
            ->assertOk()
            ->assertDontSee('Notas internas del evaluador')
            ->assertDontSee('Nota confidencial REPRO');
    }

    public function test_pdf_admin_no_incluye_notas_evaluador(): void
    {
        EvaluadorNota::guardarNota(
            $this->cuestionario->evaluado_orden_id,
            'datos_personales',
            '',
            'Análisis interno no exportable',
            $this->crearAdmin()->id
        );

        $admin = $this->crearAdmin();
        $cuestionario = Cuestionario::with([
            'evaluadoOrden.orden.empresa',
            'respuestas',
        ])->find($this->cuestionario->id);

        $html = view('admin.cuestionarios.pdf', [
            'cuestionario' => $cuestionario,
            'respuestasPorSeccion' => $cuestionario->respuestas->groupBy('seccion'),
            'imagen' => null,
        ])->render();

        $this->assertStringNotContainsString('Análisis interno no exportable', $html);
        $this->assertStringNotContainsString('Notas internas del evaluador', $html);
    }

    public function test_usuario_sin_rol_repro_no_puede_enviar_notas(): void
    {
        $empresaUser = User::factory()->create(['role_as' => 1, 'estado' => 1]);
        $empresaUser->roles()->attach(Role::where('name', 'empresa')->first());

        $this->actingAs($empresaUser)
            ->put(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'evaluador_notas' => ['datos_personales' => 'Intento no autorizado'],
            ])
            ->assertForbidden();
    }

    public function test_guardar_resultado_word_llena_preliminar_vacio_en_tabla(): void
    {
        $repro = $this->crearRepro();
        $this->cuestionario->evaluadoOrden->update(['tipo_servicio' => 'poligrafo']);

        $this->actingAs($repro)
            ->put(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'resultado_informe' => 'no_aprobado',
                'evaluador_notas' => [
                    'word_resultado_mentira' => 'preguntas 1 y 7',
                    'word_observaciones' => 'detalle del evaluador',
                ],
            ])
            ->assertRedirect();

        $html = $this->cuestionario->evaluadoOrden->fresh()->texto_informe_preliminar;
        $this->assertStringContainsString('<table', (string) $html);
        $this->assertStringContainsString('No aprobado', (string) $html);
        $this->assertStringContainsString('detalle del evaluador', (string) $html);
    }

    public function test_guardar_resultado_word_no_borra_preliminar_existente(): void
    {
        $repro = $this->crearRepro();
        $this->cuestionario->evaluadoOrden->update([
            'tipo_servicio' => 'poligrafo',
            'texto_informe_preliminar' => '<p>Tabla hecha a mano hoy</p>',
            'informe_preliminar_editado_manual' => true,
        ]);

        $this->actingAs($repro)
            ->put(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'resultado_informe' => 'aprobado',
                'evaluador_notas' => [
                    'word_observaciones' => 'no debe pisar',
                ],
            ])
            ->assertRedirect();

        $this->assertSame(
            '<p>Tabla hecha a mano hoy</p>',
            $this->cuestionario->evaluadoOrden->fresh()->texto_informe_preliminar
        );
    }

    public function test_un_autoguardado_viejo_no_pisa_el_relato_mas_reciente(): void
    {
        $repro = $this->crearRepro();

        $this->actingAs($repro)
            ->putJson(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'guardar_borrador' => 1,
                'client_save_seq' => 2,
                'evaluador_notas' => [
                    'word_laboral' => 'Relato que sí debe quedar.',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($repro)
            ->putJson(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'guardar_borrador' => 1,
                'client_save_seq' => 1,
                'evaluador_notas' => [
                    'word_laboral' => 'Relato viejo que no debe pisar.',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'stale' => true]);

        $this->assertDatabaseHas('evaluador_notas', [
            'evaluado_orden_id' => $this->cuestionario->evaluado_orden_id,
            'seccion' => 'word_laboral',
            'contenido' => 'Relato que sí debe quedar.',
        ]);
        $this->assertDatabaseMissing('evaluador_notas', [
            'contenido' => 'Relato viejo que no debe pisar.',
        ]);
    }

    public function test_al_reabrir_el_informe_el_siguiente_guardado_si_queda(): void
    {
        $repro = $this->crearRepro();
        CuestionarioGuardadoSecuencia::registrar($this->cuestionario->id, $repro->id, 4);

        $this->actingAs($repro)
            ->get(route('admin.cuestionarios.edit', $this->cuestionario->id))
            ->assertOk()
            ->assertSee('id="client_save_seq" value="4"', false);

        $this->actingAs($repro)
            ->putJson(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'guardar_borrador' => 1,
                'client_save_seq' => 1,
                'resultado_informe' => 'aprobado',
                'evaluador_notas' => [
                    'word_laboral' => 'Este intento viejo no debe quedar.',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'stale' => true, 'seq' => 4]);

        $this->actingAs($repro)
            ->putJson(route('admin.cuestionarios.update', $this->cuestionario->id), [
                'guardar_borrador' => 1,
                'client_save_seq' => 5,
                'resultado_informe' => 'no_aprobado',
                'evaluador_notas' => [
                    'word_laboral' => 'Pregunta que sí queda al reabrir.',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'seq' => 5]);

        $this->assertDatabaseHas('evaluador_notas', [
            'evaluado_orden_id' => $this->cuestionario->evaluado_orden_id,
            'seccion' => 'word_laboral',
            'contenido' => 'Pregunta que sí queda al reabrir.',
        ]);
        $this->assertSame('no_aprobado', $this->cuestionario->evaluadoOrden->fresh()->resultado);
    }
}
