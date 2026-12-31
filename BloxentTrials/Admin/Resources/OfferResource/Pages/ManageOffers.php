<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Admin\Resources\OfferResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentTrials\Admin\Resources\OfferResource;

class ManageOffers extends ManageRecords
{
    protected static string $resource = OfferResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New offer')];
    }
}
