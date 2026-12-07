<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Columns as approved on 02-12-2026 (docs/BACKEND-KOLOM-SISA.md of the HRIS frontend). Amounts are only stored encrypted.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $added = function (Blueprint $t) {
            $t->dateTime('created_at', 3);
            $t->foreignId('created_by')->nullable()->constrained('users');
        };
        $standard = function (Blueprint $t) use ($added) {
            $t->unsignedInteger('version')->default(1);
            $added($t);
            $t->dateTime('updated_at', 3)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users');
        };
        $legacy = function (Blueprint $t) {
            $t->string('legacy_table', 100)->nullable();
            $t->string('legacy_id', 100)->nullable();
            $t->unique(['legacy_table', 'legacy_id']);
        };

        $s->create('payroll_runs', function (Blueprint $t) use ($standard, $legacy) {
            $t->id();
            $t->enum('type', ['Salary', 'THR', 'Final Tax']);
            $t->string('code', 50)->default('');
            $t->char('period', 7)->index();
            $t->enum('status', ['Processed', 'Posted', 'Transferred', 'Paid'])->default('Processed');
            $t->date('cutoff_date')->nullable();
            $t->date('transfer_date')->nullable();
            $t->date('payment_date')->nullable();
            $t->longText('settings_encrypted')->nullable();
            $t->string('engine_version', 50);
            $t->boolean('is_historical')->default(false);
            $legacy($t);
            $standard($t);
            $t->unique(['type', 'code', 'period']);
        });

        $s->create('payroll_results', function (Blueprint $t) use ($standard, $legacy) {
            $t->id();
            $t->foreignId('run_id')->constrained('payroll_runs');
            $t->foreignId('employee_id')->index()->constrained('employees');
            $t->unsignedInteger('revision')->default(1);
            $t->enum('status', ['Processed', 'Posted', 'Replaced'])->default('Processed')->index();
            $t->string('company_code', 50)->nullable()->index();
            $t->string('physical_location_code', 50)->nullable();
            $t->string('payroll_location_code', 50)->nullable()->index();
            $t->string('department_code', 50)->nullable()->index();
            foreach (['job_title_code', 'job_level_code', 'employee_type_code', 'cost_center_code'] as $c) {
                $t->string($c, 50)->nullable();
            }
            $t->date('join_date')->nullable();
            $t->date('resign_date')->nullable();
            $t->string('tax_status_code', 50)->nullable();
            $t->string('tax_category', 10)->nullable();
            $t->foreignId('source_transaction_id')->nullable()->constrained('transactions');
            $t->longText('totals_encrypted');
            $t->dateTime('posted_at', 3)->nullable();
            $t->foreignId('posted_by')->nullable()->constrained('users');
            $legacy($t);
            $standard($t);
            $t->unique(['run_id', 'employee_id', 'revision']);
        });

        $s->create('payroll_result_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('result_id')->constrained('payroll_results');
            $t->unsignedSmallInteger('line_no');
            $t->string('item_code', 50)->index();
            $t->enum('kind', ['Income', 'Deduction', 'Employer', 'Tax', 'Information']);
            $t->text('amount_encrypted');
            $t->string('source_type', 50)->nullable();
            $t->string('source_id', 100)->nullable();
            $t->unique(['result_id', 'line_no']);
        });

        $s->create('payroll_payments', function (Blueprint $t) use ($standard) {
            $t->id();
            $t->foreignId('run_id')->constrained('payroll_runs');
            $t->foreignId('result_id')->constrained('payroll_results');
            $t->unsignedInteger('sequence')->default(1);
            $t->enum('method', ['Transfer', 'Cash', 'No account']);
            $t->string('bank_code', 50)->nullable();
            $t->string('account_holder', 255)->nullable();
            $t->text('account_encrypted')->nullable();
            $t->char('account_hash', 64)->nullable()->index();
            $t->string('account_last4', 4)->nullable();
            $t->text('amount_encrypted');
            $t->enum('status', ['Prepared', 'Paid', 'Canceled'])->default('Prepared')->index();
            $t->date('payment_date')->nullable();
            $standard($t);
            $t->unique(['result_id', 'sequence']);
        });

        $s->create('statutory_payments', function (Blueprint $t) use ($standard) {
            $t->id();
            $t->string('type', 50);
            $t->char('period', 7)->index();
            $t->string('registration_code', 50)->default('');
            $t->foreignId('employee_id')->nullable()->constrained('employees');
            $t->unsignedInteger('sequence')->default(1);
            $t->string('reference_number', 100)->nullable();
            $t->date('payment_date')->nullable();
            $t->longText('amounts_encrypted');
            $t->json('data')->nullable();
            $standard($t);
            // rows without an employee: StatutoryService locks them, because NULL is never equal to NULL in an index
            $t->unique(['type', 'period', 'registration_code', 'employee_id', 'sequence'], 'statutory_payments_key');
        });

        $s->create('leave_entries', function (Blueprint $t) use ($added, $legacy) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees');
            $t->string('leave_type_code', 50);
            $t->unsignedSmallInteger('entitlement_year');
            $t->enum('kind', ['Opening', 'Entitlement', 'Carry', 'Taken', 'Adjustment', 'Expired', 'Reversal']);
            $t->decimal('days', 6, 2);
            $t->date('date_from')->nullable();
            $t->date('date_to')->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignId('source_transaction_id')->nullable()->constrained('transactions');
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('leave_entries');
            $t->string('description', 500)->nullable();
            $legacy($t);
            $added($t);
            $t->index(['employee_id', 'leave_type_code', 'entitlement_year'], 'leave_entries_balance');
        });

        $s->create('attendance_logs', function (Blueprint $t) use ($added) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees');
            $t->dateTime('tapped_at');
            $t->string('source', 50);
            $t->string('location_code', 50)->nullable();
            $t->string('device_code', 50)->nullable();
            $added($t);
            $t->unique(['employee_id', 'tapped_at', 'source']);
        });

        $s->create('attendance_days', function (Blueprint $t) use ($standard) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees');
            $t->date('work_date')->index();
            $t->string('shift_code', 50)->nullable();
            $t->string('status_code', 50)->nullable();
            $t->dateTime('time_in')->nullable();
            $t->dateTime('time_out')->nullable();
            foreach (['late_minutes', 'early_minutes', 'work_minutes', 'overtime_minutes'] as $c) {
                $t->integer($c)->nullable();
            }
            $t->foreignId('source_transaction_id')->nullable()->constrained('transactions');
            $t->boolean('is_locked')->default(false);
            $t->json('data')->nullable();
            $standard($t);
            $t->unique(['employee_id', 'work_date']);
        });

        $s->create('attachments', function (Blueprint $t) use ($standard) {
            $t->id();
            $t->string('owner_type', 50);
            $t->unsignedBigInteger('owner_id');
            $t->foreignId('employee_id')->nullable()->constrained('employees');
            $t->string('category', 50)->nullable();
            $t->text('file_name_encrypted');
            $t->string('mime_type', 100);
            $t->unsignedInteger('size');
            $t->char('storage_key', 36)->unique();
            $t->char('content_hash', 64);
            $t->boolean('is_active')->default(true);
            $standard($t);
            $t->index(['owner_type', 'owner_id']);
        });

        $s->create('module_records', function (Blueprint $t) use ($standard, $legacy) {
            $t->id();
            $t->string('collection', 100);
            $t->string('record_key', 191);
            $t->foreignId('parent_id')->nullable()->constrained('module_records');
            $t->foreignId('employee_id')->nullable()->index()->constrained('employees');
            $t->string('company_code', 50)->nullable()->index();
            $t->string('location_code', 50)->nullable();
            $t->string('department_code', 50)->nullable()->index();
            $t->string('job_level_code', 50)->nullable();
            $t->date('record_date')->nullable()->index();
            $t->string('status', 50)->index();
            $t->json('data');
            $t->longText('private_encrypted')->nullable();
            $legacy($t);
            $standard($t);
            $t->unique(['collection', 'record_key']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('HRIS tables are not removed by a rollback. Restore a backup instead.');
    }
};
