<?php

/*
 * Telequill design loader - makes a plain `git pull` enough, with no commands afterwards.
 *
 * This file is read by LibreNMS on every request/CLI run, and it does not depend on the
 * Laravel config cache, the service-provider cache or the webui.custom_css database setting,
 * which are the things that left the design missing on other installs after a pull.
 *
 * It (1) adds the theme CSS to every page, with ?v= = the file's modified time so browsers
 * refetch it after each change, and (2) makes the Telequill page templates in
 * resources/views/telequill/ take priority over the stock ones.
 */
$config['webui']['custom_css'] = ['css/telequill-theme.css'];

if (function_exists('app')) {
    try {
        app()->booted(function () {
            $viewDir = base_path('resources/views/telequill');
            $finder = \Illuminate\Support\Facades\View::getFinder();
            if (is_dir($viewDir) && ! in_array($viewDir, $finder->getPaths(), true)) {
                $finder->prependLocation($viewDir);
            }

            \Illuminate\Support\Facades\View::composer('layouts.librenmsv1', function () {
                $file = base_path('html/css/telequill-theme.css');
                if (! is_file($file)) {
                    return;
                }
                $others = array_values(array_filter(
                    (array) \App\Facades\LibrenmsConfig::get('webui.custom_css', []),
                    fn ($css) => ! str_contains((string) $css, 'telequill-theme.css')
                ));
                $others[] = 'css/telequill-theme.css?v=' . filemtime($file);
                \App\Facades\LibrenmsConfig::set('webui.custom_css', $others);
            });
        });
    } catch (\Throwable $e) {
        // never let the design loader break a page
    }
}
