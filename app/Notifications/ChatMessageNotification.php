<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ChatMessageNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Message $message) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $message = $this->message->loadMissing('sender:id,name');
        $preview = trim(preg_replace('/\\s+/u', ' ', strip_tags($message->body)) ?? '');

        return [
            'type' => 'chat_message',
            'conversation_id' => (int) $message->conversation_id,
            'message_id' => (int) $message->id,
            'sender_name' => $message->sender?->name ?? 'A participant',
            'preview' => mb_substr($preview, 0, 180),
        ];
    }
}
