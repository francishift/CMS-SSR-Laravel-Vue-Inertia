<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\MediaImageService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pruebas unitarias del gancho de caché de MediaImageService (separación HIT vs MISS).
 */
class MediaImageServiceCacheCallbackTest extends TestCase
{
    private string $tempPngRelPath = 'media/__unit_test_seo_media_callback.png';
    private string $tempSvgRelPath = 'media/__unit_test_seo_media_callback.svg';

    protected function setUp(): void
    {
        parent::setUp();

        $mediaDir = storage_path('app/public/media');
        if (!is_dir($mediaDir)) {
            mkdir($mediaDir, 0755, true);
        }

        // Generar PNG mínimo válido en memoria con GD para la prueba
        $img = imagecreatetruecolor(64, 64);
        $emerald = imagecolorallocate($img, 16, 185, 129);
        imagefill($img, 0, 0, $emerald);
        imagepng($img, storage_path('app/public/' . $this->tempPngRelPath));
        imagedestroy($img);

        file_put_contents(
            storage_path('app/public/' . $this->tempSvgRelPath),
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg>'
        );

        app(MediaImageService::class)->purgeVariants($this->tempPngRelPath);
    }

    protected function tearDown(): void
    {
        $service = app(MediaImageService::class);
        $service->purgeVariants($this->tempPngRelPath);

        @unlink(storage_path('app/public/' . $this->tempPngRelPath));
        @unlink(storage_path('app/public/' . $this->tempSvgRelPath));

        parent::tearDown();
    }

    #[Test]
    public function ejecuta_callback_unicamente_en_cache_miss_y_lo_omite_en_cache_hit_y_svg(): void
    {
        $service = app(MediaImageService::class);
        $invocacionesCpu = 0;

        $callback = static function () use (&$invocacionesCpu): void {
            $invocacionesCpu++;
        };

        // 1. Primera solicitud de variante rasterizada -> CACHE MISS (ejecuta callback 1 vez)
        $missResult = $service->getOrGenerateVariant(
            $this->tempPngRelPath,
            ['w' => 48, 'fit' => 'scale', 'q' => 85, 'f' => 'webp'],
            $callback
        );

        $this->assertNotNull($missResult);
        $this->assertFalse($missResult['hit']);
        $this->assertSame(1, $invocacionesCpu);

        // 2. Solicitudes repetidas de la misma variante -> CACHE HIT (0 ejecuciones adicionales)
        for ($i = 0; $i < 5; $i++) {
            $hitResult = $service->getOrGenerateVariant(
                $this->tempPngRelPath,
                ['w' => 48, 'fit' => 'scale', 'q' => 85, 'f' => 'webp'],
                $callback
            );
            $this->assertNotNull($hitResult);
            $this->assertTrue($hitResult['hit']);
        }

        $this->assertSame(1, $invocacionesCpu);

        // 3. Archivo vectorial SVG -> entrega directa sin coste GD (0 ejecuciones adicionales)
        $svgResult = $service->getOrGenerateVariant(
            $this->tempSvgRelPath,
            ['w' => 48, 'f' => 'webp'],
            $callback
        );

        $this->assertNotNull($svgResult);
        $this->assertTrue($svgResult['hit']);
        $this->assertSame(1, $invocacionesCpu);
    }
}
