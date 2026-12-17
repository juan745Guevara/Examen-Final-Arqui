<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * No se siembran datos de inventario: store.fdb ya los contiene y los usuarios
     * son los del sistema anterior (FBUSERSV4).
     */
    public function run(): void
    {
        // El usuario de prueba ALMACEN se crea solo en la copia de pruebas, nunca en la base del cliente:
        //   php artisan db:seed --class=UsuarioAlmacenSeeder
    }
}
