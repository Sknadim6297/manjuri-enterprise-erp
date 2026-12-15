<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Blocks destructive DB commands against the working manjuri_enterprise database.
 */
class ProtectWorkingDatabase extends Command
{
    protected $signature = 'db:assert-safe
        {--allow-testing : Allow manjuri_enterprise_testing}
        {--force-working : Explicitly allow the working DB (dangerous; require confirmation)}';

    protected $description = 'Assert the current DB connection is safe for destructive operations';

    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();
        $working = 'manjuri_enterprise';
        $testing = 'manjuri_enterprise_testing';

        if ($database === $testing && $this->option('allow-testing')) {
            $this->info("OK: testing database [{$testing}]");

            return self::SUCCESS;
        }

        if ($database === $working && ! $this->option('force-working')) {
            $this->error("Refusing: connected to working database [{$working}]. Use manjuri_enterprise_testing only.");

            return self::FAILURE;
        }

        if ($database === $working && $this->option('force-working')) {
            if (! $this->confirm('You are targeting the WORKING database. Continue?', false)) {
                $this->warn('Aborted.');

                return self::FAILURE;
            }
        }

        $this->info("OK: database [{$database}]");

        return self::SUCCESS;
    }
}
