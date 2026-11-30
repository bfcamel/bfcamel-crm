<?php
namespace BfCamel\CRM\Forms;

use BfCamel\CRM\Consent\ConsentService;
use BfCamel\CRM\Database\Schema;
use BfCamel\CRM\Support\Request;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Renderer {
    private static $instance = null;
    public static function instance() { if ( null === self::$instance ) self::$instance = new self(); return self::$instance; }
    private $answers = array();
    private $error;
    private $page_url = '';

    public function retry( $id, $page, $answers, $error, $active_form = null ) {
        $this->answers = $answers;
        $this->error = $error;
        $this->page_url = $page;
        $revision = Repository::current_revision( $active_form );
        $html = $revision ? $this->render_form( $active_form, $revision ) : $this->shortcode( array( 'id' => $id ) );
        $this->document( $html, __( 'Check your form', 'bfcamel-crm' ), 422 );
    }

    public static function preview_url( $id, $token ) {
        return add_query_arg(
            array( 'action' => 'bfcamel_crm_preview_form', 'id' => $id, 'draft_token' => $token, '_wpnonce' => wp_create_nonce( 'bfcamel_crm_preview_' . $id ) ),
            admin_url( 'admin-post.php' )
        );
    }

    public function preview() {
        $id = Request::get_id( 'id' );
        if ( ! Schema::is_current() || ! current_user_can( 'bfcamel_crm_manage_forms' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'bfcamel-crm' ), '', array( 'response' => 403 ) );
        }
        if ( ! wp_verify_nonce( Request::get_text( '_wpnonce' ), 'bfcamel_crm_preview_' . $id ) ) {
            wp_die( esc_html__( 'Refresh the form editor to open its preview.', 'bfcamel-crm' ), '', array( 'response' => 403 ) );
        }
        $draft = DraftRepository::get( $id );
        $form = Repository::get( $id );
        if ( ! $form || ! $draft || $draft->edit_token !== Request::get_text( 'draft_token' ) ) {
            $this->document( esc_html__( 'Refresh the form editor to open its preview.', 'bfcamel-crm' ), __( 'Form preview', 'bfcamel-crm' ), 409 );
        }

        $message = '';
        if ( '1' === Request::post_text( 'test_preview' ) ) {
            $schema = Repository::decode_schema( $draft );
            $this->answers = Request::post_payload( $schema );
            $result = SubmissionHandler::instance()->validate_payload( $schema, $this->answers );
            if ( is_wp_error( $result ) ) {
                $this->error = $result;
            } else {
                $message = __( 'The form passed validation. No submission was saved.', 'bfcamel-crm' );
            }
        }
        $preview = $this->render_form( $form, $draft, self::preview_url( $id, $draft->edit_token ) );
        if ( $message ) $preview = '<p class="bfcamel-form-response bfcamel-crm-response--success" role="status">' . esc_html( $message ) . '</p>' . $preview;
        $this->document( $preview, __( 'Form preview', 'bfcamel-crm' ), $this->error ? 422 : 200 );
    }

    private function document( $html, $title, $status ) {
        $this->enqueue_assets();
        nocache_headers();
        status_header( $status );
        send_frame_options_header();
        header( 'X-Robots-Tag: noindex, nofollow', true );
        header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html( $title ); ?></title>
            <?php wp_print_styles( array( 'bfcamel-crm-frontend' ) ); ?>
        </head>
        <body class="bfcamel-crm-form-document">
            <?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Only output from the escaping renderer or an escaped message is passed here. ?>
        </body>
        </html>
        <?php
        exit;
    }

    private function __construct() {}

    public function register() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        foreach ( array( 'admin_post_', 'admin_post_nopriv_' ) as $prefix ) {
            add_action( $prefix . 'bfcamel_crm_document', array( \BfCamel\CRM\Consent\DocumentArchive::class, 'display' ) );
        }
        add_action( 'admin_post_bfcamel_crm_preview_form', array( $this, 'preview' ) );
        add_shortcode( 'bfcamel_form', array( $this, 'shortcode' ) );
    }

    public function enqueue_assets() { wp_register_style( 'bfcamel-crm-frontend', BFCAMEL_CRM_URL . 'assets/frontend.css', array(), BFCAMEL_CRM_VERSION . '.' . filemtime( BFCAMEL_CRM_DIR . 'assets/frontend.css' ) ); }

    public function shortcode( $atts, $content = null, $tag = 'bfcamel_form' ) {
        if ( ! Schema::is_current() ) {
            return current_user_can( 'manage_options' ) ? '<p class="bfcamel-crm-notice">' . esc_html( Schema::readiness_message() ) . '</p>' : '';
        }
        $atts = shortcode_atts( array( 'id'=>0, 'slug'=>'' ), $atts, $tag ?: 'bfcamel_form' );
        $form = absint( $atts['id'] ) ? Repository::get( $atts['id'] ) : Repository::get_by_slug( $atts['slug'] );
        if ( ! $form || 'publish' !== $form->status ) return current_user_can( 'bfcamel_crm_manage_forms' ) ? '<p class="bfcamel-crm-notice">' . esc_html__( 'BfCamel CRM: form not found.', 'bfcamel-crm' ) . '</p>' : '';
        $revision = Repository::current_revision( $form ); if ( ! $revision ) return '';
        wp_enqueue_style( 'bfcamel-crm-frontend' );
        wp_enqueue_script( 'bfcamel-crm-attempt', BFCAMEL_CRM_URL . 'assets/attempt.js', array(), BFCAMEL_CRM_VERSION, true );
        return $this->render_form( $form, $revision );
    }

    private function render_form( $form, $revision, $preview_url = '' ) {
        $schema = Repository::decode_schema( $revision );
        $settings = Repository::decode_settings( $revision );
        $missing = ConsentService::missing_document_types();
        if ( ! in_array( 'consent_marketing', array_column( $schema, 'type' ), true ) ) {
            $missing = array_diff( $missing, array( 'marketing_consent' ) );
        }
        if ( $missing && ! $preview_url ) return '<p role="alert">Приём заявок временно закрыт. Фонд готовит редакции документов.</p>';

        $mode = 'theme' === $settings['style_mode'] ? 'unstyled' : sanitize_key( $settings['style_mode'] );
        $classes = array( 'bfcamel-form', 'bfcamel-crm-form', 'bfcamel-form--'.$mode, 'bfcamel-crm-form--'.$settings['style_mode'], 'bfcamel-form-columns-'.( '1' === (string) $settings['columns'] ? '1' : '2' ), 'bfcamel-form-id-'.absint($form->id) );
        if ( ! empty( $settings['custom_class'] ) ) $classes[] = sanitize_html_class( $settings['custom_class'] );
        $style = sprintf('--bfcamel-primary:%1$s;--bfcamel-text:%2$s;--bfcamel-field-bg:%3$s;--bfcamel-border:%4$s;--bfcamel-button:%5$s;--bfcamel-button-text:%6$s;--bfcamel-radius:%7$dpx;',esc_attr($settings['primary_color']),esc_attr($settings['text_color']),esc_attr($settings['field_bg']),esc_attr($settings['border_color']),esc_attr($settings['button_color']),esc_attr($settings['button_text']),absint($settings['border_radius']));
        $state = $preview_url ? '' : Request::get_key('bfcamel_crm_form');
        $state_form = Request::get_id('bfcamel_crm_form_id');
        ob_start(); ?>
        <div class="bfcamel-form-shell bfcamel-crm-form-shell" data-bfcamel-form-id="<?php echo esc_attr($form->id); ?>">
            <?php if($state_form===absint($form->id)&&'success'===$state): ?><div class="bfcamel-form-response bfcamel-crm-response bfcamel-crm-response--success" role="status"><?php echo esc_html($settings['success_message']); ?></div><?php elseif($state_form===absint($form->id)&&'error'===$state): ?><div class="bfcamel-form-response bfcamel-crm-response bfcamel-crm-response--error" role="alert"><?php echo esc_html($settings['error_message']); ?></div><?php endif; ?>
            <?php if ( $missing && $preview_url ) : ?><p role="status"><?php esc_html_e( 'Publish the required document versions in CRM settings first.', 'bfcamel-crm' ); ?></p><?php endif; ?>
            <?php if ( $this->error ) : ?><p role="alert"><?php echo esc_html( $this->error->get_error_data() ? __( 'Check the highlighted field.', 'bfcamel-crm' ) : $this->error->get_error_message() ); ?></p><?php endif; ?>
            <form class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>" method="post" action="<?php echo esc_url( $preview_url ?: admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="bfcamel_crm_payload_version" value="2">
                <?php if ( $preview_url ) : ?>
                    <input type="hidden" name="test_preview" value="1">
                <?php else : ?>
                    <input type="hidden" name="submission_token" value="<?php echo esc_attr( $this->page_url ? wp_generate_uuid4() : 'initialize' ); ?>">
                    <input type="hidden" name="consent_context" value="<?php echo esc_attr( \BfCamel\CRM\Consent\DocumentArchive::context( (int) $form->id, (int) $revision->id, $this->current_url() ) ); ?>">
                    <input type="hidden" name="action" value="bfcamel_crm_submit">
                    <input type="hidden" name="form_id" value="<?php echo esc_attr( $form->id ); ?>">
                    <input type="hidden" name="revision_id" value="<?php echo esc_attr( $revision->id ); ?>">
                    <input type="hidden" name="return_url" value="<?php echo esc_url( $this->current_url() ); ?>">
                    <?php wp_nonce_field( 'bfcamel_crm_submit_' . $form->id . '_' . $revision->id, 'bfcamel_crm_nonce' ); ?>
                    <div class="bfcamel-form-honeypot bfcamel-crm-hp" aria-hidden="true"><label><?php esc_html_e( 'Leave this field empty', 'bfcamel-crm' ); ?><input type="text" name="bfcamel_crm_website" value="" tabindex="-1" autocomplete="off"></label></div>
                <?php endif; ?>
                <div class="bfcamel-form-grid bfcamel-crm-grid">
                    <?php foreach ( $schema as $field ) echo $this->render_field( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All field rendering escapes values. ?>
                    <div class="bfcamel-field bfcamel-crm-field bfcamel-col-12 bfcamel-crm-field--100 bfcamel-form-actions bfcamel-crm-actions"><button type="submit" class="bfcamel-submit bfcamel-crm-submit"><?php echo esc_html($settings['submit_label']); ?></button></div>
                </div>
            </form>
        </div><?php return (string)ob_get_clean();
    }

    private function render_field( $field ) {
        $type=sanitize_key($field['type']??'text');$name=sanitize_key($field['name']??'');$label=$field['label']??'';$required=!empty($field['required']);$width=in_array((string)($field['width']??'100'),array('100','50','33','25'),true)?(string)$field['width']:'100';
        $span=array('100'=>12,'50'=>6,'33'=>4,'25'=>3)[$width];$id='bfcamel-field-'.$name.'-'.wp_unique_id();$extra=array_filter(array_map('sanitize_html_class',preg_split('/\s+/',(string)($field['css_class']??''))));
        $classes=array_merge(array('bfcamel-field','bfcamel-crm-field','bfcamel-field--'.$type,'bfcamel-col-'.$span,'bfcamel-crm-field--'.$width,'bfcamel-field-key-'.$name),$extra);$class=esc_attr(implode(' ',$classes));
        if('html'===$type)return '<section class="'.$class.' bfcamel-section bfcamel-crm-content" data-field-key="'.esc_attr($name).'">'.wp_kses_post($label).'</section>';
        $message = $this->error && $this->error->get_error_data() === $name ? $this->error->get_error_message() : '';
        $invalid = $message ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-error' ) . '"' : '';
        $hint = $message ? '<p class="bfcamel-crm-field-error" id="' . esc_attr( $id . '-error' ) . '">' . esc_html( $message ) . '</p>' : '';
        if ( in_array( $type, array( 'consent_personal_data', 'consent_marketing' ), true ) ) {
            return $this->render_consent( $field, $id, $class, $invalid, $hint );
        }
        $group = in_array( $type, array( 'radio', 'checkbox' ), true );
        $required_attr=$required?' required aria-required="true"':'';$placeholder=isset($field['placeholder'])&&''!==$field['placeholder']?' placeholder="'.esc_attr($field['placeholder']).'"':'';$html='<div class="'.$class.'" data-field-key="'.esc_attr($name).'" data-field-type="'.esc_attr($type).'">';
        if ( 'hidden' !== $type ) {
            $html .= $group
                ? '<span id="' . esc_attr( $id ) . '" class="bfcamel-label bfcamel-crm-label">'
                : '<label class="bfcamel-label bfcamel-crm-label" for="' . esc_attr( $id ) . '">';
            $html .= esc_html( $label );
            if ( $required ) $html .= ' <span class="bfcamel-required bfcamel-crm-required" aria-hidden="true">*</span>';
            $html .= $group ? '</span>' : '</label>';
        }
        if ( $message && ! $group && 'hidden' !== $type ) $required_attr .= $invalid . ' autofocus';
        $answer = $this->answers[ $name ] ?? '';
        $scalar = is_scalar( $answer ) ? (string) $answer : '';
        switch($type){
            case 'textarea':$html.='<textarea class="bfcamel-control bfcamel-crm-control" id="'.esc_attr($id).'" name="fields['.esc_attr($name).']"'.$placeholder.$required_attr.'>'.esc_textarea($scalar).'</textarea>';break;
            case 'select':$html.='<select class="bfcamel-control bfcamel-crm-control" id="'.esc_attr($id).'" name="fields['.esc_attr($name).']"'.$required_attr.'><option value=""'.($required?' disabled':'').selected('',$scalar,false).'>'.esc_html__('Select an option','bfcamel-crm').'</option>';foreach((array)($field['options']??array()) as $option)$html.='<option value="'.esc_attr($option).'"'.selected($option,$scalar,false).'>'.esc_html($option).'</option>';$html.='</select>';break;
            case 'radio':case 'checkbox':$html.='<div role="group" aria-labelledby="'.esc_attr($id).'" class="bfcamel-options bfcamel-crm-options"'.$invalid.($required?' data-required="1"':'').'>';$input_name='fields['.$name.']'.('checkbox'===$type?'[]':'');foreach((array)($field['options']??array()) as $index=>$option){$oid=$id.'-'.absint($index);$html.='<label class="bfcamel-option bfcamel-crm-option" for="'.esc_attr($oid).'"><input id="'.esc_attr($oid).'" type="'.esc_attr($type).'" name="'.esc_attr($input_name).'" value="'.esc_attr($option).'"'.('radio'===$type && $required?' required':'').($message && 0===$index?' autofocus':'').checked(in_array($option,(array)$answer,true),true,false).'><span>'.esc_html($option).'</span></label>';}$html.='</div>';break;
            case 'hidden':$html.='<input type="hidden" name="fields['.esc_attr($name).']" value="'.esc_attr($field['placeholder']??'').'">';break;
            default:$input_type=in_array($type,array('text','email','tel','number','date'),true)?$type:'text';$autocomplete='email'===$input_type?' autocomplete="email"':('tel'===$input_type?' autocomplete="tel"':'');$html.='<input class="bfcamel-control bfcamel-crm-control" id="'.esc_attr($id).'" type="'.esc_attr($input_type).'" name="fields['.esc_attr($name).']"'.$placeholder.$autocomplete.$required_attr.' value="'.esc_attr($scalar).'">';break;
        }
        return $html . $hint . '</div>';
    }

    private function render_consent( $field, $id, $class, $invalid, $hint ) {
        $name=sanitize_key($field['name']??'');$required=!empty($field['required']);$label=$this->legalize_label((string)($field['label']??''));
        $keys = 'consent_marketing' === $field['type'] ? array( 'marketing_consent' ) : array( 'personal_data_consent', 'privacy_policy' );
        foreach ( $keys as $key ) if ( false === strpos( $field['label'], '{' . $key . '}' ) ) $label .= ' ' . $this->legalize_label( '{' . $key . '}' );
        if ( $required ) $label .= ' <span class="bfcamel-required bfcamel-crm-required" aria-hidden="true">*</span>';
        return '<div class="'.$class.' bfcamel-consent bfcamel-crm-consent" data-field-key="'.esc_attr($name).'" data-field-type="'.esc_attr($field['type']??'').'"><label class="bfcamel-consent-label bfcamel-crm-consent-label" for="'.esc_attr($id).'"><input id="'.esc_attr($id).'" type="checkbox" name="fields['.esc_attr($name).']" value="1"'.($required?' required aria-required="true"':'').$invalid.($invalid?' autofocus':'').'><span>'.$label.'</span></label>'.$hint.'</div>';
    }

    private function legalize_label( $label ) {
        $docs=get_option('bfcamel_crm_legal_documents',array());$tokens=array('{personal_data_consent}'=>array('url'=>$docs['personal_data_consent']['url']??'','text'=>!empty($docs['personal_data_consent']['link_text'])?$docs['personal_data_consent']['link_text']:__( 'Personal Data Processing Consent', 'bfcamel-crm' )),'{privacy_policy}'=>array('url'=>$docs['privacy_policy']['url']??'','text'=>!empty($docs['privacy_policy']['link_text'])?$docs['privacy_policy']['link_text']:__( 'Privacy Policy', 'bfcamel-crm' )),'{marketing_consent}'=>array('url'=>$docs['marketing_consent']['url']??'','text'=>!empty($docs['marketing_consent']['link_text'])?$docs['marketing_consent']['link_text']:__( 'Marketing Consent', 'bfcamel-crm' )));$safe=esc_html($label);
        foreach($tokens as $token=>$doc){$key=trim($token,'{}');if(empty($doc['url'])&&!empty($docs[$key]['archive_id']))$doc['url']=\BfCamel\CRM\Consent\DocumentArchive::url($docs[$key]['archive_id']);$replacement=esc_html($doc['text']);if(!empty($doc['url']))$replacement='<a href="'.esc_url($doc['url']).'" target="_blank" rel="noopener noreferrer">'.esc_html($doc['text']).'</a>';$safe=str_replace(esc_html($token),$replacement,$safe);}return wp_kses($safe,array('a'=>array('href'=>true,'target'=>true,'rel'=>true)));
    }
    private function current_url(){ if ( $this->page_url ) return $this->page_url; $parts=wp_parse_url(Request::request_uri());$path=is_array($parts)&&isset($parts['path'])?'/'.ltrim((string)$parts['path'],'/'):'/';$url=home_url($path);return esc_url_raw($url); }
}

