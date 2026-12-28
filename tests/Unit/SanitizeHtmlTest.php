<?php

namespace Tests\Unit;

use Illuminate\Support\Str;
use Tests\TestCase;

class SanitizeHtmlTest extends TestCase
{
    public function test_rich_text_keeps_formatting_and_drops_scripts(): void
    {
        $html = Str::sanitizeHtml('<h2 id="x">Title</h2><p onclick="alert(1)">Hi <a href="/pages/about">about</a></p><img src="/storage/media/a.jpg" alt="A" width="10"><script>alert(1)</script><a href="javascript:alert(1)">bad</a>');

        $this->assertStringContainsString('<h2>Title</h2>', $html);
        $this->assertStringContainsString('<a href="/pages/about">about</a>', $html);
        $this->assertStringContainsString('<img src="/storage/media/a.jpg" alt="A" width="10" />', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
