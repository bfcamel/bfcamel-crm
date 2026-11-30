<?php
namespace BfCamel\CRM\Forms;

use BfCamel\CRM\CRM\ContactService;
use BfCamel\CRM\CRM\WorkflowService;
use BfCamel\CRM\Consent\ConsentService;
use BfCamel\CRM\Consent\DocumentArchive;
use BfCamel\CRM\Database\Schema;
use BfCamel\CRM\Support\Request;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class SubmissionHandler {
    private static $instance = null;
    public static function instance(){if(null===self::$instance)self::$instance=new self();return self::$instance;}
    private function __construct(){}
    public function register(){add_action('admin_post_nopriv_bfcamel_crm_submit',array($this,'handle'));add_action('admin_post_bfcamel_crm_submit',array($this,'handle'));}

    public function handle(){
        $form_id=Request::post_id('form_id');$revision_id=Request::post_id('revision_id');$nonce=Request::post_text('bfcamel_crm_nonce');$return_url=Request::post_url('return_url',wp_get_referer());$return_url=$return_url?:home_url('/');
        if(!Schema::is_current())$this->redirect($return_url,$form_id,'error');
        if(!$form_id||!$revision_id||!wp_verify_nonce($nonce,'bfcamel_crm_submit_'.$form_id.'_'.$revision_id))$this->redirect($return_url,$form_id,'error');
        if(''!==Request::post_text('bfcamel_crm_website'))$this->redirect($return_url,$form_id,'success');
        $revision = Repository::get_revision( $revision_id );
        if ( ! $revision || (int) $revision->form_id !== $form_id ) $this->redirect( $return_url, $form_id, 'error' );
        $schema = Repository::decode_schema( $revision );
        $posted = Request::post_payload( $schema );
        $payload = $this->validate_payload( $schema, $posted );
        $source = $this->source_context( $return_url );
        $source['source_ip'] = $this->client_ip();
        if ( ! filter_var( $source['source_ip'], FILTER_VALIDATE_IP ) ) $this->redirect( $return_url, $form_id, 'error' );
        $token = Request::post_text( 'submission_token' );
        $initialize = 'initialize' === $token;
        if ( ! $initialize && ! wp_is_uuid( $token, 4 ) ) $this->redirect( $return_url, $form_id, 'error' );
        $digest = hash_hmac( 'sha256', wp_json_encode( array( $token, $form_id ) ), wp_salt( 'nonce' ) );
        $uuid = substr( $digest, 0, 8 ) . '-' . substr( $digest, 8, 4 ) . '-4' . substr( $digest, 13, 3 ) . '-8' . substr( $digest, 17, 3 ) . '-' . substr( $digest, 20, 12 );
        if ( ! Schema::begin_transaction() ) $this->redirect( $return_url, $form_id, 'error' );
        global $wpdb;
        if ( ! $initialize ) {
            if ( ! Schema::hold_transaction_lock( 'bfc_submission_' . $uuid ) ) $this->rollback_and_redirect( $return_url, $form_id );
            $existing = $wpdb->get_row( $wpdb->prepare( 'SELECT revision_id,payload_json FROM %i WHERE submission_uuid=%s', Schema::table( 'submissions' ), $uuid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Replay protection must read the committed record.
            if ( $existing && ! is_wp_error( $payload ) && (int) $existing->revision_id === $revision_id && json_decode( $existing->payload_json, true ) === $payload ) {
                Schema::rollback();
                $this->redirect( $return_url, $form_id, 'success' );
            }
        }

        $form = Repository::lock( $form_id, true );
        if ( ! $form || 'publish' !== $form->status ) $this->rollback_and_redirect( $return_url, $form_id );
        $documents = DocumentArchive::locked_documents();
        if ( (int) $form->current_revision_id !== $revision_id || ! hash_equals( DocumentArchive::context( $form_id, $revision_id, $return_url, $documents ), Request::post_text( 'consent_context' ) ) ) {
            $active_schema = Repository::decode_schema( Repository::current_revision( $form ) );
            $answers = $this->retained_answers( $schema, $active_schema, $posted );
            Schema::rollback();
            Renderer::instance()->retry( $form_id, $return_url, $answers, new \WP_Error( 'revision', __( 'The form or its documents changed. Check your answers and confirm consent again.', 'bfcamel-crm' ) ), $form );
        }
        if ( is_wp_error( $payload ) || $initialize || isset( $existing ) ) {
            Schema::rollback();
            $error = is_wp_error( $payload ) ? $payload : new \WP_Error(
                $initialize ? 'initialize' : 'token_conflict',
                $initialize ? __( 'Confirm form submission.', 'bfcamel-crm' ) : __( 'This attempt was already processed. Check your answers and submit again.', 'bfcamel-crm' )
            );
            Renderer::instance()->retry( $form_id, $return_url, $posted, $error, $form );
        }

        $settings = Repository::decode_settings( $revision );
        $workflow = WorkflowService::evaluate( $form_id, $settings, $payload );
        $source['form_name'] = $form->name;
        if ( $this->is_rate_limited( $form_id ) ) {
            Schema::rollback();
            Renderer::instance()->retry($form_id,$return_url,Request::post_payload(),new \WP_Error('limited','Повторите попытку через несколько секунд.'));
        }
        $inserted=$wpdb->insert(Schema::table('submissions'),array('form_id'=>$form_id,'revision_id'=>$revision_id,'submission_uuid'=>$uuid,'contact_id'=>0,'status'=>$workflow['status'],'contact_sync_status'=>'pending','assigned_to'=>0,'priority'=>$workflow['priority'],'payload_json'=>wp_json_encode($payload),'source_url'=>$source['source_url'],'source_ip'=>$source['source_ip'],'user_agent'=>$source['user_agent'],'submitted_at'=>current_time('mysql')),array('%d','%d','%s','%d','%s','%s','%d','%s','%s','%s','%s','%s','%s')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional insert into the plugin's custom submissions table.
        if(!$inserted)$this->rollback_and_redirect($return_url,$form_id);
        $submission_id=absint($wpdb->insert_id);$contact=ContactService::resolve_and_sync($schema,$payload);$contact_id=absint($contact['contact_id']??0);$sync_status=sanitize_key($contact['status']??'error');
        if('error'===$sync_status)$this->rollback_and_redirect($return_url,$form_id);
        $status=$workflow['status'];if('conflict'===$sync_status){$status=WorkflowService::is_valid('status','needs_review')?'needs_review':WorkflowService::default_status();}
        if(false===$wpdb->update(Schema::table('submissions'),array('contact_id'=>$contact_id,'contact_sync_status'=>$sync_status,'status'=>$status),array('id'=>$submission_id),array('%d','%s','%s'),array('%d')))$this->rollback_and_redirect($return_url,$form_id); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional synchronization requires current custom-table state.
        if ( ! \BfCamel\CRM\Privacy\Register::capture( $submission_id, $settings, $schema, $payload ) ) $this->rollback_and_redirect($return_url,$form_id);
        if(!ConsentService::capture_from_submission($submission_id,in_array($sync_status,array('created','linked'),true)?$contact_id:0,$form_id,$revision_id,$schema,$payload,$source,$documents))$this->rollback_and_redirect($return_url,$form_id);
        if(!Schema::log('submission',$submission_id,'created','Form submission received.',array('form_id'=>$form_id,'revision_id'=>$revision_id,'submission_uuid'=>$uuid,'contact_id'=>$contact_id,'contact_sync_status'=>$sync_status,'status'=>$status,'priority'=>$workflow['priority'])))$this->rollback_and_redirect($return_url,$form_id);
        if(!Schema::commit())$this->rollback_and_redirect($return_url,$form_id);
        do_action('bfcamel_crm_submission_created',$submission_id,$contact_id,$form_id,$revision_id);$this->redirect($return_url,$form_id,'success');
    }

    public function validate_payload( $schema, $posted ) {
        $policy = Repository::validate_consents( $schema );
        if ( is_wp_error( $policy ) ) return $policy;
        $payload = array();
        foreach ( (array) $schema as $field ) {
            $name     = sanitize_key( $field['name'] ?? '' );
            $type     = sanitize_key( $field['type'] ?? 'text' );
            $required = ! empty( $field['required'] );
            if ( ! $name || 'html' === $type ) {
                continue;
            }
            $raw   = isset( $posted[ $name ] ) ? $posted[ $name ] : '';
            if ( in_array( $type, array( 'consent_personal_data', 'consent_marketing' ), true ) &&
                array_key_exists( $name, $posted ) && '1' !== $raw ) {
                return new \WP_Error( 'invalid_consent', 'Недопустимое значение согласия.', $name );
            }
            if ( 'tel' === $type && '' !== $raw &&
                ( ! is_string( $raw ) || ! preg_match( '/^\+?[0-9 ()-]+$/D', $raw ) ||
                  ! preg_match( '/^[0-9]{10,15}$/D', preg_replace( '/[^0-9]/', '', $raw ) ) ) ) {
                return new \WP_Error( 'invalid_phone', 'Проверьте номер телефона.', $name );
            }
            if ( 'date' === $type && '' !== $raw &&
                ( ! is_string( $raw ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $raw, $parts ) ||
                  ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) ) {
                return new \WP_Error( 'invalid_date', 'Укажите существующую календарную дату.', $name );
            }
            $value = $this->sanitize_value( $type, $raw, (array) ( $field['options'] ?? array() ) );
            if ( is_wp_error( $value ) ) {
                $value->add_data( $name );
                return $value;
            }
            if ( 'email' === $type && '' !== $raw && ( ! is_string( $raw ) || ! is_email( $raw ) ) ) {
                return new \WP_Error( 'bfcamel_crm_email', __( 'Invalid email address.', 'bfcamel-crm' ), $name );
            }
            if ( $required && $this->is_empty( $value ) ) {
                /* translators: %s: required field label. */
                return new \WP_Error( 'bfcamel_crm_required', sprintf( __( 'Required field missing: %s', 'bfcamel-crm' ), $field['label'] ?: $name ), $name );
            }
            $payload[ $name ] = in_array( $type, array( 'consent_personal_data', 'consent_marketing' ), true ) ? ( $value ? '1' : '' ) : $value;
        }
        return $payload;
    }
    private function retained_answers( $previous, $current, $posted ) {
        $old_types = array_column( $previous, 'type', 'name' );
        $answers = array();
        foreach ( $current as $field ) {
            $name = $field['name'];
            $type = $field['type'];
            if ( ! isset( $posted[ $name ], $old_types[ $name ] ) || $type !== $old_types[ $name ] || in_array( $type, array( 'html', 'hidden', 'consent_personal_data', 'consent_marketing' ), true ) ) continue;
            $value = $this->sanitize_value( $type, $posted[ $name ], (array) ( $field['options'] ?? array() ) );
            if ( ! is_wp_error( $value ) ) $answers[ $name ] = $value;
        }
        return $answers;
    }

    private function sanitize_value($type,$raw,$options){switch($type){case'email':return sanitize_email(is_scalar($raw)?$raw:'');case'tel':case'text':case'hidden':case'date':return sanitize_text_field(is_scalar($raw)?$raw:'');case'number':if(''===$raw||null===$raw)return'';return is_numeric($raw)?(string)$raw:new \WP_Error('bfcamel_crm_number',__( 'Invalid number.', 'bfcamel-crm' ));case'textarea':return sanitize_textarea_field(is_scalar($raw)?$raw:'');case'select':case'radio':$value=sanitize_text_field(is_scalar($raw)?$raw:'');if(''===$value)return'';return in_array($value,$options,true)?$value:new \WP_Error('bfcamel_crm_option',__( 'Invalid option.', 'bfcamel-crm' ));case'checkbox':$values=array();foreach((array)$raw as $item){$item=sanitize_text_field($item);if(in_array($item,$options,true))$values[]=$item;}return array_values(array_unique($values));case'consent_personal_data':case'consent_marketing':return '1' === $raw;default:return sanitize_text_field(is_scalar($raw)?$raw:'');}}
    private function is_empty($value){if(is_array($value))return 0===count($value);if(is_bool($value))return false===$value;return''===trim((string)$value);}
    private function source_context( $url ) {
        $settings = get_option( 'bfcamel_crm_settings', array() );
        return array( 'source_url' => $url, 'user_agent' => ! empty( $settings['store_user_agent'] ) ? Request::server_textarea( 'HTTP_USER_AGENT', 1000 ) : '' );
    }

    private function client_ip() {
        $peer = Request::server_textarea( 'REMOTE_ADDR', 100 );
        $trusted = defined( 'BFCAMEL_CRM_TRUSTED_PROXIES' ) ? (array) BFCAMEL_CRM_TRUSTED_PROXIES : array();
        if ( ! in_array( $peer, $trusted, true ) ) return $peer;
        foreach ( array_reverse( explode( ',', Request::server_textarea( 'HTTP_X_FORWARDED_FOR', 1024 ) ) ) as $address ) {
            $address = trim( $address );
            if ( ! filter_var( $address, FILTER_VALIDATE_IP ) ) return '';
            if ( ! in_array( $address, $trusted, true ) ) return $address;
        }
        return '';
    }
    private function is_rate_limited( $form_id ) {
        global $wpdb;
        $ip = Request::server_textarea( 'REMOTE_ADDR', 100 );
        $fingerprint = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : wp_get_session_token();
        $hash = hash_hmac( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . absint( $form_id ) . '|' . $fingerprint, wp_salt( 'nonce' ) );
        $key = 'bfcamel_crm_rl_' . $hash;
        $lock = 'bfcamel_crm_rl_' . substr( $hash, 0, 48 );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) return true; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize limiter checks across workers, including persistent-cache deployments.
        try {
            if ( get_transient( $key ) ) return true;
            return ! set_transient( $key, 1, 5 );
        } finally {
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped rate-limit lock is released before submission transactions begin.
        }
    }
    private function rollback_and_redirect($url,$form_id){Schema::rollback();$this->redirect($url,$form_id,'error');}
    private function redirect($url,$form_id,$state){$url=remove_query_arg(array('bfcamel_crm_form','bfcamel_crm_form_id'),$url);$url=add_query_arg(array('bfcamel_crm_form'=>sanitize_key($state),'bfcamel_crm_form_id'=>absint($form_id)),$url);wp_safe_redirect($url);exit;}
}

