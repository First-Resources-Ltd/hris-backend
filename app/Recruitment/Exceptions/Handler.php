<?php

namespace App\Recruitment\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\LengthRequiredHttpException;
use Symfony\Component\HttpKernel\Exception\PreconditionFailedHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Illuminate\Support\Facades\Log;
use Throwable;
use Exception;
use Illuminate\Support\Str;
use App\Recruitment\Models\PersonalAccessTokenModel;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $exception) {

        });

        $this->renderable(function (Exception $exception, $request) {
            return $this->error_handler($exception, $request);
        });
    }

    public function logit($msg, $ip, $uri, $code) {
        Log::info($msg);
        Log::info('IP : '.$ip);
        Log::info('URI : '.$uri);
        Log::info('Code : '.$code);
    }

    private function error_handler($exception, $request) {
        $request = request();
        $uri = $request->path();
        $url = $request->url();
        $full_url = $request->fullUrl();
        $ip = $request->ip();
        $res = array();
        $res['success'] = false;
        $res['message'] = '';
        $res['code'] = '';

        if ($exception instanceof BadRequestHttpException) {
            $res['message'] = 'Ops.. Bad Request';
            $res['code'] = 400;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnauthorizedHttpException) {
            $res['message'] = 'Ops.. unauthorized request';
            $res['code'] = 401;
            // $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof AuthenticationException) {
            $res['expired_token'] = true;
            $res['message'] = 'Ops.. Your Session is expired, please re-login and try again';
            $res['code'] = 401;

            $token = $request->header('Authorization');
            if ($token && Str::startsWith($token, 'Bearer ')) {
                $token = str_replace('Bearer ', '', $token);
                $find = stripos($token, '|');
                if ($find) {
                    $tokens = explode('|', $token);
                    $tokenId = $tokens[0];
                    $exist = PersonalAccessTokenModel::find($tokenId);
                    if ($exist) {
                        $exist->expires_at = now(resolve('app_timezone'));
                        $exist->save();
                    }
                }
            }
            // $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof AccessDeniedHttpException) {
            $res['message'] = 'Ops.. Access Denied';
            $res['code'] = 403;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof NotFoundHttpException) {
            $res['message'] = 'Ops.. Not Found';
            $res['code'] = 404;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof MethodNotAllowedHttpException) {
            $res['message'] = 'Ops.. Request method not allowed';
            $res['code'] = 405;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof NotAcceptableHttpException) {
            $res['message'] = 'Ops.. your request is not acceptable';
            $res['code'] = 406;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ConflictHttpException) {
            $res['message'] = 'Ops.. Confict Reqest';
            $res['code'] = 409;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof GoneHttpException) {
            $res['message'] = 'Ops.. Your request has gone';
            $res['code'] = 410;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof LengthRequiredHttpException) {
            $res['message'] = 'Ops.. Request Length not meet the requirement';
            $res['code'] = 411;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof PreconditionFailedHttpException) {
            $res['message'] = 'Ops.. Precondition Failed';
            $res['code'] = 412;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnsupportedMediaTypeHttpException) {
            $res['message'] = 'Ops.. Unsupported Media type';
            $res['code'] = 415;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ValidationException) {
            $res['message'] = $exception->errors();
            $res['code'] = 422;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnprocessableEntityHttpException) {
            $res['message'] = 'Ops.. Unprocessable Entity request';
            $res['code'] = 422;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof TooManyRequestsHttpException) {
            $res['message'] = 'Ops.. Too many request, try again later';
            $res['code'] = 429;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            // keep the throttle's Retry-After (seconds until the limit lifts)
            foreach (array_intersect_key($exception->getHeaders(), ['Retry-After' => 1]) as $name => $value) header("$name: $value");
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof QueryException) {
            $res['message'] = 'Ops.. Something Wrong Happen when processing data. Please try again later';
            $log_message = $exception->getMessage();
            if (strtolower(resolve('app_env')) !== 'production') {
                $res['message'] .= "\n $log_message";
            }
            $res['code'] = 500;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ServiceUnavailableHttpException) {
            $res['message'] = 'Ops.. Sorry service is not available right now, please try again later';
            $res['code'] = 503;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof PostTooLargeException) {
			$maxPostSize = ini_get('post_max_size');
            $res['message'] = "Ops.. Post Size is too large, Only allowed max $maxPostSize";
            $res['code'] = 500;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
    }

    public function exit($res, $code) {

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $content = json_encode($res);
        $contentLength = strlen($content);
        $executionTime = microtime(true) - LARAVEL_START;

        // under PHPUnit return a real response instead of ending the script, so feature tests can assert on it
        if (app()->runningUnitTests()) return response($content, $code)->header('Content-Type', 'application/json; charset=UTF-8');

        /*Set response header*/
		header("Access-Control-Allow-Origin: *");
        // header("Cache-Control: public");
        // header("Cache-Control: max-age=2592000");
		header("Content-Type: application/json; charset=UTF-8");
        header("Content-Length: $contentLength");
        header("X-Elapsed-Time: $executionTime");
        http_response_code($code);
        exit($content);
    }
}
