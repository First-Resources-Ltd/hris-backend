<?php

// Keep in sync with api-employee-self-service/app/Services/DinasProviderService.php

namespace App\Services;

use App\Models\MstTransportOperatorModel;
use App\Models\TrnDinasTransportModel;

/** Manual names belong to the request/offer, never the operator master. */
class DinasProviderService
{
    public function validate(TrnDinasTransportModel $row): void
    {
        foreach (['operator_requested_text' => 'kode_operator_requested', 'operator_text' => 'kode_operator'] as $text => $code) {
            if ($row->{$code} !== null && ! is_string($row->{$code})) {
                throw DinasRefusal::key('provider_code_must_be_text');
            }
            $name = $row->{$text};
            if ($name === null || $name === '') {
                continue;
            }
            if (! is_string($name) || mb_strlen(trim($name)) > 150 || mb_strlen(trim($name)) < 2
                || preg_match('/[\p{C}]/u', $name) || ! preg_match('/\p{L}/u', $name)) {
                throw DinasRefusal::key('provider_name_invalid');
            }
            if ($row->{$code} !== null && $row->{$code} !== '') {
                throw DinasRefusal::key('provider_choice_conflict');
            }
            $row->{$text} = trim($name);
            $normalized = $this->normalize($name);
            $operators = MstTransportOperatorModel::query()->get(['kode', 'nama']);
            foreach ($operators as $operator) {
                if ($this->normalize($operator->nama) === $normalized) {
                    throw DinasRefusal::key('provider_already_registered', ['arg1' => $operator->nama]);
                }
            }
        }
        if ($row->is_extra !== null && ! in_array($row->getAttributes()['is_extra'], [0, 1, '0', '1', false, true], true)) {
            throw DinasRefusal::key('is_extra_must_be_0_or_1');
        }
    }

    private function normalize(string $name): string
    {
        return (string) preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower(trim($name)));
    }

    public function final_values(TrnDinasTransportModel $row, array $input): array
    {
        if (array_key_exists('operator_text', $input)) {
            $row->operator_text = $input['operator_text'] === '' ? null : $input['operator_text'];
            $row->kode_operator = $input['kode_operator'] ?? null;
        } elseif (array_key_exists('kode_operator', $input)) {
            $row->kode_operator = $input['kode_operator'] === '' ? null : $input['kode_operator'];
            $row->operator_text = null;
        } elseif (! $row->kode_operator && ! $row->operator_text) {
            $row->kode_operator = $row->kode_operator_requested;
            $row->operator_text = $row->operator_requested_text;
        }
        $this->validate($row);

        return ['kode_operator' => $row->kode_operator, 'operator_text' => $row->operator_text];
    }
}
