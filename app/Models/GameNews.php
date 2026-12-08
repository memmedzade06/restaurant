<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Oyunlar səhifəsindəki xəbər lentinin bir xəbəri (admin yazır) */
class GameNews extends Model
{
    protected $table = 'game_news';

    protected $fillable = ['text', 'link', 'is_active', 'sort', 'ends_at'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort' => 'integer',
        'ends_at' => 'datetime',
    ];

    /** Lentdə görünən xəbərlər: aktiv, vaxtı bitməmiş; sıraya, sonra yenidən köhnəyə */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort')->orderByDesc('id');
    }

    public function isVisible(): bool
    {
        return $this->is_active && (! $this->ends_at || $this->ends_at->isFuture());
    }

    /** Link başqa sayta aparırmı (yeni pəncərədə açılır) */
    public function isExternal(): bool
    {
        return $this->link && preg_match('~^https?://~i', $this->link)
            && parse_url($this->link, PHP_URL_HOST) !== parse_url(config('app.url'), PHP_URL_HOST);
    }
}
