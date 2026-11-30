<?php

namespace App\Support;

/**
 * Réduit une image trop grande pour le web (appareil photo, banque d'images : 8000 × 6000 px…) à MAX px
 * sur son plus grand côté, en place. Décompressée par GD, une telle image occupe des centaines de Mo de
 * mémoire et fait tomber le processus PHP : on passe donc par vipsthumbnail quand il est installé
 * (mémoire réduite, orientation EXIF appliquée), sinon par GD tant que l'image reste raisonnable.
 */
class ImageFit
{
    /** Plus grand côté conservé (px) : suffisant pour un écran large, même haute densité. */
    public const MAX = 2560;

    /** Au-delà (en pixels), GD n'est pas utilisé : la décompression risquerait d'épuiser la mémoire. */
    public const GD_LIMIT = 24_000_000;

    /** Image dont la taille permet de calculer des versions allégées sans risque. */
    public static function safe(int $w, int $h): bool
    {
        return $w * $h <= self::GD_LIMIT;
    }

    /**
     * Ramène l'image à MAX px au plus ; renvoie [largeur, hauteur] finales, ou null si elle est trop grande
     * pour être réduite ici (l'appelant la refuse). Les GIF (animations possibles) ne sont pas touchés.
     */
    public static function fit(string $path): ?array
    {
        $info = @getimagesize($path);
        if (! $info) {
            return [0, 0];
        }
        [$w, $h, $type] = $info;
        if (max($w, $h) <= self::MAX) {
            return [$w, $h];
        }
        if ($type === IMAGETYPE_GIF) {
            return self::safe($w, $h) ? [$w, $h] : null;
        }
        if (self::withVips($path) || (self::safe($w, $h) && self::withGd($path, $type))) {
            clearstatcache(true, $path);
            $info = @getimagesize($path);

            return $info ? [$info[0], $info[1]] : null;
        }

        return null;
    }

    private static function withVips(string $path): bool
    {
        $bin = '/usr/bin/vipsthumbnail';
        if (! is_executable($bin) || ! function_exists('exec')) {
            return false;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';
        $tmp = dirname($path).'/.fit-'.bin2hex(random_bytes(6)).'.'.$ext;
        $opts = in_array($ext, ['jpg', 'jpeg'], true) ? '[Q=85,strip]' : ($ext === 'webp' ? '[Q=82,strip]' : '[strip]');
        $cmd = escapeshellarg($bin).' '.escapeshellarg($path).' -s '.self::MAX.'x'.self::MAX.' -o '.escapeshellarg($tmp.$opts).' 2>&1';
        exec($cmd, $out, $code);
        if ($code !== 0 || ! is_file($tmp) || ! @getimagesize($tmp)) {
            @unlink($tmp);

            return false;
        }

        return rename($tmp, $path);
    }

    private static function withGd(string $path, int $type): bool
    {
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (! $src) {
            return false;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $r = self::MAX / max($w, $h);
        [$tw, $th] = [(int) round($w * $r), (int) round($h * $r)];
        $img = imagecreatetruecolor($tw, $th);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagecopyresampled($img, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($src);
        $ok = match ($type) {
            IMAGETYPE_PNG => imagepng($img, $path, 6),
            IMAGETYPE_WEBP => imagewebp($img, $path, 82),
            default => imagejpeg($img, $path, 85),
        };
        imagedestroy($img);

        return $ok;
    }
}
