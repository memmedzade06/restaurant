<?php

namespace App\Services;

/**
 * İki nəfərlik onlayn "101" domino (çək domino, double-six, 28 daş) — server tərəfi mühərrik.
 *
 * Bütün oyun vəziyyəti serverdə saxlanılır (DominoMatch.state). Hər gediş burada yoxlanılır,
 * ona görə heç bir oyunçu brauzerdən saxtalaşdıra bilməz. Vəziyyət mütləq (neytral) saxlanılır:
 * hər oyunçuya öz baxışı viewFor() ilə verilir.
 *
 * Qaydalar: hər oyunçuya 7 daş, qalan 14 bazarda. İlk əl ən kiçik qoşa ilə açılır
 * (1-1, 2-2, ... 6-6, sonra 0-0). Uyğun daş yoxdursa bazardan çəkilir; bazarda son 2 daş
 * qalanda çəkmək olmur — pas verilir. Daşları ilk qurtaran əli udur və rəqibin qalan
 * daşlarının xalını alır. İki tərəf də bağlananda az xallı udur; bərabərdirsə xal yoxdur.
 * İlk 101 xala çatan bütün oyunu udur.
 */
class DominoRules
{
    public const TARGET = 101;   // oyunu udmaq üçün lazım olan xal
    public const HAND = 7;       // başlanğıcda hər oyunçunun daş sayı
    public const RESERVE = 2;    // bazarda qalan (çəkilməyən) son daşlar

    /** 28 daşlıq tam dəst */
    public static function fullSet(): array
    {
        $set = [];
        for ($a = 0; $a <= 6; $a++) {
            for ($b = $a; $b <= 6; $b++) {
                $set[] = [$a, $b];
            }
        }

        return $set;
    }

    /** Yeni oyun (matç): paylama + ilk əlin açılışı */
    public static function newMatch(): array
    {
        $state = [
            'scores' => [0 => 0, 1 => 0],
            'round' => 0,
            'starter' => null,       // növbəti əli kim açır (əvvəlki əlin qalibi); null — qoşa ilə
            'turn' => null,
            'over' => false,
            'winner' => null,        // matçın qalibi (0/1)
            'hands' => [0 => [], 1 => []],
            'bone' => [],
            'chain' => [],
            'left' => null,
            'right' => null,
            'passes' => 0,
            'last' => null,          // son qoyulan daş: ['seat'=>, 'tile'=>[a,b], 'side'=>]
            'round_end' => null,     // son əlin nəticəsi (UI üçün)
        ];
        self::startRound($state);

        return $state;
    }

    /** Yeni əl başlat: paylama və açılış */
    private static function startRound(array &$s): void
    {
        $deck = self::fullSet();
        shuffle($deck);
        $s['hands'] = [0 => array_slice($deck, 0, self::HAND), 1 => array_slice($deck, self::HAND, self::HAND)];
        $s['bone'] = array_slice($deck, self::HAND * 2);
        $s['chain'] = [];
        $s['left'] = null;
        $s['right'] = null;
        $s['passes'] = 0;
        $s['last'] = null;
        $s['round']++;

        if ($s['starter'] === null) {
            // İlk əl (və ya bərabərlikdən sonra): ən kiçik qoşa avtomatik açır
            $open = self::openingSeatAndTile($s);
            $seat = $open['seat'];
            self::placeTile($s, $open['tile'], 'right'); // boş zəncirdə tərəf fərq etməz
            self::removeTile($s['hands'][$seat], $open['tile']);
            $s['last'] = ['seat' => $seat, 'tile' => $open['tile'], 'side' => 'open'];
            $s['turn'] = 1 - $seat;
        } else {
            // Növbəti əllər: əvvəlki əli udan başlayır və istədiyi daşı qoyur
            $s['turn'] = $s['starter'];
        }
    }

    /** İlk əli açan oyunçu və daş: ən kiçik qoşa (1-1..6-6, sonra 0-0); heç kimdə yoxdursa — ən ağır daş */
    private static function openingSeatAndTile(array $s): array
    {
        foreach ([1, 2, 3, 4, 5, 6, 0] as $d) {
            foreach ([0, 1] as $seat) {
                $i = self::indexOfTile($s['hands'][$seat], [$d, $d]);
                if ($i > -1) {
                    return ['seat' => $seat, 'tile' => $s['hands'][$seat][$i]];
                }
            }
        }
        // qoşa yoxdur — ən ağır daş açır
        $best = -1;
        $res = ['seat' => 0, 'tile' => $s['hands'][0][0]];
        foreach ([0, 1] as $seat) {
            foreach ($s['hands'][$seat] as $t) {
                if (self::pip($t) > $best) {
                    $best = self::pip($t);
                    $res = ['seat' => $seat, 'tile' => $t];
                }
            }
        }

        return $res;
    }

    /* ---------- Köməkçilər ---------- */

    public static function pip(array $t): int
    {
        return $t[0] + $t[1];
    }

    public static function handPips(array $hand): int
    {
        $s = 0;
        foreach ($hand as $t) {
            $s += self::pip($t);
        }

        return $s;
    }

    private static function indexOfTile(array $hand, array $tile): int
    {
        foreach ($hand as $i => $t) {
            if (($t[0] === $tile[0] && $t[1] === $tile[1]) || ($t[0] === $tile[1] && $t[1] === $tile[0])) {
                return $i;
            }
        }

        return -1;
    }

    private static function removeTile(array &$hand, array $tile): void
    {
        $i = self::indexOfTile($hand, $tile);
        if ($i > -1) {
            array_splice($hand, $i, 1);
        }
    }

    /** Daş verilən tərəfə uyğundurmu (boş zəncir — həmişə uyğun) */
    public static function fits(array $s, array $tile, string $side): bool
    {
        if (! $s['chain']) {
            return true;
        }
        $end = $side === 'left' ? $s['left'] : $s['right'];

        return $tile[0] === $end || $tile[1] === $end;
    }

    /** Oyunçunun indiki əlində oynaya biləcəyi daşlar: [['index'=>i,'sides'=>['left'|'right']], ...] */
    public static function playable(array $s, int $seat): array
    {
        $res = [];
        foreach ($s['hands'][$seat] as $i => $t) {
            $sides = [];
            if (! $s['chain']) {
                $sides = ['right'];
            } else {
                if (self::fits($s, $t, 'left')) {
                    $sides[] = 'left';
                }
                if (self::fits($s, $t, 'right')) {
                    $sides[] = 'right';
                }
            }
            if ($sides) {
                $res[] = ['index' => $i, 'sides' => $sides];
            }
        }

        return $res;
    }

    public static function hasMove(array $s, int $seat): bool
    {
        return (bool) self::playable($s, $seat);
    }

    public static function canDraw(array $s): bool
    {
        return count($s['bone']) > self::RESERVE;
    }

    /** Daşı zəncirə qoy (yalnız vəziyyəti dəyişir; yoxlama play()-dədir) */
    private static function placeTile(array &$s, array $tile, string $side): void
    {
        if (! $s['chain']) {
            $s['chain'][] = [$tile[0], $tile[1]];
            $s['left'] = $tile[0];
            $s['right'] = $tile[1];

            return;
        }
        if ($side === 'right') {
            if ($tile[0] === $s['right']) {
                $s['chain'][] = [$tile[0], $tile[1]];
                $s['right'] = $tile[1];
            } else {
                $s['chain'][] = [$tile[1], $tile[0]];
                $s['right'] = $tile[0];
            }
        } else {
            if ($tile[1] === $s['left']) {
                array_unshift($s['chain'], [$tile[0], $tile[1]]);
                $s['left'] = $tile[0];
            } else {
                array_unshift($s['chain'], [$tile[1], $tile[0]]);
                $s['left'] = $tile[1];
            }
        }
    }

    /* ---------- Gedişlər ---------- */

    /**
     * Daş qoy. $index — oyunçunun əlindəki daşın nömrəsi, $side — 'left'/'right'.
     * Qaytarır: yeni vəziyyət, və ya null (gediş qaydalara uyğun deyil).
     */
    public static function play(array $s, int $seat, int $index, string $side): ?array
    {
        if ($s['over'] || $s['turn'] !== $seat || ! isset($s['hands'][$seat][$index])) {
            return null;
        }
        if ($side !== 'left' && $side !== 'right') {
            return null;
        }
        $tile = $s['hands'][$seat][$index];
        if (! self::fits($s, $tile, $side)) {
            return null;
        }

        self::placeTile($s, $tile, $side);
        array_splice($s['hands'][$seat], $index, 1);
        $s['passes'] = 0;
        $s['last'] = ['seat' => $seat, 'tile' => $tile, 'side' => $side];

        if (! $s['hands'][$seat]) {
            // daşları qurtardı — əli udur
            self::endRound($s, $seat, false);
        } else {
            $s['turn'] = 1 - $seat;
        }

        return $s;
    }

    /** Bazardan daş çək (yalnız oynaya biləcək daşın yoxdursa və bazarda daş qalıbsa) */
    public static function draw(array $s, int $seat): ?array
    {
        if ($s['over'] || $s['turn'] !== $seat) {
            return null;
        }
        if (self::hasMove($s, $seat) || ! self::canDraw($s)) {
            return null; // oynaya bildiyi daş var, ya da bazar bitib — çəkmək olmaz
        }
        $s['hands'][$seat][] = array_shift($s['bone']);
        $s['hands'][$seat] = array_values($s['hands'][$seat]);
        $s['last'] = ['seat' => $seat, 'tile' => null, 'side' => 'draw'];

        return $s; // növbə həmin oyunçuda qalır (yenidən çəkə və ya oynaya bilər)
    }

    /** Pas ver (yalnız oynaya biləcək daş yoxdursa və bazar bitibsə) */
    public static function pass(array $s, int $seat): ?array
    {
        if ($s['over'] || $s['turn'] !== $seat) {
            return null;
        }
        if (self::hasMove($s, $seat) || self::canDraw($s)) {
            return null; // ya oynaya bilər, ya da çəkə bilər — pas olmaz
        }
        $s['passes']++;
        $s['last'] = ['seat' => $seat, 'tile' => null, 'side' => 'pass'];

        // hər iki tərəf bağlıdırsa (heç kim oynaya və çəkə bilmir) — əl bağlanır
        $other = 1 - $seat;
        if (! self::hasMove($s, $other) && ! self::canDraw($s)) {
            $mine = self::handPips($s['hands'][$seat]);
            $theirs = self::handPips($s['hands'][$other]);
            if ($mine < $theirs) {
                self::endRound($s, $seat, true);
            } elseif ($theirs < $mine) {
                self::endRound($s, $other, true);
            } else {
                self::endRound($s, null, true); // bərabərlik — xal yoxdur
            }
        } else {
            $s['turn'] = $other;
        }

        return $s;
    }

    /** Təslim: $seat uduzur, rəqib matçı udur */
    public static function resign(array $s, int $seat): array
    {
        $s['over'] = true;
        $s['winner'] = 1 - $seat;
        $s['turn'] = null;
        $s['round_end'] = ['winner' => 1 - $seat, 'pts' => 0, 'blocked' => false, 'resigned' => true];

        return $s;
    }

    /** Əli bitir: qalibə rəqibin xalını yaz; 101-ə çatılıbsa matç bitir, yoxsa yeni əl */
    private static function endRound(array &$s, ?int $winner, bool $blocked): void
    {
        $pts = 0;
        if ($winner !== null) {
            $loser = 1 - $winner;
            $pts = self::handPips($s['hands'][$loser]);
            $s['scores'][$winner] += $pts;
        }
        $s['round_end'] = ['winner' => $winner, 'pts' => $pts, 'blocked' => $blocked];
        $s['starter'] = $winner; // növbəti əli bu əlin qalibi açır; bərabərlikdə (null) qoşa ilə
        $s['turn'] = null;

        if ($winner !== null && $s['scores'][$winner] >= self::TARGET) {
            $s['over'] = true;
            $s['winner'] = $winner;

            return;
        }
        // yeni əl
        self::startRound($s);
    }

    /* ---------- Baxış ---------- */

    /** Oyunçunun öz baxışı: öz əli, rəqibin daş sayı, zəncir, uclar, növbə və s. */
    public static function viewFor(array $s, int $seat): array
    {
        $opp = 1 - $seat;
        $turn = $s['turn'] === null ? null : ($s['turn'] === $seat ? 0 : 1);
        $playable = ($s['turn'] === $seat && ! $s['over']) ? self::playable($s, $seat) : [];

        $re = null;
        if ($s['round_end']) {
            $w = $s['round_end']['winner'];
            $re = [
                'result' => $w === null ? 'draw' : ($w === $seat ? 'win' : 'loss'),
                'pts' => $s['round_end']['pts'],
                'blocked' => $s['round_end']['blocked'] ?? false,
            ];
        }

        return [
            'hand' => array_values($s['hands'][$seat]),
            'oppCount' => count($s['hands'][$opp]),
            'chain' => $s['chain'],
            'left' => $s['left'],
            'right' => $s['right'],
            'bone' => count($s['bone']),
            'turn' => $turn,                 // 0 — mənim növbəm, 1 — rəqib, null — əl bitib
            'scores' => [$s['scores'][$seat], $s['scores'][$opp]], // [mən, rəqib]
            'target' => self::TARGET,
            'round' => $s['round'],
            'playable' => $playable,
            'canDraw' => $s['turn'] === $seat && ! self::hasMove($s, $seat) && self::canDraw($s),
            'canPass' => $s['turn'] === $seat && ! self::hasMove($s, $seat) && ! self::canDraw($s),
            'last' => $s['last'],
            'round_end' => $re,
            'over' => $s['over'],
            'won' => $s['over'] ? ($s['winner'] === $seat) : null,
        ];
    }
}
