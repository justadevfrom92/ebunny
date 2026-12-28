@extends('frontend.layouts.main')
@section('title', 'Products & Protections')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Products & Protections">
  <p style="margin-bottom:20px">Everything you can add to your account: billing options, rewards, smart home and protection plans. Turn the free ones on and off here; for the rest, we'll set it up with you.</p>
  <div class="prod-grid">
    @foreach ($products as $slug => [$name, $desc, $price, $how])
      @php $enrolled = in_array($name, $on, true); @endphp
      <section class="co-card prod-card" id="{{ $slug }}" aria-labelledby="{{ $slug }}-h">
        <h3 id="{{ $slug }}-h">{{ $name }} <span @class(['pill-on' => $enrolled, 'pill-off' => ! $enrolled])>{{ $enrolled ? 'On' : 'Off' }}</span></h3>
        <p>{{ $desc }}</p>
        <p class="price">{{ $price }}</p>
        @if ($how === 'self')
          @if ($slug === 'balanced-billing')
            @php [$bAmount, $bBills] = \App\Support\BillingChoices::balanced($c); @endphp
            @if ($enrolled && $c->balanced_amount)<p><b>You pay ${{ number_format($c->balanced_amount, 2) }} a month</b> (since {{ $c->balanced_since?->format('n/j/Y') }}).</p>
              @if (($tu = \App\Support\BalancedTrueUp::status($c)) && $tu['bills'])
                <div class="trueup">
                  <p><b>Your true-up so far</b> ({{ $tu['bills'] }} {{ str('bill')->plural($tu['bills']) }}): your actual bills came to <b>${{ number_format($tu['actual'], 2) }}</b> and you've been billed <b>${{ number_format($tu['balanced'], 2) }}</b>.
                    @if (abs($tu['diff']) < 1) You're about even.
                    @elseif ($tu['diff'] > 0) That's <b>${{ number_format($tu['diff'], 2) }}</b> more than you've paid.
                    @else That's <b>${{ number_format(-$tu['diff'], 2) }}</b> less than you've paid. @endif</p>
                  <p>At your review on {{ $tu['review_on']->format('F j, Y') }}, the difference is settled on that bill{{ abs($tu['projected']) >= 1 ? ' (about $'.number_format(abs($tu['projected']), 2).' '.($tu['projected'] > 0 ? 'owed' : 'back to you').' if usage stays like this)' : '' }}{{ $tu['new_amount'] ? ', and your monthly amount would be about $'.number_format($tu['new_amount'], 2) : '' }}.</p>
                </div>
              @endif
            @elseif (! $enrolled && $bAmount)<p>Your monthly amount would be <b>${{ number_format($bAmount, 2) }}</b>, the average of your last {{ $bBills }} bills.</p>
            @elseif (! $enrolled)<p class="site-alert" style="margin:0">We need at least {{ \App\Support\BillingChoices::MIN_BILLS }} bills to work out your amount.</p>@endif
          @endif
          @if ($slug === 'autopay' && ! $hasMethod && ! $enrolled)<p class="site-alert" style="margin:0">Add a payment method first (<a href="{{ route('myaccount.methods') }}">Payment Methods</a>).</p>@endif
          @if ($name === 'Paperless Billing' && ! $enrolled && $c->paperless_pending_at)<p class="site-alert" style="margin:0">We emailed a link to {{ $c->paperless_pending_email }} on {{ $c->paperless_pending_at->format('F j') }}. Paperless Billing starts when you click it.</p>@endif
          <form method="post" action="{{ route('myaccount.product.toggle', $slug) }}">@csrf
            <input type="hidden" name="enroll" value="{{ $enrolled ? 0 : 1 }}">
            <button class="btn {{ $enrolled ? 'btn-outline' : '' }}">{{ $enrolled ? 'Turn Off' : ($name === 'Paperless Billing' && $c->paperless_pending_at ? 'Send the Link Again' : 'Turn On') }}</button>
          </form>
        @elseif ($how === 'call')
          <p class="how">{{ $enrolled ? 'To change it, ' : 'To add it, ' }}call <a href="tel:{{ preg_replace('/[^\d+]/', '', config('brand.phone')) }}">{{ config('brand.phone') }}</a> or ask in the chat.</p>
        @else
          <a class="btn btn-outline" href="{{ route($how) }}">Open {{ $name }}</a>
        @endif
      </section>
    @endforeach
  </div>
</x-frontend.myaccount>
@endsection
