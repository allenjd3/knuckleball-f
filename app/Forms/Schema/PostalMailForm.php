<?php

namespace App\Forms\Schema;

use App\Actions\CreateFeedItem;
use App\Enums\FailureReason;
use App\Models\FeeMaterial;
use App\Models\PostalMail;
use App\Models\Signer;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

class PostalMailForm
{
    public function __construct(
        public Signer $signer,
    ) {}

    public static function for(Signer $signer)
    {
        return new self($signer);
    }

    public static function schema(): array
    {
        return [
            DatePicker::make('date_sent')->required(),
            DatePicker::make('returned_date'),
            Select::make('fee_material_id')
                ->label('Material')
                ->required()
                ->options(fn () => FeeMaterial::pluck('name', 'id')->toArray())
                ->preload()
                ->searchable()
                ->createOptionModalHeading('Create Item')
                ->createOptionForm([
                    TextInput::make('name'),
                ])
                ->createOptionUsing(fn (array $data) => FeeMaterial::create($data)->id),
            ...self::failureFields(),
            Textarea::make('comment')->maxLength(255),
        ];
    }

    /**
     * The failed toggle and the "What happened?" reason it reveals.
     *
     * @return array<int, Toggle|Select>
     */
    public static function failureFields(string $toggleLabel = 'Failed to return?'): array
    {
        return [
            Toggle::make('is_failed')
                ->label($toggleLabel)
                ->live(),
            Select::make('failure_reason')
                ->label('What happened?')
                ->options(FailureReason::class)
                ->visible(fn (Get $get): bool => (bool) $get('is_failed'))
                ->required(fn (Get $get): bool => (bool) $get('is_failed'))
                ->live(),
        ];
    }

    /**
     * Drop any stale reason when the send is no longer marked as failed.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withFailureReasonCleared(array $data): array
    {
        if (! data_get($data, 'is_failed')) {
            $data['failure_reason'] = null;
        }

        return $data;
    }

    public static function shouldBeVisibleFor(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->can('create', PostalMail::class);
    }

    public function using($data)
    {
        return DB::transaction(function () use ($data) {
            $postalMail = request()->user()
                ->postalMails()
                ->create(array_merge(self::withFailureReasonCleared($data), ['signer_id' => $this->signer->id]));

            $postalMail->feeMaterials()->attach(data_get($data, 'fee_material_id'));

            CreateFeedItem::execute(feedItem: $postalMail, comment: $postalMail->comment);

            return $postalMail;
        });
    }
}
