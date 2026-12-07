{{-- Lando → Outage Banner: across the top of every website and My Account page while it's on --}}
@php $notice = \App\Models\SiteNotice::current(); $maint = \App\Models\MaintenanceWindow::current(); @endphp
@if ($maint)
  {{-- Lando → Maintenance Mode: on every website page while My Account and sign-up are paused --}}
  <div class="site-notice site-notice-maintenance" role="status">
    <div class="wrap"><span class="site-notice-ico" aria-hidden="true">🛠</span>
      <p><b>Planned maintenance</b> {{ $maint->message }}@if ($maint->ends_at) Back by {{ $maint->ends_at->setTimezone(config('corral.text_hours.timezone'))->format('g:i A') }} Central.@endif</p></div>
  </div>
@endif
@if ($notice)
  <div class="site-notice site-notice-{{ $notice->tone }}" role="{{ $notice->tone === 'outage' ? 'alert' : 'status' }}">
    <div class="wrap">
      <span class="site-notice-ico" aria-hidden="true">{{ $notice->tone === 'outage' ? '⚡' : 'ℹ' }}</span>
      <p><b>{{ $notice->title }}</b> {{ $notice->message }}@if ($notice->link_url) <a href="{{ $notice->link_url }}">{{ $notice->link_label ?: 'Learn more' }}</a>@endif
        @if ($notice->tone === 'outage') <a href="/outages">Check your ZIP</a>@endif</p>
    </div>
  </div>
@endif
