<?php

namespace App\Http\Controllers;

use App\Http\Controllers\BaseController as BaseController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
// use Intervention\Image\Facades\Image;

class UploadController extends BaseController
{

    /**
     * index
     *
     * way to find personal access token, $token = hash('sha256', $token);
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->jsonfalse();
    }

    /**
     * Upload Controller
     * @param String $path
     * @param String $file base64
     * @param String $code prefix file name
     *
     * @return array('success', 'message', 'path')
     * success bool
     * message string
     * path string
     */
    public function upload($path, $file, $code = '') {

        $res = array();
        $res['success'] = false;
        $res['path'] = '';
        $res['message'] = '';

        $allow_type = array(
            'image/png',
            'image/jpeg',
            'image/jpg',
            'image/webp',
            'image/apng',
            'image/avif',
            'image/gif',
            'image/svg+xml',
            'image/bmp',
            'image/x-icon',
            'image/tiff',
            'application/pdf',
            'application/octet-stream',
            'application/vnd.ms-excel', // xls
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // xlsx
        );

        $encoded_file = $file;

        # 00 Clean up data uri from base64 string
        foreach ($allow_type as $k => $v) {
            $encoded_file = str_replace("data:$v;base64,", '', $encoded_file);
        }
        if (base64_decode($encoded_file, true) === false) {
            $res['message'] = __('domain.failed_upload_file_not_valid_format_base64_encoded_string_a48380');
        }

        $decoded_file = base64_decode($encoded_file);
        $f = finfo_open();
        $file_type = finfo_buffer($f, $decoded_file, FILEINFO_MIME_TYPE);

		// Validate file size (2MB limit)
		$maxFileSize = 2 * 1024 * 1024; // 2MB in bytes
		if (strlen($decoded_file) > $maxFileSize) {
			$msg = __('domain.file_size_exceeds_the_2mb_limit_please_compress_your_file_lower_than_2mb_and_0f2dbb');
			$res['message'] = $msg;
			Log::info($msg);
			return $res;
		}

        # 01 validate allowed file type
        if (!in_array($file_type, $allow_type)) {
            $msg = __('domain.failed_upload_file_format_value_doesn_t_support_2b35ee', ['arg1' => ($file_type)]);
            $res['message'] = $msg;
            Log::info($msg);
            return $res;
        }

        # 02 validate file format
        $type = explode('/', $file_type);
        if (!isset($type[1])) {
            $msg = __('domain.failed_upload_file_format_empty_8b5e5d');
            $res['message'] = $msg;
            Log::info($msg);
            return $res;
        }

        # 03 init unique file name
        $format = $type[1];
        $time = (int) round(microtime(true) * 1000000);
        $file_name = $path.$time;
        $file_path = "$file_name.$format";

        # 04 init unique using prefix $code
        if ($code) {
            if (!empty($code)) {
                $code = trim($code);
				$code = preg_replace('/[^a-zA-Z0-9_]+/', '_', $code);
                $file_path = $path.$code.'_'.$time.'.'.$format;
            }
        }
        # 05 check directory exists
        if (File::isDirectory($path)) {
            if (!file_exists($file_path)) {
                # 06 write file
                return $this->write_file($file_name, $format, $file_path, $decoded_file);
            } else {
                $msg = __('domain.failed_upload_file_value_is_exist_ce66f3', ['arg1' => ($file_path)]);
                $res['message'] = $msg;
                Log::info($msg);
                return $res;
            }
        } else {
            # 06 Create new directory
            $create_folder = File::makeDirectory($path, 0777, true);
            if (!$create_folder) {
                $msg = __('domain.failed_create_folder_value_73a445', ['arg1' => ($path)]);
                $res['message'] = $msg;
                Log::info($msg);
                return $res;
            } else {
                # 07 write file
                return $this->write_file($file_name, $format, $file_path, $decoded_file);
            }
        }
    }

    private function write_file($file_name, $format, $file_path, $content)
    {
        $res = array();
        $res['success'] = false;
        $res['path'] = '';
        $res['message'] = '';

        $write_file = File::put($file_path, $content);
        if ($write_file) {
            $res['success'] = true;
            $res['path'] = $file_path;
        } else {
            $msg = __('domain.failed_write_uploaded_file_8cca59');
            $res['message'] = $msg;
            Log::info($msg);
        }
        return $res;
    }
}
