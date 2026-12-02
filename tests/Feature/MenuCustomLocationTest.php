<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuCustomLocationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'active' => true,
        ]);
        $this->admin->assignRole('admin');
    }

    /**
     * Comprobar que se puede crear un menú con ubicación 'custom' (Sin asignar / Solo Page Builder).
     */
    public function test_crear_menu_con_ubicacion_custom(): void
    {
        $response = $this->actingAs($this->admin)->post(route('menus.store'), [
            'name'      => 'Menú Enlaces Footer',
            'location'  => 'custom',
            'is_active' => true,
        ]);

        $response->assertRedirect(route('menus.index'));

        $this->assertDatabaseHas('menus', [
            'name'     => 'Menú Enlaces Footer',
            'location' => 'custom',
        ]);
    }

    /**
     * Comprobar que se puede cambiar la ubicación de un menú existente de sidebar a custom.
     */
    public function test_cambiar_ubicacion_de_sidebar_a_custom(): void
    {
        $menu = Menu::create([
            'name'      => 'Menú Lateral',
            'slug'      => 'menu-lateral',
            'location'  => 'sidebar',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->put(route('menus.update', $menu), [
            'name'      => 'Menú Lateral',
            'slug'      => 'menu-lateral',
            'location'  => 'custom',
            'is_active' => true,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('menus', [
            'id'       => $menu->id,
            'location' => 'custom',
        ]);
    }

    /**
     * Comprobar que los menús custom no interfieren en porUbicacion('sidebar') ni porUbicacion('header').
     */
    public function test_menu_custom_no_interfiere_con_header_o_sidebar(): void
    {
        Menu::create([
            'name'      => 'Menú Cabecera',
            'slug'      => 'menu-cabecera',
            'location'  => 'header',
            'is_active' => true,
        ]);

        Menu::create([
            'name'      => 'Menú Independiente',
            'slug'      => 'menu-independiente',
            'location'  => 'custom',
            'is_active' => true,
        ]);

        $headerMenu = Menu::porUbicacion('header');
        $this->assertNotNull($headerMenu);
        $this->assertEquals('menu-cabecera', $headerMenu->slug);

        $sidebarMenu = Menu::porUbicacion('sidebar');
        $this->assertNull($sidebarMenu);
    }

    /**
     * Comprobar que activosEstructurados incluye menús custom y funciona con caché serializada.
     */
    public function test_activos_estructurados_incluye_custom_y_persiste_en_cache(): void
    {
        $custom = Menu::create([
            'name'      => 'Menú Enlaces Útiles',
            'slug'      => 'menu-enlaces-utiles',
            'location'  => 'custom',
            'is_active' => true,
        ]);

        MenuItem::create([
            'menu_id'   => $custom->id,
            'title'     => 'Aviso Legal',
            'url'       => '/aviso-legal',
            'order'     => 1,
            'is_active' => true,
        ]);

        $primeraLlamada = Menu::activosEstructurados();
        $this->assertCount(1, $primeraLlamada);
        $this->assertEquals('Menú Enlaces Útiles', $primeraLlamada[0]['name']);
        $this->assertEquals('custom', $primeraLlamada[0]['location']);
        $this->assertCount(1, $primeraLlamada[0]['items']);
        $this->assertEquals('Aviso Legal', $primeraLlamada[0]['items'][0]['title']);

        // Segunda llamada desde la caché
        $segundaLlamada = Menu::activosEstructurados();
        $this->assertIsArray($segundaLlamada);
        $this->assertCount(1, $segundaLlamada);
        $this->assertEquals('Menú Enlaces Útiles', $segundaLlamada[0]['name']);
    }

    /**
     * Comprobar que un item de menú soporta subtítulo opcional, sanitización XSS,
     * borrado al dejarse vacío y propagación a recursos y props públicas de Inertia.
     */
    public function test_menu_item_soporta_subtitulo_opcional_y_sanitizacion(): void
    {
        $headerMenu = Menu::create([
            'name'      => 'Menú Principal',
            'slug'      => 'menu-principal',
            'location'  => 'header',
            'is_active' => true,
        ]);

        // 1. Crear ítem con subtítulo (incluyendo etiquetas HTML para verificar sanitización XSS)
        $responseConSubtitulo = $this->actingAs($this->admin)->post(route('menus.items.store', $headerMenu), [
            'title'     => '<b>YOOtheme</b>',
            'subtitle'  => '  <script></script>Extensions  ',
            'url'       => '/extensiones-yootheme',
            'icon'      => 'pi pi-download',
            'target'    => '_self',
            'is_active' => true,
        ]);

        $responseConSubtitulo->assertRedirect(route('menus.edit', $headerMenu));

        $itemConSubtitulo = MenuItem::where('menu_id', $headerMenu->id)->first();
        $this->assertNotNull($itemConSubtitulo);
        $this->assertSame('YOOtheme', $itemConSubtitulo->title);
        $this->assertSame('Extensions', $itemConSubtitulo->subtitle);

        // 2. Crear segundo ítem sin subtítulo (opcional)
        $this->actingAs($this->admin)->post(route('menus.items.store', $headerMenu), [
            'title'     => 'Servicios',
            'subtitle'  => '',
            'url'       => '/servicios',
            'target'    => '_self',
            'is_active' => true,
        ])->assertRedirect(route('menus.edit', $headerMenu));

        $itemSinSubtitulo = MenuItem::where('title', 'Servicios')->first();
        $this->assertNotNull($itemSinSubtitulo);
        $this->assertNull($itemSinSubtitulo->subtitle);

        // 3. Verificar exposición en MenuItemResource y activosEstructurados()
        $resourceData = (new \App\Http\Resources\MenuItemResource($itemConSubtitulo))->resolve();
        $this->assertSame('Extensions', $resourceData['subtitle']);

        $estructurados = Menu::activosEstructurados();
        $this->assertSame('Extensions', $estructurados[0]['items'][0]['subtitle']);
        $this->assertNull($estructurados[0]['items'][1]['subtitle']);

        // 4. Actualizar ítem dejando el subtítulo vacío para quitarlo
        $this->actingAs($this->admin)->put(route('menus.items.update', $itemConSubtitulo), [
            'title'     => 'YOOtheme',
            'subtitle'  => '   ',
            'url'       => '/extensiones-yootheme',
            'icon'      => 'pi pi-download',
            'target'    => '_self',
            'is_active' => true,
        ])->assertRedirect(route('menus.edit', $headerMenu->id));

        $this->assertNull($itemConSubtitulo->fresh()->subtitle);
    }

    /**
     * Comprobar que reordenar elementos actualiza el orden en BD, refresca Menu::porUbicacion
     * e invalida la caché de páginas públicas (PublicResponseCache).
     */
    public function test_reordenar_items_actualiza_orden_e_invalida_cache_publica(): void
    {
        $headerMenu = Menu::create([
            'name'      => 'Menú Cabecera Orden',
            'slug'      => 'menu-cabecera-orden',
            'location'  => 'header',
            'is_active' => true,
        ]);

        $itemPrimero = MenuItem::create([
            'menu_id'   => $headerMenu->id,
            'title'     => 'Servicios',
            'url'       => '/servicios',
            'order'     => 0,
            'is_active' => true,
        ]);

        $itemSegundo = MenuItem::create([
            'menu_id'   => $headerMenu->id,
            'title'     => 'Contacto',
            'url'       => '/contacto',
            'order'     => 1,
            'is_active' => true,
        ]);

        $itemTercero = MenuItem::create([
            'menu_id'   => $headerMenu->id,
            'title'     => 'YOOtheme',
            'subtitle'  => 'Extensions',
            'url'       => '/extensiones-yootheme',
            'order'     => 2,
            'is_active' => true,
        ]);

        // Precalentar cachés de menús y simular entrada en PublicResponseCache
        $antes = Menu::porUbicacion('header');
        $this->assertSame(['Servicios', 'Contacto', 'YOOtheme'], $antes->rootItems->pluck('title')->all());

        \Illuminate\Support\Facades\Cache::store('redis')
            ->tags([\App\Http\Middleware\PublicResponseCache::CACHE_TAG])
            ->put('test_public_page_html', '<html>orden-antiguo</html>', 3600);

        $this->assertNotNull(
            \Illuminate\Support\Facades\Cache::store('redis')
                ->tags([\App\Http\Middleware\PublicResponseCache::CACHE_TAG])
                ->get('test_public_page_html')
        );

        // Reordenar poniendo YOOtheme antes de Contacto
        $response = $this->actingAs($this->admin)->post(route('menus.items.reorder', $headerMenu), [
            'items' => [
                ['id' => $itemPrimero->id, 'order' => 0, 'parent_id' => null],
                ['id' => $itemTercero->id, 'order' => 1, 'parent_id' => null],
                ['id' => $itemSegundo->id, 'order' => 2, 'parent_id' => null],
            ],
        ]);

        $response->assertRedirect();

        $despues = Menu::porUbicacion('header');
        $this->assertSame(['Servicios', 'YOOtheme', 'Contacto'], $despues->rootItems->pluck('title')->all());

        $estructurados = Menu::activosEstructurados();
        $this->assertSame(
            ['Servicios', 'YOOtheme', 'Contacto'],
            array_column($estructurados[0]['items'], 'title')
        );

        // La caché de páginas públicas en Redis debe haberse invalidado inmediatamente
        $this->assertNull(
            \Illuminate\Support\Facades\Cache::store('redis')
                ->tags([\App\Http\Middleware\PublicResponseCache::CACHE_TAG])
                ->get('test_public_page_html')
        );
    }
}
