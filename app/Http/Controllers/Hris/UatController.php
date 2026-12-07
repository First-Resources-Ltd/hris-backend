<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\UatStore;
use Illuminate\Http\Request;

/** Temporary UAT mode, only for an Administrator: the browser gets the data of all employees. */
class UatController extends HrisController
{
    public function state(Request $request, UatStore $store)
    {
        return $this->ok($this->atomic(function () use ($request, $store) {
            $this->audit->add(['action' => 'View', 'route' => '/uat_data', 'detail' => 'All UAT data opened'], $this->user($request));

            return $store->state();
        }));
    }

    public function records(Request $request, UatStore $store)
    {
        $v = $request->validate(['ids' => ['required', 'string', 'regex:/^\d{1,18}(,\d{1,18}){0,499}$/']]);

        return $this->ok($this->atomic(fn () => ['records' => $store->read(array_map('intval', explode(',', $v['ids']))), 'rev' => $store->state()['rev']]));
    }

    public function save(Request $request, UatStore $store)
    {
        // read from the body itself: the general middleware trims and empties texts
        $body = json_decode($request->getContent(), true, 16);
        $set = is_array($body) ? ($body['set'] ?? null) : null;
        $good = is_int($body['rev'] ?? null) && is_string($body['request'] ?? null) && preg_match('/^[0-9a-f-]{36}$/', $body['request'])
            && is_array($set) && $set !== [] && count($set) <= 1000 && array_is_list($set);
        $seen = [];
        foreach ($good ? $set : [] as $i => $s) {
            $good = $good && is_array($s) && is_string($s['collection'] ?? null) && is_string($s['part'] ?? null) && is_string($s['data'] ?? null)
                && preg_match('#^[A-Za-z0-9_/.-]{1,120}$#', $s['collection']) && $s['collection'] !== UatStore::HEAD
                && preg_match('/^[A-Za-z0-9_-]{0,40}$/', $s['part']) && json_validate($s['data']) && ! isset($seen[$s['collection'].'|'.$s['part']]);
            if (! $good) {
                break;
            }
            $seen[$s['collection'].'|'.$s['part']] = true;
            $set[$i] = ['collection' => $s['collection'], 'part' => $s['part'], 'data' => $s['data']];
        }
        if (! $good) {
            throw new HrisStop(422, 'INVALID', 'The data is not correct. Nothing was saved.');
        }

        return $this->ok(['rev' => $this->atomic(fn () => $store->save($body['rev'], $body['request'], $set, $this->user($request)))]);
    }
}
