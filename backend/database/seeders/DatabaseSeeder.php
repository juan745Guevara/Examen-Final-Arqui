<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * No se siembran datos de inventario: store.fdb ya los contiene.
     * Solo se crea el usuario administrador para ingresar al sistema.
     */
    public function run(): void
    {
        $this->call(AdminSeeder::class);
    }
}
