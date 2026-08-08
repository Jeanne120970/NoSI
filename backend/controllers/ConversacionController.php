<?php

namespace Nosim\Controllers;

use Nosim\Config\DatabaseConnection;
use Nosim\Core\Request;
use Nosim\Middleware\AuthMiddleware;

/**
 * ================================================
 * WEB SERVICE PROPIO: Módulo de Conversaciones
 * ================================================
 * GET /api/conversaciones      -> lista de chats del usuario (sidebar)
 * GET /api/conversaciones/{id} -> historial de una conversación puntual
 * Previene IDOR: solo un participante legítimo puede leer el historial.
 */
class ConversacionController
{
    public function listar(): void
    {
        $payload = AuthMiddleware::verificar();
        $userId = (int) $payload->sub;

        $pdo = DatabaseConnection::getInstance()->getPDO();

        $sql = 'SELECT c.id AS conversacion_id, c.ultimo_mensaje, c.ultima_actividad,
                       u.id AS contacto_id, u.nombre AS contacto_nombre, u.email AS contacto_email,
                       (SELECT COUNT(*) FROM mensajes m
                        WHERE m.conversacion_id = c.id AND m.destinatario_id = :uid1 AND m.leido = 0) AS no_leidos
                FROM conversaciones c
                JOIN usuarios u ON u.id = IF(c.usuario_a_id = :uid2, c.usuario_b_id, c.usuario_a_id)
                WHERE c.usuario_a_id = :uid3 OR c.usuario_b_id = :uid4
                ORDER BY c.ultima_actividad DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['uid1' => $userId, 'uid2' => $userId, 'uid3' => $userId, 'uid4' => $userId]);
        $filas = $stmt->fetchAll();

        $conversaciones = array_map(function ($f) {
            return [
                'conversacionId' => (string) $f['conversacion_id'],
                'contacto' => [
                    'id' => (string) $f['contacto_id'],
                    'nombre' => $f['contacto_nombre'],
                    'email' => $f['contacto_email'],
                ],
                'ultimoMensaje' => $f['ultimo_mensaje'],
                'ultimaActividad' => $f['ultima_actividad'],
                'noLeidos' => (int) $f['no_leidos'],
            ];
        }, $filas);

        Request::ok(['conversaciones' => $conversaciones]);
    }

    public function historial(string $conversacionId): void
    {
        $payload = AuthMiddleware::verificar();
        $userId = (int) $payload->sub;

        $pdo = DatabaseConnection::getInstance()->getPDO();

        $stmt = $pdo->prepare('SELECT * FROM conversaciones WHERE id = ?');
        $stmt->execute([(int) $conversacionId]);
        $conversacion = $stmt->fetch();

        if (!$conversacion) {
            Request::error('Conversación no encontrada', 404);
        }

        // Verificación de propiedad: el usuario autenticado debe ser uno
        // de los dos participantes de esta conversación (anti-IDOR).
        AuthMiddleware::verificarPropiedad(
            [(string) $conversacion['usuario_a_id'], (string) $conversacion['usuario_b_id']],
            (string) $userId
        );

        $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE conversacion_id = ? ORDER BY enviado_en ASC');
        $stmt->execute([(int) $conversacionId]);
        $filas = $stmt->fetchAll();

        // Marca como leídos los mensajes que llegaron a este usuario
        $stmtLeido = $pdo->prepare(
            'UPDATE mensajes SET leido = 1 WHERE conversacion_id = ? AND destinatario_id = ? AND leido = 0'
        );
        $stmtLeido->execute([(int) $conversacionId, $userId]);

        $lista = array_map(function ($m) {
            return [
                'id' => (string) $m['id'],
                'remitenteId' => (string) $m['remitente_id'],
                'destinatarioId' => (string) $m['destinatario_id'],
                'texto' => $m['texto'],
                'archivoUrl' => $m['archivo_url'],
                'enviadoEn' => $m['enviado_en'],
                'leido' => (bool) $m['leido'],
            ];
        }, $filas);

        Request::ok(['mensajes' => $lista]);
    }
}
