# Changelog

## 1.3.8

- Property All reviews dialogs load 24 reviews on the first page and on each Load more. Load more stays hidden when the current filters leave 24 or fewer reviews.

## 1.3.7

- Hospitality property review dialogs and the single-review popup show the same star meter as the property rail, including partial stars. The accessible label stays "N out of 5 stars".

## 1.3.6

- Property review dialog fallbacks no longer nest a second noscript inside a card. Long reviews in that fallback show the full text.

## 1.3.5

- A hospitality property rail with one review uses the available width, and hides the range, progress track, and All reviews when there is nothing to scroll.
- Hospitality property rails and their dialogs say review when the count is 1.

## 1.3.4

- Hospitality testimonials and property review dialogs can filter by source. Direct is listed first when Direct reviews exist, and Direct is no longer a sort option.
- Hospitality sort defaults to Most recent, so the selected sort matches the review order.

## 1.3.3

- Hospitality rails keep the property name in its own capitalization, show more of each review, and offer Read more only when the review is longer.
- When a site hides unknown sources, the public reviews REST filter list also omits Unknown.

## 1.3.2

- Property and homepage rails rebuild public cards from current review rows so site filters, including hidden unknown sources, apply to cached rail payloads.
- When a site hides unknown sources, the Unknown option is also omitted from source filters.

## 1.3.1

- Hospitality mobile toolbar keeps search full width above the Filters button and sort control.

## 1.3.0

- Adds an optional hospitality presentation. Classic markup, default sort, and directory page size stay unchanged unless a site opts in.
- Directory requests accept `limit` or `per_page`. Interactive filters debounce search, ignore stale responses, and keep a no-JavaScript submit button.
- Public cards can include a property image and neighborhood when a site supplies them. Unknown sources stay hidden only when a site asks.
- Opted-out properties stay out of public filters, rails, and review queries.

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
