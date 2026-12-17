<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios del sistema de inventarios (autenticación de Laravel).
 *
 * En Firebird 2.5 el id autoincremental se crea como generador GEN_USERS_ID + trigger
 * TRG_USERS_ID_BI (ver App\Database\Schema\FirebirdSchemaGrammar).
 * La tabla queda con nombre en minúsculas ("users"); no choca con las tablas de store.fdb.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // Mismo largo que REGISTRO.NICK: el usuario se graba como NICK en los movimientos.
            $table->string('username', 32)->unique();
            $table->string('name', 100);
            $table->string('email', 150)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
