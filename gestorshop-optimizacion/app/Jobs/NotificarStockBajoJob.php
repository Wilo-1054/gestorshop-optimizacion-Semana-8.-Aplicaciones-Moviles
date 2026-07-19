<?php

namespace App\Jobs;

use App\Models\Producto;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Job asíncrono: notifica que un producto quedó con stock bajo.
 *
 * Antes, esta notificación se ejecutaba de forma SÍNCRONA dentro del
 * mismo request que registraba el movimiento de inventario (el usuario
 * tenía que esperar a que se "enviara" la notificación para recibir
 * respuesta). Al implementar ShouldQueue, Laravel serializa el job y lo
 * despacha a la cola: el controlador responde de inmediato y un worker
 * en segundo plano procesa la notificación.
 */
class NotificarStockBajoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 15; // segundos entre reintentos

    public function __construct(public int $productoId)
    {
    }

    public function handle(): void
    {
        $producto = Producto::find($this->productoId);

        if (! $producto) {
            return;
        }

        if ($producto->stock > $producto->stock_minimo) {
            // El stock se recuperó entre que se encoló el job y se procesó; no hacer nada.
            return;
        }

        // Aquí iría el envío real (correo, notificación push, Slack, etc.).
        // Se deja un log para poder demostrar en el video que el job corrió
        // en segundo plano, con su propio timestamp, distinto al del request.
        Log::channel('stack')->info('Notificación de stock bajo procesada en cola', [
            'producto_id' => $producto->id,
            'nombre' => $producto->nombre,
            'stock_actual' => $producto->stock,
            'stock_minimo' => $producto->stock_minimo,
            'procesado_en' => now()->toDateTimeString(),
        ]);
    }
}
