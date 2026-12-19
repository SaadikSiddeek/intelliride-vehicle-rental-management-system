<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Model-facing names resolve only to the expressions and grants declared here. */
class AgentAnalyticsCatalog
{
    public function datasets(User $user): array
    {
        $access = app(PermissionService::class);
        $grants = $access->enabled() ? $access->effective($user) : [];
        // Legacy access rules cannot grant this cross-module reporting tool.
        if (! in_array('reports.view', $grants, true)) {
            return [];
        }
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $s = fn ($label, $sql, $grant = null, $key = null) => [$label, $sql, $grant, $key];
        $m = fn ($label, $sql, $definition, $grant = null, $unit = 'number') => [$label, $sql, $definition, $grant, $unit];
        $fleet = [
            'vehicle'=>$s('Vehicle','v.vehicle_number','vehicles.view','v.ID'),
            'brand'=>$s('Brand','brand.brand_name','brands.view','brand.ID'),
            'model'=>$s('Model','model.model_name','models.view','model.ID'),
            'fuel'=>$s('Fuel type','fuel.fuel_type_name','fuel_types.view','fuel.ID'),
            'transmission'=>$s('Transmission','trans.transmission_name','transmissions.view','trans.ID'),
            'category'=>$s('Category','category.category_name','categories.view','category.ID'),
        ];
        $parties = [
            'customer'=>$s('Customer','c.full_name','customers.view','c.ID'),
            'package'=>$s('Rental package','pkg.package_name','rental_packages.view','pkg.ID'),
        ] + $fleet;
        $minutes = $sqlite
            ? 'ROUND((julianday(rr.actual_return_at)-julianday(r.actual_pickup_at))*1440)'
            : 'TIMESTAMPDIFF(MINUTE,r.actual_pickup_at,rr.actual_return_at)';
        $balance = 'CASE WHEN i.total-i.booking_advance_amount-COALESCE(ip.amount,0)-COALESCE(dep.amount,0)>0'
            .' THEN i.total-i.booking_advance_amount-COALESCE(ip.amount,0)-COALESCE(dep.amount,0) ELSE 0 END';
        $data = [
            'rentals'=>['Actual rental handovers and completed rentals, by Colombo pickup','rentals.view','r.actual_pickup_at',$parties + [
                'status'=>$s('Rental status','r.status'),
                'rental'=>$s('Rental','r.ID'),
                'pickup'=>$s('Pickup','r.actual_pickup_at'),
                'due'=>$s('Expected return','b.expected_return_at'),
                'returned'=>$s('Actual return','rr.actual_return_at','returns.view'),
            ], [
                'rental_count'=>$m('Rentals','COUNT(r.ID)','Actual rental records, including active and completed rentals.'),
                'completed_count'=>$m('Completed rentals',"SUM(CASE WHEN r.status='Completed' THEN 1 ELSE 0 END)",'Rental records in Completed status.'),
                'distinct_brands'=>$m('Distinct brands','COUNT(DISTINCT v.brand_id)','Different brands across qualifying rentals.','brands.view'),
                'distinct_vehicles'=>$m('Distinct vehicles','COUNT(DISTINCT r.vehicle_id)','Different vehicles across qualifying rentals.','vehicles.view'),
                'late_returns'=>$m('Late returns','SUM(CASE WHEN rr.actual_return_at>b.expected_return_at THEN 1 ELSE 0 END)','Finalised returns after the expected return time.','returns.view'),
                'overdue_count'=>$m('Overdue rentals',"SUM(CASE WHEN r.status='Active' AND b.expected_return_at<:business_now THEN 1 ELSE 0 END)",'Active rentals whose expected return time has passed.'),
                'average_hours'=>$m('Average rental hours',"ROUND(AVG($minutes)/60.0,2)",'Mean hours from actual pickup to a finalised return.','returns.view'),
                'total_hours'=>$m('Total rental hours',"ROUND(SUM($minutes)/60.0,2)",'Sum of hours from actual pickup to finalised returns.','returns.view'),
                'min_hours'=>$m('Shortest rental hours',"ROUND(MIN($minutes)/60.0,2)",'Shortest duration among finalised returns.','returns.view'),
                'max_hours'=>$m('Longest rental hours',"ROUND(MAX($minutes)/60.0,2)",'Longest duration among finalised returns.','returns.view'),
                'first_pickup'=>$m('First pickup','MIN(r.actual_pickup_at)','Earliest qualifying pickup.'),
                'last_pickup'=>$m('Latest pickup','MAX(r.actual_pickup_at)','Latest qualifying pickup.'),
            ]],
            'bookings'=>['Reservations and drafts, by scheduled Colombo pickup','bookings.view','b.pickup_at',$parties + [
                'status'=>$s('Booking status','b.status'),
                'booking'=>$s('Booking','b.ID'),
                'pickup'=>$s('Pickup','b.pickup_at'),
                'due'=>$s('Expected return','b.expected_return_at'),
            ], [
                'booking_count'=>$m('Bookings','COUNT(b.ID)','Number of qualifying booking records. Use the status filter to distinguish reservations from drafts and cancellations.'),
            ]],
            'fleet'=>['Registered vehicles with lifetime rental activity, including vehicles without any rental','vehicles.view',null,$fleet + [
                'status'=>$s('Vehicle status','v.status'),
            ], [
                'vehicle_count'=>$m('Vehicles','COUNT(v.ID)','Number of vehicles in the fleet register.'),
                'rental_count'=>$m('Rentals','SUM(COALESCE(usage_count.rentals,0))','Lifetime rental records. Zero identifies vehicles with no previous handover.','rentals.view'),
            ]],
            'customers'=>['Registered customers by Colombo registration date','customers.view',
                $sqlite ? "datetime(c.created_at,'+330 minutes')" : 'DATE_ADD(c.created_at, INTERVAL 330 MINUTE)',[
                    'customer'=>$parties['customer'],
                    'status'=>$s('Customer status','c.status'),
                    'customer_type'=>$s('Customer type','c.customer_type'),
                ], [
                    'customer_count'=>$m('Customers','COUNT(c.ID)','Number of registered customers. Filter by status to count active customers.'),
                ]],
            'invoices'=>['Issued rental invoices and latest balances, by issue date','reports.finance','i.issued_on',$parties + [
                'invoice'=>$s('Invoice','i.ID','invoices.view'),
            ], [
                'invoice_count'=>$m('Invoices','COUNT(i.ID)','Number of qualifying issued rental invoices.','invoices.view'),
                'rental_count'=>$m('Invoiced rentals','COUNT(DISTINCT i.rental_id)','Number of qualifying rentals with an issued invoice.','rentals.view'),
                'revenue'=>$m('Recognized Revenue','SUM(i.total-i.tax)','Issued invoice totals excluding tax. Refundable deposits and cash receipts are excluded.',null,'currency'),
                'invoiced'=>$m('Invoice Total','SUM(i.total)','Sum of issued invoice amounts including tax.',null,'currency'),
                'average_revenue'=>$m('Average invoice revenue','AVG(i.total-i.tax)','Mean recognised revenue per qualifying invoice.',null,'currency'),
                'additional_charges'=>$m('Additional Charges','SUM(i.additional_charges)','Additional charges posted on issued invoices.',null,'currency'),
                'outstanding'=>$m('Outstanding balance',"SUM($balance)",'Invoice total less booking advance, invoice receipts and applied deposits, floored at zero per invoice.','invoices.view','currency'),
            ]],
            'receipts'=>['Booking advance and invoice receipt events by actual payment date. Excludes deposits.','payments.view','pay.paid_on',$parties + [
                'method'=>$s('Payment method','pay.method'),
            ], [
                'collected'=>$m('Rental Cash Received','SUM(pay.amount)','Booking advances and additional invoice receipts, each counted once. Deposit movements are excluded.',null,'currency'),
                'payment_count'=>$m('Payments','COUNT(*)','Number of qualifying booking advance and invoice receipt events.'),
                'average_payment'=>$m('Average payment','AVG(pay.amount)','Mean amount per receipt event.',null,'currency'),
            ]],
        ];

        $visible = [];
        foreach ($data as $key => [$description, $grant, $date, $dimensions, $metrics]) {
            if (! in_array($grant, $grants, true)
                || (in_array($key, ['invoices','receipts'], true) && ! in_array('reports.finance', $grants, true))) {
                continue;
            }
            if ($date) {
                $dimensions += [
                    'day'=>$s('Day',"DATE($date)"),
                    'month'=>$s('Month',"SUBSTR($date,1,7)"),
                    'weekday'=>$s('Weekday',$sqlite ? "((CAST(strftime('%w',$date) AS INTEGER)+6)%7)+1" : "WEEKDAY($date)+1"),
                ];
            }
            $dimensions = array_filter($dimensions, fn ($d) => ! $d[2] || in_array($d[2], $grants, true));
            $metrics = array_filter($metrics, fn ($metric) => ! $metric[3] || in_array($metric[3], $grants, true));
            $visible[$key] = compact('description','date','dimensions','metrics');
        }

        return $visible;
    }

    public function describe(User $user): array
    {
        return array_map(fn ($set) => [
            'meaning'=>$set['description'],
            'calendar'=>$set['date'] !== null,
            'dimensions'=>array_map(fn ($dimension) => $dimension[0], $set['dimensions']),
            'metrics'=>array_map(fn ($metric) => $metric[2], $set['metrics']),
        ], $this->datasets($user));
    }
}
