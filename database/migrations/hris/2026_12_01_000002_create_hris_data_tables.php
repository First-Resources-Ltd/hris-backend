<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Columns as approved on 01-12-2026 (docs/BACKEND-TAHAP2-KOLOM.md of the HRIS frontend). Times are UTC, money is DECIMAL.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $standard = function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->dateTime('updated_at', 3)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users');
        };
        $legacy = function (Blueprint $t) {
            $t->string('legacy_table', 100)->nullable();
            $t->string('legacy_id', 100)->nullable();
            $t->unique(['legacy_table', 'legacy_id']);
        };
        $secret = function (Blueprint $t, string $name) {
            $t->text($name.'_encrypted')->nullable();
            $t->char($name.'_hash', 64)->nullable()->index();
            $t->string($name.'_last4', 4)->nullable();
        };

        $s->create('master_records', function (Blueprint $t) use ($standard, $legacy) {
            $t->id();
            $t->string('collection', 100);
            $t->string('record_key', 191);
            $t->string('name', 255)->nullable()->index();
            $t->string('parent_key', 191)->nullable()->index();
            $t->date('effective_from')->nullable()->index();
            $t->date('effective_to')->nullable()->index();
            $t->enum('status', ['Active', 'Inactive'])->default('Active')->index();
            $t->json('data');
            $legacy($t);
            $standard($t);
            $t->unique(['collection', 'record_key']);
        });

        $s->create('number_sequences', function (Blueprint $t) {
            $t->string('sequence_key', 100);
            $t->string('reset_key', 20);
            $t->unsignedBigInteger('last_number')->default(0);
            $t->dateTime('updated_at', 3);
            $t->primary(['sequence_key', 'reset_key']);
        });

        $s->create('employees', function (Blueprint $t) use ($standard, $legacy, $secret) {
            $t->id();
            $t->string('employee_no', 30)->unique();
            $t->string('previous_employee_no', 30)->nullable()->index();
            $t->string('full_name', 255)->index();
            $t->enum('employment_status', ['Active', 'Inactive'])->index();
            $t->string('company_code', 20)->index();
            $t->string('department_code', 30)->index();
            $t->string('job_title_code', 30)->index();
            $t->string('job_level_code', 30)->index();
            $t->string('employee_type_code', 20)->index();
            $t->string('grade_code', 20)->nullable();
            $t->string('physical_location_code', 20)->index();
            $t->string('payroll_location_code', 20)->index();
            $t->string('cost_center_code', 50)->nullable();
            $t->string('homebase_code', 50)->nullable();
            $t->string('point_of_hire_code', 50)->nullable();
            $t->foreignId('manager_employee_id')->nullable()->constrained('employees');
            $t->date('join_date')->index();
            $t->date('start_date')->nullable();
            $t->date('contract_start')->nullable();
            $t->date('contract_end')->nullable();
            $t->date('resign_date')->nullable()->index();
            $t->string('termination_code', 20)->nullable();
            $t->enum('gender', ['Male', 'Female'])->nullable();
            $t->date('birth_date')->nullable();
            $t->string('birth_place', 255)->nullable();
            foreach (['marital_status_code', 'religion_code', 'ethnicity_code', 'nationality_code'] as $c) {
                $t->string($c, 20)->nullable();
            }
            $t->string('blood_type', 5)->nullable();
            $t->boolean('is_foreign_worker')->default(false);
            $t->string('work_email', 255)->nullable();
            $t->string('personal_email', 255)->nullable();
            $t->string('phone_1', 30)->nullable();
            $t->string('phone_2', 30)->nullable();
            $t->string('home_phone', 30)->nullable();
            $t->text('id_card_address')->nullable();
            $t->text('domicile_address')->nullable();
            $t->string('postal_code', 10)->nullable();
            $secret($t, 'tax_number');
            $t->decimal('base_salary', 18, 2)->nullable();
            $t->json('data')->nullable();
            $legacy($t);
            $standard($t);
        });

        $s->create('employee_details', function (Blueprint $t) use ($standard, $legacy, $secret) {
            $t->id();
            $t->foreignId('employee_id')->index()->constrained('employees');
            $t->string('section', 50)->index();
            $t->unsignedSmallInteger('sequence');
            $t->string('name', 255)->nullable();
            $t->string('type_code', 50)->nullable();
            $t->date('date_from')->nullable();
            $t->date('date_to')->nullable();
            $secret($t, 'number');
            $t->boolean('is_active')->default(true);
            $t->json('data')->nullable();
            $legacy($t);
            $standard($t);
            $t->unique(['employee_id', 'section', 'sequence']);
        });

        $s->create('transactions', function (Blueprint $t) use ($standard, $legacy) {
            $t->id();
            $t->string('type', 100)->index();
            $t->string('number', 100)->nullable();
            $t->foreignId('employee_id')->nullable()->index()->constrained('employees');
            $t->string('subject_name', 255)->nullable();
            foreach (['company_code', 'location_code', 'department_code', 'job_level_code'] as $c) {
                $t->string($c, 30)->nullable()->index();
            }
            $t->date('transaction_date')->index();
            $t->date('effective_date')->nullable()->index();
            $t->date('effective_to')->nullable();
            $t->char('period', 7)->nullable()->index();
            $t->string('reason_code', 50)->nullable();
            $t->text('description')->nullable();
            $t->enum('status', ['Open', 'Approved', 'Posted', 'Canceled'])->default('Open')->index();
            foreach (['approved', 'posted', 'canceled'] as $c) {
                $t->dateTime($c.'_at', 3)->nullable();
                $t->foreignId($c.'_by')->nullable()->constrained('users');
            }
            $t->text('cancel_reason')->nullable();
            $t->boolean('is_historical')->default(false);
            $t->json('data');
            $t->json('snapshot')->nullable();
            $t->json('undo_data')->nullable();
            $t->char('request_id', 36)->nullable()->unique();
            $legacy($t);
            $standard($t);
            $t->unique(['type', 'number']);
        });

        $s->create('transaction_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transaction_id')->constrained('transactions');
            $t->unsignedSmallInteger('line_no');
            $t->string('item_code', 50)->nullable()->index();
            $t->decimal('previous_amount', 18, 2)->nullable();
            $t->decimal('amount', 18, 2)->nullable();
            $t->decimal('rate', 9, 6)->nullable();
            $t->decimal('quantity', 18, 6)->nullable();
            $t->date('effective_from')->nullable();
            $t->date('effective_to')->nullable();
            $t->string('description', 500)->nullable();
            $t->json('data')->nullable();
            $t->unique(['transaction_id', 'line_no']);
        });

        $s->create('employee_assignments', function (Blueprint $t) use ($standard, $legacy, $secret) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees');
            $t->enum('type', ['PTKP', 'KPP', 'PPH_TEMPLATE', 'SALARY_TEMPLATE', 'BPJS_HEALTH', 'BPJS_EMPLOYMENT', 'LOCATION']);
            $t->string('code', 50)->nullable();
            $t->string('registration_code', 50)->nullable();
            $secret($t, 'member_no');
            $t->boolean('is_member')->nullable();
            $t->string('reason_code', 50)->nullable();
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->foreignId('source_transaction_id')->nullable()->constrained('transactions');
            $t->boolean('is_active')->default(true);
            $t->json('data')->nullable();
            $legacy($t);
            $standard($t);
            $t->index(['employee_id', 'type', 'effective_from']);
        });

        $s->create('employee_bank_accounts', function (Blueprint $t) use ($standard, $legacy, $secret) {
            $t->id();
            $t->foreignId('employee_id')->index()->constrained('employees');
            $t->string('bank_code', 50)->nullable()->index();
            $secret($t, 'account');
            $t->string('account_holder', 255)->nullable();
            $t->enum('account_type', ['TAB', 'CASH']);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('source_transaction_id')->nullable()->constrained('transactions');
            $legacy($t);
            $standard($t);
        });

        $s->create('employee_loans', function (Blueprint $t) use ($standard) {
            $t->id();
            $t->foreignId('transaction_id')->unique()->constrained('transactions');
            $t->foreignId('employee_id')->index()->constrained('employees');
            $t->string('loan_type_code', 50)->index();
            $t->date('handover_date')->nullable();
            $t->char('first_installment_period', 7)->index();
            $t->decimal('principal_amount', 18, 2);
            $t->unsignedSmallInteger('original_tenor');
            $t->unsignedSmallInteger('tenor');
            $t->decimal('installment_amount', 18, 2);
            $t->date('eliminated_at')->nullable();
            $t->decimal('eliminated_amount', 18, 2)->nullable();
            $t->string('elimination_type', 50)->nullable();
            $t->text('elimination_reason')->nullable();
            $standard($t);
        });

        $s->create('employee_loan_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_id')->index()->constrained('employee_loans');
            $t->enum('type', ['Installment', 'Payment', 'Elimination', 'Adjustment', 'Reversal']);
            $t->char('period', 7)->nullable()->index();
            $t->date('change_date');
            $t->decimal('amount', 18, 2);
            $t->string('source_type', 50)->nullable();
            $t->string('source_id', 100)->nullable();
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('employee_loan_changes');
            $t->string('description', 500)->nullable();
            $t->dateTime('created_at', 3);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->unique(['loan_id', 'type', 'source_type', 'source_id'], 'loan_change_source');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('HRIS tables are not removed by a rollback. Restore a backup instead.');
    }
};
