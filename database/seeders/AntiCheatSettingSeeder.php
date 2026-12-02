<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class AntiCheatSettingSeeder extends Seeder
{
    /**
     * Seed setting global anti-cheat "Opsi C".
     *
     * Daftar key ini adalah daftar lengkap yang dibaca kode pada jalur anti-cheat.
     * Jangan menambah key baru di jalur anti-cheat tanpa memperbarui daftar ini.
     */
    public function run(): void
    {
        $settings = [
            ['key' => 'anti_cheat_auto_block', 'value' => '1', 'type' => 'boolean', 'group' => 'anti_cheat'],
            ['key' => 'max_inactivity_triggers', 'value' => '3', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'max_multiple_screens', 'value' => '2', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_tab_switch_threshold', 'value' => '3', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_window_blur_threshold', 'value' => '3', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_fullscreen_threshold', 'value' => '3', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_key_block_threshold', 'value' => '5', 'type' => 'integer', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_self_resume', 'value' => '0', 'type' => 'boolean', 'group' => 'anti_cheat'],
            ['key' => 'anti_cheat_guest_pause_autosubmit', 'value' => '1', 'type' => 'boolean', 'group' => 'anti_cheat'],
        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
