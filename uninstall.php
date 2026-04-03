<?php
// If uninstall not called from WordPress, exit.
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }

// Cleanup plugin settings
delete_option('nafcorp_ai_intake_settings');
delete_option('nafcorp_openai_api_key');