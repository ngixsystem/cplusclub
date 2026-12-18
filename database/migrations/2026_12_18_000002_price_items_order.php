<?php

use App\Domain\Sales\PriceCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Services in the order a club is built: packages → network → server → PCs → C+Club → video & power
 * → updates → repair → visits. Only category and order change; names and prices stay the owner's.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (PriceCatalog::items() as $i) {
            DB::table('price_items')->where('code', $i['code'])->update(['category' => $i['category'], 'sort' => $i['sort']]);
        }
    }

    public function down(): void {}
};
