/*
 * Compatibilidad con celulares viejos (navegadores anteriores a 2023).
 *
 * Las pantallas usan color-mix(), inset, clamp() y "gap" en flex. Un navegador viejo no los entiende
 * y la página sale sin colores y con todo montado. Aquí se traducen a CSS que sí entiende.
 * En un navegador actual este archivo no hace nada. Para probarlo en el computador: añadir ?compat=1
 *
 * Importante: escrito sin sintaxis moderna (nada de ?. ni ??) para que el navegador viejo lo pueda leer.
 */
(function () {
    'use strict';
    if (!window.CSS || !CSS.supports) return;

    var forzar = /[?&]compat=1/.test(location.search);
    var sinMezcla = forzar || !CSS.supports('color', 'color-mix(in srgb, red 50%, blue)');
    var sinInset = forzar || !CSS.supports('inset', '0');
    var sinClamp = forzar || !CSS.supports('width', 'clamp(1px, 2px, 3px)');
    var sinGap = !hayGapEnFlex();
    if (!sinMezcla && !sinInset && !sinClamp && !sinGap) return;

    var raiz = document.documentElement;
    var hojas = Array.prototype.map.call(document.querySelectorAll('style'), function (el) {
        return { el: el, original: el.textContent };
    });

    /* ---------- Utilidades de texto ---------- */

    // Reemplaza cada llamada nombre(...) respetando paréntesis anidados
    function reemplazarFuncion(texto, nombre, fn) {
        var salida = '', desde = 0, buscar = nombre + '(', i;
        while ((i = texto.indexOf(buscar, desde)) !== -1) {
            // "min(" no debe coincidir dentro de "minmax(" ni de otra palabra
            if (i > 0 && /[a-zA-Z-]/.test(texto.charAt(i - 1))) {
                salida += texto.slice(desde, i + buscar.length);
                desde = i + buscar.length;
                continue;
            }
            var nivel = 1, j = i + buscar.length;
            for (; j < texto.length && nivel; j++) {
                if (texto.charAt(j) === '(') nivel++;
                else if (texto.charAt(j) === ')') nivel--;
            }
            var dentro = texto.slice(i + buscar.length, j - 1);
            var nuevo = fn(dentro);
            salida += texto.slice(desde, i) + (nuevo === null ? texto.slice(i, j) : nuevo);
            desde = j;
        }
        return salida + texto.slice(desde);
    }

    function partir(texto) { // separa por comas de primer nivel
        var partes = [], nivel = 0, actual = '';
        for (var i = 0; i < texto.length; i++) {
            var c = texto.charAt(i);
            if (c === '(') nivel++;
            if (c === ')') nivel--;
            if (c === ',' && !nivel) { partes.push(actual.trim()); actual = ''; } else actual += c;
        }
        partes.push(actual.trim());
        return partes;
    }

    /* ---------- Colores ---------- */

    function variable(nombre) {
        var donde = [document.body, raiz, document.querySelector('[style*="' + nombre + '"]')];
        for (var i = 0; i < donde.length; i++) {
            if (!donde[i]) continue;
            var v = getComputedStyle(donde[i]).getPropertyValue(nombre).trim();
            if (v) return v;
        }
        return null;
    }

    // Devuelve [r, g, b, a] o null si no se puede calcular
    function color(texto, nivel) {
        texto = texto.trim();
        if (nivel > 8) return null;
        var m;
        if ((m = /^var\(([\s\S]*)\)$/.exec(texto))) {
            var args = partir(m[1]);
            var valor = variable(args[0]) || args[1];
            return valor ? color(valor, nivel + 1) : null;
        }
        if ((m = /^color-mix\(([\s\S]*)\)$/.exec(texto))) return mezcla(m[1], nivel + 1);
        if ((m = /^#([0-9a-f]+)$/i.exec(texto))) {
            var h = m[1];
            if (h.length === 3) h = h.replace(/./g, '$&$&');
            if (h.length !== 6) return null;
            return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16), 1];
        }
        if ((m = /^rgba?\(([^)]*)\)$/i.exec(texto))) {
            var n = m[1].split(',').map(parseFloat);
            return [n[0], n[1], n[2], n.length > 3 ? n[3] : 1];
        }
        if (texto === 'white') return [255, 255, 255, 1];
        if (texto === 'black') return [0, 0, 0, 1];
        if (texto === 'transparent') return [0, 0, 0, 0];
        return null;
    }

    function mezcla(dentro, nivel) {
        var partes = partir(dentro); // "in srgb", "colorA 20%", "colorB"
        if (partes.length !== 3) return null;
        var lados = [partes[1], partes[2]].map(function (p) {
            var m = /^([\s\S]*?)\s+([\d.]+)%$/.exec(p);
            return { c: color(m ? m[1] : p, nivel), p: m ? parseFloat(m[2]) / 100 : null };
        });
        var a = lados[0], b = lados[1];
        if (!a.c || !b.c) return null;
        if (a.p === null) a.p = b.p === null ? 0.5 : 1 - b.p;
        if (b.p === null) b.p = 1 - a.p;
        var pa = a.p / (a.p + b.p), pb = 1 - pa;
        var alfa = a.c[3] * pa + b.c[3] * pb;
        var rgb = [0, 1, 2].map(function (i) {
            return alfa ? Math.round((a.c[i] * a.c[3] * pa + b.c[i] * b.c[3] * pb) / alfa) : 0;
        });
        return [rgb[0], rgb[1], rgb[2], alfa * Math.min(1, a.p + b.p)];
    }

    function aTexto(c) {
        return 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + Math.round(c[3] * 1000) / 1000 + ')';
    }

    /* ---------- Traducción de las hojas de estilo ---------- */

    function traducir(css) {
        if (sinInset) {
            css = css.replace(/([;{\s])inset\s*:\s*([^;}]+)/g, function (todo, antes, valor) {
                var v = valor.trim().split(/\s+/);
                var arriba = v[0], derecha = v[1] || arriba, abajo = v[2] || arriba, izquierda = v[3] || derecha;
                return antes + 'top:' + arriba + ';right:' + derecha + ';bottom:' + abajo + ';left:' + izquierda;
            });
        }
        if (sinClamp) {
            // En pantalla de teléfono el valor mínimo es el que corresponde
            css = reemplazarFuncion(css, 'clamp', function (d) { return partir(d)[0]; });
            css = reemplazarFuncion(css, 'min', function (d) { return partir(d)[0]; });
        }
        if (sinMezcla) {
            css = reemplazarFuncion(css, 'color-mix', function (d) {
                var c = mezcla(d, 0);
                // Los que dependen de cada elemento (currentColor, var(--c)) quedan en un gris suave
                return c ? aTexto(c) : 'rgba(128,128,128,0.18)';
            });
        }
        return css;
    }

    function aplicar() {
        // Primero se restaura el original, para leer las variables del tema que está puesto
        hojas.forEach(function (h) { h.el.textContent = h.original; });
        var nuevas = hojas.map(function (h) { return traducir(h.original); });
        hojas.forEach(function (h, i) { h.el.textContent = nuevas[i]; });
    }

    /* ---------- "gap" en flex: se imita con márgenes ---------- */

    function hayGapEnFlex() {
        var caja = document.createElement('div');
        caja.style.cssText = 'display:flex;flex-direction:column;row-gap:1px;position:absolute;visibility:hidden';
        caja.appendChild(document.createElement('div'));
        caja.appendChild(document.createElement('div'));
        document.body.appendChild(caja);
        var si = caja.scrollHeight === 1;
        document.body.removeChild(caja);
        return si;
    }

    function reglasConGap(reglas, lista) {
        Array.prototype.forEach.call(reglas, function (r) {
            if (r.media) {
                if (window.matchMedia(r.media.mediaText).matches) reglasConGap(r.cssRules, lista);
            } else if (r.style && (r.style.rowGap || r.style.columnGap)) {
                lista.push(r);
            }
        });
        return lista;
    }

    function espaciar() {
        if (!sinGap) return;
        var huecos = new Map();
        hojas.forEach(function (h) {
            if (!h.el.sheet) return;
            reglasConGap(h.el.sheet.cssRules, []).forEach(function (r) {
                Array.prototype.forEach.call(document.querySelectorAll(r.selectorText), function (el) {
                    var g = huecos.get(el) || { fila: '0px', columna: '0px' };
                    g.fila = r.style.rowGap || g.fila;
                    g.columna = r.style.columnGap || g.columna;
                    huecos.set(el, g);
                });
            });
        });
        Array.prototype.forEach.call(document.querySelectorAll('[data-hueco]'), function (el) {
            el.getAttribute('data-hueco').split(' ').forEach(function (lado) { el.style[lado] = ''; });
            el.removeAttribute('data-hueco');
        });
        huecos.forEach(function (g, el) {
            var estilo = getComputedStyle(el);
            if (estilo.display.indexOf('flex') === -1) return;
            var columna = estilo.flexDirection.indexOf('column') === 0;
            var envuelve = estilo.flexWrap !== 'nowrap';
            // Cuentan los elementos visibles y también el texto suelto (p. ej. icono + "Ingresar")
            var piezas = Array.prototype.filter.call(el.childNodes, function (n) {
                if (n.nodeType === 3) return n.textContent.trim() !== '';
                if (n.nodeType !== 1) return false;
                var e = getComputedStyle(n);
                return e.display !== 'none' && e.position !== 'absolute' && e.position !== 'fixed';
            });
            function poner(h, lado, valor) {
                if (parseFloat(getComputedStyle(h)[lado]) || !parseFloat(valor)) return;
                h.style[lado] = valor;
                var puestos = h.getAttribute('data-hueco');
                h.setAttribute('data-hueco', puestos ? puestos + ' ' + lado : lado);
            }
            piezas.forEach(function (n, i) {
                var anterior = piezas[i - 1];
                if (n.nodeType === 1 && envuelve && !columna) {
                    if (i < piezas.length - 1) poner(n, 'marginRight', g.columna);
                    poner(n, 'marginBottom', g.fila);
                    return;
                }
                if (!anterior) return;
                // El margen va en el elemento: antes de él, o después del anterior si lo que sigue es texto
                if (n.nodeType === 1) poner(n, columna ? 'marginTop' : 'marginLeft', columna ? g.fila : g.columna);
                else if (anterior.nodeType === 1) poner(anterior, columna ? 'marginBottom' : 'marginRight', columna ? g.fila : g.columna);
            });
        });
    }

    var pendiente;
    function luego() {
        clearTimeout(pendiente);
        pendiente = setTimeout(espaciar, 150);
    }

    function todo() { aplicar(); espaciar(); }
    todo();

    // Volver a calcular al cambiar el tema (botón o ajuste del teléfono)
    new MutationObserver(todo).observe(raiz, { attributes: true, attributeFilter: ['data-theme'] });
    var claro = window.matchMedia('(prefers-color-scheme: light)');
    if (claro.addListener) claro.addListener(todo);
    if (sinGap) {
        window.addEventListener('resize', luego);
        document.addEventListener('click', luego);
        document.addEventListener('change', luego);
    }
})();
