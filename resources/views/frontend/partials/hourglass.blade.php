{{-- Qum saatı ikonu: qum yuxarıdan aşağı axır. $class — əlavə sinif (ölçü üçün) --}}
<svg class="hourglass {{ $class ?? '' }}" viewBox="0 0 24 32" aria-hidden="true" focusable="false">
    <defs>
        <clipPath id="hgTop{{ $id = 'h' . substr(md5(uniqid('', true)), 0, 6) }}"><path d="M5 4h14c0 6-5 8-6 12h-2c-1-4-6-6-6-12z"/></clipPath>
        <clipPath id="hgBot{{ $id }}"><path d="M11 16h2c1 4 6 6 6 12H5c0-6 5-8 6-12z"/></clipPath>
    </defs>
    <g class="hg-body">
        <g clip-path="url(#hgTop{{ $id }})"><rect class="hg-sand hg-sand-top" x="4" y="4" width="16" height="12"/></g>
        <rect class="hg-sand hg-stream" x="11.4" y="15" width="1.2" height="13"/>
        <g clip-path="url(#hgBot{{ $id }})"><rect class="hg-sand hg-sand-bot" x="4" y="16" width="16" height="12"/></g>
        <path class="hg-glass" d="M5 4h14c0 6-5 8-6 12 1 4 6 6 6 12H5c0-6 5-8 6-12-1-4-6-6-6-12z"/>
        <rect class="hg-cap" x="3" y="1.5" width="18" height="2.8" rx="1.2"/>
        <rect class="hg-cap" x="3" y="27.7" width="18" height="2.8" rx="1.2"/>
    </g>
</svg>
