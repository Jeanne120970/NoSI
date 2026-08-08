<?php

namespace Nosim\Utils;
class Sanitizer
{
    public static function limpiarTexto(string $texto): string
    {
        $texto = strip_tags($texto);
        $texto = htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
        return trim($texto);
    }

    public static function forzarString($valor): string
    {
        if (is_array($valor) || is_object($valor)) {
            return '';
        }
        return (string) $valor;
    }

    public static function filtrarCampos(array $payload, array $camposPermitidos): array
    {
        return array_intersect_key($payload, array_flip($camposPermitidos));
    }
}
