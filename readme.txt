=== Edit Pass for Gravity Forms ===
Contributors: ledgerbylokesh
Tags: gravity forms, edit entry, front-end editing, edit link, submissions
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private edit pass for every form entry: submitters fix their own answers, you get a full change log.

== Description ==

Each entry on a form where you switch this on gets a secret edit link. Put the {gfee_edit_url} merge tag in the submitter's notification. Opening the link shows the same form filled in with their answers; submitting updates the same entry, with no new entry, no repeated notifications or feeds, and a note listing what changed.

* Per-form switch, edit window (any time / until a date / N days)
* Locked fields, enforced on the server
* Change log notes and an "Entry edited by submitter" notification event with {gfee_changes}
* [gf_edit_entry_request form="1"] lost-link form
* Entry meta box with copy and regenerate
* WordPress Abilities API (MCP) support

Requires Gravity Forms 2.7 or later.

== Installation ==

1. Upload the zip in Plugins > Add New > Upload Plugin and activate it.
2. Open a form, go to Settings > Edit Pass and turn it on.
3. Add {gfee_edit_link} to the notification that goes to the submitter.

== Changelog ==

= 1.0.0 =
* First release.
