{{-- CU34: propiedades recomendadas para el prospecto (reglas de afinidad visibles, sin IA) --}}
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5 mb-1">Propiedades recomendadas <span class="cu-etiqueta">(CU34)</span></h2>

        @if (! $recomendadas['aplica'])
            <p class="small text-muted mb-0">Este prospecto está cerrado, descartado o inactivo, por eso no se le recomiendan propiedades.</p>
        @elseif (! $recomendadas['hay_base'])
            <p class="small text-muted mb-0">Todavía no hay propiedades de interés registradas (CU12), así que no hay con qué comparar.</p>
        @elseif (count($recomendadas['items']) === 0)
            <p class="small text-muted mb-0">No hay propiedades disponibles que calcen con sus intereses por ahora.</p>
        @else
            <p class="small text-muted">Propiedades disponibles que se parecen a las que le interesaron, de mayor a menor afinidad.</p>
            <div class="list-group list-group-flush">
                @foreach ($recomendadas['items'] as $item)
                    @php($p = $item['propiedad'])
                    <div class="list-group-item px-0">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <a href="{{ route('catalogo.detalle', $p) }}" class="fw-semibold text-decoration-none">{{ $p->titulo }}</a>
                                <div class="small text-muted">
                                    {{ $p->categoria?->nombre }} &middot; {{ $p->tipopropiedad }} &middot; {{ $p->ubicacion?->zona }}
                                    &middot; USD {{ number_format($p->precio, 0, '.', ',') }}@if ($p->tipopropiedad === 'Alquiler') / mes @endif
                                </div>
                            </div>
                            <span class="badge text-bg-success flex-shrink-0">{{ $item['afinidad'] }}% afín</span>
                        </div>
                        <div class="mt-1">
                            @foreach ($item['razones'] as [$puntos, $texto])
                                <span class="badge text-bg-light border fw-normal">+{{ $puntos }} {{ $texto }}</span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

