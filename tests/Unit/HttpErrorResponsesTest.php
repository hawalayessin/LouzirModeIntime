<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Webkul\Core\Exceptions\Handler;

class HttpErrorResponsesTest extends TestCase
{
    public function test_production_errors_preserve_their_http_status_and_headers(): void
    {
        config(['app.debug' => false]);
        $handler = new Handler($this->app);
        $request = Request::create('/admin/login', server: ['HTTP_ACCEPT' => 'application/json']);

        foreach ([405, 419, 429] as $status) {
            $response = $handler->render($request, new HttpException($status, '', null, ['Retry-After' => '60']));
            $this->assertSame($status, $response->getStatusCode());
            $this->assertSame('60', $response->headers->get('Retry-After'));
        }

        $this->assertSame(419, $handler->render($request, new TokenMismatchException)->getStatusCode());
    }

    public function test_unexpected_errors_do_not_reveal_details_in_production(): void
    {
        config(['app.debug' => false]);
        $handler = new Handler($this->app);
        $request = Request::create('/admin/login', server: ['HTTP_ACCEPT' => 'application/json']);
        $response = $handler->render($request, new \TypeError('private-internal-detail'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('private-internal-detail', $response->getContent());
        $this->assertStringNotContainsString('::app.', $response->getContent());
    }
}
