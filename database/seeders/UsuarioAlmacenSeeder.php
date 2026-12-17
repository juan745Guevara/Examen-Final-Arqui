<?php

namespace Database\Seeders;

use App\Support\CifradoLegacy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Crea en FBUSERSV4 el usuario de prueba con rol ALMACEN (la base del cliente no trae ninguno).
 * La clave se guarda cifrada con el algoritmo legacy (docs/legacy/cifrado.pas), no con bcrypt.
 * Se puede ejecutar varias veces: si el usuario ya existe, no hace nada.
 *
 * Uso (solo en la copia de la base, nunca en la del cliente):
 *   php artisan db:seed --class=UsuarioAlmacenSeeder
 * Usuario: ALMACEN.PRUEBA   Clave: Bodega2025
 */
class UsuarioAlmacenSeeder extends Seeder
{
    public const USUARIO = 'ALMACEN.PRUEBA';

    public const CLAVE = 'Bodega2025';

    public function run(): void
    {
        $firebird = DB::connection('firebird');

        if ($firebird->table('FBUSERSV4')->where('NICK', self::USUARIO)->exists()) {
            $this->command?->info(self::USUARIO.' ya existe.');

            return;
        }

        $firebird->table('FBUSERSV4')->insert([
            'NICK' => self::USUARIO,
            'CATEGORIA' => 'ALMACEN',
            'CLAVE' => CifradoLegacy::encriptar(self::CLAVE),
            'NOMBRE' => 'Usuario',
            'APELLIDOPAT' => 'Almacen Prueba',
        ]);

        $this->command?->info('Usuario '.self::USUARIO.' creado (clave '.self::CLAVE.').');
    }
}
