<?php

namespace App\Http\Controllers;

use App\Http\Controllers\BaseController as BaseController;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\GlobalMail;

class MailController extends BaseController
{
    /**
     * Write code on Method
     *
     * @return response()
     */
    public function index()
    {
        //
    }

    public function send_mail_password_reset($data)
    {
        if(!isset($data['nik'])) return array('success' => false, 'message' => "Failed Reset Password, Field nik required for email");
        if(!isset($data['nama_lengkap'])) return array('success' => false, 'message' => "Failed Reset Password, Field nama_lengkap required for email");
        if(!isset($data['username'])) return array('success' => false, 'message' => "Failed Reset Password, Field username required for email");
        if(!isset($data['password'])) return array('success' => false, 'message' => "Failed Reset Password, Field password required for email");
        if(empty($data['nik'])) return array('success' => false, 'message' => "Failed Reset Password, Field nik can't empty");
        if(empty($data['nama_lengkap'])) return array('success' => false, 'message' => "Failed Reset Password, Field nama_lengkap can't empty");
        if(empty($data['username'])) return array('success' => false, 'message' => "Failed Reset Password, Field username can't empty");
        if(empty($data['password'])) return array('success' => false, 'message' => "Failed Reset Password, Field password can't empty");

        return $this->send_mail($data);
    }

    public function send_mail_password_update($data)
    {
        if(!isset($data['nik'])) return array('success' => false, 'message' => "Failed Reset Password, Field nik required for email");
        if(!isset($data['nama_lengkap'])) return array('success' => false, 'message' => "Failed Reset Password, Field nama_lengkap required for email");
        if(!isset($data['username'])) return array('success' => false, 'message' => "Failed Reset Password, Field username required for email");
        if(!isset($data['password'])) return array('success' => false, 'message' => "Failed Reset Password, Field password required for email");
        if(empty($data['nik'])) return array('success' => false, 'message' => "Failed Reset Password, Field nik can't empty");
        if(empty($data['nama_lengkap'])) return array('success' => false, 'message' => "Failed Reset Password, Field nama_lengkap can't empty");
        if(empty($data['username'])) return array('success' => false, 'message' => "Failed Reset Password, Field username can't empty");
        if(empty($data['password'])) return array('success' => false, 'message' => "Failed Reset Password, Field password can't empty");

        return $this->send_mail($data);
    }

    private function send_mail($data) {

        if(!isset($data['to'])) return array('success' => false, 'message' => "Failed Reset Password, Field to required for email");
        if(!isset($data['subject'])) return array('success' => false, 'message' => "Failed Reset Password, Field subject required for email");
        if(!isset($data['views'])) return array('success' => false, 'message' => "Failed Reset Password, Field views required for email");
        if(empty($data['to'])) return array('success' => false, 'message' => "Failed Reset Password, Field to can't be empty");
        if(empty($data['subject'])) return array('success' => false, 'message' => "Failed Reset Password, Field subject can't be empty");
        if(empty($data['views'])) return array('success' => false, 'message' => "Failed Reset Password, Field views can't be empty");

        try {
            $send = Mail::to($data['to'])->send(new GlobalMail($data));
            if (!$send) {
                Log::info("Failed send mail  $data[subject] : to $data[to]");
                return array('success' => false, 'message' => "Failed send mail $data[subject] : to $data[to]");
            }
            return array('success' => true);
        } catch (\Throwable $e) {
            Log::info("Error Send Email $data[subject] to: $data[to]");
            Log::error($e);
            return array('success' => false, 'message' => "Failed send mail (500) $data[subject] : to $data[to]");
        }
    }
}
