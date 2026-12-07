<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Letter Templates (the user, 05-12-2026): a Word format is uploaded once and named; a process such as a PCN or a termination
// prints its letter with it, filled with the data of HRIS. The file is kept encrypted outside the web folder, as an attachment.
// Every printed letter is written in letter_prints, so a template that was used can no longer be deleted.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $s->create('letter_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('process', 50)->index();
            $t->string('file_name', 200);
            $t->unsignedInteger('size');
            $t->string('storage_key', 36)->unique();
            $t->string('content_hash', 64);
            $t->string('note', 500)->nullable();
            // the application account may not delete rows: a deleted template is marked Deleted and never read again
            $t->enum('status', ['Active', 'Inactive', 'Deleted'])->default('Active');
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
        });
        $s->create('letter_prints', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_id')->constrained('letter_templates');
            $t->foreignId('transaction_id')->nullable()->constrained('transactions');
            $t->unsignedBigInteger('employee_id')->nullable()->index();
            $t->dateTime('created_at', 3)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
        });
    }

    public function down(): void
    {
        $s = Schema::connection($this->connection);
        $s->dropIfExists('letter_prints');
        $s->dropIfExists('letter_templates');
    }
};
