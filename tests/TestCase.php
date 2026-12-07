<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Whether this test run created the "installed" marker (so we clean it up). */
    private bool $createdMarker = false;

    protected function setUp(): void
    {
        parent::setUp(); // RefreshDatabase migrates the in-memory schema here.

        // The CheckInstallation middleware gates the whole app behind an
        // "installed" marker file AND the presence of an admin user. Satisfy
        // both so feature tests can exercise the real middleware stack.
        $marker = storage_path('installed');
        if (! File::exists($marker)) {
            File::put($marker, 'installed-by-tests');
            $this->createdMarker = true;
        }

        if (! User::where('role', 'admin')->exists()) {
            User::factory()->admin()->create();
        }
    }

    protected function tearDown(): void
    {
        if ($this->createdMarker) {
            File::delete(storage_path('installed'));
        }

        parent::tearDown();
    }
}
