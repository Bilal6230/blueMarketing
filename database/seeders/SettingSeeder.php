<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_name'], [
            'value'     => \App\Support\ProductBranding::NAME,
            'name'      => 'Application Short Name',
            'type'      => 'text',
            'category'  => 'information'
        ]);
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_short_name'], [
            'value'     => \App\Support\ProductBranding::NAME,
            'name'      => 'Application Name',
            'type'      => 'text',
            'category'  => 'information'
        ]);
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_logo'], [
            'value'     => 'storage/logo.png',
            'name'      => 'Application Logo',
            'type'      => 'file',
            'ext'       => 'png',
            'category'  => 'information'
        ]);
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_favicon'], [
            'value'     => 'storage/favicon.png',
            'name'      => 'Application Favicon',
            'type'      => 'file',
            'ext'       => 'png'
        ]);
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_loading_gif'], [
            'value' => 'storage/loading.gif',
            'name' => 'Application Loading Image',
            'type' => 'file',
            'ext' => 'gif',
            'category' => 'information',
        ]);
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'print_status'], [
            'value' => '0',
            'name' => 'Print Status',
            'type' => 'toggle',
            'category' => 'information',
        ]);
        foreach (['CR', 'CP', 'BO', 'BR', 'JV', 'PPR', 'SV'] as $series) {
            Setting::withoutGlobalScopes()->firstOrCreate(['key' => $series . '_Receipt_Header'], [
                'value' => $series === 'SV' ? '0' : '1',
                'name' => $series . ' Receipt Header',
                'type' => 'toggle',
                'category' => 'information',
            ]);
        }
        Setting::withoutGlobalScopes()->firstOrCreate(['key' => 'app_map_loaction'], [
            'value'     => 'https://www.google.com/maps/place/Kajen,+Kec.+Kajen,+Kabupaten+Pekalongan,+Jawa+Tengah/@-7.0319606,109.5291791,13z/data=!3m1!4b1!4m5!3m4!1s0x2e6fe01fab873f61:0xc109484cee38731e!8m2!3d-7.0269252!4d109.5811772',
            'name'      => 'Application Map Location',
            'type'      => 'textarea',
            'category'  => 'contact'
        ]);
    }
}
