# BfCamel CRM

BfCamel CRM is a WordPress plugin for publishing forms and handling the requests they receive. A coordinator can take ownership of a request, record what needs to happen next, and close it when the work is done. The plugin runs inside WordPress and requires no companion plugins. It is maintained by the People & Camels Charity Foundation.

## Install or update

Requires WordPress 6.2 or later, PHP 7.4 or later, and the site's MySQL or MariaDB database. English and Russian are available.

Upload the official `bfcamel-crm.zip` release asset through **Plugins → Add New → Upload Plugin**. For an in-place update, use the same plugin directory and keep the existing database. Back up the site first and verify its published forms after the update. [Releases](https://github.com/bfcamel/bfcamel-crm/releases)

The published version is **0.6.4**. This README describes the current development branch, including unreleased draft editing, form previews and scheduled actions. [Changelog](CHANGELOG.md)

## Publish a form

1. In **BfCamel CRM → Settings**, configure and archive the applicable privacy and consent documents. A form uses a separate optional checkbox for marketing consent when one is included.
2. In **BfCamel CRM → Forms**, create a form or open an existing one. Add and reorder fields. Choose which answers populate the contact, and which appear as the request title and summary.
3. Save the draft. Open the desktop or phone preview and test validation. Preview submissions stay in the test screen. A published form continues to use its latest published version while a draft is open.
4. Publish the draft. Place the shortcode on a page using the form's ID or slug.

   ```text
   [bfcamel_form id="1"]
   [bfcamel_form slug="contact-form"]
   ```

Each publication creates a revision. You can copy a previous revision to a draft and publish it again. Form IDs and published slugs stay stable through edits. Incoming requests reference the revision that collected their answers.

## Process requests

- **All submissions** lists the newest requests first. **Needs attention** highlights requests that are new, unassigned, overdue or have a contact conflict. **My submissions** shows the open requests assigned to you.
- Open a card to read the answers, take ownership or assign an eligible WordPress user. On desktop, **Preview submission** opens the card next to the queue.
- Set a next action and due date on an assigned request. The due date uses the site's time zone. Mark the action done or remove it as work progresses. The card records actions and stage changes in its history.
- Use statuses, priorities, tags and internal notes to manage the queue. Authorized users can export selected columns to CSV or XLSX.

## Contacts, permissions and privacy

WordPress roles control CRM access, form management, submission editing, contact management and exports. Administrators can configure the permissions in CRM settings.

Contact matching uses identifiers from form submissions. Conflicting identifiers are sent for staff review. Consent evidence references the original submission and the document versions presented at intake. The plugin also provides a privacy register and integrates with WordPress personal-data export and erasure tools.

Internal notifications run in WordPress. Email and Telegram are optional delivery channels configured by administrators. The core form and submission workflow works without either channel. [Security policy](SECURITY.md)

## Development and releases

The development branch uses schema version 9. Its additive migration introduces form drafts and nullable due dates. Existing forms, revisions, answers and consent records are preserved.

Run the lightweight checks from the repository root.

```sh
php tests/smoke.php
php tests/security.php
php tests/duplicate-load.php
node --check assets/admin.js
```

GitHub Actions also runs WordPress/MySQL upgrade tests, browser checks and WordPress Plugin Check. Integration fixtures belong in isolated test databases. Release packaging and publication require a separate manual workflow. [Validation workflow](.github/workflows/build-release.yml)

## License

[GPL-2.0-or-later](LICENSE)
