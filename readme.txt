=== RoyalNet Form Studio ===
Contributors: royalnet
Tags: contact form, form builder, drag and drop, spam protection, ajax form
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, fast, and theme-independent WordPress form builder with visual layout editing, spam protection, confirmation screen, and entry storage.

== Description ==

**RoyalNet Form Studio** is a lightweight, high-performance WordPress form plugin built with a pure Vanilla CSS and Vanilla JavaScript stack (zero external JS/CSS frameworks and zero theme dependencies).

Create contact forms, quote requests, event registrations, job applications, and feedback surveys visually without writing a single line of code.

= Key Features =

* **No-Code Visual Form Builder**: 3-pane editor with field palette, 2-column CSS Grid layout canvas (`50%` / `100%` width toggle), and real-time live preview with Side/Stack layout and Light/Dark mode toggles.
* **Ready-to-Use Templates**: Start quickly with 5 built-in templates (Standard Contact, Quote / Document Request, Job Application, Event Registration, and Survey / Feedback).
* **10 Essential Field Types**: Single Line Text, Email (with optional re-enter confirmation check), Phone, URL, Date, Paragraph Text, Dropdown, Radio Buttons, Checkboxes, and Consent Checkbox, each supporting custom help text and validation rules.
* **Customizable Label Badges**: Adjust the display position of Required / Optional badges (after label, before label, right-aligned, or hidden).
* **Style Mode & Class/ID Controls**: Switch between the built-in Default Style and Minimal Style (structure only for custom styling via WordPress Additional CSS), and assign custom IDs and CSS classes to the form wrapper, submit button, and individual fields.
* **One-Click Form Duplication & Custom JS Events**: Duplicate existing forms in one click and listen for the `rnfs_submitted` custom DOM event for GA4 / Google Tag Manager conversion tracking.
* **Confirmation Screen**: Built-in review step before final submission to help visitors catch typos.
* **Reliable Email Notifications**: Supports multiple comma-separated administrator notification recipients and visitor auto-reply emails with dynamic field placeholders (`{all_fields}`, `{site_name}`, `{form_title}`, `{field_name}`).
* **Built-In Spam Protection**: Includes a hidden honeypot field and minimum submission time validation to block automated bots without slowing down your site.
* **Auto-Drafting**: Automatically saves visitor input in the browser (`localStorage`) so users never lose long messages on accidental page reloads.
* **Entry Storage**: Saves form submissions in a dedicated database table (`{prefix}rnfs_entries`) with search, filtering, and detail modal viewing.
* **Gutenberg Block & Shortcode**: Embed forms anywhere using the `RoyalNet Form Studio Embed` block or `[rnfs_form id="123"]` shortcode.
* **Contact Form 7 Importer**: One-click migration tool to import existing Contact Form 7 forms into RoyalNet Form Studio.
* **Theme-Independent Design**: Works cleanly on any WordPress block theme or classic theme with automatic Light and Dark mode adaptation.

== Installation ==

1. Upload the `royalnet-form-studio` folder to the `/wp-content/plugins/` directory, or install the plugin directly from **Plugins > Add New** in your WordPress dashboard.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **RoyalNet Form Studio > All Forms** in the admin menu. A default contact form is created automatically upon activation.
4. Copy the shortcode (e.g. `[rnfs_form id="123"]`) or insert the **RoyalNet Form Studio Embed** block into any page or post.

== Frequently Asked Questions ==

= Does RoyalNet Form Studio work with any WordPress theme? =

Yes. RoyalNet Form Studio is 100% theme-independent and uses self-contained Vanilla CSS and JavaScript without relying on any specific theme or external CSS framework.

= Does RoyalNet Form Studio send any data to external servers? =

No. RoyalNet Form Studio operates completely within your WordPress site and does not transmit form data or telemetry to any third-party servers.

= Can I migrate my forms from Contact Form 7? =

Yes. If Contact Form 7 is installed on your site, an **Import from Contact Form 7** button appears on the **RoyalNet Form Studio > All Forms** screen so you can convert existing forms in one click.

= How do I remove all plugin data when uninstalling? =

Go to **RoyalNet Form Studio > Settings** and enable **Delete Data on Uninstall** before deleting the plugin. When enabled, all forms, the custom entries table, and plugin options will be removed cleanly.

== Screenshots ==

1. Visual 3-pane form builder with live preview and Light/Dark mode toggle.
2. Forms management screen with template picker and one-click shortcode copy.
3. Entries management screen with search, filtering, and detail modal.
4. Front-end contact form with confirmation screen and responsive 2-column layout.

== Changelog ==

= 1.0.0 =
* Initial release.
* Added no-code 3-pane visual form builder with live preview and 5 ready-to-use templates.
* Added 10 standard field types, label badge position selector, validation rules, and confirmation screen.
* Added admin notification and visitor auto-reply emails.
* Added honeypot and minimum submission time spam protection.
* Added Gutenberg block (`royalnet-form-studio/form`), shortcode (`[rnfs_form]`), and live preview endpoint.
* Added Contact Form 7 one-click importer and local entry storage.

== Upgrade Notice ==

= 1.0.0 =
Initial public release of RoyalNet Form Studio.
