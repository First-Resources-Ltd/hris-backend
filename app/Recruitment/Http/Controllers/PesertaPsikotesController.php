<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\BatchPesertaModel;
use App\Recruitment\Models\PesertaPsikotesModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;

class PesertaPsikotesController extends BaseController
{
	public function register(Request $request)
	{
		$input = $request->all();
		$validator = Validator::make($input, [
			'email' => 'required|email|unique:' . resolve('db_psikotes') . 'mst_peserta,email',
			'nama_lengkap' => 'required'
		], [
			'email.required' => 'Email harus dimasukkan',
			'email.email' => 'Format yang diisi harus berformat email',
			'email.unique' => 'Email harus unique',
			'nama_lengkap' => 'Nama lengkap peserta harus diisikan'
		]);

		if ($validator->fails()) {
			$res["message"] = $validator->errors()->first();
			$this->jsonFalse($res);
		}

		$password = $this->generateRandomStrings(10);
		$peserta = new PesertaPsikotesModel();
		$peserta->email = $input["email"];
		$peserta->password = Crypt::encryptString($password);
		$peserta->nama_lengkap = $input["nama_lengkap"];
		unset($peserta->psikotes);
		$peserta->save();

		$res["id"] = $peserta->id;
		$res["password"] = $password;
		$res["message"] = "Peserta telah didaftarkan, silahkan simpan password secara manual " . $password;
		$this->jsonTrue($res);
	}

	public function resetTokenPsikotes($email)
	{
		$peserta = PesertaPsikotesModel::where('email', $email)->first();

		if (!$peserta) {
			$res["message"] = "Akun Psikotes tidak ada";
			$this->jsonFalse($res);
		}

		$peserta->token = null;
		$peserta->login_chances = 3;
		$peserta->save();

		$res["message"] = "Akun telah di reset";
		$this->jsonTrue($res);
	}
}
