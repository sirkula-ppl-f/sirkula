<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            // Nullable: hanya wajib untuk UPCYCLE (FR-010).
            $table->foreignId('storefront_id')->nullable()->constrained('storefronts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropForeign(['storefront_id']);
            $table->dropColumn('storefront_id');
        });
    }
};
