<?php
/**
 * Nettoyage à la désinstallation.
 *
 * Supprime les réglages, le jeton chiffré, le dernier rapport et le verrou.
 * Les articles importés sont gardés ; on retire seulement leur lien avec le
 * dépôt, ils deviennent des articles ordinaires.
 *
 * @package MarkdownGitPublisher
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'mdgitpub_settings', 'mdgitpub_token', 'mdgitpub_last_report', 'mdgitpub_sync_lock' ) as $mdgitpub_option ) {
	delete_option( $mdgitpub_option );
}

delete_post_meta_by_key( 'mdgitpub_source_path' );
delete_post_meta_by_key( 'mdgitpub_source_sha' );
