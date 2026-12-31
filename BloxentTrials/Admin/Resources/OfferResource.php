<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Admin\Resources;

use App\Models\Plan;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;
use Paymenter\Extensions\Others\BloxentTrials\Models\Take;

class OfferResource extends Resource
{
    protected static ?string $model = Offer::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-timer-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Trials';

    protected static ?string $modelLabel = 'offer';

    protected static ?string $slug = 'bloxent-trials-offers';

    public static function form(Schema $schema): Schema
    {
        $number = fn (string $name, string $label, int $least = 0, int $most = 100000) => TextInput::make($name)->label($label)->integer()->minValue($least)->maxValue($most);

        return $schema->columns(1)->components([
            Section::make('What')->columns(2)->schema([
                Select::make('product_id')->label('Product')->options(fn () => Product::orderBy('name')->pluck('name', 'id'))->searchable()->required()->live()->afterStateUpdated(fn (Set $set, $state) => $set('plan_id', Plan::where('priceable_type', Product::class)->where('priceable_id', $state)->orderBy('sort')->value('id'))),
                Select::make('plan_id')->label('Plan when it is kept')->options(fn (Get $get) => Plan::where('priceable_type', Product::class)->where('priceable_id', $get('product_id'))->orderBy('sort')->pluck('name', 'id'))->required()->rule(fn (Get $get) => fn ($name, $value, $fail) => Plan::where('priceable_type', Product::class)->where('priceable_id', $get('product_id'))->whereKey($value)->exists() || $fail('This plan belongs to another product.')),
                Select::make('kind')->options(Offer::KINDS)->default('trial')->required()->live()->selectablePlaceholder(false)->columnSpanFull(),
                $number('hours', 'Hours it runs', 1, 8784)->required()->default(72)->helperText('72 are three days, 168 a week.'),
                $number('keep_days', 'Days everything stays after it was stopped', 0, 365)->required()->default(3)->helperText('Then it is deleted.'),
                $number('renew_hours', 'Can be renewed in the last hours', 1, 8784)->default(24)->required(fn (Get $get): bool => $get('kind') === 'free')->visible(fn (Get $get): bool => $get('kind') === 'free'),
            ]),
            Section::make('Who')->columns(2)->schema([
                Select::make('for')->label('For whom')->options(Offer::FOR)->default('all')->required()->selectablePlaceholder(false),
                $number('account_days', 'Account at least this many days old')->required()->default(0),
                $number('per_person', 'For each person')->required()->default(1)->helperText('Given away: at the same time. Trial: ever. 0 is no limit.'),
                $number('per_net', 'People from one connection in 30 days')->required()->default(1)->helperText('Families and dormitories share one. 0 is no limit.'),
                $number('per_day', 'New ones each day', 1)->placeholder('No limit'),
                $number('at_once', 'At the same time in all', 1)->placeholder('No limit'),
            ]),
            Section::make('Where')->columns(3)->schema([
                Toggle::make('is_active')->label('On')->default(true),
                Toggle::make('is_hidden')->label('Only with the link')->default(false),
                TextInput::make('sort')->label('Order')->integer()->default(0)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->modifyQueryUsing(fn ($query) => $query->with(['product', 'plan'])->withCount(['takes', 'takes as open_count' => fn ($q) => $q->whereIn('state', Take::OPEN), 'takes as kept_count' => fn ($q) => $q->where('state', 'kept')]))
            ->columns([
                TextColumn::make('product.name')->description(fn (Offer $record): ?string => $record->plan?->name),
                TextColumn::make('kind')->formatStateUsing(fn (string $state): string => $state === 'free' ? 'Given away' : 'Trial'),
                TextColumn::make('hours')->label('Time')->formatStateUsing(fn (Offer $record): string => $record->long()),
                TextColumn::make('open_count')->label('Now'),
                TextColumn::make('takes_count')->label('In all'),
                TextColumn::make('kept_count')->label('Kept')->description(fn (Offer $record): ?string => $record->takes_count ? round($record->kept_count / $record->takes_count * 100).'%' : null),
                ToggleColumn::make('is_active')->label('On')->disabled(fn (Offer $record): bool => ! auth()->user()->can('update', $record)),
            ])
            ->recordActions([
                \Filament\Actions\Action::make('link')->label('Link')->url(fn (Offer $record): string => route('bxtrials.start', $record))->openUrlInNewTab(),
                EditAction::make(), DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => OfferResource\Pages\ManageOffers::route('/')];
    }
}
