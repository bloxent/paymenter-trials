<div class="bx bx-page">
    @include('bxtrials::kit')
    <header class="bx-text bx-stack is-close"><h1 class="bx-title">{{ __('bxtrials::t.try_title') }}</h1><p class="bx-quiet">{{ __('bxtrials::t.try_text') }}</p></header>
    @if ($offers->isEmpty()) <section class="bx-box"><p class="bx-quiet">{{ __('bxtrials::t.none') }}</p></section> @endif
    <ul class="bx-grid">
        @foreach ($offers as $one)
            <li class="bx-box bx-stack" wire:key="offer-{{ $one->id }}">
                @include('bxtrials::art', ['product' => $one->product])
                <div class="bx-stack is-close" style="flex: 1"><h2 class="bx-head">{{ $one->product->name }}</h2>
                    <p>{{ __($one->kind === 'free' ? 'bxtrials::t.for_free' : 'bxtrials::t.for_trial', ['time' => $one->long()]) }}</p>
                    @if ($one->kind === 'trial' && $one->plan->type !== 'free' && ($price = $one->plan->price())->available) <p class="bx-quiet">{{ __('bxtrials::t.then', ['price' => (string) $price]) }}</p> @endif
                </div>
                <a href="{{ route('bxtrials.start', $one) }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxtrials::t.'.($one->kind === 'free' ? 'get' : 'try')) }}</x-button.primary></a>
            </li>
        @endforeach
    </ul>
</div>
