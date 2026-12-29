<?php

use Database\Seeders\CatalogDemoPhotos;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        CatalogDemoPhotos::attachMissing();
    }

    public function down(): void
    {
        CatalogDemoPhotos::removeDemoPhotos();
    }
};
