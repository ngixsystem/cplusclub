<?php

use App\Domain\Sales\PriceCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hide services that other lines already cover: an unmanaged switch and a generic router (clubs get
 * managed Pixietech and MikroTik), a single game (the top-20 pack), parts selection (free with our parts).
 * Kept in the table for old quotes; the owner can show them again on the price page.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('price_items')->whereIn('code', PriceCatalog::HIDDEN)->update(['active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('price_items')->whereIn('code', PriceCatalog::HIDDEN)->update(['active' => true, 'updated_at' => now()]);
    }
};
