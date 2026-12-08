<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\Empresa;
use App\Models\EvaluadoOrden;
use App\Models\Orden;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\CreatesRolesAndPermissions;
use Tests\TestCase;

class OrdenesControllerTest extends TestCase
{
    use RefreshDatabase, WithFaker, CreatesRolesAndPermissions;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->setUpRolesAndPermissions();
    }

    public function test_admin_puede_acceder_a_listado_de_ordenes()
    {
        // Crear usuario admin
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        // Crear empresa
        $empresa = Empresa::factory()->create();
        
        // Crear orden
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id
        ]);

        // Autenticar como admin
        $response = $this->actingAs($admin)
                         ->get(route('ordenes.index'));

        $response->assertStatus(200);
        $response->assertSee($orden->codigo_orden);
    }

    public function test_usuario_empresa_solo_ve_sus_ordenes()
    {
        // Crear empresa
        $empresa1 = Empresa::factory()->create();
        $empresa2 = Empresa::factory()->create();
        
        // Crear usuario empresa
        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa1->id]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());
        
        // Crear órdenes
        $ordenPropia = Orden::factory()->create([
            'empresa_id' => $empresa1->id,
            'creado_por' => $userEmpresa->id
        ]);
        
        $ordenAjena = Orden::factory()->create([
            'empresa_id' => $empresa2->id,
            'creado_por' => $userEmpresa->id
        ]);

        // Autenticar como usuario empresa
        $response = $this->actingAs($userEmpresa)
                         ->get(route('ordenes.index'));

        $response->assertStatus(200);
        $response->assertSee($ordenPropia->codigo_orden);
        $response->assertDontSee($ordenAjena->codigo_orden);
    }

    public function test_puede_crear_nueva_orden()
    {
        // Crear admin y empresa
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        $empresa = Empresa::factory()->create();

        // Datos de la orden
        $ordenData = [
            'empresa_id' => $empresa->id,
            'observaciones_internas' => 'Test de creación de orden',
            'prioridad' => 'normal',
            'evaluados' => [
                [
                    'nombre' => 'Juan Carlos',
                    'apellidos' => 'Pérez López', 
                    'dpi' => '1234567890123',
                    'telefono' => '23451234',
                    'email' => 'juan@test.com',
                    'tipo_servicio' => 'poligrafo',
                    'tipo_formulario' => 'preempleo'
                ]
            ]
        ];

        // Crear orden
        $response = $this->actingAs($admin)
                         ->post(route('ordenes.store'), $ordenData);

        // Verificar redirección
        $response->assertStatus(302);
        
        // Verificar que la orden fue creada
        $orden = Orden::where('empresa_id', $empresa->id)->first();
        $this->assertNotNull($orden);
        $this->assertEquals('normal', $orden->prioridad);
        
        // Verificar evaluado creado con datos granulares
        $this->assertCount(1, $orden->evaluados);
        $evaluado = $orden->evaluados->first();
        $this->assertEquals('Juan Carlos', $evaluado->nombre);
        $this->assertEquals('1234567890123', $evaluado->dpi);
        $this->assertEquals('poligrafo', $evaluado->tipo_servicio);
        $this->assertEquals('preempleo', $evaluado->tipo_formulario);
    }

    public function test_no_crea_la_orden_sin_telefono_principal(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        $empresa = Empresa::factory()->create();

        $response = $this->actingAs($admin)->post(route('ordenes.store'), [
            'empresa_id' => $empresa->id,
            'prioridad' => 'normal',
            'evaluados' => [[
                'nombre' => 'Pablo',
                'apellidos' => 'Valiente',
                'dpi' => '1234567890123',
                'email' => 'pablo@test.com',
                'telefono' => '',
                'tipo_servicio' => 'vsa',
                'tipo_formulario' => 'preempleo',
            ]],
        ]);

        $response->assertSessionHasErrors('evaluados.0.telefono');
        $this->assertDatabaseMissing('evaluados_orden', ['dpi' => '1234567890123']);
    }

    public function test_puede_ver_detalle_de_orden()
    {
        // Crear usuario admin
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        // Crear empresa
        $empresa = Empresa::factory()->create();
        
        // Crear orden
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id
        ]);

        // Ver detalle
        $response = $this->actingAs($admin)
                         ->get(route('ordenes.show', $orden));

        $response->assertStatus(200);
        $response->assertSee($orden->codigo_orden);
        $response->assertSee($empresa->nombre);
    }

    public function test_puede_editar_orden()
    {
        // Crear usuario admin
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        // Crear empresa
        $empresa = Empresa::factory()->create();
        
        // Crear orden
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id
        ]);

        // Acceder a edición
        $response = $this->actingAs($admin)
                         ->get(route('ordenes.edit', $orden));

        $response->assertStatus(200);
        $response->assertSee($orden->codigo_orden);

        // Actualizar orden
        $datosActualizados = [
            'empresa_id' => $empresa->id,
            'observaciones_internas' => 'Orden actualizada',
            'evaluados' => [
                [
                    'nombre' => 'Juan Pérez Actualizado',
                    'apellidos' => 'García López',
                    'dpi' => '2345678901234',
                    'email' => 'juan.actualizado@example.com',
                    'telefono' => '55441122',
                    'tipo_servicio' => 'vsa',
                    'tipo_formulario' => 'periodica'
                ]
            ]
        ];

        $response = $this->actingAs($admin)
                         ->put(route('ordenes.update', $orden), $datosActualizados);

        $response->assertRedirect(route('ordenes.show', $orden));
        
        // Verificar actualización
        $orden->refresh();
        $this->assertEquals('Orden actualizada', $orden->observaciones_internas);
        
        // Verificar evaluado actualizado
        $evaluado = $orden->evaluados()->first();
        $this->assertEquals('vsa', $evaluado->tipo_servicio);
        $this->assertEquals('periodica', $evaluado->tipo_formulario);
    }

    public function test_usuario_empresa_puede_editar_su_orden_sin_enviar_empresa_id()
    {
        $empresa = Empresa::factory()->create();
        $usuarioEmpresa = User::factory()->create([
            'role_as' => 1,
            'empresa_id' => $empresa->id,
        ]);
        $usuarioEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $usuarioEmpresa->id,
            'estado' => 'orden_recibida',
        ]);

        $response = $this->actingAs($usuarioEmpresa)
            ->put(route('ordenes.update', $orden), [
                'observaciones_internas' => 'Edicion desde empresa sin empresa_id',
                'evaluados' => [
                    [
                        'nombre' => 'Cliente Empresa',
                        'apellidos' => 'Editado',
                        'dpi' => '3456789012345',
                        'email' => 'cliente.empresa@test.com',
                        'telefono' => '55112233',
                        'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                ],
            ]);

        $response->assertRedirect(route('ordenes.show', $orden));

        $orden->refresh();
        $this->assertEquals($empresa->id, $orden->empresa_id);
        $this->assertDatabaseHas('evaluados_orden', [
            'orden_id' => $orden->id,
            'dpi' => '3456789012345',
            'nombre' => 'Cliente Empresa',
        ]);
    }

    public function test_puede_reenviar_correo_a_evaluado()
    {
        Mail::fake();

        // Crear usuario admin
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        // Crear empresa y orden
        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id
        ]);
        
        // Crear evaluado con email
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'email' => 'evaluado@test.com',
            'cuestionario_completado' => false,
            'token_expira_at' => now()->addDays(30),
        ]);

        // Reenviar correo
        $response = $this->actingAs($admin)
                         ->post(route('evaluados.reenviar-correo', $evaluado));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        
        // Verificar que se envió el email (usa assertQueued porque el Mailable implementa ShouldQueue)
        Mail::assertQueued(\App\Mail\EvaluadoAsignadoMail::class, function ($mail) {
            return $mail->hasTo('evaluado@test.com');
        });
    }

    public function test_no_puede_reenviar_correo_si_evaluado_no_tiene_email()
    {
        // Crear usuario admin
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        
        // Crear empresa y orden
        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id
        ]);
        
        // Crear evaluado con email vacío (no null para evitar constraint)
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'email' => '',
            'cuestionario_completado' => false,
        ]);

        // Intentar reenviar correo
        $response = $this->actingAs($admin)
                         ->post(route('evaluados.reenviar-correo', $evaluado));

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    // === R4: Campo Sede/Región del Evaluado ===

    public function test_r4_sede_region_empresa_se_guarda_al_crear_orden(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();

        $response = $this->actingAs($admin)
            ->post(route('ordenes.store'), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'nombre' => 'María',
                        'apellidos' => 'López',
                        'dpi' => '9876543210123',
                        'email' => 'maria@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                        'puesto_evaluar' => 'Analista',
                        'sede_region_empresa' => 'Regional Norte',
                    ]
                ]
            ]);

        $response->assertStatus(302);

        $evaluado = EvaluadoOrden::where('dpi', '9876543210123')->first();
        $this->assertNotNull($evaluado);
        $this->assertEquals('Regional Norte', $evaluado->sede_region_empresa);
    }

    public function test_r4_sede_region_empresa_es_nullable_al_crear(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();

        $response = $this->actingAs($admin)
            ->post(route('ordenes.store'), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'nombre' => 'Carlos',
                        'apellidos' => 'Gómez',
                        'dpi' => '1111111111111',
                        'email' => 'carlos@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'vsa',
                        'tipo_formulario' => 'periodica',
                    ]
                ]
            ]);

        $response->assertStatus(302);

        $evaluado = EvaluadoOrden::where('dpi', '1111111111111')->first();
        $this->assertNotNull($evaluado);
        $this->assertNull($evaluado->sede_region_empresa);
    }

    public function test_r4_sede_region_empresa_se_actualiza_al_editar_orden(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'sede_region_empresa' => null,
        ]);

        $response = $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'id' => $evaluado->id,
                        'nombre' => $evaluado->nombre,
                        'apellidos' => $evaluado->apellidos,
                        'dpi' => $evaluado->dpi,
                        'email' => $evaluado->email,
                    'telefono' => '55551234',
                    'tipo_servicio' => $evaluado->tipo_servicio,
                        'tipo_formulario' => $evaluado->tipo_formulario,
                        'sede_region_empresa' => 'Sucursal Centro',
                    ]
                ]
            ]);

        $response->assertStatus(302);

        $evaluado->refresh();
        $this->assertEquals('Sucursal Centro', $evaluado->sede_region_empresa);
    }

    public function test_actualizar_orden_agregando_nuevo_evaluado_preserva_existente_y_campos_criticos(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        $evaluadoExistente = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Evaluado',
            'apellidos' => 'Original',
            'dpi' => '1111111111111',
            'email' => 'existente@test.com',
            'estado_evaluacion' => 'pendiente_de_evaluacion', 'estado_programacion' => 'reprogramado',
            'fecha_programada' => now()->addDays(3),
            'token_unico' => 'token-existente',
            'token_expira_at' => now()->addDays(30),
        ]);

        $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'id' => $evaluadoExistente->id,
                        'nombre' => $evaluadoExistente->nombre,
                        'apellidos' => $evaluadoExistente->apellidos,
                        'dpi' => $evaluadoExistente->dpi,
                        'email' => $evaluadoExistente->email,
                    'telefono' => '55551234',
                    'tipo_servicio' => $evaluadoExistente->tipo_servicio,
                        'tipo_formulario' => $evaluadoExistente->tipo_formulario,
                    ],
                    [
                        'nombre' => 'Evaluado',
                        'apellidos' => 'Nuevo',
                        'dpi' => '2222222222222',
                        'email' => 'nuevo@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                ],
            ])
            ->assertStatus(302);

        $orden->refresh();
        $this->assertCount(2, $orden->evaluados);

        $evaluadoExistente->refresh();
        $this->assertEquals('pendiente_de_evaluacion', $evaluadoExistente->estado_evaluacion);
        $this->assertNotNull($evaluadoExistente->fecha_programada);
        $this->assertEquals('token-existente', $evaluadoExistente->token_unico);

        $this->assertDatabaseHas('evaluados_orden', [
            'orden_id' => $orden->id,
            'dpi' => '2222222222222',
        ]);
    }

    public function test_actualizar_orden_sin_id_en_existente_lo_reconoce_y_permite_agregar_otro(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        $existente = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Evaluado',
            'apellidos' => 'Prueba',
            'dpi' => '1234567896541',
            'tipo_servicio' => 'poligrafo',
            'tipo_formulario' => 'preempleo',
            'email' => 'existente@test.com',
                    'telefono' => '55551234',
            'estado_evaluacion' => 'pendiente_de_evaluacion', 'estado_programacion' => 'reprogramado',
            'fecha_programada' => now()->addDay(),
        ]);

        $response = $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    // Simula payload sin id (caso reportado en producción)
                    [
                        'nombre' => 'Evaluado',
                        'apellidos' => 'Prueba',
                        'dpi' => '1234567896541',
                        'email' => 'existente@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                    [
                        'nombre' => 'Maria',
                        'apellidos' => 'Rivera',
                        'dpi' => '9999999999999',
                        'email' => 'maria.rivera@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'vsa',
                        'tipo_formulario' => 'periodica',
                    ],
                ],
            ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->assertEquals(2, $orden->evaluados()->count());
        $this->assertEquals(1, $orden->evaluados()->where('dpi', '1234567896541')->count());

        $existente->refresh();
        $this->assertEquals('pendiente_de_evaluacion', $existente->estado_evaluacion);
        $this->assertNotNull($existente->fecha_programada);
        $this->assertEquals('Evaluado', $existente->nombre);
        $this->assertEquals('Prueba', $existente->apellidos);

        $this->assertDatabaseHas('evaluados_orden', [
            'orden_id' => $orden->id,
            'dpi' => '9999999999999',
            'telefono' => '55551234',
            'tipo_servicio' => 'vsa',
        ]);
    }

    public function test_actualizar_orden_con_mismo_dpi_servicio_sin_id_actualiza_existente_y_no_duplica(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Evaluado',
            'apellidos' => 'Prueba',
            'dpi' => '1234567896541',
            'tipo_servicio' => 'poligrafo',
            'tipo_formulario' => 'preempleo',
            'email' => 'existente@test.com',
                    'telefono' => '55551234',
        ]);

        $response = $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'nombre' => 'Persona',
                        'apellidos' => 'Distinta',
                        'dpi' => '1234567896541',
                        'email' => 'otro@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                ],
            ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->assertEquals(1, $orden->evaluados()->count());

        $actualizado = $orden->evaluados()->first();
        $this->assertEquals('Persona', $actualizado->nombre);
        $this->assertEquals('Distinta', $actualizado->apellidos);
        $this->assertEquals('otro@test.com', $actualizado->email);
    }

    public function test_actualizar_orden_con_id_vacio_en_existente_actualiza_y_no_duplica(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Evaluado',
            'apellidos' => 'Prueba',
            'dpi' => '1234567896541',
            'tipo_servicio' => 'poligrafo',
            'tipo_formulario' => 'preempleo',
            'email' => 'existente@test.com',
                    'telefono' => '55551234',
        ]);

        $response = $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'id' => '',
                        'nombre' => 'Evaluado',
                        'apellidos' => 'Prueba',
                        'dpi' => '1234567896541',
                        'email' => 'existente@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                    [
                        'nombre' => 'Maria',
                        'apellidos' => 'Rivera',
                        'dpi' => '9999999999999',
                        'email' => 'maria.rivera@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'vsa',
                        'tipo_formulario' => 'periodica',
                    ],
                ],
            ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->assertEquals(2, $orden->evaluados()->count());
        $this->assertEquals(1, $orden->evaluados()->where('dpi', '1234567896541')->count());
        $this->assertEquals(1, $orden->evaluados()->where('dpi', '9999999999999')->count());
    }

    public function test_actualizar_orden_cambio_dpi_sin_id_preserva_estados_y_no_duplica(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        $existente = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'PRUEBA',
            'apellidos' => 'NUMERO PRUEBA DUPLICACIÓN',
            'dpi' => '1111111111111',
            'tipo_servicio' => 'poligrafo',
            'tipo_formulario' => 'preempleo',
            'email' => 'prueba@test.com',
                    'telefono' => '55551234',
            'estado_formulario' => 'formulario_completado_y_recibido',
            'estado_programacion' => 'programado',
            'estado_evaluacion' => 'pendiente_de_evaluacion',
            'cuestionario_completado' => true,
            'cuestionario_completado_at' => now(),
            'fecha_programada' => now()->addDay(),
        ]);

        $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    [
                        'nombre' => 'PRUEBA',
                        'apellidos' => 'NUMERO PRUEBA DUPLICACIÓN',
                        'dpi' => '2222222222222',
                        'email' => 'prueba@test.com',
                    'telefono' => '55551234',
                    'tipo_servicio' => 'poligrafo',
                        'tipo_formulario' => 'preempleo',
                    ],
                ],
            ])
            ->assertStatus(302);

        $this->assertEquals(1, $orden->evaluados()->count());

        $existente->refresh();
        $this->assertEquals('2222222222222', $existente->dpi);
        $this->assertEquals('formulario_completado_y_recibido', $existente->estado_formulario);
        $this->assertEquals('programado', $existente->estado_programacion);
        $this->assertTrue($existente->cuestionario_completado);
        $this->assertNotNull($existente->fecha_programada);
    }

    public function test_cambiar_dpi_de_un_evaluado_conserva_el_enlace_y_al_otro(): void
    {
        [$admin, $empresa, $orden] = $this->ordenConDosEvaluadosMismoServicio();
        $cristopher = $orden->evaluados()->where('dpi', '3403384231403')->first();
        $carlos = $orden->evaluados()->where('dpi', '3403384231413')->first();
        $tokenCristopher = $cristopher->token_unico;

        $this->actingAs($admin)
            ->get(route('ordenes.edit', $orden))
            ->assertOk()
            ->assertSee('El candidato entra con este número', false);

        $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    $this->filaEvaluado($cristopher, ['dpi' => '2615487930101']),
                    $this->filaEvaluado($carlos),
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cristopher->refresh();
        $carlos->refresh();
        $this->assertSame('2615487930101', $cristopher->dpi);
        $this->assertSame($tokenCristopher, $cristopher->token_unico);
        $this->assertSame('3403384231413', $carlos->dpi);
        $this->assertSame(2, $orden->evaluados()->count());
    }

    public function test_poner_el_dpi_de_otro_evaluado_del_mismo_servicio_explica_el_choque(): void
    {
        [$admin, $empresa, $orden] = $this->ordenConDosEvaluadosMismoServicio();
        $cristopher = $orden->evaluados()->where('dpi', '3403384231403')->first();
        $carlos = $orden->evaluados()->where('dpi', '3403384231413')->first();

        $response = $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    $this->filaEvaluado($cristopher, ['dpi' => '3403384231413']),
                    $this->filaEvaluado($carlos),
                ],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $mensaje = session('error');
        $this->assertStringContainsString('Cristopher Rafael de León de León y Carlos Trujillo Lopez', $mensaje);
        $this->assertStringContainsString('3403384231413', $mensaje);
        $this->assertStringNotContainsString('SQLSTATE', $mensaje);
        $this->assertStringNotContainsString('Integrity constraint', $mensaje);

        $this->assertSame('3403384231403', $cristopher->fresh()->dpi);
        $this->assertSame('3403384231413', $carlos->fresh()->dpi);
    }

    public function test_intercambiar_dpi_de_dos_evaluados_se_guarda_sin_perder_el_enlace(): void
    {
        [$admin, $empresa, $orden] = $this->ordenConDosEvaluadosMismoServicio();
        $cristopher = $orden->evaluados()->where('dpi', '3403384231403')->first();
        $carlos = $orden->evaluados()->where('dpi', '3403384231413')->first();
        $tokenCristopher = $cristopher->token_unico;
        $tokenCarlos = $carlos->token_unico;

        $this->actingAs($admin)
            ->put(route('ordenes.update', $orden), [
                'empresa_id' => $empresa->id,
                'evaluados' => [
                    $this->filaEvaluado($cristopher, ['dpi' => '3403384231413']),
                    $this->filaEvaluado($carlos, ['dpi' => '3403384231403']),
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cristopher->refresh();
        $carlos->refresh();
        $this->assertSame('3403384231413', $cristopher->dpi);
        $this->assertSame('3403384231403', $carlos->dpi);
        $this->assertSame($tokenCristopher, $cristopher->token_unico);
        $this->assertSame($tokenCarlos, $carlos->token_unico);
        $this->assertSame(2, $orden->evaluados()->count());
    }

    /**
     * @return array{0: User, 1: Empresa, 2: Orden}
     */
    private function ordenConDosEvaluadosMismoServicio(): array
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $admin->id,
        ]);

        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Cristopher Rafael',
            'apellidos' => 'de León de León',
            'dpi' => '3403384231403',
            'tipo_servicio' => 'vsa',
            'tipo_formulario' => 'preempleo',
            'email' => 'cristopher@test.com',
                    'telefono' => '55551234',
            'token_unico' => str_repeat('a', 32),
        ]);
        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'nombre' => 'Carlos',
            'apellidos' => 'Trujillo Lopez',
            'dpi' => '3403384231413',
            'tipo_servicio' => 'vsa',
            'tipo_formulario' => 'preempleo',
            'email' => 'carlos@test.com',
                    'telefono' => '55551234',
            'token_unico' => str_repeat('b', 32),
        ]);

        return [$admin, $empresa, $orden];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function filaEvaluado(EvaluadoOrden $evaluado, array $overrides = []): array
    {
        return array_merge([
            'id' => $evaluado->id,
            'nombre' => $evaluado->nombre,
            'apellidos' => $evaluado->apellidos,
            'dpi' => $evaluado->dpi,
            'email' => $evaluado->email,
                    'telefono' => '55551234',
                    'tipo_servicio' => $evaluado->tipo_servicio,
            'tipo_formulario' => $evaluado->tipo_formulario,
        ], $overrides);
    }

    // =========================================================
    // R1 — Auto-cambio de estados por acciones
    // =========================================================

    public function test_r1_crear_evaluado_con_email_establece_link_enviado(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role_as' => 3]);
        $empresa = Empresa::factory()->create();
        $sede = \App\Models\Sede::factory()->create(['estado' => 1]);

        $response = $this->actingAs($admin)->post(route('ordenes.store'), [
            'empresa_id'   => $empresa->id,
            'sede_id'      => $sede->id,
            'tipo_servicio' => ['vsa'],
            'evaluados' => [[
                'nombre'         => 'Juan',
                'apellidos'      => 'Pérez',
                'dpi'            => '1234567890101',
                'email'          => 'juan@example.com',
                    'telefono' => '55551234',
                    'tipo_servicio'  => 'vsa',
                'tipo_formulario'=> 'preempleo',
            ]],
        ]);

        $evaluado = EvaluadoOrden::where('email', 'juan@example.com')->first();
        $this->assertNotNull($evaluado);
        // Fase 18: al crear con email se avanza estado_formulario a link_enviado;
        // estado_evaluacion permanece en pendiente_de_evaluacion (es independiente)
        $this->assertEquals('link_enviado', $evaluado->estado_formulario);
        $this->assertEquals('pendiente_de_evaluacion', $evaluado->estado_evaluacion);
        $this->assertTrue($evaluado->token_expira_at->greaterThan(now()->addDays(29)));
    }

    public function test_i13b_crear_evaluado_token_expira_minimo_30_dias(): void
    {
        Mail::fake();
        Config::create(['currency' => 'GTQ Q', 'dias_vigencia_token' => 31]);

        $admin = User::factory()->create(['role_as' => 3]);
        $empresa = Empresa::factory()->create();
        $sede = \App\Models\Sede::factory()->create(['estado' => 1]);

        $this->actingAs($admin)->post(route('ordenes.store'), [
            'empresa_id'   => $empresa->id,
            'sede_id'      => $sede->id,
            'tipo_servicio' => ['vsa'],
            'evaluados' => [[
                'nombre'         => 'Ana',
                'apellidos'      => 'López',
                'dpi'            => '9876543210101',
                'email'          => 'ana@example.com',
                    'telefono' => '55551234',
                    'tipo_servicio'  => 'vsa',
                'tipo_formulario'=> 'preempleo',
            ]],
        ])->assertRedirect();

        $evaluado = EvaluadoOrden::where('email', 'ana@example.com')->first();
        $this->assertNotNull($evaluado);
        $this->assertTrue($evaluado->token_expira_at->greaterThan(now()->addDays(29)));
        $this->assertTrue($evaluado->token_expira_at->lessThanOrEqualTo(now()->addDays(31)->addMinute()));
    }

    public function test_r1_reenviar_correo_establece_link_enviado_formulario(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role_as' => 3]);
        $empresa = Empresa::factory()->create();
        $sede = \App\Models\Sede::factory()->create(['estado' => 1]);
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id, 'sede_id' => $sede->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id'           => $orden->id,
            'email'              => 'test@example.com',
            'estado_formulario'  => 'link_pendiente',
            'estado_evaluacion'  => 'pendiente_de_evaluacion',
            'token_unico'        => 'test-token-abc',
            'token_expira_at'    => now()->addDays(30),
        ]);

        $this->actingAs($admin)->post(route('evaluados.reenviar-correo', $evaluado));

        $evaluado->refresh();
        // Reenviar link solo afecta estado_formulario, nunca estado_evaluacion
        $this->assertEquals('link_enviado', $evaluado->estado_formulario);
        $this->assertEquals('pendiente_de_evaluacion', $evaluado->estado_evaluacion);
    }

    public function test_r1_subir_resultado_final_marca_evaluado_informe_final_enviado(): void
    {
        $admin = User::factory()->create(['role_as' => 3]);
        $empresa = Empresa::factory()->create();
        $sede = \App\Models\Sede::factory()->create(['estado' => 1]);
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id, 'sede_id' => $sede->id, 'estado' => 'en_proceso']);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id'          => $orden->id,
            'estado_evaluacion' => 'resultado_preliminar',
        ]);

        $archivo = \Illuminate\Http\UploadedFile::fake()->create('informe.pdf', 100, 'application/pdf');

        $this->actingAs($admin)->post(route('evaluados.subir-resultado-archivo', $evaluado), [
            'tipo_resultado' => 'final',
            'archivo'        => $archivo,
        ]);

        $evaluado->refresh();
        $this->assertEquals('informe_final_enviado', $evaluado->estado_evaluacion);
    }

    public function test_autoasignar_encargado_no_pisa_quien_programo(): void
    {
        $programo = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $programo->roles()->attach(Role::where('name', 'repro')->first());
        $evaluador = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $evaluador->roles()->attach(Role::where('name', 'repro')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $programo->id,
            'responsable_id' => null,
        ]);

        $this->actingAs($evaluador)
            ->post(route('evaluados.autoasignar-encargado', $evaluado))
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals($evaluador->id, $evaluado->responsable_id);
        $this->assertEquals($programo->id, $evaluado->poligrafista_id);
    }

    public function test_empresa_no_puede_autoasignar_encargado(): void
    {
        $empresa = Empresa::factory()->create();
        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa->id, 'estado' => 1]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $userEmpresa->id,
            'responsable_id' => null,
        ]);

        $this->actingAs($userEmpresa)
            ->post(route('evaluados.autoasignar-encargado', $evaluado))
            ->assertForbidden();

        $evaluado->refresh();
        $this->assertNull($evaluado->responsable_id);
    }

    public function test_ficha_orden_muestra_autoasignar_y_oculta_encargado_a_empresa(): void
    {
        $repro = User::factory()->create(['role_as' => 2, 'estado' => 1, 'name' => 'Otto Programo']);
        $repro->roles()->attach(Role::where('name', 'repro')->first());
        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $repro->id,
            'nombre' => 'Juan Alejandro',
            'apellidos' => 'Cumes García',
        ]);

        $this->actingAs($repro)
            ->get(route('ordenes.show', $orden))
            ->assertOk()
            ->assertSee('Autoasignarme')
            ->assertSee('Encargado')
            ->assertSee('Programó');

        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa->id, 'estado' => 1, 'principal' => 1]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $this->actingAs($userEmpresa)
            ->get(route('ordenes.show', $orden))
            ->assertOk()
            ->assertDontSee('Autoasignarme')
            ->assertDontSee('Autoasignarme entrevista')
            ->assertDontSee('Autoasignarme informe final')
            ->assertDontSee('Otto Programo');
    }

    public function test_autoasignar_entrevistador_no_pisa_programo_ni_encargado(): void
    {
        $programo = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $programo->roles()->attach(Role::where('name', 'repro')->first());
        $encargado = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $encargado->roles()->attach(Role::where('name', 'repro')->first());
        $entrevisto = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $entrevisto->roles()->attach(Role::where('name', 'repro')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $programo->id,
            'responsable_id' => $encargado->id,
            'entrevistador_id' => null,
        ]);

        $this->actingAs($entrevisto)
            ->post(route('evaluados.autoasignar-entrevistador', $evaluado))
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals($entrevisto->id, $evaluado->entrevistador_id);
        $this->assertEquals($programo->id, $evaluado->poligrafista_id);
        $this->assertEquals($encargado->id, $evaluado->responsable_id);
    }

    public function test_empresa_no_puede_autoasignar_entrevistador(): void
    {
        $empresa = Empresa::factory()->create();
        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa->id, 'estado' => 1]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'entrevistador_id' => null,
        ]);

        $this->actingAs($userEmpresa)
            ->post(route('evaluados.autoasignar-entrevistador', $evaluado))
            ->assertForbidden();

        $evaluado->refresh();
        $this->assertNull($evaluado->entrevistador_id);
    }

    public function test_autoasignar_informe_final_no_pisa_otros_roles(): void
    {
        $programo = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $programo->roles()->attach(Role::where('name', 'repro')->first());
        $encargado = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $encargado->roles()->attach(Role::where('name', 'repro')->first());
        $redactor = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $redactor->roles()->attach(Role::where('name', 'repro')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $programo->id,
            'responsable_id' => $encargado->id,
            'entrevistador_id' => $encargado->id,
            'informe_final_responsable_id' => null,
        ]);

        $this->actingAs($redactor)
            ->post(route('evaluados.autoasignar-informe-final', $evaluado))
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertEquals($redactor->id, $evaluado->informe_final_responsable_id);
        $this->assertEquals($programo->id, $evaluado->poligrafista_id);
        $this->assertEquals($encargado->id, $evaluado->responsable_id);
        $this->assertEquals($encargado->id, $evaluado->entrevistador_id);
    }

    public function test_desasignarse_solo_quita_el_rol_propio(): void
    {
        $programo = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $programo->roles()->attach(Role::where('name', 'repro')->first());
        $persona = User::factory()->create(['role_as' => 2, 'estado' => 1]);
        $persona->roles()->attach(Role::where('name', 'repro')->first());

        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'poligrafista_id' => $programo->id,
            'responsable_id' => $persona->id,
            'entrevistador_id' => $persona->id,
            'informe_final_responsable_id' => $persona->id,
        ]);

        $this->actingAs($persona)
            ->post(route('evaluados.desasignar-encargado', $evaluado))
            ->assertRedirect()
            ->assertSessionHas('success');

        $evaluado->refresh();
        $this->assertNull($evaluado->responsable_id);
        $this->assertEquals($programo->id, $evaluado->poligrafista_id);
        $this->assertEquals($persona->id, $evaluado->entrevistador_id);
        $this->assertEquals($persona->id, $evaluado->informe_final_responsable_id);

        $this->actingAs($programo)
            ->post(route('evaluados.desasignar-entrevistador', $evaluado))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertEquals($persona->id, $evaluado->fresh()->entrevistador_id);

        $this->actingAs($persona)
            ->post(route('evaluados.desasignar-entrevistador', $evaluado))
            ->assertRedirect();
        $this->actingAs($persona)
            ->post(route('evaluados.desasignar-informe-final', $evaluado))
            ->assertRedirect();

        $evaluado->refresh();
        $this->assertNull($evaluado->entrevistador_id);
        $this->assertNull($evaluado->informe_final_responsable_id);
        $this->assertEquals($programo->id, $evaluado->poligrafista_id);
    }

    public function test_empresa_no_puede_autoasignar_informe_final(): void
    {
        $empresa = Empresa::factory()->create();
        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa->id, 'estado' => 1]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        $evaluado = EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'informe_final_responsable_id' => null,
        ]);

        $this->actingAs($userEmpresa)
            ->post(route('evaluados.autoasignar-informe-final', $evaluado))
            ->assertForbidden();

        $evaluado->refresh();
        $this->assertNull($evaluado->informe_final_responsable_id);
    }

    public function test_ficha_orden_muestra_entrevisto_y_oculta_a_empresa(): void
    {
        $repro = User::factory()->create(['role_as' => 2, 'estado' => 1, 'name' => 'Ana Entrevista']);
        $repro->roles()->attach(Role::where('name', 'repro')->first());
        $empresa = Empresa::factory()->create();
        $orden = Orden::factory()->create(['empresa_id' => $empresa->id]);
        EvaluadoOrden::factory()->create([
            'orden_id' => $orden->id,
            'entrevistador_id' => $repro->id,
            'nombre' => 'Carmen',
            'apellidos' => 'Castillo',
        ]);

        $this->actingAs($repro)
            ->get(route('ordenes.show', $orden))
            ->assertOk()
            ->assertSee('Entrevistó')
            ->assertSee('Autoasignarme entrevista')
            ->assertSee('Ana Entrevista');

        $userEmpresa = User::factory()->create(['role_as' => 1, 'empresa_id' => $empresa->id, 'estado' => 1, 'principal' => 1]);
        $userEmpresa->roles()->attach(Role::where('name', 'empresa')->first());

        $this->actingAs($userEmpresa)
            ->get(route('ordenes.show', $orden))
            ->assertOk()
            ->assertDontSee('Autoasignarme entrevista')
            ->assertDontSee('Ana Entrevista');
    }

    public function test_guarda_whatsapp_y_telefono_alternativo_del_candidato(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role_as' => 3]);
        $admin->roles()->attach(Role::where('name', 'admin')->first());
        $empresa = Empresa::factory()->create();
        $sede = \App\Models\Sede::factory()->create(['estado' => 1]);

        $this->actingAs($admin)
            ->get(route('ordenes.create'))
            ->assertOk()
            ->assertSee('WhatsApp')
            ->assertSee('Teléfono alternativo');

        $this->actingAs($admin)->post(route('ordenes.store'), [
            'empresa_id' => $empresa->id,
            'sede_id' => $sede->id,
            'evaluados' => [[
                'nombre' => 'Carmen',
                'apellidos' => 'Castillo',
                'dpi' => '1597534560123',
                'email' => 'carmen.wa@test.com',
                'telefono' => '45464545',
                'telefono_alternativo' => '23451234',
                'tipo_servicio' => 'poligrafo',
                'tipo_formulario' => 'preempleo',
            ]],
        ])->assertRedirect();

        $evaluado = EvaluadoOrden::where('email', 'carmen.wa@test.com')->first();
        $this->assertNotNull($evaluado);
        $this->assertSame('45464545', $evaluado->telefono);
        $this->assertSame('23451234', $evaluado->telefono_alternativo);

        $this->actingAs($admin)
            ->get(route('ordenes.show', $evaluado->orden_id))
            ->assertOk()
            ->assertSee('wa.me/50245464545')
            ->assertSee('23451234');
    }

    public function test_gerente_filtra_listado_por_reclutador(): void
    {
        $empresa = Empresa::factory()->create();
        $gerente = User::factory()->create([
            'role_as' => 1,
            'empresa_id' => $empresa->id,
            'principal' => 1,
            'estado' => 1,
        ]);
        $gerente->roles()->attach(Role::where('name', 'empresa')->first());

        $reclutadorA = User::factory()->create([
            'role_as' => 1,
            'empresa_id' => $empresa->id,
            'principal' => 0,
            'estado' => 1,
            'name' => 'Reclutador Ana',
        ]);
        $reclutadorB = User::factory()->create([
            'role_as' => 1,
            'empresa_id' => $empresa->id,
            'principal' => 0,
            'estado' => 1,
            'name' => 'Reclutador Bruno',
        ]);

        $ordenA = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $gerente->id,
            'reclutador_id' => $reclutadorA->id,
        ]);
        $ordenB = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $gerente->id,
            'reclutador_id' => $reclutadorB->id,
        ]);
        $sinAsignar = Orden::factory()->create([
            'empresa_id' => $empresa->id,
            'creado_por' => $gerente->id,
            'reclutador_id' => null,
        ]);

        $this->actingAs($gerente)
            ->get(route('ordenes.index'))
            ->assertOk()
            ->assertSee('Filtrar Órdenes')
            ->assertSee('Reclutador Ana')
            ->assertSee($ordenA->codigo_orden)
            ->assertSee($ordenB->codigo_orden)
            ->assertSee($sinAsignar->codigo_orden);

        $this->actingAs($gerente)
            ->get(route('ordenes.index', ['reclutador_id' => $reclutadorA->id]))
            ->assertOk()
            ->assertSee($ordenA->codigo_orden)
            ->assertDontSee($ordenB->codigo_orden)
            ->assertDontSee($sinAsignar->codigo_orden);

        $this->actingAs($gerente)
            ->get(route('ordenes.index', ['reclutador_id' => 'sin']))
            ->assertOk()
            ->assertSee($sinAsignar->codigo_orden)
            ->assertDontSee($ordenA->codigo_orden)
            ->assertDontSee($ordenB->codigo_orden);
    }
}
