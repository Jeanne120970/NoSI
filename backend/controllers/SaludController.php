<?php

namespace Nosim\Controllers;

use Nosim\Config\DatabaseConnection;
use Nosim\Core\Request;

/**
 * Ruta: GET /api/salud
 * Endpoint de diagnóstico: no requiere login ni captcha, así que se
 * puede abrir directamente en el navegador. Sirve para responder de
 * un vistazo "¿el backend está vivo y realmente habla con MySQL?",
 * sin tener que pasar por todo el flujo de registro/login.
 */
class SaludController
{
    public function verificar(): void
    {
        try {
            $pdo = DatabaseConnection::getInstance()->getPDO();

            // Una consulta trivial confirma que la conexión responde.
            $pdo->query('SELECT 1');

            $contar = function (string $tabla) use ($pdo): int {
                return (int) $pdo->query("SELECT COUNT(*) AS total FROM {$tabla}")->fetch()['total'];
            };

            Request::ok([
                'mensaje' => 'El backend está corriendo y MySQL respondió correctamente.',
                'baseDeDatos' => $_ENV['MYSQL_DB'] ?? null,
                'tablas' => [
                    'usuarios' => $contar('usuarios'),
                    'conversaciones' => $contar('conversaciones'),
                    'mensajes' => $contar('mensajes'),
                ],
            ]);
        } catch (\Throwable $e) {
            Request::error('No se pudo conectar a MySQL: ' . $e->getMessage(), 500);
        }
    }
}
