<?php

use App\Models\Player;
use App\Services\HomepageService;

it('never shows fewer profiles than the published figure', function () {
    Player::factory()->published()->create();

    expect(app(HomepageService::class)->stats())->toBe(['profiles' => '15,785+']);
});
