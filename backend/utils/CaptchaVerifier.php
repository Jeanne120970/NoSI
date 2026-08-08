<?php

namespace Nosim\Utils;
class CaptchaVerifier
{
    private const URL_VERIFICACION = 'https://www.google.com/recaptcha/api/siteverify';

    public static function esValido(string $tokenCaptcha, ?string $ipRemota = null): bool
    {
        $secreto = $_ENV['RECAPTCHA_SECRET_KEY'] ?? '';

        if (empty($secreto) || empty($tokenCaptcha)) {
            return false;
        }

        $datosPost = [
            'secret' => $secreto,
            'response' => $tokenCaptcha,
        ];
        if ($ipRemota) {
            $datosPost['remoteip'] = $ipRemota;
        }

        $curl = curl_init(self::URL_VERIFICACION);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($datosPost),
            CURLOPT_TIMEOUT => 5,
        ]);

        $respuesta = curl_exec($curl);
        curl_close($curl);

        $data = json_decode($respuesta ?: '', true);

        return isset($data['success']) && $data['success'] === true;
    }
}
