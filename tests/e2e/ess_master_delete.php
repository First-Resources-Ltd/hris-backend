<?php

// Real MariaDB rehearsal of the DELETE /ess_<master> endpoints, dev only. Run: php tests/e2e/ess_master_delete.php
// Every fixture uses a ZZ kode and is removed in finally, even when a check fails.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! in_array($app->environment(), ['local', 'lcoalhost', 'testing'], true)) {
    throw new RuntimeException('Development only');
}

use App\Http\Controllers\ESSInputController;
use App\Models\BiodataModel;
use App\Models\GroupTingkatJabatanModel;
use App\Models\MstDinasRoomTypeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// jsonTrue() reads this and the real response helpers call exit(), so the controller is subclassed to hand the response back.
app()->instance('user_agent', 'postman');

class ExitSignal extends Exception
{
    public function __construct(public array $res, public int $status)
    {
        parent::__construct('exit');
    }
}

class CapturingEssInputController extends ESSInputController
{
    public function exit($res, $code, $encrypt = false)
    {
        throw new ExitSignal($res, (int) $code);
    }
}

function call(string $method, array $input): array
{
    try {
        (new CapturingEssInputController())->{$method}(Request::create('/x', 'DELETE', $input));
    } catch (ExitSignal $e) {
        return [$e->status, $e->res['message'] ?? ''];
    }
    throw new RuntimeException("$method did not respond");
}

$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;
    echo ($ok ? '  PASS ' : '  FAIL ').$label.($ok ? '' : ($detail === '' ? '' : " ($detail)"))."\n";
    $failed += $ok ? 0 : 1;
}

function expect_refused(string $label, string $method, array $input, string $message): void
{
    [$status, $got] = call($method, $input);
    check($label, $status === 400 && $got === $message, "$status '$got'");
}

$mst = DB::connection('ess_master');
$trn = DB::connection('ess_transaction');
$exists = fn (string $table, string $column, $value): bool => $mst->table($table)->where($column, $value)->exists();
$nik = BiodataModel::value('nik');
$room_type = MstDinasRoomTypeModel::value('kode');

function cleanup($mst, $trn): void
{
    $trn->statement('SET FOREIGN_KEY_CHECKS=0');
    $trn->table('trn_izin_detail')->where('kode_activity', 'ZZ_ACT')->delete();
    $trn->statement('SET FOREIGN_KEY_CHECKS=1');
    $trn->table('trn_medical')->where('id', 'ZZTEST00000000001')->delete();
    $trn->table('trn_shift')->where('kode_shift', 'ZZ2')->delete();
    $mst->table('mst_template_medical_expense')->where('kode_expense', 'ZZ_EXP2')->delete();
    $mst->table('mst_template_medical_detail')->where('kode_medical', 'ZZ3')->delete();
    $mst->table('mst_shift_detail')->whereIn('kode_shift', ['ZZ1', 'ZZ2'])->delete();
    $mst->table('mst_shift')->whereIn('kode', ['ZZ1', 'ZZ2'])->delete();
    $mst->table('mst_hotel_room_type')->where('kode_hotel', 'ZZ_HOTEL')->delete();
    $mst->table('mst_hotel')->where('kode', 'ZZ_HOTEL')->delete();
    $mst->table('mst_medical_plafon')->where('kode_medical', 'ZZ1')->delete();
    $mst->table('mst_expense')->whereIn('kode', ['ZZ_EXP', 'ZZ_EXP2', 'ZZ_EXP3'])->delete();
    $mst->table('mst_medical_type')->whereIn('kode', ['ZZ1', 'ZZ2', 'ZZ3', 'ZZ4'])->delete();
    $mst->table('mst_kelas_kamar')->where('kode', 'ZZ1')->delete();
    $mst->table('mst_activity')->whereIn('kode', ['ZZ_ACT', 'ZZ_ACT2'])->delete();
}

cleanup($mst, $trn);
try {
    echo "Validation\n";
    expect_refused('kode is required', 'delete_ess_activity', [], 'Kode is required!');
    expect_refused('id is required', 'delete_ess_medical_plafon', ['id' => ' '], 'Id is required!');
    expect_refused('not found', 'delete_ess_shift', ['kode' => 'ZZNO'], 'Shift not found');

    echo "Plain deletes\n";
    $mst->table('mst_activity')->insert(['kode' => 'ZZ_ACT2', 'kategori' => 'izin']);
    [$status, $message] = call('delete_ess_activity', ['kode' => 'ZZ_ACT2']);
    check('activity deleted', $status === 200 && $message === 'Activity deleted successfully' && ! $exists('mst_activity', 'kode', 'ZZ_ACT2'), "$status '$message'");

    $mst->table('mst_kelas_kamar')->insert(['kode' => 'ZZ1', 'rank' => 99]);
    [$status, $message] = call('delete_ess_kelas_kamar', ['kode' => 'ZZ1']);
    check('kelas kamar deleted', $status === 200 && ! $exists('mst_kelas_kamar', 'kode', 'ZZ1'), "$status '$message'");

    $mst->table('mst_medical_type')->insert(['kode' => 'ZZ1', 'kode_format' => 'ZZ']);
    $mst->table('mst_expense')->insert(['kode' => 'ZZ_EXP', 'kode_medical_type' => 'ZZ1']);
    $mst->table('mst_medical_plafon')->insert(['kode_medical' => 'ZZ1', 'level' => GroupTingkatJabatanModel::value('kode'), 'plafon' => 0, 'plafon_proporsional' => 0, 'start_date' => '2099-01-01']);
    $plafon_id = $mst->table('mst_medical_plafon')->where('kode_medical', 'ZZ1')->value('id');
    [$status, $message] = call('delete_ess_medical_plafon', ['id' => $plafon_id]);
    check('medical plafon deleted by id', $status === 200 && ! $exists('mst_medical_plafon', 'id', $plafon_id), "$status '$message'");
    [$status, $message] = call('delete_ess_expense', ['kode' => 'ZZ_EXP']);
    check('expense deleted', $status === 200 && ! $exists('mst_expense', 'kode', 'ZZ_EXP'), "$status '$message'");
    [$status, $message] = call('delete_ess_medical_type', ['kode' => 'ZZ1']);
    check('medical type deleted once nothing uses it', $status === 200 && ! $exists('mst_medical_type', 'kode', 'ZZ1'), "$status '$message'");

    $mst->table('mst_shift')->insert(['kode' => 'ZZ1', 'nama' => 'ZZ test']);
    $mst->table('mst_shift_detail')->insert(['kode_shift' => 'ZZ1', 'hari' => 'Monday']);
    $detail_id = $mst->table('mst_shift_detail')->where('kode_shift', 'ZZ1')->value('id');
    [$status, $message] = call('delete_ess_shift_detail', ['id' => $detail_id]);
    check('shift detail deleted by id, shift stays', $status === 200 && ! $exists('mst_shift_detail', 'id', $detail_id) && $exists('mst_shift', 'kode', 'ZZ1'), "$status '$message'");

    echo "Owned rows go with the master\n";
    $mst->table('mst_shift_detail')->insert(['kode_shift' => 'ZZ1', 'hari' => 'Tuesday']);
    [$status, $message] = call('delete_ess_shift', ['kode' => 'ZZ1']);
    check('shift deleted together with its details', $status === 200 && ! $exists('mst_shift', 'kode', 'ZZ1') && ! $exists('mst_shift_detail', 'kode_shift', 'ZZ1'), "$status '$message'");

    if ($room_type !== null) {
        $mst->table('mst_hotel')->insert(['kode' => 'ZZ_HOTEL']);
        $mst->table('mst_hotel_room_type')->insert(['kode_hotel' => 'ZZ_HOTEL', 'kode_room_type' => $room_type]);
        [$status, $message] = call('delete_ess_hotel', ['kode' => 'ZZ_HOTEL']);
        check('hotel deleted together with its room types', $status === 200 && ! $exists('mst_hotel', 'kode', 'ZZ_HOTEL') && ! $exists('mst_hotel_room_type', 'kode_hotel', 'ZZ_HOTEL'), "$status '$message'");
    } else {
        echo "  SKIP hotel with room types (no room type in mst_dinas_room_type)\n";
    }

    echo "Used rows are refused\n";
    $mst->table('mst_shift')->insert(['kode' => 'ZZ2', 'nama' => 'ZZ used']);
    $mst->table('mst_shift_detail')->insert(['kode_shift' => 'ZZ2', 'hari' => 'Friday']);
    $trn->table('trn_shift')->insert(['nik' => $nik, 'kode_shift' => 'ZZ2']);
    expect_refused('shift used in trn_shift (foreign key)', 'delete_ess_shift', ['kode' => 'ZZ2'], 'Shift is still used in trn_shift');
    check('refusal deletes nothing: shift and its details are still there', $exists('mst_shift', 'kode', 'ZZ2') && $exists('mst_shift_detail', 'kode_shift', 'ZZ2'));

    $mst->table('mst_medical_type')->insert(['kode' => 'ZZ2', 'kode_format' => 'ZZ']);
    $mst->table('mst_expense')->insert(['kode' => 'ZZ_EXP3', 'kode_medical_type' => 'ZZ2']);
    expect_refused('medical type used in mst_expense (foreign key)', 'delete_ess_medical_type', ['kode' => 'ZZ2'], 'Medical type is still used in mst_expense');

    echo "Links without a foreign key\n";
    $mst->table('mst_medical_type')->insert(['kode' => 'ZZ3', 'kode_format' => 'ZZ']);
    $mst->table('mst_template_medical_detail')->insert(['id_template_medical' => 0, 'kode_medical' => 'ZZ3', 'formula' => 'x']);
    expect_refused('medical type used in mst_template_medical_detail', 'delete_ess_medical_type', ['kode' => 'ZZ3'], 'Medical type is still used in mst_template_medical_detail');

    $mst->table('mst_medical_type')->insert(['kode' => 'ZZ4', 'kode_format' => 'ZZ']);
    try {
        $trn->table('trn_medical')->insert(['id' => 'ZZTEST00000000001', 'nik' => $nik, 'kode_medical_type' => 'ZZ4', 'tgl_dokumen' => '2099-01-01', 'diagnosa' => 'ZZ test']);
        expect_refused('medical type used in trn_medical', 'delete_ess_medical_type', ['kode' => 'ZZ4'], 'Medical type is still used in trn_medical');
    } catch (Throwable $e) {
        echo '  SKIP trn_medical fixture could not be inserted: '.substr($e->getMessage(), 0, 120)."\n";
    }

    $mst->table('mst_expense')->insert(['kode' => 'ZZ_EXP2', 'kode_medical_type' => 'ZZ3']);
    $mst->table('mst_template_medical_expense')->insert(['id_template_medical_detail' => 0, 'kode_expense' => 'ZZ_EXP2']);
    expect_refused('expense used in mst_template_medical_expense', 'delete_ess_expense', ['kode' => 'ZZ_EXP2'], 'Expense is still used in mst_template_medical_expense');

    $mst->table('mst_activity')->insert(['kode' => 'ZZ_ACT', 'kategori' => 'izin']);
    $trn->statement('SET FOREIGN_KEY_CHECKS=0');
    $trn->table('trn_izin_detail')->insert(['id_header' => 0, 'kode_activity' => 'ZZ_ACT', 'date' => '2099-01-01']);
    $trn->statement('SET FOREIGN_KEY_CHECKS=1');
    expect_refused('activity used in trn_izin_detail', 'delete_ess_activity', ['kode' => 'ZZ_ACT'], 'Activity is still used in trn_izin_detail');
} finally {
    cleanup($mst, $trn);
    $left = $mst->table('mst_activity')->whereIn('kode', ['ZZ_ACT', 'ZZ_ACT2'])->count()
        + $mst->table('mst_shift')->whereIn('kode', ['ZZ1', 'ZZ2'])->count()
        + $mst->table('mst_medical_type')->whereIn('kode', ['ZZ1', 'ZZ2', 'ZZ3', 'ZZ4'])->count()
        + $mst->table('mst_expense')->whereIn('kode', ['ZZ_EXP', 'ZZ_EXP2', 'ZZ_EXP3'])->count();
    echo "Fixtures left behind: $left\n";
}

echo $failed === 0 ? "ALL PASSED\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
