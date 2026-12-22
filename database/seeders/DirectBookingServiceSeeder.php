<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class DirectBookingServiceSeeder extends Seeder
{
    /**
     * Seed the single default service used in direct booking mode.
     */
    public function run(): void
    {
        Service::directBookingService();
    }
}
