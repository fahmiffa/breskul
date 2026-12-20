<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Services\MenuService;
use Illuminate\Database\Seeder;

class AddMenuManagementMenuSeeder extends Seeder
{
    public function run(): void
    {
        Menu::updateOrCreate(
            ['route_name' => 'dashboard.master.menu.index'],
            [
                'title'        => 'Menu',
                'permission'   => 'menu.fitur',
                'group_label'  => 'Super Admin',
                'section'      => 'master',
                'sort_order'   => 360,
                'is_active'    => true,
                'icon'         => '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-list w-5 h-5 sm:w-6 sm:h-6"><path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M3 6h.01"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M8 6h13"/></svg>',
            ]
        );

        app(MenuService::class)->clearCache();

        $this->command?->info('Menu Manajemen Menu berhasil ditambahkan.');
    }
}
