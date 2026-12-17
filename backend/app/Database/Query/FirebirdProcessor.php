<?php

namespace App\Database\Query;

use Illuminate\Database\Query\Builder;
use Xgrz\Firebird\Query\Processors\FirebirdProcessor as BaseProcessor;

/**
 * Lee el id de INSERT ... RETURNING en lugar de lastInsertId(), que pdo_firebird no soporta.
 */
class FirebirdProcessor extends BaseProcessor
{
    public function processInsertGetId(Builder $query, $sql, $values, $sequence = null)
    {
        $connection = $query->getConnection();
        $connection->recordsHaveBeenModified();

        $fila = (array) $connection->selectFromWriteConnection($sql, $values)[0];
        $sequence = $sequence ?: 'id';

        // Firebird devuelve en mayúsculas los identificadores sin comillas.
        $id = $fila[$sequence] ?? $fila[strtoupper($sequence)] ?? reset($fila);

        return is_numeric($id) ? (int) $id : $id;
    }
}
