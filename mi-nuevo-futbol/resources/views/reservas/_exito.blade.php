{{-- Pop-up de agradecimiento tras reservar. Recibe $ok (datos de la reserva guardados en la sesión). --}}
@push('styles')
<style>
    .exito-overlay {
        position: fixed; inset: 0; z-index: 200; display: grid; place-items: center; padding: 20px;
        background: color-mix(in srgb, var(--fondo) 60%, rgba(0,0,0,0.5));
        backdrop-filter: blur(10px) saturate(130%); -webkit-backdrop-filter: blur(10px) saturate(130%);
        opacity: 0; transition: opacity 0.4s ease; overflow-y: auto;
    }
    .exito-overlay.visible { opacity: 1; }
    .exito-confeti { position: fixed; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 203; }

    .exito-card {
        position: relative; z-index: 202; width: 100%; max-width: 440px; margin: auto; padding: 34px 30px 26px; text-align: center;
        border-radius: 28px; background: var(--superficie);
        box-shadow: 0 40px 90px -30px rgba(0,0,0,0.65), 0 0 0 1px color-mix(in srgb, var(--linea) 8%, transparent);
        opacity: 0; transform: translateY(28px) scale(0.93);
        transition: opacity 0.45s ease, transform 0.6s cubic-bezier(0.2, 0.9, 0.3, 1.25);
    }
    .exito-overlay.visible .exito-card { opacity: 1; transform: none; }
    .exito-overlay.saliendo { opacity: 0; }
    .exito-overlay.saliendo .exito-card { opacity: 0; transform: translateY(16px) scale(0.96); transition-duration: 0.28s; transition-timing-function: ease-in; }

    /* Aparición escalonada del contenido */
    .exito-card .escalon { opacity: 0; transform: translateY(12px); }
    .exito-overlay.visible .escalon { animation: exitoSube 0.55s cubic-bezier(0.2, 0.8, 0.3, 1) forwards; animation-delay: calc(var(--n) * 90ms + 380ms); }
    @keyframes exitoSube { to { opacity: 1; transform: none; } }

    /* Marca de verificación que se dibuja sola */
    .exito-sello { position: relative; width: 92px; height: 92px; margin: 0 auto 18px; }
    .exito-sello::before, .exito-sello::after {
        content: ""; position: absolute; inset: 0; border-radius: 50%; background: var(--floodlight); opacity: 0;
    }
    .exito-overlay.visible .exito-sello::before { animation: exitoOnda 1.8s ease-out 0.5s 2; }
    .exito-overlay.visible .exito-sello::after { animation: exitoOnda 1.8s ease-out 1.1s 2; }
    @keyframes exitoOnda { 0% { transform: scale(0.8); opacity: 0.35; } 100% { transform: scale(1.9); opacity: 0; } }
    .exito-sello svg { position: relative; width: 100%; height: 100%; overflow: visible; }
    .exito-sello .disco { fill: var(--floodlight); transform-origin: 50% 50%; transform: scale(0); }
    .exito-overlay.visible .exito-sello .disco { animation: exitoDisco 0.6s cubic-bezier(0.3, 1.5, 0.5, 1) 0.2s forwards; }
    @keyframes exitoDisco { to { transform: scale(1); } }
    .exito-sello .tilde { fill: none; stroke: var(--texto-acento); stroke-width: 6; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 50; stroke-dashoffset: 50; }
    .exito-overlay.visible .exito-sello .tilde { animation: exitoTilde 0.5s ease-out 0.65s forwards; }
    @keyframes exitoTilde { to { stroke-dashoffset: 0; } }

    .exito-card h2 { font-size: clamp(24px, 6vw, 30px); font-weight: 800; letter-spacing: -0.8px; line-height: 1.12; margin-bottom: 8px; }
    .exito-card .lead { color: var(--texto-suave); font-size: 15px; line-height: 1.5; margin: 0; }
    .exito-estado { display: inline-flex; align-items: center; gap: 8px; margin-top: 14px; padding: 6px 14px 6px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 700; letter-spacing: 0.3px; background: color-mix(in srgb, var(--primario-vis) 13%, transparent); color: var(--texto-suave); }
    .exito-estado::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: var(--primario-vis); box-shadow: 0 0 0 4px color-mix(in srgb, var(--primario-vis) 20%, transparent); }
    .exito-estado.pendiente { background: color-mix(in srgb, var(--acento-vis) 13%, transparent); }
    .exito-estado.pendiente::before { background: var(--acento-vis); box-shadow: 0 0 0 4px color-mix(in srgb, var(--acento-vis) 20%, transparent); }

    .exito-radicado {
        margin: 22px 0 18px; padding: 16px 16px 14px; border-radius: 18px; text-align: left;
        background: linear-gradient(160deg, color-mix(in srgb, var(--floodlight) 14%, var(--superficie-alta)), var(--superficie-alta));
    }
    .exito-radicado small { display: block; font-size: 11px; font-weight: 700; letter-spacing: 1.4px; text-transform: uppercase; color: var(--muted); margin-bottom: 4px; }
    .exito-radicado .fila { display: flex; align-items: center; justify-content: space-between; gap: 8px 10px; flex-wrap: wrap; }
    .exito-radicado strong { font-family: var(--fuente-titulo); font-size: clamp(20px, 5.4vw, 27px); font-weight: 800; letter-spacing: 0.3px; white-space: nowrap; }
    .exito-copiar { flex: none; display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 10px; border: 0; cursor: pointer; font-family: var(--fuente); font-size: 12.5px; font-weight: 600; background: color-mix(in srgb, var(--linea) 9%, transparent); color: var(--texto-suave); transition: background 0.15s, color 0.15s; }
    .exito-copiar:hover { background: color-mix(in srgb, var(--linea) 15%, transparent); color: var(--linea); }
    .exito-copiar.listo { background: color-mix(in srgb, var(--primario-vis) 16%, transparent); color: var(--primario-vis); }

    .exito-detalle { display: grid; gap: 10px; text-align: left; margin: 0 0 16px; padding: 0 4px; font-size: 14px; }
    .exito-detalle div { display: flex; align-items: center; gap: 12px; color: var(--texto-suave); }
    .exito-detalle .icon { color: var(--acento-vis); }
    .exito-detalle span { margin-left: auto; color: var(--linea); font-weight: 600; text-align: right; }
    .exito-nota { font-size: 12.5px; color: var(--muted); margin: 0 0 18px; line-height: 1.5; }
    .exito-card .btn-block { margin-top: 2px; }
    .exito-cancelar { display: flex; gap: 10px; align-items: flex-start; text-align: left; margin: 0 0 14px; padding: 12px 14px; border-radius: 14px; font-size: 13px; line-height: 1.5; color: var(--texto-suave);
        background: color-mix(in srgb, var(--acento-vis) 10%, transparent); border: 1px solid color-mix(in srgb, var(--acento-vis) 28%, transparent); }
    .exito-cancelar .icon { flex: none; margin-top: 2px; color: var(--acento-vis); }
    .exito-cancelar b { color: var(--linea); }
    .exito-cancelar > div > b:first-child { display: block; margin-bottom: 2px; }
    .exito-wa { display: inline-flex; align-items: center; margin-top: 8px; padding: 7px 14px; border-radius: 999px; background: #25D366; color: #06210f; font-weight: 700; font-size: 13px; text-decoration: none; }
    .exito-wa:hover { filter: brightness(1.06); }
    .exito-card { overflow-wrap: anywhere; }
    @media (max-width: 480px) {
        .exito-overlay { padding: 12px; align-items: start; }
        .exito-card { padding: 24px 18px 20px; border-radius: 24px; }
        .exito-sello { width: 72px; height: 72px; margin-bottom: 12px; }
        .exito-radicado { margin: 16px 0 14px; padding: 12px 14px; }
        .exito-detalle { font-size: 13.5px; }
        .exito-detalle div { align-items: flex-start; }
    }

    @media (prefers-reduced-motion: reduce) {
        .exito-overlay, .exito-card, .exito-overlay.visible .escalon, .exito-sello .disco, .exito-sello .tilde { transition: none !important; animation: none !important; opacity: 1; transform: none; stroke-dashoffset: 0; }
        .exito-sello::before, .exito-sello::after { display: none; }
    }
</style>
@endpush

<div class="exito-overlay" id="exitoOverlay" role="dialog" aria-modal="true" aria-labelledby="exitoTitulo" aria-describedby="exitoTexto">
    <canvas class="exito-confeti" id="exitoConfeti" aria-hidden="true"></canvas>
    <div class="exito-card">
        <div class="exito-sello" aria-hidden="true">
            <svg viewBox="0 0 92 92"><circle class="disco" cx="46" cy="46" r="42"/><path class="tilde" d="M28 47 L41 60 L65 34"/></svg>
        </div>

        <h2 id="exitoTitulo" class="escalon" style="--n:0">¡Gracias por elegirnos!</h2>
        <p id="exitoTexto" class="lead escalon" style="--n:1">
            {{ $ok['cliente'] }}, tu {{ ($ok['etiqueta'] ?? '') === 'Cancha' ? 'cancha' : 'cita' }} ha sido <b>reservada exitosamente</b>.
        </p>
        <div class="escalon" style="--n:2">
            <span class="exito-estado {{ $ok['confirmada'] ? '' : 'pendiente' }}">{{ $ok['confirmada'] ? 'Confirmada' : 'Pendiente de confirmación' }}</span>
        </div>

        <div class="exito-radicado escalon" style="--n:3">
            <small>Número de radicado</small>
            <div class="fila">
                <strong id="exitoNumero">{{ $ok['radicado'] }}</strong>
                <button type="button" class="exito-copiar" id="exitoCopiar" aria-label="Copiar número de radicado"><x-icon name="copy" size="15" /> <span>Copiar</span></button>
            </div>
        </div>

        <div class="exito-detalle escalon" style="--n:4">
            <div><x-icon :name="($ok['etiqueta'] ?? '') === 'Cancha' ? 'pitch' : 'sparkles'" size="17" /> {{ $ok['etiqueta'] ?? 'Reserva' }} <span>{{ $ok['recurso'] }}</span></div>
            @if (! empty($ok['profesional']))
                <div><x-icon name="user" size="17" /> Profesional <span>{{ $ok['profesional'] }}</span></div>
            @endif
            <div><x-icon name="calendar" size="17" /> Fecha <span>{{ $ok['fecha'] }}</span></div>
            <div><x-icon name="clock" size="17" /> Horario <span>{{ $ok['hora'] }}</span></div>
        </div>

        <div class="exito-cancelar escalon" style="--n:5">
            <x-icon name="info" size="18" />
            <div>
                <b>¿Necesitas cancelar o cambiar tu {{ ($ok['etiqueta'] ?? '') === 'Cancha' ? 'cancha' : 'cita' }}?</b>
                Comunícate por WhatsApp
                @if ($ok['telefono_negocio'] ?? null) al <b>{{ $ok['telefono_negocio'] }}</b>@endif.
                @if ($ok['whatsapp'] ?? null)<a class="exito-wa" href="{{ $ok['whatsapp'] }}" target="_blank" rel="noopener">Escribir por WhatsApp</a>@endif
            </div>
        </div>

        <p class="exito-nota escalon" style="--n:5">
            <b>Guarda esta reserva:</b> toma un pantallazo o descarga tu comprobante. Menciona tu número de reserva cuando escribas.
            @if ($ok['correo'])<br>Te enviamos la confirmación a <b>{{ $ok['correo'] }}</b>.@elseif (! $ok['confirmada'])<br>El negocio confirmará tu cita muy pronto.@endif
        </p>

        <button type="button" class="btn btn-primary btn-block escalon" style="--n:6" id="exitoGuardar"><x-icon name="download" /> Guardar comprobante</button>
        <button type="button" class="btn btn-secondary btn-block escalon" style="--n:7; margin-top:10px" id="exitoCerrar"><x-icon name="check" /> Entendido</button>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const overlay = document.getElementById('exitoOverlay');
    const cerrar = document.getElementById('exitoCerrar');
    const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const previo = document.activeElement;
    document.body.style.overflow = 'hidden';

    // Entrada: un frame después de pintar, para que corran las transiciones
    requestAnimationFrame(() => requestAnimationFrame(() => { overlay.classList.add('visible'); cerrar.focus({ preventScroll: true }); }));

    function salir() {
        document.removeEventListener('keydown', teclas);
        overlay.classList.add('saliendo');
        document.body.style.overflow = '';
        setTimeout(() => { overlay.remove(); if (previo && previo.focus) previo.focus({ preventScroll: true }); }, sinMovimiento ? 0 : 320);
    }
    function teclas(e) {
        if (e.key === 'Escape') salir();
        if (e.key === 'Tab') {   // el foco se queda dentro del pop-up
            const foco = [...overlay.querySelectorAll('button')];
            const i = foco.indexOf(document.activeElement);
            e.preventDefault();
            foco[(i + (e.shiftKey ? -1 : 1) + foco.length) % foco.length].focus();
        }
    }
    document.addEventListener('keydown', teclas);
    cerrar.addEventListener('click', salir);
    overlay.addEventListener('click', e => { if (e.target === overlay) salir(); });


    // Comprobante: se dibuja como imagen PNG en el propio celular (sin servidor) para guardarla o compartirla
    const ok = @json($ok);
    document.getElementById('exitoGuardar').addEventListener('click', async () => {
        const estilo = getComputedStyle(document.documentElement);
        const v = (n, d) => (estilo.getPropertyValue(n) || '').trim() || d;
        const verde = v('--primario-vis', '#1f8f4a'), fondo = v('--superficie', '#14231a'), texto = v('--linea', '#ffffff');
        const W = 1080, H = 1700, c = document.createElement('canvas');
        c.width = W; c.height = H;
        const x = c.getContext('2d');
        const fuente = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
        const ajustar = (t, max, px, peso) => { let n = px; do { x.font = `${peso} ${n}px ${fuente}`; n -= 2; } while (x.measureText(t).width > max && n > 24); };

        // Fondo y tarjeta
        x.fillStyle = v('--fondo', '#0b1510'); x.fillRect(0, 0, W, H);
        const g = x.createLinearGradient(0, 0, W, 420); g.addColorStop(0, verde); g.addColorStop(1, v('--turf', '#14532d'));
        x.fillStyle = g; x.fillRect(0, 0, W, 420);
        x.fillStyle = fondo; x.beginPath(); x.roundRect(60, 300, W - 120, H - 400, 48); x.fill();

        // Sello de verificación
        x.fillStyle = '#fff'; x.beginPath(); x.arc(W / 2, 300, 92, 0, 7); x.fill();
        x.strokeStyle = verde; x.lineWidth = 22; x.lineCap = 'round'; x.lineJoin = 'round';
        x.beginPath(); x.moveTo(W / 2 - 40, 304); x.lineTo(W / 2 - 10, 336); x.lineTo(W / 2 + 44, 270); x.stroke();

        x.textAlign = 'center';
        x.fillStyle = '#fff'; ajustar(ok.negocio || '', W - 200, 48, 700); x.fillText(ok.negocio || '', W / 2, 120);
        x.fillStyle = 'rgba(255,255,255,.8)'; x.font = `500 30px ${fuente}`; x.fillText('COMPROBANTE DE RESERVA', W / 2, 175);

        x.fillStyle = texto; x.font = `800 58px ${fuente}`; x.fillText('¡Reserva ' + (ok.confirmada ? 'confirmada' : 'recibida') + '!', W / 2, 500);
        ajustar(`Gracias, ${ok.cliente}`, W - 220, 36, 500); x.fillStyle = 'rgba(255,255,255,.7)'; x.fillText(`Gracias, ${ok.cliente}`, W / 2, 560);

        // Radicado
        x.fillStyle = 'rgba(255,255,255,.07)'; x.beginPath(); x.roundRect(120, 610, W - 240, 170, 28); x.fill();
        x.fillStyle = 'rgba(255,255,255,.6)'; x.font = `700 24px ${fuente}`; x.fillText('NÚMERO DE RADICADO', W / 2, 660);
        x.fillStyle = texto; ajustar(ok.radicado, W - 300, 70, 800); x.fillText(ok.radicado, W / 2, 740);

        // Detalles
        const filas = [[ok.etiqueta || 'Reserva', ok.recurso], ...(ok.profesional ? [['Profesional', ok.profesional]] : []), ['Fecha', ok.fecha], ['Horario', ok.hora], ['Estado', ok.confirmada ? 'Confirmada' : 'Pendiente de confirmación']];
        let y = 850;
        filas.forEach(([k, val]) => {
            x.textAlign = 'left'; x.fillStyle = 'rgba(255,255,255,.55)'; x.font = `600 28px ${fuente}`; x.fillText(k, 130, y);
            x.textAlign = 'right'; x.fillStyle = texto; ajustar(String(val), W - 560, 32, 700); x.fillText(String(val), W - 130, y);
            x.strokeStyle = 'rgba(255,255,255,.1)'; x.lineWidth = 2; x.beginPath(); x.moveTo(130, y + 30); x.lineTo(W - 130, y + 30); x.stroke();
            y += 88;
        });

        // Aviso de cancelación por WhatsApp
        const esCancha = (ok.etiqueta || '') === 'Cancha';
        const aviso = [`Para cancelar o cambiar tu ${esCancha ? 'cancha' : 'cita'}, comunícate`, ok.telefono_negocio ? `por WhatsApp al ${ok.telefono_negocio}` : 'por WhatsApp con el negocio'];
        x.fillStyle = 'rgba(255,255,255,.07)'; x.beginPath(); x.roundRect(120, y + 10, W - 240, 140, 24); x.fill();
        x.textAlign = 'center'; x.fillStyle = texto;
        aviso.forEach((t, i) => { ajustar(t, W - 300, 30, i ? 700 : 500); x.fillText(t, W / 2, y + 68 + i * 46); });

        x.textAlign = 'center'; x.fillStyle = 'rgba(255,255,255,.6)'; x.font = `500 26px ${fuente}`;
        x.fillText('Presenta este comprobante al llegar.', W / 2, H - 150);
        x.fillText('¡Gracias por reservar con nosotros!', W / 2, H - 108);

        const nombre = `reserva-${ok.radicado}.png`;
        const blob = await new Promise(r => c.toBlob(r, 'image/png'));
        const archivo = new File([blob], nombre, { type: 'image/png' });
        try {
            // En el celular abre el menú de compartir/guardar (galería, WhatsApp...)
            if (navigator.canShare && navigator.canShare({ files: [archivo] })) { await navigator.share({ files: [archivo], title: 'Mi reserva' }); return; }
        } catch (err) { if (err.name === 'AbortError') return; }
        const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nombre; document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 4000);
    });

    // Copiar el radicado
    const copiar = document.getElementById('exitoCopiar');
    copiar.addEventListener('click', async () => {
        const numero = document.getElementById('exitoNumero').textContent.trim();
        try { await navigator.clipboard.writeText(numero); }
        catch (e) {
            const t = document.createElement('textarea'); t.value = numero; document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); } catch (e2) {} t.remove();
        }
        copiar.classList.add('listo');
        copiar.querySelector('span').textContent = '¡Copiado!';
        setTimeout(() => { copiar.classList.remove('listo'); copiar.querySelector('span').textContent = 'Copiar'; }, 1800);
    });

    // Confeti con los colores de la marca
    if (sinMovimiento) return;
    const lienzo = document.getElementById('exitoConfeti');
    const ctx = lienzo.getContext('2d');
    const estilo = getComputedStyle(document.documentElement);
    const colores = [estilo.getPropertyValue('--floodlight'), estilo.getPropertyValue('--turf-claro'), '#ffffff', estilo.getPropertyValue('--acento-vis'), estilo.getPropertyValue('--primario-vis')]
        .map(c => c.trim()).filter(Boolean);
    let ancho, alto;
    function medir() { const r = window.devicePixelRatio || 1; ancho = lienzo.width = innerWidth * r; alto = lienzo.height = innerHeight * r; ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.scale(r, r); }
    medir();

    const piezas = Array.from({ length: 90 }, () => {
        const angulo = -Math.PI / 2 + (Math.random() - 0.5) * 1.5;
        const fuerza = 7 + Math.random() * 9;
        return {
            x: innerWidth / 2, y: innerHeight * 0.34,
            vx: Math.cos(angulo) * fuerza, vy: Math.sin(angulo) * fuerza,
            g: 0.28 + Math.random() * 0.12, r: Math.random() * Math.PI, vr: (Math.random() - 0.5) * 0.35,
            w: 6 + Math.random() * 7, h: 3 + Math.random() * 4, c: colores[Math.floor(Math.random() * colores.length)],
            redonda: Math.random() < 0.3,
        };
    });
    const inicio = performance.now() + 450;   // arranca cuando la tarjeta ya apareció
    function cuadro(t) {
        if (!document.body.contains(lienzo)) return;
        const vida = t - inicio;
        if (vida < 0) return requestAnimationFrame(cuadro);
        ctx.clearRect(0, 0, innerWidth, innerHeight);
        let vivas = 0;
        piezas.forEach(p => {
            p.vy += p.g; p.vx *= 0.992; p.x += p.vx; p.y += p.vy; p.r += p.vr;
            const opacidad = Math.max(0, 1 - vida / 2600);
            if (opacidad <= 0 || p.y > innerHeight + 20) return;
            vivas++;
            ctx.save(); ctx.globalAlpha = opacidad; ctx.translate(p.x, p.y); ctx.rotate(p.r); ctx.fillStyle = p.c;
            if (p.redonda) { ctx.beginPath(); ctx.arc(0, 0, p.h, 0, 6.3); ctx.fill(); } else ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
            ctx.restore();
        });
        if (vivas) requestAnimationFrame(cuadro); else lienzo.remove();
    }
    requestAnimationFrame(cuadro);
    addEventListener('resize', medir);
})();
</script>
@endpush
