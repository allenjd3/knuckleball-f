<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SetGoalType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreChecklistItemRequest;
use App\Http\Requests\Api\V1\TrackSetRequest;
use App\Http\Resources\V1\CardSetResource;
use App\Http\Resources\V1\SetChecklistItemResource;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\UserTrackedSet;
use App\Services\SetProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SetController extends Controller
{
    /**
     * Browse the catalog, or `?mine=1` for the sets the member tracks (with progress).
     */
    public function index(Request $request, SetProgressService $progress): AnonymousResourceCollection|JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'year' => ['nullable', 'integer'],
            'sport' => ['nullable', 'string', 'max:40'],
            'mine' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('mine')) {
            return response()->json([
                'data' => $progress->trackedSetsFor($request->user())->map(fn (array $row) => [
                    ...CardSetResource::make($row['set'])->resolve($request),
                    'tracking' => [
                        'goal_type' => $row['tracked']->goal_type->value,
                        'is_public' => $row['tracked']->is_public,
                    ],
                    'progress' => $row['progress']->toArray(),
                ]),
            ]);
        }

        $sets = CardSet::query()
            ->trackable()
            ->withCount(['checklistItems', 'trackers'])
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('manufacturer', 'like', "%{$term}%")))
            ->when($filters['year'] ?? null, fn ($query, $year) => $query->where('year', $year))
            ->when($filters['sport'] ?? null, fn ($query, $sport) => $query->where('sport', $sport))
            ->orderByDesc('trackers_count')
            ->orderByDesc('year')
            ->paginate(30);

        return CardSetResource::collection($sets);
    }

    public function show(Request $request, CardSet $set, SetProgressService $progress): JsonResponse
    {
        Gate::authorize('view', $set);

        $tracked = UserTrackedSet::where('user_id', $request->user()->id)->where('card_set_id', $set->id)->first();
        $setProgress = $progress->progressFor($request->user(), $set, $tracked?->goal_type ?? SetGoalType::SignedTtm);

        return response()->json([
            'data' => [
                ...CardSetResource::make($set->loadCount('trackers'))->resolve($request),
                'tracking' => $tracked ? ['goal_type' => $tracked->goal_type->value, 'is_public' => $tracked->is_public] : null,
                'can_contribute' => $request->user()->can('contribute', $set),
                'progress' => $setProgress->toArray(withSlots: true),
            ],
        ]);
    }

    public function track(TrackSetRequest $request, CardSet $set): JsonResponse
    {
        $tracked = UserTrackedSet::updateOrCreate(
            ['user_id' => $request->user()->id, 'card_set_id' => $set->id],
            [
                'goal_type' => $request->input('goal_type', SetGoalType::SignedTtm->value),
                'is_public' => $request->boolean('is_public', true),
            ],
        );

        return response()->json([
            'data' => ['card_set_id' => $set->id, 'goal_type' => $tracked->goal_type->value, 'is_public' => $tracked->is_public],
        ], $tracked->wasRecentlyCreated ? 201 : 200);
    }

    public function untrack(Request $request, CardSet $set): Response
    {
        UserTrackedSet::where('user_id', $request->user()->id)->where('card_set_id', $set->id)->delete();

        return response()->noContent();
    }

    /**
     * Clone a set template (and its checklist) into a set the member owns.
     */
    public function duplicate(Request $request, CardSet $set): JsonResponse
    {
        Gate::authorize('duplicate', $set);

        $user = $request->user();

        $copy = DB::transaction(function () use ($set, $user) {
            $copy = CardSet::create([
                'user_id' => $user->id,
                'name' => $set->name . ' (Copy)',
                'year' => $set->year,
                'manufacturer' => $set->manufacturer,
                'total_card_count' => $set->total_card_count,
                'description' => $set->description,
                'sport' => $set->sport,
                'is_public' => false,
            ]);

            $now = now();
            $set->checklistItems()->orderBy('id')->chunk(500, fn ($items) => SetChecklistItem::insert(
                $items->map(fn (SetChecklistItem $item) => [
                    'card_set_id' => $copy->id,
                    'card_number' => $item->card_number,
                    'player_id' => $item->player_id,
                    'player_name_raw' => $item->player_name_raw,
                    'parallel' => $item->parallel,
                    'contributed_by_user_id' => $user->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all()
            ));

            UserTrackedSet::create(['user_id' => $user->id, 'card_set_id' => $copy->id, 'goal_type' => SetGoalType::SignedTtm]);

            return $copy;
        });

        return CardSetResource::make($copy->loadCount('checklistItems'))->response()->setStatusCode(201);
    }

    public function storeChecklistItem(StoreChecklistItemRequest $request, CardSet $set): JsonResponse
    {
        $player = $request->filled('player_id') ? Player::find($request->integer('player_id')) : null;

        $item = $set->checklistItems()->create([
            'card_number' => $request->string('card_number')->trim()->toString(),
            'parallel' => $request->input('parallel') ?: 'Base',
            'player_id' => $player?->id,
            'player_name_raw' => $player?->name ?? $request->string('player_name')->trim()->toString(),
            'contributed_by_user_id' => $request->user()->id,
        ]);

        return SetChecklistItemResource::make($item->load('player'))->response()->setStatusCode(201);
    }
}
