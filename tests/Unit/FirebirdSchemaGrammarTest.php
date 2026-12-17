<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * SQL que genera la gramática de esquema propia (sin ejecutarlo; la conexión PDO es diferida).
 */
class FirebirdSchemaGrammarTest extends TestCase
{
    private function sql(string $tabla, \Closure $definicion, string $accion = 'create'): array
    {
        $conexion = DB::connection('firebird');
        $conexion->getSchemaBuilder(); // inicializa la gramática de esquema, como hace Schema::create()

        $blueprint = new Blueprint($conexion, $tabla, $definicion);
        $blueprint->{$accion}();

        return $blueprint->toSql();
    }

    public function test_crear_tabla_con_autoincremento_usa_generador_y_trigger(): void
    {
        $sql = $this->sql('users', function (Blueprint $t) {
            $t->id();
            $t->string('username', 32)->unique();
            $t->string('email')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        $this->assertSame(
            'create table "users" ("id" bigint not null primary key, "username" varchar(32) not null, '
            .'"email" varchar(255), "remember_token" varchar(100), "created_at" timestamp, "updated_at" timestamp)',
            $sql[0]
        );
        $this->assertSame('create generator GEN_USERS_ID', $sql[1]);
        $this->assertSame(
            'create trigger TRG_USERS_ID_BI for "users" active before insert position 0 as '
            .'begin if (new."id" is null) then new."id" = gen_id(GEN_USERS_ID, 1); end',
            $sql[2]
        );
        $this->assertSame('alter table "users" add constraint "users_username_unique" unique ("username")', $sql[3]);
    }

    public function test_default_va_antes_de_not_null(): void
    {
        $sql = $this->sql('t', fn (Blueprint $t) => $t->integer('n')->default(5));

        $this->assertSame('create table "t" ("n" integer default \'5\' not null)', $sql[0]);
    }

    public function test_tipos_sin_equivalente_en_firebird_25(): void
    {
        $sql = $this->sql('t', function (Blueprint $t) {
            $t->boolean('activo')->nullable();
            $t->text('nota')->nullable();
            $t->timestamp('visto')->useCurrent();
        });

        $this->assertSame(
            'create table "t" ("activo" smallint, "nota" blob sub_type text, "visto" timestamp default current_timestamp not null)',
            $sql[0]
        );
    }

    public function test_borrar_tabla_borra_tambien_sus_generadores(): void
    {
        $sql = $this->sql('users', fn () => null, 'dropIfExists');

        $this->assertStringContainsString("rdb\$relation_name = 'users'", $sql[0]);
        $this->assertStringContainsString("execute statement 'drop table \"users\"'", $sql[0]);
        $this->assertStringContainsString("starting with 'GEN_USERS_'", $sql[1]);
    }

    public function test_existencia_de_tabla(): void
    {
        $gramatica = DB::connection('firebird')->getSchemaBuilder()->getConnection()->getSchemaGrammar();

        $this->assertSame(
            "select count(*) from rdb\$relations where rdb\$relation_name = 'users'",
            $gramatica->compileTableExists(null, 'users')
        );
    }

    public function test_rechaza_identificadores_de_mas_de_31_caracteres(): void
    {
        $this->expectException(LogicException::class);

        $this->sql('una_tabla_con_nombre_largo', fn (Blueprint $t) => $t->id());
    }

    public function test_insert_get_id_usa_returning(): void
    {
        $query = DB::connection('firebird')->table('users');

        $this->assertSame(
            'insert into "users" ("name") values (?) returning "id"',
            $query->getGrammar()->compileInsertGetId($query, ['name' => 'x'], 'id')
        );
    }
}
