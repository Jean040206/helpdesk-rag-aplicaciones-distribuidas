<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AsistenteRagController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BaseConocimientoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentoKbController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::resource('tickets', TicketController::class);

    Route::post('/tickets/{ticket}/asignar', [TicketController::class, 'assign'])
        ->name('tickets.assign');
    Route::post('/tickets/{ticket}/estado', [TicketController::class, 'updateStatus'])
        ->name('tickets.status');
    Route::post('/tickets/{ticket}/seguimiento', [TicketController::class, 'comment'])
        ->name('tickets.comment');
    Route::get('/tickets/{ticket}/evidencias/{evidencia}', [TicketController::class, 'downloadEvidence'])
        ->name('tickets.evidence.download');

    Route::post('/tickets/{ticket}/rag', [AsistenteRagController::class, 'generate'])
        ->middleware('throttle:6,1')
        ->name('tickets.rag.generate');
    Route::post('/tickets/{ticket}/rag/{evaluacion}/decision', [AsistenteRagController::class, 'decide'])
        ->name('tickets.rag.decision');
    Route::post('/tickets/{ticket}/rag/{evaluacion}/aplicar', [AsistenteRagController::class, 'apply'])
        ->name('tickets.rag.apply');

    Route::get('/rag/evaluaciones', [AsistenteRagController::class, 'index'])
        ->name('rag.index');
    Route::get('/rag/evaluaciones/{evaluacion}', [AsistenteRagController::class, 'show'])
        ->name('rag.show');

    Route::get('/kb/importar', [DocumentoKbController::class, 'create'])
        ->name('kb.importar');
    Route::post('/kb/importar', [DocumentoKbController::class, 'preview'])
        ->name('kb.importar.preview');
    Route::post('/kb/importar/confirmar', [DocumentoKbController::class, 'confirm'])
        ->name('kb.importar.confirm');
    Route::get('/kb/{articulo}/documento', [DocumentoKbController::class, 'download'])
        ->name('kb.documento.download');

    Route::resource('kb', BaseConocimientoController::class)
        ->parameters(['kb' => 'articulo']);

    Route::get('/admin', [AdminController::class, 'index'])
        ->middleware('role:Administrador')
        ->name('admin.index');

    Route::get('/admin/auditoria', [AuditoriaController::class, 'index'])
        ->middleware('role:Administrador')
        ->name('admin.auditoria.index');

    Route::middleware('role:Administrador')
        ->prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/usuarios/crear', [UsuarioController::class, 'create'])->name('usuarios.create');
            Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
            Route::get('/usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
            Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
            Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'toggle'])->name('usuarios.toggle');

            Route::get('/servicios', [ServicioController::class, 'index'])->name('servicios.index');
            Route::get('/servicios/crear', [ServicioController::class, 'create'])->name('servicios.create');
            Route::post('/servicios', [ServicioController::class, 'store'])->name('servicios.store');
            Route::get('/servicios/{servicio}/editar', [ServicioController::class, 'edit'])->name('servicios.edit');
            Route::put('/servicios/{servicio}', [ServicioController::class, 'update'])->name('servicios.update');
            Route::patch('/servicios/{servicio}/estado', [ServicioController::class, 'toggle'])->name('servicios.toggle');
        });
});
