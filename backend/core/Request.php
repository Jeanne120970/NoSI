<?php

namespace Nosim\Core;

/**
 * Helper para leer y responder peticiones HTTP en formato JSON,
 * bajo la arquitectura REST sin estado (stateless) de NoSIM.
 */
class Request
{
    public static function body(): array
    {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        return is_array($data) ? $data : [];
    }

    public static function metodo(): string
    {
        return $_SERVER['REQUEST_METHOD'];
    }

    public static function json(array $data, int $status = 200): void
    {
        // Descarta cualquier texto que se haya "colado" antes de este punto
        // (warnings, notices, deprecations de PHP) para que el JSON que
        // recibe el navegador siempre sea válido, pase lo que pase.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function error(string $mensaje, int $status = 400): void
    {
        self::json(['success' => false, 'error' => $mensaje], $status);
    }

    public static function ok(array $data = [], int $status = 200): void
    {
        self::json(array_merge(['success' => true], $data), $status);
    }
}
