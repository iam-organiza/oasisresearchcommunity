<?php

namespace App\Models;

use App\Enums\Opportunities\OpportunityKind;
use App\Enums\Opportunities\OpportunityStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One opportunity on the board (phase 4, P4-1). It is open until the end
 * of its closing date (Lagos time); after that it leaves the list but keeps
 * its page, marked closed.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property OpportunityKind $kind
 * @property string $organisation
 * @property string|null $location
 * @property string $summary
 * @property string|null $description
 * @property string|null $apply_url
 * @property string|null $apply_note
 * @property CarbonImmutable $closes_on
 * @property bool $members_only
 * @property OpportunityStatus $status
 * @property CarbonImmutable|null $published_at
 * @property int|null $suggested_by
 * @property string|null $decline_reason
 * @property string|null $suggestion_note what the member told the editors with their suggestion
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $suggester
 */
#[Fillable(['title', 'kind', 'organisation', 'location', 'summary', 'description', 'apply_url', 'apply_note', 'closes_on', 'members_only'])]
class Opportunity extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => OpportunityKind::class,
            'status' => OpportunityStatus::class,
            'closes_on' => 'date',
            'members_only' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function suggester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suggested_by');
    }

    /**
     * Published and still open, newest closing last.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', OpportunityStatus::Published->value)->whereDate('closes_on', '>=', today());
    }

    public function isPublished(): bool
    {
        return $this->status === OpportunityStatus::Published;
    }

    public function isClosed(): bool
    {
        return $this->closes_on->endOfDay()->isPast();
    }

    public function closesLabel(): string
    {
        return 'Closes '.$this->closes_on->format('j F Y');
    }

    /**
     * Days left, for "Closes in 3 days"; null once more than two weeks away.
     */
    public function daysLeft(): ?int
    {
        $days = (int) today()->diffInDays($this->closes_on, false);

        return $days >= 0 && $days <= 14 ? $days : null;
    }

    public static function uniqueSlug(string $title): string
    {
        $base = trim(Str::limit(Str::slug($title), 80, ''), '-') ?: 'opportunity';
        $slug = $base;
        $n = 2;
        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
