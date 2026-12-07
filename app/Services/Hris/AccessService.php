<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;

/** Rights of a signed-in user, with the same rules as User Access in HRIS. What is not allowed is refused. */
class AccessService
{
    /** null = all menus (Administrator); otherwise [menu route => allowed buttons] */
    public function menus(object $user): ?array
    {
        $noPayroll = isset($user->payroll) && ! $user->payroll;
        if ($this->isAdmin($user) && ! $noPayroll) {
            return null;
        }
        // a Company Administrator (and an Administrator without payroll) has every menu with every button; the data stays in its companies
        if ($this->isAdmin($user) || $this->isCompanyAdmin($user)) {
            $all = array_fill_keys($this->allMenus(), config('hris.buttons'));

            return $noPayroll ? array_diff_key($all, array_flip(config('hris.payroll_menus', []))) : $all;
        }
        $menus = $this->groupMenus($user);

        return $noPayroll ? array_diff_key($menus, array_flip(config('hris.payroll_menus', []))) : $menus;
    }

    public function isCompanyAdmin(object $user): bool
    {
        return $user->group_type === 'Company Administrator';
    }

    /** every menu HRIS knows */
    private function allMenus(): array
    {
        static $all = null;
        if ($all !== null) {
            return $all;
        }
        $s = app(SchemaService::class);
        $out = array_merge($s->collections(), array_keys($s->transactions()), array_keys($s->modules()), config('hris.payroll_menus', []), [(string) config('hris_new_employee.type')]);
        foreach ($s->allMenus() as $page => $m) {
            array_push($out, $page, ...$m['open'], ...$m['edit']);
        }
        // the menus the screens check by name (MENU constants and the like)
        foreach (array_merge(glob(app_path('Http/Controllers/Hris/*.php')) ?: [], glob(app_path('Services/Hris/*.php')) ?: [], [base_path('routes/hris.php')]) as $file) {
            preg_match_all('#[\x27:](/[a-z][A-Za-z0-9_]*)\x27#', (string) file_get_contents($file), $m);
            array_push($out, ...$m[1]);
        }

        return $all = array_values(array_unique(array_filter($out)));
    }

    private function groupMenus(object $user): array
    {
        $menus = DB::connection('hris')->table('access_group_menus')->where('group_id', $user->group_id)->pluck('buttons', 'menu_route')
            ->map(fn ($b) => json_decode($b, true) ?: [])->all();
        foreach (self::json($user->extra_menus) as $route) {
            $menus[$route] ??= [];
        }
        foreach (self::json($user->extra_menu_release) as $route) {
            unset($menus[$route]);
        }

        return $menus;
    }

    public function can(object $user, string $menu, ?string $button = null): bool
    {
        $menus = $this->menus($user);

        return $menus === null || (array_key_exists($menu, $menus) && ($button === null || in_array($button, $menus[$menu], true)));
    }

    /** @param string[] $menus a page can be opened from any of these menus */
    public function canOpen(object $user, array $menus): bool
    {
        $mine = $this->menus($user);

        return $mine === null || array_intersect($menus, array_keys($mine)) !== [];
    }

    /** @param string[] $menus the first of these menus that the user has decides about the button */
    public function canUse(object $user, array $menus, string $button): bool
    {
        $mine = $this->menus($user);
        if ($mine === null) {
            return true;
        }
        foreach ($menus as $m) {
            if (array_key_exists($m, $mine)) {
                return in_array($button, $mine[$m], true);
            }
        }

        return false;
    }

    public function isAdmin(object $user): bool
    {
        return $user->group_type === 'Administrator';
    }

    /**
     * The user groups whose users this user may manage in User Manager (Blue: Administrator View): set on the user by an
     * Administrator; only ordinary groups. Empty = none.
     *
     * @return int[]
     */
    public function adminGroups(object $user): array
    {
        $ids = json_decode((string) ($user->admin_groups ?? ''), true);

        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    }

    public function isUserAdmin(object $user): bool
    {
        return $this->isAdmin($user) || $this->adminGroups($user) !== [];
    }

    /** Which employees the user may see. A value of null = no limit for that part. */
    public function dataScope(object $user): array
    {
        if ($this->isAdmin($user)) {
            return ['all' => true];
        }
        // all the data of the companies of its Company Trustee
        if ($this->isCompanyAdmin($user)) {
            return ['all' => false, 'companies' => DB::connection('hris')->table('access_group_companies')->where('group_id', $user->group_id)->pluck('company_code')->all(),
                'loc' => null, 'jl' => null, 'org' => null, 'dep' => false];
        }
        $rule = self::json($user->group_member_rule);
        $criteria = self::json($user->group_criteria);
        $data = self::json($user->group_data_scope);
        $extra = self::json($user->extra_data_scope);
        $part = function (string $k) use ($criteria, $data, $extra) {
            if (empty($criteria[$k])) {
                return null;
            }
            $v = array_merge($data[$k] ?? [], $extra['add'][$k] ?? []);

            return array_values(array_unique(array_diff($v, $extra['rem'][$k] ?? [])));
        };

        return [
            'all' => false,
            'companies' => ($rule['trustee'] ?? 'Selected') === 'All' ? null
                : DB::connection('hris')->table('access_group_companies')->where('group_id', $user->group_id)->pluck('company_code')->all(),
            'loc' => $part('loc'),
            'jl' => $part('jl'),
            'org' => $part('org'),
            'dep' => ! empty($criteria['dep']),
        ];
    }

    /**
     * @param  array{company:string, location:string, level:string, department:string}  $employee
     * @param  string[]|null  $ownDepartments  the user's department and the departments below it; needed when 'dep' is on
     */
    public function seesEmployee(array $scope, array $employee, ?array $ownDepartments = null): bool
    {
        if ($scope['all']) {
            return true;
        }
        $in = fn (?array $list, string $v) => $list === null || in_array($v, $list, true);

        return $in($scope['companies'], $employee['company'])
            && $in($scope['loc'], $employee['location'])
            && $in($scope['jl'], $employee['level'])
            && $in($scope['org'], $employee['department'])
            && (! $scope['dep'] || in_array($employee['department'], $ownDepartments ?? [], true));
    }

    public static function json(?string $v): array
    {
        $x = $v === null ? [] : json_decode($v, true);

        return is_array($x) ? $x : [];
    }
}
