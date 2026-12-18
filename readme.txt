=== Markdown Git Publisher ===
Tags: markdown, github, git, webhook, translation
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish posts written in Markdown in a GitHub repository, public or private, and keep them up to date on every push.

== Description ==

Write your posts as Markdown files in a GitHub repository. Markdown Git Publisher imports them as WordPress posts and updates them each time you push.

Writers and translators work only in Git: review by pull request, permissions managed on the repository, no WordPress account to create.

* Public or private repository (fine-grained personal access token, read only).
* Front matter for the title, status, date, slug, categories, tags, excerpt, template and author.
* Markdown converted to HTML (CommonMark and GitHub Flavored Markdown: tables, task lists, autolinks).
* Signed GitHub webhook: posts are updated on every push to the chosen branch.
* "Synchronize now" button and a report of the last synchronization.
* Only changed files are downloaded (Git SHA comparison).
* The repository is the source of truth: a file removed from the repository moves its post to the trash.

= Front matter =

Every field is optional.

`
---
title: Welcome
status: publish        # draft (default) or publish
date: 2026-12-18 09:00 # site time; YYYY-MM-DD, YYYY-MM-DD HH:MM or YYYY-MM-DD HH:MM:SS
slug: welcome
categories: [News, Project]
tags: markdown
excerpt: A short summary.
template: template-full-width.php
author: jdoe           # login of an existing WordPress user
---

The content, in **Markdown**.
`

Without `title`, the file name is used. Missing categories and tags are created. An unknown author or template falls back to the default one, with a warning in the report. A file with an invalid front matter is skipped and listed in the report; the other files are still imported.

= The repository wins =

Each import rewrites the post from its file. A change made in WordPress to an imported post is lost the next time its file changes. The edit screen of an imported post shows a warning that says so.

= Hooks for developers =

* `mdgitpub_article_data` (filter): values read from the file, before saving.
* `mdgitpub_post_data` (filter): data passed to `wp_insert_post()` or `wp_update_post()`.
* `mdgitpub_source` (filter): replace the repository source, for example with a GitHub App.
* `mdgitpub_after_sync` (action): runs after each synchronization, with the report and its trigger (`manual` or `webhook`).

== External services ==

This plugin connects to the GitHub REST API (`https://api.github.com`) to read the Markdown files of the repository you configure. Nothing else is sent to GitHub, and no data is sent to any other service.

* When: when you click "Synchronize now", and when GitHub calls the webhook of your site after a push to the configured branch.
* What is sent: the repository name, the branch name, the identifiers (SHA) of the files to download and, if you saved one, your access token in the `Authorization` header. Like any HTTP request, it also reveals the IP address of your server.
* What is received: the list of files of the branch and the content of the changed Markdown files.

GitHub is provided by GitHub, Inc.: [Terms of Service](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > Markdown Git Publisher.
3. Enter the repository (owner/name), the branch and the folder of the posts.
4. For a private repository, create a fine-grained personal access token on GitHub (Settings > Developer settings > Personal access tokens > Fine-grained tokens), limited to this repository, with the "Contents: read" permission only. Paste it in the "Access token" field, or define it in `wp-config.php`: `define( 'MDGITPUB_GITHUB_TOKEN', 'github_pat_...' );`
5. Save, then click "Synchronize now" for the first import.
6. In the repository settings on GitHub, add a webhook: use the payload URL and the secret shown on the settings page, the content type `application/json` and the "Just the push event" option.

== Frequently Asked Questions ==

= Is the token stored safely? =

If the `MDGITPUB_GITHUB_TOKEN` constant is defined, it is used and nothing is stored. Otherwise the token is encrypted (libsodium) with a key derived from the secret keys of `wp-config.php`. It is never displayed again nor written to a log. If those keys change, enter the token again.

= Why is a webhook delivery marked as failed in GitHub? =

GitHub waits 10 seconds for an answer. A first import of many files can take longer: run it with the "Synchronize now" button. A delivery also fails when the synchronization stops on an error (refused token, empty folder…): the settings page explains why, and GitHub lets you redeliver it.

= My site runs locally. Can GitHub reach it? =

No. Use the "Synchronize now" button, or expose the site with a tunnel.

= What about images? =

Images keep their original address. An image stored in a private repository will not be displayed; use public addresses.

== Changelog ==

= 0.1.0 =
* First version: import from GitHub, signed webhook, settings page, French translation.
