<?php

namespace App\Database;

use App\Database\Query\FirebirdProcessor;
use App\Database\Query\FirebirdQueryGrammar;
use App\Database\Schema\FirebirdSchemaGrammar;
use Closure;
use Xgrz\Firebird\Schema\Builder as SchemaBuilder;
use PDO;
use Throwable;
use Xgrz\Firebird\FirebirdConnection as BaseFirebirdConnection;

/**
 * Conexión Firebird con transacciones que sí se pueden revertir.
 *
 * Con pdo_firebird (PHP 8.2/8.3) en modo autocommit, beginTransaction() no aísla nada:
 * cada sentencia se confirma al instante y rollBack() no deshace. Se comprobó contra
 * una copia de store.fdb. La solución es apagar PDO::ATTR_AUTOCOMMIT mientras dura la
 * transacción y volver a encenderlo al confirmar o revertir.
 */
class FirebirdConnection extends BaseFirebirdConnection
{
    protected function getDefaultQueryGrammar(): FirebirdQueryGrammar
    {
        return new FirebirdQueryGrammar($this);
    }

    protected function getDefaultPostProcessor(): FirebirdProcessor
    {
        return new FirebirdProcessor;
    }

    /** La gramática de esquema del paquete no carga en Laravel 12; se usa la propia. */
    protected function getDefaultSchemaGrammar()
    {
        return new FirebirdSchemaGrammar($this);
    }

    public function getSchemaBuilder(): SchemaBuilder
    {
        if (is_null($this->schemaGrammar)) {
            $this->useDefaultSchemaGrammar();
        }

        return new SchemaBuilder($this);
    }

    protected function executeBeginTransactionStatement()
    {
        $pdo = $this->getPdo();
        $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);

        try {
            $pdo->beginTransaction();
        } catch (Throwable $e) {
            $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);

            throw $e;
        }
    }

    /** transaction() confirma con $pdo->commit() sin pasar por commit(), así que también se cubre aquí. */
    public function transaction(Closure $callback, $attempts = 1)
    {
        try {
            return parent::transaction($callback, $attempts);
        } finally {
            if ($this->transactions == 0) {
                $this->restaurarAutocommit();
            }
        }
    }

    public function commit()
    {
        $confirmaTodo = $this->transactionLevel() == 1;

        try {
            parent::commit();
        } finally {
            if ($confirmaTodo) {
                $this->restaurarAutocommit();
            }
        }
    }

    protected function performRollBack($toLevel)
    {
        try {
            parent::performRollBack($toLevel);
        } finally {
            if ($toLevel == 0) {
                $this->restaurarAutocommit();
            }
        }
    }

    private function restaurarAutocommit(): void
    {
        // Si la conexión se perdió, no hay nada que restaurar: la próxima se abre en autocommit.
        if ($this->pdo instanceof PDO) {
            $this->pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
        }
    }
}
