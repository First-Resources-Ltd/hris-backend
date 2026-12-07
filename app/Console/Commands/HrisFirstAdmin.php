<?php

namespace App\Console\Commands;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\PasswordService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HrisFirstAdmin extends Command
{
    protected $signature = 'hris:first-admin {user_id} {name} {--file= : new file for the one-time password}';

    protected $description = 'Creates the first Administrator. The one-time password is only written to the file, never shown';

    public function handle(PasswordService $passwords, AuditService $audit): int
    {
        $id = (string) $this->argument('user_id');
        $name = trim((string) $this->argument('name'));
        $file = (string) $this->option('file');
        if (! preg_match('/^[A-Za-z0-9._@-]{1,50}$/', $id) || $name === '' || $file === '' || file_exists($file)) {
            $this->error('Give a user ID, a name, and --file with the path of a file that does not exist yet.');

            return self::FAILURE;
        }
        $db = DB::connection('hris');
        $handle = @fopen($file, 'x');
        if (! $handle) {
            $this->error('The file cannot be created.');

            return self::FAILURE;
        }
        $password = $passwords->oneTime();
        try {
            $db->transaction(function () use ($db, $id, $name, $password, $passwords, $audit, $handle) {
                $db->table('settings')->where('setting_key', 'audit_head')->lockForUpdate()->first();
                if ($db->table('users')->lockForUpdate()->exists()) {
                    throw new \DomainException('There are already users. Nothing was changed.');
                }
                $now = HrisTime::now();
                $group = $db->table('access_groups')->insertGetId([
                    'code' => 'ADM', 'name' => 'Administrator', 'type' => 'Administrator', 'is_core' => true,
                    'member_rule' => json_encode(['member' => 'User', 'trustee' => 'All']),
                    'criteria' => json_encode(['org' => false, 'jl' => false, 'loc' => false, 'dep' => false]),
                    'data_scope' => json_encode(['loc' => [], 'jl' => [], 'org' => []]), 'created_at' => $now,
                ]);
                $db->table('users')->insert([
                    'user_id' => $id, 'name' => $name, 'employee_no' => ctype_digit($id) ? $id : null, 'group_id' => $group, 'is_admin_view' => true,
                    'password_hash' => $passwords->hash($password), 'must_change_password' => true, 'created_at' => $now,
                ]);
                $audit->add(['action' => 'Add', 'record' => $id, 'user_code' => 'SERVER', 'detail' => 'First Administrator, created on the server']);
                if (fwrite($handle, "User ID: $id\r\nOne-time password: $password\r\nSign in, change the password, then delete this file.\r\n") === false) {
                    throw new \RuntimeException('The file cannot be written.');
                }
            });
        } catch (\Throwable $e) {
            fclose($handle);
            unlink($file);
            $this->error($e instanceof \DomainException ? $e->getMessage() : 'The Administrator was not created ('.$e::class.').');

            return self::FAILURE;
        }
        fclose($handle);
        $this->info('The Administrator was created. The one-time password is in the file and is not shown here.');

        return self::SUCCESS;
    }
}
