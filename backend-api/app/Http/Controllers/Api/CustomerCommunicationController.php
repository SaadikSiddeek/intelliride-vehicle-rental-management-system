<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessService;
use App\Services\CustomerCommunicationData;
use App\Services\CustomerCommunications;
use App\Services\CustomerDocumentService;
use App\Services\InstallationBranch;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CustomerCommunicationController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

    public function verify(string $token, CustomerDocumentService $documents)
    {
        $row = $documents->verify($token);
        $data = $documents->snapshot($row);
        $booking = DB::table('booking_tb')->where('ID', $row->booking_id)->first();
        abort_unless($booking, 404);
        return response()->json([
            'reference' => $data['reference'],
            'title' => $data['title'],
            'vehicle' => $data['vehicle']['name'],
            'issue_date' => $data['issue_date'],
            'status' => $booking->status,
            'valid' => $booking->status !== 'Cancelled'
        ], 200, self::HEADERS);
    }

    public function requestAccess(string $token, CustomerDocumentService $documents, CustomerCommunications $communications)
    {
        $row = $documents->verify($token);
        if ($communications->emailEnabled() && $row->recipient) {
            $claimed = DB::table(CustomerCommunications::TABLE)->where('id', $row->id)
                ->where(fn($query) => $query->whereNull('access_requested_at')->orWhere('access_requested_at', '<=', now()->subMinutes(10)))
                ->update(['access_requested_at' => now(), 'access_pending' => true, 'updated_at' => now()]);
            if ($claimed) $communications->queue($row->id, true);
        }
        return response()->json(['message' => 'If email access is available, a secure link will arrive shortly.'], 202, self::HEADERS);
    }

    private function customerAccess(Request $request, string $token, CustomerDocumentService $documents): object
    {
        $row = $documents->verify($token);
        $access = $request->header('X-Document-Access', '');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $access) && $row->access_hash
            && hash_equals($row->access_hash, hash('sha256', $access)) && $row->access_expires_at
            && now()->lessThan($row->access_expires_at), 403, 'Request a new secure customer access link.');
        abort_unless(DB::table('booking_tb')->where('ID', $row->booking_id)->where('customer_id', $row->customer_id)->exists(), 403);
        abort_unless(DB::table('customer_tb')->where('ID', $row->customer_id)->where('status', 'Active')->exists(), 403);
        return $row;
    }

    public function details(Request $request, string $token, CustomerDocumentService $documents)
    {
        $row = $this->customerAccess($request, $token, $documents);
        $data = $documents->snapshot($row);
        $data['vehicle']['image'] = $data['photo_data'] ?? null;
        $vehicleId = DB::table('booking_tb')->where('ID', $row->booking_id)->value('vehicle_id');
        $data['vehicle']['gallery'] = DB::table('vehicle_images_tb')->where('vehicle_id', $vehicleId)->orderBy('ID')->limit(10)->pluck('path')
            ->map(fn($path) => $documents->vehicleImage($path))->filter()->values();
        unset($data['photo'], $data['photo_data'], $data['company']['logo_data'], $data['booking_id'], $data['customer_id']);
        $data['documents'] = DB::table(CustomerCommunications::TABLE)->where('booking_id', $row->booking_id)->where('customer_id', $row->customer_id)
            ->whereNull('revoked_at')->whereIn('kind', CustomerCommunicationData::DOCUMENTS)->orderBy('created_at')->get(['id', 'kind', 'created_at'])
            ->map(fn($item) => ['id' => $item->id, 'title' => CustomerCommunicationData::TITLES[$item->kind], 'created_at' => $item->created_at]);
        $booking = DB::table('booking_tb')->where('ID', $row->booking_id)->first();
        $invoice = DB::table('invoice_tb')->where('booking_id', $row->booking_id)->where('status', 'Issued')->first();
        $advances = DB::table('booking_payment_tb')->where('booking_id', $row->booking_id)->get(['amount', 'paid_on', 'method']);
        $payments = $invoice ? DB::table('invoice_payment_tb')->where('invoice_id', $invoice->ID)->get(['amount', 'paid_on', 'method']) : collect();
        $data['payment_history'] = $advances->concat($payments)->map(fn($payment) => ['amount' => \App\Services\BookingService::money(\App\Services\BookingService::cents($payment->amount)), 'date' => $payment->paid_on, 'method' => $payment->method])->values();
        $total = \App\Services\BookingService::cents($booking->total);
        $paid = $advances->sum(fn($payment) => \App\Services\BookingService::cents($payment->amount));
        $data['current_balance'] = $invoice ? app(\App\Services\FinanceService::class)->summary($invoice)['balance'] : \App\Services\BookingService::money(max(0, $total - $paid));
        $data['current_status'] = $booking->status;
        $data['identity_documents'] = DB::table('customer_document_tb')->where('customer_id', $row->customer_id)->get(['ID as id', 'kind']);
        return response()->json($data, 200, self::HEADERS);
    }

    public function customerPdf(Request $request, string $token, string $id, CustomerDocumentService $documents)
    {
        $access = $this->customerAccess($request, $token, $documents);
        $row = DB::table(CustomerCommunications::TABLE)->where('id', $id)->where('booking_id', $access->booking_id)
            ->where('customer_id', $access->customer_id)->whereNull('revoked_at')->first();
        abort_unless($row, 404);
        return $this->download($row, $documents);
    }

    public function identityDocument(Request $request, string $token, int $document, CustomerDocumentService $documents)
    {
        $access = $this->customerAccess($request, $token, $documents);
        $row = DB::table('customer_document_tb')->where('ID', $document)->where('customer_id', $access->customer_id)->first();
        $disk = Storage::disk('customer_documents');
        abort_unless($row && $disk->exists($row->path), 404);
        return $disk->download($row->path, $row->kind . '.' . pathinfo($row->path, PATHINFO_EXTENSION), self::HEADERS);
    }

    private function adminRows(Request $request)
    {
        $user = $request->user();
        $permissions = app(PermissionService::class);
        abort_unless(app(AccessService::class)->administration($user) && (!$permissions->enabled() ||
            ($permissions->can($user, 'bookings.view') && $permissions->can($user, 'invoices.view') && $permissions->can($user, 'customers.view'))), 403);
        $branches = app(InstallationBranch::class)->readableIds($user->branch_id);
        return DB::table(CustomerCommunications::TABLE . ' as communication')
            ->join('booking_tb as booking', 'booking.ID', '=', 'communication.booking_id')
            ->whereIn('booking.pickup_branch_id', $branches);
    }

    public function adminIndex(Request $request)
    {
        $rows = $this->adminRows($request)->orderByDesc('communication.created_at')->limit(100)->get([
            'communication.id',
            'communication.kind',
            'communication.status',
            'communication.attempts',
            'communication.created_at',
            'communication.accepted_at',
            'communication.failed_at',
            'communication.failure_code',
            'communication.revoked_at',
            'communication.verification_expires_at',
            'communication.booking_id',
        ]);
        return response()->json($rows->map(fn($row) => (array)$row + ['booking_reference' => \App\Services\CodeGenerator::reference('booking', $row->booking_id)]), 200, self::HEADERS);
    }

    public function adminGenerate(Request $request, CustomerCommunications $communications)
    {
        $this->adminRows($request);
        $fields = $request->validate(['reference' => ['required', 'regex:/^BKG-[0-9]{1,12}$/i']]);
        $id = (int)substr($fields['reference'], 4);
        $branches = app(InstallationBranch::class)->readableIds($request->user()->branch_id);
        $booking = DB::table('booking_tb')->where('ID', $id)->whereIn('pickup_branch_id', $branches)->first();
        abort_unless($booking, 404);
        $rental = DB::table('rental_tb')->where('booking_id', $id)->first();
        $invoice = DB::table('invoice_tb')->where('booking_id', $id)->where('status', 'Issued')->first();
        $events = [];
        if ($booking->status === 'Confirmed') $events[] = ['booking_confirmed', $id];
        if ($rental?->status === 'Active') $events[] = ['rental_activated', $rental->ID];
        if ($invoice) {
            $events[] = ['rental_completed', $invoice->ID];
            $events[] = ['invoice_paid', $invoice->ID];
            foreach (DB::table('invoice_payment_tb')->where('invoice_id', $invoice->ID)->pluck('ID') as $payment) $events[] = ['payment_received', $payment];
            foreach (DB::table('rental_deposit_tb')->where('invoice_id', $invoice->ID)->where('entry_type', 'Refunded')->pluck('ID') as $refund) $events[] = ['refund_recorded', $refund];
        }
        foreach (DB::table('booking_payment_tb')->where('booking_id', $id)->pluck('ID') as $advance) $events[] = ['advance_received', $advance];
        $count = 0;
        foreach ($events as [$kind, $record]) if ($communications->record($kind, (int)$record, 'once', false)) $count++;
        app(PermissionService::class)->audit($request->user()->ID, null, 'customer_documents_generated', 'Generate documents from current authorized records', [], ['booking_id' => $id]);
        return response()->json(['documents' => $count, 'message' => 'Available documents recorded without sending email.']);
    }

    public function adminVerification(Request $request, string $id, CustomerDocumentService $documents)
    {
        $row = $this->adminRows($request)->where('communication.id', $id)->first(['communication.*']);
        abort_unless($row && !$row->revoked_at && now()->lessThan($row->verification_expires_at), 404);
        return response()->json(['url' => $documents->verificationUrl($row)], 200, self::HEADERS);
    }

    public function adminAccess(Request $request, string $id, CustomerCommunications $communications)
    {
        $row = $this->adminRows($request)->where('communication.id', $id)->first(['communication.*']);
        abort_unless($row && !$row->revoked_at && now()->lessThan($row->verification_expires_at) && $row->recipient, 404);
        abort_unless($communications->emailEnabled(), 409, 'Email delivery is disabled.');
        $claimed = DB::table(CustomerCommunications::TABLE)->where('id', $id)->where(fn($query) => $query->whereNull('access_requested_at')
            ->orWhere('access_requested_at', '<=', now()->subMinutes(10)))->update(['access_pending' => true, 'access_requested_at' => now(), 'updated_at' => now()]);
        abort_unless($claimed, 429, 'An access link was recently requested.');
        $communications->queue($id, true);
        app(PermissionService::class)->audit($request->user()->ID, null, 'customer_access_requested', 'Authorized customer access link requested', [], ['communication_id' => $id]);
        return response()->noContent();
    }

    public function adminPdf(Request $request, string $id, CustomerDocumentService $documents)
    {
        $row = $this->adminRows($request)->where('communication.id', $id)->first(['communication.*']);
        abort_unless($row, 404);
        return $this->download($row, $documents);
    }

    private function download(object $row, CustomerDocumentService $documents)
    {
        $data = $documents->snapshot($row);
        $path = $documents->ensurePdf($row);
        return Storage::disk(config('communications.disk'))->download($path, 'IntelliRide-' . $row->kind . '-' . $data['reference'] . '.pdf', self::HEADERS);
    }

    public function revoke(Request $request, string $id)
    {
        $row = $this->adminRows($request)->where('communication.id', $id)->first(['communication.*']);
        abort_unless($row, 404);
        DB::table(CustomerCommunications::TABLE)->where('id', $id)->update(['revoked_at' => now(), 'access_hash' => null, 'updated_at' => now()]);
        app(PermissionService::class)->audit($request->user()->ID, null, 'customer_verification_revoked', 'Revoked customer document access', [], ['communication_id' => $id]);
        return response()->noContent();
    }

    public function retry(Request $request, string $id, CustomerCommunications $communications)
    {
        $row = $this->adminRows($request)->where('communication.id', $id)->first(['communication.*']);
        abort_unless($row && !$row->revoked_at, 404);
        abort_unless($row->status === 'failed' && $row->failure_code === 'preparation_failed' && $row->attempts < 3, 409, 'Only confirmed pre-delivery preparation failures can be safely retried.');
        abort_unless($communications->emailEnabled(), 409, 'Email delivery is disabled.');
        $communications->queue($id);
        app(PermissionService::class)->audit($request->user()->ID, null, 'customer_communication_retry', 'Retry pre-delivery failure', [], ['communication_id' => $id]);
        return response()->noContent();
    }
}
