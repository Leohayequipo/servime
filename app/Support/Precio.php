<?php

namespace App\Support;

/**
 * Criterio único para los precios del menú.
 *
 * Todos los precios numéricos se guardan con el mismo formato: "$3.500" (punto de miles, sin
 * ",00"; los centavos sólo si los hay: "$3.500,50"). Vale para lo que lee la IA, lo que se
 * carga en el panel y lo que entra por Excel. Lo que no es un número ("2x1", "consultar",
 * "$3000 / $4500") se guarda como vino.
 *
 * Los números se leen con la regla argentina: el punto separa miles y la coma los decimales,
 * salvo "X.YY", que es decimal. El carrito y las comandas usan la misma ({@see aCentavos()}).
 */
class Precio
{
    /**
     * Saca las mañas de las cartas impresas, que la IA copia tal cual:
     *
     * - "$8000.-" → "$8000" (el ".-" es el "sin centavos" de las cartas de acá).
     * - "$13MIL.-" → "$13000".
     * - "$" → "" (el precio quedó en blanco en el papel: vacío, el panel lo marca como
     *   plato sin precio).
     *
     * Todo lo demás vuelve sin tocar.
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
     * El precio en centavos, o null si no tiene ningún número.
     *
     * Toma los dígitos aunque haya texto alrededor ("$3.800 c/u"): es lo que suma el pedido.
     */
    public static function aCentavos(?string $precio): ?int
    {
        $s = preg_replace('/[^0-9.,]/', '', self::limpiar($precio));

        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }

        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);                 // formato inglés: "29,000.00" o "29,000"
        } elseif (str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);   // coma decimal, puntos son miles
        } elseif (! preg_match('/^\d+\.\d{2}$/', $s)) {
            $s = str_replace('.', '', $s);                 // puntos = miles (salvo "X.YY" decimal)
        }

        return is_numeric($s) ? (int) round(((float) $s) * 100) : null;
    }

    /**
     * Deja el precio como se guarda en el menú: "4500", "$4.500,00" o "$4500.-" → "$4.500".
     */
    public static function formatear(?string $precio): string
    {
        $precio = self::limpiar($precio);

        // Sólo un número, con o sin "$": se pasa al formato único. Si hay texto, va tal cual.
        if (! preg_match('/^\$?\s*[\d.,]*\d[\d.,]*$/', $precio)) {
            return $precio;
        }

        $centavos = self::aCentavos($precio);

        if ($centavos === null) {
            return $precio;
        }

        $resto = $centavos % 100;

        return '$'.number_format(intdiv($centavos, 100), 0, ',', '.')
            .($resto ? ','.sprintf('%02d', $resto) : '');
    }

    /**
     * `formatear()` sobre todos los platos de un menú ya decodificado.
     */
    public static function formatearMenu(array $contenido): array
    {
        foreach ($contenido['categorias'] ?? [] as $c => $categoria) {
            foreach ($categoria['platos'] ?? [] as $p => $plato) {
                if (is_string($plato['precio'] ?? null)) {
                    $contenido['categorias'][$c]['platos'][$p]['precio'] = self::formatear($plato['precio']);
                }
            }
        }

        return $contenido;
    }

    /**
     * El precio como se ve en el campo del editor: "$3.500" → "3.500". Al tocarlo, el campo
     * le saca los puntos y se escriben sólo números.
     */
    public static function paraEditar(?string $precio): string
    {
        return trim(str_replace('$', '', self::formatear($precio)));
    }
}
