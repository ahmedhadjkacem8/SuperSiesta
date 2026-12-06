<?php

namespace App\Models;

use App\Traits\HasImageUpload;
use App\Services\HomeSeoContent;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Gamme extends Model
{
    use HasUuids, HasImageUpload;

    /** Dossier : public/uploads/gammes/ */
    protected string $uploadFolder = 'gammes';

    protected $fillable = [
        'name',
        'slug',
        'cover_image',
        'description',
        'video_url',
        'photos',
        'images_3d',
        'sort_order',
        'warranty',
    ];

    protected $casts = [
        'photos'    => 'array',
        'images_3d' => 'array',
        'warranty'  => 'integer',
    ];

    public function resolveRouteBinding($value, $field = null)
    {
        $gamme = $this->where('id', $value)
            ->orWhere('slug', $value)
            ->first();

        if ($gamme) {
            return $gamme;
        }

        $normalizedSlug = Slug::make((string) $value);
        $gamme = self::query()->get()->first(
            static fn (Gamme $candidate): bool =>
                Slug::normalizeExisting((string) $candidate->slug, (string) $candidate->name) === $normalizedSlug
        );

        return $gamme ?? abort(404);
    }

    protected static function booted(): void
    {
        static::saved(static function (): void {
            HomeSeoContent::invalidateCache();
        });
        static::deleted(static function (): void {
            HomeSeoContent::invalidateCache();
        });
        static::deleting(function (Gamme $gamme) {
            $gamme->deleteAllImages(['cover_image', 'photos', 'images_3d', 'video_url']);
        });
    }
}
