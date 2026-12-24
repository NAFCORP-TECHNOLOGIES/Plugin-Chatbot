<?php
/**
 * Team member role: "Chat agent". Agents answer chats, tickets and
 * appointments without access to the rest of the site or the chatbot's
 * settings. Administrators can do everything an agent can.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_AGENT_ROLE' ) ) {
    define( 'NAFCORP_AGENT_ROLE', 'nafcorp_chat_agent' );
}
if ( ! defined( 'NAFCORP_AGENT_CAP' ) ) {
    define( 'NAFCORP_AGENT_CAP', 'nafcorp_answer_chats' );
}

if ( ! function_exists( 'nafcorp_team_install_role' ) ) {
    /**
     * Add the Chat agent role and give administrators the same right.
     * Runs on activation and when the plugin is updated.
     */
    function nafcorp_team_install_role() {
        if ( ! get_role( NAFCORP_AGENT_ROLE ) ) {
            add_role(
                NAFCORP_AGENT_ROLE,
                'Chat agent',
                array(
                    'read'            => true,
                    NAFCORP_AGENT_CAP => true,
                )
            );
        }
        $admin = get_role( 'administrator' );
        if ( $admin && ! $admin->has_cap( NAFCORP_AGENT_CAP ) ) {
            $admin->add_cap( NAFCORP_AGENT_CAP );
        }
    }
}

if ( ! function_exists( 'nafcorp_team_role_name' ) ) {
    /**
     * Show the role name in the site language on the Users screens.
     *
     * @param array $roles Editable roles.
     * @return array
     */
    function nafcorp_team_role_name( $roles ) {
        if ( isset( $roles[ NAFCORP_AGENT_ROLE ] ) ) {
            $roles[ NAFCORP_AGENT_ROLE ]['name'] = __( 'Chat agent', 'plug-chatbot' );
        }
        return $roles;
    }
}
add_filter( 'editable_roles', 'nafcorp_team_role_name' );

if ( ! function_exists( 'nafcorp_team_admin_cap' ) ) {
    /**
     * Anyone who can manage the site can also answer chats (covers sites
     * where the administrator role was changed by another plugin).
     *
     * @param array $allcaps The user's capabilities.
     * @return array
     */
    function nafcorp_team_admin_cap( $allcaps ) {
        if ( ! empty( $allcaps['manage_options'] ) ) {
            $allcaps[ NAFCORP_AGENT_CAP ] = true;
        }
        return $allcaps;
    }
}
add_filter( 'user_has_cap', 'nafcorp_team_admin_cap' );

if ( ! function_exists( 'nafcorp_is_chat_manager' ) ) {
    /**
     * Whether the current user manages the chatbot (settings, deleting,
     * exports), not only answers chats.
     *
     * @return bool
     */
    function nafcorp_is_chat_manager() {
        return current_user_can( 'manage_options' );
    }
}

if ( ! function_exists( 'nafcorp_team_is_agent_only' ) ) {
    /**
     * A team member who answers chats but does not manage the chatbot.
     *
     * @param WP_User|null $user User, or the current user.
     * @return bool
     */
    function nafcorp_team_is_agent_only( $user = null ) {
        $user = $user instanceof WP_User ? $user : wp_get_current_user();
        return $user && $user->exists() && $user->has_cap( NAFCORP_AGENT_CAP ) && ! $user->has_cap( 'manage_options' );
    }
}

if ( ! function_exists( 'nafcorp_team_login_redirect' ) ) {
    /**
     * Chat agents land on Conversations after logging in.
     *
     * @param string           $redirect_to Where WordPress would go.
     * @param string           $requested   Asked-for address.
     * @param WP_User|WP_Error $user        User.
     * @return string
     */
    function nafcorp_team_login_redirect( $redirect_to, $requested, $user ) {
        $plain = '' === (string) $requested || untrailingslashit( (string) $requested ) === untrailingslashit( admin_url() );
        if ( $plain && $user instanceof WP_User && nafcorp_team_is_agent_only( $user ) ) {
            return admin_url( 'admin.php?page=nafcorp-ai-intake-conversations' );
        }
        return $redirect_to;
    }
}
add_filter( 'login_redirect', 'nafcorp_team_login_redirect', 10, 3 );

if ( ! function_exists( 'nafcorp_team_agent_count' ) ) {
    /**
     * Number of Chat agents on this site.
     *
     * @return int
     */
    function nafcorp_team_agent_count() {
        $query = new WP_User_Query(
            array(
                'role'        => NAFCORP_AGENT_ROLE,
                'number'      => 1,
                'fields'      => 'ID',
                'count_total' => true,
            )
        );
        return (int) $query->get_total();
    }
}
