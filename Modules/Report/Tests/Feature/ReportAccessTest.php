<?php

namespace Modules\Report\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_reports_ask_for_a_sign_in()
    {
        $pages = [
            '/report',
            '/report/finance/dashboard',
            '/report/finance/get-report-data?type=revenue-trend',
            '/report/finance/profit-and-loss',
            '/report/finance/profit-and-loss/profit-and-loss-report-export?year=2027',
            '/report/finance/revenue-by-client',
            '/report/finance/revenue-by-client/detailed',
            '/report/finance/revenue-by-client/client-revenue-report-export?year=2027',
            '/report/finance/monthly-sales-register',
            '/report/finance/project-contract-list',
        ];

        foreach ($pages as $page) {
            $this->assertStringEndsWith('/login', (string) $this->get($page)->headers->get('Location'), $page);
        }
    }

    public function test_every_report_route_needs_a_sign_in()
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(function ($route) {
            return Str::is(['report', 'report/*'], $route->uri());
        });

        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_reports_open_after_a_sign_in()
    {
        $this->signIn();

        $this->get('/report')->assertOk();
    }
}
