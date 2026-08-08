<?php

// Evita que cualquier warning/notice/deprecated de PHP se filtre dentro
// del JSON que entrega la API (eso es lo que rompía el login: el aviso
// se mezclaba con la respuesta y el navegador ya no podía leerla).
// Los errores se siguen registrando en el log de Apache/PHP, solo dejan
// de imprimirse directo en la respuesta HTTP.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../logs/php-error.log');
ob_start();

// Si algo truena de forma fatal (antes de llegar a Request::json), que la
// respuesta siga siendo JSON legible en vez de una página en blanco.
// El detalle completo del error queda en logs/php-error.log.
register_shutdown_function(function () {
    $error = error_get_last();
    $fatales = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if ($error && in_array($error['type'], $fatales, true)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => false,
            'error' => 'Error interno del servidor. Revisa logs/php-error.log para el detalle.',
        ]);
    }
});

require_once __DIR__ . '/../../vendor/autoload.php';

use Dotenv\Dotenv;
use Nosim\Core\Router;
use Nosim\Core\Request;
use Nosim\Controllers\AuthController;
use Nosim\Controllers\MensajeController;
use Nosim\Controllers\ConversacionController;
use Nosim\Controllers\UsuarioController;
use Nosim\Controllers\SaludController;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../..');
$dotenv->load();

$origenPermitido = $_ENV['ALLOWED_ORIGIN'] ?? 'http://localhost:3000';
header("Access-Control-Allow-Origin: {$origenPermitido}");
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function limitarPeticiones(string $rutaSensible, int $limite = 10, int $ventanaSegundos = 60): void
{
    if (($_SERVER['REQUEST_URI'] ?? '') !== $rutaSensible) {
        return;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconocido';
    $archivo = sys_get_temp_dir() . '/nosim_rate_' . md5($ip . $rutaSensible) . '.json';

    $registro = ['inicio' => time(), 'conteo' => 0];
    if (file_exists($archivo)) {
        $registro = json_decode(file_get_contents($archivo), true) ?: $registro;
    }

    if (time() - $registro['inicio'] > $ventanaSegundos) {
        $registro = ['inicio' => time(), 'conteo' => 0];
    }

    $registro['conteo']++;
    file_put_contents($archivo, json_encode($registro));

    if ($registro['conteo'] > $limite) {
        Request::error('Demasiadas peticiones. Intenta más tarde.', 429);
    }
}

limitarPeticiones('/api/auth/login');

$router = new Router();

$auth = new AuthController();
$mensajes = new MensajeController();
$conversaciones = new ConversacionController();
$usuarios = new UsuarioController();
$salud = new SaludController();

$router->get('/api/salud', [$salud, 'verificar']);

$router->post('/api/auth/registro', [$auth, 'registro']);
$router->post('/api/auth/login', [$auth, 'login']);
$router->post('/api/auth/refrescar', [$auth, 'refrescarToken']);
$router->post('/api/auth/google', [$auth, 'loginGoogle']);
$router->post('/api/auth/token-fcm', [$auth, 'actualizarTokenFCM']);

$router->get('/api/usuarios/buscar', [$usuarios, 'buscar']);

$router->post('/api/mensajes/enviar', [$mensajes, 'enviar']);

$router->get('/api/conversaciones', [$conversaciones, 'listar']);
$router->get('/api/conversaciones/{id}', [$conversaciones, 'historial']);

$router->despachar(Request::metodo(), $_SERVER['REQUEST_URI']);
