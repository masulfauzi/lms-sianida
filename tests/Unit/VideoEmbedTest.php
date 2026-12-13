<?php

namespace Tests\Unit;

use App\Http\Modules\Materi\Support\VideoEmbed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VideoEmbedTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function validUrls(): array
    {
        $yt = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ';

        return [
            'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', $yt],
            'watch extra params' => ['https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=42', $yt],
            'mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', $yt],
            'short link' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', $yt],
            'shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', $yt],
            'embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', $yt],
            'nocookie' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $yt],
            'http' => ['http://www.youtube.com/watch?v=dQw4w9WgXcQ', $yt],
            'vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?dnt=1'],
            'vimeo unlisted' => ['https://vimeo.com/76979871/abcdef1234', 'https://player.vimeo.com/video/76979871?dnt=1&h=abcdef1234'],
            'vimeo player' => ['https://player.vimeo.com/video/76979871?h=abcdef1234', 'https://player.vimeo.com/video/76979871?dnt=1&h=abcdef1234'],
        ];
    }

    #[DataProvider('validUrls')]
    public function test_valid_urls_become_privacy_friendly_embeds(string $url, string $embed): void
    {
        $this->assertSame($embed, VideoEmbed::fromUrl($url));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function invalidUrls(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'other host' => ['https://example.com/watch?v=dQw4w9WgXcQ'],
            'lookalike host' => ['https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ'],
            'subdomain trick' => ['https://evilyoutube.com/watch?v=dQw4w9WgXcQ'],
            'javascript' => ['javascript:alert(1)'],
            'ftp' => ['ftp://youtube.com/watch?v=dQw4w9WgXcQ'],
            'credentials' => ['https://user:pass@www.youtube.com/watch?v=dQw4w9WgXcQ'],
            'port' => ['https://www.youtube.com:8443/watch?v=dQw4w9WgXcQ'],
            'bad id' => ['https://www.youtube.com/watch?v=abc'],
            'id with quote' => ['https://youtu.be/dQw4w9WgX"Q'],
            'channel page' => ['https://www.youtube.com/@kanal'],
            'vimeo non numeric' => ['https://vimeo.com/channels/staffpicks'],
            'vimeo bad hash' => ['https://player.vimeo.com/video/76979871?h=<script>'],
            'protocol relative' => ['//www.youtube.com/watch?v=dQw4w9WgXcQ'],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_other_urls_are_rejected(?string $url): void
    {
        $this->assertNull(VideoEmbed::fromUrl($url));
    }
}
