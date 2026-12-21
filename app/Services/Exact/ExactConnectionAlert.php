<?php

namespace App\Services\Exact;

use App\Mail\ExactConnectionFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ExactConnectionAlert
{
    private const CACHE_KEY = 'exact-online.connection-alert-sent';

    private const THROTTLE_HOURS = 6;

    /**
     * Whether the exception means that the Exact Online authorisation itself is broken.
     */
    public static function isAuthorisationError(Throwable $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'oauth2/token')
            || str_contains($message, 'refresh token')
            || str_contains($message, 'unauthorized_client')
            || str_contains($message, 'invalid_grant');
    }

    /**
     * Report a broken Exact Online connection to the log, Sentry and, when configured, by mail.
     * The alert is sent at most once every few hours, because a broken connection fails every job.
     */
    public static function send(string $context, Throwable $exception): bool
    {
        if (! Cache::add(self::CACHE_KEY, true, now()->addHours(self::THROTTLE_HOURS))) {
            return false;
        }

        Log::channel('exact')->critical('Exact Online connection failed: '.$context, [
            'error' => $exception->getMessage(),
        ]);
        report($exception);

        $recipient = config('exactonline.alert_email');
        if (! empty($recipient)) {
            Mail::to($recipient)->send(new ExactConnectionFailed($context, $exception->getMessage()));
        }

        return true;
    }
}
