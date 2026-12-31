<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        foreach ([
            'bxtrials_soon' => ['{{ $name }} ends soon', "# {{ \$name }} ends soon\n\nIt runs until **{{ \$when }}**. @if (\$free) Renew it to go on. @else Keep it if you like it: everything in it stays as it is. @endif\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ route('bxtrials.mine') }}\">\nOpen it\n</a>\n</div>", 'It runs until {{ $when }}.', 'Tell me before a trial ends'],
            'bxtrials_over' => ['{{ $name }} was stopped', "# {{ \$name }} was stopped\n\nThe time is over. Everything in it stays until **{{ \$when }}**, then it is deleted. @if (\$free) Renew it to go on. @else Keep it, and it goes on where it was. @endif\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ route('bxtrials.mine') }}\">\nOpen it\n</a>\n</div>", 'Everything in it stays until {{ $when }}.', 'Tell me when a trial was stopped'],
        ] as $key => [$subject, $body, $short, $ask]) {
            NotificationTemplate::firstOrNew(['key' => $key])->forceFill(['subject' => $subject, 'body' => $body, 'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => $subject, 'in_app_body' => $short, 'in_app_url' => '{{ route("bxtrials.mine") }}', 'edit_preference_message' => $ask])->save();
        }
        Schema::create('ext_bloxent_trials_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->unsignedInteger('hours');
            $table->unsignedInteger('keep_days');
            $table->unsignedInteger('renew_hours');
            $table->unsignedInteger('per_person');
            $table->unsignedInteger('per_net');
            $table->unsignedInteger('per_day')->nullable();
            $table->unsignedInteger('at_once')->nullable();
            $table->string('for', 10);
            $table->unsignedInteger('account_days');
            $table->boolean('is_active');
            $table->boolean('is_hidden');
            $table->integer('sort');
            $table->timestamps();
        });
        Schema::create('ext_bloxent_trials_takes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->nullable()->constrained('ext_bloxent_trials_offers')->nullOnDelete();
            $table->unsignedBigInteger('service_id')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('kind', 10);
            $table->string('state', 10)->index();
            $table->dateTime('ends_at')->index();
            $table->dateTime('stopped_at')->nullable();
            $table->dateTime('warned_at')->nullable();
            $table->unsignedInteger('renewed')->default(0);
            // Fingerprints, not addresses. They stay when an account is deleted, or deleting it would be the way to the next trial.
            $table->string('mail', 64)->index();
            $table->string('net', 64)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        NotificationTemplate::whereIn('key', ['bxtrials_soon', 'bxtrials_over'])->delete();
        Schema::dropIfExists('ext_bloxent_trials_takes');
        Schema::dropIfExists('ext_bloxent_trials_offers');
    }
};
