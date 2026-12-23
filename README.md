# JSDW Review Hub

Standalone WordPress plugin for guest reviews. Author: JS Design Works, LLC. Slug: `jsdw-review-hub`. Version: 1.2.0.

This plugin installs on any WordPress site. It does not ship a client property list, client domain, or client review-page URL. Property post types and the testimonials page are discovered from the current site.

## Install

1. Upload the `jsdw-review-hub` folder to `wp-content/plugins/`, or install the ZIP from Plugins > Add New > Upload Plugin.
2. Activate JSDW Review Hub.
3. Complete Review Hub > Setup Wizard.
4. Confirm mappings before any sync.

The plugin does not change booking, calendar, gallery, or theme files. Review Hub can output its own review structured data when that display setting is on.

Uploading a newer plugin ZIP over an existing install keeps reviews, mappings, and shortcodes. Version 1.2.0 then applies the direct-first sort, property dropdown, and structured data defaults.

## Shortcodes

- `[jsdw_reviews]`
- `[jsdw_reviews property="property-slug" layout="property" limit="10" stars="5"]`
- `[jsdw_reviews layout="carousel" scope="portfolio" limit="10" autoplay="false"]`
- `[jsdw_reviews_directory]`
- `[jsdw_reviews_directory property_filter="dropdown"]`
- `[jsdw_reviews_directory property_filter="pills"]`
- `[jsdw_reviews_directory property_filter="none"]`
- `[jsdw_rating property="current" show_count="true"]`
- `[jsdw_reviews layout="grid" scope="portfolio" category="events" limit="6"]`
- `[jsdw_review_form property="current"]`

Place shortcodes in an Elementor Shortcode widget. The plugin does not overwrite Elementor content.

Homepage Read more uses the testimonials page discovered on the current site. If no testimonials page is found, the plugin does not invent a review-page URL.

## Connections

OwnerRez and Guesty are read-only connections. Both report Needs credentials until credentials are stored, and neither is marked Connected until a live test succeeds.

- OwnerRez: Review Hub > Sources. Personal Access Token or environment variables `JSDWRH_OWNERREZ_EMAIL` and `JSDWRH_OWNERREZ_TOKEN`.
- Guesty: Review Hub > Sources. Open API client ID and client secret, or environment variables `JSDWRH_GUESTY_CLIENT_ID` and `JSDWRH_GUESTY_CLIENT_SECRET`.

## CLI

```
wp jsdwrh status
wp jsdwrh preview_discovered
wp jsdwrh sync --provider=ownerrez --dry-run
wp jsdwrh sync --provider=guesty --dry-run
wp jsdwrh rebuild
wp jsdwrh html_preview --file=/path/to/reviews.html
wp jsdwrh rollback --batch=1
wp jsdwrh csv_preview --file=/path/to/reviews.csv --provider=ownerrez
wp jsdwrh csv_import --preview=1 --ack-held
wp jsdwrh csv_rollback_preview --batch=1
```

Seeding is restricted to disposable development sites with `JSDWRH_ALLOW_SEED`.

## Requirements

PHP 8.1 or later. WordPress 6.4 or later. Action Scheduler is bundled. WooCommerce is optional.

Live OwnerRez, Guesty, and Google connections require credentials and authorization that are not shipped with this plugin.
