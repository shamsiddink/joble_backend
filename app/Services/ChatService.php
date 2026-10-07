<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Переписка по отклику. Ветка создаётся вместе с откликом, системные сообщения
 * пишутся при смене статуса — так история видна прямо в чате.
 */
class ChatService
{
    /** Подписи статусов для кандидата: внутренние этапы воронки ему не нужны. */
    private const STATUS_TEXT = [
        'viewed' => 'Работодатель посмотрел ваш отклик.',
        'shortlisted' => 'Ваш отклик отобрали для дальнейшего рассмотрения.',
        'interview' => 'Вас пригласили на собеседование.',
        'offer' => 'Вам сделали предложение о работе.',
        'hired' => 'Вас приняли на работу. Поздравляем!',
        'rejected' => 'К сожалению, работодатель отказал по этому отклику.',
        'withdrawn' => 'Отклик отозван кандидатом.',
    ];

    public function __construct(
        private readonly PushSender $push,
        private readonly ChatBus $bus,
    ) {}

    public function forApplication(Application $application): Conversation
    {
        return Conversation::firstOrCreate(
            ['application_id' => $application->id],
            [
                'offer_id' => $application->offer_id,
                'company_id' => $application->offer()->withoutGlobalScope('tenant')->value('company_id'),
                'candidate_user_id' => $application->user_id,
            ],
        );
    }

    /** Сообщение от кандидата или работодателя. */
    public function send(Conversation $conversation, User $author, string $body): Message
    {
        $isCandidate = $conversation->candidate_user_id === $author->id;

        $message = DB::transaction(function () use ($conversation, $author, $body, $isCandidate) {
            $message = $conversation->messages()->create([
                'sender_user_id' => $author->id,
                'author' => $isCandidate ? 'candidate' : 'employer',
                'body' => $body,
            ]);

            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'candidate_unread' => $isCandidate ? $conversation->candidate_unread : $conversation->candidate_unread + 1,
                'employer_unread' => $isCandidate ? $conversation->employer_unread + 1 : $conversation->employer_unread,
            ])->save();

            return $message;
        });

        $this->bus->publish($conversation->id, 'message', [
            'id' => $message->id,
            'author' => $message->author,
            'body' => $message->body,
            'sender_user_id' => $author->id,
            'created_at' => $message->created_at?->toIso8601ZuluString(),
        ]);

        // В уведомлении видно, от кого сообщение и по какой вакансии
        $from = $isCandidate
            ? ($conversation->application?->anonymous && $conversation->application?->revealed_at === null
                ? 'Кандидат'
                : ($author->full_name ?: 'Кандидат'))
            : ($conversation->company?->name ?: 'Работодатель');

        $this->notify($conversation, $isCandidate, "Сообщение от: {$from}", $body);

        return $message;
    }

    /** Системная запись о смене статуса отклика — видна в чате обеим сторонам. */
    public function statusChanged(Application $application, string $status): void
    {
        $text = self::STATUS_TEXT[$status] ?? "Статус отклика: {$status}";
        $conversation = $this->forApplication($application);

        $conversation->messages()->create([
            'author' => 'system',
            'body' => $text,
            'meta' => ['status' => $status, 'public_status' => self::publicStatus($status)],
        ]);

        $conversation->forceFill([
            'last_message_at' => now(),
            'candidate_unread' => $conversation->candidate_unread + 1,
        ])->save();

        $this->bus->publish($conversation->id, 'message', [
            'id' => $conversation->messages()->max('id'),
            'author' => 'system',
            'body' => $text,
            'meta' => ['status' => $status, 'public_status' => self::publicStatus($status)],
            'created_at' => now()->toIso8601ZuluString(),
        ]);
        $this->bus->publish($conversation->id, 'status', ['status' => self::publicStatus($status)]);

        $this->notify(
            $conversation,
            byCandidate: false,
            title: 'Отклик в «'.($conversation->offer?->title ?? 'вакансию').'»',
            body: $text,
        );
    }

    /** Приветственное сообщение в момент отклика. */
    public function applicationCreated(Application $application): Conversation
    {
        $conversation = $this->forApplication($application);
        $conversation->messages()->create([
            'author' => 'system',
            'body' => 'Отклик отправлен. Здесь появятся ответы работодателя.',
            'meta' => ['status' => ApplicationStatus::New->value, 'public_status' => 'sent'],
        ]);
        $conversation->forceFill(['last_message_at' => now(), 'employer_unread' => $conversation->employer_unread + 1])->save();

        return $conversation;
    }

    /**
     * Что показывать кандидату. Внутренние этапы (shortlisted, offer, hired)
     * сводятся к трём понятным состояниям: просмотрено, пригласили, отказали.
     */
    public static function publicStatus(?string $status): string
    {
        return match ($status) {
            'viewed', 'shortlisted' => 'viewed',
            'interview', 'offer', 'hired' => 'invited',
            'rejected' => 'rejected',
            'withdrawn' => 'withdrawn',
            default => 'sent',
        };
    }

    /** Уведомление второй стороне: в колокольчик и пушем в браузер. */
    private function notify(Conversation $conversation, bool $byCandidate, string $title, string $body): void
    {
        $recipients = $byCandidate
            ? $conversation->company->members()->pluck('users.id')->all()
            : array_filter([$conversation->candidate_user_id]);

        $this->push->send($recipients, $title, mb_substr($body, 0, 160), [
            'conversation_id' => $conversation->id,
            'offer_id' => $conversation->offer?->public_id,
            'offer_title' => $conversation->offer?->title,
            'company' => $conversation->company?->name,
        ]);
    }
}
