@extends('frontend.layouts.main')
@section('title', 'Documents')
@section('heading', 'My Account')
@section('main')
<x-frontend.myaccount :c="$c" title="Documents">
  <form method="post" action="{{ route('myaccount.documents.store') }}" class="co-card" enctype="multipart/form-data">@csrf
    <h3>Send us a document</h3>
    <p class="muted-text">A PDF or a photo, up to 10 MB. It goes straight to your account.</p>
    <div class="field"><label for="doc-type">What is it?</label><select id="doc-type" name="type" required><option value="">Choose one</option>@foreach ($types as $t)<option @selected(old('type') === $t)>{{ $t }}</option>@endforeach</select></div>
    <div class="field"><label for="doc-file">File</label><input id="doc-file" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png"></div>
    <div class="field"><label for="doc-desc">If it's a photo, what does it show?</label><input id="doc-desc" name="image_description" maxlength="300" value="{{ old('image_description') }}"></div>
    <div class="field"><label for="doc-note">Note (optional)</label><textarea id="doc-note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
    <button class="btn">Send Document</button>
  </form>
  <div class="co-card" style="margin-top:20px"><h3>Your Documents</h3>
    <table class="price-table doc-table"><thead><tr><th>Date</th><th>Document</th><th>File</th></tr></thead><tbody>
    @forelse ($files as $f)
      <tr><td class="nowrap">{{ $f->created_at->format('M j, Y') }}</td><td>{{ $f->kind === 'contract' ? 'Signed contract' : $f->upload_type }}</td>
        <td><a href="{{ route('myaccount.documents.file', $f) }}">{{ $f->name }}</a></td></tr>
    @empty <tr><td colspan="3">No documents yet.</td></tr> @endforelse
    </tbody></table></div>
</x-frontend.myaccount>
@endsection
