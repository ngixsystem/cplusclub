<?php

use App\Domain\Sales\Equipment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Builds follow CCBoot's server requirements: separate image, writeback NVMe and save-data disks, MEG board for 100–200. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (Equipment::catalog() as $i) {
            DB::table('equipment_items')->where('code', $i['code'])->exists()
                ? DB::table('equipment_items')->where('code', $i['code'])->update(['kind' => $i['kind'], 'brand' => $i['brand'], 'model' => $i['model'], 'specs' => $i['specs'], 'sort' => $i['sort'], 'updated_at' => $now])
                : DB::table('equipment_items')->insert($i + ['active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void {}
};
