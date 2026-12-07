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
    public function call(string $method, string $path, array $query, array $body, string $nik): array
    {
        if (! $this->on()) {
            throw new HrisStop(503, 'PORTAL_OFF', 'The recruitment portal is not connected.');
        }
        try {
            $r = Http::timeout(config('hris_portal.timeout'))->acceptJson()
                ->withHeaders(['X-Internal-Key' => config('hris_portal.key'), 'X-Nik' => $nik, 'User-Agent' => 'HRIS'])
                ->send($method, config('hris_portal.url').'/api/'.implode('/', array_map('rawurlencode', explode('/', $path))), $method === 'GET' ? ['query' => $query] : ['query' => $query, 'json' => $body]);
        } catch (ConnectionException) {
            throw new HrisStop(503, 'PORTAL_DOWN', 'The recruitment portal does not answer. Try again later.');
        }
        $data = $this->decode((string) $r->body());
        if ($r->status() >= 500) {
            // the details stay in the log of the portal; the screen gets a plain message
            Log::warning('Recruitment portal answered '.$r->status().' to '.$method.' '.$path);

            return [502, ['success' => false, 'message' => 'The recruitment portal could not do this. Try again later.']];
        }

        return [$r->status(), $data];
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
