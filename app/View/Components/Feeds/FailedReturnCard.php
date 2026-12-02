<?php

namespace App\View\Components\Feeds;

use App\Enums\FailureReason;
use App\Models\Feed;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class FailedReturnCard extends Component
{
    public string $photo;
    public string $user;
    public string $userPath;
    public string $player;
    public string $playerPath;
    public ?string $dateSent;
    public ?string $dateReturned;
    public ?string $category;
    public string $statusLabel;

    /** @var array<int, string> */
    public array $cardPhotos;
    public ?string $heroPhoto;

    public function __construct(public Feed $feed)
    {
        $this->photo = data_get($feed->meta, 'photo', '');
        $this->user = data_get($feed->meta, 'user', '');
        $this->userPath = data_get($feed->meta, 'user_path', '');
        $this->player = data_get($feed->meta, 'player', '');
        $this->playerPath = data_get($feed->meta, 'player_path', '');
        $this->dateSent = data_get($feed->meta, 'date_sent')
            ? Carbon::parse(data_get($feed->meta, 'date_sent'))->format('M j, Y')
            : null;
        $this->dateReturned = data_get($feed->meta, 'date_returned')
            ? Carbon::parse(data_get($feed->meta, 'date_returned'))->format('M j, Y')
            : null;
        $this->category = data_get($feed->meta, 'category');
        $this->statusLabel = FailureReason::tryFrom((string) data_get($feed->meta, 'failure_reason'))?->getLabel() ?? 'Failed';
        $this->cardPhotos = data_get($feed->meta, 'card_photos', []);
        $this->heroPhoto = $this->cardPhotos[0] ?? null;
    }

    public function render(): View|Closure|string
    {
        return view('components.feeds.failed-return-card');
    }
}
