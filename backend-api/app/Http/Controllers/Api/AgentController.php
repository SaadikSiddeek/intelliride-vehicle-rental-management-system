<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AgentBusinessTools;
use App\Services\AgentActionRegistry;
use App\Services\AIServiceGateway;
use App\Services\ReportExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AgentController extends Controller
{
    private const FORMS = [
        'customer_form' => ['Customer', ['full_name', 'mobile', 'customer_type', 'country']],
        'brand_form' => ['Vehicle brand', ['brand_name', 'country', 'status']],
        'booking_form' => ['Draft booking', ['customer_id', 'vehicle_id', 'package_id', 'pickup_at', 'expected_return_at', 'notes']],
    ];

    public function __construct(private AgentBusinessTools $tools, private AgentActionRegistry $actions) {}

    private function reply(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }

    private function conversation(Request $request, string $id): object
    {
        $row = DB::table('agent_conversations_tb')->where('id', $id)
            ->where('user_id', $request->user()->ID)->where('expires_at', '>', now())->first();
        abort_unless($row, 404, 'This conversation has expired or is unavailable.');
        return $row;
    }

    private function unpack(?string $value): array
    {
        return $value ? json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private function entries(string $id)
    {
        return DB::table('agent_messages_tb')->where('conversation_id', $id);
    }

    private function remember(string $id, array $entries): array
    {
        return DB::transaction(function () use ($id, $entries) {
            return array_map(function ($entry) use ($id) {
                $entry['id'] = (string) Str::uuid();
                $this->entries($id)->insert([
                    'id' => $entry['id'],
                    'conversation_id' => $id,
                    'payload' => Crypt::encryptString(json_encode($entry, JSON_THROW_ON_ERROR))
                ]);

                return $entry;
            }, $entries);
        }, 3);
    }

    private function card(array $entry, array $allowed, \App\Models\User $user): array
    {
        if (isset($entry['plan'])) {
            if (
                ! in_array($entry['plan']['tool'], $allowed, true)
                || ($entry['plan']['tool'] === 'analysis' && ! app(\App\Services\AgentAnalytics::class)->permits($user, $entry['plan']['analysis'] ?? []))
            ) {
                return ['id' => $entry['id'], 'role' => 'agent', 'text' => 'This report is no longer available to your account.'];
            }
            $entry['report_id'] = $entry['id'];
            unset($entry['plan']);
        }
        if (isset($entry['filter_plan'])) {
            $tool = $entry['filter_plan']['tool'];
            unset($entry['filter_plan']);
            if (! in_array($tool, $allowed, true)) {
                unset($entry['filter']);
            }
        }
        if (isset($entry['workflow']) && ! in_array($entry['workflow']['tool'], $allowed, true)) {
            unset($entry['workflow']);
        }
        return $entry;
    }

    public function history(Request $request)
    {
        $recent = DB::table('agent_messages_tb')->selectRaw('conversation_id, MAX(sequence) as last_turn')->groupBy('conversation_id');
        $threads = DB::table('agent_conversations_tb as c')
            ->leftJoinSub($recent, 'recent', fn($join) => $join->on('recent.conversation_id', '=', 'c.id'))
            ->where('c.user_id', $request->user()->ID)->where('c.expires_at', '>', now())
            ->orderByDesc('recent.last_turn')->orderByDesc('c.expires_at')->limit(50)->get(['c.id', 'c.transcript'])
            ->map(function ($row) {
                $first = $this->unpack($this->entries($row->id)->orderBy('sequence')->value('payload'));
                $title = $first['text'] ?? ($this->unpack($row->transcript)[0]['text'] ?? 'Previous conversation');
                return ['id' => $row->id, 'title' => Str::limit(Str::squish($title), 56)];
            });

        return $this->reply(['conversations' => $threads]);
    }

    private function turn(Request $request, string $id, string $message, string $answer, array $response, array $details = [])
    {
        $entries = $this->remember($id, [['role' => 'user', 'text' => $message], ['role' => 'agent', 'text' => $answer] + $details]);
        if (isset($response['data']['rows'])) {
            $response['data']['report_id'] = $entries[1]['id'];
        }

        $allowed = $this->tools->capabilities($request->user());
        return $this->reply($response + ['entries' => array_map(fn($entry) => $this->card($entry, $allowed, $request->user()), $entries)]);
    }

    public function resume(Request $request, string $id)
    {
        $conversation = $this->conversation($request, $id);
        $legacy = $this->unpack($conversation->transcript);
        foreach ($legacy as $index => &$entry) {
            $entry['id'] = $id . '-' . $index;
        }
        unset($entry);
        $allowed = $this->tools->capabilities($request->user());
        $messages = $this->entries($id)->orderBy('sequence')->pluck('payload')
            ->map(fn($payload) => $this->card($this->unpack($payload), $allowed, $request->user()))->all();
        $plan = $this->unpack($conversation->report);
        $reportId = collect($messages)->last(fn($entry) => isset($entry['report_id']))['report_id'] ?? null;
        $report = $plan && $this->tools->allows($request->user(), $plan['tool'])
            && ($plan['tool'] !== 'analysis' || app(\App\Services\AgentAnalytics::class)->permits($request->user(), $plan['analysis'] ?? []))
            ? $this->tools->run($request, $plan) + ['page' => 1, 'report_id' => $reportId, 'can_export' => $this->tools->allows($request->user(), 'export')]
            : null;
        $draft = $this->unpack($conversation->customer_draft);
        $tool = $draft['tool'] ?? 'customer_form';
        $action = $this->openAction($id);
        return $this->reply([
            'messages' => [...$legacy, ...$messages],
            'report' => $report,
            'form' => $conversation->customer_draft && ! $action && $this->tools->allows($request->user(), $tool)
                ? $this->formResponse($tool, $draft['fields'] ?? $draft) : null,
            'pending' => $action && $this->tools->allows($request->user(), $action->tool) ? $this->preview($action) : null,
        ]);
    }

    public function capabilities(Request $request, AIServiceGateway $gateway)
    {
        $response = $gateway->forward('agent/health');
        $status = $response->getData(true);

        return $this->reply([
            'available' => $response->isSuccessful() && ($status['available'] ?? false) === true,
            'tools' => $this->tools->capabilities($request->user()),
        ]);
    }

    private function startConversation(Request $request, string $id, ?object $existing): void
    {
        if (! $existing) {
            DB::table('agent_conversations_tb')->insert(['id' => $id, 'user_id' => $request->user()->ID, 'expires_at' => now()->addDays(30)]);
        }
    }

    public function chat(Request $request, AIServiceGateway $gateway)
    {
        $input = $request->validate(['message' => ['required', 'string', 'max:2500'], 'conversation_id' => ['nullable', 'uuid']]);
        $id = $input['conversation_id'] ?? (string) Str::uuid();
        $conversation = isset($input['conversation_id']) ? $this->conversation($request, $id) : null;
        $previous = $conversation?->report ? Crypt::decryptString($conversation->report) : null;
        if ($previous && preg_match('/\b(?:history|rentals)\b.*\b(?:top|highest-ranked|first)\b|\b(?:top|highest-ranked|first)\b.*\b(?:history|rentals)\b/i', $input['message'])) {
            $prior = json_decode($previous, true, flags: JSON_THROW_ON_ERROR);
            $analytics = app(\App\Services\AgentAnalytics::class);
            if ($prior['tool'] === 'analysis' && $analytics->permits($request->user(), $prior['analysis'])) {
                $ranked = $this->tools->run($request, $prior);
                $links = (array) ($ranked['drilldowns'] ?? []);
                if (isset($links[0])) {
                    return $this->reportTurn($request, $id, $input['message'], $analytics->drilldown($request->user(), $links[0]));
                }
            }
        }
        $response = $gateway->forward('agent/chat', [
            'message' => $input['message'],
            'tools' => $this->tools->capabilities($request->user()),
            'previous_report' => $previous ? Arr::only(json_decode($previous, true, flags: JSON_THROW_ON_ERROR), ['tool', 'timeframe', 'from_date', 'to_date', 'search', 'booking_status', 'customer_status', 'invoice_status', 'analysis']) : null,
            'business_date' => now(config('rental.timezone'))->toDateString(),
            'analytics_catalog' => (object) app(\App\Services\AgentAnalytics::class)->describe($request->user()),
            'action_catalog' => (object) $this->actions->describe($request->user()),
        ]);
        if (! $response->isSuccessful()) {
            $this->startConversation($request, $id, $conversation);
            $message = $response->getData(true)['message'] ?? 'The Agent could not finish this request.';
            $entries = $this->remember($id, [
                ['role' => 'user', 'text' => $input['message']],
                ['role' => 'agent', 'text' => $message, 'failed' => true]
            ]);
            return $this->reply(['conversation_id' => $id, 'message' => $message, 'entries' => $entries], $response->getStatusCode());
        }
        $plan = $response->getData(true);
        $tool = $plan['tool'] ?? '';
        $arguments = ['tool' => $tool];
        if (is_string($tool) && $this->tools->allows($request->user(), $tool)) {
            try {
                $arguments = $this->tools->arguments($plan);
            } catch (ValidationException $error) {
                $dates = ['pickup', 'return_at', 'from_date', 'to_date', 'pickup_date'];
                if (array_diff(array_keys($error->errors()), $dates)) {
                    throw $error;
                }
                $arguments = $this->tools->arguments(array_diff_key($plan, array_flip($dates))) +
                    ['needs_input' => $tool === 'availability' ? 'window' : 'range'];
                $arguments['needs_input'] ??= $tool === 'availability' ? 'window' : 'range';
            }
        } else {
            $this->tools->arguments($plan);
            abort(403, 'That operation is unavailable to your account.');
        }
        $this->startConversation($request, $id, $conversation);
        $header = ['conversation_id' => $id];
        if ($tool === 'registry_form') {
            $idTool = $arguments['capability'] ?? '';
            abort_unless($this->actions->allows($request->user(), $idTool), 403, 'That operation is unavailable to your account.');
            $this->endDraft($request->user()->ID, $id);
            $fields = $this->actions->prefill($idTool, $plan['proposed_name'] ?? null, $input['message']);
            $this->storeDraft($id, $idTool, $fields);
            $title = $this->actions->title($idTool);
            $message = 'Review the ' . $title . ' details before preparing the action.';
            return $this->turn(
                $request,
                $id,
                $input['message'],
                $message,
                $header + $this->formResponse($idTool, $fields) + ['message' => $message],
                ['action' => ['title' => $title, 'status' => 'Form opened']]
            );
        }
        if (isset(self::FORMS[$tool]) || isset(AgentBusinessTools::WORKFLOWS[$tool]) || $tool === 'cancel') {
            $closed = $this->endDraft($request->user()->ID, $id);
            if ($tool === 'cancel') {
                $message = $closed ? 'The pending action was cancelled.' : 'There is no pending action to cancel.';
                return $this->turn(
                    $request,
                    $id,
                    $input['message'],
                    $message,
                    $header + ['type' => 'action_cancelled', 'message' => $message],
                    $closed ? ['action' => ['title' => $closed, 'status' => 'Cancelled']] : []
                );
            }
            if (isset(AgentBusinessTools::WORKFLOWS[$tool])) {
                [$label, $path] = AgentBusinessTools::WORKFLOWS[$tool];
                $workflow = compact('label', 'path', 'tool');
                $message = 'Open the IntelliRide form to review and save the details.';
                return $this->turn(
                    $request,
                    $id,
                    $input['message'],
                    $message,
                    $header + ['type' => 'workflow', 'workflow' => $workflow],
                    ['workflow' => $workflow]
                );
            }
            [$name, $keys] = self::FORMS[$tool];
            $fields = array_filter(Arr::only($plan, $keys), fn($value) => is_string($value) && $value !== '' && mb_stripos($input['message'], $value) !== false);
            if ($tool === 'booking_form' && isset($arguments['pickup_date'])) {
                $fields['pickup_date'] = $arguments['pickup_date'];
            }
            if (
                $tool === 'brand_form' && isset($fields['brand_name'])
                && DB::table('vehicle_brand_tb')->where('brand_name', $fields['brand_name'])->exists()
            ) {
                $message = 'That vehicle brand already exists. You can find it in Vehicle Brands.';
                return $this->turn($request, $id, $input['message'], $message, $header + ['type' => 'action_cancelled', 'message' => $message]);
            }
            DB::table('agent_conversations_tb')->where('id', $id)->update(['customer_draft' => Crypt::encryptString(json_encode(compact('tool', 'fields'), JSON_THROW_ON_ERROR))]);
            $message = 'Review the ' . strtolower($name) . ' details before preparing the action.';
            return $this->turn(
                $request,
                $id,
                $input['message'],
                $message,
                $header + ['type' => $tool, 'tool' => $tool, 'message' => $message, 'fields' => $fields],
                ['action' => ['title' => $name, 'status' => 'Form opened']]
            );
        }
        if ($tool === 'capabilities') {
            $allowed = array_flip($this->tools->capabilities($request->user()));
            $labels = array_values(array_intersect_key(AgentBusinessTools::LABELS, $allowed));
            foreach ($this->actions->describe($request->user()) as $operation) {
                $labels[] = 'Prepare a new ' . strtolower($operation['entity']);
            }
            foreach (array_intersect_key(AgentBusinessTools::WORKFLOWS, $allowed) as [$label]) {
                $labels[] = 'Open the form to ' . strtolower($label);
            }
            $message = "Your account can use these Agent capabilities:\n• " . implode("\n• ", $labels);
            return $this->turn($request, $id, $input['message'], $message, $header + ['type' => 'message', 'message' => $message]);
        }
        if (in_array($tool, ['knowledge', 'clarify'], true)) {
            $text = is_string($plan['text'] ?? null) ? mb_substr($plan['text'], 0, 1800) : '';
            $message = $text ?: 'Please specify the information or report you need.';
            return $this->turn($request, $id, $input['message'], $message, $header + ['type' => 'message', 'message' => $message]);
        }
        if ($tool === 'export') {
            $canExport = $previous && $this->tools->allows($request->user(), json_decode($previous, true, flags: JSON_THROW_ON_ERROR)['tool']);
            $message = $canExport ? 'Download the current report as CSV.' : 'Open an authorised report to export it.';
            return $this->turn($request, $id, $input['message'], $message, $header + ['type' => $canExport ? 'export' : 'message', 'message' => $message]);
        }

        $filter = $this->filterCard($request, $arguments);
        if ($filter !== null) {
            return $this->turn(
                $request,
                $id,
                $input['message'],
                $filter['message'],
                $header + ['type' => 'filters'],
                ['filter' => $filter, 'filter_plan' => $arguments]
            );
        }

        return $this->reportTurn($request, $id, $input['message'], $arguments);
    }

    private function filterCard(Request $request, array $plan): ?array
    {
        $tool = $plan['tool'];
        if (
            $tool === 'availability' && ($plan['timeframe'] ?? '') !== 'now'
            && (($plan['needs_input'] ?? '') === 'window' || ! isset($plan['pickup'], $plan['return_at']))
        ) {
            return [
                'kind' => 'window',
                'title' => 'Check vehicle availability',
                'message' => 'Choose the pickup and expected return dates and times in Sri Lanka time.',
                'fields' => array_intersect_key($plan, array_flip(['pickup', 'return_at']))
            ];
        }
        if ($tool === 'vehicle_lookup' && ! isset($plan['vehicle_id'])) {
            if (empty($plan['search'])) {
                return ['kind' => 'vehicle', 'title' => 'Find a vehicle', 'message' => 'Enter the registration number, brand, or model.', 'options' => []];
            }
            $options = $this->tools->vehicleChoices($plan['search']);
            if (count($options) > 1) {
                return [
                    'kind' => 'vehicle',
                    'title' => 'Choose a vehicle',
                    'message' => count($options) > 20 ? 'Several vehicles match. Enter a more specific registration or model.' : 'Several vehicles match. Which one did you mean?',
                    'options' => count($options) > 20 ? [] : $options
                ];
            }
        }
        if ($tool === 'report_picker' || ($plan['needs_input'] ?? '') === 'range') {
            $available = array_flip($this->tools->capabilities($request->user()));
            $reports = array_intersect_key(AgentBusinessTools::FILTER_REPORTS, $available);
            $specific = isset($reports[$tool]);
            return [
                'kind' => 'range',
                'title' => 'Choose report filters',
                'message' => $specific ? 'Choose the dates for this report.' : 'Choose a report and the dates you want to see.',
                'reports' => $specific ? [$tool => $reports[$tool]] : $reports,
                'tool' => $specific ? $tool : null,
                'customer_search' => isset($available['customers']),
                'vehicle_search' => isset($available['vehicles'], $available['bookings']),
                'business_date' => now(config('rental.timezone'))->toDateString()
            ];
        }
        return null;
    }

    public function filters(Request $request, string $id)
    {
        $this->conversation($request, $id);
        $cardId = $request->validate(['card_id' => ['required', 'uuid']])['card_id'];
        $entry = $this->unpack($this->entries($id)->where('id', $cardId)->value('payload'));
        abort_unless(isset($entry['filter_plan'], $entry['filter']), 404);
        $source = $entry['filter_plan'];
        $kind = $entry['filter']['kind'];
        $tool = $source['tool'];
        if ($tool === 'report_picker' || $kind === 'range') {
            $selected = $request->input('tool', $tool);
            $valid = array_keys($entry['filter']['reports']);
            if (! is_string($selected) || ! in_array($selected, $valid, true)) {
                throw ValidationException::withMessages(['tool' => 'Choose a report.']);
            }
            $tool = $selected;
        }
        abort_unless($this->tools->allows($request->user(), $tool), 403);
        $keys = match ($kind) {
            'window' => ['pickup', 'return_at'],
            'range' => ['from_date', 'to_date', 'timeframe', 'booking_status', 'customer_status', 'customer_id', 'vehicle_id', 'payment_method'],
            'vehicle' => ['vehicle_id', 'search'],
        };
        $required = match ($kind) {
            'window' => ['pickup', 'return_at'],
            'range' => $request->filled('timeframe') ? [] : ['from_date', 'to_date'],
            'vehicle' => $request->filled('vehicle_id') ? [] : ['search'],
        };
        foreach ($required as $key) {
            if (! $request->filled($key)) {
                throw ValidationException::withMessages([$key => AgentBusinessTools::FIELD_HELP[$key] ?? 'Enter a registration number, brand, or model.']);
            }
        }
        $inputs = $request->only($keys);
        if (isset($inputs['customer_id'])) {
            abort_unless($this->tools->allows($request->user(), 'customers'), 403);
        }
        if ($kind === 'range' && isset($inputs['vehicle_id'])) {
            abort_unless($this->tools->allows($request->user(), 'vehicles'), 403);
        }
        if ($kind === 'range' && ! empty($inputs['timeframe'])) {
            $periods = ['today', 'yesterday', 'last_7', 'this_month', 'previous_month'];
            if (in_array($tool, ['customers', 'active_rentals'], true)) {
                $periods[] = 'any';
            }
            abort_unless(in_array($inputs['timeframe'], $periods, true), 422, 'Choose an available date shortcut.');
        }
        if (isset($inputs['vehicle_id']) && $kind === 'vehicle') {
            abort_unless(in_array((string) $inputs['vehicle_id'], array_map('strval', array_column($entry['filter']['options'], 'vehicle_id')), true), 422, 'Choose one of the matching vehicles.');
        }
        $plan = $this->tools->arguments($inputs + ['tool' => $tool] + array_intersect_key($source, array_flip(['invoice_status', 'booking_status', 'customer_status', 'search', 'payment_method'])), true);
        if ($kind === 'vehicle' && ($filter = $this->filterCard($request, $plan))) {
            return $this->turn(
                $request,
                $id,
                'Find matching vehicles',
                $filter['message'],
                ['conversation_id' => $id, 'type' => 'filters'],
                ['filter' => $filter, 'filter_plan' => $plan]
            );
        }

        return $this->reportTurn($request, $id, 'Apply report filters', $plan);
    }

    private function reportTurn(Request $request, string $id, string $message, array $arguments)
    {
        try {
            $result = $this->tools->run($request, $arguments);
        } catch (ValidationException $error) {
            if ($arguments['tool'] === 'analysis') {
                $answer = 'I couldn’t run that combination with the available reporting measures. Try a different grouping or a shorter period.';
                return $this->turn($request, $id, $message, $answer, ['conversation_id' => $id, 'type' => 'message', 'message' => $answer]);
            }
            if (array_diff(array_keys($error->errors()), ['from_date', 'to_date', 'pickup', 'return_at'])) {
                throw $error;
            }
            $prompt = $arguments['tool'] === 'availability' ? 'window' : 'range';
            $details = $this->filterCard($request, array_replace($arguments, ['needs_input' => $prompt]));
            if ($details === null) {
                throw $error;
            }
            return $this->turn(
                $request,
                $id,
                $message,
                $details['message'],
                ['conversation_id' => $id, 'type' => 'filters'],
                ['filter' => $details, 'filter_plan' => $arguments]
            );
        }
        $header = ['conversation_id' => $id];
        $allMatching = ! isset($arguments['from_date'], $arguments['to_date']) && ($arguments['timeframe'] ?? 'any') === 'any'
            && ($arguments['tool'] === 'outstanding_invoices' || ($arguments['tool'] === 'bookings' && isset($arguments['booking_status'])));
        if (! $allMatching && isset($result['filters']['from'], $result['filters']['to'])) {
            $arguments['from_date'] = $result['filters']['from'];
            $arguments['to_date'] = $result['filters']['to'];
        }
        if ($arguments['tool'] === 'analysis' && isset($result['filters']['from'], $result['filters']['to'])) {
            $arguments['analysis']['from_date'] = $result['filters']['from'];
            $arguments['analysis']['to_date'] = $result['filters']['to'];
        }
        if ($arguments['tool'] === 'availability' && isset($result['filters']['pickup'], $result['filters']['return_at'])) {
            $arguments = array_replace($arguments, $result['filters'], ['timeframe' => 'any']);
        }
        DB::table('agent_conversations_tb')->where('id', $id)->update(['report' => Crypt::encryptString(json_encode($arguments, JSON_THROW_ON_ERROR))]);
        $answer = $result['title'] . ' · ' . $result['total'] . ' ' . Str::plural('row', $result['total']);
        if ($arguments['tool'] === 'vehicle_lookup' && $result['total'] === 1 && ! $result['rows'][0]['Current renter']) {
            $answer = 'This vehicle has no active rental. Its current status is ' . $result['rows'][0]['Status'] . '.';
        }
        return $this->turn(
            $request,
            $id,
            $message,
            $answer,
            $header + ['type' => 'report', 'data' => $result + ['page' => 1, 'can_export' => $this->tools->allows($request->user(), 'export')]],
            ['plan' => $arguments, 'title' => $result['title']]
        );
    }

    public function drilldown(Request $request, string $id)
    {
        $this->conversation($request, $id);
        $token = $request->validate(['token' => ['required', 'string', 'max:2000']])['token'];
        $plan = app(\App\Services\AgentAnalytics::class)->drilldown($request->user(), $token);

        return $this->reportTurn($request, $id, 'Show rental history for this record', $plan);
    }

    public function report(Request $request, string $id, ReportExportService $export)
    {
        $conversation = $this->conversation($request, $id);
        $input = $request->validate(['page' => ['nullable', 'integer', 'between:1,400'], 'format' => ['nullable', Rule::in(['csv'])], 'report_id' => ['nullable', 'uuid']]);
        $entry = isset($input['report_id']) ? $this->unpack($this->entries($id)->where('id', $input['report_id'])->value('payload')) : null;
        $plan = $entry === null ? $this->unpack($conversation->report) : ($entry['plan'] ?? []);
        abort_unless($plan, 404, 'This report is unavailable.');
        $download = ($input['format'] ?? '') === 'csv';
        abort_if($download && ! $this->tools->allows($request->user(), 'export'), 403);
        $page = $download ? 1 : (int) ($input['page'] ?? 1);
        $report = $this->tools->run($request, $plan, $page, $download);
        if ($download) {
            $filename = Str::slug($report['title']) . '-' . now(config('rental.timezone'))->toDateString() . '.csv';
            abort_if($report['total'] > 1000, 422, 'Narrow the report to at most 1,000 rows to export it.');
            return response($export->csv($report), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }
        return $this->reply(['type' => 'report', 'data' => $report + ['page' => $page, 'report_id' => $input['report_id'] ?? null, 'can_export' => $this->tools->allows($request->user(), 'export')]]);
    }

    private function formTitle(string $tool): string
    {
        return $this->actions->has($tool) ? $this->actions->title($tool) : self::FORMS[$tool][0];
    }

    private function formResponse(string $tool, array $fields): array
    {
        $response = ['type' => $tool, 'tool' => $tool, 'fields' => $fields];
        if ($this->actions->has($tool)) {
            $response['type'] = 'registry_form';
            $response['schema'] = $this->actions->schema($tool);
        }
        return $response;
    }

    private function storeDraft(string $id, string $tool, array $fields): void
    {
        DB::table('agent_conversations_tb')->where('id', $id)->update([
            'customer_draft' => Crypt::encryptString(json_encode(compact('tool', 'fields'), JSON_THROW_ON_ERROR)),
        ]);
    }

    private function openAction(string $id): ?object
    {
        return DB::table('agent_actions_tb')->where('conversation_id', $id)
            ->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('expires_at')->first();
    }

    private function preview(object $action): array
    {
        return [
            'type' => 'action_confirmation',
            'action_id' => $action->id,
            'tool' => $action->tool,
            'schema' => $this->actions->has($action->tool) ? $this->actions->schema($action->tool) : null,
            'expires_at' => $action->expires_at,
            'fields' => $action->tool === 'booking_form' ? $this->unpack($action->payload)['display'] : $this->unpack($action->payload)
        ];
    }

    private function endDraft(int $actor, string $id): ?string
    {
        return DB::transaction(function () use ($actor, $id) {
            $conversation = DB::table('agent_conversations_tb')->where('id', $id);
            $draft = $this->unpack((clone $conversation)->lockForUpdate()->value('customer_draft'));
            $action = $this->openAction($id);
            if ($action && DB::table('agent_actions_tb')->where('id', $action->id)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'payload' => null, 'resolved_at' => now()])
            ) {
                $this->audit($actor, $id, $action->id, 'cancelled', tool: $action->tool);
            }
            if ($draft || $action) {
                $conversation->update(['customer_draft' => null]);
            }
            return $draft || $action ? $this->formTitle($action->tool ?? $draft['tool'] ?? 'customer_form') : null;
        }, 3);
    }

    public function prepare(Request $request, string $id, CustomerController $customers, VehicleBrandController $brands)
    {
        $conversation = $this->conversation($request, $id);
        $draft = $this->unpack($conversation->customer_draft);
        $tool = $request->validate(['tool' => ['nullable', 'string', 'max:40']])['tool'] ?? 'customer_form';
        abort_unless($this->tools->allows($request->user(), $tool), 403);
        abort_unless(isset(self::FORMS[$tool]) || $this->actions->has($tool), 422, 'Open a supported form first.');
        abort_if(($draft['tool'] ?? $tool) !== $tool || ($tool !== 'customer_form' && ! $draft), 409, 'Open a new form for this operation.');
        $fields = $request->only(self::FORMS[$tool][1] ?? []);
        try {
            $fields = match ($tool) {
                'brand_form' => $brands->brandValidator($this->tools->input($request, $fields))->validate(),
                'booking_form' => $this->bookingPreview($request, $fields),
                'customer_form' => $customers->customerValidator($this->tools->input($request, $fields + ['status' => 'Active']))->validate(),
                default => $this->actions->validate($tool, $request),
            };
        } catch (ValidationException $problem) {
            throw $this->friendlyValidation($problem);
        }

        return DB::transaction(function () use ($conversation, $id, $tool, $fields) {
            $stored = DB::table('agent_conversations_tb')->where('id', $id)->lockForUpdate()->value('customer_draft');
            abort_if($stored !== $conversation->customer_draft, 409, 'The current form has changed.');
            $pending = $this->openAction($id);
            if ($pending && $pending->tool === $tool && $this->unpack($pending->payload) === $fields) {
                return $this->reply($this->preview($pending), 201);
            }
            abort_if($pending, 409, 'Cancel the existing preview before preparing another action.');
            $action = [
                'id' => (string) Str::uuid(),
                'conversation_id' => $id,
                'status' => 'pending',
                'tool' => $tool,
                'payload' => Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR)),
                'expires_at' => min(now()->addMinutes(10)->toDateTimeString(), $conversation->expires_at)
            ];
            DB::table('agent_actions_tb')->insert($action);
            return $this->reply($this->preview((object) $action), 201);
        }, 3);
    }

    private function friendlyValidation(ValidationException $problem): ValidationException
    {
        $messages = $problem->errors();
        foreach (AgentBusinessTools::FIELD_HELP as $key => $help) {
            if (isset($messages[$key]) && preg_match('/ field | format | selected .+ invalid| must be (?:an integer|a number)/i', implode(' ', $messages[$key]))) {
                $messages[$key] = [$help];
            }
        }
        return ValidationException::withMessages($messages);
    }

    private function bookingPreview(Request $request, array $fields): array
    {
        $branch = app(\App\Services\InstallationBranch::class)->current();
        $fields += ['pickup_branch_id' => $branch->ID, 'return_branch_id' => $branch->ID, 'status' => 'Draft'];
        $quote = app(BookingController::class)->agentDraftPreview($this->tools->input($request, $fields), app(\App\Services\BookingService::class));
        return [
            'input' => $fields,
            'quote' => Arr::except($quote, ['quoted_at']),
            'display' => [
                'customer' => DB::table('customer_tb')->where('ID', $fields['customer_id'])->value('full_name'),
                'vehicle' => DB::table('vehicle_tb')->where('ID', $fields['vehicle_id'])->value('vehicle_number'),
                'package' => $quote['package_name'],
                'pickup_at' => $fields['pickup_at'],
                'expected_return_at' => $fields['expected_return_at'],
                'total' => $quote['total'],
                'deposit' => $quote['security_deposit'],
                'status' => 'Draft',
            ],
        ];
    }

    private function audit(int $user, string $conversation, string $action, string $outcome, ?string $reference = null, string $tool = 'customer_form'): void
    {
        app(\App\Services\PermissionService::class)->audit($user, null, match ($tool) {
            'brand_form' => 'agent_brand_creation',
            'booking_form' => 'agent_booking_creation',
            'customer_form' => 'agent_customer_creation',
            default => 'agent_master_creation'
        }, 'AI-assisted record creation', [], [
            'conversation' => $conversation,
            'action' => $action,
            'outcome' => $outcome,
            'customer_reference' => $reference,
            'tool' => $tool,
        ]);
    }

    public function resolve(Request $request, string $id, CustomerController $customers, VehicleBrandController $brands)
    {
        $conversation = $this->conversation($request, $id);
        $input = $request->validate(['action_id' => ['required', 'uuid'], 'decision' => ['required', Rule::in(['confirm', 'cancel', 'edit'])]]);
        return DB::transaction(function () use ($request, $conversation, $input, $customers, $brands) {
            // Serialize this actor's confirmations, then lock the exact action.
            $actor = \App\Models\User::query()->lockForUpdate()->findOrFail($request->user()->ID);
            abort_unless($actor->status && ! $actor->must_change_password, 403);
            $query = DB::table('agent_actions_tb')->where('id', $input['action_id'])->where('conversation_id', $conversation->id);
            $action = (clone $query)->lockForUpdate()->first();
            abort_unless($action, 404);
            abort_unless($this->tools->allows($actor, $action->tool), 403);
            $title = $this->formTitle($action->tool);
            $message = $title . ' created.';
            if ($action->status === 'completed' && $input['decision'] === 'confirm') {
                return $this->reply(['type' => 'action_success', 'message' => $message, 'reference' => $action->reference]);
            }
            abort_unless($action->status === 'pending' && $action->expires_at > now()->toDateTimeString(), 409, 'This action is no longer pending.');
            if ($input['decision'] === 'edit') {
                $payload = $this->unpack($action->payload);
                $fields = $action->tool === 'booking_form' ? Arr::only($payload['input'], self::FORMS[$action->tool][1]) : $payload;
                $query->update(['status' => 'cancelled', 'payload' => null, 'resolved_at' => now()]);
                DB::table('agent_conversations_tb')->where('id', $conversation->id)->update(['customer_draft' => Crypt::encryptString(json_encode(['tool' => $action->tool, 'fields' => $fields], JSON_THROW_ON_ERROR))]);
                $this->audit($actor->ID, $conversation->id, $action->id, 'cancelled', tool: $action->tool);
                return $this->reply($this->formResponse($action->tool, $fields));
            }
            if ($input['decision'] === 'cancel') {
                $query->update(['status' => 'cancelled', 'payload' => null, 'resolved_at' => now()]);
                DB::table('agent_conversations_tb')->where('id', $conversation->id)->update(['customer_draft' => null]);
                $this->audit($actor->ID, $conversation->id, $action->id, 'cancelled', tool: $action->tool);
                $cancelled = $title . ' creation cancelled.';
                $entries = $this->remember($conversation->id, [['role' => 'agent', 'text' => $cancelled, 'action' => ['title' => $title, 'status' => 'Cancelled']]]);
                return $this->reply(['type' => 'action_cancelled', 'message' => $cancelled, 'entries' => $entries]);
            }
            $fields = json_decode(Crypt::decryptString($action->payload), true, flags: JSON_THROW_ON_ERROR);
            if ($action->tool === 'customer_form') {
                abort_if(DB::table('customer_tb')->where('full_name', $fields['full_name'])->where('mobile', $fields['mobile'])->exists(), 409, 'A customer with this name and mobile number already exists.');
            }
            $inputFields = $action->tool === 'booking_form' ? $fields['input'] + ['request_id' => $action->id] : $fields;
            $recordRequest = $this->tools->input($request, $inputFields);
            $recordRequest->setUserResolver(fn() => $actor);
            try {
                $result = match ($action->tool) {
                    'brand_form' => $brands->saveVehicleBrand($recordRequest),
                    'booking_form' => app(BookingController::class)->saveBooking($recordRequest, app(\App\Services\BookingService::class), $fields['quote']),
                    'customer_form' => $customers->saveCustomer($recordRequest),
                    default => $this->actions->save($action->tool, $recordRequest),
                };
            } catch (ValidationException $problem) {
                throw $this->friendlyValidation($problem);
            }
            if (! $result->isSuccessful()) {
                return $result;
            }
            $data = $result->getData(true);
            $recordId = data_get($data, 'data.id') ?? data_get($data, 'data.ID');
            abort_unless($recordId, 502, 'The saved record could not be verified.');
            $reference = match ($action->tool) {
                'brand_form' => data_get($data, 'data.brand_name'),
                'booking_form' => \App\Services\CodeGenerator::reference('booking', $recordId),
                'customer_form' => \App\Services\CodeGenerator::reference('customer', $recordId),
                default => data_get($data, 'data.' . $this->actions->nameKey($action->tool)),
            };
            abort_unless($reference, 502, 'The saved record reference could not be verified.');
            $query->update(['status' => 'completed', 'reference' => $reference, 'payload' => null, 'resolved_at' => now()]);
            DB::table('agent_conversations_tb')->where('id', $conversation->id)->update(['customer_draft' => null]);
            $this->audit($actor->ID, $conversation->id, $action->id, 'completed', $reference, $action->tool);
            $entries = $this->remember($conversation->id, [[
                'role' => 'agent',
                'text' => $message . ' ' . $reference,
                'action' => ['title' => $title, 'status' => 'Created', 'reference' => $reference]
            ]]);
            return $this->reply(['type' => 'action_success', 'message' => $message, 'reference' => $reference, 'entries' => $entries]);
        }, 3);
    }
}
