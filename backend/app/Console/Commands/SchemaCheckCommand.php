<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaCheckCommand extends Command
{
    protected $signature = 'medsi:schema-check {--schema= : Path to the baseline SQL file}';

    protected $description = 'Read-only comparison of business tables, columns, unique keys and FK deletion rules with baseline v1.1';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->error('Run against MySQL/InnoDB.');

            return self::FAILURE;
        }
        $path = $this->option('schema') ?: base_path('../docs/medsi_schema_v1.sql');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Baseline SQL is unavailable. Supply --schema=/path/to/medsi_schema_v1.sql.');

            return self::FAILURE;
        }
        $source = file_get_contents($path);
        preg_match_all('/CREATE TABLE \x60(\w+)\x60 \((.*?)\) ENGINE/s', $source, $tables, PREG_SET_ORDER);
        $errors = [];
        foreach ($tables as $table) {
            $name = $table[1];
            if (! Schema::hasTable($name)) {
                $errors[] = 'Missing table: '.$name;

                continue;
            }
            preg_match_all('/^  \x60(\w+)\x60 /m', $table[2], $columns);
            $actual = Schema::getColumnListing($name);
            foreach (array_diff($columns[1], $actual) as $column) {
                $errors[] = 'Missing column: '.$name.'.'.$column;
            }
            foreach (array_diff($actual, $columns[1]) as $column) {
                $errors[] = 'Unexpected column: '.$name.'.'.$column;
            }
            $indexes = Schema::getIndexes($name);
            preg_match_all('/UNIQUE KEY \x60[^\x60]+\x60 \(([^)]+)\)/', $table[2], $uniques);
            foreach ($uniques[1] as $unique) {
                preg_match_all('/\x60(\w+)\x60/', $unique, $parts);
                if (! collect($indexes)->contains(fn ($index) => $index['unique'] && $index['columns'] === $parts[1])) {
                    $errors[] = 'Missing unique: '.$name.'('.implode(',', $parts[1]).')';
                }
            }
            foreach (Schema::getForeignKeys($name) as $fk) {
                if (! ($name === 'exam_types' && $fk['columns'] === ['hospital_id'] && strtolower($fk['on_delete']) === 'cascade') && ! in_array(strtolower($fk['on_delete']), ['restrict', 'no action'], true)) {
                    $errors[] = 'Non-RESTRICT FK: '.$name.'.'.$fk['name'];
                }
            }
            $engine = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$name]);
            if (strtolower($engine?->engine ?? '') !== 'innodb') {
                $errors[] = 'Not InnoDB: '.$name;
            }
            $this->line($name.': '.count($actual).' columns');
        }
        foreach (['payments' => ['exam_fee', 'discount_amount', 'service_fee', 'total_amount', 'received_amount', 'refunded_amount'],
            'refunds' => ['amount', 'exam_fee_refunded', 'service_fee_refunded']] as $name => $columns) {
            foreach (Schema::getColumns($name) as $column) {
                if (in_array($column['name'], $columns, true) && strtolower($column['type']) !== 'decimal(12,0)') {
                    $errors[] = 'Money type differs: '.$name.'.'.$column['name'];
                }
            }
        }
        if (Schema::getColumnType('tickets', 'qr_token', true) !== 'varchar(512)') {
            $errors[] = 'qr_token must be varchar(512)';
        }
        if (count($tables) !== 14) {
            $errors[] = 'Expected 14 baseline tables';
        }
        foreach ($errors as $error) {
            $this->error($error);
        }
        $this->info(count($tables).' tables checked; '.count($errors).' differences. CHECK definitions require the MySQL migration constraints and booking-type service validation.');

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
