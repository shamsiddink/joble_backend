<?php

namespace App\Http\Controllers\Api\Me;

use App\Http\Controllers\Controller;
use App\Services\Cv\CvTextExtractor;
use App\Services\Cv\CvTextParser;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /me/cvs/import — черновик CV из файла (PDF, DOCX, TXT) или вставленного текста.
 * Ничего не сохраняет: фронтенд показывает, что нашлось, и создаёт CV обычным POST /me/cvs.
 */
class CvImportController extends Controller
{
    public function __invoke(Request $request, CvTextExtractor $extractor, CvTextParser $parser): JsonResponse
    {
        $request->validate([
            'file' => ['nullable', 'required_without:text', 'file', 'max:5120', 'extensions:pdf,docx,txt'],
            'text' => ['nullable', 'required_without:file', 'string', 'max:'.CvTextExtractor::MAX_CHARS],
        ], [
            'file.required_without' => BankVerification::text('Fayl yuklang yoki rezyume matnini qoʻying.', 'Загрузите файл или вставьте текст резюме.', 'Upload a file or paste the resume text.'),
            'text.required_without' => BankVerification::text('Fayl yuklang yoki rezyume matnini qoʻying.', 'Загрузите файл или вставьте текст резюме.', 'Upload a file or paste the resume text.'),
            'file.max' => BankVerification::text('Fayl 5 MB dan oshmasligi kerak.', 'Файл должен быть не больше 5 МБ.', 'The file must not be larger than 5 MB.'),
            'file.extensions' => BankVerification::text('PDF, DOCX yoki TXT fayl yuklang.', 'Загрузите файл PDF, DOCX или TXT.', 'Upload a PDF, DOCX or TXT file.'),
            'file.file' => BankVerification::text('Fayl yuklanmadi.', 'Файл не загрузился.', 'The file was not uploaded.'),
            'text.max' => BankVerification::text('Matn juda uzun.', 'Слишком длинный текст.', 'The text is too long.'),
        ]);

        $text = $request->hasFile('file')
            ? $extractor->fromUpload($request->file('file'))
            : $extractor->normalize((string) $request->input('text'));

        // Меньше пары строк — это скан без текстового слоя или пустой файл
        if (mb_strlen(preg_replace('/\s+/u', '', $text) ?? '') < 30) {
            $message = BankVerification::text(
                'Fayldan matnni oʻqib boʻlmadi. Agar bu skan boʻlsa — DOCX yuklang yoki matnni nusxalab qoʻying.',
                'Не удалось прочитать текст из файла. Если это скан — загрузите DOCX или вставьте текст.',
                'Could not read text from the file. If it is a scan, upload a DOCX or paste the text.',
            );

            return response()->json(['message' => $message, 'errors' => [$request->hasFile('file') ? 'file' : 'text' => [$message]]], 422);
        }

        return response()->json(['data' => $parser->parse($text)]);
    }
}
