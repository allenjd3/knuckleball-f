<?php

namespace App\Models;

use App\Actions\UpdateFeedItem;
use App\Events\CommentDeleted;
use App\Traits\KeepsTextFamilyFriendly;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;
    use KeepsTextFamilyFriendly;
    use SoftDeletes;

    protected $guarded = [];

    protected static function booted()
    {
        static::creating(function (Comment $comment) {
            if ($comment->user && ! $comment->user->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['body' => 'Confirm your email to post. Check your inbox for the link.']);
            }
        });

        static::updated(function (Comment $comment) {
            UpdateFeedItem::execute($comment, $comment->body);
        });

        static::deleting(function (Comment $comment) {
            CommentDeleted::dispatch($comment->id);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class)->oldest();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'comment_id');
    }

    public function getFollowableId()
    {
        return $this->user_id;
    }

    public function generateMeta(array $overrides = [])
    {
        $user = $this->user;

        return [
            'photo' => $user->profile_photo_url,
            'user' => $user->name,
            'user_path' => $user->path(),
            'date_sent' => $this->date_sent,
            ...$overrides,
        ];
    }

    public function feeds(): MorphMany
    {
        return $this->morphMany(Feed::class, 'feedable');
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return ['body'];
    }
}
