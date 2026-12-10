<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\MapTeam;
use App\Services\MapWar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Xəritə savaşı: xəritə, komanda yaratmaq/qoşulmaq və hücum (suallar).
 * Hücumun sualları və düz cavabları serverdə saxlanılır — brauzerə yalnız sual və variantlar gedir.
 */
class MapController extends Controller
{
    public function show(Request $request): View
    {
        MapWar::finalizePastWeeks(); // bitmiş həftəyə yekun (cron olmasa da)
        $user = $request->user();
        // dəvət linki ilə gəlib: kim, hansı komandaya çağırır (sorğunu göndərmək üçün giriş lazımdır)
        $invite = $request->session()->get('map_invite');
        $inviteInfo = null;
        if ($invite && ($inviter = MapWar::validInviter((int) $invite['team'], (int) $invite['inviter']))) {
            if ($user && $user->map_team_id === (int) $invite['team']) {
                $request->session()->forget('map_invite');
            } else {
                $inviteInfo = ['team' => $inviter->mapTeam->name, 'color' => $inviter->mapTeam->color, 'inviter' => $inviter->short_name];
            }
        }

        return view('frontend.games.map', [
            'map' => [
                'board' => MapWar::board(),
                'me' => MapWar::me($user),
                'invite' => $inviteInfo,
                'image' => asset('images/games/az-map.webp') . '?v=3',
                'size' => MapWar::MAP_SIZE,
                'seconds' => (int) MapWar::config('seconds', 5),
                'perAttack' => (int) MapWar::config('questions_per_attack', 3),
                'attacksPerDay' => (int) MapWar::config('attacks_per_day', 10),
                'maxMembers' => MapWar::maxMembers(),
                'nameMin' => (int) MapWar::config('team_name_min', 3),
                'nameMax' => (int) MapWar::config('team_name_max', 20),
                'urls' => [
                    'state' => route('games.map.state'),
                    'create' => route('games.map.team.create'),
                    'request' => route('games.map.request'),
                    'cancel' => route('games.map.request.cancel'),
                    'decide' => route('games.map.request.decide', ['joinRequest' => '__ID__']),
                    'leave' => route('games.map.team.leave'),
                    'attack' => route('games.map.attack'),
                    'answer' => route('games.map.answer'),
                    'login' => route('login'),
                    'register' => route('register'),
                    'verify' => $user && ! $user->isVerified() ? route($user->verificationRoute()) : null,
                ],
            ],
            'rewards' => [
                'places' => array_map('floatval', array_values((array) MapWar::config('place_points', [5, 4, 3]))),
                'winner' => (float) MapWar::config('winner_points', 1),
                'minPower' => (int) MapWar::config('min_power', 3),
            ],
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        return response()->json(['board' => MapWar::board(), 'me' => MapWar::me($request->user())]);
    }

    public function createTeam(Request $request): JsonResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:60']], ['name.required' => 'Komandaya ad yazın.']);
        $team = MapWar::createTeam($request->user(), (string) $request->input('name'));

        return $this->fresh($request, "«{$team->name}» komandası yaradıldı. Dostlarınızı çağırın!");
    }

    /** Dəvət linki (imzalı): dəvəti sessiyada yadda saxlayıb xəritəyə aparır — orada "Sorğu göndər" düyməsi çıxır */
    public function invite(Request $request, MapTeam $team, int $inviter)
    {
        $request->session()->put('map_invite', ['team' => $team->id, 'inviter' => $inviter]);

        return redirect()->route('games.map');
    }

    /** Dəvət linki ilə gələn oyunçu qoşulma sorğusu göndərir */
    public function requestJoin(Request $request): JsonResponse
    {
        $invite = $request->session()->get('map_invite');
        if (! $invite) {
            return response()->json(['message' => 'Komandaya yalnız üzvün dəvət linki ilə qoşulmaq olar.'], 422);
        }
        MapWar::requestJoin($request->user(), (int) $invite['team'], (int) $invite['inviter']);
        $request->session()->forget('map_invite');

        return $this->fresh($request, 'Sorğu göndərildi. Sizi dəvət edən təsdiqləyəndə komandaya düşəcəksiniz.');
    }

    public function cancelRequest(Request $request): JsonResponse
    {
        MapWar::cancelRequest($request->user());

        return $this->fresh($request, 'Sorğu ləğv olundu.');
    }

    /** Dəvətçi sorğunu təsdiqləyir və ya rədd edir */
    public function decide(Request $request, int $joinRequest): JsonResponse
    {
        $approve = $request->boolean('approve');
        $user = MapWar::decide($request->user()->fresh(), $joinRequest, $approve);

        return $this->fresh($request, $user ? "{$user->short_name} komandaya qoşuldu." : 'Sorğu rədd edildi.');
    }

    public function leaveTeam(Request $request): JsonResponse
    {
        MapWar::leaveTeam($request->user());

        return $this->fresh($request, 'Komandadan çıxdınız.');
    }

    /** Hücum başlayır: bir hücum xərclənir, ilk sual verilir. Yarımçıq hücum varsa — o davam edir */
    public function attack(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['region' => ['required', 'string', 'in:' . implode(',', array_keys(MapWar::REGIONS))]]);
        if (! MapWar::canPlay($user)) {
            return response()->json(['message' => 'Xəritə savaşında təsdiqlənmiş qonaqlar və adminlər oynaya bilər.'], 403);
        }
        if (! $user->map_team_id) {
            return response()->json(['message' => 'Əvvəlcə komanda yaradın və ya birinə qoşulun.'], 422);
        }

        $attack = Cache::get($this->key($user->id));
        if (! $attack) {
            if (! MapWar::useAttack($user)) {
                return response()->json(['message' => 'Bu günün hücumları bitdi. Sabah yenə gəlin!'], 429);
            }
            $attack = [
                'region' => $data['region'],
                'items' => $this->pickQuestions($user->id, (int) MapWar::config('questions_per_attack', 3), $data['region']),
                'index' => 0, 'correct' => 0, 'askedAt' => microtime(true),
            ];
            Cache::put($this->key($user->id), $attack, now()->addMinutes(30));
        }

        return response()->json(['attack' => $this->publicAttack($attack)]);
    }

    public function answer(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['choice' => ['nullable', 'integer', 'min:0', 'max:5']]);
        $key = $this->key($user->id);
        $attack = Cache::get($key);
        if (! $attack) {
            return response()->json(['message' => 'Hücum tapılmadı. Yenidən başlayın.'], 409);
        }

        $item = $attack['items'][$attack['index']];
        $late = microtime(true) - $attack['askedAt'] > (int) MapWar::config('seconds', 5) + 1.5; // şəbəkə üçün kiçik ehtiyat
        $right = ! $late && isset($data['choice']) && (int) $data['choice'] === $item['answer'];
        if ($right) {
            $attack['correct']++;
        }
        $attack['index']++;
        $reply = ['right' => $right, 'late' => $late, 'answer' => $item['answer']];

        if ($attack['index'] < count($attack['items'])) {
            $attack['askedAt'] = microtime(true);
            Cache::put($key, $attack, now()->addMinutes(30));

            return response()->json($reply + ['attack' => $this->publicAttack($attack)]);
        }

        // hücum bitdi: düz cavablar gücə çevrilir
        Cache::forget($key);
        $power = $attack['correct'] * (int) MapWar::config('power_per_correct', 1);
        $result = MapWar::addPower($user->fresh(), $attack['region'], $power);

        return response()->json($reply + [
            'done' => [
                'region' => $attack['region'],
                'correct' => $attack['correct'],
                'total' => count($attack['items']),
                'power' => $power,
                'captured' => $result['captured'],
            ],
            'board' => MapWar::board(),
            'me' => MapWar::me($user->fresh()),
        ]);
    }

    private function key(int $userId): string
    {
        return 'map:attack:' . $userId;
    }

    /**
     * Hücum olunan regionun sual bazasından (config/map_questions.php) suallar; variantlar qarışdırılır.
     * Region sualı azdırsa, ümumi Bilik Yarışı bazasından (asan+orta) doldurulur.
     * Təkrar yoxdur: oyunçuya həmin region üzrə əvvəl görmədiyi suallar verilir. Baza bitəndə dövr
     * yenidən başlayır (gördükləri siyahısı sıfırlanır, amma bu hücumun sualları yeni dövrün ilk sualları sayılır).
     */
    private function pickQuestions(int $userId, int $n, string $region): array
    {
        $all = collect(config("map_questions.{$region}", []))->values();
        if ($all->count() < $n) {
            // region sualı çatmır: ümumi Azərbaycan bazasından (asan+orta) doldur
            $general = collect(config('quiz.questions', []))->filter(fn ($q) => ($q['l'] ?? 1) <= 2)->values();
            $all = $all->concat($general)->values();
        }

        // sualın id-si — bazadakı sırası (shuffle() açarları sıfırladığı üçün id-lərlə işləyirik)
        $key = 'map:seen:' . $userId . ':' . $region;
        $seen = array_flip(Cache::get($key, []));
        $ids = $all->keys()->reject(fn ($id) => isset($seen[$id]))->shuffle()->take($n)->all();
        if (count($ids) < $n) {
            // baza bitdi: yeni dövr — qalan yerləri bu hücumda olmayan köhnə suallarla doldur
            $seen = [];
            $ids = array_merge($ids, $all->keys()->diff($ids)->shuffle()->take($n - count($ids))->all());
        }
        Cache::put($key, array_merge(array_keys($seen), $ids), now()->addDays(90));

        return collect($ids)->shuffle()->map(fn ($id) => $all[$id])->map(function ($q) {
            $options = collect(array_merge([$q['a']], $q['w']))->shuffle()->values();

            return ['q' => $q['q'], 'options' => $options->all(), 'answer' => $options->search($q['a'])];
        })->values()->all();
    }

    private function publicAttack(array $attack): array
    {
        $item = $attack['items'][$attack['index']];
        $seconds = (int) MapWar::config('seconds', 5);

        return [
            'region' => $attack['region'],
            'index' => $attack['index'],
            'total' => count($attack['items']),
            'correct' => $attack['correct'],
            'question' => $item['q'],
            'options' => $item['options'],
            'seconds' => $seconds,
            'left' => max(0, round($seconds - (microtime(true) - $attack['askedAt']), 1)), // yarımçıq hücuma qayıdanda
        ];
    }

    private function fresh(Request $request, string $message): JsonResponse
    {
        $user = $request->user()->fresh();
        Cache::forget('map:state:' . MapWar::week()); // komanda siyahısı dəyişdi

        return response()->json(['message' => $message, 'board' => MapWar::board(), 'me' => MapWar::me($user)]);
    }
}
