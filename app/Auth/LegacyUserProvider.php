<?php

namespace App\Auth;

use App\Models\UsuarioLegacy;
use App\Support\CifradoLegacy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Proveedor de usuarios sobre FBUSERSV4 con el cifrado del sistema anterior (no bcrypt).
 * Registrado como driver "legacy" en AppServiceProvider y usado en config/auth.php.
 */
class LegacyUserProvider implements UserProvider
{
    /** Largo de FBUSERSV4.NICK: Firebird falla con "string right truncation" si el parámetro es mayor. */
    public const LARGO_NICK = 32;

    public function retrieveById($identifier): ?UsuarioLegacy
    {
        return $this->buscar((string) $identifier);
    }

    /** FBUSERSV4 no guarda token de "recordar sesión". */
    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void
    {
        // Sin columna para el token: no se escribe nada en la base legacy.
    }

    public function retrieveByCredentials(array $credentials): ?UsuarioLegacy
    {
        return $this->buscar((string) ($credentials['username'] ?? ''));
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        return CifradoLegacy::coincide((string) ($credentials['password'] ?? ''), $user->getAuthPassword());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // La clave es la del sistema anterior: nunca se re-cifra ni se cambia.
    }

    /** El usuario no distingue mayúsculas, como en el sistema anterior. */
    private function buscar(string $nick): ?UsuarioLegacy
    {
        $nick = mb_strtoupper(trim($nick));

        if ($nick === '' || mb_strlen($nick) > self::LARGO_NICK) {
            return null;
        }

        return UsuarioLegacy::query()->whereRaw('UPPER(TRIM("NICK")) = ?', [$nick])->first();
    }
}
