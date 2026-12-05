<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\SiteSetting;
use App\Modules\Downloads\Models\DownloadItem;
use App\Modules\Downloads\Models\DownloadSetting;
use App\Services\MediaImageService;
use App\Services\PageBuilderResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suite de integración para verificar que las defensas anti-bot (rate-limit de imágenes
 * y enlaces hacia rutas protegidas) no penalizan a Googlebot ni desperdician Crawl Budget.
 */
class SeoAntiBotAndMediaRenderTest extends TestCase
{
    use RefreshDatabase;

    private string $testImageRelPath = 'media/__feature_test_googlebot_gallery.png';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.stores.redis' => [
                'driver'    => 'array',
                'serialize' => false,
            ],
        ]);
        Cache::purge('redis');

        $mediaDir = storage_path('app/public/media');
        if (!is_dir($mediaDir)) {
            mkdir($mediaDir, 0755, true);
        }

        $img = imagecreatetruecolor(120, 120);
        $color = imagecolorallocate($img, 16, 185, 129);
        imagefill($img, 0, 0, $color);
        imagepng($img, storage_path('app/public/' . $this->testImageRelPath));
        imagedestroy($img);

        app(MediaImageService::class)->purgeVariants($this->testImageRelPath);
        RateLimiter::clear('media-render-miss:127.0.0.1');
    }

    protected function tearDown(): void
    {
        app(MediaImageService::class)->purgeVariants($this->testImageRelPath);
        @unlink(storage_path('app/public/' . $this->testImageRelPath));
        RateLimiter::clear('media-render-miss:127.0.0.1');

        parent::tearDown();
    }

    #[Test]
    public function permite_rafagas_altas_en_cache_hit_para_googlebot_image_pero_limita_abuso_de_cpu_en_miss(): void
    {
        config([
            'cms.media_render.max_requests_per_minute'    => 100,
            'cms.media_render.max_generations_per_minute' => 2,
        ]);

        $encodedSrc = rawurlencode($this->testImageRelPath);

        // 1. Primera petición genera la variante w=64 en disco (MISS 1/2)
        $miss1 = $this->get("/media/render?src={$encodedSrc}&w=64&f=webp");
        $miss1->assertOk();
        $this->assertSame('MISS (Generated)', $miss1->headers->get('X-Image-Cache'));

        // 2. Ráfaga de 12 lecturas sobre la variante cacheada (HIT) supera ampliamente el límite de 2 MISS sin dar 429
        for ($i = 0; $i < 12; $i++) {
            $hit = $this->get("/media/render?src={$encodedSrc}&w=64&f=webp");
            $hit->assertOk();
            $this->assertSame('HIT (Disk Cache)', $hit->headers->get('X-Image-Cache'));
        }

        // 3. Segunda transformación nueva en CPU (MISS 2/2) permitida
        $miss2 = $this->get("/media/render?src={$encodedSrc}&w=80&f=webp");
        $miss2->assertOk();
        $this->assertSame('MISS (Generated)', $miss2->headers->get('X-Image-Cache'));

        // 4. Tercera transformación arbitraria nueva en el mismo minuto es frenada con 429 + Retry-After
        $blockedMiss = $this->get("/media/render?src={$encodedSrc}&w=96&f=webp");
        $blockedMiss->assertStatus(429);
        $this->assertNotEmpty($blockedMiss->headers->get('Retry-After'));

        // 5. Incluso con el cupo de CPU agotado, las variantes ya cacheadas siguen sirviéndose 200 OK a Googlebot
        $stillServingCached = $this->get("/media/render?src={$encodedSrc}&w=64&f=webp");
        $stillServingCached->assertOk();
        $this->assertSame('HIT (Disk Cache)', $stillServingCached->headers->get('X-Image-Cache'));
    }

    #[Test]
    public function resuelve_token_download_url_relativo_y_aplica_rel_nofollow_automatico_en_rutas_protegidas_ssr(): void
    {
        SiteSetting::create([
            'site_name'      => 'Portal SEO Optimizado',
            'social_links'   => ['whatsapp' => '/whatsapp'],
            'header_buttons' => [
                [
                    'id'      => 'btn-wa',
                    'text'    => 'WhatsApp Directo',
                    'url'     => '/whatsapp',
                    'target'  => '_self',
                    'variant' => 'primary',
                    'show_desktop' => true,
                ],
            ],
        ]);

        $dlSettings = DownloadSetting::cached();
        $dlItem = DownloadItem::create([
            'title'             => 'Plugin SEO Pro',
            'slug'              => 'plugin-seo-pro',
            'status'            => 'published',
            'access_type'       => 'free',
            'private_file_path' => '2026/12/paquete.bin',
            'file_size_bytes'   => 10240,
            'published_at'      => now()->subHour(),
        ]);

        // Verificar que {download.download_url} resuelve a ruta relativa limpia /download-vault/{slug}/request
        $resolver = app(PageBuilderResolverService::class);
        $resolvedDownloadLayout = $resolver->resolveForDownload([
            'sections' => [[
                'id' => 's1',
                'rows' => [[
                    'id' => 'r1',
                    'columns' => [[
                        'id' => 'c1',
                        'span' => 12,
                        'elements' => [[
                            'id' => 'e1',
                            'type' => 'button',
                            'content' => [
                                'label' => 'Bajar ZIP',
                                'url'   => '{download.download_url}',
                            ],
                        ]],
                    ]],
                ]],
            ]],
        ], $dlItem, $dlSettings);

        $resolvedBtnUrl = $resolvedDownloadLayout['sections'][0]['rows'][0]['columns'][0]['elements'][0]['content']['url'] ?? '';
        $this->assertSame('/download-vault/plugin-seo-pro/request', $resolvedBtnUrl);

        // Crear página pública con 3 botones: 2 hacia endpoints protegidos (/whatsapp y /download-vault/...) y 1 hacia página indexable (/servicios)
        Page::create([
            'title'       => 'Portada Enlaces SEO',
            'slug'        => '',
            'is_active'   => true,
            'is_homepage' => true,
            'layout_json' => [
                'sections' => [[
                    'id' => 'sec-1',
                    'rows' => [[
                        'id' => 'row-1',
                        'columns' => [[
                            'id' => 'col-1',
                            'span' => 12,
                            'elements' => [
                                [
                                    'id' => 'btn-protegido-contacto',
                                    'type' => 'button',
                                    'content' => [
                                        'label'  => 'Contactar por Email',
                                        'url'    => '/email',
                                        'target' => '_self',
                                    ],
                                ],
                                [
                                    'id' => 'btn-protegido-boveda',
                                    'type' => 'button',
                                    'content' => [
                                        'label'  => 'Descargar Ahora',
                                        'url'    => '/download-vault/plugin-seo-pro/request',
                                        'target' => '_self',
                                    ],
                                ],
                                [
                                    'id' => 'btn-indexable-interno',
                                    'type' => 'button',
                                    'content' => [
                                        'label'  => 'Ver Servicios',
                                        'url'    => '/servicios',
                                        'target' => '_self',
                                    ],
                                ],
                            ],
                        ]],
                    ]],
                ]],
            ],
        ]);

        $response = $this->get('/');
        $response->assertOk();
        $html = (string) $response->getContent();

        // Si el demonio Node SSR está levantado, verificar que el DOM renderizado contiene rel="nofollow" en las rutas protegidas
        if (str_contains($html, ' inertia>')) {
            $this->assertMatchesRegularExpression('/<a[^>]+href="\/email"[^>]+rel="nofollow"[^>]*>/i', $html);
            $this->assertMatchesRegularExpression('/<a[^>]+href="\/download-vault\/plugin-seo-pro\/request"[^>]+rel="nofollow"[^>]*>/i', $html);
            $this->assertMatchesRegularExpression('/<a[^>]+href="\/whatsapp"[^>]+rel="nofollow(?:\s+noopener\s+noreferrer)?"[^>]*>/i', $html);
            $this->assertDoesNotMatchRegularExpression('/<a[^>]+href="\/servicios"[^>]+rel="[^"]*nofollow[^"]*"[^>]*>/i', $html);
        }
    }
}
