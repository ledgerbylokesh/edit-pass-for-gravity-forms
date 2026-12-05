# Edit Pass for Gravity Forms

> A private edit pass for every form entry. Submitters fix their own answers; you get a full change log.

Let people edit their own Gravity Forms submissions through a private edit link: the same way [CampTix](https://github.com/WordPress/camptix) lets WordCamp attendees fix their ticket details after they buy a ticket.

Each entry on a form where you switch this on gets a secret token. You put the `{gfee_edit_url}` merge tag in the submitter's notification email (or the confirmation message). When they open the link they see **the same form, filled in with their answers**. They change what they need and submit, and **the same entry is updated**. No new entry, no second "new submission" email, no payment or feed run again, and a note on the entry lists exactly what changed.

## Features

- **Per-form switch.** Nothing changes on a form until you turn it on in *Form › Settings › Edit Pass*.
- **Edit window.** Allow edits any time, until a date, or for a number of days after submitting.
- **Locked fields.** Choose fields submitters can see but not change. Payment fields, file uploads, hidden fields, repeaters and admin-only fields are always locked. Locked values are enforced on the server, not only in the browser.
- **Gravity Forms does the work.** Validation (required fields, email, reCAPTCHA, "no duplicates"), conditional logic and multi-page forms behave exactly as on a new submission.
- **Change log.** Every edit adds an entry note such as `City: "Pune" → "Mumbai"` and updates *edit count* and *last edited* meta.
- **"Entry edited by submitter" notification event.** Email admins (or the submitter) when an entry changes. `{gfee_changes}` prints a before/after table.
- **Lost-link form.** `[edit_pass_request form="1"]` lets a submitter enter their email and get their edit link(s) again. It always gives the same reply, so it never reveals whether an email is on file, and it is rate-limited.
- **Admin meta box.** On each entry: the edit link, a copy button, and *New link* to revoke the old one.
- **Abilities API / MCP.** On WordPress 6.9+ it registers `edit-pass-for-gravity-forms/get-edit-link` and `edit-pass-for-gravity-forms/regenerate-edit-link`, so AI agents connected to your site can look up or revoke edit links (admins only).
- **Private by default.** Edit pages are sent with no-cache headers, `DONOTCACHEPAGE` (respected by W3 Total Cache, WP Super Cache, and others), `noindex`, and `Referrer-Policy: no-referrer`. Repeated wrong tokens from one IP are throttled.

## Requirements

- WordPress 6.5+
- PHP 7.4+
- Gravity Forms 2.7+ (developed against 3.2)

## Installation

1. Download `edit-pass-for-gravity-forms.zip` from the [latest release](https://github.com/ledgerbylokesh/edit-pass-for-gravity-forms/releases/latest).
2. In WordPress go to *Plugins › Add New › Upload Plugin*, choose the zip, then **Activate**.

## Setup

1. Open the form, then *Settings › Edit Pass*.
2. Turn on **Let submitters edit their entries**, then choose the edit window and any locked fields.
3. Leave **Edit page** on *the page the entry was submitted from*, or choose the page that shows the form.
4. In *Settings › Notifications*, edit the email that goes to the submitter and add, for example:

   ```
   You can update your details at any time using this private link:
   {gfee_edit_link:Edit my submission}
   ```

5. Optional: add a notification with the event **Entry edited by submitter** and the message `{gfee_changes}`.
6. Optional: on a page, add `[edit_pass_request form="1"]` for people who lost their email.

Entries that existed before you turned this on get a link the first time one is needed (in the admin meta box, through the lost-link form, or when a notification is resent).

## Upgrading from 1.0.0

Version 1.0.0 was called "GF Editable Entries" (main file `gf-editable-entries.php`). Settings and edit links carry over.

1. Install and activate Edit Pass. Activating it deactivates the 1.0.0 copy, because the two declare the same functions and cannot run together. If the old copy loads first, Edit Pass stays idle and shows a notice instead.
2. Delete the 1.0.0 copy from **Plugins** while Edit Pass is active. On multisite, network-activate Edit Pass first, or activate it on every site that used 1.0.0, because Network Admin deletes the shared 1.0.0 files for all sites and runs its uninstall against the main site. Its `uninstall.php` deletes the shared entry meta, so Edit Pass moves that meta aside before the old uninstall runs and restores it afterwards.
3. Replace `[gf_edit_entry_request]` with `[edit_pass_request]`.
4. Update any automation that calls `gf-editable-entries/get-edit-link` or `gf-editable-entries/regenerate-edit-link` to the `edit-pass-for-gravity-forms/` names. The old ability names are not registered any more.

## Merge tags

| Tag | Output |
|-----|--------|
| `{gfee_edit_url}` | The edit URL |
| `{gfee_edit_link}` | A link with the text "Edit your submission" |
| `{gfee_edit_link:Your text}` | A link with your text |
| `{gfee_changes}` | Before/after table of the last edit (in "Entry edited" notifications) |

## Hooks for developers

| Hook | Type | Use |
|------|------|-----|
| `gfee_form_config` | filter | Change a form's settings at run time |
| `gfee_is_field_locked` | filter | Lock or unlock a field |
| `gfee_edit_url` | filter | Change the edit URL |
| `gfee_skip_feeds_on_edit` | filter | Return `false` to let add-on feeds run on edits |
| `gfee_lost_link_email` | filter | Change the lost-link email |
| `gfee_after_entry_edit` | action | Runs after an edit is saved: `( $entry, $original, $form, $changes )` |

## Limitations

- File upload, payment (product, total, coupon, credit card), signature, repeater and hidden fields can't be changed by the submitter in this version.
- Edits don't re-run add-on feeds (mailing lists, CRMs, payments) unless you allow it with `gfee_skip_feeds_on_edit`.
- Anyone who has the link can edit the entry, just like CampTix's edit links. Use *New link* if a link was shared by mistake.

## Credits

The edit-link flow follows CampTix's `form_edit_attendee()` design (GPL). Gravity Forms is a trademark of Rocketgenius, Inc. This plugin is not affiliated with or endorsed by Rocketgenius.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
