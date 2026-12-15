<?php

namespace App\Console\Commands;

use App\Models\Stock;
use App\Models\Unit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class BackfillStockUnitsCommand extends Command
{
    protected $signature = 'manjuri:backfill-stock-units';

    protected $description = 'Match legacy stocks.unit strings to unit masters and set unit_id when unambiguous';

    public function handle(): int
    {
        $ambiguous = [];

        Stock::query()
            ->whereNull('unit_id')
            ->orderBy('id')
            ->chunkById(200, function ($stocks) use (&$ambiguous) {
                foreach ($stocks as $stock) {
                    $unitString = trim((string) $stock->unit);
                    if ($unitString === '') {
                        $ambiguous[] = [
                            'stock_id' => $stock->id,
                            'item_id' => $stock->item_id,
                            'unit' => $stock->unit,
                            'reason' => 'empty_unit',
                        ];
                        $this->warn("Stock #{$stock->id}: empty unit string — skipped");

                        continue;
                    }

                    $matches = Unit::query()
                        ->where(function ($q) use ($unitString) {
                            $q->whereRaw('LOWER(name) = ?', [mb_strtolower($unitString)])
                                ->orWhereRaw('LOWER(code) = ?', [mb_strtolower($unitString)]);
                        })
                        ->get();

                    if ($matches->count() === 1) {
                        $unit = $matches->first();
                        $stock->unit_id = $unit->id;
                        $stock->unit = $unit->name;
                        $stock->save();
                        $this->info("Stock #{$stock->id}: set unit_id={$unit->id} ({$unit->name})");

                        continue;
                    }

                    $ambiguous[] = [
                        'stock_id' => $stock->id,
                        'item_id' => $stock->item_id,
                        'unit' => $stock->unit,
                        'reason' => $matches->isEmpty() ? 'no_match' : 'multiple_matches',
                        'match_ids' => $matches->pluck('id')->values()->all(),
                    ];
                    $this->warn("Stock #{$stock->id}: ambiguous unit \"{$unitString}\" — skipped");
                }
            });

        $logPath = storage_path('logs/stock_unit_backfill_review.json');
        File::ensureDirectoryExists(dirname($logPath));
        File::put($logPath, json_encode([
            'generated_at' => now()->toIso8601String(),
            'ambiguous' => $ambiguous,
        ], JSON_PRETTY_PRINT));

        $this->line('Review log: '.$logPath);
        $this->info('Done. '.count($ambiguous).' row(s) need manual review.');

        return self::SUCCESS;
    }
}