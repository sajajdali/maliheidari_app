<?php

namespace App\Console\Commands;

use App\Services\Media\ImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * One-off / repeatable: converts images already stored before WebP conversion existed,
 * and repoints the database rows. Safe to run again (skips anything already .webp).
 */
class ConvertImagesToWebpCommand extends Command
{
    protected $signature = 'media:convert-webp {--dry-run : Only report what would change}';

    protected $description = 'Convert existing uploaded images (food, InBody, chat, progress, covers, avatars) to WebP';

    /** table => [column, preset, extra where] */
    private const TARGETS = [
        ['food_photos', 'image_path', 'food'],
        ['inbody_scans', 'image_path', 'inbody'],
        ['progress_photos', 'image_path', 'progress'],
        ['chat_messages', 'attachment_path', 'chat'],
        ['articles', 'cover_path', 'cover'],
        ['clients', 'avatar_path', 'avatar'],
        ['staff', 'avatar_path', 'avatar'],
    ];

    public function handle(ImageOptimizer $images): int
    {
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk('private');
        $before = 0;
        $after = 0;
        $done = 0;

        foreach (self::TARGETS as [$table, $col, $preset]) {
            if (! \Schema::hasTable($table) || ! \Schema::hasColumn($table, $col)) {
                continue;
            }
            $rows = DB::table($table)->whereNotNull($col)->where($col, 'not like', '%.webp')->where($col, 'not like', 'http%')->where($col, 'not like', '/assets/%')->get(['id', $col]);
            foreach ($rows as $row) {
                $path = $row->{$col};
                if (! $disk->exists($path)) {
                    continue;
                }
                $size = $disk->size($path);
                if ($dry) {
                    $this->line("would convert {$table}#{$row->id} {$path}");

                    continue;
                }
                $new = $images->convertStored($path, $preset);
                if (! $new) {
                    continue; // PDF or not an image
                }
                $update = [$col => $new];
                if ($table === 'inbody_scans' && \Schema::hasColumn($table, 'mime_type')) {
                    $update['mime_type'] = 'image/webp';
                }
                if ($table === 'food_photos' && \Schema::hasColumn($table, 'size_bytes')) {
                    $update['size_bytes'] = $disk->size($new);
                }
                DB::table($table)->where('id', $row->id)->update($update);
                $before += $size;
                $after += $disk->size($new);
                $done++;
            }
        }

        if (! $dry) {
            $this->info(sprintf('Converted %d images: %.1f MB → %.1f MB', $done, $before / 1048576, $after / 1048576));
        }

        return self::SUCCESS;
    }
}
