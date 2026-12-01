<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MemberSummaryResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController extends Controller
{
    /**
     * Members the signed-in member can message. Only close matches are
     * returned, never a full list or a total.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:60'],
        ], ['q.min' => 'Type at least 2 characters.']);

        return MemberSummaryResource::collection(
            User::query()->messageableBy($request->user(), $data['q'])->limit(10)->get()
        );
    }
}
