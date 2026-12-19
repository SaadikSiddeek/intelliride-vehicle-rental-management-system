<?php

namespace App\Services;

use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ReportController;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;

class AgentBusinessTools
{
    private const GRANTS = [
        'analysis' => ['reports.view'],
        'registry_form' => [],
        'customer_count' => ['customers.view'],
        'customers' => ['customers.view'],
        'vehicles' => ['vehicles.view'],
        'vehicle_count' => ['vehicles.view'],
        'vehicle_lookup' => ['vehicles.view', 'rentals.view'],
        'availability' => ['vehicles.view', 'bookings.view'],
        'bookings' => ['bookings.view', 'reports.view'],
        'active_rentals' => ['rentals.view'],
        'completed_rentals' => ['rentals.view', 'reports.view'],
        'revenue' => ['reports.view', 'reports.finance'],
        'outstanding_invoices' => ['invoices.view', 'reports.view', 'reports.finance'],
        'payments' => ['payments.view', 'reports.view', 'reports.finance'],
        'utilisation' => ['vehicles.view', 'reports.view'],
        'customer_form' => ['customers.create'],
        'brand_form' => ['brands.create'],
        'brands' => ['brands.view'],
        'models' => ['models.view'],
        'packages' => ['rental_packages.view'],
        'vehicle_workflow' => ['vehicles.view', 'vehicles.create'],
        'model_workflow' => ['models.view', 'models.create'],
        'package_workflow' => ['rental_packages.view', 'rental_packages.create'],
        'booking_workflow' => ['bookings.view', 'bookings.create'],
        'booking_form' => ['bookings.view', 'bookings.create'],
        'report_picker' => [],
        'export' => ['reports.export'],
        'capabilities' => [],
        'cancel' => [],
        'clarify' => [],
        'knowledge' => [],
    ];

    public const WORKFLOWS = [
        'vehicle_workflow' => ['Register a vehicle', '/register-vehicle-management/manage'],
        'model_workflow' => ['Create a vehicle model', '/vehicle-model-management/manage'],
        'package_workflow' => ['Create a rental package', '/rental-package-management/manage'],
        'booking_workflow' => ['Create a booking', '/booking-management/manage'],
    ];

    public const FILTER_REPORTS = [
        'customers' => 'Customers',
        'active_rentals' => 'Active rentals',
        'bookings' => 'Bookings',
        'completed_rentals' => 'Completed rentals',
        'payments' => 'Collected payments',
        'revenue' => 'Revenue',
        'outstanding_invoices' => 'Outstanding invoices',
        'utilisation' => 'Vehicle utilisation',
    ];

    public const PERIODS = ['any', 'now', 'overdue', 'today', 'tomorrow', 'yesterday', 'this_week', 'previous_week', 'last_7', 'this_month', 'previous_month', 'this_year'];

    public const FIELD_HELP = [
        'pickup' => 'Choose a pickup date and time.',
        'return_at' => 'Choose an expected return date and time after pickup.',
        'pickup_at' => 'Choose a pickup date and time.',
        'expected_return_at' => 'Choose an expected return date and time after pickup.',
        'from_date' => 'Choose a start date.',
        'to_date' => 'Choose an end date on or after the start date.',
        'customer_id' => 'Choose an active customer.',
        'vehicle_id' => 'Choose an available vehicle for these dates.',
        'package_id' => 'Choose a rental package for the selected vehicle.',
        'mobile' => 'Enter a contact number with 7 to 15 digits, for example 0771234567.',
    ];

    public const LABELS = [
        'analysis' => 'Build custom business reports and rankings',
        'registry_form' => 'Prepare records for confirmation',
        'customer_count' => 'Count customers',
        'customers' => 'List and search customers',
        'vehicles' => 'List vehicles',
        'vehicle_count' => 'Count vehicles',
        'vehicle_lookup' => 'Find who has a vehicle',
        'booking_form' => 'Prepare a draft booking',
        'brands' => 'List brands',
        'models' => 'List vehicle models',
        'packages' => 'List rental packages',
        'availability' => 'Check vehicle availability',
        'bookings' => 'Report booking history',
        'active_rentals' => 'List active, due and overdue rentals',
        'completed_rentals' => 'Report completed rentals',
        'revenue' => 'Report revenue',
        'outstanding_invoices' => 'Report outstanding invoices',
        'payments' => 'Report received rental cash',
        'utilisation' => 'Report vehicle utilisation',
        'customer_form' => 'Prepare customer registration',
        'brand_form' => 'Prepare vehicle brand creation',
        'knowledge' => 'Explain IntelliRide workflows',
        'export' => 'Download authorised reports',
    ];

    public function allows(User $user, string $tool): bool
    {
        $actions = app(AgentActionRegistry::class);
        if ($actions->has($tool)) {
            return $actions->allows($user, $tool);
        }
        if (! isset(self::GRANTS[$tool])) {
            return false;
        }
        $grants = self::GRANTS[$tool];
        if (! $grants) {
            return true;
        }
        $permissions = app(PermissionService::class);
        if ($permissions->enabled()) {
            return ! array_diff($grants, $permissions->effective($user));
        }

        $access = app(AccessService::class);

        return str_starts_with($grants[0], 'customers.') ? $access->customers($user) : $access->operations($user);
    }

    public function capabilities(User $user): array
    {
        $permissions = app(PermissionService::class);
        if ($permissions->enabled()) {
            $effective = $permissions->effective($user);
            return array_keys(array_filter(self::GRANTS, fn($required) => ! array_diff($required, $effective)));
        }

        $access = app(AccessService::class);
        $customers = $access->customers($user);
        $operations = $access->operations($user);
        return array_keys(array_filter(self::GRANTS, fn($required) => ! $required
            || (str_starts_with($required[0], 'customers.') ? $customers : $operations)));
    }

    public function arguments(array $plan, bool $form = false): array
    {
        return Validator::make($plan, [
            'tool' => ['required', Rule::in(array_keys(self::GRANTS))],
            'analysis' => ['nullable','array'],
            'capability' => ['nullable','string','max:40'],
            'timeframe' => ['nullable', Rule::in(self::PERIODS)],
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
            'pickup' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'pickup_date' => ['nullable', 'date_format:Y-m-d'],
            'needs_input' => ['nullable', Rule::in(['range', 'window', 'report'])],
            'booking_status' => ['nullable', Rule::in(['Draft', 'Confirmed', 'Converted to Rental', 'Cancelled', 'No-show'])],
            'customer_status' => ['nullable', Rule::in(['Active', 'Inactive'])],
            'vehicle_status' => ['nullable', Rule::in(['Available', 'Rented'])],
            'customer_id' => [$form ? 'nullable' : 'prohibited', 'integer', 'min:1'],
            'vehicle_id' => [$form ? 'nullable' : 'prohibited', 'integer', 'min:1'],
            'return_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:pickup'],
            'invoice_status' => ['nullable', Rule::in(['unpaid', 'partial'])],
            'payment_method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'card'])],
            'search' => ['nullable', 'string', 'max:100'],
        ], [
            'from_date.*' => self::FIELD_HELP['from_date'],
            'to_date.*' => self::FIELD_HELP['to_date'],
            'pickup.*' => self::FIELD_HELP['pickup'],
            'return_at.*' => self::FIELD_HELP['return_at'],
            'customer_id.*' => self::FIELD_HELP['customer_id'],
            'vehicle_id.*' => self::FIELD_HELP['vehicle_id'],
        ])->validate();
    }

    public function input(Request $request, array $fields): Request
    {
        $input = $request->duplicate([], $fields, null, null, [], ['REQUEST_METHOD' => 'POST'] + $request->server->all());
        $input->setJson(new InputBag($fields));
        return $input;
    }

    private function dates(array $plan, CarbonImmutable $today): ?array
    {
        $range = isset($plan['from_date'], $plan['to_date']) ? [$plan['from_date'], $plan['to_date']] : match ($plan['timeframe'] ?? 'any') {
            'today' => [$today->toDateString(), $today->toDateString()],
            'tomorrow' => [$today->addDay()->toDateString(), $today->addDay()->toDateString()],
            'yesterday' => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            'this_week' => [$today->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today->endOfWeek(CarbonImmutable::SUNDAY)->toDateString()],
            'previous_week' => [$today->subWeek()->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today->subWeek()->endOfWeek(CarbonImmutable::SUNDAY)->toDateString()],
            'last_7' => [$today->subDays(6)->toDateString(), $today->toDateString()],
            'this_year' => [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()],
            'this_month' => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
            'previous_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => null,
        };
        if ($range && CarbonImmutable::parse($range[0])->diffInDays(CarbonImmutable::parse($range[1])) > 366) {
            throw ValidationException::withMessages(['to_date' => 'Choose a reporting range of at most 367 days.']);
        }
        return $range;
    }

    private function vehicleMatches(string $search)
    {
        $query = DB::table('vehicle_tb as v')
            ->leftJoin('vehicle_brand_tb as brand', 'brand.ID', '=', 'v.brand_id')
            ->leftJoin('vehicle_model_tb as model', 'model.ID', '=', 'v.model_id');
        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $term = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
            $query->where(fn($q) => $q->whereRaw("v.vehicle_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("brand.brand_name LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("model.model_name LIKE ? ESCAPE '!'", [$term]));
        }
        return $query;
    }

    public function vehicleChoices(string $search): array
    {
        return $this->vehicleMatches($search)->orderBy('v.vehicle_number')->limit(21)
            ->get(['v.ID as vehicle_id', 'v.vehicle_number', 'brand.brand_name', 'model.model_name'])
            ->map(fn($row) => [
                'vehicle_id' => $row->vehicle_id,
                'label' => trim($row->brand_name . ' ' . $row->model_name) . ' · ' . $row->vehicle_number
            ])->all();
    }

    private function result(string $title, array $columns, array $rows, int $total, array $totals = [], array $filters = []): array
    {
        return compact('title', 'columns', 'rows', 'total', 'totals', 'filters') + [
            'generated_at' => now(config('rental.timezone'))->toIso8601String(),
        ];
    }

    public function run(Request $request, array $plan, int $page = 1, bool $export = false): array
    {
        $tool = $plan['tool'];
        if ($tool === 'analysis') {
            return app(AgentAnalytics::class)->run($request->user(), $plan['analysis'] ?? [], $page, $export, $plan['analysis_scope'] ?? null);
        }
        abort_unless($this->allows($request->user(), $tool), 403);
        $today = CarbonImmutable::today(config('rental.timezone'));
        $range = $this->dates($plan, $today);
        $filters = ['from' => $range[0] ?? null, 'to' => $range[1] ?? null];
        $search = $plan['search'] ?? '';
        $take = $export ? 1000 : 50;

        if ($tool === 'availability') {
            if (($plan['timeframe'] ?? '') === 'now') {
                $clock = CarbonImmutable::now(config('rental.timezone'))->startOfMinute();
                $plan['pickup'] = $clock->format('Y-m-d\TH:i');
                $plan['return_at'] = $clock->addMinute()->format('Y-m-d\TH:i');
            }
            $fields = Validator::make($plan, ['pickup' => ['required', 'date_format:Y-m-d\TH:i'], 'return_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:pickup']])->validate();
            $input = $this->input($request, ['pickup_at' => $fields['pickup'], 'expected_return_at' => $fields['return_at'], 'q' => $search]);
            $result = app(BookingController::class)->vehicleFilter($input, $page, $export)->getData(true);
            return $this->result(
                'Available vehicles',
                ['Vehicle'],
                array_map(fn($row) => ['Vehicle' => $row['text']], $result['data']),
                $result['total'],
                ['Available vehicles' => $result['total']],
                $fields
            );
        }

        if ($tool === 'vehicle_lookup') {
            $query = $this->vehicleMatches($search)->when(isset($plan['vehicle_id']), fn($q) => $q->where('v.ID', $plan['vehicle_id']));
            $count = (clone $query)->count();
            $columns = ['Vehicle', 'Brand', 'Model', 'Status', 'Current renter', 'Pickup', 'Expected Return'];
            $rows = $query->leftJoin('rental_tb as r', function ($join) {
                $join->on('r.vehicle_id', '=', 'v.ID')->where('r.status', 'Active');
            })->leftJoin('booking_tb as booking', 'booking.ID', '=', 'r.booking_id')
                ->leftJoin('customer_tb as c', 'c.ID', '=', 'r.customer_id')
                ->orderBy('v.vehicle_number')->orderBy('v.ID')->forPage($page, $take)
                ->get([
                    'v.vehicle_number as Vehicle',
                    'brand.brand_name as Brand',
                    'model.model_name as Model',
                    'v.status as Status',
                    'c.full_name as Current renter',
                    'r.actual_pickup_at as Pickup',
                    'booking.expected_return_at as Expected Return'
                ])
                ->map(fn($row) => (array) $row)->all();

            return $this->result('Current vehicle and rental status', $columns, $rows, $count);
        }

        if ($tool === 'brands') {
            $query = DB::table('vehicle_brand_tb')->when($search !== '', fn($q) => $q->where('brand_name', 'like', '%' . $search . '%'));
            $count = (clone $query)->count();
            $rows = $query->orderBy('brand_name')->orderBy('ID')->forPage($page, $take)
                ->get(['brand_name as Brand', 'country as Country', 'status'])
                ->map(fn($row) => ['Brand' => $row->Brand, 'Country' => $row->Country, 'Status' => $row->status ? 'Active' : 'Inactive'])->all();

            return $this->result('Vehicle brands', ['Brand', 'Country', 'Status'], $rows, $count, ['Brands' => $count]);
        }

        if ($tool === 'models' || $tool === 'packages') {
            $models = $tool === 'models';
            $query = $models
                ? DB::table('vehicle_model_tb as x')->join('vehicle_brand_tb as related', 'related.ID', '=', 'x.brand_id')
                : DB::table('rental_package_tb as x')->join('vehicle_tb as related', 'related.ID', '=', 'x.vehicle_id');
            $name = $models ? 'x.model_name' : 'x.package_name';
            $related = $models ? 'related.brand_name' : 'related.vehicle_number';
            $columns = $models ? ['Model', 'Brand', 'Status'] : ['Package', 'Vehicle', 'Status'];
            if ($search !== '') {
                $query->where(fn($filter) => $filter->where($name, 'like', '%' . $search . '%')->orWhere($related, 'like', '%' . $search . '%'));
            }
            $count = (clone $query)->count();
            $rows = $query->orderBy($name)->orderBy('x.ID')->forPage($page, $take)
                ->get([$name . ' as record_name', $related . ' as parent_name', 'x.status'])
                ->map(fn($row) => array_combine($columns, [$row->record_name, $row->parent_name, $row->status ? 'Active' : 'Inactive']))->all();

            return $this->result($models ? 'Vehicle models' : 'Rental packages', $columns, $rows, $count);
        }

        if (in_array($tool, ['customer_count', 'customers', 'vehicles', 'vehicle_count'], true)) {
            $vehicle = in_array($tool, ['vehicles', 'vehicle_count'], true);
            $query = DB::table($vehicle ? 'vehicle_tb' : 'customer_tb');
            if ($search !== '') {
                $query->where($vehicle ? 'vehicle_number' : 'full_name', 'like', '%' . $search . '%');
            }
            $status = $vehicle ? ($plan['vehicle_status'] ?? null) : ($plan['customer_status'] ?? null);
            if ($status) {
                $query->where('status', $status);
                $filters['status'] = $status;
            }
            if ($range && ! $vehicle) {
                $timezone = config('rental.timezone');
                $query->where('created_at', '>=', CarbonImmutable::parse($range[0], $timezone)->utc()->toDateTimeString())
                    ->where('created_at', '<', CarbonImmutable::parse($range[1], $timezone)->addDay()->utc()->toDateTimeString());
            }
            if (in_array($tool, ['customer_count', 'vehicle_count'], true)) {
                $label = $vehicle ? 'Vehicles' : 'Customers';
                $rows = $query->selectRaw('status as Status, COUNT(*) as ' . $label)->groupBy('status')->orderBy('status')->get()->map(fn($row) => (array) $row)->all();
                return $this->result(
                    $vehicle ? 'Vehicle count' : 'Customer count',
                    ['Status', $label],
                    $rows,
                    count($rows),
                    [($vehicle ? 'Registered vehicles' : 'Registered customers') => array_sum(array_column($rows, $label))],
                    $filters
                );
            }
            $count = (clone $query)->count();
            $fields = $vehicle ? ['vehicle_number as Vehicle', 'status as Status'] : ['full_name as Customer', 'customer_type as Type', 'status as Status'];
            $rows = $query->orderBy('ID')->forPage($page, $take)->get($fields)->map(fn($row) => (array) $row)->all();
            return $this->result($vehicle ? 'Vehicle register' : 'Customers', $vehicle ? ['Vehicle', 'Status'] : ['Customer', 'Type', 'Status'], $rows, $count, [], $filters);
        }

        if ($tool === 'active_rentals') {
            $now = CarbonImmutable::now(config('rental.timezone'))->toDateTimeString();
            $query = DB::table('rental_tb as r')->join('booking_tb as b', 'b.ID', '=', 'r.booking_id')
                ->join('customer_tb as c', 'c.ID', '=', 'r.customer_id')->join('vehicle_tb as v', 'v.ID', '=', 'r.vehicle_id')
                ->leftJoin('vehicle_brand_tb as brand', 'brand.ID', '=', 'v.brand_id')
                ->leftJoin('vehicle_model_tb as model', 'model.ID', '=', 'v.model_id')
                ->leftJoin('rental_package_tb as p', 'p.ID', '=', 'b.package_id')->where('r.status', 'Active');
            if ($range) {
                $query->whereBetween('b.expected_return_at', [$range[0] . ' 00:00:00', $range[1] . ' 23:59:59']);
            }
            foreach (['customer_id' => 'r.customer_id', 'vehicle_id' => 'r.vehicle_id'] as $field => $column) {
                if (isset($plan[$field])) {
                    $query->where($column, $plan[$field]);
                }
            }
            if (($plan['timeframe'] ?? '') === 'overdue') {
                $query->where('b.expected_return_at', '<', $now);
            }
            if ($search !== '') {
                $query->where(fn($q) => $q->where('c.full_name', 'like', '%' . $search . '%')->orWhere('v.vehicle_number', 'like', '%' . $search . '%'));
            }
            $count = (clone $query)->count();
            $late = (clone $query)->where('b.expected_return_at', '<', $now)->count();
            $due = (clone $query)->whereBetween('b.expected_return_at', [$today->toDateTimeString(), $today->endOfDay()->toDateTimeString()])->count();
            $rows = $query->orderBy('b.expected_return_at')->orderBy('r.ID')->forPage($page, $take)
                ->get([
                    'r.ID as rental_key',
                    'c.full_name as Customer',
                    'v.vehicle_number as Vehicle',
                    'brand.brand_name as Brand',
                    'model.model_name as Model',
                    'p.package_name as Package',
                    'r.actual_pickup_at as Pickup',
                    'b.expected_return_at as Expected Return'
                ])
                ->map(function ($row) use ($now) {
                    $data = (array) $row;
                    unset($data['rental_key']);
                    return ['Rental' => CodeGenerator::reference('rental', $row->rental_key)] + $data
                        + ['Status' => $row->{'Expected Return'} < $now ? 'Overdue' : 'Active'];
                })->all();
            $title = ($plan['timeframe'] ?? '') === 'overdue' ? 'Overdue rentals' : 'Active rentals';
            return $this->result($title, ['Rental', 'Customer', 'Vehicle', 'Brand', 'Model', 'Package', 'Pickup', 'Expected Return', 'Status'], $rows, $count, ['Rentals' => $count, 'Due today' => $due, 'Overdue' => $late], $filters);
        }

        $type = match ($tool) {
            'bookings' => 'booking_history',
            'completed_rentals' => 'rental_history',
            'revenue' => 'daily_transactions',
            'payments' => 'financial',
            'outstanding_invoices' => 'outstanding_invoices',
            'utilisation' => 'vehicle_utilization',
            default => abort(422, 'This tool does not return a report.'),
        };
        $fields = ['type' => $type, 'from' => $range[0] ?? $today->startOfMonth()->toDateString(), 'to' => $range[1] ?? $today->toDateString(), 'q' => $search];
        if (! $range && $tool === 'bookings' && ! empty($plan['booking_status'])) {
            $firstPickup = DB::table('booking_tb')->min('pickup_at');
            $fields['from'] = $firstPickup ? substr($firstPickup, 0, 10) : $today->toDateString();
            $fields['to'] = max($fields['from'], substr((string) DB::table('booking_tb')->max('pickup_at'), 0, 10));
        }
        if (! $range && $tool === 'outstanding_invoices') {
            $fields['from'] = DB::table('invoice_tb')->min('issued_on') ?? $today->toDateString();
        }
        $fields += array_intersect_key($plan, array_flip(['customer_id', 'vehicle_id']));
        if ($tool === 'bookings' && isset($plan['booking_status'])) {
            $fields['status'] = $plan['booking_status'];
        }
        if ($tool === 'completed_rentals') {
            $fields['status'] = 'Completed';
        }
        if ($tool === 'payments') {
            $fields['include_payment_method'] = true;
            $fields['payment_method'] = $plan['payment_method'] ?? null;
        }
        $report = app(ReportController::class)->build($this->input($request, $fields), app(ReportService::class));
        $title = ReportService::TYPES[$type];
        if ($tool === 'outstanding_invoices' && isset($plan['invoice_status'])) {
            $unpaid = $plan['invoice_status'] === 'unpaid';
            $title = $unpaid ? 'Unpaid invoices' : 'Partially paid invoices';
            $report['rows'] = array_values(array_filter($report['rows'], fn($row) => $unpaid
                ? BookingService::cents($row['Amount Paid']) === 0
                : BookingService::cents($row['Amount Paid']) > 0));
            $report['totals'] = collect(['Invoice Total', 'Amount Paid', 'Balance'])->mapWithKeys(fn($field) => [
                $field => BookingService::money(array_sum(array_map(fn($row) => BookingService::cents($row[$field]), $report['rows']))),
            ])->all();
        }
        if ($tool === 'payments') {
            $title = 'Collected rental payments';
            $report['columns'] = ['Date', 'Entry', 'Reference', 'Customer', 'Vehicle', 'Branch', 'Method', 'Rental Cash Received'];
            $report['rows'] = array_values(array_filter($report['rows'], fn($row) => ($row['Rental Cash Received'] ?? 0) > 0));
            $report['totals'] = ['Rental Cash Received' => BookingService::money(array_sum(array_map(fn($row) => BookingService::cents($row['Rental Cash Received']), $report['rows'])))];
        }
        return $this->result($title, $report['columns'], array_slice($report['rows'], ($page - 1) * $take, $take), count($report['rows']), $report['totals'], $report['filters']);
    }
}
