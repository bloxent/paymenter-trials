{{-- One trial: how long it goes on, and what can be done. $page: on a page of ours, where the keys work. --}}
@use('App\Classes\Price')
@php $service = $take->service; $runs = $take->state === 'runs'; @endphp
<div class="bx-row is-apart">
    <div class="min-w-0"><p><a class="bx-link" href="{{ route('services.show', $service) }}" wire:navigate>{{ $service->label }}</a></p>
        <p class="bx-quiet bx-row" style="gap: 0 .5rem"><span class="bx-state {{ $runs ? 'is-good' : '' }}">{{ __('bxtrials::t.state_'.$take->state) }}</span> {{ __($runs ? 'bxtrials::t.until' : 'bxtrials::t.stays', ['when' => ($runs ? $take->ends_at : $take->dies())->isoFormat('LLL')]) }}</p>
    </div>
    @if ($page)
        <div class="bx-row">
            @if ($take->renewable()) <x-button.primary wire:click="renew({{ $take->id }})" wire:loading.attr="disabled">{{ __('bxtrials::t.renew') }}</x-button.primary> @endif
            @if ($take->keepable())
                @if ($take->kind === 'free') <x-button.secondary wire:click="keep({{ $take->id }})" wire:loading.attr="disabled">{{ __('bxtrials::t.keep', ['price' => (string) $service->formattedPrice]) }}</x-button.secondary>
                @else <x-button.primary wire:click="keep({{ $take->id }})" wire:loading.attr="disabled">{{ __('bxtrials::t.keep', ['price' => (string) $service->formattedPrice]) }}</x-button.primary> @endif
            @endif
            <button type="button" class="bx-link" wire:click="end({{ $take->id }})" wire:confirm="{{ __('bxtrials::t.sure') }}">{{ __('bxtrials::t.end') }}</button>
        </div>
    @else <a class="bx-link" href="{{ route('bxtrials.mine') }}" wire:navigate>{{ __('bxtrials::t.'.($take->kind === 'free' ? 'renew' : 'keep_it')) }}</a> @endif
</div>
