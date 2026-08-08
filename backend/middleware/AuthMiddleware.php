<?php

namespace Nosim\Middleware;

use Nosim\Core\JWT;
use Nosim\Core\Request;

/**
 * Valida la autenticidad del token JWT en cada petición protegida.
 */
class AuthMiddleware
{
    public static function verificar(): object
    {
        $token = JWT::obtenerTokenDesdeHeader();

        if (!$token) {
            Request::error('Token no proporcionado', 401);
        }

        try {
            return JWT::validar($token);
        } catch (\Exception $e) {
            Request::error('Token inválido o expirado', 401);
        }
    }

    /**
     * Previene IDOR: confirma que el usuario autenticado pertenece a los
     * participantes de la conversación antes de permitir la lectura.
     */
    public static function verificarPropiedad(array $participantes, string $userId): void
    {
        if (!in_array($userId, $participantes, true)) {
            Request::error('Acceso denegado: no perteneces a esta conversación', 403);
        }
    }
}
