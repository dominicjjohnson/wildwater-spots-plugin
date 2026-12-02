<?php
/**
 * WP-CLI commands.
 *
 * @package WildwaterSpots
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage water spot data.
 */
class WWS_CLI {

	/**
	 * Pull the latest data from every source and update the spot pages.
	 *
	 * ## OPTIONS
	 *
	 * [--source=<id>]
	 * : Only run one source (e.g. ea_bwq).
	 *
	 * [--force]
	 * : Run even if another sync holds the lock.
	 *
	 * ## EXAMPLES
	 *
	 *     # Nightly server cron
	 *     15 3 * * * cd /path/to/wordpress && wp wildwater sync --quiet
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function sync( $args, $assoc_args ) {
		$summary = WWS_Sync::run(
			array(
				'source' => isset( $assoc_args['source'] ) ? $assoc_args['source'] : null,
				'force'  => ! empty( $assoc_args['force'] ),
				'log'    => function ( $msg ) {
					WP_CLI::log( $msg );
				},
			)
		);
		if ( ! empty( $summary['skipped'] ) ) {
			WP_CLI::warning( 'Skipped: a sync is already running.' );
			return;
		}
		foreach ( $summary['errors'] as $err ) {
			WP_CLI::warning( $err );
		}
		WP_CLI::success( sprintf( '%d created, %d updated, %d no longer in source (%.1fs)', $summary['created'], $summary['updated'], $summary['deactivated'], $summary['seconds'] ) );
	}

	/**
	 * Show the result of the last sync.
	 */
	public function status() {
		$last = get_option( 'wws_last_sync' );
		if ( ! $last ) {
			WP_CLI::log( 'Never synced.' );
			return;
		}
		WP_CLI::log( sprintf( 'Last sync %s: %d created, %d updated, %d no longer in source, %d errors', wp_date( 'Y-m-d H:i', $last['finished'] ), $last['created'], $last['updated'], $last['deactivated'], count( $last['errors'] ) ) );
		$next = wp_next_scheduled( WWS_Sync::CRON_HOOK );
		WP_CLI::log( $next ? 'Next WP-Cron run: ' . wp_date( 'Y-m-d H:i', $next ) : 'WP-Cron not scheduled (server cron mode).' );
	}
}
