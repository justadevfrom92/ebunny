{{-- "Was this helpful?" under a help article --}}
<section class="section" id="rate"><div class="wrap"><div class="co-card article-rate">
  @if (session('rated') === 'yes')
    <p><b>Thanks!</b> Glad it helped.</p>
  @elseif (session('rated') === 'no')
    <p><b>Thanks for telling us.</b> We'll use it to make this article better.</p>
  @else
    <form method="post" action="{{ route('article.rate', $page) }}">@csrf
      <p style="margin:0 0 10px"><b>Was this helpful?</b></p>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn" name="helpful" value="1">👍 Yes</button>
        <button class="btn ghost" type="button" onclick="this.closest('form').querySelector('.rate-no').hidden=false;this.hidden=true">👎 No</button>
      </div>
      <div class="rate-no" hidden style="margin-top:12px">
        <label for="rate-comment">What was missing? (optional)</label>
        <textarea id="rate-comment" name="comment" maxlength="300" rows="3" style="width:100%"></textarea>
        <button class="btn" name="helpful" value="0" style="margin-top:8px">Send</button>
      </div>
    </form>
  @endif
</div></div></section>
