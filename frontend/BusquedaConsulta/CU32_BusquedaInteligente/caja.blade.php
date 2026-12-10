{{-- CU32: Búsqueda inteligente. La IA solo traduce la frase a los filtros del CU10; no ve datos de la base.
     Búsqueda por voz: el navegador (Web Speech API) convierte el habla en texto y lo escribe en el campo; el servidor solo recibe texto. --}}
<form method="POST" action="{{ route('catalogo.inteligente') }}" class="card card-body shadow-sm mb-3 border-primary-subtle" novalidate>
    @csrf
    <label for="frase" class="form-label fw-semibold mb-1">Búsqueda inteligente <span class="cu-etiqueta">(CU32)</span></label>
    <div class="row g-2">
        <div class="col-md-9">
            <div class="input-group has-validation">
                <input type="text" id="frase" name="frase" value="{{ old('frase', session('busqueda_ia')) }}" maxlength="200"
                       class="form-control @error('frase') is-invalid @enderror"
                       placeholder="Cuéntanos qué buscas: «casa de 3 habitaciones en Equipetrol, máximo 150 mil dólares»">
                <button type="button" id="btn-voz" class="btn btn-outline-secondary d-none" aria-pressed="false"
                        title="Buscar por voz" aria-label="Buscar por voz">🎤 <span id="voz-texto">Voz</span></button>
                @error('frase')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">Buscar con IA</button>
        </div>
    </div>
    <div class="form-text">Entendemos tu frase y aplicamos los filtros por ti; puedes ajustarlos abajo.</div>
    <div id="voz-estado" class="form-text text-primary d-none" role="status" aria-live="polite"></div>
</form>

@push('scripts')
<script>
(function () {
    var boton = document.getElementById('btn-voz');
    var Reconocimiento = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!boton || !Reconocimiento) { return; } // navegador sin soporte: el botón queda oculto y se escribe a mano

    var campo = document.getElementById('frase');
    var estado = document.getElementById('voz-estado');
    var etiqueta = document.getElementById('voz-texto');
    var reconocimiento = null;
    var escuchando = false;

    function mensaje(texto) {
        estado.textContent = texto;
        estado.classList.toggle('d-none', texto === '');
    }
    function terminar() {
        escuchando = false;
        boton.setAttribute('aria-pressed', 'false');
        boton.classList.replace('btn-danger', 'btn-outline-secondary');
        etiqueta.textContent = 'Voz';
    }

    boton.classList.remove('d-none');
    boton.addEventListener('click', function () {
        if (escuchando && reconocimiento) { reconocimiento.stop(); return; }

        reconocimiento = new Reconocimiento();
        reconocimiento.lang = 'es-BO';
        reconocimiento.interimResults = true;
        reconocimiento.maxAlternatives = 1;
        var final = '';

        reconocimiento.onstart = function () {
            escuchando = true;
            boton.setAttribute('aria-pressed', 'true');
            boton.classList.replace('btn-outline-secondary', 'btn-danger');
            etiqueta.textContent = 'Escuchando…';
            mensaje('Habla ahora, por ejemplo: «casa en venta en Equipetrol hasta 150 mil dólares».');
        };
        reconocimiento.onresult = function (evento) {
            var parcial = '';
            for (var i = evento.resultIndex; i < evento.results.length; i++) {
                if (evento.results[i].isFinal) { final += evento.results[i][0].transcript; }
                else { parcial += evento.results[i][0].transcript; }
            }
            campo.value = (final + parcial).trim().slice(0, 200);
        };
        reconocimiento.onerror = function (evento) {
            var causas = {
                'not-allowed': 'No diste permiso al micrófono. Actívalo en el candado de la barra de direcciones.',
                'service-not-allowed': 'El navegador no permite el reconocimiento de voz aquí.',
                'no-speech': 'No te escuché. Prueba de nuevo.',
                'audio-capture': 'No se encontró un micrófono.',
                'network': 'Sin conexión con el servicio de voz del navegador.'
            };
            mensaje(causas[evento.error] || 'No se pudo usar la voz. Escribe tu búsqueda.');
        };
        reconocimiento.onend = function () {
            terminar();
            if (final.trim().length >= 3) {
                campo.value = final.trim().slice(0, 200);
                mensaje('Buscando: «' + campo.value + '»…');
                campo.form.submit(); // misma ruta y mismas validaciones que escribir la frase
            }
        };

        try { reconocimiento.start(); } catch (e) { terminar(); }
    });
})();
</script>
@endpush
