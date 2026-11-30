<?php
namespace BfCamel\CRM\Forms;

use BfCamel\CRM\Consent\ConsentService;
use BfCamel\CRM\CRM\WorkflowService;
use BfCamel\CRM\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DraftRepository {
    public static function get( $form_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d', Schema::table( 'form_drafts' ), $form_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Editors need the latest copy and token.
    }

    public static function ids() {
        global $wpdb;
        return array_map( 'absint', $wpdb->get_col( $wpdb->prepare( 'SELECT form_id FROM %i', Schema::table( 'form_drafts' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Used once on the forms list.
    }

    public static function save( $id, $name, $slug, $schema, $settings, $user_id, $base, $token ) {
        global $wpdb;
        $name = sanitize_text_field( $name );
        $slug = sanitize_title( $slug ?: $name );
        if ( '' === $name || '' === $slug ) {
            return new \WP_Error( 'form_name_required', __( 'Enter a name and valid slug for the form.', 'bfcamel-crm' ) );
        }
        $schema = Repository::sanitize_schema( $schema, false );
        if ( is_wp_error( $schema ) ) return $schema;
        $settings = Repository::sanitize_settings( $settings );
        if ( ! Schema::begin_transaction() ) return self::failure();

        $form = $id ? Repository::lock( $id ) : null;
        $draft = $form ? self::get( $id ) : null;
        if ( $id && ( ! self::matches( $form, $draft, $base, $token ) || ( $draft && (int) $draft->base_revision_id !== $base ) ) ) {
            return self::conflict();
        }
        $forms = Schema::table( 'forms' );
        $old_slug = $form ? $form->slug : '';
        if ( $base ) $slug = $old_slug;
        $now = current_time( 'mysql' );
        if ( ! $base ) {
            $duplicate = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug=%s AND id<>%d', $forms, $slug, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The forms unique index also handles simultaneous inserts.
            if ( $duplicate ) {
                Schema::rollback();
                return new \WP_Error( 'form_slug_exists', __( 'Another form already uses this slug.', 'bfcamel-crm' ) );
            }
            $values = array( 'name' => $name, 'slug' => $slug, 'updated_at' => $now );
            if ( $form ) {
                $ok = $wpdb->update( $forms, $values, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only unpublished forms can change slug.
            } else {
                $values += array( 'status' => 'draft', 'current_revision_id' => 0, 'settings_json' => '{}', 'created_by' => $user_id, 'created_at' => $now );
                $ok = $wpdb->insert( $forms, $values ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reserve the new form ID and slug.
                $id = (int) $wpdb->insert_id;
            }
            if ( false === $ok ) return self::failure();
        }
        $values = array(
            'form_id' => $id,
            'base_revision_id' => $base,
            'edit_token' => wp_generate_uuid4(),
            'name' => $name,
            'schema_json' => wp_json_encode( $schema ),
            'settings_json' => wp_json_encode( $settings ),
            'updated_by' => $user_id,
            'updated_at' => $now,
        );
        if ( ! $values['schema_json'] || ! $values['settings_json'] ) return self::failure();
        $table = Schema::table( 'form_drafts' );
        $ok = $draft
            ? $wpdb->update( $table, $values, array( 'form_id' => $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Protected by the parent form row lock.
            : $wpdb->insert( $table, $values ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The first working copy has one row per form.
        if ( ! $ok || ! Schema::commit() ) return self::failure();
        if ( ! $base ) Repository::clear_form_cache( $id, $slug, $old_slug );
        return $id;
    }

    public static function publish( $id, $user_id, $base, $token ) {
        global $wpdb;
        if ( ! Schema::begin_transaction() ) return self::failure();
        $form = Repository::lock( $id );
        $draft = $form ? self::get( $id ) : null;
        if ( ! $draft || ! self::matches( $form, $draft, $base, $token ) || (int) $draft->base_revision_id !== $base ) return self::conflict();
        if ( 'archived' === $form->status ) {
            Schema::rollback();
            return new \WP_Error( 'form_archived', __( 'Restore the form before publishing its draft.', 'bfcamel-crm' ) );
        }

        $schema = Repository::decode_schema( $draft );
        $settings = Repository::decode_settings( $draft );
        $valid = self::validate_publication( $id, $schema, $settings );
        if ( is_wp_error( $valid ) ) {
            Schema::rollback();
            return $valid;
        }
        $now = current_time( 'mysql' );
        $revision = Repository::publish_revision( $id, $schema, $settings, $user_id, $now );
        if ( is_wp_error( $revision ) ) {
            Schema::rollback();
            return $revision;
        }
        $updated = $wpdb->update( Schema::table( 'forms' ), array( 'name' => $draft->name, 'status' => 'publish', 'settings_json' => $draft->settings_json ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Advance public metadata in the same transaction as the revision.
        if ( false === $updated || false === self::delete( $id ) || ! Schema::commit() ) return self::failure();
        Repository::clear_form_cache( $id, $form->slug );
        return $id;
    }

    public static function discard( $id, $base, $token ) {
        global $wpdb;
        if ( ! Schema::begin_transaction() ) return self::failure();
        $form = Repository::lock( $id );
        $draft = $form ? self::get( $id ) : null;
        if ( ! $draft || ! self::matches( $form, $draft, $base, $token ) ) return self::conflict();
        $unpublished = 'draft' === $form->status && ! $base;
        if ( $unpublished ) {
            foreach ( array( 'form_revisions', 'submissions' ) as $table ) {
                $count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Schema::table( $table ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Refuse to remove a form with any published history.
                if ( '0' !== (string) $count ) return self::failure();
            }
            if ( 1 !== $wpdb->delete( Schema::table( 'forms' ), array( 'id' => $id ) ) ) return self::failure(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only the locked, never-published form.
        }
        if ( false === self::delete( $id ) || ! Schema::commit() ) return self::failure();
        if ( $unpublished ) Repository::clear_form_cache( $id, $form->slug );
        return $unpublished;
    }

    /** Remove the working copy while the caller holds the parent row lock. */
    public static function delete( $id ) {
        global $wpdb;
        return $wpdb->delete( Schema::table( 'form_drafts' ), array( 'form_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The caller controls the transaction.
    }

    private static function matches( $form, $draft, $base, $token ) {
        return $form && (int) $form->current_revision_id === $base && ( $draft->edit_token ?? '' ) === $token;
    }

    public static function display_types() {
        return array(
            'display_title_field' => array( 'text', 'select', 'radio' ),
            'display_excerpt_field' => array( 'text', 'textarea' ),
        );
    }

    private static function validate_publication( $id, $schema, $settings ) {
        $policy = Repository::validate_consents( $schema );
        if ( is_wp_error( $policy ) ) return $policy;
        $missing = ConsentService::missing_document_types();
        if ( ! in_array( 'consent_marketing', array_column( $schema, 'type' ), true ) ) {
            $missing = array_diff( $missing, array( 'marketing_consent' ) );
        }
        if ( $missing ) {
            return new \WP_Error( 'missing_documents', __( 'Publish the required document versions in CRM settings first.', 'bfcamel-crm' ) );
        }
        $fields = array_column( $schema, null, 'name' );
        foreach ( self::display_types() as $key => $types ) {
            $field = $settings[ $key ] ?? '';
            if ( $field && ! in_array( $fields[ $field ]['type'] ?? '', $types, true ) ) {
                return new \WP_Error( 'invalid_display_field', __( 'Choose a supported field for the submission title and summary.', 'bfcamel-crm' ) );
            }
        }
        foreach ( WorkflowService::rules() as $rule ) {
            if ( empty( $rule['enabled'] ) || (int) $rule['form_id'] !== $id ) continue;
            $field = $fields[ $rule['field'] ] ?? array();
            $checks_value = in_array( $rule['operator'], array( 'equals', 'not_equals' ), true );
            if ( ! $field || ( $checks_value && in_array( $field['type'], array( 'radio', 'checkbox', 'select' ), true ) && ! in_array( $rule['value'], $field['options'], true ) ) ) {
                return new \WP_Error( 'invalid_priority_rule', __( 'Update the priority rules that use a removed field or option.', 'bfcamel-crm' ) );
            }
        }
        foreach ( array( 'purpose_volunteer', 'purpose_animal', 'purpose_notice' ) as $key ) {
            if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] || '*' === $settings[ $key ] ) continue;
            list( $name, $value ) = array_pad( explode( '=', $settings[ $key ], 2 ), 2, '' );
            $field = $fields[ trim( $name ) ] ?? array();
            if ( ! $field || '' === trim( $value ) || ( in_array( $field['type'], array( 'radio', 'checkbox', 'select' ), true ) && ! in_array( trim( $value ), $field['options'], true ) ) ) {
                return new \WP_Error( 'invalid_privacy_purpose', __( 'Update the privacy purposes that use a removed field or option.', 'bfcamel-crm' ) );
            }
        }
        return true;
    }

    private static function conflict() {
        Schema::rollback();
        return new \WP_Error( 'form_draft_conflict', __( 'The form changed in another editor. Open the latest version and apply your changes again.', 'bfcamel-crm' ) );
    }

    private static function failure() {
        Schema::rollback();
        return new \WP_Error( 'form_draft_failed', __( 'The form draft could not be changed.', 'bfcamel-crm' ) );
    }
}
