<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Services\ChatBus;
use App\Services\ChatService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Чат по отклику. Один список для обеих сторон: кандидат видит свои переписки,
 * работодатель — переписки по вакансиям своих компаний.
 */
class ChatController extends Controller
{
    public function __construct(
        private readonly ChatService $chat,
        private readonly ChatBus $bus,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $conversations = $this->visible($request)
            ->with(['offer', 'company', 'candidate', 'application'])
            ->orderByDesc('last_message_at')
            ->paginate($request->integer('per_page', 30));

        return ConversationResource::collection($conversations);
    }

    /** Непрочитанное для значка в шапке. */
    public function unread(Request $request): JsonResponse
    {
        $column = $this->isEmployerView($request) ? 'employer_unread' : 'candidate_unread';

        return response()->json(['data' => [
            'conversations' => (int) $this->visible($request)->where($column, '>', 0)->count(),
            'messages' => (int) $this->visible($request)->sum($column),
        ]]);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAccess($request, $conversation);

        $this->markRead($request, $conversation);
        $messages = $conversation->messages()->orderBy('created_at')->limit(200)->get();

        return response()->json([
            'data' => $messages->map(fn ($message) => [
                'id' => $message->id,
                'author' => $message->author,
                'body' => $message->body,
                'meta' => (object) ($message->meta ?? []),
                'mine' => $message->sender_user_id === $request->user()->id,
                // Две галочки в интерфейсе: собеседник открыл ветку и прочитал
                'read_at' => $message->read_at,
                'created_at' => $message->created_at,
            ]),
            'meta' => [
                'conversation' => new ConversationResource($conversation->load(['offer', 'company', 'candidate', 'application'])),
                // С этой позиции поток досылает новые события — без неё были бы пропуски
                'seq' => $this->bus->cursor($conversation->id),
            ],
        ]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAccess($request, $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        $message = $this->chat->send($conversation, $request->user(), $data['body']);

        return response()->json(['data' => [
            'id' => $message->id,
            'author' => $message->author,
            'body' => $message->body,
            'mine' => true,
            'created_at' => $message->created_at,
        ]], 201);
    }

    /**
     * Поток новых сообщений (Server-Sent Events). Соединение живёт около минуты,
     * внутри раз в полторы секунды проверяются сообщения с id больше последнего;
     * браузер переподключается сам и передаёт Last-Event-ID.
     */
    public function stream(Request $request, Conversation $conversation): StreamedResponse
    {
        $this->authorizeAccess($request, $conversation);

        $after = (int) ($request->header('Last-Event-ID') ?: $request->query('after', 0));
        $user = $request->user();
        $isCandidate = $conversation->candidate_user_id === $user->id;
        $deadline = microtime(true) + 55;

        $live = $this->bus->available();
        $cursor = (int) $request->query('seq', $live ? $this->bus->cursor($conversation->id) : 0);

        return response()->stream(function () use ($conversation, $after, $user, $isCandidate, $deadline, $live, $cursor) {
            $lastId = $after;
            $lastStatus = null;
            $lastRead = 0;
            $position = $cursor;
            $idle = 0.0;

            while (microtime(true) < $deadline) {
                if ($live) {
                    // Основной путь: события приходят из шины, PostgreSQL не опрашивается
                    [$position, $events] = $this->bus->since($conversation->id, $position);

                    foreach ($events as $event) {
                        $data = $event['data'] ?? [];

                        if (($event['event'] ?? '') === 'message') {
                            // Своё сообщение уже отрисовано локально
                            $data['mine'] = ($data['sender_user_id'] ?? null) === $user->id;
                            $data['read_at'] = $data['read_at'] ?? null;
                            unset($data['sender_user_id']);
                            $lastId = max($lastId, (int) ($data['id'] ?? 0));
                            echo 'id: '.$lastId."\n";
                        }

                        echo 'event: '.($event['event'] ?? 'message')."\n";
                        echo 'data: '.json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
                        $idle = 0.0;
                    }

                    if ($events !== []) {
                        $this->touchRead($conversation, $isCandidate);
                    }
                } else {
                    // Запасной путь без Redis: редкий опрос базы
                    $messages = $conversation->messages()->where('id', '>', $lastId)->orderBy('id')->get();

                    foreach ($messages as $message) {
                        $lastId = $message->id;
                        echo 'id: '.$message->id."\n";
                        echo "event: message\n";
                        echo 'data: '.json_encode([
                            'id' => $message->id,
                            'author' => $message->author,
                            'body' => $message->body,
                            'meta' => (object) ($message->meta ?? []),
                            'mine' => $message->sender_user_id === $user->id,
                            'read_at' => $message->read_at?->toIso8601ZuluString(),
                            'created_at' => $message->created_at?->toIso8601ZuluString(),
                        ], JSON_UNESCAPED_UNICODE)."\n\n";
                    }

                    $status = $conversation->application()->value('status');
                    if ($status !== $lastStatus) {
                        $lastStatus = $status;
                        echo "event: status\n";
                        echo 'data: '.json_encode(['status' => ChatService::publicStatus($status)])."\n\n";
                    }

                    if ($messages->isNotEmpty()) {
                        $this->touchRead($conversation, $isCandidate);
                    }

                    $readUntil = (int) $conversation->messages()
                        ->where('author', $isCandidate ? 'candidate' : 'employer')
                        ->whereNotNull('read_at')
                        ->max('id');

                    if ($readUntil > $lastRead) {
                        $lastRead = $readUntil;
                        echo "event: read\n";
                        echo 'data: '.json_encode(['read_until' => $readUntil])."\n\n";
                    }
                }

                // Комментарий раз в 15 секунд держит соединение живым через прокси
                $idle += $live ? 0.4 : 2.0;
                if ($idle >= 15) {
                    $idle = 0.0;
                    echo ": ping\n\n";
                }

                $this->flush();
                usleep($live ? 400_000 : 2_000_000);
            }

            echo "event: reconnect\ndata: {}\n\n";
            $this->flush();
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store',
            'Connection' => 'keep-alive',
            // Без этого nginx буферизует поток и сообщения приходят пачкой в конце
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Открытая ветка: чужие сообщения прочитаны, отправителю уходит событие read. */
    private function touchRead(Conversation $conversation, bool $isCandidate): void
    {
        $column = $isCandidate ? 'candidate_unread' : 'employer_unread';
        if ($conversation->{$column} > 0) {
            $conversation->forceFill([$column => 0])->saveQuietly();
        }

        $unread = $conversation->messages()
            ->whereNull('read_at')
            ->where('author', $isCandidate ? 'employer' : 'candidate');

        $readUntil = (int) $unread->max('id');

        if ($readUntil > 0) {
            $unread->update(['read_at' => now()]);
            $this->bus->publish($conversation->id, 'read', ['read_until' => $readUntil]);
        }
    }

    private function flush(): void
    {
        if (ob_get_level() > 0) {
            @ob_flush();
        }

        flush();
    }

    private function visible(Request $request): Builder
    {
        $user = $request->user();

        if ($this->isEmployerView($request)) {
            // Переписка с кандидатами — только подтверждённым банкам
            return Conversation::whereIn('company_id', $user->companies()->whereNotNull('companies.verified_at')->pluck('companies.id'));
        }

        return Conversation::where('candidate_user_id', $user->id);
    }

    private function authorizeAccess(Request $request, Conversation $conversation): void
    {
        $user = $request->user();
        $allowed = $conversation->candidate_user_id === $user->id
            || $user->is_admin
            || $user->worksAt($conversation->company_id);

        abort_unless($allowed, 404);
    }

    private function markRead(Request $request, Conversation $conversation): void
    {
        $isCandidate = $conversation->candidate_user_id === $request->user()->id;
        $column = $isCandidate ? 'candidate_unread' : 'employer_unread';

        if ($conversation->{$column} > 0) {
            $conversation->forceFill([$column => 0])->save();
        }

        // Сообщения второй стороны помечаем прочитанными — отправитель увидит две галочки
        $this->touchRead($conversation, $isCandidate);
    }

    private function isEmployerView(Request $request): bool
    {
        return $request->is('api/v1/employer/*');
    }
}
