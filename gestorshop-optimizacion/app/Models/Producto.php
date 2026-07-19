<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'codigo',
        'stock',
        'stock_minimo',
        'precio_unitario',
    ];

    protected $casts = [
        'stock' => 'integer',
        'stock_minimo' => 'integer',
        'precio_unitario' => 'decimal:2',
    ];

    /**
     * Un producto tiene muchos movimientos de inventario (entradas/salidas).
     *
     * Se deja como lazy-loading por defecto (sin "with" aquí en el modelo):
     * la mayoría de los endpoints (listado de productos, detalle simple)
     * NO necesitan el historial completo de movimientos, y cargarlo siempre
     * sería desperdiciar consultas en los casos más frecuentes de uso.
     *
     * Ver ProductoController@movimientos y ReporteController@inventarioValorizado
     * para los casos donde SÍ se fuerza eager loading explícito porque el
     * endpoint sabe de antemano que va a necesitar la relación completa.
     */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }
}
