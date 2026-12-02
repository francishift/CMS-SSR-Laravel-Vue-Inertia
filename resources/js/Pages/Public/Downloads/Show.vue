<script setup>
/**
 * Ficha Individual Pública SSR de un Recurso Descargable (`/{catalogSlug}/{itemSlug}`).
 *
 * Soporta dos modos para la columna principal (8/12):
 * 1. Plantilla Visual del Page Builder (`catalogo.item_layout_json`) con variables `{download.*}` y Escaparate UI.
 * 2. Diseño de producto limpio estándar por defecto con la misma jerarquía visual.
 *
 * Usabilidad Responsiva:
 * - En móvil (< lg): el bloque de Pago / Descarga se sitúa en la parte superior (`order-first`),
 *   y al hacer scroll profundo hacia la documentación emerge una barra flotante inferior de acción rápida.
 * - En escritorio (lg+): el bloque de Pago / Ficha Técnica se mantiene Sticky a `header + 20px` a la derecha.
 */
import PublicLayout from '@/Frontend/Layouts/PublicLayout.vue';
import ResponsiveImage from '@/Frontend/Components/ResponsiveImage.vue';
import DownloadCard from '@/Frontend/Components/DownloadCard.vue';
import ElementGallery from '@/Frontend/Builder/Elements/ElementGallery.vue';
import PageBuilderRenderer from '@/Frontend/Builder/PageBuilderRenderer.vue';
import DownloadDetailAside from '@/Pages/Public/Downloads/Partials/DownloadDetailAside.vue';
import { Head, Link, usePage, Deferred } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useSanitize } from '@/Composables/useSanitize';
import { esNavegacionInertia, getRutaInterna } from '@/Composables/useUrlHelpers';

defineOptions({ layout: PublicLayout });

const page = usePage();
const { sanitize } = useSanitize();

const props = defineProps({
    catalogo: { type: Object, required: true },
    descarga: { type: Object, required: true },
    breadcrumb: { type: Array, default: () => [] },
    esPrevisualizacionAdmin: { type: Boolean, default: false },
    relacionadas: { type: Array, default: undefined },
});

const usaPlantillaBuilderItem = computed(() =>
    Boolean(props.catalogo.use_item_builder_layout && props.catalogo.item_layout_json?.sections?.length)
);

// Primera sección en la columna 8/12 (junto a la caja de compra/descarga); secciones siguientes a ancho completo debajo
const layoutPrincipalItem = computed(() => ({
    ...(props.catalogo.item_layout_json || {}),
    sections: (props.catalogo.item_layout_json?.sections || []).slice(0, 1),
}));

const layoutInferiorItem = computed(() => ({
    ...(props.catalogo.item_layout_json || {}),
    sections: (props.catalogo.item_layout_json?.sections || []).slice(1),
}));

const urlBuilderItemConMuestra = computed(() => {
    if (!props.catalogo.admin_item_builder_url) return null;
    return `${props.catalogo.admin_item_builder_url}?preview_download_id=${props.descarga.id}`;
});

const pageTitle = computed(() => {
    const base = props.descarga.seo_title || props.descarga.title;
    const siteName = page.props.siteSettings?.site_name || 'CMS';
    return `${base} — ${siteName}`;
});

const metaDescription = computed(() => {
    return props.descarga.seo_description
        || props.descarga.short_description
        || page.props.siteSettings?.seo_default_description
        || props.descarga.title;
});

const robotsContent = computed(() => {
    if (props.esPrevisualizacionAdmin) return 'noindex, nofollow';
    return props.descarga.meta_robots || 'index, follow, max-image-preview:large';
});

const bodySanitizado = computed(() => sanitize(props.descarga.body || ''));
const changelogSanitizado = computed(() => sanitize(props.descarga.changelog_html || ''));

const esImagenSvg = computed(() => {
    const src = (props.descarga.featured_image || '').split('?')[0].split('#')[0].toLowerCase();
    return src.endsWith('.svg');
});

const tieneCapturas = computed(() =>
    Array.isArray(props.descarga.screenshots) && props.descarga.screenshots.length > 0
);

// Configuración del escaparate de capturas para el modo estándar de respaldo
const fallbackShowcaseConfig = computed(() => ({
    mode: 'manual',
    layout: 'showcase',
    max_height_px: 500,
    lightbox: true,
    show_caption: true,
    caption_position: 'below',
    items: props.descarga.screenshots || [],
}));

// Mostrar únicamente los niveles superiores de navegación (ej. Inicio / Descargas), sin repetir el título actual
const migasPadre = computed(() => {
    if (!Array.isArray(props.breadcrumb) || props.breadcrumb.length === 0) return [];
    return props.breadcrumb.length > 1 ? props.breadcrumb.slice(0, -1) : props.breadcrumb;
});

// Acción primaria para la barra inferior flotante en móvil al hacer scroll profundo
const rutaCheckoutInterna = computed(() => getRutaInterna(props.descarga?.checkout_url));
const usarInertiaCheckout = computed(() =>
    Boolean(props.descarga?.checkout_url) && esNavegacionInertia(rutaCheckoutInterna.value, '_self')
);

const tieneAccionMovil = computed(() =>
    Boolean(
        (props.descarga.has_file && !props.descarga.is_paid && props.descarga.download_request_url) ||
        (props.descarga.is_paid && props.descarga.checkout_url)
    )
);

const btnPrimarioStyle = {
    backgroundColor: 'var(--btn-primary-bg, var(--primary-color, #10b981))',
    color: 'var(--btn-primary-text, #ffffff)',
};

const detailAsideRef = ref(null);
const mostrarBarraFlotanteMovil = ref(false);
let asideVisibilityObserver = null;

onMounted(() => {
    if (typeof window === 'undefined' || !('IntersectionObserver' in window)) return;
    const asideDom = detailAsideRef.value?.asideElRef || detailAsideRef.value?.$el;
    if (!asideDom || !(asideDom instanceof Element)) return;

    asideVisibilityObserver = new IntersectionObserver(
        ([entry]) => {
            // Mostrar la barra inferior en móvil solo cuando la tarjeta superior ya quedó arriba fuera de pantalla
            mostrarBarraFlotanteMovil.value = !entry.isIntersecting && entry.boundingClientRect.top < 0;
        },
        { threshold: 0.05 }
    );
    asideVisibilityObserver.observe(asideDom);
});

onUnmounted(() => {
    if (asideVisibilityObserver) {
        asideVisibilityObserver.disconnect();
        asideVisibilityObserver = null;
    }
});
</script>

<template>
    <Head :title="pageTitle">
        <meta name="description" :content="metaDescription" />
        <link rel="canonical" :href="descarga.url" />
        <meta name="robots" :content="robotsContent" />
    </Head>

    <div
        :class="[
            'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-5 sm:pt-9 lg:pt-12',
            usaPlantillaBuilderItem && layoutInferiorItem.sections.length ? 'pb-10 sm:pb-14' : 'pb-24 lg:pb-14',
        ]"
    >
        <!-- Aviso de previsualización privada (cuando está en borrador o Solo Backend) -->
        <div
            v-if="esPrevisualizacionAdmin"
            class="mb-5 rounded-2xl border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-xs sm:text-sm text-amber-900 dark:text-amber-200 flex flex-wrap items-center justify-between gap-2"
        >
            <div class="flex items-center gap-2 font-medium">
                <i class="pi pi-lock text-amber-600 dark:text-amber-400" />
                <span>
                    Vista previa privada ({{ descarga.status === 'draft' ? 'Borrador' : 'Catálogo Solo Backend' }}) — Oculto para visitantes anónimos.
                </span>
            </div>
            <div class="flex items-center gap-3">
                <a v-if="urlBuilderItemConMuestra" :href="urlBuilderItemConMuestra" class="font-bold underline hover:opacity-80 text-inherit">
                    Maquetar en Builder
                </a>
                <a v-if="descarga.admin_edit_url" :href="descarga.admin_edit_url" class="font-bold underline hover:opacity-80 text-inherit">
                    Editar ficha y capturas
                </a>
            </div>
        </div>

        <!-- Migas de pan compactas (solo ruta padre: Inicio / Descargas) -->
        <nav v-if="catalogo.show_breadcrumb !== false && migasPadre.length" aria-label="Breadcrumb" class="mb-4 sm:mb-6 text-xs sm:text-sm text-zinc-500 dark:text-zinc-400">
            <template v-for="(crumb, idx) in migasPadre" :key="idx">
                <Link
                    :href="getRutaInterna(crumb.url)"
                    :class="[
                        'hover:text-[var(--primary-color,#10b981)] transition-colors no-underline text-inherit',
                        idx === migasPadre.length - 1 ? 'font-medium text-zinc-700 dark:text-zinc-200' : '',
                    ]"
                >
                    {{ crumb.name }}
                </Link>
                <span v-if="idx < migasPadre.length - 1" class="mx-2 opacity-60">/</span>
            </template>
        </nav>

        <!-- Diseño principal: en Móvil Pago Arriba + Contenido Abajo; en Escritorio Contenido 8/12 + Pago Sticky 4/12 -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-7 lg:gap-10 items-start">
            <!-- Columna Principal (8/12): Primera Sección de la Plantilla Builder o Vista Estándar Mejorada -->
            <div class="lg:col-span-8 space-y-6 sm:space-y-8 min-w-0">
                <template v-if="usaPlantillaBuilderItem">
                    <PageBuilderRenderer :layout="layoutPrincipalItem" :key="`dl-item-builder-main-${descarga.id}`" />
                </template>

                <template v-else>
                    <!-- Cabecera de Identidad con Emblema SVG y Metadatos -->
                    <header class="space-y-4">
                        <div class="flex items-center gap-4">
                            <div
                                v-if="descarga.featured_image && esImagenSvg"
                                class="hidden sm:flex w-20 h-20 rounded-2xl border border-zinc-200/90 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900 p-3.5 items-center justify-center shrink-0 shadow-2xs"
                            >
                                <img
                                    :src="descarga.featured_image"
                                    :alt="descarga.title"
                                    width="48"
                                    height="48"
                                    loading="eager"
                                    decoding="async"
                                    class="w-12 h-12 object-contain dark:invert dark:opacity-90"
                                />
                            </div>

                            <div class="space-y-2 min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        v-if="descarga.compatibility"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50/80 dark:bg-emerald-950/40 text-zinc-700 dark:text-zinc-200 border border-emerald-200/60 dark:border-emerald-800/50"
                                    >
                                        <i :class="[descarga.icon || 'pi pi-puzzle', 'text-xs text-[var(--primary-color,#10b981)]']" />
                                        {{ descarga.compatibility }}
                                    </span>
                                    <span
                                        v-if="descarga.version"
                                        class="px-2.5 py-1 rounded-full text-xs font-mono font-semibold bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300"
                                    >
                                        v{{ descarga.version }}
                                    </span>
                                </div>

                                <h1 class="text-3xl sm:text-4xl font-bold text-zinc-900 dark:text-zinc-100 leading-tight" style="font-family: var(--heading-font), system-ui, sans-serif;">
                                    {{ descarga.title }}
                                </h1>

                                <small v-if="descarga.subtitle" class="block text-sm sm:text-base font-medium text-zinc-500 dark:text-zinc-400 leading-snug">
                                    {{ descarga.subtitle }}
                                </small>
                            </div>
                        </div>

                        <div
                            v-if="descarga.short_description"
                            class="rounded-2xl bg-zinc-50/90 dark:bg-zinc-900/60 border border-zinc-200/80 dark:border-zinc-800/80 px-5 py-4"
                        >
                            <p class="text-base sm:text-lg font-medium text-zinc-700 dark:text-zinc-200 leading-relaxed m-0">
                                {{ descarga.short_description }}
                            </p>
                        </div>
                    </header>

                    <!-- Escaparate Interactivo de Capturas con Lightbox (si tiene capturas) o Imagen Destacada no-SVG -->
                    <ElementGallery
                        v-if="tieneCapturas"
                        :content="fallbackShowcaseConfig"
                    />
                    <div
                        v-else-if="descarga.featured_image && !esImagenSvg"
                        class="rounded-2xl overflow-hidden border border-zinc-200/80 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-900 shadow-sm"
                    >
                        <ResponsiveImage
                            :src="descarga.featured_image"
                            :alt="descarga.title"
                            sizes="(max-width: 1024px) 100vw, 66vw"
                            loading="eager"
                            img-class="w-full h-auto object-cover"
                        />
                    </div>

                    <!-- Descripción detallada y guía de instalación estructurada -->
                    <div
                        v-if="bodySanitizado"
                        class="prose prose-zinc dark:prose-invert max-w-none leading-relaxed dl-product-prose"
                        v-html="bodySanitizado"
                    />

                    <!-- Historial de versiones desplegable con línea de tiempo -->
                    <details
                        v-if="changelogSanitizado || descarga.changelog"
                        class="group rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-2xs overflow-hidden"
                    >
                        <summary class="px-5 py-4 flex items-center justify-between gap-4 cursor-pointer list-none select-none hover:bg-zinc-50 dark:hover:bg-zinc-800/40 transition-colors">
                            <div class="min-w-0">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[var(--primary-color,#10b981)] block mb-0.5">
                                    Notas de lanzamiento
                                </span>
                                <h2 class="text-base sm:text-lg font-bold text-zinc-900 dark:text-zinc-100 m-0 flex items-center gap-2" style="font-family: var(--heading-font), system-ui, sans-serif;">
                                    <i class="pi pi-history text-sm text-[var(--primary-color,#10b981)]" />
                                    <span>Historial de cambios y versiones{{ descarga.version ? ` (v${descarga.version})` : '' }}</span>
                                </h2>
                            </div>
                            <i class="pi pi-chevron-down text-xs text-[var(--primary-color,#10b981)] transition-transform duration-300 group-open:rotate-180 shrink-0" />
                        </summary>

                        <div class="px-5 pt-4 pb-5 border-t border-zinc-100 dark:border-zinc-800/70 text-zinc-700 dark:text-zinc-300">
                            <div v-if="changelogSanitizado" v-html="changelogSanitizado" />
                            <pre v-else class="text-xs sm:text-sm font-mono whitespace-pre-wrap m-0 leading-relaxed">{{ descarga.changelog }}</pre>
                        </div>
                    </details>
                </template>
            </div>

            <!-- Bloque de Compra / Descarga: Arriba en Móvil (< lg) y Sticky a la derecha en Escritorio (lg+) -->
            <DownloadDetailAside ref="detailAsideRef" :descarga="descarga" />
        </div>

        <!-- Otras descargas relacionadas (solo como respaldo cuando NO se usa la Plantilla del Builder) -->
        <Deferred v-if="!usaPlantillaBuilderItem" data="relacionadas">
            <template #fallback>
                <div class="mt-16" />
            </template>

            <section v-if="relacionadas && relacionadas.length" class="mt-16 pt-10 border-t border-zinc-200 dark:border-zinc-800 space-y-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-2xl font-bold text-zinc-900 dark:text-zinc-100" style="font-family: var(--heading-font), system-ui, sans-serif;">
                        Más en {{ catalogo.page_title }}
                    </h2>
                    <Link
                        :href="getRutaInterna(catalogo.public_url)"
                        class="text-sm font-semibold hover:underline no-underline"
                        style="color: var(--primary-color, #10b981);"
                    >
                        Ver todo el catálogo →
                    </Link>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <DownloadCard
                        v-for="rel in relacionadas"
                        :key="rel.id"
                        :item="rel"
                        view-mode="grid"
                        :show-quick-download="catalogo.show_quick_download"
                        :card-config="catalogo"
                    />
                </div>
            </section>
        </Deferred>
    </div>

    <!-- Secciones adicionales configuradas en el Page Builder debajo del bloque principal (ancho completo editable) -->
    <div v-if="usaPlantillaBuilderItem && layoutInferiorItem.sections.length" class="pb-20 lg:pb-0">
        <PageBuilderRenderer
            :layout="layoutInferiorItem"
            :index-offset="1"
            :key="`dl-item-builder-bottom-${descarga.id}`"
        />
    </div>

    <!-- Barra Inferior Flotante Inteligente en Móvil: aparece solo al hacer scroll más allá de la caja superior de pago -->
    <Transition
        enter-active-class="transition duration-250 ease-out"
        enter-from-class="translate-y-full opacity-0"
        enter-to-class="translate-y-0 opacity-100"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="translate-y-0 opacity-100"
        leave-to-class="translate-y-full opacity-0"
    >
        <div
            v-if="tieneAccionMovil && mostrarBarraFlotanteMovil"
            class="fixed bottom-0 inset-x-0 z-40 lg:hidden bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md border-t border-zinc-200/90 dark:border-zinc-800 px-4 py-2.5 shadow-[0_-8px_24px_rgba(0,0,0,0.08)]"
            style="padding-bottom: calc(0.625rem + env(safe-area-inset-bottom, 0px));"
        >
            <div class="max-w-lg mx-auto flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-xs font-bold text-zinc-900 dark:text-zinc-100 truncate">
                        {{ descarga.title }}
                    </div>
                    <div class="flex items-center gap-1.5 text-sm font-extrabold text-zinc-900 dark:text-white leading-tight">
                        <span>{{ descarga.formatted_price || 'Gratis' }}</span>
                        <span v-if="descarga.compare_at_formatted_price" class="text-[11px] font-semibold text-zinc-400 line-through">
                            {{ descarga.compare_at_formatted_price }}
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a
                        v-if="descarga.demo_url"
                        :href="descarga.demo_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="no-link-style py-2.5 px-3.5 rounded-xl font-bold text-xs bg-zinc-900 hover:bg-zinc-800 text-white dark:bg-zinc-100 dark:hover:bg-white dark:text-zinc-950 flex items-center gap-1.5 shadow-sm no-underline"
                    >
                        <i class="pi pi-desktop text-xs" />
                        <span>Demo</span>
                    </a>

                    <a
                        v-if="descarga.has_file && !descarga.is_paid && descarga.download_request_url"
                        :href="descarga.download_request_url"
                        rel="nofollow"
                        class="no-link-style py-2.5 px-4 rounded-xl font-bold text-xs flex items-center gap-2 shadow-sm no-underline"
                        :style="btnPrimarioStyle"
                    >
                        <i class="pi pi-download text-xs" />
                        <span>Descargar</span>
                    </a>

                    <component
                        v-else-if="descarga.is_paid && descarga.checkout_url"
                        :is="usarInertiaCheckout ? Link : 'a'"
                        :href="usarInertiaCheckout ? rutaCheckoutInterna : descarga.checkout_url"
                        rel="nofollow"
                        class="no-link-style py-2.5 px-4 rounded-xl font-bold text-xs flex items-center gap-2 shadow-sm no-underline"
                        :style="btnPrimarioStyle"
                    >
                        <i class="pi pi-shopping-bag text-xs" />
                        <span>Comprar</span>
                    </component>
                </div>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
summary::-webkit-details-marker {
    display: none;
}
</style>
