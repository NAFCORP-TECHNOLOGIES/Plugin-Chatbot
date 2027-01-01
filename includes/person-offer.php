<?php
/**
 * Offer a person automatically: after a reply, the widget shows
 * "Talk to a person" (or "Leave a message" when the team is offline) when
 * the AI could not answer, the visitor asked for a person, sounded upset or
 * mentioned a topic the business chose. Keyword checks only: no extra AI
 * call. At most one offer every 3 visitor messages.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_person_offer_triggers' ) ) {
    /**
     * @return array<string, string> trigger => label.
     */
    function nafcorp_person_offer_triggers() {
        return array(
            'no_answer' => __( 'The chatbot can’t answer a question', 'plug-chatbot' ),
            'asked'     => __( 'The visitor asks for a real person', 'plug-chatbot' ),
            'upset'     => __( 'The visitor seems upset', 'plug-chatbot' ),
            'topics'    => __( 'The visitor asks about these topics', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_person_offer_settings' ) ) {
    /**
     * @param array $settings Chatbot settings.
     * @return array{triggers: string[], topics: string[]}
     */
    function nafcorp_person_offer_settings( $settings ) {
        $triggers = array_values( array_intersect( array_keys( nafcorp_person_offer_triggers() ), (array) nafcorp_setting( $settings, 'person_offer_triggers' ) ) );
        return array(
            'triggers' => $triggers,
            'topics'   => nafcorp_person_offer_clean_topics( nafcorp_setting( $settings, 'person_offer_topics' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_person_offer_clean_topics' ) ) {
    /**
     * Topics typed by the business: comma or one per line, up to 20 of 40
     * characters each.
     *
     * @param mixed $raw Text or list.
     * @return string[]
     */
    function nafcorp_person_offer_clean_topics( $raw ) {
        $parts = is_array( $raw ) ? $raw : preg_split( '/[,\r\n]+/', (string) $raw );
        $out   = array();
        foreach ( (array) $parts as $part ) {
            $part = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $part ) ) );
            if ( '' !== $part && mb_strlen( $part ) <= 40 && ! in_array( mb_strtolower( $part ), array_map( 'mb_strtolower', $out ), true ) ) {
                $out[] = $part;
            }
        }
        return array_slice( $out, 0, 20 );
    }
}

if ( ! function_exists( 'nafcorp_person_offer_topic' ) ) {
    /**
     * The first chosen topic in the message, matched as whole words
     * ("refund" matches "can I get a refund?" but not "refunded").
     *
     * @param string   $message Visitor message.
     * @param string[] $topics  Topics.
     * @return string Topic or ''.
     */
    function nafcorp_person_offer_topic( $message, array $topics ) {
        $text = mb_strtolower( (string) $message );
        foreach ( $topics as $topic ) {
            $words = preg_split( '/\s+/u', preg_quote( mb_strtolower( (string) $topic ), '/' ) );
            if ( $words && preg_match( '/(?<![\p{L}\p{N}])' . implode( '\s+', $words ) . '(?![\p{L}\p{N}])/u', $text ) ) {
                return (string) $topic;
            }
        }
        return '';
    }
}

if ( ! function_exists( 'nafcorp_person_offer_reason' ) ) {
    /**
     * Why a person should be offered for this message and reply, or ''.
     * Order as in the PluginChatBot app: asked, upset, topic, no answer.
     *
     * @param string      $message  Visitor message.
     * @param string|null $reply    Chatbot reply (null before the reply).
     * @param array       $settings Chatbot settings.
     * @return string asked | negative_sentiment | topic | low_confidence | ''.
     */
    function nafcorp_person_offer_reason( $message, $reply, $settings ) {
        $offer = nafcorp_person_offer_settings( $settings );
        $on    = array_flip( $offer['triggers'] );
        if ( isset( $on['asked'] ) && function_exists( 'nafcorp_wants_person' ) && nafcorp_wants_person( $message ) ) {
            return 'asked';
        }
        if ( isset( $on['upset'] ) && function_exists( 'nafcorp_text_is_upset' ) && nafcorp_text_is_upset( $message ) ) {
            return 'negative_sentiment';
        }
        if ( isset( $on['topics'] ) && '' !== nafcorp_person_offer_topic( $message, $offer['topics'] ) ) {
            return 'topic';
        }
        if ( null !== $reply && isset( $on['no_answer'] ) && nafcorp_reply_is_unanswered( $reply ) ) {
            return 'low_confidence';
        }
        return '';
    }
}

if ( ! function_exists( 'nafcorp_person_offer_team_online' ) ) {
    /**
     * "Talk to a person" can be used now.
     */
    function nafcorp_person_offer_team_online( $settings ) {
        return nafcorp_skill_person_ready( $settings ) && ( ! function_exists( 'nafcorp_within_live_chat_hours' ) || nafcorp_within_live_chat_hours( $settings ) );
    }
}

if ( ! function_exists( 'nafcorp_person_offer_decide' ) ) {
    /**
     * After a reply: what the widget offers. Counts this visitor message, so
     * call it once per reply.
     *
     * @param string $message  Visitor message.
     * @param string $reply    Chatbot reply.
     * @param array  $settings Chatbot settings.
     * @return array{person: bool, ticket: bool, reason: string}
     */
    function nafcorp_person_offer_decide( $message, $reply, $settings ) {
        $out = array(
            'person' => false,
            'ticket' => false,
            'reason' => '',
        );
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return $out;
        }
        $turn = (int) nafcorp_state_get( 'person_offer_turn', 0 ) + 1;
        nafcorp_state_set( 'person_offer_turn', $turn );

        $reason = nafcorp_person_offer_reason( $message, $reply, $settings );
        if ( '' === $reason ) {
            return $out;
        }
        $last = (int) nafcorp_state_get( 'person_offer_last', 0 );
        if ( $last > 0 && $turn - $last < 3 ) {
            return $out;
        }

        if ( nafcorp_person_offer_team_online( $settings ) ) {
            $out['person'] = true;
        } elseif ( function_exists( 'nafcorp_tickets_enabled' ) && nafcorp_tickets_enabled( $settings ) && nafcorp_skill_person_ready( $settings ) ) {
            // Team offline: "Leave a message" instead.
            $out['ticket'] = true;
        } else {
            return $out;
        }
        $out['reason'] = $reason;
        nafcorp_state_set( 'person_offer_last', $turn );
        nafcorp_state_set( 'person_offer_reason', $reason );
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_person_offer_prompt_line' ) ) {
    /**
     * One instruction for this message when a person will be offered before
     * the reply is known (asked, upset, topic) and the team is online.
     *
     * @param string $message  Visitor message.
     * @param array  $settings Chatbot settings.
     * @return string
     */
    function nafcorp_person_offer_prompt_line( $message, $settings ) {
        if ( ! nafcorp_person_offer_team_online( $settings ) ) {
            return '';
        }
        $reason = nafcorp_person_offer_reason( $message, null, $settings );
        if ( 'asked' === $reason ) {
            return 'The visitor wants a person. Tell them they can tap "Talk to a person" under the chat and someone from the team will reply here. Keep it short.';
        }
        if ( 'negative_sentiment' === $reason ) {
            return 'The visitor seems upset. Say sorry briefly and sincerely, help if you can, and tell them they can tap "Talk to a person" under the chat. Keep it short.';
        }
        if ( 'topic' === $reason ) {
            return 'Help if you can, and tell them a person from the team can also help with this: they can tap "Talk to a person" under the chat. Keep it short.';
        }
        return '';
    }
}
