<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Helpers\ExtensionHelper;
use App\Jobs\Server\{CreateJob, SuspendJob, TerminateJob, UnsuspendJob};
use App\Models\{Category, Currency, Extension, Invoice, Notification, Product, Role, Service, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Bus, DB, Event, Mail, RateLimiter, Schema};
use Illuminate\Support\{Carbon, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentTrials\{BloxentTrials, Keeper, Refused};
use Paymenter\Extensions\Others\BloxentTrials\Admin\Resources\{OfferResource, TakeResource};
use Paymenter\Extensions\Others\BloxentTrials\Livewire\{Index, Mine, Start};
use Paymenter\Extensions\Others\BloxentTrials\Models\{Offer, Take};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want).', got '.Str::limit(json_encode($got), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }
function no(string $what, string $key, callable $do): void { try { $do(); is($what, $key, 'taken'); } catch (Refused $e) { is($what, $key, $e->getMessage()); } }

if (! Schema::hasTable('ext_bloxent_trials_takes')) { echo "Turn the extension on first.\n"; exit(1); }
$code = 1;
// What Paymenter does after a commit has to happen inside the transaction of this test.
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of an answer runs once, as in a real shop, and not again after each of the next ones.
Illuminate\Support\Facades\Event::listen(Illuminate\Foundation\Events\Terminating::class, fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app()));
try {
    Mail::fake(); Bus::fake([CreateJob::class, SuspendJob::class, TerminateJob::class, UnsuspendJob::class]); $cur = Currency::first()->code;
    // Paymenter reads the settings of the shop again with every request: ours have to come after them.
    config($ours = ['settings.default_currency' => $cur, 'settings.credits_enabled' => true, 'settings.credits_auto_use' => true, 'settings.tos' => null, 'settings.mail_disable' => false]); Event::listen(Illuminate\Routing\Events\RouteMatched::class, fn () => config($ours));
    Offer::query()->delete(); Take::query()->delete();
    if (! Route::has('bxtrials.index')) (new BloxentTrials([]))->boot();
    Route::getRoutes()->refreshNameLookups(); Keeper::$settings = ['warn' => 24, 'refuse' => ['tenminutes.example']];
    $person = fn (?int $role = null, ?string $mail = null) => tap(User::create(['first_name' => 'T', 'last_name' => 'T', 'email' => $mail ?? Str::random(12).'@example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role, 'email_verified_at' => now()])->save())->fresh();
    $category = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]); $server = Extension::where('type', 'server')->first();
    $make = function (float $price = 9, string $type = 'recurring', ?int $stock = null) use ($category, $cur, $server) {
        $p = Product::create(['name' => 'Box', 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $category->id, 'stock' => $stock]); $p->forceFill(['server_id' => $server?->id])->save();
        $plan = $p->plans()->create(['name' => 'Monthly', 'type' => $type, 'billing_period' => 1, 'billing_unit' => 'month']); if ($type !== 'free') $plan->prices()->create(['currency_code' => $cur, 'price' => $price, 'setup_fee' => 0]); return $p->fresh();
    };
    $offer = fn (Product $p, array $w = []) => Offer::create($w + ['product_id' => $p->id, 'plan_id' => $p->plans->first()->id])->fresh(['product', 'plan']);
    $day = fn (float $n) => Carbon::setTestNow(now()->addMinutes((int) round($n * 1440)));
    $told = fn (User $u) => Notification::where('user_id', $u->id)->count(); $cron = fn () => Artisan::call('app:cron-job'); $jobs = fn (string $j) => Bus::dispatched($j)->count();

    // A trial from beginning to end.
    $o = $offer($box = $make(9, 'recurring', 5)); $a = $person(); $t = Keeper::start($a, $o, $cur, ['location' => '1'], [], [['key' => 'NAME', 'name' => 'Name', 'value' => 'x']], '203.0.113.5'); $s = $t->service;
    is('service', ['active', null, '9.00', 1], [$s->status, $s->expires_at, number_format((float) $s->price, 2), $s->quantity]); is('stock', 4, $box->fresh()->stock); is('answers', ['1', 'x'], [$s->properties()->where('key', 'location')->value('value'), $s->properties()->where('key', 'NAME')->value('value')]); is('server asked for', $server ? 1 : 0, $jobs(CreateJob::class));
    $a->credits()->create(['currency_code' => $cur, 'amount' => 100]); $cron(); is('Paymenter writes no invoice', 0, $s->invoices()->count()); is('and takes no credit', 100.0, (float) $a->credits()->first()->amount);
    is('no address in the clear', false, str_contains(json_encode(DB::table('ext_bloxent_trials_takes')->find($t->id)), 'example.com')); is('nor the connection', false, str_contains(json_encode(DB::table('ext_bloxent_trials_takes')->find($t->id)), '203.0'));
    no('only once', 'had_it', fn () => Keeper::start($a, $o, $cur));
    Keeper::run(); is('no word yet', 0, $told($a)); $day(2.5); Keeper::run(); Keeper::run(); is('one word before the end', 1, $told($a)); has('its name in it', $s->label, Notification::where('user_id', $a->id)->first()->title); is('still runs', 'runs', $t->fresh()->state);
    $day(0.6); Keeper::run(); $t->refresh(); is('stopped', ['stopped', 'suspended', 2], [$t->state, $s->fresh()->status, $told($a)]); is('the server too', 1, $jobs(SuspendJob::class)); $cron(); is('Paymenter leaves it alone', ['suspended', 0], [$s->fresh()->status, $s->invoices()->count()]);
    $day(2.9); Keeper::run(); is('it stays', 'stopped', $t->fresh()->state); $day(0.2); Keeper::run(); is('gone', ['gone', 'cancelled', 5, 1], [$t->fresh()->state, $s->fresh()->status, $box->fresh()->stock, $jobs(TerminateJob::class)]); no('no second one after it', 'had_it', fn () => Keeper::start($a, $o, $cur)); no('nothing to keep', 'over', fn () => Keeper::keep($t));

    // Kept while it runs.
    $b = $person(); $t = Keeper::start($b, $o, $cur, net: '203.0.113.6'); $i = Keeper::keep($t); is('bill', ['pending', 9.0, 1], [$i->status, (float) $i->items->first()->price, $i->items->count()]); is('the same bill again', $i->id, Keeper::keep($t)->id); ExtensionHelper::addPayment($i->id, null, 9); $s = $t->service->fresh();
    is('kept', ['kept', 'active'], [$t->fresh()->state, $s->status]); is('a month and the days that were left', now()->addMonth()->addDays(3)->toDateString(), $s->expires_at->toDateString()); $day(4); Keeper::run(); is('never stopped by us', 'active', $s->fresh()->status); $day(26); $cron(); is('from now on Paymenter bills it', 2, $s->invoices()->count());
    // Kept after it was stopped.
    $c = $person(); $t = Keeper::start($c, $o, $cur); $day(3.1); Keeper::run(); is('stopped', 'stopped', $t->fresh()->state); $i = Keeper::keep($t); is('time to pay until it is deleted', true, $i->due_at->gt(now()->addHours(23))); ExtensionHelper::addPayment($i->id, null, 9); is('awake again', ['kept', 'active', 1], [$t->fresh()->state, $t->service->fresh()->status, Bus::dispatched(UnsuspendJob::class, fn ($job) => $job->service->id === $t->service_id)->count()]); is('a full month', now()->addMonth()->toDateString(), $t->service->fresh()->expires_at->toDateString());
    // A bill that nobody pays does not save it.
    $d = $person(); $t = Keeper::start($d, $o, $cur); $i = Keeper::keep($t); $day(3.1); Keeper::run(); $day(3.1); Keeper::run(); is('gone, and the bill with it', ['gone', 'cancelled'], [$t->fresh()->state, $i->fresh()->status]);
    // Paid once.
    $once = $offer($make(20, 'one-time')); $e = $person(); $t = Keeper::start($e, $once, $cur); ExtensionHelper::addPayment(Keeper::keep($t)->id, null, 20); is('paid once: kept', 'kept', $t->fresh()->state); $day(10); Keeper::run(); is('for good', 'active', $t->service->fresh()->status);
    // No larger one for nothing.
    $f = $person(); $t = Keeper::start($f, $o, $cur); try { App\Models\ServiceUpgrade::create(['service_id' => $t->service_id, 'product_id' => $box->id, 'plan_id' => $o->plan_id]); is('upgrade', 'refused', 'made'); } catch (App\Exceptions\DisplayException) { is('upgrade', 1, 1); }
    // Changed by somebody else.
    $t->service->update(['status' => 'cancelled']); is('cancelled in the admin area', 'gone', $t->fresh()->state); $g = $person(); $t = Keeper::start($g, $o, $cur); $day(3.1); Keeper::run(); $t->service->fresh()->update(['status' => 'active']); is('woken in the admin area: a day more', ['runs', true], [$t->fresh()->state, $t->fresh()->ends_at->gt(now()->addHours(23))]); Keeper::longer($t, 48); is('more time', true, $t->fresh()->ends_at->gt(now()->addHours(71))); Keeper::end($t); no('not after the end', 'over', fn () => Keeper::longer($t, 1));

    // Given away.
    $free = $offer($make(0, 'free'), ['kind' => 'free', 'hours' => 168, 'renew_hours' => 48, 'per_person' => 1]); $h = $person(); $t = Keeper::start($h, $free, $cur); is('nothing to keep', false, $t->keepable()); no('too early', 'not_yet', fn () => Keeper::renew($t)); no('one at a time', 'have_it', fn () => Keeper::start($h, $free, $cur));
    $day(5.5); Keeper::renew($t); is('renewed for a week', [1, true], [$t->fresh()->renewed, $t->fresh()->ends_at->gt(now()->addDays(6))]); $day(7.1); Keeper::run(); is('forgotten: stopped', 'stopped', $t->fresh()->state); $n = $jobs(UnsuspendJob::class); Keeper::renew($t); is('and awake again', ['runs', 'active', $n + 1], [$t->fresh()->state, $t->service->fresh()->status, $jobs(UnsuspendJob::class)]); Keeper::end($t); is('a new one after the end', 'runs', Keeper::start($h, $free, $cur)->state);
    // One that costs something when kept.
    $both = $offer($make(5), ['kind' => 'free']); $j = $person(); $t = Keeper::start($j, $both, $cur); is('can be kept as well', true, $t->keepable());

    // Who gets none.
    $x = fn (array $w, string $key, ?User $u = null, ?string $net = null) => no("refused: $key", $key, fn () => Keeper::start($u ?? $person(), $offer($make(), $w), $cur, net: $net));
    $x(['is_active' => false], 'gone'); $u = $person(); $u->forceFill(['email_verified_at' => null])->save(); $x([], 'verify', $u->fresh()); $x([], 'mail_refused', $person(null, 'a'.Str::random(5).'@mx.tenminutes.example')); $x(['account_days' => 3], 'too_new'); $x(['for' => 'new'], 'only_new', $b); $x(['for' => 'paid'], 'only_paid');
    $q = $offer($make()); Keeper::start($person(null, 'joe.bloggs+1@gmail.com'), $q, $cur); no('the same mailbox', 'had_it', fn () => Keeper::start($person(null, 'joebloggs@googlemail.com'), $q, $cur));
    $q = $offer($make()); Keeper::start($person(), $q, $cur, net: '2001:db8:1:2::5'); no('the same home', 'net', fn () => Keeper::start($person(), $q, $cur, net: '2001:db8:1:2:ffff::9')); is('another home', 'runs', Keeper::start($person(), $q, $cur, net: '2001:db8:1:3::5')->state);
    $q = $offer($make(), ['per_day' => 1]); Keeper::start($person(), $q, $cur); no('today', 'today', fn () => Keeper::start($person(), $q, $cur)); $q = $offer($make(), ['at_once' => 1]); Keeper::start($person(), $q, $cur); no('at once', 'all_taken', fn () => Keeper::start($person(), $q, $cur)); $q = $offer($make(9, 'recurring', 0)); no('sold out', 'all_taken', fn () => Keeper::start($person(), $q, $cur));
    $v = $person(); $q = $offer($make()); Keeper::start($v, $q, $cur); $mail = $v->email; $v->email = 'gone@example.com'; $v->save(); no('another address in the same account', 'had_it', fn () => Keeper::start($v, $q, $cur)); no('the old address in a new account', 'had_it', fn () => Keeper::start($person(null, $mail), $q, $cur));
    $day(31); Keeper::run(); is('connections forgotten after 30 days', 0, Take::whereNotNull('net')->count()); $day(366); Keeper::run(); Keeper::run(); is('fingerprints after a year', 0, Take::whereNotIn('state', Take::OPEN)->where('mail', '!=', '')->count());

    // The pages.
    $kernel = fn (string $url) => $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($url)); Auth::logout();
    $k = $person(); $show = $offer($p = $make(9)); $opt = App\Models\ConfigOption::create(['name' => 'Memory', 'type' => 'select', 'env_variable' => 'MEM']); DB::table('config_option_products')->insert(['config_option_id' => $opt->id, 'product_id' => $p->id]); $child = function (string $name, float $price) use ($opt, $cur) { $c = App\Models\ConfigOption::create(['name' => $name, 'parent_id' => $opt->id]); $pl = $c->plans()->create(['name' => 'm', 'type' => $price ? 'recurring' : 'free', 'billing_period' => 1, 'billing_unit' => 'month']); if ($price) $pl->prices()->create(['currency_code' => $cur, 'price' => $price]); return $c; }; $small = $child('2 GB', 0); $also = $child('Europe', 0); $large = $child('32 GB', 40);
    $l = Livewire::actingAs($k)->test(Start::class, ['offer' => $show]); has('form', '2 GB', $l->html()); has('nothing that costs extra', '32 GB', $l->html(), false); $l->set("configOptions.$opt->id", $large->id)->call('checkout'); is('not even by hand', [true, 0], [$l->errors()->isNotEmpty(), Take::where('user_id', $k->id)->count()]);
    $l->set("configOptions.$opt->id", $also->id)->call('checkout'); $t = Take::where('user_id', $k->id)->first(); is('started on the page', 'runs', $t?->state); is('with the choice', $also->id, (int) $t?->service->configs()->first()?->config_value_id); has('and no second time', __('bxtrials::t.had_it'), Livewire::actingAs($k)->test(Start::class, ['offer' => $show])->html());
    $l = Livewire::actingAs($k)->test(Mine::class); has('my trials', $t->service->label, $l->html()); $other = Livewire::actingAs($a)->test(Mine::class); try { $other->call('end', $t->id); } catch (Throwable) {} is('nobody ends the trial of another', 'runs', $t->fresh()->state); Auth::login($k); $l->call('keep', $t->id); is('to the bill', 1, $t->service->invoices()->count()); $l->call('end', $t->id); is('ended', 'gone', $t->fresh()->state);
    has('list', 'Box', Livewire::test(Index::class)->html()); $show->update(['is_hidden' => true]);
    foreach (['ar', 'de', 'es', 'fr', 'zh', 'en'] as $lang) { app()->setLocale($lang); foreach ([Index::class, Mine::class] as $w) has("words in $lang", 'bxtrials::t.', Livewire::actingAs($h)->test($w)->html(), false); is("time in $lang", false, str_contains(Offer::said(72).Offer::said(1).Offer::said(48).Offer::said(24 * 30), ':')); }
    is('three days in Arabic', ['3 أيام', 'يوم واحد', 'يومين', '30 يومًا'], array_map(function ($n) { app()->setLocale('ar'); $x = Offer::said($n); app()->setLocale('en'); return $x; }, [72, 24, 48, 720]));

    // The admin area.
    $role = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['*']]); $none = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['admin.orders.view']]); $boss = $person($role->id); $clerk = $person($none->id);
    filament()->setCurrentPanel(filament()->getPanel('admin')); Auth::login($clerk); is('closed without the right', [false, false], [OfferResource::canViewAny(), TakeResource::canViewAny()]); Auth::login($boss);
    foreach ([OfferResource\Pages\ManageOffers::class, TakeResource\Pages\ListTakes::class] as $c) is(class_basename($c), true, strlen(Livewire::test($c)->html()) > 500); is('an offer in use stays', [false, true], [$boss->can('delete', $both), $boss->can('delete', $offer($make()))]);
    // The whole pages.
    Auth::logout(); $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); } });
    is('guests may look', 200, $kernel(route('bxtrials.index'))->getStatusCode()); is('but sign in to start', true, $kernel(route('bxtrials.start', $both))->isRedirect());
    // Taken out.
    $t = Keeper::start($person(), $offer($make()), $cur); Keeper::handOver(); is('Paymenter goes on when the extension is removed', $t->ends_at->toDateString(), $t->service->fresh()->expires_at?->toDateString());
    $code = $bad ? 1 : 0;
} catch (Throwable $e) {
    $code = 1; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1200)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($code);
