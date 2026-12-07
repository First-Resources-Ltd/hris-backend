<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The direct superior of an employee for the exit clearance: the HRIS manager (employees.manager_employee_id) or one of the
 * two superiors that ESS approves with (mst_biodata.nik_superior_01 / _02, read through the bridge connection). Either one is
 * enough, as in ESS. HRIS 3200 has no manager data yet (the user, 05-12-2026: SANTRI's superior is ROBI in ESS).
 */
class DirectSuperior
{
    /** @var array<string, string[]> */
    private static array $ess = [];

    public static function is(object $x, object $employee): bool
    {
        if ((int) $x->id === (int) $employee->id) {
            return false;
        }
        if ($employee->manager_employee_id && (int) $employee->manager_employee_id === (int) $x->id) {
            return true;
        }

        return in_array((string) $x->employee_no, self::ess((string) $employee->employee_no), true);
    }

    /** the name of the (first) direct superior, for the forms */
    public static function name(object $employee): string
    {
        $db = DB::connection('hris');
        if ($employee->manager_employee_id) {
            return (string) $db->table('employees')->where('id', $employee->manager_employee_id)->value('full_name');
        }
        $nik = self::ess((string) $employee->employee_no)[0] ?? null;

        return $nik ? (string) $db->table('employees')->where('employee_no', $nik)->value('full_name') : '';
    }

    /** the NIKs of the superiors in ESS; none when the bridge is off or cannot read them */
    public static function ess(string $no): array
    {
        if ($no === '' || ! config('hris_bridge.enabled') || ! config('hris_bridge.users_connection')) {
            return [];
        }
        if (! array_key_exists($no, self::$ess)) {
            try {
                $r = DB::connection(config('hris_bridge.users_connection'))->table(config('hris_bridge.superiors_table'))->where('nik', $no)->first(['nik_superior_01', 'nik_superior_02']);
                self::$ess[$no] = $r ? array_values(array_unique(array_filter([(string) $r->nik_superior_01, (string) $r->nik_superior_02], fn ($n) => $n !== ''))) : [];
            } catch (\Throwable $e) {
                Log::warning('HRIS: the superiors of ESS cannot be read: '.$e::class);
                self::$ess[$no] = [];
            }
        }

        return self::$ess[$no];
    }

    public static function forget(): void
    {
        self::$ess = [];
    }
}
