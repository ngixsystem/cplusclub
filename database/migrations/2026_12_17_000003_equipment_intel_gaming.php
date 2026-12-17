<?php

use App\Domain\Sales\Equipment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Server builds move from MSI D3051 / AMD EPYC to gaming parts: MSI Z890, Intel Core Ultra, DDR5. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('equipment_items')->whereIn('code', ['mb_d3051_1g', 'mb_d3051_10g', 'cpu_epyc_4345p', 'cpu_epyc_4465p', 'cpu_ryzen_9700x', 'cpu_ryzen_9900x', 'cool_am5', 'psu_750'])->delete();
        // ECC server memory becomes gaming DDR5 — a different product, so the old price no longer applies.
        DB::table('equipment_items')->whereIn('code', ['ram_32', 'ram_48'])->update(['price_usd' => null]);
        $now = now();
        foreach (Equipment::catalog() as $i) {
            $exists = DB::table('equipment_items')->where('code', $i['code'])->exists();
            $exists
                ? DB::table('equipment_items')->where('code', $i['code'])->update(['kind' => $i['kind'], 'brand' => $i['brand'], 'model' => $i['model'], 'specs' => $i['specs'], 'sort' => $i['sort'], 'updated_at' => $now])
                : DB::table('equipment_items')->insert($i + ['active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void {}
};
