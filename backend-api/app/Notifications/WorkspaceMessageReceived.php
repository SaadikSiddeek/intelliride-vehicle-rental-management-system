<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class WorkspaceMessageReceived extends Notification
{
    public function __construct(private int $conversation, private int $cursor, private string $sender) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['conversation_id' => $this->conversation, 'cursor' => $this->cursor, 'sender' => $this->sender];
    }
}
