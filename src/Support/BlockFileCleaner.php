<?php

namespace BlackpigCreatif\Atelier\Support;

use BlackpigCreatif\Atelier\Models\AtelierBlock;
use BlackpigCreatif\ChambreNoir\Services\ImageCleanupService;
use BlackpigCreatif\Truchement\Locales;
use BlackpigCreatif\Truchement\Localised;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class BlockFileCleaner
{
    /**
     * Files referenced by block data, keyed by path. The value is the ChambreNoir image array
     * (original plus conversions) or null for a plain FileUpload path.
     *
     * @return array<string, array<string, mixed>|null>
     */
    public static function files(mixed $data): array
    {
        $files = [];

        self::collect($data, $files);

        return $files;
    }

    /**
     * @param  array<string, array<string, mixed>|null>  $before
     * @param  array<string, array<string, mixed>|null>  $after
     * @return array<string, array<string, mixed>|null>
     */
    public static function removed(array $before, array $after): array
    {
        return array_diff_key($before, $after);
    }

    /**
     * Deletes the files once the surrounding transaction commits, so a rolled-back save never
     * loses files. A file still referenced by any block is kept: blocks can share an upload.
     *
     * @param  array<string, array<string, mixed>|null>  $files
     */
    public static function deleteAfterCommit(array $files, ?string $connection = null): void
    {
        if ($files === []) {
            return;
        }

        DB::connection($connection)->afterCommit(fn () => self::delete($files));
    }

    /** @param  array<string, array<string, mixed>|null>  $files */
    private static function delete(array $files): void
    {
        $disk = config('atelier.disk', 'public');

        foreach ($files as $path => $image) {
            if (self::stillReferenced($path)) {
                continue;
            }

            try {
                if ($image !== null && class_exists(ImageCleanupService::class)) {
                    app(ImageCleanupService::class)->cleanupSingleImage($image, $disk);

                    continue;
                }

                Storage::disk($disk)->delete($path);
            } catch (Throwable $e) {
                Log::error('Atelier: could not delete a block file', ['error' => $e->getMessage()]);
            }
        }
    }

    private static function stillReferenced(string $path): bool
    {
        // Block data is written with unescaped slashes, so the raw path matches. The path is not
        // escaped: SQLite has no default LIKE escape, and a wildcard match only errs towards keeping.
        return AtelierBlock::query()
            ->where('data', 'like', "%\"{$path}\"%")
            ->exists();
    }

    /** @param  array<string, array<string, mixed>|null>  $files */
    private static function collect(mixed $node, array &$files): void
    {
        // Translated values are text. Truchement refuses to localise upload fields.
        if ($node instanceof Localised || Locales::isMarked($node)) {
            return;
        }

        if (is_string($node)) {
            if (self::looksLikePath($node)) {
                $files[$node] = null;
            }

            return;
        }

        if (! is_array($node)) {
            return;
        }

        if (self::isChambreNoirImage($node)) {
            $files[$node['original']] = $node;

            return;
        }

        foreach ($node as $child) {
            self::collect($child, $files);
        }
    }

    /** @param  array<array-key, mixed>  $node */
    private static function isChambreNoirImage(array $node): bool
    {
        return is_string($node['original'] ?? null)
            && self::looksLikePath($node['original'])
            && is_array($node['conversions'] ?? null);
    }

    // Plain FileUpload state is a bare relative path, so anything else in block data
    // (headings, URLs, option keys, temporary uploads) must not be taken for one.
    private static function looksLikePath(string $value): bool
    {
        return str_contains($value, '/')
            && ! str_starts_with($value, '/')
            && ! str_contains($value, '://')
            && ! str_contains($value, '..')
            && ! str_contains($value, 'livewire-tmp')
            && preg_match('/^[\w\-.\/]+\.[A-Za-z0-9]{2,5}$/', $value) === 1;
    }
}
