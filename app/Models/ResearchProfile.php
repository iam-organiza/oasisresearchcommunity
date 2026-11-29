<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property bool $listed
 * @property bool $show_details
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['institution', 'department', 'position', 'areas', 'orcid', 'bio', 'listed', 'show_details'])]
class ResearchProfile extends Model
{
    public const MAX_AREAS = 8;

    public const MAX_BIO = 600;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'areas' => 'array',
            'listed' => 'boolean',
            'show_details' => 'boolean',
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
