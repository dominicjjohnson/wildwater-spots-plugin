# Wildwater Spots

A WordPress plugin that creates one fast, server-rendered page per open-water location (beach, lake, river) with its latest official water quality. The pages are built for people arriving from search ("is X beach safe to swim?"), not just people browsing your site.

- **One page per spot** at `/{base}/{spot}/` (base is configurable, default `wild-swimming`), plus a listing page at `/{base}/` and county pages at `/{base}/county/{county}/`.
- **Synced nightly** from open data. Ships with the Environment Agency bathing water source (≈460 designated bathing waters in England: classification, latest E. coli and enterococci sample, pollution risk warnings, and the EA's written profile for each site).
- **Your edits are never overwritten.** The sync owns only its own hidden `_wws_*` fields. Post content, excerpt, featured image, county and the "Location notes" fields (access, parking, facilities, safety, swimming status) are yours.
- **SEO**: all key content is plain HTML; schema.org `Beach` / `LakeBodyOfWater` / `RiverBodyOfWater` JSON-LD with coordinates; generated titles and meta descriptions (only where you haven't written your own); a page's modified date changes when a new reading arrives, so sitemaps report fresh `lastmod`. With Yoast SEO, spots and counties appear in `sitemap_index.xml` automatically. Submit that one URL to Google Search Console.
- **Blocks** (no build step):
  - **Water spots map**: map plus list. Show all spots, those within a distance of a place, one county, or the county of the page being viewed. Visitors can search by town, postcode or "near me" (via [postcodes.io](https://postcodes.io)) and filter by name.
  - **Water spot details**: the full spot page body, used by the single template.
- **Templates**: block themes get Site-Editor-editable templates using the theme's own header and footer; classic themes get a PHP fallback (override with `single-wildwaterspot.php` etc. in the theme).
- **Product links**: up to three products shown on every spot page (WooCommerce product IDs or plain URLs).

## Requirements

WordPress 6.7+, PHP 7.4+.

## Setup

1. Activate the plugin.
2. Run the first sync: `wp wildwater sync` (or **Water spots → Settings & sync → Sync now**). The first run makes about 930 requests to the EA and takes a few minutes. The EA throttles bursts; the plugin retries with back-off.
3. **Water spots → Settings & sync**: set the URL base, disclaimer and product links.
4. Add `/{base}/` to your menu.
5. Submit your sitemap to Google Search Console.

### Nightly sync

WP-Cron runs it daily at 03:15 by default. A real server cron is more reliable. Pick "Server cron job" in settings, then add:

```
15 3 * * * cd /path/to/wordpress && wp wildwater sync --quiet
```

Nightly runs only fetch samples and profiles that changed, usually in a few seconds.

`wp wildwater status` shows the last run.

## Adding a data source

Extend `WWS_Source` (see `includes/sources/class-wws-source.php`) and register it:

```php
add_filter( 'wildwater_spots_sources', function ( $sources ) {
	$sources['my_source'] = new My_Source();
	return $sources;
} );
```

A source returns spots with a stable `external_id`, name, coordinates, county and a `meta` array of `_wws_*` values, and renders its own readings section on the page. Set `_wws_status` to one of `excellent`, `good`, `sufficient`, `poor`, `closed`, `unknown` to colour pins.

## Filters

| Filter | Purpose |
| --- | --- |
| `wildwater_spots_sources` | Add or remove data sources |
| `wildwater_spots_statuses` | Status labels and colours |
| `wildwater_spots_water_types` | Water type labels |
| `wildwater_spots_ea_county_map` | Map EA district names to counties |
| `wildwater_spots_new_post_status` | Status for newly created spots (default `publish`) |
| `wildwater_spots_json_ld` | Adjust the schema.org output |

Action `wildwater_spots_synced` fires after each sync with a summary.

## Data and licences

- Environment Agency bathing water data and profile photos: © Environment Agency, [Open Government Licence v3.0](https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/). Attribution is shown on every page.
- Map tiles © OpenStreetMap contributors.
- Leaflet 1.9.4 (BSD-2-Clause) is bundled in `assets/vendor/leaflet`.

## Licence

GPL-2.0-or-later.
