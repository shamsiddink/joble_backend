<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Services\AccountDeletion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * DELETE /me — пользователь удаляет свой аккаунт навсегда.
 * Подтверждение паролем; у входа только через OneID/MyID пароля нет — тогда достаточно токена.
 */
class AccountController extends Controller
{
    public function destroy(Request $request, AccountDeletion $deletion): Response
    {
        $user = $request->user();

        $request->validate([
            'password' => [$user->usesPassword() ? 'required' : 'nullable', 'string', 'max:255'],
        ]);

        if ($user->usesPassword() && ! Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => AccountDeletion::text(
                'Parol notoʻgʻri.',
                'Неверный пароль.',
                'Wrong password.',
            )]);
        }

        // Администратора площадки удаляют через админку: так нельзя случайно остаться без модераторов
        if ($user->is_admin) {
            throw ValidationException::withMessages(['account' => AccountDeletion::text(
                'Platforma administratori akkauntini oʻchirib boʻlmaydi.',
                'Аккаунт администратора площадки так удалить нельзя.',
                'A platform administrator account cannot be deleted this way.',
            )]);
        }

        $deletion->delete($user);

        return response()->noContent();
    }
}
