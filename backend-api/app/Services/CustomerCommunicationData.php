<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CustomerCommunicationData
{
    public const TITLES = [
        'booking_confirmed'=>'Booking confirmation',
        'booking_cancelled'=>'Booking cancelled',
        'rental_activated'=>'Active rental statement',
        'advance_received'=>'Booking advance receipt',
        'payment_received'=>'Payment receipt',
        'rental_completed'=>'Rental completion and final invoice',
        'invoice_paid'=>'Final paid invoice',
        'refund_recorded'=>'Deposit refund receipt',
        'pickup_reminder'=>'Upcoming pickup',
        'return_reminder'=>'Upcoming return',
        'overdue_reminder'=>'Vehicle return overdue',
    ];

    public const DOCUMENTS = ['booking_confirmed','rental_activated','advance_received','payment_received','rental_completed','invoice_paid','refund_recorded'];

    public function capture(string $kind, int $id): ?array
    {
        $payment = $invoice = $rental = null;
        $bookingId = match ($kind) {
            'advance_received' => ($payment = DB::table('booking_payment_tb')->where('ID', $id)->first())?->booking_id,
            'payment_received' => ($invoice = DB::table('invoice_tb')->where('ID', ($payment = DB::table('invoice_payment_tb')->where('ID', $id)->first())?->invoice_id)->first())?->booking_id,
            'refund_recorded' => ($invoice = DB::table('invoice_tb')->where('ID', ($payment = DB::table('rental_deposit_tb')->where('ID', $id)->where('entry_type','Refunded')->first())?->invoice_id)->first())?->booking_id,
            'rental_completed','invoice_paid' => ($invoice = DB::table('invoice_tb')->where('ID', $id)->where('status','Issued')->first())?->booking_id,
            'rental_activated','return_reminder','overdue_reminder' => ($rental = DB::table('rental_tb')->where('ID', $id)->first())?->booking_id,
            'booking_confirmed','booking_cancelled','pickup_reminder' => $id,
            default => null,
        };
        if (!$bookingId) return null;
        $booking = DB::table('booking_tb as b')->join('customer_tb as c','c.ID','=','b.customer_id')
            ->join('vehicle_tb as v','v.ID','=','b.vehicle_id')
            ->join('vehicle_brand_tb as brand','brand.ID','=','v.brand_id')
            ->join('vehicle_model_tb as model','model.ID','=','v.model_id')
            ->leftJoin('vehicle_category_tb as category','category.ID','=','v.category_id')
            ->leftJoin('fuel_type_tb as fuel','fuel.ID','=','v.fuel_type_id')
            ->leftJoin('transmission_type_tb as transmission','transmission.ID','=','v.transmission_type_id')
            ->leftJoin('branch_tb as pickup','pickup.ID','=','b.pickup_branch_id')
            ->leftJoin('branch_tb as dropoff','dropoff.ID','=','b.return_branch_id')
            ->where('b.ID',$bookingId)->first([
                'b.*','c.full_name','c.email','c.mobile','c.address','v.vehicle_number','v.manufacture_year',
                'v.color','v.seating_capacity','brand.brand_name','model.model_name','category.category_name','fuel.fuel_type_name','transmission.transmission_name','pickup.branch_name as pickup_location','dropoff.branch_name as return_location',
            ]);
        if (!$booking) return null;
        if (in_array($kind,['booking_confirmed','pickup_reminder'],true) && $booking->status !== 'Confirmed') return null;
        if ($kind === 'booking_cancelled' && $booking->status !== 'Cancelled') return null;
        $rental ??= DB::table('rental_tb')->where('booking_id',$bookingId)->first();
        if (in_array($kind,['rental_activated','return_reminder','overdue_reminder'],true) && $rental?->status !== 'Active') return null;
        if ($kind === 'rental_completed' && $rental?->status !== 'Completed') return null;

        $pricing = json_decode($booking->pricing_snapshot,true) ?: [];
        $advance = (int) DB::table('booking_payment_tb')->where('booking_id',$bookingId)->get()->sum(fn($p)=>BookingService::cents($p->amount));
        $total = BookingService::cents($booking->total);
        $financial = [
            'Subtotal'=>$booking->subtotal, 'Discount'=>$booking->discount, 'Tax'=>$booking->tax,
            'Rental total'=>$booking->total, 'Rental payments received'=>BookingService::money($advance),
            'Outstanding balance'=>BookingService::money(max(0,$total-$advance)), 'Refundable deposit agreed'=>$booking->security_deposit,
        ];
        $paymentStatus = $advance >= $total ? 'Paid' : ($advance ? 'Partially Paid' : 'Unpaid');
        $return = null;
        $charges = [];
        foreach($pricing['extras'] ?? [] as $extra) $charges[$extra['label']] = $extra['amount'];
        if ($invoice) {
            $summary = app(FinanceService::class)->summary($invoice);
            $paymentStatus = $summary['payment_status'];
            if ($kind === 'invoice_paid' && $paymentStatus !== 'Paid') return null;
            $financial = ['Subtotal'=>$invoice->subtotal, 'Discount'=>$invoice->discount, 'Tax'=>$invoice->tax,
                'Additional charges'=>$invoice->additional_charges, 'Invoice total'=>$summary['total'],
                'Rental payments received'=>$summary['cash_received'],'Deposit applied'=>$summary['deposit_applied'],
                'Outstanding balance'=>$summary['balance'],'Deposit received'=>$summary['deposit_received'],
                'Deposit refunded'=>$summary['deposit_refunded'],'Refundable deposit held'=>$summary['deposit_held']];
            $return = DB::table('rental_return_tb')->where('ID',$invoice->return_id)->first();
            $settlement = json_decode($invoice->snapshot,true)['settlement'] ?? [];
            foreach(['extra_km_charge'=>'Extra mileage','late_charge'=>'Late return','fuel_charge'=>'Fuel adjustment','damage_charge'=>'Damage charge'] as $key=>$label) {
                if (isset($settlement[$key]) && BookingService::cents($settlement[$key])>0) $charges[$label]=$settlement[$key];
            }
        } elseif ($rental) {
            $held = app(ReturnService::class)->depositBalance($rental->ID);
            $financial['Deposit received'] = BookingService::money($held['Received']);
            $financial['Refundable deposit held'] = BookingService::money(max(0,$held['Held']));
        }
        $reference = match ($kind) {
            'advance_received'=>CodeGenerator::reference('advance',$id),
            'payment_received'=>CodeGenerator::reference('payment',$id),
            'refund_recorded'=>CodeGenerator::reference('deposit',$id),
            'rental_completed','invoice_paid'=>CodeGenerator::reference('invoice',$id),
            'rental_activated','return_reminder','overdue_reminder'=>CodeGenerator::reference('rental',$id),
            default=>CodeGenerator::reference('booking',$id),
        };
        $company = $invoice ? (json_decode($invoice->snapshot,true)['company'] ?? app(BusinessProfileService::class)->snapshot()) : app(BusinessProfileService::class)->snapshot();
        $photo = DB::table('vehicle_images_tb')->where('vehicle_id',$booking->vehicle_id)->orderBy('ID')->value('path');
        $details = array_filter([
            'Booking'=>CodeGenerator::reference('booking',$bookingId),
            'Rental'=>$rental ? CodeGenerator::reference('rental',$rental->ID) : null,
            'Scheduled pickup'=>$booking->pickup_at, 'Expected return'=>$booking->expected_return_at,
            'Pickup location'=>$booking->pickup_location,'Return location'=>$booking->return_location,
            'Actual pickup'=>$rental?->actual_pickup_at,'Actual return'=>$return?->actual_return_at,
            'Starting odometer'=>$rental?->starting_odometer,'Ending odometer'=>$return?->ending_odometer,
            'Fuel at pickup (L)'=>$rental?->pickup_fuel_litres,'Fuel at return (L)'=>$return?->return_fuel_litres,
            'Billing units'=>isset($pricing['units']) ? $pricing['units'].' × '.$pricing['billing_unit'] : null,
            'Agreed rate'=>isset($pricing['agreed_rate']) ? ($pricing['currency'] ?? 'LKR').' '.$pricing['agreed_rate'] : null,
            'Overdue hours'=>$kind==='overdue_reminder' ? round(\Carbon\CarbonImmutable::parse($booking->expected_return_at,config('rental.timezone'))->diffInMinutes(now(config('rental.timezone')))/60,1) : null,
            'Payment date'=>$payment?->paid_on ?? ($payment?->created_at ? \Carbon\CarbonImmutable::parse($payment->created_at,config('app.timezone'))->timezone(config('rental.timezone'))->format('Y-m-d H:i') : null),
            'Payment method'=>$payment?->method,'Payment reference'=>$payment?->reference,
        ],fn($value)=>$value !== null && $value !== '');
        if ($payment) $financial[$kind === 'refund_recorded'?'Refund recorded':'This receipt'] = $payment->amount;
        $financial = array_map(fn($amount)=>BookingService::money(BookingService::cents($amount)), $financial);
        $summary = [
            'title'=>self::TITLES[$kind],'reference'=>$reference,
            'issue_date'=>now(config('rental.timezone'))->format('Y-m-d H:i'),
            'booking_id'=>(int)$bookingId,'customer_id'=>(int)$booking->customer_id,
            'customer'=>['name'=>$booking->full_name,'email'=>$booking->email,'mobile'=>$booking->mobile,'address'=>$booking->address],
            'vehicle'=>['name'=>trim($booking->brand_name.' '.$booking->model_name),'registration'=>$booking->vehicle_number,
                'year'=>$booking->manufacture_year,'colour'=>$booking->color,'seats'=>$booking->seating_capacity,'category'=>$booking->category_name,'fuel'=>$booking->fuel_type_name,'transmission'=>$booking->transmission_name],
            'photo'=>$photo,'photo_data'=>app(CustomerDocumentService::class)->vehicleImage($photo),'company'=>$company,'details'=>$details,'financial'=>$financial,'charge_breakdown'=>$charges,'payment_status'=>$paymentStatus,
            'status'=>$rental?->status ?? $booking->status,
            'message'=>match($kind){
                'booking_confirmed'=>'Your reservation is confirmed. Please bring the documents required for pickup.',
                'booking_cancelled'=>'Your reservation was cancelled. Contact us about any recorded payments or refund arrangements.',
                'rental_activated'=>'Your rental is active. This statement reflects current agreed charges; final charges may change after return.',
                'rental_completed'=>'Your return has been reviewed and the final invoice issued. Please check the outstanding balance below.',
                'invoice_paid'=>'Your finalized rental invoice has been fully settled.',
                'pickup_reminder'=>'Your scheduled vehicle pickup is approaching. Please bring your identification and driving licence.',
                'return_reminder'=>'Your expected vehicle return is approaching. Please contact us if your plans change.',
                'overdue_reminder'=>'Your expected return time has passed. Please contact IntelliRide to arrange return.',
                'refund_recorded'=>'An authorized security deposit refund was recorded.',
                default=>'Your payment has been recorded. The current settlement appears below.',
            },
        ];
        return $summary;
    }
}
