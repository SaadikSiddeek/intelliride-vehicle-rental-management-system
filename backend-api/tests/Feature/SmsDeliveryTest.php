<?php

use App\Models\User;
use App\Services\SmsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
        throw new RuntimeException('SMS tests require isolated in-memory SQLite.');
    }

    Http::preventStrayRequests();
    expect(config('services.smslenz.enabled'))->toBeFalse();
    Artisan::call('migrate', ['--force' => true]);
    Artisan::call('db:seed', ['--force' => true]);

    DB::table('users_tb')->insert(['ID'=>1, 'role_id'=>1, 'branch_id'=>1, 'username'=>'SMS QA', 'email'=>'sms@example.test', 'password'=>'unused', 'user_type'=>'super_admin', 'status'=>true]);
    DB::table('authorization_state_tb')->where('ID', 1)->update(['enabled'=>true]);
    Sanctum::actingAs(User::findOrFail(1));

    DB::table('vehicle_brand_tb')->insert(['ID'=>1, 'brand_name'=>'SMS QA']);
    DB::table('vehicle_model_tb')->insert(['ID'=>1, 'brand_id'=>1, 'fuel_type_id'=>1, 'transmission_type_id'=>1, 'model_name'=>'SMS Model']);
    DB::table('vehicle_tb')->insert(['ID'=>1, 'branch_id'=>1, 'category_id'=>1, 'brand_id'=>1, 'model_id'=>1, 'fuel_type_id'=>1, 'transmission_type_id'=>1, 'vehicle_number'=>'SMS-QA-1', 'mileage'=>1000, 'status'=>'Available']);
    DB::table('customer_tb')->insert([
        ['ID'=>1, 'customer_type'=>'Local', 'full_name'=>'Unrelated fixture', 'mobile'=>'0712345678', 'status'=>'Active'],
        ['ID'=>2, 'customer_type'=>'Local', 'full_name'=>'Booking fixture', 'mobile'=>'+94 77 123 4567', 'status'=>'Active'],
    ]);
    DB::table('rental_package_tb')->insert(['ID'=>1, 'vehicle_id'=>1, 'package_name'=>'Daily', 'billing_unit'=>'day', 'rate_per_unit'=>'1000.00', 'included_km_per_unit'=>100, 'extra_km_charge'=>'10.00', 'security_deposit'=>'0.00', 'minimum_units'=>1, 'status'=>true]);
    config(['services.smslenz' => [
        'enabled'=>true, 'user_id'=>'mock', 'api_key'=>'mock', 'sender_id'=>'mock', 'sms_url'=>'https://sms.invalid/send',
    ]]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00', 'Asia/Colombo'));
});

function smsBooking(array $changes = []): array
{
    return array_replace([
        'customer_id'=>2, 'vehicle_id'=>1, 'package_id'=>1, 'pickup_branch_id'=>1, 'return_branch_id'=>1,
        'pickup_at'=>'2026-12-01T10:00', 'expected_return_at'=>'2026-12-02T10:00', 'status'=>'Draft',
    ], $changes);
}

function smsHandover(int $bookingId): array
{
    return [
        'booking_id'=>$bookingId, 'actual_pickup_at'=>'2026-12-01T10:00', 'starting_odometer'=>1100,
        'pickup_fuel_litres'=>'30.000', 'driver_name'=>'Another person', 'driver_document_number'=>'TEST-ID',
        'driver_licence_number'=>'TEST-LICENSE', 'driver_licence_expiry'=>'2027-12-31',
        'identity_verified'=>true, 'licence_verified'=>true, 'agreement_accepted'=>true,
        'agreement_reference'=>'TEST-AGR', 'condition_notes'=>'Synthetic inspection', 'deposit_received'=>'0.00',
    ];
}

it('sends only one mock confirmation and one handover to the current booked customer, never on reads or unrelated edits', function () {
    Http::fake(['https://sms.invalid/*' => Http::response(['success' => true])]);
    $booking = $this->postJson('/api/save_booking', smsBooking())->assertCreated()->json('data.ID');
    $this->postJson('/api/save_booking', smsBooking(['upd_id'=>$booking, 'notes'=>'Updated draft']))->assertOk();
    $this->postJson('/api/quote_booking', smsBooking())->assertOk();
    Http::assertNothingSent();

    $confirmation = ['upd_id'=>$booking, 'status'=>'Confirmed'];
    $this->postJson('/api/booking_status', $confirmation)->assertOk();
    $this->postJson('/api/booking_status', $confirmation)->assertOk();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://sms.invalid/send'
        && $request['contact'] === '+94771234567' && str_contains($request['message'], 'is confirmed'));

    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/get_bookings')->assertOk();
        $this->postJson('/api/fetch_booking_data', ['upd_id'=>$booking])->assertOk();
        $this->postJson('/api/handover_context', ['booking_id'=>$booking])->assertOk();
    }
    $this->postJson('/api/amend_booking_dates', [
        'upd_id'=>$booking, 'original_pickup_at'=>'2026-12-01 10:00:00', 'original_expected_return_at'=>'2026-12-02 10:00:00',
        'pickup_at'=>'2026-12-01T10:00', 'expected_return_at'=>'2026-12-02T11:00', 'reason'=>'Synthetic date amendment',
    ])->assertOk();
    Http::assertSentCount(1);

    DB::table('customer_tb')->where('ID', 2)->update(['mobile'=>'076-234-5678']);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Asia/Colombo'));
    $rental = $this->postJson('/api/save_handover', smsHandover($booking))->assertCreated()->json('data.ID');
    $this->postJson('/api/save_handover', smsHandover($booking))->assertUnprocessable();
    $this->postJson('/api/get_rentals')->assertOk();
    $this->postJson('/api/fetch_rental_data', ['upd_id'=>$rental])->assertOk();
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request['contact'] === '+94762345678'
        && str_contains($request['message'], 'is now active'));

    $entries = DB::table('sms_delivery_attempts_tb')->orderBy('ID')->get();
    expect($entries->pluck('status')->all())->toBe(['accepted', 'accepted'])
        ->and($entries->pluck('customer_id')->map(fn ($id) => (int) $id)->all())->toBe([2, 2]);
    app(SmsService::class)->sendForEvent('Duplicate rental callback', ['event'=>'rental_handover', 'rental_id'=>$rental]);
    Http::assertSentCount(2);
});

it('deduplicates a confirmed creation replay and independently repeated after-commit callbacks', function () {
    Http::fake(['https://sms.invalid/*' => Http::response(['success' => true])]);
    $payload = smsBooking(['status'=>'Confirmed', 'request_id'=>(string) Str::uuid()]);
    $booking = $this->postJson('/api/save_booking', $payload)->assertCreated()->json('data.ID');
    $this->postJson('/api/save_booking', $payload)->assertOk()->assertJsonPath('data.ID', $booking);
    $context = ['event'=>'booking_confirmation', 'booking_id'=>$booking];
    $service = app(SmsService::class);
    DB::transaction(function () use ($service, $context) {
        $service->afterCommit(fn () => $service->sendForEvent('Duplicate callback', $context), $context);
        $service->afterCommit(fn () => $service->sendForEvent('Duplicate callback again', $context), $context);
    });
    Http::assertSentCount(1);
    expect(DB::table('sms_delivery_attempts_tb')->count())->toBe(1);
});

it('skips malformed, missing and placeholder customer numbers without a sending attempt', function () {
    Http::fake(['https://sms.invalid/*' => Http::response(['success' => true])]);
    Log::spy();
    $booking = $this->postJson('/api/save_booking', smsBooking())->assertCreated()->json('data.ID');
    DB::table('customer_tb')->where('ID', 2)->update(['mobile'=>'']);
    $this->postJson('/api/booking_status', ['upd_id'=>$booking, 'status'=>'Confirmed'])->assertOk();

    $context = ['event'=>'booking_confirmation', 'booking_id'=>$booking];
    foreach (['077000000', '0770000000', '+94770000000', 'phone 0771234567', ''] as $phone) {
        DB::table('customer_tb')->where('ID', 2)->update(['mobile'=>$phone]);
        app(SmsService::class)->sendForEvent('Synthetic invalid recipient', $context);
    }
    Http::assertNothingSent();
    expect(DB::table('sms_delivery_attempts_tb')->count())->toBe(0);
    Log::shouldHaveReceived('warning')->with('SMS skipped because the event has no valid active customer mobile.', $context)->times(6);
});

it('retains an uncertain claim after a mocked transport timeout and never resends it', function () {
    $calls = 0;
    Http::fake(['https://sms.invalid/*' => function (Request $request) use (&$calls) {
        $calls++;
        return Http::failedConnection('Mock transport timeout')($request);
    }]);
    $booking = $this->postJson('/api/save_booking', smsBooking(['status'=>'Confirmed']))->assertCreated()->json('data.ID');
    $context = ['event'=>'booking_confirmation', 'booking_id'=>$booking];

    expect($calls)->toBe(1)->and(DB::table('sms_delivery_attempts_tb')->value('status'))->toBe('uncertain');
    app(SmsService::class)->sendForEvent('Retry', $context);
    $this->postJson('/api/booking_status', ['upd_id'=>$booking, 'status'=>'Confirmed'])->assertOk();
    expect($calls)->toBe(1)->and(DB::table('sms_delivery_attempts_tb')->count())->toBe(1);
});

it('does not retry a rejected provider response or a persisted in-flight claim', function () {
    Http::fake(['https://sms.invalid/*'=>Http::response(['success'=>false], 400)]);
    $booking = $this->postJson('/api/save_booking', smsBooking(['status'=>'Confirmed']))->assertCreated()->json('data.ID');
    expect(DB::table('sms_delivery_attempts_tb')->value('status'))->toBe('rejected');
    $context = ['event'=>'booking_confirmation', 'booking_id'=>$booking];
    app(SmsService::class)->sendForEvent('Retry rejected', $context);
    DB::table('sms_delivery_attempts_tb')->where('record_id', $booking)->update(['status'=>'attempting']);
    app(SmsService::class)->sendForEvent('Simulated worker restart', $context);
    Http::assertSentCount(1);
});

it('blocks delivery with configured credentials when disabled and ignores rolled back events', function () {
    Http::fake(['https://sms.invalid/*' => Http::response(['success' => true])]);
    config(['services.smslenz.enabled'=>false]);
    $booking = $this->postJson('/api/save_booking', smsBooking(['status'=>'Confirmed']))->assertCreated()->json('data.ID');
    Http::assertNothingSent();
    config(['services.smslenz.enabled'=>true]);

    $context = ['event'=>'booking_confirmation', 'booking_id'=>$booking];
    DB::beginTransaction();
    $service = app(SmsService::class);
    $service->afterCommit(fn () => $service->sendForEvent('Rolled back event', $context), $context);
    DB::rollBack();
    Http::assertNothingSent();
    expect(DB::table('sms_delivery_attempts_tb')->count())->toBe(0);
});

