<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MessagePrivacy;
use App\Enums\MessageReportReason;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MemberSummaryResource;
use App\Models\Conversation;
use App\Models\User;
use App\Services\MessageSafetyService;
use App\Services\MessagingModerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MessageSafetyController extends Controller
{
    public function __construct(private MessageSafetyService $safety) {}

    public function blocked(Request $request): AnonymousResourceCollection
    {
        return MemberSummaryResource::collection($request->user()->blockedUsers()->orderBy('name')->get());
    }

    public function block(Request $request, User $member): Response
    {
        $this->safety->block($request->user(), $member);

        return response()->noContent();
    }

    public function unblock(Request $request, User $member): Response
    {
        $this->safety->unblock($request->user(), $member);

        return response()->noContent();
    }

    public function report(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $data = $request->validate([
            'reason' => ['required', Rule::enum(MessageReportReason::class)->except([MessageReportReason::Automatic])],
            'details' => ['nullable', 'string', 'max:1000'],
            'block' => ['nullable', 'boolean'],
        ], ['reason.required' => 'Choose a reason.']);

        $report = $this->safety->report($conversation, $request->user(), MessageReportReason::from($data['reason']), $data['details'] ?? null);

        if ($request->boolean('block') && $report->reportedUser) {
            $this->safety->block($request->user(), $report->reportedUser);
        }

        return response()->json(['data' => ['id' => $report->id]], 201);
    }

    public function acceptRules(Request $request, MessagingModerator $moderator): Response
    {
        $moderator->acceptRules($request->user());

        return response()->noContent();
    }

    public function updatePrivacy(Request $request): JsonResponse
    {
        $data = $request->validate(['message_privacy' => ['required', Rule::enum(MessagePrivacy::class)]]);

        $this->safety->updatePrivacy($request->user(), MessagePrivacy::from($data['message_privacy']));

        return response()->json(['data' => ['message_privacy' => $data['message_privacy']]]);
    }
}
