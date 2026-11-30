<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Enums\ImageSource;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

final readonly class GenerationImage
{
    public function __construct(public ImageSource $source, public ?string $url) {}

    public static function for(Generation $generation, ?User $viewer): ?self
    {
        Gate::forUser($viewer)->authorize('view', $generation);
        if ($generation->status !== GenerationStatus::Succeeded) {
            return null;
        }
        $disk = Storage::disk(config('filesystems.generation_images_disk'));
        if ($generation->image_path !== null && $disk->exists($generation->image_path)) {
            $expiry = now()->startOfHour()->addMinutes(intdiv((int) now()->format('i'), 15) * 15 + 30);

            return new self(ImageSource::Stored, $disk->temporaryUrl($generation->image_path, $expiry));
        }
        if ($generation->image_url !== null && $generation->image_url_expires_at?->isFuture()
            && parse_url($generation->image_url, PHP_URL_SCHEME) === 'https') {
            return new self(ImageSource::Provider, $generation->image_url);
        }

        return new self(ImageSource::Expired, null);
    }
}
