/**
 * Composable de utilidades para URLs en la web pública.
 *
 * Centraliza las funciones de detección de enlaces internos vs externos
 * y decide si un enlace debe procesarse mediante el router SPA de Inertia
 * o como navegación nativa del navegador (<a>).
 */

/**
 * Patrones de rutas del servidor y archivos que no son páginas Inertia
 * (redirecciones nativas de contacto, descargas directas, recursos de almacenamiento).
 */
const RUTAS_NO_INERTIA = [
    /^\/(whatsapp|llamar|telefono|email|mail)(\/|\?|$)/i,
    /^\/download-vault(\/|\?|$)/i,
    /^\/media\/render(\/|\?|$)/i,
    /^\/storage\//i,
    /\.(pdf|zip|rar|csv|xlsx?|docx?|jpe?g|png|webp|svg|mp4)$/i,
];

/**
 * Comprobar si una URL pertenece al mismo dominio de la aplicación.
 *
 * @param {string|null} url - URL a evaluar.
 * @returns {boolean}
 */
export function esEnlaceInterno(url) {
    if (!url || typeof url !== 'string') return false;
    const clean = url.trim();
    if (!clean) return false;

    // Esquemas de protocolo directo o anclas que no pertenecen al enrutamiento de páginas web
    if (/^(tel:|mailto:|whatsapp:|sms:|callto:|tg:|viber:|javascript:|#)/i.test(clean)) {
        return false;
    }

    // Rutas relativas son siempre internas de nuestro propio dominio
    if (clean.startsWith('/')) {
        return true;
    }

    // URLs absolutas: comprobar si el hostname coincide con el del entorno actual
    try {
        const parsed = new URL(clean);
        return typeof window !== 'undefined' && parsed.hostname === window.location.hostname;
    } catch {
        return false;
    }
}

/**
 * Determina si un enlace debe procesarse mediante el router SPA de Inertia (<Link>)
 * o mediante navegación nativa del navegador (<a>).
 *
 * @param {string|null} url - URL a evaluar.
 * @param {string} [target='_self'] - Atributo target del enlace.
 * @returns {boolean}
 */
export function esNavegacionInertia(url, target = '_self') {
    if (!url || typeof url !== 'string') return false;
    if (target && target !== '_self') return false;

    const clean = url.trim();
    if (!clean || clean.startsWith('#')) return false;

    // Solo enlaces internos de nuestro dominio pueden ser páginas Inertia
    if (!esEnlaceInterno(clean)) return false;

    // Extraer ruta limpia sin parámetros de búsqueda ni anclas
    const pathname = clean.startsWith('/')
        ? clean.split('?')[0].split('#')[0]
        : (() => {
            try { return new URL(clean).pathname; } catch { return clean; }
        })();

    // Comprobar si es un archivo estático o un endpoint de acción directa del backend
    for (const pattern of RUTAS_NO_INERTIA) {
        if (pattern.test(pathname)) {
            return false;
        }
    }

    return true;
}

/**
 * Patrones de endpoints internos protegidos, redirecciones anti-bot y áreas privadas
 * bloqueadas en robots.txt que deben llevar siempre `rel="nofollow"` para proteger
 * el presupuesto de rastreo (Crawl Budget) y evitar avisos en Google Search Console.
 */
const RUTAS_ACCION_NOFOLLOW = [
    /^\/(whatsapp|llamar|telefono|email|mail)(\/|\?|$)/i,
    /^\/download-vault\/(?!catalogo(\/|\?|$))/i,
    /^\/(panel|acceso|login|register|forgot-password|reset-password|auth|api)(\/|\?|$)/i,
];

/**
 * Patrones de bóveda binaria inequívocos aplicables también cuando la URL es absoluta
 * (determinista entre Node SSR y navegador sin depender de `window.location`).
 */
const RUTAS_BOVEDA_ABSOLUTAS_NOFOLLOW = [
    /^\/download-vault\/(?!catalogo(\/|\?|$))/i,
];

/**
 * Extraer la ruta relativa de una URL absoluta para usarla en <Link :href="...">.
 *
 * @param {string|null} url - URL a convertir.
 * @returns {string}
 */
export function getRutaInterna(url) {
    if (!url) return '/';
    if (url.startsWith('/')) return url;
    try {
        const parsed = new URL(url);
        return parsed.pathname + parsed.search + parsed.hash;
    } catch {
        return url;
    }
}

/**
 * Determina de forma isomórfica (idéntica en SSR Node.js y navegador) si una URL
 * apunta a un endpoint interno protegido o excluido en robots.txt que requiera `nofollow`.
 *
 * @param {string|null} url - URL a evaluar.
 * @returns {boolean}
 */
export function requiereNofollowSeo(url) {
    if (!url || typeof url !== 'string') return false;
    const clean = url.trim();
    if (!clean || clean.startsWith('#')) return false;

    if (clean.startsWith('/')) {
        const pathname = clean.split('?')[0].split('#')[0];
        return RUTAS_ACCION_NOFOLLOW.some((pattern) => pattern.test(pathname));
    }

    if (/^https?:\/\//i.test(clean)) {
        try {
            const parsed = new URL(clean);
            if (RUTAS_BOVEDA_ABSOLUTAS_NOFOLLOW.some((pattern) => pattern.test(parsed.pathname))) {
                return true;
            }

            const configuredAppUrl = typeof import.meta !== 'undefined' ? import.meta.env?.VITE_APP_URL : '';
            if (configuredAppUrl) {
                const appHost = new URL(configuredAppUrl).hostname.replace(/^www\./i, '').toLowerCase();
                const linkHost = parsed.hostname.replace(/^www\./i, '').toLowerCase();
                if (appHost && appHost === linkHost) {
                    return RUTAS_ACCION_NOFOLLOW.some((pattern) => pattern.test(parsed.pathname));
                }
            }
        } catch {
            return false;
        }
    }

    return false;
}

/**
 * Construye el atributo `rel` combinando seguridad (`noopener noreferrer`) y directivas SEO
 * (`nofollow` explícito o automático hacia endpoints internos protegidos).
 *
 * @param {string|null} url - URL destino del enlace.
 * @param {Object} [opciones] - Opciones de configuración.
 * @param {string} [opciones.target='_self'] - Atributo target del enlace.
 * @param {boolean} [opciones.nofollowExplicito=false] - Si el elemento tiene activado nofollow manual.
 * @param {boolean} [opciones.forzarSeguridadExterna=false] - Si debe añadir noopener noreferrer aunque target no sea _blank.
 * @returns {string|undefined}
 */
export function construirRelSeo(url, opciones = {}) {
    const {
        target = '_self',
        nofollowExplicito = false,
        forzarSeguridadExterna = false,
    } = opciones;

    const partes = [];

    if (nofollowExplicito || requiereNofollowSeo(url)) {
        partes.push('nofollow');
    }

    if (forzarSeguridadExterna || target === '_blank') {
        partes.push('noopener', 'noreferrer');
    }

    return partes.length > 0 ? partes.join(' ') : undefined;
}
