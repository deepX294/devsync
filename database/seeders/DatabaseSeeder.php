<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Only adds demo data. Users are created with "php artisan user:create", so
     * no account with a well-known password can end up in the database.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
