<?php

namespace App\Support;

/**
 * Roles del sistema web, tomados de FBUSERSV4.CATEGORIA.
 *
 * - admin: acceso a todo.
 * - almacen: solo ajuste de stock, traslados y almacenes (entradas/salidas).
 *
 * Qué valores de CATEGORIA corresponden a cada rol se configura en config/inventario.php
 * (roles.admin / roles.almacen), por si el sistema legacy usa otros nombres.
 */
final class Rol
{
    public const ADMIN = 'admin';

    public const ALMACEN = 'almacen';

    /** Rol web de una CATEGORIA legacy, o null si no tiene acceso. */
    public static function deCategoria(?string $categoria): ?string
    {
        $categoria = mb_strtoupper(trim((string) $categoria));

        if ($categoria === '') {
            return null;
        }

        foreach ([self::ADMIN, self::ALMACEN] as $rol) {
            $categorias = array_map(
                fn ($c) => mb_strtoupper(trim($c)),
                (array) config("inventario.roles.$rol", [])
            );

            if (in_array($categoria, $categorias, true)) {
                return $rol;
            }
        }

        return null;
    }
}
