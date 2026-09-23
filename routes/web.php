<?php

use Illuminate\Support\Facades\Route;

// Фронта нет: корень ведёт на Swagger UI
Route::redirect('/', '/api/documentation');
