<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What HRIS took from the ESS of the other team (the user, 04-12-2026): a request approved in ESS becomes an HRIS transaction,
// once; a request canceled later in ESS is unposted and canceled in HRIS. One row per part of a request.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        Schema::connection($this->connection)->create('ess_links', function (Blueprint $t) {
            $t->id();
            $t->string('source', 40);
            $t->unsignedBigInteger('source_id');
            $t->unsignedSmallInteger('part');
            $t->foreignId('transaction_id')->nullable()->constrained('transactions');
            $t->string('state', 20);
            $t->string('message', 1000)->nullable();
            $t->dateTime('created_at', 3);
            $t->dateTime('updated_at', 3)->nullable();
            $t->unique(['source', 'source_id', 'part']);
            $t->index(['source', 'state']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('ess_links');
    }
};
