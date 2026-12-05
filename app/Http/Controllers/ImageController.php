<?php

namespace App\Http\Controllers;

use App\Services\MediaImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Controlador para la entrega de imágenes dinámicas y variantes en caché.
 *
 * Endpoint: GET /media/render?src=media/imagen.jpg&w=800&h=600&fit=cover&q=85&f=webp
 */
class ImageController extends Controller
{
    public function __construct(
        private readonly MediaImageService $imageService
    ) {}

    public function render(Request $request): BinaryFileResponse
    {
        $src = $request->input('src');

        if (!$src || !is_string($src) || strlen($src) > 512) {
            abort(404, 'Imagen no especificada');
        }

        $options = [
            'w'   => $request->input('w'),
            'h'   => $request->input('h'),
            'fit' => $request->input('fit', 'scale'),
            'q'   => $request->input('q', 85),
            'f'   => $request->input('f', 'webp'),
        ];

        // Aplicar límite estricto de CPU únicamente cuando la variante NO existe aún en caché de disco (MISS),
        // permitiendo que las variantes cacheadas (HIT) se sirvan sin penalizar a Googlebot-Image ni galerías.
        $guardCpuGeneration = static function () use ($request): void {
            $maxGenerations = max(1, (int) config('cms.media_render.max_generations_per_minute', 90));
            $limiterKey = 'media-render-miss:' . ($request->ip() ?: '0.0.0.0');

            if (RateLimiter::tooManyAttempts($limiterKey, $maxGenerations)) {
                $retryAfter = max(1, RateLimiter::availableIn($limiterKey));
                abort(429, 'Demasiadas transformaciones de imagen simultáneas.', [
                    'Retry-After' => (string) $retryAfter,
                ]);
            }

            RateLimiter::hit($limiterKey, 60);
        };

        $variant = $this->imageService->getOrGenerateVariant($src, $options, $guardCpuGeneration);

        if (!$variant || !file_exists($variant['path'])) {
            abort(404, 'Imagen no encontrada');
        }

        $response = new BinaryFileResponse($variant['path']);
        $response->headers->set('Content-Type', $variant['mime']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if ($variant['mime'] === 'image/svg+xml') {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        }
        $response->headers->set('Cache-Control', 'public, max-age=31536000, immutable');
        $response->headers->set('X-Image-Cache', $variant['hit'] ? 'HIT (Disk Cache)' : 'MISS (Generated)');

        return $response;
    }
}
