{{-- The signature and the stamp side by side. Block images in their own cells: DomPDF lifts an inline image above its
     line, so a tall signature or stamp used to cover the name printed over it. --}}
<table class="sign-images">
  <tr>
    @if ($person['signature'])<td><img class="signature" src="{{ $person['signature'] }}" alt=""></td>@endif
    @if ($person['stamp'])<td><img class="stamp" src="{{ $person['stamp'] }}" alt=""></td>@endif
    @if (! $person['signature'] && ! $person['stamp'])<td><span class="muted">—</span></td>@endif
  </tr>
</table>
