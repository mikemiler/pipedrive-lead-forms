=== Pipedrive Lead Forms ===
Contributors: wpmike
Tags: pipedrive, leads, forms, crm
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.12.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Configurable front-end forms that log every submission locally and create leads in Pipedrive, with file uploads, bot protection and cache safe submission.

== Description ==

Pipedrive Lead Forms renders configurable front-end lead forms, logs every
submission to a custom database table, and pushes leads to Pipedrive with
retries. It is built to never lose a lead and to stay safe behind page
caches and CDNs.

Forms support an optional file upload field. By default every file type that
WordPress considers safe is accepted; site owners can narrow the allowed file
types and set a maximum file size in the settings. Uploaded files are stored in
a protected directory, attached to the backup email and attached to the
Pipedrive lead.

A Hidden field type sends a fixed value with every submission, for example to
prefill a Pipedrive organization field. The value is set in the form editor,
added on the server and never shown to the visitor.

A Text block field type shows formatted text (HTML) anywhere between the fields,
for example a heading, a note or a link. It submits nothing.

= Cookies =

The plugin reads cookies that other plugins have stored in the visitor's
browser and sends their values with the lead. It never sets cookies itself.
Typical use: the UTM values of HandL UTM Grabber.

Which cookies are read is set under Settings > Cookies. By default these are
the standard UTM parameters and the Google Ads click ID: utm_source,
utm_medium, utm_campaign, utm_term, utm_content and gclid. With HandL UTM
Grabber, add handl_original_ref (where the visitor originally came from) and
handl_landing_page (the first page visited) to also send the referrer and
landing page. Their values are read when the form is submitted and appear as a "Cookies" block in the Pipedrive lead note, the
backup email and the submission log. Leave the list empty to add nothing.

HandL only stores its values after the visitor gave marketing consent, so
without consent nothing is sent. HandL keeps each parameter separately: a later
visit with only utm_source updates utm_source and keeps the earlier
utm_campaign.

The note is readable but cannot be filtered in Pipedrive. To report on a value,
add a "Cookie value" field to the form: pick the cookie name from the
suggestions (the list from the settings) or type any other name, and map the
field to a Pipedrive lead field. Leads share their custom fields with deals, so
create the fields in Pipedrive as deal fields first.

To keep a value out of the note, remove it with the `pdlead_cookie_data`
filter:

`add_filter( 'pdlead_cookie_data', function ( $data ) { unset( $data['gclid'] ); return $data; } );`

Updates are delivered via GitHub, not wordpress.org.

== Installation ==

1. Upload the `pipedrive-lead-forms` folder to `/wp-content/plugins/`.
2. Activate the plugin through the *Plugins* screen in WordPress.
3. Configure your Pipedrive API token and forms under the plugin settings.

= Hosting notes =

* Behind Cloudflare, add `define( 'PDLEAD_TRUST_CF_IP', true );` to wp-config.php so the rate limit sees each visitor's real IP address. The settings page shows a reminder when Cloudflare is detected.
* Uploaded files are stored in `wp-content/uploads/pdlead-uploads/` under random names. Apache is blocked from serving them by an .htaccess file. On nginx, add a rule such as `location ^~ /wp-content/uploads/pdlead-uploads/ { deny all; }` to the server block; files are downloaded through the submission log either way.
* WP Rocket works without extra settings: the plugin excludes its script, its config and Turnstile from "Delay JavaScript execution", keeps its styles in "Remove Unused CSS" and clears the WP Rocket cache when a form or the settings are saved. With another page cache, clear the cache after changing a form, since the form is part of the cached page.
* Leads are sent to Pipedrive right after the visitor gets the response (PHP-FPM or LiteSpeed). Failed attempts are retried by WP-Cron, so on a site with WP-Cron disabled a real system cron must call wp-cron.php.

== Changelog ==

= 1.12.0 =
* New: "Page last modified (hidden)" field type. Pick a published page in the form editor, e.g. your terms and conditions, and every submission carries the date that page was last saved (YYYY-MM-DD, in the site's time zone). The date is read on the server at submission, is never part of the page HTML and cannot be changed by the visitor. It can be mapped like any other field, including to Pipedrive date fields. If the page is no longer published, the value stays empty and the lead is sent anyway.
* New: the JSON body of the custom endpoint can be left empty. Every form field is then sent under its own key, including fields added to the form later. Existing JSON bodies work as before.

= 1.11.1 =
* Fixed: text blocks did not look like the texts of checkbox and consent fields. In both designs they now share the same font size, weight, line height and color; in the "Outline with floating labels" design this includes links and lists. Headings keep their own size.

= 1.11.0 =
* New: "Text block (HTML)" field type. Shows formatted text anywhere between the form fields, e.g. a heading, a note or a link. The same HTML as in WordPress posts is allowed, and line breaks and paragraphs are kept. A text block submits nothing, so it never appears in emails, Pipedrive or the custom endpoint. Its label is optional and only visible in the form editor.
* Changed: the text of checkbox and consent fields is now labeled "Text (HTML allowed)" in the form editor, since text blocks use the same input.

= 1.10.2 =
* Fixed: the form's own checks marked a field without a text below it, e.g. an email address without a dot in the domain. They now use the "Error texts" of the form like endpoint errors: "required" for an empty required field and "invalid_email" for an invalid email address, else "*".

= 1.10.1 =
* New: "Error status" for the custom endpoint: the HTTP status codes whose answer lists field errors, comma separated (default 422, e.g. "400, 422").
* New: "Error path": where the field errors are in the JSON answer, as a dotted path such as result.fieldErrors. Empty keeps "data.errors", else "errors". A list of values per field uses its first entry, as Laravel returns it ({"errors": {"email": ["The email is invalid."]}}).
* New: "*: text" in the error texts applies to every error code without its own text, and {code} in a text is replaced by the returned value. "*: {code}" shows the messages of an endpoint that returns text instead of codes.
* Fixed: in the "Outline with floating labels" design, text, email, phone and textarea fields and checkboxes did not get the red error border, only selects did. Their own border color was more specific than the error rule.

= 1.10.0 =
* New: input errors of the custom endpoint reach the visitor. The endpoint is now called while the visitor waits. When it answers HTTP 422 with field errors, e.g. {"success":false,"data":{"errors":{"postal_code":"invalid_plz"}}}, the form shows the validation message of the form, marks the affected fields and shows a text below each of them instead of the success message. The submission is then not stored, emailed or sent to Pipedrive, like a failed validation, so the corrected one is the only one.
* New: "Error texts" for the custom endpoint, one "error_code: text" per line, e.g. "invalid_plz: Please enter a valid zip code.". Without a text for a code the field is only marked.
* Error names are matched to form fields through the JSON body: "postal_code": "{plz}" links the error on postal_code to the field plz. Nested keys work as dotted paths ("contact.email"), and a field key works as is.
* Unchanged: errors on values the visitor does not enter (fixed values, hidden and cookie fields, unknown names), other HTTP errors and network errors still show the success message. The submission is kept and delivered or retried as before, and the owner gets the failure email.

= 1.9.5 =
* New: "Dropdown placeholder" per form in the submission messages box. Sets the first, empty option of Select fields; leave it empty to keep the default "Please choose".

= 1.9.4 =
* New: Select fields support separate labels and submitted values via "Label|value" (as in Contact Form 7), e.g. "United for Children|unicef". Entries without a pipe keep working as before. Validation, Pipedrive mapping, emails and the custom endpoint preview all use the submitted value.
* Fixed: the floating label background ignored opaque page colors without a blue part, such as black or yellow, and accepted translucent ones that let the border show through.

= 1.9.3 =
* New: own sample data for the custom endpoint. The new "Sample data" field takes one "field_key: value" or "cookie:name: value" per line and replaces the generated values in the preview and the test request, e.g. a valid zip code for an API that checks it. Saved with the form, never used for real submissions.

= 1.9.2 =
* New: "Button text" per form in the submission messages box. Leave it empty to keep the default "Send".

= 1.9.1 =
* Changed: in the "Outline with floating labels" design the label now sits inside the empty field in place of the placeholder and moves onto the border as soon as the field is focused, not only once a value is entered.
* Fixed: the background behind the floating label follows the page background behind the form instead of a fixed light grey. --pdlead-surface still overrides it.

= 1.9.0 =
* New: per form email notifications. Each form has an "Email notifications" box with an email to us and a confirmation to the visitor, each with its own recipient, Reply-To, subject and plain text message. Both are off by default. Placeholders: {field_key} for every field, {all_fields}, {form_title} and {site_name}; they also work in recipients and Reply-To, so {email} addresses the visitor. The visitor email is never sent for suspicious or held submissions.
* New: Pipedrive can be switched off per form in the new "Integrations" box. The field mapping is kept for when it is switched on again. Existing forms keep sending to Pipedrive.
* New: custom endpoint per form. Every submission can be sent as JSON (POST, PUT or PATCH, or GET without a body) to any HTTP API, with static headers such as an API key. The body is a JSON template with fixed values and variables ({field_key}, {cookie:name}, {submission_id}, {submitted_at}, {form_id}, {form_title}, {site_url}); values are escaped automatically, and checkboxes and file fields keep their type. Failed requests are retried like Pipedrive leads.
* New: "Preview" and "Send test request" for the custom endpoint, with sample data or one of the latest submissions of the form. The preview sends nothing and points out unknown variables; the test request shows the HTTP status and the response and changes no submission.
* New: the submission log shows per submission what was sent to the endpoint and what it answered. Configured headers are never logged.
* New: the form list shows which outputs are active per form (email to us, email to visitor, Pipedrive, endpoint).
* New: form designs. Choose the default design under Settings > Design and override it per form in the new "Design" box, both with a preview image. Besides the theme based Standard design there is "Outline with floating labels": rounded outlined fields with the label on the border, large checkboxes, a framed upload box, a pill shaped button and filled success and error messages. Its colors and sizes are CSS variables.
* New: "Additional CSS" under Settings > Design, loaded after the design styles on every page with a form. It is served as a file from the uploads folder, never inline, and gets a new URL whenever it changes.
* New: file upload fields show the maximum file size, and "(optional)" when they are not required.
* Changed: the submission status means "delivered to every enabled integration" instead of "sent to Pipedrive". Pipedrive and the endpoint run independently, and a retry only repeats the part that has not succeeded yet. Texts in the log, the admin notice and the failure email no longer name only Pipedrive.
* Changed: the message of a submission in the log keeps the history of every attempt with date and attempt number, instead of only the last error. A retry that succeeds no longer hides what went wrong before.
* Changed: the form emails are sent after the visitor has the response, like the delivery to Pipedrive. Submissions held back by the rate limit send no form emails, only the backup copy.
* Database: two new columns for the endpoint result, added automatically on update.

= 1.8.0 =
* New: the cookies the plugin reads are now set under Settings > Cookies instead of being fixed in the code. The list defaults to the standard UTM parameters and gclid. The same list feeds the suggestions of Cookie value fields in the form editor. An empty list adds no cookies to the note. Below the field, the settings page lists common cookies to add (Google Analytics, Google Ads, Meta, LinkedIn, Microsoft Ads, TikTok, HubSpot and HandL UTM Grabber).
* Changed: handl_landing_page and handl_original_ref (HandL UTM Grabber only) are no longer read by default. Sites using HandL that want the landing page and original referrer in the note add both names under Settings > Cookies after updating.
* Changed: the note, backup email and submission log block is now called "Cookies" instead of "Tracking", since the cookies can hold any value.
* Removed: the "Company domain" setting. The API token already identifies the Pipedrive account, so all requests now go to the shared host api.pipedrive.com. A previously saved domain is ignored and dropped on the next save; nothing needs to be changed.
* Changed: the filter `pdlead_tracking_data` is renamed to `pdlead_cookie_data`. The old name still works and triggers a deprecation notice.
* Changed: leads are sent to Pipedrive after the visitor already has the response, so a slow Pipedrive API no longer delays or times out the form.
* Changed: submissions over the rate limit are no longer rejected. They are stored with the new status "Held", are not sent to Pipedrive, and can be released with "Send to Pipedrive" in the submission log. Behind a proxy or office network real visitors share one IP address, so no lead is lost to the limit any more. Beyond three times the limit submissions are still rejected, so a flood cannot fill the log, and the backup email of a held submission carries no attachments. Turnstile is now checked before the rate limit.
* New: "Discard" for held and failed submissions in the log, after a confirmation. It marks them as spam, so they are never sent and the regular cleanup removes them.
* New: WP Rocket support out of the box. The form script, its config and Turnstile are excluded from "Delay JavaScript execution", the form styles are kept by "Remove Unused CSS", and the WP Rocket cache is cleared when a form or the plugin settings are saved.
* Fix: a bot flooding the honeypot far over the rate limit no longer adds a spam row per request.
* Changed: lead forms can only be created and edited by administrators.
* New: an admin notice on every admin screen lists failed, held and long waiting submissions, so a problem is noticed even when no email arrives.
* New: the submission log shows a warning when the lead note or a file attachment could not be added in Pipedrive.
* New: form validation errors name the affected fields: they are marked, focused and announced to screen readers; files over the upload limits are caught before sending with a clear message.
* Fix: uploaded files are stored under random names, so they cannot be guessed on servers that ignore .htaccess (nginx). Files uploaded before 1.8.0 keep their names: on nginx add the deny rule from the hosting notes.
* Fix: the form now also works when an optimizer loads the script late, and never falls back to sending the values in the page URL.
* Fix: several forms on one page, or the same form twice, no longer share element IDs.
* Fix: Turnstile only runs when it is fully configured, and a wrong secret key or a Cloudflare problem no longer blocks every visitor; such submissions are flagged instead, and an admin notice reports a secret key Cloudflare rejects.
* Fix: a request over the server upload limit (PHP or nginx) now reports that the files are too large instead of an expired session or a generic error.
* Fix: email addresses with characters such as umlauts are rejected instead of being silently changed into a different address.
* Fix: text values are capped (255 characters, 20,000 for text areas) so Pipedrive does not reject them.
* Fix: a retry after the organization was already created keeps the organization values in the note.
* Fix: a submission whose form was deleted fails with a clear message instead of creating an empty lead.
* Fix: file fields always attach their files, whatever they are mapped to, and a new file field is mapped to "Lead: File attachment" by default.
* Fix: cookie names containing a dot are read correctly.
* Fix: the form inherits the theme's font, keeps the theme's text colors and uses the theme's button style on block themes.
* Fix: uninstalling also deletes the uploaded files, also where WordPress has no direct filesystem access.

= 1.7.0 =
* New: map form fields to Pipedrive lead fields (the custom fields leads share with deals), next to the person and organization targets. Choice fields match the Pipedrive option labels. Values Pipedrive cannot accept are added to the lead note instead; if Pipedrive rejects the lead over a field value, the lead is created without the mapped lead fields and all their values go to the note, so no lead is lost.
* New: Cookie value field type. It reads the value of a named cookie at submission (for example utm_source from HandL UTM Grabber) and can be mapped like any other field, so campaign data lands in real Pipedrive fields. The cookie name can be picked from the HandL UTM Grabber names or typed freely for any other plugin. Never shown to visitors and cannot be changed through the form.
* Changed: "Test Pipedrive connection" also reloads the lead fields offered in the form editor.
* Fix: a lead label, default owner or custom field value that no longer exists in the connected Pipedrive account (for example "Provided labelId does not exist" after a label was deleted or the API token was switched) no longer makes the submission fail. Saved lead labels are checked against Pipedrive before sending and unknown ones are skipped, so everything else still arrives. If Pipedrive still rejects the lead, it is created once more without labels, owner, custom field and mapped lead fields, and the mapped values go to the note. The settings page also points out saved lead labels that no longer exist.
* New: the submission log shows a warning on sent leads when something did not reach Pipedrive as mapped: skipped labels, field values Pipedrive did not accept (listed by field), or what was dropped after a rejected lead.

= 1.6.0 =
* New: map form fields to Pipedrive organization fields, including custom fields and choice fields (Select options matching the Pipedrive option labels). Values Pipedrive cannot accept, and all values when an organization with the same name already exists, are added to the lead note instead. "Test Pipedrive connection" reloads the available organization fields.
* Changed: organizations and persons are created through the Pipedrive API v2, as their v1 endpoints are out of support. Leads, notes, files, labels and users stay on v1.
* New: Hidden field type. Its fixed value is set in the form editor (Options / value column), added on the server at submission and never shown to visitors, so it cannot be changed from the browser.
* New: campaign tracking. The UTM values, gclid, landing page and original referrer stored by HandL UTM Grabber are attached to every submission and shown as a "Tracking" block in the lead note, the backup email and the submission log. The plugin only reads existing cookies and never sets any.
* New: filter `pdlead_tracking_data` to change or remove tracking values before they are stored and sent.

= 1.5.0 =
* New: custom field support. Pick one of your Pipedrive custom option fields (leads share them with deals) and its value(s) in the settings; every new lead is created with that field set. Single-choice fields render as radios, multi-choice fields as checkboxes.
* Changed: settings are now validated against the connected Pipedrive account on save. Lead labels, the default owner ID and the selected custom field and its values that do not exist in the connected account (for example after switching the API token to a different account) are removed with an admin warning instead of being kept and breaking lead creation with "Provided labelId does not exist". When the Pipedrive API cannot be reached during save, stored values are kept unchanged, so a temporary outage never wipes your settings.
* Improvement: the settings page now shows admin notices, including the standard "Settings saved." confirmation and the new validation warnings.

= 1.4.0 =
* New: lead labels are now selected by name in the settings. The free-text "Lead label IDs" field is replaced by a checkbox list populated from your Pipedrive account, so you no longer have to look up and type label IDs. Existing saved label IDs keep working unchanged, and labels deleted in Pipedrive are preserved. When no valid API token is configured the selector shows a hint instead and never overwrites your saved labels.

= 1.3.0 =
* New: lead visibility setting. Choose whether new leads, persons and organizations are visible to the owner only or shared with the owner's visibility group (optionally including sub-groups, or the entire company). Defaults to Pipedrive's own default, so existing installs keep their current behavior until changed. Visibility groups require a Professional or Enterprise Pipedrive plan; on lower plans the group option behaves like "Entire company".

= 1.2.1 =
* New: form fields can now be reordered by drag and drop in the form settings. Grab the handle on the left of a field row to change the order; the new order is used both in the editor and on the front-end form.

= 1.2.0 =
* New: per-form submission messages. The success, validation, general error and sending texts can now be set individually for each form, with HTML links allowed and a fallback to the built-in defaults when left empty.
* New: each field label is also used as the input placeholder for text, email, tel and textarea fields.
* New: the submit button stays disabled until all required fields are filled.
* Improvement: the consent text is now a full-width textarea shown in its own row only for consent fields, moved out of the "Maps to" column.
* Improvement: the success and error message now appears below the submit button.

= 1.1.1 =
* Fix: the release packaging excluded the bundled update checker `vendor` directory, causing a fatal "Class PucReadmeParser not found" error when checking for updates. The `.distignore` rule is now anchored to the repository root so only the development tooling `vendor` directory is omitted.

= 1.1.0 =
* New: file upload form field with support for multiple files per field.
* Uploads default to all file types WordPress considers safe; allowed file types and a maximum file size are configurable in the settings.
* Uploaded files are stored in a protected uploads directory, attached to the backup email, and attached to the Pipedrive lead. They are removed again when their submission is cleaned up by the retention policy.

= 1.0.2 =
* Security audit pass: verified nonces, capability checks, input sanitization, output escaping and prepared SQL across the plugin. No vulnerabilities found.
* Hardening: documented the safe, constant table name database queries and other deliberate exceptions with justified phpcs annotations.
* Tooling: added a WordPress-Extra phpcs ruleset, composer dev dependencies and a GitHub Actions lint workflow so coding standards are enforced on every push. No functional changes for site visitors.

= 1.0.0 =
* Initial release.
* Front-end lead forms with local-first persistence and Pipedrive dispatch.
* Bot protection (honeypot, HMAC time token, rate limiting, optional Turnstile).
* GitHub based automatic updates via the Plugin Update Checker library.
