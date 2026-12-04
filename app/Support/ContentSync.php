<?php

namespace App\Support;

use App\Models\Event;
use App\Models\SiteContent;

/** Copies the event defaults (config/event.php) and public copy (database/content/site.php) into the database. */
class ContentSync
{
    public static function run(): void
    {
        $settings = config('event');
        Event::query()->updateOrCreate(
            ['slug' => $settings['slug']],
            ['name' => $settings['name'], 'settings' => $settings],
        );
        Event::forgetCurrent();

        $content = require database_path('content/site.php');
        foreach ($content as $key => $value) {
            SiteContent::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
