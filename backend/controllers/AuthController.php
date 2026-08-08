<?php

namespace Nosim\Controllers;

use Nosim\Config\DatabaseConnection;
use Nosim\Core\JWT;
use Nosim\Core\Request;
use Nosim\Middleware\AuthMiddleware;
use Nosim\Services\FirebaseAuthService;
use Nosim\Utils\CaptchaVerifier;
use Nosim\Utils\Sanitizer;

/**
 * ================================================
 * WEB SERVICE PROPIO: Módulo de Autenticación
 * ================================================
 * Rutas: POST /api/auth/registro, /login, /google, /refrescar, /token-fcm
 * Sustituye el número de celular por identificación mediante correo
 * electrónico y validación mediante tokens de acceso (JWT).
 */
class AuthController
{
    public function registro(): void
    {
        $body = Request::body();

        $tokenCaptcha = $body['captchaToken'] ?? '';
        if (!CaptchaVerifier::esValido($tokenCaptcha, $_SERVER['REMOTE_ADDR'] ?? null)) {
            Request::error('Verificación de captcha fallida', 400);
        }

        $camposPermitidos = ['nombre', 'email', 'password'];
        $datos = Sanitizer::filtrarCampos($body, $camposPermitidos);

        if (empty($datos['nombre']) || empty($datos['email']) || empty($datos['password'])) {
            Request::error('Nombre, email y password son obligatorios');
        }

        $email = Sanitizer::forzarString($datos['email']);
        $nombre = Sanitizer::limpiarTexto($datos['nombre']);

        $pdo = DatabaseConnection::getInstance()->getPDO();

        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            Request::error('El correo ya está registrado', 409);
        }

        // Bcrypt con salt automático y costo computacional (cost = 10)
        $hash = password_hash($datos['password'], PASSWORD_BCRYPT, ['cost' => 10]);

        $stmt = $pdo->prepare('INSERT INTO usuarios (nombre, email, password, proveedor) VALUES (?, ?, ?, ?)');
        $stmt->execute([$nombre, $email, $hash, 'password']);
        $userId = (string) $pdo->lastInsertId();

        Request::ok([
            'mensaje' => 'Usuario registrado correctamente',
            'accessToken' => JWT::generarAccessToken($userId, $email),
            'refreshToken' => JWT::generarRefreshToken($userId),
            'usuario' => ['id' => $userId, 'nombre' => $nombre, 'email' => $email],
        ], 201);
    }

    public function login(): void
    {
        $body = Request::body();

        $tokenCaptcha = $body['captchaToken'] ?? '';
        if (!CaptchaVerifier::esValido($tokenCaptcha, $_SERVER['REMOTE_ADDR'] ?? null)) {
            Request::error('Verificación de captcha fallida', 400);
        }

        $email = Sanitizer::forzarString($body['email'] ?? '');
        $password = $body['password'] ?? '';

        if (empty($email) || empty($password)) {
            Request::error('Email y password son obligatorios');
        }

        $pdo = DatabaseConnection::getInstance()->getPDO();
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if (!$usuario || empty($usuario['password']) || !password_verify($password, $usuario['password'])) {
            // Mensaje genérico: no revelar si el error fue el email o el password
            Request::error('Credenciales inválidas', 401);
        }

        $userId = (string) $usuario['id'];

        Request::ok([
            'accessToken' => JWT::generarAccessToken($userId, $email),
            'refreshToken' => JWT::generarRefreshToken($userId),
            'usuario' => [
                'id' => $userId,
                'nombre' => $usuario['nombre'],
                'email' => $usuario['email'],
            ],
        ]);
    }

    /**
     * Renueva el access token de forma transparente usando el refresh token,
     * sin obligar al usuario a iniciar sesión constantemente.
     */
    public function refrescarToken(): void
    {
        $body = Request::body();
        $refreshToken = $body['refreshToken'] ?? '';

        if (empty($refreshToken)) {
            Request::error('Refresh token requerido');
        }

        try {
            $payload = JWT::validar($refreshToken);
            if (($payload->type ?? '') !== 'refresh') {
                Request::error('Token inválido', 401);
            }
        } catch (\Exception $e) {
            Request::error('Refresh token inválido o expirado', 401);
        }

        $pdo = DatabaseConnection::getInstance()->getPDO();
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
        $stmt->execute([(int) $payload->sub]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            Request::error('Usuario no encontrado', 404);
        }

        Request::ok([
            'accessToken' => JWT::generarAccessToken((string) $usuario['id'], $usuario['email']),
        ]);
    }

    /**
     * Ruta: POST /api/auth/google
     * El navegador manda el idToken que Firebase entrega tras el popup
     * de Google. El backend lo valida server-side (nunca confía en el
     * email/nombre que el propio cliente pudiera enviar) y crea al
     * usuario si es su primer inicio de sesión, o lo recupera si ya existe.
     */
    public function loginGoogle(): void
    {
        $body = Request::body();
        $idToken = $body['idToken'] ?? '';

        if (empty($idToken)) {
            Request::error('idToken es obligatorio');
        }

        try {
            $datosGoogle = (new FirebaseAuthService())->verificarIdToken($idToken);
        } catch (\RuntimeException $e) {
            Request::error($e->getMessage(), 401);
        }

        $email = Sanitizer::forzarString($datosGoogle['email']);
        $nombre = Sanitizer::limpiarTexto($datosGoogle['nombre']);

        $pdo = DatabaseConnection::getInstance()->getPDO();
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            $stmt = $pdo->prepare('INSERT INTO usuarios (nombre, email, password, proveedor) VALUES (?, ?, NULL, ?)');
            $stmt->execute([$nombre, $email, 'google']);
            $userId = (string) $pdo->lastInsertId();
        } else {
            $userId = (string) $usuario['id'];
            $nombre = $usuario['nombre'];
        }

        Request::ok([
            'accessToken' => JWT::generarAccessToken($userId, $email),
            'refreshToken' => JWT::generarRefreshToken($userId),
            'usuario' => [
                'id' => $userId,
                'nombre' => $nombre,
                'email' => $email,
            ],
        ]);
    }

    /**
     * Ruta: POST /api/auth/token-fcm
     * El navegador, tras obtener su token de dispositivo con el SDK de
     * Firebase, lo entrega aquí para que el backend lo guarde y pueda
     * usarlo más adelante al enviar notificaciones push.
     */
    public function actualizarTokenFCM(): void
    {
        $payload = AuthMiddleware::verificar();
        $body = Request::body();
        $token = Sanitizer::forzarString($body['tokenFCM'] ?? '');

        if (empty($token)) {
            Request::error('tokenFCM es obligatorio');
        }

        $pdo = DatabaseConnection::getInstance()->getPDO();
        $stmt = $pdo->prepare('UPDATE usuarios SET token_fcm = ? WHERE id = ?');
        $stmt->execute([$token, (int) $payload->sub]);

        Request::ok(['mensaje' => 'Token de dispositivo actualizado']);
    }
}
