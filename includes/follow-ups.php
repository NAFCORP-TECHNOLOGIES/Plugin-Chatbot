<?php
/**
 * Suggested next questions under a chatbot reply (same rule as the
 * PluginChatBot app). The model may end its reply with one line:
 *   >> question one | question two | question three
 * That line is taken out of the answer and the questions are sent to the
 * widget, which shows them as buttons under the reply.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_MAX_SUGGESTIONS' ) ) {
    define( 'NAFCORP_MAX_SUGGESTIONS', 3 );
}

if ( ! function_exists( 'nafcorp_suggestions_instruction' ) ) {
    function nafcorp_suggestions_instruction() {
        return "SUGGESTED QUESTIONS:\n"
            . "- After your answer you may add one last line that starts with \">> \" and lists up to 3 short questions the visitor is likely to ask next, separated by \" | \", in the visitor's language. Example: \">> What are your prices? | Do you deliver? | How do I book?\"\n"
            . "- Only suggest questions you could answer from what you know about this business. Leave the line out when you are asking the visitor something, when the conversation is ending, or when you replied that you do not have the information.\n";
    }
}

if ( ! function_exists( 'nafcorp_clean_suggestion' ) ) {
    function nafcorp_clean_suggestion( $value ) {
        $text = trim( preg_replace( '/^[-•*\d.)\s]+/u', '', preg_replace( '/\s+/u', ' ', (string) $value ) ) );
        $len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
        if ( $len < 3 || $len > 80 ) {
            return '';
        }
        return sanitize_text_field( $text );
    }
}

if ( ! function_exists( 'nafcorp_parse_suggestions' ) ) {
    function nafcorp_parse_suggestions( $line ) {
        $out = array();
        foreach ( explode( '|', (string) $line ) as $part ) {
            $q = nafcorp_clean_suggestion( $part );
            if ( '' !== $q && ! in_array( $q, $out, true ) ) {
                $out[] = $q;
            }
            if ( count( $out ) >= NAFCORP_MAX_SUGGESTIONS ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_split_suggestions' ) ) {
    /**
     * The reply without the ">>" line, and its questions.
     *
     * @param string $text Model reply.
     * @return array{answer: string, suggestions: string[]}
     */
    function nafcorp_split_suggestions( $text ) {
        $value = (string) $text;
        $lines = explode( "\n", $value );
        foreach ( $lines as $i => $line ) {
            if ( preg_match( '/^\s*>>/', $line ) ) {
                // Anything after the marker line goes with it.
                return array(
                    'answer'      => rtrim( implode( "\n", array_slice( $lines, 0, $i ) ) ),
                    'suggestions' => nafcorp_parse_suggestions( preg_replace( '/^\s*>>/', '', $line ) ),
                );
            }
        }
        // The marker at the end of the last sentence ("... >> Q? | Q?"),
        // only when what follows reads like questions ("Settings >> Billing" stays).
        $last = count( $lines ) - 1;
        while ( $last > 0 && '' === trim( $lines[ $last ] ) ) {
            $last--;
        }
        if ( preg_match( '/(^|\s)>>(?=\s)/', $lines[ $last ], $m, PREG_OFFSET_CAPTURE ) ) {
            $at   = $m[0][1] + strlen( $m[1][0] );
            $rest = substr( $lines[ $last ], $at + 2 );
            if ( preg_match( '/[?|]/', $rest ) ) {
                $head = array_slice( $lines, 0, $last );
                $head[] = substr( $lines[ $last ], 0, $at );
                return array(
                    'answer'      => rtrim( implode( "\n", $head ) ),
                    'suggestions' => nafcorp_parse_suggestions( $rest ),
                );
            }
        }
        return array( 'answer' => $value, 'suggestions' => array() );
    }
}
