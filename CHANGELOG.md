# Changelog

## 1.2.0

- Property filter defaults to a dropdown. Display settings can turn the property filter and property pills on or off.
- Display settings include color controls for stars, titles, descriptions, and the rest of the review UI.
- Default sort is direct bookings first by recent date, then other sources by recent date.
- Existing installs receive the new defaults on upgrade without replacing stored reviews or page content.
- Homepage and landing-page reviews link to the assigned property page. Property pages do not repeat that link.
- Review lists and individual reviews use readable HTML plus Review and AggregateRating structured data.

## 1.1.0

- Durable CSV and JSON review import with column mapping, property matching, held-row review, chunked commit, and owned batch rollback.
- New imports stay pending moderation and unpublished.
- Database schema 1.1.0 adds private preview, row, journal, and mapping preset tables.

## 1.0.0

- Initial JSDW Review Hub release.
- Generic install with no bundled client property list, client domain, or client review-page URL.
- Property post type and testimonials page discovery from the current site.
- Property rail, homepage rail, testimonials directory, rating, and review form shortcodes.
- Read-only OwnerRez and Guesty adapters, Google link-only defaults, authorized HTML archive importer, and duplicate queue.
- Weekly Action Scheduler jobs. Guest page rendering does not call external review APIs.
