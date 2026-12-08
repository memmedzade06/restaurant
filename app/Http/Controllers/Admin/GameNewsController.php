<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GameNews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Admin: Oyunlar səhifəsindəki xəbər lenti — xəbər əlavə etmək, düzəltmək, gizlətmək, silmək */
class GameNewsController extends Controller
{
    public function index(): View
    {
        return view('frontend.admin.news', [
            'news' => GameNews::orderBy('sort')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        GameNews::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('admin.news')->with('success', 'Xəbər əlavə olundu — Oyunlar səhifəsindəki lentdə görünür.');
    }

    public function update(Request $request, GameNews $news): RedirectResponse
    {
        $news->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('admin.news')->with('success', 'Xəbər yadda saxlandı.');
    }

    public function destroy(GameNews $news): RedirectResponse
    {
        $news->delete();

        return redirect()->route('admin.news')->with('success', 'Xəbər silindi.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:200'],
            // sayt daxili ünvan (/oyunlar/...) və ya tam link (https://...)
            'link' => ['nullable', 'string', 'max:255', 'regex:~^(/(?!/)|https?://)~i'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'ends_at' => ['nullable', 'date'],
        ], [
            'text.required' => 'Xəbərin mətnini yazın.',
            'text.max' => 'Xəbər ən çox 200 simvol ola bilər.',
            'link.regex' => 'Link "/" ilə (sayt daxili) və ya "https://" ilə başlamalıdır.',
        ]);

        return [
            'text' => trim($data['text']),
            'link' => ($data['link'] ?? '') ?: null,
            'sort' => (int) ($data['sort'] ?? 0),
            // forma Bakı vaxtı ilə göndərir
            'ends_at' => ! empty($data['ends_at']) ? Carbon::parse($data['ends_at'], 'Asia/Baku')->utc() : null,
        ];
    }
}
