<?php

use App\Enums\FailureReason;
use App\Jobs\GenerateReturnCard;
use App\Livewire\FeedComposer;
use App\Models\PostalMail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('queues one share card when logging a return', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();
    Queue::fake();

    Livewire::actingAs($postalMail->user)
        ->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'returned_date' => now()->format('Y-m-d'),
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh()->returned_date)->not->toBeNull();

    Queue::assertPushedTimes(GenerateReturnCard::class, 1);
});

it('logs a failed return with its reason', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($postalMail->user)
        ->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
            'returned_date' => now()->subDay()->format('Y-m-d'),
        ])
        ->assertHasNoActionErrors()
        ->assertSet('shareOpen', false)
        ->assertDispatched('feed-updated');

    expect($postalMail->fresh())
        ->is_failed->toBeTrue()
        ->failure_reason->toBe(FailureReason::ReturnToSender)
        ->returned_date->not->toBeNull();
});

it('logs a never returned failure without a return date', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($postalMail->user)
        ->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::NeverReturned->value,
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh())
        ->is_failed->toBeTrue()
        ->failure_reason->toBe(FailureReason::NeverReturned)
        ->returned_date->toBeNull();
});

it('requires a reason when logging a failed return', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($postalMail->user)
        ->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => null,
        ])
        ->assertHasActionErrors(['failure_reason' => 'required']);

    expect($postalMail->fresh()->is_failed)->toBeFalse();
});

it('requires a return date when logging a successful return', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($postalMail->user)
        ->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'returned_date' => null,
        ])
        ->assertHasActionErrors(['returned_date' => 'required']);
});
