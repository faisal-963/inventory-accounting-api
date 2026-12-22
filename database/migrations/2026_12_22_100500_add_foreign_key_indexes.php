<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Totals per supplier, batches per movement and lines per entry are looked up by these columns.
 * MySQL indexes every foreign key by itself; SQLite does not, and there each of these lists would read the whole table.
 */
return new class extends Migration
{
    private const INDEXES = [
        'stock_movements' => ['supplier_id'],
        'batch_allocations' => ['stock_movement_id', 'stock_batch_id'],
        'stock_batches' => ['stock_movement_id'],
        'journal_lines' => ['journal_entry_id'],
        'products' => ['category_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => array_map(fn (string $column) => $table->index($column), $columns));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            Schema::table($name, fn (Blueprint $table) => array_map(fn (string $column) => $table->dropIndex([$column]), $columns));
        }
    }
};
