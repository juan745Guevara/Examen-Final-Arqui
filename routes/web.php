<?php

use App\Http\Controllers\AjusteStockController;
use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\MovimientoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\TrasladoController;
use Illuminate\Support\Facades\Route;

// Ingreso: solo para quienes no han iniciado sesión.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// Todo el sistema de inventarios requiere sesión iniciada (usuarios de FBUSERSV4).
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Rol ADMIN: acceso a todo.
    Route::middleware('rol:admin')->group(function () {
        Route::get('/', [EstadoController::class, 'index'])->name('estado');
        Route::get('/estado', [EstadoController::class, 'json'])->name('estado.json');

        Route::get('/cuentas', [CuentaController::class, 'index'])->name('cuentas.index');
        Route::get('/cuentas/{cuenta}', [CuentaController::class, 'show'])->whereNumber('cuenta')->name('cuentas.show');

        Route::get('/registros', [RegistroController::class, 'index'])->name('registros.index');
        Route::get('/registros/{registro}', [RegistroController::class, 'show'])->whereNumber('registro')->name('registros.show');
    });

    // Rol ALMACEN (y ADMIN): ajuste de stock, traslados y almacenes (entradas/salidas).
    // Las rutas de traslados se agregan aquí cuando exista su controlador.
    Route::middleware('rol:almacen')->group(function () {
        Route::get('/almacen/nuevo', [AlmacenController::class, 'create'])->name('almacen.create');
        Route::get('/almacen/productos', [AlmacenController::class, 'buscar'])->name('almacen.buscar');
        Route::post('/almacen', [AlmacenController::class, 'store'])->name('almacen.store');

        Route::get('/ajuste-stock', [AjusteStockController::class, 'index'])->name('ajuste.index');
        Route::get('/ajuste-stock/productos', [AjusteStockController::class, 'productos'])->name('ajuste.productos');
        Route::post('/ajuste-stock', [AjusteStockController::class, 'store'])->name('ajuste.store');

        // Entradas y salidas (formSalidas): API JSON para la vista.
        Route::get('/movimientos/nuevo', [MovimientoController::class, 'create'])->name('movimientos.create');
        Route::get('/movimientos/tipos', [MovimientoController::class, 'tipos'])->name('movimientos.tipos');
        Route::post('/movimientos', [MovimientoController::class, 'store'])->name('movimientos.store');

        // Traslados entre almacenes (formTraslados): API JSON para la vista.
        Route::get('/traslados/nuevo', [TrasladoController::class, 'create'])->name('traslados.create');
        Route::post('/traslados', [TrasladoController::class, 'store'])->name('traslados.store');

        // Buscador modal (Buscador.jpg): almacenes y productos con términos separados por ';'.
        Route::get('/almacenes', [ProductoController::class, 'almacenes'])->name('almacenes.index');
        Route::get('/productos/buscar', [ProductoController::class, 'buscar'])->name('productos.buscar');
    });
});
