<?php
/**
 * Verrou contre deux synchronisations simultanées.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

/**
 * Verrou stocké dans une option : add_option() échoue si l'option existe
 * déjà. Il expire après 5 minutes, au cas où une synchronisation planterait.
 */
final class SyncLock {

	public const OPTION   = 'mdgitpub_sync_lock';
	public const DURATION = 300;

	/**
	 * Prend le verrou.
	 *
	 * @return bool Faux si une synchronisation est déjà en cours.
	 */
	public function acquire(): bool {
		if ( add_option( self::OPTION, time() + self::DURATION, '', false ) ) {
			return true;
		}

		$expires = (int) get_option( self::OPTION, 0 );
		if ( $expires >= time() ) {
			return false;
		}

		// Verrou expiré : une synchronisation précédente s'est arrêtée sans le rendre.
		delete_option( self::OPTION );

		return add_option( self::OPTION, time() + self::DURATION, '', false );
	}

	/**
	 * Rend le verrou.
	 */
	public function release(): void {
		delete_option( self::OPTION );
	}
}
