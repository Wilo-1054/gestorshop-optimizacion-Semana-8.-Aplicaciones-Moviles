<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ProductoController extends Controller
{
    /**
     * Listado de productos.
     *
     * No usa eager loading de "movimientos" a propósito: el listado
     * general solo necesita los datos del producto, no su historial.
     * Cargar movimientos aquí sería trabajo desperdiciado la mayoría
     * de las veces (lazy-loading intencional).
     */
    public function index()
    {
        $productos = Producto::select('id', 'nombre', 'codigo', 'stock', 'stock_minimo', 'precio_unitario')
            ->orderBy('nombre')
            ->paginate(20);

        return response()->json($productos);
    }

    public function show(string $id)
    {
        $producto = Producto::findOrFail($id);

        return response()->json($producto);
    }

    /**
     * ANTES (problema N+1):
     *
     *   $productos = Producto::all();
     *   foreach ($productos as $producto) {
     *       $producto->movimientos; // 1 consulta extra POR CADA producto
     *   }
     *
     * Con 50 productos eso son 51 consultas (1 + 50) en vez de 2.
     *
     * DESPUÉS (corregido con eager loading explícito):
     * Se usa with() para traer todos los movimientos en una sola
     * consulta adicional (WHERE producto_id IN (...)), sin importar
     * cuántos productos existan.
     */
    public function movimientos(string $id)
    {
        $producto = Producto::with(['movimientos' => function ($query) {
            $query->latest()->limit(50);
        }])->findOrFail($id);

        return response()->json($producto);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'codigo' => ['required', 'string', 'max:50', 'unique:productos,codigo'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
            'precio_unitario' => ['required', 'numeric', 'min:0'],
        ]);

        $producto = Producto::create($data);

        // El reporte de inventario valorizado quedó desactualizado: invalidamos su caché.
        Cache::forget('reportes:inventario_valorizado');

        return response()->json($producto, 201);
    }

    public function update(Request $request, string $id)
    {
        $producto = Producto::findOrFail($id);

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:255'],
            'codigo' => ['sometimes', 'string', 'max:50', 'unique:productos,codigo,' . $producto->id],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'stock_minimo' => ['sometimes', 'integer', 'min:0'],
            'precio_unitario' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $producto->update($data);

        // Invalidación explícita: el precio o stock cambió, el reporte cacheado ya no sirve.
        Cache::forget('reportes:inventario_valorizado');

        return response()->json($producto);
    }

    public function destroy(string $id)
    {
        $producto = Producto::findOrFail($id);
        $producto->delete();

        Cache::forget('reportes:inventario_valorizado');

        return response()->json(['message' => 'Producto eliminado']);
    }
}
