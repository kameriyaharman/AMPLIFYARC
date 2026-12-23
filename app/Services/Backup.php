<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Database backups written in plain PHP, so they work on shared hosting where mysqldump is not available. */
class Backup
{
    private const SKIP_ROWS = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'otp_codes'];

    public function run(int $keep = 14): string
    {
        $disk = Storage::disk('backups');
        $disk->makeDirectory('');
        $name = 'amplifyarc-'.now()->format('Y-m-d-His').'.sql.gz';
        $temp = $disk->path($name.'.part');
        $out = gzopen($temp, 'wb6');
        $pdo = DB::connection()->getPdo();

        DB::transaction(function () use ($out, $pdo) {
            gzwrite($out, "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
            foreach (DB::select("show full tables where table_type = 'BASE TABLE'") as $row) {
                $table = array_values((array) $row)[0];
                $create = array_values((array) DB::selectOne("show create table `$table`"))[1];
                gzwrite($out, "\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
                if (in_array($table, self::SKIP_ROWS, true)) {
                    continue;
                }
                $batch = [];
                foreach (DB::table($table)->cursor() as $record) {
                    $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), (array) $record)).')';
                    if (count($batch) === 200) {
                        gzwrite($out, "INSERT INTO `$table` VALUES\n".implode(",\n", $batch).";\n");
                        $batch = [];
                    }
                }
                if ($batch) {
                    gzwrite($out, "INSERT INTO `$table` VALUES\n".implode(",\n", $batch).";\n");
                }
            }
            gzwrite($out, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        });
        gzclose($out);
        rename($temp, $disk->path($name));

        collect($this->list())->skip($keep)->each(fn ($f) => $disk->delete($f['name']));

        return $name;
    }

    /** @return array<int, array{name:string,size:int,at:Carbon}> newest first */
    public function list(): array
    {
        $disk = Storage::disk('backups');

        return collect($disk->files())->filter(fn ($f) => str_ends_with($f, '.sql.gz'))->sortDesc()->values()
            ->map(fn ($f) => ['name' => $f, 'size' => $disk->size($f), 'at' => Carbon::createFromTimestamp($disk->lastModified($f), config('app.timezone'))])->all();
    }
}
