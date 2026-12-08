<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrdenFormRequest;
use App\Mail\ComentarioAgregadoMail;
use App\Mail\EvaluadoAsignadoMail;
use App\Models\Orden;
use App\Models\EvaluadoObservacionEntrada;
use App\Models\EvaluadoOrden;
use App\Models\EvaluadorNota;
use App\Models\Empresa;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\ComentarioAgregadoNotification;
use App\Notifications\EvaluadoAsignadoNotification;
use App\Notifications\OrdenCreadaNotification;
use App\Notifications\ResultadoPreliminarNotification;
use App\Support\RedirectFichaOrden;
use App\Notifications\ResultadosDisponiblesNotification;
use App\Exports\OrdenesExport;
use App\Support\CorreoClienteSupport;
use App\Support\CorreoEnvioSupport;
use App\Support\DestinatariosCorreoEmpresaSupport;
use App\Support\EmpresaVisibilidadReclutadoresSupport;
use App\Support\ExportacionesSupport;
use App\Support\FormularioAutoTransiciones;
use App\Models\EmpresaPreguntasPreempleo;
use App\Support\InformeWordBloquesEvaluador;
use App\Support\InformeWordFirmas;
use App\Support\InformeWordPreguntasPoligraficas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class OrdenesController extends Controller
{
    /**
     * Evaluados recién creados en la transacción actual; correo al candidato solo tras commit.
     *
     * @var list<int>
     */
    private array $evaluadosPendientesCorreoCandidato = [];

    /**
     * Mostrar lista de órdenes
     */
    public function index(Request $request)
    {
        if ($redir = $this->redirigirEmpresaSinCompania()) {
            return $redir;
        }

        FormularioAutoTransiciones::aplicarAlAcceder();

        $ordenes = $this->queryOrdenesListado($request)
                        ->paginate(15);

        // Datos para filtros
        $empresas = Auth::user()->role_as >= 2
            ? Empresa::orderBy('nombre')->get()
            : collect();

        $estados = Orden::estadosDisponibles();

        $tiposServicio = [
            'poligrafo' => 'Polígrafo',
            'vsa' => 'VSA (Voice Stress Analysis)',
            'socioeconomico' => 'Estudio Socioeconómico'
        ];

        $sedes = Auth::user()->role_as >= 2
            ? Sede::where('estado', 1)->orderBy('nombre')->get()
            : collect();

        $reclutadores = $this->reclutadoresParaFiltro($request);

        return view('admin.ordenes.index', compact('ordenes', 'empresas', 'estados', 'tiposServicio', 'sedes', 'reclutadores'));
    }

    /**
     * Excel del listado de órdenes con los mismos filtros (cliente y REPRO).
     */
    public function excel(Request $request)
    {
        if ($redir = $this->redirigirEmpresaSinCompania()) {
            return $redir;
        }

        ExportacionesSupport::asegurarPuedeExportarInformes(Auth::user());

        $ordenes = $this->queryOrdenesListado($request)->get();
        $export = new OrdenesExport($ordenes);
        $base = 'listado-ordenes-' . now()->format('Y-m-d');

        return ExportacionesSupport::descargarExcel($export, $base);
    }

    /**
     * Query del listado de órdenes (pantalla y Excel).
     */
    private function queryOrdenesListado(Request $request)
    {
        $query = Orden::with(['empresa', 'creador', 'poligrafista']);

        if ($request->boolean('archivadas') && Auth::user()->role_as >= 3) {
            $query->archivadas();
        } else {
            $query->activas();
        }

        if (Auth::user()->role_as == 1) {
            EmpresaVisibilidadReclutadoresSupport::filtrarQueryOrdenesEmpresa($query, Auth::user());
        } elseif ($request->filled('empresa_id') && Auth::user()->role_as >= 2) {
            $query->where('empresa_id', $request->empresa_id);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('tipo_servicio')) {
            $query->whereHas('evaluados', function ($q) use ($request) {
                $q->where('tipo_servicio', $request->tipo_servicio);
            });
        }

        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->sede_id);
        }

        if ($request->filled('reclutador_id')) {
            if ($request->reclutador_id === 'sin') {
                $query->whereNull('reclutador_id');
            } else {
                $query->where('reclutador_id', (int) $request->reclutador_id);
            }
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha_solicitud', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha_solicitud', '<=', $request->fecha_hasta);
        }

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;
            $query->where(function ($q) use ($buscar) {
                $q->where('codigo_orden', 'LIKE', "%{$buscar}%")
                  ->orWhereHas('empresa', function ($eq) use ($buscar) {
                      $eq->where('nombre', 'LIKE', "%{$buscar}%");
                  });
            });
        }

        return $query->with(['empresa', 'creador', 'sede', 'evaluados', 'reclutador'])
            ->withCount('evaluados')
            ->orderBy('fecha_solicitud', 'desc');
    }

    /**
     * Resumen estadístico de órdenes para admin/repro
     */
    public function resumen(): \Illuminate\View\View
    {
        $totalOrdenes = Orden::activas()->count();
        $ordenesActivas = Orden::activas()->where('estado', 'en_proceso')->count();
        $ordenesCompletadas = Orden::activas()->where('estado', 'entregado')->count();
        $ordenesPendientes = Orden::activas()->where('estado', 'orden_recibida')->count();

        $totalEvaluados = EvaluadoOrden::deOrdenesActivas()->count();
        $evaluadosCompletados = EvaluadoOrden::deOrdenesActivas()->where('estado_evaluacion', 'informe_final_enviado')->count();

        $porEmpresa = Orden::activas()->select('empresa_id', DB::raw('COUNT(*) as total'))
            ->with('empresa:id,nombre')
            ->groupBy('empresa_id')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $porSede = Orden::select('sede_id', DB::raw('COUNT(*) as total'))
            ->with('sede:id,nombre')
            ->whereNotNull('sede_id')
            ->groupBy('sede_id')
            ->orderByDesc('total')
            ->get();

        return view('admin.ordenes.resumen', compact(
            'totalOrdenes', 'ordenesActivas', 'ordenesCompletadas', 'ordenesPendientes',
            'totalEvaluados', 'evaluadosCompletados', 'porEmpresa', 'porSede'
        ));
    }

    /**
     * Mostrar formulario de creación
     */
    public function create()
    {
        // Todas las empresas para admin/repro, solo la propia para empresa
        $empresas = collect();

        // Admin (role_as=3) o Repro (role_as=2) pueden crear órdenes para cualquier empresa
        if (Auth::user()->role_as >= 2) {
            $empresas = Empresa::where('estado', 1)->orderBy('nombre')->get();
        } elseif (Auth::user()->role_as == 1) {
            // Usuario empresa solo ve su propia empresa (pre-seleccionada)
            $empresas = collect([Auth::user()->empresa]);
        }

        // Solo admin/repro pueden asignar polígrafos específicos
        $poligrafistas = collect();
        if (Auth::user()->role_as >= 2) {
            $poligrafistas = User::whereHas('roles', function($query) {
                $query->whereIn('name', ['admin', 'repro', 'poligrafo']);
            })->where('estado', 1)->orderBy('name')->get();
        }

        $sedes = Sede::where('estado', 1)->orderBy('nombre')->get();

        $empresaIdReclutadores = Auth::user()->role_as == 1
            ? Auth::user()->empresa_id
            : (old('empresa_id') ? (int) old('empresa_id') : null);

        $reclutadores = $this->reclutadoresParaFormulario($empresaIdReclutadores);
        $preguntasPuestoPorEmpresa = $this->preguntasPuestoPorEmpresa($empresas->pluck('id'));
        $requerimientosReproPorEmpresa = $this->requerimientosReproPorEmpresa($empresas->pluck('id'));

        return view('admin.ordenes.create', compact('empresas', 'poligrafistas', 'sedes', 'reclutadores', 'preguntasPuestoPorEmpresa', 'requerimientosReproPorEmpresa'));
    }

    /**
     * Personal activo de una empresa (gerente + trabajadores) para el combo de reclutador.
     */
    public function reclutadoresPorEmpresa(Request $request)
    {
        if (Auth::user()->role_as < 2) {
            abort(403);
        }

        $empresaId = (int) $request->query('empresa_id');
        if ($empresaId < 1 || ! Empresa::where('id', $empresaId)->where('estado', 1)->exists()) {
            return response()->json([]);
        }

        return response()->json(
            $this->reclutadoresParaFormulario($empresaId)->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'principal' => (int) $u->principal === 1,
            ])->values()
        );
    }

    /**
     * Almacenar nueva orden
     */
    public function store(Request $request)
    {

        // Validación manual temporal
        $validated = $request->validate([
            'empresa_id' => 'required|exists:empresas,id',
            'sede_id' => (Auth::user()->role_as == 1 ? 'required' : 'nullable').'|exists:sedes,id,estado,1',
            'observaciones_internas' => 'nullable|string|max:500',
            'prioridad' => 'nullable|in:baja,normal,alta,urgente',
            'fecha_limite' => 'nullable|date|after:today',
            'instrucciones_generales' => 'nullable|string|max:1000',
            'requerimientos_generales' => 'nullable|string|max:1000',
            'evaluados' => 'required|array|min:1',
            'evaluados.*.nombre' => 'required|string|max:100',
            'evaluados.*.apellidos' => 'required|string|max:100',
            'evaluados.*.dpi' => 'required|string|size:13',
            'evaluados.*.email' => 'required|email|max:100',
            'evaluados.*.telefono' => \App\Support\TelefonoPrincipal::reglas(),
            'evaluados.*.telefono_alternativo' => 'nullable|string|max:20',
            'evaluados.*.tipo_servicio' => 'required|in:poligrafo,vsa,socioeconomico',
            'evaluados.*.tipo_formulario' => 'required|in:preempleo,periodica,especifica',
            'evaluados.*.preguntas_juego' => 'nullable|in:principal,puesto',
            'evaluados.*.puesto_evaluar' => 'nullable|string|max:100',
            'evaluados.*.sexo' => 'nullable|in:hombre,mujer',
            'evaluados.*.motivo_hecho_evaluacion' => 'nullable|string|max:'.EvaluadoOrden::MOTIVO_HECHO_MAX,
            'evaluados.*.sede_id' => 'nullable|exists:sedes,id',
            'evaluados.*.sede_region_empresa' => 'nullable|string|max:100',
            'evaluados.*.fecha_programada' => 'nullable|date|after:today',
            'evaluados.*.poligrafista_id' => 'nullable|exists:users,id',
            'reclutador_id' => 'nullable|exists:users,id',
            'confidencial' => 'nullable|boolean',
        ], [
            'sede_id.required' => 'Seleccione la sede responsable de REPRO.',
            'evaluados.*.telefono.required' => \App\Support\TelefonoPrincipal::mensajeRequerido(),
        ]);

        // Validar que no haya DPI+servicio duplicados en la misma orden
        if (is_array($validated['evaluados'])) {
            $combinaciones = collect($validated['evaluados'])
                ->map(fn($e) => ($e['dpi'] ?? '') . '|' . ($e['tipo_servicio'] ?? ''))
                ->filter();
            if ($combinaciones->count() !== $combinaciones->unique()->count()) {
                return back()->withErrors(['evaluados' => 'No se puede repetir el mismo DPI con el mismo tipo de servicio en la misma orden.'])->withInput();
            }

            // H-08: validar emails duplicados entre personas distintas (DPIs distintos) en la misma orden
            $emailToDpis = collect($validated['evaluados'])
                ->filter(fn($e) => !empty($e['email']) && !empty($e['dpi']))
                ->groupBy(fn($e) => strtolower(trim($e['email'])))
                ->map(fn($grupo) => collect($grupo)->pluck('dpi')->unique()->count());
            if ($emailToDpis->filter(fn($n) => $n > 1)->isNotEmpty()) {
                return back()->withErrors(['evaluados' => 'No se puede usar el mismo email para evaluados diferentes (DPIs distintos) en la misma orden.'])->withInput();
            }
        }

        DB::beginTransaction();

        try {
            $this->evaluadosPendientesCorreoCandidato = [];

            // Crear orden con solo los campos permitidos
            $datosOrden = [
                'instrucciones_generales' => $validated['instrucciones_generales'] ?? null,
                'tipo_creador' => Auth::user()->role_as >= 2 ? 'repro' : 'empresa',
                'creado_por' => Auth::id(),
                'fecha_solicitud' => now()->toDateString(),
                'estado' => 'orden_recibida',
                // Sede de REPRO que trabajará la orden — disponible para REPRO y cliente.
                'sede_id' => $validated['sede_id'] ?? null,
            ];

            // Campos exclusivos REPRO (role_as >= 2)
            if (Auth::user()->role_as >= 2) {
                $datosOrden['observaciones_internas'] = $validated['observaciones_internas'] ?? null;
                $datosOrden['prioridad'] = $validated['prioridad'] ?? 'normal';
                $datosOrden['fecha_limite'] = $validated['fecha_limite'] ?? null;
                $datosOrden['requerimientos_generales'] = $validated['requerimientos_generales'] ?? null;
            }

            if (Auth::user()->role_as == 1) {
                // Usuario empresa: usar su empresa_id
                if (!Auth::user()->empresa_id) {
                    throw new \RuntimeException('Su usuario no tiene una empresa asociada. Contacte al administrador.');
                }
                $datosOrden['empresa_id'] = Auth::user()->empresa_id;
            } else {
                $datosOrden['empresa_id'] = $validated['empresa_id'];
            }

            $empresaIdOrden = (int) $datosOrden['empresa_id'];
            if ($this->puedeAsignarReclutadorOrden()) {
                $datosOrden['reclutador_id'] = $this->resolverReclutadorId($request, $empresaIdOrden);
            } else {
                $datosOrden['reclutador_id'] = EmpresaVisibilidadReclutadoresSupport::reclutadorIdPorDefecto(Auth::user());
            }
            $datosOrden['confidencial'] = $this->puedeMarcarConfidencialidadOrden()
                ? $request->boolean('confidencial')
                : false;

            $orden = Orden::create($datosOrden);

            if ($request->has('evaluados')) {
                $this->procesarEvaluados($orden, $request->evaluados);
            }

            DB::commit();

            $this->enviarCorreosCandidatosTrasCommit();

            // Recargar relaciones necesarias para notificaciones
            $orden->load(['empresa', 'evaluados']);

            // Notificar a usuarios de la sede asignada
            if ($orden->sede_id) {
                $this->notificarUsuariosSede($orden);
            }

            $this->notificarOrdenCreada($orden);

            // Redirigir según el rol del usuario
            if (Auth::user()->role_as == 1) {
                // Usuario empresa: redirigir a módulo empresa
                return redirect()->route('ordenes.show', $orden)
                    ->with('success', 'Orden creada exitosamente.')
                    ->with('mostrar_papeleria', true);
            }

            return redirect()->route('ordenes.show', $orden)
                ->with('success', 'Orden creada exitosamente.');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->evaluadosPendientesCorreoCandidato = [];

            Log::error('Error al crear orden:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => Auth::id(),
            ]);

            return back()->with('error', 'Error al crear la orden: ' . $e->getMessage())
                        ->withInput();
        }
    }

    /**
     * Mostrar orden específica
     */
    public function show(Orden $orden)
    {
        if ($redir = $this->redirigirEmpresaSinCompania()) {
            return $redir;
        }

        if (!$this->usuarioPuedeVerOrden($orden)) {
            abort(403);
        }

        FormularioAutoTransiciones::aplicarAlAcceder();

        $orden->load([
            'empresa',
            'creador',
            'reclutador',
            'sede',
            'archivadaPor',
            'evaluados' => function($query) {
                $query->with([
                    'poligrafista',
                    'responsable',
                    'entrevistador',
                    'informeFinalResponsable',
                    'informeFinalSubidoPor',
                    'resultadoSubidoPor',
                    'sede',
                    'cuestionario',
                    'documentos',
                    'entradasObservacion.usuario',
                ])->orderBy('nombre');
            }
        ]);

        $estados = Orden::estadosDisponibles();

        // Datos para modal de programar cita
        $sedes = Sede::activas()->orderBy('nombre')->get();
        $poligrafistas = User::poligrafistas()->get();

        return view('admin.ordenes.show', compact('orden', 'estados', 'sedes', 'poligrafistas') + [
            'historialVisibleEmpresa' => \App\Models\Config::historialVisibleParaEmpresa(),
        ]);
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(Orden $orden)
    {
        if (!$this->usuarioPuedeEditarOrden($orden)) {
            abort(403);
        }

        $orden->load('evaluados');

        $empresas = collect();

        if (Auth::user()->role_as >= 2) {
            $empresas = Empresa::where('estado', 1)->orderBy('nombre')->get();
        }

        $poligrafistas = User::whereHas('roles', function($query) {
            $query->whereIn('name', ['admin', 'repro', 'poligrafo']);
        })->where('estado', 1)->orderBy('name')->get();

        $estados = Orden::estadosDisponibles();

        $sedes = Sede::where('estado', 1)->orderBy('nombre')->get();

        $reclutadores = $this->reclutadoresParaFormulario($orden->empresa_id);
        $idsEmpresas = $empresas->pluck('id')->push($orden->empresa_id);
        $preguntasPuestoPorEmpresa = $this->preguntasPuestoPorEmpresa($idsEmpresas);
        $requerimientosReproPorEmpresa = $this->requerimientosReproPorEmpresa($idsEmpresas);

        return view('admin.ordenes.edit', compact('orden', 'empresas', 'poligrafistas', 'estados', 'sedes', 'reclutadores', 'preguntasPuestoPorEmpresa', 'requerimientosReproPorEmpresa'));
    }

    /**
     * Actualizar orden
     */
    public function update(Request $request, Orden $orden)
    {
        if (!$this->usuarioPuedeEditarOrden($orden)) {
            abort(403);
        }

        // Usuario empresa no envía empresa_id en el formulario de edición;
        // se fuerza desde su sesión para validar y mantener consistencia.
        if (Auth::user()->role_as == 1) {
            $request->merge(['empresa_id' => Auth::user()->empresa_id]);
        }

        // Validación
        $validated = $request->validate([
            'empresa_id' => 'required|exists:empresas,id',
            'sede_id' => 'nullable|exists:sedes,id',
            'observaciones_internas' => 'nullable|string|max:500',
            'prioridad' => 'nullable|in:baja,normal,alta,urgente',
            'fecha_limite' => 'nullable|date|after:today',
            'fecha_solicitud' => 'nullable|date',
            'instrucciones_generales' => 'nullable|string|max:1000',
            'requerimientos_generales' => 'nullable|string|max:1000',
            'poligrafista_id' => 'nullable|exists:users,id',
            'evaluados' => 'required|array|min:1',
            'evaluados.*.id' => 'nullable|exists:evaluados_orden,id',
            'evaluados.*.nombre' => 'required|string|max:100',
            'evaluados.*.apellidos' => 'required|string|max:100',
            'evaluados.*.dpi' => 'required|string|size:13',
            'evaluados.*.email' => 'required|email|max:100',
            'evaluados.*.telefono' => \App\Support\TelefonoPrincipal::reglas(),
            'evaluados.*.telefono_alternativo' => 'nullable|string|max:20',
            'evaluados.*.tipo_servicio' => 'required|in:poligrafo,vsa,socioeconomico',
            'evaluados.*.tipo_formulario' => 'required|in:preempleo,periodica,especifica',
            'evaluados.*.preguntas_juego' => 'nullable|in:principal,puesto',
            'evaluados.*.puesto_evaluar' => 'nullable|string|max:100',
            'evaluados.*.sexo' => 'nullable|in:hombre,mujer',
            'evaluados.*.motivo_hecho_evaluacion' => 'nullable|string|max:'.EvaluadoOrden::MOTIVO_HECHO_MAX,
            'evaluados.*.sede_id' => 'nullable|exists:sedes,id',
            'evaluados.*.sede_region_empresa' => 'nullable|string|max:100',
            'evaluados.*.fecha_programada' => 'nullable|date|after:today',
            'evaluados.*.poligrafista_id' => 'nullable|exists:users,id',
            'evaluados_eliminar' => 'nullable|array',
            'evaluados_eliminar.*' => 'integer|exists:evaluados_orden,id',
            'reclutador_id' => 'nullable|exists:users,id',
            'confidencial' => 'nullable|boolean',
        ], [
            'evaluados.*.telefono.required' => \App\Support\TelefonoPrincipal::mensajeRequerido(),
        ]);

        DB::beginTransaction();

        try {
            $this->evaluadosPendientesCorreoCandidato = [];

            // Actualizar datos básicos de la orden
            $datosOrden = [
                'instrucciones_generales' => $validated['instrucciones_generales'] ?? $orden->instrucciones_generales,
            ];

            // Campos exclusivos REPRO (role_as >= 2)
            if (Auth::user()->role_as >= 2) {
                $datosOrden['observaciones_internas'] = $validated['observaciones_internas'] ?? $orden->observaciones_internas;
                $datosOrden['prioridad'] = $validated['prioridad'] ?? $orden->prioridad ?? 'normal';
                $datosOrden['requerimientos_generales'] = $validated['requerimientos_generales'] ?? $orden->requerimientos_generales;
            }

            // Solo actualizar estos campos si vienen explícitamente en el request
            if (isset($validated['fecha_limite']) && Auth::user()->role_as >= 2) {
                $datosOrden['fecha_limite'] = $validated['fecha_limite'];
            }
            if (isset($validated['fecha_solicitud'])) {
                $datosOrden['fecha_solicitud'] = $validated['fecha_solicitud'];
            }
            if (isset($validated['poligrafista_id'])) {
                $datosOrden['poligrafista_id'] = $validated['poligrafista_id'];
            }
            if (Auth::user()->role_as >= 2 && array_key_exists('sede_id', $validated)) {
                $datosOrden['sede_id'] = $validated['sede_id'];
            }

            if (Auth::user()->role_as >= 2) {
                $datosOrden['empresa_id'] = $validated['empresa_id'];
            }

            if ($this->puedeAsignarReclutadorOrden()) {
                $datosOrden['reclutador_id'] = $this->resolverReclutadorId($request, (int) $orden->empresa_id);
            }
            if ($this->puedeMarcarConfidencialidadOrden($orden)) {
                $datosOrden['confidencial'] = $request->boolean('confidencial');
            }

            $orden->update($datosOrden);

            if ($request->has('evaluados')) {
                $this->procesarEvaluados(
                    $orden,
                    $request->evaluados,
                    true,
                    $request->input('evaluados_eliminar', [])
                );
            }

            DB::commit();

            $this->enviarCorreosCandidatosTrasCommit();

            // Redirigir según el rol del usuario
            if (Auth::user()->role_as == 1) {
                // Usuario empresa: redirigir a módulo empresa
                return redirect()->route('ordenes.show', $orden)
                    ->with('success', 'Orden actualizada exitosamente.');
            }

            return redirect()->route('ordenes.show', $orden)
                ->with('success', 'Orden actualizada exitosamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->evaluadosPendientesCorreoCandidato = [];

            $evaluadosPayload = collect($request->input('evaluados', []))
                ->map(function ($item, $index) {
                    return [
                        'index' => $index,
                        'id' => $item['id'] ?? null,
                        'dpi' => $item['dpi'] ?? null,
                        'tipo_servicio' => $item['tipo_servicio'] ?? null,
                        'nombre' => $item['nombre'] ?? null,
                        'email' => $item['email'] ?? null,
                    ];
                })
                ->values()
                ->all();

            Log::error('Error al actualizar orden:', [
                'error' => $e->getMessage(),
                'orden_id' => $orden->id,
                'user_id' => Auth::id(),
                'evaluados_payload' => $evaluadosPayload,
            ]);

            $mensaje = $e instanceof \RuntimeException
                ? $e->getMessage()
                : 'No se pudo guardar la orden. Si cambió un DPI, revise que ese número no esté ya en otro evaluado del mismo servicio.';

            return back()->with('error', $mensaje)->withInput();
        }
    }

    /**
     * Archivar orden (solo admin — conserva expediente)
     */
    public function archivar(Orden $orden)
    {
        if (Auth::user()->role_as < 3) {
            abort(403, 'Solo el administrador puede archivar órdenes.');
        }

        if ($orden->archivada) {
            return back()->with('warning', "La orden {$orden->codigo_orden} ya está archivada.");
        }

        $orden->update([
            'archivada' => true,
            'archivada_at' => now(),
            'archivada_por' => Auth::id(),
        ]);

        Log::info('Orden archivada', [
            'orden_id' => $orden->id,
            'codigo_orden' => $orden->codigo_orden,
            'archivada_por' => Auth::id(),
        ]);

        return redirect()->route('ordenes.index')
            ->with('success', "Orden {$orden->codigo_orden} archivada correctamente.");
    }

    /**
     * Eliminar orden (deshabilitado — usar archivar)
     */
    public function destroy(Orden $orden)
    {
        abort(403, 'Las órdenes no se eliminan. Use la opción de archivar (solo administrador).');
    }

    /**
     * Cambiar estado de la orden
     */
    public function cambiarEstado(Request $request, Orden $orden)
    {
        $request->validate([
            'nuevo_estado' => 'required|in:orden_recibida,en_proceso,entregado,cancelado',
            'observaciones' => 'nullable|string|max:500'
        ]);

        if (!$orden->puedeTransicionarA($request->nuevo_estado)) {
            $estadoActualTexto = $orden->estado_human;
            return RedirectFichaOrden::orden($orden, "No se puede cambiar de '{$estadoActualTexto}' a '{$request->nuevo_estado}'. Transición no permitida.", 'error');
        }

        $estadoAnterior = $orden->estado;

        if ($orden->cambiarEstado($request->nuevo_estado)) {
            if ($request->filled('observaciones')) {
                $orden->update(['observaciones' => $request->observaciones]);
            }

            return RedirectFichaOrden::orden($orden, "Estado cambiado de '{$estadoAnterior}' a '{$request->nuevo_estado}'.");
        }

        return RedirectFichaOrden::orden($orden, 'No se pudo cambiar el estado de la orden.', 'error');
    }

    /**
     * Cambiar estado de evaluación o formulario de un evaluado.
     */
    public function cambiarEstadoEvaluado(Request $request, EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            return RedirectFichaOrden::evaluado($evaluado, 'No tiene permisos para realizar esta acción.', 'error');
        }

        $request->validate([
            'tipo_estado'  => 'required|in:evaluacion,formulario,programacion',
            'nuevo_estado' => 'required|string',
            'observacion'  => 'nullable|string|max:1000',
        ]);

        $tipo        = $request->tipo_estado;
        $nuevoEstado = $request->nuevo_estado;
        $observacion = $request->filled('observacion') ? trim($request->observacion) : null;
        $nombre      = "{$evaluado->nombre} {$evaluado->apellidos}";

        if ($tipo === 'evaluacion') {
            if (!$evaluado->puedeTransicionarEstadoEvaluacion($nuevoEstado)) {
                $estadoActual = $evaluado->estado_evaluacion_texto;
                return RedirectFichaOrden::evaluado($evaluado, "No se puede cambiar evaluación de '{$estadoActual}' a '{$nuevoEstado}' para {$nombre}.", 'error');
            }
            $estadoAnterior = $evaluado->estado_evaluacion_texto;
            try {
                $evaluado->cambiarEstadoEvaluacion($nuevoEstado, $observacion);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $mensajes = collect($e->errors())->flatten()->implode(' ');
                return RedirectFichaOrden::evaluado($evaluado, "No se puede iniciar la evaluación para {$nombre}: {$mensajes}", 'error');
            }
            $estadoNuevoTexto = $evaluado->fresh()->estado_evaluacion_texto;
            return RedirectFichaOrden::evaluado($evaluado, "Estado evaluación de {$nombre}: '{$estadoAnterior}' → '{$estadoNuevoTexto}'.");
        }

        if ($tipo === 'formulario') {
            if (!$evaluado->puedeTransicionarEstadoFormulario($nuevoEstado)) {
                $estadoActual = EvaluadoOrden::estadosFormularioDisponibles()[$evaluado->estado_formulario] ?? $evaluado->estado_formulario;
                return RedirectFichaOrden::evaluado($evaluado, "No se puede cambiar formulario de '{$estadoActual}' a '{$nuevoEstado}' para {$nombre}.", 'error');
            }
            $estadoAnterior = EvaluadoOrden::estadosFormularioDisponibles()[$evaluado->estado_formulario] ?? $evaluado->estado_formulario;
            $evaluado->cambiarEstadoFormulario($nuevoEstado, $observacion);
            $estadoNuevoTexto = EvaluadoOrden::estadosFormularioDisponibles()[$evaluado->fresh()->estado_formulario] ?? $nuevoEstado;
            return RedirectFichaOrden::evaluado($evaluado, "Estado formulario de {$nombre}: '{$estadoAnterior}' → '{$estadoNuevoTexto}'.");
        }

        if ($tipo === 'programacion') {
            if (!$evaluado->puedeTransicionarEstadoProgramacion($nuevoEstado)) {
                $estadoActual = EvaluadoOrden::estadosProgramacionDisponibles()[$evaluado->estado_programacion] ?? $evaluado->estado_programacion;
                return RedirectFichaOrden::evaluado($evaluado, "No se puede cambiar programación de '{$estadoActual}' a '{$nuevoEstado}' para {$nombre}.", 'error');
            }
            $estadoAnterior = EvaluadoOrden::estadosProgramacionDisponibles()[$evaluado->estado_programacion] ?? $evaluado->estado_programacion;
            $evaluado->cambiarEstadoProgramacion($nuevoEstado, $observacion);
            $estadoNuevoTexto = EvaluadoOrden::estadosProgramacionDisponibles()[$evaluado->fresh()->estado_programacion] ?? $nuevoEstado;
            return RedirectFichaOrden::evaluado($evaluado, "Estado programación de {$nombre}: '{$estadoAnterior}' → '{$estadoNuevoTexto}'.");
        }

        return RedirectFichaOrden::evaluado($evaluado, 'Tipo de estado no válido.', 'error');
    }

    /**
     * Actualizar observación del evaluado (visible para empresa).
     */
    public function actualizarObservacion(Request $request, EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            return back()->with('error', 'No tiene permisos para realizar esta acción.');
        }

        $request->validate([
            'observaciones' => 'nullable|string|max:2000',
        ]);

        $texto = trim((string) $request->input('observaciones', ''));
        if ($texto === '') {
            return back()->with('error', 'Escriba la observación antes de guardar.');
        }

        $evaluado->agregarObservacion($texto, Auth::id());
        $this->notificarComentarioEmpresa($evaluado, $texto);

        return back()->with('success', "Observación de {$evaluado->nombre} {$evaluado->apellidos} agregada.");
    }

    /**
     * Corrige el texto de una observación ya guardada, sin agregar otra ni borrar las demás.
     */
    public function corregirObservacion(Request $request, EvaluadoOrden $evaluado, EvaluadoObservacionEntrada $entrada): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            return back()->with('error', 'No tiene permisos para realizar esta acción.');
        }

        if ((int) $entrada->evaluado_orden_id !== (int) $evaluado->id) {
            abort(404);
        }

        $request->validate([
            'observaciones' => 'required|string|max:2000',
        ]);

        $evaluado->corregirObservacion($entrada, (string) $request->input('observaciones'));

        return back()->with('success', "Observación de {$evaluado->nombre} {$evaluado->apellidos} corregida.");
    }

    /**
     * Corrige la observación anterior al historial por notas, cuando todavía era un solo texto.
     */
    public function corregirObservacionInicial(Request $request, EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            return back()->with('error', 'No tiene permisos para realizar esta acción.');
        }

        $request->validate([
            'observaciones' => 'required|string|max:2000',
        ]);

        if ($evaluado->entradasObservacion()->exists()) {
            return back()->with('error', 'Esa observación ya está en el historial. Corrija la nota correspondiente.');
        }

        $evaluado->corregirObservacionInicial((string) $request->input('observaciones'));

        return back()->with('success', "Observación de {$evaluado->nombre} {$evaluado->apellidos} corregida.");
    }

    /**
     * Guardar el texto del informe preliminar (editor enriquecido).
     */
    public function guardarInformePreliminar(Request $request, EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            return back()->with('error', 'No tiene permisos para realizar esta acción.');
        }

        $request->validate([
            'texto_informe_preliminar' => 'nullable|string',
        ]);

        $accion = $request->input('accion', 'guardar');
        if (! in_array($accion, ['guardar', 'enviar'], true)) {
            $accion = 'guardar';
        }

        $textoLimpio = $this->sanitizarHtmlInforme($request->texto_informe_preliminar);
        $nombre = trim($evaluado->nombre.' '.$evaluado->apellidos);

        if ($accion === 'enviar' && trim(strip_tags((string) $textoLimpio)) === '') {
            return back()->with('error', 'Escriba el informe preliminar antes de enviarlo.');
        }

        $datos = [
            'texto_informe_preliminar' => $textoLimpio,
            'informe_preliminar_editado_manual' => true,
        ];
        if ($accion === 'enviar') {
            $datos['informe_preliminar_at'] = now();
        }

        $evaluado->update($datos);

        if ($accion !== 'enviar') {
            return back()->with('success', "Observaciones de {$nombre} guardadas. Aún no se envían al cliente.");
        }

        $this->marcarResultadoPreliminar($evaluado->fresh(), 'Informe preliminar enviado');

        // Enviar es lo único que libera el preliminar y avisa al cliente.
        $orden = $evaluado->orden;
        $correoOk = true;
        if (!$orden->resultados_visibles_empresa) {
            $orden->update(['resultados_visibles_empresa' => true]);
            $correoOk = $this->notificarResultadosDisponibles($orden, true);
        }

        $this->notificarPreliminarSubido($evaluado);

        $respuesta = back()->with('success', "Informe preliminar de {$nombre} enviado al cliente.");

        if ($correoOk === null) {
            return $respuesta->with('warning', 'El informe quedó en el portal. Esta empresa tiene apagados los correos automáticos.');
        }

        return $correoOk
            ? $respuesta
            : $respuesta->with('warning', CorreoEnvioSupport::mensajeFlashFallo());
    }

    /**
     * Toggle visibilidad de resultados para empresa
     */
    public function toggleResultadosVisibles(Orden $orden)
    {
        // Solo administradores de REPRO pueden bloquear/desbloquear manualmente la visibilidad
        if (Auth::user()->role_as < 3) {
            return back()->with('error', 'Solo los administradores pueden bloquear o desbloquear manualmente la visibilidad de resultados.');
        }

        $nuevoEstado = !$orden->resultados_visibles_empresa;
        $orden->update(['resultados_visibles_empresa' => $nuevoEstado]);

        $correoOk = true;
        if ($nuevoEstado) {
            $correoOk = $this->notificarResultadosDisponibles($orden, ! $this->ordenTieneInformeFinal($orden));
        }

        $mensaje = $nuevoEstado
            ? ($correoOk === null
                ? 'Resultados ahora visibles para la empresa. El aviso quedó en el portal: esta empresa tiene los correos apagados.'
                : ($correoOk
                    ? 'Resultados ahora visibles para la empresa. Se envió notificación por correo.'
                    : 'Resultados ahora visibles para la empresa.'))
            : 'Resultados ocultos para la empresa.';

        if ($nuevoEstado && $correoOk === false) {
            return back()->with('success', $mensaje)->with('warning', CorreoEnvioSupport::mensajeFlashFallo());
        }

        return back()->with('success', $mensaje);
    }

    /**
     * Campana a quienes pueden ver la orden. El correo es extra y solo sale
     * si la empresa lo tiene encendido y los correos automáticos también.
     * Corregir un comentario ya guardado no pasa por aquí.
     */
    private function notificarComentarioEmpresa(EvaluadoOrden $evaluado, string $texto): void
    {
        $evaluado->loadMissing('orden.empresa');
        $orden = $evaluado->orden;
        if (! $orden) {
            return;
        }

        foreach (DestinatariosCorreoEmpresaSupport::usuariosVisiblesEmpresa($orden) as $usuario) {
            $usuario->notify(new ComentarioAgregadoNotification($evaluado));
        }

        if (! CorreoClienteSupport::permiteComentarios($orden->empresa)) {
            return;
        }

        $emails = DestinatariosCorreoEmpresaSupport::emailsResultados($orden);
        if ($emails->isEmpty()) {
            return;
        }

        try {
            Mail::to($emails->all())->queue(new ComentarioAgregadoMail($evaluado, $texto));
        } catch (\Throwable $e) {
            CorreoEnvioSupport::registrarFallo($e, 'comentario_empresa');
        }
    }

    /**
     * Enviar notificación por email cuando resultados están disponibles.
     * $preliminar distingue el aviso del informe final para el cliente.
     *
     * @return bool|null true enviado, false falló el envío, null la empresa tiene los correos apagados
     */
    private function notificarResultadosDisponibles(Orden $orden, bool $preliminar = false): ?bool
    {
        $orden->load(['empresa', 'evaluados']);
        $empresa = $orden->empresa;

        if (! $empresa) {
            $this->avisarResultadosEnPortal($orden, $preliminar);

            return true;
        }

        if (! CorreoClienteSupport::permite($empresa)) {
            $this->avisarResultadosEnPortal($orden, $preliminar);

            return null;
        }

        try {
            $emailsEmpresa = DestinatariosCorreoEmpresaSupport::emailsResultados($orden);

            foreach ($emailsEmpresa as $email) {
                Mail::to($email)->send(new \App\Mail\ResultadosDisponiblesMail($orden, $preliminar));
            }

            Log::info('Notificación de resultados enviada', [
                'orden_id' => $orden->id,
                'empresa' => $empresa->nombre,
                'emails' => $emailsEmpresa->all(),
                'preliminar' => $preliminar,
            ]);
        } catch (\Throwable $e) {
            CorreoEnvioSupport::registrarFallo($e, 'resultados_disponibles');
            $this->avisarResultadosEnPortal($orden, $preliminar);

            return false;
        }

        $this->avisarResultadosEnPortal($orden, $preliminar);

        return true;
    }

    /**
     * Campana del portal. Si falla, el correo ya enviado no se reporta como fallo.
     */
    private function avisarResultadosEnPortal(Orden $orden, bool $preliminar): void
    {
        try {
            $orden->loadMissing('evaluados');
            $usuariosEmpresa = DestinatariosCorreoEmpresaSupport::usuariosResultados($orden);

            foreach ($orden->evaluados as $evaluado) {
                foreach ($usuariosEmpresa as $usuario) {
                    $this->avisarUsuarioResultado($usuario, $evaluado, $preliminar);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Campana de resultados no registrada', [
                'orden_id' => $orden->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function avisarUsuarioResultado(User $usuario, EvaluadoOrden $evaluado, bool $preliminar): void
    {
        try {
            $usuario->notify(new ResultadosDisponiblesNotification($evaluado, $preliminar));
        } catch (\Throwable $e) {
            Log::error('Campana de resultados no registrada', [
                'orden_id' => $evaluado->orden_id,
                'user_id' => $usuario->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function ordenTieneInformeFinal(Orden $orden): bool
    {
        $orden->loadMissing('evaluados');

        return $orden->evaluados->contains(
            fn ($evaluado) => filled($evaluado->archivo_resultado_final)
        );
    }

    /**
     * Procesar evaluados asociados a la orden
     */
    private function procesarEvaluados(Orden $orden, array $evaluados, bool $esActualizacion = false, array $idsAEliminar = []): void
    {
        $evaluadosExistentes = [];
        $evaluadosPorIndice = collect();

        if ($esActualizacion) {
            $this->quitarEvaluadosMarcados($orden, $idsAEliminar, $evaluados);
            $orden->unsetRelation('evaluados');
            $this->reservarDpisAlReasignar($orden, $evaluados);
            $orden->unsetRelation('evaluados');
            $evaluadosExistentes = $orden->evaluados->pluck('id')->toArray();
            $evaluadosPorIndice = $orden->evaluados()->orderBy('id')->get()->values();
        }

        foreach ($evaluados as $index => $evaluadoData) {
            $datosEvaluado = [
                'nombre' => $evaluadoData['nombre'],
                'apellidos' => $evaluadoData['apellidos'] ?? null,
                'dpi' => $evaluadoData['dpi'],
                'telefono' => $evaluadoData['telefono'] ?? null,
                'telefono_alternativo' => $evaluadoData['telefono_alternativo'] ?? null,
                'email' => $evaluadoData['email'] ?? null,
                'direccion' => $evaluadoData['direccion'] ?? null,
                'orden_id' => $orden->id,
                'token_unico' => Str::random(32),
                'token_expira_at' => EvaluadoOrden::calcularExpiracionToken(),
                // Nuevos campos granulares
                'tipo_servicio' => $evaluadoData['tipo_servicio'],
                // E6.1 — Matriz: socio siempre preempleo en BD; cuestionario vía tipoFormularioCuestionario()
                'tipo_formulario' => \App\Support\MatrizFormularioServicio::tipoFormularioParaOrden(
                    $evaluadoData['tipo_servicio'],
                    $evaluadoData['tipo_formulario'] ?? null
                ),
                'puesto_evaluar' => $evaluadoData['puesto_evaluar'] ?? null,
                'sexo' => in_array($evaluadoData['sexo'] ?? '', ['hombre', 'mujer'], true) ? $evaluadoData['sexo'] : null,
                'motivo_hecho_evaluacion' => $evaluadoData['motivo_hecho_evaluacion'] ?? null,
                'sede_id' => $evaluadoData['sede_id'] ?? null,
                'sede_region_empresa' => $evaluadoData['sede_region_empresa'] ?? null,
                'fecha_programada' => $evaluadoData['fecha_programada'] ?? null,
                'poligrafista_id' => $evaluadoData['poligrafista_id'] ?? null,
                'observaciones' => $evaluadoData['observaciones'] ?? null,
                'modalidad'           => $evaluadoData['modalidad'] ?? 'presencial',
                'estado_evaluacion'   => 'pendiente_de_evaluacion',
                'estado_formulario'   => 'link_pendiente',
                'estado_programacion' => 'contactando',
            ];

            if ($esActualizacion) {
                $evaluado = null;

                if (!empty($evaluadoData['id'])) {
                    $evaluado = EvaluadoOrden::find($evaluadoData['id']);
                    if ($evaluado && (int) $evaluado->orden_id !== (int) $orden->id) {
                        $evaluado = null;
                    }
                }

                // Fallback por posición cuando el id se pierde en el frontend (p. ej. cambio de DPI)
                if (!$evaluado && $evaluadosPorIndice->has($index)) {
                    $candidatoIndice = $evaluadosPorIndice[$index];
                    if (in_array($candidatoIndice->id, $evaluadosExistentes, true)) {
                        $evaluado = $candidatoIndice;
                    }
                }

                if ($evaluado) {
                    $this->actualizarEvaluadoEnOrden($evaluado, $datosEvaluado, $evaluadosExistentes);
                } else {
                    $duplicado = EvaluadoOrden::where('orden_id', $orden->id)
                        ->where('dpi', $evaluadoData['dpi'])
                        ->where('tipo_servicio', $evaluadoData['tipo_servicio'])
                        ->first();

                    // Si ya existe por clave única (orden+dpi+servicio), tratarlo como actualización
                    // aunque el id venga vacío, inválido o desalineado desde el frontend.
                    if ($duplicado) {
                        $this->actualizarEvaluadoEnOrden($duplicado, $datosEvaluado, $evaluadosExistentes);
                        continue;
                    }

                    $evaluadoCreado = EvaluadoOrden::create($datosEvaluado);
                    $this->registrarObservacionInicial($evaluadoCreado);
                    $this->sembrarPreguntasSiCorresponde($orden, $evaluadoCreado, $evaluadoData);

                    $this->encolarCorreoCandidatoTrasCommit($evaluadoCreado);

                    // Notificaciones in-app al asignar un nuevo evaluado
                    $this->notificarEvaluadoAsignadoInApp($evaluadoCreado, $esActualizacion);
                }
            } else {
                $evaluadoCreado = EvaluadoOrden::create($datosEvaluado);
                $this->registrarObservacionInicial($evaluadoCreado);
                $this->sembrarPreguntasSiCorresponde($orden, $evaluadoCreado, $evaluadoData);

                $this->encolarCorreoCandidatoTrasCommit($evaluadoCreado);

                // Notificaciones in-app al asignar un nuevo evaluado
                $this->notificarEvaluadoAsignadoInApp($evaluadoCreado, $esActualizacion);
            }
        }

        if ($esActualizacion && !empty($evaluadosExistentes)) {
            Log::warning('Evaluados no enviados durante actualización de orden; se preservan para evitar pérdida de datos.', [
                'orden_id' => $orden->id,
                'evaluados_omitidos' => array_values($evaluadosExistentes),
                'user_id' => Auth::id(),
            ]);
        }
    }

    /**
     * El mismo DPI con el mismo servicio no puede repetirse en la orden.
     * Si dos fichas se intercambian el número en un solo guardado, se aparta
     * el DPI actual un momento para que el índice único no rechace el cambio.
     *
     * @param  array<int, array<string, mixed>>  $evaluados
     */
    private function reservarDpisAlReasignar(Orden $orden, array $evaluados): void
    {
        $clavesFormulario = [];
        foreach ($evaluados as $fila) {
            $dpi = (string) ($fila['dpi'] ?? '');
            $clave = $this->claveDpiServicio($dpi, (string) ($fila['tipo_servicio'] ?? ''));
            if (isset($clavesFormulario[$clave])) {
                $quien = trim(((string) ($fila['nombre'] ?? '')).' '.((string) ($fila['apellidos'] ?? '')));
                $otro = trim(
                    ((string) ($clavesFormulario[$clave]['nombre'] ?? '')).' '.
                    ((string) ($clavesFormulario[$clave]['apellidos'] ?? ''))
                );
                $servicioTexto = $this->textoTipoServicio((string) ($fila['tipo_servicio'] ?? ''));
                $personas = trim($otro.($otro !== '' && $quien !== '' ? ' y ' : '').$quien);

                throw new \RuntimeException(
                    "No se guardó: el DPI {$dpi} con {$servicioTexto} está en ".
                    ($personas !== '' ? $personas : 'dos evaluados').
                    '. En una orden cada persona lleva su propio DPI para el mismo servicio. '.
                    'El candidato entra al formulario con el número que quede en su ficha; el enlace no cambia.'
                );
            }
            $clavesFormulario[$clave] = $fila;
        }

        $enBd = $orden->evaluados()->get()->keyBy(fn (EvaluadoOrden $ev) => (int) $ev->id);
        $claveFinalPorId = [];
        foreach ($evaluados as $fila) {
            $id = isset($fila['id']) && $fila['id'] !== '' ? (int) $fila['id'] : null;
            if ($id && $enBd->has($id)) {
                $claveFinalPorId[$id] = $this->claveDpiServicio(
                    (string) ($fila['dpi'] ?? ''),
                    (string) ($fila['tipo_servicio'] ?? '')
                );
            }
        }

        foreach ($evaluados as $fila) {
            $dpi = (string) ($fila['dpi'] ?? '');
            $servicio = (string) ($fila['tipo_servicio'] ?? '');
            $clave = $this->claveDpiServicio($dpi, $servicio);
            $idPropio = isset($fila['id']) && $fila['id'] !== '' ? (int) $fila['id'] : null;
            $ocupante = $enBd->first(function (EvaluadoOrden $ev) use ($clave, $idPropio) {
                return (int) $ev->id !== (int) $idPropio
                    && $this->claveDpiServicio((string) $ev->dpi, (string) $ev->tipo_servicio) === $clave;
            });
            if (! $ocupante) {
                continue;
            }

            // Sin id, la misma clave se trata como la ficha que ya existe (no es un alta).
            if (! $idPropio) {
                continue;
            }

            $ocupanteSeMueve = isset($claveFinalPorId[(int) $ocupante->id])
                && $claveFinalPorId[(int) $ocupante->id] !== $clave;
            if ($ocupanteSeMueve) {
                continue;
            }

            $quien = trim(((string) ($fila['nombre'] ?? '')).' '.((string) ($fila['apellidos'] ?? '')));
            $otro = trim($ocupante->nombre.' '.$ocupante->apellidos);
            $servicioTexto = $ocupante->tipo_servicio_texto;

            throw new \RuntimeException(
                "No se guardó el DPI {$dpi}".($quien !== '' ? " de {$quien}" : '').
                ": ese número ya lo tiene {$otro} en esta orden con el servicio {$servicioTexto}. ".
                'Use el DPI correcto de cada persona. El candidato entra al formulario con el número guardado en su ficha; el enlace sigue siendo el mismo.'
            );
        }

        foreach ($claveFinalPorId as $id => $claveFinal) {
            $ev = $enBd->get($id);
            if (! $ev) {
                continue;
            }
            $claveActual = $this->claveDpiServicio((string) $ev->dpi, (string) $ev->tipo_servicio);
            if ($claveActual === $claveFinal) {
                continue;
            }
            EvaluadoOrden::where('id', $id)->update([
                'dpi' => $this->dpiTemporalUnico((int) $id),
            ]);
        }
    }

    private function claveDpiServicio(string $dpi, string $servicio): string
    {
        return $dpi.'|'.$servicio;
    }

    private function textoTipoServicio(string $servicio): string
    {
        return match ($servicio) {
            'poligrafo' => 'Polígrafo',
            'vsa' => 'VSA (Voice Stress Analysis)',
            'socioeconomico' => 'Socioeconómico',
            default => 'No definido',
        };
    }

    private function dpiTemporalUnico(int $id): string
    {
        return 'T'.substr(str_pad((string) $id, 12, '0', STR_PAD_LEFT), -12);
    }

    /**
     * Quita evaluados marcados explícitamente en el formulario de edición.
     * Quien solo "falta" del POST (sin evaluados_eliminar) se sigue preservando.
     *
     * @param  array<int, mixed>  $idsAEliminar
     * @param  array<int, array<string, mixed>>  $evaluadosFormulario
     */
    private function quitarEvaluadosMarcados(Orden $orden, array $idsAEliminar, array $evaluadosFormulario): void
    {
        $idsAEliminar = collect($idsAEliminar)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $idsEnFormulario = collect($evaluadosFormulario)
            ->pluck('id')
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->all();

        $idsAEliminar = $idsAEliminar->reject(fn ($id) => in_array($id, $idsEnFormulario, true))->values();

        if ($idsAEliminar->isEmpty()) {
            return;
        }

        $aQuitar = $orden->evaluados()->whereIn('id', $idsAEliminar->all())->get();
        $restantes = $orden->evaluados()->whereNotIn('id', $aQuitar->pluck('id'))->count();

        if ($restantes < 1) {
            throw new \RuntimeException('La orden debe quedar con al menos un evaluado.');
        }

        foreach ($aQuitar as $evaluado) {
            $motivo = $evaluado->motivoNoEliminableDeOrden();
            if ($motivo) {
                throw new \RuntimeException(
                    "No se puede quitar a {$evaluado->nombre} {$evaluado->apellidos}: {$motivo}"
                );
            }
        }

        foreach ($aQuitar as $evaluado) {
            Log::info('Evaluado quitado de orden', [
                'orden_id' => $orden->id,
                'evaluado_id' => $evaluado->id,
                'dpi' => $evaluado->dpi,
                'user_id' => Auth::id(),
            ]);
            $evaluado->delete();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>|array<int, mixed>  $empresaIds
     * @return array<int|string, array{principal: string, puesto: string}>
     */
    private function preguntasPuestoPorEmpresa($empresaIds): array
    {
        $ids = collect($empresaIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return EmpresaPreguntasPreempleo::whereIn('empresa_id', $ids->all())
            ->get()
            ->filter(fn (EmpresaPreguntasPreempleo $row) => $row->nombrePuestoVisible() !== null)
            ->mapWithKeys(fn (EmpresaPreguntasPreempleo $row) => [
                $row->empresa_id => [
                    'principal' => $row->nombrePrincipalVisible(),
                    'puesto' => $row->nombrePuestoVisible(),
                ],
            ])
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>|array<int, mixed>  $empresaIds
     * @return array<int|string, string>
     */
    private function requerimientosReproPorEmpresa($empresaIds): array
    {
        if (Auth::user()->role_as < 2) {
            return [];
        }

        $ids = collect($empresaIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return Empresa::whereIn('id', $ids->all())
            ->whereNotNull('requerimientos_repro')
            ->pluck('requerimientos_repro', 'id')
            ->map(fn ($texto) => trim((string) $texto))
            ->filter()
            ->all();
    }

    /** @param  array<string, mixed>  $evaluadoData */
    private function sembrarPreguntasSiCorresponde(Orden $orden, EvaluadoOrden $evaluado, array $evaluadoData): void
    {
        InformeWordPreguntasPoligraficas::sembrarEnEvaluadoNuevo(
            $evaluado,
            (int) $orden->empresa_id,
            isset($evaluadoData['preguntas_juego']) ? (string) $evaluadoData['preguntas_juego'] : null,
            Auth::id()
        );
    }

    private function registrarObservacionInicial(EvaluadoOrden $evaluado): void
    {
        $texto = trim((string) $evaluado->observaciones);
        if ($texto === '') {
            return;
        }

        $evaluado->agregarObservacion($texto, Auth::id());
    }

    /**
     * Actualiza un evaluado existente preservando estados y datos gestionados por otros flujos.
     */
    private function actualizarEvaluadoEnOrden(EvaluadoOrden $evaluado, array $datosEvaluado, array &$evaluadosExistentes): void
    {
        $modalidadAnterior = $evaluado->modalidad;
        $textoObs = trim((string) ($datosEvaluado['observaciones'] ?? ''));
        $datosActualizacion = array_merge($datosEvaluado, [
            'estado_evaluacion'          => $evaluado->estado_evaluacion,
            'estado_formulario'          => $evaluado->estado_formulario,
            'estado_programacion'        => $evaluado->estado_programacion,
            'cuestionario_completado'    => $evaluado->cuestionario_completado,
            'cuestionario_completado_at' => $evaluado->cuestionario_completado_at,
            'fecha_programada'           => $evaluado->fecha_programada,
            'fecha_hora_fin'             => $evaluado->fecha_hora_fin,
            'token_unico'                => $evaluado->token_unico,
            'token_expira_at'            => $evaluado->token_expira_at,
        ]);
        unset($datosActualizacion['observaciones']);
        $evaluado->update($datosActualizacion);

        if ($textoObs !== '' && $textoObs !== trim((string) $evaluado->observaciones)) {
            $evaluado->agregarObservacion($textoObs, Auth::id());
            $this->notificarComentarioEmpresa($evaluado, $textoObs);
        }

        $evaluado->fresh()->sincronizarCuestionarioConServicio();

        $nuevaModalidad = $datosActualizacion['modalidad'] ?? $evaluado->modalidad;
        if ($modalidadAnterior !== $nuevaModalidad) {
            \App\Models\EstadoHistorial::create([
                'evaluado_orden_id' => $evaluado->id,
                'campo'             => 'modalidad',
                'estado_anterior'   => $modalidadAnterior,
                'estado_nuevo'      => $nuevaModalidad,
                'user_id'           => auth()->id(),
            ]);
        }

        $evaluadosExistentes = array_values(array_diff($evaluadosExistentes, [$evaluado->id]));
    }

    /**
     * Campana de orden nueva. Quien la crea no se avisa a sí mismo.
     * Si la crea REPRO, solo la ve el cliente. Si la crea el cliente, la ve REPRO
     * y los demás usuarios de esa empresa que pueden ver la orden.
     */
    private function notificarOrdenCreada(Orden $orden): void
    {
        $creadorId = (int) Auth::id();
        $creadaPorRepro = (int) Auth::user()->role_as >= 2;

        if (! $creadaPorRepro) {
            User::where('role_as', '>=', 2)
                ->where('estado', 1)
                ->where('id', '!=', $creadorId)
                ->get()
                ->each(fn (User $usuario) => $usuario->notify(new OrdenCreadaNotification($orden)));
        }

        foreach (DestinatariosCorreoEmpresaSupport::usuariosVisiblesEmpresa($orden) as $usuario) {
            if ((int) $usuario->id === $creadorId) {
                continue;
            }
            $usuario->notify(new OrdenCreadaNotification($orden));
        }
    }

    /**
     * Notificaciones in-app cuando se asigna un nuevo evaluado.
     * Durante creación: solo empresa. Durante actualización: admin/repro + empresa.
     */
    private function notificarEvaluadoAsignadoInApp(EvaluadoOrden $evaluado, bool $esActualizacion): void
    {
        try {
            $evaluado->loadMissing('orden.empresa');
            $orden = $evaluado->orden;

            // Durante actualización de orden: notificar admin/repro
            if ($esActualizacion) {
                $usuariosRepro = User::where('role_as', '>=', 2)
                    ->where('estado', 1)
                    ->where('id', '!=', Auth::id())
                    ->get();
                foreach ($usuariosRepro as $usuario) {
                    $usuario->notify(new EvaluadoAsignadoNotification($evaluado));
                }
            }

            foreach (DestinatariosCorreoEmpresaSupport::usuariosVisiblesEmpresa($orden) as $usuario) {
                $usuario->notify(new EvaluadoAsignadoNotification($evaluado));
            }
        } catch (\Exception $e) {
            Log::error('Error enviando notificación in-app de evaluado asignado', [
                'evaluado_id' => $evaluado->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Campana de preliminar listo. Solo el cliente que corresponde; REPRO ya lo cargó.
     */
    private function notificarPreliminarSubido(EvaluadoOrden $evaluado): void
    {
        try {
            $evaluado->loadMissing('orden.empresa');
            $orden = $evaluado->orden;

            foreach (DestinatariosCorreoEmpresaSupport::usuariosResultados($orden) as $usuario) {
                $usuario->notify(new ResultadoPreliminarNotification($evaluado));
            }
        } catch (\Exception $e) {
            Log::error('Error enviando notificación de preliminar subido', [
                'evaluado_id' => $evaluado->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Registra candidatos nuevos para correo solo después de DB::commit (evita enlaces huérfanos).
     */
    private function encolarCorreoCandidatoTrasCommit(EvaluadoOrden $evaluado): void
    {
        if (! empty($evaluado->email)) {
            $this->evaluadosPendientesCorreoCandidato[] = $evaluado->id;
        }
    }

    /**
     * Envía correos pendientes y marca link_enviado tras una transacción exitosa.
     */
    private function enviarCorreosCandidatosTrasCommit(): void
    {
        if ($this->evaluadosPendientesCorreoCandidato === []) {
            return;
        }

        $ids = $this->evaluadosPendientesCorreoCandidato;
        $this->evaluadosPendientesCorreoCandidato = [];

        foreach ($ids as $evaluadoId) {
            $evaluado = EvaluadoOrden::find($evaluadoId);
            if (! $evaluado || empty($evaluado->email)) {
                continue;
            }

            $evaluado->load('orden.empresa');
            if (! CorreoClienteSupport::permite($evaluado->orden?->empresa)) {
                Log::info('Correo al candidato omitido: empresa con correos apagados', [
                    'evaluado_id' => $evaluado->id,
                    'empresa_id' => $evaluado->orden?->empresa_id,
                ]);

                continue;
            }

            $this->notificarEvaluadoAsignado($evaluado);

            if ($evaluado->estado_formulario === 'link_pendiente') {
                $evaluado->fresh()->cambiarEstadoFormulario('link_enviado');
            }
        }
    }

    /**
     * Enviar notificación por email al evaluado cuando es asignado a una orden.
     */
    private function notificarEvaluadoAsignado(EvaluadoOrden $evaluado): void
    {
        try {
            if (empty($evaluado->email)) {
                Log::info('Evaluado sin email, no se envía notificación', [
                    'evaluado_id' => $evaluado->id,
                ]);
                return;
            }

            // Cargar relaciones necesarias
            $evaluado->load('orden.empresa');

            Mail::to($evaluado->email)
                ->queue(new EvaluadoAsignadoMail($evaluado));

            Log::info('Notificación de asignación enviada', [
                'evaluado_id' => $evaluado->id,
                'email' => $evaluado->email,
            ]);

        } catch (\Exception $e) {
            CorreoEnvioSupport::registrarFallo($e, 'evaluado_asignado');
        }
    }

    /**
     * Notificar a usuarios REPRO asignados a la sede de la orden.
     */
    private function notificarUsuariosSede(Orden $orden): void
    {
        if ($orden->tipo_creador !== 'empresa') {
            return;
        }

        try {
            $correos = User::where('sede_id', $orden->sede_id)
                ->where('estado', 1)
                ->where('role_as', '>=', 2)
                ->pluck('email')
                ->filter()
                ->unique()
                ->values()
                ->all();

            // Un solo correo con todos los destinatarios: Resend limita envíos por segundo
            // y con cola sync un fallo a media lista dejaba sin aviso al resto de la sede.
            if ($correos !== []) {
                Mail::to($correos)->queue(new \App\Mail\NuevaOrdenSedeMail($orden));
            }
        } catch (\Throwable $e) {
            CorreoEnvioSupport::registrarFallo($e, 'nueva_orden_sede');
        }
    }

    /**
     * Usuario empresa sin compañía: no mostrar el 403 genérico ni el padrón completo.
     */
    private function redirigirEmpresaSinCompania(): ?\Illuminate\Http\RedirectResponse
    {
        $user = Auth::user();
        if ((int) $user->role_as === 1 && ! $user->empresa_id) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'Su usuario no tiene una empresa asociada. Contacte al administrador.');
        }

        return null;
    }

    /**
     * Verificar si el usuario puede ver la orden
     */
    private function usuarioPuedeVerOrden(Orden $orden): bool
    {
        return EmpresaVisibilidadReclutadoresSupport::puedeVerOrden(Auth::user(), $orden);
    }

    /**
     * Verificar si el usuario puede editar la orden
     */
    private function usuarioPuedeEditarOrden(Orden $orden): bool
    {
        // Las órdenes entregadas o canceladas no se pueden editar
        if (in_array($orden->estado, ['entregado', 'cancelado'])) {
            return false;
        }

        // Staff REPRO (admin o empleado): role_as, no el nombre del rol Spatie.
        if (Auth::user()->role_as >= 2) {
            return true;
        }

        // Las empresas pueden editar sus propias órdenes solo si están en estado inicial
        if (Auth::user()->role_as == 1) {
            return EmpresaVisibilidadReclutadoresSupport::puedeVerOrden(Auth::user(), $orden)
                && $orden->estado === 'orden_recibida';
        }

        return false;
    }

    /**
     * Generar PDF de la orden
     *
     * El PDF contiene solo datos administrativos de la orden (código, estado, evaluados,
     * fechas). NO incluye resultados de cuestionarios. Por eso está disponible
     * para cliente desde que se crea la orden, sin esperar a que sea entregada.
     */
    public function pdf(Orden $orden)
    {
        // Verificar permisos
        if (!$this->usuarioPuedeVerOrden($orden)) {
            abort(403, 'No tienes permisos para ver esta orden.');
        }

        // Cargar relaciones necesarias
        $orden->load(['empresa', 'creador', 'evaluados.poligrafista', 'evaluados.responsable', 'evaluados.entrevistador', 'evaluados.sede']);

        $estados = Orden::estadosDisponibles();
        $config = \App\Models\Config::first();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.ordenes.pdf', compact('orden', 'estados', 'config'));

        return $pdf->stream('OrdenServicio_' . $orden->codigo_orden . '_' . ($orden->empresa->nombre ?? 'SinEmpresa') . '.pdf');
    }

    /**
     * PDF Informe del Candidato — muestra los resultados de evaluación por evaluado.
     */
    public function pdfInforme(Orden $orden)
    {
        if (!$this->usuarioPuedeVerOrden($orden)) {
            abort(403, 'No tienes permisos para ver esta orden.');
        }

        $orden->load(['empresa', 'sede', 'evaluados.poligrafista', 'evaluados.responsable', 'evaluados.entrevistador', 'evaluados.sede']);

        $esEmpresa = Auth::user()->role_as < 2;
        $mostrarInformePreliminar = !$esEmpresa || $orden->resultados_visibles_empresa;
        $config = \App\Models\Config::first();
        $estados = Orden::estadosDisponibles();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.ordenes.pdf-informe', compact('orden', 'mostrarInformePreliminar', 'config', 'estados'));

        return $pdf->stream('Informe_' . $orden->codigo_orden . '_' . ($orden->empresa->nombre ?? 'SinEmpresa') . '.pdf');
    }

    /**
     * E7 — Informe editable en Word (.docx) por evaluado.
     */
    public function informeWord(Orden $orden, EvaluadoOrden $evaluado)
    {
        if ((int) $evaluado->orden_id !== (int) $orden->id) {
            abort(404);
        }

        if (!$this->usuarioPuedeVerOrden($orden)) {
            abort(403, 'No tienes permisos para ver esta orden.');
        }

        if (Auth::user()->role_as < 2) {
            abort(403, 'Solo usuarios REPRO pueden descargar el informe Word.');
        }

        $evaluado->load(['poligrafista', 'responsable', 'entrevistador', 'sede', 'orden.empresa', 'orden.sede']);

        $path = \App\Support\InformeWordExport::generar($orden, $evaluado);
        $filename = \App\Support\InformeWordNombresArchivo::generar($evaluado, $orden);
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'informe.docx';

        return response()->download($path, $filename, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Content-Disposition' => 'attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($filename),
        ])->deleteFileAfterSend(true);
    }

    /**
     * Quién firma el Word de polígrafo. No toca el VSA.
     */
    public function guardarFirmaInforme(Request $request, EvaluadoOrden $evaluado)
    {
        if ((int) Auth::user()->role_as < 2) {
            abort(403, 'Solo personal REPRO puede elegir la firma del informe.');
        }
        if (! $this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }
        if (($evaluado->tipo_servicio ?? '') !== 'poligrafo') {
            return back()->with('error', 'La firma solo se elige en informes de polígrafo.');
        }

        $request->validate([
            'firmante' => 'required|in:todas,stefanie,rodrigo,narda',
        ]);

        $firmante = (string) $request->input('firmante');
        EvaluadorNota::guardarNota(
            $evaluado->id,
            InformeWordFirmas::SECCION,
            '',
            $firmante,
            Auth::id()
        );

        $etiqueta = $firmante === 'todas'
            ? 'las tres firmas'
            : InformeWordFirmas::FIRMANTES[$firmante]['nombre'];

        return back()->with('success', 'Al generar el Word de polígrafo se usará '.$etiqueta.'.');
    }

    /**
     * Fase A.3 — Motivo/hecho de evaluación (Periódica / Específica).
     */
    public function actualizarMotivoHecho(Request $request, EvaluadoOrden $evaluado)
    {
        if (!$this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if (Auth::user()->role_as < 2) {
            abort(403, 'Solo usuarios REPRO pueden editar este campo.');
        }

        $request->validate([
            'motivo_hecho_evaluacion' => 'required|string|max:'.EvaluadoOrden::MOTIVO_HECHO_MAX,
        ], [
            'motivo_hecho_evaluacion.required' => 'Indique el motivo o hecho de la evaluación.',
        ]);

        $evaluado->update([
            'motivo_hecho_evaluacion' => $request->input('motivo_hecho_evaluacion'),
        ]);

        return back()->with('success', 'Motivo/hecho de evaluación actualizado.');
    }

    /**
     * P-P2: el evaluador se asigna como Encargado sin pisar quién programó.
     */
    public function autoasignarEncargado(EvaluadoOrden $evaluado)
    {
        if ((int) Auth::user()->role_as < 2) {
            abort(403, 'Solo personal REPRO puede autoasignarse como encargado.');
        }
        if (!$this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        $programoId = $evaluado->poligrafista_id;
        $evaluado->autoasignarEncargado((int) Auth::id());

        return back()->with(
            'success',
            $programoId
                ? 'Te asignaste como encargado. Quien programó el proceso se mantiene.'
                : 'Te asignaste como encargado de este proceso.'
        );
    }

    /**
     * Q-A1: quien entrevista, sin pisar Programó ni Encargado.
     */
    public function autoasignarEntrevistador(EvaluadoOrden $evaluado)
    {
        if ((int) Auth::user()->role_as < 2) {
            abort(403, 'Solo personal REPRO puede autoasignarse como entrevistador.');
        }
        if (!$this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        $programoId = $evaluado->poligrafista_id;
        $encargadoId = $evaluado->responsable_id;
        $evaluado->autoasignarEntrevistador((int) Auth::id());

        return back()->with(
            'success',
            ($programoId || $encargadoId)
                ? 'Te asignaste como entrevistador. Programó y Encargado se mantienen.'
                : 'Te asignaste como entrevistador de este proceso.'
        );
    }

    /**
     * Responsable del informe final (redacción/cierre), sin pisar otros roles.
     */
    public function autoasignarInformeFinalResponsable(EvaluadoOrden $evaluado)
    {
        if ((int) Auth::user()->role_as < 2) {
            abort(403, 'Solo personal REPRO puede autoasignarse como responsable del informe final.');
        }
        if (! $this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        $evaluado->autoasignarInformeFinalResponsable((int) Auth::id());

        return back()->with(
            'success',
            'Te asignaste como responsable del informe final. Programó, Encargado y Entrevistó se mantienen.'
        );
    }

    public function desasignarEncargado(EvaluadoOrden $evaluado)
    {
        $this->autorizarDesasignacion($evaluado);
        if (! $evaluado->desasignarEncargado((int) Auth::id())) {
            return back()->with('error', 'Solo puedes quitarte si eres el encargado de este proceso.');
        }

        return back()->with('success', 'Dejaste de ser el encargado. Programó, Entrevistó e Informe final se mantienen.');
    }

    public function desasignarEntrevistador(EvaluadoOrden $evaluado)
    {
        $this->autorizarDesasignacion($evaluado);
        if (! $evaluado->desasignarEntrevistador((int) Auth::id())) {
            return back()->with('error', 'Solo puedes quitarte si eres quien entrevistó en este proceso.');
        }

        return back()->with('success', 'Dejaste de figurar como entrevistador. Programó, Encargado e Informe final se mantienen.');
    }

    public function desasignarInformeFinalResponsable(EvaluadoOrden $evaluado)
    {
        $this->autorizarDesasignacion($evaluado);
        if (! $evaluado->desasignarInformeFinalResponsable((int) Auth::id())) {
            return back()->with('error', 'Solo puedes quitarte si eres el responsable del informe final.');
        }

        return back()->with('success', 'Dejaste de ser el responsable del informe final. Programó, Encargado y Entrevistó se mantienen.');
    }

    private function autorizarDesasignacion(EvaluadoOrden $evaluado): void
    {
        if ((int) Auth::user()->role_as < 2) {
            abort(403, 'Solo personal REPRO puede quitarse de un proceso.');
        }
        if (! $this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }
    }

    /**
     * Reenviar correo de asignación a un evaluado.
     */
    public function reenviarCorreo(EvaluadoOrden $evaluado)
    {
        // Verificar que el usuario tiene permiso para ver esta orden
        if (!$this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        // Verificar que el evaluado tiene email
        if (empty($evaluado->email)) {
            return back()->with('error', 'El evaluado no tiene email registrado.');
        }

        // Verificar que el cuestionario no esté completado
        if ($evaluado->cuestionario_completado) {
            return back()->with('warning', 'El evaluado ya completó su cuestionario.');
        }

        // Verificar que el token no haya expirado
        if ($evaluado->token_expira_at && $evaluado->token_expira_at->isPast()) {
            // Regenerar token si expiró
            $evaluado->update([
                'token_unico' => EvaluadoOrden::generarToken(),
                'token_expira_at' => EvaluadoOrden::calcularExpiracionToken(),
            ]);
            $evaluado->refresh();
        }

        try {
            // Cargar relaciones necesarias
            $evaluado->load('orden.empresa');

            if (! CorreoClienteSupport::permite($evaluado->orden?->empresa)) {
                return back()->with('warning', 'Esta empresa tiene apagados los correos automáticos. Puede activarlos en Empresas. El enlace también se copia o se manda por WhatsApp.');
            }

            Mail::to($evaluado->email)
                ->send(new EvaluadoAsignadoMail($evaluado));

            Log::info('Correo reenviado manualmente', [
                'evaluado_id' => $evaluado->id,
                'email' => $evaluado->email,
                'usuario' => Auth::user()->name,
            ]);

            // Fase 18: reenviar link solo afecta estado_formulario, nunca estado_evaluacion
            if ($evaluado->estado_formulario === 'link_pendiente') {
                $evaluado->cambiarEstadoFormulario('link_enviado');
            }

            return back()->with('success', "Correo reenviado exitosamente a {$evaluado->email}");

        } catch (\Exception $e) {
            CorreoEnvioSupport::registrarFallo($e, 'reenviar_correo_candidato');

            return back()->with('error', CorreoEnvioSupport::mensajeFlashFallo());
        }
    }

    /**
     * Subir archivo de resultado (preliminar o final) para un evaluado.
     */
    public function subirResultadoArchivo(Request $request, EvaluadoOrden $evaluado)
    {
        // Solo REPRO y admin
        if (Auth::user()->role_as < 2) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        // El informe final que ve el cliente es solo PDF. El Word que se descarga
        // (borrador generado) no pasa por aquí. El preliminar sigue aceptando Word.
        $esInformeFinal = $request->input('tipo_resultado') === 'final';

        $request->validate([
            'tipo_resultado' => 'required|in:preliminar,final',
            'archivo' => $esInformeFinal
                ? 'required|file|max:20480|mimes:pdf'
                : 'required|file|max:20480|mimes:pdf,doc,docx',
        ], [
            'tipo_resultado.required' => 'Debe indicar el tipo de resultado.',
            'tipo_resultado.in'       => 'Tipo de resultado inválido.',
            'archivo.required'        => 'Debe seleccionar un archivo.',
            'archivo.max'             => 'El archivo no puede superar 20MB.',
            'archivo.mimes'           => $esInformeFinal
                ? 'El informe final solo se puede subir en PDF.'
                : 'Solo se permiten archivos PDF, DOC o DOCX.',
        ]);

        $tipo = $request->tipo_resultado;

        if ($tipo === 'final' && ! InformeWordBloquesEvaluador::completos($evaluado->id)) {
            return RedirectFichaOrden::evaluado($evaluado, InformeWordBloquesEvaluador::mensajeBloqueo($evaluado), 'error');
        }

        if ($tipo === 'final' && $evaluado->orden->estado === 'entregado' && ! Auth::user()->hasPermission('resultados.reemplazar')) {
            return RedirectFichaOrden::evaluado($evaluado, 'No se puede reemplazar el informe final de una orden ya entregada. Pida el permiso a un administrador.', 'error');
        }

        $campo = $tipo === 'preliminar' ? 'archivo_resultado_preliminar' : 'archivo_resultado_final';
        $campoFecha = $tipo === 'preliminar' ? 'resultado_preliminar_at' : 'resultado_final_at';

        // Eliminar archivo anterior si existe
        if ($evaluado->$campo) {
            Storage::disk('local')->delete($evaluado->$campo);
        }

        $path = $request->file('archivo')->store(
            "resultados/{$evaluado->id}",
            'local'
        );

        $payload = [
            $campo         => $path,
            $campoFecha    => now(),
            'resultado_subido_por' => Auth::id(),
        ];
        if ($tipo === 'final') {
            $payload['informe_final_subido_por'] = Auth::id();
        }
        $evaluado->update($payload);

        // Auto-liberar resultados al cliente según tipo de archivo subido
        $orden = $evaluado->orden;
        if ($tipo === 'final') {
            // Fase 18: subir informe final = cierre del proceso → forzar 'informe_final_enviado'
            $estadoAnteriorEv = $evaluado->estado_evaluacion;
            if ($estadoAnteriorEv !== 'informe_final_enviado') {
                $evaluado->update(['estado_evaluacion' => 'informe_final_enviado']);
                \App\Models\EstadoHistorial::create([
                    'evaluado_orden_id' => $evaluado->id,
                    'campo'             => 'estado_evaluacion',
                    'estado_anterior'   => $estadoAnteriorEv,
                    'estado_nuevo'      => 'informe_final_enviado',
                    'observacion'       => 'Informe final subido',
                    'user_id'           => Auth::id(),
                ]);
            }

            $orden->update(['resultados_visibles_empresa' => true]);
            $orden->unsetRelation('evaluados');
            $orden->recalcularEstado();
            $orden->refresh();
            $this->notificarResultadosDisponibles($orden, false);

            return RedirectFichaOrden::evaluado($evaluado, 'Archivo de resultado final subido. Los resultados han sido liberados automáticamente al cliente.');
        }

        if ($tipo === 'preliminar') {
            $this->marcarResultadoPreliminar($evaluado->fresh(), 'Resultado preliminar subido');
            $orden->refresh();
            if (!$orden->resultados_visibles_empresa) {
                $orden->update(['resultados_visibles_empresa' => true]);
                $this->notificarResultadosDisponibles($orden, true);
            }
            $this->notificarPreliminarSubido($evaluado);
        }

        return RedirectFichaOrden::evaluado($evaluado, "Archivo de resultado {$tipo} subido correctamente. Los resultados han sido liberados al cliente.");
    }

    /**
     * Al publicar el preliminar, el estado de evaluación pasa a resultado preliminar.
     * No retrocede un informe final ni reabre una orden ya entregada.
     */
    private function marcarResultadoPreliminar(EvaluadoOrden $evaluado, string $observacion): void
    {
        if (! in_array($evaluado->estado_evaluacion, ['informe_final_enviado', 'resultado_preliminar', 'cancelado', 'desistio'], true)) {
            $anterior = $evaluado->estado_evaluacion;
            $evaluado->update(['estado_evaluacion' => 'resultado_preliminar']);
            \App\Models\EstadoHistorial::create([
                'evaluado_orden_id' => $evaluado->id,
                'campo' => 'estado_evaluacion',
                'estado_anterior' => $anterior,
                'estado_nuevo' => 'resultado_preliminar',
                'observacion' => $observacion,
                'user_id' => Auth::id(),
            ]);
        }

        $orden = $evaluado->orden;
        if ($orden && ! in_array($orden->estado, ['entregado', 'cancelado'], true)) {
            $orden->unsetRelation('evaluados');
            $orden->recalcularEstado();
        }
    }

    /**
     * Descargar archivo de resultado de un evaluado.
     */
    public function descargarResultadoArchivo(EvaluadoOrden $evaluado, string $tipo)
    {
        if (!in_array($tipo, ['preliminar', 'final'])) {
            abort(404);
        }

        if (!$this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        // Empresa solo puede ver si resultados están disponibles para este evaluado
        if (Auth::user()->role_as == 1 && !$evaluado->resultadosDisponiblesParaEmpresa()) {
            return back()->with('error', 'Los resultados aún no están disponibles.');
        }

        $campo = $tipo === 'preliminar' ? 'archivo_resultado_preliminar' : 'archivo_resultado_final';

        if (!$evaluado->$campo || !Storage::disk('local')->exists($evaluado->$campo)) {
            return back()->with('error', "No hay archivo de resultado {$tipo}.");
        }

        $extension = pathinfo($evaluado->$campo, PATHINFO_EXTENSION);
        $nombreDescarga = "resultado_{$tipo}_{$evaluado->nombre}_{$evaluado->apellidos}.{$extension}";

        return Storage::disk('local')->download($evaluado->$campo, $nombreDescarga);
    }

    /**
     * Vista previa en la ficha: PDF en el navegador, Word .docx para el visor, .doc solo descarga.
     */
    public function previewResultadoArchivo(EvaluadoOrden $evaluado, string $tipo)
    {
        if (! in_array($tipo, ['preliminar', 'final'], true)) {
            abort(404);
        }

        if (! $this->usuarioPuedeVerOrden($evaluado->orden)) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if (Auth::user()->role_as == 1 && ! $evaluado->resultadosDisponiblesParaEmpresa()) {
            abort(403, 'Los resultados aún no están disponibles.');
        }

        $campo = $tipo === 'preliminar' ? 'archivo_resultado_preliminar' : 'archivo_resultado_final';

        if (! $evaluado->$campo || ! Storage::disk('local')->exists($evaluado->$campo)) {
            abort(404, "No hay archivo de resultado {$tipo}.");
        }

        $extension = strtolower((string) pathinfo($evaluado->$campo, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            default => 'application/octet-stream',
        };

        return response()->file(Storage::disk('local')->path($evaluado->$campo), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="resultado-'.$tipo.'.'.$extension.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Eliminar archivo de resultado de un evaluado.
     */
    public function eliminarResultadoArchivo(EvaluadoOrden $evaluado, string $tipo)
    {
        if (Auth::user()->role_as < 2 || ! Auth::user()->hasPermission('resultados.eliminar')) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if (!in_array($tipo, ['preliminar', 'final'])) {
            abort(404);
        }

        // CO3: no se puede eliminar el informe final de una orden ya entregada
        // Solo admins pueden hacerlo
        if ($tipo === 'final' && $evaluado->orden->estado === 'entregado' && Auth::user()->role_as < 3) {
            return RedirectFichaOrden::evaluado($evaluado, 'No se puede eliminar el informe final de una orden ya entregada. Solo los administradores pueden hacerlo.', 'error');
        }

        $campo = $tipo === 'preliminar' ? 'archivo_resultado_preliminar' : 'archivo_resultado_final';
        $campoFecha = $tipo === 'preliminar' ? 'resultado_preliminar_at' : 'resultado_final_at';

        if ($evaluado->$campo) {
            Storage::disk('local')->delete($evaluado->$campo);
        }

        $clear = [
            $campo      => null,
            $campoFecha => null,
        ];
        if ($tipo === 'final') {
            $clear['informe_final_subido_por'] = null;
        }
        $evaluado->update($clear);

        return RedirectFichaOrden::evaluado($evaluado, "Archivo de resultado {$tipo} eliminado correctamente.");
    }

    /**
     * Rehabilitar cuestionario de un evaluado (permite que vuelva a llenarlo).
     * Solo REPRO/admin pueden hacer esto.
     */
    public function rehabilitarCuestionario(EvaluadoOrden $evaluado)
    {
        // Solo REPRO y admin
        if (Auth::user()->role_as < 2) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if (!$evaluado->cuestionario_completado && $evaluado->estado_formulario !== 'vencido') {
            return back()->with('warning', 'El cuestionario de este evaluado no está completado.');
        }

        DB::beginTransaction();
        try {
            $cuestionario = $evaluado->cuestionario;

            if ($cuestionario) {
                $cuestionario->update([
                    'completado'              => false,
                    'bloqueado'               => false,
                    'progreso_porcentaje'     => 0,
                    'completado_at'           => null,
                    'ip_completado'           => null,
                    'firma_digital'           => null,
                    'instrucciones_leidas_at' => null,
                    'ip_instrucciones'        => null,
                    'datos_precarga_json'     => null,
                    'acepta_terminos'         => false,
                    'acepta_terminos_at'      => null,
                    'firma_autorizacion'      => null,
                    'ip_terminos'             => null,
                ]);
            }

            // Regenerar token y resetear estado del evaluado
            $evaluado->update([
                'cuestionario_completado'    => false,
                'cuestionario_completado_at' => null,
                'completado_at'              => null,
                'estado_formulario'          => 'link_pendiente',
                'token_unico'                => EvaluadoOrden::generarToken(),
                'token_expira_at'            => EvaluadoOrden::calcularExpiracionToken(),
            ]);

            DB::commit();

            Log::info('Cuestionario rehabilitado', [
                'evaluado_id' => $evaluado->id,
                'evaluado'    => $evaluado->nombre . ' ' . $evaluado->apellidos,
                'usuario'     => Auth::user()->name,
            ]);

            return back()->with('success', "Cuestionario rehabilitado para {$evaluado->nombre} {$evaluado->apellidos}. Se generó un nuevo enlace de acceso.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error rehabilitando cuestionario', [
                'evaluado_id' => $evaluado->id,
                'error'       => $e->getMessage(),
            ]);

            return back()->with('error', 'Error al rehabilitar el cuestionario. Intente nuevamente.');
        }
    }

    /**
     * Deshabilitar cuestionario de un evaluado (revierte una rehabilitación).
     * Bloquea el cuestionario y marca al evaluado como completado nuevamente.
     * Solo REPRO/admin pueden hacer esto.
     */
    public function deshabilitarCuestionario(EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if ($evaluado->cuestionario_completado) {
            return back()->with('warning', 'El cuestionario de este evaluado ya está completado/bloqueado.');
        }

        $cuestionario = $evaluado->cuestionario;
        if (!$cuestionario) {
            return back()->with('warning', 'Este evaluado no tiene un cuestionario asociado.');
        }

        DB::beginTransaction();
        try {
            $cuestionario->update([
                'completado'          => true,
                'bloqueado'           => true,
                'completado_at'       => now(),
            ]);

            $evaluado->update([
                'cuestionario_completado'    => true,
                'cuestionario_completado_at' => now(),
                'completado_at'              => now(),
                'estado_formulario'          => 'formulario_completado_y_recibido',
                'token_expira_at'            => now(),
            ]);

            DB::commit();

            Log::info('Cuestionario deshabilitado', [
                'evaluado_id' => $evaluado->id,
                'evaluado'    => $evaluado->nombre . ' ' . $evaluado->apellidos,
                'usuario'     => Auth::user()->name,
            ]);

            return back()->with('success', "Cuestionario deshabilitado para {$evaluado->nombre} {$evaluado->apellidos}. El enlace fue invalidado.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deshabilitando cuestionario', [
                'evaluado_id' => $evaluado->id,
                'error'       => $e->getMessage(),
            ]);

            return back()->with('error', 'Error al deshabilitar el cuestionario. Intente nuevamente.');
        }
    }

    /**
     * H11/H12 — Rehabilitar enlace del formulario sin borrar progreso (vencido o invalidado manualmente).
     */
    public function habilitarEnlaceFormulario(EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if ($evaluado->cuestionario_completado) {
            return back()->with('warning', 'El formulario ya está completado. Use «Rehabilitar» si necesita reiniciarlo desde cero.');
        }

        DB::beginTransaction();
        try {
            $cuestionario = $evaluado->cuestionario;
            $enProgreso = $cuestionario
                && (
                    (int) ($cuestionario->progreso_porcentaje ?? 0) > 0
                    || (int) ($cuestionario->seccion_actual ?? 1) > 1
                    || $evaluado->estado_formulario === 'pendiente_de_llenar'
                );

            if ($cuestionario) {
                $cuestionario->update(['bloqueado' => false]);
            }

            $evaluado->update([
                'estado_formulario' => $enProgreso ? 'pendiente_de_llenar' : 'link_pendiente',
                'token_unico' => $evaluado->token_unico ?: EvaluadoOrden::generarToken(),
                'token_expira_at' => EvaluadoOrden::calcularExpiracionToken(),
                'cuestionario_completado' => false,
            ]);

            DB::commit();

            Log::info('Enlace de formulario habilitado', [
                'evaluado_id' => $evaluado->id,
                'evaluado' => $evaluado->nombre . ' ' . $evaluado->apellidos,
                'usuario' => Auth::user()->name,
            ]);

            $diasVigencia = \App\Models\Config::diasVigenciaTokenEnlace();

            return back()->with('success', "Enlace habilitado para {$evaluado->nombre} {$evaluado->apellidos}. Vigencia: {$diasVigencia} días.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error habilitando enlace de formulario', [
                'evaluado_id' => $evaluado->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Error al habilitar el enlace. Intente nuevamente.');
        }
    }

    /**
     * H11/H12 — Invalidar enlace manualmente (marca vencido sin borrar respuestas parciales).
     */
    public function invalidarEnlaceFormulario(EvaluadoOrden $evaluado): \Illuminate\Http\RedirectResponse
    {
        if (Auth::user()->role_as < 2) {
            abort(403, 'No tiene permisos para esta acción.');
        }

        if ($evaluado->cuestionario_completado) {
            return back()->with('warning', 'El formulario ya está completado.');
        }

        DB::beginTransaction();
        try {
            $evaluado->update([
                'estado_formulario' => 'vencido',
                'token_expira_at' => now(),
            ]);

            DB::commit();

            Log::info('Enlace de formulario invalidado manualmente', [
                'evaluado_id' => $evaluado->id,
                'evaluado' => $evaluado->nombre . ' ' . $evaluado->apellidos,
                'usuario' => Auth::user()->name,
            ]);

            return back()->with('success', "Enlace invalidado para {$evaluado->nombre} {$evaluado->apellidos}.");

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error invalidando enlace de formulario', [
                'evaluado_id' => $evaluado->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Error al invalidar el enlace. Intente nuevamente.');
        }
    }

    /**
     * Reclutadores para el combo de filtro del listado (empresa propia o, en REPRO, la empresa filtrada).
     */
    private function reclutadoresParaFiltro(Request $request): \Illuminate\Support\Collection
    {
        if ((int) Auth::user()->role_as === 1) {
            return $this->reclutadoresParaFormulario((int) Auth::user()->empresa_id);
        }

        if ($request->filled('empresa_id')) {
            return $this->reclutadoresParaFormulario((int) $request->empresa_id);
        }

        return User::where('role_as', 1)
            ->where('estado', 1)
            ->whereNotNull('empresa_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * Personal activo de la empresa (gerente + trabajadores) para asignación de procesos.
     */
    private function reclutadoresParaFormulario(?int $empresaId): \Illuminate\Support\Collection
    {
        if (! $empresaId) {
            return collect();
        }

        return User::where('empresa_id', $empresaId)
            ->where('role_as', 1)
            ->where('estado', 1)
            ->orderByDesc('principal')
            ->orderBy('name')
            ->get();
    }

    private function resolverReclutadorId(Request $request, int $empresaId): ?int
    {
        if ($request->filled('reclutador_id')) {
            $reclutadorId = (int) $request->input('reclutador_id');
            $valido = User::where('id', $reclutadorId)
                ->where('empresa_id', $empresaId)
                ->where('role_as', 1)
                ->where('estado', 1)
                ->exists();

            return $valido ? $reclutadorId : null;
        }

        return EmpresaVisibilidadReclutadoresSupport::reclutadorIdPorDefecto(Auth::user());
    }

    private function puedeAsignarReclutadorOrden(): bool
    {
        $user = Auth::user();

        return $user->role_as >= 2 || (int) $user->principal === 1;
    }

    private function puedeMarcarConfidencialidadOrden(?Orden $orden = null): bool
    {
        $user = Auth::user();

        if ($user->role_as >= 2) {
            return true;
        }

        if ((int) $user->role_as !== 1) {
            return false;
        }

        if ((int) $user->principal === 1) {
            return true;
        }

        return $orden === null || (int) $orden->creado_por === (int) $user->id;
    }

    /**
     * Sanitiza HTML proveniente del editor enriquecido (Quill) permitiendo
     * solo etiquetas y atributos seguros para evitar XSS almacenado.
     */
    private function sanitizarHtmlInforme(?string $html): ?string
    {
        return \App\Support\InformePreliminarHtml::sanitizar($html);
    }
}
