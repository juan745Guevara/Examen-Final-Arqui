<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crea el usuario ADMIN. Se puede ejecutar varias veces: si ya existe, no cambia su clave.
 * Cambia la clave inicial después del primer ingreso.
 */
class AdminSeeder extends Seeder
{
    public const USUARIO = 'ADMIN';

    public const CLAVE_INICIAL = 'Abcd1234$';

    public function run(): void
    {
        User::firstOrCreate(
            ['username' => self::USUARIO],
            ['name' => 'Administrador', 'password' => self::CLAVE_INICIAL],
        );
    }
}
