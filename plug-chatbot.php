<?php
/**
 * @package Plug ChatBot
 * @license GPL-2.0-or-later
 */
/*
Plugin Name: Plug ChatBot
Plugin URI: https://pluginchatbot.com/
Description: Multi-provider AI chatbot for WordPress with OpenAI and Grok responses, visitor capture, transcripts, voice, and provider-specific knowledge bases.
Version: 2.2.1
Requires at least: 6.2
Requires PHP: 7.4
Author: NAFCORP TECHNOLOGIES
Author URI: https://nafcorp.com.au/
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: plug-chatbot
*/

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) exit;

// Optional: separate debug switch for this plugin (default off)
if ( ! defined( 'NAFCORP_DEBUG' ) ) {
    define( 'NAFCORP_DEBUG', false );
}

if ( ! defined( 'NAFCORP_AI_INTAKE_VERSION' ) ) {
    define( 'NAFCORP_AI_INTAKE_VERSION', '2.2.1' );
}

if ( ! defined( 'NAFCORP_AI_INTAKE_URL' ) ) {
    define( 'NAFCORP_AI_INTAKE_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'NAFCORP_CHATBOT_FILE' ) ) {
    define( 'NAFCORP_CHATBOT_FILE', __FILE__ );
}

// Conversations, messages, leads and daily counters stored in WordPress.
require_once plugin_dir_path( __FILE__ ) . 'includes/team-role.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/data.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/chatbot-rules.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/lead-details.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/visitor-memory.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/conversation-memory.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/chat-list.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/person-offer.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/ai-summary.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/agent-actions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/conversation-panel.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/store.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/store-orders.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/stock-alerts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/knowledge-write.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/platform.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/inbox.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tickets.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/csat.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/follow-ups.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/visitor-language.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/streaming.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/knowledge-sources.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/knowledge-web.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/improve-answers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/knowledge-more.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/countries.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/analytics.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/appointments.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/appointments-chat.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/hubspot.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/hubspot-notes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/hubspot-tickets.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/gohighlevel.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/meta-channels.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/whatsapp-handoff.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/channel-report.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/trash.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/csat-channels.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/appointment-emails.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/notifications.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/routing.php';

if ( is_admin() ) {
    require_once plugin_dir_path( __FILE__ ) . 'includes/admin/app-pages.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/playground.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/admin/kb-sources-admin.php';
}

// Core code, split into files (loaded in the original order).
require_once plugin_dir_path( __FILE__ ) . 'includes/ai-providers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/session-security.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/frontend-widget.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/webflow-embed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/chat-handler.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/knowledge-helpers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/install-privacy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/settings-handlers.php';
