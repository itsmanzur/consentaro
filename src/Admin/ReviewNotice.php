<?php
/**
 * A polite, dismissible request for a WordPress.org review.
 *
 * Shown only to administrators, only on Consentaro's own admin screens, and only after the plugin has been
 * installed for 14 days. "Maybe later" hides it for another 14 days; "I already did" hides it for good.
 * Nothing is sent anywhere: the button just opens the plugin's review page on WordPress.org.
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Review request notice.
 */
final class ReviewNotice {

	private const OPT_INSTALLED = 'consentaro_installed_at';
	private const OPT_STATE     = 'consentaro_review_notice';
	private const ACTION        = 'consentaro_review_notice';
	private const DELAY         = 14 * DAY_IN_SECONDS;

	/**
	 * Hooks.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Is this one of Consentaro's own screens?
	 */
	private function onPluginScreen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		return 0 === strpos( $page, 'consentaro' );
	}

	/**
	 * Print the notice when it is due.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->onPluginScreen() ) {
			return;
		}

		$installed = (int) get_option( self::OPT_INSTALLED, 0 );
		if ( ! $installed ) {
			update_option( self::OPT_INSTALLED, time(), false );
			return;
		}

		$state = get_option( self::OPT_STATE, array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! empty( $state['done'] ) || time() < $installed + self::DELAY || time() < (int) ( $state['later_until'] ?? 0 ) ) {
			return;
		}

		$link = static function ( string $choice ): string {
			return wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::ACTION,
						'choice' => $choice,
					),
					admin_url( 'admin-post.php' )
				),
				self::ACTION
			);
		};
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Enjoying Consentaro?', 'consentaro' ); ?></strong>
				<?php esc_html_e( 'A short review on WordPress.org helps other site owners find it and helps a small independent team keep improving it. It takes about a minute.', 'consentaro' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="https://wordpress.org/support/plugin/consentaro/reviews/#new-post" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'consentaro' ); ?></a>
				<a class="button" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'consentaro' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $link( 'done' ) ); ?>"><?php esc_html_e( 'I already did', 'consentaro' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the choice and go back.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'consentaro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( (string) $_GET['choice'] ) ) : '';
		$state  = get_option( self::OPT_STATE, array() );
		$state  = is_array( $state ) ? $state : array();
		if ( 'done' === $choice ) {
			$state['done'] = 1;
		} else {
			$state['later_until'] = time() + self::DELAY;
		}
		update_option( self::OPT_STATE, $state, false );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=consentaro' ) );
		exit;
	}
}
