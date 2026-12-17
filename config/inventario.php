<?php

/*
| Reglas para grabar movimientos de almacén en REGISTRO, copiadas del sistema actual.
*/
return [

    // Cuenta contrapartida de salidas y sobrantes (CUENTAS.LINK 5932 = "Utilidades Empresa").
    'cuenta_contrapartida' => env('INVENTARIO_CUENTA_CONTRAPARTIDA', '5932'),

    // Cuenta raíz de almacenes/sucursales: sus hijas son los almacenes (20801 Market Campo Verde).
    'cuenta_almacenes' => env('INVENTARIO_CUENTA_ALMACENES', '208'),

    // Generador de NOREG (y de DUAL) de REGISTRO.
    'generador' => 'GENNROREG',

    // Valores fijos de cada línea.
    'tipo_sesion' => 3,      // 3 = almacén
    'turno' => -1,
    'tipo_operacion' => 0,   // sistema solo de inventarios: sin afectación SUNAT

    // El sistema actual permite stock negativo; aquí se bloquea salvo que se habilite.
    'permitir_stock_negativo' => (bool) env('INVENTARIO_PERMITIR_STOCK_NEGATIVO', false),

    // Máximo de productos por operación.
    'max_productos' => 100,

    /*
    | Ajuste de stock por conteo físico (pantalla /ajuste-stock).
    | Solo productos hijos de la cuenta de stock; contrapartida "Sobrante y faltante".
    | DUAL = NOREG de la primera línea generada en la operación.
    */
    'ajuste' => [
        'cuenta_stock' => env('INVENTARIO_AJUSTE_CUENTA_STOCK', '20801'),
        'cuenta_contrapartida' => env('INVENTARIO_AJUSTE_CONTRAPARTIDA', '3707'),
    ],

    /*
    | Entradas y salidas (POST /movimientos, formato de docs/legacy/salidas.xlsx).
    | Tipos del combo "Detalle Mov.": clave => etiqueta (inicio de DETALLE) y cuenta contrapartida (CUENTAS.LINK).
    | Cada tipo sirve para entrada y para salida (la vista elige el sentido). Todas las cuentas existen en CUENTAS
    | (hijas de 5931 Gastos Empresa, salvo 5932 Utilidades Empresa, que usa el legacy para sobrantes y faltantes).
    | Para agregar un tipo basta con sumar una entrada aquí.
    */
    'movimientos' => [
        'merma' => ['etiqueta' => 'Merma', 'cuenta' => '593109'],          // 593109 Mermas
        'descuento' => ['etiqueta' => 'Descuento', 'cuenta' => '593108'],  // 593108 Descuentos Productos
        'insumos' => ['etiqueta' => 'Insumos', 'cuenta' => '593112'],      // 593112 Insumos para Preparacion
        'otros' => ['etiqueta' => 'Otros gastos', 'cuenta' => '593101'],   // 593101 Otros Gastos
        'sobrante' => ['etiqueta' => 'Sobrantes', 'cuenta' => '5932'],     // 5932 Utilidades Empresa (como el legacy)
    ],

    /*
    | Traslados entre productos/almacenes (POST /traslados, formato de docs/legacy/traslados.xlsx).
    | Tres líneas con DUAL = NOREG de la primera.
    */
    'traslados' => [
        'tipo_sesion' => 30,
        'igv' => '0.18',
    ],

    /*
    | Roles del login (FBUSERSV4.CATEGORIA, sin distinguir mayúsculas). Varias categorías separadas por coma.
    | admin: todo. almacen: solo ajuste de stock, traslados y almacenes (entradas/salidas).
    | Cualquier otra categoría no puede ingresar al sistema web.
    */
    'roles' => [
        'admin' => explode(',', env('ROLES_ADMIN', 'ADMIN')),
        'almacen' => explode(',', env('ROLES_ALMACEN', 'ALMACEN')),
    ],
];
