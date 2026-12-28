<?php

namespace App\Services;

use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Moves the database and the uploaded files from one installation to another.
 * The new server makes a key and keeps it. The old server only learns its hash, through COPY_KEY_HASH.
 */
class SiteCopy
{
    private const FOLDERS = ['public', 'private'];

    public function __construct(private Backup $backup) {}

    private function keyFile(): string
    {
        return storage_path('app/copy-key');
    }

    /** Makes a new key on the receiving server and returns the value for COPY_KEY_HASH on the old one. */
    public function newKey(): string
    {
        $key = bin2hex(random_bytes(32));
        file_put_contents($this->keyFile(), $key);
        chmod($this->keyFile(), 0600);

        return hash('sha256', $key);
    }

    /** Builds the package on the old server and returns its path. */
    public function pack(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'copy');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFile(Storage::disk('backups')->path($this->backup->run()), 'database.sql.gz');
        foreach (self::FOLDERS as $folder) {
            $disk = Storage::disk($folder.'_files');
            foreach ($disk->allFiles() as $file) {
                $zip->addFile($disk->path($file), "$folder/$file");
            }
        }
        $zip->close();

        return $path;
    }

    /** Fetches the package, saves a backup of this server's database and puts the copy in its place. */
    public function fetch(string $from): array
    {
        if (! is_file($this->keyFile())) {
            throw new RuntimeException('Make a key first with data:copy-key.');
        }
        $path = tempnam(sys_get_temp_dir(), 'copy');
        $answer = Http::withToken(trim(file_get_contents($this->keyFile())))->timeout(600)->sink($path)->get(rtrim($from, '/').'/hooks/copy');
        $zip = new ZipArchive;
        if (! $answer->ok() || $zip->open($path) !== true || $zip->locateName('database.sql.gz') === false) {
            unlink($path);
            throw new RuntimeException('The other site did not send the data (answer '.$answer->status().').');
        }

        $backup = $this->backup->run();
        $this->import(gzdecode($zip->getFromName('database.sql.gz')));

        $files = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            [$folder, $file] = array_pad(explode('/', $name, 2), 2, '');
            if (in_array($folder, self::FOLDERS, true) && $file !== '') {
                Storage::disk($folder.'_files')->put($file, $zip->getStream($name));
                $files++;
            }
        }
        $zip->close();
        unlink($path);
        unlink($this->keyFile());
        app()->forgetInstance(Settings::class);
        Artisan::call('migrate', ['--force' => true]);

        return ['backup' => $backup, 'files' => $files];
    }

    private function import(string $sql): void
    {
        $known = array_map(fn ($row) => $row->Collation, DB::select('show collation'));
        $sql = preg_replace_callback('/\butf8mb4_\w+/', fn ($m) => in_array($m[0], $known, true) ? $m[0] : 'utf8mb4_unicode_ci', $sql);
        // Line breaks inside values are escaped by Backup, so a semicolon at the end of a line always ends a statement.
        foreach (preg_split('/;\r?\n/', $sql) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }
    }
}
