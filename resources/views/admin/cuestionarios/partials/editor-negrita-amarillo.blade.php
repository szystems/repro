{{-- Negrita y resaltado amarillo para la redacción que sale en el Word. --}}
@php
    $valorEditor = (string) ($valor ?? '');
    $esHtmlEditor = \App\Support\InformeRedaccionHtml::esHtml($valorEditor);
    $htmlEditor = $esHtmlEditor ? (\App\Support\InformeRedaccionHtml::sanitizar($valorEditor) ?? '') : '';
    $filasEditor = (int) ($filas ?? 4);
@endphp
@if($soloLectura ?? false)
    @if(trim($valorEditor) === '')
        <div class="bg-light border rounded p-3 mb-0">{{ $vacio ?? '— Sin redacción —' }}</div>
    @else
        <div class="bg-light border rounded p-3 mb-0 repro-formato-lectura">{!! \App\Support\InformeRedaccionHtml::htmlVisible($valorEditor) !!}</div>
    @endif
@else
    <div class="repro-formato">
        <div class="repro-formato-barra" role="toolbar" aria-label="Negrita y resaltado amarillo">
            <button type="button" class="btn btn-sm btn-outline-secondary repro-formato-negrita" title="Negrita">
                <b>N</b> Negrita
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary repro-formato-amarillo" title="Resaltar en amarillo">
                <span class="repro-formato-muestra" aria-hidden="true"></span> Amarillo
            </button>
        </div>
        <div class="repro-formato-editor"
             contenteditable="true"
             role="textbox"
             aria-multiline="true"
             data-formato-para="{{ $id }}"
             data-placeholder="{{ $placeholder ?? '' }}"
             @if(! $esHtmlEditor) data-plano="1" @endif
             style="min-height: {{ max(3, $filasEditor) * 1.45 }}rem; white-space: {{ $esHtmlEditor ? 'normal' : 'pre-wrap' }};">{!! $esHtmlEditor ? $htmlEditor : e($valorEditor) !!}</div>
        <input type="hidden"
               id="{{ $id }}"
               name="{{ $name }}"
               value="{{ $valorEditor }}">
    </div>
@endif

@once
    @push('styles')
    <style>
        .repro-formato-barra {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 6px;
        }
        .repro-formato-muestra {
            display: inline-block;
            width: 14px;
            height: 14px;
            margin-right: 4px;
            vertical-align: -2px;
            background: #ffff00;
            border: 1px solid #495057;
            border-radius: 2px;
        }
        .repro-formato-editor {
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            padding: 0.375rem 0.75rem;
            background: #fff;
            line-height: 1.45;
            outline: none;
        }
        .repro-formato-editor:focus {
            border-color: #86b7fe;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
        }
        .repro-formato-editor:empty:before {
            content: attr(data-placeholder);
            color: #6c757d;
        }
        .repro-formato-lectura strong,
        .repro-formato-editor strong,
        .repro-formato-lectura b,
        .repro-formato-editor b {
            font-weight: 700;
        }
    </style>
    @endpush
@endonce

@once
    @unless($soloLectura ?? false)
        @push('scripts')
        <script>
        (function () {
            function editorDe(id) {
                return document.querySelector('.repro-formato-editor[data-formato-para="' + id + '"]');
            }

            function planoDe(editor) {
                return (editor.innerText || '').replace(/\u00a0/g, ' ').replace(/\n+$/g, '').trim();
            }

            function sincronizar(editor) {
                var hidden = document.getElementById(editor.getAttribute('data-formato-para'));
                if (!hidden) {
                    return;
                }
                if (editor.getAttribute('data-plano') === '1') {
                    return;
                }
                hidden.value = planoDe(editor) === '' ? '' : editor.innerHTML;
            }

            window.reproFormatoSyncAll = function () {
                document.querySelectorAll('.repro-formato-editor').forEach(sincronizar);
            };

            window.reproFormatoTexto = function (id) {
                var editor = editorDe(id);
                if (!editor) {
                    return null;
                }
                return planoDe(editor);
            };

            window.reproFormatoEscribir = function (id, texto) {
                var hidden = document.getElementById(id);
                var editor = editorDe(id);
                if (hidden) {
                    hidden.value = texto;
                }
                if (!editor) {
                    return;
                }
                editor.setAttribute('data-plano', '1');
                editor.style.whiteSpace = 'pre-wrap';
                editor.textContent = texto;
            };

            function limpiarPegado(html) {
                var tmp = document.createElement('div');
                tmp.innerHTML = html;
                tmp.querySelectorAll('script,style,img,iframe,object,svg').forEach(function (el) {
                    el.remove();
                });
                tmp.querySelectorAll('*').forEach(function (el) {
                    var fondo = el.style ? (el.style.backgroundColor || '') : '';
                    var negrita = el.style && /bold|[7-9]00/.test(el.style.fontWeight || '');
                    var etiqueta = el.tagName.toLowerCase();
                    Array.prototype.forEach.call(el.attributes, function (attr) {
                        if (attr.name !== 'style') {
                            el.removeAttribute(attr.name);
                        }
                    });
                    el.removeAttribute('style');
                    if (negrita || etiqueta === 'b' || etiqueta === 'strong') {
                        el.style.fontWeight = 'bold';
                    }
                    if (/255,\s*255,\s*0|#ffff00|yellow/i.test(fondo)) {
                        el.style.backgroundColor = '#ffff00';
                    }
                });
                return tmp.innerHTML;
            }

            function marcarTocado(editor) {
                editor.removeAttribute('data-plano');
                editor.style.whiteSpace = 'normal';
            }

            function aplicar(editor, comando) {
                editor.focus();
                marcarTocado(editor);
                document.execCommand('styleWithCSS', false, true);
                if (comando === 'bold') {
                    document.execCommand('bold');
                } else {
                    var sel = window.getSelection();
                    var nodo = sel && sel.anchorNode
                        ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement)
                        : null;
                    var ya = false;
                    while (nodo && nodo !== editor) {
                        var fondo = nodo.style ? (nodo.style.backgroundColor || '') : '';
                        if (/255,\s*255,\s*0|#ffff00|yellow/i.test(fondo)) {
                            ya = true;
                            break;
                        }
                        nodo = nodo.parentElement;
                    }
                    document.execCommand('backColor', false, ya ? 'transparent' : '#ffff00');
                }
                sincronizar(editor);
            }

            function iniciar() {
                document.querySelectorAll('.repro-formato').forEach(function (caja) {
                    var editor = caja.querySelector('.repro-formato-editor');
                    if (!editor || editor.dataset.listo === '1') {
                        return;
                    }
                    editor.dataset.listo = '1';
                    editor.addEventListener('input', function () {
                        marcarTocado(editor);
                        sincronizar(editor);
                    });
                    editor.addEventListener('paste', function (evento) {
                        var datos = evento.clipboardData;
                        if (!datos) {
                            return;
                        }
                        evento.preventDefault();
                        marcarTocado(editor);
                        var html = datos.getData('text/html') || '';
                        var texto = datos.getData('text/plain') || '';
                        if (html.trim() !== '') {
                            document.execCommand('insertHTML', false, limpiarPegado(html));
                        } else {
                            document.execCommand('insertText', false, texto);
                        }
                        sincronizar(editor);
                    });
                    caja.querySelectorAll('.repro-formato-negrita, .repro-formato-amarillo').forEach(function (boton) {
                        boton.addEventListener('mousedown', function (evento) {
                            evento.preventDefault();
                        });
                        boton.addEventListener('click', function () {
                            aplicar(editor, boton.classList.contains('repro-formato-negrita') ? 'bold' : 'amarillo');
                        });
                    });
                });
                document.addEventListener('submit', function () {
                    window.reproFormatoSyncAll();
                }, true);
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', iniciar);
            } else {
                iniciar();
            }
        })();
        </script>
        @endpush
    @endunless
@endonce
