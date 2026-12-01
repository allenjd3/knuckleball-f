<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddUserCard;
use App\Enums\CollectionItemType;
use App\Enums\SetGoalType;
use App\Enums\TtmStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserCardRequest;
use App\Http\Requests\Api\V1\UpdateUserCardRequest;
use App\Http\Resources\V1\UserCardResource;
use App\Models\CardSet;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardCatalogMatcher;
use App\Services\CardIntelligence\Data\RecognizedCard;
use App\Services\CollectionCsvExporter;
use App\Services\DuplicateCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CollectionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'item_type' => ['nullable', Rule::enum(CollectionItemType::class)],
            'ttm_status' => ['nullable', Rule::enum(TtmStatus::class)],
            'card_set_id' => ['nullable', 'integer'],
            'player_id' => ['nullable', 'integer'],
            'storage_location' => ['nullable', 'string', 'max:120'],
            'is_for_sale_or_trade' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $cards = $request->user()->userCards()
            ->with(['player.media', 'cardSet'])
            ->when($filters['item_type'] ?? null, fn ($query, $type) => $query->where('item_type', $type))
            ->when($filters['ttm_status'] ?? null, fn ($query, $status) => $query->where('ttm_status', $status))
            ->when($filters['card_set_id'] ?? null, fn ($query, $setId) => $query->where('card_set_id', $setId))
            ->when($filters['player_id'] ?? null, fn ($query, $playerId) => $query->where('player_id', $playerId))
            ->when($filters['storage_location'] ?? null, fn ($query, $location) => $query->where('storage_location', $location))
            ->when($request->has('is_for_sale_or_trade'), fn ($query) => $query->where('is_for_sale_or_trade', $request->boolean('is_for_sale_or_trade')))
            ->when($request->has('is_featured'), fn ($query) => $query->where('is_featured', $request->boolean('is_featured')))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(fn ($q) => $q
                ->where('player_name_raw', 'like', "%{$term}%")
                ->orWhereHas('player', fn ($p) => $p->where('name', 'like', "%{$term}%"))))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 50);

        return UserCardResource::collection($cards)->additional([
            'meta' => [
                'storage_locations' => $request->user()->userCards()
                    ->whereNotNull('storage_location')
                    ->distinct()
                    ->orderBy('storage_location')
                    ->pluck('storage_location'),
            ],
        ]);
    }

    public function store(StoreUserCardRequest $request, AddUserCard $addUserCard): UserCardResource
    {
        $user = $request->user();
        $data = $request->validated();

        if (isset($data['card_set_id'])) {
            Gate::authorize('view', CardSet::findOrFail($data['card_set_id']));
        }

        $card = $addUserCard->execute($user, [
            ...$data,
            'auto_add_to_set' => $request->boolean('auto_add_to_set', true),
            'front_image_path' => $this->storeImage($request->file('front_image'), $user->id),
            'back_image_path' => $this->storeImage($request->file('back_image'), $user->id),
        ]);

        return UserCardResource::make($card->load(['player.media', 'cardSet']));
    }

    public function show(Request $request, UserCard $card): UserCardResource
    {
        Gate::authorize('view', $card);

        return UserCardResource::make($card->load(['player.media', 'cardSet']));
    }

    public function update(UpdateUserCardRequest $request, UserCard $card, CardCatalogMatcher $matcher): UserCardResource
    {
        if ($request->filled('card_set_id')) {
            Gate::authorize('view', CardSet::findOrFail($request->integer('card_set_id')));
        }

        $data = collect($request->validated())->except([
            'ttm_status', 'front_image', 'back_image', 'player_name', 'set_name', 'year', 'brand', 'sport',
        ])->all();

        foreach (['front_image' => 'front_image_path', 'back_image' => 'back_image_path'] as $input => $column) {
            if ($request->hasFile($input)) {
                $data[$column] = $this->storeImage($request->file($input), $card->user_id);
            }
        }

        if (array_key_exists('parallel', $data)) {
            $data['parallel'] = $data['parallel'] ?: 'Base';
        }

        DB::transaction(function () use ($request, $card, $matcher, $data) {
            $card->fill([...$data, ...$this->correctedIdentity($request, $card, $matcher)]);

            if ($card->isDirty(['player_name_raw', 'card_set_id', 'card_number', 'parallel'])) {
                foreach (['estimated_raw_value', 'last_sold_graded_value'] as $value) {
                    if (! $request->has($value)) {
                        $card->{$value} = null;
                    }
                }
            }

            $isInNewSlot = $card->isDirty(['card_set_id', 'card_number', 'parallel']);
            $card->save();

            if ($isInNewSlot) {
                $this->fileIntoSet($card->load(['player', 'cardSet']), $request->user(), $matcher);
            }

            if ($request->filled('ttm_status')) {
                $card->transitionTo(TtmStatus::from($request->input('ttm_status')));
            }
        });

        return UserCardResource::make($card->fresh()->load(['player.media', 'cardSet']));
    }

    public function destroy(Request $request, UserCard $card): Response
    {
        Gate::authorize('delete', $card);

        $card->delete();

        return response()->noContent();
    }

    public function duplicates(Request $request, DuplicateCardService $duplicates): JsonResponse
    {
        return response()->json([
            'data' => $duplicates->groupsFor($request->user())->map(fn (array $group) => [
                'keep' => UserCardResource::make($group['keep'])->resolve($request),
                'spares' => UserCardResource::collection($group['spares'])->resolve($request),
            ]),
        ]);
    }

    public function listDuplicates(Request $request, DuplicateCardService $duplicates): JsonResponse
    {
        return response()->json(['listed' => $duplicates->listSparesForTrade($request->user())]);
    }

    public function export(Request $request, CollectionCsvExporter $exporter): StreamedResponse
    {
        return $exporter->download($request->user());
    }

    /**
     * The player and set a member typed, matched to the catalog. Corrections
     * move this card to another set; they never rewrite the shared one.
     *
     * @return array<string, int|string|null>
     */
    private function correctedIdentity(UpdateUserCardRequest $request, UserCard $card, CardCatalogMatcher $matcher): array
    {
        $identity = [];

        if ($request->has('player_name')) {
            $identity['player_name_raw'] = $request->input('player_name');
            $identity['player_id'] = $matcher->matchPlayer($request->input('player_name'))?->id;
        }

        if ($request->hasAny(['set_name', 'year', 'brand', 'sport'])) {
            $set = $card->cardSet;
            $year = $request->has('year') ? $request->input('year') : $set?->year;

            $identity['card_set_id'] = $matcher->resolveSet(new RecognizedCard(
                playerName: $request->input('player_name', $card->player_name_raw),
                year: $year !== null ? (int) $year : null,
                brand: $request->has('brand') ? $request->input('brand') : $set?->manufacturer,
                setName: $request->has('set_name') ? $request->input('set_name') : $set?->name,
                provider: 'manual',
                sport: $request->has('sport') ? $request->input('sport') : $set?->sport,
            ), $request->user())?->id;
        }

        return $identity;
    }

    private function fileIntoSet(UserCard $card, User $user, CardCatalogMatcher $matcher): void
    {
        $set = $card->cardSet;

        if (! $set) {
            return;
        }

        if (filled($card->card_number) && $user->can('contribute', $set)) {
            $matcher->ensureChecklistSlot($set, $card->card_number, $card->parallel ?? 'Base', $card->player, $card->player_name_raw, $user);
        }

        UserTrackedSet::firstOrCreate(
            ['user_id' => $user->id, 'card_set_id' => $set->id],
            ['goal_type' => SetGoalType::SignedTtm],
        );
    }

    private function storeImage(?UploadedFile $file, int $userId): ?string
    {
        if (! $file) {
            return null;
        }

        return Storage::disk(config('knuckleball.card_images.disk'))
            ->putFile(config('knuckleball.card_images.directory') . '/' . $userId, $file) ?: null;
    }
}
