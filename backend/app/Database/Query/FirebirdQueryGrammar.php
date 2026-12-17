<?php

namespace App\Database\Query;

use Illuminate\Database\Query\Builder;
use Xgrz\Firebird\Query\Grammars\FirebirdGrammar;

/**
 * Agrega INSERT ... RETURNING (Firebird 2.0+) para obtener el id generado por el trigger.
 * pdo_firebird no implementa lastInsertId().
 */
class FirebirdQueryGrammar extends FirebirdGrammar
{
    public function compileInsertGetId(Builder $query, $values, $sequence)
    {
        return $this->compileInsert($query, $values).' returning '.$this->wrap($sequence ?: 'id');
    }
}
