<?php

use App\Domain\Sales\PriceCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // Sales staff log in with their own role and see only the calculator and their quotes.
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner','lead','specialist','representative','sales'))");

        Schema::create('price_items', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('category', 30)->index();
            $t->string('name', 200);
            $t->string('unit', 40);
            $t->decimal('price_usd', 10, 2)->nullable();
            $t->unsignedBigInteger('price_uzs')->nullable();      // items priced in UZS (repair)
            $t->boolean('from_price')->default(false);             // «от $60»
            $t->json('volume')->nullable();                         // [{min, pct}] or [{min, uzs}]
            $t->boolean('discountable')->default(true);            // subscribers get the tariff discount
            $t->boolean('free_with_tariff')->default(false);       // included in the monthly fee
            $t->boolean('per_pc')->default(false);                 // quantity is usually the number of PCs
            $t->string('note', 300)->nullable();
            $t->boolean('active')->default(true);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('sales_tariffs', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 80);
            $t->decimal('base_usd', 10, 2);
            $t->decimal('per_pc_usd', 10, 2);
            $t->json('features');
            $t->boolean('active')->default(true);
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('sales_settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->json('value');
        });
        Schema::create('price_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject', 60);
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->date('date')->primary();
            $t->decimal('usd', 12, 2);
            $t->string('source', 20)->default('cbu');
            $t->timestamp('fetched_at')->useCurrent();
        });
        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('client_name', 160);
            $t->string('contact_name', 120)->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('city', 20)->default('tashkent');
            $t->unsignedInteger('pcs')->default(0);
            $t->string('tariff_code', 30)->nullable();
            $t->decimal('discount_pct', 5, 2)->default(0);
            $t->string('discount_scope', 10)->default('once');   // once · all
            $t->string('comment', 1000)->nullable();
            $t->json('input');                                     // what the seller picked
            $t->json('result');                                    // priced snapshot: lines, totals, rate
            $t->decimal('rate', 12, 2);
            $t->decimal('monthly_usd', 12, 2)->default(0);
            $t->decimal('once_usd', 12, 2)->default(0);
            $t->date('valid_until');
            $t->string('status', 12)->default('sent');            // sent · viewed · accepted · questions · lost
            $t->string('public_token', 48)->unique();
            $t->timestamp('viewed_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->string('client_answer', 1000)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        $now = now();
        foreach (PriceCatalog::items() as $i) {
            DB::table('price_items')->insert(['volume' => $i['volume'] ? json_encode($i['volume']) : null] + $i + ['created_at' => $now, 'updated_at' => $now]);
        }
        foreach (PriceCatalog::tariffs() as $t) {
            DB::table('sales_tariffs')->insert(['features' => json_encode($t['features'], JSON_UNESCAPED_UNICODE)] + $t + ['created_at' => $now, 'updated_at' => $now]);
        }
        foreach (PriceCatalog::settings() as $k => $v) {
            DB::table('sales_settings')->insert(['key' => $k, 'value' => json_encode($v, JSON_UNESCAPED_UNICODE)]);
        }
        DB::table('exchange_rates')->insert(['date' => $now->toDateString(), 'usd' => 12100, 'source' => 'manual']);
    }

    public function down(): void
    {
        foreach (['quotes', 'exchange_rates', 'price_changes', 'sales_settings', 'sales_tariffs', 'price_items'] as $t) Schema::dropIfExists($t);
        DB::table('users')->where('role', 'sales')->update(['role' => 'representative', 'active' => false]);
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('owner','lead','specialist','representative'))");
    }
};
