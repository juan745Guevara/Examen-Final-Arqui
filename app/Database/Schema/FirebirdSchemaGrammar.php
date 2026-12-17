<?php

namespace App\Database\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\Grammar;
use Illuminate\Support\Fluent;
use LogicException;

/**
 * Gramática de esquema para Firebird 2.5, compatible con Laravel 12.
 *
 * La del paquete xgrz/firebird-support no carga en Laravel 12 (firmas incompatibles) y no
 * genera autoincrementos. Firebird 2.5 no tiene IDENTITY: cada columna autoincremental se
 * implementa con un generador y un trigger BEFORE INSERT, el mismo patrón que usa store.fdb.
 */
class FirebirdSchemaGrammar extends Grammar
{
    /** Orden que exige Firebird: tipo, CHARACTER SET, DEFAULT, NOT NULL, PRIMARY KEY, COLLATE. */
    protected $modifiers = ['Charset', 'Default', 'Nullable', 'Increment', 'Collate'];

    protected $serials = ['bigInteger', 'integer', 'mediumInteger', 'smallInteger', 'tinyInteger'];

    /** Largo máximo de identificadores en Firebird 2.5. */
    public const LARGO_IDENTIFICADOR = 31;

    public function compileTableExists($schema, $table)
    {
        return 'select count(*) from rdb$relations where rdb$relation_name = '.$this->quoteString($table);
    }

    public function compileTables($schema)
    {
        return 'select trim(rdb$relation_name) as "name", null as "schema", null as "size", null as "comment", '
            .'null as "collation", null as "engine" from rdb$relations '
            .'where rdb$view_blr is null and coalesce(rdb$system_flag, 0) = 0 order by rdb$relation_name';
    }

    public function compileViews($schema)
    {
        return 'select trim(rdb$relation_name) as "name", null as "schema", rdb$view_source as "definition" '
            .'from rdb$relations where rdb$view_blr is not null and coalesce(rdb$system_flag, 0) = 0';
    }

    /**
     * create table + generador y trigger por cada columna autoincremental.
     *
     * @return list<string>
     */
    public function compileCreate(Blueprint $blueprint, Fluent $command)
    {
        if ($blueprint->temporary) {
            throw new LogicException('Firebird 2.5 no admite tablas temporales con este driver.');
        }

        $tabla = $this->getTablePrefix().$blueprint->getTable();

        $sentencias = [
            'create table '.$this->wrapTable($blueprint).' ('.implode(', ', $this->getColumns($blueprint)).')',
        ];

        foreach ($blueprint->getAddedColumns() as $columna) {
            if ($columna->autoIncrement && in_array($columna->type, $this->serials, true)) {
                $generador = $this->nombreGenerador($tabla, $columna->name);
                $trigger = $this->identificador('TRG_'.strtoupper($tabla).'_'.strtoupper($columna->name).'_BI');
                $campo = $this->wrap($columna->name);

                $sentencias[] = "create generator {$generador}";
                $sentencias[] = "create trigger {$trigger} for {$this->wrapTable($blueprint)} active before insert position 0 as "
                    ."begin if (new.{$campo} is null) then new.{$campo} = gen_id({$generador}, 1); end";
            }
        }

        return $sentencias;
    }

    /** Los triggers se borran con la tabla; los generadores de la tabla hay que borrarlos aparte. */
    public function compileDrop(Blueprint $blueprint, Fluent $command)
    {
        return [
            'drop table '.$this->wrapTable($blueprint),
            $this->borrarGeneradores($this->getTablePrefix().$blueprint->getTable()),
        ];
    }

    public function compileDropIfExists(Blueprint $blueprint, Fluent $command)
    {
        $tabla = $this->getTablePrefix().$blueprint->getTable();
        $drop = str_replace("'", "''", 'drop table '.$this->wrapTable($blueprint));

        return [
            'execute block as begin if (exists(select 1 from rdb$relations where rdb$relation_name = '
                .$this->quoteString($tabla).")) then execute statement '{$drop}'; end",
            $this->borrarGeneradores($tabla),
        ];
    }

    public function compileAdd(Blueprint $blueprint, Fluent $command)
    {
        return 'alter table '.$this->wrapTable($blueprint).' add '.$this->getColumn($blueprint, $command->column);
    }

    public function compilePrimary(Blueprint $blueprint, Fluent $command)
    {
        return 'alter table '.$this->wrapTable($blueprint)
            .' add constraint '.$this->wrap($this->identificador($command->index))
            .' primary key ('.$this->columnize($command->columns).')';
    }

    public function compileUnique(Blueprint $blueprint, Fluent $command)
    {
        return 'alter table '.$this->wrapTable($blueprint)
            .' add constraint '.$this->wrap($this->identificador($command->index))
            .' unique ('.$this->columnize($command->columns).')';
    }

    public function compileIndex(Blueprint $blueprint, Fluent $command)
    {
        return 'create index '.$this->wrap($this->identificador($command->index))
            .' on '.$this->wrapTable($blueprint).' ('.$this->columnize($command->columns).')';
    }

    public function compileDropUnique(Blueprint $blueprint, Fluent $command)
    {
        return 'alter table '.$this->wrapTable($blueprint).' drop constraint '.$this->wrap($this->identificador($command->index));
    }

    public function compileDropIndex(Blueprint $blueprint, Fluent $command)
    {
        return 'drop index '.$this->wrap($this->identificador($command->index));
    }

    public function compileForeign(Blueprint $blueprint, Fluent $command)
    {
        $sql = 'alter table '.$this->wrapTable($blueprint)
            .' add constraint '.$this->wrap($this->identificador($command->index))
            .' foreign key ('.$this->columnize($command->columns).')'
            .' references '.$this->wrapTable($command->on).' ('.$this->columnize((array) $command->references).')';

        if (! is_null($command->onDelete)) {
            $sql .= " on delete {$command->onDelete}";
        }

        if (! is_null($command->onUpdate)) {
            $sql .= " on update {$command->onUpdate}";
        }

        return $sql;
    }

    public function compileDropForeign(Blueprint $blueprint, Fluent $command)
    {
        return 'alter table '.$this->wrapTable($blueprint).' drop constraint '.$this->wrap($this->identificador($command->index));
    }

    public function nombreGenerador(string $tabla, string $columna): string
    {
        return $this->identificador('GEN_'.strtoupper($tabla).'_'.strtoupper($columna));
    }

    private function borrarGeneradores(string $tabla): string
    {
        $prefijo = str_replace("'", "''", $this->identificador('GEN_'.strtoupper($tabla).'_'));

        return 'execute block as declare variable g varchar(31); begin '
            ."for select trim(rdb\$generator_name) from rdb\$generators where rdb\$generator_name starting with '{$prefijo}' into :g do "
            ."execute statement 'drop generator ' || :g; end";
    }

    private function identificador(string $nombre): string
    {
        if (strlen($nombre) > self::LARGO_IDENTIFICADOR) {
            throw new LogicException("El identificador '{$nombre}' supera los 31 caracteres de Firebird 2.5.");
        }

        return $nombre;
    }

    // --- Modificadores --------------------------------------------------------------

    protected function modifyCharset(Blueprint $blueprint, Fluent $column)
    {
        return is_null($column->charset) ? null : ' character set '.$column->charset;
    }

    protected function modifyCollate(Blueprint $blueprint, Fluent $column)
    {
        return is_null($column->collation) ? null : ' collate '.$column->collation;
    }

    protected function modifyNullable(Blueprint $blueprint, Fluent $column)
    {
        return $column->nullable ? null : ' not null';
    }

    protected function modifyDefault(Blueprint $blueprint, Fluent $column)
    {
        return is_null($column->default) ? null : ' default '.$this->getDefaultValue($column->default);
    }

    protected function modifyIncrement(Blueprint $blueprint, Fluent $column)
    {
        return in_array($column->type, $this->serials, true) && $column->autoIncrement ? ' primary key' : null;
    }

    // --- Tipos ----------------------------------------------------------------------

    protected function typeChar(Fluent $column)
    {
        return "char({$column->length})";
    }

    protected function typeString(Fluent $column)
    {
        return "varchar({$column->length})";
    }

    protected function typeText(Fluent $column)
    {
        return 'blob sub_type text';
    }

    protected function typeMediumText(Fluent $column)
    {
        return 'blob sub_type text';
    }

    protected function typeLongText(Fluent $column)
    {
        return 'blob sub_type text';
    }

    protected function typeBigInteger(Fluent $column)
    {
        return 'bigint';
    }

    protected function typeInteger(Fluent $column)
    {
        return 'integer';
    }

    protected function typeMediumInteger(Fluent $column)
    {
        return 'integer';
    }

    protected function typeSmallInteger(Fluent $column)
    {
        return 'smallint';
    }

    protected function typeTinyInteger(Fluent $column)
    {
        return 'smallint';
    }

    protected function typeFloat(Fluent $column)
    {
        return 'float';
    }

    protected function typeDouble(Fluent $column)
    {
        return 'double precision';
    }

    protected function typeDecimal(Fluent $column)
    {
        return "decimal({$column->total}, {$column->places})";
    }

    /** Firebird 2.5 no tiene BOOLEAN. */
    protected function typeBoolean(Fluent $column)
    {
        return 'smallint';
    }

    protected function typeJson(Fluent $column)
    {
        return 'blob sub_type text';
    }

    protected function typeJsonb(Fluent $column)
    {
        return 'blob sub_type text';
    }

    protected function typeDate(Fluent $column)
    {
        return 'date';
    }

    protected function typeDateTime(Fluent $column)
    {
        return $this->typeTimestamp($column);
    }

    protected function typeDateTimeTz(Fluent $column)
    {
        return $this->typeTimestamp($column);
    }

    protected function typeTime(Fluent $column)
    {
        return 'time';
    }

    protected function typeTimeTz(Fluent $column)
    {
        return 'time';
    }

    protected function typeTimestamp(Fluent $column)
    {
        return $column->useCurrent ? 'timestamp default current_timestamp' : 'timestamp';
    }

    protected function typeTimestampTz(Fluent $column)
    {
        return $this->typeTimestamp($column);
    }

    protected function typeBinary(Fluent $column)
    {
        return 'blob sub_type binary';
    }

    protected function typeUuid(Fluent $column)
    {
        return 'char(36)';
    }

    protected function typeIpAddress(Fluent $column)
    {
        return 'varchar(45)';
    }

    protected function typeMacAddress(Fluent $column)
    {
        return 'varchar(17)';
    }
}
