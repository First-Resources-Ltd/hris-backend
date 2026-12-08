<?php

namespace App\Recruitment\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\File;

class AuthFile
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @param  string|null  ...$guards
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next, ...$guards)
    {
        $guards = empty($guards) ? [null] : $guards;
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $response = $next($request);
        $content = $response->content();
        $content = json_decode($content);
        $content = json_decode(json_encode($content), true);
        // dd($content);
        // var_dump($content);
        // die();

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        if (!is_array($content)) {
            return response()->json(['success' => false, 'message' => 'Content is Empty'], 401);
        }
        if (!isset($content['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path not set'], 401);
        }
        if (empty($content['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path empty'], 401);
        }
        if (!file_exists($content['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File not found'], 401);
        }

        $file_path = $content['file_path'];
        $microtime = microtime();
        $microtime = str_replace(".","", $microtime);
        $microtime = str_replace(" ","_", $microtime);
        $file_type = pathinfo(strtolower($file_path), PATHINFO_EXTENSION);
        $file_name = $microtime.'.'.$file_type;
        $executionTime = microtime(true) - LARAVEL_START;
        $content_type = mime_content_type($file_path);
        // $content_type = 'application/octet-stream';

        $headers = [
            'Access-Control-Allow-Origin' => '*',
            // 'Cache-Control'=> 'public; max-age=2592000',
            'Content-type' => $content_type,
            "Content-Disposition" => "attachment; filename=$file_name",
            'Content-Length'=> filesize($file_path),
            'X-Elapsed-Time', $executionTime
        ];

        return Response::make(file_get_contents($file_path), 200, $headers);
    }
}
