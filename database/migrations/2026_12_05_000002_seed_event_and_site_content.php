<?php

use App\Support\ContentSync;
use Illuminate\Database\Migrations\Migration;

/*
| Content is seeded through migrations so it ships with each deploy.
| To change public copy: edit database/content/site.php, then add a new
| migration that calls ContentSync::run() (or run `php artisan genalpha:sync-content`).
*/
return new class extends Migration
{
    public function up(): void
    {
        ContentSync::run();
    }

    public function down(): void
    {
        //
    }
};
