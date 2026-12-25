@extends('frontend.layouts.main')
@section('title', 'How did we do?')
@section('heading', 'How did we do?')
@section('show-title', '1')
@section('main')
<section class="section"><div class="wrap narrow">
  <div class="co-card">
    <p class="muted-text">Ticket {{ $t->number() }}: {{ $t->subject }}</p>
    @if (session('thanks') || $t->rating)
      <div class="site-alert ok" role="status">Thank you for your rating{{ $t->rating === 'good' ? '. We\'re glad we could help.' : '. We\'ll use it to do better.' }}</div>
      <p><a class="btn btn-outline btn-back" href="{{ url('/') }}">Back to the homepage</a></p>
    @else
      @if ($errors->any())<div class="site-alert error" role="alert">{{ $errors->first() }}</div>@endif
      <form method="post" action="{{ request()->fullUrl() }}" class="rate-form">@csrf
        <fieldset><legend>Did we solve your problem?</legend>
          <div class="rate-pick">
            <label><input type="radio" name="rating" value="good" required @checked(old('rating', $pick) === 'good')><span>👍 Yes, thanks</span></label>
            <label><input type="radio" name="rating" value="bad" @checked(old('rating', $pick) === 'bad')><span>👎 Not really</span></label>
          </div>
        </fieldset>
        <div class="field"><label for="rate-comment">Anything you'd like to add? (optional)</label><textarea id="rate-comment" name="comment" maxlength="1000" rows="4">{{ old('comment') }}</textarea></div>
        <button class="btn">Send Rating</button>
      </form>
    @endif
  </div>
</div></section>
@endsection
