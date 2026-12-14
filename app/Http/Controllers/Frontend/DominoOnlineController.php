<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\DominoInvite;
use App\Models\DominoMatch;
use App\Models\User;
use App\Services\DominoRules;
use App\Services\Points;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * İki nəfərlik onlayn domino: saytdakı təsdiqlənmiş oyunçular bir-birini dəvət edir və oynayır.
 * Canlı əlaqə (websocket) olmadığı üçün brauzer vəziyyəti bir neçə saniyədən bir soruşur.
 * Oyun vəziyyəti serverdədir: hər gediş DominoRules ilə yoxlanır.
 * Xal: qalib +config('games.domino.points_win'), uduzan -config('games.domino.points_loss')
 * (balans 0-dan aşağı düşmür); eyni iki oyunçu arasında gündə yalnız pair_daily_limit oyun xal verir.
 */
class DominoOnlineController extends Controller
{
    /** Dəvət oluna bilən oyunçular: saytdadır, özü deyil */
    public function players(Request $request): JsonResponse
    {
        $me = $request->user();
        $busy = $this->busyUserIds();
        $users = User::online()->where('id', '!=', $me->id)->orderByDesc('last_seen_at')->limit(30)->get(['id', 'name']);

        return response()->json([
            'players' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->short_name,
                'busy' => in_array($u->id, $busy, true),
            ]),
        ]);
    }

    /** Dəvət göndər */
    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $me = $request->user();
        $to = User::online()->find($data['user_id']);

        if (! $to || $to->id === $me->id) {
            return response()->json(['message' => 'Bu oyunçu hazırda saytda deyil.'], 422);
        }
        if (DominoMatch::activeFor($me->id)) {
            return response()->json(['message' => 'Əvvəlcə davam edən oyununuzu bitirin.'], 422);
        }
        if (DominoMatch::activeFor($to->id)) {
            return response()->json(['message' => 'Bu oyunçu hazırda başqa oyundadır.'], 422);
        }

        // köhnə gözləyən dəvətlərimi ləğv edirik — eyni anda bir dəvət
        DominoInvite::where('from_user_id', $me->id)->where('status', 'pending')->update(['status' => 'cancelled']);

        $invite = DominoInvite::create([
            'from_user_id' => $me->id,
            'to_user_id' => $to->id,
            'expires_at' => now()->addSeconds(DominoInvite::TTL),
        ]);

        return response()->json(['invite' => ['id' => $invite->id, 'to' => $to->short_name, 'expires_in' => DominoInvite::TTL]]);
    }

    /** Saytın bütün səhifələri bunu soruşur: gələn dəvətlər, göndərdiyim dəvətin vəziyyəti, davam edən oyunum */
    public function inbox(Request $request): JsonResponse
    {
        $me = $request->user();
        $incoming = DominoInvite::pending()->where('to_user_id', $me->id)->with('from:id,name')->latest('id')->limit(3)->get();
        $outgoing = DominoInvite::where('from_user_id', $me->id)->latest('id')->first();
        $match = DominoMatch::activeFor($me->id);

        $out = null;
        if ($outgoing && $outgoing->updated_at > now()->subSeconds(DominoInvite::TTL + 30)) {
            $status = $outgoing->status === 'pending' && $outgoing->expires_at <= now() ? 'expired' : $outgoing->status;
            $out = [
                'id' => $outgoing->id,
                'status' => $status,
                'to' => optional($outgoing->to)->short_name,
                'match_url' => $outgoing->match_id ? route('games.domino.match', $outgoing->match_id) : null,
            ];
        }

        return response()->json([
            'incoming' => $incoming->map(fn (DominoInvite $i) => [
                'id' => $i->id,
                'from' => $i->from->short_name,
                'expires_in' => max(0, now()->diffInSeconds($i->expires_at, false)),
            ]),
            'outgoing' => $out,
            'match_url' => $match ? route('games.domino.match', $match) : null,
        ]);
    }

    /** Dəvəti qəbul et — oyun yaranır */
    public function accept(Request $request, DominoInvite $invite): JsonResponse
    {
        $me = $request->user();
        abort_unless((int) $invite->to_user_id === (int) $me->id, 403);

        return DB::transaction(function () use ($invite, $me) {
            $invite = DominoInvite::whereKey($invite->id)->lockForUpdate()->first();
            if ($invite->status !== 'pending' || $invite->expires_at <= now()) {
                return response()->json(['message' => 'Dəvətin vaxtı keçib və ya ləğv olunub.'], 422);
            }
            if (DominoMatch::activeFor($me->id) || DominoMatch::activeFor($invite->from_user_id)) {
                $invite->update(['status' => 'cancelled']);

                return response()->json(['message' => 'Oyunçulardan biri artıq başqa oyundadır.'], 422);
            }

            // dəvət edən oyunçu 0-dır
            $match = DominoMatch::create([
                'player0_id' => $invite->from_user_id,
                'player1_id' => $me->id,
                'state' => $this->withDeadline(DominoRules::newMatch()),
                'player0_seen_at' => now(),
                'player1_seen_at' => now(),
            ]);
            $invite->update(['status' => 'accepted', 'match_id' => $match->id]);
            DominoInvite::where('status', 'pending')
                ->whereIn('to_user_id', [$me->id, $invite->from_user_id])
                ->update(['status' => 'cancelled']);

            return response()->json(['match_url' => route('games.domino.match', $match)]);
        });
    }

    public function decline(Request $request, DominoInvite $invite): JsonResponse
    {
        abort_unless((int) $invite->to_user_id === (int) $request->user()->id, 403);
        if ($invite->status === 'pending') {
            $invite->update(['status' => 'declined']);
        }

        return response()->json(['ok' => true]);
    }

    public function cancel(Request $request, DominoInvite $invite): JsonResponse
    {
        abort_unless((int) $invite->from_user_id === (int) $request->user()->id, 403);
        if ($invite->status === 'pending') {
            $invite->update(['status' => 'cancelled']);
        }

        return response()->json(['ok' => true]);
    }

    /** Oyun səhifəsi — onlayn domino lövhəsi */
    public function show(Request $request, DominoMatch $match): View
    {
        $seat = $match->seatOf($request->user());
        abort_if($seat === null, 403);
        $opp = $seat === 0 ? $match->player1 : $match->player0;

        return view('frontend.games.domino_online', [
            'match' => $match,
            'seat' => $seat,
            'opponentName' => $opp->short_name,
        ]);
    }

    /** Oyunun vəziyyəti (brauzer hər ~1.5 saniyədən bir soruşur) */
    public function state(Request $request, DominoMatch $match): JsonResponse
    {
        $seat = $match->seatOf($request->user());
        abort_if($seat === null, 403);

        $match = DB::transaction(function () use ($match, $seat) {
            $match = DominoMatch::whereKey($match->id)->lockForUpdate()->first();
            $match->forceFill(["player{$seat}_seen_at" => now()]);
            // növbə vaxtı bitibsə — növbədəki oyunçu uduzur (server qərar verir)
            $st = $match->state;
            if ($match->isPlaying() && ($st['turn'] ?? null) !== null && isset($st['deadline']) && now()->timestamp > (int) $st['deadline']) {
                $match->state = DominoRules::resign($st, (int) $st['turn']);
                $this->finalize($match, 'timeout');
            }
            // rəqib çoxdan səhifədə deyilsə — oyundan çıxmış sayılır, qalan oyunçu qalib gəlir
            $oppSeen = $match->{'player' . (1 - $seat) . '_seen_at'};
            if ($match->isPlaying() && $oppSeen && $oppSeen->lt(now()->subSeconds(DominoMatch::SEEN_TIMEOUT))) {
                $s = DominoRules::resign($match->state, 1 - $seat); // rəqib getdi — bu oyunçu udur
                $match->state = $s;
                $this->finalize($match, 'left');
            }
            $match->save();

            return $match;
        });

        return response()->json($this->payload($match, $seat));
    }

    /** Daş qoy: index — əlindəki daşın nömrəsi, side — left/right */
    public function play(Request $request, DominoMatch $match): JsonResponse
    {
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'side' => ['required', 'in:left,right'],
        ]);

        return $this->act($request, $match, fn (array $s, int $seat) => DominoRules::play($s, $seat, $data['index'], $data['side']));
    }

    /** Bazardan daş çək */
    public function draw(Request $request, DominoMatch $match): JsonResponse
    {
        return $this->act($request, $match, fn (array $s, int $seat) => DominoRules::draw($s, $seat));
    }

    /** Pas ver */
    public function pass(Request $request, DominoMatch $match): JsonResponse
    {
        return $this->act($request, $match, fn (array $s, int $seat) => DominoRules::pass($s, $seat));
    }

    /** Təslim ol */
    public function resign(Request $request, DominoMatch $match): JsonResponse
    {
        $seat = $match->seatOf($request->user());
        abort_if($seat === null, 403);

        $match = DB::transaction(function () use ($match, $seat) {
            $match = DominoMatch::whereKey($match->id)->lockForUpdate()->first();
            if ($match->isPlaying()) {
                $match->state = DominoRules::resign($match->state, $seat);
                $this->finalize($match, 'resigned');
                $match->save();
            }

            return $match;
        });

        return response()->json($this->payload($match, $seat));
    }

    /**
     * Oyunçunun hərəkəti: vəziyyəti kilidləyib dəyişir. $change null qaytarsa — hərəkət qaydalara uyğun deyil.
     */
    private function act(Request $request, DominoMatch $match, callable $change): JsonResponse
    {
        $seat = $match->seatOf($request->user());
        abort_if($seat === null, 403);

        return DB::transaction(function () use ($match, $seat, $change) {
            $match = DominoMatch::whereKey($match->id)->lockForUpdate()->first();
            if (! $match->isPlaying()) {
                return response()->json(['message' => 'Oyun bitib.'] + $this->payload($match, $seat), 422);
            }
            $s = $change($match->state, $seat);
            if ($s === null) {
                return response()->json(['message' => 'Bu gediş mümkün deyil.'] + $this->payload($match, $seat), 422);
            }
            if (empty($s['over'])) {
                $s = $this->withDeadline($s); // növbə dəyişdi — vaxtı yenilə
            }
            $match->state = $s;
            $match->version++;
            $match->forceFill(["player{$seat}_seen_at" => now()]);
            if (! empty($s['over'])) {
                $this->finalize($match, 'finished');
            }
            $match->save();

            return response()->json($this->payload($match, $seat));
        });
    }

    /** Oyun bitdi: statusu yaz, qalibə/uduzana xal ver (vəziyyət artıq over=true olmalıdır) */
    private function finalize(DominoMatch $match, string $reason): void
    {
        if ($match->status === 'finished') {
            return;
        }
        $s = $match->state;
        $winner = $s['winner'];
        $match->status = 'finished';
        $match->winner = $winner;
        $match->end_reason = $reason;

        [$wDelta, $lDelta] = $this->award($match, $winner);
        $s['awarded'] = [$winner => $wDelta, 1 - $winner => $lDelta]; // hər oyunçunun bu oyundan xal dəyişikliyi
        $match->state = $s;
        $match->version++;
    }

    /** Qalibə +points_win, uduzana -points_loss (balans 0-dan aşağı düşmür); pair_daily_limit nəzərə alınır */
    private function award(DominoMatch $match, int $winnerSeat): array
    {
        $winPts = (float) config('games.domino.points_win', 0.2);
        $lossPts = (float) config('games.domino.points_loss', 0.2);
        $pairLimit = (int) config('games.domino.pair_daily_limit', 3);

        $winnerId = $winnerSeat === 0 ? (int) $match->player0_id : (int) $match->player1_id;
        $loserId = $winnerSeat === 0 ? (int) $match->player1_id : (int) $match->player0_id;

        // bu gün bu iki oyunçu arasında bitmiş oyun sayı (bu oyun daxil deyil)
        $a = (int) $match->player0_id;
        $b = (int) $match->player1_id;
        $pairToday = DominoMatch::where('status', 'finished')
            ->where('id', '<>', $match->id)
            ->whereDate('updated_at', now('Asia/Baku')->toDateString())
            ->where(function ($q) use ($a, $b) {
                $q->where(fn ($x) => $x->where('player0_id', $a)->where('player1_id', $b))
                    ->orWhere(fn ($x) => $x->where('player0_id', $b)->where('player1_id', $a));
            })->count();

        if ($pairLimit > 0 && $pairToday >= $pairLimit) {
            return [0.0, 0.0]; // bu cütlük üçün bugünkü xal limiti dolub
        }

        $wDelta = 0.0;
        $lDelta = 0.0;

        $winner = User::find($winnerId);
        if ($winner && $winner->earnsGamePoints() && $winPts > 0) {
            User::whereKey($winnerId)->increment('points', $winPts);
            Points::log($winnerId, $winPts, 'domino', ['mode' => 'online', 'match' => $match->id, 'result' => 'win']);
            $wDelta = $winPts;
        }

        $loser = User::find($loserId);
        if ($loser && $loser->earnsGamePoints() && $lossPts > 0) {
            $deduct = min($lossPts, (float) $loser->points); // balans 0-dan aşağı düşməsin
            if ($deduct > 0) {
                User::whereKey($loserId)->decrement('points', $deduct);
                Points::log($loserId, -$deduct, 'domino', ['mode' => 'online', 'match' => $match->id, 'result' => 'loss']);
                $lDelta = -$deduct;
            }
        }

        return [$wDelta, $lDelta];
    }

    /** Brauzerə göndərilən vəziyyət — həmişə oyunçunun öz baxışından */
    private function payload(DominoMatch $match, int $seat): array
    {
        $v = DominoRules::viewFor($match->state, $seat);
        $oppSeen = $match->{'player' . (1 - $seat) . '_seen_at'};
        $s = $match->state;

        $v['version'] = $match->version;
        $v['status'] = $match->status;
        $v['oppOnline'] = $oppSeen && $oppSeen->gt(now()->subSeconds(20));
        $v['turnSeconds'] = ($match->isPlaying() && ($s['turn'] ?? null) !== null && isset($s['deadline']))
            ? max(0, (int) $s['deadline'] - now()->timestamp)
            : null;
        $v['result'] = $match->isPlaying() ? null : [
            'won' => (int) $match->winner === $seat,
            'reason' => $match->end_reason,
            'points' => $s['awarded'][$seat] ?? 0, // bu oyunçunun bu oyundan aldığı/itirdiyi xal
        ];

        return $v;
    }

    /** Növbə vaxtını (deadline) vəziyyətə yaz: oyun davam edirsə və növbə varsa */
    private function withDeadline(array $s): array
    {
        if (empty($s['over']) && ($s['turn'] ?? null) !== null) {
            $s['deadline'] = now()->timestamp + (int) config('games.domino.turn_seconds', 30);
        } else {
            unset($s['deadline']);
        }

        return $s;
    }

    /** Hazırda oyunda olan istifadəçilər */
    private function busyUserIds(): array
    {
        return DominoMatch::where('status', 'playing')->get(['player0_id', 'player1_id'])
            ->flatMap(fn ($m) => [(int) $m->player0_id, (int) $m->player1_id])->all();
    }
}
