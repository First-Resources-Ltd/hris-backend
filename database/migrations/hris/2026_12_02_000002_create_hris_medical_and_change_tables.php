<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Approved by the user on 02-12-2026 ("buat tabelnya"). Amounts and changed personal data are only stored encrypted.
// Generated balances and posted changes are history: they are replaced or reversed, never deleted.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $made = function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->dateTime('updated_at', 3)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users');
        };

        // one run of Medical Generate
        $s->create('medical_generations', function (Blueprint $t) use ($made) {
            $t->id();
            $t->unsignedSmallInteger('year')->index();
            $t->string('reference', 100)->nullable();
            $t->enum('status', ['Posted', 'Unposted'])->default('Posted');
            $t->unsignedInteger('created_count')->default(0);
            $t->unsignedInteger('replaced_count')->default(0);
            $t->unsignedInteger('no_template_count')->default(0);
            $t->dateTime('unposted_at', 3)->nullable();
            $t->foreignId('unposted_by')->nullable()->constrained('users');
            $made($t);
        });

        // the limit of one medical type of an employee in a year
        $s->create('medical_balances', function (Blueprint $t) use ($made) {
            $t->id();
            $t->foreignId('generation_id')->constrained('medical_generations');
            $t->foreignId('employee_id')->constrained('employees');
            $t->unsignedSmallInteger('year');
            $t->string('template_code', 50);
            $t->string('medical_type_code', 50);
            $t->enum('status', ['Active', 'Replaced', 'Unposted'])->default('Active');
            $t->text('limit_encrypted');
            $made($t);
            $t->index(['employee_id', 'year', 'status']);
        });

        $s->create('personal_data_changes', function (Blueprint $t) use ($made) {
            $t->id();
            $t->string('number', 50)->unique();
            $t->foreignId('employee_id')->constrained('employees');
            $t->enum('status', ['Open', 'Approved', 'Posted', 'Canceled'])->default('Open');
            $t->date('request_date');
            $t->date('effective_date');
            $t->text('reason');
            $t->string('document', 255)->nullable();
            $t->longText('changes_encrypted');
            $t->dateTime('approved_at', 3)->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->dateTime('posted_at', 3)->nullable();
            $t->foreignId('posted_by')->nullable()->constrained('users');
            $t->dateTime('canceled_at', 3)->nullable();
            $t->foreignId('canceled_by')->nullable()->constrained('users');
            $made($t);
            $t->index(['employee_id', 'status']);
        });
        // the rights of the application account are given by hris:migrate
    }

    public function down(): void
    {
        $s = Schema::connection($this->connection);
        foreach (['personal_data_changes', 'medical_balances', 'medical_generations'] as $table) {
            $s->dropIfExists($table);
        }
    }
};
