{{-- Redacción narrativa del informe Word (6 bloques obligatorios antes del informe final) --}}
@if($puedeGestionarNotasEvaluador ?? false)
<div class="card mt-4 border-warning">
    <div class="card-header bg-warning bg-opacity-10">
        <h6 class="mb-0">
            <i class="bi bi-file-earmark-word"></i> Redacción del informe Word
            <span class="badge bg-warning text-dark ms-2">Obligatorio para informe final</span>
        </h6>
        <small class="text-muted d-block mt-1">
            Estos seis bloques alimentan el informe Word. Deben completarse antes de subir el informe final al cliente.
            En cada cuadro, seleccione el texto y use <strong>Negrita</strong> o <strong>Amarillo</strong>: el Word conserva ese formato.
        </small>
    </div>
    <div class="card-body">
        @php
            $tipoFormNarrativas = $cuestionario->tipo_formulario ?? 'preempleo';
            $esPeriLikeNarrativas = in_array($tipoFormNarrativas, ['periodica', 'especifica'], true);
        @endphp
        @foreach(\App\Support\InformeWordBloquesEvaluador::BLOQUES as $index => $bloque)
            @php
                $slug = $bloque['slug'];
                $valor = old('evaluador_notas.'.$slug, $notasEvaluador[$slug] ?? '');
            @endphp
            <div class="mb-3">
                <label class="form-label fw-semibold" for="word_bloque_{{ $slug }}">
                    {{ $index + 1 }}. {{ $bloque['titulo'] }}
                    @if($valor !== '')
                        <span class="badge bg-success ms-1">Completo</span>
                    @else
                        <span class="badge bg-secondary ms-1">Pendiente</span>
                    @endif
                </label>
                @if($slug === 'word_laboral')
                    <small class="text-muted d-block mb-1">
                        @if($esPeriLikeNarrativas)
                            En el Word este texto va debajo de Información laboral (recuadro Información complementaria).
                        @elseif($tipoFormNarrativas === 'preempleo')
                            En el Word este texto va debajo de Información laboral, en Aspecto laboral.
                            La tabla de Información complementaria (licencia, metas) se llena desde las respuestas.
                        @else
                            En el Word este texto va debajo del historial de empleos, en Información complementaria laboral.
                        @endif
                    </small>
                @endif
                @include('admin.cuestionarios.partials.editor-negrita-amarillo', [
                    'id' => 'word_bloque_'.$slug,
                    'name' => 'evaluador_notas['.$slug.']',
                    'valor' => $valor,
                    'placeholder' => 'Redacción del evaluador para '.$bloque['titulo'].'…',
                    'filas' => 5,
                    'vacio' => '— Sin redacción —',
                    'soloLectura' => $soloLectura ?? false,
                ])
                @unless($soloLectura ?? false)
                    @include('admin.cuestionarios.partials.asistente-redaccion-boton', [
                        'slug' => $slug,
                        'titulo' => $bloque['titulo'],
                    ])
                @endunless
            </div>
        @endforeach

        @php
            $recomendacionesWord = old(
                'evaluador_notas.'.\App\Support\InformeWordBloquesEvaluador::NOTA_RECOMENDACIONES,
                $notasEvaluador[\App\Support\InformeWordBloquesEvaluador::NOTA_RECOMENDACIONES] ?? ''
            );
        @endphp
        <div class="mb-0 pt-2 border-top">
            <label class="form-label fw-semibold" for="word_recomendaciones">
                Recomendaciones del informe
                <span class="badge bg-secondary ms-1">Opcional</span>
            </label>
            <small class="text-muted d-block mb-2">
                @if($esPeriLikeNarrativas)
                    En periódica y específica va al final, en Observaciones adicionales.
                    No se copian notas internas de antecedentes: solo lo que escriba aquí aparece en el Word.
                @else
                    Casilla posterior a Aspectos judiciales. No se copian notas internas de antecedentes:
                    solo lo que escriba aquí aparece en el Word.
                @endif
            </small>
            @include('admin.cuestionarios.partials.editor-negrita-amarillo', [
                'id' => 'word_recomendaciones',
                'name' => 'evaluador_notas['.\App\Support\InformeWordBloquesEvaluador::NOTA_RECOMENDACIONES.']',
                'valor' => $recomendacionesWord,
                'placeholder' => 'Redacción de recomendaciones para el informe Word…',
                'filas' => 4,
                'vacio' => '— Sin recomendaciones —',
                'soloLectura' => $soloLectura ?? false,
            ])
            @unless($soloLectura ?? false)
                @include('admin.cuestionarios.partials.asistente-redaccion-boton', [
                    'slug' => \App\Support\InformeWordBloquesEvaluador::NOTA_RECOMENDACIONES,
                    'titulo' => 'Recomendaciones',
                ])
            @endunless
        </div>
    </div>
</div>
@include('admin.cuestionarios.partials.asistente-redaccion-modal')
@endif
