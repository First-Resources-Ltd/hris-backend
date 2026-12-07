<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// User Access as in Crystal (the user, 05-12-2026): a new user is Open until it is activated; a user may be kept out of
// payroll data; a user ID may expire.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        DB::connection($this->connection)->statement("ALTER TABLE users MODIFY status ENUM('Open','Active','Inactive') NOT NULL DEFAULT 'Active'");
        Schema::connection($this->connection)->table('users', function (Blueprint $t) {
            $t->boolean('payroll')->default(true)->after('is_admin_view');
            $t->date('expires_on')->nullable()->after('payroll');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('users', function (Blueprint $t) {
            $t->dropColumn(['payroll', 'expires_on']);
        });
        DB::connection($this->connection)->statement("UPDATE users SET status = 'Inactive' WHERE status = 'Open'");
        DB::connection($this->connection)->statement("ALTER TABLE users MODIFY status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'");
    }
};
