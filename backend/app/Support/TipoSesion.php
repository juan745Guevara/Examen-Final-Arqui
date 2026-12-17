<?php

namespace App\Support;

/**
 * Nombre legible de REGISTRO.TIPO_SESION.
 * Con dos dígitos, la decena es el tipo y la unidad el punto de venta: 21 = venta en PV 1.
 */
class TipoSesion
{
    public const NOMBRES = [
        0 => 'Sistema',
        1 => 'Caja',
        2 => 'Venta',
        3 => 'Almacén',
        4 => 'Servicios inicial',
        5 => 'Liquidación',
        7 => 'Carga inicial',
    ];

    public static function etiqueta(?int $codigo): string
    {
        if ($codigo === null) {
            return '';
        }

        if ($codigo < 10) {
            return self::NOMBRES[$codigo] ?? "Tipo {$codigo}";
        }

        $tipo = intdiv($codigo, 10);
        $puntoVenta = $codigo % 10;

        return (self::NOMBRES[$tipo] ?? "Tipo {$tipo}")." (punto de venta {$puntoVenta})";
    }
}
