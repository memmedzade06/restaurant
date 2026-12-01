<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hamıya mesaj: admin bir mesajı seçilmiş istifadəçilərə göndərib (tarixçə).
 * Hara: sayt söhbəti (chat), Telegram (Telegram ilə təsdiqlənənlər), e-poçt (təsdiqlənmiş e-poçtu olanlar).
 */
class SupportBroadcast extends Model
{
    /** Kimə göndərmək olar: açar => [ad, izah] */
    public const AUDIENCES = [
        'all' => ['Bütün təsdiqlənmiş qonaqlar', 'Hesabını təsdiqləmiş bütün istifadəçilər'],
        'active30' => ['Son 30 gündə saytda olanlar', 'Son 30 gün ərzində sayta daxil olmuş təsdiqlənmiş qonaqlar'],
        'unverified' => ['Təsdiqlənməmiş qonaqlar', 'Qeydiyyatı təsdiqləməmiş istifadəçilər — yalnız e-poçtla (yazdıqları ünvana, təsdiqlənməsə də)'],
    ];

    /** Qrupda yalnız bu kanallar olar (yazılmayan qrupda — hamısı). Təsdiqlənməmişlərin nə Telegram-ı, nə sayt söhbəti var. */
    public const AUDIENCE_CHANNELS = [
        'unverified' => ['email'],
    ];

    /** Hara göndərmək olar: açar => [ad, izah, ikon] */
    public const CHANNELS = [
        'chat' => ['Sayt söhbəti', 'Profildəki "Mesajlar" və küncdəki söhbət', 'fa fa-comments'],
        'telegram' => ['Telegram', 'Telegram ilə təsdiqlənənlərə bot yazır', 'fab fa-telegram-plane'],
        'email' => ['E-poçt', 'Təsdiqlənmiş e-poçta məktub (təsdiqlənməmişlərə — qeydiyyatda yazdıqları ünvana)', 'fa fa-envelope'],
    ];

    protected $fillable = ['admin_id', 'body', 'link_url', 'link_label', 'attachment_path', 'attachment_name', 'attachment_mime',
        'attachment_size', 'audience', 'channels', 'recipients', 'telegram_total', 'telegram_sent', 'email_total', 'email_sent'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Yayımın sayt söhbətinə yazılmış mesajları (hər istifadəçiyə biri); read_at — istifadəçi söhbəti açıb oxuyub */
    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SupportMessage::class, 'broadcast_id');
    }

    public function audienceLabel(): string
    {
        return self::AUDIENCES[$this->audience][0] ?? $this->audience;
    }

    /** @return string[] */
    public function channelList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->channels)));
    }

    public function hasChannel(string $channel): bool
    {
        return in_array($channel, $this->channelList(), true);
    }

    /** @return string[] bu qrupa göndərmək olan kanallar */
    public static function channelsFor(string $audience): array
    {
        return self::AUDIENCE_CHANNELS[$audience] ?? array_keys(self::CHANNELS);
    }

    /**
     * Mesajı alacaq istifadəçilər: qonaqlar (ofisiant və admin yox).
     * all / active30 — təsdiqlənmişlər (active30 — son 30 gündə saytda olanlar); unverified — təsdiqlənməmişlər.
     */
    public static function recipientsQuery(string $audience): Builder
    {
        return User::query()
            ->when($audience === 'unverified',
                fn ($q) => $q->whereNull('phone_verified_at')->whereNull('email_verified_at'),
                fn ($q) => $q->verified())
            ->where('is_admin', false)
            ->where(fn ($q) => $q->whereNull('type')->orWhere('type', User::TYPE_GUEST))
            ->when($audience === 'active30', fn ($q) => $q->where('last_seen_at', '>=', now()->subDays(30)));
    }

    /**
     * Kanal üzrə alıcılar: Telegram — bota yazmış (chat id-si olan), e-poçt — təsdiqlənmiş e-poçtu olan.
     * Təsdiqlənməmişlər: qeydiyyatda yazdıqları e-poçta (təsdiqlənməsə də).
     */
    public static function channelQuery(string $audience, string $channel): Builder
    {
        $q = self::recipientsQuery($audience);
        if (! in_array($channel, self::channelsFor($audience), true)) {
            return $q->whereRaw('1 = 0');
        }

        return match (true) {
            $channel === 'telegram' => $q->whereNotNull('telegram_chat_id'),
            $channel === 'email' && $audience === 'unverified' => $q->whereNotNull('email')->where('email', '!=', ''),
            $channel === 'email' => $q->whereNotNull('email')->whereNotNull('email_verified_at'),
            default => $q,
        };
    }
}
