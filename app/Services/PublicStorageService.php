<?php

namespace App\Services;

use Aws\S3\S3Client;
use Illuminate\Support\Facades\Storage;

/**
 * Shared reader for the `public` storage disk across local and Wasmer S3.
 *
 * Flysystem's S3 readStream() is unreliable on Wasmer's S3 volume endpoint even
 * when HEAD and PUT succeed, so S3 reads fall back directly to Aws\S3\S3Client.
 */
class PublicStorageService
{
    public function exists(string $path, mixed $disk = null): bool
    {
        if (blank($path)) {
            return false;
        }

        $disk ??= Storage::disk('public');

        try {
            return (bool) $disk->exists($path);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function readStream(string $path, mixed $disk = null): mixed
    {
        if (blank($path)) {
            return false;
        }

        $disk ??= Storage::disk('public');
        $config = config('filesystems.disks.public', []);

        if (($config['driver'] ?? null) !== 's3' || blank($config['bucket'] ?? null)) {
            return $disk->readStream($path);
        }

        $client = new S3Client([
            'version' => 'latest',
            'region' => $config['region'] ?? 'us-east-1',
            'endpoint' => $config['endpoint'] ?? null,
            'use_path_style_endpoint' => (bool) ($config['use_path_style_endpoint'] ?? false),
            'credentials' => [
                'key' => $config['key'] ?? null,
                'secret' => $config['secret'] ?? null,
            ],
            'http' => [
                'verify' => $config['http']['verify'] ?? true,
            ],
        ]);

        $object = $client->getObject([
            'Bucket' => $config['bucket'],
            'Key' => $path,
        ]);

        return $object['Body']->detach();
    }
}
