<script setup>
/**
 * Bloque de Compra / Descarga y Ficha Técnica Estructurada.
 *
 * - En Móvil y Tablet (< lg): se sitúa en la parte superior (`order-first`) con identidad
 *   contextual rápida, botón de pago/descarga de primer nivel y especificaciones plegables
 *   para no desplazar el contenido editorial fuera de la primera pantalla.
 * - En Escritorio (lg+): actúa como barra lateral Sticky a `header + 20px` con garantías
 *   de licencia y ficha técnica completa desplegada.
 * Compatible 100 % con SSR y con el lienzo de previsualización del Page Builder.
 */
import { ref, computed, inject, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    descarga: { type: Object, required: true },
});

const vistaDispositivo = inject('vistaDispositivo', ref(null));
const esModoCompactoForzado = computed(() =>
    vistaDispositivo.value === 'mobile' || vistaDispositivo.value === 'tablet'
);

const btnPrimarioStyle = {
    backgroundColor: 'var(--btn-primary-bg, var(--primary-color, #10b981))',
    color: 'var(--btn-primary-text, #ffffff)',
};

const esImagenSvg = computed(() => {
    const src = String(props.descarga?.featured_image || '').split('?')[0].split('#')[0].toLowerCase();
    return src.endsWith('.svg');
});

// Cálculo automático del porcentaje de ahorro cuando existe precio anterior tachado
const porcentajeAhorro = computed(() => {
    const actual = Number(props.descarga?.price_cents || 0);
    const anterior = Number(props.descarga?.compare_at_price_cents || 0);
    if (actual > 0 && anterior > actual) {
        return Math.round(((anterior - actual) / anterior) * 100);
    }
    return 0;
});

// Texto claro sobre modalidad de licencia y duración de actualizaciones
const etiquetaModalidadLicencia = computed(() => {
    if (!props.descarga?.is_paid) {
        return 'Acceso directo gratuito';
    }
    const dias = props.descarga?.license_duration_days;
    if (dias === null || dias === undefined || Number(dias) <= 0) {
        return 'Pago único · Actualizaciones ilimitadas';
    }
    if (Number(dias) === 365) {
        return 'Pago único · 1 año de actualizaciones';
    }
    return `Pago único · ${dias} días de actualizaciones`;
});

// Garantías clave orientadas a conversión y confianza técnica
const puntosConfianza = computed(() => {
    if (props.descarga?.is_paid) {
        return [
            { icon: 'pi pi-bolt', text: 'Entrega inmediata del paquete instalable .ZIP' },
            { icon: 'pi pi-sync', text: 'Actualizaciones incluidas durante el periodo de licencia' },
            { icon: 'pi pi-code', text: `Código limpio y auditable (${props.descarga.license_type || 'GNU GPL'})` },
        ];
    }

    return [
        { icon: 'pi pi-verified', text: 'Paquete oficial verificado y libre de código externo' },
        { icon: 'pi pi-box', text: 'Instalación directa lista para usar en tu proyecto' },
    ];
});

const shaCopiado = ref(false);
let shaTimer = null;

// Resumen compacto de 1 línea para la huella criptográfica SHA-256
const shaResumen = computed(() => {
    const raw = String(props.descarga?.sha256_hash || '').trim();
    if (!raw) return '';
    if (raw.length <= 20) return raw;
    return `${raw.slice(0, 10)}…${raw.slice(-8)}`;
});

async function copiarSha256() {
    const raw = String(props.descarga?.sha256_hash || '').trim();
    if (!raw || typeof navigator === 'undefined' || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(raw);
        shaCopiado.value = true;
        if (shaTimer) clearTimeout(shaTimer);
        shaTimer = setTimeout(() => {
            shaCopiado.value = false;
        }, 2000);
    } catch {
        // Silencioso si el navegador restringe portapapeles
    }
}

const asideElRef = ref(null);
defineExpose({ asideElRef });

const stickyTopPx = ref(122);
let headerResizeObserver = null;

function actualizarOffsetSticky() {
    if (typeof document === 'undefined') return;
    const headerEl = document.querySelector('header');
    if (!headerEl) return;
    const style = window.getComputedStyle(headerEl);
    if (style.position === 'sticky' || style.position === 'fixed') {
        const rect = headerEl.getBoundingClientRect();
        const topCss = parseFloat(style.top) || 0;
        const altura = rect.height || headerEl.offsetHeight || 82;
        stickyTopPx.value = Math.round(topCss + altura + 20);
    } else {
        stickyTopPx.value = 24;
    }
}

onMounted(() => {
    actualizarOffsetSticky();
    window.addEventListener('resize', actualizarOffsetSticky, { passive: true });
    if (typeof ResizeObserver !== 'undefined') {
        const headerEl = document.querySelector('header');
        if (headerEl) {
            headerResizeObserver = new ResizeObserver(actualizarOffsetSticky);
            headerResizeObserver.observe(headerEl);
        }
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('resize', actualizarOffsetSticky);
    }
    if (headerResizeObserver) {
        headerResizeObserver.disconnect();
        headerResizeObserver = null;
    }
    if (shaTimer) {
        clearTimeout(shaTimer);
        shaTimer = null;
    }
});
</script>

<template>
    <aside
        ref="asideElRef"
        :class="[
            'dl-sticky-aside order-first lg:order-none lg:col-span-4 transition-[top] duration-200',
            !esModoCompactoForzado ? 'lg:sticky' : '',
        ]"
        :style="{ '--dl-sticky-top': `${stickyTopPx}px` }"
    >
        <div class="relative overflow-hidden rounded-2xl border border-zinc-200/90 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-lg shadow-zinc-900/5 dark:shadow-black/30">
            <!-- Línea superior sutil de acento corporativo -->
            <div
                class="h-1 w-full"
                style="background: linear-gradient(90deg, var(--primary-color, #10b981), var(--secondary-color, #6366f1));"
            />

            <div class="p-5 sm:p-6 space-y-5">
                <!-- Identidad contextual compacta en móvil/tablet (ya que el bloque de pago va arriba del todo) -->
                <div
                    :class="[
                        'items-center gap-3 pb-3.5 border-b border-zinc-100 dark:border-zinc-800/80',
                        esModoCompactoForzado ? 'flex' : 'flex lg:hidden',
                    ]"
                >
                    <div class="w-11 h-11 rounded-xl bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/80 dark:border-zinc-700/80 flex items-center justify-center shrink-0 p-2">
                        <img
                            v-if="descarga.featured_image && esImagenSvg"
                            :src="descarga.featured_image"
                            :alt="descarga.title"
                            width="28"
                            height="28"
                            class="w-7 h-7 object-contain dark:invert dark:opacity-90"
                        />
                        <i v-else :class="[descarga.icon || 'pi pi-box', 'text-base text-[var(--primary-color,#10b981)]']" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-bold text-zinc-900 dark:text-zinc-100 truncate leading-tight">
                            {{ descarga.title }}
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                            <span v-if="descarga.version" class="font-mono font-semibold text-zinc-700 dark:text-zinc-300">
                                v{{ descarga.version }}
                            </span>
                            <span v-if="descarga.version && descarga.formatted_file_size && descarga.has_file" class="opacity-50">·</span>
                            <span v-if="descarga.has_file && descarga.formatted_file_size" class="font-mono">
                                {{ descarga.formatted_file_size }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Bloque de Precio y Modalidad de Licencia -->
                <div class="flex items-end justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                            <i :class="[descarga.is_paid ? 'pi pi-verified text-[var(--primary-color,#10b981)]' : 'pi pi-gift text-emerald-500', 'text-xs']" />
                            <span>{{ descarga.is_paid ? 'Licencia Oficial' : 'Recurso Abierto' }}</span>
                        </span>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-snug m-0">
                            {{ etiquetaModalidadLicencia }}
                        </p>
                    </div>

                    <div class="text-right shrink-0">
                        <div v-if="descarga.compare_at_formatted_price" class="flex items-center justify-end gap-1.5 mb-0.5">
                            <span
                                v-if="porcentajeAhorro > 0"
                                class="px-1.5 py-0.5 rounded-md text-[10px] font-extrabold uppercase tracking-wide bg-emerald-100 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-300"
                            >
                                -{{ porcentajeAhorro }}%
                            </span>
                            <span class="text-xs font-semibold text-zinc-400 dark:text-zinc-500 line-through">
                                {{ descarga.compare_at_formatted_price }}
                            </span>
                        </div>
                        <span class="text-3xl font-extrabold tracking-tight text-zinc-900 dark:text-white leading-none block">
                            {{ descarga.formatted_price || 'Gratis' }}
                        </span>
                    </div>
                </div>

                <!-- Acciones principales: Descargar + Ver Demo en Vivo con protagonismo parejo -->
                <div class="space-y-2.5">
                    <a
                        v-if="descarga.has_file && !descarga.is_paid && descarga.download_request_url"
                        :href="descarga.download_request_url"
                        rel="nofollow"
                        data-builder-nav-direct="true"
                        class="no-link-style w-full py-3.5 px-5 rounded-xl font-bold text-sm sm:text-base flex items-center justify-center gap-2.5 shadow-md hover:opacity-95 hover:-translate-y-0.5 active:translate-y-0 transition-all no-underline"
                        :style="btnPrimarioStyle"
                    >
                        <i class="pi pi-download text-sm" />
                        <span>Descargar Paquete</span>
                    </a>

                    <div
                        v-else-if="descarga.is_paid"
                        class="w-full py-3.5 px-5 rounded-xl font-bold text-sm text-center bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 border border-zinc-200 dark:border-zinc-700"
                    >
                        Disponible próximamente bajo licencia comercial
                    </div>

                    <div
                        v-else
                        class="w-full py-3 px-4 rounded-xl text-xs font-medium text-center bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400"
                    >
                        Paquete en preparación
                    </div>

                    <!-- Ver Demo en Vivo: botón sólido de alto contraste, casi a la par del botón de compra -->
                    <a
                        v-if="descarga.demo_url"
                        :href="descarga.demo_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        data-builder-nav-direct="true"
                        class="no-link-style w-full py-3 px-5 rounded-xl text-sm font-bold bg-zinc-900 hover:bg-zinc-800 text-white dark:bg-zinc-100 dark:hover:bg-white dark:text-zinc-950 shadow-sm hover:shadow-md hover:-translate-y-0.5 active:translate-y-0 flex items-center justify-center gap-2.5 transition-all no-underline"
                    >
                        <i class="pi pi-desktop text-sm" />
                        <span>Ver Demo en Vivo</span>
                        <i class="pi pi-arrow-up-right text-[11px] opacity-75" />
                    </a>

                    <!-- Documentación (si existe, en tercer nivel limpio) -->
                    <a
                        v-if="descarga.documentation_url"
                        :href="descarga.documentation_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        data-builder-nav-direct="true"
                        class="no-link-style w-full py-2.5 px-4 rounded-xl text-xs font-semibold border border-zinc-200 dark:border-zinc-700 bg-zinc-50/80 dark:bg-zinc-800/60 text-zinc-800 dark:text-zinc-100 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center gap-2 transition-colors no-underline"
                    >
                        <i class="pi pi-book text-xs text-[var(--primary-color,#10b981)]" />
                        <span>Documentación</span>
                    </a>
                </div>

                <!-- Garantías clave incluidas (visibles en escritorio y de forma compacta en móvil) -->
                <ul class="pt-3.5 border-t border-zinc-100 dark:border-zinc-800/80 space-y-2 m-0 p-0 list-none">
                    <li
                        v-for="(item, idx) in puntosConfianza"
                        :key="idx"
                        class="flex items-start gap-2.5 text-xs text-zinc-600 dark:text-zinc-300 leading-snug"
                    >
                        <i :class="[item.icon, 'text-xs text-[var(--primary-color,#10b981)] mt-0.5 shrink-0']" />
                        <span>{{ item.text }}</span>
                    </li>
                </ul>

                <!-- Ficha técnica: en móvil plegable limpia para ahorrar altura inicial; en escritorio siempre desplegada -->
                <details
                    :class="[
                        'group pt-3 border-t border-zinc-100 dark:border-zinc-800/80',
                        esModoCompactoForzado ? 'block' : 'block lg:hidden',
                    ]"
                >
                    <summary class="flex items-center justify-between gap-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 cursor-pointer list-none select-none py-0.5">
                        <span class="inline-flex items-center gap-1.5">
                            <i class="pi pi-sliders-h text-[11px] text-zinc-400" />
                            <span>Especificaciones técnicas y SHA-256</span>
                        </span>
                        <i class="pi pi-chevron-down text-[11px] text-zinc-400 transition-transform duration-200 group-open:rotate-180" />
                    </summary>

                    <div class="pt-3 space-y-3">
                        <dl class="space-y-2 text-xs m-0">
                            <div v-if="descarga.version" class="flex justify-between gap-2">
                                <dt class="text-zinc-500 dark:text-zinc-400">Versión</dt>
                                <dd class="font-mono font-semibold text-zinc-800 dark:text-zinc-200 m-0">v{{ descarga.version }}</dd>
                            </div>
                            <div v-if="descarga.compatibility" class="flex justify-between gap-3 text-right">
                                <dt class="text-zinc-500 dark:text-zinc-400 text-left shrink-0">Requisitos</dt>
                                <dd class="font-medium text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.compatibility }}</dd>
                            </div>
                            <div v-if="descarga.has_file && descarga.formatted_file_size" class="flex justify-between gap-2">
                                <dt class="text-zinc-500 dark:text-zinc-400">Peso del paquete</dt>
                                <dd class="font-mono font-medium text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.formatted_file_size }}</dd>
                            </div>
                            <div v-if="descarga.updated_at_human" class="flex justify-between gap-2">
                                <dt class="text-zinc-500 dark:text-zinc-400">Actualizado</dt>
                                <dd class="font-medium text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.updated_at_human }}</dd>
                            </div>
                            <div v-if="descarga.downloads_count !== null && descarga.downloads_count !== undefined" class="flex justify-between gap-2">
                                <dt class="text-zinc-500 dark:text-zinc-400">Descargas</dt>
                                <dd class="font-mono font-semibold text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.downloads_count }}</dd>
                            </div>
                        </dl>

                        <div v-if="descarga.sha256_hash" class="pt-2.5 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-between gap-2 text-[11px]">
                            <span class="inline-flex items-center gap-1.5 text-zinc-400 dark:text-zinc-500 font-medium shrink-0">
                                <i class="pi pi-shield text-[11px] text-emerald-500" />
                                <span>SHA-256</span>
                            </span>
                            <button
                                type="button"
                                @click="copiarSha256"
                                :title="`Copiar SHA-256 completo: ${descarga.sha256_hash}`"
                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-zinc-50 dark:bg-zinc-800/80 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-500 dark:text-zinc-400 font-mono text-[10px] transition-colors cursor-pointer border border-zinc-200/70 dark:border-zinc-700/70"
                            >
                                <span>{{ shaCopiado ? 'Copiado' : shaResumen }}</span>
                                <i :class="[shaCopiado ? 'pi pi-check text-emerald-500' : 'pi pi-copy', 'text-[10px]']" />
                            </button>
                        </div>
                    </div>
                </details>

                <!-- Ficha técnica desplegada en Escritorio (lg+) -->
                <div
                    :class="[
                        'pt-4 border-t border-zinc-100 dark:border-zinc-800/80 space-y-3',
                        esModoCompactoForzado ? 'hidden' : 'hidden lg:block',
                    ]"
                >
                    <dl class="space-y-2.5 text-xs m-0">
                        <div v-if="descarga.version" class="flex items-center justify-between gap-2">
                            <dt class="text-zinc-500 dark:text-zinc-400 inline-flex items-center gap-1.5">
                                <i class="pi pi-tag text-[11px] opacity-70" />
                                <span>Versión</span>
                            </dt>
                            <dd class="font-mono font-semibold text-zinc-800 dark:text-zinc-200 m-0">v{{ descarga.version }}</dd>
                        </div>
                        <div v-if="descarga.compatibility" class="flex items-start justify-between gap-3 text-right">
                            <dt class="text-zinc-500 dark:text-zinc-400 text-left inline-flex items-center gap-1.5 shrink-0">
                                <i class="pi pi-cog text-[11px] opacity-70" />
                                <span>Compatibilidad</span>
                            </dt>
                            <dd class="font-medium text-zinc-800 dark:text-zinc-200 m-0 leading-snug">{{ descarga.compatibility }}</dd>
                        </div>
                        <div v-if="descarga.has_file && descarga.formatted_file_size" class="flex items-center justify-between gap-2">
                            <dt class="text-zinc-500 dark:text-zinc-400 inline-flex items-center gap-1.5">
                                <i class="pi pi-file-export text-[11px] opacity-70" />
                                <span>Paquete ZIP</span>
                            </dt>
                            <dd class="font-mono font-medium text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.formatted_file_size }}</dd>
                        </div>
                        <div v-if="descarga.updated_at_human" class="flex items-center justify-between gap-2">
                            <dt class="text-zinc-500 dark:text-zinc-400 inline-flex items-center gap-1.5">
                                <i class="pi pi-calendar text-[11px] opacity-70" />
                                <span>Actualizado</span>
                            </dt>
                            <dd class="font-medium text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.updated_at_human }}</dd>
                        </div>
                        <div v-if="descarga.downloads_count !== null && descarga.downloads_count !== undefined" class="flex items-center justify-between gap-2">
                            <dt class="text-zinc-500 dark:text-zinc-400 inline-flex items-center gap-1.5">
                                <i class="pi pi-download text-[11px] opacity-70" />
                                <span>Descargas</span>
                            </dt>
                            <dd class="font-mono font-semibold text-zinc-800 dark:text-zinc-200 m-0">{{ descarga.downloads_count }}</dd>
                        </div>
                    </dl>

                    <!-- Verificación de integridad SHA-256 compacta en 1 línea con copia rápida -->
                    <div v-if="descarga.sha256_hash" class="pt-3 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-between gap-2 text-[11px]">
                        <span class="inline-flex items-center gap-1.5 text-zinc-400 dark:text-zinc-500 font-medium shrink-0" title="Huella criptográfica SHA-256 del paquete instalable">
                            <i class="pi pi-shield text-[11px] text-emerald-500" />
                            <span>SHA-256</span>
                        </span>
                        <button
                            type="button"
                            @click="copiarSha256"
                            :title="`Copiar SHA-256 completo: ${descarga.sha256_hash}`"
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-zinc-50 dark:bg-zinc-800/80 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-500 dark:text-zinc-400 font-mono text-[10px] transition-colors cursor-pointer border border-zinc-200/70 dark:border-zinc-700/70"
                        >
                            <span>{{ shaCopiado ? 'Copiado' : shaResumen }}</span>
                            <i :class="[shaCopiado ? 'pi pi-check text-emerald-500' : 'pi pi-copy', 'text-[10px]']" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </aside>
</template>

<style scoped>
@media (min-width: 1024px) {
    .dl-sticky-aside {
        top: var(--dl-sticky-top, 122px);
    }
}
summary::-webkit-details-marker {
    display: none;
}
</style>
