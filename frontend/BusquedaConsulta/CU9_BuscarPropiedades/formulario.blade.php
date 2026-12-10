{{-- CU9: búsqueda por palabra clave (el código LIT-0007 también funciona, aunque no se muestra aquí) · CU10: filtros avanzados --}}
<form method="GET" action="{{ route('catalogo.index') }}" novalidate>
    <div class="row g-2 mb-3">
        <div class="col-md-9">
            <input type="text" name="q" value="{{ $busqueda }}" class="form-control @error('q') is-invalid @enderror"
                   placeholder="Busca por título, zona, sector o dirección">
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">Buscar</button>
        </div>
    </div>

    @include('busquedaconsulta::CU10_FiltrarPropiedades.filtros')
</form>
