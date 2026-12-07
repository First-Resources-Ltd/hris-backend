<?php

namespace Tests\Unit;

use App\Services\TalentRequestRuleInput;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TalentRequestRuleInputTest extends TestCase
{
    public function test_valid_values_pass_and_the_group_is_uppercased(): void
    {
        $out = (new TalentRequestRuleInput)->validated(['jumlah_approver' => 3, 'min_level_atas' => '1', 'min_grup_requester' => ' f ', 'kode_perusahaan' => 'X'], false);

        $this->assertSame(['jumlah_approver' => 3, 'min_level_atas' => 1, 'min_grup_requester' => 'F'], $out);
    }

    public function test_create_may_leave_settings_out_to_use_the_defaults(): void
    {
        $this->assertSame([], (new TalentRequestRuleInput)->validated(['kode_perusahaan' => 'X'], false));
    }

    public function test_update_needs_at_least_one_setting(): void
    {
        $this->expectException(ValidationException::class);
        (new TalentRequestRuleInput)->validated(['kode_perusahaan' => 'X'], true);
    }

    public function test_update_with_one_setting_only_returns_that_one(): void
    {
        $this->assertSame(['min_level_atas' => 4], (new TalentRequestRuleInput)->validated(['min_level_atas' => 4], true));
    }

    /** @dataProvider badValues */
    public function test_bad_values_are_refused(string $field, mixed $value): void
    {
        $this->expectException(ValidationException::class);
        (new TalentRequestRuleInput)->validated([$field => $value], false);
    }

    public static function badValues(): array
    {
        return [
            'zero approvers' => ['jumlah_approver', 0],
            'too many approvers' => ['jumlah_approver', 11],
            'text approvers' => ['jumlah_approver', 'two'],
            'bool approvers' => ['jumlah_approver', true],
            'fraction approvers' => ['jumlah_approver', 1.5],
            'zero levels' => ['min_level_atas', 0],
            'too many levels' => ['min_level_atas', 10],
            'null levels' => ['min_level_atas', null],
            'group below A' => ['min_grup_requester', '1'],
            'group after J' => ['min_grup_requester', 'K'],
            'two letters' => ['min_grup_requester', 'EF'],
            'empty group' => ['min_grup_requester', ''],
            'number group' => ['min_grup_requester', 5],
        ];
    }
}
