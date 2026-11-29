<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PackVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePackItemRequest;
use App\Http\Resources\V1\PackItemResource;
use App\Http\Resources\V1\PackResource;
use App\Models\Pack;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PackController extends Controller
{
    /**
     * `scope=mine` (default) lists the member's packs; `scope=browse` lists
     * public and collaborative packs from the community.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['mine', 'browse'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $packs = Pack::query()
            ->with('user')
            ->withCount(['players', 'items'])
            ->when(($filters['scope'] ?? 'mine') === 'mine',
                fn ($query) => $query->where('user_id', $request->user()->id),
                fn ($query) => $query->whereIn('visibility', [PackVisibility::Public->value, PackVisibility::Collaborative->value]))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', "%{$term}%"))
            ->latest()
            ->paginate(30);

        return PackResource::collection($packs);
    }

    public function show(Request $request, Pack $pack): PackResource
    {
        abort_unless($pack->isViewableBy($request->user()), 404);

        return PackResource::make($pack->load(['user', 'players.media', 'items.player.media', 'items.cardSet', 'items.addedBy'])->loadCount(['players', 'items']));
    }

    public function copy(Request $request, Pack $pack): JsonResponse
    {
        Gate::authorize('copy', $pack);

        $copy = $pack->load(['players', 'items'])->copyFor($request->user());

        return PackResource::make($copy->load('user')->loadCount(['players', 'items']))->response()->setStatusCode(201);
    }

    public function storeItem(StorePackItemRequest $request, Pack $pack): JsonResponse
    {
        $item = $pack->items()->create([
            ...$request->safe()->only(['player_id', 'card_set_id', 'card_number', 'notes']),
            'added_by_user_id' => $request->user()->id,
        ]);

        if ($item->player_id && ! $item->card_set_id) {
            $pack->addPlayer(Player::findOrFail($item->player_id), $item->notes);
        }

        return PackItemResource::make($item->load(['player.media', 'cardSet', 'addedBy']))->response()->setStatusCode(201);
    }
}
