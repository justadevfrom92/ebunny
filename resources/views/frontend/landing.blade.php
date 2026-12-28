@extends('frontend.layouts.main')
@section('title', $page->title)
@section('heading', $page->headline)
@section('show-title', '1')
@section('main')
<section class="section"><div class="wrap narrow">
  <div class="co-card landing-card">
    @if ($page->body)<div class="landing-body">{!! nl2br(e($page->body)) !!}</div>@endif
    @if ($page->promo_code)<p class="muted-text">Your code <b>{{ $page->promo_code }}</b> is added for you.</p>@endif
    <p><a class="btn btn-red" href="{{ $page->signupUrl() }}">{{ $page->button_text }}</a></p>
  </div>
</div></section>
@endsection
