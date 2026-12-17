<?php

namespace App\Models;

use App\Models\Concerns\SoloLectura;
use App\Support\Rol;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;

/**
 * Usuario del sistema legacy (tabla FBUSERSV4), usado para el login web.
 *
 * - NICK es la PK y el usuario; CLAVE va cifrada con App\Support\CifradoLegacy.
 * - CATEGORIA define el rol (ver App\Support\Rol).
 * - Solo lectura: el web no crea ni modifica usuarios del sistema anterior.
 *
 * @property string $NICK
 * @property ?string $CATEGORIA
 * @property ?string $CLAVE
 * @property-read string $username
 * @property-read string $nombre
 * @property-read ?string $rol
 */
class UsuarioLegacy extends FirebirdModel implements AuthenticatableContract
{
    use Authenticatable, SoloLectura;

    protected $table = 'FBUSERSV4';

    protected $primaryKey = 'NICK';

    protected $keyType = 'string';

    protected $hidden = ['CLAVE'];

    public function getAuthPasswordName(): string
    {
        return 'CLAVE';
    }

    /** FBUSERSV4 no tiene columna para "recordar sesión". */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** Mismo nombre que usaba el login anterior: REGISTRO.NICK y CODIGO_VENDEDOR. */
    public function getUsernameAttribute(): string
    {
        return trim((string) $this->NICK);
    }

    public function getNombreAttribute(): string
    {
        $nombre = trim(implode(' ', array_filter([
            trim((string) ($this->attributes['NOMBRE'] ?? '')),
            trim((string) ($this->attributes['APELLIDOPAT'] ?? '')),
        ])));

        return $nombre !== '' ? $nombre : $this->username;
    }

    public function getRolAttribute(): ?string
    {
        return Rol::deCategoria($this->CATEGORIA);
    }

    /** ADMIN tiene todos los roles; los demás solo el suyo. */
    public function tieneRol(string ...$roles): bool
    {
        $rol = $this->rol;

        return $rol === Rol::ADMIN || ($rol !== null && in_array($rol, $roles, true));
    }

    /** Pantalla a la que va después del login. */
    public function rutaInicio(): string
    {
        return $this->rol === Rol::ADMIN ? route('cuentas.index') : route('almacen.create');
    }
}
