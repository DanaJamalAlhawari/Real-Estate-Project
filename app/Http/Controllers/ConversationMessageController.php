<?php

namespace App\Http\Controllers;

use App\Events\InboxMessageReceived;
use App\Events\MessageReactionChanged;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\RealEstateUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ConversationMessageController extends Controller
{
    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user instanceof RealEstateUser && $conversation->hasParticipant($user),
            403
        );

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'reply_to_id' => [
                'nullable',
                'integer',
                Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation->getKey()),
            ],
        ]);
        $message = DB::transaction(function () use ($conversation, $user, $data) {
            $message = $conversation->messages()->make([
                'body' => $data['body'],
            ]);

            $message->sender()->associate($user);
            $message->reply_to_id = $data['reply_to_id'] ?? null;
            $message->save();

            $conversation->last_message_at = $message->created_at;
            $conversation->save();

            DB::table('hidden_conversations')->where('conversation_id', $conversation->id)->delete();

            return $message;
        });

        rescue(fn () => MessageSent::dispatch($message));
        $recipientId = (int) $user->getKey() === (int) $conversation->tenant_id
            ? (int) $conversation->agent_id
            : (int) $conversation->tenant_id;

        rescue(fn () => InboxMessageReceived::dispatch($message, $recipientId));

        return response()->json($message->chatPayload(), 201);
    }

    public function markRead(Request $request, Conversation $conversation): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof RealEstateUser && $conversation->hasParticipant($user),
            403
        );

        $data = $request->validate([
            'message_id' => ['required', 'integer', 'min:1'],
        ]);

        $conversation->messages()
            ->whereKey($data['message_id'])
            ->where('sender_id', '!=', $user->getKey())
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return response()->noContent();
    }

    public function toggleReaction(
        Request $request,
        Conversation $conversation,
        int $messageId
    ): JsonResponse {
        $user = $request->user();

        abort_unless(
            $user instanceof RealEstateUser && $conversation->hasParticipant($user),
            403
        );

        $data = $request->validate([
            'emoji' => ['required', 'string', 'in:👍,❤️,😂,😮,😢,🙏'],
        ]);

        $userId = (int) $user->getKey();

        $emoji = DB::transaction(
            function () use ($conversation, $messageId, $userId, $data) {
                $message = $conversation->messages()
                    ->lockForUpdate()
                    ->findOrFail($messageId);

                $reaction = $message->reactions()
                    ->where('user_id', $userId)
                    ->first();

                if ($reaction?->emoji === $data['emoji']) {
                    $reaction->delete();

                    return null;
                }

                $message->reactions()->updateOrCreate(
                    ['user_id' => $userId],
                    ['emoji' => $data['emoji']]
                );

                return $data['emoji'];
            }

        );
        rescue(fn () => MessageReactionChanged::dispatch(
            (int) $conversation->getKey(),
            $messageId,
            $userId,
            $emoji,
        ));

        return response()->json([
            'message_id' => $messageId,
            'user_id' => $userId,
            'emoji' => $emoji,
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user instanceof RealEstateUser, 403);

        $view = match ($user->role) {
            'tenant' => 'seeker.chat',
            'agent' => 'owner.chat',
            'admin' => 'admin.chat',
            default => abort(403),
        };

        $conversations = $user->inboxConversations()
            ->with(['agent.agentProfile', 'tenant.agentProfile', 'tenant.tenantProfile'])
            ->withCount([
                'messages as unread_count' => fn ($messages) => $messages
                    ->where('sender_id', '!=', $user->getKey())
                    ->where('is_read', false),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(config('app.pagination_per_page'), ['*'], 'inbox_page')->withQueryString();

        return view($view, [
            'conversations' => $conversations,
            'contacts' => $user->role === 'admin'
                ? RealEstateUser::whereIn('role', ['tenant', 'agent'])->orderBy('email')->get(['id', 'email', 'role'])
                : collect(),
            'homes' => [],
        ]);
    }

    public function hide(Request $request, Conversation $conversation)
    {
        $user = $request->user();
        abort_unless($user instanceof RealEstateUser && $conversation->hasParticipant($user), 403);

        DB::table('hidden_conversations')->updateOrInsert([
            'conversation_id' => $conversation->id,
            'user_id' => $user->id,
        ]);

        return redirect()->route(match ($user->role) {
            'tenant' => 'seeker.chat', 'agent' => 'owner.chat', 'admin' => 'admin.chat',
        });
    }

    public function startSupport(Request $request)
    {
        $admin = $request->user();
        abort_unless($admin instanceof RealEstateUser && $admin->role === 'admin', 403);
        $data = $request->validate(['contact_id' => 'required|integer']);
        $contact = RealEstateUser::whereIn('role', ['tenant', 'agent'])->findOrFail($data['contact_id']);

        $conversation = DB::transaction(function () use ($admin, $contact) {
            RealEstateUser::whereKey($admin->id)->lockForUpdate()->firstOrFail();

            return Conversation::unguarded(fn () => Conversation::firstOrCreate([
                'property_id' => null,
                'agent_id' => $admin->id,
                'tenant_id' => $contact->id,
            ]));
        });

        return redirect()->route('conversations.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $user = $request->user();

        abort_unless(
            $user instanceof RealEstateUser && $conversation->hasParticipant($user),
            403
        );

        DB::table('hidden_conversations')->where('conversation_id', $conversation->id)->where('user_id', $user->id)->delete();

        $isTenant = (int) $user->getKey() === (int) $conversation->tenant_id;
        $view = match ($user->role) {
            'tenant' => 'seeker.chat',
            'agent' => 'owner.chat',
            'admin' => 'admin.chat',
            default => abort(403),
        };

        $messages = $conversation->messages()
            ->with(['replyTo', 'reactions'])
            ->latest('id')
            ->paginate(config('app.pagination_per_page'), ['*'], 'messages_page')->withQueryString();
        $messages->setCollection($messages->getCollection()->reverse()->values());

        $lastLoadedMessage = $messages->getCollection()->last();

        if ($messages->onFirstPage() && $lastLoadedMessage !== null) {
            $conversation->messages()
                ->where('id', '<=', $lastLoadedMessage->id)
                ->where('sender_id', '!=', $user->getKey())
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                ]);
        }

        $conversations = $user->inboxConversations()
            ->with(['agent.agentProfile', 'tenant.agentProfile', 'tenant.tenantProfile'])
            ->withCount([
                'messages as unread_count' => fn ($messages) => $messages
                    ->where('sender_id', '!=', $user->getKey())
                    ->where('is_read', false),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(config('app.pagination_per_page'), ['*'], 'inbox_page')->withQueryString();

        $chatProperty = $conversation->property_id === null
            ? null
            : Property::query()
                ->where('verification_status', 'verified')
                ->whereIn('status', ['available', 'partially_rented'])
                ->find($conversation->property_id, ['id', 'title', 'title_ar', 'title_en', 'price']);
        $partner = $isTenant ? $conversation->agent : $conversation->tenant;

        return view($view, [
            'tenantName' => $partner?->display_name ?? '',
            'ownerName' => $partner?->display_name ?? '',
            'partnerRole' => $partner?->role,
            'conversation' => $conversation,
            'chatProperty' => $chatProperty,
            'messages' => $messages,
            'conversations' => $conversations,
            'contacts' => $user->role === 'admin'
                ? RealEstateUser::whereIn('role', ['tenant', 'agent'])->orderBy('email')->get(['id', 'email', 'role'])
                : collect(),
            'currentUserId' => (int) $user->getKey(),
            'homes' => [],
        ]);
    }
}
