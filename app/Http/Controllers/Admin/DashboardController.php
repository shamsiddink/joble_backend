<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Bank;
use App\Models\Company;
use App\Models\Offer;
use App\Models\Resume;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $byStatus = Offer::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.dashboard', [
            'cards' => [
                ['label' => 'Вакансий опубликовано', 'value' => (int) ($byStatus[OfferStatus::Published->value] ?? 0), 'href' => route('admin.resource.index', ['resource' => 'offers', 'status' => 'published'])],
                ['label' => 'Ждут модерации', 'value' => (int) ($byStatus[OfferStatus::Moderation->value] ?? 0), 'href' => route('admin.resource.index', ['resource' => 'offers', 'status' => 'moderation'])],
                ['label' => 'Банков', 'value' => Bank::count(), 'href' => route('admin.resource.index', 'banks')],
                ['label' => 'Компаний', 'value' => Company::count(), 'href' => route('admin.resource.index', 'companies')],
                ['label' => 'Резюме', 'value' => Resume::count(), 'href' => route('admin.resource.index', 'resumes')],
                ['label' => 'Откликов', 'value' => Application::count(), 'href' => route('admin.resource.index', 'applications')],
                ['label' => 'Пользователей', 'value' => User::count(), 'href' => route('admin.resource.index', 'users')],
                ['label' => 'Активных подписок', 'value' => Subscription::where('status', 'active')->count(), 'href' => route('admin.resource.index', 'subscriptions')],
            ],
            'moderation' => Offer::with('company')->where('status', OfferStatus::Moderation)->oldest('updated_at')->limit(8)->get(),
            'audit' => AuditLog::with('actor')->latest('id')->limit(10)->get(),
        ]);
    }
}
