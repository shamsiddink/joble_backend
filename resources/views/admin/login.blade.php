<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Вход в админку · jobflow.uz</title>
    <link rel="stylesheet" href="{{ asset('assets/admin.css') }}">
</head>
<body>
<div class="login">
    <form class="card" method="post" action="{{ route('admin.login.attempt') }}">
        @csrf
        <h1>Админка jobflow<b style="color:var(--accent)">.uz</b></h1>
        <p class="muted" style="margin:0 0 16px">Вход только для администраторов</p>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <div class="field" style="margin-bottom:10px">
            <label for="email">Почта</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus style="width:100%">
        </div>
        <div class="field" style="margin-bottom:12px">
            <label for="password">Пароль</label>
            <input id="password" name="password" type="password" required style="width:100%">
        </div>
        <label class="check" style="margin-bottom:14px">
            <input type="checkbox" name="remember" value="1"> Запомнить меня
        </label>

        <button class="btn btn-primary" type="submit" style="width:100%; justify-content:center">Войти</button>
    </form>
</div>
</body>
</html>
