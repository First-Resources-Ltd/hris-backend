<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Labor Costing (the user, 04-12-2026): the payroll cost of a month by cost center and the payroll journal.
// GL accounts, cost centers, the GL account of each salary item (one default, or one per employee type), and the split of
// an employee over cost centers in percent from a date. Rows are never deleted: they become Inactive or Canceled.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $standard = function (Blueprint $t) {
            $t->id();
            $t->enum('status', ['Active', 'Inactive'])->default('Active')->index();
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
        };
        $s->create('gl_accounts', function (Blueprint $t) use ($standard) {
            $standard($t);
            $t->string('code', 50)->unique();
            $t->string('name', 255);
            $t->enum('type', ['Expense', 'Liability', 'Receivable', 'Bank', 'Other']);
        });
        $s->create('cost_centers', function (Blueprint $t) use ($standard) {
            $standard($t);
            $t->string('code', 50)->unique();
            $t->string('name', 255);
            $t->string('company_code', 50)->nullable();
        });
        // item_code NET is the net pay; employee_type_code '' is the default of every employee type
        $s->create('gl_mappings', function (Blueprint $t) use ($standard) {
            $standard($t);
            $t->string('item_code', 50);
            $t->string('employee_type_code', 50)->default('');
            $t->string('debit_account', 50)->nullable();
            $t->string('credit_account', 50)->nullable();
            $t->boolean('in_journal')->default(true);
            $t->unique(['item_code', 'employee_type_code']);
        });
        // lines: [{cost_center, percent}], 100 % together
        $s->create('cost_allocations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->index();
            $t->date('effective_from');
            $t->json('lines');
            $t->enum('status', ['Active', 'Canceled'])->default('Active')->index();
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->index(['employee_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        foreach (['cost_allocations', 'gl_mappings', 'cost_centers', 'gl_accounts'] as $t) {
            Schema::connection($this->connection)->dropIfExists($t);
        }
    }
};
