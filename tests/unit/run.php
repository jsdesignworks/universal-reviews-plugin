<?php
/**
 * Standalone unit tests that do not require WordPress.
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

$failures = 0;
$passes   = 0;

function jsdwrh_assert( $cond, $msg ) {
	global $failures, $passes;
	if ( $cond ) {
		++$passes;
		echo "PASS  $msg\n";
	} else {
		++$failures;
		echo "FAIL  $msg\n";
	}
}

// Minimal stubs.
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}

require_once dirname( __DIR__, 2 ) . '/includes/IDs.php';
require_once dirname( __DIR__, 2 ) . '/includes/Score.php';
require_once dirname( __DIR__, 2 ) . '/includes/Text.php';
require_once dirname( __DIR__, 2 ) . '/includes/Import/OalrParser.php';
require_once dirname( __DIR__, 2 ) . '/includes/Import/CsvParser.php';

use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Import\CsvParser;
use JSDW\ReviewHub\Import\OalrParser;
use JSDW\ReviewHub\Score;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}
if ( ! defined( 'JSDWRH_PATH' ) ) {
	define( 'JSDWRH_PATH', dirname( __DIR__, 2 ) . '/' );
}

$id = '1584564011533642394';
jsdwrh_assert( IDs::str( $id ) === $id, '19-digit ID stays a string' );
jsdwrh_assert( IDs::json_round_trip( $id ) === $id, '19-digit ID survives JSON round trip' );
jsdwrh_assert( IDs::ownerrez_numeric( 'ORP424412' ) === '424412', 'ORP prefix stripped without numeric cast loss' );
jsdwrh_assert( IDs::is_digit_id( $id ), 'digit ID accepted' );

jsdwrh_assert( 4.67 === Score::average( 14, 3 ) || abs( Score::average( 14, 3 ) - 4.67 ) < 0.001, 'average uses sum and count' );
jsdwrh_assert( null === Score::average( 0, 0 ), 'no average without scores' );
jsdwrh_assert( Score::is_maximum( 5, 5 ), 'genuine five-star maximum' );
jsdwrh_assert( ! Score::is_maximum( 4, 5 ), 'four is not maximum' );
jsdwrh_assert( 4.5 === Score::to_five( 9, 10 ), 'approved 10-point conversion' );
jsdwrh_assert( null === Score::to_five( 8, 7 ), 'unapproved scale rejected' );

jsdwrh_assert( Text::normalize_compare( "Hello&nbsp;World" ) === 'hello world', 'normalize entities and case' );
jsdwrh_assert( Text::is_formula( '=CMD()' ), 'CSV formula detected' );
jsdwrh_assert( ! Text::is_formula( 'Family reunion' ), 'plain text is not a formula' );

$fp1 = Text::fingerprint( array( 'estate' => '1', 'unit' => '0', 'source' => 'google', 'author' => 'A', 'scale' => '5', 'date' => '2026-01-01', 'precision' => 'day', 'text' => 'Nice stay' ) );
$fp2 = Text::fingerprint( array( 'estate' => '1', 'unit' => '0', 'source' => 'google', 'author' => 'A', 'scale' => '5', 'date' => '2026-01-01', 'precision' => 'day', 'text' => 'Nice  stay' ) );
jsdwrh_assert( $fp1 === $fp2, 'fingerprint ignores extra whitespace' );
$fp3 = Text::fingerprint( array( 'estate' => '1', 'unit' => '0', 'source' => 'google', 'author' => 'B', 'scale' => '5', 'date' => '2026-01-01', 'precision' => 'day', 'text' => 'Nice stay' ) );
jsdwrh_assert( $fp1 !== $fp3, 'different authors are not the same fingerprint' );

$html = '<div class="rev" data-c="HH"><div class="rstars" role="img" aria-label="5 out of 5 stars">★★★★★</div><p>Great weekend with the family.</p><div class="rmeta"><b>Pat Q</b><span>Harbor House · via Google</span></div></div>';
$parsed = OalrParser::parse( $html );
jsdwrh_assert( 1 === $parsed['total'], 'HTML archive parser reads a review block' );
jsdwrh_assert( 'hh' === $parsed['records'][0]['estate_key'], 'HTML archive parser keeps the snapshot property code' );
jsdwrh_assert( 'google' === $parsed['records'][0]['origin_source'], 'HTML archive parser preserves Google origin' );
jsdwrh_assert( null === $parsed['records'][0]['review_date'], 'missing dates stay missing' );
jsdwrh_assert( array() === OalrParser::code_map(), 'no client property code map is bundled' );

$csv = CsvParser::parse( "estate_key,listing_id\nharbor,1584564011533642394\n" );
jsdwrh_assert( '1584564011533642394' === $csv['rows'][0]['listing_id'], 'CSV listing ID remains a string' );
$formula = CsvParser::parse( "estate_key,body\nharbor,=1+1\n" );
jsdwrh_assert( empty( $formula['errors'] ) && '=1+1' === $formula['rows'][0]['body'], 'CSV keeps formula-looking review text for storage' );
$quoted = CsvParser::parse( "estate_key,body,display_name\nharbor,\"Kitchen, porch, and \"\"quiet\"\" rooms.\",\"Renée\"\n" );
jsdwrh_assert( 'Kitchen, porch, and "quiet" rooms.' === $quoted['rows'][0]['body'], 'CSV keeps quoted commas and escaped quotes' );
$bom = CsvParser::parse( "\xEF\xBB\xBFestate_key,listing_id\nharbor,00123\n" );
jsdwrh_assert( '00123' === $bom['rows'][0]['listing_id'], 'CSV strips a UTF-8 BOM and keeps leading zeros' );
$multi = CsvParser::parse( "estate_key,body\nharbor,\"Line one\nLine two\"\n" );
jsdwrh_assert( 1 === count( $multi['rows'] ) && false !== strpos( $multi['rows'][0]['body'], 'Line two' ), 'CSV keeps an embedded newline as one record' );
$bad_width = CsvParser::parse( "estate_key,body\nharbor\n" );
jsdwrh_assert( ! empty( $bad_width['errors'] ), 'CSV reports an unexpected field count' );
$dup_header = CsvParser::parse( "estate_key,estate_key\nharbor,harbor\n" );
jsdwrh_assert( ! empty( $dup_header['errors'] ), 'CSV rejects duplicate headers' );

$live = '/tmp/inspect/oalr-reviews.html';
if ( is_readable( $live ) ) {
	$live_parsed = OalrParser::parse( file_get_contents( $live ) );
	jsdwrh_assert( $live_parsed['total'] > 0, 'HTML snapshot parse returns review rows' );
}

require_once dirname( __DIR__, 2 ) . '/includes/Providers/ProviderInterface.php';
require_once dirname( __DIR__, 2 ) . '/includes/Providers/OwnerRez.php';

$fixture = array(
	'id'              => 9001,
	'property_id'     => 424412,
	'listing_site'    => 'Airbnb',
	'listing_site_id' => '1584564011533642394',
	'date'            => '2026-08-12',
	'display_name'    => 'Pat Q',
	'stars'           => 5,
	'title'           => 'Great weekend',
	'body'            => 'The kitchen made group meals easy.',
	'reviewer'        => 'guest',
	'active'          => true,
	'guest'           => array( 'email' => 'hidden@example.com' ),
);
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value, $autoload = true ) {
		return true;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( (string) $text );
	}
}
require_once dirname( __DIR__, 2 ) . '/includes/Settings.php';
$or = new \JSDW\ReviewHub\Providers\OwnerRez();
$norm = $or->normalize( $fixture );
jsdwrh_assert( is_array( $norm ) && '1584564011533642394' === $norm['origin_review_id'], 'OwnerRez fixture keeps 19-digit listing site ID' );
jsdwrh_assert( 'airbnb' === $norm['origin_source'], 'OwnerRez fixture preserves Airbnb origin' );
jsdwrh_assert( ! isset( $norm['guest'] ) && false === strpos( wp_json_encode( $norm ), 'hidden@example.com' ), 'Guest identity is discarded' );
$host = $fixture;
$host['reviewer'] = 'host';
jsdwrh_assert( null === $or->normalize( $host ), 'Host reviews of guests are excluded' );

require_once dirname( __DIR__, 2 ) . '/includes/Providers/Guesty.php';
$guesty = new \JSDW\ReviewHub\Providers\Guesty();
$g_status = $guesty->status();
jsdwrh_assert( 'needs_credentials' === $g_status['state'], 'Guesty stays needs credentials without a client secret' );
$g_test = $guesty->test_connection();
jsdwrh_assert( empty( $g_test['ok'] ), 'Guesty test does not succeed without credentials' );
$g_norm = $guesty->normalize(
	array(
		'_id'              => 'rev1',
		'listingId'        => 'list1',
		'channelId'        => 'airbnb2',
		'externalReviewId' => '1584564011533642394',
		'createdAt'        => '2026-08-12T00:00:00Z',
		'rawReview'        => array(
			'overall_rating' => 5,
			'public_review'  => 'The kitchen made group meals easy.',
			'reviewer'       => array( 'first_name' => 'Pat', 'email' => 'hidden@example.com' ),
		),
	)
);
jsdwrh_assert( is_array( $g_norm ) && '1584564011533642394' === $g_norm['origin_review_id'], 'Guesty fixture keeps a long origin review ID' );
jsdwrh_assert( 'airbnb' === $g_norm['origin_source'], 'Guesty fixture preserves Airbnb origin' );
jsdwrh_assert( false === strpos( wp_json_encode( $g_norm ), 'hidden@example.com' ), 'Guesty guest email is discarded' );

$hospitality_css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/hospitality.css' );
$frontend_css    = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/frontend.css' );
$rail_tpl        = (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/rail.php' );
$renderer_src    = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Frontend/Renderer.php' );
$frontend_js     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/frontend.js' );
$plugin_main     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/jsdw-review-hub.php' );
$hospitality_dir = (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/directory-hospitality.php' );
$classic_dir     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/directory.php' );
$display_src     = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Frontend/Display.php' );
jsdwrh_assert( false !== strpos( $frontend_css, '.jsdwrh-label{font-size:11px;letter-spacing:.15em;font-weight:800;text-transform:uppercase' ), 'classic labels stay uppercase' );
jsdwrh_assert( false !== strpos( $hospitality_css, '.jsdwrh-hospitality .jsdwrh-label{font-size:1.15rem;letter-spacing:0;font-weight:600;text-transform:none}' ), 'hospitality labels keep the stored capitalization' );
jsdwrh_assert( false !== strpos( $hospitality_css, '.jsdwrh-hospitality .jsdwrh-rail .jsdwrh-card p{display:block;overflow:visible;-webkit-line-clamp:unset}' ), 'hospitality rail reviews are not forced into the classic three-line clamp' );
jsdwrh_assert( false !== strpos( $renderer_src, "__( 'Five-star stays', 'jsdw-review-hub' )" ), 'classic rails keep the Five-star stays heading' );
jsdwrh_assert( false !== strpos( $renderer_src, "__( 'Guest reviews', 'jsdw-review-hub' )" ), 'hospitality rails can use the Guest reviews heading' );
jsdwrh_assert( false !== strpos( $rail_tpl, "__( 'View more', 'jsdw-review-hub' )" ), 'classic property rails keep View more' );
jsdwrh_assert( false !== strpos( $rail_tpl, "__( 'All reviews', 'jsdw-review-hub' )" ), 'hospitality property rails use All reviews' );
jsdwrh_assert( false !== strpos( $frontend_js, 'needsMore' ) && false !== strpos( $frontend_js, 'hideUnknown' ), 'hospitality script hides unknown sources and limits Read more' );
jsdwrh_assert( false !== strpos( $plugin_main, '1.3.7' ), 'plugin version is 1.3.7' );
$menu_src  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Admin/Menu.php' );
$admin_css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/admin.css' );
jsdwrh_assert( false !== strpos( $menu_src, 'jsdwrh-source-list' ) && false !== strpos( $menu_src, '<details class="jsdwrh-source"' ), 'sources page lists each source as a compact expandable row' );
jsdwrh_assert( false !== strpos( $menu_src, 'id="jsdwrh-ownerrez-form"' ) && false !== strpos( $menu_src, 'name="ownerrez_token"' ) && false !== strpos( $menu_src, 'id="jsdwrh-save-ownerrez"' ), 'OwnerRez credential fields and connect action stay on Sources' );
jsdwrh_assert( false !== strpos( $menu_src, 'id="jsdwrh-guesty-form"' ) && false !== strpos( $menu_src, 'name="guesty_client_secret"' ) && false !== strpos( $menu_src, 'id="jsdwrh-save-guesty"' ), 'Guesty credential fields and connect action stay on Sources' );
jsdwrh_assert( false !== strpos( $menu_src, 'id="jsdwrh-google-place"' ) && false !== strpos( $menu_src, 'id="jsdwrh-google-url"' ) && false !== strpos( $menu_src, 'id="jsdwrh-save-google"' ), 'Google place fields and connect action stay on Sources' );
jsdwrh_assert( false !== strpos( $menu_src, 'id="jsdwrh-allowlist"' ) && false !== strpos( $menu_src, 'id="jsdwrh-guesty-allowlist"' ), 'OwnerRez and Guesty allowlists stay on Sources' );
jsdwrh_assert( false === strpos( $menu_src, 'Save settings' ) || substr_count( $menu_src, 'Save settings' ) === 1, 'Sources does not add a Save settings button to every source row' );
jsdwrh_assert( false !== strpos( $admin_css, '.jsdwrh-source-summary' ) && false !== strpos( $admin_css, 'grid-template-columns:minmax(140px,1.4fr)' ), 'sources list uses the compact admin row layout' );
$schema_src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Frontend/SchemaMarkup.php' );
jsdwrh_assert( false !== strpos( $hospitality_css, ':only-child' ) && false !== strpos( $hospitality_css, 'flex-basis:100%' ), 'a single hospitality property review uses the rail width' );
jsdwrh_assert( false !== strpos( $rail_tpl, 'single_property_review' ) && false !== strpos( $rail_tpl, 'review_count_label' ), 'hospitality property rails hide All reviews for one review and can print a singular count' );
jsdwrh_assert( false !== strpos( $schema_src, '1 published guest review with' ) && false !== strpos( $schema_src, 'published guest reviews with' ), 'hospitality schema uses review for a count of 1 and keeps the plural sentence' );
jsdwrh_assert( false !== strpos( $frontend_js, 'range.hidden = !canScroll' ) && false !== strpos( $frontend_js, "reviewWord" ), 'hospitality rails hide scroll chrome when the rail cannot scroll' );
jsdwrh_assert( false !== strpos( $frontend_css, 'flex:0 0 calc((100% - 14px)/2)' ), 'classic rails keep the two-card width' );
jsdwrh_assert( false !== strpos( $hospitality_dir, 'name="source"' ) && false !== strpos( $hospitality_dir, 'All sources' ), 'hospitality directory includes a source filter' );
jsdwrh_assert( false !== strpos( $hospitality_dir, 'public_sorts()' ) && false === strpos( $hospitality_dir, 'Direct reviews first' ), 'hospitality directory sort omits Direct reviews first' );
jsdwrh_assert( false !== strpos( $display_src, "return 'newest';" ) && false !== strpos( $display_src, 'function public_sources' ), 'hospitality sort defaults to newest and public sources put Direct first' );
jsdwrh_assert( false !== strpos( $rail_tpl, 'public_sources' ) && false !== strpos( $rail_tpl, "__( 'Direct first, then newest', 'jsdw-review-hub' )" ), 'hospitality dialog can list Direct first while classic dialog keeps Direct first sort' );
jsdwrh_assert( false !== strpos( $classic_dir, 'Direct first, then newest' ) && false !== strpos( $classic_dir, "'direct' => 'Direct'" ), 'classic directory keeps Direct first sort and the Direct source option' );
jsdwrh_assert( false !== strpos( $frontend_js, "url.searchParams.set('source'" ) && false !== strpos( $frontend_js, 'source ||' ), 'clear filters and URL sync include the source filter' );
jsdwrh_assert( false !== strpos( $hospitality_css, 'minmax(0,.85fr) minmax(0,.7fr) minmax(0,.9fr)' ), 'hospitality toolbar keeps five filter columns from overflowing' );

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return (string) $url;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = null ) {
		return esc_attr( $text );
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		if ( 'jsdwrh_presentation' === $hook && ! empty( $GLOBALS['jsdwrh_test_presentation'] ) ) {
			return $GLOBALS['jsdwrh_test_presentation'];
		}
		return $value;
	}
}

require_once dirname( __DIR__, 2 ) . '/includes/Frontend/Display.php';
require_once dirname( __DIR__, 2 ) . '/includes/Frontend/Renderer.php';

$long_body = str_repeat( 'The townhouse kitchen made group meals easy and the garden stayed quiet after dinner. ', 6 );
$long_card = array(
	'id'           => 751,
	'body'         => $long_body,
	'excerpt'      => $long_body,
	'body_length'  => strlen( $long_body ),
	'display_name' => 'Ludivine K.',
	'initials'     => 'LK',
	'rating'       => 5,
	'title'        => '',
	'date_label'   => 'March 2026',
	'review_date'  => '2026-03-01',
	'source_label' => 'Direct',
	'estate_name'  => 'Burleith Retreat',
	'occasion'     => '',
	'review_url'   => 'https://example.test/reviews/#review-751',
);

$render_dialog_fallback = static function ( array $card, $presentation ) {
	$GLOBALS['jsdwrh_test_presentation'] = $presentation;
	$home              = false;
	$link_properties   = false;
	$show_full         = true;
	$context           = 'directory';
	$noscript_fallback = true;
	ob_start();
	echo '<noscript><div class="jsdwrh-grid">';
	include JSDWRH_PATH . 'templates/card.php';
	echo '</div></noscript>';
	return (string) ob_get_clean();
};

$dialog_hospitality = $render_dialog_fallback( $long_card, 'hospitality' );
jsdwrh_assert( false !== strpos( $rail_tpl, '$noscript_fallback  = true' ), 'dialog noscript cards are marked as already inside a noscript fallback' );
jsdwrh_assert( 1 === preg_match_all( '/<noscript\b/i', $dialog_hospitality ), 'a hospitality card inside the dialog noscript does not emit a nested noscript' );
jsdwrh_assert( false === strpos( $dialog_hospitality, 'is-clamped' ), 'a hospitality dialog fallback shows the long review without clamping' );
jsdwrh_assert( false !== strpos( $dialog_hospitality, esc_html( $long_body ) ), 'a hospitality dialog fallback includes the full review text' );

$dialog_classic = $render_dialog_fallback( $long_card, 'classic' );
jsdwrh_assert( 1 === preg_match_all( '/<noscript\b/i', $dialog_classic ), 'a classic card inside the dialog noscript does not emit a nested noscript' );

$GLOBALS['jsdwrh_test_presentation'] = 'classic';
$home              = false;
$link_properties   = false;
$show_full         = true;
$context           = 'rail';
$noscript_fallback = true;
$card              = $long_card;
ob_start();
echo '<noscript>';
include JSDWRH_PATH . 'templates/card.php';
echo '</noscript>';
$classic_rail_inside_noscript = (string) ob_get_clean();
jsdwrh_assert( 1 === preg_match_all( '/<noscript\b/i', $classic_rail_inside_noscript ), 'a classic rail card rendered inside a noscript does not emit a nested noscript' );

$GLOBALS['jsdwrh_test_presentation'] = 'hospitality';
$home              = false;
$link_properties   = false;
$show_full         = true;
$context           = 'rail';
$noscript_fallback = false;
$card              = $long_card;
ob_start();
include JSDWRH_PATH . 'templates/card.php';
$rail_hospitality = (string) ob_get_clean();
jsdwrh_assert( false !== strpos( $rail_hospitality, '<noscript>' ) && false !== strpos( $rail_hospitality, 'jsdwrh-stay-full' ), 'a long hospitality rail card still includes its own noscript fallback' );

$GLOBALS['jsdwrh_test_presentation'] = 'classic';
$context           = 'rail';
$noscript_fallback = false;
ob_start();
include JSDWRH_PATH . 'templates/card.php';
$rail_classic = (string) ob_get_clean();
jsdwrh_assert( false !== strpos( $rail_classic, '<noscript>' ), 'a classic property rail card still includes its own noscript fallback' );

echo "\n$passes passed, $failures failed\n";
exit( $failures ? 1 : 0 );
