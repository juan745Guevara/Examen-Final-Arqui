<?php

namespace App\Support;

/**
 * Port a PHP de docs/legacy/cifrado.pas (encriptasimple2 / desencriptasimple2).
 *
 * Es una sustitución carácter por carácter con una tabla fija sobre los ASCII
 * imprimibles '0'..'~'. Los caracteres que no están en la tabla (espacio, '!'..'/',
 * tildes, ñ…) quedan igual. Con FBUSERSV4.CLAVE: CLAVE = encriptar(clave_en_texto).
 */
final class CifradoLegacy
{
    /** Texto plano → cifrado, copiado de uencriptasimple2. */
    private const TABLA = [
        '0' => 'M', '1' => 'j', '2' => 'y', '3' => 'J', '4' => '^', '5' => 'v', '6' => '=', '7' => 'q',
        '8' => 'g', '9' => 'e', ':' => 'w', ';' => '/', '<' => 'p', '=' => 'X', '>' => '`', '?' => '{',
        '@' => 'b', 'A' => '?', 'B' => 'H', 'C' => 'x', 'D' => '\\', 'E' => '4', 'F' => '8', 'G' => ']',
        'H' => '[', 'I' => 'l', 'J' => 'f', 'K' => '<', 'L' => 'R', 'M' => 'z', 'N' => 'U', 'O' => 'd',
        'P' => '}', 'Q' => 'W', 'R' => 'a', 'S' => 'o', 'T' => 'u', 'U' => 'V', 'V' => '|', 'W' => '~',
        'X' => '2', 'Y' => 'T', 'Z' => '5', '[' => '>', '\\' => 'Q', ']' => 'I', '^' => '1', '_' => 'B',
        '`' => 'C', 'a' => '6', 'b' => '_', 'c' => ':', 'd' => 'N', 'e' => 'L', 'f' => 'F', 'g' => 'O',
        'h' => '3', 'i' => '0', 'j' => 'D', 'k' => 'K', 'l' => 'h', 'm' => '7', 'n' => ';', 'o' => 'k',
        'p' => 'c', 'q' => 'Z', 'r' => '9', 's' => 'A', 't' => 'r', 'u' => 's', 'v' => 't', 'w' => 'G',
        'x' => 'P', 'y' => 'i', 'z' => 'm', '{' => '@', '|' => 'Y', '}' => 'S', '~' => 'E',
    ];

    /** encriptasimple2 */
    public static function encriptar(string $texto): string
    {
        // strtr solo toca bytes ASCII: los bytes de caracteres UTF-8 multibyte quedan intactos.
        return strtr($texto, self::TABLA);
    }

    /**
     * desencriptasimple2. Igual que en el legacy, no es inversa perfecta: ';' cifra a '/'
     * y '/' (fuera de la tabla) también queda '/', así que '/' se descifra siempre como ';'.
     * Por eso el login compara encriptar(clave) con CLAVE, nunca desencriptar(CLAVE).
     */
    public static function desencriptar(string $cifrado): string
    {
        return strtr($cifrado, array_flip(self::TABLA));
    }

    /** Compara en tiempo constante la clave ingresada con FBUSERSV4.CLAVE. */
    public static function coincide(string $clave, ?string $claveGuardada): bool
    {
        if ($claveGuardada === null || $claveGuardada === '' || $clave === '') {
            return false;
        }

        return hash_equals($claveGuardada, self::encriptar($clave));
    }
}
