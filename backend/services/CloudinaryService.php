<?php

namespace Nosim\Services;
class CloudinaryService
{
    private string $cloudName;
    private string $apiKey;
    private string $apiSecret;

    public function __construct()
    {
        $this->cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? '';
        $this->apiKey = $_ENV['CLOUDINARY_API_KEY'] ?? '';
        $this->apiSecret = $_ENV['CLOUDINARY_API_SECRET'] ?? '';
    }

    public function subirArchivo(string $rutaArchivoTemporal, string $nombreOriginal): array
    {
        $timestamp = time();
        $firma = sha1("timestamp={$timestamp}{$this->apiSecret}");

        $url = "https://api.cloudinary.com/v1_1/{$this->cloudName}/auto/upload";

        $datosPost = [
            'file' => new \CURLFile($rutaArchivoTemporal, mime_content_type($rutaArchivoTemporal), $nombreOriginal),
            'api_key' => $this->apiKey,
            'timestamp' => $timestamp,
            'signature' => $firma,
        ];

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $datosPost,
            CURLOPT_TIMEOUT => 15,
        ]);

        $respuesta = curl_exec($curl);
        $codigoHttp = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        $data = json_decode($respuesta, true);

        if ($codigoHttp !== 200 || !isset($data['secure_url'])) {
            return ['success' => false, 'error' => 'No se pudo subir el archivo al CDN'];
        }

        return [
            'success' => true,
            'url' => $data['secure_url'],
            'formato' => $data['format'] ?? null,
            'tamano' => $data['bytes'] ?? null,
        ];
    }
}
