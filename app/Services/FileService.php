<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FileService
{
    public const PHOTO_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:12288'];

    public const VIDEO_RULES = ['mimetypes:video/mp4,video/quicktime,video/webm', 'max:61440'];

    public const DOCUMENT_RULES = ['mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx', 'max:15360'];

    /** The wide picture at the top of the home page. */
    public function addBanner(UploadedFile $file): string
    {
        $path = 'company/'.Str::random(20).'.webp';
        $this->putWebp($this->read($file, 'hero'), $path, 2200);

        return $path;
    }

    /** Opens an uploaded picture the right way up. */
    private function read(UploadedFile $file, string $field): \GdImage
    {
        $image = @imagecreatefromstring($file->getContent());
        if (! $image) {
            throw ValidationException::withMessages([$field => "{$file->getClientOriginalName()} could not be read as a picture."]);
        }
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        $orientation = function_exists('exif_read_data') && $file->getMimeType() === 'image/jpeg' ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        return $angle ? imagerotate($image, $angle, 0) : $image;
    }

    /** Photos are resized and re-encoded, which keeps pages fast and strips the location data phones embed. */
    public function addPhoto(Property $property, UploadedFile $file, string $type = 'photo'): void
    {
        $image = $this->read($file, 'photos');
        $base = "properties/{$property->id}/".Str::random(24);
        $this->putWebp($image, "$base.webp", 1600);
        $this->putWebp($image, "$base-thumb.webp", 640);
        $property->media()->create(['type' => $type, 'path' => "$base.webp", 'thumb' => "$base-thumb.webp", 'sort' => (int) $property->media()->max('sort') + 1]);
    }

    private function putWebp(\GdImage $image, string $path, int $width): void
    {
        $image = imagesx($image) > $width ? imagescale($image, $width) : $image;
        ob_start();
        imagewebp($image, null, 80);
        Storage::disk('public_files')->put($path, ob_get_clean());
    }

    public function addVideo(Property $property, UploadedFile $file): void
    {
        $path = $file->storeAs("properties/{$property->id}", Str::random(24).'.'.($file->guessExtension() ?: 'mp4'), 'public_files');
        $property->media()->create(['type' => 'video', 'path' => $path, 'sort' => (int) $property->media()->max('sort') + 1]);
    }

    public function addDocument(Model $owner, UploadedFile $file, string $kind): Document
    {
        $folder = Str::plural(Str::snake(class_basename($owner)));

        return $owner->documents()->create([
            'kind' => $kind, 'name' => Str::limit($file->getClientOriginalName(), 200, ''), 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
            'path' => $file->storeAs("$folder/{$owner->getKey()}", Str::random(32).'.'.($file->guessExtension() ?: 'bin'), 'private_files'),
            'uploaded_by' => auth()->id(),
        ]);
    }

    public function copyMedia(Property $from, Property $to): void
    {
        $disk = Storage::disk('public_files');
        foreach ($from->media as $media) {
            $copy = $media->replicate(['property_id']);
            foreach (['path', 'thumb'] as $field) {
                if ($media->$field && ! str_starts_with($media->$field, 'demo/')) {
                    $copy->$field = "properties/{$to->id}/".Str::random(24).($field === 'thumb' ? '-thumb' : '').'.'.pathinfo($media->$field, PATHINFO_EXTENSION);
                    $disk->copy($media->$field, $copy->$field);
                }
            }
            $to->media()->save($copy);
        }
    }

    public function deleteMedia($media): void
    {
        foreach (array_filter([$media->path, $media->thumb]) as $path) {
            if (! str_starts_with($path, 'demo/')) {
                Storage::disk('public_files')->delete($path);
            }
        }
        $media->delete();
    }
}
