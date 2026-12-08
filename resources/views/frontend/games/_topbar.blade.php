{{-- Oyun səhifəsinin yuxarısı: "Oyunlara qayıt" + diqqətçəkən qızılı "Hədiyyə marketi" düyməsi (xalları hədiyyəyə çevirmək) --}}
<div class="games-topbar">
    <a href="{{ route('games.index') }}" class="back-link"><i class="fa fa-arrow-left"></i> Oyunlara qayıt</a>
    <a href="{{ route('market') }}" class="market-link">
        <i class="fa fa-gift"></i>
        <span>Hədiyyə marketi</span>
        @auth
            <b class="market-link-balance"><i class="fa fa-star"></i>@include('frontend.partials.live-points', ['points' => auth()->user()->points, 'user' => auth()->user()])@if (\App\Services\PointsDecay::applies(auth()->user()))
                    @include('frontend.partials.hourglass')
                @endif</b>
        @endauth
    </a>
</div>
