<svg class="bed-drawing" viewBox="0 0 152 82" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
    <!-- A simple top-view bed symbol; no physical layout or patient illustration. -->
    <rect class="bed-drawing-shadow" x="12" y="13" width="132" height="62" rx="12"/>
    <rect class="bed-drawing-frame" x="9" y="10" width="134" height="62" rx="10"/>
    <rect class="bed-drawing-sheet" x="17" y="15" width="118" height="52" rx="9"/>
    <rect class="bed-drawing-pillow" x="24" y="23" width="30" height="36" rx="8"/>
    <path class="bed-drawing-blanket" d="M62 15h64a9 9 0 0 1 9 9v34a9 9 0 0 1-9 9H62z"/>
    <path class="bed-drawing-line" d="M62 16v50M69 18v46"/>
    <rect class="bed-drawing-head" x="5" y="7" width="9" height="68" rx="4"/>
    <rect class="bed-drawing-head" x="138" y="9" width="8" height="64" rx="4"/>
    <path class="bed-drawing-rail" d="M33 10h27m20 0h27M33 72h27m20 0h27"/>
    <?php if($state==='cleaning'): ?>
        <path class="bed-drawing-symbol" d="M96 29v24m-12-12h24m-20-8 16 16m0-16L88 49"/>
    <?php elseif(in_array($state,['out_of_service','unavailable'],true)): ?>
        <circle class="bed-drawing-symbol" cx="97" cy="41" r="12"/>
        <path class="bed-drawing-symbol" d="m88 50 18-18"/>
    <?php elseif($state==='available'): ?>
        <path class="bed-drawing-symbol bed-drawing-check" d="m88 41 6 6 12-13"/>
    <?php endif; ?>
</svg>
