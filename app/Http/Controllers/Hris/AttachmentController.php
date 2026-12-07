<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\PolicyService;
use App\Services\Hris\SalaryVault;
use App\Services\Hris\SchemaService;
use App\Services\Hris\SensitiveData;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files of an employee or a transaction. The content is checked (not the name), encrypted, and kept outside the web
 * folder under a random name. The rights are those of the employee or the transaction.
 */
class AttachmentController extends HrisController
{
    private const TYPES = ['PDF' => 'application/pdf', 'JPG' => 'image/jpeg', 'PNG' => 'image/png'];

    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private SchemaService $schema,
        private PolicyService $policies, private SalaryVault $vault, private SensitiveData $sensitive)
    {
        parent::__construct($sessions, $audit, $access);
    }

    public function index(Request $request)
    {
        $v = $request->validate(['owner_type' => ['required', 'in:employee,transaction'], 'owner_id' => ['required', 'integer', 'min:1']]);
        $this->owner($request, $v['owner_type'], (int) $v['owner_id']);

        return $this->ok($this->db()->table('attachments')->where('owner_type', $v['owner_type'])->where('owner_id', $v['owner_id'])->where('is_active', true)->orderBy('id')
            ->get()->map(fn ($a) => $this->view($a)));
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'owner_type' => ['required', 'in:employee,transaction'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string'],
        ]);
        $employee = $this->owner($request, $v['owner_type'], (int) $v['owner_id'], 'Edit');
        $content = base64_decode($v['content'], true);
        $limit = max(0.1, min(10, (float) ($this->policies->value('emp', 'doc_max_mb') ?: 2)));
        if ($content === false || $content === '' || strlen($content) > $limit * 1024 * 1024) {
            throw new HrisStop(422, 'FILE', "Choose a file of at most $limit MB.");
        }
        $allowed = array_map(fn ($x) => strtoupper(trim($x)), explode(',', (string) ($this->policies->value('emp', 'doc_types') ?: 'PDF,JPG,PNG')));
        $type = array_search((new \finfo(FILEINFO_MIME_TYPE))->buffer($content), self::TYPES, true);
        if ($type === false || ! in_array($type, $allowed, true)) {
            throw new HrisStop(422, 'FILE', 'This type of file is not allowed. Use: '.implode(', ', array_intersect($allowed, array_keys(self::TYPES))).'.');
        }
        $me = $this->user($request);
        $key = (string) Str::uuid();
        // no folders or control characters in the name that is shown later
        $name = trim(preg_replace('/[\x00-\x1f\x7f\/\\\\:*?"<>|]+/u', ' ', $v['name'])) ?: 'file';
        $disk = Storage::build(['driver' => 'local', 'root' => storage_path('hris-files'), 'throw' => true]);
        $disk->put($key, $this->sensitive->seal('attachment:'.$key, base64_encode($content))['encrypted']);
        try {
            return $this->ok($this->atomic(function () use ($v, $employee, $key, $name, $type, $content, $me) {
                $id = $this->db()->table('attachments')->insertGetId(['owner_type' => $v['owner_type'], 'owner_id' => $v['owner_id'], 'employee_id' => $employee, 'category' => $v['category'] ?? null,
                    'file_name_encrypted' => $this->vault->seal(SalaryVault::purpose('attachments.file_name', $key), $name), 'mime_type' => self::TYPES[$type], 'size' => strlen($content),
                    'storage_key' => $key, 'content_hash' => hash_hmac('sha256', $content, 'attachment|'.config('hris.hash_key')), 'is_active' => true, 'created_at' => HrisTime::now(), 'created_by' => $me->id]);
                $this->log($me, 'Add', $v['owner_type'], (int) $v['owner_id'], $id);

                return $this->view($this->db()->table('attachments')->where('id', $id)->first());
            }), 201);
        } catch (\Throwable $e) {
            $disk->delete($key);
            throw $e;
        }
    }

    /** The content as base64. Opening a file is written in the audit. */
    public function show(Request $request, string $id)
    {
        $a = $this->find((int) $id);
        $this->owner($request, $a->owner_type, (int) $a->owner_id);
        $me = $this->user($request);
        $disk = Storage::build(['driver' => 'local', 'root' => storage_path('hris-files'), 'throw' => true]);
        $content = base64_decode((string) $this->sensitive->open('attachment:'.$a->storage_key, $disk->get($a->storage_key)), true);
        if ($content === false || ! hash_equals($a->content_hash, hash_hmac('sha256', $content, 'attachment|'.config('hris.hash_key')))) {
            throw new HrisStop(500, 'DAMAGED', 'This file was changed or is damaged.');
        }
        $this->atomic(fn () => $this->log($me, 'Open', $a->owner_type, (int) $a->owner_id, $a->id));

        return $this->ok($this->view($a) + ['content' => base64_encode($content)]);
    }

    /** The file is hidden and stays stored. */
    public function remove(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $a = $this->find((int) $id);
        $this->owner($request, $a->owner_type, (int) $a->owner_id, 'Edit');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($a, $v, $me) {
            $this->saveVersion('attachments', $a->id, $v['version'], ['is_active' => false], $me);
            $this->log($me, 'Delete', $a->owner_type, (int) $a->owner_id, $a->id);

            return ['id' => $a->id];
        }));
    }

    private function find(int $id): object
    {
        return $this->db()->table('attachments')->where('id', $id)->where('is_active', true)->first() ?? throw new HrisStop(404, 'NOT_FOUND', 'This file is not found.');
    }

    /** Checks the menu, the button and the data scope. @return ?int the employee */
    private function owner(Request $request, string $type, int $id, ?string $button = null): ?int
    {
        $missing = new HrisStop(404, 'NOT_FOUND', 'The record of this file is not found.');
        $side = $button === null ? 'open' : 'edit';
        if ($type === 'employee') {
            $menu = config('hris_employee.menu');
            $this->allow($request, $menu, $this->schema->menus($menu)[$side], $button);

            return $this->scope->employees($this->user($request))->where('employees.id', $id)->exists() ? $id : throw $missing;
        }
        $name = $this->db()->table('transactions')->where('id', $id)->value('type') ?? throw $missing;
        $menus = $this->schema->transaction($name)['menus'] ?? $this->schema->menus($name);
        $this->allow($request, $name, $menus[$side], $button);
        $t = $this->scope->transactions($this->user($request))->where('transactions.id', $id)->first(['transactions.employee_id']) ?? throw $missing;

        return $t->employee_id;
    }

    private function view(object $a): array
    {
        return ['id' => $a->id, 'version' => $a->version, 'category' => $a->category, 'name' => $this->vault->open(SalaryVault::purpose('attachments.file_name', $a->storage_key), $a->file_name_encrypted),
            'mime_type' => $a->mime_type, 'size' => $a->size, 'created_at' => $a->created_at];
    }

    private function log(object $me, string $action, string $type, int $owner, int $file): void
    {
        $this->audit->add(['action' => $action, 'route' => $type === 'employee' ? config('hris_employee.menu') : $this->db()->table('transactions')->where('id', $owner)->value('type'),
            'record' => "File #$file", 'detail' => "$type #$owner"], $me);
    }
}
