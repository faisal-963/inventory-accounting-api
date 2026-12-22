<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('unit')->constrained()->nullOnDelete();
            $table->unsignedInteger('reorder_level')->default(0)->after('category_id'); // 0 = no low-stock alert
            $table->boolean('is_active')->default(true)->after('reorder_level');
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('address')->nullable()->after('name');
            $table->boolean('is_active')->default(true)->after('address');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('to_warehouse_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn(['address', 'is_active']));
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn(['reorder_level', 'is_active']);
        });
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('categories');
    }
};
