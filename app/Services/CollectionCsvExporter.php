<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserCard;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a member's "My Collection" as CSV without loading it all into memory.
 */
class CollectionCsvExporter
{
    public const array HEADERS = [
        'Player',
        'Year',
        'Brand',
        'Set',
        'Card Number',
        'Parallel',
        'Rarity',
        'TTM Status',
        'Storage Location',
        'For Sale/Trade',
        'Asking Price',
        'Trade/Sale Note',
        'Estimated Raw Value',
        'Last Sold Graded Value',
        'Sent At',
        'Returned At',
        'Added At',
        'Item Type',
        'Story in the Ink',
    ];

    public function download(User $user): StreamedResponse
    {
        $filename = 'knuckleball-collection-' . $user->handle . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($user) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, self::HEADERS, escape: '');

            $user->userCards()
                ->with(['player', 'cardSet'])
                ->orderBy('id')
                ->lazy(500)
                ->each(fn (UserCard $card) => fputcsv($handle, $this->row($card), escape: ''));

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<int, string|null>
     */
    public function row(UserCard $card): array
    {
        return array_map(fn ($value) => $this->sanitize($value), [
            $card->displayName(),
            $card->cardSet?->year,
            $card->cardSet?->manufacturer,
            $card->cardSet?->name,
            $card->card_number,
            $card->parallel,
            $card->rarity_label,
            $card->ttm_status->label(),
            $card->storage_location,
            $card->is_for_sale_or_trade ? 'Yes' : 'No',
            $card->asking_price,
            $card->trade_sale_note,
            $card->estimated_raw_value,
            $card->last_sold_graded_value,
            $card->sent_at?->toDateString(),
            $card->returned_at?->toDateString(),
            $card->created_at?->toDateString(),
            $card->item_type->label(),
            $card->story_note,
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection in user-entered values.
     */
    private function sanitize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'" . $value : $value;
    }
}
