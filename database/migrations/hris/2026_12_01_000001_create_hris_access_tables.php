<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Columns as approved on 01-12-2026 (docs/BACKEND-TAHAP1-KOLOM.md of the HRIS frontend). Times are UTC.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $stamps = function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('created_at', 3);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('updated_at', 3)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
        };

        $s->create('access_groups', function (Blueprint $t) use ($stamps) {
            $t->id();
            $t->string('code', 50)->unique();
            $t->string('name', 255);
            $t->string('type', 50);
            $t->boolean('is_core')->default(false);
            $t->json('member_rule')->nullable();
            $t->json('criteria')->nullable();
            $t->json('data_scope')->nullable();
            $t->enum('status', ['Active', 'Inactive'])->default('Active');
            $stamps($t);
        });

        $s->create('access_group_companies', function (Blueprint $t) {
            $t->foreignId('group_id')->constrained('access_groups');
            $t->string('company_code', 20);
            $t->primary(['group_id', 'company_code']);
        });

        $s->create('access_group_menus', function (Blueprint $t) {
            $t->foreignId('group_id')->constrained('access_groups');
            $t->string('menu_route', 150);
            $t->json('buttons');
            $t->primary(['group_id', 'menu_route']);
        });

        $s->create('users', function (Blueprint $t) use ($stamps) {
            $t->id();
            $t->string('user_id', 50)->unique();
            $t->string('name', 255);
            $t->string('employee_no', 30)->nullable()->index();
            $t->string('email', 255)->nullable();
            $t->foreignId('group_id')->constrained('access_groups');
            $t->boolean('is_admin_view')->default(false);
            $t->json('initiator')->nullable();
            $t->json('extra_menus')->nullable();
            $t->json('extra_menu_release')->nullable();
            $t->json('extra_data_scope')->nullable();
            $t->string('password_hash', 255)->nullable();
            $t->boolean('must_change_password')->default(true);
            $t->dateTime('password_changed_at', 3)->nullable();
            $t->unsignedSmallInteger('failed_attempts')->default(0);
            $t->dateTime('locked_until', 3)->nullable();
            $t->dateTime('last_login_at', 3)->nullable();
            $t->enum('status', ['Active', 'Inactive'])->default('Active');
            $stamps($t);
        });

        $s->create('user_sessions', function (Blueprint $t) {
            $t->char('id', 64)->primary();
            $t->foreignId('user_id')->index()->constrained('users');
            $t->char('csrf_hash', 64);
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->dateTime('created_at', 3);
            $t->dateTime('last_activity_at', 3);
            $t->dateTime('expires_at', 3)->index();
            $t->dateTime('revoked_at', 3)->nullable();
        });

        $s->create('settings', function (Blueprint $t) {
            $t->string('setting_key', 100)->primary();
            $t->json('value');
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('updated_at', 3);
            $t->unsignedBigInteger('updated_by')->nullable();
        });

        $s->create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->dateTime('occurred_at', 3)->index();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('user_code', 255)->nullable();
            $t->string('user_name', 255)->nullable();
            $t->string('group_name', 255)->nullable();
            $t->string('action', 50)->index();
            $t->string('result', 20);
            $t->string('route', 150)->nullable();
            $t->string('record', 255)->nullable()->index();
            $t->json('before_value')->nullable();
            $t->json('after_value')->nullable();
            $t->text('detail')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('device', 255)->nullable();
            $t->char('previous_hash', 64)->nullable();
            $t->char('row_hash', 64);
        });

        $now = now('UTC')->format('Y-m-d H:i:s.v');
        // audit_head: the newest audit row. It is locked while a row is added, so the chain stays one line.
        DB::connection($this->connection)->table('settings')->insert([
            ['setting_key' => 'security', 'value' => json_encode(config('hris.security_default')), 'updated_at' => $now],
            ['setting_key' => 'audit_head', 'value' => json_encode(['hash' => null, 'count' => 0]), 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('HRIS tables are not removed by a rollback. Restore a backup instead.');
    }
};
