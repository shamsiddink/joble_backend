<?php

namespace App\Services;

use App\Enums\CompanyRole;
use App\Models\CompanyVerification;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Cache\Cached;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Удаление аккаунта самим пользователем (закон о персональных данных, требование Google Play / App Store).
 *
 * Удаляется навсегда (forceDelete, мимо SoftDeletes): профиль, резюме, CV, отклики с перепиской,
 * избранное, подписки на поиск, уведомления, токены и загруженные файлы. Каскады в БД добирают остальное.
 * Остаются без автора: вакансии и сообщения, написанные от имени банка, отзывы о собеседованиях, журнал аудита.
 *
 * Владелец банка с командой: права переходят самому раннему администратору. Если администраторов нет,
 * удаление блокируется — сначала нужно назначить администратора, иначе банк останется без управления.
 */
class AccountDeletion
{
    public function __construct(private AuditLogger $audit) {}

    public function delete(User $user): void
    {
        /** @var list<array{0: string, 1: string}> $paths файлы удаляем с диска только после фиксации транзакции */
        $paths = [];

        DB::transaction(function () use ($user, &$paths) {
            $this->handOverCompanies($user);
            $this->handOverTenants($user);

            $files = $this->ownedFiles($user);
            $paths = $files->map(fn (StoredFile $file) => [$file->disk, $file->path])->all();
            foreach (CompanyVerification::where('user_id', $user->id)->whereNotNull('document_path')->pluck('document_path') as $document) {
                $paths[] = ['local', $document];
            }

            // Отклики: события, переписка и сообщения уходят каскадом
            $offerIds = $user->applications()->distinct()->pluck('offer_id')->all();
            $user->applications()->delete();
            if ($offerIds) {
                DB::table('offers')->whereIn('id', $offerIds)->update([
                    'applications_count' => DB::raw('(SELECT count(*) FROM applications a WHERE a.offer_id = offers.id)'),
                ]);
            }

            StoredFile::whereIn('id', $files->modelKeys())->delete();
            $user->notifications()->delete();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            // В журнал — без почты и имени: это уже персональные данные удалённого человека
            $this->audit->log(null, $user, 'account_deleted', ['applications' => count($offerIds)]);
            $user->forceDelete();
        });

        foreach ($paths as [$disk, $path]) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Account deletion: file not removed', ['disk' => $disk, 'path' => $path, 'error' => $e->getMessage()]);
            }
        }

        Cached::flush(Cached::OFFERS, Cached::COMPANIES);
    }

    /** Файлы пользователя, кроме логотипов банков, компаний и пространств — они принадлежат организации */
    private function ownedFiles(User $user)
    {
        return StoredFile::where('owner_user_id', $user->id)
            ->whereNotIn('id', DB::table('companies')->whereNotNull('logo_file_id')->select('logo_file_id'))
            ->whereNotIn('id', DB::table('tenants')->whereNotNull('logo_file_id')->select('logo_file_id'))
            ->whereNotIn('id', DB::table('banks')->whereNotNull('logo_file_id')->select('logo_file_id'))
            ->get(['id', 'disk', 'path']);
    }

    private function handOverCompanies(User $user): void
    {
        $owned = $user->companies()->wherePivot('role', CompanyRole::Owner->value)->get();

        foreach ($owned as $company) {
            $heir = $this->heir('company_members', 'company_id', $company->id, $user, $company->name);
            if ($heir) {
                DB::table('company_members')->where('company_id', $company->id)->where('user_id', $heir)
                    ->update(['role' => CompanyRole::Owner->value]);
                $this->audit->log(null, $company, 'owner_transferred', ['user_id' => $heir]);
            }
        }
    }

    private function handOverTenants(User $user): void
    {
        $owned = $user->tenants()->wherePivot('role', 'owner')->get();

        foreach ($owned as $tenant) {
            $heir = $this->heir('tenant_members', 'tenant_id', $tenant->id, $user, $tenant->name);
            if ($heir) {
                DB::table('tenant_members')->where('tenant_id', $tenant->id)->where('user_id', $heir)->update(['role' => 'owner']);
                $this->audit->log(null, $tenant, 'owner_transferred', ['user_id' => $heir]);
            }
        }
    }

    /**
     * Кому передать владение: null — передавать не нужно (команды нет или есть другой владелец).
     * Нет ни владельца, ни администратора — удаление блокируется.
     */
    private function heir(string $table, string $column, int $id, User $user, string $name): ?int
    {
        $others = DB::table($table)->where($column, $id)->where('user_id', '!=', $user->id)
            ->orderBy('created_at')->orderBy('user_id')->lockForUpdate()->get(['user_id', 'role']);

        if ($others->isEmpty() || $others->contains('role', 'owner')) {
            return null;
        }

        $admin = $others->firstWhere('role', 'admin');
        if (! $admin) {
            throw ValidationException::withMessages(['account' => self::text(
                "«{$name}» jamoasida administrator yoʻq. Avval xodimlardan birini administrator qiling — u egasi boʻlib qoladi.",
                "В команде «{$name}» нет администратора. Сначала назначьте администратором одного из сотрудников — к нему перейдут права владельца.",
                "The “{$name}” team has no administrator. Make one of the members an administrator first — ownership will pass to them.",
            )]);
        }

        return (int) $admin->user_id;
    }

    /** Текст на языке запроса (Accept-Language → SetLocaleFromHeader) */
    public static function text(string $uz, string $ru, string $en): string
    {
        return match (app()->getLocale()) {
            'uz' => $uz,
            'en' => $en,
            default => $ru,
        };
    }
}
