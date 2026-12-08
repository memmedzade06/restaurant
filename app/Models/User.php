<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** İstifadəçi tipləri: qeydiyyatdan keçən hər kəs qonaqdır, admin onlardan ofisiant və ya admin seçir */
    public const TYPE_GUEST = 'guest';
    public const TYPE_WAITER = 'waiter';
    public const TYPE_ADMIN = 'admin';

    public const TYPES = [
        self::TYPE_GUEST => 'Qonaq',
        self::TYPE_WAITER => 'Ofisiant',
        self::TYPE_ADMIN => 'Admin',
    ];

    protected $attributes = [
        'type' => self::TYPE_GUEST,
    ];

    /**
     * "type" və köhnə "is_admin" sütunu sinxron qalır: tip dəyişəndə is_admin yenilənir,
     * is_admin dəyişəndə (məs. php artisan admin:make) tip də uyğunlaşır.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('type')) {
                $user->is_admin = $user->type === self::TYPE_ADMIN;
            } elseif ($user->isDirty('is_admin')) {
                if ($user->is_admin) {
                    $user->type = self::TYPE_ADMIN;
                } elseif ($user->type === self::TYPE_ADMIN) {
                    $user->type = self::TYPE_GUEST;
                }
            }
        });
    }

    /** Oyunlardan (Stəkan bonusu, Bilik Yarışı) xal yalnız qonaqlara yazılır */
    public function earnsGamePoints(): bool
    {
        return ($this->type ?? self::TYPE_GUEST) === self::TYPE_GUEST;
    }

    /** Dəvət linkini paylaşmağa görə xal: qonaqlar və ofisiantlar (admin yox) */
    public function earnsReferralPoints(): bool
    {
        return in_array($this->type ?? self::TYPE_GUEST, [self::TYPE_GUEST, self::TYPE_WAITER], true);
    }

    /** Tipin adı: "Qonaq", "Ofisiant", "Admin" */
    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? self::TYPES[self::TYPE_GUEST];
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'telegram_token',
        'google_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'phone_verified_at' => 'datetime',
        'telegram_token_expires_at' => 'datetime',
        'map_team_joined_at' => 'datetime',
        'map_left_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'is_admin' => 'boolean',
        'referral_rewarded_at' => 'datetime',
        'points' => 'float', // bazada decimal(10,2): 0.5 və 0.25 xallar
        'birth_date' => 'date',
        'birth_date_set_at' => 'datetime',
    ];

    /** Bu istifadəçini dəvət edən */
    public function referrer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    /** Bu istifadəçinin linki/QR kodu ilə qeydiyyatdan keçənlər */
    public function referrals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    /** Dəvət kodu (link və QR kodda); ilk dəfə lazım olanda yaradılır */
    public function referralCode(): string
    {
        if (! $this->referral_code) {
            do {
                // oxunuşu çaşdıran simvollar (0/O, 1/I) yoxdur
                $code = substr(str_shuffle(str_repeat('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 4)), 0, 8);
            } while (self::where('referral_code', $code)->exists());
            $this->forceFill(['referral_code' => $code])->save();
        }

        return $this->referral_code;
    }

    /** Oyunlardan qazandığı hədiyyə kodları */
    public function prizes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WheelSpin::class)->whereNotNull('code');
    }

    /** Xəritə savaşında komandası */
    public function mapTeam(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MapTeam::class, 'map_team_id');
    }

    public function gameResults(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GameResult::class);
    }

    /** Hesab təsdiqlənibmi: telefon Telegram ilə və ya e-poçt kod ilə */
    /** İşçi: admin və ya ofisiant (məs. rezervasiyalara baxa bilər) */
    public function isStaff(): bool
    {
        return $this->is_admin || in_array($this->type, [self::TYPE_ADMIN, self::TYPE_WAITER], true);
    }

    public function isVerified(): bool
    {
        return $this->phone_verified_at !== null || $this->email_verified_at !== null;
    }

    /** Təsdiqlənməmiş hesab üçün təsdiq səhifəsi: nömrə ilə qeydiyyat — Telegram, e-poçt ilə — kod */
    public function verificationRoute(): string
    {
        return $this->phone || ! $this->email ? 'verify.telegram' : 'verify.email';
    }

    /** Təsdiqlənmiş istifadəçilər (Telegram və ya e-poçt ilə) */
    public function scopeVerified($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('phone_verified_at')->orWhereNotNull('email_verified_at'));
    }

    /**
     * Açıq səhifə hər 25 saniyədən bir siqnal göndərir. Bu müddətdə siqnal gəlməyibsə,
     * istifadəçi artıq saytda sayılmır (gizli vərəqlərdə brauzer taymerləri yavaşlatdığı üçün ehtiyatla).
     */
    public const ONLINE_SECONDS = 75;

    /** Hazırda saytda olan təsdiqlənmiş istifadəçilər (səhifəsi açıq olanlar) */
    public function scopeOnline($query)
    {
        // xidməti admin hesabı (nömrəsiz, e-poçtu təsdiqlənməmiş) siyahıda görünmür
        return $query->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNotNull('phone_verified_at')->whereNotNull('phone'))
                ->orWhereNotNull('email_verified_at'))
            ->where('last_seen_at', '>=', now()->subSeconds(self::ONLINE_SECONDS));
    }

    /** İctimai göstəriş üçün qısa ad: soyad + adın baş hərfi, "Əli Məmmədzadə" → "Məmmədzadə Ə" */
    public function getShortNameAttribute(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name ?: 'Oyunçu'));

        return isset($parts[1]) ? $parts[1] . ' ' . mb_substr($parts[0], 0, 1) : $parts[0];
    }
}
