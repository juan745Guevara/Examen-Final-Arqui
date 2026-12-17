<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo base para las tablas existentes de store.fdb.
 *
 * La base ya trae su metadata, por lo que los modelos que hereden de aquí
 * solo deben declarar $table y $primaryKey con los nombres reales de Firebird
 * (normalmente en MAYÚSCULAS).
 */
abstract class FirebirdModel extends Model
{
    protected $connection = 'firebird';

    /** Las tablas heredadas no tienen columnas created_at / updated_at. */
    public $timestamps = false;

    /** Los ID en Firebird suelen venir de generadores, no de autoincremento. */
    public $incrementing = false;

    protected $guarded = [];
}
