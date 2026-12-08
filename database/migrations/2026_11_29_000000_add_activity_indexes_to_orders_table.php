<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan indeks komposit pada tabel orders untuk kebutuhan query periode,
 * isolasi warga (PBI-20), dan agregasi monitoring admin (PBI-21).
 *
 * Migrasi stub 2026_11_17 dilewati karena tabel orders sudah dibuat lebih dulu
 * oleh migrasi PBI-13 (2026_11_15), sehingga indeks ini dipasang idempoten di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasIndex('orders', ['status', 'paid_at'])) {
                $table->index(['status', 'paid_at'], 'orders_status_paid_at_index');
            }

            if (! Schema::hasIndex('orders', ['buyer_id', 'status', 'paid_at'])) {
                $table->index(['buyer_id', 'status', 'paid_at'], 'orders_buyer_status_paid_at_index');
            }

            if (! Schema::hasIndex('orders', ['seller_id', 'status', 'paid_at'])) {
                $table->index(['seller_id', 'status', 'paid_at'], 'orders_seller_status_paid_at_index');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasIndex('orders', 'orders_status_paid_at_index')) {
                $table->dropIndex('orders_status_paid_at_index');
            }

            if (Schema::hasIndex('orders', 'orders_buyer_status_paid_at_index')) {
                $table->dropIndex('orders_buyer_status_paid_at_index');
            }

            if (Schema::hasIndex('orders', 'orders_seller_status_paid_at_index')) {
                $table->dropIndex('orders_seller_status_paid_at_index');
            }
        });
    }
};
