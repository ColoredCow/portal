<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionCacheTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function permission_checks_ignore_the_cache_entry_left_by_the_laravel_8_release()
    {
        $this->signInWithPermissions(['projects.view']);

        // spatie/laravel-permission 3 kept a collection of models under this key.
        // Version 6 expects an array and crashes when it reads the old entry.
        Cache::put('spatie.permission.cache', Permission::with('roles')->get(), now()->addDay());
        app(PermissionRegistrar::class)->clearPermissionsCollection();

        $this->assertTrue(auth()->user()->can('projects.view'));
        $this->assertFalse(auth()->user()->can('projects.delete'));
    }
}
