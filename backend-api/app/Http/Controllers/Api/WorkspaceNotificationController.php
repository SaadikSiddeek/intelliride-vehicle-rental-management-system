<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Notifications\WorkspaceMessageReceived;
use Illuminate\Http\Request;

class WorkspaceNotificationController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        $user = $request->user();
        $items = $user->notifications()->where('type', WorkspaceMessageReceived::class)->simplePaginate(20);

        return response()->json([
            'data' => $items->getCollection()->map(fn($item) => [
                'id' => $item->id,
                'conversation_id' => $item->data['conversation_id'],
                'title' => 'New message',
                'description' => 'From ' . $item->data['sender'],
                'at' => $item->created_at->toISOString(),
                'read' => $item->read_at !== null,
            ]),
            'more' => $items->hasMorePages(),
            'unread' => $user->unreadNotifications()->where('type', WorkspaceMessageReceived::class)->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request)
    {
        $data = $request->validate(['id' => ['nullable', 'uuid', 'required_without:all'], 'all' => ['sometimes', 'accepted', 'prohibits:id']]);
        $query = $request->user()->notifications()->where('type', WorkspaceMessageReceived::class);
        if (isset($data['id'])) {
            $query->whereKey($data['id'])->firstOrFail()->markAsRead();
        } else {
            $query->whereNull('read_at')->update(['read_at' => now()]);
        }

        return response()->json(['status' => true]);
    }
}
