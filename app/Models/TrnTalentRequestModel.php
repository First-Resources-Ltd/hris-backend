<?php

namespace App\Models;

use App\Models\Concerns\GeneratesMonthlyKode;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Table trn_talent_request (PTK, permintaan tenaga kerja) in the talent_recruitment database.
 * kode: PTK + YYYYMM + 4-digit monthly counter. Insert with createWithKode().
 * Department / location / job position are not stored: they come from the structure position.
 * Who approves is in trn_talent_request_approver (snapshot taken when the PTK is created).
 * There is no status column: state is canceled (canceled_at set), closed (closed_at set by api-portal-recruitment when a
 * candidate's onboarding is posted), approved (requiredApprovals() approvers approved) or pending.
 */
class TrnTalentRequestModel extends ParentModel
{
    use GeneratesMonthlyKode;

    public const KODE_PREFIX = 'PTK';
    public const REQUIRED_APPROVALS = 2;

    /**
     * Allowed values of the PTK form (Form PTK sheet "New (2)"), the same as api-portal-recruitment App\Support\TalentRequest.
     * Kinds of hire are not listed here: they are the rows of hr_master.mst_tipe_karyawan with is_ptk = 1 and aktif = 1 (set in HRIS).
     */
    public const NEED_REASONS = ['penggantian', 'posisi_baru'];
    public const NEED_CATEGORIES = ['penggantian', 'penambahan'];
    public const REPLACEMENT_REASONS = ['resign', 'promosi', 'mutasi', 'terminasi', 'pensiun'];
    public const EDUCATION_LEVELS = ['SMA/SMK', 'D1/D2/D3', 'D4/S1', 'S2/S3'];
    public const MARITAL_STATUSES = ['menikah', 'lajang', 'tidak_ditentukan'];
    public const LANGUAGES = ['English', 'Mandarin', 'Indonesia'];
    public const LANGUAGE_LEVELS = ['tidak_perlu', 'dasar', 'menengah', 'mahir'];

    /** One PTK asks for one person (one empty seat), as in api-portal-recruitment. */
    public const HEADCOUNT = 1;

    protected $primaryKey = 'kode';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'kode', 'id_struktur_organisasi_detail', 'kode_perusahaan', 'tanggal_dibutuhkan', 'kategori_kebutuhan', 'alasan_permohonan',
        'jumlah_kebutuhan', 'jumlah_approver', 'posisi_magang', 'aktif', 'canceled_by', 'canceled_at', 'created_by', 'updated_by',
        // Form PTK sections A (request details), B (scope of work) and C (competencies)
        'kode_tipe_karyawan', 'durasi_bulan', 'alasan_kebutuhan', 'nik_digantikan', 'keterangan_penggantian',
        'tanggal_terakhir_bekerja', 'is_dianggarkan', 'is_rahasia', 'is_diiklankan', 'deskripsi_pekerjaan',
        'kompetensi_wajib', 'kompetensi_tambahan', 'pendidikan_minimum', 'jurusan', 'pengalaman_minimum_tahun',
        'status_pernikahan', 'usia_min', 'usia_maks', 'preferensi_industri', 'preferensi_wilayah',
        'preferensi_perusahaan_universitas', 'informasi_lain',
        // OD's verification after the approvals (set by api-portal-recruitment, read here)
        'od_status', 'od_at', 'od_by', 'od_catatan',
    ];

    protected $casts = [
        'tanggal_dibutuhkan' => 'date',
        'jumlah_kebutuhan' => 'integer',
        'jumlah_approver' => 'integer',
        'aktif' => 'boolean',
        'canceled_at' => 'datetime',
        'closed_at' => 'datetime',
        'od_at' => 'datetime',
        'tanggal_terakhir_bekerja' => 'date',
        'durasi_bulan' => 'integer',
        'is_dianggarkan' => 'boolean',
        'is_rahasia' => 'boolean',
        'is_diiklankan' => 'boolean',
        'pengalaman_minimum_tahun' => 'float',
        'usia_min' => 'integer',
        'usia_maks' => 'integer',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->talent_recruitment . "trn_talent_request";
    }

    public function approvers(): HasMany
    {
        return $this->hasMany(TrnTalentRequestApproverModel::class, 'kode_talent_request', 'kode');
    }

    public function approvalCount(): int
    {
        return $this->approvers->whereNotNull('approved_at')->count();
    }

    /**
     * Approvals this PTK needs. A PTK created under the per-company rule stores the number in jumlah_approver (all its
     * approvers must approve). An older PTK has none stored: all its approvers, never more than REQUIRED_APPROVALS (older ones
     * may list more approvers: any REQUIRED_APPROVALS of them, as before).
     */
    public function requiredApprovals(): int
    {
        if ($this->jumlah_approver !== null) return max(1, (int)$this->jumlah_approver);
        return max(1, min(self::REQUIRED_APPROVALS, $this->approvers->count()));
    }

    /** SQL of [approved] / [required] approvals of the PTK row of [$table], for scopes and api-portal-recruitment. */
    public static function approvalCountSql(string $table, bool $approvedOnly): string
    {
        $approver = (new TrnTalentRequestApproverModel())->getTable();
        return "(SELECT COUNT(*) FROM $approver ap WHERE ap.kode_talent_request = $table.kode" . ($approvedOnly ? ' AND ap.approved_at IS NOT NULL' : '') . ')';
    }

    /** pending, approved, closed or canceled. Uses the approvers relation (eager load it to avoid a query per PTK). */
    protected function state(): Attribute
    {
        return Attribute::get(fn() => match (true) {
            $this->canceled_at !== null => 'canceled',
            $this->closed_at !== null => 'closed',
            $this->approvalCount() >= $this->requiredApprovals() => 'approved',
            default => 'pending',
        });
    }

    /** pending / approved / closed / canceled, the same rule as the state attribute (null: no filter). */
    public function scopeInState($query, ?string $state)
    {
        $table = $query->getModel()->getTable();
        $approved = self::approvalCountSql($table, true);
        // same rule as requiredApprovals(): the stored number, else the older cap
        $required = "COALESCE($table.jumlah_approver, GREATEST(1, LEAST(" . self::REQUIRED_APPROVALS . ', ' . self::approvalCountSql($table, false) . ')))';

        return match ($state) {
            'pending' => $query->whereNull('canceled_at')->whereNull('closed_at')->whereRaw("$approved < $required"),
            'approved' => $query->whereNull('canceled_at')->whereNull('closed_at')->whereRaw("$approved >= $required"),
            'closed' => $query->whereNull('canceled_at')->whereNotNull('closed_at'),
            'canceled' => $query->whereNotNull('canceled_at'),
            default => $query,
        };
    }

    public function struktur_organisasi_detail(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasiDetailModel::class, 'id_struktur_organisasi_detail', 'id');
    }

    /** Eager load with: with('struktur_organisasi_detail.trn_posisi.trn_department.department') (or .lokasi / trn_posisi.posisi). */
    protected function department(): Attribute
    {
        return Attribute::get(fn() => $this->struktur_organisasi_detail?->trn_posisi?->trn_department?->department);
    }

    protected function lokasi(): Attribute
    {
        return Attribute::get(fn() => $this->struktur_organisasi_detail?->trn_posisi?->trn_department?->lokasi);
    }

    protected function posisi(): Attribute
    {
        return Attribute::get(fn() => $this->struktur_organisasi_detail?->trn_posisi?->posisi);
    }

    public function canceled_by_biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'canceled_by', 'nik');
    }

    public function od_by_biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'od_by', 'nik');
    }

    /**
     * OD's verification in HRIS (UAT 2026-11-30), after every approver approved: {status: waiting|verified|rejected, nik, nama, at,
     * catatan}. null while the PTK waits for its approvers, or when it ended before OD decided. A reject also cancels the PTK
     * (canceled_at / canceled_by = OD), so its state is canceled. Uses od_by_biodata (eager load it).
     */
    public function odVerification(): ?array
    {
        if ($this->od_status === null) {
            return $this->state === 'approved'
                ? ['status' => 'waiting', 'nik' => null, 'nama' => null, 'at' => null, 'catatan' => null]
                : null;
        }

        return [
            'status' => $this->od_status,
            'nik' => $this->od_by,
            'nama' => $this->od_by_biodata?->nama,
            'at' => $this->od_at?->format('Y-m-d H:i:s'),
            'catatan' => $this->od_catatan,
        ];
    }

    /** Languages the PTK asks for (trn_talent_request_bahasa), with written and spoken level. */
    public function bahasa(): HasMany
    {
        return $this->hasMany(TrnTalentRequestBahasaModel::class, 'kode_talent_request', 'kode');
    }

    public function tipe_karyawan(): BelongsTo
    {
        return $this->belongsTo(TipeKaryawanModel::class, 'kode_tipe_karyawan', 'kode');
    }

    /** The company the hire joins: the replaced person's for a replacement, empty for a new seat (chosen at the offering). */
    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(PerusahaanModel::class, 'kode_perusahaan', 'kode');
    }

    /**
     * The company of employee $nik on $date (their company history row covering that day, else their latest one): what a
     * replacement PTK keeps as kode_perusahaan. null when they have no company history.
     */
    public static function companyOf(?string $nik, ?string $date = null): ?string
    {
        if (!$nik) return null;
        $hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
        $query = fn() => DB::table("{$hr_trn}trn_riwayat_detail_perusahaan as r")
            ->join("{$hr_trn}trn_detail_perusahaan as d", 'd.id', '=', 'r.id_detail_perusahaan')
            ->where('r.nik', $nik)->orderByDesc('r.tanggal_awal')->orderByDesc('r.id');
        $day = $date ? substr($date, 0, 10) : null;

        return ($day ? $query()->where('r.tanggal_awal', '<=', $day)->where(fn($q) => $q->whereNull('r.tanggal_akhir')->orWhere('r.tanggal_akhir', '>=', $day))->value('d.kode_perusahaan') : null)
            ?? $query()->value('d.kode_perusahaan');
    }

    /** Replacement: the holder being replaced. */
    public function digantikan_biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik_digantikan', 'nik');
    }

    public function created_by_biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
    }

    public function updated_by_biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'updated_by', 'nik');
    }
}
