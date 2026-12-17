<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresar · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="pagina-login">
<main class="login">
    <h1>{{ config('app.name') }}</h1>
    <p class="suave">Ingresa con tu usuario para continuar.</p>

    <form method="post" action="{{ route('login.store') }}" novalidate>
        @csrf

        @if ($errors->any())
            <div class="panel errores" role="alert">{{ $errors->first() }}</div>
        @endif

        <label class="campo">Usuario
            <input type="text" name="username" value="{{ old('username') }}" required autofocus maxlength="32"
                   autocomplete="username" autocapitalize="characters" spellcheck="false">
        </label>

        <label class="campo">Contraseña
            <input type="password" name="password" required autocomplete="current-password">
        </label>

        <label class="recordar">
            <input type="checkbox" name="recordar" value="1" @checked(old('recordar'))> Mantener la sesión iniciada
        </label>

        <button class="boton" type="submit">Ingresar</button>
    </form>
</main>
</body>
</html>
