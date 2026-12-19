<?php

namespace App\Jobs;

use App\Mail\StaffPasswordResetMail;
use App\Models\User;
use App\Services\CustomerCommunications;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Throwable;

class DeliverPasswordReset implements ShouldQueue,ShouldBeEncrypted
{
    use Queueable;
    public int $tries=1;

    public function __construct(public int $userId,public string $token)
    {
        $this->onQueue('communications');
    }

    public function handle(CustomerCommunications $communications): void
    {
        $frontend=config('communications.frontend_url');
        if (!$communications->emailEnabled() || !$frontend || (!app()->environment(['local','testing']) && !str_starts_with($frontend,'https://'))) return;
        $user=User::where('ID',$this->userId)->where('status',true)->first();
        if (!$user || !Password::broker()->tokenExists($user,$this->token)) return;
        if (!Cache::add('intelliride-password-email:'.hash('sha256',$this->token),true,3600)) return;
        $url=$frontend.'/reset-password#'.http_build_query(['token'=>$this->token,'email'=>$user->email], '', '&', PHP_QUERY_RFC3986);
        try {
            Mail::to($user->email)->send(new StaffPasswordResetMail($url));
        } catch(Throwable $error) {
            Log::warning('Password recovery delivery was not confirmed.', ['error_type'=>$error::class]);
        }
    }
}
