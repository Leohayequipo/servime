<?php

namespace App\Console\Commands;

use App\Models\Menu;
use App\Support\Precio;
use Illuminate\Console\Command;

/**
 * Pasa los precios de los menús ya cargados al formato único de `Precio::formatear()`
 * ("$8000.-", "$13MIL.-" o "$5.700,00" → "$8.000", "$13.000", "$5.700"). Los menús nuevos
 * ya entran así.
 */
class LimpiarPreciosMenus extends Command
{
    protected $signature = 'menus:limpiar-precios
                            {menu? : Id de un menú. Sin id, revisa todos}
                            {--guardar : Guarda los cambios. Sin esto sólo muestra qué cambiaría}';

    protected $description = 'Pasa los precios de los menús al formato único ("$8000.-" o "$13MIL.-" → "$8.000", "$13.000").';

    public function handle(): int
    {
        $guardar = (bool) $this->option('guardar');

        $menus = Menu::query()
            ->whereNotNull('contexto_gpt')
            ->when($this->argument('menu'), fn ($q, $id) => $q->whereKey($id))
            ->get();

        $cambiados = 0;

        foreach ($menus as $menu) {
            $json = trim(preg_replace(['/```json\s*/', '/```\s*$/'], '', trim($menu->contexto_gpt)));
            $contenido = json_decode($json, true);

            if (! is_array($contenido) || ! is_array($contenido['categorias'] ?? null)) {
                continue;
            }

            $limpio = Precio::formatearMenu($contenido);
            $filas = $this->diferencias($contenido, $limpio);

            if ($filas === []) {
                continue;
            }

            $cambiados++;
            $this->line("Menú #{$menu->id} ({$menu->nombre}) — ".count($filas).' precio(s)');
            $this->table(['Plato', 'Antes', 'Después'], $filas);

            if ($guardar) {
                $menu->contexto_gpt = json_encode($limpio, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                $menu->save();
            }
        }

        if ($cambiados === 0) {
            $this->info('No hay precios para limpiar.');
        } elseif ($guardar) {
            $this->info("Listo: {$cambiados} menú(s) actualizado(s).");
        } else {
            $this->warn("No se guardó nada. Para aplicarlo: php artisan menus:limpiar-precios {$this->argument('menu')} --guardar");
        }

        return self::SUCCESS;
    }

    /** Los platos cuyo precio cambia: [nombre, antes, después]. */
    private function diferencias(array $antes, array $despues): array
    {
        $filas = [];

        foreach ($antes['categorias'] as $c => $categoria) {
            foreach ($categoria['platos'] ?? [] as $p => $plato) {
                $nuevo = $despues['categorias'][$c]['platos'][$p]['precio'] ?? null;

                if (($plato['precio'] ?? null) !== $nuevo) {
                    $filas[] = [$plato['nombre'] ?? '?', $plato['precio'], $nuevo === '' ? '(sin precio)' : $nuevo];
                }
            }
        }

        return $filas;
    }
}
