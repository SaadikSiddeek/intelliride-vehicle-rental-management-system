<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\WorkspaceMessageReceived;
use App\Services\ConversationAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MessagingController extends Controller
{
    public function __construct(private ConversationAccess $access) {}

    private function label(object $user): array
    {
        return ['id' => $user->ID, 'name' => $user->username, 'role' => match ($user->user_type) {
            'super_admin' => 'Super Admin',
            'admin' => 'Administrator',
            'user' => 'User',
            default => $user->role_name ?: 'User',
        }];
    }

    private function response(array $body)
    {
        return response()->json($body)->header('Cache-Control', 'private, no-store');
    }

    public function contacts(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $this->access->contacts($request->user())
            ->leftJoin('roles_tb as roles', 'roles.ID', '=', 'users_tb.role_id')
            ->when($filters['q'] ?? null, fn($q, $term) => $q->where('username', 'like', '%' . $term . '%'))
            ->orderBy('username')->orderBy('users_tb.ID');
        $people = $query->simplePaginate(30, ['users_tb.ID', 'users_tb.username', 'users_tb.user_type', 'roles.role_name']);

        return $this->response(['data' => $people->getCollection()->map(fn($user) => $this->label($user)), 'more' => $people->hasMorePages()]);
    }

    private function conversations(User $user): Builder
    {
        return DB::table('conversation_tb')->where(fn($q) =>
        $q->where('first_user_id', $user->ID)->orWhere('second_user_id', $user->ID));
    }

    private function readColumn(object $conversation, User $user): string
    {
        return (int) $conversation->first_user_id === (int) $user->ID ? 'first_read_cursor' : 'second_read_cursor';
    }

    private function peerId(object $conversation, User $user): int
    {
        return (int) ($this->readColumn($conversation, $user) === 'first_read_cursor' ? $conversation->second_user_id : $conversation->first_user_id);
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $id = $request->user()->ID;
        $read = '(CASE WHEN conversation_tb.first_user_id = ? THEN conversation_tb.first_read_cursor ELSE conversation_tb.second_read_cursor END)';
        $rows = $this->conversations($request->user())
            ->join('users_tb as peer', fn($join) => $join
                ->whereRaw('peer.ID = CASE WHEN conversation_tb.first_user_id = ? THEN conversation_tb.second_user_id ELSE conversation_tb.first_user_id END', [$id]))
            ->leftJoin('roles_tb as roles', 'roles.ID', '=', 'peer.role_id')
            ->leftJoin('message_tb as last_message', 'last_message.ID', '=', 'conversation_tb.last_cursor')
            ->when($filters['q'] ?? null, fn($q, $term) => $q->where('peer.username', 'like', '%' . $term . '%'))
            ->orderByDesc('conversation_tb.last_cursor')->orderByDesc('conversation_tb.ID')
            ->select(['conversation_tb.ID as conversation_id', 'peer.ID', 'peer.username', 'peer.user_type', 'roles.role_name', 'last_message.body', 'last_message.created_at as message_at'])
            ->selectRaw("(SELECT COUNT(*) FROM message_tb WHERE message_tb.conversation_id = conversation_tb.ID AND message_tb.sender_id <> ? AND message_tb.ID > $read) as unread", [$id, $id])
            ->simplePaginate(30);

        return $this->response(['data' => $rows->getCollection()->map(fn($row) => [
            'id' => $row->conversation_id,
            'participant' => $this->label($row),
            'preview' => $row->body === null ? null : mb_strimwidth($row->body, 0, 150, '…'),
            'at' => $this->timestamp($row->message_at),
            'unread' => (int) $row->unread,
        ]), 'more' => $rows->hasMorePages()]);
    }

    public function start(Request $request)
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1']]);
        $actor = $request->user();
        $peer = $this->access->contacts($actor)->whereKey($data['user_id'])->firstOrFail();
        [$first, $second] = (int) $actor->ID < (int) $peer->ID ? [$actor->ID, $peer->ID] : [$peer->ID, $actor->ID];
        DB::table('conversation_tb')->upsert(
            [['first_user_id' => $first, 'second_user_id' => $second, 'created_by' => $actor->ID, 'created_at' => now(), 'updated_at' => now()]],
            ['first_user_id', 'second_user_id'],
            ['first_user_id'],
        );
        $conversation = DB::table('conversation_tb')->where('first_user_id', $first)->where('second_user_id', $second)->first();

        return $this->response(['data' => ['id' => $conversation->ID]]);
    }

    private function conversation(Request $request, int $id, bool $lock = false): object
    {
        $query = $this->conversations($request->user())->where('ID', $id);
        $conversation = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($conversation, 404, 'Conversation not found.');

        return $conversation;
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toISOString();
    }

    private function message(object $row, User $actor): array
    {
        return [
            'cursor' => (int) $row->ID,
            'mine' => (int) $row->sender_id === (int) $actor->ID,
            'body' => $row->body,
            'created_at' => $this->timestamp($row->created_at)
        ];
    }

    public function history(Request $request, int $id)
    {
        $filters = $request->validate([
            'after' => ['nullable', 'integer', 'min:0', 'prohibits:before'],
            'before' => ['nullable', 'integer', 'min:1', 'prohibits:after'],
        ]);
        $actor = $request->user();
        $conversation = $this->conversation($request, $id);
        $forward = isset($filters['after']);
        $query = DB::table('message_tb')->where('conversation_id', $id)
            ->when($forward, fn($q) => $q->where('ID', '>', $filters['after']))
            ->when(isset($filters['before']), fn($q) => $q->where('ID', '<', $filters['before']));
        $rows = $query->orderBy('ID', $forward ? 'asc' : 'desc')->limit(41)->get();
        $page = $rows->take(40);
        $peerId = $this->peerId($conversation, $actor);
        $peer = User::query()->leftJoin('roles_tb as roles', 'roles.ID', '=', 'users_tb.role_id')
            ->whereKey($peerId)->firstOrFail(['users_tb.ID', 'users_tb.username', 'users_tb.user_type', 'roles.role_name']);

        return $this->response([
            'data' => ($forward ? $page : $page->reverse())->values()->map(fn($row) => $this->message($row, $actor)),
            'more' => $rows->count() > 40,
            'participant' => $this->label($peer),
            'can_send' => $this->access->contacts($actor)->whereKey($peerId)->exists(),
            'read_cursor' => (int) $conversation->{$this->readColumn($conversation, $actor)}
        ]);
    }

    public function send(Request $request, int $id)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'request_key' => ['required', 'uuid'], 'sender_id' => ['prohibited']]);
        $actor = $request->user();
        return DB::transaction(function () use ($request, $id, $data, $actor) {
            $conversation = $this->conversation($request, $id, true);
            $peer = $this->access->contacts($actor)->whereKey($this->peerId($conversation, $actor))->first();
            abort_unless($peer, 403, 'This participant is no longer available to message.');
            $existing = DB::table('message_tb')->where('conversation_id', $id)->where('sender_id', $actor->ID)->where('request_key', $data['request_key'])->first();
            if ($existing) {
                return $this->response(['data' => $this->message($existing, $actor)]);
            }
            $created = now();
            $row = ['conversation_id' => $id, 'sender_id' => $actor->ID, 'request_key' => $data['request_key'], 'body' => $data['body'], 'created_at' => $created->format('Y-m-d H:i:s')];
            $cursor = DB::table('message_tb')->insertGetId($row, 'ID');
            DB::table('conversation_tb')->where('ID', $id)->update(['last_cursor' => $cursor, 'updated_at' => $created]);
            $peer->notifyNow(new WorkspaceMessageReceived($id, $cursor, $actor->username));

            return $this->response(['data' => $this->message((object) ['ID' => $cursor, ...$row], $actor)]);
        }, 3);
    }

    public function read(Request $request, int $id)
    {
        $data = $request->validate(['cursor' => ['required', 'integer', 'min:1']]);
        return DB::transaction(function () use ($request, $id, $data) {
            $actor = $request->user();
            $conversation = $this->conversation($request, $id, true);
            abort_unless(DB::table('message_tb')->where('conversation_id', $id)->where('ID', $data['cursor'])->exists(), 422, 'Choose a visible message.');
            $column = $this->readColumn($conversation, $actor);
            $cursor = max((int) $data['cursor'], (int) $conversation->{$column});
            DB::table('conversation_tb')->where('ID', $id)->update([$column => $cursor]);
            $actor->unreadNotifications()->where('type', WorkspaceMessageReceived::class)
                ->where('data->conversation_id', $id)->where('data->cursor', '<=', $cursor)->update(['read_at' => now()]);

            return $this->response(['data' => ['read_cursor' => $cursor]]);
        }, 3);
    }
}
