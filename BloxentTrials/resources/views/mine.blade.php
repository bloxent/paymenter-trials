<div class="bx bx-page">
    @include('bxtrials::kit')
    <h1 class="bx-title">{{ __('bxtrials::t.mine') }}</h1>
    <section class="bx-box">
        @if ($takes->isEmpty()) <p class="bx-quiet">{{ __('bxtrials::t.none_mine') }} <a class="bx-link" href="{{ route('bxtrials.index') }}" wire:navigate>{{ __('bxtrials::t.try_it') }}</a></p>
        @else <ul class="bx-list">@foreach ($takes as $take) <li wire:key="take-{{ $take->id }}">@include('bxtrials::take', ['page' => true])</li> @endforeach</ul> @endif
    </section>
    @if ($old->isNotEmpty())
        <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxtrials::t.before') }}</h2>
            <ul class="bx-list">@foreach ($old as $take) <li class="bx-row is-apart" wire:key="old-{{ $take->id }}"><span>{{ $take->service?->label ?? '-' }}</span><span class="bx-state {{ $take->state === 'kept' ? 'is-good' : '' }}">{{ __('bxtrials::t.state_'.$take->state) }}</span></li> @endforeach</ul>
        </section>
    @endif
</div>
