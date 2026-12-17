<?php

namespace Tests\Integration;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lee las filas de docs/legacy/*.xlsx (primera hoja, primera fila = nombres de columna).
 * Sirve para comparar lo que graba el sistema web con lo que grabó el legacy, sin copiar los datos a mano.
 */
final class ExcelLegacy
{
    /** @return list<array<string, string>> columna => valor como texto ('' si la celda está vacía) */
    public static function filas(string $archivo): array
    {
        $ruta = dirname(__DIR__, 2).'/docs/legacy/'.$archivo;
        $zip = new ZipArchive;

        if ($zip->open($ruta) !== true) {
            throw new RuntimeException("No se pudo abrir $ruta");
        }

        $compartidos = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach ((new SimpleXMLElement($xml))->si as $si) {
                $compartidos[] = self::texto($si);
            }
        }

        $hoja = new SimpleXMLElement($zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        $filas = [];
        foreach ($hoja->sheetData->row as $row) {
            $fila = [];
            foreach ($row->c as $c) {
                $columna = preg_replace('/\d+/', '', (string) $c['r']);
                $fila[$columna] = match ((string) $c['t']) {
                    's' => $compartidos[(int) $c->v] ?? '',
                    'inlineStr' => self::texto($c->is),
                    default => (string) $c->v,
                };
            }
            $filas[] = $fila;
        }

        $encabezado = array_shift($filas);

        return array_map(function (array $fila) use ($encabezado) {
            $resultado = [];
            foreach ($encabezado as $columna => $nombre) {
                $resultado[$nombre] = $fila[$columna] ?? '';
            }

            return $resultado;
        }, $filas);
    }

    private static function texto(SimpleXMLElement $nodo): string
    {
        // Texto simple (<t>) o con formato (<r><t>…</t></r>).
        if (isset($nodo->t)) {
            return (string) $nodo->t;
        }

        $texto = '';
        foreach ($nodo->r as $r) {
            $texto .= (string) $r->t;
        }

        return $texto;
    }
}
