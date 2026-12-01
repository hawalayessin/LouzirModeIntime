<?php

namespace Tests\Unit;

use enshrined\svgSanitize\Sanitizer;
use PHPUnit\Framework\TestCase;

class SvgSanitizerTest extends TestCase
{
    public function test_updated_sanitizer_preserves_shapes_and_removes_active_content(): void
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $result = $sanitizer->sanitize('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="20" height="20" onload="alert(1)"/><image href="https://example.com/track.svg"/></svg>');

        $this->assertIsString($result);
        $this->assertStringContainsString('<rect', $result);
        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('onload', $result);
        $this->assertStringNotContainsString('https://example.com', $result);
    }
}
