<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** İstifadəçinin fəaliyyət lentinin bir sətri (App\Services\Activity yazır) */
class UserActivity extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = [
        'auth' => ['Giriş', 'fa-sign-in-alt'],
        'page' => ['Səhifə', 'fa-eye'],
        'game' => ['Oyun', 'fa-gamepad'],
        'market' => ['Market', 'fa-gift'],
        'prize' => ['Kupon', 'fa-ticket-alt'],
        'message' => ['Mesaj', 'fa-comment'],
        'account' => ['Profil', 'fa-user'],
    ];

    protected $fillable = ['user_id', 'kind', 'label', 'url', 'ip', 'device', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function icon(): string
    {
        return self::KINDS[$this->kind][1] ?? 'fa-circle';
    }
}
