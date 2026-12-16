<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BankRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /bank-requests — заявка банка на подключение (форма на сайте).
 * Кабинета она не даёт: администратор площадки связывается с банком и приглашает владельца.
 */
class BankRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bank_key' => ['nullable', 'string', 'exists:banks,slug'],
            'organization' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-\s]{7,40}$/'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        BankRequest::create([
            'bank_slug' => $data['bank_key'] ?? null,
            'organization' => $data['organization'],
            'contact_name' => $data['contact_name'],
            'position' => $data['position'] ?? null,
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => trim($data['phone']),
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['data' => ['status' => 'new']], 201);
    }
}
