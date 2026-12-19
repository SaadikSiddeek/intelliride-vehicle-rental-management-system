<?php

use App\Jobs\DeliverCustomerCommunication;
use App\Mail\CustomerTransactionMail;
use App\Models\User;
use App\Services\CustomerCommunications;
use App\Services\CustomerDocumentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') throw new RuntimeException('Isolated SQLite required.');
    Artisan::call('migrate',['--force'=>true]);
    Artisan::call('db:seed',['--force'=>true]);
    Queue::fake();
    Mail::fake();
    Storage::fake('customer_communications');
    Storage::fake('customer_documents');
    Storage::fake('registered_vehicles');
    config(['communications.email_enabled'=>true,'communications.frontend_url'=>'https://intelliride.example.test','services.smslenz.enabled'=>false]);
    DB::table('users_tb')->insert(['ID'=>1,'role_id'=>1,'branch_id'=>1,'username'=>'QA Owner','email'=>'qa-owner@example.test','password'=>'unused','user_type'=>'super_admin','status'=>true]);
    DB::table('authorization_state_tb')->where('ID',1)->update(['enabled'=>true]);
    Sanctum::actingAs(User::findOrFail(1));
    DB::table('vehicle_brand_tb')->insert(['ID'=>1,'brand_name'=>'Toyota']);
    DB::table('vehicle_model_tb')->insert(['ID'=>1,'brand_id'=>1,'fuel_type_id'=>1,'transmission_type_id'=>1,'model_name'=>'Corolla']);
    DB::table('vehicle_tb')->insert(['ID'=>1,'branch_id'=>1,'category_id'=>1,'brand_id'=>1,'model_id'=>1,'fuel_type_id'=>1,'transmission_type_id'=>1,'vehicle_number'=>'QA-001','mileage'=>1000,'status'=>'Available']);
    DB::table('customer_tb')->insert([
        ['ID'=>1,'customer_type'=>'Local','full_name'=>'Synthetic Customer','mobile'=>'0000000000','email'=>'customer@example.test','status'=>'Active'],
        ['ID'=>2,'customer_type'=>'Local','full_name'=>'Other Customer','mobile'=>'0000000000','email'=>'other@example.test','status'=>'Active'],
    ]);
    DB::table('rental_package_tb')->insert(['ID'=>1,'vehicle_id'=>1,'package_name'=>'Daily','billing_unit'=>'day','rate_per_unit'=>'1000.00','included_km_per_unit'=>100,'extra_km_charge'=>'10.00','security_deposit'=>'100.00','minimum_units'=>1,'status'=>true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00','Asia/Colombo'));
});

function communicationBooking(array $changes=[]):array {
    return array_replace(['customer_id'=>1,'vehicle_id'=>1,'package_id'=>1,'pickup_branch_id'=>1,'return_branch_id'=>1,
        'pickup_at'=>'2026-12-01T10:00','expected_return_at'=>'2026-12-02T10:00','status'=>'Confirmed'], $changes);
}

function communicationRow(string $kind) {
    return DB::table(CustomerCommunications::TABLE)->where('kind',$kind)->first();
}

function communicationRun(object $row):array {
    app(CustomerCommunications::class)->deliver($row->id,false);
    $updated=DB::table(CustomerCommunications::TABLE)->where('id',$row->id)->first();
    expect($updated->status)->toBe('accepted');
    $mail=Mail::sent(CustomerTransactionMail::class)->last();
    if ($updated->pdf_path) {
        $bytes=Storage::disk('customer_communications')->get($updated->pdf_path);
        expect($bytes)->toStartWith('%PDF-')->and(hash('sha256',$bytes))->toBe($updated->pdf_checksum);
        $dir=getenv('INTELLIRIDE_DOCUMENT_SAMPLE_DIR');
        if ($dir && is_dir($dir)) file_put_contents($dir.DIRECTORY_SEPARATOR.$updated->kind.'.pdf',$bytes);
    }
    return [$updated,$mail];
}

it('creates a confirmed booking email once, produces a real PDF, and separates public and private verification',function(){
    $payload=communicationBooking(['request_id'=>(string)Str::uuid()]);
    $booking=$this->postJson('/api/save_booking',$payload)->assertCreated()->json('data.ID');
    $this->postJson('/api/save_booking',$payload)->assertOk();
    $row=communicationRow('booking_confirmed');
    expect($row)->not->toBeNull();
    expect(DB::table(CustomerCommunications::TABLE)->count())->toBe(1);
    $this->postJson('/api/customer-communications/generate',['reference'=>'BKG-000001'])->assertOk()->assertJsonPath('documents',1);
    Queue::assertPushed(DeliverCustomerCommunication::class,1);
    [$row,$mail]=communicationRun($row);
    expect($mail->hasTo('customer@example.test'))->toBeTrue();
    expect($mail->data['financial']['Outstanding balance'])->toBe('1000.00');
    expect($mail->pdfPath)->toBe($row->pdf_path);
    $original = Storage::disk('customer_communications')->get($row->pdf_path);
    Storage::disk('customer_communications')->delete($row->pdf_path);
    app(CustomerDocumentService::class)->ensurePdf($row);
    expect(Storage::disk('customer_communications')->get($row->pdf_path))->toBe($original);
    expect($mail->render())->toContain('Booking confirmation','IntelliRide');
    app(CustomerCommunications::class)->deliver($row->id,false);
    Mail::assertSentCount(1);

    $token=Crypt::decryptString($row->verification_token);
    $url='/api/customer-verification/'.$token;
    $this->getJson($url)->assertOk()->assertJsonPath('reference','BKG-000001')->assertJsonMissingPath('customer')->assertJsonMissingPath('financial');
    $this->getJson($url.'/details')->assertForbidden();
    $access=explode('#access=',$mail->accessUrl)[1];
    $headers=['X-Document-Access'=>$access];
    $this->getJson($url.'/details',$headers)->assertOk()->assertJsonPath('customer.name','Synthetic Customer');
    $this->get($url.'/documents/'.$row->id,$headers)->assertOk()->assertHeader('Content-Type','application/pdf');
    $this->getJson('/api/customer-verification/'.str_repeat('f',64))->assertNotFound();
    $this->travel(2)->hours();
    $this->getJson($url.'/details',$headers)->assertForbidden();
    $this->postJson($url.'/access')->assertAccepted();
    $this->postJson($url.'/access')->assertAccepted();
    app(CustomerCommunications::class)->deliver($row->id,true);
    app(CustomerCommunications::class)->deliver($row->id,true);
    Mail::assertSentCount(2);
    $newAccess=explode('#access=',Mail::sent(CustomerTransactionMail::class)->last()->accessUrl)[1];
    $this->getJson($url.'/details',['X-Document-Access'=>$newAccess])->assertOk();
    $this->postJson('/api/customer-communications/'.$row->id.'/revoke')->assertNoContent();
    $this->getJson($url)->assertGone();
});

it('issues accurate handover, partial payment, final paid invoice and deposit refund documents',function(){
    $booking=$this->postJson('/api/save_booking',communicationBooking())->assertCreated()->json('data.ID');
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00','Asia/Colombo'));
    $rental=$this->postJson('/api/save_handover',[
        'booking_id'=>$booking,'actual_pickup_at'=>'2026-12-01T10:00','starting_odometer'=>1100,'pickup_fuel_litres'=>'30.000',
        'driver_name'=>'Synthetic driver','driver_document_number'=>'TEST-NIC','driver_licence_number'=>'TEST-LICENCE','driver_licence_expiry'=>'2027-12-31',
        'identity_verified'=>true,'licence_verified'=>true,'agreement_accepted'=>true,'agreement_reference'=>'QA-AGR',
        'condition_notes'=>'Inspected','deposit_received'=>'100.00','deposit_method'=>'cash',
    ])->assertCreated()->json('data.ID');
    [$active,$activeMail]=communicationRun(communicationRow('rental_activated'));
    expect($activeMail->data['payment_status'])->toBe('Unpaid');
    $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00','Asia/Colombo'));
    $return=$this->postJson('/api/save_return_assessment',['rental_id'=>$rental,'actual_return_at'=>'2026-12-02T10:00','ending_odometer'=>1150,'return_fuel_litres'=>'30.000','condition_notes'=>'Inspected','damage_estimate'=>'0.00','damage_charge'=>'0.00','vehicle_after_return'=>'Inspection Required','apply_deposit'=>false,'status'=>'Pending Review'])->assertOk()->json('data.ID');
    $review=$this->postJson('/api/fetch_return_data',['upd_id'=>$return])->assertOk()->json('data');
    $invoice=$this->postJson('/api/finalize_return',['upd_id'=>$return,'revision'=>$review['revision'],'review_hash'=>$review['calculation']['review_hash'],'review_approved'=>true,'review_notes'=>'Synthetic review'])->assertOk()->json('data.invoice_id');
    [$completed,$completeMail]=communicationRun(communicationRow('rental_completed'));
    expect($completeMail->data['payment_status'])->toBe('Unpaid');
    expect(communicationRow('invoice_paid'))->toBeNull();
    $payment=['invoice_id'=>$invoice,'request_id'=>(string)Str::uuid(),'amount'=>'400.00','method'=>'cash','paid_on'=>'2026-12-02','approved'=>true];
    $this->postJson('/api/save_invoice_payment',$payment)->assertOk();
    $this->postJson('/api/save_invoice_payment',$payment)->assertOk();
    [$receipt,$receiptMail]=communicationRun(communicationRow('payment_received'));
    expect($receiptMail->data['financial']['Outstanding balance'])->toBe('600.00');
    $this->postJson('/api/save_invoice_payment',[...$payment,'request_id'=>(string)Str::uuid(),'amount'=>'600.00'])->assertOk();
    [$paid,$paidMail]=communicationRun(communicationRow('invoice_paid'));
    expect($paidMail->data['payment_status'])->toBe('Paid')->and($paidMail->data['financial']['Outstanding balance'])->toBe('0.00');
    expect(app(CustomerDocumentService::class)->snapshot($completed)['payment_status'])->toBe('Unpaid');
    $this->postJson('/api/save_deposit_refund',['invoice_id'=>$invoice,'request_id'=>(string)Str::uuid(),'amount'=>'100.00','method'=>'cash','reason'=>'Synthetic refund approved','approved'=>true])->assertOk();
    [$refund,$refundMail]=communicationRun(communicationRow('refund_recorded'));
    expect($refundMail->data['financial']['Refund recorded'])->toBe('100.00');
});

it('deduplicates scheduled pickup reminders and suppresses cancelled booking reminders',function(){
    $id=$this->postJson('/api/save_booking',communicationBooking())->assertCreated()->json('data.ID');
    Artisan::call('intelliride:customer-reminders');
    Artisan::call('intelliride:customer-reminders');
    expect(DB::table(CustomerCommunications::TABLE)->where('kind','pickup_reminder')->count())->toBe(1);
    $this->postJson('/api/booking_status',['upd_id'=>$id,'status'=>'Cancelled'])->assertOk();
    app(CustomerCommunications::class)->deliver(communicationRow('pickup_reminder')->id,false);
    expect(communicationRow('pickup_reminder')->status)->toBe('skipped');
    expect(communicationRow('booking_cancelled'))->not->toBeNull();
    Mail::assertNothingSent();
});

it('rejects cross-customer document access and does not record rolled back transactions',function(){
    $booking=$this->postJson('/api/save_booking',communicationBooking())->assertCreated()->json('data.ID');
    [$row,$mail]=communicationRun(communicationRow('booking_confirmed'));
    $token=Crypt::decryptString($row->verification_token);
    $access=explode('#access=',$mail->accessUrl)[1];
    $headers=['X-Document-Access'=>$access];
    DB::table('customer_document_tb')->insert(['ID'=>9,'customer_id'=>1,'kind'=>'nic_front','path'=>'customer_1/private.png']);
    Storage::disk('customer_documents')->put('customer_1/private.png','synthetic owner bytes');
    $this->get('/api/customer-verification/'.$token.'/identity/9',$headers)->assertOk();
    DB::table('customer_document_tb')->insert(['ID'=>10,'customer_id'=>2,'kind'=>'nic_front','path'=>'customer_2/private.png']);
    Storage::disk('customer_documents')->put('customer_2/private.png','synthetic bytes');
    $this->get('/api/customer-verification/'.$token.'/identity/10',$headers)->assertNotFound();
    DB::beginTransaction();
    app(CustomerCommunications::class)->afterCommit('booking_confirmed',$booking,'rollback-test');
    DB::rollBack();
    expect(DB::table(CustomerCommunications::TABLE)->count())->toBe(1);
    DB::table(CustomerCommunications::TABLE)->where('id',$row->id)->update(['verification_expires_at'=>now()->subSecond()]);
    $this->getJson('/api/customer-verification/'.$token)->assertGone();
    DB::table('users_tb')->insert(['ID'=>2,'role_id'=>1,'branch_id'=>1,'username'=>'Restricted','email'=>'restricted@example.test','password'=>'unused','user_type'=>'user','status'=>true]);
    Sanctum::actingAs(User::findOrFail(2));
    $this->getJson('/api/customer-communications')->assertForbidden();
});

it('generates an embedded vehicle image and limits return and overdue reminders',function(){
    $file='vehicle_1/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa.png';
    $image=imagecreatetruecolor(320,160);
    imagefill($image,0,0,imagecolorallocate($image,60,95,140));
    ob_start(); imagepng($image); $bytes=ob_get_clean(); imagedestroy($image);
    Storage::disk('registered_vehicles')->put($file,$bytes);
    DB::table('vehicle_images_tb')->insert(['vehicle_id'=>1,'path'=>$file]);
    $booking=$this->postJson('/api/save_booking',communicationBooking())->assertCreated()->json('data.ID');
    [$row,$mail]=communicationRun(communicationRow('booking_confirmed'));
    expect($mail->data['photo_data'])->toStartWith('data:image/jpeg;base64,');
    $token=Crypt::decryptString($row->verification_token);
    $access=explode('#access=',$mail->accessUrl)[1];
    $this->getJson('/api/customer-verification/'.$token.'/details',['X-Document-Access'=>$access])->assertOk()->assertJsonCount(1,'vehicle.gallery');
    $this->getJson('/api/customer-verification/'.$token)->assertOk()->assertJsonMissingPath('vehicle.gallery');
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00','Asia/Colombo'));
    $this->postJson('/api/save_handover',[
        'booking_id'=>$booking,'actual_pickup_at'=>'2026-12-01T10:00','starting_odometer'=>1100,'pickup_fuel_litres'=>'30.000',
        'driver_name'=>'Synthetic driver','driver_document_number'=>'TEST-NIC','driver_licence_number'=>'TEST-LICENCE','driver_licence_expiry'=>'2027-12-31',
        'identity_verified'=>true,'licence_verified'=>true,'agreement_accepted'=>true,'agreement_reference'=>'QA-AGR',
        'condition_notes'=>'Inspected','deposit_received'=>'100.00','deposit_method'=>'cash',
    ])->assertCreated();
    Artisan::call('intelliride:customer-reminders');
    Artisan::call('intelliride:customer-reminders');
    expect(DB::table(CustomerCommunications::TABLE)->where('kind','return_reminder')->count())->toBe(1);
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:05','Asia/Colombo'));
    Artisan::call('intelliride:customer-reminders');
    Artisan::call('intelliride:customer-reminders');
    expect(DB::table(CustomerCommunications::TABLE)->where('kind','overdue_reminder')->count())->toBe(1);
    $this->travel(1)->days();
    Artisan::call('intelliride:customer-reminders');
    expect(DB::table(CustomerCommunications::TABLE)->where('kind','overdue_reminder')->count())->toBe(2);
    $this->travel(4)->days();
    Artisan::call('intelliride:customer-reminders');
    expect(DB::table(CustomerCommunications::TABLE)->where('kind','overdue_reminder')->count())->toBe(2);
});

it('retries preparation errors but never automatically repeats a transport failure',function(){
    $this->postJson('/api/save_booking',communicationBooking())->assertCreated();
    $row=communicationRow('booking_confirmed');
    config(['communications.frontend_url'=>'']);
    app(CustomerCommunications::class)->deliver($row->id,false);
    expect(communicationRow('booking_confirmed')->status)->toBe('failed');
    Mail::assertNothingSent();
    config(['communications.frontend_url'=>'https://intelliride.example.test']);
    app(CustomerCommunications::class)->queue($row->id);
    Mail::shouldReceive('to')->once()->with('customer@example.test')->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Synthetic transport failure'));
    app(CustomerCommunications::class)->deliver($row->id,false);
    expect(communicationRow('booking_confirmed')->status)->toBe('uncertain');
    app(CustomerCommunications::class)->queue($row->id);
    app(CustomerCommunications::class)->deliver($row->id,false);
    expect(communicationRow('booking_confirmed')->attempts)->toBe(2);
});

it('queues a secure password recovery for active staff and consumes the native broker token once',function(){
    $this->postJson('/api/password/request',['email'=>'qa-owner@example.test'])->assertOk();
    $this->postJson('/api/password/request',['email'=>'does-not-exist@example.test'])->assertOk();
    Queue::assertPushed(\App\Jobs\DeliverPasswordReset::class,1);
    $job=Queue::pushed(\App\Jobs\DeliverPasswordReset::class)->first();
    $job->handle(app(CustomerCommunications::class));
    $job->handle(app(CustomerCommunications::class));
    Mail::assertSent(\App\Mail\StaffPasswordResetMail::class,1);
    $mail=Mail::sent(\App\Mail\StaffPasswordResetMail::class)->first();
    expect($mail->resetUrl)->toStartWith('https://intelliride.example.test/reset-password#');
    $payload=['email'=>'qa-owner@example.test','token'=>$job->token,'password'=>'SyntheticRecovery!82','password_confirmation'=>'SyntheticRecovery!82'];
    $this->postJson('/api/password/reset',$payload)->assertOk();
    $this->postJson('/api/password/reset',$payload)->assertUnprocessable();
});

it('keeps committed booking email independent of a mocked SMS provider failure', function () {
    DB::table('customer_tb')->where('ID', 1)->update(['mobile'=>'0712345678']);
    config(['services.smslenz'=>['enabled'=>true,'user_id'=>'mock','api_key'=>'mock','sender_id'=>'mock','sms_url'=>'https://sms.invalid/send']]);
    \Illuminate\Support\Facades\Http::fake(['https://sms.invalid/*'=>\Illuminate\Support\Facades\Http::response(['success'=>false],503)]);
    $payload=communicationBooking(['request_id'=>(string)Str::uuid()]);
    $booking=$this->postJson('/api/save_booking',$payload)->assertCreated()->json('data.ID');
    $this->postJson('/api/save_booking',$payload)->assertOk();
    expect(DB::table('booking_tb')->where('ID',$booking)->value('status'))->toBe('Confirmed');
    expect(DB::table('sms_delivery_attempts_tb')->where('record_id',$booking)->value('status'))->toBe('uncertain');
    \Illuminate\Support\Facades\Http::assertSentCount(1);
    Queue::assertPushed(DeliverCustomerCommunication::class,1);
    [$row,$mail]=communicationRun(communicationRow('booking_confirmed'));
    expect($mail->hasTo('customer@example.test'))->toBeTrue();
    app(CustomerCommunications::class)->deliver($row->id,false);
    Mail::assertSentCount(1);
});

it('keeps the SMS and booking successful when email transport fails', function () {
    DB::table('customer_tb')->where('ID', 1)->update(['mobile'=>'0712345678']);
    config(['services.smslenz'=>['enabled'=>true,'user_id'=>'mock','api_key'=>'mock','sender_id'=>'mock','sms_url'=>'https://sms.invalid/send']]);
    \Illuminate\Support\Facades\Http::fake(['https://sms.invalid/*'=>\Illuminate\Support\Facades\Http::response(['success'=>true])]);
    $booking=$this->postJson('/api/save_booking',communicationBooking())->assertCreated()->json('data.ID');
    Mail::shouldReceive('to')->once()->with('customer@example.test')->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Synthetic provider failure'));
    app(CustomerCommunications::class)->deliver(communicationRow('booking_confirmed')->id,false);
    expect(communicationRow('booking_confirmed')->status)->toBe('uncertain');
    expect(DB::table('booking_tb')->where('ID',$booking)->value('status'))->toBe('Confirmed');
    expect(DB::table('sms_delivery_attempts_tb')->where('record_id',$booking)->value('status'))->toBe('accepted');
    \Illuminate\Support\Facades\Http::assertSentCount(1);
});

it('keeps enabled communications pending until the email provider is configured', function () {
    app()->instance('env','local');
    config(['mail.default'=>'resend','services.resend.key'=>null,'mail.from.address'=>'sender@example.test']);
    $this->postJson('/api/save_booking',communicationBooking())->assertCreated();
    $row=communicationRow('booking_confirmed');
    expect($row->status)->toBe('pending')->and($row->failure_code)->toBe('mail_configuration_pending');
    Queue::assertNothingPushed();
    config(['services.resend.key'=>'synthetic-key']);
    app(CustomerCommunications::class)->queue($row->id);
    expect(communicationRow('booking_confirmed')->status)->toBe('queued');
    Queue::assertPushed(DeliverCustomerCommunication::class,1);
    config(['services.resend.key'=>null]);
    app(CustomerCommunications::class)->deliver($row->id,false);
    expect(communicationRow('booking_confirmed')->status)->toBe('pending')->and(communicationRow('booking_confirmed')->attempts)->toBe(0);
    Mail::assertNothingSent();
});

it('does not attempt SMTP through a restricted hosting port', function () {
    app()->instance('env','local');
    config(['communications.restricted_smtp'=>true,'mail.default'=>'smtp','mail.from.address'=>'sender@example.test','mail.mailers.smtp.host'=>'smtp.gmail.com','mail.mailers.smtp.port'=>587,'mail.mailers.smtp.username'=>'sender@example.test','mail.mailers.smtp.password'=>'synthetic']);
    $this->postJson('/api/save_booking',communicationBooking())->assertCreated();
    expect(communicationRow('booking_confirmed')->status)->toBe('pending');
    Queue::assertNothingPushed();
    config(['communications.restricted_smtp'=>false]);
    app(CustomerCommunications::class)->queue(communicationRow('booking_confirmed')->id);
    Queue::assertPushed(DeliverCustomerCommunication::class,1);
});
