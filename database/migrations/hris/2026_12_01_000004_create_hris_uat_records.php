<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Approved on 1 December 2026 (docs/BACKEND-UAT-3200-KOLOM.md of the frontend): only for the temporary UAT mode. */
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        Schema::connection($this->connection)->create('uat_records', function (Blueprint $t) {
            $t->id();
            $t->string('collection', 120);
            $t->string('part', 40)->default('');
            $t->longText('payload_encrypted');
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 6);
            $t->dateTime('updated_at', 6)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->unique(['collection', 'part']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('HRIS tables are not removed by a rollback. Restore a backup instead.');
    }
};
