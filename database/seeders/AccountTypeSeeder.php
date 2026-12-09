<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Finance\DefaultChartOfAccountsService;
use Illuminate\Database\Seeder;

class AccountTypeSeeder extends Seeder
{
    public function run(): void
    {
        $actor = User::role('superadmin')->orderBy('id')->first();
        if (!$actor) {
            throw new \RuntimeException('Seed the initial superadmin before default accounts.');
        }

        app(DefaultChartOfAccountsService::class)->installMasters((int) $actor->id);
    }
}
