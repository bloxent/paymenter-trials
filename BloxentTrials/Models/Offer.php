<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Models;

use App\Models\Plan;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What can be tried: a product, for some hours. */
class Offer extends Model
{
    public const array KINDS = ['trial' => 'Trial: once, then it is paid or ends', 'free' => 'Given away: renewed by hand as long as somebody wants it'];

    public const array FOR = ['all' => 'Everybody', 'new' => 'People who never paid', 'paid' => 'People who have paid before'];

    protected $table = 'ext_bloxent_trials_offers';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'trial', 'hours' => 72, 'keep_days' => 3, 'per_person' => 1, 'per_net' => 1, 'for' => 'all', 'account_days' => 0, 'renew_hours' => 24, 'is_active' => true, 'is_hidden' => false, 'sort' => 0];

    protected $casts = ['is_active' => 'boolean', 'is_hidden' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function takes(): HasMany
    {
        return $this->hasMany(Take::class);
    }

    /** @return Collection<int, self> */
    public static function shown(): Collection
    {
        return once(fn () => self::where('is_active', true)->where('is_hidden', false)->whereHas('product', fn ($q) => $q->where('hidden', false))->whereHas('plan')->with(['product.category', 'plan.prices.currency'])->orderBy('sort')->orderBy('id')->get());
    }

    /** "3 days" or "12 hours", in the language of the page. */
    public function long(): string
    {
        return self::said($this->hours);
    }

    public static function said(int $hours): string
    {
        return $hours % 24 === 0 ? trans_choice('bxtrials::t.days', $hours / 24) : trans_choice('bxtrials::t.hours', $hours);
    }
}
