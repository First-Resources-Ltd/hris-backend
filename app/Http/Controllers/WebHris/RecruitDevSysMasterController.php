<?php

namespace App\Http\Controllers\WebHris;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Recruitment configuration masters of the new web-hris (Recruitment › Configuration). One set of endpoints for
 * every master: GET/POST/PUT/DELETE rds/master/{name}. Each master is described in DEFS: the table, its key, the
 * columns a client may write (with their rules) and the tables that still use a row (a used row is not deleted).
 *
 * Column rule: 's:N' text up to N chars, 'text' long text, 'b' flag 0/1, 'i' whole number, 'd' decimal,
 * 'e:a,b' one of the values; a leading '!' means required.
 */
class RecruitDevSysMasterController extends RecruitDevSysBaseController
{
    /** @var array<string, array<string, mixed>> */
    private const DEFS = [
        'interview_competency' => [
            'table' => 'mst_interview_kriteria', 'key' => 'id', 'auto' => 'increment',
            'cols' => ['header' => '!s:100', 'subheader' => 's:100', 'deskripsi' => 'text', 'aktif' => 'b'],
            'used' => [['mst_interview_template_kriteria', 'id_kriteria'], ['trn_interview_score', 'kode_kriteria']],
        ],
        'rejection_reason' => [
            'table' => 'mst_alasan', 'key' => 'kode', 'auto' => null,
            'cols' => ['nama' => '!s:100', 'kategori' => '!e:umum,offering', 'aktif' => 'b'],
            'used' => [['trn_candidate_step', 'kode_alasan'], ['trn_candidate', 'kode_alasan_withdraw'], ['trn_candidate_history', 'kode_alasan'],
                ['trn_talent_pool', 'kode_alasan'], ['trn_onboarding', 'kode_alasan'], ['trn_talent_request', 'kode_alasan_cancel'], ['trn_offering_proposal_history', 'kode_alasan']],
        ],
        'mcu_lab' => [
            'table' => 'mst_lab', 'key' => 'kode', 'auto' => ['LAB', 3],
            'cols' => ['nama' => '!s:100', 'alamat' => '!text', 'telp' => 's:50', 'aktif' => 'b'],
            'used' => [['trn_mcu', 'kode_lab']],
        ],
        'document' => [
            'table' => 'mst_dokumen', 'key' => 'kode', 'auto' => null,
            'cols' => ['nama' => '!s:100', 'deskripsi' => 'text', 'syarat' => '!e:selalu,berpengalaman,menikah,manual', 'aktif' => 'b'],
            'used' => [['trn_document_administration_item', 'kode_dokumen']],
        ],
        'relationship' => [
            'table' => 'mst_hubungan', 'key' => 'kode', 'auto' => null,
            'cols' => ['nama' => '!s:100', 'aktif' => 'b'],
            'used' => [['trn_candidate_family', 'kode_hubungan'], ['trn_candidate_reference', 'kode_hubungan'],
                ['trn_candidate_detail', 'kode_hubungan_kerabat'], ['trn_candidate_detail', 'darurat_kode_hubungan']],
        ],
        'candidate_source' => [
            'table' => 'mst_sumber_kandidat', 'key' => 'kode', 'auto' => null,
            'cols' => ['nama' => '!s:100', 'tampil_di_portal' => 'b', 'urutan' => 'i', 'aktif' => 'b'],
            'used' => [['trn_applied_candidate', 'kode_sumber_kandidat'], ['trn_candidate', 'kode_sumber_kandidat']],
        ],
        'recruitment_cost' => [
            'table' => 'mst_recruitment_cost', 'key' => 'kode', 'auto' => ['RCO', 3],
            'cols' => ['nama' => '!s:150', 'tipe' => '!e:alat_kerja,kandidat', 'is_wajib' => 'b',
                'input_proses' => 'e:screening,interview,technical_test,psychotest,offering,mcu,onboarding', 'aktif' => 'b'],
            'used' => [['trn_candidate_cost', 'kode_recruitment_cost']],
        ],
        'form_template' => [
            'table' => 'mst_recruitment_form_template', 'key' => 'kode', 'auto' => ['RFT', 3],
            'cols' => ['nama' => '!s:150', 'deskripsi' => 'text', 'aktif' => 'b'],
            'used' => [['mst_recruitment_template', 'kode_form_template'], ['mst_recruitment_form', 'kode_form_template']],
        ],
        'recruitment_template' => [
            'table' => 'mst_recruitment_template', 'key' => 'kode', 'auto' => ['RTP', 3],
            'cols' => ['nama' => '!s:150', 'kode_form_template' => 's:10', 'aktif' => 'b'],
            'used' => [['trn_talent_request', 'kode_recruitment_template'], ['trn_candidate', 'kode_recruitment_template']],
            'children' => [['mst_recruitment_template_step_form', 'kode_template'], ['mst_recruitment_template_step', 'kode_template'], ['mst_recruitment_template_recruiter', 'kode_template']],
        ],
        'interview_template' => [
            'table' => 'mst_interview_template', 'key' => 'id', 'auto' => 'increment',
            'cols' => ['nama' => '!s:150', 'skor_min' => '!i', 'skor_max' => '!i', 'batas_lanjut' => 'd', 'batas_pertimbangkan' => 'd', 'min_karakter_catatan' => 'i'],
            'used' => [],
            'children' => [['mst_interview_template_kriteria', 'id_template'], ['mst_interview_template_ptk', 'id_template'], ['mst_interview_template_recruiter', 'id_template']],
        ],
        'mcu_template' => [
            'table' => 'mst_mcu_template', 'key' => 'id', 'auto' => 'increment',
            'cols' => ['nama' => '!s:150'],
            'used' => [],
            'children' => [['mst_mcu_template_item', 'id_template'], ['mst_mcu_template_ptk', 'id_template'], ['mst_mcu_template_recruiter', 'id_template']],
        ],
        'recruitment_sla' => [
            'table' => 'mst_recruitment_sla', 'key' => 'id', 'auto' => 'none',
            'cols' => ['lead_time_ptk' => '!i'],
            'used' => [],
        ],
    ];

    /** GET rds/master/{name}: every row of the master, with the counts the screen shows. */
    public function index(Request $request, string $name): void
    {
        $this->respond(function () use ($name): array {
            if ($name === 'company_letter') {
                return ['message' => 'OK', 'data' => $this->companyLetters()];
            }
            $def = $this->def($name);

            return ['message' => 'OK', 'data' => $this->listQuery($name, $def)->get()->all()];
        });
    }

    /** POST rds/master/{name}: a new row. The key is generated for masters with a running code. */
    public function store(Request $request, string $name): void
    {
        $this->respond(function () use ($request, $name): array {
            $def = $this->def($name);
            if ($def['auto'] === 'none') {
                throw new HttpException(405, 'Rows of this master cannot be added here');
            }
            $input = $request->all();
            $row = $this->values($def, $input, false);
            $nik = $this->actor($request);
            $key = $def['key'];
            if (is_array($def['auto'])) {
                $row[$key] = $this->nextCode('rec', $def['table'], $key, $def['auto'][0], $def['auto'][1]);
            } elseif ($def['auto'] === null) {
                $code = $this->required($input, $key, 'Code');
                if (strlen($code) > 10) {
                    throw ValidationException::withMessages([$key => 'Code may not be longer than 10 characters']);
                }
                if ($this->q('rec', $def['table'])->where($key, $code)->exists()) {
                    throw new HttpException(409, "Code $code already exists");
                }
                $row[$key] = $code;
            }
            if (!array_key_exists('aktif', $row) && array_key_exists('aktif', $def['cols'])) {
                $row['aktif'] = 1;
            }
            $now = $this->now();
            $row += ['created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik];
            $id = $this->q('rec', $def['table'])->insertGetId($row);
            $keyValue = $def['auto'] === 'increment' ? $id : $row[$key];

            return ['message' => 'Data saved successfully', 'data' => [$key => $keyValue]];
        });
    }

    /** PUT rds/master/{name}: {key, columns...}; only the columns sent are changed. */
    public function update(Request $request, string $name): void
    {
        $this->respond(function () use ($request, $name): array {
            $input = $request->all();
            if ($name === 'company_letter') {
                return $this->saveCompanyLetter($input, $this->actor($request));
            }
            $def = $this->def($name);
            $key = $def['key'];
            $keyValue = $this->required($input, $key, 'Key');
            $query = $this->q('rec', $def['table'])->where($key, $keyValue);
            if (!(clone $query)->exists()) {
                throw new HttpException(404, 'Data not found');
            }
            $row = $this->values($def, $input, true);
            $row['updated_at'] = $this->now();
            $row['updated_by'] = $this->actor($request);
            $query->update($row);

            return ['message' => 'Data updated successfully'];
        });
    }

    /** DELETE rds/master/{name}: {key}. Refused while a transaction still uses the row. */
    public function destroy(Request $request, string $name): void
    {
        $this->respond(function () use ($request, $name): array {
            $def = $this->def($name);
            if ($def['auto'] === 'none') {
                throw new HttpException(405, 'Rows of this master cannot be deleted here');
            }
            $key = $def['key'];
            $keyValue = $this->required($request->all(), $key, 'Key');
            if (!$this->q('rec', $def['table'])->where($key, $keyValue)->exists()) {
                throw new HttpException(404, 'Data not found');
            }
            foreach ($def['used'] as [$table, $column]) {
                if ($this->q('rec', $table)->where($column, $keyValue)->exists()) {
                    throw new HttpException(409, "This data is still used in $table and cannot be deleted. Set it to inactive instead.");
                }
            }
            foreach ($def['children'] ?? [] as [$table, $column]) {
                if ($table === 'mst_interview_template_ptk' || $table === 'mst_mcu_template_ptk') {
                    if ($this->q('rec', $table)->where($column, $keyValue)->exists()) {
                        throw new HttpException(409, 'This template is still assigned to a PTK and cannot be deleted.');
                    }
                }
            }
            foreach ($def['children'] ?? [] as [$table, $column]) {
                $this->q('rec', $table)->where($column, $keyValue)->delete();
            }
            $this->q('rec', $def['table'])->where($key, $keyValue)->delete();

            return ['message' => 'Data deleted successfully'];
        });
    }

    /** @return array<string, mixed> */
    private function def(string $name): array
    {
        if (!isset(self::DEFS[$name])) {
            throw new HttpException(404, "Unknown master $name");
        }

        return self::DEFS[$name];
    }

    /**
     * The writable columns of the input, checked against the rules of the master.
     *
     * @param array<string, mixed> $def
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function values(array $def, array $input, bool $partial): array
    {
        $out = [];
        foreach ($def['cols'] as $column => $rule) {
            $required = str_starts_with($rule, '!');
            $rule = ltrim($rule, '!');
            if (!array_key_exists($column, $input)) {
                if ($required && !$partial) {
                    throw ValidationException::withMessages([$column => "$column is required"]);
                }
                continue;
            }
            $value = $input[$column];
            $text = $this->str($value);
            if ($text === '') {
                if ($required) {
                    throw ValidationException::withMessages([$column => "$column is required"]);
                }
                $out[$column] = $rule === 'b' ? 0 : null;
                continue;
            }
            if ($rule === 'b') {
                $out[$column] = in_array(strtolower($text), ['1', 'true', 'yes', 'y', 'active'], true) ? 1 : 0;
            } elseif ($rule === 'i' || $rule === 'd') {
                if (!is_numeric($text)) {
                    throw ValidationException::withMessages([$column => "$column must be a number"]);
                }
                $out[$column] = $rule === 'i' ? (int) $text : (float) $text;
            } elseif (str_starts_with($rule, 'e:')) {
                $allowed = explode(',', substr($rule, 2));
                if (!in_array($text, $allowed, true)) {
                    throw ValidationException::withMessages([$column => "$column must be one of: " . implode(', ', $allowed)]);
                }
                $out[$column] = $text;
            } elseif (str_starts_with($rule, 's:')) {
                $max = (int) substr($rule, 2);
                if (mb_strlen($text) > $max) {
                    throw ValidationException::withMessages([$column => "$column may not be longer than $max characters"]);
                }
                $out[$column] = $text;
            } else {
                $out[$column] = $text;
            }
        }
        if (isset($out['skor_min'], $out['skor_max']) && $out['skor_min'] >= $out['skor_max']) {
            throw ValidationException::withMessages(['skor_max' => 'The highest score must be above the lowest score']);
        }

        return $out;
    }

    /** @param array<string, mixed> $def */
    private function listQuery(string $name, array $def): Builder
    {
        $table = $def['table'];
        $query = $this->q('rec', $table, 'm')->select('m.*')->orderBy('m.' . $def['key']);
        $count = fn (string $child, string $column, string $parent): string => '(select count(*) from ' . $this->t('rec', $child) . " c where c.$column = m.$parent)";

        if ($name === 'form_template') {
            $query->selectRaw($count('mst_recruitment_form', 'kode_form_template', 'kode') . ' as jumlah_form')
                ->selectRaw($count('mst_recruitment_template', 'kode_form_template', 'kode') . ' as jumlah_recruitment_template')
                ->selectRaw('exists(select 1 from ' . $this->t('rec', 'mst_recruitment_template') . ' rt join ' . $this->t('rec', 'trn_talent_request')
                    . ' tr on tr.kode_recruitment_template = rt.kode where rt.kode_form_template = m.kode) as is_frozen');
        } elseif ($name === 'recruitment_template') {
            $query->leftJoin($this->t('rec', 'mst_recruitment_form_template') . ' as ft', 'ft.kode', '=', 'm.kode_form_template')
                ->addSelect('ft.nama as nama_form_template')
                ->selectRaw($count('mst_recruitment_template_recruiter', 'kode_template', 'kode') . ' as jumlah_recruiter')
                ->selectRaw($count('trn_talent_request', 'kode_recruitment_template', 'kode') . ' as jumlah_ptk')
                ->selectRaw('(select group_concat(s.tahapan order by s.urutan separator \',\') from ' . $this->t('rec', 'mst_recruitment_template_step') . ' s where s.kode_template = m.kode) as tahapan');
        } elseif ($name === 'interview_template') {
            $query->selectRaw($count('mst_interview_template_ptk', 'id_template', 'id') . ' as jumlah_ptk')
                ->selectRaw($count('mst_interview_template_recruiter', 'id_template', 'id') . ' as jumlah_recruiter')
                ->selectRaw($count('mst_interview_template_kriteria', 'id_template', 'id') . ' as jumlah_kriteria');
        } elseif ($name === 'mcu_template') {
            $query->selectRaw($count('mst_mcu_template_ptk', 'id_template', 'id') . ' as jumlah_ptk')
                ->selectRaw($count('mst_mcu_template_recruiter', 'id_template', 'id') . ' as jumlah_recruiter')
                ->selectRaw($count('mst_mcu_template_item', 'id_template', 'id') . ' as jumlah_item');
        } elseif ($name === 'recruitment_sla') {
            $query->leftJoin($this->t('mst', 'mst_lokasi') . ' as l', 'l.kode', '=', 'm.lokasi')->addSelect('l.nama as nama_lokasi');
        }

        return $query;
    }

    /** @return array<int, mixed> Every company with its letter data (null columns when it has no row yet). */
    private function companyLetters(): array
    {
        return $this->q('mst', 'mst_perusahaan', 'p')
            ->leftJoin($this->t('rec', 'mst_surat_perusahaan') . ' as s', 's.kode_perusahaan', '=', 'p.kode')
            ->orderBy('p.kode')
            ->select('p.kode as kode_perusahaan', 'p.nama as nama_perusahaan', 'p.aktif', 's.alamat', 's.no_kontak', 's.nama_recruitment_manager',
                DB::raw('(s.kop is not null and s.kop <> \'\') as has_kop'), 's.created_at', 's.updated_at', 's.updated_by')
            ->get()->all();
    }

    /**
     * PUT rds/master/company_letter: {kode_perusahaan, alamat?, no_kontak?, nama_recruitment_manager?}; creates the row of a
     * company that has none. The letterhead (kop) is not changed here.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function saveCompanyLetter(array $input, string $nik): array
    {
        $kode = $this->required($input, 'kode_perusahaan', 'Company');
        if (!$this->q('mst', 'mst_perusahaan')->where('kode', $kode)->exists()) {
            throw new HttpException(404, 'Company not found');
        }
        $row = [];
        foreach (['alamat' => 0, 'no_kontak' => 50, 'nama_recruitment_manager' => 100] as $column => $max) {
            if (!array_key_exists($column, $input)) {
                continue;
            }
            $value = $this->str($input[$column]);
            if ($max > 0 && mb_strlen($value) > $max) {
                throw ValidationException::withMessages([$column => "$column may not be longer than $max characters"]);
            }
            $row[$column] = $value === '' ? null : $value;
        }
        $now = $this->now();
        $query = $this->q('rec', 'mst_surat_perusahaan')->where('kode_perusahaan', $kode);
        if ((clone $query)->exists()) {
            $query->update($row + ['updated_at' => $now, 'updated_by' => $nik]);
        } else {
            $this->q('rec', 'mst_surat_perusahaan')->insert($row + ['kode_perusahaan' => $kode, 'created_at' => $now, 'created_by' => $nik, 'updated_at' => $now, 'updated_by' => $nik]);
        }

        return ['message' => 'Data updated successfully'];
    }
}
