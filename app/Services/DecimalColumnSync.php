<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies validated numeric strings into shadow DECIMAL columns.
 * The original string columns remain the values reports and billing read.
 */
class DecimalColumnSync
{
    /** @var array<string, array<string, bool>> */
    private static array $columnCache = [];

    public static function flushCache(): void
    {
        self::$columnCache = [];
    }

    /**
     * @return 'blank'|'invalid'|'numeric'
     */
    public static function classify(mixed $value): string
    {
        if ($value === null) {
            return 'blank';
        }

        $clean = self::normalize($value);
        if ($clean === '') {
            return 'blank';
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $clean) === 1 ? 'numeric' : 'invalid';
    }

    /**
     * @return non-empty-string|null Two-decimal numeric string, or null when the source is blank or invalid.
     */
    public static function parse(mixed $value): ?string
    {
        if (self::classify($value) !== 'numeric') {
            return null;
        }

        return number_format((float) self::normalize($value), 2, '.', '');
    }

    public static function apply(Model $model): void
    {
        if (! method_exists($model, 'decimalColumnMap')) {
            return;
        }

        $table = $model->getTable();
        foreach ($model->decimalColumnMap() as $source => $destination) {
            if (! self::columnExists($table, $destination)) {
                continue;
            }

            $sourceDirty = $model->isDirty($source) || ! $model->exists;
            $destinationMissing = $model->getAttribute($destination) === null;
            if (! $sourceDirty && ! $destinationMissing) {
                continue;
            }

            $model->setAttribute($destination, self::parse($model->getAttribute($source)));
        }
    }

    public static function columnExists(string $table, string $column): bool
    {
        if (! array_key_exists($table, self::$columnCache)) {
            self::$columnCache[$table] = [];
        }

        if (! array_key_exists($column, self::$columnCache[$table])) {
            try {
                self::$columnCache[$table][$column] = in_array(
                    strtolower($column),
                    array_map('strtolower', self::physicalColumns($table)),
                    true
                );
            } catch (\Throwable $e) {
                self::$columnCache[$table][$column] = false;
            }
        }

        return self::$columnCache[$table][$column];
    }

    /**
     * Column names from SHOW COLUMNS / PRAGMA, not information_schema.
     * information_schema can still describe the table as it was before an ALTER in the same request.
     *
     * @return list<string>
     */
    public static function physicalColumns(string $table): array
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return [];
        }

        $driver = DB::connection()->getDriverName();
        if ($driver === 'mysql') {
            $rows = DB::select('SHOW COLUMNS FROM `'.$table.'`');

            return array_map(static fn ($row) => (string) $row->Field, $rows);
        }

        if ($driver === 'sqlite') {
            $rows = DB::select('PRAGMA table_info('.$table.')');

            return array_map(static fn ($row) => (string) $row->name, $rows);
        }

        return Schema::getColumnListing($table);
    }

    /**
     * Copy parsed numeric strings into shadow columns. Blank and invalid sources are left null.
     *
     * @param  array<string, string>  $map
     */
    public static function backfillTable(string $table, array $map): int
    {
        $columns = array_map('strtolower', self::physicalColumns($table));
        $present = [];
        foreach ($map as $source => $destination) {
            if (in_array(strtolower($source), $columns, true) && in_array(strtolower($destination), $columns, true)) {
                $present[$source] = $destination;
            }
        }

        if ($present === []) {
            return 0;
        }

        $updated = 0;
        DB::table($table)->orderBy('id')->select(array_merge(['id'], array_keys($present)))->chunkById(500, function ($rows) use ($table, $present, &$updated) {
            foreach ($rows as $row) {
                $updates = [];
                foreach ($present as $source => $destination) {
                    $parsed = self::parse($row->{$source} ?? null);
                    if ($parsed !== null) {
                        $updates[$destination] = $parsed;
                    }
                }

                if ($updates !== []) {
                    DB::table($table)->where('id', $row->id)->update($updates);
                    $updated++;
                }
            }
        });

        return $updated;
    }

    private static function normalize(mixed $value): string
    {
        $clean = str_replace([',', '₱', 'PHP', 'php', ' '], '', trim((string) $value));

        return $clean;
    }
}
