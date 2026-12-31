<?php

/*
 * Telequill settings that come from the environment (.env or the container env file).
 * Settings an admin changes in the web UI (SSH/SNMP defaults, TFTP server, chatbot)
 * live in the LibreNMS settings instead: see resources/definitions/telequill_config_definitions.json
 * and App\Services\TelequillDefaults.
 *
 * This file is Telequill's own, so pulling LibreNMS never touches it.
 */

/*
 * Register Telequill's service provider (App\Providers\TelequillServiceProvider, which plugs in
 * everything else) from here, so LibreNMS' bootstrap/providers.php stays untouched.
 * Laravel reads the config files before it registers providers, and `php artisan config:cache`
 * keeps the resulting provider list, so this works with and without a config cache.
 */
if (Illuminate\Container\Container::getInstance()->bound('config')) {
    $telequillAppConfig = Illuminate\Container\Container::getInstance()->make('config');
    $telequillProviders = $telequillAppConfig->get('app.providers') ?? Illuminate\Support\ServiceProvider::defaultProviders()->toArray();
    if (! in_array(App\Providers\TelequillServiceProvider::class, $telequillProviders, true)) {
        $telequillProviders[] = App\Providers\TelequillServiceProvider::class;
        $telequillAppConfig->set('app.providers', $telequillProviders);
    }
    unset($telequillAppConfig, $telequillProviders);
}

return [
    /*
     * Where the app reaches its own web server from the server side (chatbot API calls).
     * Inside the docker container that is the container's own port 8000.
     */
    'internal_url' => env('TELEQUILL_INTERNAL_URL', 'http://127.0.0.1:8000'),

    /*
     * Folder with the Ansible inventory, host files and playbooks used to configure switches.
     */
    'ansible_dir' => env('TELEQUILL_ANSIBLE_DIR', base_path('librenms-ansible-inventory-plugin')),

    /*
     * "Poll all now" on the Devices page: how many devices are polled at the same time.
     */
    'poll_all_concurrency' => env('TELEQUILL_POLL_ALL_CONCURRENCY', 8),

    // seconds the change guard waits for a switch's 'write' (save) to finish
    'change_guard_save_timeout' => env('TELEQUILL_CHANGE_GUARD_SAVE_TIMEOUT', 120),

    /*
     * Python warning filters (PYTHONWARNINGS) for the ansible-playbook and python3 runs Telequill starts.
     * paramiko and Ansible print cryptography deprecation warnings on every run with this Python; pages and backup
     * logs showed them as if they were the error. Empty: Python's default.
     */
    'python_warnings' => env('TELEQUILL_PYTHON_WARNINGS', 'ignore:TripleDES has been moved,ignore:Blowfish has been moved,ignore:DSA is deprecated'),

    /*
     * Gemini fallback for the chatbot when no key is saved in Settings > AI Chatbot.
     */
    'chatbot' => [
        'key' => env('CHATBOT_API_KEY'),
        'endpoint' => env('CHATBOT_ENDPOINT'),
        'model' => env('CHATBOT_MODEL'),
    ],

    /*
     * Jenkins test runner page (/jenkins). Use an API token, not the password.
     * From inside the docker container the host's Jenkins is the docker gateway, http://172.17.0.1:8080
     */
    'jenkins' => [
        'url' => env('JENKINS_URL', 'http://172.17.0.1:8080'),
        'user' => env('JENKINS_USER'),
        'token' => env('JENKINS_TOKEN'),
    ],
];
