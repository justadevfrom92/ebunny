{{-- Policy updates this staff member hasn't confirmed yet (Sheriff → Policy Updates) --}}
@auth
    @php $unreadPolicies = request()->routeIs('admin.policies.*') ? collect() : \App\Models\PolicyUpdate::unreadFor(auth()->user()); @endphp
    @if ($unreadPolicies->isNotEmpty())
        <div class="alert warn policy-banner" role="status">
            <b>Please read:</b>
            @foreach ($unreadPolicies->take(3) as $pu)<a href="{{ route('admin.policies.show', $pu) }}">{{ $pu->title }}</a>@if (! $loop->last) · @endif @endforeach
            @if ($unreadPolicies->count() > 3) and {{ $unreadPolicies->count() - 3 }} more @endif
        </div>
    @endif
@endauth
