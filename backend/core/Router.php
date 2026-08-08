<?php

namespace Nosim\Core;

/**
 * Router minimalista para los Web Services propios de NoSIM.
 * Respeta la semántica de los verbos HTTP:
 *  - POST   -> creación de recursos (login, registro, envío de mensajes)
 *  - GET    -> lectura (historial de conversaciones)
 *  - PUT    -> actualización (perfiles)
 *  - DELETE -> eliminación controlada
 */
class Router
{
    private array $rutas = [];

    public function agregar(string $metodo, string $ruta, callable $accion): void
    {
        $patron = preg_replace('#\{[a-zA-Z_]+\}#', '([^/]+)', $ruta);
        $this->rutas[] = [
            'metodo' => strtoupper($metodo),
            'patron' => '#^' . $patron . '$#',
            'ruta' => $ruta,
            'accion' => $accion,
        ];
    }

    public function get(string $ruta, callable $accion): void
    {
        $this->agregar('GET', $ruta, $accion);
    }

    public function post(string $ruta, callable $accion): void
    {
        $this->agregar('POST', $ruta, $accion);
    }

    public function put(string $ruta, callable $accion): void
    {
        $this->agregar('PUT', $ruta, $accion);
    }

    public function delete(string $ruta, callable $accion): void
    {
        $this->agregar('DELETE', $ruta, $accion);
    }

    public function despachar(string $metodo, string $uri): void
    {
        $uri = parse_url($uri, PHP_URL_PATH);

        // Si XAMPP sirve el proyecto dentro de una subcarpeta
        // (ej. http://localhost/nosim-webservices/public/api/...), quitamos
        // todo lo que esté antes de "/public" para que las rutas de abajo
        // ("/api/...") coincidan sin importar dónde viva el proyecto.
        $uri = preg_replace('#^.*/public#', '', $uri);
        if ($uri === '') {
            $uri = '/';
        }

        foreach ($this->rutas as $r) {
            if ($r['metodo'] === strtoupper($metodo) && preg_match($r['patron'], $uri, $matches)) {
                array_shift($matches);
                call_user_func_array($r['accion'], $matches);
                return;
            }
        }

        Request::error('Endpoint no encontrado', 404);
    }
}
