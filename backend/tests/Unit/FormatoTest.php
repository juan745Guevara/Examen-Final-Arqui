<?php

namespace Tests\Unit;

use App\Support\Formato;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormatoTest extends TestCase
{
    public static function numeros(): array
    {
        return [
            'numeric de firebird' => ['42.372500', 2, '42.37'],
            'miles' => ['1234567.891', 2, '1,234,567.89'],
            'negativo' => ['-262.370000', 2, '-262.37'],
            'cuatro decimales' => ['1.694600', 4, '1.6946'],
            'nulo' => [null, 2, ''],
            'vacío' => ['', 2, ''],
        ];
    }

    #[DataProvider('numeros')]
    public function test_numero(mixed $valor, int $decimales, string $esperado): void
    {
        $this->assertSame($esperado, Formato::numero($valor, $decimales));
    }

    public static function cantidades(): array
    {
        return [
            'entero' => ['25.000000', '25'],
            'decimal' => ['1.250000', '1.25'],
            'diez' => ['10.000000', '10'],
            'cero' => ['0.000000', '0'],
            'miles' => ['1500.000000', '1,500'],
            'negativo' => ['-3.500000', '-3.5'],
            'nulo' => [null, ''],
        ];
    }

    #[DataProvider('cantidades')]
    public function test_cantidad(mixed $valor, string $esperado): void
    {
        $this->assertSame($esperado, Formato::cantidad($valor));
    }
}
