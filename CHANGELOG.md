# Changelog

## 0.7.0

- Keep a working copy of each form, preview it with the public renderer and publish it separately. Preserve existing shortcodes and published revisions.
- Let form editors choose the title and summary fields of new submissions. Show field errors in context and preserve compatible answers when a form changes.
- Schedule one next action per submission, track due dates and overdue requests, and show the work in the inbox and card. Keep workflow changes, permissions and data erasure consistent.

## 0.6.4

- Open configured legal-document URLs in public forms while retaining immutable text snapshots for consent evidence; use the archive only when no URL is configured.
- Redesign the personal-data register with purpose guidance, responsive tables, clear empty states and separate purpose/erasure forms.
- Open all submissions by default, order every view by received date descending and highlight the configured initial workflow status, including after inline updates.

## 0.6.3

- Restore administrator access to the privacy register and workflow settings.
- Include the Russian translation in the installable ZIP and translate system status labels.

## 0.6.2

- Separate role permissions for exporting contacts and submissions.
- Select columns before downloading a filtered CSV or XLSX. Contact records support staff-assigned workflow stages.

## Unreleased
- Make the attention inbox the CRM landing page, with three views, collapsed secondary controls and large request/contact links.
- Add desktop submission previews, mobile full-card navigation, preserved list context and atomic take/complete actions.
- Add per-user read state, shared urgent acknowledgement, WordPress toolbar/menu badges, browser notifications and optional sound.
- Add opt-in email, ordinary-request digests, urgent Telegram delivery, retries and one reminder for unclaimed urgent requests.
- Add schema version 7 with two notification-only tables; all pre-existing CRM tables and records are retained without backfill or historical alerts.

- Preserve existing CRM tables and immutable form revisions without rewriting their records.
- Keep public submissions for review when they introduce an unverified identifier for an existing contact. Exact matches link read-only; new public consent evidence does not overwrite an existing contact's consent status.
- Hold contact identifier locks through commit or rollback, including manual contact creation and editing.
- Include detached, conflicting and submission-only email payloads in paged privacy export and erasure, with submission-linked evidence cleanup.
- Restore retained role permissions on reinstallation and isolate form answers from reserved request parameters while accepting already-rendered legacy forms.
- Serialize per-IP rate-limit checks independently of User-Agent.
- Add real WordPress/MySQL upgrade, preservation, public-submission and concurrency regression tests.
- Build ZIP archives and publish releases only through explicit manual workflow inputs; ordinary merges run validation only.

## 0.5.6

### WordPress.org review compliance
- Removed the legacy three-letter compatibility shortcode so every public shortcode uses the unique `bfcamel` prefix required by the directory review guidance.
- Limited database-upgrade failure notices to BfCamel CRM screens and added clear recovery instructions for administrators.
- Kept the reviewed Russian source catalog in the repository while excluding PO and MO files from installable packages so WordPress.org can deliver translations as language packs.
- Added release guards that reject bundled PO/MO files and preserve the translation template in the published ZIP.

## 0.5.5

### Contact data and reliability
- Added first-class `city` and `social_page` CRM mappings while keeping form field keys stable across mapping changes.
- Added city and social-page fields to manual contact creation and editing, contact search, contact history and CSV/XLSX exports.
- Preserved every unique social profile collected across repeat submissions instead of overwriting the previous value.
- Rebuilt the contact detail layout in server-rendered PHP with all email addresses, phone numbers, social pages and additional fields clearly separated.
- Removed the JavaScript-only data patch used by 0.5.4 so these features remain available when scripts are delayed or disabled.

### Administration
- Refreshed the CRM interface with unified brand-styled controls, clearer panels, improved tables, responsive contact-data cards and accessible focus states.
- Added nonce-protected permanent deletion for contacts and submissions with explicit confirmation and transactional cleanup.
- Added permanent deletion for archived forms that have no submissions; forms with submission history remain protected.
- Added an explanation in the form builder that the field key is a stable submission identifier and does not change with CRM mapping.

### Localization and performance
- Batched custom-field loading for exports and made the city and social-page columns consistently available.
- Completed Russian translations for the new contact fields, deletion workflow and interface text.
- Excluded Git worktree metadata from installable ZIP packages as well as regular checkout metadata.

## 0.5.4

### Localization
- Added Russian display labels for the `city` and `social_page` CRM mappings without changing their stable technical keys.

### Administration
- Added an initial visual refresh and standardized CRM action-button styling.
- Added permanent form deletion with cleanup of linked submissions and workflow rules.

## 0.5.3

### Contact data
- Displayed all known email addresses and phone numbers on the contact detail screen instead of showing only the primary identifier.
- Added CRM mappings for `city` and `social_page` without adding either field to the default starter form.
- Treated `city` as a single-value contact field and aggregated multiple `social_page` values from linked submissions.
- Showed the city in the contacts list and rendered city, social pages and remaining custom fields more clearly on the contact page.

### Export
- Included city, social pages and all remaining custom contact fields in CSV and XLSX contact exports.
- Kept all known contact email addresses and phone numbers in exported contact data.

### Data management
- Added permanent deletion actions for contacts and submissions with permission and nonce checks plus explicit confirmation.
- Preserved submissions when deleting a contact and preserved the linked contact when deleting an individual submission.

## 0.5.2

### WordPress Plugin Check compliance
- Normalized and sanitized request data at a single controller boundary, with nonce checks retained in every state-changing handler.
- Replaced interpolated table names with WordPress `%i` identifier placeholders and allowlisted every plugin table name.
- Added precise, documented PHPCS exceptions for intentional direct access to plugin-owned CRM tables and schema operations.
- Added object caching and explicit cache invalidation for forms, immutable form revisions, contacts and the tag catalog.
- Rebuilt frontend return URLs from the trusted WordPress home URL instead of the request host header.
- Removed manual translation loading in favor of WordPress just-in-time text-domain loading.
- Scoped uninstall variables inside a prefixed function and kept database removal opt-in and allowlisted.
- Made WordPress Plugin Check warnings fail the release gate.

### Included interface fixes
- Includes the 0.5.1 terminology, dashboard-button and status-badge refinements.

## 0.5.1

### Interface polish
- Renamed the ambiguous workflow menu item from “Configuration” to “Workflow”.
- Standardized the Russian interface term for submissions as “Заявки”.
- Made the dashboard “Add contact” and “Add form” actions equal in size and interaction style.
- Removed the colored left inset from status badges while preserving their compact pill shape.

## 0.5.0

### Security and privacy
- Changed role defaults to least privilege and migrated unsafe legacy all-access matrices.
- Rebuilt personal-data export and erasure with batches, consent history, activity metadata and failure-aware transactions.
- Added independent controls for IP, source URL and browser-information storage.
- Added an advisory identifier lock to prevent duplicate contacts during concurrent submissions.

### Consent and forms
- Legal-document links are now optional and never hide consent fields or block data collection.
- Consent evidence includes the displayed field text and whether documents were configured.
- Added explicit administrator acknowledgement for operation without legal-document links.
- Blocked form rendering and submission while the database schema is incomplete.

### Administration
- Consolidated the legacy layered CSS and JavaScript assets.
- Added a responsive BfCamel CRM design system, improved empty states and accessible focus styles.
- Converted tag deletion and form archive/restore actions to nonce-protected POST requests.
- Completed localization of the new PHP and JavaScript interface strings.

### Distribution
- Removed the GitHub Update URI so WordPress.org can provide updates.
- Expanded `readme.txt` for the plugin directory and cleaned the installable package.
- Added the official WordPress Plugin Check action to the release gate.
- Gated release publication on successful validation, Plugin Check and package jobs for the merged `main` commit.

## 0.4.1

### Fixed
- Restored a green smoke-test path by loading `WorkflowService` from its canonical PSR-4-style location and removing the misplaced bridge file.
- Made built-in workflow status and priority names follow the active WordPress user locale instead of the locale used during installation.
- Made dashboard cards, submission quick views and fallbacks use configured status and priority slugs; review links no longer duplicate the default status or point to a disabled value.
- Applied configured workflow colors to admin badges and constrained custom slugs to their database column sizes.
- Guaranteed at least one enabled default status and priority.
- Applied the form editor's one-column setting and removed the hard-coded English CSS-first label.
- Preserved disabled historical status and priority values when an existing submission is edited.
- Rejected incomplete bulk updates instead of reporting them as successful.
- Checked archive, restore and tag deletion failures instead of silently redirecting.

### Reliability
- Wrapped form revision publishing, public submission/contact/consent capture and tag catalog changes in database transactions.
- Made contact synchronization report identifier, custom-field and activity-log write failures.
- Gated release packaging and publication on PHP 7.4/8.1/8.3 syntax checks, smoke tests, duplicate-load regression checks and JavaScript syntax checks.
- Added changelog-backed GitHub release notes alongside the two installable ZIP assets.

## 0.4.0

### Added
- Custom CRM workflow engine.
- Configurable submission statuses and priorities.
- Priority automation rules based on form fields.
- Shared tag catalog for submissions and contacts.
- CSS-first form layout mode with stable selectors.
- Configurable CRM settings screens.

### Improved
- Better control over form styling and page-builder integration.
- Safer handling of duplicate plugin installations.
- Expanded internal CRM management capabilities.

### Notes
- This release continues the migration from the initial form storage implementation into a configurable CRM engine.

