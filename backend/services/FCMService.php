<?php

namespace Nosim\Services;

use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
class FCMService
{
    private \Kreait\Firebase\Messaging $messaging;

    public function __construct()
    {
        $rutaCredenciales = $_ENV['FIREBASE_CREDENTIALS_PATH'] ?? null;

        if (!$rutaCredenciales || !file_exists($rutaCredenciales)) {
            throw new \RuntimeException(
                'No se encontró el archivo de credenciales de Firebase. ' .
                'Define FIREBASE_CREDENTIALS_PATH en tu .env apuntando al JSON de la Service Account.'
            );
        }

        $factory = (new Factory())->withServiceAccount($rutaCredenciales);
        $this->messaging = $factory->createMessaging();
    }

    /**
     * Envía una notificación push al dispositivo del destinatario cuando
     * no tiene una conexión de socket activa.
     *
     * @return bool true si se entregó correctamente
     */
    public function enviarNotificacion(string $tokenDispositivo, string $remitente, string $extractoMensaje): bool
    {
        $mensaje = CloudMessage::withTargetToken($tokenDispositivo)
            ->withNotification(Notification::create(
                $remitente,
                mb_substr($extractoMensaje, 0, 100)
            ))
            ->withData([
                'tipo' => 'nuevo_mensaje',
                'remitente' => $remitente,
            ]);

        try {
            $this->messaging->send($mensaje);
            return true;
        } catch (NotFound $e) {
            // El token del dispositivo ya no es válido (app desinstalada,
            // token rotado, etc.). Debe limpiarse en la base de datos.
            return false;
        } catch (InvalidMessage $e) {
            return false;
        }
    }
}
