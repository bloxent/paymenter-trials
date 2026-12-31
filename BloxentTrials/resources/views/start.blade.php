<div class="bx bx-page">
    @include('bxtrials::kit')
    <form class="bx-two" style="--bx-side: 24rem" wire:submit="checkout">
        <div class="bx-stack">
            <h1 class="bx-title">{{ $product->name }}</h1>
            @include('bxtrials::art', ['wide' => '5 / 2'])
            @if ($no)
                <section class="bx-box bx-stack"><p>{{ __('bxtrials::t.'.$no->getMessage(), $no->with) }}</p>
                    @if ($no->getMessage() === 'verify') <a class="bx-link" href="{{ route('verification.notice') }}" wire:navigate>{{ __('bxtrials::t.verify_now') }}</a>
                    @elseif (in_array($no->getMessage(), ['have_it', 'had_it'])) <a class="bx-link" href="{{ route('bxtrials.mine') }}" wire:navigate>{{ __('bxtrials::t.mine') }}</a> @endif
                </section>
            @else
                @php
                    $asked = $product->configOptions->filter(fn ($one) => in_array($one->type, ['text', 'number']) || $this->allowed($one)->count() > ($one->type === 'checkbox' ? 0 : 1)); $config = $this->getCheckoutConfig();
                @endphp
                @if ($asked->isNotEmpty() || $config)
                    <section class="bx-box bx-stack">
                        @foreach ($asked as $one)
                            <x-form.configoption :config="$one" :name="'configOptions.'.$one->id" :showPriceTag="false" :plan="$plan">
                                @foreach ($one->type === 'select' ? $this->allowed($one) : [] as $value) <option value="{{ $value->id }}">{{ $value->name }}</option> @endforeach
                                @foreach ($one->type === 'radio' ? $this->allowed($one) : [] as $value) <label class="bx-row" style="gap: .5rem"><input type="radio" name="option-{{ $one->id }}" wire:model="configOptions.{{ $one->id }}" value="{{ $value->id }}"> {{ $value->name }}</label> @endforeach
                            </x-form.configoption>
                        @endforeach
                        @foreach ($config as $one)
                            @php $one = (object) $one; @endphp
                            <x-form.configoption :config="$one" :name="'checkoutConfig.'.$one->name">
                                @foreach ($one->type === 'select' ? $one->options : [] as $value => $name) <option value="{{ $value }}">{{ $name }}</option> @endforeach
                                @foreach ($one->type === 'radio' ? $one->options : [] as $value => $name) <label class="bx-row" style="gap: .5rem"><input type="radio" name="answer-{{ $one->name }}" wire:model.live="checkoutConfig.{{ $one->name }}" value="{{ $value }}"> {{ $name }}</label> @endforeach
                            </x-form.configoption>
                        @endforeach
                    </section>
                @endif
                @if ($product->description) <section class="bx-box bx-prose">{!! $product->description !!}</section> @endif
            @endif
        </div>
        <section class="bx-box bx-stack">
            <h2 class="bx-head">{{ __($offer->kind === 'free' ? 'bxtrials::t.for_free' : 'bxtrials::t.for_trial', ['time' => $offer->long()]) }}</h2>
            <ul class="bx-stack is-close">
                <li>{{ __('bxtrials::t.no_card') }}</li>
                <li>{{ __($offer->kind === 'free' ? 'bxtrials::t.how_free' : 'bxtrials::t.how_trial') }}</li>
                @if ($offer->keep_days) <li>{{ __('bxtrials::t.how_long', ['time' => \Paymenter\Extensions\Others\BloxentTrials\Models\Offer::said($offer->keep_days * 24)]) }}</li> @endif
                @if ($offer->kind === 'trial' && $plan->type !== 'free' && ($price = $plan->price())->available) <li>{{ __('bxtrials::t.then', ['price' => (string) $price]) }}</li> @endif
            </ul>
            @if (! $no)
                @if (config('settings.tos')) <x-form.checkbox wire:model="tos" name="tos">{{ __('product.tos') }} <a class="bx-link" href="{{ config('settings.tos') }}" target="_blank" rel="noopener">{{ __('product.tos_link') }}</a></x-form.checkbox> @endif
                <x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxtrials::t.start') }}</x-button.primary>
            @endif
        </section>
    </form>
</div>
