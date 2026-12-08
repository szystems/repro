<?php

namespace Tests\Feature;

use App\Exports\CalendarioExport;
use App\Mail\CitaProgramadaMail;
use App\Models\EvaluadoOrden;
use App\Models\Orden;
use App\Models\Role;
use App\Models\Sede;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\CreatesRolesAndPermissions;
use Tests\TestCase;

class CalendarioTest extends TestCase
{
    use RefreshDatabase, CreatesRolesAndPermissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRolesAndPermissions();
        // Las fechas de los tests están hardcodeadas en marzo-2026.
        // Congelamos el reloj para que la validación "fecha no anterior a hoy" pase.
        Carbon::setTestNow(Carbon::parse('2026-03-01 08:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Usuario REPRO (role_as = 2). */
    private function usuarioRepro(): User
    {
        $user = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $user->roles()->attach(Role::where('name', 'repro')->first());
        return $user;
    }

    /** Usuario Admin (role_as = 3). */
    private function usuarioAdmin(): User
    {
        return User::factory()->create(['role_as' => 3, 'estado' => 1]);
    }

    /** Usuario empresa (role_as = 1). */
    private function usuarioEmpresa(): User
    {
        $user = User::factory()->create(['role_as' => 1, 'estado' => 1]);
        $user->roles()->attach(Role::where('name', 'empresa')->first());
        return $user;
    }

    /** Crear evaluado con orden asociada. */
    private function crearEvaluado(array $attrs = []): EvaluadoOrden
    {
        $orden = Orden::factory()->create();
        return EvaluadoOrden::factory()->create(array_merge(
            ['orden_id' => $orden->id],
            $attrs
        ));
    }

    // -------------------------------------------------------
    // Acceso / Autenticación
    // -------------------------------------------------------

    public function test_calendario_index_requiere_autenticacion(): void
    {
        $this->get('/calendario')->assertRedirect('/login');
    }

    public function test_calendario_dia_requiere_autenticacion(): void
    {
        $this->get('/calendario/dia/2026-03-03')->assertRedirect('/login');
    }

    public function test_calendario_accesible_para_repro(): void
    {
        $this->actingAs($this->usuarioRepro())
            ->get('/calendario')
            ->assertOk()
            ->assertViewIs('admin.calendario.index');
    }

    public function test_calendario_accesible_para_admin(): void
    {
        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario')
            ->assertOk();
    }

    public function test_calendario_no_accesible_para_empresa(): void
    {
        // Empresas no pueden acceder al calendario — protegido por middleware role:admin,repro
        $this->actingAs($this->usuarioEmpresa())
            ->get('/calendario')
            ->assertForbidden();
    }

    // -------------------------------------------------------
    // Vista Mensual
    // -------------------------------------------------------

    public function test_index_muestra_mes_actual_por_defecto(): void
    {
        $this->actingAs($this->usuarioRepro())
            ->get('/calendario')
            ->assertOk()
            ->assertViewHas('mes', now()->month)
            ->assertViewHas('anio', now()->year);
    }

    public function test_index_permite_navegar_a_otro_mes(): void
    {
        $this->actingAs($this->usuarioRepro())
            ->get('/calendario?mes=6&anio=2026')
            ->assertOk()
            ->assertViewHas('mes', '6')
            ->assertViewHas('anio', '2026');
    }

    public function test_index_muestra_conteo_citas_por_dia(): void
    {
        $fecha = Carbon::parse('2026-03-15 09:00:00');
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Crear 2 citas el mismo día
        $this->crearEvaluado([
            'fecha_programada' => $fecha,
            'fecha_hora_fin' => $fecha->copy()->addHours(2),
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
            'tipo_servicio' => 'poligrafo',
        ]);
        $this->crearEvaluado([
            'fecha_programada' => $fecha->copy()->setTime(14, 0),
            'fecha_hora_fin' => $fecha->copy()->setTime(16, 0),
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
            'tipo_servicio' => 'vsa',
        ]);

        $this->actingAs($poligrafista)
            ->get('/calendario?mes=3&anio=2026')
            ->assertOk()
            ->assertViewHas('citasPorDia', function ($citasPorDia) {
                return isset($citasPorDia['2026-03-15']) && $citasPorDia['2026-03-15']['total'] === 2;
            });
    }

    public function test_index_filtra_por_sede(): void
    {
        $sedeA = Sede::factory()->create(['nombre' => 'Sede A', 'estado' => 1]);
        $sedeB = Sede::factory()->create(['nombre' => 'Sede B', 'estado' => 1]);
        $poligrafista = $this->usuarioRepro();
        $fecha = Carbon::parse('2026-03-10 09:00:00');

        $this->crearEvaluado([
            'fecha_programada' => $fecha,
            'fecha_hora_fin' => $fecha->copy()->addHours(2),
            'sede_id' => $sedeA->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);
        $this->crearEvaluado([
            'fecha_programada' => $fecha,
            'fecha_hora_fin' => $fecha->copy()->addHours(2),
            'sede_id' => $sedeB->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->get('/calendario?mes=3&anio=2026&sede_id=' . $sedeA->id)
            ->assertOk()
            ->assertViewHas('citasPorDia', function ($citasPorDia) {
                $total = collect($citasPorDia)->sum('total');
                return $total === 1;
            });
    }

    // -------------------------------------------------------
    // Vista Diaria
    // -------------------------------------------------------

    public function test_dia_muestra_slots_de_30_minutos(): void
    {
        $this->actingAs($this->usuarioRepro())
            ->get('/calendario/dia/2026-03-15')
            ->assertOk()
            ->assertViewIs('admin.calendario.dia')
            ->assertViewHas('slots', function ($slots) {
                // 10 horas de 8 a 18, 2 slots/hora = 20 slots
                return count($slots) === 20;
            });
    }

    public function test_dia_muestra_citas_programadas(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-15 09:00:00',
            'fecha_hora_fin' => '2026-03-15 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->get('/calendario/dia/2026-03-15')
            ->assertOk()
            ->assertSee($evaluado->nombre);
    }

    public function test_dia_carga_evaluados_pendientes_para_modal(): void
    {
        $evaluadoPendiente = $this->crearEvaluado([
            'fecha_programada' => null,
            'estado_evaluacion' => 'pendiente_de_evaluacion',
        ]);

        $this->actingAs($this->usuarioRepro())
            ->get('/calendario/dia/2026-03-15')
            ->assertOk()
            ->assertViewHas('evaluadosPendientes', function ($pendientes) use ($evaluadoPendiente) {
                return $pendientes->contains('id', $evaluadoPendiente->id);
            });
    }

    public function test_dia_muestra_boton_agendar_en_slot_con_citas_de_otro_evaluador(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $polA = $this->usuarioRepro();
        $fechaFutura = Carbon::now()->addDays(7)->format('Y-m-d');

        // Cita existente de polA a las 09:00
        $this->crearEvaluado([
            'fecha_programada' => $fechaFutura . ' 09:00:00',
            'fecha_hora_fin' => $fechaFutura . ' 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $polA->id,
            'estado_programacion' => 'programado',
        ]);

        // Sin filtro de evaluador, el botón Agendar debe seguir visible en ese slot
        $this->actingAs($polA)
            ->get('/calendario/dia/' . $fechaFutura)
            ->assertOk()
            ->assertSee('Agendar');
    }

    // -------------------------------------------------------
    // Programar Cita
    // -------------------------------------------------------

    public function test_agenda_ofrece_intervalos_de_quince_minutos(): void
    {
        $poligrafista = $this->usuarioRepro();
        $sede = Sede::factory()->create(['estado' => 1]);
        $evaluado = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($poligrafista)
            ->get('/calendario/dia/2026-03-20')
            ->assertOk()
            ->assertSee('10:15 AM', false);

        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '10:15',
                'hora_fin' => '11:15',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $this->assertEquals('2026-03-20 10:15:00', $evaluado->fresh()->fecha_programada->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-03-20 11:15:00', $evaluado->fresh()->fecha_hora_fin->format('Y-m-d H:i:s'));
    }

    public function test_programar_cita_exitosamente(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();
        $evaluado = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals('programado', $evaluado->estado_programacion);
        $this->assertEquals('2026-03-20 09:00:00', $evaluado->fecha_programada->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-03-20 11:00:00', $evaluado->fecha_hora_fin->format('Y-m-d H:i:s'));
        $this->assertEquals($sede->id, $evaluado->sede_id);
        $this->assertEquals($poligrafista->id, $evaluado->poligrafista_id);
    }

    public function test_programar_cita_envia_correo_al_candidato(): void
    {
        Mail::fake();
        $sede = Sede::factory()->create(['estado' => 1, 'nombre' => 'Sede Centro']);
        $poligrafista = $this->usuarioRepro();
        $evaluado = $this->crearEvaluado([
            'email' => 'candidato.cita@test.com',
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
                'modalidad' => 'presencial',
            ])
            ->assertRedirect();

        Mail::assertQueued(CitaProgramadaMail::class, function (CitaProgramadaMail $mail) use ($evaluado) {
            return $mail->evaluado->id === $evaluado->id && $mail->reprogramada === false;
        });
    }

    public function test_programar_sin_poligrafista_guarda_quien_programo_y_no_asigna_encargado(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $quienPrograma = $this->usuarioRepro();
        $evaluado = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
            'poligrafista_id' => null,
            'responsable_id' => null,
        ]);

        $this->actingAs($quienPrograma)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'sede_id' => $sede->id,
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals($quienPrograma->id, $evaluado->poligrafista_id);
        $this->assertNull($evaluado->responsable_id);
    }

    public function test_programar_requiere_rol_repro(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $empresa = $this->usuarioEmpresa();
        $evaluado = $this->crearEvaluado();

        $this->actingAs($empresa)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $empresa->id,
            ])
            ->assertForbidden();
    }

    public function test_programar_valida_campos_requeridos(): void
    {
        $this->actingAs($this->usuarioRepro())
            ->post('/calendario/programar', [])
            ->assertSessionHasErrors(['evaluado_orden_id', 'fecha', 'hora_inicio', 'hora_fin', 'sede_id']);
    }

    public function test_programar_sin_poligrafista_es_valido(): void
    {
        $sede = Sede::factory()->create(['estado' => 1, 'capacidad' => 1]);
        $evaluado = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($this->usuarioRepro())
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '11:00',
                'sede_id' => $sede->id,
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals('programado', $evaluado->estado_programacion);
        $this->assertNotNull($evaluado->fecha_programada);
    }

    public function test_programar_valida_hora_fin_posterior_a_inicio(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();
        $evaluado = $this->crearEvaluado();

        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '14:00',
                'hora_fin' => '12:00', // Fin antes que inicio
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertSessionHasErrors('hora_fin');
    }

    // -------------------------------------------------------
    // Anti-traslape (CORE)
    // -------------------------------------------------------

    public function test_antitraslape_rechaza_solapamiento_mismo_poligrafista_misma_sede(): void
    {
        $sede = Sede::factory()->create(['estado' => 1, 'capacidad' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Cita existente: 9:00 - 12:00
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        // Intentar agendar 10:00 - 13:00 (se cruza)
        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '10:00',
                'hora_fin' => '13:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertSessionHasErrors('traslape');

        // El evaluado no debe haber cambiado
        $evaluado2->refresh();
        $this->assertEquals('pendiente_de_evaluacion', $evaluado2->estado_evaluacion);
    }

    public function test_antitraslape_permite_citas_consecutivas(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Cita existente: 9:00 - 12:00
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        // Agendar justo después: 12:00 - 14:00 (consecutiva, sin cruce)
        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '12:00',
                'hora_fin' => '14:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado2->refresh();
        $this->assertEquals('programado', $evaluado2->estado_programacion);
    }

    public function test_antitraslape_permite_diferente_sede(): void
    {
        $sedeA = Sede::factory()->create(['estado' => 1]);
        $sedeB = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Cita existente en Sede A
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sedeA->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        // Agendar en Sede B mismo horario → PERMITE (diferente sede)
        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '12:00',
                'sede_id' => $sedeB->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado2->refresh();
        $this->assertEquals('programado', $evaluado2->estado_programacion);
    }

    public function test_antitraslape_permite_diferente_poligrafista(): void
    {
        $sede = Sede::factory()->create(['estado' => 1, 'capacidad' => 2]);
        $polA = $this->usuarioRepro();
        $polB = $this->usuarioRepro();

        // Cita existente del polA
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $polA->id,
            'estado_programacion' => 'programado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        // Agendar con polB mismo horario mismo sede → PERMITE (diferente poligrafista)
        $this->actingAs($polB)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '12:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $polB->id,
            ])
            ->assertRedirect();

        $evaluado2->refresh();
        $this->assertEquals('programado', $evaluado2->estado_programacion);
    }

    public function test_antitraslape_permite_mismo_poligrafista_si_sede_tiene_capacidad(): void
    {
        $sede = Sede::factory()->create(['estado' => 1, 'capacidad' => 2]);
        $poligrafista = $this->usuarioRepro();

        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '10:00',
                'hora_fin' => '13:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado2->refresh();
        $this->assertEquals('programado', $evaluado2->estado_programacion);
    }

    public function test_antitraslape_ignora_citas_canceladas(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Cita CANCELADA existente: 9:00 - 12:00
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_evaluacion' => 'cancelado',
        ]);

        $evaluado2 = $this->crearEvaluado([
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        // Agendar mismo horario → PERMITE (cita anterior fue cancelada)
        $this->actingAs($poligrafista)
            ->post('/calendario/programar', [
                'evaluado_orden_id' => $evaluado2->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:00',
                'hora_fin' => '12:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado2->refresh();
        $this->assertEquals('programado', $evaluado2->estado_programacion);
    }

    // -------------------------------------------------------
    // Reprogramar
    // -------------------------------------------------------

    public function test_reprogramar_cita_exitosamente(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-15 09:00:00',
            'fecha_hora_fin' => '2026-03-15 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->patch('/calendario/evaluados/' . $evaluado->id . '/reprogramar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-22',
                'hora_inicio' => '14:00',
                'hora_fin' => '16:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
                'motivo_reprogramacion' => 'El candidato reagendó por viaje',
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals('2026-03-22 14:00:00', $evaluado->fecha_programada->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-03-22 16:00:00', $evaluado->fecha_hora_fin->format('Y-m-d H:i:s'));
        $this->assertEquals('reprogramado', $evaluado->estado_programacion);
    }

    public function test_reprogramar_cita_envia_correo_al_candidato(): void
    {
        Mail::fake();
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();
        $evaluado = $this->crearEvaluado([
            'email' => 'candidato.reprog@test.com',
            'fecha_programada' => '2026-03-15 09:00:00',
            'fecha_hora_fin' => '2026-03-15 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->patch('/calendario/evaluados/' . $evaluado->id . '/reprogramar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-22',
                'hora_inicio' => '14:00',
                'hora_fin' => '16:00',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
                'motivo_reprogramacion' => 'El candidato reagendó por viaje',
            ])
            ->assertRedirect();

        Mail::assertQueued(CitaProgramadaMail::class, function (CitaProgramadaMail $mail) use ($evaluado) {
            return $mail->evaluado->id === $evaluado->id && $mail->reprogramada === true;
        });
    }

    public function test_reprogramar_excluye_evaluado_actual_de_antitraslape(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        // Reprogramar misma fecha, ajustar solo la hora (9:30 - 11:30)
        // No debe lanzar traslape consigo mismo
        $this->actingAs($poligrafista)
            ->patch('/calendario/evaluados/' . $evaluado->id . '/reprogramar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha' => '2026-03-20',
                'hora_inicio' => '09:30',
                'hora_fin' => '11:30',
                'sede_id' => $sede->id,
                'poligrafista_id' => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals('09:30', $evaluado->fecha_programada->format('H:i'));
    }

    // -------------------------------------------------------
    // Cancelar Cita
    // -------------------------------------------------------

    public function test_cancelar_cita_exitosamente(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->delete('/calendario/evaluados/' . $evaluado->id . '/cancelar')
            ->assertRedirect(route('calendario.dia', ['fecha' => '2026-03-20']));

        $evaluado->refresh();
        // Fase 18: cancelar cita afecta estado_programacion
        $this->assertEquals('cancelado', $evaluado->estado_programacion);
        $this->assertNull($evaluado->fecha_programada);
        $this->assertNull($evaluado->fecha_hora_fin);
    }

    // -------------------------------------------------------
    // Programar desde Orden (Modal)
    // -------------------------------------------------------

    public function test_orden_show_muestra_boton_programar_cita(): void
    {
        $poligrafista = $this->usuarioRepro();
        $orden = Orden::factory()->create();
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'fecha_programada' => null,
        ]);

        $this->actingAs($poligrafista)
            ->get('/ordenes/' . $orden->id)
            ->assertOk()
            ->assertSee('Programar cita');
    }

    public function test_orden_show_muestra_boton_reprogramar_si_ya_tiene_cita(): void
    {
        $poligrafista = $this->usuarioRepro();
        $sede = Sede::factory()->create(['estado' => 1]);
        $orden = Orden::factory()->create();
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 11:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->get('/ordenes/' . $orden->id)
            ->assertOk()
            ->assertSee('Reprogramar');
    }

    // -------------------------------------------------------
    // Modelo: Scopes
    // -------------------------------------------------------

    public function test_scope_programados_filtra_correctamente(): void
    {
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'programado',
        ]);
        $this->crearEvaluado([
            'fecha_programada' => null,
            'estado_evaluacion' => 'pendiente_de_evaluacion',
        ]);
        // Fase 18: la exclusión del scope programados se basa en estado_programacion
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'cancelado',
        ]);

        $programados = EvaluadoOrden::programados()->get();
        $this->assertCount(1, $programados);
    }

    public function test_scope_pendientes_programar(): void
    {
        $this->crearEvaluado([
            'fecha_programada' => null,
            'estado_evaluacion' => 'pendiente_de_evaluacion',
        ]);
        // Fase 18: 'contactado' es un valor de estado_programacion, no estado_evaluacion
        $this->crearEvaluado([
            'fecha_programada' => null,
            'estado_programacion' => 'contactado',
        ]);
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'programado',
        ]);

        $pendientes = EvaluadoOrden::pendientesProgramar()->get();
        $this->assertCount(2, $pendientes);
    }

    public function test_scope_en_dia(): void
    {
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'programado',
        ]);
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-21 09:00:00',
            'estado_programacion' => 'programado',
        ]);

        $enDia = EvaluadoOrden::enDia('2026-03-20')->get();
        $this->assertCount(1, $enDia);
    }

    public function test_scope_programados_incluye_inasistencia(): void
    {
        // inasistencia ya NO se excluye del scope — debe aparecer en el calendario
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'inasistencia',
        ]);
        // Fase 18: la exclusión del scope se basa en estado_programacion
        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'estado_programacion' => 'cancelado',
        ]);

        $programados = EvaluadoOrden::programados()->get();
        $this->assertCount(1, $programados);
        $this->assertEquals('inasistencia', $programados->first()->estado_programacion);
    }

    public function test_dia_muestra_candidatos_con_inasistencia(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-15 09:00:00',
            'fecha_hora_fin'   => '2026-03-15 11:00:00',
            'sede_id'          => $sede->id,
            'poligrafista_id'  => $poligrafista->id,
            'estado_programacion' => 'inasistencia',
        ]);

        $this->actingAs($poligrafista)
            ->get('/calendario/dia/2026-03-15')
            ->assertOk()
            ->assertSee($evaluado->nombre);
    }

    public function test_reprogramar_guarda_fecha_programada_original(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        $evaluado = $this->crearEvaluado([
            'fecha_programada' => '2026-03-15 09:00:00',
            'fecha_hora_fin'   => '2026-03-15 11:00:00',
            'sede_id'          => $sede->id,
            'poligrafista_id'  => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        $this->actingAs($poligrafista)
            ->patch('/calendario/evaluados/' . $evaluado->id . '/reprogramar', [
                'evaluado_orden_id' => $evaluado->id,
                'fecha'             => '2026-03-22',
                'hora_inicio'       => '14:00',
                'hora_fin'          => '16:00',
                'sede_id'           => $sede->id,
                'poligrafista_id'   => $poligrafista->id,
            ])
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals('2026-03-22 14:00:00', $evaluado->fecha_programada->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-03-15 09:00:00', $evaluado->fecha_programada_original->format('Y-m-d H:i:s'));
        $this->assertEquals('reprogramado', $evaluado->estado_programacion);
    }

    public function test_dia_muestra_seccion_historica_de_reprogramados(): void
    {
        $sede = Sede::factory()->create(['estado' => 1]);
        $poligrafista = $this->usuarioRepro();

        // Candidato reprogramado: estaba el 15/03, ahora tiene cita el 22/03
        $evaluado = $this->crearEvaluado([
            'fecha_programada'          => '2026-03-22 14:00:00',
            'fecha_programada_original' => '2026-03-15 09:00:00',
            'fecha_hora_fin'            => '2026-03-22 16:00:00',
            'sede_id'                   => $sede->id,
            'poligrafista_id'           => $poligrafista->id,
            'estado_programacion'        => 'reprogramado',
        ]);

        // El día 22/03 muestra la cita activa (por fecha_programada)
        $this->actingAs($poligrafista)
            ->get('/calendario/dia/2026-03-22')
            ->assertOk()
            ->assertViewHas('citas', fn ($citas) => $citas->contains('id', $evaluado->id));

        // El día 15/03 muestra la sección histórica (por fecha_programada_original)
        $this->actingAs($poligrafista)
            ->get('/calendario/dia/2026-03-15')
            ->assertOk()
            ->assertViewHas('citasHistoricas', fn ($historicas) => $historicas->contains('id', $evaluado->id))
            ->assertSee($evaluado->nombre);
    }

    // -------------------------------------------------------
    // Modelo: Sede::tieneTraslape con rangos
    // -------------------------------------------------------

    public function test_sede_tiene_traslape_con_rango_cruzado(): void
    {
        $sede = Sede::factory()->create(['estado' => 1, 'capacidad' => 1]);
        $poligrafista = $this->usuarioRepro();

        $this->crearEvaluado([
            'fecha_programada' => '2026-03-20 09:00:00',
            'fecha_hora_fin' => '2026-03-20 12:00:00',
            'sede_id' => $sede->id,
            'poligrafista_id' => $poligrafista->id,
            'estado_programacion' => 'programado',
        ]);

        // Rango que se cruza: 10:00 - 13:00
        $this->assertTrue(
            $sede->tieneTraslape($poligrafista->id, '2026-03-20 10:00:00', '2026-03-20 13:00:00')
        );

        // Rango que NO se cruza: 12:00 - 14:00 (consecutivo)
        $this->assertFalse(
            $sede->tieneTraslape($poligrafista->id, '2026-03-20 12:00:00', '2026-03-20 14:00:00')
        );
    }

    public function test_user_scope_poligrafistas(): void
    {
        User::factory()->create(['role_as' => 3, 'estado' => 1]); // admin
        User::factory()->create(['role_as' => 2, 'estado' => 1]); // repro
        User::factory()->create(['role_as' => 1, 'estado' => 1]); // empresa
        User::factory()->create(['role_as' => 2, 'estado' => 0]); // repro inactivo

        $poligrafistas = User::poligrafistas()->get();
        // Solo los 2 activos con role_as >= 2
        $this->assertCount(2, $poligrafistas);
    }

    public function test_calendario_muestra_excel_y_filtros_encargado_empresa_fecha(): void
    {
        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario')
            ->assertOk()
            ->assertSee(route('calendario.excel'), false)
            ->assertSee('Excel')
            ->assertSee('Encargado')
            ->assertSee('Empresa')
            ->assertSee('Desde')
            ->assertSee('Hasta')
            ->assertSee('Programó')
            ->assertSee('Entrevistó');

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario/dia/2026-03-19')
            ->assertOk()
            ->assertSee('Encargado')
            ->assertSee('Empresa')
            ->assertDontSee('solo interno')
            ->assertSee(route('calendario.dia.excel', ['fecha' => '2026-03-19']), false);
    }

    public function test_excel_calendario_respeta_filtros_y_totales(): void
    {
        $polA = $this->usuarioRepro();
        $polB = $this->usuarioRepro();
        $sede = Sede::factory()->create();

        $this->crearEvaluado([
            'sede_id' => $sede->id,
            'poligrafista_id' => $polA->id,
            'tipo_servicio' => 'poligrafo',
            'fecha_programada' => '2026-03-19 09:00:00',
            'nombre' => 'Reyna',
            'apellidos' => 'Ixac',
        ]);
        $this->crearEvaluado([
            'sede_id' => $sede->id,
            'poligrafista_id' => $polB->id,
            'tipo_servicio' => 'vsa',
            'fecha_programada' => '2026-03-19 10:00:00',
            'nombre' => 'Iris',
            'apellidos' => 'Velasquez',
        ]);

        $admin = $this->usuarioAdmin();
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $mes = $this->actingAs($admin)
            ->get('/calendario/excel?mes=3&anio=2026')
            ->assertOk();
        $contenidoMes = $this->contenidoDescargaExcel($mes);
        $this->assertStringContainsString('Reyna', $contenidoMes);
        $this->assertStringContainsString('Iris', $contenidoMes);
        $this->assertStringContainsString('Programó', $contenidoMes);
        $this->assertStringContainsString('Encargado', $contenidoMes);
        $this->assertStringContainsString('Entrevistó', $contenidoMes);

        $filtrado = $this->actingAs($admin)
            ->get('/calendario/excel?mes=3&anio=2026&poligrafista_id='.$polA->id)
            ->assertOk();
        $contenidoFiltrado = $this->contenidoDescargaExcel($filtrado);
        $this->assertStringContainsString('Reyna', $contenidoFiltrado);
        $this->assertStringNotContainsString('Iris', $contenidoFiltrado);

        $this->crearEvaluado([
            'sede_id' => $sede->id,
            'poligrafista_id' => $polA->id,
            'tipo_servicio' => 'poligrafo',
            'fecha_programada' => '2026-03-26 09:00:00',
            'nombre' => 'Fuera',
            'apellidos' => 'Rango',
        ]);

        $rango = $this->actingAs($admin)
            ->get('/calendario/excel?fecha_desde=2026-03-19&fecha_hasta=2026-03-25&mes=3&anio=2026')
            ->assertOk();
        $contenidoRango = $this->contenidoDescargaExcel($rango);
        $this->assertStringContainsString('Reyna', $contenidoRango);
        $this->assertStringContainsString('Iris', $contenidoRango);
        $this->assertStringNotContainsString('Fuera', $contenidoRango);
        $this->assertStringContainsString('calendario-2026-03-19_2026-03-25', $rango->headers->get('content-disposition') ?? '');
    }

    public function test_calendario_muestra_informe_final_y_subio_pdf_en_historial(): void
    {
        $repro = $this->usuarioRepro();
        $subio = $this->usuarioAdmin();
        $empresa = \App\Models\Empresa::factory()->create(['estado' => 1]);
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);

        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Pedro',
            'apellidos' => 'Informe',
            'informe_final_responsable_id' => $repro->id,
            'informe_final_subido_por' => $subio->id,
            'archivo_resultado_final' => 'resultados/test/final.pdf',
            'estado_evaluacion' => 'informe_final_enviado',
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-20 11:00:00',
        ]);

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?mes=3&anio=2026')
            ->assertOk()
            ->assertSee('Informe final')
            ->assertSee('Subió PDF final')
            ->assertSee($repro->name)
            ->assertSee($subio->name);
    }

    public function test_calendario_export_html_incluye_columnas_informe_final(): void
    {
        $repro = $this->usuarioRepro();
        $empresa = \App\Models\Empresa::factory()->create(['nombre' => 'Cliente Calendario', 'estado' => 1]);
        $reclutador = User::factory()->create(['name' => 'Recluta Excel', 'role_as' => 1, 'estado' => 1]);
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'reclutador_id' => $reclutador->id,
            'codigo_orden' => 'ORD-CAL-EXCEL',
            'created_at' => '2026-02-28 11:00:00',
        ]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'informe_final_responsable_id' => $repro->id,
            'archivo_resultado_final' => 'resultados/x.pdf',
            'informe_final_subido_por' => $repro->id,
            'fecha_programada' => '2026-03-18 09:15:00',
            'puesto_evaluar' => 'Bodega',
            'resultado' => 'aprobado',
            'tipo_servicio' => 'poligrafo',
            'sede_region_empresa' => 'Agencia Xela',
            'dpi' => '1234567890101',
        ]);

        $html = (new CalendarioExport(collect([$evaluado->fresh([
            'informeFinalResponsable',
            'informeFinalSubidoPor',
            'orden.empresa',
            'orden.reclutador',
            'responsable',
        ])])))->toHtmlTable();

        $this->assertStringContainsString('Informe final (responsable)', $html);
        $this->assertStringContainsString('Subió informe final', $html);
        $this->assertStringContainsString('Fecha de la prueba', $html);
        $this->assertStringContainsString('Fecha de creación de la orden', $html);
        $this->assertStringContainsString('18/03/2026', $html);
        $this->assertStringContainsString('28/02/2026', $html);
        $this->assertStringContainsString('09:15', $html);
        $this->assertStringContainsString('Código orden', $html);
        $this->assertStringContainsString('ORD-CAL-EXCEL', $html);
        $this->assertStringContainsString('Resultado', $html);
        $this->assertStringContainsString('Aprobado', $html);
        $this->assertStringContainsString('Puesto', $html);
        $this->assertStringContainsString('Bodega', $html);
        $this->assertStringContainsString('Agencia Xela', $html);
        $this->assertStringContainsString('Recluta Excel', $html);
        $this->assertStringContainsString($repro->name, $html);
    }

    public function test_historial_incluye_procesos_en_curso_y_filtra_empresa_fecha(): void
    {
        $empresaA = \App\Models\Empresa::factory()->create(['nombre' => 'ABC Center', 'estado' => 1]);
        $empresaB = \App\Models\Empresa::factory()->create(['nombre' => 'OTRA SA', 'estado' => 1]);
        $ordenA = Orden::factory()->create(['empresa_id' => $empresaA->id]);
        $ordenB = Orden::factory()->create(['empresa_id' => $empresaB->id]);

        EvaluadoOrden::factory()->create([
            'orden_id' => $ordenA->id,
            'nombre' => 'Juan',
            'apellidos' => 'Cumes',
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-19 09:00:00',
        ]);
        EvaluadoOrden::factory()->create([
            'orden_id' => $ordenB->id,
            'nombre' => 'Maria',
            'apellidos' => 'Lopez',
            'estado_evaluacion' => 'informe_final_enviado',
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-21 10:00:00',
        ]);

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?mes=3&anio=2026')
            ->assertOk()
            ->assertSee('Juan')
            ->assertSee('Cumes')
            ->assertSee('Maria')
            ->assertSee('Entrevistó');

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?empresa_id='.$empresaA->id.'&mes=3&anio=2026')
            ->assertOk()
            ->assertSee('Juan')
            ->assertSee('ABC Center')
            ->assertDontSee('Maria');

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?fecha=2026-03-19')
            ->assertOk()
            ->assertSee('Juan')
            ->assertDontSee('Maria');

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?fecha_desde=2026-03-19&fecha_hasta=2026-03-25&mes=3&anio=2026')
            ->assertOk()
            ->assertSee('Juan')
            ->assertSee('Maria');
    }

    public function test_filtro_encargado_usa_responsable_id(): void
    {
        $encargado = $this->usuarioRepro();
        $otro = $this->usuarioRepro();

        $this->crearEvaluado([
            'nombre' => 'Ana',
            'apellidos' => 'Encargada',
            'responsable_id' => $encargado->id,
            'poligrafista_id' => $otro->id,
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-19 09:00:00',
        ]);
        $this->crearEvaluado([
            'nombre' => 'Luis',
            'apellidos' => 'Otro',
            'responsable_id' => $otro->id,
            'poligrafista_id' => $encargado->id,
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-19 10:00:00',
        ]);

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario?encargado_id='.$encargado->id.'&mes=3&anio=2026')
            ->assertOk()
            ->assertSee('Ana')
            ->assertDontSee('Luis');
    }

    public function test_filtros_entrevisto_e_informe_final(): void
    {
        $persona = $this->usuarioRepro();
        $otro = $this->usuarioRepro();

        $this->crearEvaluado([
            'nombre' => 'Rosa',
            'apellidos' => 'Entrevistada',
            'entrevistador_id' => $persona->id,
            'informe_final_responsable_id' => $otro->id,
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-19 09:00:00',
        ]);
        $this->crearEvaluado([
            'nombre' => 'Pedro',
            'apellidos' => 'Informe',
            'entrevistador_id' => $otro->id,
            'informe_final_responsable_id' => $persona->id,
            'estado_programacion' => 'programado',
            'fecha_programada' => '2026-03-19 10:00:00',
        ]);

        $admin = $this->usuarioAdmin();

        $this->actingAs($admin)
            ->get('/calendario?entrevistador_id='.$persona->id.'&mes=3&anio=2026')
            ->assertOk()
            ->assertSee('name="entrevistador_id"', false)
            ->assertSee('Rosa')
            ->assertDontSee('Pedro');

        $this->actingAs($admin)
            ->get('/calendario?informe_final_id='.$persona->id.'&mes=3&anio=2026')
            ->assertOk()
            ->assertSee('name="informe_final_id"', false)
            ->assertSee('Pedro')
            ->assertDontSee('Rosa');

        $this->actingAs($admin)
            ->get('/calendario/dia/2026-03-19?entrevistador_id='.$persona->id)
            ->assertOk()
            ->assertSee('name="informe_final_id"', false)
            ->assertViewHas('citas', fn ($citas) => $citas->pluck('nombre')->all() === ['Rosa']);
    }

    public function test_cuentas_tecnicas_no_salen_en_filtros_de_personal(): void
    {
        $tecnica = $this->usuarioRepro();
        $tecnica->update(['name' => 'Cuenta Tecnica Oculta']);
        $personal = $this->usuarioRepro();
        $personal->update(['name' => 'Personal Visible']);
        config(['app.personal_oculto_ids' => [$tecnica->id]]);

        $this->actingAs($this->usuarioAdmin())
            ->get('/calendario')
            ->assertOk()
            ->assertSee('Personal Visible')
            ->assertDontSee('Cuenta Tecnica Oculta');
    }

    public function test_empresa_no_descarga_excel_calendario(): void
    {
        $this->actingAs($this->usuarioEmpresa())
            ->get('/calendario/excel')
            ->assertForbidden();
    }

    private function contenidoDescargaExcel($response): string
    {
        $base = $response->baseResponse;
        $raw = '';
        if ($base instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            $raw = (string) file_get_contents($base->getFile()->getPathname());
        } elseif ((string) $response->getContent() !== '') {
            $raw = (string) $response->getContent();
        } elseif (method_exists($response, 'streamedContent')) {
            $raw = (string) $response->streamedContent();
        }

        if ($raw !== '' && str_starts_with($raw, 'PK') && class_exists(\ZipArchive::class)) {
            $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
            file_put_contents($tmp, $raw);
            $zip = new \ZipArchive();
            $abierto = $zip->open($tmp);
            $xml = '';
            if ($abierto === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $xml .= (string) $zip->getFromIndex($i);
                }
                $zip->close();
            }
            @unlink($tmp);

            return $xml !== '' ? $xml : $raw;
        }

        return $raw;
    }
}
