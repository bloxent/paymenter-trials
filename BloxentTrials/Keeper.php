<?php

namespace Paymenter\Extensions\Others\BloxentTrials;

use App\Helpers\NotificationHelper;
use App\Jobs\Server\CreateJob;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentTrials\Models\Offer;
use Paymenter\Extensions\Others\BloxentTrials\Models\Take;
use Throwable;

/**
 * Begins trials, ends them, and hands them over to Paymenter once they are paid.
 * While a trial runs, its service has no date of its own: Paymenter writes no invoice for it, takes no credit and charges no card.
 */
class Keeper
{
    /** @var array{warn: int, refuse: list<string>} */
    public static array $settings = ['warn' => 24, 'refuse' => []];

    /** Why this person cannot have it now, or null. */
    public static function refusal(User $user, Offer $offer, ?string $net = null): ?Refused
    {
        $takes = fn () => Take::where('offer_id', $offer->id);
        $product = $offer->product;
        $sameMail = Take::mail($user->email);
        $domain = strtolower(substr((string) strrchr($user->email, '@'), 1));
        $paid = fn (): bool => Invoice::where('user_id', $user->id)->where('status', Invoice::STATUS_PAID)->whereHas('transactions', fn ($q) => $q->where('amount', '>', 0))->exists();

        return match (true) {
            ! $offer->is_active || ! $product || $product->hidden && ! $offer->is_hidden || ! $offer->plan => new Refused('gone'),
            ! $user->email_verified_at => new Refused('verify'),
            array_any(self::$settings['refuse'], fn (string $one): bool => $domain === $one || str_ends_with($domain, ".$one")) => new Refused('mail_refused'),
            $offer->account_days > 0 && $user->created_at?->gt(now()->subDays($offer->account_days)) => new Refused('too_new', ['days' => $offer->account_days]),
            $offer->for === 'new' && $paid() => new Refused('only_new'),
            $offer->for === 'paid' && ! $paid() => new Refused('only_paid'),
            $offer->per_person > 0 && $takes()->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('mail', $sameMail))->when($offer->kind === 'free', fn ($q) => $q->whereIn('state', Take::OPEN))->count() >= $offer->per_person => new Refused($offer->kind === 'free' ? 'have_it' : 'had_it'),
            $net && $offer->per_net > 0 && $takes()->where('net', Take::net($net))->where('user_id', '!=', $user->id)->distinct()->count('user_id') >= $offer->per_net => new Refused('net'),
            $offer->per_day > 0 && $takes()->where('created_at', '>=', now()->startOfDay())->count() >= $offer->per_day => new Refused('today'),
            $offer->at_once > 0 && $takes()->whereIn('state', Take::OPEN)->count() >= $offer->at_once => new Refused('all_taken'),
            $product->stock !== null && $product->stock < 1 => new Refused('all_taken'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $answers  what the server needs to know, as in the order form
     * @param  list<array{option: int, value: int}>  $choices
     * @param  list<array{key: string, name: string, value: string}>  $texts
     */
    public static function start(User $user, Offer $offer, string $currency, array $answers = [], array $choices = [], array $texts = [], ?string $net = null): Take
    {
        return DB::transaction(function () use ($user, $offer, $currency, $answers, $choices, $texts, $net): Take {
            // One after the other: for the person, and for the last free place.
            User::whereKey($user->id)->lockForUpdate()->first();
            Offer::whereKey($offer->id)->lockForUpdate()->first();
            $product = Product::whereKey($offer->product_id)->lockForUpdate()->first();
            $offer->refresh()->setRelation('product', $product);
            if ($no = self::refusal($user, $offer, $net)) {
                throw $no;
            }
            if ($product->stock !== null) {
                $product->decrement('stock');
            }
            $order = Order::create(['user_id' => $user->id, 'currency_code' => $currency]);
            $service = $order->services()->create(['user_id' => $user->id, 'currency_code' => $currency, 'product_id' => $product->id, 'plan_id' => $offer->plan_id, 'price' => 0, 'quantity' => 1]);
            foreach ($answers as $key => $value) {
                $service->properties()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
            foreach ($texts as $one) {
                $service->properties()->updateOrCreate(['key' => $one['key']], ['name' => $one['name'], 'value' => $one['value']]);
            }
            foreach ($choices as $one) {
                $service->configs()->create(['config_option_id' => $one['option'], 'config_value_id' => $one['value']]);
            }
            $take = Take::create(['offer_id' => $offer->id, 'service_id' => $service->id, 'user_id' => $user->id, 'kind' => $offer->kind, 'state' => 'runs', 'ends_at' => now()->addHours($offer->hours), 'mail' => Take::mail($user->email), 'net' => $net ? Take::net($net) : null]);
            $service->refresh();
            // What it costs when somebody keeps it.
            $service->price = $offer->plan->type === 'free' ? 0 : $service->calculatePrice();
            $service->status = Service::STATUS_ACTIVE;
            $service->save();
            if ($product->server) {
                CreateJob::dispatch($service)->afterCommit();
            }

            return $take;
        });
    }

    /** One more round of a server that is given away. */
    public static function renew(Take $take): void
    {
        self::hold($take, function (Take $take): void {
            if (! $take->renewable()) {
                throw new Refused('not_yet');
            }
            $stopped = $take->state === 'stopped';
            $take->update(['state' => 'runs', 'ends_at' => now()->addHours($take->offer->hours), 'stopped_at' => null, 'warned_at' => null, 'renewed' => $take->renewed + 1]);
            if ($stopped) {
                self::wake($take->service);
            }
        });
    }

    /** More time, from the shop. */
    public static function longer(Take $take, int $hours): void
    {
        self::hold($take, function (Take $take) use ($hours): void {
            if (! in_array($take->state, Take::OPEN, true)) {
                throw new Refused('over');
            }
            $stopped = $take->state === 'stopped';
            $take->update(['state' => 'runs', 'ends_at' => ($stopped ? now() : $take->ends_at->max(now()))->addHours($hours), 'stopped_at' => null, 'warned_at' => null]);
            if ($stopped) {
                self::wake($take->service);
            }
        });
    }

    /** The bill to go on with it. The same one when it is there already. */
    public static function keep(Take $take): Invoice
    {
        return self::hold($take, function (Take $take): Invoice {
            $service = $take->service;
            if (! in_array($take->state, Take::OPEN, true) || (float) $service->price <= 0) {
                throw new Refused('over');
            }
            if ($there = $service->invoices()->where('invoices.status', Invoice::STATUS_PENDING)->first()) {
                return $there;
            }
            $invoice = Invoice::create(['user_id' => $take->user_id, 'currency_code' => $service->currency_code, 'due_at' => $take->dies()->max(now()->addDay()), 'status' => Invoice::STATUS_PENDING]);
            $invoice->items()->create(['reference_id' => $service->id, 'reference_type' => Service::class, 'price' => $service->price, 'quantity' => 1, 'description' => $service->description]);

            return $invoice->refresh();
        });
    }

    /** The end of the time: it is stopped, and everything in it stays for a while. */
    public static function stop(Take $take): void
    {
        self::hold($take, function (Take $take): void {
            if ($take->state !== 'runs') {
                return;
            }
            $take->update(['state' => 'stopped', 'stopped_at' => now(), 'ends_at' => $take->ends_at->min(now())]);
            $take->service->update(['status' => Service::STATUS_SUSPENDED]);
            SuspendJob::dispatch($take->service, false)->afterCommit();
        });
        $take->refresh();
        self::tell($take, 'bxtrials_over', $take->dies());
    }

    /** For good. */
    public static function end(Take $take): void
    {
        self::hold($take, function (Take $take): void {
            if (! in_array($take->state, Take::OPEN, true)) {
                return;
            }
            $take->update(['state' => 'gone']);
            $service = $take->service;
            $service->update(['status' => Service::STATUS_CANCELLED]);
            $service->invoices()->where('invoices.status', Invoice::STATUS_PENDING)->get()->each(fn (Invoice $one) => $one->update(['status' => Invoice::STATUS_CANCELLED]));
            if ($service->product?->stock !== null) {
                $service->product->increment('stock');
            }
            TerminateJob::dispatch($service, false)->afterCommit();
        });
    }

    /** Somebody else changed the service: Paymenter after a payment, or the admin area. */
    public static function changed(Service $service): void
    {
        if (! $service->wasChanged(['expires_at', 'status'])) {
            return;
        }
        $take = Take::where('service_id', $service->id)->whereIn('state', Take::OPEN)->first();
        if (! $take) {
            return;
        }
        if ($service->status === Service::STATUS_CANCELLED) {
            $take->update(['state' => 'gone']);
        } elseif ($service->status === Service::STATUS_ACTIVE && $service->expires_at) {
            // Paid: the days of the trial that were left come on top.
            $left = $take->state === 'runs' ? (int) round(max(0, now()->diffInHours($take->ends_at)) / 24) : 0;
            $take->update(['state' => 'kept']);
            if ($left > 0) {
                $service->expires_at = $service->expires_at->addDays($left);
                $service->saveQuietly();
            }
        } elseif ($service->status === Service::STATUS_ACTIVE && $take->state === 'stopped') {
            // Woken by hand in the admin area: it gets a day, so that it is not stopped again at once.
            $take->update(['state' => 'runs', 'stopped_at' => null, 'warned_at' => null, 'ends_at' => now()->addDay()]);
        }
    }

    /** What is paid once has no date to see it by. */
    public static function paid(Invoice $invoice): void
    {
        foreach ($invoice->items()->where('reference_type', Service::class)->get() as $item) {
            if ($item->reference?->plan?->type === 'one-time') {
                Take::where('service_id', $item->reference_id)->whereIn('state', Take::OPEN)->get()->each->update(['state' => 'kept']);
            }
        }
    }

    /** Every five minutes. One that fails does not hold up the others. */
    public static function run(): void
    {
        $each = fn ($query, Closure $do) => $query->with(['offer', 'service.product', 'user'])->eachById(function (Take $take) use ($do): void {
            try {
                $take->service ? $do($take) : $take->update(['state' => 'gone']);
            } catch (Throwable $e) {
                report($e);
            }
        }, 100);
        $each(Take::where('state', 'runs')->where('ends_at', '<=', now()), self::stop(...));
        $each(Take::where('state', 'stopped'), fn (Take $take) => $take->dies()->isPast() && self::end($take));
        if (($hours = self::$settings['warn']) > 0) {
            $each(Take::where('state', 'runs')->whereNull('warned_at')->where('ends_at', '<=', now()->addHours($hours)), function (Take $take) use ($hours): void {
                if (now()->diffInMinutes($take->ends_at) > min($hours, ($take->offer?->hours ?? $hours) / 4) * 60) {
                    return;
                }
                $take->update(['warned_at' => now()]);
                self::tell($take, 'bxtrials_soon', $take->ends_at);
            });
        }
        // Where somebody came from is only needed against repeating it.
        Take::whereNotIn('state', Take::OPEN)->where('mail', '!=', '')->where('created_at', '<', now()->subYear())->update(['mail' => '']);
        Take::whereNotNull('net')->where('created_at', '<', now()->subDays(30))->update(['net' => null]);
    }

    /** Before the extension goes: what still runs gets its end as a date of Paymenter's own, or it would run forever. */
    public static function handOver(): void
    {
        foreach (Take::whereIn('state', Take::OPEN)->with('service')->get() as $take) {
            if ($take->service && ! $take->service->expires_at) {
                $take->service->expires_at = $take->ends_at;
                $take->service->saveQuietly();
            }
        }
    }

    private static function tell(Take $take, string $key, \DateTimeInterface $when): void
    {
        if ($take->user) {
            NotificationHelper::sendNotification($key, ['name' => $take->service->label, 'when' => \Illuminate\Support\Carbon::instance($when)->isoFormat('LLL'), 'free' => $take->kind === 'free'], $take->user);
        }
    }

    private static function wake(Service $service): void
    {
        $service->update(['status' => Service::STATUS_ACTIVE]);
        UnsuspendJob::dispatch($service)->afterCommit();
    }

    /** The newest state of this trial, with nobody else at it. */
    private static function hold(Take $take, Closure $do): mixed
    {
        return DB::transaction(fn () => $do(Take::whereKey($take->id)->lockForUpdate()->with(['offer', 'service.product.server', 'service.plan'])->firstOrFail()));
    }
}
