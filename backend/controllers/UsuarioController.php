<?php

namespace Nosim\Controllers;

use Nosim\Config\DatabaseConnection;
use Nosim\Core\Request;
use Nosim\Middleware\AuthMiddleware;
use Nosim\Utils\Sanitizer;

/**
 * ================================================
 * WEB SERVICE PROPIO: Búsqueda de usuarios
 * ================================================
 * Ruta: GET /api/usuarios/buscar?q=texto
 * Permite encontrar a otros usuarios registrados por nombre o correo
 * para poder iniciarles una conversación.
 */
class UsuarioController
{
    public function buscar(): void
    {
        $payload = AuthMiddleware::verificar();

        $q = Sanitizer::forzarString($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            Request::ok(['usuarios' => []]);
        }

        $pdo = DatabaseConnection::getInstance()->getPDO();

        // LIKE con parámetros preparados: evita inyección SQL incluso
        // con los caracteres especiales de LIKE (%, _) escapados.
        $comodin = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        $stmt = $pdo->prepare(
            'SELECT id, nombre, email FROM usuarios
             WHERE id != ? AND (nombre LIKE ? OR email LIKE ?)
             LIMIT 15'
        );
        $stmt->execute([(int) $payload->sub, $comodin, $comodin]);
        $filas = $stmt->fetchAll();

        $lista = array_map(function ($u) {
            return [
                'id' => (string) $u['id'],
                'nombre' => $u['nombre'],
                'email' => $u['email'],
            ];
        }, $filas);

        Request::ok(['usuarios' => $lista]);
    }
}
