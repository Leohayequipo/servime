<?php

namespace Tests\Feature;

use App\Models\Comercio;
use App\Models\Menu;
use App\Models\User;
use App\Support\Precio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los precios del menú se guardan con un formato único: "$3.500", y "$3.500,50" si hay
 * centavos. El editor los muestra así y al tocarlos se escriben sólo números.
 */
class PrecioPlatoTest extends TestCase
{
    use RefreshDatabase;

    private function menu(Comercio $comercio): Menu
    {
        return Menu::factory()->for($comercio)->activo()->create([
            'contexto_gpt' => json_encode(['categorias' => [[
                'nombre' => 'Desayunos',
                'platos' => [['nombre' => 'Tostadas', 'precio' => '$5.700,00']],
            ]]]),
        ]);
    }

    private function guardar(User $user, Comercio $comercio, Menu $menu, string $precio)
    {
        return $this->actingAs($user)->postJson(route('menus.update.plato.precio', [$comercio, $menu]), [
            'precio' => $precio,
            'categoria_index' => 0,
            'plato_index' => 0,
        ]);
    }

    private function precioGuardado(Menu $menu): string
    {
        return json_decode($menu->fresh()->contexto_gpt, true)['categorias'][0]['platos'][0]['precio'];
    }

    public function test_todos_los_precios_numericos_quedan_con_el_mismo_formato(): void
    {
        $casos = [
            '4500' => '$4.500',
            '$4.500' => '$4.500',
            '$4500' => '$4.500',
            '$ 4.500' => '$4.500',
            '$5.700,00' => '$5.700',
            '5.700,50' => '$5.700,50',
            '51000,00' => '$51.000',
            '$29,000.00' => '$29.000',
            '$12.50' => '$12,50',
            '$8000.-' => '$8.000',
            '$13MIL.-' => '$13.000',
            '$950' => '$950',
            '$' => '',
            '' => '',
            // Lo que no es sólo un número queda como vino.
            '2x1' => '2x1',
            'consultar' => 'consultar',
            'Precio no especificado' => 'Precio no especificado',
            '$3000 / $4500' => '$3000 / $4500',
        ];

        foreach ($casos as $entrada => $esperado) {
            $this->assertSame($esperado, Precio::formatear($entrada), "formatear $entrada");
        }
    }

    public function test_el_editor_guarda_lo_escrito_con_el_formato_unico(): void
    {
        $user = User::factory()->create();
        $comercio = Comercio::factory()->for($user)->create();
        $menu = $this->menu($comercio);

        $this->guardar($user, $comercio, $menu, '9800')
            ->assertOk()
            ->assertJson(['precio' => '$9.800']);
        $this->assertSame('$9.800', $this->precioGuardado($menu));

        $this->guardar($user, $comercio, $menu, '9800,50')->assertOk();
        $this->assertSame('$9.800,50', $this->precioGuardado($menu));

        $this->guardar($user, $comercio, $menu, '')->assertOk();
        $this->assertSame('', $this->precioGuardado($menu));
    }

    public function test_el_campo_del_editor_muestra_el_precio_con_formato(): void
    {
        $this->assertSame('5.700', Precio::paraEditar('$5.700,00'));
        $this->assertSame('13.000', Precio::paraEditar('$13MIL.-'));
        $this->assertSame('3.500,50', Precio::paraEditar('$3.500,50'));
        $this->assertSame('2x1', Precio::paraEditar('2x1'));
    }

    public function test_editar_el_mismo_precio_muchas_veces_no_lo_corre(): void
    {
        // Mostrar -> tocar (el campo saca los puntos) -> guardar tiene que volver al mismo.
        foreach (['$4.500', '$3.500,50', '$950', '$1.250.000'] as $precio) {
            $escrito = str_replace('.', '', Precio::paraEditar($precio));
            $this->assertSame($precio, Precio::formatear($escrito), "el precio $precio no es estable");
        }
    }

    public function test_limpia_lo_que_la_ia_copia_de_la_carta_impresa(): void
    {
        $casos = [
            '$8000.-' => '$8000',
            '$ 8.000,-' => '$ 8.000',
            '$8000.—' => '$8000',
            '$13MIL.-' => '$13000',
            '$13,5 mil' => '$13500',
            '$' => '',
            '$.-' => '',
            // Lo que no tiene ninguna de esas mañas vuelve igual.
            '$5.700,00' => '$5.700,00',
            '2x1' => '2x1',
            'Precio no especificado' => 'Precio no especificado',
        ];

        foreach ($casos as $impreso => $limpio) {
            $this->assertSame($limpio, Precio::limpiar($impreso), "limpiar $impreso");
        }
    }

    public function test_formatea_todos_los_platos_de_un_menu(): void
    {
        $menu = Precio::formatearMenu(['categorias' => [
            ['nombre' => 'Whiskys', 'platos' => [['nombre' => 'J&B', 'precio' => '$13MIL.-']]],
            ['nombre' => 'Tartas', 'platos' => []],
            ['nombre' => 'Helados', 'platos' => [['nombre' => 'Casatta']]],
        ]]);

        $this->assertSame('$13.000', $menu['categorias'][0]['platos'][0]['precio']);
        $this->assertSame(['nombre' => 'Casatta'], $menu['categorias'][2]['platos'][0]);
    }

    public function test_el_comando_formatea_los_menus_viejos_solo_si_se_le_pide(): void
    {
        $comercio = Comercio::factory()->create();
        $menu = Menu::factory()->for($comercio)->activo()->create([
            'contexto_gpt' => json_encode(['categorias' => [[
                'nombre' => 'Whiskys',
                'platos' => [
                    ['nombre' => 'J&B', 'precio' => '$13MIL.-'],
                    ['nombre' => 'Cointreau', 'precio' => '$'],
                    ['nombre' => 'Tostadas', 'precio' => '$5.700,00'],
                    ['nombre' => 'Promo', 'precio' => '2x1'],
                ],
            ]]]),
        ]);
        $precios = fn () => array_column(json_decode($menu->fresh()->contexto_gpt, true)['categorias'][0]['platos'], 'precio');

        // Sin --guardar sólo muestra.
        $this->artisan('menus:limpiar-precios', ['menu' => $menu->id])->assertSuccessful();
        $this->assertSame(['$13MIL.-', '$', '$5.700,00', '2x1'], $precios());

        $this->artisan('menus:limpiar-precios', ['menu' => $menu->id, '--guardar' => true])->assertSuccessful();
        $this->assertSame(['$13.000', '', '$5.700', '2x1'], $precios());
    }

    public function test_a_centavos_lee_cualquier_formato(): void
    {
        $this->assertSame(1300000, Precio::aCentavos('$13MIL.-'));
        $this->assertSame(570000, Precio::aCentavos('$5.700,00'));
        $this->assertSame(380000, Precio::aCentavos('$3.800 c/u'));
        $this->assertNull(Precio::aCentavos('consultar'));
        $this->assertNull(Precio::aCentavos('$'));
    }
}
