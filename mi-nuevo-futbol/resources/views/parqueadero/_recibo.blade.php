{{-- Comprobante de ingreso o de salida (tarjeta emergente). Recibe $recibo (datos guardados en la sesión; con 'es_ingreso' es el ticket de entrada) y $negocio. --}}
@php
    $esIngreso = ! empty($recibo['es_ingreso']);
    $datosImpresion = $recibo + [
        'negocio' => $negocio->name,
        'nit' => trim((string) $negocio->nit),
        'direccion' => trim((string) $negocio->direccion),
        'telefono' => trim((string) $negocio->telefono_contacto),
        'es_ingreso' => $esIngreso,
    ];
    if (! $esIngreso) {
        $datosImpresion['total'] = '$ ' . number_format($recibo['valor'], 0, ',', '.');
    }
@endphp
@push('styles')
<style>
    .rec-overlay {
        position: fixed; inset: 0; z-index: 200; display: grid; place-items: center; padding: 20px;
        background: color-mix(in srgb, var(--fondo) 60%, rgba(0,0,0,0.5));
        backdrop-filter: blur(10px) saturate(130%); -webkit-backdrop-filter: blur(10px) saturate(130%);
        opacity: 0; transition: opacity 0.4s ease; overflow-y: auto;
    }
    .rec-overlay.visible { opacity: 1; }
    .rec-card {
        position: relative; width: 100%; max-width: 420px; margin: auto; padding: 30px 28px 24px; text-align: center;
        border-radius: 28px; background: var(--superficie);
        box-shadow: 0 40px 90px -30px rgba(0,0,0,0.65), 0 0 0 1px color-mix(in srgb, var(--linea) 8%, transparent);
        opacity: 0; transform: translateY(28px) scale(0.94);
        transition: opacity 0.45s ease, transform 0.6s cubic-bezier(0.2, 0.9, 0.3, 1.25);
    }
    .rec-overlay.visible .rec-card { opacity: 1; transform: none; }
    .rec-overlay.saliendo { opacity: 0; }
    .rec-overlay.saliendo .rec-card { opacity: 0; transform: translateY(16px) scale(0.96); transition-duration: 0.28s; transition-timing-function: ease-in; }

    .rec-card .escalon { opacity: 0; transform: translateY(12px); }
    .rec-overlay.visible .escalon { animation: recSube 0.55s cubic-bezier(0.2, 0.8, 0.3, 1) forwards; animation-delay: calc(var(--n) * 80ms + 300ms); }
    @keyframes recSube { to { opacity: 1; transform: none; } }

    .rec-contacto { margin: -10px 0 16px; font-size: 12.5px; color: var(--muted); }
    .rec-negocio { font-size: 11.5px; font-weight: 700; letter-spacing: 1.6px; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; }

    /* Sello de verificación que se dibuja solo */
    .rec-sello { position: relative; width: 78px; height: 78px; margin: 0 auto 14px; }
    .rec-sello::before, .rec-sello::after { content: ""; position: absolute; inset: 0; border-radius: 50%; background: var(--floodlight); opacity: 0; }
    .rec-overlay.visible .rec-sello::before { animation: recOnda 1.8s ease-out 0.4s 2; }
    .rec-overlay.visible .rec-sello::after { animation: recOnda 1.8s ease-out 1s 2; }
    @keyframes recOnda { 0% { transform: scale(0.8); opacity: 0.35; } 100% { transform: scale(1.8); opacity: 0; } }
    .rec-sello svg { position: relative; width: 100%; height: 100%; overflow: visible; }
    .rec-sello .disco { fill: var(--floodlight); transform-origin: 50% 50%; transform: scale(0); }
    .rec-overlay.visible .rec-sello .disco { animation: recDisco 0.6s cubic-bezier(0.3, 1.5, 0.5, 1) 0.15s forwards; }
    @keyframes recDisco { to { transform: scale(1); } }
    .rec-sello .tilde { fill: none; stroke: var(--texto-acento); stroke-width: 6; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 50; stroke-dashoffset: 50; }
    .rec-overlay.visible .rec-sello .tilde { animation: recTilde 0.5s ease-out 0.55s forwards; }
    @keyframes recTilde { to { stroke-dashoffset: 0; } }

    .rec-card h2 { font-size: clamp(22px, 6vw, 27px); font-weight: 800; letter-spacing: -0.6px; line-height: 1.15; margin: 0 0 12px; }
    .rec-placa {
        display: inline-flex; align-items: center; gap: 10px; padding: 8px 16px 8px 12px; border-radius: 12px;
        font-family: var(--fuente-titulo); font-size: 22px; font-weight: 800; letter-spacing: 3px;
        background: color-mix(in srgb, var(--acento-vis) 14%, transparent); border: 1px solid color-mix(in srgb, var(--acento-vis) 32%, transparent);
    }
    .rec-placa .icon { color: var(--acento-vis); }
    .rec-tipo { display: block; margin-top: 8px; font-size: 13px; color: var(--muted); }

    .rec-total {
        margin: 20px 0 16px; padding: 16px 18px 14px; border-radius: 18px; text-align: left;
        background: linear-gradient(160deg, color-mix(in srgb, var(--floodlight) 14%, var(--superficie-alta)), var(--superficie-alta));
    }
    .rec-total small { display: block; font-size: 11px; font-weight: 700; letter-spacing: 1.4px; text-transform: uppercase; color: var(--muted); margin-bottom: 2px; }
    .rec-total strong { display: block; font-family: var(--fuente-titulo); font-size: clamp(34px, 9vw, 42px); font-weight: 800; letter-spacing: -1px; line-height: 1.1; }

    .rec-total strong.rec-fecha { font-size: clamp(20px, 5.5vw, 25px); letter-spacing: 0; }

    .rec-detalle { display: grid; gap: 11px; text-align: left; margin: 0 0 18px; padding: 0 4px; font-size: 14px; }
    .rec-detalle div { display: flex; align-items: center; gap: 12px; color: var(--texto-suave); }
    .rec-detalle .icon { color: var(--acento-vis); flex: none; }
    .rec-detalle span { margin-left: auto; color: var(--linea); font-weight: 600; text-align: right; }

    .rec-botones { display: grid; grid-template-columns: auto 1fr; gap: 10px; }

    @media (prefers-reduced-motion: reduce) {
        .rec-overlay, .rec-card, .rec-overlay.visible .escalon { transition: none !important; animation: none !important; opacity: 1; transform: none; }
        .rec-sello .disco { transform: none; animation: none !important; } .rec-sello .tilde { stroke-dashoffset: 0; animation: none !important; }
        .rec-sello::before, .rec-sello::after { display: none; }
    }

    .rec-ajustes { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 12px; font-size: 12.5px; color: var(--muted); }
    .rec-ajustes label { display: flex; align-items: center; gap: 6px; margin: 0; text-transform: none; letter-spacing: 0; font-size: 12.5px; }
    .rec-ajustes select, .rec-ajustes input { width: auto; padding: 4px 8px; min-height: 32px; font-size: 12.5px; }
    .rec-ajustes input { width: 76px; }
    .rec-ajustes [hidden] { display: none; }
    .rec-ayuda { margin-top: 8px; font-size: 12px; color: var(--muted); }

    /* Al imprimir sale solo el ticket de texto, en negro y al ancho del papel */
    #ticketPapel { display: none; }
    @media print {
        @page { margin: 0; }
        html, body { background: #fff !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; }
        body:has(> #ticketPapel) > :not(#ticketPapel) { display: none !important; }
        #ticketPapel { display: block; width: var(--ancho-ticket, 48mm); max-width: 100%; margin: 0 auto; padding: 2mm 0 6mm; color: #000; font-family: Arial, Helvetica, sans-serif; font-size: 9pt; line-height: 1.35; text-align: center; overflow-wrap: anywhere; }
        #ticketPapel .t-fuerte { font-weight: 700; }
        #ticketPapel .t-grande { font-size: 20pt; font-weight: 800; letter-spacing: 1px; line-height: 1.2; }
        #ticketPapel .t-medio { font-size: 12pt; font-weight: 800; }
        #ticketPapel hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
    }
</style>
@endpush

<div class="rec-overlay" id="recOverlay" role="dialog" aria-modal="true" aria-labelledby="recTitulo">
    <div class="rec-card">
        <div class="rec-negocio escalon" style="--n:0">{{ $negocio->name }}</div>
        @if (filled($negocio->nit) || filled($negocio->direccion) || filled($negocio->telefono_contacto))
            <div class="rec-contacto escalon" style="--n:0">{{ collect([filled($negocio->nit) ? 'NIT ' . trim($negocio->nit) : null, trim((string) $negocio->direccion), filled($negocio->telefono_contacto) ? 'Tel. ' . trim($negocio->telefono_contacto) : null])->filter()->implode(' · ') }}</div>
        @endif

        <div class="rec-sello" aria-hidden="true">
            <svg viewBox="0 0 92 92"><circle class="disco" cx="46" cy="46" r="42"/><path class="tilde" d="M28 47 L41 60 L65 34"/></svg>
        </div>

        <h2 id="recTitulo" class="escalon" style="--n:1">{{ $esIngreso ? 'Ticket de ingreso' : 'Salida registrada' }}</h2>
        <div class="escalon" style="--n:2">
            <span class="rec-placa"><x-icon :name="\App\Models\TipoVehiculo::iconoPara($recibo['vehiculo'])" size="22" /> {{ $recibo['placa'] }}</span>
            <span class="rec-tipo">{{ $recibo['vehiculo'] }}</span>
        </div>

        <div class="rec-total escalon" style="--n:3">
            @if ($esIngreso)
                <small>Fecha y hora de ingreso</small>
                <strong class="rec-fecha">{{ $recibo['entrada'] }}</strong>
            @else
                <small>Total a cobrar</small>
                <strong>$ {{ number_format($recibo['valor'], 0, ',', '.') }}</strong>
            @endif
        </div>

        <div class="rec-detalle escalon" style="--n:4">
            @unless ($esIngreso)
                <div><x-icon name="log-in" size="17" /> Entrada <span>{{ $recibo['entrada'] }}</span></div>
                <div><x-icon name="log-out" size="17" /> Salida <span>{{ $recibo['salida'] }}</span></div>
                <div><x-icon name="clock" size="17" /> Tiempo <span>{{ $recibo['duracion'] }}</span></div>
            @endunless
            <div><x-icon name="tag" size="17" /> Tarifa <span>{{ $recibo['tarifa'] }}</span></div>
            @if (! empty($recibo['cuenta']))
                <div style="align-items:flex-start"><x-icon name="dollar" size="17" /> Cuenta <span>@foreach ($recibo['cuenta'] as $renglon){{ $renglon }}<br>@endforeach</span></div>
            @endif
            @if (! $esIngreso && ($recibo['descuento'] ?? 0) > 0)
                <div><x-icon name="tag" size="17" /> Descuento <span>- $ {{ number_format($recibo['descuento'], 0, ',', '.') }}@if (! empty($recibo['motivo'])) ({{ $recibo['motivo'] }})@endif</span></div>
            @endif
            @if (! $esIngreso && ! empty($recibo['metodo']))
                <div><x-icon name="receipt" size="17" /> Pago <span>{{ ucfirst($recibo['metodo']) }}</span></div>
            @endif
            @if (! empty($recibo['atendio']))
                <div><x-icon name="user" size="17" /> Atendió <span>{{ $recibo['atendio'] }}</span></div>
            @endif
        </div>

        <div class="rec-botones escalon" style="--n:5">
            <button type="button" class="btn btn-secondary" id="recImprimir"><x-icon name="receipt" size="16" /> Imprimir</button>
            <button type="button" class="btn btn-primary" id="recCerrar"><x-icon name="check" /> Entendido</button>
        </div>

        <div class="rec-ajustes">
            <label>Papel
                <select id="recPapel">
                    <option value="58">58 mm</option>
                    <option value="80">80 mm</option>
                    <option value="otro">Otro</option>
                </select>
            </label>
            <label id="recOtroCampo" hidden><input type="number" id="recOtro" min="40" max="210" step="1" aria-label="Ancho del papel en milímetros"> mm</label>
            <label id="recModoCampo" hidden>Imprimir con
                <select id="recModo">
                    <option value="rawbt">Bluetooth (RawBT)</option>
                    <option value="sistema">Sistema</option>
                </select>
            </label>
        </div>
        <div class="rec-ayuda" id="recAyuda" hidden></div>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const overlay = document.getElementById('recOverlay');
    const cerrar = document.getElementById('recCerrar');
    const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.body.appendChild(overlay);   // directo en <body>, para imprimir solo el comprobante
    document.body.style.overflow = 'hidden';

    // Entrada: un frame después de pintar, para que corran las transiciones
    requestAnimationFrame(() => requestAnimationFrame(() => { overlay.classList.add('visible'); cerrar.focus({ preventScroll: true }); }));

    function salir() {
        document.removeEventListener('keydown', teclas);
        overlay.classList.add('saliendo');
        document.body.style.overflow = '';
        const papel = document.getElementById('ticketPapel'); if (papel) papel.remove();
        setTimeout(() => overlay.remove(), sinMovimiento ? 0 : 320);
    }
    function teclas(e) {
        if (e.key === 'Escape') salir();
        if (e.key === 'Tab') {   // el foco se queda dentro del comprobante
            const f = [...overlay.querySelectorAll('button, select, input')].filter(x => x.offsetParent);
            const i = f.indexOf(document.activeElement);
            e.preventDefault();
            f[(i + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
        }
    }
    document.addEventListener('keydown', teclas);
    cerrar.addEventListener('click', salir);
    overlay.addEventListener('click', e => { if (e.target === overlay) salir(); });

    // ---------- Impresión ---------- (el ajuste se guarda en cada celular o computador)
    const datos = @json($datosImpresion);
    const papel = document.getElementById('recPapel');
    const otro = document.getElementById('recOtro');
    const modo = document.getElementById('recModo');
    const ayuda = document.getElementById('recAyuda');
    const esAndroid = /Android/i.test(navigator.userAgent);
    const esIphone = /iPhone|iPad|iPod/i.test(navigator.userAgent);
    const leer = (k, def) => { try { return localStorage.getItem(k) || def; } catch (e) { return def; } };
    const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} };

    const ticket = document.createElement('div');
    ticket.id = 'ticketPapel';
    document.body.appendChild(ticket);

    // Contenido del ticket, el mismo para los dos modos de impresión: [texto, estilo]; null = línea separadora
    const lineas = [
        [datos.negocio, 'fuerte'],
        ...(datos.nit ? [['NIT ' + datos.nit]] : []),
        ...(datos.direccion ? [[datos.direccion]] : []),
        ...(datos.telefono ? [['Tel. ' + datos.telefono]] : []),
        [datos.es_ingreso ? 'TICKET DE INGRESO' : 'COMPROBANTE DE SALIDA'],
        null,
        ['Placa'],
        [datos.placa, 'grande'],
        [datos.vehiculo],
        null,
        ...(datos.es_ingreso
            ? [['Fecha y hora de ingreso'], [datos.entrada, 'medio']]
            : [['Entrada: ' + datos.entrada], ['Salida: ' + datos.salida], ['Tiempo: ' + datos.duracion], null, ['TOTAL'], [datos.total, 'grande']]),
        null,
        ['Tarifa: ' + datos.tarifa],
        ...(datos.cuenta || []).map(r => [r]),
        ...(!datos.es_ingreso && datos.descuento > 0 ? [['Descuento: -$ ' + Number(datos.descuento).toLocaleString('es-CO')]] : []),
        ...(!datos.es_ingreso && datos.metodo ? [['Pago: ' + datos.metodo]] : []),
        ...(datos.atendio ? [['Atendió: ' + datos.atendio]] : []),
        ...(datos.es_ingreso ? [['Conserve este ticket para retirar su vehículo.']] : [['¡Gracias por su visita!']]),
    ];

    lineas.forEach(l => {
        const el = document.createElement(l ? 'div' : 'hr');
        if (l) { el.textContent = l[0]; if (l[1]) el.className = 't-' + l[1]; }
        ticket.appendChild(el);
    });

    const anchoPapel = () => {
        const mm = Number(papel.value === 'otro' ? otro.value : papel.value);
        return Math.min(210, Math.max(40, mm || 58));
    };
    const anchoUtil = () => anchoPapel() - (anchoPapel() < 70 ? 10 : 8);   // margen que la impresora no alcanza

    // Comandos ESC/POS (el idioma de las impresoras térmicas). Sin tildes: cada marca usa una tabla distinta.
    function escpos() {
        const columnas = Math.floor(anchoUtil() * 8 / 12);   // 58 mm = 32 letras, 80 mm = 48
        const limpiar = t => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[¡¿]/g, '').replace(/\s/g, ' ').replace(/[^\x20-\x7e]/g, '?');
        const partir = (texto, max) => {
            const filas = [''];
            limpiar(texto).split(' ').filter(Boolean).forEach(p => {
                const fila = filas[filas.length - 1];
                if (fila && (fila + ' ' + p).length <= max) filas[filas.length - 1] = fila + ' ' + p;
                else {
                    if (fila) filas.push('');
                    while (p.length > max) { filas[filas.length - 1] = p.slice(0, max); filas.push(''); p = p.slice(max); }
                    filas[filas.length - 1] = p;
                }
            });
            return filas;
        };

        let s = '\x1b@' + '\x1ba\x01';   // reiniciar y centrar
        lineas.forEach(l => {
            if (!l) { s += '-'.repeat(columnas) + '\n'; return; }
            const [texto, estilo] = l;
            const tamano = estilo === 'grande' ? 0x11 : estilo === 'medio' ? 0x01 : 0;   // doble ancho y alto / doble alto
            s += '\x1bE' + (estilo ? '\x01' : '\x00') + '\x1d!' + String.fromCharCode(tamano);
            s += partir(texto, tamano === 0x11 ? Math.floor(columnas / 2) : columnas).join('\n') + '\n';
            s += '\x1d!\x00\x1bE\x00';
        });
        s += '\n\n\n';
        if (anchoPapel() >= 70) s += '\x1dVB\x00';   // las de 80 mm suelen tener cortador

        return s;
    }

    function ajustar() {
        document.getElementById('recOtroCampo').hidden = papel.value !== 'otro';
        ticket.style.setProperty('--ancho-ticket', anchoUtil() + 'mm');
        let texto = '';
        if (esAndroid && modo.value === 'rawbt') texto = 'Necesitas la app gratuita RawBT con la impresora emparejada por Bluetooth.';
        if (esIphone) texto = 'En iPhone solo imprime en impresoras compatibles con AirPrint; la mayoría de las Bluetooth de 58 mm no lo son.';
        ayuda.textContent = texto;
        ayuda.hidden = !texto;
    }

    const guardado = leer('pq_papel', '58');
    papel.value = ['58', '80'].includes(guardado) ? guardado : 'otro';
    otro.value = guardado;
    modo.value = leer('pq_modo', 'rawbt');
    document.getElementById('recModoCampo').hidden = !esAndroid;
    ajustar();

    [papel, otro, modo].forEach(c => c.addEventListener('change', () => {
        guardar('pq_papel', String(anchoPapel()));
        guardar('pq_modo', modo.value);
        ajustar();
    }));

    document.getElementById('recImprimir').addEventListener('click', () => {
        if (esAndroid && modo.value === 'rawbt') {
            // Se entrega a RawBT; si no está instalada, Android abre la tienda para instalarla
            location.href = 'intent:base64,' + btoa(escpos()) + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;';
        } else {
            window.print();
        }
    });
})();
</script>
@endpush
