<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\LabelApplication;
use App\Notifications\ChatMessageNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    /**
     * List conversations belonging to the authenticated artist or label.
     */
   
public function index(Request $request)
{
    $user = $request->user();

    abort_unless(
        in_array($user->role, ['artist', 'label'], true),
        403,
        'Messaging is available only to artists and labels.'
    );

    $conversations = Conversation::query()
      ->whereHas('application', function ($query) use ($user) {
    $query->where('status', 'accepted')
        ->where('source', 'label_invitation')

        // Both participants must have active accounts.
        ->whereHas('artistProfile.user', function ($q) {
            $q->where('account_status', 'active');
        })
        ->whereHas('labelProfile.user', function ($q) {
            $q->where('account_status', 'active');
        })

        // The authenticated user must be one of the participants.
        ->where(function ($query) use ($user) {
            $query->whereHas(
                'artistProfile',
                fn ($q) => $q->where('user_id', $user->id)
            )->orWhereHas(
                'labelProfile',
                fn ($q) => $q->where('user_id', $user->id)
            );
        });
})
        ->with([
            'application.artistProfile:id,stage_name,profile_photo',
            'application.labelProfile:id,label_name,logo',
        ])
        ->latest()
        ->paginate(15);

    return response()->json($conversations);
}


    /**
     * Create or retrieve the conversation for an accepted invitation.
     */
    public function start(Request $request, LabelApplication $invitation)
    {
        $user = $request->user();

        abort_unless(
            $invitation->source === 'label_invitation'
            && $invitation->status === 'accepted',
            403,
            'Chat is available only for accepted label invitations.'
        );

        $artistUserId = $invitation->artistProfile?->user_id;
        $labelUserId = $invitation->labelProfile?->user_id;

        abort_unless(
            ($user->role === 'artist' && $user->id === $artistUserId)
            || ($user->role === 'label' && $user->id === $labelUserId),
            403,
            'You are not a participant in this invitation.'
        );

        $artistUser = $invitation->artistProfile?->user;
        $labelUser = $invitation->labelProfile?->user;

       abort_unless(
       $artistUser?->account_status === 'active' &&
       $labelUser?->account_status === 'active',
        403,
       'Chat is unavailable because one of the accounts is inactive.'
    );

        $conversation = DB::transaction(function () use ($invitation) {
            return Conversation::firstOrCreate([
                'label_application_id' => $invitation->id,
            ]);
        });

        return response()->json([
            'message' => 'Conversation is ready.',
            'conversation' => $conversation->load([
                'application.artistProfile:id,stage_name,profile_photo',
                'application.labelProfile:id,label_name,logo',
            ]),
        ]);
    }

    /**
     * Retrieve messages for an authorized conversation.
     */
    public function messages(Request $request, Conversation $conversation)
    {
        $this->authorizeConversation($request, $conversation);

        $messages = $conversation->messages()
            ->reorder('created_at', 'desc')
            ->orderByDesc('id')
            ->with('sender:id,name')
            ->paginate(50);

        return response()->json($messages);
    }

    /**
     * Send a message in an authorized conversation.
     */
    public function send(Request $request, Conversation $conversation)
    {
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000', 'regex:/\\S/'],
        ]);

        $sender = $request->user();
        $application = $conversation->application()->with([
            'artistProfile:id,user_id',
            'artistProfile.user:id,name',
            'labelProfile:id,user_id',
            'labelProfile.user:id,name',
        ])->firstOrFail();
        $recipient = $sender->role === 'artist'
            ? $application->labelProfile?->user
            : $application->artistProfile?->user;

        abort_unless($recipient && $recipient->id !== $sender->id, 403);

        abort_unless(
    $recipient &&
    $recipient->id !== $sender->id &&
    $recipient->account_status === 'active',
    403,
    'The recipient is unavailable.'
);

       $message = DB::transaction(function () use (
    $conversation,
    $sender,
    $validated
) {
    return $conversation->messages()->create([
        'sender_id' => $sender->id,
        'body' => trim($validated['body']),
    ]);
});

$recipient->notify(new ChatMessageNotification($message));

        return response()->json([
            'message' => 'Message sent successfully.',
            'data' => $message->load('sender:id,name'),
        ], 201);
    }

    /**
     * Mark messages and notifications in one authorized conversation as read.
     */
    public function markConversationRead(Request $request, Conversation $conversation)
    {
        $this->authorizeConversation($request, $conversation);

        $user = $request->user();
        $readAt = now();

        $conversation->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $user->id)
            ->update(['read_at' => $readAt]);

        $user->unreadNotifications()
            ->where('data->conversation_id', (int) $conversation->id)
            ->update(['read_at' => $readAt, 'updated_at' => $readAt]);

        return response()->noContent();
    }

    /**
     * Confirm that the user belongs to the accepted invitation.
     */
    
private function authorizeConversation(
    Request $request,
    Conversation $conversation
): void {
    $user = $request->user();

    $application = $conversation->application;

    abort_unless(
        $application
            && $application->source === 'label_invitation'
            && $application->status === 'accepted',
        403,
        'This conversation is not available.'
    );

    $isArtist = $application->artistProfile()
        ->where('user_id', $user->id)
        ->exists();

    $isLabel = $application->labelProfile()
        ->where('user_id', $user->id)
        ->exists();

    abort_unless(
        ($user->role === 'artist' && $isArtist)
        || ($user->role === 'label' && $isLabel),
        403,
        'You are not authorized to access this conversation.'
    );

    $artistUser = $application->artistProfile?->user;
    $labelUser = $application->labelProfile?->user;

    abort_unless(
        $artistUser?->account_status === 'active'
        && $labelUser?->account_status === 'active',
        403,
        'This conversation is unavailable because one of the accounts is inactive.'
    );
}

}
