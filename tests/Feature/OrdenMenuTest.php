<?php

namespace Tests\Feature;

use App\Models\Comercio;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La carta queda en el orden en que se cargaron las fotos, y se acomoda desde el editor:
 * categorías entre sí y platos dentro de cada una.
 */
class OrdenMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;

    private Comercio $comercio;

    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dueno = User::factory()->create();
        $this->comercio = Comercio::factory()->for($this->dueno)->create();
        $categoria = fn (string $nombre, array $platos = []) => [
            'nombre' => $nombre,
            'platos' => array_map(fn ($p) => ['nombre' => $p, 'precio' => '$100'], $platos),
        ];

        $this->menu = Menu::factory()->for($this->comercio)->activo()->create([
            'contexto_gpt' => json_encode(['categorias' => [
                $categoria('Helados', ['Bombón', 'Casatta', 'Almendrado']),
                // En el medio a propósito: el editor no la muestra y no se tiene que mover.
                $categoria('Promociones del Día', ['2x1']),
                $categoria('Tragos'),
                $categoria('Cafetería'),
            ]]),
        ]);
    }

    private function categorias(): array
    {
        return json_decode($this->menu->fresh()->contexto_gpt, true)['categorias'];
    }

    private function moverCategorias(array $orden, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->dueno)->postJson(
            route('menus.reordenar.categorias', [$this->comercio, $this->menu]),
            ['categorias_order' => $orden]
        );
    }

    private function moverPlatos(array $orden)
    {
        return $this->actingAs($this->dueno)->postJson(
            route('menus.reordenar.platos', [$this->comercio, $this->menu]),
            ['categoria_index' => 0, 'platos_order' => $orden]
        );
    }

    public function test_mueve_las_categorias_con_sus_platos_y_deja_las_promos_en_su_lugar(): void
    {
        $this->moverCategorias([3, 0, 2])->assertOk();

        $this->assertSame(
            ['Cafetería', 'Promociones del Día', 'Helados', 'Tragos'],
            array_column($this->categorias(), 'nombre')
        );
        $this->assertCount(3, $this->categorias()[2]['platos']);
    }

    public function test_la_carta_publica_sigue_el_orden_nuevo(): void
    {
        $this->moverCategorias([3, 0, 2])->assertOk();

        $this->assertSame(
            ['Promociones del Día', 'Cafetería', 'Helados', 'Tragos'],
            array_column($this->comercio->fresh()->getCategoriasDelMenu(), 'nombre')
        );
    }

    public function test_rechaza_un_orden_incompleto_repetido_o_que_incluye_las_promos(): void
    {
        $antes = $this->categorias();

        foreach ([[3, 0], [0, 0, 2], [0, 1, 2], [0, 2, 9]] as $orden) {
            $this->moverCategorias($orden)->assertStatus(400);
        }

        $this->assertSame($antes, $this->categorias());
    }

    public function test_otro_comercio_no_puede_mover_las_categorias(): void
    {
        $this->moverCategorias([3, 0, 2], User::factory()->create())->assertForbidden();

        $this->assertSame('Helados', $this->categorias()[0]['nombre']);
    }

    public function test_reordena_los_platos(): void
    {
        $this->moverPlatos([2, 0, 1])->assertOk();

        $this->assertSame(
            ['Almendrado', 'Bombón', 'Casatta'],
            array_column($this->categorias()[0]['platos'], 'nombre')
        );
    }

    private function eliminarCategoria(int $index, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->dueno)->deleteJson(
            route('menus.eliminar.categoria', [$this->comercio, $this->menu]),
            ['categoria_index' => $index]
        );
    }

    public function test_elimina_una_categoria_vacia(): void
    {
        $this->eliminarCategoria(2)->assertOk();

        $this->assertSame(
            ['Helados', 'Promociones del Día', 'Cafetería'],
            array_column($this->categorias(), 'nombre')
        );
    }

    public function test_no_elimina_una_categoria_con_platos_ni_la_de_promos(): void
    {
        $this->eliminarCategoria(0)->assertStatus(422);
        $this->eliminarCategoria(1)->assertStatus(400);
        $this->eliminarCategoria(9)->assertStatus(400);

        $this->assertCount(4, $this->categorias());
    }

    public function test_otro_comercio_no_puede_eliminar_categorias(): void
    {
        $this->eliminarCategoria(2, User::factory()->create())->assertForbidden();

        $this->assertCount(4, $this->categorias());
    }

    public function test_al_procesar_se_descartan_las_categorias_vacias(): void
    {
        $menu = Menu::sinCategoriasVacias(['categorias' => [
            ['nombre' => 'Tartas', 'platos' => []],
            ['nombre' => 'Helados', 'platos' => [['nombre' => 'Casatta']]],
            ['nombre' => 'Burgers'],
        ]]);

        $this->assertSame(['Helados'], array_column($menu['categorias'], 'nombre'));
    }

    public function test_un_orden_con_platos_repetidos_no_duplica_ni_borra(): void
    {
        $this->moverPlatos([2, 2, 1])->assertStatus(400);

        $this->assertSame(
            ['Bombón', 'Casatta', 'Almendrado'],
            array_column($this->categorias()[0]['platos'], 'nombre')
        );
    }
}
