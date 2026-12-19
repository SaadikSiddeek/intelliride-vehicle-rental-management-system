<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::command('intelliride:customer-reminders')->everyTenMinutes()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('intelliride:clear-expired-agent-context', function () {
    DB::table('agent_messages_tb')->whereIn('conversation_id', DB::table('agent_conversations_tb')->where('expires_at', '<=', now())->select('id'))->where('payload', '!=', '')->update(['payload'=>'']);
    DB::table('agent_conversations_tb')->where('expires_at', '<=', now())->update(['customer_draft' => null, 'report' => null, 'transcript' => null]);
    DB::table('agent_actions_tb')->where('expires_at', '<=', now())->where('status', 'pending')->update(['payload' => null, 'status' => 'expired', 'resolved_at' => now()]);
})->purpose('Redact expired agent drafts, filters and pending action payloads')->hourly();
