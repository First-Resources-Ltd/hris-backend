<?php

namespace Tests\Unit;

use App\Services\PdcReportCatalog;
use PHPUnit\Framework\TestCase;

class PdcReportCatalogTest extends TestCase
{
    public function test_field_ids_are_category_subcategory_field_and_unique(): void
    {
        $catalog = new PdcReportCatalog;
        $ids = array_column($catalog->fields(), 'id');

        $this->assertSame(count($ids), count(array_unique($ids)));
        foreach ($catalog->fields() as $id => $field) {
            $this->assertSame($id, $field['id']);
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_0-9]+\.[a-z_0-9]+$/', $id);
            $this->assertStringStartsWith($field['category'].'.'.$field['subcategory'].'.', $id);
        }
    }

    public function test_every_field_sits_in_a_known_category_subcategory_and_section(): void
    {
        $catalog = new PdcReportCatalog;

        foreach ($catalog->fields() as $field) {
            $this->assertArrayHasKey($field['category'], $catalog->categories());
            $this->assertArrayHasKey($field['subcategory'], $catalog->subcategories()[$field['category']], $field['id']);
            $this->assertContains($field['type'], ['text', 'number', 'date']);
            $this->assertContains($field['kind'], ['single', 'many', 'count']);
            if ($field['section'] === null) {
                //# a column of mst_biodata
                $this->assertSame('single', $field['kind'], $field['id']);
                $this->assertStringContainsString('{b}', $field['expr'], $field['id']);
                continue;
            }
            $section = $catalog->section($field['section']);
            $this->assertNotNull($section, $field['id'].' names an unknown section');
            //# many and count fields live in a many section, single fields in a single section
            $this->assertSame($field['kind'] === 'single' ? 'single' : 'many', $section['kind'], $field['id']);
        }
    }

    public function test_family_lists_other_members_by_id_and_only_the_children_by_birth_date(): void
    {
        $order = (new PdcReportCatalog)->section('family')['order'];

        $this->assertStringStartsWith("(r.relasi = 'Anak'), IF(r.relasi = 'Anak', ", $order);
        $this->assertStringEndsWith(", ''), r.id", $order);
    }

    public function test_salary_totals_are_zero_when_the_set_has_no_row_of_that_kind(): void
    {
        $fields = (new PdcReportCatalog)->fields();

        $this->assertStringStartsWith('COALESCE(SUM(', $fields['compensation.salary.total_income']['expr']);
        $this->assertStringStartsWith('COALESCE(SUM(', $fields['compensation.salary.total_deduction']['expr']);
    }

    public function test_history_twins_are_many_fields_of_an_existing_many_section_and_only_in_history_mode(): void
    {
        $catalog = new PdcReportCatalog([['kode' => 'GAPOK', 'nama' => 'Basic Salary']]);
        $twins = array_filter($catalog->fields(), fn (array $field): bool => isset($field['history']));

        $this->assertGreaterThanOrEqual(5, count($twins), 'effective date, template, two totals and the component');
        foreach ($twins as $id => $field) {
            $this->assertSame('single', $field['kind'], "$id stays a single field in current mode");
            $this->assertSame($field, $catalog->find($id), "$id is unchanged in current mode");

            $history = $catalog->find($id, 'history');
            $this->assertSame('many', $history['kind'], $id);
            $this->assertSame($field['id'], $history['id']);
            $this->assertSame($field['type'], $history['type'], "$id keeps its type for criteria");
            $this->assertSame('many', $catalog->section($history['section'])['kind'], $id);
        }
        $this->assertSame($catalog->fields()['personal.personal_data.first_name'], $catalog->find('personal.personal_data.first_name', 'history'));
    }

    public function test_every_many_section_has_an_order_and_every_section_an_alias_r_from(): void
    {
        $catalog = new PdcReportCatalog;

        foreach ($catalog->sections() as $id => $section) {
            $this->assertContains($section['kind'], ['single', 'many']);
            $this->assertMatchesRegularExpression('/ r(\s|$)/', $section['from'], "$id must alias its row as r");
            if ($section['kind'] === 'many') {
                $this->assertNotEmpty($section['order'], "$id needs an order for the packed items");
            }
        }
    }

    public function test_every_subcategory_has_fields_and_every_many_section_has_a_count(): void
    {
        $catalog = new PdcReportCatalog;
        $bySubcategory = [];
        foreach ($catalog->fields() as $field) {
            $bySubcategory[$field['category'].'.'.$field['subcategory']][] = $field;
        }

        foreach ($catalog->subcategories() as $category => $subcategories) {
            foreach (array_keys($subcategories) as $subcategory) {
                $this->assertArrayHasKey("$category.$subcategory", $bySubcategory, "$category.$subcategory has no field");
            }
        }
        $manySections = array_unique(array_column(array_filter($catalog->fields(), fn (array $f): bool => $f['kind'] === 'many'), 'section'));
        $countSections = array_column(array_filter($catalog->fields(), fn (array $f): bool => $f['kind'] === 'count'), 'section');
        $this->assertSame([], array_diff($manySections, $countSections), 'a many section without a count field');
    }

    public function test_master_fields_name_a_logical_table_and_its_name_column(): void
    {
        $catalog = new PdcReportCatalog;
        $masters = array_filter($catalog->fields(), fn (array $field): bool => $field['master'] !== null);

        $this->assertGreaterThan(20, count($masters));
        foreach ($masters as $field) {
            $this->assertMatchesRegularExpression('/^(hr_master|hr_transaksi|payroll|ess_master|ess_transaction)\.[a-z_]+$/', $field['master']['table'], $field['id']);
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $field['master']['name'], $field['id']);
        }
        $this->assertSame(['table' => 'ess_master.mst_medical_type', 'name' => 'medical_type'], $catalog->find('workforce.medical_plafon.medical_type')['master']);
    }

    public function test_personal_data_and_contact_information_have_the_pdc_fields(): void
    {
        $catalog = new PdcReportCatalog;
        $labels = fn (string $sub): array => array_values(array_map(
            fn (array $field): string => $field['label'],
            array_filter($catalog->fields(), fn (array $field): bool => $field['subcategory'] === $sub)
        ));

        $this->assertSame(
            ['NIK', 'First Name', 'Last Name', 'Gender', 'Birth Place', 'Birth Date', 'Age', 'Marital Status', 'Citizenship', 'Religion', 'NPWP', 'PTKP', 'BPJS Kes Number', 'BPJS TK Number'],
            $labels('personal_data')
        );
        $this->assertSame(
            ['Self Phone Number', 'Work Phone Number', 'Office Email', 'Personal Email', 'Residential Address', 'KTP Address'],
            $labels('contact_information')
        );
    }

    public function test_operators_depend_on_the_column_type(): void
    {
        $catalog = new PdcReportCatalog;

        $this->assertSame(['eq', 'ne', 'like', 'not_like', 'in', 'not_in', 'is_null', 'is_not_null'], $catalog->operatorsFor('text'));
        $this->assertSame(['eq', 'ne', 'in', 'not_in', 'is_null', 'is_not_null'], $catalog->operatorsFor('date'));
        $this->assertSame(['eq', 'ne', 'in', 'not_in', 'is_null', 'is_not_null'], $catalog->operatorsFor('number'));
    }

    public function test_tree_hides_sql_and_lists_every_category_and_subcategory(): void
    {
        $catalog = new PdcReportCatalog;
        $tree = $catalog->tree();

        $this->assertSame(['personal', 'workforce', 'compensation'], array_column($tree, 'id'));
        $this->assertSame(array_keys($catalog->subcategories()['personal']), array_column($tree[0]['subcategories'], 'id'));
        $nik = $tree[0]['subcategories'][0]['fields'][0];
        $this->assertSame(['id', 'label', 'type', 'kind', 'master', 'operators'], array_keys($nik));
        $this->assertSame('personal.personal_data.nik', $nik['id']);
        $this->assertStringNotContainsString('"expr"', json_encode($tree));
        $this->assertStringNotContainsString('{payroll}', json_encode($tree));
    }
}
