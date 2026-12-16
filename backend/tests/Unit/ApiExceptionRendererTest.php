<?php

namespace Tests\Unit;

use App\Exceptions\ApiExceptionRenderer;
use PHPUnit\Framework\TestCase;

class ApiExceptionRendererTest extends TestCase
{
    public function test_it_maps_status_codes_to_stable_error_codes(): void
    {
        $this->assertSame('not_found', ApiExceptionRenderer::codeFor(404));
        $this->assertSame('validation_failed', ApiExceptionRenderer::codeFor(422));
        $this->assertSame('server_error', ApiExceptionRenderer::codeFor(502));
        $this->assertSame('http_error', ApiExceptionRenderer::codeFor(418));
    }
}
