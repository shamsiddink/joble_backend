<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>jobflow.uz API</title>
    <link rel="stylesheet" href="{{ asset('assets/admin.css') }}">
</head>
<body>
<div class="login">
    <div class="card" style="width:460px">
        <h1>jobflow<b style="color:var(--accent)">.uz</b> API</h1>
        <p class="muted" style="margin:0 0 16px">{{ config('app.env') }} · Laravel {{ app()->version() }} · PHP {{ PHP_VERSION }}</p>

        <table>
            <tbody>
            @foreach ($checks as $name => $check)
                <tr>
                    <td>{{ $name }}</td>
                    <td class="actions">
                        <span class="pill {{ $check['ok'] ? 'pill-green' : 'pill-accent' }}">{{ $check['text'] }}</span>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:16px">
            @foreach ($links as $href => $label)
                <a class="btn btn-sm" href="{{ $href }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</div>
</body>
</html>
