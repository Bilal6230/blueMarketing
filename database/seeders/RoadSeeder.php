<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Road;
use App\Models\User;

class RoadSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $actor = User::role('superadmin')->where('status_id', 1)->orderBy('id')->firstOrFail();
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '60ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,

        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '80ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,

        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '55ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,

        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '40ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '35ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '30ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);
        Road::withoutGlobalScopes()->firstOrCreate(['name' => '20ft Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);
    }
}
