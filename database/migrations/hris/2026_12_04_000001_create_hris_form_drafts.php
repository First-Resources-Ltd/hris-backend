<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Save as Draft of a form (the user, 04-12-2026): kept on the server, not in one browser, so the drafts stay when the
// program is handed over, and anyone with the same access can go on with it. The form values are encrypted (salary amounts).
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        Schema::connection($this->connection)->create('form_drafts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->string('route', 80);
            $t->string('employee_no', 30)->nullable();
            $t->longText('data_encrypted');
            $t->dateTime('created_at', 3)->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->index('route');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('form_drafts');
    }
};
