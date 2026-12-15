{{-- Selector de periodo: solo consulta (P3.3-03). --}}
<form method="GET" class="flex flex-wrap items-end gap-2">
    <div>
        <label for="periodo" class="etiqueta">Periodo</label>
        <select id="periodo" name="periodo" class="campo" onchange="this.form.submit()">
            @foreach ($periodos as $p)
                <option value="{{ $p->codigo }}" @selected($p->id === $periodo->id)>{{ $p->codigo }} · {{ $p->estaCerrado() ? 'Cerrado' : 'Abierto' }}</option>
            @endforeach
        </select>
    </div>
    <noscript><button type="submit" class="btn btn-secundario px-4">Ver</button></noscript>
</form>
