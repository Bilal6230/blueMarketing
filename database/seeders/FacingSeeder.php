<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Facing;
use App\Models\User;

class FacingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $actor = User::role('superadmin')->where('status_id', 1)->orderBy('id')->firstOrFail();
        Facing::withoutGlobalScopes()->firstOrCreate(['name' => 'Nothing'], [
            'is_active'     => '1',
            'create_by' => $actor->id,

        ]);
        Facing::withoutGlobalScopes()->firstOrCreate(['name' => 'Park Facing'], [
            'is_active'     => '1',
            'create_by' => $actor->id,

        ]);
        Facing::withoutGlobalScopes()->firstOrCreate(['name' => 'Mosque Facing'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);
        Facing::withoutGlobalScopes()->firstOrCreate(['name' => 'Doubal Road'], [
            'is_active'     => '1',
            'create_by' => $actor->id,
        ]);


    }
}
