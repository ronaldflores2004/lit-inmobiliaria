{{-- CU32: Búsqueda inteligente. La IA solo traduce la frase a los filtros del CU10; no ve datos de la base. --}}
<form method="POST" action="{{ route('catalogo.inteligente') }}" class="card card-body shadow-sm mb-3 border-primary-subtle" novalidate>
    @csrf
    <label for="frase" class="form-label fw-semibold mb-1">Búsqueda inteligente <span class="cu-etiqueta">(CU32)</span></label>
    <div class="row g-2">
        <div class="col-md-9">
            <input type="text" id="frase" name="frase" value="{{ old('frase', session('busqueda_ia')) }}" maxlength="200"
                   class="form-control @error('frase') is-invalid @enderror"
                   placeholder="Cuéntanos qué buscas: «casa de 3 habitaciones en Equipetrol, máximo 150 mil dólares»">
            @error('frase')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">Buscar con IA</button>
        </div>
    </div>
    <div class="form-text">Entendemos tu frase y aplicamos los filtros por ti; puedes ajustarlos abajo.</div>
</form>
