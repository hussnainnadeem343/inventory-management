<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CounterOpening extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id',
        'user_id',
        'opened_date',
        'opened_at',
    ];

    protected function casts(): array
    {
        return [
            'opened_date' => 'date',
            'opened_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the user has already opened the counter today and
     * whether the once-per-day popup should be shown on this visit.
     */
    public static function resolveDailyStateForUser(User $user): array
    {
        $today = now()->toDateString();

        $opening = self::where('user_id', $user->id)
            ->whereDate('opened_date', $today)
            ->first();

        $isOpenedToday = $opening !== null;
        $sessionKey = "pos_open_counter_popup_seen_{$user->id}_{$today}";
        $alreadySeen = (bool) session($sessionKey, false);

        $shouldShowPopup = ! $isOpenedToday && ! $alreadySeen;

        if ($shouldShowPopup) {
            session([$sessionKey => true]);
        }

        return [
            'counterOpenedToday' => $isOpenedToday,
            'counterOpening' => $opening,
            'shouldShowOpenCounterPopup' => $shouldShowPopup,
        ];
    }
}
