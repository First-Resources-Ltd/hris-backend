<?php

namespace App\Http\Controllers;

// use Illuminate\Http\Request;
use App\Exceptions\PenomoranException;
use App\Http\Controllers\Controller as Controller;
// use Illuminate\Support\Facades\Auth;
use App\Models\BiodataModel;
use App\Models\PenomoranModel;
use App\Models\PersonalAccessTokenModel;
use App\Models\Roles00EmployeeModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use ZipArchive;

// use Illuminate\Support\Facades\Log;

class BaseController extends Controller
{
    protected $tz;

    public $db_prefix;

    public $db_hr_master;

    public $db_hr_transaksi;

    protected $utc_format;

    protected $utc_format_micro;

    protected $encoding;

    public $vtt_base_url;

    public $minimumJobLevel;

    public $defaultPassword;

    public $defaultPerPagePagination;

    protected $user_filtered;

    protected $allowed_app;

    public $minPasswordLength;

    public function __construct()
    {
        $this->encoding = 'utf-8';
        $this->utc_format = 'Y-m-d H:i:s\Z';
        $this->utc_format_micro = 'Y-m-d H:i:s.u\Z';
        $this->defaultPerPagePagination = 15;
        $this->user_filtered = null;
        $this->allowed_app = [
            'informance_mobile',
            'informance_web',
            'care_mobile',
            'care_web',
            'corpu_mobile',
            'corpu_web',
            'bsc_web',
            'bsc_fap_web',
            'bsc_kas_web',
            'ess_mobile',
        ];
        $this->minPasswordLength = 8;
    }

    public function jsonFalse($param = false, $code = false)
    {
        $res['success'] = false;
        if (is_string($param)) {
            $res['message'] = $param;
        }
        if (is_array($param)) {
            $res = array_merge($res, $param);
        }
        if (! $code) {
            $code = 400;
        }

        return $this->exit($res, $code, false);
    }

    public function jsonTrue($param = false)
    {
        $res['success'] = true;
        if (is_string($param)) {
            $res['message'] = $param;
        }
        if (is_array($param)) {
            $res = array_merge($res, $param);
        }

        // handle encrypt return
        $encrypt = false;
        // $userAgent = app('user_agent');
        $userAgent = resolve('user_agent');
        // $this->jsonFalse($userAgent);
        if (! empty($userAgent)) {
            if (stripos(strtolower($userAgent), 'postman') === false) {
                $encrypt = true;
            }
        }

        if (is_array($param) && isset($param['is_encrypt'])) {
            if ($param['is_encrypt'] === true) {
                $encrypt = $param['is_encrypt'];
            } elseif ($param['is_encrypt'] === false) {
                $encrypt = $param['is_encrypt'];
            }
        }

        // Log::info('Json True');
        // Log::info("encrypt: $encrypt");

        return $this->exit($res, 200, $encrypt);
    }

    public function exit($res, $code, $encrypt = false)
    {

        if (! defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $content = json_encode($res);
        $contentLength = strlen($content);
        $executionTime = microtime(true) - LARAVEL_START;

        //// encrypt return if parameter encrypt = true
        // if ($encrypt === true) $content = $this->uencode($content);

        // Log::info("content:");
        // Log::info($content);
        // $headers = [
        //     'Access-Control-Allow-Origin' => '*',
        //     'Cache-Control'=> 'public, max-age=2592000',
        //     'Content-type' => 'application/json; charset=utf-8',
        //     'Content-Length'=> $contentLength,
        //     'X-Elapsed-Time', $executionTime
        // ];
        // return response($res, $code)->withHeaders($headers);
        // return Response::make($param, $code)->withHeaders($headers);

        /*Set response header*/
        header('Access-Control-Allow-Origin: *');
        // header("Cache-Control: public");
        // header("Cache-Control: max-age=2592000");
        header('Content-Type: application/json; charset=UTF-8');
        // header("Content-Type: application/octet-stream");
        header("Content-Length: $contentLength");
        header("X-Elapsed-Time: $executionTime");
        http_response_code($code);
        exit($content);
    }

    /**
     * Function check created_by user id before update, prevent other user can update data created by other, except user has role admin
     * this function can't be use in the table created_by with NIK
     *
     * @param  mixed  $created_by  is compare to user id
     */
    public function check_creator_before_update($created_by)
    {
        $is_admin = false;
        $user = auth('sanctum')->user();
        if ($user->roles) {
            $roles = $user->roles->first();
            if ($roles->name == 'admin') {
                $is_admin = true;
            }
        }
        if (! $is_admin) {
            if ($created_by != $user->id) {
                $this->jsonFalse('Anda tidak diizinkan mengubah data yang dibuat oleh orang lain');
            }
        }
    }

    public function validate_date_range(array $input)
    {
        if (isset($input['start_date']) && isset($input['end_date'])) {
            $start_date = Carbon::createFromFormat('Y-m-d', $input['start_date'], resolve('app_timezone'));
            $end_date = Carbon::createFromFormat('Y-m-d', $input['end_date'], resolve('app_timezone'));
            if ($start_date !== false && $end_date !== false) {
                $yearDiff = $start_date->diffInDays($end_date);
                if ($yearDiff > 365) {
                    $this->jsonFalse('Filter tidak boleh melebihi 1 tahun');
                } else {
                    return true;
                }
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    /**
     * Convert a date sent from an Excel upload or a form into Y-m-d.
     * Accepts Y-m-d, Y/m/d, d/m/Y, d-m-Y, d.m.Y, m/d/Y (only when the day is above 12),
     * an optional time part, and Excel serial numbers (date cells formatted as General).
     * Day and month both 12 or below (e.g. 10/11/2026) are rejected as ambiguous.
     * Returns the Y-m-d string, or false and fills $reason with a message for the user.
     */
    public function normalizeDate($value, &$reason = null)
    {
        $reason = null;

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $value = trim((string) $value);
        $invalid = "use YYYY-MM-DD (got '".$value."')";

        if ($value === '') {
            $reason = $invalid;

            return false;
        }

        // Excel serial number: 3654 = 1910-01-01, 2958465 = 9999-12-31
        if (preg_match('/^\d+(\.\d+)?$/', $value)) {
            $serial = (int) floor((float) $value);
            if ($serial < 3654 || $serial > 2958465) {
                $reason = $invalid;

                return false;
            }

            return Carbon::create(1899, 12, 30)->addDays($serial)->format('Y-m-d');
        }

        // Drop a time part, e.g. "2026-10-31 00:00:00" or "31/10/2026 0:00"
        $date = preg_replace('/[\sT]+\d{1,2}:\d{2}(:\d{2})?(\.\d+)?$/', '', $value);

        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $date, $match)) {
            $year = (int) $match[1];
            $month = (int) $match[2];
            $day = (int) $match[3];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $date, $match)) {
            $first = (int) $match[1];
            $second = (int) $match[2];
            $year = (int) $match[3];

            if ($first > 12 && $second <= 12) {
                $day = $first;
                $month = $second;
            } elseif ($second > 12 && $first <= 12) {
                $day = $second;
                $month = $first;
            } elseif ($first === $second) {
                $day = $first;
                $month = $first;
            } elseif ($first <= 12 && $second <= 12) {
                $reason = "'".$value."' can be DD/MM or MM/DD, use YYYY-MM-DD";

                return false;
            } else {
                $reason = $invalid;

                return false;
            }
        } else {
            $reason = $invalid;

            return false;
        }

        if (! checkdate($month, $day, $year)) {
            $reason = "'".$value."' is not a valid date";

            return false;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    public function get_allowed_app(): array
    {
        return $this->allowed_app;
    }

    public function getUserData($input = [], $id = null)
    {
        $page = isset($input['page']) ? $input['page'] : null;
        $limit = isset($input['limit']) ? $input['limit'] : $this->defaultPerPagePagination;
        $text = isset($input['text']) ? $input['text'] : null;
        $job = resolve('db_prefix').resolve('db_hr_transaksi').'trn_riwayat_pekerjaan';
        $owp = resolve('db_prefix').resolve('db_hr_transaksi').'trn_original_work_place';

        $builder = User::with([
            'pengguna' => function ($query) use ($job, $owp) {
                $query->with([
                    'biodata' => function ($query) use ($job, $owp) {
                        $query->with([
                            'riwayatPekerjaan' => function ($query) use ($job) {
                                $query->from("$job")
                                    ->with('organisasi')
                                    ->where('tgl_akhir', '>=', date('Y-m-d'));
                            },
                            'originalWorkPlace' => function ($query) use ($owp) {
                                $query->from("$owp")
                                    ->where('tgl_akhir', '>=', date('Y-m-d'));
                            },
                        ])->where(function ($query) {
                            $query->whereNull('tgl_resign')->orWhere('tgl_resign', '0000-00-00');
                        });
                    },
                ]);
            },
            'bsc_roles.roles',
        ])
            ->whereHas('pengguna')
            ->whereHas('pengguna.biodata')
            ->whereHas('pengguna.biodata', function ($subquery) use ($job, $owp) {
                $subquery->where(function ($query) {
                    $query->whereNull('tgl_resign')->orWhere('tgl_resign', '0000-00-00');
                });
                $subquery->where(function ($subquery) use ($job, $owp) {
                    $subquery->whereHas('riwayatPekerjaan', function ($subquery) use ($job) {
                        $subquery->from("$job")
                            ->where('tgl_akhir', '>=', date('Y-m-d'));
                    });
                    $subquery->orWhereHas('originalWorkPlace', function ($subquery) use ($owp) {
                        $subquery->from("$owp")
                            ->where('tgl_akhir', '>=', date('Y-m-d'));
                    });
                });
            });

        if ($id) {
            $data = $builder->where('users.id', $id)->first();
        } else {

            if ($text) {
                $builder = $builder->where(function ($query) use ($text) {
                    $query->whereHas('pengguna', function ($subquery) use ($text) {
                        $subquery->whereHas('biodata', function ($subquery) use ($text) {
                            $subquery->where('nama_lengkap', 'like', "%$text%");
                        });
                    });
                });
            }

            $this->user_filtered = $builder->count();

            if ($page) {
                $data = $builder->paginate($limit);
            } else {
                $data = $builder->get();
            }
        }
        // $this->jsonFalse([$id, $data]);

        return $data;
    }

    /**
     * get enum from table
     */
    public function getEnum(string $tableName, string $fieldName): array
    {
        // INIT LEVEL KATEGORI FROM DB
        $enumData = [];
        $selectEnum = DB::connection('corpu')->select("SHOW COLUMNS FROM $tableName WHERE Field = '$fieldName'")[0]->Type;
        preg_match('/^enum\((.*)\)$/', $selectEnum, $matches);
        foreach (explode(',', $matches[1]) as $value) {
            $enumData[] = trim($value, "'");
        }

        return $enumData;
    }

    /** Function validate upload
     * Decode a base64 upload (with or without a data: prefix) and store it as storage/{storageName}/{namaFile}.{ext},
     * Exits with jsonFalse when the file is not valid.
     *
     * @return string path relative to storage/
     */
    public function validate_upload_path($base64File, $namaFile, $storageName)
    {
        $allowed_type = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        $max_size = 5 * 1024 * 1024;

        $decoded_file = base64_decode(preg_replace('/^data:[^;]+;base64,/', '', (string) $base64File), true);
        if ($decoded_file === false || $decoded_file === '') {
            $res['message'] = 'File is not a valid base64 string!';
            $this->jsonFalse($res);
        }
        if (strlen($decoded_file) > $max_size) {
            $res['message'] = 'File size exceeds the 5MB limit!';
            $this->jsonFalse($res);
        }

        $file_type = finfo_buffer(finfo_open(), $decoded_file, FILEINFO_MIME_TYPE);
        if (! isset($allowed_type[$file_type])) {
            $res['message'] = "File format $file_type is not supported, use png / jpg / webp / pdf!";
            $this->jsonFalse($res);
        }

        $dir = trim($storageName, '/');
        $name = preg_replace('/[^a-zA-Z0-9_\-]+/', '_', (string) $namaFile);
        if (! is_dir(storage_path($dir))) {
            mkdir(storage_path($dir), 0777, true);
        }

        $file_path = $dir.'/'.$name.'.'.$allowed_type[$file_type];
        if (file_put_contents(storage_path($file_path), $decoded_file) === false) {
            $res['message'] = "Failed to save the file in $storageName, please try again";
            $this->jsonFalse($res);
        }

        return $file_path;
    }

    /**
     * Simpan file per id transaksi: "TRP/2026/10/00003" → storage/{folder}/TRP/2026/10/00003.{ext}.
     * File lama ($old_path, relatif ke storage/) dihapus setelah file baru tersimpan, apa pun ekstensinya.
     *
     * @return string path relative to storage/
     */
    public function replace_trn_file($base64File, string $id, string $folder, ?string $old_path): string
    {
        $parts = array_map(fn ($part) => preg_replace('/[^a-zA-Z0-9_\-]+/', '_', $part), explode('/', $id));
        $file_name = array_pop($parts);
        $dir = implode('/', array_merge([trim($folder, '/')], array_filter($parts, fn ($part) => $part !== '')));

        $path = $this->validate_upload_path($base64File, $file_name, $dir);

        if ($old_path && $old_path !== $path) {
            $old = realpath(storage_path(ltrim($old_path, '/')));
            if ($old && is_file($old) && str_starts_with($old, realpath(storage_path()).DIRECTORY_SEPARATOR)) {
                unlink($old);
            }
        }

        return $path;
    }

    public function copy_file($old_file_path, $new_dir, $new_file_path): bool
    {
        try {
            // Ensure the new directory exists
            if (! File::isDirectory($new_dir)) {
                // Create the directory if it doesn't exist
                $create_folder = File::makeDirectory($new_dir, 0777, true);
                if (! $create_folder) {
                    $msg = "Failed to process your request when Create Folder $new_dir, please try again later";
                    $res['message'] = $msg;
                    Log::info($msg);
                    $this->jsonFalse($res);
                }
            }

            // Check if the new file already exists
            if (! Storage::exists($old_file_path)) {
                // Copy the file to the new location
                $copy = File::copy($old_file_path, $new_file_path);

                return $copy;
            } else {
                // File already exists in the destination
                return false;
            }
        } catch (\Throwable $th) {
            //throw $th;
            $msg = $th->getMessage();
            Log::info($msg);

            return false;
        }
    }

    /**
     * Function to encrypt string using openssl encrypt
     *
     * @return string encrypted
     */
    public function uencode(string $value): string
    {
        if (! $value) {
            return $value;
        }
        $iv_size = openssl_cipher_iv_length('aes-256-cbc');
        $iv = openssl_random_pseudo_bytes($iv_size);
        $secretKey = resolve('app_salt');
        $crypttext = openssl_encrypt($value, 'aes-256-cbc', $secretKey, 0, $iv);

        //// evan aplicable on flutter
        $iv_base64 = base64_encode($iv);
        $encrypted = "$crypttext$iv_base64";

        return $encrypted;
    }

    /**
     * Function to decrypt string using openssl decrypt
     *
     * @param  string  $value
     * @return string decrypted
     */
    public function udecode($value): ?string
    {

        // return $value if value = false
        if (! $value) {
            return $value;
        }
        // dd($value);

        // return real value if the string is <= iv size
        if (strlen($value) <= 24) {
            return $value;
        }
        // dd($value);

        // return real value string start after iv size is not base64
        if (! $this->isBase64(substr($value, -24))) {
            return $value;
        }
        // dd($value);

        //// evan aplicable method on flutter and web
        $iv_size = -24; //// iv base64 encoded size always -24 len of string
        $iv = substr($value, $iv_size);
        $encryptedText = str_replace($iv, '', $value);
        $iv = base64_decode($iv);
        if (! $encryptedText) {
            return false;
        }
        // dd($value);

        $secretKey = resolve('app_salt');
        $decrypttext = openssl_decrypt($encryptedText, 'aes-256-cbc', $secretKey, 0, $iv);

        // dd($decrypttext);
        return $decrypttext;
    }

    public function formatNumber($value, $length = 2)
    {
        return number_format($value, $length, '.', '');
    }

    /**
     * Function Check Path Old Base64 or File Path
     *
     * @param  string  $id
     * @return string of base64 File or empty string if file is not exists on the path
     */
    public function base64Image(string $path): string
    {
        $base64Image = '';
        if (file_exists($path)) {
            $base64Image = base64_encode(file_get_contents($path));
        }

        return $base64Image;
    }

    /**
     * Function Check string is base 64 or not
     *
     * @param  string  $string  required
     * @return bool true or false
     */
    public function isBase64(string $string): bool
    {
        return base64_encode(base64_decode($string, true)) === $string;
    }

    /**
     * Function Check string is json or not
     *
     * @param  string  $string  required
     * @return bool true or false
     */
    public function isJson($string): bool
    {
        json_decode($string);

        return json_last_error() === JSON_ERROR_NONE;
    }

    public function is_for(&$recs): bool
    {
        return (bool) isset($recs) && (is_array($recs) && count($recs));
    }

    public function setFilePath($res)
    {
        $fileContent = json_encode($res); // Replace with the content of your file
        $microtime = microtime();
        $microtime = str_replace('.', '', $microtime);
        $microtime = str_replace(' ', '_', $microtime);
        $format_file = 'json';
        $fileName = "response_$microtime.$format_file"; // Replace with the desired filename

        $dir = storage_path('response'); // Replace with the desired directory path

        $file_path = "$dir/$fileName";

        if (! File::exists($dir)) {
            $create_dir = File::makeDirectory($dir, 0777, true);
            if (! $create_dir) {
                $this->jsonFalse("Failed create folder $dir");
            }
        }

        $write_file = false;

        if (strtolower($format_file) === 'zip') {
            $zip = new ZipArchive();
            $write_file = $zip->open($file_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
        } else {
            $write_file = File::put($file_path, $fileContent);
        }

        if ($write_file) {
            if (strtolower($format_file) === 'zip') {
                //// Add the JSON file to the ZIP archive
                $zip->addFromString($fileName, $fileContent);
                //// Close the ZIP archive
                $zip->close();
            }

            return $file_path;
        } else {
            $this->jsonFalse("Failed Write file $fileName");
        }
    }

    public function responseFile($param)
    {
        $param = json_decode($param);
        $param = json_decode(json_encode($param), true);
        if (! defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        if (! is_array($param)) {
            return response()->json(['success' => false, 'message' => 'File path not set'], 401);
        }
        if (! isset($content['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path not set'], 401);
        }
        if (empty($param['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path empty'], 401);
        }
        if (! file_exists($param['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File not found'], 401);
        }

        $file_path = $param['file_path'];
        $microtime = microtime();
        $microtime = str_replace('.', '', $microtime);
        $microtime = str_replace(' ', '_', $microtime);
        $file_type = pathinfo(strtolower($file_path), PATHINFO_EXTENSION);
        $file_name = $microtime.'.'.$file_type;
        $content_type = mime_content_type($file_path);
        // $content_type = 'application/octet-stream';
        $executionTime = microtime(true) - LARAVEL_START;

        $headers = [
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public; max-age=2592000',
            'Content-Type' => "$content_type; charset=UTF-8",
            'Content-Disposition' => "attachment; filename=$file_name",
            'Content-Length' => filesize($file_path),
            'X-Elapsed-Time' => "$executionTime",
        ];

        return Response::make($param, 200)->withHeaders($headers);
    }

    public function getCurrentAccessToken($auth)
    {
        return json_decode(json_encode($auth->currentAccessToken()), true);
    }

    public function sort_the_array_object(&$arr, $col, $dir = SORT_ASC)
    {
        $args = func_get_args();
        $data = array_shift($args);
        foreach ($args as $n => $field) {
            if (is_string($field)) {
                $tmp = [];
                foreach ($data as $key => $row) {
                    $tmp[$key] = $row->$field;
                }
                $args[$n] = $tmp;
            }
        }
        $args[] = &$data;
        call_user_func_array('array_multisort', $args);

        return array_pop($args);
    }

    public function generateStringInSql($dt, $field = '')
    {
        $str_in = '';
        if (count($dt) > 0) {
            $x = 1;
            foreach ($dt as $k => $v) {
                if ($field) {
                    $str_in .= $v->$field;
                } else {
                    $str_in .= $v;
                }
                $x = $k + 1;
                if (isset($dt[$x])) {
                    $str_in .= "','";
                }
            }
        }

        return $str_in;
    }

    public function db_now()
    {
        return date('Y-m-d H:i:s');
    }

    public function datetimeToUTC($str, $microtime = false)
    {
        return $microtime ? "$str.000000Z" : "$str.Z";
    }

    /**
     * Function Validation field request
     *
     * @param  array  $input  of all request
     * @param  array  $required_field  rules
     */
    public function fieldValidation(string $module, array $input, array $required_field)
    {
        $validator = Validator::make($input, $required_field);
        if ($validator->fails()) {
            $res['message'] = "$module validation failed.";
            $res['data'] = $validator->errors()->getMessages();
            $this->jsonFalse($res);
        }
    }

    /**
     * Find file path for employee photo
     *
     * @return string of file path if exist
     */
    /**
     * Path file yang tersimpan di database → path absolut yang aman dibaca, atau null.
     * Path relatif (upload web) dicari di storage api-hris lalu storage api-employee-self-service;
     * path absolut (upload mobile) hanya boleh di dalam salah satu storage itu.
     */
    public function resolve_storage_file(string $file_path): ?string
    {
        $file_path = trim($file_path);
        if ($file_path === '' || str_contains($file_path, "\0")) {
            return null;
        }

        $roots = array_filter([
            realpath(storage_path()),
            realpath(env('ESS_STORAGE_PATH', base_path('../api-employee-self-service/storage'))),
        ]);

        $candidates = str_starts_with($file_path, '/')
            ? [$file_path]
            : array_map(fn ($root) => $root.'/'.ltrim($file_path, '/'), $roots);

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if (! $real || ! is_file($real)) {
                continue;
            }
            foreach ($roots as $root) {
                if (str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                    return $real;
                }
            }
        }

        return null;
    }

    public function file_exists_check(string $nik, string $dir)
    {
        $file_path = '';
        $format = ['jpg', 'png', 'jpeg', 'JPG', 'PNG', 'JPEG'];
        foreach ($format as $key => $val) {
            $path = storage_path("/$dir/$nik.$val");
            if (file_exists($path)) {
                $file_path = $path;
                break;
            }
        }

        return $file_path;
    }

    public function getNik($token)
    {
        $token_seperate = explode('|', $token);

        $pat = PersonalAccessTokenModel::where('id', $token_seperate[0])->first();

        if (! isset($pat)) {
            return null;
        } else {
            return $pat->nik;
        }
    }

    public function generate_nomor_surat($header, $location_db)
    {
        $nomor_surat = $header;
        $number = null;
        foreach ($location_db as $ldb) {
            $search = $ldb->where('nomor_surat', 'LIKE', '%'.$header.'%')->orderBy('nomor_surat', 'desc')->first();
            if (! isset($search)) {
                $number = str_pad(1, 6, '0', STR_PAD_LEFT);
            } else {
                if (strcmp($nomor_surat, $search->nomor_surat) < 0) {
                    $last_number = (int) str_replace($header, '', $search->nomor_surat);
                    $number = str_pad($last_number + 1, 6, '0', STR_PAD_LEFT);
                }
            }
        }

        return $number;
    }

    //# Next document number of $tabel from its policy in mst_penomoran, e.g. trn_pelanggaran on 2026-11-12 for ANJAS -> "2026/11/VIO/ANJAS/00003".
    //# The counter row is tabel + year + initial (when the policy has {INISIAL}). A monthly row (bulan filled) holds the current month: a later month of
    //# the same year moves bulan to that month and restarts at 1; an earlier month is refused, its count is gone. A missing row (new year or company)
    //# is created, copying the policy and month-or-year of the latest row of the table (or PenomoranModel::DEFAULT_POLICY), and starts at 1.
    //# Call inside the save's DB transaction: all counters of the table are locked, so two saves never get the same number
    public function generate_nomor(string $tabel, Carbon $tanggal, ?string $inisial, ?string $nik = null): string
    {
        /** @var EloquentCollection<int, PenomoranModel> $counters */
        $counters = PenomoranModel::where('tabel', $tabel)->lockForUpdate()->get();

        /** @var ?PenomoranModel $latest */
        $latest = $counters->sortByDesc(fn (PenomoranModel $row): string => sprintf('%04d%02d%010d', $row->tahun, $row->bulan ?? 0, $row->id))->first();
        $template = $latest->policy ?? PenomoranModel::DEFAULT_POLICY[$tabel] ?? null;
        if ($template === null) {
            throw new PenomoranException('No numbering policy for '.$tabel);
        }

        $monthly = isset($latest) ? $latest->bulan !== null : str_contains($template, '{MM}');
        $bulan = $monthly ? (int) $tanggal->format('n') : null;
        $per_company = str_contains($template, '{INISIAL}');
        $inisial = $per_company ? trim((string) $inisial) : null;
        if ($per_company && $inisial === '') {
            throw new PenomoranException('Company initial not found');
        }

        /** @var ?PenomoranModel $counter */
        $counter = $counters->first(fn (PenomoranModel $row): bool => (int) $row->tahun === (int) $tanggal->format('Y')
            && ($row->inisial === null ? null : strtoupper($row->inisial)) === ($inisial === null ? null : strtoupper($inisial)));

        if (isset($counter) && $counter->bulan !== null) {
            $bulan = (int) $tanggal->format('n');
            if ($bulan < (int) $counter->bulan) {
                throw new PenomoranException('Numbering of '.$tanggal->format('Y/m').' is closed, '.$tabel.' is already numbering '
                    .$counter->tahun.'/'.str_pad((string) $counter->bulan, 2, '0', STR_PAD_LEFT));
            }
            if ($bulan > (int) $counter->bulan) {
                $counter->bulan = $bulan;
                $counter->nomor = 0;
            }
        }

        if (! isset($counter)) {
            $counter = new PenomoranModel();
            $counter->tabel = $tabel;
            $counter->policy = $template;
            $counter->tahun = (int) $tanggal->format('Y');
            $counter->bulan = $bulan;
            $counter->inisial = $inisial;
            $counter->nomor = 0;
            $counter->created_by = $nik;
        }

        $counter->nomor = (int) $counter->nomor + 1;
        $counter->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $counter->updated_by = $nik;
        $counter->save();

        $nomor = PenomoranModel::render($counter->policy, $tanggal, $counter->inisial ?? $inisial, (int) $counter->nomor);
        $max_length = PenomoranModel::MAX_LENGTH[$tabel] ?? null;
        if (isset($max_length) && mb_strlen($nomor) > $max_length) {
            throw new PenomoranException('Number '.$nomor.' is longer than '.$max_length.' characters, please shorten the numbering policy of '.$tabel);
        }

        return $nomor;
    }

    //# kategori sent as a list or a ; separated value, e.g. ["kode_unit_bisnis", "kode_grup_bisnis"] or "kode_unit_bisnis;kode_grup_bisnis"
    protected function kategori_parts($value): array
    {
        if (! is_array($value)) {
            $value = is_scalar($value) ? explode(';', (string) $value) : [];
        }

        return array_values(array_filter(array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $value), fn ($item) => $item !== ''));
    }

    //# Group rows (array of arrays) by each kategori in order, the last level holds the rows
    //# e.g. kategori ["kode_unit_bisnis", "kode_grup_bisnis"]
    //# → [{"kode_unit_bisnis": "UB001", "nama_unit_bisnis": "...", "data": [{"kode_grup_bisnis": "GB001", "nama_grup_bisnis": "...", "data": [rows]}]}]
    //# A kode_x group also carries nama_x (and a nama_x group carries kode_x) from its first row, for the group name in the frontend
    //# Groups keep the order the value first appears in $rows, so sort the rows first when needed
    protected function group_by_kategori(array $rows, array $kategori): array
    {
        if (count($kategori) == 0) {
            return $rows;
        }

        $key = array_shift($kategori);

        $pair = null;
        if (str_starts_with($key, 'kode_')) {
            $pair = 'nama_'.substr($key, 5);
        } elseif (str_starts_with($key, 'nama_')) {
            $pair = 'kode_'.substr($key, 5);
        }

        $groups = [];
        foreach ($rows as $row) {
            $value = $row[$key] ?? null;
            $groups[(string) $value]['value'] = $value;
            $groups[(string) $value]['rows'][] = $row;
        }

        return array_values(array_map(function ($group) use ($key, $pair, $kategori) {
            $result = [$key => $group['value']];

            if (isset($pair) && array_key_exists($pair, $group['rows'][0])) {
                $result[$pair] = $group['rows'][0][$pair];
            }

            $result['data'] = $this->group_by_kategori($group['rows'], $kategori);

            return $result;
        }, $groups));
    }

    //# Same groups as group_by_kategori, but each group carries total (number of rows in it) instead of the rows
    //# e.g. kategori ["kode_grup_bisnis", "kode_unit_bisnis"]
    //# → [{"kode_grup_bisnis": "FAP", "nama_grup_bisnis": "...", "total": 13, "data": [{"kode_unit_bisnis": "PO", "nama_unit_bisnis": "...", "total": 13}]}]
    //# The last level has no data, kategori must not be empty
    //# $distinct counts the unique values of that column instead of the rows, for rows that can repeat across groups (e.g. one KPP in several perusahaan)
    protected function summary_by_kategori(array $rows, array $kategori, ?string $distinct = null): array
    {
        $key = array_shift($kategori);

        return array_map(function ($group) use ($kategori, $distinct) {
            $group_rows = $group['data'];
            unset($group['data']);

            $group['total'] = isset($distinct) ? count(array_unique(array_column($group_rows, $distinct))) : count($group_rows);

            if (count($kategori) > 0) {
                $group['data'] = $this->summary_by_kategori($group_rows, $kategori, $distinct);
            }

            return $group;
        }, $this->group_by_kategori($rows, [$key]));
    }

    //# Returns the first table (from information schema foreign keys) that is still using the data, null when it is not used
    //# $column is the referenced column, default is the model primary key (pass it when the model does not set $primaryKey)
    protected function used_by_foreign_key($model, $column = null, ?string $ignore_table = null)
    {
        $column = $column ?? $model->getKeyName();
        $table = $model->getTable();
        [$schema, $table] = str_contains($table, '.') ? explode('.', $table) : [$model->getConnection()->getDatabaseName(), $table];

        $references = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->select('TABLE_SCHEMA', 'TABLE_NAME', 'COLUMN_NAME')
            ->where('REFERENCED_TABLE_SCHEMA', $schema)
            ->where('REFERENCED_TABLE_NAME', $table)
            ->where('REFERENCED_COLUMN_NAME', $column)
            ->get();

        foreach ($references as $reference) {
            // $ignore_table: rows the caller owns and deletes together with this one, they must not count as "used"
            if ($reference->TABLE_NAME === $ignore_table) {
                continue;
            }
            if (DB::table($reference->TABLE_SCHEMA.'.'.$reference->TABLE_NAME)->where($reference->COLUMN_NAME, $model->{$column})->exists()) {
                return $reference->TABLE_NAME;
            }
        }

        return null;
    }

    // copied from api-employee-self-service
        /**
         * One review of an IDP or talent development entry (needs created_nik). review is one of the quality
         * texts, or null / "Empty" for a comment only.
         */
        protected function actual_review_row($review): array
        {
            return [
                "id" => (string)$review->id,
                "creator_nik" => (string)$review->created_by,
                "creator_name" => (string)($review->created_nik->nama ?? ""),
                "review" => $this->null_if_empty($review->review),
                "people_comment" => $this->null_if_empty($review->people_comment),
                "created_at" => (string)$review->created_at,
            ];
        }

        /** "<kolom>_name" untuk tiap kolom [fields] milik [item], dari hasil names_by(). */
        public function by_names($item, array $fields, array $names): array
        {
            return collect($fields)->mapWithKeys(fn($field) => [$field . '_name' => $names[(string) ($item->{$field} ?? '')] ?? null])->all();
        }

        /** The user may open [nik]'s data: themselves, a subordinate in their branch, or anyone for super admin (roles_00_employee). */
        protected function can_see_employee(string $user_nik, string $nik): bool
        {
            if ($user_nik === '' || $nik === '') return false;
            if ($nik === $user_nik) return true;
            if (\App\Models\Roles00EmployeeModel::where('nik', $user_nik)->exists()) return true;
            return in_array($nik, $this->subordinate_niks($user_nik), true);
        }

        /**
         * Pesan bentrok tanggal yang menyebut apa yang sudah diajukan di tanggal itu, contoh:
         * "You already have Cuti Menikah (Pending) on Mon 5 Oct 2026 and Sakit (Approved) on Tue 6 Oct 2026. Cancel the
         * pending request or choose other dates."
         * [items]: list ["name" => nama activity / dinas, "dates" => ["Y-m-d", ...], "status" => "Pending" / null], boleh dari
         * beberapa sumber sekaligus (trn_activity, cuti, izin, dinas): nama + status yang sama digabung, tanggal ganda dibuang.
         * Lebih dari 2 tanggal ditulis sebagai rentang "Mon 5 Oct 2026 – Fri 9 Oct 2026 (5 days)".
         * Kosong = null (tidak bentrok).
         */
        public function conflict_message($items): ?string
        {
            $items = collect($items);
            if ($items->isEmpty()) {
                return null;
            }

            $fmt = fn($d) => Carbon::parse($d)->format('D j M Y');

            $parts = $items->groupBy(fn($i) => trim((string) $i["name"]) . "|" . ($i["status"] ?? ""))->map(function ($group) use ($fmt) {
                $first = $group->first();
                $dates = $group->flatMap(fn($i) => $i["dates"])->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->unique()->sort()->values();
                $when = $dates->count() > 2
                    ? __('messages.shared.conflict.date_range', ['start' => $fmt($dates->first()), 'end' => $fmt($dates->last()), 'count' => $dates->count()])
                    : $dates->map($fmt)->implode(__('messages.shared.conflict.and'));

                return [$dates->first(), __('messages.shared.conflict.item', ['name' => trim((string) $first["name"]), 'status' => isset($first["status"]) ? " (" . $first["status"] . ")" : "", 'dates' => $when])];
            })->sortBy(fn($part) => $part[0])->map(fn($part) => $part[1])->values();

            $list = $parts->count() > 1 ? $parts->slice(0, -1)->implode(', ') . __('messages.shared.conflict.and') . $parts->last() : $parts->first();

            // Pending masih bisa dibatalkan sendiri; yang sudah approved hanya lewat HRIS
            $hint = $items->contains(fn($i) => ($i["status"] ?? null) == "Pending")
                ? __('messages.shared.conflict.pending_hint')
                : __('messages.shared.conflict.final_hint');

            return __('messages.shared.conflict.message', ['items' => $list, 'hint' => $hint]);
        }

        /**
         * Nama karyawan untuk nik di kolom [fields] (approved_by, rejected_by, ...) dari semua [items], satu query: [nik => nama].
         * Dipakai endpoint riwayat lewat by_names() supaya mobile bisa menampilkan siapa yang approve / reject.
         */
        public function names_by($items, array $fields): array
        {
            $niks = collect($items)->flatMap(fn($item) => collect($fields)->map(fn($field) => $item->{$field} ?? null))
                ->filter()->map(fn($nik) => (string) $nik)->unique()->values()->all();

            if (empty($niks)) {
                return [];
            }

            return \App\Models\BiodataModel::whereIn('nik', $niks)->get(['nik', 'nama'])
                ->mapWithKeys(fn($biodata) => [(string) $biodata->nik => trim((string) $biodata->nama)])->all();
        }

        /** Optional fields go out as null instead of "" (and not as "0000-00-00"). */
        protected function null_if_empty($value): ?string
        {
            $value = (string)$value;
            return $value === '' || str_starts_with($value, '0000-00-00') ? null : $value;
        }

        /**
         * Every NIK below [nik] in the superior chain (mst_biodata.nik_superior_01 / nik_superior_02, any depth):
         * the user's subordinates "in their branch". Remembered for the rest of the request.
         */
        public function subordinate_niks(string $nik): array
        {
            static $cache = [];
            if (!isset($cache[$nik])) {
                $hr_mst = resolve('db_prefix') . resolve('db_hr_master');
                // UNION (not UNION ALL) drops repeated rows, so a loop in the superior data cannot recurse forever
                $rows = DB::select("WITH RECURSIVE team AS (
                        SELECT nik FROM {$hr_mst}mst_biodata WHERE nik_superior_01 = ? OR nik_superior_02 = ?
                        UNION
                        SELECT b.nik FROM {$hr_mst}mst_biodata b INNER JOIN team t ON b.nik_superior_01 = t.nik OR b.nik_superior_02 = t.nik
                    ) SELECT nik FROM team WHERE nik <> ?", [$nik, $nik, $nik]);
                $cache[$nik] = array_map(fn($row) => (string)$row->nik, $rows);
            }
            return $cache[$nik];
        }
}
