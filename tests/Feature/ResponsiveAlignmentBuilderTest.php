<?php

namespace Tests\Feature;

use App\Models\BuilderTemplate;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Pruebas de integración y unidad para el sistema unificado de Alineación Horizontal Responsiva
 * (PC / Tablet / Móvil) y herencia Columna -> Elemento en Pie de Página, Páginas y Plantillas.
 */
class ResponsiveAlignmentBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.stores.redis' => [
                'driver' => 'array',
                'serialize' => false,
            ],
        ]);
        Cache::purge('redis');

        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    #[Test]
    public function persiste_alineacion_responsive_en_columna_y_elementos_del_pie_de_pagina(): void
    {
        SiteSetting::create([
            'site_name' => 'CMS Footer Responsive',
            'social_links' => [
                'github' => 'https://github.com/example',
                'linkedin' => 'https://linkedin.com/in/example',
            ],
        ]);

        Page::create([
            'title' => 'Inicio',
            'slug' => '',
            'is_active' => true,
            'is_homepage' => true,
            'layout_json' => ['version' => '1.0', 'sections' => []],
        ]);

        $footerLayout = [
            'version' => '1.0',
            'sections' => [
                [
                    'id' => 'sec_footer_main',
                    'name' => 'Pie Principal',
                    'settings' => [
                        'container' => 'boxed',
                        'bg_preset' => 'zinc_900',
                    ],
                    'rows' => [
                        [
                            'id' => 'row_footer_2cols',
                            'layout' => '1/2+1/2',
                            'columns' => [
                                [
                                    'id' => 'col_left',
                                    'content_align' => 'left',
                                    'content_align_tablet' => 'center',
                                    'content_align_mobile' => 'center',
                                    'elements' => [
                                        [
                                            'id' => 'el_copy',
                                            'type' => 'text',
                                            'content' => [
                                                'html' => '<p>© 2026 Todos los derechos reservados.</p>',
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'col_right',
                                    'content_align' => 'right',
                                    'content_align_tablet' => 'center',
                                    'content_align_mobile' => 'left',
                                    'elements' => [
                                        [
                                            'id' => 'el_social_right',
                                            'type' => 'social',
                                            'content' => [
                                                'style_preset' => 'soft',
                                                'align' => 'right',
                                                'align_tablet' => 'center',
                                                'align_mobile' => 'left',
                                            ],
                                        ],
                                        [
                                            'id' => 'el_menu_right',
                                            'type' => 'menu',
                                            'content' => [
                                                'source' => 'location_header',
                                                'orientation' => 'horizontal',
                                                'align' => 'right',
                                                'align_tablet' => '',
                                                'align_mobile' => '',
                                            ],
                                        ],
                                        [
                                            'id' => 'el_btn_cta',
                                            'type' => 'button',
                                            'content' => [
                                                'label' => 'Contacto',
                                                'url' => '/contacto',
                                                'align' => 'right',
                                                'align_tablet' => 'center',
                                                'align_mobile' => 'full',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($this->admin)->put(route('configuracion.footer.builder.update'), [
            'layout_json' => $footerLayout,
        ]);

        $response->assertRedirect();

        $settings = SiteSetting::firstOrFail();
        $savedColRight = $settings->footer_layout_json['sections'][0]['rows'][0]['columns'][1];

        $this->assertSame('right', $savedColRight['content_align']);
        $this->assertSame('center', $savedColRight['content_align_tablet']);
        $this->assertSame('left', $savedColRight['content_align_mobile']);
        $this->assertSame('center', $savedColRight['elements'][0]['content']['align_tablet']);
        $this->assertSame('left', $savedColRight['elements'][0]['content']['align_mobile']);
        $this->assertSame('full', $savedColRight['elements'][2]['content']['align_mobile']);

        $publicResponse = $this->get('/');
        $publicResponse->assertOk();
        $publicResponse->assertInertia(fn (Assert $page) => $page
            ->component('Public/Page')
            ->where('siteSettings.footer_layout_json.sections.0.rows.0.columns.1.content_align', 'right')
            ->where('siteSettings.footer_layout_json.sections.0.rows.0.columns.1.content_align_tablet', 'center')
            ->where('siteSettings.footer_layout_json.sections.0.rows.0.columns.1.content_align_mobile', 'left')
        );

        $html = (string) $publicResponse->getContent();
        if (str_contains($html, ' inertia>')) {
            // El HTML SSR del pie de página ya entrega las clases responsivas Mobile-First sin parpadeo
            $this->assertStringContainsString('justify-start md:justify-center lg:justify-end', $html);
            $this->assertStringContainsString('w-full justify-center md:w-auto', $html);
        }
    }

    #[Test]
    public function persiste_alineacion_responsive_en_paginas_y_plantillas_incluyendo_sublayout_y_grid(): void
    {
        SiteSetting::create(['site_name' => 'CMS Builder']);

        $template = BuilderTemplate::create([
            'name' => 'Plantilla Artículo Responsive',
            'type' => 'single_article',
            'is_active' => true,
            'layout_json' => ['version' => '1.0', 'sections' => []],
        ]);

        $layout = [
            'version' => '1.0',
            'sections' => [
                [
                    'id' => 'sec_1',
                    'settings' => ['container' => 'boxed'],
                    'rows' => [
                        [
                            'id' => 'row_1',
                            'layout' => '1/2+1/2',
                            'columns' => [
                                [
                                    'id' => 'col_1',
                                    'elements' => [
                                        [
                                            'id' => 'el_h1',
                                            'type' => 'heading',
                                            'content' => [
                                                'text' => '{article.title}',
                                                'tag' => 'h1',
                                                'align' => 'right',
                                                'align_tablet' => 'center',
                                                'align_mobile' => 'left',
                                            ],
                                        ],
                                        [
                                            'id' => 'el_sub',
                                            'type' => 'sublayout',
                                            'content' => [
                                                'layout' => 'auto',
                                                'justify' => 'end',
                                                'justify_tablet' => 'center',
                                                'justify_mobile' => 'start',
                                                'rows' => [
                                                    [
                                                        'id' => 'sub_r1',
                                                        'layout' => 'auto',
                                                        'justify' => 'end',
                                                        'justify_tablet' => 'center',
                                                        'justify_mobile' => 'start',
                                                        'columns' => [
                                                            ['id' => 'sc_1', 'elements' => []],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'col_2',
                                    'elements' => [
                                        [
                                            'id' => 'el_grid',
                                            'type' => 'grid_articles',
                                            'content' => [
                                                'mode' => 'manual',
                                                'grid_align' => 'right',
                                                'grid_align_tablet' => 'center',
                                                'grid_align_mobile' => 'left',
                                                'text_align' => 'right',
                                                'text_align_tablet' => 'center',
                                                'text_align_mobile' => 'left',
                                                'items' => [],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $res = $this->actingAs($this->admin)->put(route('plantillas.builder.update', $template->id), [
            'layout_json' => $layout,
        ]);

        $res->assertRedirect();
        $template->refresh();

        $col1Elems = $template->layout_json['sections'][0]['rows'][0]['columns'][0]['elements'];
        $col2Elems = $template->layout_json['sections'][0]['rows'][0]['columns'][1]['elements'];

        $this->assertSame('center', $col1Elems[0]['content']['align_tablet']);
        $this->assertSame('left', $col1Elems[0]['content']['align_mobile']);
        $this->assertSame('center', $col1Elems[1]['content']['rows'][0]['justify_tablet']);
        $this->assertSame('start', $col1Elems[1]['content']['rows'][0]['justify_mobile']);
        $this->assertSame('center', $col2Elems[0]['content']['grid_align_tablet']);
        $this->assertSame('left', $col2Elems[0]['content']['text_align_mobile']);
    }

    #[Test]
    public function utilidad_alignment_utils_resuelve_cascada_herencia_de_columna_y_clases_ssr(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {
    resolveResponsiveAlignment,
    getHeadingAlignmentClasses,
    getFlexJustifyClasses,
    getButtonAlignmentClasses,
    getAutoMarginAlignmentClasses,
} from './resources/js/Utils/alignmentUtils.js';

// 1. Elemento con align='right' en PC y sin overrides, dentro de columna con tablet='center' y mobile='left'
const inheritedFromCol = resolveResponsiveAlignment({
    desktop: 'right',
    tablet: '',
    mobile: '',
    columnAlign: { desktop: 'none', tablet: 'center', mobile: 'left' },
    fallback: 'left',
});
assert.equal(inheritedFromCol.desktop, 'right');
assert.equal(inheritedFromCol.tablet, 'center');
assert.equal(inheritedFromCol.mobile, 'left');
assert.equal(
    getFlexJustifyClasses(inheritedFromCol, null),
    'justify-start md:justify-center lg:justify-end'
);

// 2. Elemento con align='right' en PC, tablet='center' y mobile heredado de tablet
const cascadeTabToMob = resolveResponsiveAlignment({
    desktop: 'right',
    tablet: 'center',
    mobile: '',
    columnAlign: null,
    fallback: 'left',
});
assert.equal(cascadeTabToMob.desktop, 'right');
assert.equal(cascadeTabToMob.tablet, 'center');
assert.equal(cascadeTabToMob.mobile, 'center');
assert.equal(
    getHeadingAlignmentClasses(cascadeTabToMob, null),
    'text-center items-center lg:text-right lg:items-end'
);

// 3. Botón a la derecha en PC/Tablet y ancho 100% ('full') en Móvil
const btnResolved = resolveResponsiveAlignment({
    desktop: 'right',
    tablet: '',
    mobile: 'full',
    fallback: 'left',
});
const btnClasses = getButtonAlignmentClasses(btnResolved, null);
assert.equal(btnClasses.wrapperClass, 'flex justify-center text-center md:justify-end md:text-right');
assert.equal(btnClasses.buttonWidthClass, 'w-full justify-center md:w-auto');

// 4. Simulación directa de dispositivos en el lienzo del Builder
assert.equal(getAutoMarginAlignmentClasses(inheritedFromCol, 'desktop'), 'ml-auto mr-0');
assert.equal(getAutoMarginAlignmentClasses(inheritedFromCol, 'tablet'), 'mx-auto');
assert.equal(getAutoMarginAlignmentClasses(inheritedFromCol, 'mobile'), 'ml-0 mr-auto');

console.log('ALIGNMENT_UTILS_OK');
JS;

        $process = new Process(['node', '--input-type=module', '-e', $script], base_path());
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertStringContainsString('ALIGNMENT_UTILS_OK', $process->getOutput());
    }
}
