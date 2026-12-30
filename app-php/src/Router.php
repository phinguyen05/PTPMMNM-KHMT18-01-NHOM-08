<?php

declare(strict_types=1);

namespace App;

use App\Controllers\ApiController;

class Router
{
    public function __construct(private ApiController $api) {}

    public function dispatch(string $method, string $path): bool
    {
        if ($method === 'GET' && $path === '/api/health') {
            $this->api->health();
            return true;
        }
        if ($method === 'GET' && $path === '/api/samples') {
            $this->api->listSamples();
            return true;
        }
        if ($method === 'GET' && $path === '/api/samples/compare') {
            $this->api->compareSamples();
            return true;
        }
        if ($method === 'POST' && $path === '/api/samples') {
            $this->api->createSample();
            return true;
        }
        if ($method === 'POST' && preg_match('#^/api/samples/(\d+)$#', $path, $m)) {
            $this->api->updateSample((int) $m[1]);
            return true;
        }
        if ($method === 'POST' && $path === '/api/analyze') {
            $this->api->analyze();
            return true;
        }
        if ($method === 'POST' && $path === '/api/convert') {
            $this->api->convert();
            return true;
        }
        if ($method === 'POST' && $path === '/api/feedback') {
            $this->api->feedback();
            return true;
        }
        if ($method === 'POST' && $path === '/api/index/rebuild') {
            $this->api->rebuildIndex();
            return true;
        }
        if ($method === 'POST' && $path === '/api/auth/login') {
            $this->api->login();
            return true;
        }
        if ($method === 'POST' && $path === '/api/auth/register') {
            $this->api->register();
            return true;
        }
        if ($method === 'POST' && $path === '/api/auth/logout') {
            $this->api->logout();
            return true;
        }
        if ($method === 'GET' && $path === '/api/auth/me') {
            $this->api->me();
            return true;
        }
        return false;
    }
}