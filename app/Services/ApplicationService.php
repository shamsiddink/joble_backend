<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\ApplyMethod;
use App\Models\Application;
use App\Models\Offer;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\ApplicationStatusChanged;
use App\Notifications\NewApplicationReceived;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function __construct(
        private readonly FileStorage $files,
        private readonly OfferStats $stats,
    ) {}

    public function apply(Offer $offer, ?User $user, array $data, ?UploadedFile $cv): Application
    {
        if (! $offer->isPublished()) {
            throw ValidationException::withMessages(['offer' => 'The offer is not accepting applications.']);
        }
        if ($offer->apply_method !== ApplyMethod::Internal) {
            throw ValidationException::withMessages([
                'offer' => 'This offer accepts applications externally.',
                'apply_url' => $offer->apply_url,
                'apply_email' => $offer->apply_email,
            ]);
        }

        $email = mb_strtolower($data['email'] ?? $user?->email);
        if ($offer->applications()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'You have already applied to this offer.']);
        }

        $application = DB::transaction(function () use ($offer, $user, $data, $cv, $email) {
            // Приоритет: загруженный файл → выбранное резюме → резюме из профиля
            $resume = isset($data['resume_id'])
                ? Resume::where('public_id', $data['resume_id'])->first()
                : null;
            $cvFileId = $cv
                ? $this->files->store($cv, $user, 'cv')->id
                : ($resume?->cv_file_id ?? $user?->candidateProfile?->cv_file_id);

            $application = $offer->applications()->create([
                'user_id' => $user?->id,
                'full_name' => $data['full_name'] ?? $user?->full_name,
                'email' => $email,
                'phone' => $data['phone'] ?? $user?->phone,
                'cv_file_id' => $cvFileId,
                'resume_id' => $resume?->id,
                'cover_letter' => $data['cover_letter'] ?? null,
                'expected_salary' => $data['expected_salary'] ?? null,
                'expected_currency' => isset($data['expected_salary']) ? strtoupper($data['expected_currency'] ?? 'UZS') : null,
                'status' => ApplicationStatus::New,
            ]);
            $application->events()->create(['actor_user_id' => $user?->id, 'to_status' => ApplicationStatus::New->value]);
            $offer->increment('applications_count');

            return $application;
        });

        $this->stats->hit($offer->id, 'apply_clicks');
        Notification::send($offer->company->members, new NewApplicationReceived($application));

        return $application;
    }

    public function changeStatus(Application $application, User $actor, ApplicationStatus $to, ?string $comment = null): Application
    {
        $from = $application->status;

        if ($to === ApplicationStatus::Withdrawn || $from === ApplicationStatus::Withdrawn) {
            throw ValidationException::withMessages(['status' => 'Only the candidate can withdraw an application.']);
        }
        if ($from === $to && $comment === null) {
            return $application;
        }

        DB::transaction(function () use ($application, $actor, $from, $to, $comment) {
            $application->update(['status' => $to]);
            $application->events()->create([
                'actor_user_id' => $actor->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'comment' => $comment,
            ]);
        });

        // Кандидату сообщаем только о смене статуса, не о внутренних комментариях
        if ($from !== $to && $to !== ApplicationStatus::Viewed) {
            $application->user?->notify(new ApplicationStatusChanged($application, $from));
        }

        return $application;
    }

    public function withdraw(Application $application, User $user): Application
    {
        if ($application->status->isFinal()) {
            throw ValidationException::withMessages(['status' => 'The application is already closed.']);
        }

        DB::transaction(function () use ($application, $user) {
            $from = $application->status;
            $application->update(['status' => ApplicationStatus::Withdrawn]);
            $application->events()->create([
                'actor_user_id' => $user->id,
                'from_status' => $from->value,
                'to_status' => ApplicationStatus::Withdrawn->value,
            ]);
        });

        return $application;
    }
}
