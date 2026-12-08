<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Xəritə savaşında komanda: adını oyunçu özü yaradır, rəng avtomatik verilir */
class MapTeam extends Model
{
    protected $fillable = ['name', 'color', 'creator_id'];

    /** Komanda rəngləri: bir-birindən seçilən, xəritədə ağ yazı oxunan çalarlar */
    public const COLORS = ['#2E86DE', '#E74C3C', '#27AE60', '#8E44AD', '#E67E22', '#16A085', '#D81B60', '#5D4037',
        '#3949AB', '#C0392B', '#689F38', '#00838F', '#6D4C41', '#AD1457', '#F39C12', '#455A64'];

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'map_team_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /** Yeni komanda üçün ən az istifadə olunan rəng */
    public static function freeColor(): string
    {
        $used = static::query()->pluck('color')->countBy();

        return collect(self::COLORS)->sortBy(fn ($c, $i) => [($used[$c] ?? 0), $i])->first();
    }
}
