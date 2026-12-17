<?php

namespace App\Services;

use Illuminate\Database\ConnectionResolverInterface;
use Throwable;

/**
 * Comprueba la conexión con la base Firebird y devuelve datos básicos del servidor.
 */
class EstadoBaseDatos
{
    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly string $conexion = 'firebird',
    ) {}

    /**
     * @return array{conectado: bool, conexion: string, base: ?string, charset: ?string, ods: ?string, fecha_servidor: ?string, error: ?string}
     */
    public function verificar(): array
    {
        $resultado = [
            'conectado' => false,
            'conexion' => $this->conexion,
            'base' => null,
            'charset' => null,
            'ods' => null,
            'fecha_servidor' => null,
            'error' => null,
        ];

        try {
            $fila = $this->db->connection($this->conexion)->selectOne(
                'SELECT CURRENT_TIMESTAMP AS FECHA, TRIM(R.RDB$CHARACTER_SET_NAME) AS CHARSET,
                        TRIM(M.MON$DATABASE_NAME) AS BASE, M.MON$ODS_MAJOR AS ODS_MAJOR, M.MON$ODS_MINOR AS ODS_MINOR
                   FROM RDB$DATABASE R CROSS JOIN MON$DATABASE M'
            );

            $fila = array_change_key_case((array) $fila, CASE_UPPER);

            $resultado['conectado'] = true;
            $resultado['base'] = $fila['BASE'] ?? null;
            $resultado['charset'] = $fila['CHARSET'] ?? null;
            $resultado['ods'] = isset($fila['ODS_MAJOR']) ? $fila['ODS_MAJOR'].'.'.($fila['ODS_MINOR'] ?? 0) : null;
            $resultado['fecha_servidor'] = isset($fila['FECHA']) ? (string) $fila['FECHA'] : null;
        } catch (Throwable $e) {
            $resultado['error'] = $e->getMessage();
        }

        return $resultado;
    }
}
