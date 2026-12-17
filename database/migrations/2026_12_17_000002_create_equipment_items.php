<?php

use App\Domain\Sales\Equipment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // Server and network hardware the sales calculator puts into builds; prices are the supplier's.
        Schema::create('equipment_items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('kind', 30)->index();
            $t->string('brand', 60);
            $t->string('model', 120);
            $t->string('specs', 300)->nullable();
            $t->decimal('price_usd', 10, 2)->nullable();
            $t->boolean('active')->default(true);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        $now = now();
        foreach (Equipment::catalog() as $i) DB::table('equipment_items')->insert($i + ['created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_items');
    }
};
