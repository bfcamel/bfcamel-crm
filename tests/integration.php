<?php
// Run with wp eval-file after replacing 0.5.6 sources in the same isolated installation.
use BfCamel\CRM\Database\Schema;
use BfCamel\CRM\Forms\Repository;
use BfCamel\CRM\Forms\Renderer;
use BfCamel\CRM\Forms\SubmissionHandler;
use BfCamel\CRM\CRM\ContactService;
use BfCamel\CRM\Consent\ConsentService;
use BfCamel\CRM\Privacy\Privacy;
use BfCamel\CRM\Access\RoleManager;
define( 'BFCAMEL_CRM_TEST_HELPERS_ONLY', true );
require __DIR__ . '/integration-seed.php';
global $wpdb;
wp_set_current_user( 1 );
$fixture = get_option( 'bfcamel_crm_test_fixture' );
crm_assert( get_option( 'bfcamel_crm_test_snapshot' ) === crm_snapshot(), 'loading fixed code preserves every legacy CRM row byte-for-byte' );
\BfCamel\CRM\Plugin::instance()->upgrade();
crm_assert( get_option( 'bfcamel_crm_test_snapshot' ) === crm_snapshot(), 'upgrade preserves all submissions, revisions, identifiers, notes and evidence' );
crm_assert( Schema::VERSION === get_option( Schema::OPTION ), 'additive schema preserves original data' );

// Retained data and permissions survive a real uninstall/reinstall lifecycle.
update_option( 'bfcamel_crm_settings', array( 'delete_data_on_uninstall' => false ) );
define( 'WP_UNINSTALL_PLUGIN', 'bfcamel-crm/bfcamel-crm.php' );
require dirname( __DIR__ ) . '/uninstall.php';
RoleManager::ensure_roles();
wp_set_current_user( 0 ); wp_set_current_user( 1 );
crm_assert( current_user_can( 'bfcamel_crm_access' ) && current_user_can( 'bfcamel_crm_manage_settings' ), 'CRM access restored after keep-data uninstall' );
crm_assert( get_option( 'bfcamel_crm_test_snapshot' ) === crm_snapshot(), 'keep-data lifecycle preserves every CRM row' );

function crm_worker_start( $request ) {
    $process = proc_open( array( PHP_BINARY, __DIR__ . '/public-submit.php' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ), $pipes );
    fwrite( $pipes[0], json_encode( $request ) ); fclose( $pipes[0] );
    return array( $process, $pipes );
}
function crm_worker_end( $worker ) {
    list( $process, $pipes ) = $worker;
    $out = stream_get_contents( $pipes[1] ); $err = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] ); fclose( $pipes[2] );
    crm_assert( 0 === proc_close( $process ), 'public worker finished: ' . $err );
    return $out;
}
$docs = array();
foreach ( array( 'privacy_policy', 'personal_data_consent', 'marketing_consent' ) as $kind ) {
    $doc = array( 'title' => $kind, 'url' => home_url( '/' . $kind ) );
    $doc['archive_id'] = \BfCamel\CRM\Consent\DocumentArchive::publish( $doc, 'Integration fixture ' . $kind );
    $docs[ $kind ] = $doc;
}
update_option( 'bfcamel_crm_legal_documents', $docs, false );
$form = Repository::get( $fixture['form_id'] );
// Public links use the formatted document URL without changing archived evidence.
$legalize = new ReflectionMethod( Renderer::class, 'legalize_label' );
if ( PHP_VERSION_ID < 80100 ) $legalize->setAccessible( true );
foreach ( $docs as $kind => $doc ) {
    $label = $legalize->invoke( Renderer::instance(), '{' . $kind . '}' );
    crm_assert( false !== strpos( $label, 'href="' . esc_url( $doc['url'] ) . '"' ) && false === strpos( $label, 'bfcamel_crm_document' ), 'public ' . $kind . ' link prefers configured URL' );
    $entry = get_option( 'bfcamel_crm_document_' . $doc['archive_id'] );
    crm_assert( 'Integration fixture ' . $kind === $entry['body'], 'public link retains immutable ' . $kind . ' text' );
}
$without_url = $docs;
$without_url['privacy_policy']['url'] = '';
update_option( 'bfcamel_crm_legal_documents', $without_url, false );
crm_assert( false !== strpos( $legalize->invoke( Renderer::instance(), '{privacy_policy}' ), 'bfcamel_crm_document' ), 'unconfigured URL falls back to archived document' );
update_option( 'bfcamel_crm_legal_documents', $docs, false );
$victim_before = wp_json_encode( array( ContactService::get_emails( $fixture['victim'] ), ContactService::get_phones( $fixture['victim'] ), ContactService::get_custom_fields( $fixture['victim'] ), ConsentService::current_statuses( $fixture['victim'] ) ) );
$request = array( 'form_id' => $form->id, 'revision_id' => $form->current_revision_id, 'ip' => '198.51.100.1', 'fields' => array( 'name' => 'Changed name', 'email' => 'attacker@example.test', 'phone' => '79990000000', 'city' => 'Attacker city', 'consent' => '1', 'action' => 'user-selected-action', 'choices' => array( 'Two' ) ) );
$request['token'] = wp_generate_uuid4();
$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) );
crm_worker_end( crm_worker_start( $request ) );
$last = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Schema::table( 'submissions' ) ) );
crm_assert( $count + 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) ), 'conflicting request is saved, never lost' );
crm_assert( 'conflict' === $last->contact_sync_status && 0 === (int) $last->contact_id, 'unverified extra identifier goes to review' );
$payload = json_decode( $last->payload_json, true );
crm_assert( 'user-selected-action' === $payload['action'] && array( 'Two' ) === $payload['choices'], 'namespaced reserved field and checkbox data preserved' );
crm_assert( array() === ContactService::find_contact_ids_by_email_value( 'attacker@example.test' ), 'attacker email never added to victim identity' );
crm_assert( $victim_before === wp_json_encode( array( ContactService::get_emails( $fixture['victim'] ), ContactService::get_phones( $fixture['victim'] ), ContactService::get_custom_fields( $fixture['victim'] ), ConsentService::current_statuses( $fixture['victim'] ) ) ), 'public conflict cannot change original contact or consent' );

$request['ip'] = '198.51.100.20';
crm_worker_end( crm_worker_start( $request ) );
crm_assert( $count + 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) ), 'retry from another IP creates no duplicate' );
$request['token'] = wp_generate_uuid4();
$request['ip'] = '198.51.100.2';
$request['fields']['email'] = 'victim@example.test';
crm_worker_end( crm_worker_start( $request ) );
$last = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Schema::table( 'submissions' ) ) );
crm_assert( 'linked' === $last->contact_sync_status && (int) $fixture['victim'] === (int) $last->contact_id, 'known identifiers still link legitimate repeat submissions' );
$expected = json_decode( $victim_before, true );
$expected[3]['personal_data'] = 'granted';
crm_assert( wp_json_encode( $expected ) === wp_json_encode( array( ContactService::get_emails( $fixture['victim'] ), ContactService::get_phones( $fixture['victim'] ), ContactService::get_custom_fields( $fixture['victim'] ), ConsentService::current_statuses( $fixture['victim'] ) ) ), 'linked submission updates only the per-submission consent' );
$request['token'] = wp_generate_uuid4();
$request['ip'] = '198.51.100.3'; $request['legacy'] = true; unset( $request['fields']['action'] );
crm_worker_end( crm_worker_start( $request ) );
crm_assert( $count + 3 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) ), 'already-rendered legacy forms continue saving submissions' );

$_SERVER['REMOTE_ADDR'] = '198.51.100.99'; $_SERVER['HTTP_USER_AGENT'] = 'First agent';
$limiter = new ReflectionMethod( SubmissionHandler::class, 'is_rate_limited' ); $limiter->setAccessible( true );
crm_assert( false === $limiter->invoke( SubmissionHandler::instance(), $form->id ), 'first request passes rate limit' );
$_SERVER['HTTP_USER_AGENT'] = 'Rotated agent';
crm_assert( true === $limiter->invoke( SubmissionHandler::instance(), $form->id ), 'User-Agent rotation cannot reset rate limit' );

$workers = array();
for ( $i = 0; $i < 4; $i++ ) $workers[] = crm_worker_start( array( 'mode' => 'contact' ) );
foreach ( $workers as $worker ) crm_worker_end( $worker );
crm_assert( 1 === count( ContactService::find_contact_ids_by_email_value( 'concurrent@example.test' ) ), 'parallel MySQL transactions create exactly one identity' );

function crm_export_all( $email ) {
    $all = array();
    for ( $page = 1; $page < 100; $page++ ) {
        $result = Privacy::instance()->export_personal_data( $email, $page );
        crm_assert( ! is_wp_error( $result ), 'privacy export batch succeeds' );
        $all = array_merge( $all, $result['data'] );
        if ( $result['done'] ) return $all;
    }
    throw new RuntimeException( 'Privacy exporter did not terminate.' );
}
$orphan_data = crm_export_all( 'orphan@example.test' );
$orphan_items = array_filter( $orphan_data, static function( $item ) { return 'bfcamel-crm-submissions' === $item['group_id']; } );
crm_assert( 53 === count( $orphan_items ), 'all detached/conflict submissions exported across three batches' );
crm_assert( false !== strpos( wp_json_encode( $orphan_data ), 'Fixture browser' ), 'orphan consent and technical metadata included' );
crm_assert( false !== strpos( wp_json_encode( crm_export_all( 'standalone@example.test' ) ), 'Standalone' ), 'submission-only email discovered from original revision' );
crm_assert( false === strpos( wp_json_encode( crm_export_all( 'attacker@example.test' ) ), 'victim@example.test' ), 'attacker privacy request cannot export victim identity' );

$rows_before_erasure = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) );
for ( $page = 1; $page < 100; $page++ ) {
    $result = Privacy::instance()->erase_personal_data( 'orphan@example.test', $page );
    if ( $result['done'] ) break;
}
crm_assert( $page < 100, 'orphan erasure finishes across batches' );
crm_assert( $rows_before_erasure === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'submissions' ) ) ), 'explicit privacy erasure anonymizes records without deleting submissions' );
foreach ( $fixture['ids'] as $index => $id ) {
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( 'submissions' ), $id ) );
    $payload = json_decode( $row->payload_json, true );
    if ( 0 === $index % 2 ) {
        crm_assert( '' === $payload['email'] && '' === $row->source_ip && '' === $row->user_agent, 'matched orphan payload scrubbed' );
        crm_assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE submission_id=%d AND (source_ip<>'' OR user_agent<>'')", Schema::table( 'consent_events' ), $id ) ), 'detached evidence metadata scrubbed' );
        crm_assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type='submission' AND entity_id=%d", Schema::table( 'notes' ), $id ) ), 'matched orphan notes scrubbed' );
    } else {
        crm_assert( 'unrelated@example.test' === $payload['email'] && 'Fixture browser' === $row->user_agent, 'unrelated legacy submission unchanged' );
    }
}
crm_assert( 'Original city' === ContactService::get_custom_fields( $fixture['victim'] )['city'], 'existing victim details survive all operations' );
echo "WordPress/MySQL security and data-preservation integration tests passed.\n";

$id = $fixture['victim'];
$marketing_schema = array( array( 'name'=>'marketing', 'type'=>'consent_marketing' ), array( 'name'=>'phone', 'type'=>'tel' ) );
$grant = static function() use ( $id, $fixture, $form, $marketing_schema ) {
    crm_assert( ConsentService::capture_from_submission( $fixture['linked'], $id, $form->id, $form->current_revision_id, $marketing_schema, array( 'marketing'=>'1', 'phone'=>'79990000000' ), array() ), 'capture repeat consent' );
};
$grant();
$pending = ConsentService::latest_marketing( $id );
crm_assert( 'pending' === $pending->status, 'repeat submission cannot undo withdrawal' );
$_POST['marketing_event'] = $pending->id;
crm_assert( ConsentService::record_manual( $id, 'marketing', 'revoked', 1, '', 'New withdrawal' ), 'record intervening withdrawal' );
crm_assert( ! ConsentService::record_manual( $id, 'marketing', 'granted', 1, '', 'Verification' ), 'stale confirmation rejected' );
$grant();
$_POST['marketing_event'] = ConsentService::latest_marketing( $id )->id;
crm_assert( ConsentService::record_manual( $id, 'marketing', 'granted', 1, '', 'Confirmed by telephone' ), 'current request confirmed' );

$test_role = get_role( 'subscriber' );
$test_role->add_cap( 'bfcamel_crm_export_contacts' );
crm_assert( $test_role->has_cap( 'bfcamel_crm_export_contacts' ) && ! $test_role->has_cap( 'bfcamel_crm_export_submissions' ), 'contact export permission does not grant submission export' );
$test_role->remove_cap( 'bfcamel_crm_export_contacts' );
$contacts_export = new ReflectionMethod( \BfCamel\CRM\Export\Exporter::class, 'contacts' );
$contacts_export->setAccessible( true );
list( $headers, $rows, $keys ) = $contacts_export->invoke( null, array( 'ids' => array( $id ) ) );
crm_assert( count( $headers ) === count( $keys ) && count( $rows ) === 1 && (int) $rows[0][array_search( 'id', $keys, true )] === (int) $id, 'selected contact export has matching stable column keys' );
crm_assert( ! ContactService::query( array( 'stage' => 'Absent stage' ) )['rows'], 'a nonmatching staff stage never broadens the selection' );

$empty_id = $fixture['published_empty'];
$original = Repository::get( $empty_id );
$base = (int) $original->current_revision_id;
crm_assert( 'publish' === $original->status && $fixture['published_empty_revision'] === $base, 'upgrade keeps the active version of a form without submissions' );
crm_assert( $empty_id === (int) Repository::get_by_slug( 'published-without-submissions' )->id, 'existing slug still resolves after upgrade' );
crm_assert( 0 === \BfCamel\CRM\CRM\SubmissionService::query( array( 'form_id' => $empty_id ) )['total'], 'upgrade creates no submissions for an empty form' );
crm_assert( ! \BfCamel\CRM\Forms\DraftRepository::get( $empty_id ), 'published form has no working copy until edited' );
$original_revision = Repository::current_revision( $original );
$edit_schema = Repository::decode_schema( $original_revision );
$draft_settings = Repository::decode_settings( $original_revision );
$draft_settings['display_title_field'] = 'name';
$draft_settings['display_excerpt_field'] = 'name';
$drafts = \BfCamel\CRM\Forms\DraftRepository::class;
crm_assert( $empty_id === $drafts::save( $empty_id, 'Draft edit', 'changed-slug', $edit_schema, $draft_settings, 1, $base, '' ), 'save a separate working copy' );
$draft = $drafts::get( $empty_id );
crm_assert( $base === (int) Repository::get( $empty_id )->current_revision_id && $original->name === Repository::get( $empty_id )->name, 'saving a draft leaves published identity and version intact' );
crm_assert( is_wp_error( $drafts::save( $empty_id, 'Stale', $original->slug, $edit_schema, $draft_settings, 1, $base, '' ) ), 'stale editor cannot replace a newer draft' );
crm_assert( $empty_id === $drafts::publish( $empty_id, 1, $base, $draft->edit_token ), 'publish a saved and valid draft' );
$published = Repository::get( $empty_id );
$published_revision = Repository::current_revision( $published );
crm_assert( $base !== (int) $published->current_revision_id && $original->slug === $published->slug && ! $drafts::get( $empty_id ), 'publish advances the revision and keeps the existing shortcode slug' );
crm_assert( $original_revision->schema_json === Repository::get_revision( $base )->schema_json, 'previous revision is immutable' );
crm_assert( is_wp_error( $drafts::publish( $empty_id, 1, $base, $draft->edit_token ) ) && count( Repository::revisions( $empty_id ) ) === 2, 'replayed publication creates no extra revision' );

$draft_id = $drafts::save( 0, 'Unpublished fixture', 'unpublished-fixture', $edit_schema, array(), 1, 0, '' );
$unpublished = Repository::get( $draft_id );
crm_assert( 'draft' === $unpublished->status && 0 === (int) $unpublished->current_revision_id, 'a new working copy has no public revision' );
crm_assert( false === Repository::restore( $draft_id, 1 ), 'legacy restore cannot publish an unpublished draft' );
crm_assert( true === $drafts::discard( $draft_id, 0, $drafts::get( $draft_id )->edit_token ) && ! Repository::get( $draft_id ), 'discarding an unpublished draft frees its slug' );

$submissions = \BfCamel\CRM\CRM\SubmissionService::class;
$next_id = crm_insert_submission( $published, 0, array( 'name' => 'Title from configured field', 'email' => 'action-test@example.test' ) );
crm_assert( 'Title from configured field' === $submissions::summary( $submissions::get( $next_id ) )['title'], 'saved revision defines the submission title' );
crm_assert( true === $submissions::claim( $next_id, 1 ) && 'needs_review' === $submissions::get( $next_id )->status, 'taking ownership preserves contact review' );
crm_assert( is_wp_error( $submissions::update_next_action( $next_id, 1, 0, 'save', 'Call', '2026-02-30' ) ), 'reject impossible calendar dates' );
crm_assert( true === $submissions::update_next_action( $next_id, 1, 0, 'save', 'Call the contact', '2000-02-28' ), 'schedule a next action' );
crm_assert( true === $submissions::update_next_action( $next_id, 1, 0, 'save', 'Call the contact', '2000-02-28' ), 'retrying the same edit is idempotent' );
crm_assert( is_wp_error( $submissions::update_next_action( $next_id, 1, 0, 'save', 'Stale task', '2000-02-29' ) ), 'reject an edit with an outdated action version' );
crm_assert( 1 === $submissions::query( array( 'form_id' => $empty_id, 'overdue' => '1' ) )['total'], 'overdue action is included in the due filter' );
crm_assert( is_wp_error( $submissions::complete( $next_id, 1 ) ), 'closing requires confirmation for the active action' );
$skipped = array();
$closed_status = \BfCamel\CRM\Notifications\Notifications::closed_statuses()[0];
crm_assert( 0 === $submissions::bulk_apply( array( $next_id ), 'status', $closed_status, 1, $skipped ) && array( $next_id ) === $skipped, 'bulk closing skips submissions with an active action' );
crm_assert( true === $submissions::complete( $next_id, 1, 1 ) && null === $submissions::get( $next_id )->next_action_due_on, 'confirmed closing clears the active action' );
