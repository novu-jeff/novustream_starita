<?php

namespace App\Console\Commands;

use App\Services\DecimalColumnSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only counts for duplicate identities and non-numeric money.
 * Does not print account numbers, names, or reference values.
 */
class FinancialAuditCommand extends Command
{
    protected $signature = 'financial:audit';

    protected $description = 'Count duplicate account numbers, duplicate bill references, and non-numeric money fields';

    public function handle(): int
    {
        $connection = DB::connection();
        $this->info('Connection: '.$connection->getName().' database: '.$connection->getDatabaseName());
        $this->line('Read only. No rows are updated.');

        $this->auditAccountNumbers();
        $this->auditBillReferences();
        $this->auditMoneyColumns();
        $this->auditReadingColumns();

        return self::SUCCESS;
    }

    private function auditAccountNumbers(): void
    {
        $this->newLine();
        $this->info('Account numbers (concessioner_accounts.account_no)');

        if (! Schema::hasTable('concessioner_accounts')) {
            $this->warn('Table concessioner_accounts is not present.');

            return;
        }

        $rows = (int) DB::table('concessioner_accounts')->count();
        $blank = $this->countClassified('concessioner_accounts', 'account_no', 'blank');
        $groups = $this->duplicateGroupCount('concessioner_accounts', 'account_no');

        $this->line('Rows: '.$rows);
        $this->line('Blank account numbers: '.$blank);
        $this->line('Duplicate account number groups: '.$groups['groups']);
        $this->line('Extra rows inside those groups: '.$groups['extras']);
    }

    private function auditBillReferences(): void
    {
        $this->newLine();
        $this->info('Bill references (bill.reference_no)');

        if (! Schema::hasTable('bill')) {
            $this->warn('Table bill is not present.');

            return;
        }

        $rows = (int) DB::table('bill')->count();
        $blank = $this->countClassified('bill', 'reference_no', 'blank');
        $groups = $this->duplicateGroupCount('bill', 'reference_no');

        $this->line('Rows: '.$rows);
        $this->line('Blank reference numbers: '.$blank);
        $this->line('Duplicate reference groups: '.$groups['groups']);
        $this->line('Extra rows inside those groups: '.$groups['extras']);
    }

    private function auditMoneyColumns(): void
    {
        $this->newLine();
        $this->info('Bill money columns');

        if (! Schema::hasTable('bill')) {
            return;
        }

        $columns = [
            'previous_unpaid',
            'total',
            'discount',
            'penalty',
            'amount',
            'amount_after_due',
            'amount_paid',
            'partial_payment',
            'change',
            'advances',
        ];

        foreach ($columns as $column) {
            if (! Schema::hasColumn('bill', $column)) {
                continue;
            }

            $blank = $this->countClassified('bill', $column, 'blank');
            $invalid = $this->countClassified('bill', $column, 'invalid');
            $this->line($column.' blank: '.$blank.' invalid: '.$invalid);
        }

        if (Schema::hasColumn('bill', 'amount_decimal')) {
            $mismatch = 0;
            DB::table('bill')->orderBy('id')->select(array_merge(['id'], $columns, array_map(
                fn ($column) => $column.'_decimal',
                $columns
            )))->chunkById(500, function ($rows) use ($columns, &$mismatch) {
                foreach ($rows as $row) {
                    foreach ($columns as $column) {
                        $shadow = $column.'_decimal';
                        $parsed = DecimalColumnSync::parse($row->{$column} ?? null);
                        $stored = $row->{$shadow} ?? null;
                        if ($parsed === null && $stored === null) {
                            continue;
                        }
                        if ($parsed === null || $stored === null || abs((float) $parsed - (float) $stored) >= 0.01) {
                            $mismatch++;
                        }
                    }
                }
            });
            $this->line('String/decimal mismatches across money columns: '.$mismatch);
        }
    }

    private function auditReadingColumns(): void
    {
        $this->newLine();
        $this->info('Meter reading columns');

        if (! Schema::hasTable('readings')) {
            $this->warn('Table readings is not present.');

            return;
        }

        foreach (['previous_reading', 'present_reading', 'consumption'] as $column) {
            if (! Schema::hasColumn('readings', $column)) {
                continue;
            }
            $blank = $this->countClassified('readings', $column, 'blank');
            $invalid = $this->countClassified('readings', $column, 'invalid');
            $this->line($column.' blank: '.$blank.' invalid: '.$invalid);
        }

        $this->reportShadowMismatches('readings', [
            'previous_reading' => 'previous_reading_decimal',
            'present_reading' => 'present_reading_decimal',
            'consumption' => 'consumption_decimal',
        ]);
        $this->reportShadowMismatches('bill_breakdown', [
            'amount' => 'amount_decimal',
        ]);
        $this->reportShadowMismatches('bill_discount', [
            'amount' => 'amount_decimal',
        ]);
    }

    /**
     * @param  array<string, string>  $map
     */
    private function reportShadowMismatches(string $table, array $map): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $columns = array_map('strtolower', DecimalColumnSync::physicalColumns($table));
        $present = [];
        foreach ($map as $source => $destination) {
            if (in_array(strtolower($source), $columns, true) && in_array(strtolower($destination), $columns, true)) {
                $present[$source] = $destination;
            }
        }

        if ($present === []) {
            $this->line($table.' shadow columns are not present.');

            return;
        }

        $mismatch = 0;
        $filled = 0;
        DB::table($table)->orderBy('id')->select(array_merge(['id'], array_keys($present), array_values($present)))->chunkById(500, function ($rows) use ($present, &$mismatch, &$filled) {
            foreach ($rows as $row) {
                foreach ($present as $source => $destination) {
                    $parsed = DecimalColumnSync::parse($row->{$source} ?? null);
                    $stored = $row->{$destination} ?? null;
                    if ($parsed !== null && $stored !== null) {
                        $filled++;
                    }
                    if ($parsed === null && $stored === null) {
                        continue;
                    }
                    if ($parsed === null || $stored === null || abs((float) $parsed - (float) $stored) >= 0.01) {
                        $mismatch++;
                    }
                }
            }
        });

        $this->line($table.' shadow values filled: '.$filled.' mismatches: '.$mismatch);
    }

    /**
     * @return array{groups: int, extras: int}
     */
    private function duplicateGroupCount(string $table, string $column): array
    {
        $groups = 0;
        $extras = 0;

        $counts = [];
        DB::table($table)->orderBy('id')->select(['id', $column])->chunkById(1000, function ($rows) use ($column, &$counts) {
            foreach ($rows as $row) {
                $value = trim((string) ($row->{$column} ?? ''));
                if ($value === '') {
                    continue;
                }
                $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        });

        foreach ($counts as $count) {
            if ($count > 1) {
                $groups++;
                $extras += $count - 1;
            }
        }

        return ['groups' => $groups, 'extras' => $extras];
    }

    private function countClassified(string $table, string $column, string $expected): int
    {
        $found = 0;
        DB::table($table)->orderBy('id')->select(['id', $column])->chunkById(1000, function ($rows) use ($column, $expected, &$found) {
            foreach ($rows as $row) {
                if (DecimalColumnSync::classify($row->{$column} ?? null) === $expected) {
                    $found++;
                }
            }
        });

        return $found;
    }
}
