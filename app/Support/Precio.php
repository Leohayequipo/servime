<?php

namespace App\Support;

/**
 * Criterio único para los precios del menú.
 *
 * Existía repartido en tres lados que no coincidían: `Comercio::formatearPrecioPromo()`,
 * el `parsePriceToCents()` del carrito y un `"$ " + valor` suelto en el JavaScript del
 * panel. Ese último rompía precios: el input mostraba "$5.700,00" como `570000` —le sacaba
 * la coma y los centavos quedaban pegados— y al perder el foco guardaba `$ 570000`. Bastaba
 * pasar por el campo, sin escribir nada, para multiplicar el precio por cien.
 */
class Precio
{
    /**
     * Saca las mañas de las cartas impresas, que la IA copia tal cual:
     *
     * - "$8000.-" → "$8000" (el ".-" es el "sin centavos" de las cartas de acá).
     * - "$13MIL.-" → "$13000", que es lo que suma el pedido.
     * - "$" → "" (el precio quedó en blanco en el papel: vacío, el panel lo marca como
     *   plato sin precio).
     *
     * Todo lo demás ("$5.700,00", "2x1", "consultar") vuelve sin tocar.
     */
    public static function limpiar(?string $precio): string
    {
        $precio = trim((string) $precio);

        if (preg_match('/^\$\s*[.,]?\s*\p{Pd}*$/u', $precio)) {
            return '';
        }

        // "13MIL" o "13,5 mil". Sólo si es TODO el precio: "2x1 13mil" se deja como está.
        if (preg_match('/^(\$?)\s*(\d{1,3})(?:[.,](\d{1,2}))?\s*mil\s*[.,]?\s*\p{Pd}*$/iu', $precio, $m)) {
            return $m[1].(int) round((float) ($m[2].'.'.($m[3] ?? '0')) * 1000);
        }

        // El ".-" (o un punto o coma sueltos) al final de un número.
        return preg_replace('/(?<=\d)\s*(?:[.,]\s*\p{Pd}*|\p{Pd}+)$/u', '', $precio) ?? $precio;
    }

    /**
     * `limpiar()` sobre todos los platos de un menú ya decodificado.
     */
    public static function limpiarMenu(array $contenido): array
    {
        foreach ($contenido['categorias'] ?? [] as $c => $categoria) {
            foreach ($categoria['platos'] ?? [] as $p => $plato) {
                if (is_string($plato['precio'] ?? null)) {
                    $contenido['categorias'][$c]['platos'][$p]['precio'] = self::limpiar($plato['precio']);
                }
            }
        }

        return $contenido;
    }

    /**
     * Deja el precio como se guarda en el menú.
     *
     * Solo interpreta cuando NO hay ambigüedad: un número pelado ("4500") es un precio sin
     * formatear y se formatea. Cualquier otra cosa ("$5.700,00", "12.50", "2x1") ya trae
     * una decisión de quien la escribió y se respeta tal cual — acá entran menús de
     * cualquier país y no podemos adivinar si el punto es miles o decimales.
     */
    public static function formatear(?string $precio): string
    {
        $precio = self::limpiar($precio);

        if ($precio === '') {
            return '';
        }

        // Número pelado: el comercio escribió "4500" y le ponemos el formato.
        if (ctype_digit($precio)) {
            return '$'.number_format((float) $precio, 0, ',', '.');
        }

        // Ya trae separadores ("5.700,00"): respetamos su formato, pero le devolvemos el
        // "$" que el input le saca para editar. Sin esto, tocar un precio se lo comía.
        if (preg_match('/^[0-9.,\s]+$/', $precio)) {
            return '$'.$precio;
        }

        // Cualquier otra cosa ("2x1", "consultar", "$5.700,00") ya está como la quisieron.
        return $precio;
    }

    /**
     * El precio como debe verse en el input de edición: sin el símbolo, con su formato.
     *
     * NO se le quitan los separadores. Ese era el bug: `preg_replace('/[^0-9]/', ...)`
     * convertía "$5.700,00" en "570000".
     */
    public static function paraEditar(?string $precio): string
    {
        // Limpio primero: el input sólo admite números, así "13MIL" se muestra como "13000".
        return trim(str_replace('$', '', self::limpiar($precio)));
    }
}
