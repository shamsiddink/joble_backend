<?php

use Illuminate\Support\Facades\Schedule;

// Курсы ЦБ + пересчёт нормализованных зарплат
Schedule::command('rates:fetch')->dailyAt('09:30')->timezone('Asia/Tashkent')->withoutOverlapping();

// Снятие просроченных вакансий с публикации
Schedule::command('offers:expire')->hourly()->withoutOverlapping();

// Счётчики категорий/регионов (материализованные представления)
Schedule::command('stats:flush')->everyMinute()->withoutOverlapping();

Schedule::command('cache:warm')->hourly()->runInBackground();

Schedule::command('stats:refresh')->everyFiveMinutes()->withoutOverlapping();

// Подписки на поиск (job alerts)
Schedule::command('alerts:send instant')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('alerts:send daily')->dailyAt('10:00')->timezone('Asia/Tashkent');
Schedule::command('alerts:send weekly')->weeklyOn(1, '10:00')->timezone('Asia/Tashkent');
