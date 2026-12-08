<?php

namespace App\Console\Commands;

use App\Services\PointsDecay;
use Illuminate\Console\Command;

/** "Qum saatı": balanslardakı xalı keçən müddətə görə azaldır (sayt açılanda da işləyir) */
class DecayPoints extends Command
{
    protected $signature = 'points:decay';

    protected $description = 'Balanslardakı xalı zamanla azaldır (hər 24 saatda games.points_decay_per_day xal)';

    public function handle(): int
    {
        $this->info('Hər balansdan çıxıldı: ' . PointsDecay::run());

        return self::SUCCESS;
    }
}
