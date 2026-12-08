{{-- Balans rəqəmi: "qum saatı" işləyirsə brauzerdə canlı azalır (js/points-live.js). Parametrlər: $points, $user --}}
@if (\App\Services\PointsDecay::applies($user ?? null))<span class="live-points" data-live-points="{{ (float) $points }}">{{ number_format((float) $points, 3, ',', ' ') }}</span>@else{{ \App\Services\Referrals::format((float) $points) }}@endif
