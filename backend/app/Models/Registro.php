<?php

namespace App\Models;

use App\Models\Concerns\SoloLectura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabla REGISTRO: movimientos (líneas de compras, ventas, asientos).
 *
 * - ULINK apunta a CUENTAS.LINK (la cuenta o producto afectado).
 * - DUAL agrupa las líneas de una misma operación; la cabecera tiene DUAL = NOREG.
 * - NUMOP es el número de documento (p. ej. F171-10).
 *
 * @property int $NOREG
 * @property ?string $ULINK
 * @property ?int $DUAL
 */
class Registro extends FirebirdModel
{
    use SoloLectura;

    protected $table = 'REGISTRO';

    protected $primaryKey = 'NOREG';

    protected $keyType = 'int';

    protected $casts = [
        'NOREG' => 'integer',
        'DUAL' => 'integer',
        'TIPO_SESION' => 'integer',
        'FECHA' => 'date',
    ];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'ULINK', 'LINK');
    }

    /** Todas las líneas de la misma operación (incluida la cabecera). */
    public function operacion(): HasMany
    {
        return $this->hasMany(Registro::class, 'DUAL', 'DUAL');
    }

    public function scopeEntreFechas(Builder $query, ?string $desde, ?string $hasta): Builder
    {
        return $query
            ->when($desde, fn (Builder $q) => $q->where('FECHA', '>=', $desde))
            ->when($hasta, fn (Builder $q) => $q->where('FECHA', '<=', $hasta));
    }

    public function scopeBuscar(Builder $query, ?string $texto): Builder
    {
        $texto = trim((string) $texto);

        return $texto === '' ? $query : $query->whereRaw('"DETALLE" CONTAINING ?', [$texto]);
    }

    public function scopeDocumento(Builder $query, ?string $numop): Builder
    {
        $numop = trim((string) $numop);

        return $numop === '' ? $query : $query->where('NUMOP', $numop);
    }

    /**
     * Filtra por tipo de sesión incluyendo sus variantes por punto de venta:
     * 2 (venta) también trae 20–29 (venta en PV 0–9). El 0 (sistema) es exacto.
     */
    public function scopeTipoSesion(Builder $query, ?int $tipo): Builder
    {
        if ($tipo === null) {
            return $query;
        }

        if ($tipo === 0 || $tipo >= 10) {
            return $query->where('TIPO_SESION', $tipo);
        }

        return $query->where(fn (Builder $q) => $q
            ->where('TIPO_SESION', $tipo)
            ->orWhereBetween('TIPO_SESION', [$tipo * 10, $tipo * 10 + 9]));
    }

    /** Más recientes primero. */
    public function scopeRecientes(Builder $query): Builder
    {
        return $query->orderByDesc('FECHA')->orderByDesc('NOREG');
    }
}
