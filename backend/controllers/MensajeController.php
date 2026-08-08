<?php

namespace Nosim\Controllers;

use Nosim\Config\DatabaseConnection;
use Nosim\Core\Request;
use Nosim\Middleware\AuthMiddleware;
use Nosim\Services\FCMService;
use Nosim\Services\CloudinaryService;
use Nosim\Utils\Sanitizer;

/**
 * ================================================
 * WEB SERVICE PROPIO: Módulo de Mensajería
 * ================================================
 * Ruta: POST /api/mensajes/enviar
 * Crea la conversación si es el primer mensaje entre ese par de
 * usuarios (clave determinística = IDs ordenados), guarda el mensaje,
 * y delega en los Web Services de terceros (FCM y Cloudinary) las
 * tareas de alto consumo.
 */
class MensajeController
{
    public function enviar(): void
    {
        $payload = AuthMiddleware::verificar();
        $body = Request::body();

        $camposPermitidos = ['destinatarioId', 'texto'];
        $datos = Sanitizer::filtrarCampos($body, $camposPermitidos);

        if (empty($datos['destinatarioId'])) {
            Request::error('destinatarioId es obligatorio');
        }

        // Neutralización de XSS antes de guardar en la base de datos
        $textoLimpio = Sanitizer::limpiarTexto($datos['texto'] ?? '');

        $remitenteId = (int) $payload->sub;
        $destinatarioId = (int) $datos['destinatarioId'];

        if ($remitenteId === $destinatarioId) {
            Request::error('No puedes enviarte un mensaje a ti mismo');
        }

        $pdo = DatabaseConnection::getInstance()->getPDO();

        $urlArchivo = null;
        if (!empty($_FILES['archivo'])) {
            $cloudinary = new CloudinaryService();
            $subida = $cloudinary->subirArchivo($_FILES['archivo']['tmp_name'], $_FILES['archivo']['name']);
            if ($subida['success']) {
                $urlArchivo = $subida['url'];
            }
        }

        // Clave determinística de la conversación: par de IDs ordenado,
        // así da igual quién le escriba a quién primero.
        $usuarioA = min($remitenteId, $destinatarioId);
        $usuarioB = max($remitenteId, $destinatarioId);
        $clave = $usuarioA . '::' . $usuarioB;

        $stmt = $pdo->prepare('SELECT id FROM conversaciones WHERE clave = ?');
        $stmt->execute([$clave]);
        $conversacion = $stmt->fetch();

        if ($conversacion) {
            $conversacionId = (int) $conversacion['id'];
        } else {
            $stmt = $pdo->prepare('INSERT INTO conversaciones (clave, usuario_a_id, usuario_b_id) VALUES (?, ?, ?)');
            $stmt->execute([$clave, $usuarioA, $usuarioB]);
            $conversacionId = (int) $pdo->lastInsertId();
        }

        $stmt = $pdo->prepare(
            'INSERT INTO mensajes (conversacion_id, remitente_id, destinatario_id, texto, archivo_url) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$conversacionId, $remitenteId, $destinatarioId, $textoLimpio, $urlArchivo]);
        $mensajeId = (string) $pdo->lastInsertId();

        $vistaPrevia = $urlArchivo ? '[archivo adjunto]' : mb_substr($textoLimpio, 0, 100);
        $stmt = $pdo->prepare('UPDATE conversaciones SET ultimo_mensaje = ?, ultima_actividad = NOW() WHERE id = ?');
        $stmt->execute([$vistaPrevia, $conversacionId]);

        // Orquestación: si el destinatario no tiene socket activo, se
        // delega la entrega en tiempo real al Web Service de terceros (FCM)
        $stmt = $pdo->prepare('SELECT nombre, email, token_fcm FROM usuarios WHERE id = ?');
        $stmt->execute([$destinatarioId]);
        $destinatario = $stmt->fetch();

        if ($destinatario && !empty($destinatario['token_fcm']) && !$this->tieneSocketActivo($destinatarioId)) {
            $fcm = new FCMService();
            $fcm->enviarNotificacion($destinatario['token_fcm'], $payload->email, $textoLimpio);
        }

        Request::ok([
            'mensajeId' => $mensajeId,
            'conversacionId' => (string) $conversacionId,
            'archivoUrl' => $urlArchivo,
        ], 201);
    }

    /**
     * Placeholder para la lógica real de WebSockets (gestionada por un
     * servicio aparte de conexiones persistentes).
     */
    private function tieneSocketActivo(int $userId): bool
    {
        return false;
    }
}
