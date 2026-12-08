@extends(session('layout', 'layouts.admin'))
@section('content')

<!-- Content wrapper scroll start -->
<div class="content-wrapper-scroll">

    <!-- Main header starts -->
    <div class="main-header d-flex align-items-center justify-content-between position-relative">
        <div class="d-flex align-items-center justify-content-center">
            <div class="page-icon">
                <i class="bi bi-file-earmark-text"></i>
            </div>
            <div class="page-title">
                <h5>Orden: {{ $orden->codigo_orden }}</h5>
            </div>
        </div>
        <div class="d-flex align-items-end d-none d-sm-block">
            <h6 class="float-end text-light" id="reloj"></h6>
        </div>
    </div>
    <!-- Main header ends -->

    <!-- Content wrapper start -->
    <div class="content-wrapper">

        <!-- Messages -->
        @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert" id="alert-programar-cita">
            <i class="bi bi-exclamation-triangle me-2"></i>
            @if(session('programar_evaluado_id'))
                <strong>No se pudo programar la cita:</strong>
            @endif
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @elseif($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert" id="alert-programar-cita">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong>No se pudo programar la cita:</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-circle me-2"></i>{{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        @if($orden->archivada)
        <div class="alert alert-secondary">
            <i class="bi bi-archive me-2"></i>
            Esta orden está <strong>archivada</strong>
            @if($orden->archivada_at)
                desde {{ $orden->archivada_at->format('d/m/Y H:i') }}
            @endif
            @if($orden->archivadaPor)
                por {{ $orden->archivadaPor->name }}
            @endif
        </div>
        @endif

        <div class="row gx-3">
            <!-- Información de la Orden -->
            <div class="col-xl-{{ Auth::user()->role_as == 1 ? '12' : '8' }}">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Detalles de la Orden</div>
                        <div class="card-options">
                            @include('partials._ayuda_contextual')
                            <a href="{{ route(\App\Support\OrdenPortalSupport::ruta(Auth::user(), 'index')) }}" class="btn btn-outline-secondary btn-sm me-1">
                                <i class="bi bi-arrow-left"></i> Volver
                            </a>
                            <a href="{{ route('ordenes.pdf', $orden) }}" class="btn btn-danger btn-sm me-1" target="_blank">
                                <i class="bi bi-file-pdf"></i> Orden de Servicio
                            </a>

                            @if(!in_array($orden->estado, ['entregado', 'cancelado']) && !$orden->archivada && (Auth::user()->role_as >= 2 || (Auth::user()->role_as == 1 && $orden->empresa_id == Auth::user()->empresa_id && $orden->estado === 'orden_recibida')))
                            <a href="{{ route('ordenes.edit', $orden) }}" class="btn btn-warning btn-sm">
                                <i class="bi bi-pencil"></i> Editar
                            </a>
                            @endif

                            @if(Auth::user()->role_as >= 3 && !$orden->archivada)
                            <form action="{{ route('ordenes.archivar', $orden) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Archivar la orden {{ $orden->codigo_orden }}? El expediente se conserva pero dejará de aparecer en los listados.')">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-archive"></i> Archivar
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>
                    <div class="card-body">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Código de Orden</label>
                                <div class="fs-4 text-primary">{{ $orden->codigo_orden }}</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Estado de Orden</label>
                                <div>
                                    <span class="badge fs-6 bg-{{ $orden->estado_color }}">
                                        {{ $orden->estado_human }}
                                    </span>
                                </div>
                                @if($orden->observaciones)
                                <div class="mt-2">
                                    <small class="text-muted"><i class="bi bi-chat-left-text"></i> {{ $orden->observaciones }}</small>
                                </div>
                                @endif
                            </div>
                        </div>

                        <hr>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Empresa</label>
                                <div>{{ $orden->empresa->nombre ?? 'N/A' }}</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Creado por</label>
                                <div>{{ $orden->creador->name ?? 'N/A' }}</div>
                            </div>
                        </div>

                        @if(Auth::user()->role_as == 1 || Auth::user()->role_as >= 2)
                        <div class="row">
                            @if($orden->reclutador)
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Reclutador asignado</label>
                                <div>{{ $orden->reclutador->name }}</div>
                            </div>
                            @endif
                            @if($orden->confidencial)
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Visibilidad</label>
                                <div><span class="badge bg-dark"><i class="bi bi-lock-fill"></i> Proceso confidencial</span></div>
                            </div>
                            @endif
                        </div>
                        @endif

                        @if($orden->sede)
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Sede Responsable</label>
                                <div><i class="bi bi-geo-alt"></i> {{ $orden->sede->nombre }}</div>
                            </div>
                        </div>
                        @endif

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Tipos de Servicio</label>
                                <div>
                                    @php
                                        $tiposUnicos = $orden->evaluados->pluck('tipo_servicio')->unique();
                                    @endphp
                                    @foreach($tiposUnicos as $tipo)
                                        <span class="badge me-1
                                            @if($tipo == 'poligrafo') bg-primary
                                            @elseif($tipo == 'vsa') bg-info
                                            @else bg-warning
                                            @endif">
                                            @if($tipo == 'poligrafo') Polígrafo
                                            @elseif($tipo == 'vsa') VSA (Voice Stress Analysis)
                                            @else Estudio Socioeconómico
                                            @endif
                                        </span>
                                    @endforeach
                                    @if($tiposUnicos->isEmpty())
                                        <span class="text-muted">Sin evaluados asignados</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Tipos de Formulario</label>
                                <div>
                                    @php
                                        $formulariosUnicos = $orden->evaluados->pluck('tipo_formulario')->unique();
                                    @endphp
                                    @foreach($formulariosUnicos as $formulario)
                                        <span class="badge me-1 bg-secondary">
                                            @if($formulario == 'preempleo') Pre-empleo
                                            @elseif($formulario == 'periodica') Periódica
                                            @else Específica
                                            @endif
                                        </span>
                                    @endforeach
                                    @if($formulariosUnicos->isEmpty())
                                        <span class="text-muted">Sin evaluados asignados</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            @if((int) Auth::user()->role_as >= 2)
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Programó</label>
                                <div>
                                    @php
                                        $quienProgramo = $orden->evaluados->whereNotNull('poligrafista_id')->pluck('poligrafista.name')->unique();
                                        $encargadosAsignados = $orden->evaluados->whereNotNull('responsable_id')->pluck('responsable.name')->unique();
                                        $entrevistadoresAsignados = $orden->evaluados->whereNotNull('entrevistador_id')->pluck('entrevistador.name')->unique();
                                    @endphp
                                    @if($quienProgramo->isNotEmpty())
                                        @foreach($quienProgramo as $nombreProgramo)
                                            <span class="badge bg-info me-1">{{ $nombreProgramo }}</span>
                                        @endforeach
                                    @else
                                        <span class="text-muted">Sin asignar</span>
                                    @endif
                                </div>
                                <label class="form-label fw-bold mt-2">Encargado</label>
                                <div>
                                    @if($encargadosAsignados->isNotEmpty())
                                        @foreach($encargadosAsignados as $nombreEncargado)
                                            <span class="badge bg-success me-1">{{ $nombreEncargado }}</span>
                                        @endforeach
                                    @else
                                        <span class="text-muted">Sin asignar</span>
                                    @endif
                                </div>
                                <label class="form-label fw-bold mt-2">Entrevistó</label>
                                <div>
                                    @if($entrevistadoresAsignados->isNotEmpty())
                                        @foreach($entrevistadoresAsignados as $nombreEntrevisto)
                                            <span class="badge bg-warning text-dark me-1">{{ $nombreEntrevisto }}</span>
                                        @endforeach
                                    @else
                                        <span class="text-muted">Sin asignar</span>
                                    @endif
                                </div>
                            </div>
                            @endif
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Prioridad</label>
                                <div>
                                    @if($orden->prioridad)
                                        <span class="badge
                                            @if($orden->prioridad == 'urgente') bg-danger
                                            @elseif($orden->prioridad == 'alta') bg-warning
                                            @elseif($orden->prioridad == 'normal') bg-info
                                            @else bg-secondary
                                            @endif">
                                            {{ ucfirst($orden->prioridad) }}
                                        </span>
                                    @else
                                        <span class="badge bg-secondary">Normal</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Fecha de Solicitud</label>
                                <div>{{ $orden->fecha_solicitud ? \Carbon\Carbon::parse($orden->fecha_solicitud)->format('d/m/Y') : 'N/A' }}</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Fecha de Creación</label>
                                <div>{{ $orden->created_at ? $orden->created_at->format('d/m/Y H:i') : 'N/A' }}</div>
                            </div>
                        </div>

                        @include('partials._requerimientos_empresa_repro', ['requerimientosRepro' => $orden->empresa->requerimientos_repro ?? null])

                        @if($orden->instrucciones_generales)
                        <div class="mb-3">
                            <label class="form-label fw-bold">Instrucciones Generales</label>
                            <div class="bg-light p-3 rounded border-start border-4 border-info">{{ $orden->instrucciones_generales }}</div>
                        </div>
                        @endif

                        @if($orden->observaciones_internas && Auth::user()->role_as >= 2)
                        <div class="mb-3">
                            <label class="form-label fw-bold">Observaciones Internas <small class="text-muted">(solo REPRO)</small></label>
                            <div class="bg-light p-3 rounded border-start border-4 border-warning">{{ $orden->observaciones_internas }}</div>
                        </div>
                        @endif

                        @if($orden->requerimientos_generales)
                        <div class="mb-3">
                            <label class="form-label fw-bold">Requerimientos del Cliente</label>
                            <div class="bg-light p-3 rounded border-start border-4 border-primary">{{ $orden->requerimientos_generales }}</div>
                        </div>
                        @endif

                    </div>
                </div>
            </div>

            @if(Auth::user()->role_as >= 2)
            <!-- Panel de Estado de Orden (solo REPRO) -->
            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Control de Estado de Orden</div>
                    </div>
                    <div class="card-body">

                        @if(Auth::user()->role_as >= 2)
                        <form action="{{ route('ordenes.cambiar-estado', ['orden' => $orden]) }}" method="POST">
                            @csrf
                            @method('PATCH')

                            <div class="mb-3">
                                <label class="form-label">Cambiar Estado de Orden</label>
                                <select class="form-select" name="nuevo_estado" required>
                                    <option value="">Seleccionar nuevo estado de orden...</option>
                                    @foreach($estados as $key => $label)
                                        @if($key !== $orden->estado)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <small class="text-muted mt-1 d-block">
                                    <i class="bi bi-info-circle"></i> El estado de la orden se actualiza automáticamente. Cambio manual solo si es necesario.
                                </small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Observaciones del cambio de estado de orden</label>
                                <textarea class="form-control" name="observaciones" rows="2" placeholder="Motivo del cambio de estado de orden..."></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-arrow-repeat"></i> Cambiar Estado de Orden
                            </button>
                        </form>

                        <!-- Control de visibilidad de resultados para empresa -->
                        <hr>
                        <div class="mb-0">
                            <label class="form-label fw-bold">
                                <i class="bi bi-eye{{ $orden->resultados_visibles_empresa ? '' : '-slash' }}"></i>
                                Resultados para Empresa
                            </label>
                            <div class="d-flex align-items-center justify-content-between">
                                <span class="small {{ $orden->resultadosDisponiblesParaEmpresa() ? 'text-success' : 'text-muted' }}">
                                    @if($orden->resultadosDisponiblesParaEmpresa())
                                        <i class="bi bi-check-circle"></i> Disponibles
                                    @elseif($orden->resultados_visibles_empresa && $orden->estado !== 'entregado')
                                        <i class="bi bi-hourglass-split"></i> Activo (pendiente entrega)
                                    @else
                                        <i class="bi bi-x-circle"></i> Ocultos
                                    @endif
                                </span>
                                @if(Auth::user()->role_as >= 3)
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           id="toggleResultados"
                                           {{ $orden->resultados_visibles_empresa ? 'checked' : '' }}
                                           onchange="confirmarToggleResultados(this)">
                                </div>
                                @endif
                            </div>
                            <small class="text-muted d-block mt-1">
                                @if($orden->resultadosDisponiblesParaEmpresa())
                                    <i class="bi bi-unlock text-success"></i> La empresa puede ver los resultados.
                                @elseif($orden->resultados_visibles_empresa && $orden->estado !== 'entregado')
                                    <i class="bi bi-info-circle text-info"></i> Switch activo. Se mostrarán cuando el estado sea "Entregado".
                                @else
                                    <i class="bi bi-lock text-warning"></i> La empresa NO puede ver los resultados.
                                @endif
                            </small>
                        </div>

                        @if(Auth::user()->role_as >= 3)
                        <form id="form-toggle-resultados" action="{{ route('ordenes.toggle-resultados-visibles', $orden) }}" method="POST" class="d-none">
                            @csrf
                            @method('PATCH')
                        </form>
                        @endif
                        @else
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i>
                            Solo los administradores y polígrafos pueden cambiar el estado de las órdenes.
                        </div>
                        @endif

                    </div>
                </div>

                <!-- Información adicional -->
                <div class="card mt-3">
                    <div class="card-header">
                        <div class="card-title">Información</div>
                    </div>
                    <div class="card-body">
                        <small class="text-muted">
                            <strong>Creado:</strong> {{ $orden->created_at->format('d/m/Y H:i') }}<br>
                            <strong>Actualizado:</strong> {{ $orden->updated_at->format('d/m/Y H:i') }}
                        </small>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <!-- Evaluados -->
        @if($orden->evaluados->count() > 0)
        <div class="row gx-3 mt-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="card-title mb-0">Evaluados Asignados ({{ $orden->evaluados->count() }})</div>
                        <div>
                            <button class="btn btn-outline-secondary btn-sm" onclick="toggleAllAccordions(true)">
                                <i class="bi bi-arrows-expand"></i> Expandir todos
                            </button>
                            <button class="btn btn-outline-secondary btn-sm" onclick="toggleAllAccordions(false)">
                                <i class="bi bi-arrows-collapse"></i> Colapsar todos
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="accordion" id="accordionEvaluados">
                            @php $dpisMultiServicio = $orden->evaluados->groupBy('dpi')->filter(fn($g) => $g->count() > 1)->keys(); @endphp
                            @php $diasVigenciaEnlace = \App\Models\Config::diasVigenciaTokenEnlace(); @endphp
                            @foreach($orden->evaluados as $index => $evaluado)
                            @php $cuestionario = $evaluado->cuestionario; @endphp
                            @php $bgAlt = $index % 2 !== 0 ? 'background-color: #f4f5f7;' : ''; @endphp
                            <div class="accordion-item" id="evaluado-{{ $evaluado->id }}" style="{{ $bgAlt }}">
                                <h2 class="accordion-header" id="heading-evaluado-{{ $evaluado->id }}">
                                    <button class="accordion-button collapsed" type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#collapse-evaluado-{{ $evaluado->id }}"
                                            aria-expanded="false"
                                            aria-controls="collapse-evaluado-{{ $evaluado->id }}"
                                            style="{{ $bgAlt }}">
                                        <div class="d-flex align-items-center justify-content-between flex-grow-1 me-3 flex-wrap gap-2">
                                            <div>
                                                <strong>{{ $evaluado->nombre }} {{ $evaluado->apellidos }}</strong>
                                                <span class="text-muted ms-2">DPI: <code>{{ $evaluado->dpi }}</code></span>
                                                @if($dpisMultiServicio->contains($evaluado->dpi))
                                                    <span class="badge bg-info ms-1" title="Este evaluado tiene múltiples servicios en esta orden"><i class="bi bi-layers"></i> Multi-servicio</span>
                                                @endif
                                            </div>
                                            <div class="d-flex gap-2 align-items-center">
                                                <span class="badge
                                                    @if($evaluado->tipo_servicio == 'poligrafo') bg-primary
                                                    @elseif($evaluado->tipo_servicio == 'vsa') bg-info
                                                    @else bg-warning
                                                    @endif">
                                                    @if($evaluado->tipo_servicio == 'poligrafo') Polígrafo
                                                    @elseif($evaluado->tipo_servicio == 'vsa') VSA
                                                    @else Socioeconómico
                                                    @endif
                                                </span>
                                                <span class="badge bg-{{ $evaluado->estado_evaluacion_color }}" title="Estado de Evaluación">
                                                    <i class="bi bi-clipboard-check"></i> {{ $evaluado->estado_evaluacion_texto }}
                                                </span>
                                                <span class="badge bg-{{ $evaluado->estado_formulario_color }}" title="Estado de Formulario">
                                                    <i class="bi bi-file-text"></i> {{ \App\Models\EvaluadoOrden::estadosFormularioDisponibles()[$evaluado->estado_formulario] ?? ucfirst($evaluado->estado_formulario) }}
                                                </span>
                                                @if($evaluado->modalidad)
                                                    <span class="badge bg-{{ $evaluado->modalidad === 'virtual' ? 'purple' : 'secondary' }}" title="Modalidad">
                                                        <i class="bi bi-{{ $evaluado->modalidad === 'virtual' ? 'camera-video' : 'building' }}"></i> {{ ucfirst($evaluado->modalidad) }}
                                                    </span>
                                                @else
                                                    <span class="badge bg-light text-muted border" title="Modalidad sin definir">
                                                        <i class="bi bi-question-circle"></i> Sin modalidad
                                                    </span>
                                                @endif
                                                @if($evaluado->documentos->count() > 0)
                                                    <span class="badge bg-secondary" title="Documentos"><i class="bi bi-folder2-open"></i> {{ $evaluado->documentos->count() }}</span>
                                                @endif
                                                @if($evaluado->resultado)
                                                    <span class="badge bg-{{ $evaluado->resultado_color }}">{{ $evaluado->resultado_texto }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </button>
                                </h2>
                                <div id="collapse-evaluado-{{ $evaluado->id }}"
                                     class="accordion-collapse collapse"
                                     aria-labelledby="heading-evaluado-{{ $evaluado->id }}"
                                     data-bs-parent="#accordionEvaluados">
                                    <div class="accordion-body">

                                        {{-- Información general del evaluado --}}
                                        <div class="row mb-3">
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Formulario</small>
                                                <span class="badge bg-secondary">
                                                    @if($evaluado->tipo_formulario == 'preempleo') Pre-empleo
                                                    @elseif($evaluado->tipo_formulario == 'periodica') Periódica
                                                    @else Específica
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Puesto a Evaluar</small>
                                                <span>{{ $evaluado->puesto_evaluar ?: '—' }}</span>
                                            </div>
                                            @if(in_array($evaluado->tipo_formulario, ['periodica', 'especifica'], true) && Auth::user()->role_as >= 2)
                                            <div class="col-12 mt-2">
                                                <small class="text-muted d-block">Motivo / hecho de la evaluación (REPRO)</small>
                                                <form method="POST" action="{{ route('evaluados.actualizar-motivo-hecho', $evaluado) }}" class="mt-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <textarea name="motivo_hecho_evaluacion" class="form-control form-control-sm" rows="6" maxlength="{{ \App\Models\EvaluadoOrden::MOTIVO_HECHO_MAX }}" required placeholder="Ej: ascenso a supervisor / hecho a investigar…">{{ old('motivo_hecho_evaluacion', $evaluado->motivo_hecho_evaluacion) }}</textarea>
                                                    <small class="text-muted">Cabe un relato de unas dos páginas ({{ number_format(\App\Models\EvaluadoOrden::MOTIVO_HECHO_MAX, 0, ',', '.') }} caracteres). Ese texto va a la casilla laboral del informe.</small>
                                                    <button type="submit" class="btn btn-sm btn-outline-primary mt-1">
                                                        <i class="bi bi-save"></i> Guardar motivo/hecho
                                                    </button>
                                                </form>
                                            </div>
                                            @elseif($evaluado->motivo_hecho_evaluacion)
                                            <div class="col-12 mt-2">
                                                <small class="text-muted d-block">Motivo / hecho</small>
                                                <span>{{ $evaluado->motivo_hecho_evaluacion }}</span>
                                            </div>
                                            @endif
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Sede REPRO</small>
                                                <span>{{ $evaluado->sede?->nombre ?: '—' }}</span>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Sede/Región Empresa</small>
                                                <span>{{ $evaluado->sede_region_empresa ?: '—' }}</span>
                                            </div>
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Programación</small>
                                                @if($evaluado->fecha_programada)
                                                    <i class="bi bi-calendar"></i> {{ \Carbon\Carbon::parse($evaluado->fecha_programada)->format('d/m/Y') }}
                                                    <br><small class="text-muted">
                                                        <i class="bi bi-clock"></i>
                                                        {{ \Carbon\Carbon::parse($evaluado->fecha_programada)->format('h:i A') }}
                                                        @if($evaluado->fecha_hora_fin)
                                                            - {{ \Carbon\Carbon::parse($evaluado->fecha_hora_fin)->format('h:i A') }}
                                                        @endif
                                                    </small>
                                                    @if($evaluado->sede)
                                                        <br><small class="text-muted"><i class="bi bi-geo-alt"></i> {{ $evaluado->sede->nombre }}</small>
                                                    @endif
                                                @else
                                                    <span class="text-muted">Sin programar</span>
                                                @endif
                                                {{-- Modalidad siempre visible, independiente de si hay cita --}}
                                                <br><small>
                                                    @if($evaluado->modalidad)
                                                        <span class="badge bg-{{ $evaluado->modalidad === 'virtual' ? 'purple' : 'secondary' }}">
                                                            <i class="bi bi-{{ $evaluado->modalidad === 'virtual' ? 'camera-video' : 'building' }}"></i> {{ ucfirst($evaluado->modalidad) }}
                                                        </span>
                                                    @else
                                                        <span class="badge bg-light text-muted border"><i class="bi bi-question-circle"></i> Sin modalidad</span>
                                                    @endif
                                                </small>
                                                @if((int) Auth::user()->role_as >= 2)
                                                    <br><small class="text-muted d-block mt-1">
                                                        <i class="bi bi-person"></i> <strong>Programó:</strong> {{ $evaluado->poligrafista->name ?? '—' }}
                                                    </small>
                                                    <small class="d-block">
                                                        <i class="bi bi-person-check"></i> <strong>Encargado:</strong> {{ $evaluado->responsable->name ?? 'Sin asignar' }}
                                                    </small>
                                                    <small class="d-block">
                                                        <i class="bi bi-chat-left-text"></i> <strong>Entrevistó:</strong> {{ $evaluado->entrevistador->name ?? 'Sin asignar' }}
                                                    </small>
                                                    <small class="d-block">
                                                        <i class="bi bi-file-earmark-text"></i> <strong>Informe final:</strong> {{ $evaluado->informeFinalResponsable->name ?? 'Sin asignar' }}
                                                        @if($evaluado->nombreInformeFinalSubidoPor())
                                                            <span class="text-muted"> · Subió PDF: {{ $evaluado->nombreInformeFinalSubidoPor() }}
                                                                @if($evaluado->resultado_final_at)
                                                                    ({{ $evaluado->resultado_final_at->format('d/m/Y H:i') }})
                                                                @endif
                                                            </span>
                                                        @endif
                                                    </small>
                                                    <form action="{{ route('evaluados.autoasignar-encargado', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-primary btn-sm mt-1" title="Asignarte como encargado sin cambiar quién programó">
                                                            <i class="bi bi-person-plus"></i> Autoasignarme
                                                        </button>
                                                    </form>
                                                    @if((int) $evaluado->responsable_id === (int) Auth::id())
                                                    <form action="{{ route('evaluados.desasignar-encargado', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-primary btn-sm mt-1" title="Quitarte como encargado sin cambiar los otros roles">
                                                            <i class="bi bi-person-dash"></i> Quitarme de encargado
                                                        </button>
                                                    </form>
                                                    @endif
                                                    <form action="{{ route('evaluados.autoasignar-entrevistador', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-warning btn-sm mt-1" title="Asignarte como entrevistador sin cambiar Programó ni Encargado">
                                                            <i class="bi bi-person-plus"></i> Autoasignarme entrevista
                                                        </button>
                                                    </form>
                                                    @if((int) $evaluado->entrevistador_id === (int) Auth::id())
                                                    <form action="{{ route('evaluados.desasignar-entrevistador', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-warning btn-sm mt-1" title="Quitarte como entrevistador sin cambiar los otros roles">
                                                            <i class="bi bi-person-dash"></i> Quitarme de entrevista
                                                        </button>
                                                    </form>
                                                    @endif
                                                    <form action="{{ route('evaluados.autoasignar-informe-final', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm mt-1" title="Asignarte como responsable del informe final sin cambiar los otros roles">
                                                            <i class="bi bi-person-plus"></i> Autoasignarme informe final
                                                        </button>
                                                    </form>
                                                    @if((int) $evaluado->informe_final_responsable_id === (int) Auth::id())
                                                    <form action="{{ route('evaluados.desasignar-informe-final', $evaluado) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm mt-1" title="Quitarte como responsable del informe final">
                                                            <i class="bi bi-person-dash"></i> Quitarme del informe
                                                        </button>
                                                    </form>
                                                    @endif
                                                @endif
                                                @if(filled($evaluado->motivo_reprogramacion))
                                                    <br><small class="text-info d-block mt-1">
                                                        <i class="bi bi-chat-left-quote"></i>
                                                        <strong>Motivo reprogramación:</strong> {{ $evaluado->motivo_reprogramacion }}
                                                    </small>
                                                @endif
                                                @if(Auth::user()->role_as >= 2)
                                                    <br>
                                                    @if($evaluado->fecha_programada)
                                                        <a href="{{ route('calendario.dia', ['fecha' => \Carbon\Carbon::parse($evaluado->fecha_programada)->format('Y-m-d')]) }}"
                                                           class="btn btn-outline-info btn-sm mt-1" title="Ver en calendario">
                                                            <i class="bi bi-calendar3"></i> Ver en calendario
                                                        </a>
                                                    @endif
                                                    <button type="button" class="btn btn-outline-success btn-sm mt-1"
                                                            data-bs-toggle="modal" data-bs-target="#modalProgramarEv{{ $evaluado->id }}"
                                                            title="{{ $evaluado->fecha_programada ? 'Reprogramar cita' : 'Programar cita' }}">
                                                        <i class="bi bi-calendar-plus"></i> {{ $evaluado->fecha_programada ? 'Reprogramar' : 'Programar cita' }}
                                                    </button>
                                                @endif
                                            </div>
                                            <div class="col-md-4">
                                                <small class="text-muted d-block">Contacto</small>
                                                @if($evaluado->email)
                                                    <i class="bi bi-envelope"></i> {{ $evaluado->email }}<br>
                                                @endif
                                                @if($evaluado->telefono)
                                                    @include('shared.partials._telefono_whatsapp', ['numero' => $evaluado->telefono, 'etiqueta' => 'WhatsApp'])<br>
                                                @endif
                                                @if($evaluado->telefono_alternativo)
                                                    @include('shared.partials._telefono_whatsapp', ['numero' => $evaluado->telefono_alternativo, 'etiqueta' => 'Alternativo'])<br>
                                                @endif
                                                @if($evaluado->direccion)
                                                    <i class="bi bi-geo-alt"></i> {{ $evaluado->direccion }}<br>
                                                @endif
                                                @if(!$evaluado->email && !$evaluado->telefono && !$evaluado->telefono_alternativo && !$evaluado->direccion)
                                                    <span class="text-muted">Sin contacto</span>
                                                @endif
                                            </div>
                                        </div>

                                        @include('partials._observaciones_evaluado', ['evaluado' => $evaluado])

                                        @if(Auth::user()->role_as >= 2)
                                        <div class="row mb-3">
                                            <div class="col-12">
                                                <details class="text-sm">
                                                    <summary class="text-muted small" style="cursor:pointer;">
                                                        <i class="bi bi-plus-lg"></i>
                                                        Agregar observación (visible para la empresa)
                                                    </summary>
                                                    <form action="{{ route('evaluados.actualizar-observacion', $evaluado) }}" method="POST" class="mt-2">
                                                        @csrf @method('PATCH')
                                                        <textarea class="form-control form-control-sm" name="observaciones" rows="3"
                                                                  placeholder="Nuevo comentario. No reemplaza los anteriores."
                                                                  maxlength="2000"></textarea>
                                                        <p class="text-muted small mb-1 mt-1">Queda con fecha y hora, aparte de los comentarios ya guardados.</p>
                                                        <button type="submit" class="btn btn-sm btn-success">
                                                            <i class="bi bi-check-lg"></i> Agregar
                                                        </button>
                                                    </form>
                                                </details>
                                            </div>
                                        </div>
                                        @endif

                                        {{-- Estados del evaluado --}}
                                        @php
                                            $nombresEval = \App\Models\EvaluadoOrden::estadosEvaluacionDisponibles();
                                            $nombresForm = \App\Models\EvaluadoOrden::estadosFormularioDisponibles();
                                            $nombresProg = \App\Models\EvaluadoOrden::estadosProgramacionDisponibles();
                                            $transicionesEval = Auth::user()->role_as >= 2
                                                ? (\App\Models\EvaluadoOrden::transicionesEvaluacion()[$evaluado->estado_evaluacion] ?? [])
                                                : [];
                                            $transicionesEvalFiltradas = array_values(array_filter($transicionesEval, function ($estado) use ($evaluado) {
                                                if ($estado === 'en_proceso') {
                                                    return $evaluado->estado_formulario === 'formulario_completado_y_recibido'
                                                        && in_array($evaluado->estado_programacion, ['programado', 'proceso_realizado'], true);
                                                }

                                                return true;
                                            }));
                                            $transicionesForm = Auth::user()->role_as >= 2
                                                ? $evaluado->transicionesFormularioDisponibles()
                                                : [];
                                            $esSaltoSocioJotform = Auth::user()->role_as >= 2
                                                && $evaluado->puedeMarcarFormularioCompletadoManualSocio()
                                                && ! in_array(
                                                    'formulario_completado_y_recibido',
                                                    \App\Models\EvaluadoOrden::transicionesFormulario()[$evaluado->estado_formulario] ?? [],
                                                    true
                                                );
                                            $transicionesProg = Auth::user()->role_as >= 2
                                                ? (\App\Models\EvaluadoOrden::transicionesProgramacion()[$evaluado->estado_programacion] ?? [])
                                                : [];
                                        @endphp
                                        <div class="row mb-3 g-2">
                                            {{-- Estado de Evaluación --}}
                                            <div class="col-md-4">
                                                <small class="text-muted d-block mb-1"><i class="bi bi-clipboard2-check"></i> Estado de Evaluación</small>
                                                <span class="badge bg-{{ $evaluado->estado_evaluacion_color }}">{{ $evaluado->estado_evaluacion_texto }}</span>
                                                @if(Auth::user()->role_as >= 2 && count($transicionesEvalFiltradas) > 0)
                                                <form action="{{ route('evaluados.cambiar-estado', $evaluado->id) }}" method="POST" class="mt-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="tipo_estado" value="evaluacion">
                                                    <div class="d-flex gap-1 align-items-center">
                                                        <select name="nuevo_estado" class="form-select form-select-sm" style="max-width: 180px;" required>
                                                            <option value="">Cambiar a...</option>
                                                            @foreach($transicionesEvalFiltradas as $estado)
                                                                <option value="{{ $estado }}">{{ $nombresEval[$estado] ?? ucfirst($estado) }}</option>
                                                            @endforeach
                                                        </select>
                                                        <button type="submit" class="btn btn-outline-primary btn-sm" title="Cambiar estado evaluación">
                                                            <i class="bi bi-arrow-right-circle"></i>
                                                        </button>
                                                    </div>
                                                    <details class="mt-1">
                                                        <summary class="text-muted" style="font-size:0.75rem;cursor:pointer;">+ Motivo / observación (opcional)</summary>
                                                        <textarea name="observacion" class="form-control form-control-sm mt-1" rows="2" maxlength="1000" placeholder="Ej: Candidato reagendó por viaje..."></textarea>
                                                    </details>
                                                </form>
                                                @elseif(Auth::user()->role_as >= 2 && in_array('en_proceso', $transicionesEval, true))
                                                <small class="text-warning d-block mt-1">
                                                    Para pasar a «En proceso»: formulario «Completado y recibido» + cita programada.
                                                </small>
                                                @endif
                                            </div>

                                            {{-- Estado de Formulario --}}
                                            <div class="col-md-4">
                                                <small class="text-muted d-block mb-1"><i class="bi bi-file-earmark-text"></i> Estado de Formulario</small>
                                                <span class="badge bg-{{ $evaluado->estado_formulario_color }}">{{ $nombresForm[$evaluado->estado_formulario] ?? ucfirst($evaluado->estado_formulario) }}</span>
                                                @if($evaluado->completado_at)
                                                    <small class="text-muted ms-1 d-block">{{ \Carbon\Carbon::parse($evaluado->completado_at)->format('d/m/Y H:i') }}</small>
                                                @elseif($evaluado->token_expira_at)
                                                    @php
                                                        $expiraEnlace = \Carbon\Carbon::parse($evaluado->token_expira_at);
                                                        $diasRestantesEnlace = (int) now()->diffInDays($expiraEnlace, false);
                                                        $claseExpiraEnlace = $expiraEnlace->isPast()
                                                            ? 'text-danger'
                                                            : ($diasRestantesEnlace <= 7 ? 'text-warning' : 'text-muted');
                                                    @endphp
                                                    <small class="{{ $claseExpiraEnlace }} ms-1 d-block">
                                                        @if($expiraEnlace->isPast())
                                                            <i class="bi bi-exclamation-triangle"></i>
                                                            Enlace venció: {{ $expiraEnlace->format('d/m/Y H:i') }}
                                                        @else
                                                            Vence: {{ $expiraEnlace->format('d/m/Y') }}
                                                            @if($diasRestantesEnlace <= 7)
                                                                ({{ $diasRestantesEnlace }} {{ $diasRestantesEnlace === 1 ? 'día' : 'días' }} restantes)
                                                            @endif
                                                        @endif
                                                    </small>
                                                @endif
                                                @if(Auth::user()->role_as >= 2 && count($transicionesForm) > 0)
                                                <form action="{{ route('evaluados.cambiar-estado', $evaluado->id) }}" method="POST" class="mt-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="tipo_estado" value="formulario">
                                                    <div class="d-flex gap-1 align-items-center">
                                                        <select name="nuevo_estado" class="form-select form-select-sm" style="max-width: 180px;" required>
                                                            <option value="">Cambiar a...</option>
                                                            @foreach($transicionesForm as $estado)
                                                                <option value="{{ $estado }}">
                                                                    {{ $nombresForm[$estado] ?? ucfirst($estado) }}
                                                                    @if($estado === 'formulario_completado_y_recibido' && $esSaltoSocioJotform)
                                                                        (manual / Jotform)
                                                                    @endif
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                        <button type="submit" class="btn btn-outline-primary btn-sm" title="Cambiar estado formulario">
                                                            <i class="bi bi-arrow-right-circle"></i>
                                                        </button>
                                                    </div>
                                                    @if($esSaltoSocioJotform)
                                                        <small class="text-muted d-block mt-1">Socioeconómico: puede marcar Completado sin llenar el formulario REPRO (workaround Jotform).</small>
                                                    @endif
                                                    <details class="mt-1">
                                                        <summary class="text-muted" style="font-size:0.75rem;cursor:pointer;">+ Motivo / observación (opcional)</summary>
                                                        <textarea name="observacion" class="form-control form-control-sm mt-1" rows="2" maxlength="1000" placeholder="Ej: Candidato confirmó recepción del formulario..."></textarea>
                                                    </details>
                                                </form>
                                                @endif
                                            </div>

                                            {{-- Estado de Programación --}}
                                            <div class="col-md-4">
                                                <small class="text-muted d-block mb-1"><i class="bi bi-calendar-check"></i> Estado de Programación</small>
                                                @php $estadoProg = $nombresProg[$evaluado->estado_programacion] ?? ucfirst($evaluado->estado_programacion ?? '—'); @endphp
                                                @php
                                                    $colorProg = match($evaluado->estado_programacion ?? '') {
                                                        'programado'        => 'success',
                                                        'proceso_realizado' => 'primary',
                                                        'reprogramado'      => 'warning',
                                                        'inasistencia'      => 'danger',
                                                        'desistio'          => 'dark',
                                                        'cancelado'         => 'danger',
                                                        'contactando'       => 'info',
                                                        'contactado'        => 'secondary',
                                                        default             => 'secondary',
                                                    };
                                                @endphp
                                                <span class="badge bg-{{ $colorProg }}">{{ $estadoProg }}</span>
                                                @if(Auth::user()->role_as >= 2 && count($transicionesProg) > 0)
                                                <form action="{{ route('evaluados.cambiar-estado', $evaluado->id) }}" method="POST" class="mt-1">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="tipo_estado" value="programacion">
                                                    <div class="d-flex gap-1 align-items-center">
                                                        <select name="nuevo_estado" class="form-select form-select-sm" style="max-width: 180px;" required>
                                                            <option value="">Cambiar a...</option>
                                                            @foreach($transicionesProg as $estado)
                                                                <option value="{{ $estado }}">{{ $nombresProg[$estado] ?? ucfirst($estado) }}</option>
                                                            @endforeach
                                                        </select>
                                                        <button type="submit" class="btn btn-outline-primary btn-sm" title="Cambiar estado programación">
                                                            <i class="bi bi-arrow-right-circle"></i>
                                                        </button>
                                                    </div>
                                                    <details class="mt-1">
                                                        <summary class="text-muted" style="font-size:0.75rem;cursor:pointer;">+ Motivo / observación (opcional)</summary>
                                                        <textarea name="observacion" class="form-control form-control-sm mt-1" rows="2" maxlength="1000" placeholder="Ej: Inasistencia sin previo aviso..."></textarea>
                                                    </details>
                                                </form>
                                                @endif
                                            </div>
                                        </div>

                                        {{-- Historial de cambios de estado --}}
                                        @php
                                            $mostrarHistorialEvaluado = Auth::user()->role_as >= 2
                                                || (($historialVisibleEmpresa ?? false) && Auth::user()->role_as == 1);
                                        @endphp
                                        @if($mostrarHistorialEvaluado)
                                            @include('partials._historial_estados_evaluado', [
                                                'evaluado' => $evaluado,
                                                'paraEmpresa' => Auth::user()->role_as == 1,
                                            ])
                                        @endif

                                        {{-- Acciones del evaluado --}}
                                        <div class="mb-3">
                                            <div class="btn-group" role="group">
                                                @if($cuestionario)
                                                    @if(Auth::user()->role_as >= 2)
                                                        <a href="{{ route('admin.cuestionarios.show', $cuestionario->id) }}"
                                                           class="btn btn-outline-info btn-sm" title="Ver Cuestionario">
                                                            <i class="bi bi-eye"></i> Ver Cuestionario
                                                        </a>
                                                        <a href="{{ route('admin.cuestionarios.pdf', $cuestionario->id) }}"
                                                           class="btn btn-outline-danger btn-sm" title="PDF cuestionario" target="_blank">
                                                            <i class="bi bi-file-pdf"></i> PDF
                                                        </a>
                                                        <a href="{{ route('admin.cuestionarios.pdf-autorizacion', $cuestionario->id) }}"
                                                           class="btn btn-outline-secondary btn-sm" title="PDF autorización" target="_blank">
                                                            <i class="bi bi-file-earmark-check"></i> Auth
                                                        </a>
                                                        <a href="{{ route('admin.cuestionarios.edit', $cuestionario->id) }}"
                                                           class="btn btn-outline-warning btn-sm" title="Editar Cuestionario">
                                                            <i class="bi bi-pencil"></i> Editar
                                                        </a>
                                                    @endif
                                                @else
                                                    <span class="btn btn-outline-secondary btn-sm disabled">Sin cuestionario</span>
                                                @endif

                                                @if(!$evaluado->cuestionario_completado)
                                                    <a href="{{ route('cuestionario.mostrar', $evaluado->token_unico) }}"
                                                       class="btn btn-outline-primary btn-sm" title="Enlace del Evaluado" target="_blank">
                                                        <i class="bi bi-link-45deg"></i> Enlace
                                                    </a>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm"
                                                            onclick="copiarEnlaceEvaluado('{{ route('cuestionario.mostrar', $evaluado->token_unico) }}')"
                                                            title="Copiar enlace al portapapeles">
                                                        <i class="bi bi-clipboard"></i>
                                                    </button>

                                                    @if($evaluado->email)
                                                    <form action="{{ route('evaluados.reenviar-correo', $evaluado->id) }}"
                                                          method="POST" class="d-inline"
                                                          onsubmit="return confirm('¿Enviar correo a {{ $evaluado->email }}?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-success btn-sm"
                                                                title="Reenviar correo a {{ $evaluado->email }}">
                                                            <i class="bi bi-envelope"></i> Correo
                                                        </button>
                                                    </form>
                                                    @endif
                                                    <div class="mt-2">
                                                        @include('shared.partials.aviso-formulario-solo-candidato')
                                                    </div>
                                                @endif

                                                @if($evaluado->cuestionario_completado && Auth::user()->role_as >= 2)
                                                <form action="{{ route('evaluados.rehabilitar-cuestionario', $evaluado->id) }}"
                                                      method="POST" class="d-inline"
                                                      onsubmit="return confirm('¿Rehabilitar el cuestionario de {{ $evaluado->nombre }}? Esto permitirá que vuelva a llenarlo con un nuevo enlace (se borrarán las respuestas actuales).');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline-warning btn-sm" title="Rehabilitar cuestionario (desde cero)">
                                                        <i class="bi bi-arrow-counterclockwise"></i> Rehabilitar
                                                    </button>
                                                </form>
                                                @endif

                @if(Auth::user()->role_as >= 2)
                    @if($evaluado->estado_formulario === 'vencido' || ! $evaluado->enlaceCuestionarioVigente())
                    <form action="{{ route('evaluados.habilitar-enlace-formulario', $evaluado->id) }}"
                          method="POST" class="d-inline"
                          onsubmit="return confirm('¿Habilitar el enlace de {{ $evaluado->nombre }}? Se extiende la vigencia {{ $diasVigenciaEnlace }} días{{ $evaluado->cuestionario_completado ? ' (el cuestionario ya está marcado como completado)' : ' y conserva el progreso parcial' }}.');">
                        @csrf
                        <button type="submit" class="btn btn-outline-success btn-sm" title="Habilitar enlace ({{ $diasVigenciaEnlace }} días)">
                            <i class="bi bi-unlock"></i> Habilitar enlace
                        </button>
                    </form>
                    @elseif($evaluado->enlaceCuestionarioVigente())
                    <form action="{{ route('evaluados.invalidar-enlace-formulario', $evaluado->id) }}"
                          method="POST" class="d-inline"
                          onsubmit="return confirm('¿Invalidar el enlace de {{ $evaluado->nombre }}? El candidato no podrá continuar hasta que lo habiliten de nuevo.');">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Invalidar enlace (vencido manual)">
                            <i class="bi bi-lock"></i> Invalidar enlace
                        </button>
                    </form>
                    @endif

                    @if($cuestionario && ! $evaluado->cuestionario_completado && $evaluado->enlaceCuestionarioVigente())
                                                    <form action="{{ route('evaluados.deshabilitar-cuestionario', $evaluado->id) }}"
                                                          method="POST" class="d-inline"
                                                          onsubmit="return confirm('¿Marcar como completado sin acceso del candidato? Bloqueará el enlace y marcará el cuestionario como recibido.');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="Marcar completado sin acceso del candidato">
                                                            <i class="bi bi-check2-square"></i> Marcar recibido
                                                        </button>
                                                    </form>
                                                    @endif
                                                @endif
                                            </div>
                                        </div>

                                        <hr>

                                        {{-- Documentos del evaluado --}}
                                        @if(Auth::user()->role_as == 1)
                                        @include('empresa.ordenes._documentos_evaluado', ['evaluado' => $evaluado])
                                        @else
                                        @include('admin.ordenes._documentos_evaluado', ['evaluado' => $evaluado])
                                        @endif

                                        <hr>

                                        @if(Auth::user()->role_as >= 2)
                                        <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
                                            <a href="{{ route('ordenes.informe-word', [$orden, $evaluado]) }}?v={{ now()->timestamp }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-file-earmark-word"></i> Descargar informe Word (.docx)
                                            </a>
                                            @include('admin.ordenes._firma_poligrafista', ['evaluado' => $evaluado])
                                        </div>
                                        @endif

                                        {{-- Archivos de Resultado --}}
                                        @if(Auth::user()->role_as >= 2)
                                        <div class="mt-3">
                                            <h6 class="mb-3">
                                                <i class="bi bi-file-earmark-check"></i> Archivos de Resultado
                                                @if($evaluado->resultado)
                                                    — <span class="badge bg-{{ $evaluado->resultado_color }}">{{ $evaluado->resultado_texto }}</span>
                                                @endif
                                            </h6>

                                            <div class="row">
                                                {{-- Resultado Preliminar --}}
                                                <div class="col-md-6">
                                                    <div class="card border-info mb-2">
                                                        <div class="card-body py-2 px-3">
                                                            <h6 class="card-subtitle mb-2 text-info"><i class="bi bi-file-earmark-arrow-up"></i> Resultado Preliminar</h6>
                                                            @if($evaluado->tieneResultadoPreliminar())
                                                                <div class="d-flex align-items-center justify-content-between">
                                                                    <div>
                                                                        <i class="bi bi-check-circle text-success"></i> Subido
                                                                        @if($evaluado->resultado_preliminar_at)
                                                                            <small class="text-muted">{{ $evaluado->resultado_preliminar_at->format('d/m/Y H:i') }}</small>
                                                                        @endif
                                                                    </div>
                                                                    <div>
                                                                        <a href="{{ route('evaluados.descargar-resultado-archivo', [$evaluado->id, 'preliminar']) }}"
                                                                           class="btn btn-sm btn-outline-info" title="Descargar">
                                                                            <i class="bi bi-download"></i>
                                                                        </a>
                                                                        @if(Auth::user()->hasPermission('resultados.eliminar'))
                                                                        <form action="{{ route('evaluados.eliminar-resultado-archivo', [$evaluado->id, 'preliminar']) }}"
                                                                              method="POST" class="d-inline"
                                                                              onsubmit="return confirm('¿Eliminar resultado preliminar?')">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button class="btn btn-sm btn-outline-danger" title="Eliminar">
                                                                                <i class="bi bi-trash"></i>
                                                                            </button>
                                                                        </form>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                            @else
                                                                <form action="{{ route('evaluados.subir-resultado-archivo', $evaluado->id) }}"
                                                                      method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                                                                    @csrf
                                                                    <input type="hidden" name="tipo_resultado" value="preliminar">
                                                                    <input type="file" name="archivo" class="form-control form-control-sm" accept=".pdf,.doc,.docx" capture="environment" required>
                                                                    <button type="submit" class="btn btn-sm btn-info text-white">
                                                                        <i class="bi bi-upload"></i>
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- Resultado Final --}}
                                                <div class="col-md-6" id="resultado-final-{{ $evaluado->id }}">
                                                    <div class="card border-success mb-2">
                                                        <div class="card-body py-2 px-3">
                                                            <h6 class="card-subtitle mb-2 text-success"><i class="bi bi-file-earmark-check"></i> Resultado Final <span class="text-muted fw-normal small">· solo PDF</span></h6>
                                                            @if($evaluado->tieneResultadoFinal())
                                                                <div class="d-flex align-items-center justify-content-between">
                                                                    <div>
                                                                        <i class="bi bi-check-circle text-success"></i> Subido
                                                                        @if($evaluado->resultado_final_at)
                                                                            <small class="text-muted">{{ $evaluado->resultado_final_at->format('d/m/Y H:i') }}</small>
                                                                        @endif
                                                                    </div>
                                                                    <div>
                                                                        @php
                                                                            $extFinal = strtolower(pathinfo((string) $evaluado->archivo_resultado_final, PATHINFO_EXTENSION));
                                                                            $tipoVistaFinal = match ($extFinal) {
                                                                                'pdf' => 'pdf',
                                                                                'docx' => 'docx',
                                                                                default => 'doc',
                                                                            };
                                                                        @endphp
                                                                        <button type="button"
                                                                                class="btn btn-sm btn-outline-secondary btn-preview-doc"
                                                                                data-bs-toggle="modal"
                                                                                data-bs-target="#modalPreviewDoc"
                                                                                data-url="{{ route('evaluados.preview-resultado-archivo', [$evaluado->id, 'final']) }}"
                                                                                data-descarga="{{ route('evaluados.descargar-resultado-archivo', [$evaluado->id, 'final']) }}"
                                                                                data-tipo="{{ $tipoVistaFinal }}"
                                                                                data-nombre="Informe final de {{ $evaluado->nombre }}"
                                                                                title="Vista previa">
                                                                            <i class="bi bi-eye"></i>
                                                                        </button>
                                                                        <a href="{{ route('evaluados.descargar-resultado-archivo', [$evaluado->id, 'final']) }}"
                                                                           class="btn btn-sm btn-outline-success" title="Descargar">
                                                                            <i class="bi bi-download"></i>
                                                                        </a>
                                                                        @if(Auth::user()->hasPermission('resultados.eliminar') && (Auth::user()->role_as >= 3 || $orden->estado !== 'entregado'))
                                                                        <form action="{{ route('evaluados.eliminar-resultado-archivo', [$evaluado->id, 'final']) }}"
                                                                              method="POST" class="d-inline"
                                                                              onsubmit="return confirm('¿Eliminar informe final? Esto permite reemplazarlo.')">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button class="btn btn-sm btn-outline-danger" title="{{ $orden->estado === 'entregado' ? 'Eliminar (solo admin: orden entregada)' : 'Eliminar informe final' }}">
                                                                                <i class="bi bi-trash"></i>
                                                                            </button>
                                                                        </form>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                                @if($orden->estado !== 'entregado' || Auth::user()->hasPermission('resultados.reemplazar'))
                                                                <form action="{{ route('evaluados.subir-resultado-archivo', $evaluado->id) }}"
                                                                      method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-end mt-2">
                                                                    @csrf
                                                                    <input type="hidden" name="tipo_resultado" value="final">
                                                                    <input type="file" name="archivo" class="form-control form-control-sm" accept=".pdf,application/pdf" required title="Solo PDF">
                                                                    <button type="submit" class="btn btn-sm btn-outline-success text-nowrap">Reemplazar</button>
                                                                </form>
                                                                @endif
                                                            @else
                                                                <form action="{{ route('evaluados.subir-resultado-archivo', $evaluado->id) }}"
                                                                      method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-end">
                                                                    @csrf
                                                                    <input type="hidden" name="tipo_resultado" value="final">
                                                                    <input type="file" name="archivo" class="form-control form-control-sm" accept=".pdf,application/pdf" capture="environment" required title="Solo PDF">
                                                                    <button type="submit" class="btn btn-sm btn-success">
                                                                        <i class="bi bi-upload"></i>
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        @elseif($evaluado->resultadosDisponiblesParaEmpresa())
                                        <div class="mt-3">
                                            <h6 class="mb-3"><i class="bi bi-file-earmark-check"></i> Informe de Evaluación</h6>
                                            @include('shared.partials._informes_evaluado_empresa', ['evaluado' => $evaluado])
                                            @if($evaluado->cuestionario_completado && $cuestionario)
                                            <div class="mt-2">
                                                <a href="{{ route('empresa.cuestionarios.show', $evaluado) }}" class="btn btn-outline-secondary btn-sm">
                                                    <i class="bi bi-ui-checks"></i> Ver formulario candidato (referencia)
                                                </a>
                                            </div>
                                            @endif
                                        </div>
                                        @elseif($orden->resultados_visibles_empresa)
                                        <div class="alert alert-info mt-3 mb-0 py-2">
                                            <i class="bi bi-hourglass-split"></i>
                                            Los resultados de este candidato aún están en proceso de validación.
                                        </div>
                                        @endif

                                        {{-- Informe Preliminar (Editor de texto enriquecido) --}}
                                        @if(Auth::user()->role_as >= 2)
                                        <div class="card border-info mt-3">
                                            <div class="card-header bg-info bg-opacity-10 py-2">
                                                <h6 class="mb-0 text-info">
                                                    <i class="bi bi-file-earmark-text"></i>
                                                    Informe Preliminar / Observaciones
                                                    — {{ trim($evaluado->nombre.' '.$evaluado->apellidos) }}
                                                    @if($evaluado->texto_informe_preliminar)
                                                        <span class="badge bg-success ms-2">Redactado</span>
                                                    @else
                                                        <span class="badge bg-secondary ms-2">Sin redactar</span>
                                                    @endif
                                                    @if($evaluado->informe_preliminar_at)
                                                        <small class="text-muted fw-normal ms-2">Enviado el {{ $evaluado->informe_preliminar_at->format('d/m/Y H:i') }}</small>
                                                    @endif
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <form action="{{ route('evaluados.guardar-informe-preliminar', $evaluado->id) }}"
                                                      method="POST" class="informe-preliminar-form">
                                                    @csrf
                                                    @method('PATCH')
                                                    <div id="editor-preliminar-{{ $evaluado->id }}" class="editor-informe-preliminar" style="min-height: 150px; max-height: 400px; overflow-y: auto;">
                                                        {!! \App\Support\InformePreliminarHtml::normalizar($evaluado->texto_informe_preliminar) !!}
                                                    </div>
                                                    <input type="hidden" name="texto_informe_preliminar"
                                                           id="hidden-preliminar-{{ $evaluado->id }}"
                                                           value="{{ \App\Support\InformePreliminarHtml::normalizar($evaluado->texto_informe_preliminar) }}">
                                                    <div class="repro-colores-preliminar" role="group" aria-label="Colores del informe">
                                                        <span class="repro-colores-label">Color de letra:</span>
                                                        <button type="button" class="repro-swatch-color" data-color="#000000" title="Negro" aria-label="Color negro" style="background:#000000;"></button>
                                                        <button type="button" class="repro-swatch-color" data-color="#e60000" title="Rojo" aria-label="Color rojo" style="background:#e60000;"></button>
                                                        <button type="button" class="repro-swatch-color" data-color="#ff9900" title="Naranja" aria-label="Color naranja" style="background:#ff9900;"></button>
                                                        <button type="button" class="repro-swatch-color" data-color="#008a00" title="Verde" aria-label="Color verde" style="background:#008a00;"></button>
                                                        <button type="button" class="repro-swatch-color" data-color="#0066cc" title="Azul" aria-label="Color azul" style="background:#0066cc;"></button>
                                                        <button type="button" class="repro-swatch-color" data-color="#9933ff" title="Morado" aria-label="Color morado" style="background:#9933ff;"></button>
                                                        <span class="repro-colores-label ms-2">Fondo:</span>
                                                        <button type="button" class="repro-swatch-bg" data-color="#ffff00" title="Fondo amarillo" aria-label="Fondo amarillo" style="background:#ffff00;"></button>
                                                        <button type="button" class="repro-swatch-bg" data-color="#b7e1cd" title="Fondo verde" aria-label="Fondo verde" style="background:#b7e1cd;"></button>
                                                        <button type="button" class="repro-swatch-bg" data-color="#cce5ff" title="Fondo azul" aria-label="Fondo azul" style="background:#cce5ff;"></button>
                                                        <button type="button" class="repro-swatch-bg repro-swatch-clear" data-color="" title="Quitar fondo" aria-label="Quitar fondo"></button>
                                                    </div>
                                                    <div class="mt-2 d-flex justify-content-between align-items-center">
                                                        <div>
                                                            @if(\App\Support\AsistenteRedaccion::activo())
                                                            <button type="button" class="btn btn-sm btn-outline-primary asistente-preliminar" data-evaluado="{{ $evaluado->id }}" data-url="{{ route('evaluados.asistente-preliminar', $evaluado) }}" title="Corrige la redacción de esta hoja. No usa los datos del candidato.">
                                                                <i class="bi bi-stars"></i> Corregir redacción
                                                            </button>
                                                            @endif
                                                            <button type="button" class="btn btn-sm btn-outline-secondary insertar-tabla-preliminar" data-evaluado="{{ $evaluado->id }}" title="Inserta una tabla con Resultado y Observaciones">
                                                                <i class="bi bi-table"></i> Insertar tabla
                                                            </button>
                                                            <button type="button" class="btn btn-sm btn-outline-secondary agregar-fila-preliminar" title="Agrega una fila a la tabla donde está el cursor">
                                                                <i class="bi bi-plus"></i> Agregar fila
                                                            </button>
                                                            <div class="form-text mt-1 mb-0">
                                                                Seleccione el texto y pulse un cuadro de <strong>Color de letra</strong> o <strong>Fondo</strong>. En la tabla se puede copiar y pegar. La <strong>A</strong> de la barra abre más colores. La <strong>×</strong> elimina la fila.
                                                                <strong>Guardar observaciones</strong> no avisa al cliente ni pone fecha. <strong>Enviar preliminar</strong> registra la fecha y hora y envía el correo.
                                                            </div>
                                                        </div>
                                                        <div class="d-flex gap-2">
                                                            <button type="submit" name="accion" value="guardar" class="btn btn-sm btn-outline-secondary">
                                                                <i class="bi bi-save"></i> Guardar observaciones
                                                            </button>
                                                            <button type="submit" name="accion" value="enviar" class="btn btn-sm btn-info text-white" onclick="return confirm('Se registrará la fecha y hora y se enviará el preliminar al cliente. ¿Continuar?');">
                                                                <i class="bi bi-send"></i> Enviar preliminar
                                                            </button>
                                                        </div>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                        @endif

                                    </div>

                                    {{-- Modal Programar/Reprogramar cita --}}
                                    @if(Auth::user()->role_as >= 2)
                                    <div class="modal fade" id="modalProgramarEv{{ $evaluado->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <form action="{{ $evaluado->fecha_programada ? route('calendario.reprogramar', $evaluado) : route('calendario.programar') }}" method="POST">
                                                    @csrf
                                                    @if($evaluado->fecha_programada)
                                                        @method('PATCH')
                                                    @endif
                                                    <input type="hidden" name="evaluado_orden_id" value="{{ $evaluado->id }}">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">
                                                            <i class="bi bi-calendar-plus"></i>
                                                            {{ $evaluado->fecha_programada ? 'Reprogramar' : 'Programar' }} cita — {{ $evaluado->nombre }} {{ $evaluado->apellidos }}
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        @php
                                                            $fechaModal = old('fecha', $evaluado->fecha_programada
                                                                ? \Carbon\Carbon::parse($evaluado->fecha_programada)->format('Y-m-d')
                                                                : now()->format('Y-m-d'));
                                                            $horaInicioModal = old('hora_inicio', $evaluado->fecha_programada
                                                                ? \Carbon\Carbon::parse($evaluado->fecha_programada)->format('H:i')
                                                                : '09:00');
                                                            $horaFinModal = old('hora_fin', $evaluado->fecha_hora_fin
                                                                ? \Carbon\Carbon::parse($evaluado->fecha_hora_fin)->format('H:i')
                                                                : '10:00');
                                                            $sedeModal = old('sede_id', $evaluado->sede_id ?? $orden->sede_id);
                                                            $poligrafistaModal = old('poligrafista_id', $evaluado->poligrafista_id);
                                                            $responsableModal = old('responsable_id', $evaluado->responsable_id);
                                                        @endphp
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold">Fecha</label>
                                                            <input type="date" name="fecha" class="form-control" required
                                                                   min="{{ now()->format('Y-m-d') }}"
                                                                   value="{{ $fechaModal }}">
                                                        </div>
                                                        <div class="row mb-3">
                                                            <div class="col-6">
                                                                <label class="form-label fw-bold">Hora inicio</label>
                                                                <select name="hora_inicio" class="form-select hora-inicio-programar" required>
                                                                    @for($h = 8; $h < 18; $h++)
                                                                        @for($m = 0; $m < 60; $m += 15)
                                                                            @php $horaOpt = sprintf('%02d:%02d', $h, $m); @endphp
                                                                            <option value="{{ $horaOpt }}"
                                                                                {{ $horaInicioModal == $horaOpt ? 'selected' : '' }}>
                                                                                {{ \Carbon\Carbon::parse($horaOpt)->format('h:i A') }}
                                                                            </option>
                                                                        @endfor
                                                                    @endfor
                                                                </select>
                                                            </div>
                                                            <div class="col-6">
                                                                <label class="form-label fw-bold">Hora fin</label>
                                                                <select name="hora_fin" class="form-select hora-fin-programar" required>
                                                                    @for($h = 8; $h <= 18; $h++)
                                                                        @for($m = 0; $m < 60; $m += 15)
                                                                            @php
                                                                                $horaOpt = sprintf('%02d:%02d', $h, $m);
                                                                                if ($h == 18 && $m > 0) continue;
                                                                            @endphp
                                                                            <option value="{{ $horaOpt }}"
                                                                                {{ $horaFinModal == $horaOpt ? 'selected' : '' }}>
                                                                                {{ \Carbon\Carbon::parse($horaOpt)->format('h:i A') }}
                                                                            </option>
                                                                        @endfor
                                                                    @endfor
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold">Sede</label>
                                                            <select name="sede_id" class="form-select" required>
                                                                <option value="">Seleccionar sede...</option>
                                                                @foreach($sedes as $sede)
                                                                    <option value="{{ $sede->id }}" {{ (string) $sedeModal === (string) $sede->id ? 'selected' : '' }}>
                                                                        {{ $sede->nombre }} (Cap: {{ $sede->capacidad ?? 1 }})
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold">Modalidad</label>
                                                            @php
                                                                $modalidadDefault = old('modalidad', $evaluado->modalidad);
                                                                if (!$modalidadDefault) {
                                                                    $modalidadDefault = match($evaluado->tipo_servicio) {
                                                                        'poligrafo' => 'presencial',
                                                                        'vsa' => 'virtual',
                                                                        default => null,
                                                                    };
                                                                }
                                                            @endphp
                                                            <select name="modalidad" class="form-select">
                                                                <option value="">Sin definir</option>
                                                                <option value="presencial" {{ $modalidadDefault == 'presencial' ? 'selected' : '' }}>Presencial</option>
                                                                <option value="virtual" {{ $modalidadDefault == 'virtual' ? 'selected' : '' }}>Virtual</option>
                                                            </select>
                                                            <small class="text-muted">La modalidad se guarda al guardar la orden o al programar la cita.</small>
                                                        </div>
                                                        <input type="hidden" name="poligrafista_id" value="{{ $poligrafistaModal ?: Auth::id() }}">
                                                        <input type="hidden" name="responsable_id" value="{{ $responsableModal }}">
                                                        @if($evaluado->fecha_programada)
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold">Motivo de reprogramación</label>
                                                                <textarea name="motivo_reprogramacion" class="form-control" rows="2" required
                                                                          maxlength="500"
                                                                          placeholder="Indique por qué se reprograma la cita">{{ old('motivo_reprogramacion', $evaluado->motivo_reprogramacion) }}</textarea>
                                                            </div>
                                                        @endif
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                        <button type="submit" class="btn btn-success">
                                                            <i class="bi bi-check-circle"></i> {{ $evaluado->fecha_programada ? 'Reprogramar' : 'Programar' }}
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    @endif

                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @else
        <div class="row gx-3 mt-3">
            <div class="col-12">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    No hay evaluados asignados a esta orden.
                    <a href="{{ route('ordenes.edit', $orden) }}" class="alert-link">Haga clic aquí para agregar evaluados</a>.
                </div>
            </div>
        </div>
        @endif

    </div>
    @if(\App\Support\AsistenteRedaccion::activo())
    <div class="modal fade" id="asistentePreliminarModal" tabindex="-1" aria-hidden="true" data-csrf="{{ csrf_token() }}">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Corregir redacción del preliminar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Corrige solo el texto de esta hoja. No consulta el formulario ni la ficha del candidato. Aceptar lo deja en el editor; hay que pulsar Guardar observaciones para que quede.</p>
                    <div class="mb-3">
                        <label class="form-label" for="preliminar-proveedor">Redactor</label>
                        <select id="preliminar-proveedor" class="form-select">
                            <option value="claude">Claude</option>
                            <option value="gpt">GPT</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="preliminar-instruccion">Instrucción, si quiere pedir un cambio</label>
                        <textarea id="preliminar-instruccion" class="form-control" rows="3" placeholder="Por ejemplo: pon cada observación en una viñeta"></textarea>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" id="preliminar-reescribir">Reescribir</button>
                        <button type="button" class="btn btn-outline-primary" id="preliminar-instruccion-btn">Dar instrucción</button>
                        <button type="button" class="btn btn-outline-primary" id="preliminar-otra">Otra versión</button>
                        <select id="preliminar-estilo" class="form-select" style="max-width: 11rem;">
                            <option value="formal">Formal</option>
                            <option value="tecnica">Técnica</option>
                            <option value="breve">Breve</option>
                            <option value="detallada">Detallada</option>
                        </select>
                        <button type="button" class="btn btn-outline-primary" id="preliminar-estilo-btn">Cambiar estilo</button>
                    </div>
                    <div id="preliminar-estado" class="text-muted small mt-2 d-none">Generando…</div>
                    <div id="preliminar-error" class="alert alert-danger mt-3 d-none"></div>
                    <div id="preliminar-propuesta-grupo" class="mt-3 d-none">
                        <label class="form-label" for="preliminar-propuesta">Vista previa. Puede editarla antes de aceptar.</label>
                        <textarea id="preliminar-propuesta" class="form-control" rows="8"></textarea>
                        <div class="d-flex gap-2 mt-2">
                            <button type="button" class="btn btn-success" id="preliminar-aceptar">Aceptar en el editor</button>
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Descartar</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif
    <!-- Content wrapper end -->

</div>
<!-- Content wrapper scroll end -->

@endsection

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<style>
/* Forzar tamaños correctos de los iconos Quill (conflicto con CSS del template) */
.ql-toolbar.ql-snow {
    border: 1px solid #ced4da;
    border-radius: 4px 4px 0 0;
    padding: 6px 8px;
    overflow: visible;
}
.informe-preliminar-form,
.card:has(.informe-preliminar-form),
.card-body:has(.informe-preliminar-form) {
    overflow: visible;
}
.ql-snow .ql-picker.ql-expanded .ql-picker-options {
    z-index: 2000;
}
.ql-container.ql-snow {
    border: 1px solid #ced4da;
    border-top: none;
    border-radius: 0 0 4px 4px;
    font-family: inherit;
    font-size: 14px;
}
.ql-snow .ql-editor {
    min-height: 150px;
    max-height: 400px;
    overflow-y: auto;
}
.ql-editor table,
.ql-editor .repro-tabla-wrap table,
.informe-preliminar-form table {
    border-collapse: collapse;
    width: 100%;
    margin: 0.5rem 0;
    table-layout: fixed;
}
.ql-editor th,
.ql-editor td,
.ql-editor .repro-tabla-wrap th,
.ql-editor .repro-tabla-wrap td,
.informe-preliminar-form th,
.informe-preliminar-form td {
    border: 1px solid #6c757d;
    padding: 6px 8px;
    min-width: 6rem;
    min-height: 1.75rem;
    background: #fff;
}
.ql-editor th,
.ql-editor .repro-tabla-wrap th {
    background: #e9ecef;
    font-weight: 600;
}
.ql-editor .repro-tabla-wrap {
    margin: 0.5rem 0;
}
/* Fuera del editor el template esconde las viñetas. Ahí sí hace falta la marca nativa. */
.informe-preliminar-html ul,
.informe-preliminar-form ul {
    list-style-type: disc !important;
    margin: 0.35rem 0 0.35rem 1.25rem !important;
    padding-left: 1.5rem !important;
}
.informe-preliminar-html ol,
.informe-preliminar-form ol {
    list-style-type: decimal !important;
    margin: 0.35rem 0 0.35rem 1.25rem !important;
    padding-left: 1.5rem !important;
}
.informe-preliminar-html li,
.informe-preliminar-form li {
    display: list-item !important;
    list-style: inherit !important;
}
/* Quill ya pinta el número o la viñeta. La marca nativa la repetía (1. 1. / • •). */
.ql-editor ol,
.ql-editor ul,
.ql-editor li {
    list-style: none !important;
}
.ql-editor .repro-tabla-accion,
.ql-editor .repro-tabla-accion th,
.ql-editor .repro-tabla-accion td {
    border: none !important;
    background: transparent !important;
    width: 2.25rem;
    min-width: 2.25rem;
    padding: 2px !important;
    text-align: center;
    vertical-align: middle;
}
.ql-editor .repro-tabla-del-fila {
    line-height: 1;
    padding: 0 6px;
}
.ql-snow .ql-toolbar button,
.ql-snow.ql-toolbar button {
    width: 28px !important;
    height: 24px !important;
    padding: 3px 5px !important;
    display: inline-block !important;
    background: transparent;
    border: none;
}
.ql-snow .ql-toolbar button svg,
.ql-snow.ql-toolbar button svg {
    width: 18px !important;
    height: 18px !important;
    float: none !important;
}
.ql-snow .ql-picker {
    height: 24px !important;
    font-size: 14px;
}
.ql-snow .ql-color-picker,
.ql-snow .ql-background {
    border: 1px solid #adb5bd;
    border-radius: 4px;
    padding: 0 2px;
    background: #fff;
}
.ql-snow .ql-picker-label {
    padding-left: 8px;
    padding-right: 2px;
}
.repro-colores-preliminar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
}
.repro-colores-preliminar .repro-colores-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: #495057;
    margin-right: 2px;
}
.repro-swatch-color,
.repro-swatch-bg {
    width: 26px;
    height: 26px;
    border: 2px solid #495057;
    border-radius: 4px;
    padding: 0;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0,0,0,.12);
}
.repro-swatch-color:hover,
.repro-swatch-bg:hover {
    outline: 2px solid #0d6efd;
    outline-offset: 1px;
}
.repro-swatch-bg.repro-swatch-clear {
    background: #fff;
    position: relative;
}
.repro-swatch-bg.repro-swatch-clear::after {
    content: '';
    position: absolute;
    left: 3px;
    right: 3px;
    top: 50%;
    border-top: 2px solid #dc3545;
    transform: rotate(-45deg);
}
.ql-snow .ql-picker-label svg,
.ql-snow .ql-picker-options svg {
    width: 18px !important;
    height: 18px !important;
}
.ql-snow .ql-stroke {
    stroke: #444;
    stroke-width: 2;
    fill: none;
}
.ql-snow .ql-fill,
.ql-snow .ql-stroke.ql-fill {
    fill: #444;
}
.ql-snow.ql-toolbar button:hover .ql-stroke,
.ql-snow .ql-toolbar button:hover .ql-stroke,
.ql-snow.ql-toolbar button.ql-active .ql-stroke,
.ql-snow .ql-toolbar button.ql-active .ql-stroke {
    stroke: #06c;
}
.ql-snow.ql-toolbar button:hover .ql-fill,
.ql-snow .ql-toolbar button:hover .ql-fill,
.ql-snow.ql-toolbar button.ql-active .ql-fill,
.ql-snow .ql-toolbar button.ql-active .ql-fill {
    fill: #06c;
}
</style>
<style>
/* Estilos para alertas de fechas límite */
.pulse {
    animation: pulse 1.5s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

.badge.bg-info {
    background-color: #17a2b8 !important;
    color: white !important;
    font-weight: bold;
    box-shadow: 0 2px 4px rgba(23, 162, 184, 0.3);
}

.badge.bg-success {
    background-color: #28a745 !important;
    color: white !important;
    font-weight: bold;
    box-shadow: 0 2px 4px rgba(40, 167, 69, 0.3);
}

/* Tamaño más grande para badges críticos */
.badge.fs-6 {
    font-size: 0.875rem !important;
    padding: 0.5rem 0.75rem !important;
}

/* Hover effects para los badges */
.badge:hover {
    transform: translateY(-1px);
    transition: all 0.2s ease;
}
</style>
@endpush

@push('scripts')
<script>
function confirmarToggleResultados(checkbox) {
    const estaActivo = checkbox.checked;
    const mensaje = estaActivo
        ? '¿Está seguro de ACTIVAR la visibilidad de resultados para la empresa?\n\nLa empresa podrá ver los resultados de los cuestionarios completados.'
        : '¿Está seguro de DESACTIVAR la visibilidad de resultados para la empresa?\n\nLa empresa NO podrá ver los resultados de los cuestionarios.';

    if (confirm(mensaje)) {
        document.getElementById('form-toggle-resultados').submit();
    } else {
        // Revertir el cambio del checkbox
        checkbox.checked = !estaActivo;
    }
}

// Función para expandir/colapsar todos los accordions de evaluados
(function abrirEvaluadoDesdeHash() {
    const hash = window.location.hash || '';
    const match = hash.match(/^#(?:evaluado|resultado-final)-(\d+)$/);
    if (!match) {
        return;
    }
    const collapse = document.getElementById('collapse-evaluado-' + match[1]);
    const destino = document.getElementById(hash.slice(1)) || document.getElementById('evaluado-' + match[1]);
    const ir = function () {
        if (destino) {
            destino.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    };
    if (collapse && window.bootstrap && !collapse.classList.contains('show')) {
        collapse.addEventListener('shown.bs.collapse', ir, { once: true });
        bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
        return;
    }
    ir();
})();

function toggleAllAccordions(expand) {
    const accordionItems = document.querySelectorAll('#accordionEvaluados .accordion-collapse');
    accordionItems.forEach(function(item) {
        const bsCollapse = new bootstrap.Collapse(item, { toggle: false });
        if (expand) {
            bsCollapse.show();
        } else {
            bsCollapse.hide();
        }
    });
}

// Función para copiar enlace del evaluado al portapapeles
function copiarEnlaceEvaluado(url) {
    navigator.clipboard.writeText(url).then(function() {
        // Mostrar notificación temporal
        const toast = document.createElement('div');
        toast.className = 'position-fixed bottom-0 end-0 p-3';
        toast.style.zIndex = '9999';
        toast.innerHTML = `
            <div class="toast show" role="alert">
                <div class="toast-header bg-success text-white">
                    <i class="bi bi-check-circle me-2"></i>
                    <strong class="me-auto">Enlace copiado</strong>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
                </div>
                <div class="toast-body">
                    El enlace ha sido copiado al portapapeles.
                </div>
            </div>
        `;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }).catch(function(err) {
        alert('Error al copiar: ' + err);
    });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
(function () {
    const Delta = Quill.import('delta');
    const BlockEmbed = Quill.import('blots/block/embed');
    Quill.register(Quill.import('attributors/style/color'), true);
    Quill.register(Quill.import('attributors/style/background'), true);
    const HTML_TABLA_VACIA = '<thead><tr><th>Resultado:</th><th>Observaciones:</th></tr></thead>'
        + '<tbody><tr><td><br></td><td><br></td></tr></tbody>';
    let rangoTabla = null;

    function celdaDeNodo(nodo) {
        if (!nodo) {
            return null;
        }
        const el = nodo.nodeType === 1 ? nodo : nodo.parentElement;
        return el ? el.closest('.repro-tabla-preliminar th, .repro-tabla-preliminar td') : null;
    }

    function tablaDeNodo(nodo) {
        const celda = celdaDeNodo(nodo);
        return celda ? celda.closest('table') : null;
    }

    function guardarRangoTabla() {
        const sel = window.getSelection();
        if (!sel || sel.rangeCount === 0 || !celdaDeNodo(sel.anchorNode)) {
            return;
        }
        rangoTabla = sel.getRangeAt(0).cloneRange();
    }

    function restaurarRangoTabla() {
        if (!rangoTabla) {
            return false;
        }
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(rangoTabla);
        return true;
    }

    document.addEventListener('selectionchange', guardarRangoTabla);

    function aplicarBordesTabla(table) {
        table.style.borderCollapse = 'collapse';
        table.style.width = '100%';
        table.querySelectorAll('th,td').forEach(function (cell) {
            if (cell.classList.contains('repro-tabla-accion')) {
                return;
            }
            cell.style.border = cell.style.border || '1px solid #6c757d';
            cell.style.padding = cell.style.padding || '6px 8px';
            cell.style.minWidth = '6rem';
        });
        table.querySelectorAll('th').forEach(function (th) {
            if (th.classList.contains('repro-tabla-accion')) {
                return;
            }
            th.style.backgroundColor = th.style.backgroundColor || '#e9ecef';
            th.style.fontWeight = th.style.fontWeight || '600';
        });
    }

    function columnasDatos(table) {
        const fila = table.querySelector('thead tr') || table.querySelector('tr');
        if (!fila) {
            return 2;
        }
        return [...fila.children].filter(function (c) {
            return !c.classList.contains('repro-tabla-accion');
        }).length;
    }

    function decorarTabla(table) {
        aplicarBordesTabla(table);
        const theadRow = table.querySelector('thead tr');
        if (theadRow && !theadRow.querySelector('.repro-tabla-accion')) {
            const th = document.createElement('th');
            th.className = 'repro-tabla-accion';
            th.setAttribute('contenteditable', 'false');
            theadRow.appendChild(th);
        }
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            if (tr.querySelector('.repro-tabla-del-fila')) {
                return;
            }
            const td = document.createElement('td');
            td.className = 'repro-tabla-accion';
            td.setAttribute('contenteditable', 'false');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-danger repro-tabla-del-fila';
            btn.title = 'Eliminar fila';
            btn.setAttribute('aria-label', 'Eliminar fila');
            btn.innerHTML = '&times;';
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const filas = tr.parentElement.querySelectorAll('tr');
                if (filas.length <= 1) {
                    return;
                }
                tr.remove();
            });
            td.appendChild(btn);
            tr.appendChild(td);
        });
    }

    function agregarFilaA(table) {
        if (!table) {
            return;
        }
        let tbody = table.tBodies[0];
        if (!tbody) {
            tbody = table.appendChild(document.createElement('tbody'));
        }
        const tr = document.createElement('tr');
        const n = columnasDatos(table);
        for (let i = 0; i < n; i++) {
            const td = document.createElement('td');
            td.innerHTML = '<br>';
            tr.appendChild(td);
        }
        tbody.appendChild(tr);
        decorarTabla(table);
    }

    function htmlTablaParaGuardar(table) {
        const clone = table.cloneNode(true);
        clone.querySelectorAll('.repro-tabla-accion').forEach(function (el) {
            el.remove();
        });
        return clone.outerHTML;
    }

    class ReproTabla extends BlockEmbed {
        static create(value) {
            const node = super.create();
            node.setAttribute('contenteditable', 'false');
            const table = document.createElement('table');
            table.className = 'repro-tabla-preliminar';
            table.setAttribute('contenteditable', 'true');
            table.innerHTML = (typeof value === 'string' && value.trim() !== '') ? value : HTML_TABLA_VACIA;
            node.appendChild(table);
            decorarTabla(table);
            return node;
        }

        static value(node) {
            const table = node.querySelector('table');
            if (!table) {
                return '';
            }
            const clone = table.cloneNode(true);
            clone.querySelectorAll('.repro-tabla-accion').forEach(function (el) {
                el.remove();
            });
            return clone.innerHTML;
        }
    }
    ReproTabla.blotName = 'reproTabla';
    ReproTabla.tagName = 'DIV';
    ReproTabla.className = 'repro-tabla-wrap';
    Quill.register(ReproTabla, true);

    document.querySelectorAll('[id^="editor-preliminar-"]').forEach(function (editorEl) {
        const evaluadoId = editorEl.id.replace('editor-preliminar-', '');
        const hiddenInput = document.getElementById('hidden-preliminar-' + evaluadoId);

        const quill = new Quill(editorEl, {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'header': [2, 3, false] }],
                    ['bold', 'italic', 'underline'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['clean']
                ]
            }
        });

        quill.clipboard.addMatcher('TABLE', function (node) {
            const clone = node.cloneNode(true);
            clone.querySelectorAll('.repro-tabla-accion').forEach(function (el) {
                el.remove();
            });
            return new Delta().insert({ reproTabla: clone.innerHTML });
        });

        function permitirPortapapelesEnTabla(e) {
            const celda = celdaDeNodo(e.target) || celdaDeNodo(window.getSelection().anchorNode);
            if (!celda || celda.classList.contains('repro-tabla-accion')) {
                return;
            }
            e.stopImmediatePropagation();
            if (e.type !== 'paste' || !e.clipboardData) {
                return;
            }
            e.preventDefault();
            restaurarRangoTabla();
            if (!celdaDeNodo(window.getSelection().anchorNode)) {
                const rango = document.createRange();
                rango.selectNodeContents(celda);
                rango.collapse(false);
                const sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(rango);
            }
            const html = e.clipboardData.getData('text/html') || '';
            const text = e.clipboardData.getData('text/plain') || '';
            if (html && html.toLowerCase().indexOf('<table') !== -1) {
                document.execCommand('insertText', false, text);
                guardarRangoTabla();
                return;
            }
            if (html.trim()) {
                const tmp = document.createElement('div');
                tmp.innerHTML = html;
                tmp.querySelectorAll('script,style,img,iframe,object').forEach(function (el) {
                    el.remove();
                });
                tmp.querySelectorAll('*').forEach(function (el) {
                    [...el.attributes].forEach(function (attr) {
                        if (attr.name.indexOf('on') === 0) {
                            el.removeAttribute(attr.name);
                        }
                    });
                });
                document.execCommand('insertHTML', false, tmp.innerHTML);
                guardarRangoTabla();
                return;
            }
            if (text) {
                document.execCommand('insertText', false, text);
                guardarRangoTabla();
            }
        }
        ['copy', 'cut', 'paste'].forEach(function (tipo) {
            quill.root.addEventListener(tipo, permitirPortapapelesEnTabla, true);
        });

        const toolbar = quill.getModule('toolbar');
        function formatoEnTablaOQuill(cmd, value, formatoQuill) {
            if (restaurarRangoTabla() && celdaDeNodo(window.getSelection().anchorNode)) {
                document.execCommand(cmd, false, value === undefined ? null : value);
                guardarRangoTabla();
                return;
            }
            if (formatoQuill) {
                formatoQuill();
            }
        }
        toolbar.addHandler('bold', function () {
            formatoEnTablaOQuill('bold', null, function () {
                quill.format('bold', !quill.getFormat().bold);
            });
        });
        toolbar.addHandler('italic', function () {
            formatoEnTablaOQuill('italic', null, function () {
                quill.format('italic', !quill.getFormat().italic);
            });
        });
        toolbar.addHandler('underline', function () {
            formatoEnTablaOQuill('underline', null, function () {
                quill.format('underline', !quill.getFormat().underline);
            });
        });
        toolbar.addHandler('color', function (value) {
            formatoEnTablaOQuill('foreColor', value, function () {
                quill.format('color', value);
            });
        });
        toolbar.addHandler('background', function (value) {
            formatoEnTablaOQuill('backColor', value, function () {
                quill.format('background', value);
            });
        });
        toolbar.addHandler('clean', function () {
            formatoEnTablaOQuill('removeFormat', null, function () {
                quill.removeFormat(quill.getSelection(true));
            });
        });
        // Viñetas/números también dentro de celdas de la tabla del preliminar.
        toolbar.addHandler('list', function (value) {
            if (restaurarRangoTabla() && celdaDeNodo(window.getSelection().anchorNode)) {
                document.execCommand(value === 'ordered' ? 'insertOrderedList' : 'insertUnorderedList');
                guardarRangoTabla();
                return;
            }
            const rango = quill.getSelection(true);
            const actual = quill.getFormat(rango).list;
            quill.format('list', actual === value ? false : value);
        });
        const botonViñetas = toolbar.container.querySelector('button.ql-list[value="bullet"]');
        if (botonViñetas) {
            botonViñetas.setAttribute('title', 'Viñetas');
            botonViñetas.setAttribute('aria-label', 'Viñetas');
        }
        const botonNumeros = toolbar.container.querySelector('button.ql-list[value="ordered"]');
        if (botonNumeros) {
            botonNumeros.setAttribute('title', 'Numeración');
            botonNumeros.setAttribute('aria-label', 'Numeración');
        }
        const colorLabel = toolbar.container.querySelector('.ql-color .ql-picker-label');
        if (colorLabel) {
            colorLabel.setAttribute('title', 'Color de letra — pulse para ver la paleta');
            colorLabel.setAttribute('aria-label', 'Color de letra');
        }
        const bgLabel = toolbar.container.querySelector('.ql-background .ql-picker-label');
        if (bgLabel) {
            bgLabel.setAttribute('title', 'Color de fondo — pulse para ver la paleta');
            bgLabel.setAttribute('aria-label', 'Color de fondo');
        }

        if (hiddenInput.value) {
            quill.clipboard.dangerouslyPasteHTML(hiddenInput.value);
        }

        const form = editorEl.closest('form.informe-preliminar-form');
        if (form) {
            form.addEventListener('submit', function () {
                const tmp = document.createElement('div');
                tmp.innerHTML = quill.root.innerHTML;
                tmp.querySelectorAll('.repro-tabla-wrap').forEach(function (wrap) {
                    const table = wrap.querySelector('table');
                    if (table) {
                        wrap.replaceWith(document.createRange().createContextualFragment(htmlTablaParaGuardar(table)));
                    }
                });
                tmp.querySelectorAll('.repro-tabla-accion').forEach(function (el) {
                    el.remove();
                });
                hiddenInput.value = tmp.innerHTML;
            });
            const btnTabla = form.querySelector('.insertar-tabla-preliminar');
            if (btnTabla) {
                btnTabla.addEventListener('click', function () {
                    const rango = quill.getSelection(true);
                    const index = rango ? rango.index : quill.getLength();
                    quill.insertEmbed(index, 'reproTabla', HTML_TABLA_VACIA, 'user');
                    quill.insertText(index + 1, '\n', 'user');
                    quill.setSelection(index + 1, 0, 'silent');
                });
            }
            const btnFila = form.querySelector('.agregar-fila-preliminar');
            if (btnFila) {
                btnFila.addEventListener('click', function () {
                    const desdeRango = rangoTabla ? tablaDeNodo(rangoTabla.startContainer) : null;
                    const table = desdeRango || quill.root.querySelector('table.repro-tabla-preliminar');
                    agregarFilaA(table);
                });
            }
            form.querySelectorAll('.repro-swatch-color').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const value = btn.getAttribute('data-color');
                    formatoEnTablaOQuill('foreColor', value, function () {
                        quill.format('color', value);
                    });
                });
            });
            form.querySelectorAll('.repro-swatch-bg').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const raw = btn.getAttribute('data-color');
                    const value = raw ? raw : false;
                    formatoEnTablaOQuill('backColor', value === false ? 'transparent' : value, function () {
                        quill.format('background', value);
                    });
                });
            });
        }
        window['quillPreliminar' + evaluadoId] = quill;
    });
})();
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Ajustar hora fin si queda igual o antes que hora inicio (modal programar en orden)
    document.querySelectorAll('.modal').forEach(function(modal) {
        const inicio = modal.querySelector('.hora-inicio-programar');
        const fin = modal.querySelector('.hora-fin-programar');
        if (!inicio || !fin) return;

        function asegurarHoraFinValida() {
            const opciones = Array.from(fin.options).map(function(o) { return o.value; });
            const idxInicio = opciones.indexOf(inicio.value);
            if (idxInicio === -1) return;
            const idxFin = opciones.indexOf(fin.value);
            if (idxFin <= idxInicio && opciones[idxInicio + 1]) {
                fin.value = opciones[idxInicio + 1];
            }
        }

        inicio.addEventListener('change', asegurarHoraFinValida);
        asegurarHoraFinValida();
    });

@if(session('programar_evaluado_id') || session('error') || $errors->any())
    // Limpiar backdrop huérfano tras validación fallida
    document.querySelectorAll('.modal-backdrop').forEach(function(el) { el.remove(); });
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');

    document.querySelectorAll('.modal.show').forEach(function(modal) {
        modal.classList.remove('show');
        modal.style.display = '';
        modal.setAttribute('aria-hidden', 'true');
    });

    const alertEl = document.getElementById('alert-programar-cita');
    if (alertEl) {
        alertEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
@endif
});

@if(\App\Support\AsistenteRedaccion::activo())
(function () {
    var modalEl = document.getElementById('asistentePreliminarModal');
    if (!modalEl || typeof bootstrap === 'undefined') {
        return;
    }
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var evaluadoActual = '';
    var urlActual = '';
    var htmlActual = '';
    var enCurso = false;
    try {
        var guardado = localStorage.getItem('sigor-redactor');
        if (guardado === 'gpt' || guardado === 'claude') {
            document.getElementById('preliminar-proveedor').value = guardado;
        }
    } catch (e) {}

    document.querySelectorAll('.asistente-preliminar').forEach(function (boton) {
        boton.addEventListener('click', function () {
            evaluadoActual = boton.getAttribute('data-evaluado');
            urlActual = boton.getAttribute('data-url');
            htmlActual = '';
            document.getElementById('preliminar-instruccion').value = '';
            document.getElementById('preliminar-error').classList.add('d-none');
            document.getElementById('preliminar-propuesta-grupo').classList.add('d-none');
            document.getElementById('preliminar-propuesta').value = '';
            modal.show();
        });
    });

    function pedir(modo) {
        if (enCurso || !evaluadoActual) {
            return;
        }
        var quill = window['quillPreliminar' + evaluadoActual];
        if (!quill) {
            return;
        }
        enCurso = true;
        var error = document.getElementById('preliminar-error');
        error.classList.add('d-none');
        document.getElementById('preliminar-estado').classList.remove('d-none');
        modalEl.querySelectorAll('button, select, textarea').forEach(function (control) {
            control.disabled = true;
        });
        fetch(urlActual, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': modalEl.getAttribute('data-csrf'),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                modo: modo,
                observacion: document.getElementById('preliminar-instruccion').value,
                texto_actual: quill.root.innerHTML,
                estilo: document.getElementById('preliminar-estilo').value,
                proveedor: document.getElementById('preliminar-proveedor').value
            })
        }).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var datos = {};
                try { datos = texto ? JSON.parse(texto) : {}; } catch (e) { datos = {}; }
                if (!respuesta.ok) {
                    throw new Error(datos.message || 'No se pudo redactar. Intente de nuevo.');
                }
                return datos;
            });
        }).then(function (datos) {
            htmlActual = datos.html || '';
            document.getElementById('preliminar-propuesta').value = datos.texto || '';
            document.getElementById('preliminar-propuesta-grupo').classList.remove('d-none');
            try { localStorage.setItem('sigor-redactor', document.getElementById('preliminar-proveedor').value); } catch (e) {}
        }).catch(function (fallo) {
            error.textContent = (fallo && fallo.message) ? fallo.message : 'No se pudo redactar. Intente de nuevo.';
            error.classList.remove('d-none');
        }).finally(function () {
            enCurso = false;
            document.getElementById('preliminar-estado').classList.add('d-none');
            modalEl.querySelectorAll('button, select, textarea').forEach(function (control) {
                control.disabled = false;
            });
        });
    }

    document.getElementById('preliminar-reescribir').addEventListener('click', function () { pedir('reescribir'); });
    document.getElementById('preliminar-instruccion-btn').addEventListener('click', function () { pedir('instruccion'); });
    document.getElementById('preliminar-otra').addEventListener('click', function () { pedir('otra_version'); });
    document.getElementById('preliminar-estilo-btn').addEventListener('click', function () { pedir('cambiar_estilo'); });
    document.getElementById('preliminar-aceptar').addEventListener('click', function () {
        var quill = window['quillPreliminar' + evaluadoActual];
        var texto = document.getElementById('preliminar-propuesta').value;
        var html = htmlActual;
        if (texto.trim() !== '' && html.trim() === '') {
            html = texto.split('\n').map(function (linea) {
                return '<p>' + linea.replace(/[&<>]/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c];
                }) + '</p>';
            }).join('');
        }
        if (quill && html.trim() !== '') {
            quill.setContents([]);
            quill.clipboard.dangerouslyPasteHTML(0, html);
        }
        modal.hide();
    });
})();
@endif
</script>
@endpush
