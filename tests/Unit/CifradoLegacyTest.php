<?php

namespace Tests\Unit;

use App\Support\CifradoLegacy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Requisito a: CifradoLegacy debe ser idéntico a docs/legacy/cifrado.pas.
 * La tabla se lee del propio archivo Pascal, así que cualquier diferencia con el legacy hace fallar la prueba.
 */
class CifradoLegacyTest extends TestCase
{
    /** @return array<string, string> carácter => resultado, leído de una función de cifrado.pas */
    private static function tablaPascal(string $funcion): array
    {
        $fuente = file_get_contents(dirname(__DIR__, 2).'/docs/legacy/cifrado.pas');
        preg_match('/function '.$funcion.'\(S : String\):String;(.*?)End;/s', $fuente, $cuerpo);
        preg_match_all("/if S='(.)' Then T:='(.)';/", $cuerpo[1] ?? '', $pares, PREG_SET_ORDER);

        $tabla = [];
        foreach ($pares as [, $de, $a]) {
            $tabla[$de] = $a;
        }

        return $tabla;
    }

    public function test_la_tabla_de_cifrado_pas_tiene_los_79_caracteres_de_0_a_tilde(): void
    {
        $esperados = array_map('chr', range(ord('0'), ord('~')));

        // PHP convierte las claves '0'..'9' en enteros: se comparan como texto.
        $this->assertSame($esperados, array_map('strval', array_keys(self::tablaPascal('uencriptasimple2'))));
        $this->assertCount(79, self::tablaPascal('udesencriptasimple2'));
    }

    public function test_encriptar_es_igual_a_uencriptasimple2_caracter_por_caracter(): void
    {
        foreach (self::tablaPascal('uencriptasimple2') as $plano => $cifrado) {
            $this->assertSame($cifrado, CifradoLegacy::encriptar($plano), "Cifrado de '$plano'");
        }
    }

    public function test_desencriptar_es_igual_a_udesencriptasimple2_caracter_por_caracter(): void
    {
        foreach (self::tablaPascal('udesencriptasimple2') as $cifrado => $plano) {
            $this->assertSame($plano, CifradoLegacy::desencriptar($cifrado), "Descifrado de '$cifrado'");
        }
    }

    /** Ejemplos calculados a mano con la tabla de cifrado.pas. */
    public static function ejemplos(): array
    {
        return [
            'clave inicial del docente' => ['Abcd1234$', '?_:NjyJ^$'],
            'solo minúsculas' => ['admin', '6N70;'],
            'solo mayúsculas' => ['ADMIN', '?\\zlU'],
            'solo dígitos' => ['0123456789', 'MjyJ^v=qge'],
            'con símbolos de la tabla' => ['a@b{c}', '6b_@:S'],
        ];
    }

    #[DataProvider('ejemplos')]
    public function test_ejemplos_conocidos(string $plano, string $cifrado): void
    {
        $this->assertSame($cifrado, CifradoLegacy::encriptar($plano));
        $this->assertSame($plano, CifradoLegacy::desencriptar($cifrado));
    }

    public function test_ida_y_vuelta_con_todos_los_caracteres_de_la_tabla_salvo_punto_y_coma(): void
    {
        // ';' es la única excepción del legacy (ver la prueba siguiente).
        $texto = str_replace(';', '', implode('', array_map('chr', range(ord('0'), ord('~')))));

        $this->assertSame($texto, CifradoLegacy::desencriptar(CifradoLegacy::encriptar($texto)));
    }

    public function test_punto_y_coma_no_es_reversible_igual_que_en_el_legacy(): void
    {
        // ';' cifra a '/', y '/' (fuera de la tabla) también queda '/': al descifrar, '/' vuelve como ';'.
        $this->assertSame('/', CifradoLegacy::encriptar(';'));
        $this->assertSame('/', CifradoLegacy::encriptar('/'));
        $this->assertSame(';', CifradoLegacy::desencriptar('/'));
        // Por eso el login compara encriptar(clave) con CLAVE, que sí distingue ambos casos.
        $this->assertTrue(CifradoLegacy::coincide(';', '/'));
        $this->assertTrue(CifradoLegacy::coincide('/', '/'));
    }

    public function test_los_caracteres_fuera_de_la_tabla_quedan_igual(): void
    {
        $fuera = ' !"#$%&\'()*+,-./';

        $this->assertSame($fuera, CifradoLegacy::encriptar($fuera));
        $this->assertSame('ñ', CifradoLegacy::encriptar('ñ'));
        $this->assertSame('Pa ñ', CifradoLegacy::desencriptar(CifradoLegacy::encriptar('Pa ñ')));
    }

    public function test_texto_vacio(): void
    {
        $this->assertSame('', CifradoLegacy::encriptar(''));
        $this->assertSame('', CifradoLegacy::desencriptar(''));
    }

    public function test_coincide_compara_la_clave_ingresada_con_la_guardada(): void
    {
        $guardada = CifradoLegacy::encriptar('Abcd1234$');

        $this->assertTrue(CifradoLegacy::coincide('Abcd1234$', $guardada));
        $this->assertFalse(CifradoLegacy::coincide('abcd1234$', $guardada), 'La clave distingue mayúsculas.');
        $this->assertFalse(CifradoLegacy::coincide('Abcd1234', $guardada));
        $this->assertFalse(CifradoLegacy::coincide($guardada, $guardada), 'No acepta la clave ya cifrada.');
    }

    public function test_coincide_rechaza_claves_vacias_o_nulas(): void
    {
        $this->assertFalse(CifradoLegacy::coincide('', ''));
        $this->assertFalse(CifradoLegacy::coincide('x', null));
        $this->assertFalse(CifradoLegacy::coincide('x', ''));
        $this->assertFalse(CifradoLegacy::coincide('', CifradoLegacy::encriptar('x')));
    }
}
