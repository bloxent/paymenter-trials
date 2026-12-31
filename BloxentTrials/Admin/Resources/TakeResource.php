<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Admin\Resources;

use App\Admin\Resources\ServiceResource;
use App\Admin\Resources\UserResource;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentTrials\Keeper;
use Paymenter\Extensions\Others\BloxentTrials\Models\Take;

class TakeResource extends Resource
{
    protected static ?string $model = Take::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-hourglass-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Trials';

    protected static ?string $modelLabel = 'trial';

    protected static ?string $slug = 'bloxent-trials';

    public static function table(Table $table): Table
    {
        $open = fn (Take $record): bool => in_array($record->state, Take::OPEN, true) && $record->service !== null;

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'service.product', 'offer']))
            ->columns([
                TextColumn::make('user.email')->label('Customer')->searchable()->placeholder('Deleted')->url(fn (Take $record): ?string => $record->user ? UserResource::getUrl('edit', ['record' => $record->user_id]) : null),
                TextColumn::make('service_id')->label('Service')->formatStateUsing(fn (Take $record): string => $record->service?->label ?? "#$record->service_id")->url(fn (Take $record): ?string => $record->service ? ServiceResource::getUrl('edit', ['record' => $record->service_id]) : null),
                TextColumn::make('state')->formatStateUsing(fn (string $state): string => Take::STATES[$state] ?? $state)->color(fn (string $state): string => ['runs' => 'success', 'kept' => 'success', 'stopped' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('ends_at')->label('Until')->dateTime()->sortable()->description(fn (Take $record): ?string => $record->renewed ? "renewed $record->renewed times" : null),
                TextColumn::make('created_at')->label('Since')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('state')->options(Take::STATES)->multiple(), SelectFilter::make('offer_id')->label('Offer')->relationship('offer.product', 'name')])
            ->recordActions([
                Action::make('longer')->label('More time')->authorize('update')->visible($open)->schema([TextInput::make('hours')->integer()->required()->default(24)->minValue(1)->maxValue(8784)])->action(fn (Take $record, array $data) => Keeper::longer($record, (int) $data['hours'])),
                Action::make('end')->label('End')->color('danger')->authorize('update')->visible($open)->requiresConfirmation()->modalDescription('The server is deleted with everything in it.')->action(fn (Take $record) => Keeper::end($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => TakeResource\Pages\ListTakes::route('/')];
    }
}
