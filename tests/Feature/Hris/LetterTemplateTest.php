<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

/** Letter Templates (the user, 05-12-2026). All people in these tests are fictional. */
class LetterTemplateTest extends HrisTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['/posisi', 'J1', 'Staff Admin'], ['/posisi', 'J2', 'Supervisor Admin'], ['/perusahaan', 'O01', 'PT Contoh'], ['/__terminasi', 'RSG', 'Resign'],
            ['/department', 'D1', 'Finance'], ['/pcn_type', 'PCN005', 'Promotion'], ['/pcn_type', 'PCN006', 'Transfer']] as [$c, $k, $n]) {
            DB::connection('hris')->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $n, 'data' => '{}', 'created_at' => HrisTime::now()]);
        }
        DB::connection('hris')->table('employees')->insert(['employee_no' => 'E1', 'full_name' => 'Rina Contoh', 'employment_status' => 'Active', 'company_code' => 'O01',
            'department_code' => 'D1', 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01',
            'payroll_location_code' => 'KP01', 'join_date' => '2026-01-01', 'created_at' => HrisTime::now()]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
    }

    /** A small Word file; Word often splits a typed field over several runs, as the second paragraph does. */
    private function docx(array $paragraphs): string
    {
        $runs = fn (array $p) => '<w:p>'.implode('', array_map(fn ($t) => '<w:r><w:t xml:space="preserve">'.htmlspecialchars($t, ENT_XML1).'</w:t></w:r>', $p)).'</w:p>';
        $file = tempnam(sys_get_temp_dir(), 'tst');
        $z = new ZipArchive();
        $z->open($file, ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $z->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .implode('', array_map($runs, $paragraphs)).'</w:body></w:document>');
        $z->close();
        $c = file_get_contents($file);
        unlink($file);

        return $c;
    }

    /** the text of each paragraph of a Word file */
    private function text(string $docx): array
    {
        $file = tempnam(sys_get_temp_dir(), 'tst');
        file_put_contents($file, $docx);
        $z = new ZipArchive();
        $z->open($file);
        $xml = $z->getFromName('word/document.xml');
        $z->close();
        unlink($file);
        preg_match_all('#<w:p>(.*?)</w:p>#s', $xml, $m);

        return array_map(fn ($p) => html_entity_decode(strip_tags($p), ENT_XML1), $m[1]);
    }

    /** saved as a Draft, then posted so that it prints, unless $post is false */
    private function upload(string $name, string $process, string $content, string $file = 'format.docx', bool $post = true)
    {
        $r = $this->api('POST', 'letter-templates', ['name' => $name, 'process' => $process, 'file_name' => $file, 'content' => base64_encode($content)]);
        if ($post && $r->status() === 201) {
            $this->assertSame('Draft', $r->json('data.status'));
            $this->api('POST', 'letter-templates/'.$r->json('data.id').'/post', ['version' => $r->json('data.version')])->assertOk()->assertJsonPath('data.status', 'Active');
        }

        return $r;
    }

    private function pcn(): int
    {
        $r = $this->api('POST', 'transactions', ['type' => '/employee_movement', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(),
            'data' => ['tipe_pcn' => 'promotion', 'tanggal_efektif' => '2026-12-01', 'tanggal_awal_lokasi_fisik' => '2026-12-01', 'after' => 'J2', 'deskripsi' => 'Promosi & <naik>']]);
        $this->assertSame(201, $r->status(), (string) $r->getContent());
        return $r->json('data.id');
    }

    public function test_a_format_is_checked_when_it_is_uploaded_and_lists_its_merge_fields(): void
    {
        $this->upload('Bad', 'PCN', 'not a word file')->assertStatus(422)->assertJson(['code' => 'FILE']);
        $this->upload('Unknown', 'Termination', $this->docx([['Dear {{full_name}}, {{new_job_title}}']]))->assertStatus(422)->assertJson(['code' => 'FIELDS'])
            ->assertJsonFragment(['message' => 'These merge fields are not known for Termination: {{new_job_title}}. See the list of merge fields.']);
        $this->upload('Wrong process', 'Holiday', $this->docx([['x']]))->assertStatus(422);

        $doc = $this->docx([['{{employee_no}}'], ['Kepada ', '{{full_', 'name}', '}'], ['{{ old_job_title }} → {{new_job_title}}']]);
        $r = $this->upload('PCN Promotion', 'PCN', $doc)->assertStatus(201);
        $this->assertSame(['employee_no', 'full_name', 'old_job_title', 'new_job_title'], $r->json('data.fields'));
        $this->assertSame([['PCN Promotion', 'PCN', 'Active', 0]], array_map(fn ($t) => [$t['name'], $t['process'], $t['status'], $t['printed']], $this->api('GET', 'letter-templates')->assertOk()->json('data')));
        $catalog = collect($this->api('GET', 'letter-templates/fields')->assertOk()->json('data'))->keyBy('process');
        $this->assertArrayHasKey('new_job_title', $catalog['PCN']['special']);
        $this->assertArrayHasKey('last_working_date', $catalog['Termination']['special']);
        $this->assertArrayHasKey('full_name', $catalog['New Hire']['common']);
        // the file is stored encrypted, not as it was uploaded
        $this->assertStringNotContainsString('{{employee_no}}', (string) file_get_contents(storage_path('hris-files/'.DB::connection('hris')->table('letter_templates')->value('storage_key'))));
        $this->assertSame($this->text($doc), $this->text(base64_decode($this->api('GET', 'letter-templates/'.$r->json('data.id'))->assertOk()->json('data.content'))));
    }

    public function test_a_pcn_prints_its_letter_filled_with_the_data_of_hris_and_a_used_format_cannot_be_deleted(): void
    {
        $id = $this->upload('PCN Promotion', 'PCN', $this->docx([['No ', '{{transaction_no}}'], ['Kepada ', '{{full_', 'name}', '}', ' (', '{{employee_no}}', ')'],
            ['{{ old_job_title }} → {{new_job_title}} di {{company}}, {{organization}}'], ['Efektif {{effective_date}}. {{description}}']]))->assertStatus(201)->json('data.id');
        $term = $this->upload('Resign', 'Termination', $this->docx([['{{full_name}}']]))->assertStatus(201)->json('data');
        $pcn = $this->pcn();

        $this->assertSame([$id], array_column($this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->assertOk()->json('data'), 'id'));
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $term['id']])->assertStatus(422)->assertJson(['code' => 'TEMPLATE']);
        $r = $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertOk();
        $this->assertSame('PCN Promotion - E1 - PCN 2026 0001.docx', $r->json('data.file_name'));
        $this->assertSame(['No PCN/2026/0001', 'Kepada Rina Contoh (E1)', 'Staff Admin → Supervisor Admin di PT Contoh, Finance', 'Efektif 1 Desember 2026. Promosi & <naik>'],
            $this->text(base64_decode($r->json('data.content'))));
        $this->assertSame(1, DB::connection('hris')->table('letter_prints')->where('template_id', $id)->count());
        $this->assertSame(1, $this->audit('Print', 'Success'));
        $this->assertNull(app(AuditService::class)->verify()['problem']);

        // an Inactive format is not offered
        $this->api('POST', "letter-templates/$id/status", ['status' => 'Inactive', 'version' => 2])->assertOk();
        $this->assertSame([], $this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->assertOk()->json('data'));
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertStatus(422);
        // a format never used is deleted
        $this->api('POST', 'letter-templates/'.$term['id'].'/delete', ['version' => 2])->assertOk();
        $this->assertSame([$id], array_column($this->api('GET', 'letter-templates')->json('data'), 'id'));
        // a format that printed letters is deleted too (the user, 05-12-2026): its prints stay, its Word file is removed
        $key = DB::connection('hris')->table('letter_templates')->where('id', $id)->value('storage_key');
        $this->assertFileExists(storage_path('hris-files/'.$key));
        $this->api('POST', "letter-templates/$id/delete", ['version' => 3])->assertOk()->assertJsonPath('data.printed', 1);
        $this->assertFileDoesNotExist(storage_path('hris-files/'.$key));
        $this->assertSame([], $this->api('GET', 'letter-templates')->json('data'));
        $this->assertSame(1, DB::connection('hris')->table('letter_prints')->where('template_id', $id)->count());
        $this->api('GET', "letter-templates/$id")->assertStatus(404);
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertStatus(404);
        $this->assertSame(2, $this->audit('Delete', 'Success'));
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }

    /** Remunerasi of an SK Mutasi (the user, 05-12-2026): the basic salary of the Salary Change saved with the PCN */
    public function test_a_pcn_letter_shows_the_salary_before_and_after_only_to_who_may_open_salary_changes(): void
    {
        $e = (int) DB::connection('hris')->table('employees')->where('employee_no', 'E1')->value('id');
        $this->salary($e, '6000000');
        $id = $this->upload('SK Mutasi', 'PCN', $this->docx([['Remunerasi {{old_salary}} → {{new_salary}}']]))->assertStatus(201)->json('data.id');
        $pcn = $this->pcn();
        // without a Salary Change the salary stays as it is
        $this->assertSame(['Remunerasi 6.000.000 → 6.000.000'], $this->text(base64_decode($this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertOk()->json('data.content'))));
        $this->api('POST', 'transactions', ['type' => '/trn_personal_salary', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(),
            'data' => ['tanggal_efektif' => '2026-12-01', 'upah_baru' => '7500000']])->assertStatus(201);
        $this->assertSame(['Remunerasi 6.000.000 → 7.500.000'], $this->text(base64_decode($this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertOk()->json('data.content'))));
        // a user who may open the PCN but not the Salary Changes gets no amounts
        $this->account('pcn', $this->group('PCN', 'Ordinary', ['/employee_movement' => []]));
        $this->signIn('pcn')->assertOk();
        $this->assertSame(['Remunerasi  → '], $this->text(base64_decode($this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertOk()->json('data.content'))));
    }

    /** Draft → Post → Active; Unpost only while it never printed (the user, 05-12-2026) */
    public function test_a_format_is_a_draft_until_it_is_posted(): void
    {
        $t = $this->upload('SK Mutasi', 'PCN', $this->docx([['{{full_name}}']]), 'format.docx', false)->assertStatus(201)->json('data');
        $this->assertSame(['Draft', 1], [$t['status'], $t['version']]);
        $pcn = $this->pcn();
        // a Draft is not offered and does not print, but it can be downloaded to be checked
        $this->assertSame([], $this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->json('data'));
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $t['id']])->assertStatus(422);
        $this->api('GET', 'letter-templates/'.$t['id'])->assertOk();
        $this->api('POST', 'letter-templates/'.$t['id'].'/status', ['status' => 'Active', 'version' => 1])->assertStatus(409)->assertJson(['code' => 'DRAFT']);
        $this->api('PUT', 'letter-templates/'.$t['id'], ['name' => 'SK Mutasi 2026', 'process' => 'PCN', 'version' => 1])->assertOk();
        $this->api('POST', 'letter-templates/'.$t['id'].'/unpost', ['version' => 2])->assertStatus(409)->assertJson(['code' => 'STATUS']);
        $this->api('POST', 'letter-templates/'.$t['id'].'/post', ['version' => 2])->assertOk()->assertJsonPath('data.status', 'Active');
        $this->assertSame(1, $this->audit('Post', 'Success'));
        // an Active format is not changed; Unpost brings it back while it never printed
        $this->api('PUT', 'letter-templates/'.$t['id'], ['name' => 'X', 'process' => 'PCN', 'version' => 3])->assertStatus(409)->assertJson(['code' => 'POSTED']);
        $this->api('POST', 'letter-templates/'.$t['id'].'/unpost', ['version' => 3])->assertOk()->assertJsonPath('data.status', 'Draft');
        $this->api('POST', 'letter-templates/'.$t['id'].'/post', ['version' => 4])->assertOk();
        $this->assertCount(1, $this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->json('data'));
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $t['id']])->assertOk();
        $this->api('POST', 'letter-templates/'.$t['id'].'/unpost', ['version' => 5])->assertStatus(409)->assertJson(['code' => 'IN_USE']);
        // the buttons Post and Unpost are rights of their own
        $this->account('editor', $this->group('ED', 'Ordinary', ['/letter_template' => ['Add', 'Edit']]));
        $this->signIn('editor')->assertOk();
        $d = $this->upload('Other', 'PCN', $this->docx([['x']]), 'format.docx', false)->assertStatus(201)->json('data');
        $this->api('POST', 'letter-templates/'.$d['id'].'/post', ['version' => 1])->assertStatus(403);
    }

    public function test_a_termination_prints_its_reason_and_dates(): void
    {
        $id = $this->upload('Resign', 'Termination', $this->docx([['{{full_name}} {{termination_reason}} {{last_working_date}} {{effective_date}}']]))->assertStatus(201)->json('data.id');
        $t = $this->api('POST', 'transactions', ['type' => '/employee_termination', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(), 'data' => [
            'tanggal_pengajuan' => '2026-11-01', 'kode_terminasi' => 'RSG', 'tanggal_efektif' => '2026-12-01', 'tanggal_kerja_terakhir' => '2026-11-30', 'hitung_pesangon' => 'No']])
            ->assertStatus(201)->json('data.id');
        $r = $this->api('POST', 'letters', ['transaction_id' => $t, 'template_id' => $id])->assertOk();
        $this->assertSame(['Rina Contoh Resign 30 November 2026 1 Desember 2026'], $this->text(base64_decode($r->json('data.content'))));
    }

    public function test_any_transaction_and_the_employee_data_print_letters(): void
    {
        $db = DB::connection('hris');
        foreach ([['/award_type', 'OSE', 'Outstanding Employee', []]] as [$c, $k, $n, $d]) {
            $db->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $n, 'data' => json_encode($d + ['kode' => $k, 'nama' => $n]), 'status' => 'Active', 'created_at' => HrisTime::now()]);
        }
        $catalog = collect($this->api('GET', 'letter-templates/fields')->assertOk()->json('data'))->keyBy('process');
        $this->assertArrayHasKey('kode_award', $catalog['Award']['special']);
        $this->assertArrayNotHasKey('Personnel Change Notice (PCN)', $catalog);
        $this->assertArrayHasKey('years_of_service', $catalog['Employee Data']['special']);
        $award = $this->upload('Piagam', 'Award', $this->docx([['{{full_name}}: {{kode_award}} {{tanggal_award}} {{hadiah}}']]))->assertStatus(201)->json('data.id');
        $skk = $this->upload('SKK', 'Employee Data', $this->docx([['{{full_name}} {{job_title}} sejak {{join_date}}']]))->assertStatus(201)->json('data.id');
        // two formats of one process are both offered (SK Mutasi, SK Promosi, ... under PCN)
        $this->upload('SKK English', 'Employee Data', $this->docx([['{{full_name}}']]))->assertStatus(201);

        $t = $this->api('POST', 'transactions', ['type' => '/award_entry', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(),
            'data' => ['tanggal_award' => '2026-11-20', 'kode_award' => 'OSE', 'hadiah' => 'Emas']]);
        $this->assertSame(201, $t->status(), (string) $t->getContent());
        $this->assertSame([$award], array_column($this->api('GET', 'letter-templates/choices', ['transaction_id' => $t->json('data.id')])->assertOk()->json('data'), 'id'));
        $r = $this->api('POST', 'letters', ['transaction_id' => $t->json('data.id'), 'template_id' => $award])->assertOk();
        $this->assertSame(['Rina Contoh: Outstanding Employee 20 November 2026 Emas'], $this->text(base64_decode($r->json('data.content'))));

        $this->assertCount(2, $this->api('GET', 'letter-templates/choices', ['employee_no' => 'E1'])->assertOk()->json('data'));
        $r = $this->api('POST', 'letters', ['employee_no' => 'E1', 'template_id' => $skk])->assertOk();
        $this->assertSame(['Rina Contoh Staff Admin sejak 1 Januari 2026'], $this->text(base64_decode($r->json('data.content'))));
        $this->assertSame(1, $db->table('letter_prints')->whereNull('transaction_id')->count());
        // a PCN has no format of the employee
        $this->api('POST', 'letters', ['transaction_id' => $this->pcn(), 'template_id' => $skk])->assertStatus(422);
    }

    public function test_a_format_without_merge_fields_gets_its_blanks_found_and_filled_as_the_user_chose(): void
    {
        $doc = $this->docx([['Nomor : ', '-------'], ['NIK :'], ['berlaku mulai tanggal ', '-----', ' dengan ketentuan'], ['Dikeluarkan di: ----']]);
        $r = $this->api('POST', 'letter-templates/detect', ['process' => 'PCN', 'content' => base64_encode($doc)])->assertOk();
        $this->assertSame([['Nomor', 'transaction_no'], ['NIK', 'employee_no'], ['berlaku mulai tanggal', 'effective_date'], ['Dikeluarkan di', '']],
            array_map(fn ($b) => [$b['label'], $b['suggest']], $r->json('data.blanks')));
        // the letter itself is shown, with a place for each blank (the user, 05-12-2026)
        $html = $r->json('data.html');
        $this->assertStringContainsString('>Nomor : <span class="lt-b" data-b="1"></span></p>', $html);
        $this->assertStringStartsWith('<div class="lt-doc" data-page="595.3,841.9,72,72,72,72,36">', $html);
        $this->assertStringContainsString('berlaku mulai tanggal <span class="lt-b" data-b="3"></span> dengan ketentuan', $html);
        // Preview with the names of the fields, then with a PCN: nothing is saved or printed
        $choice = [1 => 'transaction_no', 2 => 'employee_no', 3 => 'effective_date', 4 => ''];
        $p = $this->api('POST', 'letter-templates/preview', ['process' => 'PCN', 'content' => base64_encode($doc), 'blanks' => $choice])->assertOk();
        $this->assertStringContainsString('NIK : <mark class="lt-v">«', $p->json('data.html'));
        $pcn = $this->pcn();
        $p = $this->api('POST', 'letter-templates/preview', ['process' => 'PCN', 'content' => base64_encode($doc), 'blanks' => $choice, 'transaction_id' => $pcn])->assertOk();
        $this->assertStringContainsString('NIK : <mark class="lt-v">E1</mark>', $p->json('data.html'));
        $this->assertSame('NIK : E1', $this->text(base64_decode($p->json('data.content')))[1]);
        $this->api('POST', 'letter-templates/preview', ['process' => 'Termination', 'content' => base64_encode($doc), 'transaction_id' => $pcn])->assertStatus(422);
        // nothing is saved by the detection nor the preview
        $this->assertSame(0, DB::connection('hris')->table('letter_templates')->count());
        $this->assertSame(0, DB::connection('hris')->table('letter_prints')->count());
        $this->api('POST', 'letter-templates', ['name' => 'Bad', 'process' => 'PCN', 'file_name' => 'x.docx', 'content' => base64_encode($doc), 'blanks' => [1 => 'birth_place']])
            ->assertStatus(422)->assertJson(['code' => 'FIELDS']);
        $t = $this->api('POST', 'letter-templates', ['name' => 'SK', 'process' => 'PCN', 'file_name' => 'x.docx', 'content' => base64_encode($doc),
            'blanks' => [1 => 'transaction_no', 2 => 'employee_no', 3 => 'effective_date', 4 => '']])->assertStatus(201);
        $this->api('POST', 'letter-templates/'.$t->json('data.id').'/post', ['version' => 1])->assertOk();
        $this->assertSame(['transaction_no', 'employee_no', 'effective_date'], $t->json('data.fields'));
        $p = $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $t->json('data.id')])->assertOk();
        $this->assertSame(['Nomor : PCN/2026/0001', 'NIK : E1', 'berlaku mulai tanggal 1 Desember 2026 dengan ketentuan', 'Dikeluarkan di: ----'],
            $this->text(base64_decode($p->json('data.content'))));
    }

    /** Several letters of PCN (the user, 05-12-2026): a format may be for one PCN type; a PCN is offered those of its type and those of every type */
    public function test_a_format_of_one_pcn_type_is_offered_only_to_a_pcn_of_that_type(): void
    {
        $doc = base64_encode($this->docx([['{{full_name}}']]));
        $add = function (string $name, ?string $kind) use ($doc) {
            $r = $this->api('POST', 'letter-templates', ['name' => $name, 'process' => 'PCN', 'kind_code' => $kind, 'file_name' => 'x.docx', 'content' => $doc])->assertStatus(201);
            $this->api('POST', 'letter-templates/'.$r->json('data.id').'/post', ['version' => 1])->assertOk();

            return $r->json('data');
        };
        $this->api('POST', 'letter-templates', ['name' => 'Bad', 'process' => 'PCN', 'kind_code' => 'NOPE', 'file_name' => 'x.docx', 'content' => $doc])->assertStatus(422)->assertJson(['code' => 'KIND']);
        $promo = $add('SK Promosi', 'Promotion');
        $this->assertSame(['PCN005', 'Promotion'], [$promo['kind_code'], $promo['kind']]);
        $transfer = $add('SK Mutasi', 'PCN006');
        $all = $add('SK Umum', null);
        // a kind is only for a process that has kinds
        $this->assertNull($this->api('POST', 'letter-templates', ['name' => 'T', 'process' => 'Termination', 'kind_code' => 'PCN005', 'file_name' => 'x.docx', 'content' => $doc])->assertStatus(201)->json('data.kind_code'));
        $this->assertSame(['Promotion', 'Transfer'], array_column(collect($this->api('GET', 'letter-templates/fields')->json('data'))->firstWhere('process', 'PCN')['kinds'], 'name'));
        $pcn = $this->pcn();
        $this->assertSame([$promo['id'], $all['id']], array_column($this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->assertOk()->json('data'), 'id'));
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $transfer['id']])->assertStatus(422)->assertJson(['code' => 'TEMPLATE']);
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $promo['id']])->assertOk();
    }

    public function test_a_manual_numbering_takes_the_number_typed_by_the_user(): void
    {
        $this->api('PUT', 'policies/emp', ['version' => 0, 'data' => ['num' => ['pcn' => ['method' => 'Manual', 'fmt' => 'PCN/{YYYY}/', 'dig' => 4, 'reset' => 'Yearly']]]])->assertOk();
        $new = fn (?string $no) => $this->api('POST', 'transactions', ['type' => '/employee_movement', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(), 'number' => $no,
            'data' => ['tipe_pcn' => 'promotion', 'tanggal_efektif' => '2026-12-01', 'tanggal_awal_lokasi_fisik' => '2026-12-01', 'after' => 'J2']]);
        $new(null)->assertStatus(422)->assertJsonValidationErrors('number');
        $this->assertSame('SK-PCN/12/2026', $new('SK-PCN/12/2026')->assertStatus(201)->json('data.number'));
    }

    public function test_the_rights_of_the_menu_and_of_the_transaction_are_needed(): void
    {
        $id = $this->upload('PCN Promotion', 'PCN', $this->docx([['{{full_name}}']]))->assertStatus(201)->json('data.id');
        $pcn = $this->pcn();
        $this->account('viewer', $this->group('VIEW', 'Ordinary', ['/letter_template' => []]));
        $this->signIn('viewer')->assertOk();
        $this->api('GET', 'letter-templates')->assertOk();
        $this->upload('Other', 'PCN', $this->docx([['x']]))->assertStatus(403);
        $this->api('POST', "letter-templates/$id/delete", ['version' => 2])->assertStatus(403);
        // the letter of a PCN needs the rights to open the PCN
        $this->api('GET', 'letter-templates/choices', ['transaction_id' => $pcn])->assertStatus(403);
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertStatus(403);
        $this->account('pcn', $this->group('PCN', 'Ordinary', ['/employee_movement' => []]));
        $this->signIn('pcn')->assertOk();
        $this->api('GET', 'letter-templates')->assertStatus(403);
        $this->api('POST', 'letters', ['transaction_id' => $pcn, 'template_id' => $id])->assertOk();
    }
}
