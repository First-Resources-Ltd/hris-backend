<?php

namespace Tests\Feature\Hris;

/** The recruitment forms and templates as in the recruitment application of the colleague of the user (05-12-2026). */
class RecruitmentSetupTest extends HrisTestCase
{
    private function add(string $collection, array $data)
    {
        return $this->api('POST', 'masters', ['collection' => $collection, 'data' => $data]);
    }

    public function test_forms_sections_fields_and_the_templates_are_set_by_the_user(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $this->add('/recruitment_form_template', ['code' => 'RFT001', 'template' => 'Default Form Template'])->assertStatus(201);
        $this->add('/recruitment_form_template', ['code' => 'RFT002', 'template' => 'Other'])->assertStatus(201);

        $field = fn (string $code, array $more = []) => $more + ['code' => $code, 'label' => ucfirst($code), 'type' => 'text', 'required' => true];
        $form = fn (string $code, string $tpl, array $sections) => ['code' => $code, 'form_template' => $tpl, 'form' => 'Application Form', 'form_type' => 'Application Form', 'filled_in' => 'Portal 2', 'sections' => json_encode($sections)];
        $sec = fn (array $fields, array $more = []) => $more + ['title' => 'A. General Information', 'fields' => $fields];

        // a code twice in a section, a condition on a field that is not in the form, a choice without its choices, a table without columns
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('nama'), $field('nama')])]))->assertStatus(422)->assertJsonValidationErrors('sections');
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('nama', ['show_if' => ['field' => 'x', 'operator' => '=', 'value' => '1']])])]))->assertStatus(422);
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('agama', ['type' => 'select'])])]))->assertStatus(422);
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('agama', ['type' => 'select', 'options_source' => '/nothing'])])]))->assertStatus(422);
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('gaji')], ['display' => 'table'])]))->assertStatus(422);
        $this->add('/recruitment_form', $form('RFM001', 'RFT001', [$sec([$field('gaji', ['salary_item' => 'NOPE'])])]))->assertStatus(422);

        $ok = $this->add('/recruitment_form', $form('RFM001', 'RFT001', [
            $sec([$field('nama'), $field('agama', ['type' => 'select', 'options_source' => '/agama']), $field('jk', ['type' => 'radio', 'options' => "Laki-laki\nPerempuan"]),
                $field('pernah', ['type' => 'yes_no']), $field('kapan', ['type' => 'date', 'required' => false, 'show_if' => ['field' => 'pernah', 'operator' => '=', 'value' => '1']])]),
            $sec([$field('ktp', ['type' => 'file', 'file_types' => 'pdf,jpg', 'file_max_kb' => 2048]), $field('nama')], ['title' => 'B. Family', 'repeating' => true, 'min_rows' => 1, 'max_rows' => 10, 'binding' => 'family']),
        ]))->assertStatus(201);
        $s = json_decode($ok->json('data.data.sections'), true);
        $this->assertSame('/agama', $s[0]['fields'][1]['options_source']);
        $this->assertSame(1, $s[1]['min_rows']);
        $this->assertSame('', $s[0]['fields'][0]['options']);
        $this->add('/recruitment_form', $form('RFM002', 'RFT002', [$sec([$field('nama')])]))->assertStatus(201);

        // the process: each step once, the form of a step from the form template of the process
        $tpl = fn (array $steps) => ['code' => 'RTP001', 'template' => 'Default Recruitment Process', 'default' => 'Yes', 'form_template' => 'RFT001', 'steps' => json_encode($steps)];
        $this->add('/recruitment_config/recruitment_template', $tpl([['step' => 'Interview', 'forms' => []], ['step' => 'Interview', 'forms' => []]]))->assertStatus(422);
        $this->add('/recruitment_config/recruitment_template', $tpl([['step' => 'Interview', 'forms' => ['RFM002']]]))->assertStatus(422);
        $this->add('/recruitment_config/recruitment_template', $tpl([['step' => 'Screening', 'forms' => []], ['step' => 'Interview', 'forms' => ['RFM001']]]))->assertStatus(201);

        // the interview: the competencies of the master, scores inside the scale
        $this->add('/recruitment_config/interview_competency', ['competency' => 'Culture Fit', 'sub_competency' => 'Drive'])->assertStatus(201);
        $iv = fn (array $more) => $more + ['code' => 'IT001', 'template' => 'Form Penilaian Wawancara', 'lowest_score' => '1', 'highest_score' => '4', 'pass_above' => '3', 'kiv_above' => '2', 'note_length' => '20',
            'score_guide' => json_encode([['score' => 1, 'label' => 'Kurang', 'description' => '']]), 'criteria' => json_encode([['competency' => 'Culture Fit|Drive', 'weight' => null]])];
        $this->add('/recruitment_config/process_template', $iv(['criteria' => json_encode([['competency' => 'Unknown|']])]))->assertStatus(422);
        $this->add('/recruitment_config/process_template', $iv(['pass_above' => '9']))->assertStatus(422);
        $this->add('/recruitment_config/process_template', $iv([]))->assertStatus(201);

        // the medical check up: the examinations, some from an age
        $this->add('/recruitment_config/mcu_template', ['code' => 'MT001', 'template' => 'Standar', 'items' => json_encode([['examination' => '', 'age_above' => null]])])->assertStatus(422);
        $m = $this->add('/recruitment_config/mcu_template', ['code' => 'MT001', 'template' => 'Standar', 'items' => json_encode([['examination' => 'Urine rutin'], ['examination' => 'EKG', 'age_above' => 40]])])->assertStatus(201);
        $this->assertSame(40, json_decode($m->json('data.data.items'), true)[1]['age_above']);
    }
}
