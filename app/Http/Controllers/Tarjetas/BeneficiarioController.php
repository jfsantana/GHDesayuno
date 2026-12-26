<?php

namespace App\Http\Controllers\Tarjetas;

use App\Http\Controllers\Controller;
use App\Models\Beneficiario;
use App\Support\Auditoria\Auditor;
use App\Support\Enmascarar;
use App\Support\Icg\ContactoIcg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Beneficiarios de tickets manuales (V0.1 R25), para recepción y gerente. No se borran: se desactivan.
 * Rutas recepcion.beneficiarios.* y gerente.beneficiarios.*.
 */
class BeneficiarioController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate(['tipo' => ['nullable', Rule::in(array_keys(Beneficiario::tiposVisibles($request->user())))], 'estado' => ['nullable', 'in:activo,inactivo']]);

        return view('tarjetas.beneficiarios.index', [
            'ruta' => $this->ruta($request),
            'filtros' => $filtros,
            'tipos' => Beneficiario::tiposVisibles($request->user()),
            'beneficiarios' => Beneficiario::query()->visiblesPara($request->user())
                ->when($filtros['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
                ->when(($filtros['estado'] ?? null) === 'activo', fn ($q) => $q->where('activo', true))
                ->when(($filtros['estado'] ?? null) === 'inactivo', fn ($q) => $q->where('activo', false))
                ->orderBy('nombre')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('tarjetas.beneficiarios.formulario', ['ruta' => $this->ruta($request), 'tipos' => Beneficiario::tiposVisibles($request->user()), 'beneficiario' => new Beneficiario(['activo' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $b = Beneficiario::create($this->datos($request) + ['creado_por' => $request->user()->id, 'activo' => true]);
        Auditor::registrar('BENEFICIARIO_ALTA', $b, despues: $this->resumen($b));

        return redirect()->route($this->ruta($request).'.beneficiarios.index')->with('exito', "Beneficiario {$b->nombre} creado.");
    }

    public function edit(Request $request, Beneficiario $beneficiario): View
    {
        $this->exigirVisible($request, $beneficiario);

        return view('tarjetas.beneficiarios.formulario', ['ruta' => $this->ruta($request), 'tipos' => Beneficiario::tiposVisibles($request->user()), 'beneficiario' => $beneficiario]);
    }

    public function update(Request $request, Beneficiario $beneficiario): RedirectResponse
    {
        $this->exigirVisible($request, $beneficiario);
        $antes = $this->resumen($beneficiario);
        $datos = $this->datos($request, $beneficiario);
        $beneficiario->update($datos + ['activo' => $request->boolean('activo')]);
        Auditor::registrar('BENEFICIARIO_CAMBIO', $beneficiario, antes: $antes, despues: $this->resumen($beneficiario));

        return redirect()->route($this->ruta($request).'.beneficiarios.index')->with('exito', "Beneficiario {$beneficiario->nombre} guardado.");
    }

    /** Valida y normaliza. En la edición, un contacto vacío deja el que tenía (se ve enmascarado). */
    public static function validar(Request $request, string $prefijo = '', ?Beneficiario $actual = null): array
    {
        $datos = $request->validate([
            $prefijo.'nombre' => ['required', 'string', 'min:3', 'max:150'],
            $prefijo.'tipo' => ['required', Rule::in(array_keys(Beneficiario::tiposVisibles($request->user())))],
            $prefijo.'documento' => ['nullable', 'string', 'max:30'],
            $prefijo.'correo' => ['nullable', 'string', 'max:255'],
            $prefijo.'telefono' => ['nullable', 'string', 'max:30'],
        ], [$prefijo.'nombre.required' => 'Escribe el nombre del beneficiario.']);

        $correo = blank($datos[$prefijo.'correo'] ?? null) ? null : mb_strtolower(trim($datos[$prefijo.'correo']));
        $telefono = blank($datos[$prefijo.'telefono'] ?? null) ? null : ContactoIcg::limpiarTelefono($datos[$prefijo.'telefono']);

        if ($correo !== null && ! ContactoIcg::correoValido($correo)) {
            throw ValidationException::withMessages([$prefijo.'correo' => 'El correo no es válido.']);
        }

        if ($telefono !== null && ! ContactoIcg::telefonoValido($telefono)) {
            throw ValidationException::withMessages([$prefijo.'telefono' => 'El teléfono no es válido: escribe al menos 7 dígitos, con código de país.']);
        }

        return [
            'nombre' => trim(preg_replace('/\s+/', ' ', $datos[$prefijo.'nombre'])),
            'tipo' => $datos[$prefijo.'tipo'],
            'documento' => filled($datos[$prefijo.'documento'] ?? null) ? trim($datos[$prefijo.'documento']) : null,
            'correo' => $correo ?? $actual?->correo,
            'telefono' => $telefono ?? $actual?->telefono,
        ];
    }

    /** Recepción no ve ni edita trabajadores: para ella ese beneficiario no existe. */
    private function exigirVisible(Request $request, Beneficiario $beneficiario): void
    {
        abort_unless(array_key_exists($beneficiario->tipo, Beneficiario::tiposVisibles($request->user())), 404);
    }

    private function datos(Request $request, ?Beneficiario $actual = null): array
    {
        return self::validar($request, '', $actual);
    }

    /** Para la auditoría: el contacto, enmascarado. */
    private function resumen(Beneficiario $b): array
    {
        return [
            'nombre' => $b->nombre, 'tipo' => $b->tipo, 'documento' => $b->documento, 'activo' => $b->activo,
            'correo' => Enmascarar::correo($b->correo), 'telefono' => Enmascarar::telefono($b->telefono),
        ];
    }

    private function ruta(Request $request): string
    {
        return $request->routeIs('gerente.*') ? 'gerente' : 'recepcion';
    }
}
