<?php

namespace Nosim\Core;

use Firebase\JWT\JWT as FirebaseJWT;
use Firebase\JWT\Key;

/**
 * Manejo de JSON Web Tokens.
 * El backend firma digitalmente cada token con una clave secreta (HS256).
 * Si un atacante altera el payload, la firma se invalida y el servidor
 * rechaza la petición con un 401.
 */
class JWT
{
    public static function generarAccessToken(string $userId, string $email): string
    {
        $secret = $_ENV['JWT_SECRET'];
        $expiracion = (int) ($_ENV['JWT_EXPIRATION'] ?? 3600);
        $ahora = time();

        $payload = [
            'iat' => $ahora,
            'exp' => $ahora + $expiracion,
            'sub' => $userId,
            'email' => $email,
        ];

        return FirebaseJWT::encode($payload, $secret, 'HS256');
    }

    public static function generarRefreshToken(string $userId): string
    {
        $secret = $_ENV['JWT_SECRET'];
        $expiracion = (int) ($_ENV['JWT_REFRESH_EXPIRATION'] ?? 604800);
        $ahora = time();

        $payload = [
            'iat' => $ahora,
            'exp' => $ahora + $expiracion,
            'sub' => $userId,
            'type' => 'refresh',
        ];

        return FirebaseJWT::encode($payload, $secret, 'HS256');
    }

    public static function validar(string $token): object
    {
        $secret = $_ENV['JWT_SECRET'];
        return FirebaseJWT::decode($token, new Key($secret, 'HS256'));
    }

    public static function obtenerTokenDesdeHeader(): ?string
    {
        $headers = getallheaders();
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? null;

        if ($auth && preg_match('/Bearer\s(\S+)/', $auth, $matches)) {
            return $matches[1];
        }
        return null;
    }
}
