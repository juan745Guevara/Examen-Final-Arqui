<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Xgrz\Firebird\FirebirdConnection;
use Xgrz\Firebird\FirebirdConnector;

/**
 * Pruebas sin acceso a la base: verifican la configuración y el registro del driver.
 * La conexión PDO de Laravel es diferida, así que aquí nunca se abre un socket.
 */
class FirebirdConfiguracionTest extends TestCase
{
    public function test_la_conexion_por_defecto_es_firebird(): void
    {
        $this->assertSame('firebird', config('database.default'));
    }

    public function test_la_conexion_firebird_usa_el_driver_del_paquete(): void
    {
        $config = config('database.connections.firebird');

        $this->assertSame('firebird', $config['driver']);
        $this->assertNotEmpty($config['host']);
        $this->assertEquals('3050', $config['port']);
        $this->assertMatchesRegularExpression('/\.fdb$/i', $config['database']);
    }

    public function test_las_pruebas_no_usan_la_base_de_produccion(): void
    {
        $this->assertTrue($this->usaBaseDePruebas());
        $this->assertStringNotContainsStringIgnoringCase('Ecorsasoft/STORE.FDB', config('database.connections.firebird.database'));
    }

    public function test_el_service_provider_registra_la_conexion_y_el_conector(): void
    {
        $this->assertInstanceOf(FirebirdConnection::class, DB::connection('firebird'));
        $this->assertInstanceOf(\App\Database\FirebirdConnection::class, DB::connection('firebird'));
        $this->assertInstanceOf(FirebirdConnector::class, app('db.connector.firebird'));
    }

    public function test_la_extension_pdo_firebird_esta_cargada(): void
    {
        $this->assertContains('firebird', \PDO::getAvailableDrivers(),
            'Habilita extension=pdo_firebird en php.ini y deja fbclient.dll junto a php.exe.');
    }

    public function test_el_conector_arma_el_dsn_de_firebird(): void
    {
        $conector = new class extends FirebirdConnector {
            public function dsn(array $config): string
            {
                return $this->getDsn($config);
            }
        };

        $dsn = $conector->dsn([
            'host' => 'localhost',
            'port' => '3050',
            'database' => 'C:/Ecorsasoft/STORE.FDB',
            'charset' => 'UTF8',
        ]);

        $this->assertSame('firebird:dbname=localhost/3050:C:/Ecorsasoft/STORE.FDB;charset=UTF8;', $dsn);
    }
}
