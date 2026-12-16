<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/** Страница состояния на корне: сразу видно, что поднялось, а что нет. */
class StatusController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('status', [
            'checks' => [
                'PostgreSQL' => $this->check(fn () => DB::select('select 1') ? 'подключено' : 'нет ответа'),
                'Redis / кэш' => $this->check(function () {
                    Cache::put('status:ping', 1, 5);

                    return config('cache.default').': '.(Cache::get('status:ping') ? 'работает' : 'нет ответа');
                }),
                'Вакансий в базе' => $this->check(fn () => (string) DB::table('offers')->where('status', 'published')->count()),
                'Документация' => $this->check(fn () => file_exists(storage_path('api-docs/api-docs.json'))
                    ? 'сгенерирована'
                    : 'нет файла — выполните php artisan l5-swagger:generate'),
            ],
            'links' => [
                '/api/documentation' => 'Swagger UI',
                '/api/v1/banks' => 'Пример ответа API',
                '/admin' => 'Админка',
                '/up' => 'Health-check',
            ],
        ]);
    }

    /** @return array{ok: bool, text: string} */
    private function check(callable $probe): array
    {
        try {
            return ['ok' => true, 'text' => (string) $probe()];
        } catch (Throwable $error) {
            return ['ok' => false, 'text' => mb_substr($error->getMessage(), 0, 120)];
        }
    }
}
