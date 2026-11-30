<?php
namespace BfCamel\CRM\Forms;

use BfCamel\CRM\CRM\WorkflowService;
use BfCamel\CRM\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Repository {
    const CACHE_GROUP = 'bfcamel_crm';

    public static function all( $include_archived = true ) {
        global $wpdb;
        $cache_key = 'forms:all:' . ( $include_archived ? '1' : '0' );
        $found = false;
        $cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
        if ( $found ) return $cached;
        $table = Schema::table( 'forms' );
        $sql = $include_archived
            ? $wpdb->prepare( 'SELECT * FROM %i ORDER BY updated_at DESC,id DESC', $table )
            : $wpdb->prepare( "SELECT * FROM %i WHERE status='publish' ORDER BY updated_at DESC,id DESC", $table );
        $rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Query contains only an identifier prepared with %i; the result is cached below.
        wp_cache_set( $cache_key, $rows, self::CACHE_GROUP );
        return $rows;
    }
    public static function get( $id ) {
        global $wpdb;
        $id = absint( $id ); $cache_key = 'form:id:' . $id; $found = false;
        $cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
        if ( $found ) return $cached ?: null;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 1', Schema::table( 'forms' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached read from the plugin's custom forms table.
        wp_cache_set( $cache_key, $row ?: false, self::CACHE_GROUP );
        if ( $row ) wp_cache_set( 'form:slug:' . sanitize_title( $row->slug ), $row, self::CACHE_GROUP );
        return $row;
    }
    public static function get_by_slug( $slug ) {
        global $wpdb;
        $slug = sanitize_title( $slug ); $cache_key = 'form:slug:' . $slug; $found = false;
        $cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
        if ( $found ) return $cached ?: null;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug=%s LIMIT 1', Schema::table( 'forms' ), $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached read from the plugin's custom forms table.
        wp_cache_set( $cache_key, $row ?: false, self::CACHE_GROUP );
        if ( $row ) wp_cache_set( 'form:id:' . absint( $row->id ), $row, self::CACHE_GROUP );
        return $row;
    }
    public static function get_revision( $revision_id ) {
        global $wpdb;
        $revision_id = absint( $revision_id ); $cache_key = 'form-revision:' . $revision_id; $found = false;
        $cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
        if ( $found ) return $cached ?: null;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 1', Schema::table( 'form_revisions' ), $revision_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Form revisions are immutable and safe to cache.
        wp_cache_set( $cache_key, $row ?: false, self::CACHE_GROUP );
        return $row;
    }
    public static function current_revision( $form ) { return $form && !empty($form->current_revision_id) ? self::get_revision($form->current_revision_id) : null; }

    /** Read the current form row inside the caller's transaction. */
    public static function lock( $id, $shared = false ) {
        global $wpdb;
        $forms = Schema::table( 'forms' );
        if ( $shared ) {
            return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d LOCK IN SHARE MODE', $forms, absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A public submission holds a shared lock until commit.
        }
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', $forms, absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Form mutations must read and lock the current database row.
    }

    public static function revisions( $id ) {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare( 'SELECT id,version FROM %i WHERE form_id=%d ORDER BY version DESC', Schema::table( 'form_revisions' ), absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The editor lists the latest published history.
    }

    public static function archive( $id, $user_id = 0 ) { return self::set_status($id,'archived',$user_id); }
    public static function restore( $id, $user_id = 0 ) { return self::set_status($id,'publish',$user_id); }

    public static function delete_permanently( $id ) {
        global $wpdb;
        $id = absint( $id );
        $form = $id ? self::get( $id ) : null;
        if ( ! $form ) {
            return new \WP_Error( 'bfcamel_crm_form_missing', __( 'Form not found.', 'bfcamel-crm' ) );
        }
        if ( 'archived' !== (string) $form->status ) {
            return new \WP_Error( 'bfcamel_crm_form_not_archived', __( 'Archive the form before deleting it permanently.', 'bfcamel-crm' ) );
        }
        if ( ! Schema::begin_transaction() ) {
            return new \WP_Error( 'bfcamel_crm_form_delete_transaction', __( 'Could not start a database transaction.', 'bfcamel-crm' ) );
        }

        $forms = Schema::table( 'forms' );
        $locked = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 1 FOR UPDATE', $forms, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Permanent deletion locks the plugin-owned form row.
        if ( ! $locked ) {
            Schema::rollback();
            return new \WP_Error( 'bfcamel_crm_form_missing', __( 'Form not found.', 'bfcamel-crm' ) );
        }
        if ( 'archived' !== (string) $locked->status ) {
            Schema::rollback();
            return new \WP_Error( 'bfcamel_crm_form_not_archived', __( 'Archive the form before deleting it permanently.', 'bfcamel-crm' ) );
        }

        $submission_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Schema::table( 'submissions' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A form with submissions must retain its immutable revisions.
        if ( $submission_count ) {
            Schema::rollback();
            return new \WP_Error(
                'bfcamel_crm_form_has_submissions',
                sprintf(
                    /* translators: %d: number of submissions that belong to the form. */
                    __( 'This form has %d submissions. Delete those submissions before deleting the form.', 'bfcamel-crm' ),
                    $submission_count
                )
            );
        }

        $revision_ids = array_map(
            'absint',
            (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Schema::table( 'form_revisions' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Revision cache keys are collected before deleting plugin-owned rows.
        );
        if ( false === DraftRepository::delete( $id ) ) {
            return self::rollback_error( 'bfcamel_crm_form_delete_failed', __( 'The form could not be deleted.', 'bfcamel-crm' ) );
        }
        if ( false === $wpdb->delete( Schema::table( 'form_revisions' ), array( 'form_id' => $id ), array( '%d' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Permanent deletion removes revisions only after confirming no submission references them.
            return self::rollback_error( 'bfcamel_crm_form_delete_failed', __( 'The form could not be deleted.', 'bfcamel-crm' ) );
        }
        if ( false === $wpdb->delete( Schema::table( 'activity_log' ), array( 'entity_type' => 'form', 'entity_id' => $id ), array( '%s', '%d' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Permanent deletion removes the deleted form's activity log.
            return self::rollback_error( 'bfcamel_crm_form_delete_failed', __( 'The form could not be deleted.', 'bfcamel-crm' ) );
        }
        if ( false === $wpdb->delete( $forms, array( 'id' => $id ), array( '%d' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Final deletion of the locked plugin-owned form row.
            return self::rollback_error( 'bfcamel_crm_form_delete_failed', __( 'The form could not be deleted.', 'bfcamel-crm' ) );
        }

        if ( ! Schema::commit() ) {
            return self::rollback_error( 'bfcamel_crm_form_delete_failed', __( 'The form could not be deleted.', 'bfcamel-crm' ) );
        }

        $remaining_rules = array_values(
            array_filter(
                WorkflowService::rules(),
                static function ( $rule ) use ( $id ) {
                    return absint( $rule['form_id'] ?? 0 ) !== $id;
                }
            )
        );
        WorkflowService::save_rules( $remaining_rules );

        self::clear_form_cache( $id, $form->slug );
        foreach ( $revision_ids as $revision_id ) {
            wp_cache_delete( 'form-revision:' . $revision_id, self::CACHE_GROUP );
        }
        return true;
    }

    private static function set_status( $id, $status, $user_id ) {
        global $wpdb; $id=absint($id); $status='publish'===$status?'publish':'archived'; $form=self::get($id); if(!$id||!$form||!Schema::begin_transaction())return false;
        $locked = self::lock( $id );
        if ( ! $locked || ! $locked->current_revision_id ) {
            Schema::rollback();
            return false;
        }
        $ok=$wpdb->update(Schema::table('forms'),array('status'=>$status,'updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%s'),array('%d')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional write to the plugin's custom forms table.
        if(false===$ok){Schema::rollback();return false;}
        if(!Schema::log('form',$id,'publish'===$status?'form_restored':'form_archived','publish'===$status?'Form restored.':'Form archived. To preserve submission history the form record was not physically deleted.',array('status'=>$status),absint($user_id))){Schema::rollback();return false;}
        if(!Schema::commit()){Schema::rollback();return false;}
        self::clear_form_cache( $id, $form->slug );
        return true;
    }

    public static function save( $id, $name, $slug, $schema, $settings, $user_id ) {
        global $wpdb;
        $forms = Schema::table( 'forms' );
        $now = current_time( 'mysql' );
        $id = absint( $id );
        $name = sanitize_text_field( $name );
        $slug = sanitize_title( $slug ?: $name );
        $user_id = absint( $user_id );
        if ( '' === $name ) return new \WP_Error( 'bfcamel_crm_form_name', __( 'Form name is required.', 'bfcamel-crm' ) );
        if ( '' === $slug ) return new \WP_Error( 'bfcamel_crm_form_slug', __( 'Form slug is required.', 'bfcamel-crm' ) );

        $schema = self::sanitize_schema( $schema );
        if ( is_wp_error( $schema ) ) return $schema;
        $settings = self::sanitize_settings( $settings );
        if ( ! Schema::begin_transaction() ) return new \WP_Error( 'bfcamel_crm_form_transaction', __( 'Could not start a database transaction.', 'bfcamel-crm' ) );

        $previous_form = $id ? self::get( $id ) : null;
        if ( $id && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', $forms, $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- FOR UPDATE must bypass caches inside the active transaction.
            return self::rollback_error( 'bfcamel_crm_form_update', __( 'The form could not be updated.', 'bfcamel-crm' ) );
        }
        $duplicate = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug=%s AND id<>%d LIMIT 1', $forms, $slug, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional uniqueness check requires current custom-table state.
        if ( $duplicate ) return self::rollback_error( 'bfcamel_crm_form_slug_exists', __( 'Another form already uses this slug.', 'bfcamel-crm' ) );

        if ( $id ) {
            $updated = $wpdb->update( $forms, array( 'name'=>$name, 'slug'=>$slug, 'settings_json'=>wp_json_encode($settings), 'updated_at'=>$now ), array( 'id'=>$id ), array( '%s','%s','%s','%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional write to the plugin's custom forms table.
            if ( false === $updated ) return self::rollback_error( 'bfcamel_crm_form_update', __( 'The form could not be updated.', 'bfcamel-crm' ) );
        } else {
            $inserted = $wpdb->insert( $forms, array( 'name'=>$name, 'slug'=>$slug, 'status'=>'publish', 'current_revision_id'=>0, 'settings_json'=>wp_json_encode($settings), 'created_by'=>$user_id, 'created_at'=>$now, 'updated_at'=>$now ), array( '%s','%s','%s','%d','%s','%d','%s','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional write to the plugin's custom forms table.
            if ( ! $inserted ) return self::rollback_error( 'bfcamel_crm_form_insert', __( 'The form could not be created.', 'bfcamel-crm' ) );
            $id = absint( $wpdb->insert_id );
        }

        $published = self::publish_revision( $id, $schema, $settings, $user_id, $now );
        if ( is_wp_error( $published ) ) {
            Schema::rollback();
            return $published;
        }
        if ( ! Schema::commit() ) return self::rollback_error( 'bfcamel_crm_form_update', __( 'The form could not be updated.', 'bfcamel-crm' ) );
        self::clear_form_cache( $id, $slug, $previous_form ? $previous_form->slug : '' );
        return $id;
    }

    /** Append a revision and advance the pointer while the caller holds the form lock. */
    public static function publish_revision( $id, $schema, $settings, $user_id, $now ) {
        global $wpdb;
        $revisions = Schema::table( 'form_revisions' );
        $forms = Schema::table( 'forms' );
        $version = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(version) FROM %i WHERE form_id=%d', $revisions, $id ) ) + 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Revision numbers are allocated inside the transaction.
        $inserted_revision = $wpdb->insert( $revisions, array( 'form_id'=>$id, 'version'=>$version, 'schema_json'=>wp_json_encode($schema), 'settings_json'=>wp_json_encode($settings), 'created_by'=>$user_id, 'created_at'=>$now ), array( '%d','%d','%s','%s','%d','%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional write to the plugin's custom revision table.
        if ( ! $inserted_revision ) return new \WP_Error( 'bfcamel_crm_revision_insert', __( 'The form revision could not be created.', 'bfcamel-crm' ) );

        $revision_id = absint( $wpdb->insert_id );
        if ( false === $wpdb->update( $forms, array( 'current_revision_id'=>$revision_id, 'updated_at'=>$now ), array( 'id'=>$id ), array( '%d','%s' ), array( '%d' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional write to the plugin's custom forms table.
            return new \WP_Error( 'bfcamel_crm_form_update', __( 'The form could not be updated.', 'bfcamel-crm' ) );
        }
        /* translators: %d: form revision number. */
        if ( ! Schema::log( 'form', $id, 'revision_published', sprintf( __( 'Form revision %d published.', 'bfcamel-crm' ), $version ), array( 'revision_id'=>$revision_id, 'version'=>$version ), $user_id ) ) {
            return new \WP_Error( 'bfcamel_crm_form_update', __( 'The form could not be updated.', 'bfcamel-crm' ) );
        }
        return $revision_id;
    }

    public static function decode_schema( $revision ) { if(!$revision)return array();$decoded=json_decode((string)$revision->schema_json,true);return is_array($decoded)?$decoded:array(); }
    public static function decode_settings( $source ) { $json=is_object($source)&&isset($source->settings_json)?$source->settings_json:'';$decoded=json_decode((string)$json,true);return wp_parse_args(is_array($decoded)?$decoded:array(),self::default_settings()); }

    public static function default_schema() {
        return array(
            array('name'=>'contact_name','type'=>'text','label'=>__( 'Name', 'bfcamel-crm' ),'required'=>true,'width'=>'50','placeholder'=>__( 'How should we address you?', 'bfcamel-crm' ),'mapping'=>'contact.name','custom_key'=>'','css_class'=>'','options'=>array()),
            array('name'=>'contact_phone','type'=>'tel','label'=>__( 'Phone', 'bfcamel-crm' ),'required'=>false,'width'=>'50','placeholder'=>'+1 555 000 0000','mapping'=>'contact.phone','custom_key'=>'','css_class'=>'','options'=>array()),
            array('name'=>'contact_email','type'=>'email','label'=>__( 'Email', 'bfcamel-crm' ),'required'=>false,'width'=>'50','placeholder'=>'you@example.com','mapping'=>'contact.email','custom_key'=>'','css_class'=>'','options'=>array()),
            array('name'=>'message','type'=>'textarea','label'=>__( 'Message', 'bfcamel-crm' ),'required'=>false,'width'=>'100','placeholder'=>'','mapping'=>'submission_only','custom_key'=>'','css_class'=>'','options'=>array()),
            array('name'=>'consent_personal_data','type'=>'consent_personal_data','label'=>__( 'I consent to {personal_data_consent} and confirm that I have read the {privacy_policy}.', 'bfcamel-crm' ),'required'=>true,'width'=>'100','placeholder'=>'','mapping'=>'submission_only','custom_key'=>'','css_class'=>'','options'=>array()),
            array('name'=>'consent_marketing','type'=>'consent_marketing','label'=>__( 'I consent to receive informational and marketing messages under the {marketing_consent}.', 'bfcamel-crm' ),'required'=>false,'width'=>'100','placeholder'=>'','mapping'=>'submission_only','custom_key'=>'','css_class'=>'','options'=>array()),
        );
    }

    public static function default_settings() {
        return array(
            'purpose_volunteer'=>'','purpose_animal'=>'','purpose_notice'=>'','style_mode'=>'default','columns'=>'2','primary_color'=>'#18434e','text_color'=>'#243b40','field_bg'=>'#faf7f6','border_color'=>'#e4dad8','button_color'=>'#18434e','button_text'=>'#ffffff','border_radius'=>'12','custom_class'=>'','submit_label'=>__( 'Submit', 'bfcamel-crm' ),'success_message'=>__( 'Thank you. Your message has been received.', 'bfcamel-crm' ),'error_message'=>__( 'Please check the form and try again.', 'bfcamel-crm' ),
            'default_status'=>WorkflowService::default_status(),'default_priority'=>WorkflowService::default_priority(),
        );
    }

    public static function sanitize_schema( $schema, $validate_consents = true ) {
        if(!is_array($schema))return new \WP_Error('bfcamel_crm_schema_invalid',__( 'The form schema is invalid.', 'bfcamel-crm' ));
        $allowed_types=array('text','email','tel','number','date','textarea','select','radio','checkbox','hidden','consent_personal_data','consent_marketing','html');
        $allowed_mappings=array('submission_only','contact.name','contact.email','contact.phone','contact.organization','contact.custom');$allowed_widths=array('100','50','33','25');$result=array();$names=array();
        foreach($schema as $field){if(!is_array($field))continue;$type=sanitize_key($field['type']??'text');if(!in_array($type,$allowed_types,true))$type='text';$name=sanitize_key($field['name']??'');
            if('html'===$type){if(''===$name)$name='content_'.wp_generate_password(8,false,false);}elseif(''===$name)return new \WP_Error('bfcamel_crm_field_name',__( 'Every form field needs a unique field key.', 'bfcamel-crm' ));
            if(isset($names[$name])) {
                /* translators: %s: duplicate form field key. */
                return new \WP_Error('bfcamel_crm_field_duplicate',sprintf(__( 'Duplicate field key: %s.', 'bfcamel-crm' ),$name));
            }
            $names[$name]=true;
            $mapping=sanitize_text_field($field['mapping']??'submission_only');if(!in_array($mapping,$allowed_mappings,true))$mapping='submission_only';$width=sanitize_text_field($field['width']??'100');if(!in_array($width,$allowed_widths,true))$width='100';
            $options=array();foreach((array)($field['options']??array()) as $option){$option=sanitize_text_field($option);if(''!==$option)$options[]=$option;}
            $label='html'===$type?wp_kses_post($field['label']??''):sanitize_textarea_field($field['label']??'');
            $classes=array_filter(array_map('sanitize_html_class',preg_split('/\s+/',(string)($field['css_class']??''))));
            $result[]=array('name'=>$name,'type'=>$type,'label'=>$label,'required'=>!empty($field['required']),'width'=>$width,'placeholder'=>sanitize_text_field($field['placeholder']??''),'mapping'=>$mapping,'custom_key'=>sanitize_key($field['custom_key']??''),'css_class'=>implode(' ',$classes),'options'=>$options);
        }
        $policy = $validate_consents ? self::validate_consents( $result ) : true;
        return is_wp_error( $policy ) ? $policy : $result;
    }

    public static function validate_consents( $schema ) {
        $types = array_column( $schema, 'type' );
        if ( 1 !== count( array_keys( $types, 'consent_personal_data', true ) ) ||
            count( array_keys( $types, 'consent_marketing', true ) ) > 1 ) {
            return new \WP_Error( 'invalid_consent_schema', 'Добавьте одно обязательное согласие на обработку данных и не более одного согласия на рассылку.' );
        }
        foreach ( $schema as $field ) {
            if ( ( 'consent_personal_data' === $field['type'] && empty( $field['required'] ) ) ||
                ( 'consent_marketing' === $field['type'] && ! empty( $field['required'] ) ) ) {
                return new \WP_Error( 'invalid_consent_schema', 'Согласие на обработку данных обязательно. Согласие на рассылку добровольно.' );
            }
        }
        return true;
    }

    public static function sanitize_settings( $settings ) {
        $defaults=self::default_settings();$settings=wp_parse_args(is_array($settings)?$settings:array(),$defaults);$mode=sanitize_key($settings['style_mode']);if('unstyled'===$mode)$mode='theme';if(!in_array($mode,array('theme','default','custom'),true))$mode='default';
        $columns=in_array((string)$settings['columns'],array('1','2'),true)?(string)$settings['columns']:'2';$radius=min(60,max(0,absint($settings['border_radius'])));$status=sanitize_key($settings['default_status']);$priority=sanitize_key($settings['default_priority']);
        if(!WorkflowService::is_valid('status',$status))$status=WorkflowService::default_status();if(!WorkflowService::is_valid('priority',$priority))$priority=WorkflowService::default_priority();
        $clean = array('purpose_volunteer'=>sanitize_text_field($settings['purpose_volunteer']),'purpose_animal'=>sanitize_text_field($settings['purpose_animal']),'purpose_notice'=>sanitize_text_field($settings['purpose_notice']),'style_mode'=>$mode,'columns'=>$columns,'primary_color'=>sanitize_hex_color($settings['primary_color'])?:$defaults['primary_color'],'text_color'=>sanitize_hex_color($settings['text_color'])?:$defaults['text_color'],'field_bg'=>sanitize_hex_color($settings['field_bg'])?:$defaults['field_bg'],'border_color'=>sanitize_hex_color($settings['border_color'])?:$defaults['border_color'],'button_color'=>sanitize_hex_color($settings['button_color'])?:$defaults['button_color'],'button_text'=>sanitize_hex_color($settings['button_text'])?:$defaults['button_text'],'border_radius'=>(string)$radius,'custom_class'=>sanitize_html_class($settings['custom_class']),'submit_label'=>sanitize_text_field($settings['submit_label']),'success_message'=>sanitize_text_field($settings['success_message']),'error_message'=>sanitize_text_field($settings['error_message']),'default_status'=>$status,'default_priority'=>$priority);
        foreach ( array( 'display_title_field', 'display_excerpt_field' ) as $key ) {
            if ( array_key_exists( $key, $settings ) ) {
                $clean[ $key ] = sanitize_key( $settings[ $key ] );
            }
        }
        return $clean;
    }

    private static function rollback_error( $code, $message ) {
        global $wpdb;
        $database_error = $wpdb->last_error;
        Schema::rollback();
        if ( $database_error ) $message .= ' ' . sanitize_text_field( $database_error );
        return new \WP_Error( $code, $message );
    }

    public static function clear_form_cache( $id, $slug = '', $old_slug = '' ) {
        wp_cache_delete( 'forms:all:0', self::CACHE_GROUP );
        wp_cache_delete( 'forms:all:1', self::CACHE_GROUP );
        wp_cache_delete( 'form:id:' . absint( $id ), self::CACHE_GROUP );
        foreach ( array_unique( array_filter( array( sanitize_title( $slug ), sanitize_title( $old_slug ) ) ) ) as $cached_slug ) {
            wp_cache_delete( 'form:slug:' . $cached_slug, self::CACHE_GROUP );
        }
    }
}
