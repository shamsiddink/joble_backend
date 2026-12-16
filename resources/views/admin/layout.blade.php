<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Админка') · jobflow.uz</title>
    <link rel="stylesheet" href="{{ asset('assets/admin.css') }}">
</head>
<body>
<div class="shell">
    <aside class="side">
        <a class="brand" href="{{ route('admin.dashboard') }}">jobflow<b>.uz</b></a>

        <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>Сводка</a>

        <div class="side-group">Контент</div>
        @foreach (['banks', 'companies', 'offers'] as $key)
            @php($item = \App\Admin\AdminRegistry::find($key))
            <a href="{{ route('admin.resource.index', $key) }}" @class(['active' => request()->route('resource') === $key])>{{ $item->title }}</a>
        @endforeach

        <div class="side-group">Подключение банков</div>
        @php($newBankRequests = \App\Models\BankRequest::where('status', 'new')->count())
        <a href="{{ route('admin.resource.index', 'bank-requests') }}" @class(['active' => request()->route('resource') === 'bank-requests'])>
            Заявки на подключение @if ($newBankRequests) <span class="pill pill-accent">{{ $newBankRequests }}</span> @endif
        </a>
        <a href="{{ route('admin.resource.index', 'company-invitations') }}" @class(['active' => request()->route('resource') === 'company-invitations'])>Приглашения</a>
        <a href="{{ route('admin.resource.index', 'company-members') }}" @class(['active' => request()->route('resource') === 'company-members'])>Команды банков</a>
        @php($pendingVerifications = \App\Models\CompanyVerification::where('status', \App\Models\CompanyVerification::PENDING_REVIEW)->count())
        <a href="{{ route('admin.resource.index', ['company-verifications', 'status' => 'pending_review']) }}" @class(['active' => request()->route('resource') === 'company-verifications'])>
            Заявки на проверку @if ($pendingVerifications) <span class="pill pill-accent">{{ $pendingVerifications }}</span> @endif
        </a>
        <a href="{{ route('admin.resource.index', 'verified-domains') }}" @class(['active' => request()->route('resource') === 'verified-domains'])>Домены банков</a>

        <div class="side-group">Кандидаты</div>
        @foreach (['resumes', 'applications', 'users'] as $key)
            @php($item = \App\Admin\AdminRegistry::find($key))
            <a href="{{ route('admin.resource.index', $key) }}" @class(['active' => request()->route('resource') === $key])>{{ $item->title }}</a>
        @endforeach

        <div class="side-group">Справочники</div>
        @foreach (['categories', 'skills', 'cities', 'plans'] as $key)
            @php($item = \App\Admin\AdminRegistry::find($key))
            <a href="{{ route('admin.resource.index', $key) }}" @class(['active' => request()->route('resource') === $key])>{{ $item->title }}</a>
        @endforeach

        <div class="side-group">Биллинг</div>
        @foreach (['subscriptions', 'tenants'] as $key)
            @php($item = \App\Admin\AdminRegistry::find($key))
            <a href="{{ route('admin.resource.index', $key) }}" @class(['active' => request()->route('resource') === $key])>{{ $item->title }}</a>
        @endforeach

        <div class="side-group">{{ auth()->user()->full_name }}</div>
        <form method="post" action="{{ route('admin.logout') }}">
            @csrf
            <button class="btn btn-ghost btn-sm" type="submit">Выйти</button>
        </form>
    </aside>

    <main class="main">
        @if (session('status'))
            <div class="note">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        @yield('content')
    </main>
</div>
</body>
</html>
