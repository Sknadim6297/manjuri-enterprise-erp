<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

trait FastRefreshDatabase
{
    use RefreshDatabase {
        migrateDatabases as protected traitMigrateDatabases;
    }

    protected function migrateDatabases(): void
    {
        if (Schema::hasTable('units') && Schema::hasTable('invoices') && Schema::hasTable('gst_masters')) {
            return;
        }

        $this->traitMigrateDatabases();
    }
}