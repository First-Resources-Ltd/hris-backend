<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Two-step sign-in (2FA), as in the vendor HRIS (the user, 04-12-2026): a 6-digit code of an authenticator app (TOTP, RFC 6238).
// It works without internet and without an outside service. The secret is encrypted; the last used time step stops a replay.
return new class extends Migration
{
    protected $connection = 'hris_owner';

    public function up(): void
    {
        Schema::connection($this->connection)->table('users', function (Blueprint $t) {
            $t->text('totp_secret_encrypted')->nullable()->after('locked_until');
            $t->dateTime('totp_enabled_at', 3)->nullable()->after('totp_secret_encrypted');
            $t->unsignedBigInteger('totp_last_step')->nullable()->after('totp_enabled_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('users', function (Blueprint $t) {
            $t->dropColumn(['totp_secret_encrypted', 'totp_enabled_at', 'totp_last_step']);
        });
    }
};
