# Optimización backend — GestorShop (taller de rendimiento)

Este paquete contiene las mejoras pedidas por el taller, aplicadas sobre
las entidades reales del proyecto (`Producto`, `MovimientoInventario`,
autenticación JWT con roles).

## Qué se implementó y dónde

| Requisito | Archivo | Qué hace |
|---|---|---|
| Caché (cache-aside) | `ReporteController.php` | `Cache::remember()` con TTL de 10 min sobre el reporte de inventario valorizado; invalidación explícita con `Cache::forget()` en `ProductoController` y `InventarioMovimientoController` cada vez que cambia algo que afecta el reporte |
| Corrección N+1 | `ProductoController@movimientos` | Antes: `foreach` sobre productos accediendo a `->movimientos` (1 query por producto). Después: `with()` explícito, 1 sola query adicional |
| Cola asíncrona | `NotificarStockBajoJob.php` + `InventarioMovimientoController.php` | El job implementa `ShouldQueue`; se despacha con `dispatch()` (asíncrono) en vez de `dispatchSync()` |
| Lazy vs Eager | `Producto.php` (comentario en `movimientos()`) | Lazy por defecto en el modelo (el listado no lo necesita); eager explícito solo en los dos endpoints que sí lo requieren |
| Autenticación sin consultas redundantes | `JwtRoleMiddleware.php` | `setUserResolver()` comparte el usuario ya autenticado con todo el request, evitando resolverlo dos veces |

## Pasos para integrarlo en tu proyecto

1. Copia estos archivos dentro de `laravel-nuevo`, respetando las rutas
   (sobrescribe los que ya tengas con el mismo nombre).
2. Corre la migración nueva:
   ```bash
   php artisan migrate
   ```
3. Configura la cola con el driver de base de datos (el más simple para
   una entrega de taller, no requiere Redis):
   ```bash
   php artisan queue:table
   php artisan migrate
   ```
   En tu `.env`:
   ```
   QUEUE_CONNECTION=database
   ```
4. Configura el driver de caché (para el taller, `file` o `database`
   funcionan sin instalar nada extra). En `.env`:
   ```
   CACHE_STORE=database
   ```
   Si usas `database`, también necesitas la tabla de caché:
   ```bash
   php artisan cache:table
   php artisan migrate
   ```
5. Agrega las rutas necesarias en `routes/api.php` (si no las tienes ya):
   ```php
   Route::get('/reportes/inventario-valorizado', [ReporteController::class, 'inventarioValorizado']);
   Route::get('/reportes/inventario-valorizado/sin-cache', [ReporteController::class, 'inventarioValorizadoSinCache']);
   Route::get('/productos/{id}/movimientos', [ProductoController::class, 'movimientos']);
   ```

## Cómo correr el worker (para demostrar la cola en el video)

En una terminal aparte, mientras `php artisan serve` sigue corriendo:

```bash
php artisan queue:work --tries=3
```

Verás en esa terminal cómo el job `NotificarStockBajoJob` se procesa
DESPUÉS de que el endpoint ya respondió — eso es justo lo que hay que
mostrar en el video como evidencia de procesamiento asíncrono.

## Plan de pruebas para el video (antes / después)

### 1. Demostrar la caché
- Petición 1 en Postman: `GET /api/reportes/inventario-valorizado/sin-cache`
  → anota el tiempo de respuesta (será el más alto, calcula todo desde cero).
- Petición 2: `GET /api/reportes/inventario-valorizado`
  → primera vez: similar al anterior (cache miss, guarda en caché).
- Petición 3: repite el mismo `GET /api/reportes/inventario-valorizado`
  → tiempo de respuesta mucho menor (cache hit). Esta comparación 2 vs 3
  es tu evidencia de "antes/después" para el criterio de rendimiento.

### 2. Demostrar la corrección de N+1
- Activa el log de queries temporalmente para grabar la pantalla, en
  `AppServiceProvider@boot`:
  ```php
  \DB::listen(function ($query) {
      \Log::info($query->sql);
  });
  ```
- Corre la versión "antes" (con un `foreach` + `->movimientos` sin
  `with()`) contra varios productos y cuenta las queries en
  `storage/logs/laravel.log`.
- Corre `GET /api/productos/{id}/movimientos` (la versión corregida) y
  muestra que ahora son solo 2 queries en vez de N+1.
- Quita el `DB::listen` antes de la entrega final (era solo para grabar
  evidencia).

### 3. Demostrar la cola asíncrona
- Con el worker DETENIDO, registra un movimiento de inventario que deje
  el stock por debajo del mínimo (`POST /api/inventario/movimientos`).
  Muestra que el request responde rápido igual.
- Revisa la tabla `jobs` en la base de datos (o `php artisan queue:work
  --once`) para mostrar que el job quedó pendiente y luego se procesó.
- Muestra el log (`storage/logs/laravel.log`) con el mensaje del job
  procesado, con timestamp posterior al del request.

### 4. Demostrar autenticación sin consultas redundantes
- Con `DB::listen` activo (paso 2), haz una petición autenticada a
  cualquier endpoint protegido y cuenta cuántas veces aparece la query
  `SELECT * FROM users WHERE id = ?`. Con el middleware optimizado debe
  aparecer **una sola vez** por request.

## Qué mencionar en el video (según la rúbrica)

1. Presentación breve del proyecto (GestorShop: inventario con roles
   administrador/bodeguero).
2. Mecanismo de autenticación (JWT + middleware `jwt.role`) y cómo se
   evitó la consulta redundante.
3. Caché cache-aside: TTL de 10 min + invalidación explícita al crear,
   editar o eliminar productos y al registrar movimientos.
4. La consulta N+1 encontrada y cómo `with()` la resolvió.
5. La cola de trabajo: por qué la notificación de stock bajo no debe
   bloquear el request, y cómo el worker la procesa aparte.
6. Justificación de lazy vs eager loading en `Producto::movimientos()`.
7. Demostración en Postman de los 4 puntos anteriores con tiempos y
   conteo de queries antes/después.
8. Dificultades encontradas (sé honesto: por ejemplo, configurar el
   driver de cola, o entender cuándo invalidar la caché).
