<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadService
{
    /**
     * Store an uploaded file on the configured disk (public disk for VPS/local,
     * with legacy filebase fallback when FILESYSTEM_DISK=filebase).
     *
     * @return array{path: string, url: string, disk: string}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = Str::slug($originalName);
        $ext = $file->getClientOriginalExtension();
        $filename = time() . '_' . ($safeName ?: 'file') . ($ext ? ('.' . $ext) : '');

        $defaultDisk = config('filesystems.default');
        $useLocal = in_array($defaultDisk, ['local', 'public'], true);

        if ($useLocal) {
            $path = $file->storeAs($directory, $filename, 'public');
            $publicBase = rtrim((string) config('filesystems.disks.public.url'), '/');
            $url = $publicBase . '/' . ltrim($path, '/');

            return [
                'path' => $path,
                'url' => $url,
                'disk' => 'public',
            ];
        }

        $path = $file->storeAs($directory, $filename, 'filebase');
        $url = $this->resolveFilebaseUrl($path);

        return [
            'path' => $path,
            'url' => $url,
            'disk' => 'filebase',
        ];
    }

    /**
     * Delete a stored file by relative storage path (used on transaction rollback).
     */
    public function deleteByPath(string $path, string $disk = 'public'): void
    {
        if ($path === '') {
            return;
        }

        try {
            Storage::disk($disk)->delete($path);
        } catch (\Throwable $e) {
            Log::warning('Failed to delete uploaded file on rollback', [
                'disk' => $disk,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Delete a previously persisted attachment/image URL or storage key.
     * External legacy IPFS/Filebase HTTP URLs are left intact safely.
     */
    public function deleteByUrl(?string $urlOrKey): void
    {
        if (empty($urlOrKey)) {
            return;
        }

        try {
            if (!str_starts_with($urlOrKey, 'http')) {
                Storage::disk('filebase')->delete($urlOrKey);
                return;
            }

            $publicBase = rtrim((string) config('filesystems.disks.public.url'), '/');
            if ($publicBase !== '' && str_starts_with($urlOrKey, $publicBase)) {
                $relative = ltrim(str_replace($publicBase, '', $urlOrKey), '/');
                if ($relative !== '') {
                    Storage::disk('public')->delete($relative);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to delete existing upload URL/key', [
                'target' => $urlOrKey,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveFilebaseUrl(string $path): string
    {
        $endpoint = rtrim((string) config('filesystems.disks.filebase.endpoint'), '/');
        $bucket = trim((string) config('filesystems.disks.filebase.bucket'));
        $fallbackUrl = $endpoint . '/' . $bucket . '/' . ltrim($path, '/');

        try {
            $s3Client = new \Aws\S3\S3Client([
                'version' => 'latest',
                'region' => config('filesystems.disks.filebase.region'),
                'endpoint' => config('filesystems.disks.filebase.endpoint'),
                'use_path_style_endpoint' => config('filesystems.disks.filebase.use_path_style_endpoint'),
                'credentials' => [
                    'key' => config('filesystems.disks.filebase.key'),
                    'secret' => config('filesystems.disks.filebase.secret'),
                ],
            ]);

            $result = $s3Client->headObject([
                'Bucket' => config('filesystems.disks.filebase.bucket'),
                'Key' => $path,
            ]);

            $cid = $result['Metadata']['cid'] ?? null;
            if ($cid) {
                $gateway = rtrim((string) config('filesystems.disks.filebase.gateway_url', config('filesystems.disks.filebase.url')), '/');
                if (str_ends_with($gateway, '/ipfs')) {
                    $gateway = substr($gateway, 0, -5);
                }

                return $gateway . '/ipfs/' . $cid;
            }

            return $fallbackUrl;
        } catch (\Throwable $e) {
            Log::warning('Failed to resolve Filebase CID metadata', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return $fallbackUrl;
        }
    }
}
