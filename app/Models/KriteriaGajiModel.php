<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;
use ReflectionClass;
use Throwable;

## Header has a period tanggal_awal - tanggal_akhir (empty tanggal_akhir = no end), see BerlakuTrait
## One komponen gaji can have more than one header as long as their periods don't overlap
class KriteriaGajiModel extends ParentModel
{
    use BerlakuTrait;

    ## [table name without database => model class], built once per request by model_of_table
    private static $table_models = null;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_kriteria_gaji";
    }

    public function komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(KomponenGajiModel::class, 'kode_komponen_gaji', 'kode');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(KriteriaGajiDetailModel::class, 'id_kriteria_gaji', 'id');
    }

    ## Upah by criteria of an employee, returns every matched detail as [['kode_komponen_gaji', 'upah', 'prorate'], ...]
    ## One komponen gaji can be matched more than once when it has more than one header
    ## $input is the employee criteria keyed by the header's input_referensi, e.g. ['kode_lokasi' => 'SS37', 'kode_tipe_karyawan' => 'PMN']
    ## nilai of the employee is built in the order of the header's input_referensi, then matched exactly to the detail nilai
    ## Header whose tabel_referensi and input_referensi don't have the same count, or a criteria the employee doesn't have, is skipped
    ## Only headers whose period covers $tanggal are used, e.g. the effective date of the salary; null or an invalid date uses today
    public static function upah_by_kriteria(array $kode_komponen_gaji, array $input, ?string $tanggal): array
    {
        $headers = self::whereIn('kode_komponen_gaji', $kode_komponen_gaji)->where('aktif', 1)->berlaku(self::tanggal_or_today($tanggal))->orderBy('id')->get();

        $nilai_by_header = [];
        foreach ($headers as $header) {
            $tables = self::split_kriteria($header->tabel_referensi);
            $inputs = self::split_kriteria($header->input_referensi);
            if (count($tables) !== count($inputs)) continue;

            $nilai = [];
            foreach ($inputs as $key) {
                if (!isset($input[$key]) || !is_scalar($input[$key]) || trim($input[$key]) === '') continue 2;

                $nilai[] = trim($input[$key]);
            }

            $nilai_by_header[$header->id] = implode(';', $nilai);
        }

        if (empty($nilai_by_header)) return [];

        $details = KriteriaGajiDetailModel::with('kriteria_gaji')->where(function ($query) use ($nilai_by_header) {
            foreach ($nilai_by_header as $id => $nilai) {
                $query->orWhere(function ($query) use ($id, $nilai) {
                    $query->where('id_kriteria_gaji', $id)->where('nilai', $nilai);
                });
            }
        })->where('aktif', 1)->orderBy('id_kriteria_gaji')->orderBy('id')->get();

        $upah = [];
        foreach ($details as $detail) {
            $upah[] = [
                "kode_komponen_gaji" => $detail->kriteria_gaji->kode_komponen_gaji,
                "upah" => $detail->upah,
                "prorate" => $detail->kriteria_gaji->prorate,
            ];
        }

        return $upah;
    }

    ## The kode komponen gaji (out of $kode_komponen_gaji) that have an active criteria header valid on $tanggal; null or an invalid date uses today
    public static function kode_berlaku(array $kode_komponen_gaji, ?string $tanggal): array
    {
        return self::whereIn('kode_komponen_gaji', $kode_komponen_gaji)->where('aktif', 1)->berlaku(self::tanggal_or_today($tanggal))
            ->pluck('kode_komponen_gaji')->unique()->values()->all();
    }

    ## Another header of the same komponen gaji whose period overlaps tanggal_awal - tanggal_akhir, null when there is none
    ## Empty tanggal_akhir means no end, so it overlaps every later period
    public static function overlapping_period(string $kode_komponen_gaji, string $tanggal_awal, ?string $tanggal_akhir, ?int $except_id): ?self
    {
        return self::where('kode_komponen_gaji', $kode_komponen_gaji)
            ->when(isset($except_id), function ($query) use ($except_id) {
                $query->where('id', '!=', $except_id);
            })
            ->berlakuAntara($tanggal_awal, $tanggal_akhir ?? '2999-12-31')
            ->orderBy('tanggal_awal')
            ->first();
    }

    ## $tanggal as Y-m-d when it's a valid date, otherwise today
    private static function tanggal_or_today(?string $tanggal): string
    {
        if (isset($tanggal) && preg_match('/^\d{4}-\d{2}-\d{2}/', $tanggal)) {
            $date = Carbon::createFromFormat('Y-m-d', substr($tanggal, 0, 10));
            if ($date && $date->format('Y-m-d') === substr($tanggal, 0, 10)) {
                return $date->format('Y-m-d');
            }
        }

        return Carbon::now('Asia/Jakarta')->toDateString();
    }

    ## Nama of the given kode in a criteria table, [kode => nama]
    ## The table is looked up through its model, kode is matched to the model's primary key
    ## Table without a model, or without a nama column, returns no nama
    public static function nama_by_kode(string $table, array $kode): array
    {
        $model_class = self::model_of_table($table);
        if (!$model_class || empty($kode)) return [];

        $model = new $model_class();
        $key = $model->getKeyName();

        try {
            return $model_class::whereIn($key, array_unique($kode))->pluck('nama', $key)->toArray();
        } catch (Throwable $e) {
            return [];
        }
    }

    ## Kode that exist in a criteria table, [lowercase kode => kode as stored], or null when the table has no model
    ## kode is matched to the model's primary key, same as nama_by_kode
    public static function kode_of_table(string $table, array $kode): ?array
    {
        $model_class = self::model_of_table($table);
        if (!$model_class) return null;
        if (empty($kode)) return [];

        $key = (new $model_class())->getKeyName();

        $result = [];
        foreach ($model_class::whereIn($key, array_unique($kode))->pluck($key) as $stored) {
            $result[strtolower($stored)] = $stored;
        }

        return $result;
    }

    ## Model class of a table name without database, e.g. mst_lokasi -> App\Models\LokasiModel
    ## Every model in app/Models is read once, the table name is taken from the model itself so the database prefix doesn't matter
    public static function model_of_table(string $table): ?string
    {
        if (self::$table_models === null) {
            self::$table_models = [];

            foreach (glob(app_path('Models/*.php')) as $file) {
                $class = __NAMESPACE__ . '\\' . basename($file, '.php');

                try {
                    $reflection = new ReflectionClass($class);
                    if (!$reflection->isSubclassOf(Model::class) || $reflection->isAbstract()) continue;

                    $model_table = (new $class())->getTable();
                    $pos = strrpos($model_table, '.');
                    $model_table = $pos === false ? $model_table : substr($model_table, $pos + 1);

                    self::$table_models[$model_table] ??= $class;
                } catch (Throwable $e) {
                    continue;
                }
            }
        }

        return self::$table_models[$table] ?? null;
    }

    ## Criteria table searched from an input_referensi, e.g. kode_tipe_karyawan -> mst_tipe_karyawan, kode_lokasi_fisik -> mst_lokasi
    ## kode_ is dropped, then the last word is dropped until a table with a model is found, null when none
    public static function table_of_input(string $input): ?string
    {
        $parts = explode('_', preg_replace('/^kode_/', '', strtolower(trim($input))));

        while (!empty($parts)) {
            $table = 'mst_' . implode('_', $parts);
            if (self::model_of_table($table)) return $table;

            array_pop($parts);
        }

        return null;
    }

    ## Split a ; separated value (tabel_referensi, input_referensi of the header or nilai of the detail) into its parts
    public static function split_kriteria(?string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(';', $value ?? '')), fn($part) => $part !== ''));
    }
}
