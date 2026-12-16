<?php

/*
 * Telequill theme loader.
 *
 * Loads html/css/telequill-theme.css on every page, so a plain `git pull` brings the
 * design with it (no database setting needed on a new install).
 *
 * Change the ?v= value after every edit to telequill-theme.css so browsers refetch it.
 * Note: if the database setting webui.custom_css is set, it overrides this file.
 */
$config['webui']['custom_css'] = ['css/telequill-theme.css?v=20261216'];
