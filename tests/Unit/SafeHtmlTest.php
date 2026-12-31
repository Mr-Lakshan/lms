<?php

namespace Tests\Unit;

use App\Support\SafeHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Lesson editor HTML: formatting stays, anything that can run code goes. */
class SafeHtmlTest extends TestCase
{
    public static function attacks(): array
    {
        return [
            'script' => ['<p>Hi</p><script>alert(1)</script>'],
            'script upper' => ['<SCRIPT SRC=//x.example/a.js></SCRIPT>'],
            'event attribute' => ['<img src="a.png" onerror="alert(1)">'],
            'event on any tag' => ['<p onmouseover="alert(1)">x</p>'],
            'javascript link' => ['<a href="javascript:alert(1)">x</a>'],
            'obfuscated link' => ['<a href="  jAvA&#x09;ScRiPt:alert(1)">x</a>'],
            'entity link' => ['<a href="&#106;avascript:alert(1)">x</a>'],
            'data html link' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>'],
            'svg onload' => ['<svg onload="alert(1)"><circle/></svg>'],
            'iframe other site' => ['<iframe src="https://evil.example/x"></iframe>'],
            'iframe javascript' => ['<iframe src="javascript:alert(1)"></iframe>'],
            'form' => ['<form action="https://evil.example"><input name="password"></form>'],
            'style url' => ['<p style="background:url(javascript:alert(1))">x</p>'],
            'style expression' => ['<p style="width: expression(alert(1))">x</p>'],
            'object' => ['<object data="x.swf"></object><embed src="x.swf">'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example">'],
            'unknown wrapper' => ['<details open ontoggle="alert(1)"><summary>x</summary></details>'],
            'nested break-out' => ['<p><b>ok</b></p></div><script>alert(1)</script>'],
            'comment trick' => ['<!--<img src="--><img src=x onerror=alert(1)//">'],
        ];
    }

    #[DataProvider('attacks')]
    public function test_code_is_removed(string $html): void
    {
        $out = strtolower(SafeHtml::clean($html));
        foreach (['<script', 'onerror', 'onload', 'onmouseover', 'ontoggle', 'javascript:', 'data:text', 'evil.example', '<form', '<input', '<svg', 'expression(', '<object', '<embed', '<meta'] as $bad) {
            $this->assertStringNotContainsString($bad, $out, "Left in: {$bad}");
        }
    }

    public function test_formatting_is_kept(): void
    {
        $html = '<h2>Title</h2><p style="text-align: center;">Hello <strong>bold</strong> <em>it</em></p>'
            . '<ul><li>One</li></ul><table border="1"><tbody><tr><td colspan="2">Cell</td></tr></tbody></table>'
            . '<a href="https://example.com" target="_blank">Link</a><img src="/storage/a.png" alt="A">'
            . '<iframe src="https://www.youtube.com/embed/abc" allowfullscreen></iframe><pre><code>x &lt; y</code></pre>';
        $out = SafeHtml::clean($html);

        foreach (['<h2>Title</h2>', 'style="text-align: center"', '<strong>bold</strong>', '<li>One</li>', 'colspan="2"',
            'href="https://example.com"', 'rel="noopener noreferrer nofollow"', 'src="/storage/a.png"', 'youtube.com/embed/abc', 'x &lt; y'] as $good) {
            $this->assertStringContainsString($good, $out);
        }
        $this->assertSame('', SafeHtml::clean(null));
        $this->assertSame('Ünïcode “quotes” — ok', SafeHtml::clean('Ünïcode “quotes” — ok'));
        $this->assertSame('<p>text</p>', SafeHtml::clean('<custom-tag><p>text</p></custom-tag>'));
    }
}
