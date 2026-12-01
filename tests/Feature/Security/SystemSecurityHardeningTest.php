<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\PublicResponseCache;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Suite de regresión de seguridad defensiva del núcleo CMS SSR.
 */
class SystemSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function bloquea_intentos_de_path_traversal_y_lectura_de_archivos_no_imagen_en_media_render(): void
    {
        $vectores = [
            '../../../.env',
            '../../.env',
            '../private/downloads/paquete.bin',
            'storage/../../../.env',
            "media/imagen.jpg\0.php",
            '..\\..\\..\\.env',
        ];

        foreach ($vectores as $src) {
            $this->get('/media/render?src=' . rawurlencode($src))->assertNotFound();
        }
    }

    #[Test]
    public function escapa_etiquetas_html_en_json_ld_de_busqueda_impidiendo_ruptura_de_script(): void
    {
        SiteSetting::create(['site_name' => 'Portal Seguro']);

        $payloadBusqueda = '</script><script>window.__xss=1</script>';
        $res = $this->get('/buscar?q=' . rawurlencode($payloadBusqueda));

        $res->assertOk();
        $html = (string) $res->getContent();
        $this->assertStringNotContainsString('</script><script>window.__xss=1', $html);
    }

    #[Test]
    public function ignora_entradas_de_cache_redis_manipuladas_sin_firma_hmac_valida_y_evita_json_poisoning(): void
    {
        config([
            'cache.stores.redis' => [
                'driver'    => 'array',
                'serialize' => false,
            ],
        ]);
        Cache::purge('redis');

        SiteSetting::create(['site_name' => 'CMS Protegido']);
        Page::create([
            'title'   => 'Servicios',
            'slug'    => 'servicios',
            'status'  => 'published',
            'is_home' => false,
        ]);

        // Petición con Accept: application/json a /{slug} no debe devolver JSON crudo ni envenenar caché HTML
        $jsonAttempt = $this->get('/servicios', ['Accept' => 'application/json']);
        $jsonAttempt->assertOk();
        $this->assertStringContainsString('text/html', (string) $jsonAttempt->headers->get('Content-Type'));

        // Simular manipulación externa en Redis con firma inválida
        $middleware = new PublicResponseCache();
        $req = \Illuminate\Http\Request::create('http://localhost/servicios', 'GET');
        $normUrl = $middleware->normalizarUrlParaCache($req);
        $cacheKey = 'pub_resp:' . md5($normUrl . '_html_http');

        Cache::store('redis')->tags([PublicResponseCache::CACHE_TAG])->put($cacheKey, [
            'content'      => '<html><body>MANIPULADO</body></html>',
            'status'       => 200,
            'content_type' => 'text/html; charset=UTF-8',
            'is_inertia'   => false,
            'sig'          => 'firma_falsa_invalida',
        ], 3600);

        $cleanResponse = $this->get('/servicios');
        $cleanResponse->assertOk();
        $this->assertStringNotContainsString('MANIPULADO', (string) $cleanResponse->getContent());
    }

    #[Test]
    public function exige_token_turnstile_cuando_captcha_esta_activo_y_configurado(): void
    {
        config([
            'services.turnstile.site_key'   => '0x4AAAAAA_site_key_test',
            'services.turnstile.secret_key' => '0x4AAAAAA_secret_key_test',
        ]);

        $form = Form::create([
            'name'             => 'Contacto Blindado',
            'slug'             => 'contacto-blindado',
            'is_active'        => true,
            'requires_captcha' => true,
            'fields_schema'    => [
                ['id' => 'f1', 'type' => 'text', 'name' => 'nombre', 'label' => 'Nombre', 'required' => true],
            ],
        ]);

        // Envío sin turnstile_token debe ser rechazado con 422 (nunca hacer bypass silencioso)
        $res = $this->postJson("/formularios/{$form->slug}/enviar", [
            'fields' => ['nombre' => 'Bot Sin Token'],
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['turnstile']);
    }

    #[Test]
    public function neutraliza_inyeccion_de_formulas_csv_al_exportar_envios(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('admin');

        $form = Form::create([
            'name'          => 'Formulario CSV',
            'slug'          => 'formulario-csv',
            'is_active'     => true,
            'fields_schema' => [
                ['id' => 'f1', 'type' => 'text', 'name' => 'comentario', 'label' => 'Comentario', 'required' => true],
            ],
        ]);

        FormSubmission::create([
            'form_id'    => $form->id,
            'data'       => ['comentario' => '=HYPERLINK("https://malicioso.test","Click")'],
            'ip_address' => '127.0.0.1',
            'is_spam'    => false,
        ]);

        $res = $this->actingAs($admin)->get("/panel/formularios/{$form->id}/exportar-csv");
        $res->assertOk();

        $csvOutput = $res->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csvOutput);
    }
}
