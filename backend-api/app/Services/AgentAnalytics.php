<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AgentAnalytics
{
    private const OPERATORS = ['eq'=>'=', 'ne'=>'<>', 'gt'=>'>', 'gte'=>'>=', 'lt'=>'<', 'lte'=>'<='];

    public function __construct(private AgentAnalyticsCatalog $catalog) {}

    public function describe(User $user): array
    {
        return $this->catalog->describe($user);
    }

    public function permits(User $user, array $input): bool
    {
        try {
            $this->validate($user, $input);
            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function source(string $dataset, array $plan): Builder
    {
        if ($dataset === 'customers') {
            return DB::table('customer_tb as c');
        }
        if ($dataset === 'fleet') {
            $counts = DB::table('rental_tb')->selectRaw('vehicle_id, COUNT(*) AS rentals')->groupBy('vehicle_id');
            $query = DB::table('vehicle_tb as v');
            if (in_array('rental_count', $plan['metrics'], true)) {
                $query->leftJoinSub($counts, 'usage_count', 'usage_count.vehicle_id', '=', 'v.ID');
            }
        } else {
            $query = DB::table('booking_tb as b');
            if ($dataset === 'rentals') {
                $query->join('rental_tb as r','r.booking_id','=','b.ID')
                    ->leftJoin('rental_return_tb as rr', fn ($join) => $join
                        ->on('rr.rental_id','=','r.ID')->where('rr.status','Finalized'));
            }
            if ($dataset === 'invoices') {
                $query->join('invoice_tb as i','i.booking_id','=','b.ID');
                if (in_array('outstanding', $plan['metrics'], true)) {
                    $payment = DB::table('invoice_payment_tb')->selectRaw('invoice_id, SUM(amount) AS amount')->groupBy('invoice_id');
                    $deposit = DB::table('rental_deposit_tb')->where('entry_type','Applied')
                        ->selectRaw('invoice_id, SUM(amount) AS amount')->groupBy('invoice_id');
                    $query->leftJoinSub($payment,'ip','ip.invoice_id','=','i.ID')
                        ->leftJoinSub($deposit,'dep','dep.invoice_id','=','i.ID');
                }
            }
            if ($dataset === 'receipts') {
                $receipts = DB::table('invoice_payment_tb as p')
                    ->join('invoice_tb as inv','inv.ID','=','p.invoice_id')
                    ->select('inv.booking_id','p.amount','p.paid_on','p.method');
                $advances = DB::table('booking_payment_tb')->select('booking_id','amount','paid_on','method');
                $query->joinSub($advances->unionAll($receipts), 'pay', 'pay.booking_id', '=', 'b.ID');
            }
            $query->join('customer_tb as c','c.ID','=','b.customer_id')
                ->join('vehicle_tb as v','v.ID','=','b.vehicle_id')
                ->leftJoin('rental_package_tb as pkg','pkg.ID','=','b.package_id');
        }

        return $query->leftJoin('vehicle_brand_tb as brand','brand.ID','=','v.brand_id')
            ->leftJoin('vehicle_model_tb as model','model.ID','=','v.model_id')
            ->leftJoin('vehicle_category_tb as category','category.ID','=','v.category_id')
            ->leftJoin('fuel_type_tb as fuel','fuel.ID','=','v.fuel_type_id')
            ->leftJoin('transmission_type_tb as trans','trans.ID','=','v.transmission_type_id');
    }

    private function validate(User $user, array $input): array
    {
        $sets = $this->catalog->datasets($user);
        $key = $input['dataset'] ?? null;
        if (! is_string($key) || ! isset($sets[$key])) {
            throw ValidationException::withMessages(['analysis'=>'That reporting area is unavailable to your account.']);
        }
        $set = $sets[$key];
        $dimensions = array_keys($set['dimensions']);
        $metrics = array_keys($set['metrics']);
        $plan = Validator::make($input, [
            'dataset'=>['required',Rule::in(array_keys($sets))],
            'dimensions'=>['present','array','list','max:5'],
            'dimensions.*'=>['required','string','distinct',Rule::in($dimensions)],
            'metrics'=>['required','array','list','min:1','max:5'],
            'metrics.*'=>['required','string','distinct',Rule::in($metrics)],
            'filters'=>['sometimes','array','list','max:10'],
            'filters.*'=>['array:field,op,value'],
            'filters.*.field'=>['required','string',Rule::in([...$dimensions,...$metrics])],
            'filters.*.op'=>['required','string',Rule::in([...array_keys(self::OPERATORS),'contains','in'])],
            'filters.*.value'=>['required'],
            'sort'=>['nullable','array:field,direction'],
            'sort.field'=>['required_with:sort','string',Rule::in([...$dimensions,...$metrics])],
            'sort.direction'=>['required_with:sort',Rule::in(['asc','desc'])],
            'limit'=>['nullable','integer','between:1,1000'],
            'period'=>['nullable',Rule::in(['today','yesterday','tomorrow','this_week','previous_week','this_month','previous_month','this_year','previous_year','last_six_months','this_and_last_month'])],
            'from_date'=>['nullable','date_format:Y-m-d','required_with:to_date'],
            'to_date'=>['nullable','date_format:Y-m-d','required_with:from_date','after_or_equal:from_date'],
        ])->validate();
        foreach ($plan['filters'] ?? [] as $filter) {
            $value = $filter['value'];
            $numeric = isset($set['metrics'][$filter['field']]);
            $list = $filter['op'] === 'in';
            $values = $list && is_array($value) && array_is_list($value) ? $value : [$value];
            if (($list && (! is_array($value) || ! array_is_list($value) || count($values) > 15 || $numeric))
                || ($numeric && $filter['op'] === 'contains')
                || array_filter($values, fn ($v) => $numeric ? ! is_numeric($v) : ! is_string($v) || mb_strlen($v) > 120)) {
                throw ValidationException::withMessages(['analysis'=>'Adjust the value or comparison used in the report filter.']);
            }
            if ($numeric && ! in_array($filter['field'], $plan['metrics'], true)) {
                throw ValidationException::withMessages(['analysis'=>'Include the measure you want to filter in the report.']);
            }
        }
        if (isset($plan['sort']) && ! in_array($plan['sort']['field'], [...$plan['dimensions'], ...$plan['metrics']], true)) {
            throw ValidationException::withMessages(['analysis'=>'Sort by a column included in the report.']);
        }
        if (! $set['date'] && (isset($plan['period']) || isset($plan['from_date']))) {
            throw ValidationException::withMessages(['analysis'=>'Choose an activity report for date filters. The fleet register shows current status and lifetime rental counts.']);
        }

        return [$plan, $set];
    }

    private function dates(array $plan, CarbonImmutable $today): ?array
    {
        if (isset($plan['from_date'], $plan['to_date'])) {
            $range = [CarbonImmutable::parse($plan['from_date'], $today->timezone), CarbonImmutable::parse($plan['to_date'], $today->timezone)];
            if ($range[0]->diffInDays($range[1]) > 1096) {
                throw ValidationException::withMessages(['analysis'=>'Choose a custom date range of at most three years.']);
            }
            return $range;
        }

        $monday = $today->startOfWeek(CarbonImmutable::MONDAY);
        $lastMonth = $today->startOfMonth()->subMonth();
        return match ($plan['period'] ?? null) {
            'today'=>[$today,$today],
            'tomorrow'=>[$today->addDay(),$today->addDay()],
            'yesterday'=>[$today->subDay(),$today->subDay()],
            'this_week'=>[$monday,$monday->addDays(6)],
            'previous_week'=>[$monday->subWeek(),$monday->subDay()],
            'this_month'=>[$today->startOfMonth(),$today->endOfMonth()],
            'previous_month'=>[$lastMonth,$lastMonth->endOfMonth()],
            'this_and_last_month'=>[$lastMonth,$today->endOfMonth()],
            'last_six_months'=>[$today->startOfMonth()->subMonths(5),$today->endOfMonth()],
            'this_year'=>[$today->startOfYear(),$today->endOfYear()],
            'previous_year'=>[$today->subYearNoOverflow()->startOfYear(),$today->subYearNoOverflow()->endOfYear()],
            default=>null,
        };
    }

    public function drilldown(User $user, string $token): array
    {
        try {
            $link = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(404, 'That detail link is no longer available.');
        }
        abort_unless(($link['actor'] ?? null) === $user->ID && ($link['expires'] ?? 0) >= now()->timestamp, 404);
        $set = $this->catalog->datasets($user)['rentals'] ?? null;
        abort_unless($set && isset($set['dimensions'][$link['dimension']]), 403);
        $dimensions = array_values(array_intersect(['rental','customer','vehicle','pickup','status'], array_keys($set['dimensions'])));
        return [
            'tool'=>'analysis',
            'analysis'=>['dataset'=>'rentals','dimensions'=>$dimensions,'metrics'=>['rental_count'],'sort'=>['field'=>'pickup','direction'=>'desc']],
            'analysis_scope'=>['dimension'=>$link['dimension'],'id'=>$link['id']],
        ];
    }

    private function boundExpression(string $sql, CarbonImmutable $now): array
    {
        return str_contains($sql, ':business_now')
            ? [str_replace(':business_now','?',$sql), [$now->toDateTimeString()]]
            : [$sql, []];
    }

    private function condition(Builder $query, array $filter, array $set, CarbonImmutable $now): void
    {
        $field = $filter['field'];
        $value = $filter['value'];
        $operator = $filter['op'];
        if (isset($set['metrics'][$field])) {
            [$sql, $bindings] = $this->boundExpression($set['metrics'][$field][1], $now);
            $query->havingRaw('('.$sql.') '.self::OPERATORS[$operator].' ?', [...$bindings, $value + 0]);
            return;
        }
        $expression = 'LOWER('.$set['dimensions'][$field][1].')';
        if ($operator === 'contains') {
            $pattern = '%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($value)).'%';
            $query->whereRaw("$expression LIKE ? ESCAPE '!'", [$pattern]);
        } elseif ($operator === 'in') {
            $slots = implode(',', array_fill(0, count($value), '?'));
            $query->whereRaw("$expression IN ($slots)", array_map('mb_strtolower', $value));
        } else {
            $query->whereRaw($expression.' '.self::OPERATORS[$operator].' ?', [mb_strtolower($value)]);
        }
    }

    private function withTimeout(callable $read)
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return $read();
        }
        $maria = str_contains(strtolower((string) $db->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION)), 'mariadb');
        $variable = $maria ? 'max_statement_time' : 'max_execution_time';
        $previous = $db->selectOne("SELECT @@SESSION.$variable AS setting")->setting;
        $db->statement('SET SESSION '.$variable.' = '.($maria ? 5 : 5000));
        try {
            return $read();
        } finally {
            $db->statement('SET SESSION '.$variable.' = '.(float) $previous);
        }
    }

    public function run(User $user, array $input, int $page, bool $export, ?array $scope = null): array
    {
        [$plan, $set] = $this->validate($user, $input);
        $now = CarbonImmutable::now(config('rental.timezone'));
        $range = $this->dates($plan, $now->startOfDay());
        $filters = $plan['filters'] ?? [];
        $query = $this->source($plan['dataset'], $plan);
        if ($scope) {
            $dimension = match ($scope['dimension']) {'customer'=>'c.ID','vehicle'=>'v.ID'};
            abort_unless(isset($set['dimensions'][$scope['dimension']]), 403);
            $query->where($dimension, $scope['id']);
        }
        if ($range) {
            $start = $range[0]->toDateString();
            $end = $range[1]->addDay()->toDateString();
            if ($plan['dataset'] === 'customers') {
                // Compare original UTC values so an index on registrations remains useful.
                $query->where('c.created_at','>=',$range[0]->utc()->toDateTimeString())
                    ->where('c.created_at','<',$range[1]->addDay()->utc()->toDateTimeString());
            } else {
                $query->where($set['date'], '>=', $start)->where($set['date'], '<', $end);
            }
        }
        $columns = [];
        $money = [];
        $definitions = [];
        foreach ($plan['dimensions'] as $dimension) {
            [$label, $sql, , $identity] = $set['dimensions'][$dimension];
            $columns[$dimension] = $label;
            $query->selectRaw("$sql AS $dimension")->groupByRaw($sql);
            if ($identity && $identity !== $sql) {
                $query->groupByRaw($identity);
            }
            if (in_array($dimension, ['customer','vehicle'], true) && $identity) {
                $query->selectRaw("$identity AS linked_$dimension");
            }
        }
        foreach ($plan['metrics'] as $metric) {
            [$label, $sql, $definition, , $unit] = $set['metrics'][$metric];
            $columns[$metric] = $label;
            $definitions[$label] = $definition;
            if ($unit === 'currency') {
                $money[] = $label;
            }
            [$sql, $bindings] = $this->boundExpression($sql, $now);
            $query->selectRaw("$sql AS $metric", $bindings);
        }
        foreach ($filters as $filter) {
            $this->condition($query, $filter, $set, $now);
        }
        // Count groups from the compiled aggregate and fetch only the authorised page.
        $ordered = DB::query()->fromSub($query, 'analysis_rows');
        $sort = $plan['sort'] ?? ['field'=>$plan['dimensions'][0] ?? $plan['metrics'][0], 'direction'=>'asc'];
        $ordered->orderBy($sort['field'], $sort['direction']);
        foreach ($plan['dimensions'] as $dimension) {
            if ($dimension !== $sort['field']) {
                $ordered->orderBy($dimension);
            }
        }
        $limit = $plan['limit'] ?? null;
        $offset = $export ? 0 : ($page-1)*50;
        $size = min($export ? 1000 : 50, max(0, ($limit ?? PHP_INT_MAX)-$offset));
        try {
            [$count, $values] = $this->withTimeout(function () use ($ordered, $query, $offset, $size) {
                $count = DB::query()->fromSub($query, 'group_count')->count();
                return [$count, $size ? $ordered->offset($offset)->limit($size)->get() : collect()];
            });
        } catch (QueryException $error) {
            report($error);
            abort(503, 'The report could not finish. Try a shorter period or fewer groupings.');
        }
        $rows = $values->map(function ($row) use ($columns) {
            $out = [];
            foreach ($columns as $key=>$label) {
                $value = $row->$key;
                $out[$label] = match ($key) {
                    'rental','booking','invoice' => $value === null ? null : CodeGenerator::reference($key, $value),
                    'weekday' => ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'][(int) $value-1] ?? null,
                    default => $value,
                };
            }
            return $out;
        })->all();

        $hasMeasureFilters = collect($filters)->contains(fn ($filter) => isset($set['metrics'][$filter['field']]));
        if (($plan['period'] ?? '') === 'this_and_last_month' && $plan['dimensions'] === ['month'] && $range && ! $limit && ! $hasMeasureFilters) {
            $months = [$range[0]->format('Y-m'),$range[1]->format('Y-m')];
            $byMonth = array_column($rows, null, 'Month');
            $zeros = [];
            foreach ($plan['metrics'] as $metric) {
                $zeros[$columns[$metric]] = preg_match('/^(average|first|last|min|max)_/', $metric) ? null : 0;
            }
            $rows = array_map(fn ($month) => $byMonth[$month] ?? ['Month'=>$month] + $zeros, $months);
            if ($sort['direction'] === 'desc') {
                $rows = array_reverse($rows);
            }
            $rows = $page === 1 ? $rows : [];
            $count = 2;
        }
        $links = [];
        if (! $export && ! $scope && isset($this->catalog->datasets($user)['rentals'])) {
            foreach ($values as $index=>$row) {
                foreach (['customer','vehicle'] as $kind) {
                    if (isset($row->{'linked_'.$kind})) {
                        $links[$index] = Crypt::encryptString(json_encode([
                            'actor'=>$user->ID,'dimension'=>$kind,'id'=>(int) $row->{'linked_'.$kind},'expires'=>$now->addHour()->timestamp,
                        ], JSON_THROW_ON_ERROR));
                        break;
                    }
                }
            }
        }

        Log::info('Agent analytical report executed', ['actor'=>$user->ID,'dataset'=>$plan['dataset'],
            'measures'=>$plan['metrics'],'groups'=>$count,'export'=>$export]);
        $applied = array_map(fn ($filter) => [
            'label'=>($set['dimensions'][$filter['field']] ?? $set['metrics'][$filter['field']])[0],
            'op'=>$filter['op'], 'value'=>$filter['value'],
        ], $filters);
        return [
            'title'=>ucfirst($plan['dataset']).' · '.implode(' / ', array_keys($definitions)),
            'generated_at'=>$now->toIso8601String(), 'columns'=>array_values($columns), 'money_columns'=>$money,
            'rows'=>$rows, 'total'=>$limit ? min($limit,$count) : $count, 'totals'=>[],
            'filters'=>['from'=>$range ? $range[0]->toDateString() : null,'to'=>$range ? $range[1]->toDateString() : null,
                'criteria'=>$applied,'rank_limit'=>$limit],
            'metric_definitions'=>$definitions,
            'matched_groups'=>$count,
            'drilldowns'=>(object) $links,
        ];
    }
}
