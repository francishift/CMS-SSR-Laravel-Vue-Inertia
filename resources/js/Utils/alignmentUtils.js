/**
 * Utilidades centralizadas de Alineación Horizontal Responsiva (Escritorio, Tablet y Móvil)
 * y Herencia Jerárquica (Columna -> Elemento) para el Page Builder SSR.
 *
 * NOTA IMPORTANTE PARA TAILWIND CSS v4:
 * Todas las clases de utilidad se declaran como cadenas literales completas y estáticas
 * en los diccionarios de mapeo para garantizar su detección en el escaneo de Vite/SSR.
 */

const VALORES_VACIOS = new Set(['', 'inherit', 'none', 'auto']);

/**
 * Normaliza valores equivalentes de alineación horizontal.
 * Mantiene valores especiales ('justify', 'full', 'between') intactos.
 *
 * @param {string|null|undefined} raw
 * @returns {string|null}
 */
export function normalizarValorAlineacion(raw) {
    if (raw === undefined || raw === null) return null;
    const val = String(raw).trim().toLowerCase();
    if (!val || VALORES_VACIOS.has(val)) return null;
    if (val === 'start') return 'left';
    if (val === 'end') return 'right';
    return val;
}

/**
 * Resuelve la alineación efectiva para Escritorio (lg), Tablet (md) y Móvil (base)
 * aplicando cascada Desktop-First e integrando herencia opcional desde la Columna contenedora.
 *
 * Prioridad de resolución por dispositivo:
 *  - Escritorio: elemento.desktop -> columna.desktop -> fallback
 *  - Tablet:     elemento.tablet  -> columna.tablet  -> efectivoEscritorio
 *  - Móvil:      elemento.mobile  -> columna.mobile  -> efectivoTablet
 *
 * @param {Object} params
 * @param {string} [params.desktop] Alineación base / escritorio del elemento.
 * @param {string} [params.tablet] Sobrescritura en tablet del elemento.
 * @param {string} [params.mobile] Sobrescritura en móvil del elemento.
 * @param {Object|null} [params.columnAlign] Alineación horizontal provista por la columna ({ desktop, tablet, mobile }).
 * @param {string} [params.fallback='left'] Valor por defecto cuando ni elemento ni columna definen alineación.
 * @returns {{ desktop: string, tablet: string, mobile: string, hasExplicitDesktop: boolean, hasExplicitTablet: boolean, hasExplicitMobile: boolean }}
 */
export function resolveResponsiveAlignment({
    desktop = '',
    tablet = '',
    mobile = '',
    columnAlign = null,
    fallback = 'left',
} = {}) {
    const ownDesk = normalizarValorAlineacion(desktop);
    const ownTab = normalizarValorAlineacion(tablet);
    const ownMob = normalizarValorAlineacion(mobile);

    const colDesk = normalizarValorAlineacion(columnAlign?.desktop);
    const colTab = normalizarValorAlineacion(columnAlign?.tablet);
    const colMob = normalizarValorAlineacion(columnAlign?.mobile);

    const effectiveDesktop = ownDesk || colDesk || fallback;
    const effectiveTablet = ownTab || colTab || effectiveDesktop;
    const effectiveMobile = ownMob || colMob || effectiveTablet;

    return {
        desktop: effectiveDesktop,
        tablet: effectiveTablet,
        mobile: effectiveMobile,
        hasExplicitDesktop: Boolean(ownDesk || colDesk),
        hasExplicitTablet: Boolean(ownTab || colTab),
        hasExplicitMobile: Boolean(ownMob || colMob),
    };
}

/**
 * Construye la cadena de clases CSS responsivas optimizada (Mobile-First en SSR
 * o directa cuando se previsualiza un dispositivo concreto en el editor).
 *
 * @param {{ desktop: string, tablet: string, mobile: string }} resolved
 * @param {string|null} vistaSimulacion 'desktop' | 'tablet' | 'mobile' | null
 * @param {{ base: Record<string, string>, md: Record<string, string>, lg: Record<string, string> }} maps
 * @param {string} defaultKey
 * @returns {string}
 */
export function buildResponsiveClasses(resolved, vistaSimulacion, maps, defaultKey = 'left') {
    const desk = maps.base[resolved.desktop] ? resolved.desktop : defaultKey;
    const tab = maps.base[resolved.tablet] ? resolved.tablet : desk;
    const mob = maps.base[resolved.mobile] ? resolved.mobile : tab;

    // Simulación explícita en el lienzo del Page Builder
    if (vistaSimulacion === 'mobile') {
        return maps.base[mob] || '';
    }
    if (vistaSimulacion === 'tablet') {
        return maps.base[tab] || '';
    }
    if (vistaSimulacion === 'desktop') {
        return maps.base[desk] || '';
    }

    // Renderizado SSR y Web Pública (clases responsivas nativas de Tailwind sin JS)
    if (mob === tab && tab === desk) {
        return maps.base[desk] || '';
    }

    const classes = [maps.base[mob]];
    if (tab !== mob) {
        classes.push(maps.md[tab]);
    }
    if (desk !== tab) {
        classes.push(maps.lg[desk]);
    }

    return classes.filter(Boolean).join(' ');
}

/* ─── Diccionarios Estáticos para Tailwind CSS v4 ──────────────────────────── */

const HEADING_ALIGN_MAPS = {
    base: {
        left: 'text-left items-start',
        center: 'text-center items-center',
        right: 'text-right items-end',
        justify: 'text-justify items-start',
    },
    md: {
        left: 'md:text-left md:items-start',
        center: 'md:text-center md:items-center',
        right: 'md:text-right md:items-end',
        justify: 'md:text-justify md:items-start',
    },
    lg: {
        left: 'lg:text-left lg:items-start',
        center: 'lg:text-center lg:items-center',
        right: 'lg:text-right lg:items-end',
        justify: 'lg:text-justify lg:items-start',
    },
};

const PROSE_TEXT_ALIGN_MAPS = {
    base: {
        left: '!text-left [&_p]:!text-left [&_li]:!text-left',
        center: '!text-center [&_p]:!text-center [&_li]:!text-center',
        right: '!text-right [&_p]:!text-right [&_li]:!text-right',
        justify: '!text-justify [&_p]:!text-justify [&_li]:!text-justify',
    },
    md: {
        left: 'md:!text-left md:[&_p]:!text-left md:[&_li]:!text-left',
        center: 'md:!text-center md:[&_p]:!text-center md:[&_li]:!text-center',
        right: 'md:!text-right md:[&_p]:!text-right md:[&_li]:!text-right',
        justify: 'md:!text-justify md:[&_p]:!text-justify md:[&_li]:!text-justify',
    },
    lg: {
        left: 'lg:!text-left lg:[&_p]:!text-left lg:[&_li]:!text-left',
        center: 'lg:!text-center lg:[&_p]:!text-center lg:[&_li]:!text-center',
        right: 'lg:!text-right lg:[&_p]:!text-right lg:[&_li]:!text-right',
        justify: 'lg:!text-justify lg:[&_p]:!text-justify lg:[&_li]:!text-justify',
    },
};

const PROSE_TEXT_SOFT_MAPS = {
    base: {
        left: 'text-left',
        center: '!text-center [&_p]:!text-center [&_li]:!text-center',
        right: '!text-right [&_p]:!text-right [&_li]:!text-right',
        justify: '!text-justify [&_p]:!text-justify [&_li]:!text-justify',
    },
    md: {
        left: 'md:text-left',
        center: 'md:!text-center md:[&_p]:!text-center md:[&_li]:!text-center',
        right: 'md:!text-right md:[&_p]:!text-right md:[&_li]:!text-right',
        justify: 'md:!text-justify md:[&_p]:!text-justify md:[&_li]:!text-justify',
    },
    lg: {
        left: 'lg:text-left',
        center: 'lg:!text-center lg:[&_p]:!text-center lg:[&_li]:!text-center',
        right: 'lg:!text-right lg:[&_p]:!text-right lg:[&_li]:!text-right',
        justify: 'lg:!text-justify lg:[&_p]:!text-justify lg:[&_li]:!text-justify',
    },
};

const PLAIN_TEXT_ALIGN_MAPS = {
    base: {
        left: 'text-left',
        center: 'text-center',
        right: 'text-right',
        justify: 'text-justify',
    },
    md: {
        left: 'md:text-left',
        center: 'md:text-center',
        right: 'md:text-right',
        justify: 'md:text-justify',
    },
    lg: {
        left: 'lg:text-left',
        center: 'lg:text-center',
        right: 'lg:text-right',
        justify: 'lg:text-justify',
    },
};

const FLEX_JUSTIFY_MAPS = {
    base: {
        left: 'justify-start',
        center: 'justify-center',
        right: 'justify-end',
        between: 'justify-between',
        around: 'justify-around',
    },
    md: {
        left: 'md:justify-start',
        center: 'md:justify-center',
        right: 'md:justify-end',
        between: 'md:justify-between',
        around: 'md:justify-around',
    },
    lg: {
        left: 'lg:justify-start',
        center: 'lg:justify-center',
        right: 'lg:justify-end',
        between: 'lg:justify-between',
        around: 'lg:justify-around',
    },
};

const FLEX_JUSTIFY_TEXT_MAPS = {
    base: {
        left: 'justify-start text-left',
        center: 'justify-center text-center',
        right: 'justify-end text-right',
    },
    md: {
        left: 'md:justify-start md:text-left',
        center: 'md:justify-center md:text-center',
        right: 'md:justify-end md:text-right',
    },
    lg: {
        left: 'lg:justify-start lg:text-left',
        center: 'lg:justify-center lg:text-center',
        right: 'lg:justify-end lg:text-right',
    },
};

const FLEX_COL_ALIGN_MAPS = {
    base: {
        left: 'items-start text-left',
        center: 'items-center text-center',
        right: 'items-end text-right',
    },
    md: {
        left: 'md:items-start md:text-left',
        center: 'md:items-center md:text-center',
        right: 'md:items-end md:text-right',
    },
    lg: {
        left: 'lg:items-start lg:text-left',
        center: 'lg:items-center lg:text-center',
        right: 'lg:items-end lg:text-right',
    },
};

const BUTTON_WRAPPER_MAPS = {
    base: {
        left: 'flex justify-start text-left',
        center: 'flex justify-center text-center',
        right: 'flex justify-end text-right',
        full: 'flex justify-center text-center',
    },
    md: {
        left: 'md:justify-start md:text-left',
        center: 'md:justify-center md:text-center',
        right: 'md:justify-end md:text-right',
        full: 'md:justify-center md:text-center',
    },
    lg: {
        left: 'lg:justify-start lg:text-left',
        center: 'lg:justify-center lg:text-center',
        right: 'lg:justify-end lg:text-right',
        full: 'lg:justify-center lg:text-center',
    },
};

const BUTTON_TARGET_WIDTH_MAPS = {
    base: {
        left: 'w-auto',
        center: 'w-auto',
        right: 'w-auto',
        full: 'w-full justify-center',
    },
    md: {
        left: 'md:w-auto',
        center: 'md:w-auto',
        right: 'md:w-auto',
        full: 'md:w-full md:justify-center',
    },
    lg: {
        left: 'lg:w-auto',
        center: 'lg:w-auto',
        right: 'lg:w-auto',
        full: 'lg:w-full lg:justify-center',
    },
};

const AUTO_MARGIN_MAPS = {
    base: {
        left: 'ml-0 mr-auto',
        center: 'mx-auto',
        right: 'ml-auto mr-0',
    },
    md: {
        left: 'md:ml-0 md:mr-auto',
        center: 'md:mx-auto',
        right: 'md:ml-auto md:mr-0',
    },
    lg: {
        left: 'lg:ml-0 lg:mr-auto',
        center: 'lg:mx-auto',
        right: 'lg:ml-auto lg:mr-0',
    },
};

const TRANSFORM_ORIGIN_MAPS = {
    base: {
        left: 'origin-left',
        center: 'origin-center',
        right: 'origin-right',
    },
    md: {
        left: 'md:origin-left',
        center: 'md:origin-center',
        right: 'md:origin-right',
    },
    lg: {
        left: 'lg:origin-left',
        center: 'lg:origin-center',
        right: 'lg:origin-right',
    },
};

/* ─── Helpers Específicos por Tipo de Elemento ─────────────────────────────── */

/**
 * Clases de alineación para Encabezados (`flex flex-col`: text-* + items-*).
 */
export function getHeadingAlignmentClasses(resolved, vistaSimulacion = null) {
    return buildResponsiveClasses(resolved, vistaSimulacion, HEADING_ALIGN_MAPS, 'left');
}

/**
 * Clases de alineación para bloques de Texto Enriquecido (Prose / Quill).
 * Si el usuario no forzó ninguna alineación explícita (ni en elemento ni en columna),
 * respeta las clases internas `.ql-align-*` que pudiera traer el HTML enriquecido en escritorio;
 * cuando hay alineación explícita o sobrescritura responsive, la fuerza con prioridad limpia.
 */
export function getProseTextAlignmentClasses(resolved, vistaSimulacion = null) {
    const anyExplicit = resolved.hasExplicitDesktop || resolved.hasExplicitTablet || resolved.hasExplicitMobile;
    if (!anyExplicit) {
        return buildResponsiveClasses(resolved, vistaSimulacion, PROSE_TEXT_SOFT_MAPS, 'left');
    }
    return buildResponsiveClasses(resolved, vistaSimulacion, PROSE_TEXT_ALIGN_MAPS, 'left');
}

/**
 * Clases de `text-align` estándar (para HTML libre, contenedores o columnas).
 */
export function getPlainTextAlignmentClasses(resolved, vistaSimulacion = null) {
    return buildResponsiveClasses(resolved, vistaSimulacion, PLAIN_TEXT_ALIGN_MAPS, 'left');
}

/**
 * Clases Flexbox `justify-*` horizontales (Imagen, Icono, Redes Sociales, Sublayout, Menú horizontal).
 */
export function getFlexJustifyClasses(resolved, vistaSimulacion = null, defaultKey = 'left') {
    return buildResponsiveClasses(resolved, vistaSimulacion, FLEX_JUSTIFY_MAPS, defaultKey);
}

/**
 * Clases Flexbox `justify-*` combinadas con `text-*` (Paginación, cabeceras en línea).
 */
export function getFlexJustifyTextClasses(resolved, vistaSimulacion = null, defaultKey = 'center') {
    return buildResponsiveClasses(resolved, vistaSimulacion, FLEX_JUSTIFY_TEXT_MAPS, defaultKey);
}

/**
 * Clases Flexbox `items-*` + `text-*` para listas verticales (`flex-col`, ej. Menú vertical).
 */
export function getFlexColAlignmentClasses(resolved, vistaSimulacion = null, defaultKey = 'left') {
    return buildResponsiveClasses(resolved, vistaSimulacion, FLEX_COL_ALIGN_MAPS, defaultKey);
}

/**
 * Clases combinadas para Botones CTA y botones de envío de Formularios (soporta `left`, `center`, `right`, `full`).
 *
 * @returns {{ wrapperClass: string, buttonWidthClass: string }}
 */
export function getButtonAlignmentClasses(resolved, vistaSimulacion = null) {
    return {
        wrapperClass: buildResponsiveClasses(resolved, vistaSimulacion, BUTTON_WRAPPER_MAPS, 'left'),
        buttonWidthClass: buildResponsiveClasses(resolved, vistaSimulacion, BUTTON_TARGET_WIDTH_MAPS, 'left'),
    };
}

/**
 * Clases de margen automático horizontal (`ml-0 mr-auto`, `mx-auto`, `ml-auto mr-0`) para cajas con ancho acotado (ej. Vídeo).
 */
export function getAutoMarginAlignmentClasses(resolved, vistaSimulacion = null, defaultKey = 'center') {
    return buildResponsiveClasses(resolved, vistaSimulacion, AUTO_MARGIN_MAPS, defaultKey);
}

/**
 * Clases responsivas de `transform-origin` para animaciones hover (ej. `ElementIcon`).
 */
export function getTransformOriginAlignmentClasses(resolved, vistaSimulacion = null) {
    return buildResponsiveClasses(resolved, vistaSimulacion, TRANSFORM_ORIGIN_MAPS, 'left');
}
