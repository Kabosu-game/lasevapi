<?php

namespace App\Models\Concerns;

/** URL publique d'un fichier : lien externe, image par défaut livrée avec le site, ou fichier envoyé dans l'admin. */
trait HasPublicMedia
{
    public static function publicMediaUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $base = rtrim((string) config('app.url'), '/');
        // Images par défaut livrées dans public/ (ex. loa-defaults/ogou.jpg).
        if (str_contains($path, '-defaults/')) {
            return $base . '/' . ltrim($path, '/');
        }
        return $base . '/storage/' . ltrim($path, '/');
    }
}
