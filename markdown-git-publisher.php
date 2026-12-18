<?php
/**
 * Plugin Name:       Markdown Git Publisher
 * Description:       Publishes posts written in Markdown in a GitHub repository, and keeps them up to date on every push.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Logan Duchemin
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       markdown-git-publisher
 * Domain Path:       /languages
 *
 * @package MarkdownGitPublisher
 */

defined( 'ABSPATH' ) || exit;

define( 'MDGITPUB_VERSION', '0.1.0' );
define( 'MDGITPUB_FILE', __FILE__ );

if ( ! is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'Markdown Git Publisher: dependencies are missing. Run "composer install" in the plugin folder.', 'markdown-git-publisher' )
				. '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/vendor-prefixed/autoload.php';

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'MarkdownGitPublisher\\';
		if ( 0 !== strpos( $class_name, $prefix ) || 0 === strpos( $class_name, $prefix . 'Vendor\\' ) ) {
			return;
		}

		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

MarkdownGitPublisher\WordPress\Plugin::instance()->register();
