<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Writes the draft category intro texts (config/category_intros.php) into the empty Description of each category, the
 * same as `php artisan catalogue:seed-category-intros`, so `db:seed --class=CategoryIntroSeeder --force` does it
 * on a server. It never overwrites text staff have written, and it is safe to run again. To replace text on purpose,
 * run the command with `--force` instead. Not part of DatabaseSeeder: it is for deploys, not for a fresh local database.
 */
final class CategoryIntroSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->call('catalogue:seed-category-intros');
    }
}
