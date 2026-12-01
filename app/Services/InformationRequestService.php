<?php

namespace App\Services;

use App\Enums\InformationRequestStatus;
use App\Enums\InformationRequestType;
use App\Jobs\NotifyInformationRequestersJob;
use App\Models\Category;
use App\Models\InformationRequest;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Lets members ask for missing information, combining identical requests,
 * and tells everyone who asked when editors resolve one.
 */
class InformationRequestService
{
    public const int DAILY_LIMIT = 10;

    public function openAddressRequest(Player $player): ?InformationRequest
    {
        return InformationRequest::query()->where('open_key', InformationRequest::addressKey($player->id))->first();
    }

    public function requestAddress(User $user, Player $player): InformationRequest
    {
        if (! $player->published_at?->isPast() || ! $player->is_not_deceased) {
            throw ValidationException::withMessages(['player' => "Addresses can't be requested for this player."]);
        }

        return $this->join($user, InformationRequest::addressKey($player->id), [
            'type' => InformationRequestType::Address,
            'player_id' => $player->id,
        ]);
    }

    public function requestPlayer(User $user, string $name, Category $category, ?string $teamName = null, ?string $note = null): InformationRequest
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        $listed = $this->listedPlayer($name, $category);

        if ($listed) {
            throw ValidationException::withMessages(['player_name' => "{$listed->name} is already on Knuckleball."]);
        }

        return $this->join($user, InformationRequest::playerKey($name, $category->id), [
            'type' => InformationRequestType::Player,
            'player_name' => $name,
            'category_id' => $category->id,
            'team_name' => $teamName,
        ], $note);
    }

    public function withdraw(User $user, InformationRequest $request): void
    {
        DB::transaction(function () use ($user, $request) {
            $request = InformationRequest::query()->lockForUpdate()->find($request->id);

            if (! $request?->isOpen()) {
                return;
            }

            $request->supporters()->detach($user->id);

            if ($request->supporters()->doesntExist()) {
                $request->delete();
            }
        });
    }

    public function fulfill(InformationRequest $request, ?User $by = null, ?Player $player = null): void
    {
        $this->resolve($request, [
            'status' => InformationRequestStatus::Fulfilled,
            'player_id' => $player?->id ?? $request->player_id,
        ], $by);
    }

    public function decline(InformationRequest $request, User $by, string $reason): void
    {
        $this->resolve($request, ['status' => InformationRequestStatus::Declined, 'decline_reason' => $reason], $by);
    }

    public function fulfillAddressRequests(Player $player, ?User $by = null): void
    {
        $request = $this->openAddressRequest($player);

        if ($request) {
            $this->fulfill($request, $by);
        }
    }

    private function listedPlayer(string $name, Category $category): ?Player
    {
        return Player::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->where('published_at', '<=', now())
            ->where('rejected', false)
            ->whereHas('team', fn ($query) => $query->where('category_id', $category->id))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function join(User $user, string $key, array $attributes, ?string $note = null): InformationRequest
    {
        $existing = InformationRequest::query()->where('open_key', $key)->first();

        if ($existing?->supporters()->whereKey($user->id)->exists()) {
            return $existing;
        }

        // Counts every ask, so withdrawing doesn't hand a turn back.
        if (! RateLimiter::attempt("information-requests:{$user->id}", self::DAILY_LIMIT, fn () => true, 86400)) {
            throw ValidationException::withMessages([
                'limit' => 'You can make ' . self::DAILY_LIMIT . ' requests a day. Please try again tomorrow.',
            ]);
        }

        return DB::transaction(function () use ($user, $key, $attributes, $note) {
            $request = InformationRequest::query()->createOrFirst(['open_key' => $key], [...$attributes, 'status' => InformationRequestStatus::Open]);
            $request->supporters()->syncWithoutDetaching([$user->id => ['note' => filled($note) ? trim($note) : null]]);

            return $request;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function resolve(InformationRequest $request, array $attributes, ?User $by): void
    {
        $resolved = InformationRequest::query()
            ->whereKey($request->id)
            ->open()
            ->update([...$attributes, 'open_key' => null, 'resolved_at' => now(), 'resolved_by_id' => $by?->id]);

        $request->refresh();

        if ($resolved) {
            NotifyInformationRequestersJob::dispatch($request->id)->afterCommit();
        }
    }
}
