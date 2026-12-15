=== Opedd Search Agent ===
Contributors: alexb06
Tags: search, ai search, answers, subscribers, chat
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your Opedd search agent: readers ask a question and get an answer written from your own articles, with a link to each one.

== Description ==

Opedd Search Agent puts your Opedd search agent on your WordPress site. Readers ask a question in plain words and get a short answer written only from your published articles, with a numbered link to every article it used. When your articles don't answer a question, it says so instead of answering from elsewhere.

* A chat button in the corner of every page, with your logo and colour.
* An optional "Questions about this story?" box at the end of each post.
* A full search page with the `[opedd_search_agent]` shortcode. Choose it in the settings and your site's own search box opens it, with the answer and the articles it used.
* Subscribers only, if you want: the plugin tells Opedd "this reader is a subscriber" with a short signed pass. Nothing else about the reader is sent.
* New articles answer straight away, if you want: with your Opedd API key saved, each post is sent to Opedd as you publish or edit it, and taken out of search when you unpublish or delete it.

Your dashboard shows what readers asked, the answer each one got, the readers sent to your articles and to your Subscribe page, and the topics readers asked about that you haven't covered yet.

Opedd Search Agent needs an Opedd account with Opedd Pro (£49/month, 2,000 reader questions a month included). Questions your articles can't answer are not counted.

== External services ==

This plugin connects to Opedd, the service that writes the answers. It is required for the plugin to work.

* On every page where the chat button, the end-of-post box or the `[opedd_search_agent]` page is shown, the reader's browser loads the chat box script from `https://search.opedd.com/widget.js` and reads your public settings (name, logo, colour) from `https://api.opedd.com/site-search`.
* When a reader asks a question, the question, the address of the page they asked from, and the last two questions and answers of the conversation are sent to `https://api.opedd.com/site-search`. On subscribers-only sites a signed pass is sent too; it says only that the reader is a subscriber, for five minutes.
* When a reader opens the box, follows an answer to one of your articles or to your Subscribe page, or rates an answer, that event is sent, without any reader identity.
* Only if you save an Opedd API key: when you publish or edit a post, its title, address, text, publication date, author name, excerpt, featured image address, tags, first category and (if you set it with the `opedd_search_agent_audience` filter) who may read it are sent to `https://api.opedd.com/publishers-content`, so the search agent can answer from it. When you unpublish, trash or delete a post, its address is sent so it leaves search; republishing puts it back. Nothing about your readers is sent.
* Opedd does not set cookies and does not store who asked. The chat box keeps two small notes in the reader's own browser storage: that it already showed its one-time hint, and that it already offered your Subscribe page this visit. Questions, answers and the page address are kept for 90 days so you can see what your readers want.

Opedd terms: https://opedd.com/terms
Opedd privacy policy: https://opedd.com/privacy

== Installation ==

1. Install and activate the plugin.
2. In your Opedd dashboard, open Search agent, switch it on in Set up, and upgrade to Opedd Pro in Plan and billing.
3. In WordPress, go to Settings, Opedd Search Agent, and paste your site key (it starts with `ss_`; it is on the Set up tab of Search agent).
4. Optional: tick "Add a Questions about this story? box at the end of each post", and switch it on in Opedd too (Search agent, Answers and access).
5. Optional: add a page called "Search" containing `[opedd_search_agent]`.
6. Optional: paste an Opedd API key (Opedd, Settings, Developers) so new and edited posts are answered from straight away.

For subscribers-only search, create a pass secret in Search agent, Answers and access, and paste it into the plugin settings. It is shown once.

Being logged in does not make a reader a subscriber. Tell the plugin who your paying subscribers are: either enter the capability your membership plugin gives them in "Capability that marks a paying subscriber", or, if your subscribers are not WordPress users (a membership plugin or your own sign-in), use the `opedd_search_agent_is_subscriber` filter.

To mark which posts are for paying readers, return 'only_paid', 'only_free' or 'everyone' from the `opedd_search_agent_audience` filter. To send another post type (for example "analysis"), add it with the `opedd_search_agent_post_types` filter.

== Frequently Asked Questions ==

= Does it answer from other websites? =

No. Answers come only from your own articles that you have added to Opedd.

= What happens when the monthly limit is reached? =

The box tells readers it is back on the 1st of next month. Nothing is charged past 10,000 questions.

= How soon does a new article appear in answers? =

With an API key saved, within a few minutes of publishing. Edits are sent the same way. If Opedd can't be reached the plugin tries again over the next few hours; if Opedd refuses a post, the posts list marks it "Not sent to Opedd", and saving it again sends it again.

= Can I turn it off quickly? =

Yes. Pause it in your Opedd dashboard and the chat box disappears everywhere straight away.

== Changelog ==

= 0.5.1 =
* Being logged in no longer counts as being a paying subscriber. Choose who does with the new "Capability that marks a paying subscriber" setting or the `opedd_search_agent_is_subscriber` filter. If you use subscribers-only search, set one of these after updating.
* A wrong site key, pass secret or API key is no longer saved silently: the settings page says what was wrong and keeps the previous value.
* Changing a post's address takes the old address out of search.
* A post put back on the site is no longer taken out of search by a late unpublish.
* Setup help points to the current Search agent tabs: Set up, Answers and access, and Plan and billing.

= 0.5.0 =
* Optional Opedd API key: posts are sent to Opedd as you publish or edit them, in the background, so the search agent answers from new articles within minutes.
* Unpublishing, trashing or deleting a post takes it out of search; republishing puts it back.
* `opedd_search_agent_audience` and `opedd_search_agent_post_types` filters.

= 0.4.0 =
* Search page setting: choose the page holding `[opedd_search_agent]`. The chat button and end-of-post box send readers there.
* Optional: use it for your site's search box. WordPress searches go to the search page with the question already asked.

= 0.3.0 =
* Renamed Opedd Search Agent, the name used in the Opedd dashboard. The `[opedd_search_agent]` shortcode is new; `[opedd_ask]` still works.

= 0.2.1 =
* The chat box script is loaded with wp_enqueue_script.
* "Powered by Opedd" in the chat box is off unless you turn it on.
* Removing the plugin removes its settings.

= 0.2.0 =
* Optional box at the end of each post.
* Renamed in the Opedd dashboard: Search agent.

= 0.1.0 =
* Chat button, `[opedd_ask]` search page, signed subscriber pass.
