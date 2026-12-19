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

    public function sendForEvent(string $message, array $context): void
    {
        $settings = config('services.smslenz', []);
        if (! ($settings['enabled'] ?? false)) {
            return;
        }

        // Synthetic database names must never enable live delivery, even if
        // a local operator deliberately enables SMS for real development data.
        $database = DB::connection()->getDatabaseName();
        if (preg_match('/^intelliride_(?:qa|codex)_/i', $database)) {
            return;
        }

        if (app()->environment('testing')) {
            // Tests may explicitly exercise the HTTP integration, but any
            // request without an installed HTTP fake must fail without I/O.
            Http::preventStrayRequests();
        }

        $event = $context['event'] ?? null;
        $source = match ($event) {
            'booking_confirmation' => ['booking_tb', 'booking_id', 'Confirmed'],
            'rental_handover' => ['rental_tb', 'rental_id', 'Active'],
            default => null,
        };

        if (! $source || ! is_numeric($context[$source[1]] ?? null) || (int) $context[$source[1]] < 1) {
            Log::warning('SMS skipped because the triggering event is invalid.');
            return;
        }

        [$table, $idKey, $status] = $source;
        $recordId = (int) $context[$idKey];
        $context = ['event' => $event, $idKey => $recordId];

        // Resolve the current customer through the persisted business record.
        // A form field, driver's details or historical snapshot cannot select
        // an SMS recipient.
        $customer = DB::table($table.' as record')
            ->join('customer_tb as c', 'c.ID', '=', 'record.customer_id')
            ->where('record.ID', $recordId)
            ->where('record.status', $status)
            ->where('c.status', 'Active')
            ->first(['c.ID as customer_id', 'c.mobile']);

        $phone = $this->normalizeMobile($customer?->mobile);
        if (! $phone) {
            Log::warning('SMS skipped because the event has no valid active customer mobile.', $context);
            return;
        }

        if (
            empty($settings['user_id']) ||
            empty($settings['api_key']) ||
            empty($settings['sender_id']) ||
            empty($settings['sms_url'])
        ) {
            Log::warning('SMS skipped because SMSLenz settings are missing.', $context);
            return;
        }

        // Claim the business event before contacting the gateway. The unique
        // key works across requests and processes. A claim is never retried
        // automatically because a timeout may occur after provider acceptance.
        $claimed = DB::table('sms_delivery_attempts_tb')->insertOrIgnore([
            'event' => $event,
            'record_id' => $recordId,
            'customer_id' => $customer->customer_id,
            'status' => 'attempting',
            'attempted_at' => now(),
        ]);

        if (! $claimed) {
            return;
        }

        $attempt = DB::table('sms_delivery_attempts_tb')
            ->where('event', $event)->where('record_id', $recordId);

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(8)
                ->post($settings['sms_url'], [
                    'user_id' => $settings['user_id'],
                    'api_key' => $settings['api_key'],
                    'sender_id' => $settings['sender_id'],
                    'contact' => $phone,
                    'message' => $message,
                ]);

            $accepted = $response->successful() && $response->json('success') === true;
            $rejected = $response->clientError() || ($response->successful() && $response->json('success') === false);

            $attempt->update([
                'status' => $accepted ? 'accepted' : ($rejected ? 'rejected' : 'uncertain'),
                'http_status' => $response->status(),
                'finished_at' => now(),
            ]);

            if (! $accepted) {
                Log::warning('SMSLenz did not confirm acceptance of the SMS.', [
                    ...$context,
                    'http_status' => $response->status(),
                ]);
            }
        } catch (Throwable $error) {
            $attempt->update(['status' => 'uncertain', 'finished_at' => now()]);
            throw $error;
        }
    }

    private function normalizeMobile(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if (! preg_match('/^\+?[0-9 ()-]+$/D', $phone)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($digits, '0094')) {
            $digits = substr($digits, 2);
        } elseif (preg_match('/^07\d{8}$/D', $digits)) {
            $digits = '94'.substr($digits, 1);
        }

        // A seven-zero subscriber number is a known fixture placeholder.
        if (! preg_match('/^947\d{8}$/D', $digits) || str_ends_with($digits, '0000000')) {
            return null;
        }

        return '+'.$digits;
    }
}
