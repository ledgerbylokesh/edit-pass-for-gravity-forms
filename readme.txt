=== Edit Pass for Gravity Forms ===
Contributors: lokesh1994
Tags: gravity forms, edit entry, front-end editing, edit link, submissions
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private edit pass for every form entry: submitters fix their own answers through a secret link, and you get a full change log.

== Description ==

Edit Pass gives every entry on a Gravity Forms form a private edit link. Send it in the submitter's notification email with the `{gfee_edit_link}` merge tag. When they open it they see the same form, filled in with their answers. They change what they need and submit, and the **same entry is updated**: no duplicate entry, no second "new submission" email, no payment or add-on feed run again, and a note on the entry lists exactly what changed.

The idea comes from CampTix, the ticketing plugin used by WordCamps, which lets attendees edit their ticket information after buying.

= Features =

* Switch it on per form; nothing changes on other forms.
* Edit window: any time, until a date, or a number of days after submitting.
* Locked fields that submitters can see but not change, enforced on the server. Payment, file upload, hidden, post, signature and repeater fields are always locked.
* Gravity Forms validation, conditional logic, reCAPTCHA and multi-page forms work as on a new submission.
* Every edit adds an entry note such as `City: "Pune" → "Mumbai"`.
* "Entry edited by submitter" notification event, with a `{gfee_changes}` before/after table.
* `[edit_pass_request form="1"]` shortcode: a submitter enters their email to get their edit link again. It always gives the same reply, so it never reveals who has submitted, and it is rate-limited.
* Entry screen box to copy the link or replace it (the old link stops working).
* WordPress Abilities API support (WordPress 6.9+): `edit-pass-for-gravity-forms/get-edit-link` and `edit-pass-for-gravity-forms/regenerate-edit-link`, for administrators.
* Edit pages are sent with no-cache, noindex and no-referrer headers, and repeated wrong links from one IP address are throttled.

= Requirements =

This plugin is an add-on for [Gravity Forms](https://www.gravityforms.com/), a commercial plugin sold separately. Gravity Forms 2.7 or later must be installed and active.

= Privacy =

Edit Pass does not contact any external service and does not track visitors. It stores a random token, an edit count, the last edit date and the last list of changes as entry meta in your own database. Lost-link emails are sent with your site's own `wp_mail()`.

= Source code =

Development happens on GitHub: https://github.com/ledgerbylokesh/edit-pass-for-gravity-forms

Gravity Forms is a trademark of Rocketgenius, Inc. This plugin is not affiliated with or endorsed by Rocketgenius.

== Installation ==

1. Install and activate Gravity Forms.
2. Install Edit Pass from Plugins > Add New, or upload the zip, and activate it.
3. Open a form, go to Settings > Edit Pass, turn it on and choose the edit window and any locked fields.
4. In the form's Settings > Notifications, add `{gfee_edit_link}` to the email that goes to the submitter.
5. Optional: add a notification with the event "Entry edited by submitter" and the message `{gfee_changes}`.

== Frequently Asked Questions ==

= Which merge tags are available? =

`{gfee_edit_url}` prints the edit URL. `{gfee_edit_link}` prints a link with the text "Edit your submission", and `{gfee_edit_link:Your text}` uses your own text. `{gfee_changes}` prints a before/after table of the last edit.

= Do entries submitted before I switched it on get a link? =

Yes. A link is created the first time one is needed: in the entry screen box, through the lost-link shortcode, or when a notification containing the merge tag is resent.

= Is the link safe? =

Each link contains a random 32-character token, checked in constant time. Anyone who has the link can edit that entry, exactly like CampTix edit links, so treat it like a password. If a link is shared by mistake, use "New link" on the entry screen and the old link stops working.

= Will editing charge the customer again or resend emails? =

No. On an edit, payment add-ons, add-on feeds and post creation are skipped, and "form submission" notifications are not sent. Only notifications set to the "Entry edited by submitter" event go out. Developers can let feeds run with the `gfee_skip_feeds_on_edit` filter.

= Which fields can't be edited? =

Payment fields (product, total, coupon, credit card), file uploads, signature, hidden, post and repeater fields, and fields visible to admins only. You can lock any other field in the form settings.

= Does it work with page caching? =

Edit pages, and posts or pages that contain the `[edit_pass_request]` shortcode in their content, set `DONOTCACHEPAGE` and send no-cache headers, which common caching plugins respect. If you place the shortcode somewhere else (a widget or template), or your cache ignores `DONOTCACHEPAGE`, exclude that page from caching so visitors never get an expired form.

= I used version 1.0.0 from GitHub. How do I move to this version? =

1.0.0 was called "GF Editable Entries". Your settings and edit links carry over.

1. Install and activate Edit Pass. Activating it deactivates the 1.0.0 copy, because the two cannot run together.
2. Delete the 1.0.0 copy from the Plugins screen while Edit Pass is active. On multisite, network-activate Edit Pass first, or activate it on every site that used 1.0.0, before you delete the old copy in Network Admin. Edit Pass keeps your edit links safe from the old copy's uninstall step.
3. Replace `[gf_edit_entry_request]` with `[edit_pass_request]` on any page that used it.
4. If any automation uses the abilities, change `gf-editable-entries/get-edit-link` and `gf-editable-entries/regenerate-edit-link` to the `edit-pass-for-gravity-forms/` names.

== Changelog ==

= 1.1.0 =
* Renamed to Edit Pass for Gravity Forms.
* Text domain is now edit-pass-for-gravity-forms.
* The lost-link shortcode is now [edit_pass_request].
* Front-end and admin scripts and styles are loaded as files instead of inline.
* Ability names now start with edit-pass-for-gravity-forms/.
* Activating this version deactivates a 1.0.0 copy, and deleting that copy no longer removes edit links.
* "New link" on the entry screen asks for confirmation even when JavaScript is off.
* Admin notices are dismissible and appear only where they apply: the Plugins screen, or the entry screen after "New link".

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
Renamed from GF Editable Entries. Shortcode is now [edit_pass_request] and abilities use the edit-pass-for-gravity-forms/ prefix. See the FAQ for upgrade steps.
