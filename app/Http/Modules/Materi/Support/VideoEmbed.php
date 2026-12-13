<?php

namespace App\Http\Modules\Materi\Support;

/**
 * URL video YouTube/Vimeo => URL embed yang ramah privasi.
 *
 * - YouTube (youtube.com/watch?v=, /embed/, /shorts/, /live/, youtu.be/, youtube-nocookie.com)
 *   => https://www.youtube-nocookie.com/embed/{id}
 * - Vimeo (vimeo.com/{id}[/{hash}], player.vimeo.com/video/{id}[?h=hash])
 *   => https://player.vimeo.com/video/{id}?dnt=1[&h={hash}]
 *
 * Host lain, skema selain http/https, atau id yang tidak valid menghasilkan null (ditolak).
 */
final class VideoEmbed
{
    private const array YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

    private const array VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    public static function fromUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if ($host === 'youtu.be') {
            return self::youtube(explode('/', trim($path, '/'))[0]);
        }

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            if ($path === '/watch') {
                return self::youtube(is_string($query['v'] ?? null) ? $query['v'] : '');
            }

            if (preg_match('#^/(?:embed|shorts|live|v)/([^/]+)/?$#', $path, $m)) {
                return self::youtube($m[1]);
            }

            return null;
        }

        if (in_array($host, self::VIMEO_HOSTS, true)) {
            $pattern = $host === 'player.vimeo.com' ? '#^/video/(\d{1,12})/?$#' : '#^/(\d{1,12})(?:/([0-9a-f]{6,20}))?/?$#';

            if (! preg_match($pattern, $path, $m)) {
                return null;
            }

            $hash = $m[2] ?? (is_string($query['h'] ?? null) ? $query['h'] : null);
            $embed = "https://player.vimeo.com/video/{$m[1]}?dnt=1";

            if ($hash !== null && $hash !== '') {
                if (! preg_match('/^[0-9a-f]{6,20}$/', $hash)) {
                    return null;
                }

                $embed .= '&h='.$hash;
            }

            return $embed;
        }

        return null;
    }

    private static function youtube(string $id): ?string
    {
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? "https://www.youtube-nocookie.com/embed/{$id}" : null;
    }
}
