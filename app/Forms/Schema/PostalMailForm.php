<?php

namespace App\Forms\Schema;

use App\Actions\CreateFeedItem;
use App\Enums\FailureReason;
use App\Enums\SendMethod;
use App\Models\FeeMaterial;
use App\Models\PostalMail;
use App\Models\Signer;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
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
            self::methodField(),
            DatePicker::make('date_sent')->required(),
            DatePicker::make('returned_date')
                ->hidden(fn (Get $get): bool => self::hidesReturnedDate($get)),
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
     * Whether the send went out by mail or as an email request.
     */
    public static function methodField(): Radio
    {
        return Radio::make('method')
            ->label('How did you send it?')
            ->options(SendMethod::class)
            ->default(SendMethod::Mail)
            ->inline()
            ->required();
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
                ->required(fn (Get $get, ?Model $record): bool => (bool) $get('is_failed') && ! $record?->getAttribute('is_failed'))
                ->live(),
        ];
    }

    public static function isNeverReturned(FailureReason|string|null $reason): bool
    {
        return ($reason instanceof FailureReason ? $reason : FailureReason::tryFrom((string) $reason)) === FailureReason::NeverReturned;
    }

    public static function hidesReturnedDate(Get $get): bool
    {
        return (bool) $get('is_failed') && self::isNeverReturned($get('failure_reason'));
    }

    /**
     * Drop a stale reason when the send is no longer failed, and the return date when it never came back.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFailureFields(array $data): array
    {
        if (! data_get($data, 'is_failed')) {
            $data['failure_reason'] = null;
        }

        if (array_key_exists('failure_reason', $data) && self::isNeverReturned($data['failure_reason'])) {
            $data['returned_date'] = null;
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
                ->create(array_merge(self::normalizeFailureFields($data), ['signer_id' => $this->signer->id]));

            $postalMail->feeMaterials()->attach(data_get($data, 'fee_material_id'));

            CreateFeedItem::execute(feedItem: $postalMail, comment: $postalMail->comment);

            return $postalMail;
        });
    }
}
