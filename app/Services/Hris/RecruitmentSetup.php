<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The recruitment forms and templates as in the recruitment application of the colleague of the user (05-12-2026).
 * A Form Template has forms (Profile, Application, C&B, Administration); a form has sections in order and a section has
 * fields in order. A Recruitment Template is the steps of the process in order, with the form a step asks for. An
 * Interview Template scores the interview competencies; an MCU Template lists the examinations. The lists are stored as
 * JSON in the record and checked here, so the user sets every one of them and nothing is fixed in the code but the kinds.
 */
class RecruitmentSetup
{
    public const FORM = '/recruitment_form';

    public const FORM_TEMPLATE = '/recruitment_form_template';

    public const TEMPLATE = '/recruitment_config/recruitment_template';

    public const INTERVIEW = '/recruitment_config/process_template';

    public const MCU = '/recruitment_config/mcu_template';

    public const COMPETENCY = '/recruitment_config/interview_competency';

    public const FIELD_TYPES = ['text', 'textarea', 'number', 'currency', 'currency_basis', 'date', 'email', 'phone', 'select', 'radio', 'yes_no', 'file'];

    public const WIDTHS = ['full', 'half', 'third'];

    public const CNB_INPUTS = ['amount', 'ya_tidak', 'hari', 'teks', 'ya_tidak_teks', 'ya_tidak_amount_tenor'];

    public const FORM_TYPES = ['Profile Form', 'Application Form', 'C&B Form', 'Administration Form'];

    public const STEPS = ['Screening', 'Interview', 'Technical Test', 'Psychotest', 'Document Administration', 'Offering', 'MCU', 'Onboarding'];

    public const OPERATORS = ['=', '!='];

    /** @param array<string,string> $data all fields of the record after FieldRules */
    public function check(string $name, array $data): array
    {
        return match ($name) {
            self::FORM => $this->form($data),
            self::TEMPLATE => $this->template($data),
            self::INTERVIEW => $this->interview($data),
            self::MCU => $this->mcu($data),
            default => $data,
        };
    }

    private function form(array $d): array
    {
        $secs = $this->list($d, 'sections', 30, 'Add 1 to 30 sections.', true);
        $codes = [];
        $out = [];
        foreach ($secs as $i => $s) {
            $at = 'Section '.($i + 1);
            $s = $this->obj($s, $at, 'sections');
            $title = $this->text($s['title'] ?? '', 150, "$at needs a title of at most 150 characters.", 'sections', true);
            $repeat = ! empty($s['repeating']);
            $min = $this->int($s['min_rows'] ?? null, 0, 100, "$at: the least rows is 0 to 100.");
            $max = $this->int($s['max_rows'] ?? null, 1, 100, "$at: the most rows is 1 to 100.");
            if ($repeat && $min !== null && $max !== null && $max < $min) {
                $this->fail('sections', "$at: the most rows is less than the least rows.");
            }
            $display = $s['display'] ?? 'fields';
            if (! in_array($display, ['fields', 'table'], true)) {
                $this->fail('sections', "$at: show as fields or as a table.");
            }
            $cols = [];
            foreach (is_array($s['columns'] ?? null) ? $s['columns'] : [] as $c) {
                $c = $this->obj($c, "$at column", 'sections');
                $cols[] = ['code' => $this->code($c['code'] ?? '', "$at: a column needs a code (letters, digits, _)."), 'label' => $this->text($c['label'] ?? '', 100, "$at: a column needs a label.", 'sections', true)];
            }
            if ($display === 'table' && ! $cols) {
                $this->fail('sections', "$at is a table: add its columns.");
            }
            $fields = is_array($s['fields'] ?? null) && array_is_list($s['fields']) ? $s['fields'] : null;
            if (! $fields || count($fields) > 100) {
                $this->fail('sections', "$at needs 1 to 100 fields.");
            }
            // a code once in a section; the same code may be in another section (e.g. the gender of the candidate and of a family member)
            $fo = [];
            $here = [];
            foreach ($fields as $j => $f) {
                $fo[] = $x = $this->field($this->obj($f, "$at field ".($j + 1), 'sections'), "$at field ".($j + 1));
                if (isset($here[$x['code']])) {
                    $this->fail('sections', "$at field ".($j + 1).": the code {$x['code']} is used twice in this section.");
                }
                $here[$x['code']] = $codes[$x['code']] = true;
            }
            $out[] = ['title' => $title, 'description' => $this->text($s['description'] ?? '', 1000, "$at: the description is at most 1,000 characters.", 'sections'),
                'repeating' => $repeat, 'min_rows' => $repeat ? $min : null, 'max_rows' => $repeat ? $max : null,
                'binding' => $this->text($s['binding'] ?? '', 60, "$at: the binding is at most 60 characters.", 'sections'),
                'display' => $display, 'columns' => $cols, 'show_if' => $this->showIf($s['show_if'] ?? null, $at), 'fields' => $fo];
        }
        // a field shown on a condition looks at a field of the same form
        foreach ($out as $s) {
            foreach (array_merge([$s], $s['fields']) as $x) {
                if ($x['show_if'] && ! isset($codes[$x['show_if']['field']])) {
                    $this->fail('sections', 'The condition of "'.($x['title'] ?? $x['label']).'" looks at the field '.$x['show_if']['field'].', which is not in this form.');
                }
            }
        }
        $d['sections'] = $this->json($out);

        return $d;
    }

    private function field(array $f, string $at): array
    {
        $code = $this->code($f['code'] ?? '', "$at needs a code (letters, digits, _; at most 50).");
        $type = $f['type'] ?? '';
        if (! in_array($type, self::FIELD_TYPES, true)) {
            $this->fail('sections', "$at needs a type: ".implode(', ', self::FIELD_TYPES).'.');
        }
        $source = trim((string) ($f['options_source'] ?? ''));
        $options = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string) ($f['options'] ?? ''))), 'strlen'));
        if (in_array($type, ['select', 'radio'], true)) {
            if ($source !== '' && ! app(SchemaService::class)->collection($source)) {
                $this->fail('sections', "$at: the choices come from a list that is not in HRIS ($source).");
            }
            if ($source === '' && count($options) < 2) {
                $this->fail('sections', "$at: choose the list of the choices or write at least 2 choices.");
            }
        } else {
            $source = '';
            $options = [];
        }
        $item = trim((string) ($f['salary_item'] ?? ''));
        if ($item !== '' && ! DB::connection('hris')->table('master_records')->where('collection', '/komponen_gaji')->where('record_key', $item)->where('status', 'Active')->exists()) {
            $this->fail('sections', "$at: the salary item $item is not found or not active.");
        }
        $cnb = (string) ($f['cnb_input'] ?? '');
        if ($cnb !== '' && ! in_array($cnb, self::CNB_INPUTS, true)) {
            $this->fail('sections', "$at: the C&B input is one of ".implode(', ', self::CNB_INPUTS).'.');
        }
        $width = $f['width'] ?? 'full';
        if (! in_array($width, self::WIDTHS, true)) {
            $this->fail('sections', "$at: the width is full, half or third.");
        }
        $basis = [];
        foreach (is_array($f['cnb_basis'] ?? null) ? $f['cnb_basis'] : [] as $b) {
            $row = [];
            foreach (is_array($b) ? $b : [] as $k => $v) {
                if (! preg_match('/^[a-z_]{1,30}$/', (string) $k) || ! in_array($v, ['gross', 'nett'], true)) {
                    $this->fail('sections', "$at: the C&B basis is gross or nett per column.");
                }
                $row[$k] = $v;
            }
            $basis[] = $row;
        }
        $min = $this->num($f['min'] ?? null, "$at: the least value is a number.");
        $max = $this->num($f['max'] ?? null, "$at: the most value is a number.");
        if ($min !== null && $max !== null && (float) $max < (float) $min) {
            $this->fail('sections', "$at: the most value is less than the least value.");
        }
        $files = trim((string) ($f['file_types'] ?? ''));
        if ($type === 'file' && ! preg_match('/^[a-z0-9]{2,5}(,[a-z0-9]{2,5}){0,9}$/', $files)) {
            $this->fail('sections', "$at: write the file types, e.g. pdf,jpg,png.");
        }

        return ['code' => $code, 'label' => $this->text($f['label'] ?? '', 150, "$at needs a label of at most 150 characters.", 'sections', true), 'type' => $type,
            'required' => ! empty($f['required']), 'system' => ! empty($f['system']), 'active' => ($f['active'] ?? true) !== false,
            'binding' => $this->text($f['binding'] ?? '', 60, "$at: the binding is at most 60 characters.", 'sections'),
            'salary_item' => $item, 'cnb_input' => $cnb, 'cnb_repeat' => ! empty($f['cnb_repeat']), 'cnb_basis' => $basis,
            'options_source' => $source, 'options' => implode("\n", $options),
            'placeholder' => $this->text($f['placeholder'] ?? '', 150, "$at: the placeholder is at most 150 characters.", 'sections'),
            'help' => $this->text($f['help'] ?? '', 255, "$at: the help is at most 255 characters.", 'sections'), 'width' => $width,
            'max_length' => $this->int($f['max_length'] ?? null, 1, 20000, "$at: the most characters is 1 to 20,000."), 'min' => $min, 'max' => $max,
            'file_types' => $type === 'file' ? $files : '', 'file_max_kb' => $type === 'file' ? $this->int($f['file_max_kb'] ?? null, 1, 20480, "$at: the file size is 1 to 20,480 KB.") : null,
            'show_if' => $this->showIf($f['show_if'] ?? null, $at)];
    }

    private function showIf(mixed $c, string $at): ?array
    {
        if ($c === null || $c === '' || $c === []) {
            return null;
        }
        if (! is_array($c) || ! preg_match('/^[A-Za-z0-9_]{1,50}$/', (string) ($c['field'] ?? '')) || ! in_array($c['operator'] ?? '', self::OPERATORS, true) || mb_strlen((string) ($c['value'] ?? '')) > 100) {
            $this->fail('sections', "$at: the condition is a field code, = or != and a value.");
        }

        return ['field' => (string) $c['field'], 'operator' => $c['operator'], 'value' => (string) ($c['value'] ?? '')];
    }

    private function template(array $d): array
    {
        $steps = $this->list($d, 'steps', count(self::STEPS), 'Add the steps of the process.', true, 'steps');
        $forms = DB::connection('hris')->table('master_records')->where('collection', self::FORM)->where('status', 'Active')->get(['record_key', 'data'])
            ->mapWithKeys(fn ($r) => [$r->record_key => json_decode($r->data, true)]);
        $seen = [];
        $out = [];
        foreach ($steps as $i => $s) {
            $at = 'Step '.($i + 1);
            $s = $this->obj($s, $at, 'steps');
            $step = $s['step'] ?? '';
            if (! in_array($step, self::STEPS, true) || isset($seen[$step])) {
                $this->fail('steps', "$at: choose one of ".implode(', ', self::STEPS).', each once.');
            }
            $seen[$step] = true;
            $fo = [];
            foreach (is_array($s['forms'] ?? null) ? $s['forms'] : [] as $code) {
                $f = $forms[(string) $code] ?? null;
                if (! $f || ($f['form_template'] ?? '') !== ($d['form_template'] ?? '')) {
                    $this->fail('steps', "$at: the form $code is not an active form of the form template of this process.");
                }
                $fo[] = (string) $code;
            }
            $out[] = ['step' => $step, 'forms' => array_values(array_unique($fo))];
        }
        $d['steps'] = $this->json($out);

        return $d;
    }

    private function interview(array $d): array
    {
        $lo = (int) ($d['lowest_score'] ?? 0);
        $hi = (int) ($d['highest_score'] ?? 0);
        if ($hi <= $lo) {
            $this->fail('highest_score', 'The highest score is more than the lowest score.');
        }
        foreach (['pass_above', 'kiv_above'] as $k) {
            if (($d[$k] ?? '') !== '' && ((float) $d[$k] < $lo || (float) $d[$k] > $hi)) {
                $this->fail($k, "Use a score from $lo to $hi.");
            }
        }
        $guide = [];
        foreach ($this->list($d, 'score_guide', 20, '', false, 'score_guide') as $g) {
            $g = $this->obj($g, 'A score', 'score_guide');
            $s = $this->int($g['score'] ?? null, $lo, $hi, "A score of the guide is from $lo to $hi.", 'score_guide');
            $guide[] = ['score' => $s, 'label' => $this->text($g['label'] ?? '', 50, 'A score of the guide needs a label.', 'score_guide', true), 'description' => $this->text($g['description'] ?? '', 1000, 'A description of the guide is at most 1,000 characters.', 'score_guide')];
        }
        $known = DB::connection('hris')->table('master_records')->where('collection', self::COMPETENCY)->where('status', 'Active')->pluck('record_key')->flip();
        $crit = [];
        foreach ($this->list($d, 'criteria', 50, 'Add the competencies to score.', true, 'criteria') as $c) {
            $c = $this->obj($c, 'A competency', 'criteria');
            $k = (string) ($c['competency'] ?? '');
            if (! isset($known[$k]) || isset($crit[$k])) {
                $this->fail('criteria', "The competency $k is not an active Interview Competency, or it is chosen twice.");
            }
            $crit[$k] = ['competency' => $k, 'weight' => $this->num($c['weight'] ?? null, 'The weight is a number.', 'criteria')];
        }
        $d['score_guide'] = $this->json($guide);
        $d['criteria'] = $this->json(array_values($crit));

        return $d;
    }

    private function mcu(array $d): array
    {
        $out = [];
        foreach ($this->list($d, 'items', 100, 'Add the examinations.', true, 'items') as $i => $x) {
            $x = $this->obj($x, 'Examination '.($i + 1), 'items');
            $out[] = ['examination' => $this->text($x['examination'] ?? '', 255, 'Examination '.($i + 1).' needs a name.', 'items', true),
                'age_above' => $this->int($x['age_above'] ?? null, 1, 99, 'Examination '.($i + 1).': the age is 1 to 99.', 'items')];
        }
        $d['items'] = $this->json($out);

        return $d;
    }

    private function list(array $d, string $k, int $most, string $msg, bool $needed, string $field = 'sections'): array
    {
        $v = ($d[$k] ?? '') === '' ? [] : json_decode((string) $d[$k], true);
        if (! is_array($v) || ! array_is_list($v) || count($v) > $most || ($needed && ! $v)) {
            $this->fail($field, $msg ?: "Use at most $most rows.");
        }

        return $v;
    }

    private function obj(mixed $v, string $at, string $field): array
    {
        return is_array($v) && ! array_is_list($v) ? $v : $this->fail($field, "$at is not readable.");
    }

    private function text(mixed $v, int $most, string $msg, string $field, bool $needed = false): string
    {
        $v = is_scalar($v) ? trim((string) $v) : null;

        return $v === null || mb_strlen($v) > $most || ($needed && $v === '') ? $this->fail($field, $msg) : $v;
    }

    private function code(mixed $v, string $msg): string
    {
        return is_string($v) && preg_match('/^[A-Za-z0-9_]{1,50}$/', $v) ? $v : $this->fail('sections', $msg);
    }

    private function int(mixed $v, int $lo, int $hi, string $msg, string $field = 'sections'): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_numeric($v) && (int) $v == $v && $v >= $lo && $v <= $hi ? (int) $v : $this->fail($field, $msg);
    }

    private function num(mixed $v, string $msg, string $field = 'sections'): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_numeric($v) && preg_match('/^-?\d{1,16}(\.\d{1,2})?$/', (string) $v) ? (string) $v : $this->fail($field, $msg);
    }

    private function json(array $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => [$msg]]);
    }
}
