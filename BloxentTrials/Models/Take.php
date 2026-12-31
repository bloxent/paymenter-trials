<?php

namespace Paymenter\Extensions\Others\BloxentTrials\Models;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Somebody's trial. runs -> stopped -> gone, and out of the first two to kept. */
class Take extends Model
{
    public const array OPEN = ['runs', 'stopped'];

    public const array STATES = ['runs' => 'Running', 'stopped' => 'Stopped', 'kept' => 'Kept', 'gone' => 'Over'];

    protected $table = 'ext_bloxent_trials_takes';

    protected $guarded = ['id'];

    protected $attributes = ['renewed' => 0];

    protected $casts = ['ends_at' => 'datetime', 'stopped_at' => 'datetime', 'warned_at' => 'datetime'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Collection<int, self> */
    public static function open(User $user): Collection
    {
        return self::where('user_id', $user->id)->whereIn('state', self::OPEN)->whereHas('service')->with(['offer', 'service.product', 'service.plan', 'service.currency'])->orderBy('ends_at')->get();
    }

    /** When everything in it goes, if nothing happens. */
    public function dies(): Carbon
    {
        return ($this->stopped_at ?? $this->ends_at)->copy()->addDays($this->offer?->keep_days ?? 0);
    }

    public function renewable(): bool
    {
        return $this->kind === 'free' && (bool) $this->offer?->is_active && ($this->state === 'stopped' || $this->state === 'runs' && now()->addHours($this->offer->renew_hours)->gte($this->ends_at));
    }

    public function keepable(): bool
    {
        return in_array($this->state, self::OPEN, true) && (float) $this->service->price > 0;
    }

    /** The same mailbox written in another way is the same person. What is kept cannot be read back. */
    public static function mail(string $address): string
    {
        [$name, $domain] = array_pad(explode('@', strtolower(trim($address)), 2), 2, '');
        $name = explode('+', $name, 2)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$name, $domain] = [str_replace('.', '', $name), 'gmail.com'];
        }

        return self::mark("$name@$domain");
    }

    /** One home has one address of the old kind, but countless of the new: there the first half counts. */
    public static function net(string $address): string
    {
        $raw = @inet_pton($address);

        return self::mark($raw !== false && strlen($raw) === 16 ? bin2hex(substr($raw, 0, 8)) : $address);
    }

    private static function mark(string $text): string
    {
        return hash_hmac('sha256', $text, (string) config('app.key'));
    }
}
