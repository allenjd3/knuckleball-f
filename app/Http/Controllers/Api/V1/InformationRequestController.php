<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePlayerRequestRequest;
use App\Http\Resources\V1\InformationRequestResource;
use App\Models\Category;
use App\Models\InformationRequest;
use App\Models\Player;
use App\Services\InformationRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InformationRequestController extends Controller
{
    public function __construct(private InformationRequestService $requests) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return InformationRequestResource::collection(
            $request->user()->informationRequests()
                ->with(['player', 'category'])
                ->withCount('supporters')
                ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")
                ->latest('information_requests.updated_at')
                ->limit(100)
                ->get()
        )->additional(['meta' => ['categories' => Category::query()->orderBy('name')->get(['id', 'name'])]]);
    }

    public function storePlayer(StorePlayerRequestRequest $request): JsonResponse
    {
        $created = $this->requests->requestPlayer(
            $request->user(),
            $request->validated('player_name'),
            Category::findOrFail($request->validated('category_id')),
            $request->validated('team_name'),
            $request->validated('note'),
        );

        return InformationRequestResource::make($created->load(['player', 'category'])->loadCount('supporters'))
            ->response()
            ->setStatusCode(201);
    }

    public function showAddress(Request $request, Player $player): JsonResponse
    {
        return $this->addressState($request, $player);
    }

    public function storeAddress(Request $request, Player $player): JsonResponse
    {
        Gate::authorize('create', InformationRequest::class);

        $this->requests->requestAddress($request->user(), $player);

        return $this->addressState($request, $player);
    }

    public function destroy(Request $request, int $informationRequest): Response
    {
        $this->requests->withdraw($request->user(), $request->user()->informationRequests()->findOrFail($informationRequest));

        return response()->noContent();
    }

    /**
     * Whether an address is listed, never the address itself.
     */
    private function addressState(Request $request, Player $player): JsonResponse
    {
        $open = $this->requests->openAddressRequest($player)?->loadCount('supporters');

        return response()->json(['data' => [
            'has_address' => (bool) $player->address(),
            'can_request' => $player->is_not_deceased && (bool) $player->published_at?->isPast() && $request->user()->can('create', InformationRequest::class),
            'request_id' => $open?->id,
            'supporters_count' => $open?->supporters_count ?? 0,
            'requested_by_me' => (bool) $open?->supporters()->whereKey($request->user()->id)->exists(),
        ]]);
    }
}
