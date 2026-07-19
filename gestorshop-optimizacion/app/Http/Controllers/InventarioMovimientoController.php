<?php

namespace App\Http\Controllers;

use App\Jobs\NotificarStockBajoJob;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class InventarioMovimientoController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'producto_id' => ['required', 'exists:productos,id'],
            'tipo' => ['required', 'in:entrada,salida'],
            'cantidad' => ['required', 'integer', 'min:1'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ]);

        $movimiento = DB::transaction(function () use ($data, $request) {
            $producto = Producto::lockForUpdate()->findOrFail($data['producto_id']);

            $nuevoStock = $data['tipo'] === 'entrada'
                ? $producto->stock + $data['cantidad']
                : $producto->stock - $data['cantidad'];

            if ($nuevoStock < 0) {
                abort(422, 'Stock insuficiente para esta salida.');
            }

            $producto->update(['stock' => $nuevoStock]);

            return MovimientoInventario::create([
                'producto_id' => $producto->id,
                'tipo' => $data['tipo'],
                'cantidad' => $data['cantidad'],
                'user_id' => $request->user()->id,
                'observacion' => $data['observacion'] ?? null,
            ]);
        });

        $producto = $movimiento->producto;

        // El stock cambió: invalidamos el reporte cacheado (cache-aside).
        Cache::forget('reportes:inventario_valorizado');

        // ANTES: NotificarStockBajoJob::dispatchSync($producto->id) — bloqueaba el request.
        // DESPUÉS: se encola y se procesa en segundo plano por el worker.
        if ($producto->stock <= $producto->stock_minimo) {
            NotificarStockBajoJob::dispatch($producto->id);
        }

        return response()->json($movimiento->load('producto:id,nombre,stock'), 201);
    }
}
