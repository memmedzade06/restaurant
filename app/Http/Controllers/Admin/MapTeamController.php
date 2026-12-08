<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MapTeam;
use App\Services\MapWar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin: Xəritə savaşının komandaları — adları oyunçular yazdığı üçün yoxlamaq, dəyişmək, silmək */
class MapTeamController extends Controller
{
    public function index(): View
    {
        return view('frontend.admin.map-teams', [
            'teams' => MapTeam::withCount('members')->with('creator:id,name')->orderByDesc('created_at')->get(),
        ]);
    }

    public function update(Request $request, MapTeam $team): RedirectResponse
    {
        $name = MapWar::cleanName((string) $request->input('name'));
        $request->merge(['name' => $name])->validate([
            'name' => ['required', 'string', 'min:' . MapWar::config('team_name_min', 3), 'max:' . MapWar::config('team_name_max', 20),
                'regex:/^[\p{L}\p{N}][\p{L}\p{N} \-]*$/u', Rule::unique('map_teams', 'name')->ignore($team->id)],
        ], ['name.unique' => 'Bu adda komanda artıq var.', 'name.regex' => 'Adda yalnız hərf, rəqəm, boşluq və "-" ola bilər.']);
        $team->update(['name' => $name]);
        Cache::forget('map:state:' . MapWar::week());

        return back()->with('success', "Komandanın adı «{$name}» oldu.");
    }

    public function destroy(MapTeam $team): RedirectResponse
    {
        $name = $team->name;
        $team->delete(); // üzvlər komandasız qalır, tutduğu bölgələr boşalır
        Cache::forget('map:state:' . MapWar::week());

        return back()->with('success', "«{$name}» komandası silindi.");
    }
}
