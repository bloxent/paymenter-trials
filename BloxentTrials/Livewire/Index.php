<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Livewire;

use App\Livewire\Component;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;

/** Everything that can be tried. */
class Index extends Component
{
    public function render()
    {
        return view('bxtrials::index', ['offers' => Offer::shown()])->layoutData(['title' => __('bxtrials::t.try_it')]);
    }
}
