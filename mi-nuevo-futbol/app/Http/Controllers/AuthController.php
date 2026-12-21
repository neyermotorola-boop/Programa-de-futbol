<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Muestra el formulario de inicio de sesión.
     */
    public function mostrarLogin(Request $request)
    {
        if (Auth::check()) {
            return redirect()->route(Auth::user()->rutaPanel());
        }

        // Sin ?tipo= se muestra primero el portal para elegir la línea de negocio;
        // con ?tipo=canchas, salon o parqueadero, el login con el fondo de ese negocio.
        $tipo = in_array($request->query('tipo'), ['canchas', 'salon', 'parqueadero'], true) ? $request->query('tipo') : null;

        return view('auth.login', ['tipo' => $tipo]);
    }

    /**
     * Procesa el intento de inicio de sesión.
     */
    public function login(Request $request)
    {
        $credenciales = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Freno a la fuerza bruta: 5 intentos fallidos por minuto para un mismo correo desde una misma conexión,
        // y 20 por minuto desde una misma conexión probando correos distintos
        $porCorreo = 'login:' . Str::lower($credenciales['email']) . '|' . $request->ip();
        $porIp = 'login-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($porCorreo, 5) || RateLimiter::tooManyAttempts($porIp, 20)) {
            $espera = max(RateLimiter::availableIn($porCorreo), RateLimiter::availableIn($porIp));

            return back()
                ->withErrors(['email' => "Demasiados intentos. Espera {$espera} segundos y vuelve a intentarlo."])
                ->onlyInput('email');
        }

        // Si la contraseña es correcta pero la cuenta está desactivada, se le dice claro (no "datos incorrectos")
        $usuario = User::where('email', $credenciales['email'])->first();
        if ($usuario && ! $usuario->es_superadmin && ! $usuario->activo && Hash::check($credenciales['password'], $usuario->password)) {
            return back()
                ->withErrors(['email' => 'Tu cuenta está desactivada. Comunícate con el administrador de la plataforma.'])
                ->onlyInput('email');
        }

        // Cada negocio entra por su propia puerta: una cuenta de canchas no inicia sesión en la de
        // parqueadero (ni al revés). Se le dice por dónde debe entrar, sin abrirle sesión.
        $portal = $request->input('tipo');
        if ($usuario && in_array($portal, ['canchas', 'salon', 'parqueadero'], true)
            && ! $usuario->es_superadmin && $usuario->tipo_negocio !== $portal
            && Hash::check($credenciales['password'], $usuario->password)) {
            $nombres = ['canchas' => 'canchas', 'salon' => 'salón de belleza', 'parqueadero' => 'parqueadero'];
            $suyo = $usuario->tipo_negocio;

            return redirect()
                ->route('login', ['tipo' => $suyo])
                ->withErrors(['email' => 'Esta cuenta es de ' . ($nombres[$suyo] ?? 'otro tipo de negocio') . ', no de ' . $nombres[$portal] . '. Entra por aquí con tu correo y contraseña.'])
                ->withInput($request->only('email'));
        }

        if (Auth::attempt($credenciales, $request->boolean('recordar'))) {
            RateLimiter::clear($porCorreo);
            $request->session()->regenerate();

            return redirect()->intended(route(Auth::user()->rutaPanel()));
        }

        RateLimiter::hit($porCorreo, 60);
        RateLimiter::hit($porIp, 60);

        return back()
            ->withErrors(['email' => 'Correo o contraseña incorrectos.'])
            ->onlyInput('email');
    }

    /**
     * Cierra la sesión.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}