<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A member's research profile (phase 2): what other current members see in
 * the directory. `listed` shows their name, grade and chapter; with
 * `show_details` also their work, areas, ORCID, bio and publications.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $institution
 * @property string|null $department
 * @property string|null $position
 * @property list<string>|null $areas
 * @property string|null $orcid as 0000-0000-0000-000X
 * @property string|null $bio
 * @property array<string, string>|null $links keyed scholar, researchgate, linkedin, website
 * @property string|null $cv_path on the private `local` disk
 * @property string|null $cv_name the name it downloads as
 * @property int|null $cv_size bytes
 * @property CarbonImmutable|null $cv_uploaded_at
 * @property bool $listed
 * @property bool $show_details
 * @property bool $share_cv other current members may download the CV (only while listed with details)
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['institution', 'department', 'position', 'areas', 'orcid', 'links', 'bio', 'listed', 'show_details', 'share_cv'])]
class ResearchProfile extends Model
{
    public const MAX_AREAS = 8;

    public const MAX_BIO = 600;

    public const MAX_CV_KILOBYTES = 5120;

    /**
     * The profile links: their label and the hosts each must be on (null = any site).
     *
     * @var array<string, array{label: string, hosts: list<string>|null}>
     */
    public const LINKS = [
        'scholar' => ['label' => 'Google Scholar', 'hosts' => ['scholar.google.com']],
        'researchgate' => ['label' => 'ResearchGate', 'hosts' => ['researchgate.net']],
        'linkedin' => ['label' => 'LinkedIn', 'hosts' => ['linkedin.com']],
        'website' => ['label' => 'Website', 'hosts' => null],
    ];

    protected static function booted(): void
    {
        // The file goes with the profile, whichever way it is deleted through the model.
        static::deleted(function (ResearchProfile $profile): void {
            if ($profile->cv_path !== null) {
                Storage::disk('local')->delete($profile->cv_path);
            }
        });
    }

    /**
     * Whether other current members may download the CV now.
     */
    public function cvShared(): bool
    {
        return $this->cv_path !== null && $this->listed && $this->show_details && $this->share_cv;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Accents stored as written, not \u escapes, so the directory can search them on any database.
            'areas' => 'json:unicode',
            'links' => 'array',
            'cv_uploaded_at' => 'datetime',
            'listed' => 'boolean',
            'show_details' => 'boolean',
            'share_cv' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
