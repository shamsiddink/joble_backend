<?php

namespace App\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Response(response: 'Unauthenticated', description: 'Нет токена или токен недействителен',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Unauthenticated.']))]
#[OA\Response(response: 'Forbidden', description: 'Недостаточно прав',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'This action is unauthorized.']))]
#[OA\Response(response: 'BankRequired', description: 'Данные кандидатов доступны только сотрудникам подтверждённого банка: code=no_bank — пользователь не состоит в банке, code=bank_not_verified — банк ещё не подтверждён',
    content: new OA\JsonContent(ref: '#/components/schemas/ErrorWithCode', example: ['message' => 'Раздел доступен только сотрудникам подтверждённого банка.', 'code' => 'no_bank']))]
#[OA\Response(response: 'NotFound', description: 'Объект не найден',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Not found.']))]
#[OA\Response(response: 'Conflict', description: 'Действие недопустимо в текущем статусе',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => "Action 'pause' is not allowed for status 'draft'."]))]
#[OA\Response(response: 'ValidationError', description: 'Ошибка валидации',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'))]
#[OA\Response(response: 'TooManyRequests', description: 'Превышен лимит запросов',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Too Many Attempts.']))]
#[OA\Response(response: 'NoContent', description: 'Успешно, без тела ответа')]
class CommonResponses {}
