<?php

namespace App\Services;

use App\Jobs\DeliverCustomerCommunication;
use App\Mail\CustomerTransactionMail;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class CustomerCommunications
{
    public const TABLE = 'customer_communications_tb';

    public function afterCommit(string $kind, int $id, string $occurrence = 'once'): void
    {
        DB::afterCommit(function () use ($kind,$id,$occurrence) {
            try {
                $this->record($kind,$id,$occurrence);
            } catch (Throwable $error) {
                Log::warning('Customer communication could not be recorded.', ['kind'=>$kind,'record_id'=>$id,'error_type'=>$error::class]);
            }
        });
    }

    public function record(string $kind, int $id, string $occurrence = 'once', bool $notify = true): ?string
    {
        if (!Schema::hasTable(self::TABLE)) return null;
        $key = "$kind:$id:$occurrence";
        $existing = DB::table(self::TABLE)->where('event_key',$key)->value('id');
        if ($existing) return $existing;
        $data = app(CustomerCommunicationData::class)->capture($kind,$id);
        if (!$data) return null;

        $recipient = $data['customer']['email'];
        $valid = is_string($recipient) && filter_var($recipient,FILTER_VALIDATE_EMAIL);
        $uuid = (string) Str::uuid();
        $token = bin2hex(random_bytes(32));
        $enabled = $notify && $valid && $this->emailRequested();
        $ready = $enabled && $this->emailEnabled();
        $inserted = DB::table(self::TABLE)->insertOrIgnore([
            'id'=>$uuid,'event_key'=>$key,'kind'=>$kind,'booking_id'=>$data['booking_id'],'customer_id'=>$data['customer_id'],
            'recipient'=>$valid ? Crypt::encryptString($recipient) : null,
            'snapshot'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
            'status'=>$enabled?'pending':(!$notify?'document_only':($valid?'disabled':'no_recipient')),
            'failure_code'=>$enabled && !$ready?'mail_configuration_pending':null,
            'verification_hash'=>hash('sha256',$token),'verification_token'=>Crypt::encryptString($token),
            'verification_expires_at'=>now()->addDays(max(1,config('communications.verification_days'))),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        if (!$inserted) return DB::table(self::TABLE)->where('event_key',$key)->value('id');
        if ($ready) $this->queue($uuid);
        return $uuid;
    }

    private function emailRequested(): bool
    {
        return (bool) config('communications.email_enabled')
            && !preg_match('/^intelliride_(?:qa|codex)_/i', DB::connection()->getDatabaseName());
    }

    public function emailEnabled(): bool
    {
        if (!$this->emailRequested()) return false;
        if (app()->environment('testing')) return true;
        if (!filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) return false;

        return match (config('mail.default')) {
            'resend' => filled(config('services.resend.key')),
            'postmark' => filled(config('services.postmark.key')),
            'ses' => filled(config('services.ses.key')) && filled(config('services.ses.secret')),
            'smtp' => !(config('communications.restricted_smtp') && in_array((int) config('mail.mailers.smtp.port'), [25,465,587], true))
                && filled(config('mail.mailers.smtp.host'))
                && (config('mail.mailers.smtp.host') !== 'smtp.gmail.com'
                    || (filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password')))),
            default => false,
        };
    }

    public function queue(string $id, bool $accessOnly = false): void
    {
        if (!$this->emailEnabled()) return;
        if (!$accessOnly) {
            $claimed=DB::table(self::TABLE)->where('id',$id)->whereIn('status',['pending','failed'])
                ->update(['status'=>'queued','failure_code'=>null,'queued_at'=>now(),'updated_at'=>now()]);
            if (!$claimed) return;
        }
        try {
            DeliverCustomerCommunication::dispatch($id,$accessOnly);
        } catch (Throwable $error) {
            if (!$accessOnly) DB::table(self::TABLE)->where('id',$id)->where('status','queued')
                ->update(['status'=>'pending','updated_at'=>now()]);
            Log::warning('Customer communication could not be queued.', ['communication_id'=>$id,'error_type'=>$error::class]);
        }
    }

    public function deliver(string $id, bool $accessOnly): void
    {
        if (!$this->emailEnabled()) {
            if (!$accessOnly) DB::table(self::TABLE)->where('id',$id)->where('status','queued')
                ->update(['status'=>'pending','failure_code'=>'mail_configuration_pending','updated_at'=>now()]);
            return;
        }
        $row=DB::table(self::TABLE)->where('id',$id)->first();
        if (!$row || $row->revoked_at) return;
        if ($accessOnly && !DB::table(self::TABLE)->where('id',$id)->where('access_pending',true)->update(['access_pending'=>false,'updated_at'=>now()])) return;
        if (!$accessOnly && !DB::table(self::TABLE)->where('id',$id)->where('status','queued')
            ->update(['status'=>'processing','attempts'=>DB::raw('attempts+1'),'updated_at'=>now()])) return;

        $inTransport=false;
        try {
            $customer=DB::table('customer_tb')->where('ID',$row->customer_id)->where('status','Active')->first();
            $email=$customer?->email;
            $original=$row->recipient?Crypt::decryptString($row->recipient):null;
            if (!$email || !filter_var($email,FILTER_VALIDATE_EMAIL) || $email !== $original) {
                if (!$accessOnly) $this->finish($id,'failed','recipient_changed');
                return;
            }
            if (!$accessOnly && str_ends_with($row->kind,'reminder') && !$this->reminderEligible($row)) {
                $this->finish($id,'skipped','event_no_longer_eligible');
                return;
            }
            $docs=app(CustomerDocumentService::class);
            $data=$docs->snapshot($row);
            $link=$docs->verificationUrl($row);
            $path=!$accessOnly && in_array($row->kind,CustomerCommunicationData::DOCUMENTS,true)?$docs->ensurePdf($row):null;
            $access=bin2hex(random_bytes(32));
            DB::table(self::TABLE)->where('id',$id)->update(['access_hash'=>hash('sha256',$access),'access_expires_at'=>now()->addHour(),'updated_at'=>now()]);
            $inTransport=true;
            $result=Mail::to($email)->send(new CustomerTransactionMail($data,$link,$link.'#access='.$access,$path,$accessOnly));
            if (!$accessOnly) DB::table(self::TABLE)->where('id',$id)->update([
                'status'=>'accepted','accepted_at'=>now(),'provider_reference'=>$result?->getMessageId(),'failure_code'=>null,'updated_at'=>now(),
            ]);
        } catch (Throwable $error) {
            if (!$accessOnly) $this->finish($id,$inTransport?'uncertain':'failed',$inTransport?'transport_uncertain':'preparation_failed');
            Log::warning('Customer communication failed.', ['communication_id'=>$id,'error_type'=>$error::class]);
        }
    }

    private function finish(string $id,string $status,string $code): void
    {
        DB::table(self::TABLE)->where('id',$id)->update(['status'=>$status,'failure_code'=>$code,'failed_at'=>now(),'updated_at'=>now()]);
    }

    public function reminderEligible(object $row): bool
    {
        $booking=DB::table('booking_tb')->where('ID',$row->booking_id)->first();
        if (!$booking) return false;
        $now=now(config('rental.timezone'))->format('Y-m-d H:i:s');
        if ($row->kind==='pickup_reminder') return $booking->status==='Confirmed' && $booking->pickup_at>$now;
        $active=DB::table('rental_tb')->where('booking_id',$row->booking_id)->where('status','Active')->exists();
        return $active && ($row->kind==='return_reminder' ? $booking->expected_return_at>$now : $booking->expected_return_at<=$now);
    }
}
