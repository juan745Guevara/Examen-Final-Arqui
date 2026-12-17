<?php

namespace Tests\Unit;

/**
 * Compara una línea de REGISTRO armada por el sistema web con su fila de docs/legacy/*.xlsx.
 * Las columnas NUMERIC se comparan por valor (4 = 4.000000); las vacías en el Excel aceptan '' o NULL;
 * el resto, exacto (mismo tipo y valor).
 */
trait ComparaConExcel
{
    /**
     * @param  array<string, mixed>  $excel  columnas con valor en el Excel
     * @param  array<string, mixed>  $linea  línea que se insertará en REGISTRO
     */
    protected function assertLineaIgual(array $excel, array $linea): void
    {
        $sobrantes = array_diff_key(array_filter($linea, fn ($v) => $v !== null && $v !== ''), $excel);
        $this->assertSame([], $sobrantes, 'La línea llena columnas que en el Excel están vacías.');

        foreach ($excel as $columna => $esperado) {
            $this->assertArrayHasKey($columna, $linea, "Falta la columna $columna.");
            $real = $linea[$columna];

            if (in_array($columna, self::NUMERICAS, true)) {
                $this->assertNumero((string) $esperado, (string) $real, "Columna $columna");
            } elseif ($esperado === '') {
                // Una celda vacía del Excel no distingue '' de NULL: se aceptan ambos.
                $this->assertContains($real, ['', null], "Columna $columna: el Excel la tiene vacía.");
            } else {
                $this->assertSame($esperado, $real, "Columna $columna");
            }
        }
    }

    protected function assertNumero(string $esperado, ?string $real, string $mensaje = ''): void
    {
        $this->assertNotNull($real, $mensaje);
        $this->assertSame(0, bccomp($esperado, $real, 6), "$mensaje: se esperaba $esperado y se obtuvo $real.");
    }

    /** Columnas NUMERIC de REGISTRO que el Excel muestra como número. */
    private const NUMERICAS = ['CANTIDAD', 'PC', 'PV', 'MONTO', 'PU', 'PU_OR', 'SUBTOTAL', 'IGV'];
}
