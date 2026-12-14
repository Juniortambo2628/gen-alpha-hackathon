<?php

namespace App\Support;

use App\Models\Event;
use App\Models\SiteContent;

/**
 * Copies the event defaults (config/event.php) and public copy (database/content/site.php) into the database.
 * Organisers' overrides (events.overrides) are kept and applied on top.
 */
class ContentSync
{
    public static function run(): void
    {
        $settings = config('event');
        $event = Event::query()->firstOrNew(['slug' => $settings['slug']]);
        // Values changed on the Event settings page win over the repo defaults.
        $event->fill(['name' => $settings['name'], 'settings' => Event::mergeSettings($settings, $event->overrides)])->save();
        Event::forgetCurrent();

        $content = require database_path('content/site.php');
        foreach ($content as $key => $value) {
            SiteContent::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        // The Kiswahili draft, stored beside the English as "sw:<key>". Shown only when switched on.
        $sw = require database_path('content/site.sw.php');
        foreach ($sw as $key => $value) {
            SiteContent::query()->updateOrCreate(['key' => "sw:$key"], ['value' => $value]);
        }
        // The French draft, stored as "fr:<key>" the same way (DECISIONS 102).
        $fr = require database_path('content/site.fr.php');
        foreach ($fr as $key => $value) {
            SiteContent::query()->updateOrCreate(['key' => "fr:$key"], ['value' => $value]);
        }
    }
}
