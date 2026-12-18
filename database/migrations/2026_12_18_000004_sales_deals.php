<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An accepted quote becomes a deal: the seller's commission is fixed, the club and its rollout ticket
 * are created in C+Club, and a contract and an invoice are issued with the client's requisites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $t) {
            $t->timestampTz('accepted_at')->nullable();
            $t->json('commission')->nullable();               // {works, equipment, monthly, pct:{…}, total}
            $t->timestampTz('commission_paid_at')->nullable();
            $t->foreignId('club_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $t->json('client_req')->nullable();               // legal name, INN, address, bank, MFO, account, director
            $t->string('contract_no', 32)->nullable();
            $t->index(['user_id', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('club_id');
            $t->dropConstrainedForeignId('ticket_id');
            $t->dropIndex(['user_id', 'accepted_at']);
            $t->dropColumn(['accepted_at', 'commission', 'commission_paid_at', 'client_req', 'contract_no']);
        });
    }
};
