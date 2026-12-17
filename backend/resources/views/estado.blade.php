@extends('layouts.app')

@section('titulo', 'Estado')

@section('contenido')
    <h1>Estado de la base de datos</h1>

    <div class="panel">
        @if ($estado['conectado'])
            <span class="etiqueta ok">Conectado a Firebird</span>
        @else
            <span class="etiqueta err">Sin conexión a Firebird</span>
        @endif

        <dl class="datos" style="margin-top: 1rem">
            <div><dt>Conexión</dt><dd>{{ $estado['conexion'] }}</dd></div>
            <div><dt>Base</dt><dd>{{ $estado['base'] ?? config('database.connections.firebird.database') }}</dd></div>
            @if ($estado['conectado'])
                <div><dt>Charset</dt><dd>{{ $estado['charset'] }}</dd></div>
                <div><dt>ODS</dt><dd>{{ $estado['ods'] }}</dd></div>
                <div><dt>Hora servidor</dt><dd>{{ $estado['fecha_servidor'] }}</dd></div>
            @elseif (config('app.debug'))
                <div><dt>Error</dt><dd>{{ $estado['error'] }}</dd></div>
            @endif
        </dl>
    </div>
@endsection
