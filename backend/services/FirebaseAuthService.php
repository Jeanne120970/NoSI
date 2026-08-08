<?php

namespace Nosim\Services;

use Kreait\Firebase\Factory;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
class FirebaseAuthService
{
    private \Kreait\Firebase\Auth $auth;

    public function __construct()
    {
        $rutaCredenciales = $_ENV['FIREBASE_CREDENTIALS_PATH'] ?? null;

        if (!$rutaCredenciales || !file_exists($rutaCredenciales)) {
            throw new \RuntimeException(
                'No se encontró el archivo de credenciales de Firebase. ' .
                'Define FIREBASE_CREDENTIALS_PATH en tu .env.'
            );
        }

        $factory = (new Factory())->withServiceAccount($rutaCredenciales);
        $this->auth = $factory->createAuth();
    }

    /**
     * @return array{uid:string,email:string,nombre:string}
     * @throws \RuntimeException si el token es inválido, expiró o fue alterado
     */
    public function verificarIdToken(string $idToken): array
    {
        try {
            $verificado = $this->auth->verifyIdToken($idToken);
        } catch (FailedToVerifyToken $e) {
            throw new \RuntimeException('Token de Google inválido o expirado: ' . $e->getMessage());
        }

        $claims = $verificado->claims();

        return [
            'uid' => (string) $claims->get('sub'),
            'email' => (string) $claims->get('email'),
            'nombre' => (string) ($claims->get('name') ?? $claims->get('email')),
        ];
    }
}
