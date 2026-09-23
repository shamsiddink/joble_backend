<?php

namespace App\Services;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Сохранение загрузок в таблицу files. Диск — FILESYSTEM_DISK (local по умолчанию, можно s3/minio).
 */
class FileStorage
{
    public function store(UploadedFile $file, ?User $owner, string $directory): StoredFile
    {
        $disk = config('filesystems.default');
        $path = $file->store($directory.'/'.now()->format('Y/m'), $disk);

        return StoredFile::create([
            'owner_user_id' => $owner?->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);
    }

    public function download(StoredFile $file): StreamedResponse
    {
        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
        ]);
    }
}
