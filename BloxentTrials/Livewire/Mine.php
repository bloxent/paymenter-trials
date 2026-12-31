<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\BloxentTrials\Keeper;
use Paymenter\Extensions\Others\BloxentTrials\Models\Take;
use Paymenter\Extensions\Others\BloxentTrials\Refused;

class Mine extends Component
{
    public function renew(int $id): void
    {
        try {
            Keeper::renew($this->own($id));
            $this->notify(__('bxtrials::t.renewed'));
        } catch (Refused $no) {
            $this->notify(__('bxtrials::t.'.$no->getMessage(), $no->with), 'error');
        }
    }

    public function keep(int $id)
    {
        try {
            return $this->redirect(route('invoices.show', [Keeper::keep($this->own($id)), 'pay' => true]), true);
        } catch (Refused $no) {
            $this->notify(__('bxtrials::t.'.$no->getMessage(), $no->with), 'error');
        }
    }

    public function end(int $id): void
    {
        Keeper::end($this->own($id));
        $this->notify(__('bxtrials::t.ended'));
    }

    private function own(int $id): Take
    {
        return Take::where('user_id', Auth::id())->findOrFail($id);
    }

    public function render()
    {
        return view('bxtrials::mine', [
            'takes' => Take::open(Auth::user()),
            'old' => Take::where('user_id', Auth::id())->whereNotIn('state', Take::OPEN)->with('service.product')->latest('id')->limit(20)->get(),
        ])->layoutData(['title' => __('bxtrials::t.mine'), 'sidebar' => true]);
    }
}
