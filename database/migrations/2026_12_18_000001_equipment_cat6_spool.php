<?php

use App\Domain\Sales\Equipment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Cat6 cable spool (305 m) for sale at $130, and catalogue order refreshed. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (Equipment::catalog() as $i) {
            DB::table('equipment_items')->where('code', $i['code'])->exists()
                ? DB::table('equipment_items')->where('code', $i['code'])->update(['sort' => $i['sort'], 'updated_at' => $now])
                : DB::table('equipment_items')->insert($i + ['active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('equipment_items')->where('code', 'cable_cat6_305')->whereNull('price_usd')->update(['price_usd' => 130]);
    }

    public function down(): void {}
};
