<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Livewire;

use App\Livewire\Products\Checkout;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentTrials\Keeper;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;
use Paymenter\Extensions\Others\BloxentTrials\Refused;

/** The order form of the shop, without a price: it asks what the server needs to know, and nothing that costs extra. */
class Start extends Checkout
{
    #[Locked]
    public Offer $offer;

    public bool $tos = false;

    public function mount($offer)
    {
        $this->offer = Offer::with(['product.category', 'product.configOptions.children', 'plan.prices'])->where('is_active', true)->findOrFail($offer instanceof Offer ? $offer->id : $offer);
        abort_unless($this->offer->product && $this->offer->plan, 404);
        $this->product = $this->offer->product;
        $this->category = $this->product->category;
        $this->plan = $this->offer->plan;
        $this->plan_id = $this->plan->id;
        foreach ($this->getCheckoutConfig() as $one) {
            $first = in_array($one['type'], ['select', 'radio'], true) ? array_key_first($one['options']) : null;
            $this->checkoutConfig[$one['name']] ??= $one['default'] ?? $first;
        }
        $this->configOptions = $this->product->configOptions->mapWithKeys(fn ($option): array => [$option->id => match (true) {
            in_array($option->type, ['text', 'number'], true) => $this->configOptions[$option->id] ?? null,
            $option->type === 'checkbox' => false,
            default => $this->allowed($option)->contains('id', $this->configOptions[$option->id] ?? null) ? $this->configOptions[$option->id] : $this->allowed($option)->first()?->id,
        }])->all();
    }

    /** Prices are not part of this form. */
    public function updatePricing() {}

    /** What costs nothing extra; else the cheapest one alone. */
    public function allowed($option): Collection
    {
        $prices = $option->children->mapWithKeys(fn ($one): array => [$one->id => (float) ($one->price(null, $this->plan->billing_period, $this->plan->billing_unit)->price ?? 0)]);
        $least = $prices->min();

        return $option->type === 'checkbox' ? $option->children->filter(fn ($one): bool => $prices[$one->id] <= 0)->values() : $option->children->filter(fn ($one): bool => $prices[$one->id] <= 0 || ($least > 0 && $one->id === $prices->search($least)))->values();
    }

    public function rules()
    {
        $rules = parent::rules();
        unset($rules['plan_id']);
        foreach ($this->product->configOptions as $option) {
            if (! in_array($option->type, ['text', 'number', 'checkbox'], true)) {
                $rules["configOptions.$option->id"] = ['required', Rule::in($this->allowed($option)->pluck('id')->all())];
            }
        }
        if (config('settings.tos')) {
            $rules['tos'] = ['accepted'];
        }

        return $rules;
    }

    public function checkout()
    {
        $this->validate(attributes: $this->attributes() + ['tos' => __('product.tos_link')]);
        if (! RateLimiter::attempt('bxtrials:'.Auth::id(), 6, fn (): bool => true, 600)) {
            return $this->notify(__('bxtrials::t.slow'), 'error');
        }
        $choices = $texts = $answers = [];
        foreach ($this->product->configOptions as $option) {
            $value = $this->configOptions[$option->id] ?? null;
            if (in_array($option->type, ['text', 'number'], true)) {
                $texts[] = ['key' => $option->env_variable ?: $option->name, 'name' => $option->name, 'value' => (string) $value];
            } elseif ($option->type !== 'checkbox') {
                $choices[] = ['option' => $option->id, 'value' => (int) $value];
            } elseif (in_array($value, [true, 'true'], true) && ($one = $this->allowed($option)->first())) {
                $choices[] = ['option' => $option->id, 'value' => $one->id];
            }
        }
        foreach ($this->getCheckoutConfig() as $one) {
            $answers[$one['name']] = $this->checkoutConfig[$one['name']] ?? null;
        }
        try {
            $take = Keeper::start(Auth::user(), $this->offer, $this->currency(), $answers, $choices, $texts, request()->ip());
        } catch (Refused $no) {
            return $this->notify(__('bxtrials::t.'.$no->getMessage(), $no->with), 'error');
        }

        return $this->redirect(route('services.show', $take->service_id), true);
    }

    /** The one the person looks at, if the plan has a price in it. */
    private function currency(): string
    {
        $wants = session('currency', config('settings.default_currency'));
        $has = $this->plan->prices->pluck('currency_code');

        return $has->contains($wants) || $has->isEmpty() ? $wants : $has->first();
    }

    public function render()
    {
        return view('bxtrials::start', ['no' => Keeper::refusal(Auth::user(), $this->offer, request()->ip())])->layoutData(['title' => $this->product->name]);
    }
}
