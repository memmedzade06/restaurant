{{-- "Qum saatı" xəbərdarlığı: xal zamanla azalır, nə vaxt bitəcəyi canlı göstərilir. Parametrlər: $points, $user --}}
@if (\App\Services\PointsDecay::applies($user ?? null))
@php $perDay = \App\Services\PointsDecay::perDay(); @endphp
<div class="points-decay">
    @include('frontend.partials.hourglass', ['class' => 'hourglass-lg'])
    <div>
        <b>Xallar qum saatı kimi azalır!</b>
        <span>Hər 24 saatda balansdan {{ \App\Services\Referrals::format($perDay) }} xal çıxılır — xallarınızı tez hədiyyəyə çevirin.</span>
        @if ((float) $points > 0)
            <span class="points-decay-left">Xallarınız <b data-points-ends="{{ (float) $points }}">{{ \App\Services\Referrals::format((float) $points / $perDay) }} gün</b> sonra bitəcək</span>
        @endif
    </div>
</div>
@endif
