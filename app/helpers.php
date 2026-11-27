<?php

use App\Services\SettingService;

if (! function_exists('setting')) {
    /**
     * Nilai pengaturan aplikasi, mis. setting('app_name').
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingService::class)->get($key, $default);
    }
}
