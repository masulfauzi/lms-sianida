<?php

namespace Tests\Unit;

use App\Services\RichTextSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RichTextSanitizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function xssPayloads(): array
    {
        return [
            'script' => ['<p>a<script>alert(1)</script></p>', '<p>a</p>'],
            'img onerror' => ['<img src=x onerror=alert(1)><p>b</p>', '<p>b</p>'],
            'event handler' => ['<p onclick="alert(1)" onmouseover="x">c</p>', '<p>c</p>'],
            'javascript href' => ['<a href="javascript:alert(1)">d</a>', '<a rel="noopener noreferrer nofollow" target="_blank">d</a>'],
            'obfuscated javascript href' => ['<a href="JaVaScRiPt&#58;alert(1)">e</a>', '<a rel="noopener noreferrer nofollow" target="_blank">e</a>'],
            'data href' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">f</a>', '<a rel="noopener noreferrer nofollow" target="_blank">f</a>'],
            'vbscript href' => ['<a href="vbscript:msgbox(1)">g</a>', '<a rel="noopener noreferrer nofollow" target="_blank">g</a>'],
            'iframe' => ['<iframe src="https://evil.test"></iframe><p>h</p>', '<p>h</p>'],
            'svg onload' => ['<svg onload="alert(1)"><circle r="1"/></svg><p>i</p>', '<p>i</p>'],
            'math xlink' => ['<math><mi xlink:href="javascript:alert(1)">j</mi></math>', ''],
            'style tag and attr' => ['<style>*{}</style><p style="background:url(javascript:alert(1))">k</p>', '<p>k</p>'],
            'object embed form' => ['<object data="x"></object><embed src="x"><form action="x"><input></form><p>l</p>', '<p>l</p>'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)"><p>m</p>', '<p>m</p>'],
            'base tag' => ['<base href="https://evil.test/"><p>n</p>', '<p>n</p>'],
            'broken out of attribute' => ['"><script>alert(1)</script>', '&#34;&gt;'],
            'escaped text stays text' => ['<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'],
            'class and id removed' => ['<p class="x" id="y">o</p>', '<p>o</p>'],
            'target forced on links' => ['<a href="https://ok.test" target="_self" rel="opener">p</a>', '<a href="https://ok.test" target="_blank" rel="noopener noreferrer nofollow">p</a>'],
        ];
    }

    #[DataProvider('xssPayloads')]
    public function test_xss_payloads_are_neutralised(string $input, string $expected): void
    {
        $output = (new RichTextSanitizer)->sanitize($input);

        $this->assertSame($this->normalise($expected), $this->normalise($output));
        $this->assertDoesNotMatchRegularExpression('/<script|onerror|onload|onclick|javascript:|<iframe|<svg|style=/i', $output);
    }

    public function test_allowed_formatting_is_kept(): void
    {
        $html = '<h2>Judul</h2><h3>Sub</h3><p><strong>tebal</strong> <em>miring</em> <u>garis</u> <s>coret</s> <code>kode</code><br /></p>'
            .'<ul><li>satu</li></ul><ol start="3"><li>tiga</li></ol><blockquote><p>kutip</p></blockquote><pre><code>x = 1</code></pre><hr />'
            .'<p><a href="mailto:guru@sekolah.test">surel</a></p>';

        $output = (new RichTextSanitizer)->sanitize($html);

        foreach (['<h2>Judul</h2>', '<h3>Sub</h3>', '<strong>tebal</strong>', '<em>miring</em>', '<u>garis</u>', '<s>coret</s>', '<code>kode</code>', '<ul><li>satu</li></ul>', '<ol start="3">', '<blockquote>', '<pre><code>x &#61; 1</code></pre>', '<hr', 'href="mailto:guru&#64;sekolah.test"'] as $fragment) {
            $this->assertStringContainsString($fragment, $output);
        }
    }

    public function test_blank_detection(): void
    {
        $sanitizer = new RichTextSanitizer;

        $this->assertTrue($sanitizer->isBlank(null));
        $this->assertTrue($sanitizer->isBlank('<p>&nbsp;</p><p> </p>'));
        $this->assertTrue($sanitizer->isBlank('<script>alert(1)</script><img src=x>'));
        $this->assertFalse($sanitizer->isBlank('<p>isi</p>'));
    }

    /**
     * Urutan atribut tidak penting untuk perbandingan.
     */
    protected function normalise(string $html): string
    {
        return (string) preg_replace_callback('/<a ([^>]*)>/', function (array $m) {
            preg_match_all('/(\w+)="([^"]*)"/', $m[1], $attrs, PREG_SET_ORDER);
            sort($attrs);

            return '<a '.implode(' ', array_map(fn ($a) => $a[0], $attrs)).'>';
        }, $html);
    }
}
