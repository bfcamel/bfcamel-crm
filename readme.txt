=== BfCamel CRM ===
Contributors: bfcamel
Tags: crm, forms, contacts, consent, submissions
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build forms and manage submissions, contacts, workflow, consent evidence and privacy requests inside WordPress.

== Description ==

BfCamel CRM combines a native WordPress form builder with a lightweight contact and submission workspace.

Create forms without an external form service, publish immutable revisions, map submitted fields to CRM contacts, assign submissions, use configurable statuses and priorities, maintain internal notes and export selected data.

= Core features =

* Native form builder with responsive field widths.
* Shortcodes by form ID or slug.
* Immutable published form revisions.
* Contact matching by normalized email and phone.
* Dedicated city and social-page contact fields with stable form-to-CRM mapping.
* Configurable submission statuses and priorities.
* Responsible-user assignment and shared tags.
* Internal contact and submission notes.
* Personal-data and marketing consent events.
* Optional legal document links and version snapshots.
* CSV and XLSX exports with spreadsheet formula-injection protection.
* WordPress Personal Data Exporter and Eraser integration.
* Per-role CRM permissions.
* Translation-ready interface with Russian translations prepared for WordPress.org language packs.
* No telemetry and no required external service.

= Legal documents and consent =

Document URLs are optional. Forms continue to work when URLs are not configured. Consent evidence records the text displayed to the visitor and whether document links were available at submission time.

BfCamel CRM provides technical tools for recording form choices. It does not provide legal advice and does not by itself guarantee compliance with any particular law. The site owner is responsible for the legal basis, wording, document links and retention periods used on the site.

= Privacy =

Depending on the form and plugin settings, BfCamel CRM may store:

* submitted form values;
* names, email addresses, phone numbers, organizations, cities and social-page links;
* internal notes;
* consent events and document snapshots;
* source page URLs and browser information;
* IP addresses when the site owner explicitly enables IP storage;
* structured activity history.

The plugin registers handlers with the WordPress Personal Data Export and Erase tools. Technical metadata can be disabled in CRM settings. Data is preserved on uninstall by default; administrators can explicitly enable complete deletion.

= External services =

No external service is required. Email and Telegram notifications are disabled until an administrator enables them.

Optional email notifications use the site's configured WordPress mail service. They send a submission number and an authenticated CRM link to selected staff members. Submitted names, phone numbers and message bodies are not included.

Optional urgent Telegram notifications call https://api.telegram.org using the administrator's bot token and chat ID. Telegram receives that configuration, the site link and a submission number when a new urgent event or reminder is delivered. Submitted personal data is not included. This feature is used only after explicit administrator configuration.

Telegram terms: https://telegram.org/tos
Telegram privacy policy: https://telegram.org/privacy

The plugin does not load a remote SDK, analytics service or CAPTCHA.

== Installation ==

1. Upload the `bfcamel-crm` folder to `/wp-content/plugins/`, or install the ZIP through Plugins > Add Plugin > Upload Plugin.
2. Activate BfCamel CRM.
3. Open BfCamel CRM > Settings and review access, privacy and legal-document options.
4. Open BfCamel CRM > Forms and create a form.
5. Insert `[bfcamel_form id="1"]` into a page, replacing `1` with the form ID.

To update an existing installation, upload the installable `bfcamel-crm.zip` package. Do not install GitHub's automatically generated source-code archive.

== Frequently Asked Questions ==

= Are legal-document links required? =

No. Forms can collect data without document URLs. The settings screen displays a warning and lets an administrator acknowledge responsibility for the site's legal configuration.

= Does the plugin send CRM data to a cloud service? =

Submitted CRM data remains in the site's WordPress database. If an administrator enables email or Telegram notifications, the selected delivery service receives only a submission number and a CRM link. No submitted names, phones or request contents are included.

= Does uninstall delete CRM data? =

Not by default. Enable the explicit deletion option before uninstalling if all plugin tables and settings should be removed.

= Can I use my theme or page builder to style forms? =

Yes. Choose Theme / unstyled in the form editor and use the stable `bfcamel-form`, grid and field classes documented under CRM configuration > Form CSS.

= Is multisite supported? =

Version 0.5.6 supports activation on individual sites. Network-wide activation is not supported.

== Changelog ==

= 0.7.0 =

* Save form drafts, test desktop and phone previews, and publish separately.
* Choose the title and summary fields shown in new requests.
* Schedule a next action with a due date and see overdue requests in the queue.
* Preserve existing shortcodes and published form revisions during the database upgrade.

= 0.6.4 =
* Public forms open configured document links while retaining archived consent evidence.
* Refreshed personal-data register with descriptions and separate operation forms.
* All submissions open by default, newest first, with new requests highlighted.

= 0.6.4 =
* Fix administrator access to privacy and workflow pages and bundle the Russian translation.

= 0.5.6 =

* Removed the legacy three-letter shortcode alias so all public declarations use the unique BfCamel prefix.
* Limited database-upgrade error notices to BfCamel CRM screens and added recovery instructions.
* Prepared installable ZIP packages for WordPress.org language packs by excluding bundled PO/MO files.
* Added packaging guards for translation files while retaining the POT template.

= 0.5.5 =

* Added dedicated city and social-page mappings, manual editing, search, history and export support.
* Preserved unique social profiles across repeat form submissions.
* Rebuilt contact data screens in native server-rendered PHP and refreshed the CRM admin design.
* Unified action-button styling and added clearer form-field mapping guidance.
* Added confirmed permanent deletion for submissions and contacts.
* Added protected permanent deletion for archived forms without submissions.
* Completed Russian localization for all new interface strings.
* Kept Git worktree metadata out of installable ZIP packages.

= 0.5.4 =

* Added Russian labels for the city and social-page mappings while preserving their stable technical keys.
* Added an initial administration-interface refresh and consistent action-button styling.
* Added permanent form deletion with cleanup of linked submissions and workflow rules.

= 0.5.3 =

* Showed all known email addresses and phone numbers on contact detail screens.
* Added city and social-page CRM mappings and displayed this data in contact lists and exports.
* Added confirmed permanent deletion for contacts and submissions while preserving their related records as documented.

= 0.5.2 =

* Resolved WordPress Plugin Check warnings for request handling, database identifiers, custom-table access, uninstall scope and translation loading.
* Added cache-backed form, revision, contact and tag reads with explicit invalidation after writes.
* Rebuilt frontend return URLs against the trusted WordPress home URL.
* Made Plugin Check warnings block release publication.
* Included the interface refinements prepared for 0.5.1.

= 0.5.1 =

* Clarified the workflow menu label so it is no longer confused with general settings.
* Standardized the Russian interface term for submissions as “Заявки”.
* Made the dashboard action buttons equal in size and hover behavior.
* Simplified status badges to a clean pill shape without the colored left inset.

= 0.5.0 =

* Changed CRM role defaults to least privilege and added a secure migration for legacy permissions.
* Rebuilt the WordPress Personal Data Exporter and Eraser with batching and broader data coverage.
* Kept consent fields available without legal-document URLs and recorded the exact displayed consent evidence.
* Added explicit administrator acknowledgement for operation without document links.
* Added independent controls for IP, source URL and browser-information storage.
* Added an identifier lock to prevent duplicate contacts during concurrent submissions.
* Blocked public form processing while the CRM database schema is incomplete.
* Converted tag deletion and form archive/restore actions to nonce-protected POST requests.
* Consolidated legacy administrative assets and introduced a responsive, accessible design system.
* Completed localization of newly added PHP and JavaScript interface strings.
* Removed the third-party Update URI so WordPress.org can provide updates.
* Expanded release validation with the official WordPress Plugin Check action.
* Updated directory documentation and package exclusions for the first public release.

= 0.4.1 =

* Fixed configurable workflow localization, dashboard links and form layout.
* Added transactional writes and gated GitHub release packaging on smoke checks.

= 0.4.0 =

* Added configurable statuses, priorities, automation foundations and shared tag management.

= 0.3.2 =

* Added contact editing, internal notes, bulk actions, consent filters, assignments and selected exports.

== Upgrade Notice ==

= 0.7.0 =

Adds form drafts and due dates with an additive database upgrade. Existing forms and published revisions are preserved.

= 0.5.6 =

Completes the WordPress.org review fixes for public prefixes, scoped administrator notices and language-pack-ready release packages without changing stored CRM data.

= 0.5.5 =

Moves city and social-page contact data into the native CRM model and adds protected deletion workflows without changing the database schema.

= 0.5.4 =

Adds Russian city/social labels, refreshed administration controls and permanent form deletion.

= 0.5.3 =

Improves contact display and export, adds city/social mappings and introduces explicit contact and submission deletion controls.

= 0.5.2 =

This compliance update resolves the WordPress Plugin Check report without changing the database schema or stored CRM data.

= 0.5.1 =

This interface update clarifies CRM terminology and standardizes dashboard controls without changing stored data.

= 0.5.0 =

This security and privacy update removes automatic CRM access from non-administrator roles. Review role permissions after updating.

