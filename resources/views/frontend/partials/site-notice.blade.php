{{-- Lando → Outage Banner: across the top of every website and My Account page while it's on --}}
@php $notice = \App\Models\SiteNotice::current(); @endphp
@if ($notice)
  <div class="site-notice site-notice-{{ $notice->tone }}" role="{{ $notice->tone === 'outage' ? 'alert' : 'status' }}">
    <div class="wrap">
      <span class="site-notice-ico" aria-hidden="true">{{ $notice->tone === 'outage' ? '⚡' : 'ℹ' }}</span>
      <p><b>{{ $notice->title }}</b> {{ $notice->message }}@if ($notice->link_url) <a href="{{ $notice->link_url }}">{{ $notice->link_label ?: 'Learn more' }}</a>@endif</p>
    </div>
  </div>
@endif
