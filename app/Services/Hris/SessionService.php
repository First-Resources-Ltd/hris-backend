<?php

namespace App\Services\Hris;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

/** The browser keeps a random token in an HttpOnly cookie. The database only has its hash. */
class SessionService
{
    public const COOKIE = 'hris_session';

    public function __construct(private SecuritySettings $settings)
    {
    }

    /** The account with its group, as used by AccessService and AuditService. */
    public function userQuery()
    {
        // the employee of the user ID: from the day after the last working day or the effective date, whichever comes first, the user cannot sign in (the user, 05-12-2026)
        return DB::connection('hris')->table('users as u')->join('access_groups as g', 'g.id', '=', 'u.group_id')
            ->leftJoin('employees as emp', 'emp.employee_no', '=', 'u.employee_no')
            ->select('u.*', 'emp.id as employee_ref', 'emp.resign_date as employee_resign_date', 'emp.last_working_date as employee_last_working_date', 'emp.join_date as employee_join_date', 'g.name as group_name', 'g.code as group_code', 'g.type as group_type', 'g.status as group_status',
                'g.member_rule as group_member_rule', 'g.criteria as group_criteria', 'g.data_scope as group_data_scope');
    }

    /** @return string the token for the cookie */
    public function start(int $userId, Request $request): string
    {
        $token = bin2hex(random_bytes(32));
        $now = HrisTime::now();
        DB::connection('hris')->table('user_sessions')->insert([
            'id' => hash('sha256', $token),
            'user_id' => $userId,
            'csrf_hash' => hash('sha256', $this->csrf($token)),
            'ip_address' => mb_substr((string) $request->ip(), 0, 45),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'created_at' => $now,
            'last_activity_at' => $now,
            'expires_at' => HrisTime::addMinutes(config('hris.session_hours') * 60),
        ]);

        return $token;
    }

    /** @return array{0:?object, 1:?object, 2:?string} user, session, reason when there is no valid session */
    public function find(?string $token): array
    {
        if (! is_string($token) || ! preg_match('/^[0-9a-f]{64}$/', $token)) {
            return [null, null, 'none'];
        }
        $s = DB::connection('hris')->table('user_sessions')->where('id', hash('sha256', $token))->first();
        if (! $s || $s->revoked_at !== null) {
            return [null, null, 'none'];
        }
        $user = $this->userQuery()->where('u.id', $s->user_id)->first();
        $idle = HrisTime::addMinutes(-$this->idleMinutes());
        $reason = match (true) {
            $s->expires_at <= HrisTime::now() || $s->last_activity_at <= $idle => 'time',
            ! $user || $user->status !== 'Active' || $user->group_status !== 'Active' || ($user->expires_on ?? null) !== null && $user->expires_on < HrisTime::today() || self::left($user) => 'inactive',
            default => null,
        };

        return $reason === null ? [$user, $s, null] : [$user, $s, $reason];
    }

    /** The employee of the user ID has left: the last working day or the effective date (the first of them) is before today. */
    public static function left(object $user): bool
    {
        return EmployeeAccess::ended($user->employee_join_date ?? null, $user->employee_resign_date ?? null, $user->employee_last_working_date ?? null);
    }

    /** Not on every request: 5 seconds is exact enough. */
    public function touch(object $session): void
    {
        $now = HrisTime::now();
        if (strtotime($now) - strtotime($session->last_activity_at) >= 5) {
            DB::connection('hris')->table('user_sessions')->where('id', $session->id)->whereNull('revoked_at')->update(['last_activity_at' => $now]);
        }
    }

    public function end(string $id): int
    {
        return DB::connection('hris')->table('user_sessions')->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => HrisTime::now()]);
    }

    public function endAll(int $userId): void
    {
        DB::connection('hris')->table('user_sessions')->where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => HrisTime::now()]);
    }

    public function endGroup(int $groupId): void
    {
        DB::connection('hris')->table('user_sessions')->whereIn('user_id', DB::connection('hris')->table('users')->where('group_id', $groupId)->select('id'))
            ->whereNull('revoked_at')->update(['revoked_at' => HrisTime::now()]);
    }

    /** Derived from the session token, so it stays the same in every tab and after a reload. */
    public function csrf(string $token): string
    {
        return hash_hmac('sha256', 'hris-csrf|'.$token, (string) config('app.key'));
    }

    public static function name(): string
    {
        return (string) (config('hris.cookie_name') ?: self::COOKIE);
    }

    public function cookie(string $token): Cookie
    {
        // no expiry date: the cookie is removed when the browser closes; the server decides how long a session is valid
        return Cookie::create(self::name(), $token, 0, '/', null, (bool) config('hris.cookie_secure'), true, false, Cookie::SAMESITE_STRICT);
    }

    public function forget(): Cookie
    {
        return Cookie::create(self::name(), '', 1, '/', null, (bool) config('hris.cookie_secure'), true, false, Cookie::SAMESITE_STRICT);
    }

    public function idleMinutes(): int
    {
        return max(1, min(480, (int) $this->settings->get()['sess']));
    }
}
