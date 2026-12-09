<?php

namespace App\Services\Hris;

use App\Http\Controllers\Hris\HrisStop;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Calls an HR endpoint of the recruitment portal for the NIK of the signed-in HRIS user (config/hris_portal.php). */
class RecruitmentPortal
{
    public function on(): bool
    {
        return config('hris_portal.url') !== '' && config('hris_portal.key') !== '' && config('hris_portal.salt') !== '';
    }

    /** @return array{0:int,1:mixed} the status and the decoded answer */
    /** @param string[] $keys the rights of the user as keys of the old app (RecruitmentAccess), which the portal checks for HRIS calls */
    /**
     * @param  array<string,array{name:string,content:string}>  $files  sent as multipart with the body (uploads of the candidate documents)
     * @return array{0:int,1:mixed,2?:array{body:string,type:string,name:string}} the status, the decoded answer and, when the portal
     *                                                                             sends a file (CV, document, letter), its bytes
     */
    public function call(string $method, string $path, array $query, array $body, string $nik, array $keys = [], array $files = []): array
    {
        if (! $this->on()) {
            throw new HrisStop(503, 'PORTAL_OFF', 'The recruitment portal is not connected.');
        }
        try {
            $http = Http::timeout(config('hris_portal.timeout'))->acceptJson()
                ->withHeaders(['X-Internal-Key' => config('hris_portal.key'), 'X-Nik' => $nik, 'X-Hris-Keys' => implode(',', $keys), 'User-Agent' => 'HRIS']);
            $url = config('hris_portal.url').'/api/'.implode('/', array_map('rawurlencode', explode('/', $path)));
            if ($files !== []) {
                // an upload: the file and the other fields as one multipart form, as the old app sent them
                foreach ($files as $field => $file) {
                    $http = $http->attach($field, $file['content'], $file['name']);
                }
                // PHP reads a multipart form only on POST: a change of an upload goes as POST with _method, as the old app sent it
                if ($method !== 'POST') {
                    $body['_method'] = $method;
                }
                $r = $http->send('POST', $url, ['query' => $query, 'multipart' => $this->multipart($body)]);
            } else {
                $r = $http->send($method, $url, $method === 'GET' ? ['query' => $query] : ['query' => $query, 'json' => $body]);
            }
        } catch (ConnectionException) {
            throw new HrisStop(503, 'PORTAL_DOWN', 'The recruitment portal does not answer. Try again later.');
        }
        // a file (download) comes back as it is, with its type and name
        $disposition = (string) $r->header('Content-Disposition');
        if ($r->successful() && stripos($disposition, 'filename') !== false) {
            $name = preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m) ? rawurldecode($m[1]) : basename($path);

            return [$r->status(), null, ['body' => (string) $r->body(), 'type' => (string) ($r->header('Content-Type') ?: 'application/octet-stream'), 'name' => $name]];
        }
        $data = $this->decode((string) $r->body());
        if ($r->status() >= 500) {
            // the details stay in the log of the portal; the screen gets a plain message
            Log::warning('Recruitment portal answered '.$r->status().' to '.$method.' '.$path);

            return [502, ['success' => false, 'message' => 'The recruitment portal could not do this. Try again later.']];
        }

        return [$r->status(), $data];
    }

    /** The fields of a multipart form (arrays as name[key]). */
    private function multipart(array $body, string $prefix = ''): array
    {
        $out = [];
        foreach ($body as $k => $v) {
            $name = $prefix === '' ? (string) $k : $prefix.'['.$k.']';
            if (is_array($v)) {
                array_push($out, ...$this->multipart($v, $name));
            } elseif ($v !== null) {
                $out[] = ['name' => $name, 'contents' => is_bool($v) ? ($v ? '1' : '0') : (string) $v];
            }
        }

        return $out;
    }

    /** The portal encrypts its answers: AES-256-CBC with its APP_SALT, the IV (base64, 24 characters) at the end. */
    public function decode(string $text): mixed
    {
        $text = trim($text);
        $json = json_decode($text, true);
        if (is_array($json)) {
            return $json;
        }
        if (is_string($json)) {
            $text = $json;
        }
        if (strlen($text) < 25) {
            return null;
        }
        $plain = openssl_decrypt(substr($text, 0, -24), 'aes-256-cbc', config('hris_portal.salt'), 0, base64_decode(substr($text, -24)));

        return $plain === false ? null : json_decode($plain, true);
    }
}
