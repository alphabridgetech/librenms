<?php

/*
 * Telequill settings labels (Settings page), merged into LibreNMS' lang/en/settings.php
 * by App\Providers\TelequillServiceProvider. Telequill's own file: pulling LibreNMS never touches it.
 */

return array (
  'groups' => 
  array (
    'chatbot' => 'AI Chatbot',
    'default_snmp' => 'Default SNMP',
    'gluster' => 'Gluster',
  ),
  'sections' => 
  array (
    'chatbot' => 
    array (
      'general' => 
      array (
        'name' => 'TeleQuill AI',
      ),
    ),
    'default_snmp' => 
    array (
      'default_snmp' => 
      array (
        'name' => 'Default SNMP Credentials',
      ),
    ),
    'gluster' => 
    array (
      'gluster' => 
      array (
        'name' => 'GlusterFS Dashboard',
      ),
    ),
  ),
  'settings' => 
  array (
    'gluster' => 
    array (
      'enabled' => array ('description' => 'Enable Gluster Dashboard', 'help' => 'Adds Gluster Dashboard to the Settings menu. Telequill logs in to the Gluster node below over SSH and reads the cluster with the gluster command: nodes, volumes, bricks, self-heal and geo-replication.'),
      'host' => array ('description' => 'Gluster node', 'help' => 'IP address or hostname of any one node of the Gluster cluster. Every node sees the whole cluster.'),
      'ssh_port' => array ('description' => 'SSH port', 'help' => 'SSH port of the Gluster node.'),
      'ssh_user' => array ('description' => 'SSH user', 'help' => 'The gluster command needs root: use root, or a user that may run gluster with sudo (turn on Use sudo).'),
      'ssh_pass' => array ('description' => 'SSH password', 'help' => 'Password of the SSH user.'),
      'sudo' => array ('description' => 'Use sudo', 'help' => 'Run gluster as "sudo -n gluster ...". The SSH user must be allowed to run gluster with sudo without a password.'),
      'cache_seconds' => array ('description' => 'Keep results for', 'help' => 'The dashboard reuses what it read for this long, so opening it often does not log in to the node every time. Refresh on the dashboard reads again at once.'),
    ),
    'development_mode' => 
    array (
      'description' => 'Template Development Mode',
      'help' => 'When enabled, users will be able to create, edit, and delete templates in the Template Push Configuration page.',
    ),
    'chatbot' => 
    array (
      'enabled' => 
      array (
        'description' => 'Use the AI',
        'help' => 'When on and an API key is set, the chatbot answers with the AI whenever the internet is available, and uses built-in offline answers otherwise. Turn off to keep the chatbot fully offline: no data is ever sent to the AI.',
      ),
      'provider' => 
      array (
        'description' => 'AI provider',
        'help' => 'Google Gemini, or any OpenAI-compatible service: OpenAI, Groq, Mistral, OpenRouter, or a local offline server such as Ollama, LM Studio or vLLM.',
      ),
      'api_key' => 
      array (
        'description' => 'AI API key',
        'help' => 'API key for the AI service. Not needed for a local server such as Ollama. Leave empty to use CHATBOT_API_KEY from the environment file, if set.',
      ),
      'endpoint' => 
      array (
        'description' => 'AI endpoint URL',
        'help' => 'Gemini: full model URL, e.g. https://generativelanguage.googleapis.com/v1beta/models/<model>:generateContent (or leave empty and set the model). OpenAI-compatible: the chat completions URL, e.g. https://api.openai.com/v1/chat/completions or http://<ollama-server>:11434/v1/chat/completions (empty = OpenAI). Leave empty to use CHATBOT_ENDPOINT from the environment file, if set.',
      ),
      'model' => 
      array (
        'description' => 'AI model',
        'help' => 'Model name, e.g. gpt-4o-mini for OpenAI or llama3.1 / qwen2.5 for Ollama. Required for OpenAI-compatible. For Gemini it is only used when the endpoint URL is empty.',
      ),
    ),
    'autodiscovery' => 
    array (
      'scan_interval' => 
      array (
        'description' => 'Network scan interval',
        'help' => 'Scan the Autodiscovery Networks for new SNMP devices every this many minutes and add them. 0 = off (scan only when you run "lnms scan").',
      ),
    ),
    'default_snmp' => 
    array (
      'enabled' => 
      array (
        'description' => 'Enable Default SNMP Config',
        'help' => 'When enabled, the Add Device page will use these defaults automatically when no SNMP credentials are provided.',
      ),
      'version' => 
      array (
        'description' => 'Default SNMP Version',
        'help' => 'Default SNMP version to use when adding devices.',
      ),
      'port' => 
      array (
        'description' => 'Default SNMP Port',
        'help' => 'Default SNMP port to use when adding devices.',
      ),
      'transport' => 
      array (
        'description' => 'Default SNMP Transport',
        'help' => 'Default SNMP transport protocol to use when adding devices.',
      ),
      'community' => 
      array (
        'description' => 'Default SNMP Community',
        'help' => 'Default community string for SNMP v1/v2c when adding devices.',
      ),
      'v3_authlevel' => 
      array (
        'description' => 'Default SNMPv3 Auth Level',
        'help' => 'Default authentication level for SNMPv3 when adding devices.',
      ),
      'v3_authname' => 
      array (
        'description' => 'Default SNMPv3 Auth User Name',
        'help' => 'Default SNMPv3 authentication username.',
      ),
      'v3_authpass' => 
      array (
        'description' => 'Default SNMPv3 Auth Password',
        'help' => 'Default SNMPv3 authentication password.',
      ),
      'v3_authalgo' => 
      array (
        'description' => 'Default SNMPv3 Auth Algorithm',
        'help' => 'Default SNMPv3 authentication algorithm.',
      ),
      'v3_cryptopass' => 
      array (
        'description' => 'Default SNMPv3 Crypto Password',
        'help' => 'Default SNMPv3 privacy (encryption) password.',
      ),
      'v3_cryptoalgo' => 
      array (
        'description' => 'Default SNMPv3 Crypto Algorithm',
        'help' => 'Default SNMPv3 privacy (encryption) algorithm.',
      ),
      'ssh_user' => 
      array (
        'description' => 'Default SSH Username',
        'help' => 'Default SSH username for devices added via quick add.',
      ),
      'ssh_pass' => 
      array (
        'description' => 'Default SSH Password',
        'help' => 'Default SSH password for devices added via quick add.',
      ),
    ),
  ),
);
