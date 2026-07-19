<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReporteController extends Controller
{
    /**
     * Operación costosa identificada en el diagnóstico:
     * calcula el valor total del inventario (stock * precio_unitario
     * de TODOS los productos) y arma un desglose. Con muchos productos
     * y movimientos, esta consulta agregada es la más pesada del sistema
     * y se pide con frecuencia desde el dashboard administrativo.
     *
     * Estrategia aplicada: CACHE-ASIDE
     *  1. Se busca primero en caché (clave fija).
     *  2. Si no está, se calcula desde la base de datos.
     *  3. Se guarda en caché con un TTL (10 minutos).
     *  4. Cuando algo que afecta el reporte cambia (crear/editar/eliminar
     *     producto, o registrar un movimiento), se invalida la clave
     *     explícitamente con Cache::forget() en vez de esperar el TTL.
     */
    public function inventarioValorizado()
    {
        $ttlSegundos = 600; // 10 minutos

        $reporte = Cache::remember('reportes:inventario_valorizado', $ttlSegundos, function () {
            $valorTotal = Producto::sum(DB::raw('stock * precio_unitario'));

            $porProducto = Producto::select('id', 'nombre', 'codigo', 'stock', 'precio_unitario')
                ->selectRaw('(stock * precio_unitario) as valor_total')
                ->orderByDesc('valor_total')
                ->get();

            $productosBajoStock = Producto::whereColumn('stock', '<=', 'stock_minimo')
                ->select('id', 'nombre', 'stock', 'stock_minimo')
                ->get();

            return [
                'generado_en' => now()->toDateTimeString(),
                'valor_total_inventario' => round((float) $valorTotal, 2),
                'productos' => $porProducto,
                'productos_bajo_stock' => $productosBajoStock,
            ];
        });

        return response()->json($reporte);
    }

    /**
     * Endpoint auxiliar solo para el video/pruebas: fuerza el recálculo
     * ignorando la caché, útil para medir el "antes" en Postman.
     */
    public function inventarioValorizadoSinCache()
    {
        Cache::forget('reportes:inventario_valorizado');

        return $this->inventarioValorizado();
    }
}
