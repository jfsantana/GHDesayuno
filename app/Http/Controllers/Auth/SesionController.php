<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SesionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->autenticar();

        $request->session()->regenerate();
        // Cada rol entra siempre a su pantalla principal, no a la última URL pedida.
        $request->session()->forget('url.intended');

        $usuario = $request->user();

        return redirect()->route($usuario->rutaInicio())
            ->with('exito', "¡Hola, {$usuario->name}! Ya puedes comenzar.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('exito', 'Cerraste sesión correctamente.');
    }
}
