<?php

namespace App\Services\Almacen;

use App\Models\Cuenta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Buscador de productos del legacy (docs/legacy/Buscador.jpg), común a entradas/salidas y traslados.
 *
 * - Combo Almacén/Sucursal: productos hijos del almacén (CUENTAS.ULINK = almacén, ESPRODUCTO = 1).
 * - Texto con términos separados por ';': TODOS deben cumplirse. Cada término se busca en DETALLE
 *   (CONTAINING, sin distinguir mayúsculas) o debe ser igual al código de barras (PRODUCTO).
 *   Ej.: "ajinomen;Gallina" → DETALLE CONTAINING 'ajinomen' AND DETALLE CONTAINING 'Gallina'.
 */
class BuscarProductos
{
    /** Máximo de términos separados por ';'. */
    public const MAX_TERMINOS = 10;

    /** Máximo de filas devueltas. */
    public const LIMITE = 50;

    /** Almacenes: cuentas hijas de la cuenta raíz (208). */
    public function almacenes(): Collection
    {
        return Cuenta::query()
            ->select(['LINK', 'DETALLE'])
            ->where('ULINK', config('inventario.cuenta_almacenes'))
            ->orderBy('LINK')
            ->get()
            ->map(fn (Cuenta $c) => ['LINK' => trim((string) $c->LINK), 'DETALLE' => trim((string) $c->DETALLE)]);
    }

    public function esAlmacen(string $almacen): bool
    {
        return Cuenta::query()
            ->where('ULINK', config('inventario.cuenta_almacenes'))
            ->where('LINK', $almacen)
            ->exists();
    }

    /**
     * @return Collection<int, array{NOREG: int, LINK: string, PRODUCTO: string, DETALLE: string, PU: float, PV: float, CANTIDAD: float, UNIDAD: string, PC: float}>
     */
    public function buscar(string $almacen, string $texto): Collection
    {
        $terminos = self::terminos($texto);

        if ($terminos === []) {
            return collect();
        }

        return Cuenta::query()
            ->select(['NOREG', 'LINK', 'PRODUCTO', 'DETALLE', 'PU', 'PV', 'CANTIDAD', 'UNIDAD', 'PC'])
            ->where('ULINK', $almacen)
            ->where('ESPRODUCTO', Cuenta::TIPO_PRODUCTO)
            ->where(function (Builder $q) use ($terminos) {
                foreach ($terminos as $termino) {
                    $q->where(fn (Builder $t) => $t
                        ->whereRaw('"DETALLE" CONTAINING ?', [$termino])
                        // Firebird lanza "string right truncation" si el parámetro es más largo que la columna.
                        ->when(mb_strlen($termino) <= Cuenta::LARGO_PRODUCTO, fn (Builder $t) => $t->orWhere('PRODUCTO', $termino)));
                }
            })
            ->orderBy('DETALLE')
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (Cuenta $c) => [
                'NOREG' => (int) $c->NOREG,
                'LINK' => trim((string) $c->LINK),
                'PRODUCTO' => trim((string) $c->PRODUCTO),
                'DETALLE' => trim((string) $c->DETALLE),
                'PU' => (float) $c->PU, // precio de venta: columna PU del buscador legacy (Buscador.jpg)
                'PV' => (float) $c->PV,
                'CANTIDAD' => (float) $c->CANTIDAD,
                'UNIDAD' => trim((string) $c->UNIDAD),
                'PC' => (float) $c->PC,
            ]);
    }

    /** Divide el texto por ';', quita espacios y términos vacíos o repetidos. */
    public static function terminos(string $texto): array
    {
        $terminos = array_map('trim', explode(';', $texto));
        $terminos = array_values(array_unique(array_filter($terminos, fn (string $t) => $t !== '')));

        return array_slice($terminos, 0, self::MAX_TERMINOS);
    }
}
