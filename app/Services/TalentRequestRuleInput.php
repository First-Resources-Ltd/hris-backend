<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates the body of the PTK company rule endpoints (TalentRequestRuleController). No database: whether the company exists
 * is checked by the controller.
 */
class TalentRequestRuleInput
{
    public const MAX_APPROVERS = 10;
    /** Grade groups run A to J and group I is never an approver, so a requester can be at most 9 letters below J. */
    public const MAX_LEVELS_ABOVE = 9;
    public const GROUPS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];

    /**
     * @param array<string, mixed> $input
     * @param bool $partial true for an update: every setting is optional but at least one must be sent
     * @return array{jumlah_approver?: int, min_level_atas?: int, min_grup_requester?: string}
     * @throws ValidationException
     */
    public function validated(array $input, bool $partial): array
    {
        $settings = array_intersect_key($input, array_flip(['jumlah_approver', 'min_level_atas', 'min_grup_requester']));
        if (isset($settings['min_grup_requester']) && is_string($settings['min_grup_requester'])) {
            $settings['min_grup_requester'] = strtoupper(trim($settings['min_grup_requester']));
        }

        $notBool = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_bool($value)) $fail("The $attribute must be a whole number.");
        };
        $validator = Validator::make($settings, [
            'jumlah_approver' => ['sometimes', 'required', $notBool, 'integer', 'between:1,' . self::MAX_APPROVERS],
            'min_level_atas' => ['sometimes', 'required', $notBool, 'integer', 'between:1,' . self::MAX_LEVELS_ABOVE],
            'min_grup_requester' => ['sometimes', 'required', 'string', 'in:' . implode(',', self::GROUPS)],
        ]);
        $validator->after(function ($v) use ($settings, $partial): void {
            if ($partial && !$settings) $v->errors()->add('jumlah_approver', 'Send at least one of jumlah_approver, min_level_atas, min_grup_requester.');
        });
        $validator->validate();

        return array_map(fn($value) => is_string($value) && ctype_digit($value) ? (int)$value : $value, $settings);
    }
}
