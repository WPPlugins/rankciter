=== RankCiter: SEO & AI Visibility Checker ===
Contributors: rankciter
Tags: ai, chatgpt, seo, ai crawlers, llm
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See when ChatGPT and other AI tools read your site, which visitors they send you, and how ready each page is to be quoted in AI answers.

== Description ==

More people now ask ChatGPT, Perplexity, Gemini and Claude for recommendations instead of searching Google. This plugin shows you, inside WordPress, how AI tools are using your site, and what to improve so they quote it.

**Free, with no account:**

* **AI crawler visits.** See which AI crawlers read your site (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Applebot, Amazonbot, Meta and more), how often, and which pages.
* **Live AI lookups.** See when ChatGPT, Claude or Perplexity fetched one of your pages on demand, which usually happens while answering a user's question. Visits are identified by user agent, so treat the counts as a guide, not an exact log.
* **Visitors from AI.** Count the people who clicked through to your site from ChatGPT, Perplexity, Gemini, Copilot, Claude and other assistants, and the pages they landed on. Works with page caching and needs no Google Analytics.
* **Pages AI hasn't read.** A list of published pages no AI crawler has requested in 90 days, so you know which ones to link to.
* **AI-ready score for every post and page.** A 0 to 100 score in the editor and the posts list, with plain-English fixes: start with a short direct answer, use question subheadings, add an FAQ, include specific facts, keep the page current and indexable.
* **Two checks that can hide a whole site.** Whether "Discourage search engines" is switched on, and whether robots.txt blocks AI crawlers.

**With a RankCiter account (optional):**

* **Does ChatGPT recommend you?** RankCiter asks ChatGPT and Gemini the questions your customers ask, and shows here whether your business was named and who was named instead.
* **Site Fixes.** Page titles, meta descriptions and image alt text you approve in RankCiter are applied to the site automatically, through Rank Math, Yoast SEO or SEOPress. Every change is backed up and can be undone.

RankCiter is SEO reporting software for agencies and business owners: Search Console, GA4, rank tracking, site audits and AI visibility in one report. A 7-day free trial is available at [rankciter.com](https://rankciter.com/?utm_source=wordpress&utm_medium=readme).

**Privacy.** The plugin stores daily counts per AI source and page in your own database. It does not store IP addresses, does not set cookies and does not track individual visitors. Data older than 90 days is deleted automatically.

== Installation ==

1. Install and activate the plugin from Plugins > Add New.
2. Open **RankCiter** in the admin menu. Counting starts straight away; AI crawlers usually appear within a few days.
3. Optional: to connect a RankCiter account, open RankCiter > RankCiter account and paste the site key from RankCiter (client report > Site Fixes > Create site key).

== Frequently Asked Questions ==

= Does this slow down my site? =

No. For normal visitors the plugin only compares the browser name with a short list, which takes microseconds. A small script (under 1 KB) runs on the front end and only sends a request when a visitor arrives from an AI assistant.

= I use a page cache. Are AI crawler visits still counted? =

Visitors from AI are always counted. AI crawler visits are counted when WordPress handles the request; if your cache serves a stored copy, WordPress doesn't run and that visit isn't seen. The AI visits tab shows the list of AI user agents to add to your cache's "do not cache user agents" setting so every visit is counted.

= How do I know counting works on my site? =

Open RankCiter > AI visits and click Run self-test. It checks the database table, that your pages include the counting script, that visitor reports reach the site, and that AI crawler visits get past your page cache. It tells you what to change if something fails, and adds nothing to your numbers.

= Can someone fake an AI crawler? =

Crawlers are recognised by their user agent, which can be imitated. The numbers are a good guide to trends, not an exact audit.

= Do I need a RankCiter account? =

No. Everything in the free list works without an account and nothing is sent anywhere. An account adds the ChatGPT and Gemini answer checks and Site Fixes.

= What does the AI-ready score check? =

Whether the page can be shown in search, starts with a short direct answer, has question-style subheadings, has an FAQ, includes specific facts and numbers, is easy to scan, is long enough to answer the question, and was updated in the last 12 months with an author. It is a guide to good practice, not a promise that AI tools will quote the page.

== External services ==

This plugin connects to RankCiter (https://rankciter.com) **only after you save a RankCiter site key** under RankCiter > RankCiter account. Without a key it makes no outside requests.

When a key is saved:

* Every 5 minutes, and when you click "Check for fixes now", the site asks https://rankciter.com/api/connect/jobs for fixes approved in RankCiter and reports which ones were applied or failed. It sends the site key, the site's home URL, the WordPress version, the plugin version and which SEO plugin is active.
* When you open the RankCiter screen, at most every 6 hours, it reads the site's AI visibility summary from https://rankciter.com/api/connect/summary, sending the same details.

No visitor data, AI visit counts or content is sent. RankCiter [Terms of Service](https://rankciter.com/terms) and [Privacy Policy](https://rankciter.com/privacy).

== Screenshots ==

1. Overview: AI crawler reads, live AI lookups, visitors from AI and the average AI-ready score.
2. AI visits: which AI tools read the site, which pages, and pages they haven't read.
3. AI-ready pages: every page scored, weakest first, with what to fix.
4. The AI-ready score box in the editor.
5. Optional RankCiter account: whether ChatGPT and Gemini name your business, and who they name instead.

== Changelog ==

= 1.0.7 =
* AI-ready score now reads pages built with Elementor directly, so FAQ accordions and question headings added in Elementor are counted.
* Logo and menu headings in the page no longer hide the opening answer.

= 1.0.6 =
* Clarified how live AI lookups are counted.

= 1.0.5 =
* "Pages AI crawlers haven't read" says how long counting has run, so a long list in the first weeks isn't alarming.

= 1.0.4 =
* New Self-test on the AI visits screen: checks that AI visits can be counted on your site, without adding to your numbers.
* The site key is kept when the older RankCiter Connect plugin is deleted.

= 1.0.3 =
* Visits tagged utm_source=chatgpt.com are counted even after a reload or redirect.

= 1.0.2 =
* Works on older MySQL and MariaDB servers, and shows a clear message if the counts table can't be created.
* Diagnostics line on the AI visits screen.

= 1.0.1 =
* Visitors from AI are now counted on sites where a speed plugin delays scripts.

= 1.0.0 =
* First release: AI crawler visits, live AI lookups, visitors from AI, AI-ready scores, robots.txt and search visibility checks, optional RankCiter account with Site Fixes.
