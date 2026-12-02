<script setup>
/**
 * Control Visual Unificado de Alineación Horizontal Responsiva (PC / Tablet / Móvil).
 *
 * Unifica el diseño de alineación en todos los inspectores del Page Builder:
 *  - Conmutador integrado PC / Tablet / Móvil sincronizado bidireccionalmente con el lienzo.
 *  - Indicadores visuales (punto esmeralda) en los breakpoints con sobrescritura activa.
 *  - Visualización clara del estado heredado vs personalizado y botón rápido para restablecer.
 *  - Modos preconfigurados: 'basic' (Izq/Centro/Der), 'text' (+Justificado),
 *    'button' (+Ancho 100%), 'distribute' (+Espacio Entre) y 'column' (+Auto libre en PC).
 */
import { computed, inject, ref } from 'vue';
import { normalizarValorAlineacion } from '@/Utils/alignmentUtils';

const props = defineProps({
    target: { type: Object, required: true },
    field: { type: String, default: 'align' },
    syncTarget: { type: Object, default: null },
    label: { type: String, default: 'Alineación Horizontal' },
    help: { type: String, default: '' },
    mode: {
        type: String,
        default: 'basic', // 'basic' | 'text' | 'button' | 'distribute' | 'column'
    },
    options: { type: Array, default: null },
    defaultDesktop: { type: String, default: 'left' },
});

const emit = defineEmits(['change']);

// Sincronización bidireccional con el selector de dispositivo global del Page Builder
const vistaDispositivoGlobal = inject('vistaDispositivo', null);
const dispositivoLocal = ref('desktop');

const dispositivoActivo = computed({
    get() {
        if (vistaDispositivoGlobal && vistaDispositivoGlobal.value) {
            return vistaDispositivoGlobal.value;
        }
        return dispositivoLocal.value;
    },
    set(val) {
        dispositivoLocal.value = val;
        if (vistaDispositivoGlobal) {
            vistaDispositivoGlobal.value = val;
        }
    },
});

const keyDesktop = computed(() => props.field);
const keyTablet = computed(() => `${props.field}_tablet`);
const keyMobile = computed(() => `${props.field}_mobile`);

// Catálogo de opciones según el modo del elemento
const opcionesActivas = computed(() => {
    if (Array.isArray(props.options) && props.options.length > 0) {
        return props.options;
    }

    const base = [
        { label: 'Izquierda', shortLabel: 'Izq.', value: 'left', icon: 'pi pi-align-left' },
        { label: 'Centro', shortLabel: 'Centro', value: 'center', icon: 'pi pi-align-center' },
        { label: 'Derecha', shortLabel: 'Der.', value: 'right', icon: 'pi pi-align-right' },
    ];

    if (props.mode === 'text') {
        return [
            ...base,
            { label: 'Justificado', shortLabel: 'Justif.', value: 'justify', icon: 'pi pi-align-justify' },
        ];
    }

    if (props.mode === 'button') {
        return [
            ...base,
            { label: 'Ancho 100%', shortLabel: '100%', value: 'full', icon: 'pi pi-arrows-h' },
        ];
    }

    if (props.mode === 'distribute') {
        return [
            { label: 'Izquierda', shortLabel: 'Izq.', value: 'start', icon: 'pi pi-align-left' },
            { label: 'Centro', shortLabel: 'Centro', value: 'center', icon: 'pi pi-align-center' },
            { label: 'Derecha', shortLabel: 'Der.', value: 'end', icon: 'pi pi-align-right' },
            { label: 'Distribuir', shortLabel: 'Entre', value: 'between', icon: 'pi pi-arrows-h' },
        ];
    }

    if (props.mode === 'column') {
        if (dispositivoActivo.value === 'desktop') {
            return [
                { label: 'Según elemento', shortLabel: 'Auto', value: 'none', icon: 'pi pi-minus' },
                ...base,
            ];
        }
        return base;
    }

    return base;
});

function equivalenValores(a, b) {
    if (props.mode === 'column' && (a === 'none' || !a) && (b === 'none' || !b)) {
        return true;
    }
    const normA = normalizarValorAlineacion(a);
    const normB = normalizarValorAlineacion(b);
    return normA !== null && normA === normB;
}

const rawDesktop = computed(() => props.target?.[keyDesktop.value] ?? '');
const rawTablet = computed(() => props.target?.[keyTablet.value] ?? '');
const rawMobile = computed(() => props.target?.[keyMobile.value] ?? '');

const tieneOverrideTablet = computed(() => Boolean(normalizarValorAlineacion(rawTablet.value)));
const tieneOverrideMobile = computed(() => Boolean(normalizarValorAlineacion(rawMobile.value)));

// Valor efectivo que se está aplicando en cada dispositivo para mostrar guía visual clara
const efectivoDesktop = computed(() => {
    const clean = normalizarValorAlineacion(rawDesktop.value);
    if (props.mode === 'column') {
        return clean || 'none';
    }
    if (props.mode === 'distribute') {
        if (clean === 'left') return 'start';
        if (clean === 'right') return 'end';
        return clean || props.defaultDesktop || 'start';
    }
    return clean || props.defaultDesktop || 'left';
});

const efectivoTablet = computed(() => {
    const clean = normalizarValorAlineacion(rawTablet.value);
    if (!clean) return efectivoDesktop.value;
    if (props.mode === 'distribute') {
        if (clean === 'left') return 'start';
        if (clean === 'right') return 'end';
    }
    return clean;
});

const efectivoMobile = computed(() => {
    const clean = normalizarValorAlineacion(rawMobile.value);
    if (!clean) return efectivoTablet.value;
    if (props.mode === 'distribute') {
        if (clean === 'left') return 'start';
        if (clean === 'right') return 'end';
    }
    return clean;
});

const valorExplicitoActual = computed(() => {
    if (dispositivoActivo.value === 'tablet') return rawTablet.value;
    if (dispositivoActivo.value === 'mobile') return rawMobile.value;
    return rawDesktop.value;
});

const valorEfectivoActual = computed(() => {
    if (dispositivoActivo.value === 'tablet') return efectivoTablet.value;
    if (dispositivoActivo.value === 'mobile') return efectivoMobile.value;
    return efectivoDesktop.value;
});

const esHeredadoEnVistaActual = computed(() => {
    if (dispositivoActivo.value === 'tablet') return !tieneOverrideTablet.value;
    if (dispositivoActivo.value === 'mobile') return !tieneOverrideMobile.value;
    return false;
});

function etiquetaDeValor(val) {
    if (!val || val === 'none') return 'Auto (según cada elemento)';
    const map = {
        left: 'Izquierda',
        start: 'Izquierda',
        center: 'Centro',
        right: 'Derecha',
        end: 'Derecha',
        justify: 'Justificado',
        full: 'Ancho 100%',
        between: 'Distribuido',
    };
    return map[val] || val;
}

const textoEstadoHerencia = computed(() => {
    if (dispositivoActivo.value === 'tablet') {
        if (tieneOverrideTablet.value) {
            return `Personalizado en Tablet: ${etiquetaDeValor(efectivoTablet.value)}`;
        }
        return `Hereda de PC (${etiquetaDeValor(efectivoDesktop.value)})`;
    }
    if (dispositivoActivo.value === 'mobile') {
        if (tieneOverrideMobile.value) {
            return `Personalizado en Móvil: ${etiquetaDeValor(efectivoMobile.value)}`;
        }
        const fuente = tieneOverrideTablet.value ? 'Tablet' : 'PC';
        return `Hereda de ${fuente} (${etiquetaDeValor(efectivoTablet.value)})`;
    }
    if (props.mode === 'column' && efectivoDesktop.value === 'none') {
        return 'En PC cada elemento usa su propia alineación';
    }
    return '';
});

function escribirValor(key, val) {
    if (!props.target) return;
    props.target[key] = val;
    if (props.syncTarget && typeof props.syncTarget === 'object') {
        props.syncTarget[key] = val;
    }
    emit('change', { key, value: val, device: dispositivoActivo.value });
}

function seleccionarOpcion(opValue) {
    if (dispositivoActivo.value === 'desktop') {
        escribirValor(keyDesktop.value, opValue);
        return;
    }

    const key = dispositivoActivo.value === 'tablet' ? keyTablet.value : keyMobile.value;
    const actualExplicito = valorExplicitoActual.value;

    // Si pulsa sobre una opción ya forzada en Tablet/Móvil, la limpia para volver a heredar
    if (actualExplicito && equivalenValores(actualExplicito, opValue)) {
        escribirValor(key, '');
        return;
    }

    escribirValor(key, opValue);
}

function restablecerHerencia() {
    if (dispositivoActivo.value === 'tablet') {
        escribirValor(keyTablet.value, '');
    } else if (dispositivoActivo.value === 'mobile') {
        escribirValor(keyMobile.value, '');
    } else if (props.mode !== 'column') {
        escribirValor(keyDesktop.value, '');
    } else {
        escribirValor(keyDesktop.value, 'none');
    }
}

function esOpcionActiva(opValue) {
    return equivalenValores(valorEfectivoActual.value, opValue);
}

const gridColsClass = computed(() => {
    const len = opcionesActivas.value.length;
    if (len >= 4) return 'grid-cols-4';
    return 'grid-cols-3';
});
</script>

<template>
    <div class="space-y-2 p-2.5 rounded-xl bg-zinc-50/80 dark:bg-zinc-900/50 border border-zinc-200/80 dark:border-zinc-800">
        <!-- Cabecera: Etiqueta + Conmutador PC / Tablet / Móvil -->
        <div class="flex items-center justify-between gap-2">
            <label class="text-xs font-semibold text-zinc-700 dark:text-zinc-300 flex items-center gap-1.5 min-w-0">
                <i class="pi pi-align-left text-[11px] text-emerald-600 dark:text-emerald-400 shrink-0" />
                <span class="truncate">{{ label }}</span>
            </label>

            <!-- Selector de Dispositivo Integrado -->
            <div class="flex items-center bg-zinc-200/80 dark:bg-zinc-800 p-0.5 rounded-lg shrink-0">
                <button
                    type="button"
                    @click="dispositivoActivo = 'desktop'"
                    :class="[
                        'px-2 py-0.5 rounded-md flex items-center gap-1 font-semibold transition-all cursor-pointer text-[10px]',
                        dispositivoActivo === 'desktop'
                            ? 'bg-white dark:bg-zinc-700 text-emerald-600 dark:text-emerald-400 shadow-2xs'
                            : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200'
                    ]"
                    v-tooltip.top="'Alineación en Escritorio (≥ 1024px)'"
                >
                    <i class="pi pi-desktop text-[10px]" />
                    <span>PC</span>
                </button>
                <button
                    type="button"
                    @click="dispositivoActivo = 'tablet'"
                    :class="[
                        'px-2 py-0.5 rounded-md flex items-center gap-1 font-semibold transition-all cursor-pointer text-[10px]',
                        dispositivoActivo === 'tablet'
                            ? 'bg-white dark:bg-zinc-700 text-emerald-600 dark:text-emerald-400 shadow-2xs'
                            : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200'
                    ]"
                    v-tooltip.top="'Alineación en Tablet (768px – 1023px)'"
                >
                    <i class="pi pi-tablet text-[10px]" />
                    <span>Tablet</span>
                    <span v-if="tieneOverrideTablet" class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0" />
                </button>
                <button
                    type="button"
                    @click="dispositivoActivo = 'mobile'"
                    :class="[
                        'px-2 py-0.5 rounded-md flex items-center gap-1 font-semibold transition-all cursor-pointer text-[10px]',
                        dispositivoActivo === 'mobile'
                            ? 'bg-white dark:bg-zinc-700 text-emerald-600 dark:text-emerald-400 shadow-2xs'
                            : 'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200'
                    ]"
                    v-tooltip.top="'Alineación en Móvil (< 768px)'"
                >
                    <i class="pi pi-mobile text-[10px]" />
                    <span>Móvil</span>
                    <span v-if="tieneOverrideMobile" class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0" />
                </button>
            </div>
        </div>

        <!-- Botonera Visual Unificada -->
        <div :class="['grid gap-1.5', gridColsClass]">
            <button
                v-for="op in opcionesActivas"
                :key="op.value"
                type="button"
                @click="seleccionarOpcion(op.value)"
                :title="op.label"
                :class="[
                    'py-1.5 px-2 rounded-lg border text-center flex items-center justify-center gap-1.5 text-[11px] font-semibold transition-all cursor-pointer select-none',
                    esOpcionActiva(op.value)
                        ? (esHeredadoEnVistaActual
                            ? 'border-dashed border-emerald-400 dark:border-emerald-600 bg-emerald-50/40 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300'
                            : 'border-emerald-500 bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 ring-1 ring-emerald-500/25 shadow-2xs')
                        : 'border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-zinc-600 dark:text-zinc-400 hover:border-zinc-300 dark:hover:border-zinc-700 hover:text-zinc-900 dark:hover:text-zinc-200'
                ]"
            >
                <i :class="[op.icon, 'text-xs shrink-0']" />
                <span class="truncate">{{ opcionesActivas.length >= 4 ? (op.shortLabel || op.label) : op.label }}</span>
            </button>
        </div>

        <!-- Barra contextual de herencia / restablecimiento en Tablet y Móvil -->
        <div
            v-if="textoEstadoHerencia"
            class="flex items-center justify-between gap-2 pt-0.5 text-[10px] text-zinc-500 dark:text-zinc-400"
        >
            <span class="truncate">{{ textoEstadoHerencia }}</span>
            <button
                v-if="!esHeredadoEnVistaActual && dispositivoActivo !== 'desktop'"
                type="button"
                @click="restablecerHerencia"
                class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer shrink-0 flex items-center gap-1"
            >
                <i class="pi pi-replay text-[9px]" />
                <span>Heredar</span>
            </button>
        </div>

        <p v-if="help" class="text-[10.5px] text-zinc-400 dark:text-zinc-500 leading-snug">
            {{ help }}
        </p>
    </div>
</template>
