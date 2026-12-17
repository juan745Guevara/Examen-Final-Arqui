<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * No se siembran datos de inventario: store.fdb ya los contiene y los usuarios
     * son los del sistema anterior (FBUSERSV4). Solo se agrega el usuario de prueba ALMACEN.
     */
    public function run(): void
    {
        $this->call(UsuarioAlmacenSeeder::class);
    }
}
