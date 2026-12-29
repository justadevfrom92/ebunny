@extends('frontend.layouts.main')
@section('title', 'New Support Ticket')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="New Support Ticket">
  <form method="post" action="{{ route('myaccount.support.store') }}" class="co-card" enctype="multipart/form-data">@csrf
    <div class="field"><label>What's it about?</label>
      <div class="sp-topics">@foreach (\App\Models\SupportTicket::TOPICS as $k => $l)<label><input type="radio" name="topic" value="{{ $k }}" required @checked(old('topic') === $k)><span>{{ $l }}</span></label>@endforeach</div>
      @error('topic')<small class="sp-error">Pick what your ticket is about.</small>@enderror</div>
    <div class="field"><label for="sp-subject">Subject</label><input id="sp-subject" name="subject" required maxlength="200" value="{{ old('subject') }}" placeholder="e.g. Question about my last bill"></div>
    <div class="field"><label for="sp-body">Tell us more</label><textarea id="sp-body" name="body" required maxlength="5000" placeholder="The more detail, the faster we can help.">{{ old('body') }}</textarea></div>
    <div class="field"><label for="sp-files">Attach files (optional)</label><input id="sp-files" type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.heic,.txt,.csv,.doc,.docx,.xls,.xlsx"><small>A photo of your bill or meter, a lease, a screenshot… up to 5 files, 10 MB each.</small></div>
    <div class="field"><label for="sp-desc">Describe any pictures you attach</label><input id="sp-desc" name="image_description" maxlength="300" value="{{ old('image_description') }}"></div>
    <p><small>For a power outage, call your utility first. We'll still follow up here.</small></p>
    @if (session('twin') && ($twin = \App\Models\SupportTicket::where('customer_id', $c->id)->find(session('twin'))))
      <div class="ma-banner" role="alert"><p>You already have ticket <b>{{ $twin->number() }}</b> about {{ strtolower(\App\Models\SupportTicket::TOPICS[$twin->topic] ?? 'this') }}, opened {{ $twin->created_at->diffForHumans() }}. Adding to it gets you a faster answer than a new ticket.</p>
        <a class="btn" href="{{ route('myaccount.support.show', $twin->id) }}">Add to {{ $twin->number() }}</a></div>
      <input type="hidden" name="new_anyway" value="1">
    @endif
    <div class="sp-actions"><a class="btn btn-outline btn-back" href="{{ route('myaccount.support') }}">Back</a><button class="btn">{{ session('twin') ? 'Open a New Ticket Anyway' : 'Open Ticket' }}</button></div>
  </form>
</x-frontend.myaccount>
@endsection
