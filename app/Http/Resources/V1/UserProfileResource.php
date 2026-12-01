<?php

namespace App\Http\Resources\V1;

use App\Enums\MessagePrivacy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The authenticated member, including Pro entitlement state for the app.
 *
 * @mixin User
 */
class UserProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'slug' => $this->slug,
            'email' => $this->email,
            'profile_photo_url' => $this->profile_photo_url,
            'profile_url' => $this->path(),
            'is_pro' => $this->isPro(),
            'pro_expires_at' => $this->pro_expires_at?->toIso8601String(),
            'free_scan_limit' => (int) config('knuckleball.pro.free_scan_limit'),
            'remaining_free_scans' => $this->remainingFreeScans(),
            'revenuecat_app_user_id' => $this->revenueCatAppUserId(),
            'email_verified' => $this->hasVerifiedEmail(),
            'message_privacy' => ($this->message_privacy ?? MessagePrivacy::Everyone)->value,
            'has_push_token' => filled($this->expo_push_token),
        ];
    }
}
