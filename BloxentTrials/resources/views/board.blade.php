<section class="bx bx-box">
    @include('bxtrials::kit')
    <h2 class="bx-head">{{ __('bxtrials::t.mine') }}</h2>
    <ul class="bx-list">@foreach ($takes as $take) <li>@include('bxtrials::take', ['page' => false])</li> @endforeach</ul>
</section>
