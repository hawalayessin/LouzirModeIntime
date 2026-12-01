<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ProductionCheckTest extends TestCase
{
    public function test_diagnostic_returns_structured_failures_without_configuration_secrets(): void
    {
        config(['app.debug' => true, 'app.key' => 'private-diagnostic-test-key']);
        $exitCode = Artisan::call('louzir:production-check', ['--json' => true]);
        $output = Artisan::output();
        $checks = collect(json_decode($output, true, 512, JSON_THROW_ON_ERROR))->keyBy('check');

        $this->assertSame(1, $exitCode);
        $this->assertSame('error', $checks['debug']['status']);
        $this->assertSame('ok', $checks['route_actions']['status']);
        $this->assertStringNotContainsString('private-diagnostic-test-key', $output);
    }
}
