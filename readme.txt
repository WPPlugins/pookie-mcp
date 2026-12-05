=== Pookie MCP ===
Contributors: sovlix
Tags: ai, mcp, mcp-server, ai-agent, assistant
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI assistant and MCP server that drafts content and proposes edits. Nothing goes live until a person reviews the change and applies it.

== Description ==

Pookie MCP lets an AI assistant help with the writing side of your site while a person stays in charge of what gets published. It works in two places: as an MCP server that AI apps such as Claude Desktop, Claude Code, Cursor and VS Code can connect to, and as an assistant inside wp-admin. Both use the same small set of tools and the same review queue.

MCP is the Model Context Protocol, an open standard that lets an AI app use tools on another system. Instead of copying your content into a chat window and pasting the answer back, the assistant can read your posts and pages, write drafts, and suggest changes, all inside the limits described below.

= What the assistant can do =

The assistant has seven tools, and only these seven:

* **List posts and pages**, with an optional search.
* **Read one post or page** it is allowed to see: title, content, excerpt, status, categories, tags and featured image. Other people's drafts, private posts and password-protected content stay hidden.
* **List categories and tags.**
* **List images** in the media library.
* **Create a draft** post or page. It is always saved as a draft, never published.
* **Propose a change** to a post or page: title, content, excerpt, categories, tags or featured image. The live page does not change.
* **Check a proposal** it made, to see whether it was applied or rejected.

= What it cannot do =

The assistant cannot publish, schedule or delete anything, cannot change a published page directly, and has no tools for settings, plugins, themes, users, comments, files, the database or anything outside posts and pages. It cannot see email addresses, custom fields or server details.

= How review works =

Every change to existing content arrives as a proposal in **Pookie MCP > Proposals**. Each proposal shows the fields that would change, old value beside new, and the full change line by line when it is long. An administrator who can also edit that post applies or rejects it. If the post was edited after the proposal was made, applying it is refused, so newer work is never overwritten.

The one exception is a draft the assistant itself created through the same connection. It is not live and belongs to nobody else, so the assistant can keep editing it directly until a person publishes it.

Changes applied from a proposal, and drafts the assistant created, are recorded in **Activity** with a button a logged-in person can use to put them back.

= How an AI app connects =

The connection is switched off when the plugin is installed. To connect an AI app, an administrator:

1. Creates a dedicated **AI agent account**. It is a normal WordPress user with a restricted role that can read and edit drafts only. It cannot publish, delete, or edit other people's content, and it has no administrative access.
2. Creates a **connection** for that account. This makes a WordPress Application Password for the agent account, shown once, together with ready-to-copy settings for the AI app.

The AI app signs in with that Application Password, the same mechanism WordPress core provides for its own REST API. Only agent accounts can connect; credentials of any other user are refused. Every tool checks the agent account's WordPress permissions on the specific post or page it touches, and a connection can be revoked at any time from the Connections screen.

= The assistant inside wp-admin =

**Ask Pookie** is a chat screen in wp-admin for administrators who do not use a separate AI app. It uses the same seven tools, and the changes it suggests go to the same Proposals queue. Its tools run with the permissions of the person using it, so it can read what that person can read, including their drafts and private posts. It talks to whichever AI provider WordPress itself is configured with, so Pookie MCP never asks for an API key.

= Before you connect =

The **Health** screen checks that the connection endpoint can be reached and names what is in the way when it cannot: a firewall rule, a security plugin, a missing permalink structure, or output from another plugin that breaks the response.

== External services ==

This plugin can exchange data with services outside your site in the situations below. None of them happen on their own: each is started by an administrator, or by an AI app an administrator connected.

**1. The AI provider configured in WordPress (Ask Pookie only)**

When you use Ask Pookie, your question is sent to the AI provider that WordPress itself is configured to use, through the AI client built into WordPress. Pookie MCP does not store API keys and does not choose the provider.

* **What is sent:** the question you type, the recent part of that conversation, the descriptions of the seven tools, and the results of any tools the assistant uses while answering (for example the title and content of a post it reads). Because the tools run with your own permissions, this can include private posts and drafts you are able to read. If you tick "Include this screen", it also sends the name of the admin screen you are on, or the title and id of the post you are editing.
* **When:** only when you press Send in Ask Pookie.
* **Which provider and its terms:** the one configured in your WordPress AI settings. That provider's terms of use and privacy policy apply to what is sent. The provider is added to WordPress by core or by a provider plugin you install, and that plugin names the service and links its terms and privacy policy.

If no AI provider is configured, Ask Pookie says so and sends nothing.

**2. AI apps you connect (MCP)**

When you connect an AI app such as Claude Desktop, Claude Code, Cursor or VS Code, that app sends requests to your site, and your site answers within the limits above. Your site does not contact the app on its own.

* **What leaves your site:** only the results of the seven tools listed above, limited to posts and pages the agent account is allowed to read.
* **When:** only while a connection exists and only when the app sends a request.
* **Terms:** the AI app's own terms of use and privacy policy apply to what it receives. You can revoke a connection at any time.

**3. mcp-remote, on your own computer (Claude Desktop and "Other" settings only)**

Some AI apps cannot send a sign-in header to a remote server themselves. For those, the settings Pookie MCP shows run mcp-remote (https://www.npmjs.com/package/mcp-remote), an open-source package from npm, on your own computer through npx. It passes the app's requests on to your site and keeps the connection's Application Password on that computer. Your site does not contact it, and nothing is sent to its authors. It needs Node.js on that computer.

**4. Checking your own site (Health)**

The Health screen sends a request from your site to its own address, to see whether the connection endpoint answers. No third party is contacted.

Pookie MCP does not collect usage data, telemetry or analytics, and sends nothing to Sovlix.

== Privacy Policy ==

Pookie MCP has no server of its own and collects nothing for itself. Everything it stores (conversations, connections, proposals and history) lives in your own site's database. Conversations support WordPress's Export Personal Data and Erase Personal Data tools and are deleted automatically after 30 days. Change history and answered proposals are kept for 30 days and the request log for 90 days.

The only data that leaves your site is described under External services above. The plugin also adds suggested text to your site's privacy policy guide.

== Installation ==

1. Install Pookie MCP from Plugins > Add New, or upload the plugin folder to wp-content/plugins.
2. Activate it, then open Pookie MCP in the admin menu. Setup checks your site first.
3. Create the AI agent account, then create a connection and copy the settings into your AI app.

To use Ask Pookie, the assistant inside wp-admin, WordPress 7.0 or newer is needed, with an AI provider configured in its own settings. The rest of the plugin works on WordPress 6.9 without it.

== Frequently Asked Questions ==

= What is an MCP server? =

MCP is the Model Context Protocol, an open standard that lets an AI app use tools on another system. An MCP server offers those tools. Here, the tools are the seven content tools listed in the description.

= Which AI apps can connect? =

Apps that can connect to a remote MCP server, for example Claude Desktop, Claude Code, Cursor and VS Code. Claude Code, Cursor and VS Code send the sign-in header themselves. For Claude Desktop, and for other apps that cannot, the settings run the mcp-remote bridge on your computer (see External services). The Connections screen shows the settings to copy for each.

= Can the assistant publish or delete anything? =

No. It can only create drafts and propose changes. Publishing, scheduling and deleting have no tools, and the agent account does not have those permissions in WordPress either.

= Who applies a proposal? =

An administrator who also has permission to edit that post or page. Applying is refused if the post changed after the proposal was made.

= Why does it need a separate agent account? =

So the AI app never uses an administrator's credentials. The agent account has a restricted role, its own Application Password, and can be revoked without affecting anyone else.

= Can I undo a change? =

Yes, from Activity, as a logged-in user. Drafts the assistant created and changes applied from proposals each have a button to put them back. Undo is refused if the content was edited again afterwards, so newer work is kept.

= What happens when I deactivate or delete the plugin? =

Deactivating removes the agent account's role, so its Application Passwords carry no permissions until the plugin is activated again. Deleting the plugin also removes its tables, settings and the agent account's Application Passwords. The agent account itself is kept without a role, because it is the author of drafts you may want to keep. You can delete it from Users.

= Does this send my content to an AI company? =

Only in the cases listed under External services: when you use Ask Pookie, or when an AI app you connected asks for a post or page. The Privacy screen in wp-admin lists the same information.

= Why will an AI app not connect? =

Open Health. It runs its checks and shows the evidence for each, so a failure names the cause, such as a firewall rule or a security plugin, rather than a generic error.

= Is the source code included? =

Yes. The admin screen styles are written in Tailwind CSS and compiled before release. The plugin ships the compiled stylesheet (assets/css/pookie-mcp.css), its human-readable source (assets/css/admin.src.css) and the Tailwind configuration (tailwind.config.js). To rebuild it, run `npm install` and then `npm run build`. The JavaScript ships as plain, unminified source.

== Credits ==

* Icons from [Lucide](https://lucide.dev), ISC License.
* Admin styles compiled with [Tailwind CSS](https://tailwindcss.com), MIT License.

== Screenshots ==

1. Setup checks your site before anything can connect.
2. Connections: the agent account and the settings to copy into an AI app.
3. Proposals: each suggested change with old and new values side by side.
4. Activity: changes and drafts, with a button to put them back.
5. Ask Pookie, the assistant inside wp-admin.
6. Health: each check with its evidence.

== Changelog ==

= 1.0.0 =
* Initial release 1.0.0.
