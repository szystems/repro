<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

//admin
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\ConfigController;
use App\Http\Controllers\Admin\OrdenesController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\AyudaController;

//cuestionarios
use App\Http\Controllers\CuestionarioController;
use App\Http\Controllers\CuestionarioAyudaController;

//empresa
use App\Http\Controllers\Empresa\EmpresaController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Página de inicio pública
Route::get('/', function () {
    return redirect('/login');
});

// Registrar rutas de autenticación predeterminadas
Auth::routes();

// Ruta para la página de inicio de sesión
Route::get('/login', function () {
    return view('auth.login');
})->name('login');

// Ruta para procesar el inicio de sesión
Route::post('/login', [\App\Http\Controllers\Auth\AuthenticatedSessionController::class, 'store'])->name('login.store');

// Rutas de autenticación se manejan automáticamente por Laravel

// Ruta para la solicitud de restablecimiento de contraseña
Route::get('/password/reset', function () {
    return view('auth.passwords.email');
})->name('password.request');

// Ruta para enviar el correo de restablecimiento de contraseña
Route::post('/password/email', [\App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');

// Rutas protegidas
Route::middleware(['auth', 'redirect.role'])->group(function () {
    Route::get('/dashboard', [AdminController::class, 'index'])->name('dashboard');

    // Centro de Ayuda (todos los usuarios autenticados)
    Route::prefix('ayuda')->name('ayuda.')->group(function () {
        Route::get('/', [AyudaController::class, 'index'])->name('index');
        Route::get('/buscar', [AyudaController::class, 'buscar'])->name('buscar');
        Route::get('/faq', [AyudaController::class, 'faq'])->name('faq');
        Route::get('/glosario', [AyudaController::class, 'glosario'])->name('glosario');
        Route::get('/archivo/guia-usuario-sigor.pdf', [AyudaController::class, 'verGuiaSigor'])->name('guia-sigor');
        Route::get('/archivo/guia-usuario-sigor/descargar', [AyudaController::class, 'descargarGuiaSigor'])->name('guia-sigor.descargar');
        Route::get('/{slug}', [AyudaController::class, 'show'])->name('show');
    });

    // Gestión de usuarios: lectura con permiso usuarios.ver, escritura solo Admin
    Route::middleware(['permission:usuarios.ver'])->group(function () {
        Route::get('users', [UsersController::class, 'users'])->name('users.index');
        Route::get('pdf-users', [UsersController::class, 'pdf'])->name('users.pdf');
        Route::get('excel-users', [UsersController::class, 'excel'])->name('users.excel');
        Route::get('pdf-user/{id}', [UsersController::class, 'pdfuser'])->name('users.pdf.show');
    });
    // Ver perfil: propio sin permiso, ajeno requiere usuarios.ver (validado en controller)
    Route::get('show-user/{id}', [UsersController::class, 'showuser'])->name('users.show');
    // Edición de perfil propio: accesible a cualquier usuario autenticado (auth verificada en controller)
    Route::get('edit-user/{id}', [UsersController::class, 'edituser'])->name('users.edit');
    Route::put('update-user/{id}', [UsersController::class, 'updateuser'])->name('users.update');
    Route::middleware(['role:admin'])->group(function () {
        Route::get('add-user', [UsersController::class, 'adduser'])->name('users.create');
        Route::post('insert-user', [UsersController::class, 'insertuser'])->name('users.store');
        Route::delete('delete-user/{id}', [UsersController::class, 'destroyuser'])->name('users.destroy');
    });

    // ========================================
    // RUTAS SOLO ADMIN (role_as == 3)
    // ========================================
    Route::middleware(['role:admin'])->group(function () {
        //Roles y Permisos
        Route::prefix('admin')->group(function () {
            Route::get('roles/permissions', [RolesController::class, 'permissions'])->name('roles.permissions');
            Route::resource('roles', RolesController::class);
        });

        //config
        Route::get('config', [ConfigController::class, 'index'])->name('config.index');
        Route::put('update-config', [ConfigController::class, 'update'])->name('config.update');
    });

    // ========================================
    // RUTAS ADMIN + REPRO (role_as >= 2)
    // ========================================
    // ========================================
    // MÓDULO DE EMPRESAS (acceso granular por permiso)
    // ========================================
    Route::middleware(['role:admin,repro', 'permission:empresas.ver'])->group(function () {
        Route::get('empresas', [App\Http\Controllers\Admin\EmpresasController::class, 'index'])->name('empresas.index');
        Route::get('show-empresa/{id}', [App\Http\Controllers\Admin\EmpresasController::class, 'show'])->name('empresas.show');
    });
    Route::middleware(['role:admin,repro', 'permission:empresas.exportar'])->group(function () {
        Route::get('pdf-empresas', [App\Http\Controllers\Admin\EmpresasController::class, 'pdf'])->name('empresas.pdf');
        Route::get('excel-empresas', [App\Http\Controllers\Admin\EmpresasController::class, 'excel'])->name('empresas.excel');
        Route::get('pdf-empresa/{id}', [App\Http\Controllers\Admin\EmpresasController::class, 'pdfEmpresa'])->name('empresas.pdf.show');
    });
    Route::middleware(['role:admin,repro', 'permission:empresas.crear'])->group(function () {
        Route::get('add-empresa', [App\Http\Controllers\Admin\EmpresasController::class, 'create'])->name('empresas.create');
        Route::post('insert-empresa', [App\Http\Controllers\Admin\EmpresasController::class, 'store'])->name('empresas.store');
    });
    Route::middleware(['role:admin,repro', 'permission:empresas.editar'])->group(function () {
        Route::get('edit-empresa/{id}', [App\Http\Controllers\Admin\EmpresasController::class, 'edit'])->name('empresas.edit');
        Route::put('update-empresa/{id}', [App\Http\Controllers\Admin\EmpresasController::class, 'update'])->name('empresas.update');
        Route::patch('cambiar-estado-empresa/{id}/{estado}', [App\Http\Controllers\Admin\EmpresasController::class, 'cambiarEstado'])->name('empresas.cambiar-estado');
        Route::patch('empresas/{id}/correos-automaticos', [App\Http\Controllers\Admin\EmpresasController::class, 'cambiarCorreosAutomaticos'])->name('empresas.correos-automaticos');
    });

    // ========================================
    // FINANZAS Y CALENDARIO (acceso granular por permiso)
    // ========================================
    Route::middleware(['permission:finanzas.ver'])->group(function () {
        Route::get('finanzas', [ConfigController::class, 'finanzas'])->name('finanzas.index');
    });
    Route::middleware(['permission:calendario.ver'])->group(function () {
        Route::get('calendario', [App\Http\Controllers\Admin\CalendarioController::class, 'index'])->name('calendario.index');
        Route::get('calendario/excel', [App\Http\Controllers\Admin\CalendarioController::class, 'excel'])->name('calendario.excel');
        Route::get('calendario/dia/{fecha}', [App\Http\Controllers\Admin\CalendarioController::class, 'dia'])->name('calendario.dia');
        Route::get('calendario/dia/{fecha}/excel', [App\Http\Controllers\Admin\CalendarioController::class, 'excelDia'])->name('calendario.dia.excel');
    });
    Route::middleware(['permission:calendario.editar'])->group(function () {
        Route::post('calendario/programar', [App\Http\Controllers\Admin\CalendarioController::class, 'programar'])->name('calendario.programar');
        Route::patch('calendario/evaluados/{evaluado}/reprogramar', [App\Http\Controllers\Admin\CalendarioController::class, 'reprogramar'])->name('calendario.reprogramar');
        Route::delete('calendario/evaluados/{evaluado}/cancelar', [App\Http\Controllers\Admin\CalendarioController::class, 'cancelar'])->name('calendario.cancelar');
    });

    // ========================================
    // MÓDULO DE SEDES (acceso granular por permiso)
    // ========================================
    Route::middleware(['permission:sedes.ver'])->group(function () {
        Route::get('sedes', [App\Http\Controllers\Admin\SedesController::class, 'index'])->name('sedes.index');
        Route::get('show-sede/{id}', [App\Http\Controllers\Admin\SedesController::class, 'show'])->name('sedes.show');
    });
    Route::middleware(['permission:sedes.crear'])->group(function () {
        Route::get('add-sede', [App\Http\Controllers\Admin\SedesController::class, 'create'])->name('sedes.create');
        Route::post('insert-sede', [App\Http\Controllers\Admin\SedesController::class, 'store'])->name('sedes.store');
    });
    Route::middleware(['permission:sedes.editar'])->group(function () {
        Route::get('edit-sede/{id}', [App\Http\Controllers\Admin\SedesController::class, 'edit'])->name('sedes.edit');
        Route::put('update-sede/{id}', [App\Http\Controllers\Admin\SedesController::class, 'update'])->name('sedes.update');
        Route::patch('cambiar-estado-sede/{id}/{estado}', [App\Http\Controllers\Admin\SedesController::class, 'cambiarEstado'])->name('sedes.cambiar-estado');
    });
    Route::middleware(['permission:sedes.eliminar'])->group(function () {
        Route::delete('delete-sede/{id}', [App\Http\Controllers\Admin\SedesController::class, 'destroy'])->name('sedes.destroy');
    });

    // ========================================
    // MÓDULO DE ÓRDENES (permission granular)
    // ========================================
    // Crear — ANTES de /{orden} para que /ordenes/create no sea capturado como wildcard
    Route::middleware(['permission:ordenes.crear'])->group(function () {
        Route::get('ordenes/create', [OrdenesController::class, 'create'])->name('ordenes.create');
        Route::post('ordenes', [OrdenesController::class, 'store'])->name('ordenes.store');
    });
    // Ver
    Route::middleware(['permission:ordenes.ver'])->group(function () {
        Route::get('ordenes/excel', [OrdenesController::class, 'excel'])->name('ordenes.excel');
        Route::get('ordenes/reclutadores', [OrdenesController::class, 'reclutadoresPorEmpresa'])->name('ordenes.reclutadores');
        Route::get('ordenes', [OrdenesController::class, 'index'])->name('ordenes.index');
        Route::get('ordenes/{orden}', [OrdenesController::class, 'show'])->name('ordenes.show');
        Route::get('ordenes/{orden}/pdf', [OrdenesController::class, 'pdf'])->name('ordenes.pdf');
        Route::get('ordenes/{orden}/pdf-informe', [OrdenesController::class, 'pdfInforme'])->name('ordenes.pdf-informe');
        Route::get('ordenes/{orden}/evaluados/{evaluado}/informe-word', [OrdenesController::class, 'informeWord'])->name('ordenes.informe-word');
        Route::post('evaluados/{evaluado}/firma-informe', [OrdenesController::class, 'guardarFirmaInforme'])->name('evaluados.firma-informe');
    });
    // Editar
    Route::middleware(['permission:ordenes.editar'])->group(function () {
        Route::get('ordenes/{orden}/edit', [OrdenesController::class, 'edit'])->name('ordenes.edit');
        Route::put('ordenes/{orden}', [OrdenesController::class, 'update'])->name('ordenes.update');
        Route::patch('ordenes/{orden}/cambiar-estado', [OrdenesController::class, 'cambiarEstado'])->name('ordenes.cambiar-estado');
        Route::patch('ordenes/{orden}/toggle-resultados-visibles', [OrdenesController::class, 'toggleResultadosVisibles'])->name('ordenes.toggle-resultados-visibles');
        Route::post('evaluados/{evaluado}/anexos-word', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'guardarAnexosWord'])->name('evaluados.anexos-word');
        Route::post('evaluados/{evaluado}/reenviar-correo', [OrdenesController::class, 'reenviarCorreo'])->name('evaluados.reenviar-correo');
        Route::patch('evaluados/{evaluado}/cambiar-estado', [OrdenesController::class, 'cambiarEstadoEvaluado'])->name('evaluados.cambiar-estado');
        Route::post('evaluados/{evaluado}/rehabilitar-cuestionario', [OrdenesController::class, 'rehabilitarCuestionario'])->name('evaluados.rehabilitar-cuestionario');
        Route::post('evaluados/{evaluado}/deshabilitar-cuestionario', [OrdenesController::class, 'deshabilitarCuestionario'])->name('evaluados.deshabilitar-cuestionario');
        Route::post('evaluados/{evaluado}/habilitar-enlace-formulario', [OrdenesController::class, 'habilitarEnlaceFormulario'])->name('evaluados.habilitar-enlace-formulario');
        Route::post('evaluados/{evaluado}/invalidar-enlace-formulario', [OrdenesController::class, 'invalidarEnlaceFormulario'])->name('evaluados.invalidar-enlace-formulario');
        Route::patch('evaluados/{evaluado}/motivo-hecho', [OrdenesController::class, 'actualizarMotivoHecho'])->name('evaluados.actualizar-motivo-hecho');
        Route::post('evaluados/{evaluado}/autoasignar-encargado', [OrdenesController::class, 'autoasignarEncargado'])->name('evaluados.autoasignar-encargado');
        Route::post('evaluados/{evaluado}/autoasignar-entrevistador', [OrdenesController::class, 'autoasignarEntrevistador'])->name('evaluados.autoasignar-entrevistador');
        Route::post('evaluados/{evaluado}/autoasignar-informe-final', [OrdenesController::class, 'autoasignarInformeFinalResponsable'])->name('evaluados.autoasignar-informe-final');
        Route::post('evaluados/{evaluado}/desasignar-encargado', [OrdenesController::class, 'desasignarEncargado'])->name('evaluados.desasignar-encargado');
        Route::post('evaluados/{evaluado}/desasignar-entrevistador', [OrdenesController::class, 'desasignarEntrevistador'])->name('evaluados.desasignar-entrevistador');
        Route::post('evaluados/{evaluado}/desasignar-informe-final', [OrdenesController::class, 'desasignarInformeFinalResponsable'])->name('evaluados.desasignar-informe-final');
    });
    // Eliminar
    Route::middleware(['permission:ordenes.eliminar'])->group(function () {
        Route::delete('ordenes/{orden}', [OrdenesController::class, 'destroy'])->name('ordenes.destroy');
    });
    Route::middleware(['role:admin'])->group(function () {
        Route::patch('ordenes/{orden}/archivar', [OrdenesController::class, 'archivar'])->name('ordenes.archivar');
    });

    // ========================================
    // DOCUMENTOS DE EVALUADOS (permission granular)
    // ========================================
    Route::middleware(['permission:documentos.ver'])->group(function () {
        Route::get('documentos-evaluado/{documento}/download', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'download'])->name('documentos-evaluado.download');
        Route::get('documentos-evaluado/{documento}/preview', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'preview'])->name('documentos-evaluado.preview');
    });
    Route::middleware(['permission:documentos.subir'])->group(function () {
        Route::post('documentos-evaluado', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'store'])->name('documentos-evaluado.store');
    });
    Route::middleware(['permission:documentos.verificar'])->group(function () {
        Route::patch('documentos-evaluado/{documento}/verificar', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'verificar'])->name('documentos-evaluado.verificar');
    });
    Route::middleware(['permission:documentos.eliminar'])->group(function () {
        Route::delete('documentos-evaluado/{documento}', [\App\Http\Controllers\Admin\DocumentosEvaluadoController::class, 'destroy'])->name('documentos-evaluado.destroy');
    });

    // ========================================
    // RESULTADOS (permission granular)
    // ========================================
    Route::middleware(['permission:resultados.ver'])->group(function () {
        Route::get('evaluados/{evaluado}/resultado-archivo/{tipo}/preview', [OrdenesController::class, 'previewResultadoArchivo'])->name('evaluados.preview-resultado-archivo');
        Route::get('evaluados/{evaluado}/resultado-archivo/{tipo}', [OrdenesController::class, 'descargarResultadoArchivo'])->name('evaluados.descargar-resultado-archivo');
    });
    Route::middleware(['permission:resultados.editar'])->group(function () {
        Route::post('evaluados/{evaluado}/resultado-archivo', [OrdenesController::class, 'subirResultadoArchivo'])->name('evaluados.subir-resultado-archivo');
    });
    Route::middleware(['permission:resultados.eliminar'])->group(function () {
        Route::delete('evaluados/{evaluado}/resultado-archivo/{tipo}', [OrdenesController::class, 'eliminarResultadoArchivo'])->name('evaluados.eliminar-resultado-archivo');
    });

    // ========================================
    // INFORME PRELIMINAR Y OBSERVACIÓN (permission granular)
    // ========================================
    Route::middleware(['permission:informe_preliminar.editar'])->group(function () {
        Route::patch('evaluados/{evaluado}/informe-preliminar', [OrdenesController::class, 'guardarInformePreliminar'])->name('evaluados.guardar-informe-preliminar');
        Route::post('evaluados/{evaluado}/asistente-preliminar', [App\Http\Controllers\Admin\AsistenteRedaccionController::class, 'preliminar'])->name('evaluados.asistente-preliminar');
    });
    Route::middleware(['permission:observacion.editar'])->group(function () {
        Route::patch('evaluados/{evaluado}/observacion', [OrdenesController::class, 'actualizarObservacion'])->name('evaluados.actualizar-observacion');
        Route::patch('evaluados/{evaluado}/observacion/{entrada}', [OrdenesController::class, 'corregirObservacion'])->name('evaluados.corregir-observacion');
        Route::patch('evaluados/{evaluado}/observacion-inicial', [OrdenesController::class, 'corregirObservacionInicial'])->name('evaluados.corregir-observacion-inicial');
    });

    // Notificaciones
    Route::get('notificaciones', [\App\Http\Controllers\NotificacionesController::class, 'index'])->name('notificaciones.index');
    Route::get('notificaciones/centro', [\App\Http\Controllers\NotificacionesController::class, 'centro'])->name('notificaciones.centro');
    Route::patch('notificaciones/{id}/leer', [\App\Http\Controllers\NotificacionesController::class, 'marcarLeida'])->name('notificaciones.leer');
    Route::post('notificaciones/leer-todas', [\App\Http\Controllers\NotificacionesController::class, 'marcarTodasLeidas'])->name('notificaciones.leer-todas');

    // Rutas para diferentes tipos de usuario con middleware específico
    Route::middleware(['role:admin,repro'])->group(function () {
        // Solo admin y repro pueden acceder a todas las órdenes y estadísticas
        Route::get('ordenes-resumen', [OrdenesController::class, 'resumen'])->name('ordenes.resumen');
    });

    // ========================================
    // MÓDULO DE REPORTES
    // ========================================
    Route::prefix('reportes')->name('reportes.')->group(function () {
        // Reporte de Evaluaciones - Disponible para todos los usuarios autenticados
        Route::get('evaluaciones', [App\Http\Controllers\Admin\ReportesController::class, 'evaluaciones'])->name('evaluaciones');
        Route::get('evaluaciones/pdf', [App\Http\Controllers\Admin\ReportesController::class, 'evaluacionesPdf'])->name('evaluaciones.pdf');
        Route::get('evaluaciones/excel', [App\Http\Controllers\Admin\ReportesController::class, 'evaluacionesExcel'])->name('evaluaciones.excel');

        // Reporte de Empresas - Solo para admin y repro con permiso
        Route::middleware(['permission:reportes.ver', 'role:admin,repro'])->group(function () {
            Route::get('empresas', [App\Http\Controllers\Admin\ReportesController::class, 'empresas'])->name('empresas');
            Route::get('empresas/pdf', [App\Http\Controllers\Admin\ReportesController::class, 'empresasPdf'])->name('empresas.pdf');
            Route::get('empresas/excel', [App\Http\Controllers\Admin\ReportesController::class, 'empresasExcel'])->name('empresas.excel');
        });
    });

    // ========================================
    // ADMINISTRACIÓN DE CUESTIONARIOS (ACCESO POR PERMISOS)
    // ========================================
    Route::prefix('cuestionarios')->name('admin.cuestionarios.')->group(function () {
        // historial-dpi debe registrarse ANTES del wildcard /{cuestionario}
        Route::middleware(['permission:historial_dpi.ver'])->group(function () {
            Route::get('/historial-dpi', [App\Http\Controllers\Admin\CuestionariosController::class, 'historialDpi'])->name('historial-dpi');
        });
        Route::middleware(['permission:cuestionarios.ver'])->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\CuestionariosController::class, 'index'])->name('index');
            Route::get('/{cuestionario}', [App\Http\Controllers\Admin\CuestionariosController::class, 'show'])->name('show');
            Route::get('/{cuestionario}/pdf', [App\Http\Controllers\Admin\CuestionariosController::class, 'generarPDF'])->name('pdf');
            Route::get('/{cuestionario}/pdf-autorizacion', [App\Http\Controllers\Admin\CuestionariosController::class, 'generarPdfAutorizacion'])->name('pdf-autorizacion');
            Route::get('/{cuestionario}/foto-candidato', [App\Http\Controllers\Admin\CuestionariosController::class, 'fotoCandidato'])->name('foto-candidato');
        });
        Route::middleware(['permission:evaluaciones.editar'])->group(function () {
            Route::post('/{cuestionario}/asistente-redaccion', [App\Http\Controllers\Admin\AsistenteRedaccionController::class, 'generar'])->name('asistente-redaccion');
            Route::post('/{cuestionario}/asistente-redaccion/aceptar', [App\Http\Controllers\Admin\AsistenteRedaccionController::class, 'aceptar'])->name('asistente-redaccion.aceptar');
            Route::get('/{cuestionario}/editar', [App\Http\Controllers\Admin\CuestionariosController::class, 'edit'])->name('edit');
            Route::put('/{cuestionario}', [App\Http\Controllers\Admin\CuestionariosController::class, 'update'])->name('update');
            Route::post('/{cuestionario}/completar', [App\Http\Controllers\Admin\CuestionariosController::class, 'marcarCompleto'])->name('completar');
            Route::get('/{cuestionario}/informe-word-borrador', [App\Http\Controllers\Admin\CuestionariosController::class, 'informeWordBorrador'])->name('informe-word-borrador');
            Route::get('/{cuestionario}/informe-word-preview', [App\Http\Controllers\Admin\CuestionariosController::class, 'informeWordPreview'])->name('informe-word-preview');
            Route::get('/{cuestionario}/informe-final-preview', [App\Http\Controllers\Admin\CuestionariosController::class, 'informeFinalPreview'])->name('informe-final-preview');
        });
    });

    // ========================================
    // MÓDULO EMPRESA (USUARIOS TIPO EMPRESA)
    // ========================================
    Route::middleware(['role:empresa'])->prefix('empresa')->name('empresa.')->group(function () {
            // Listado de órdenes para empresa
            Route::get('ordenes', [EmpresaController::class, 'indexOrdenesEmpresa'])->name('ordenes.index');
        // Mi Empresa
        Route::get('mi-empresa', [EmpresaController::class, 'miEmpresa'])->name('mi-empresa');
        Route::get('mi-empresa/editar', [EmpresaController::class, 'editarEmpresa'])->name('mi-empresa.edit');
        Route::put('mi-empresa', [EmpresaController::class, 'actualizarEmpresa'])->name('mi-empresa.update');

        // Usuarios de empresa (solo usuario principal)
        Route::get('usuarios', [EmpresaController::class, 'usuarios'])->name('usuarios');
        Route::get('usuarios/crear', [EmpresaController::class, 'crearUsuario'])->name('usuarios.create');
        Route::post('usuarios', [EmpresaController::class, 'guardarUsuario'])->name('usuarios.store');
        Route::get('usuarios/{usuario}/editar', [EmpresaController::class, 'editarUsuario'])->name('usuarios.edit');
        Route::put('usuarios/{usuario}', [EmpresaController::class, 'actualizarUsuario'])->name('usuarios.update');
        Route::delete('usuarios/{usuario}', [EmpresaController::class, 'eliminarUsuario'])->name('usuarios.destroy');

        // Órdenes (solo lectura para empresa)
        Route::get('ordenes/{orden}', [EmpresaController::class, 'verOrden'])->name('ordenes.show');
        // Sedes REPRO (info de contacto para empresa)
        Route::get('sedes-repro', [EmpresaController::class, 'sedesRepro'])->name('sedes-repro');
        // Cuestionarios (solo lectura)
            Route::get('cuestionarios', [EmpresaController::class, 'cuestionarios'])->name('cuestionarios');
            Route::get('cuestionarios/{evaluado}', [EmpresaController::class, 'verCuestionario'])->name('cuestionarios.show');
            Route::get('cuestionarios/{evaluado}/pdf', [EmpresaController::class, 'generarPDFCuestionarioEmpresa'])->name('cuestionarios.pdf');
            Route::get('cuestionarios/{evaluado}/pdf-autorizacion', [EmpresaController::class, 'generarPdfAutorizacionEmpresa'])->name('cuestionarios.pdf-autorizacion');
    });
});

// Ruta de cambio de contraseña disponible para todos los usuarios autenticados
Route::post('change-password', [UsersController::class, 'changePassword'])
    ->middleware(['auth']);

// Ruta para el cierre de sesión
Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect('/');
})->name('logout');

// ========================================
// RUTAS PÚBLICAS DE CUESTIONARIOS (SIN AUTENTICACIÓN)
// ========================================

Route::prefix('cuestionario')->name('cuestionario.')->middleware('throttle:60,1')->group(function () {
    Route::get('/ayuda', [CuestionarioAyudaController::class, 'index'])->name('ayuda');

    // Acceso inicial con token
    Route::get('/{token}', [CuestionarioController::class, 'mostrar'])->name('mostrar');

    // Verificación de identidad
    Route::post('/{token}/verificar', [CuestionarioController::class, 'verificarIdentidad'])->name('verificar');

    // Instrucciones obligatorias (E1.6)
    Route::get('/{token}/instrucciones', [CuestionarioController::class, 'instrucciones'])->name('instrucciones');
    Route::post('/{token}/aceptar-instrucciones', [CuestionarioController::class, 'aceptarInstrucciones'])->name('aceptar-instrucciones');

    // Términos y condiciones (autorización)
    Route::get('/{token}/terminos', [CuestionarioController::class, 'terminos'])->name('terminos');
    Route::post('/{token}/aceptar-terminos', [CuestionarioController::class, 'aceptarTerminos'])->name('aceptar-terminos');

    Route::get('/{token}/infornet', [CuestionarioController::class, 'infornet'])->name('infornet');
    Route::post('/{token}/aceptar-infornet', [CuestionarioController::class, 'aceptarInfornet'])->name('aceptar-infornet');

    // Navegación por secciones
    Route::get('/{token}/seccion/{numero}', [CuestionarioController::class, 'seccion'])
        ->name('seccion')
        ->where('numero', '[0-9]+');

    Route::post('/{token}/seccion/{numero}', [CuestionarioController::class, 'guardarSeccion'])
        ->name('guardar-seccion')
        ->where('numero', '[0-9]+');

    Route::post('/{token}/seccion/{numero}/autosave', [CuestionarioController::class, 'autosaveSeccion'])
        ->name('autosave-seccion')
        ->where('numero', '[0-9]+');

    Route::get('/{token}/foto-candidato', [CuestionarioController::class, 'fotoCandidato'])
        ->name('foto-candidato');

    // Finalización y firma
    Route::get('/{token}/finalizar', [CuestionarioController::class, 'finalizar'])->name('finalizar');
    Route::post('/{token}/completar', [CuestionarioController::class, 'completar'])->name('completar');

    // Subida de documentos por evaluado
    Route::post('/{token}/subir-documento', [CuestionarioController::class, 'subirDocumento'])->name('subir-documento');

    // Página de completado (detalle con firma, print)
    Route::get('/{token}/completado', [CuestionarioController::class, 'completado'])->name('completado');

    // Vista de estado del proceso — timeline simplificado para el candidato
    Route::get('/{token}/estado', [CuestionarioController::class, 'estadoCandidato'])->name('estado');
});
