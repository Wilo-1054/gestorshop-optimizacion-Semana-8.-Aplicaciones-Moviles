<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Middleware "jwt.role".
 *
 * PROBLEMA ORIGINAL: en versiones anteriores, cada middleware/controlador
 * que necesitaba el usuario autenticado volvía a llamar a
 * JWTAuth::parseToken()->authenticate(), lo que ejecutaba una consulta
 * SELECT * FROM users WHERE id = ? por cada llamada dentro del MISMO
 * request (por ejemplo: una vez en el middleware para validar el rol,
 * y otra vez en el controlador con $request->user()).
 *
 * SOLUCIÓN: el usuario autenticado se resuelve UNA sola vez aquí y se
 * comparte en el propio objeto Request (setUserResolver), que es el
 * mecanismo estándar de Laravel para $request->user(). Así, cualquier
 * controlador que llame a $request->user() reutiliza el mismo usuario
 * ya cargado en memoria, sin volver a consultar la base de datos.
 */
class JwtRoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (TokenExpiredException $e) {
            return response()->json(['message' => 'Token expirado'], 401);
        } catch (TokenInvalidException $e) {
            return response()->json(['message' => 'Token inválido'], 401);
        } catch (JWTException $e) {
            return response()->json(['message' => 'Token no proporcionado'], 401);
        }

        if (! $user) {
            return response()->json(['message' => 'No autenticado'], 401);
        }

        if (! empty($roles) && ! in_array($user->rol, $roles, true)) {
            return response()->json(['message' => 'No autorizado para este recurso'], 403);
        }

        // Comparte el usuario ya resuelto con el resto del ciclo de vida
        // del request: $request->user() en cualquier controlador NO
        // vuelve a golpear la base de datos.
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
