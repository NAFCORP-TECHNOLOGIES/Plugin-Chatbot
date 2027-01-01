<?php
/**
 * Improve answers page.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_improve_form' ) ) {
    /**
     * "Write the answer" form (opens in place, works without JavaScript).
     *
     * @param string $question Question.
     * @param string $answer   Current answer.
     * @param bool   $open     Open it.
     * @param string $label    Button text.
     */
    function nafcorp_improve_form( $question, $answer = '', $open = false, $label = '' ) {
        static $n = 0;
        $template = nafcorp_improve_page_template();
        $n++;
        $label = '' !== $label ? $label : __( 'Write the answer', 'plug-chatbot' );
        ?>
        <details class="nafcorp-im-write" <?php echo $open ? 'open' : ''; ?>>
            <summary class="nafcorp-ui-btn<?php echo '' === $answer ? ' nafcorp-ui-btn-primary' : ''; ?>"><?php echo esc_html( $label ); ?></summary>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'nafcorp_improve_answer' ); ?>
                <input type="hidden" name="action" value="nafcorp_improve_answer">
                <input type="hidden" name="question" value="<?php echo esc_attr( $question ); ?>">
                <input type="hidden" name="chatbot" value="<?php echo esc_attr( $template ); ?>">
                <label for="nafcorp-im-a-<?php echo (int) $n; ?>"><?php esc_html_e( 'The right answer', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-im-a-<?php echo (int) $n; ?>" name="answer" rows="5" maxlength="4000" required placeholder="<?php esc_attr_e( 'Write the answer the chatbot should give…', 'plug-chatbot' ); ?>"><?php echo esc_textarea( $answer ); ?></textarea>
                <p class="nafcorp-im-actions">
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Add to Knowledge Base', 'plug-chatbot' ); ?></button>
                    <small><?php esc_html_e( 'Up to 4,000 characters. Saving again replaces the earlier answer.', 'plug-chatbot' ); ?></small>
                </p>
            </form>
        </details>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_improve_page_template' ) ) {
    /**
     * The chatbot the page writes answers for ('' = live chatbot).
     *
     * @return string
     */
    function nafcorp_improve_page_template() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which list to show; saving checks its own nonce.
        $id = isset( $_GET['chatbot'] ) ? sanitize_key( wp_unslash( $_GET['chatbot'] ) ) : '';
        return nafcorp_kb_template_target( $id );
    }
}

if ( ! function_exists( 'nafcorp_improve_back' ) ) {
    /**
     * Back to the page, for the same chatbot.
     *
     * @param string $notice   Notice key.
     * @param string $template Template ('' = live).
     */
    function nafcorp_improve_back( $notice, $template ) {
        $args = array( 'nafcorp_notice' => $notice );
        if ( '' !== $template ) {
            $args['chatbot'] = $template;
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-improve', $args ) );
        exit;
    }
}

if ( ! function_exists( 'nafcorp_improve_date' ) ) {
    function nafcorp_improve_date( $utc ) {
        return $utc ? wp_date( get_option( 'date_format' ), strtotime( $utc . ' UTC' ) ) : '';
    }
}

if ( ! function_exists( 'nafcorp_app_render_improve' ) ) {
    function nafcorp_app_render_improve() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $slug     = 'nafcorp-ai-intake-improve';
        $asked    = isset( $_GET['question'] ) ? nafcorp_improve_clean_question( sanitize_text_field( wp_unslash( $_GET['question'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens a form, changes nothing.
        $asked_k  = '' !== $asked ? nafcorp_improve_key( $asked ) : '';
        $missed   = nafcorp_improve_unanswered();
        $unhelp   = nafcorp_improve_not_helpful();
        $template = nafcorp_improve_page_template();
        $choices  = nafcorp_kb_template_choices();
        $answers  = nafcorp_improve_answers( $template );
        $in_lists = array_merge( wp_list_pluck( $missed, 'key' ), wp_list_pluck( $unhelp, 'key' ) );

        nafcorp_app_open_page(
            $slug,
            array(
                'improve_saved'   => array( 'success', __( 'Added to the Knowledge Base. The chatbot uses it within a minute or two.', 'plug-chatbot' ) ),
                'improve_same'    => array( 'success', __( 'This answer is already in the Knowledge Base.', 'plug-chatbot' ) ),
                'improve_removed' => array( 'success', __( 'Answer removed from the Knowledge Base.', 'plug-chatbot' ) ),
                'improve_invalid' => array( 'error', __( 'Write a question of at least 3 characters and an answer of up to 4,000 characters.', 'plug-chatbot' ) ),
                'improve_failed'  => array( 'error', __( 'The answer was saved but could not be added to the knowledge library. Check the AI service key in Settings, then save it again.', 'plug-chatbot' ) ),
            )
        );
        $answered_pill = '<span class="nafcorp-ui-pill is-good">' . esc_html__( 'Answered', 'plug-chatbot' ) . '</span>';
        ?>
        <div class="nafcorp-im">
            <p class="nafcorp-ui-help nafcorp-im-intro">
                <?php
                /* translators: %d: number of days. */
                echo esc_html( sprintf( __( 'From the last %d days. Write the right answer once and the chatbot learns it.', 'plug-chatbot' ), NAFCORP_IMPROVE_DAYS ) );
                ?>
            </p>

            <?php if ( count( $choices ) > 1 ) : ?>
                <form method="get" class="nafcorp-im-pick" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                    <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                    <label for="nafcorp-im-chatbot"><?php esc_html_e( 'Answers for', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-im-chatbot" name="chatbot">
                        <?php foreach ( $choices as $cid => $clabel ) : ?>
                            <option value="<?php echo esc_attr( $cid ); ?>" <?php selected( $template, $cid ); ?>><?php echo esc_html( $clabel ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button>
                </form>
                <?php if ( '' !== $template ) : ?>
                    <p class="nafcorp-ui-warn"><?php esc_html_e( 'Answers you write now go into this template\'s own knowledge library. The live chatbot does not use them until you make this template live.', 'plug-chatbot' ); ?></p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ( '' !== $asked && ! in_array( $asked_k, $in_lists, true ) ) : ?>
                <section class="nafcorp-ui-card nafcorp-im-card">
                    <?php nafcorp_app_card_head( 'lightbulb', __( 'Answer this question', 'plug-chatbot' ), '', '', '', 'amber' ); ?>
                    <p class="nafcorp-im-q"><?php echo esc_html( $asked ); ?></p>
                    <?php nafcorp_improve_form( $asked, $answers[ $asked_k ]['answer'] ?? '', true ); ?>
                </section>
            <?php endif; ?>

            <section class="nafcorp-ui-card nafcorp-im-card" id="nafcorp-im-missed">
                <?php nafcorp_app_card_head( 'alertCircle', __( "Questions it couldn't answer", 'plug-chatbot' ), __( 'Visitors got the "I don\'t have that information" reply.', 'plug-chatbot' ), '', '', 'amber' ); ?>
                <?php if ( ! $missed ) : ?>
                    <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'Nothing here', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'Every question in the last 30 days got an answer.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <ul class="nafcorp-im-list">
                        <?php foreach ( $missed as $row ) : ?>
                            <?php $has = $answers[ $row['key'] ] ?? null; ?>
                            <li>
                                <div class="nafcorp-im-row">
                                    <div>
                                        <p class="nafcorp-im-q"><?php echo esc_html( $row['question'] ); ?> <?php echo wp_kses( $has ? $answered_pill : '', nafcorp_kses_ui_allowed() ); ?></p>
                                        <small>
                                            <?php
                                            /* translators: 1: times asked, 2: date. */
                                            echo esc_html( sprintf( _n( 'Asked %1$s time · last %2$s', 'Asked %1$s times · last %2$s', (int) $row['total'], 'plug-chatbot' ), nafcorp_app_number( $row['total'] ), nafcorp_improve_date( $row['last'] ) ) );
                                            ?>
                                            · <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => $row['conversation_id'] ) ) ); ?>"><?php esc_html_e( 'View chat', 'plug-chatbot' ); ?></a>
                                        </small>
                                    </div>
                                </div>
                                <?php nafcorp_improve_form( $row['question'], $has['answer'] ?? '', $asked_k === $row['key'], $has ? __( 'Edit the answer', 'plug-chatbot' ) : '' ); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="nafcorp-ui-card nafcorp-im-card" id="nafcorp-im-unhelpful">
                <?php nafcorp_app_card_head( 'thumbsUp', __( 'Answers marked not helpful', 'plug-chatbot' ), __( 'Thumbs down on an answer, or an AI chat rated Bad: wrong answer.', 'plug-chatbot' ), '', '', 'pink' ); ?>
                <?php if ( ! $unhelp ) : ?>
                    <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'Nothing here', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'No answers marked not helpful in the last 30 days.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <ul class="nafcorp-im-list">
                        <?php foreach ( $unhelp as $row ) : ?>
                            <?php $has = '' !== $row['key'] ? ( $answers[ $row['key'] ] ?? null ) : null; ?>
                            <li>
                                <p class="nafcorp-im-q"><?php echo esc_html( '' !== $row['question'] ? $row['question'] : __( '(no question)', 'plug-chatbot' ) ); ?> <?php echo wp_kses( $has ? $answered_pill : '', nafcorp_kses_ui_allowed() ); ?></p>
                                <blockquote class="nafcorp-im-reply"><?php echo esc_html( $row['reply'] ); ?></blockquote>
                                <small>
                                    <?php
                                    if ( 'bad' === $row['kind'] ) {
                                        /* translators: %s: date. */
                                        echo esc_html( sprintf( __( 'Chat rated Bad: wrong answer · %s', 'plug-chatbot' ), nafcorp_improve_date( $row['date'] ) ) );
                                        if ( '' !== $row['comment'] ) {
                                            echo ' · “' . esc_html( $row['comment'] ) . '”';
                                        }
                                    } else {
                                        /* translators: %s: date. */
                                        echo esc_html( sprintf( __( 'Marked not helpful %s', 'plug-chatbot' ), nafcorp_improve_date( $row['date'] ) ) );
                                    }
                                    ?>
                                    · <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => $row['conversation_id'] ) ) ); ?>"><?php esc_html_e( 'View chat', 'plug-chatbot' ); ?></a>
                                </small>
                                <?php if ( '' !== $row['question'] ) : ?>
                                    <?php nafcorp_improve_form( $row['question'], $has['answer'] ?? '', $asked_k === $row['key'], $has ? __( 'Edit the answer', 'plug-chatbot' ) : '' ); ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="nafcorp-ui-card nafcorp-im-card" id="nafcorp-im-written">
                <?php nafcorp_app_card_head( 'checkCircle', __( 'Answers you added', 'plug-chatbot' ), '' !== $template ? $choices[ $template ] : __( 'In the live chatbot\'s knowledge library.', 'plug-chatbot' ), '', '', 'green' ); ?>
                <?php if ( ! $answers ) : ?>
                    <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'No answers yet', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'Answers you write above show here.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <ul class="nafcorp-im-list">
                        <?php foreach ( $answers as $a ) : ?>
                            <?php
                            $pill = array(
                                'synced' => array( 'is-good', __( 'Learned', 'plug-chatbot' ) ),
                                'queued' => array( 'is-free', __( 'Waiting', 'plug-chatbot' ) ),
                                'failed' => array( 'is-bad', __( 'Failed', 'plug-chatbot' ) ),
                            )[ $a['status'] ] ?? array( '', $a['status'] );
                            ?>
                            <li>
                                <div class="nafcorp-im-row">
                                    <div>
                                        <p class="nafcorp-im-q"><?php echo esc_html( $a['question'] ); ?> <span class="nafcorp-ui-pill <?php echo esc_attr( $pill[0] ); ?>"><?php echo esc_html( $pill[1] ); ?></span></p>
                                        <p class="nafcorp-im-a"><?php echo esc_html( nafcorp_truncate_text( $a['answer'], 300 ) ); ?></p>
                                        <?php if ( 'failed' === $a['status'] && '' !== $a['error'] ) : ?>
                                            <small class="nafcorp-kbs-sub is-error"><?php echo esc_html( $a['error'] ); ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Remove this answer? The chatbot forgets it.', 'plug-chatbot' ); ?>">
                                        <?php wp_nonce_field( 'nafcorp_improve_remove' ); ?>
                                        <input type="hidden" name="action" value="nafcorp_improve_remove">
                                        <input type="hidden" name="item" value="<?php echo (int) $a['id']; ?>">
                                        <input type="hidden" name="chatbot" value="<?php echo esc_attr( $template ); ?>">
                                        <button type="submit" class="nafcorp-ui-btn is-quiet is-danger"><?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></button>
                                    </form>
                                </div>
                                <?php nafcorp_improve_form( $a['question'], $a['answer'], false, __( 'Edit the answer', 'plug-chatbot' ) ); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_improve_page_assets' ) ) {
    function nafcorp_improve_page_assets() {
        if ( 'nafcorp-ai-intake-improve' !== nafcorp_app_current_page() ) {
            return;
        }
        wp_register_script( 'nafcorp-admin-improve', false, array(), NAFCORP_AI_INTAKE_VERSION, true );
        wp_enqueue_script( 'nafcorp-admin-improve' );
        wp_add_inline_script(
            'nafcorp-admin-improve',
            "document.querySelectorAll('form[data-confirm]').forEach(function(f){f.addEventListener('submit',function(e){if(!window.confirm(f.getAttribute('data-confirm'))){e.preventDefault();}});});" .
            "var o=document.querySelector('.nafcorp-im-write[open]');if(o){o.scrollIntoView({block:'center'});var t=o.querySelector('textarea');if(t){t.focus();}}"
        );
    }
}
add_action( 'admin_enqueue_scripts', 'nafcorp_improve_page_assets' );

add_action(
    'admin_post_nafcorp_improve_answer',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_improve_answer' );
        $q   = isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '';
        $a   = isset( $_POST['answer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['answer'] ) ) : '';
        $tpl = nafcorp_kb_template_target( isset( $_POST['chatbot'] ) ? sanitize_key( wp_unslash( $_POST['chatbot'] ) ) : '' );
        $res = nafcorp_improve_save_answer( $q, $a, $tpl );
        if ( is_wp_error( $res ) ) {
            $notice = 'nafcorp_improve_upload' === $res->get_error_code() ? 'improve_failed' : 'improve_invalid';
        } else {
            $notice = 'same' === $res ? 'improve_same' : 'improve_saved';
        }
        nafcorp_improve_back( $notice, $tpl );
    }
);

add_action(
    'admin_post_nafcorp_improve_remove',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_improve_remove' );
        $tpl = nafcorp_kb_template_target( isset( $_POST['chatbot'] ) ? sanitize_key( wp_unslash( $_POST['chatbot'] ) ) : '' );
        $ok  = nafcorp_improve_remove_answer( isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0, $tpl );
        nafcorp_improve_back( $ok ? 'improve_removed' : 'error', $tpl );
    }
);
