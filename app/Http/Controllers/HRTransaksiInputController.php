<?php

namespace App\Http\Controllers;

use App\Models\DepartmentModel;
use App\Models\LokasiModel;
use App\Models\PerusahaanModel;
use App\Models\PosisiModel;
use App\Models\TingkatPeringatanDetailModel;
use App\Models\TingkatPeringatanGrupBisnisModel;
use App\Models\TrnDepartmentModel;
use App\Models\TrnHariLiburModel;
use App\Models\TrnPosisiModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class HRTransaksiInputController extends BaseController
{
    public function insert_transaksi_department(Request $request)
    {
        $input = $request->all();

        $kode_department = $input['kode_department'] ?? '';
        $kode_lokasi = $input['kode_lokasi'] ?? '';

        if ($kode_department === '' || $kode_lokasi === '') {
            $res['message'] = 'Kode department and kode lokasi is required!';
            return $this->jsonFalse($res);
        }
        if (!DepartmentModel::where('kode', $kode_department)->exists()) {
            $res['message'] = 'Kode department not found!';
            return $this->jsonFalse($res);
        }
        if (!LokasiModel::where('kode', $kode_lokasi)->exists()) {
            $res['message'] = 'Lokasi not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TrnDepartmentModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Transaksi department created successfully';
        return $this->jsonTrue($res);
    }

    public function update_transaksi_department(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $kode_department = $input['kode_department'] ?? '';
        $kode_lokasi = $input['kode_lokasi'] ?? '';

        if ($id === '' || $kode_department === '' || $kode_lokasi === '') {
            $res['message'] = 'ID, kode department, dan kode lokasi detail is required!';
            return $this->jsonFalse($res);
        }
        if (!DepartmentModel::where('kode', $kode_department)->exists()) {
            $res['message'] = 'Department not found!';
            return $this->jsonFalse($res);
        }
        if (!LokasiModel::where('kode', $kode_lokasi)->exists()) {
            $res['message'] = 'Lokasi not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TrnDepartmentModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi department not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Transaksi department updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_transaksi_department(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $model = TrnDepartmentModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi department not found';
            return $this->jsonFalse($res);
        }

        ## Deleting transaksi department is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Transaksi department is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            TrnDepartmentModel::where('id', $id)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete transaksi department';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Transaksi department deleted successfully';
        return $this->jsonTrue($res);
    }

    public function insert_transaksi_hari_libur(Request $request)
    {
        $input = $request->all();

        $date = $input['date'] ? Carbon::parse($input['date'])->format('Y-m-d') : null;

        if ($date === '') {
            $res['message'] = 'Date is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TrnHariLiburModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Transaksi hari libur created successfully';
        return $this->jsonTrue($res);
    }

    public function update_transaksi_hari_libur(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $date = $input['date'] ? Carbon::parse($input['date'])->format('Y-m-d') : null;


        if ($id === '' || $date === '') {
            $res['message'] = 'ID and date is required!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TrnHariLiburModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi hari libur not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Transaksi hari libur updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_transaksi_hari_libur(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $model = TrnHariLiburModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi hari libur not found';
            return $this->jsonFalse($res);
        }

        ## Deleting transaksi hari libur is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Transaksi hari libur is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            TrnHariLiburModel::where('id', $id)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete transaksi hari libur';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Transaksi hari libur deleted successfully';
        return $this->jsonTrue($res);
    }

    public function insert_transaksi_posisi(Request $request)
    {
        $input = $request->all();

        $id_trn_department = $input['id_trn_department'] ?? '';
        $kode_posisi = $input['kode_posisi'] ?? '';

        if ($id_trn_department === '' || $kode_posisi === '') {
            $res['message'] = 'ID transaksi department and kode posisi is required!';
            return $this->jsonFalse($res);
        }
        if (!TrnDepartmentModel::where('id', $id_trn_department)->exists()) {
            $res['message'] = 'ID transaksi department not found!';
            return $this->jsonFalse($res);
        }
        if (!PosisiModel::where('kode', $kode_posisi)->exists()) {
            $res['message'] = 'Posisi not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = new TrnPosisiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Transaksi posisi created successfully';
        return $this->jsonTrue($res);
    }

    public function update_transaksi_posisi(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $id_trn_department = $input['id_trn_department'] ?? '';
        $kode_posisi = $input['kode_posisi'] ?? '';

        if ($id === '' || $id_trn_department === '' || $kode_posisi === '') {
            $res['message'] = 'ID transaksi posisi, ID transaksi department, and kode posisi is required!';
            return $this->jsonFalse($res);
        }
        if (!TrnDepartmentModel::where('id', $id_trn_department)->exists()) {
            $res['message'] = 'ID transaksi department not found!';
            return $this->jsonFalse($res);
        }
        if (!PosisiModel::where('kode', $kode_posisi)->exists()) {
            $res['message'] = 'Posisi not found!';
            return $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $model = TrnPosisiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi posisi not found';
            return $this->jsonFalse($res);
        }

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->updated_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->save();

        $res['message'] = 'Transaksi posisi updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_transaksi_posisi(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'ID is required!';
            return $this->jsonFalse($res);
        }

        $model = TrnPosisiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = 'Transaksi posisi not found';
            return $this->jsonFalse($res);
        }

        ## Deleting transaksi posisi is only allowed when no table that has foreign key to it is using it
        if ($used_in = $this->used_by_foreign_key($model)) {
            $res['message'] = 'Transaksi posisi is still used in ' . $used_in . ', it cannot be deleted';
            return $this->jsonFalse($res);
        }

        try {
            TrnPosisiModel::where('id', $id)->delete();
        } catch (Throwable $e) {
            Log::error($e);
            $res['message'] = 'Failed to delete transaksi posisi';
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Transaksi posisi deleted successfully';
        return $this->jsonTrue($res);
    }
}
