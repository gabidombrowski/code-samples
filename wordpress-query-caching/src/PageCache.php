<?php
declare( strict_types=1 );

namespace DigitalLotus\CachedEventListings;

/**
 * Purges the full-page cache for pages that render the listing.
 *
 * The object cache invalidation in EventRepository is not enough on hosts
 * with a page cache in front of PHP (WP Engine, a CDN): the generation bump
 * clears the query cache, but the page cache can keep serving the old HTML
 * until its own TTL expires. So the shortcode records which pages it renders
 * on, and every invalidation purges exactly those URLs.
 */
final class PageCache {

	public const OPTION = 'cel_listing_pages';

	/**
	 * Record a page as hosting the listing. Called on every render, but only
	 * writes when the page is new — reads are cached by the options API.
	 */
	public function remember( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}
		$ids = $this->page_ids();
		if ( in_array( $post_id, $ids, true ) ) {
			return;
		}
		$ids[] = $post_id;
		update_option( self::OPTION, $ids, true );
	}

	/**
	 * Purge the page cache for every recorded listing page.
	 *
	 * A page that no longer holds the shortcode may linger in the option;
	 * purging it is harmless (one extra cache miss), so no pruning pass
	 * is needed.
	 */
	public function purge(): void {
		$ids = $this->page_ids();
		if ( array() === $ids ) {
			return;
		}

		// WP Engine's page cache, when the plugin runs there.
		if ( class_exists( \WpeCommon::class ) && method_exists( \WpeCommon::class, 'purge_varnish_cache' ) ) {
			foreach ( $ids as $id ) {
				\WpeCommon::purge_varnish_cache( $id );
			}
		}

		/**
		 * Fires when the listing pages should be purged from any page cache.
		 *
		 * Other hosts and CDNs hook here, e.g.:
		 * add_action( 'cel_purge_listing_pages', fn( $ids ) => ... );
		 *
		 * @param int[] $ids Post IDs of pages that render the listing.
		 */
		do_action( 'cel_purge_listing_pages', $ids );
	}

	/**
	 * @return int[]
	 */
	private function page_ids(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'intval', $stored ),
				static fn( int $id ): bool => $id > 0
			)
		);
	}
}
