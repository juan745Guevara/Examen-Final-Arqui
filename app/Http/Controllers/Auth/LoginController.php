<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login con el usuario y la clave del sistema anterior (FBUSERSV4, cifrado de cifrado.pas).
 * Guard "web" de Laravel con el provider App\Auth\LegacyUserProvider.
 */
class LoginController extends Controller
{
    /** Intentos fallidos permitidos por usuario e IP antes de bloquear un minuto. */
    public const MAX_INTENTOS = 5;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'username' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string', 'max:255'],
        ], [], [
            'username' => 'usuario',
            'password' => 'contraseña',
        ]);

        $usuario = mb_strtoupper(trim($datos['username']));
        $llave = Str::transliterate($usuario.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($llave, self::MAX_INTENTOS)) {
            throw ValidationException::withMessages([
                'username' => 'Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($llave).' segundos.',
            ]);
        }

        // Sin "recordar sesión": FBUSERSV4 no tiene dónde guardar el token.
        if (! Auth::attempt(['username' => $usuario, 'password' => $datos['password']])) {
            RateLimiter::hit($llave);

            throw ValidationException::withMessages([
                'username' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        // Una CATEGORIA sin rol web (ni ADMIN ni ALMACEN) no puede ingresar.
        if (Auth::user()->rol === null) {
            Auth::logout();

            throw ValidationException::withMessages([
                'username' => 'Tu usuario no tiene acceso al sistema web.',
            ]);
        }

        RateLimiter::clear($llave);
        $request->session()->regenerate();

        return redirect()->intended(Auth::user()->rutaInicio());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
