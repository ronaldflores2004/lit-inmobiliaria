@extends('layouts.app')

@section('titulo', 'Catálogo de propiedades - LIT Inmobiliaria')

@section('contenido')
<h1 class="h3 mb-1">Catálogo de propiedades <span class="cu-etiqueta">(CU9)</span></h1>
<p class="text-muted">Propiedades disponibles en Santa Cruz de la Sierra, dentro del 4.º anillo.</p>

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('aviso_ia'))
    <div class="alert alert-warning">{{ session('aviso_ia') }}</div>
@endif

{{-- Formulario CU9 (palabra clave) + CU10 (filtros). Se reutiliza con y sin pestañas. --}}
@php
    // Con IA disponible se abre la pestaña inteligente, salvo que ya haya una búsqueda o filtros manuales o el error venga del otro formulario.
    $abrirInteligente = $iaDisponible && (session('busqueda_ia') || $errors->has('frase') || (! $filtros->hay() && $busqueda === '' && ! $errors->any()));
@endphp

@if ($iaDisponible)
    <div class="card shadow-sm mb-4" id="buscadores">
        <div class="card-header bg-white border-bottom-0 pb-0">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link @if ($abrirInteligente) active @endif" data-pestana="panel-inteligente"
                            role="tab" aria-selected="{{ $abrirInteligente ? 'true' : 'false' }}">✨ Búsqueda inteligente <span class="cu-etiqueta">(CU32)</span></button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link @if (! $abrirInteligente) active @endif" data-pestana="panel-clave"
                            role="tab" aria-selected="{{ $abrirInteligente ? 'false' : 'true' }}">Palabras clave y filtros</button>
                </li>
            </ul>
        </div>
        <div class="card-body">
            <div id="panel-inteligente" class="@if (! $abrirInteligente) d-none @endif" role="tabpanel">
                @include('busquedaconsulta::CU32_BusquedaInteligente.caja')
            </div>
            <div id="panel-clave" class="@if ($abrirInteligente) d-none @endif" role="tabpanel">
                @include('busquedaconsulta::CU9_BuscarPropiedades.formulario')
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    (function () {
        var botones = document.querySelectorAll('#buscadores [data-pestana]');
        botones.forEach(function (boton) {
            boton.addEventListener('click', function () {
                botones.forEach(function (b) {
                    var activo = b === boton;
                    b.classList.toggle('active', activo);
                    b.setAttribute('aria-selected', activo ? 'true' : 'false');
                    document.getElementById(b.dataset.pestana).classList.toggle('d-none', !activo);
                });
            });
        });
    })();
    </script>
    @endpush
@else
    <div class="card card-body shadow-sm mb-4">
        @include('busquedaconsulta::CU9_BuscarPropiedades.formulario')
    </div>
@endif

@if ($filtros->hay() || $busqueda !== '')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        @if ($busqueda !== '')
            <span class="badge text-bg-secondary">Búsqueda: {{ $busqueda }}</span>
        @endif
        @foreach ($filtros->activos() as $activo)
            <span class="badge text-bg-light border">{{ $activo }}</span>
        @endforeach
        <a href="{{ route('catalogo.index') }}" class="small">Limpiar filtros</a>
    </div>
@endif

<div class="row g-3">
    @forelse ($propiedades as $p)
        <div class="col-md-6 col-lg-4">
            <a href="{{ route('catalogo.detalle', $p) }}" class="card h-100 shadow-sm text-decoration-none text-body">
                @if ($p->imagenPrincipal)
                    <img src="{{ asset($p->imagenPrincipal->ruta) }}" class="card-img-top" alt="{{ $p->titulo }}" loading="lazy"
                         style="height: 190px; object-fit: cover">
                @else
                    <div class="bg-secondary-subtle text-center text-muted d-flex align-items-center justify-content-center"
                         style="height: 190px">Sin imagen</div>
                @endif

                <div class="card-body">
                    <h2 class="h6 mb-1">{{ $p->titulo }}</h2>
                    <p class="text-muted small mb-2">
                        {{ $p->categoria?->nombre }} &middot; {{ $p->tipopropiedad }}
                        @if ($p->ubicacion?->zona) &middot; {{ $p->ubicacion->zona }} @endif
                        @if ($p->sector) &middot; {{ $p->sector }} @endif
                    </p>
                    <p class="fw-bold mb-0">USD {{ number_format($p->precio, 0, '.', ',') }}@if ($p->tipopropiedad === 'Alquiler') <small class="text-muted fw-normal">/ mes</small>@endif</p>
                </div>
            </a>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-light border text-center mb-0">
                @if ($busqueda !== '' || $filtros->hay())
                    No encontramos propiedades que coincidan con tu búsqueda.
                    <a href="{{ route('catalogo.index') }}">Ver todo el catálogo</a>
                @else
                    Por ahora no hay propiedades disponibles. Vuelve pronto.
                @endif
            </div>
        </div>
    @endforelse
</div>

<div class="mt-4">{{ $propiedades->links('pagination::bootstrap-5') }}</div>
@endsection
