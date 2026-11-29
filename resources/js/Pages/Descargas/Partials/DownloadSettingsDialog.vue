<script setup>
/**
 * Diálogo de Ajustes Globales y SEO del Catálogo Autónomo de Descargas.
 *
 * Centraliza exclusivamente la configuración estructural y semántica global:
 *  - Visibilidad pública (`admin_only` / `public`), título base, slug URL, descripción base, icono y paginación.
 *  - Interruptores de plantillas del Page Builder (donde reside toda la maquetación visual: columnas, vista Grid/Listado y estilos de tarjetas).
 *  - Privacidad del contador público de descargas y migas de pan.
 *  - Metadatos SEO de portada (`seo_title`, `seo_description`, `meta_robots`, `seo_og_image`).
 *
 * Cumple estrictamente la Regla PrimeVue 4 Selects (cero cadenas vacías en optionValue).
 */
import { watch, ref } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import IconPicker from '@/Components/Admin/IconPicker.vue';
import ImageUploader from '@/Components/Admin/ImageUploader.vue';

import Dialog from 'primevue/dialog';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import Button from 'primevue/button';

const props = defineProps({
    visible: { type: Boolean, default: false },
    configuracion: { type: Object, required: true },
});

const emit = defineEmits(['update:visible']);

const tabActiva = ref('general');

const opcionesVisibilidad = [
    { label: 'Solo Backend / Administradores (Privado)', value: 'admin_only' },
    { label: 'Público (Abierto e indexable en buscadores)', value: 'public' },
];

const opcionesPerPage = [
    { label: '6 por página', value: 6 },
    { label: '9 por página', value: 9 },
    { label: '12 por página (Recomendado)', value: 12 },
    { label: '18 por página', value: 18 },
    { label: '24 por página', value: 24 },
    { label: '36 por página', value: 36 },
    { label: '48 por página', value: 48 },
];

const opcionesRobots = [
    { label: 'Indexar y seguir enlaces (index, follow)', value: 'default_index' },
    { label: 'No indexar, seguir enlaces (noindex, follow)', value: 'noindex, follow' },
    { label: 'No indexar ni seguir (noindex, nofollow)', value: 'noindex, nofollow' },
];

function extraerDatosConfig(cfg) {
    return {
        page_title: cfg?.page_title || 'Descargas',
        slug: cfg?.slug || 'descargas',
        description: cfg?.description || '',
        icon: cfg?.icon || 'pi pi-download',
        public_visibility: cfg?.public_visibility || 'admin_only',
        use_builder_layout: Boolean(cfg?.use_builder_layout ?? true),
        use_item_builder_layout: Boolean(cfg?.use_item_builder_layout ?? false),
        per_page: Number(cfg?.per_page || 12),
        show_breadcrumb: Boolean(cfg?.show_breadcrumb ?? true),
        show_downloads_count_public: Boolean(cfg?.show_downloads_count_public ?? false),
        seo_title: cfg?.seo_title || '',
        seo_description: cfg?.seo_description || '',
        seo_og_image: cfg?.seo_og_image || '',
        meta_robots: cfg?.meta_robots || null,
    };
}

const form = useForm(extraerDatosConfig(props.configuracion));
const robotsSelectModel = ref(props.configuracion?.meta_robots || 'default_index');

watch(robotsSelectModel, (val) => {
    form.meta_robots = val === 'default_index' ? null : val;
});

watch(
    () => props.configuracion,
    (cfg) => {
        if (!cfg) return;
        const nuevos = extraerDatosConfig(cfg);
        Object.keys(nuevos).forEach((k) => {
            form[k] = nuevos[k];
        });
        robotsSelectModel.value = cfg.meta_robots || 'default_index';
    },
    { deep: true }
);

function guardarConfiguracion() {
    form.put(route('downloads.admin.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:visible', false);
        },
    });
}
</script>

<template>
    <Dialog
        :visible="visible"
        @update:visible="emit('update:visible', $event)"
        header="Ajustes Globales y SEO del Catálogo"
        :modal="true"
        class="w-full max-w-3xl"
    >
        <form @submit.prevent="guardarConfiguracion" class="space-y-5 pt-1">
            <Tabs v-model:value="tabActiva">
                <TabList class="flex-wrap">
                    <Tab value="general">
                        <i class="pi pi-cog mr-1.5 text-xs" />
                        General y Visibilidad
                    </Tab>
                    <Tab value="seo">
                        <i class="pi pi-globe mr-1.5 text-xs" />
                        SEO Portada
                    </Tab>
                </TabList>

                <TabPanels class="px-0 pt-4 pb-0">
                    <!-- PESTAÑA 1: Identidad del Catálogo, Visibilidad, Paginación y Plantillas Builder -->
                    <TabPanel value="general" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <!-- Visibilidad Global -->
                            <div class="p-3.5 rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/30 flex flex-col justify-between gap-2">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-amber-900 dark:text-amber-300 mb-1.5">
                                        Visibilidad Global *
                                    </label>
                                    <Select
                                        v-model="form.public_visibility"
                                        :options="opcionesVisibilidad"
                                        optionLabel="label"
                                        optionValue="value"
                                        class="w-full text-xs"
                                    />
                                </div>
                                <p class="text-[11px] text-amber-800/90 dark:text-amber-300/80 leading-snug">
                                    En modo privado devuelve <code>404</code> a anónimos y excluye el catálogo de <code>sitemap.xml</code>.
                                </p>
                            </div>

                            <!-- Maquetación Visual en Page Builder -->
                            <div class="p-3.5 rounded-xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/60 dark:bg-emerald-950/30 flex flex-col justify-between gap-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <span class="block text-xs font-bold text-emerald-950 dark:text-emerald-200">
                                            Portada en Page Builder
                                        </span>
                                        <span class="block text-[11px] text-emerald-800/80 dark:text-emerald-300/80">
                                            Columnas, vista Grid/Listado y diseño de tarjetas.
                                        </span>
                                    </div>
                                    <ToggleSwitch v-model="form.use_builder_layout" />
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-2 border-t border-emerald-200/60 dark:border-emerald-800/50">
                                    <div>
                                        <span class="block text-xs font-bold text-emerald-950 dark:text-emerald-200">
                                            Ficha Ítem en Page Builder
                                        </span>
                                        <span class="block text-[11px] text-emerald-800/80 dark:text-emerald-300/80">
                                            Plantilla visual para cada ficha individual.
                                        </span>
                                    </div>
                                    <ToggleSwitch v-model="form.use_item_builder_layout" />
                                </div>
                                <div class="flex flex-wrap items-center gap-3 pt-1">
                                    <Link
                                        :href="route('downloads.admin.builder')"
                                        class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-300 hover:underline no-underline"
                                    >
                                        <i class="pi pi-palette text-xs" />
                                        <span>Maquetar Portada →</span>
                                    </Link>
                                    <Link
                                        :href="route('downloads.admin.item-builder')"
                                        class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-300 hover:underline no-underline"
                                    >
                                        <i class="pi pi-objects-column text-xs" />
                                        <span>Maquetar Ficha →</span>
                                    </Link>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                            <div class="sm:col-span-5">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Nombre del Catálogo *
                                </label>
                                <InputText v-model="form.page_title" required class="w-full text-sm" placeholder="Ej: Elementos y Plugins para YOOtheme Pro" />
                                <p v-if="form.errors.page_title" class="text-xs text-red-500 mt-1">{{ form.errors.page_title }}</p>
                            </div>

                            <div class="sm:col-span-3">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Slug URL *
                                </label>
                                <InputText v-model="form.slug" required class="w-full font-mono text-xs" placeholder="descargas" />
                                <p v-if="form.errors.slug" class="text-xs text-red-500 mt-1">{{ form.errors.slug }}</p>
                            </div>

                            <div class="sm:col-span-4">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Elementos por página
                                </label>
                                <Select
                                    v-model="form.per_page"
                                    :options="opcionesPerPage"
                                    optionLabel="label"
                                    optionValue="value"
                                    class="w-full text-xs"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-start">
                            <div class="sm:col-span-8">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Descripción Base del Catálogo (Schema.org / Respaldo)
                                </label>
                                <Textarea
                                    v-model="form.description"
                                    rows="2"
                                    class="w-full text-sm"
                                    placeholder="Resumen semántico general del repositorio de descargas..."
                                />
                            </div>

                            <div class="sm:col-span-4">
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Icono del Módulo
                                </label>
                                <IconPicker v-model="form.icon" placeholder="Icono..." />
                            </div>
                        </div>

                        <div class="space-y-3 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                            <div class="flex items-center gap-3">
                                <ToggleSwitch v-model="form.show_downloads_count_public" inputId="dl_public_count" />
                                <label for="dl_public_count" class="text-xs sm:text-sm text-zinc-700 dark:text-zinc-300 cursor-pointer">
                                    Mostrar contador total de descargas al público (desactivado = visible solo en backend)
                                </label>
                            </div>
                            <div class="flex items-center gap-3">
                                <ToggleSwitch v-model="form.show_breadcrumb" inputId="dl_sh_bread" />
                                <label for="dl_sh_bread" class="text-xs sm:text-sm text-zinc-700 dark:text-zinc-300 cursor-pointer">
                                    Mostrar migas de pan superiores (<code>Inicio / {{ form.page_title || 'Descargas' }}</code>) en las fichas individuales
                                </label>
                            </div>
                        </div>
                    </TabPanel>

                    <!-- PESTAÑA 2: SEO de Portada -->
                    <TabPanel value="seo" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                Meta Title personalizado (Opcional)
                            </label>
                            <InputText v-model="form.seo_title" maxlength="160" class="w-full" placeholder="Por defecto usa el Nombre del Catálogo" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                Meta Description (Opcional)
                            </label>
                            <Textarea v-model="form.seo_description" rows="3" maxlength="320" class="w-full" placeholder="Resumen atractivo para Google y redes sociales..." />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400 mb-1.5">
                                    Directiva Robots (cuando sea Público)
                                </label>
                                <Select
                                    v-model="robotsSelectModel"
                                    :options="opcionesRobots"
                                    optionLabel="label"
                                    optionValue="value"
                                    class="w-full text-xs"
                                />
                            </div>
                            <div>
                                <ImageUploader
                                    v-model="form.seo_og_image"
                                    label="Imagen OpenGraph / Redes Sociales (PNG/JPG/WebP)"
                                    compact
                                />
                            </div>
                        </div>
                    </TabPanel>
                </TabPanels>
            </Tabs>

            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-800">
                <Button type="button" label="Cancelar" severity="secondary" @click="emit('update:visible', false)" />
                <Button type="submit" label="Guardar Ajustes y SEO" icon="pi pi-check" severity="emerald" :loading="form.processing" />
            </div>
        </form>
    </Dialog>
</template>
