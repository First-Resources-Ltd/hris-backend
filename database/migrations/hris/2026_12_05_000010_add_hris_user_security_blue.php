<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// User Manager and Security Policy as in Blue (the user, 05-12-2026): the reason a user is made inactive, the user groups a
// user may administer (Administrator View), and the earlier passwords (a new password must differ from the last ones).
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $s->table('users', function (Blueprint $t) {
            $t->string('inactive_reason', 255)->nullable()->after('status');
            $t->json('admin_groups')->nullable()->after('is_admin_view');
        });
        $s->create('password_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->index()->constrained('users');
            $t->string('password_hash', 255);
            $t->dateTime('created_at', 3);
        });
    }

    public function down(): void
    {
        $s = Schema::connection($this->connection);
        $s->dropIfExists('password_history');
        $s->table('users', function (Blueprint $t) {
            $t->dropColumn(['inactive_reason', 'admin_groups']);
        });
    }
};
