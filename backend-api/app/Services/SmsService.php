<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SmsService
{
    public function afterCommit(Closure $callback, array $context = []): void
    {
        DB::afterCommit(function () use ($callback, $context) {
            try {
                $callback();
            } catch (Throwable $error) {
                preg_match('/cURL error (\d+)/i', $error->getMessage(), $matches);

                Log::warning('SMS could not be completed.', [
                    ...$context,
                    'error_type' => get_class($error),
                    'curl_error' => $matches[1] ?? null,
                ]);
            }
        });
    }

    public function send(?string $phone, string $message, array $context = []): void
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (preg_match('/^07\d{8}$/', $digits)) {
            $digits = '94' . substr($digits, 1);
        }

        if (! preg_match('/^947\d{8}$/', $digits)) {
            Log::warning('SMS skipped because the customer mobile is invalid.', $context);
            return;
        }

        $settings = config('services.smslenz', []);

        if (
            empty($settings['user_id']) ||
            empty($settings['api_key']) ||
            empty($settings['sender_id']) ||
            empty($settings['sms_url'])
        ) {
            Log::warning('SMS skipped because SMSLenz settings are missing.', $context);
            return;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(8)
            ->post($settings['sms_url'], [
                'user_id' => $settings['user_id'],
                'api_key' => $settings['api_key'],
                'sender_id' => $settings['sender_id'],
                'contact' => '+' . $digits,
                'message' => $message,
            ]);

        if (! $response->successful() || $response->json('success') !== true) {
            Log::warning('SMSLenz did not accept the SMS.', [
                ...$context,
                'http_status' => $response->status(),
            ]);
        }
    }
}
