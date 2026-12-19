<?php

namespace App\Console\Commands;

use App\Services\CustomerCommunications;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class QueueCustomerReminders extends Command
{
    protected $signature='intelliride:customer-reminders';
    protected $description='Record eligible pickup, return and overdue communications and queue pending delivery';

    public function handle(CustomerCommunications $communications): int
    {
        $now=CarbonImmutable::now(config('rental.timezone'));
        $pickupEnd=$now->addHours(max(1,config('communications.pickup_hours')));
        DB::table('booking_tb')->where('status','Confirmed')->where('pickup_at','>',$now->toDateTimeString())
            ->where('pickup_at','<=',$pickupEnd->toDateTimeString())->orderBy('ID')->chunkById(100,function($rows) use($communications){
                foreach($rows as $row) $communications->record('pickup_reminder',(int)$row->ID,$row->pickup_at);
            },'ID');
        $returnEnd=$now->addHours(max(1,config('communications.return_hours')));
        DB::table('rental_tb as r')->join('booking_tb as b','b.ID','=','r.booking_id')->where('r.status','Active')
            ->where('b.expected_return_at','<=',$returnEnd->toDateTimeString())->select('r.ID','b.expected_return_at')->orderBy('r.ID')
            ->chunkById(100,function($rows) use($communications,$now){
                foreach($rows as $row){
                    $due=CarbonImmutable::parse($row->expected_return_at,config('rental.timezone'));
                    if($due->greaterThan($now)){
                        $communications->record('return_reminder',(int)$row->ID,$row->expected_return_at);
                    }else{
                        $interval=max(1,config('communications.overdue_hours'));
                        $slot=(int)floor($due->diffInMinutes($now)/(60*$interval));
                        if($slot<max(0,config('communications.max_overdue_reminders'))) $communications->record('overdue_reminder',(int)$row->ID,$row->expected_return_at.':'.$slot);
                    }
                }
            },'r.ID','ID');
        if($communications->emailEnabled()){
            // A lost queue dispatch can be recovered without resending events whose transport began.
            DB::table(CustomerCommunications::TABLE)->where('status','processing')->where('updated_at','<',now()->subMinutes(15))
                ->update(['status'=>'uncertain','failure_code'=>'worker_interrupted','failed_at'=>now(),'updated_at'=>now()]);
            DB::table(CustomerCommunications::TABLE)->where('status','queued')->where('queued_at','<',now()->subMinutes(15))
                ->update(['status'=>'pending','updated_at'=>now()]);
            DB::table(CustomerCommunications::TABLE)->where('status','pending')->orWhere(fn($q)=>$q->where('status','failed')
                ->where('failure_code','preparation_failed')->where('attempts','<',3)->where('failed_at','<',now()->subMinutes(5)))
                ->orderBy('created_at')->limit(100)->pluck('id')->each(fn($id)=>$communications->queue($id));
        }
        $this->info('Eligible customer communication events recorded.');
        return self::SUCCESS;
    }
}
