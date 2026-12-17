<?php

namespace Tests\Unit;

use App\Models\UsuarioLegacy;
use App\Support\Rol;
use Tests\TestCase;

/**
 * Requisito a: rol web según FBUSERSV4.CATEGORIA y permisos del usuario. Sin base de datos.
 */
class RolUsuarioLegacyTest extends TestCase
{
    protected bool $autenticar = false;

    public function test_categoria_admin_y_almacen_sin_distinguir_mayusculas_ni_espacios(): void
    {
        $this->assertSame(Rol::ADMIN, Rol::deCategoria('ADMIN'));
        $this->assertSame(Rol::ADMIN, Rol::deCategoria('  admin  '));
        $this->assertSame(Rol::ALMACEN, Rol::deCategoria('ALMACEN'));
        $this->assertSame(Rol::ALMACEN, Rol::deCategoria('Almacen'));
    }

    public function test_otras_categorias_no_tienen_acceso(): void
    {
        // VENDEDOR es la categoría de 6 usuarios reales de FBUSERSV4.
        foreach (['VENDEDOR', 'CAJERO', '', '   ', null] as $categoria) {
            $this->assertNull(Rol::deCategoria($categoria), 'Categoría: '.var_export($categoria, true));
        }
    }

    public function test_las_categorias_de_cada_rol_se_configuran(): void
    {
        config(['inventario.roles.almacen' => ['ALMACEN', 'ALMACENERO']]);

        $this->assertSame(Rol::ALMACEN, Rol::deCategoria('almacenero'));
        $this->assertNull(Rol::deCategoria('VENDEDOR'));
    }

    public function test_admin_tiene_todos_los_roles(): void
    {
        $admin = self::usuario('JEFE', 'ADMIN');

        $this->assertSame(Rol::ADMIN, $admin->rol);
        $this->assertTrue($admin->tieneRol(Rol::ADMIN));
        $this->assertTrue($admin->tieneRol(Rol::ALMACEN));
    }

    public function test_almacen_solo_tiene_su_rol(): void
    {
        $almacen = self::usuario('ALMA', 'ALMACEN');

        $this->assertSame(Rol::ALMACEN, $almacen->rol);
        $this->assertTrue($almacen->tieneRol(Rol::ALMACEN));
        $this->assertFalse($almacen->tieneRol(Rol::ADMIN));
    }

    public function test_usuario_sin_rol_no_tiene_ningun_permiso(): void
    {
        $vendedor = self::usuario('VEND', 'VENDEDOR');

        $this->assertNull($vendedor->rol);
        $this->assertFalse($vendedor->tieneRol(Rol::ADMIN));
        $this->assertFalse($vendedor->tieneRol(Rol::ALMACEN));
    }

    public function test_pantalla_inicial_segun_rol(): void
    {
        $this->assertSame(route('cuentas.index'), self::usuario('A', 'ADMIN')->rutaInicio());
        $this->assertSame(route('almacen.create'), self::usuario('B', 'ALMACEN')->rutaInicio());
    }

    public function test_usuario_y_nombre_se_limpian(): void
    {
        $usuario = (new UsuarioLegacy)->forceFill([
            'NICK' => 'JPEREZ   ',
            'CATEGORIA' => 'ADMIN',
            'NOMBRE' => ' Juan ',
            'APELLIDOPAT' => 'Pérez ',
        ]);

        $this->assertSame('JPEREZ', $usuario->username);
        $this->assertSame('Juan Pérez', $usuario->nombre);
        $this->assertSame('JPEREZ', self::usuario('JPEREZ', 'ADMIN')->forceFill(['NOMBRE' => null])->nombre);
    }

    public function test_la_clave_se_lee_de_clave_y_no_se_expone(): void
    {
        $usuario = self::usuario('X', 'ADMIN')->forceFill(['CLAVE' => '?_:NjyJ^$']);

        $this->assertSame('CLAVE', $usuario->getAuthPasswordName());
        $this->assertSame('?_:NjyJ^$', $usuario->getAuthPassword());
        $this->assertArrayNotHasKey('CLAVE', $usuario->toArray());
        $this->assertSame('', $usuario->getRememberTokenName(), 'FBUSERSV4 no tiene columna de "recordar sesión".');
    }

    public function test_el_modelo_apunta_a_fbusersv4_por_nick(): void
    {
        $usuario = new UsuarioLegacy;

        $this->assertSame('FBUSERSV4', $usuario->getTable());
        $this->assertSame('NICK', $usuario->getKeyName());
        $this->assertSame('string', $usuario->getKeyType());
    }
}
