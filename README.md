# JSDW Review Hub

Standalone WordPress plugin for guest reviews. Author: JS Design Works, LLC. Slug: `jsdw-review-hub`. Version: 1.0.0.

This plugin is reusable. Epic Rentals data is an optional bundled profile, including a sanitized copy of `profiles/epic/epic-source-map.csv`. After install, do not upload that CSV again.

## Install

1. Upload the `jsdw-review-hub` folder to `wp-content/plugins/`, or install the ZIP from Plugins > Add New > Upload Plugin.
2. Activate JSDW Review Hub.
3. Complete Review Hub > Setup Wizard.
4. Confirm mappings before any sync.

The plugin does not change booking, calendar, gallery, SEO, or theme files.

## Shortcodes

- `[jsdw_reviews]`
- `[jsdw_reviews property="the-sweet-escape" layout="property" limit="10" stars="5"]`
- `[jsdw_reviews layout="carousel" scope="portfolio" limit="10" autoplay="false"]`
- `[jsdw_reviews_directory]`
- `[jsdw_rating property="current" show_count="true"]`
- `[jsdw_reviews layout="grid" scope="portfolio" category="weddings" limit="6"]`
- `[jsdw_review_form property="current"]`

Place shortcodes in an Elementor Shortcode widget. The plugin does not overwrite Elementor content.

## CLI

```
wp jsdwrh status
wp jsdwrh load_epic
wp jsdwrh sync --provider=ownerrez --dry-run
wp jsdwrh rebuild
wp jsdwrh oalr_preview --file=/path/to/guest_reviews.html
wp jsdwrh rollback --batch=1
```

Seeding is restricted to disposable development sites with `JSDWRH_ALLOW_SEED`.

## Requirements

PHP 8.1 or later. WordPress 6.4 or later. Action Scheduler is bundled. WooCommerce is optional.

Live OwnerRez and Google connections require credentials and authorization that are not shipped with this plugin.
