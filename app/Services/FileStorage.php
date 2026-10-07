<?php

namespace App\Services;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    /** Сохранить сгенерированный документ (снимок CV для отклика). */
    public function storeContents(string $contents, string $name, string $mime, ?User $user, string $folder): StoredFile
    {
        $disk = config('filesystems.default');
        $path = $folder.'/'.now()->format('Y/m').'/'.Str::uuid7().'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk($disk)->put($path, $contents);

        return StoredFile::create([
            'owner_user_id' => $user?->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $name,
            'mime' => $mime,
            'size_bytes' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ]);
    }
}
