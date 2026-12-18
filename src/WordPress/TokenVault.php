<?php
/**
 * Stockage du jeton GitHub (décision 0006).
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

/**
 * Lit le jeton dans la constante MDGITPUB_GITHUB_TOKEN, sinon dans l'option
 * mdgitpub_token, chiffrée avec sodium. Le jeton n'est jamais réaffiché.
 */
final class TokenVault {

	public const OPTION   = 'mdgitpub_token';
	public const CONSTANT = 'MDGITPUB_GITHUB_TOKEN';

	private const FORMAT = 'v1:';
	private const INFO   = 'mdgitpub-github-token-v1';

	/**
	 * Indique si le jeton vient de wp-config.php.
	 *
	 * @return bool
	 */
	public function uses_constant(): bool {
		return defined( self::CONSTANT ) && is_string( constant( self::CONSTANT ) ) && '' !== constant( self::CONSTANT );
	}

	/**
	 * Indique si un jeton est disponible.
	 *
	 * @return bool
	 */
	public function has_token(): bool {
		return null !== $this->get();
	}

	/**
	 * Indique si un jeton est enregistré dans les réglages (même illisible).
	 *
	 * @return bool
	 */
	public function has_stored_token(): bool {
		return '' !== (string) get_option( self::OPTION, '' );
	}

	/**
	 * Jeton en clair, ou null.
	 *
	 * @return string|null
	 */
	public function get(): ?string {
		if ( $this->uses_constant() ) {
			return (string) constant( self::CONSTANT );
		}

		$stored = get_option( self::OPTION, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return null;
		}

		return self::decrypt( $stored, wp_salt( 'auth' ) );
	}

	/**
	 * Chiffre et enregistre un jeton.
	 *
	 * @param string $token Jeton en clair.
	 */
	public function save( string $token ): void {
		update_option( self::OPTION, self::encrypt( $token, wp_salt( 'auth' ) ), false );
	}

	/**
	 * Efface le jeton enregistré.
	 */
	public function delete(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Chiffre un texte. Fonction pure, testée sans WordPress.
	 *
	 * @param string $plain Texte en clair.
	 * @param string $salt  Sel secret (wp_salt( 'auth' )).
	 * @return string Nonce et texte chiffré, encodés en base64 et préfixés.
	 */
	public static function encrypt( string $plain, string $salt ): string {
		$key    = self::key( $salt );
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
		sodium_memzero( $key );

		return self::FORMAT . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- stockage de données binaires chiffrées.
	}

	/**
	 * Déchiffre un texte. Renvoie null si les clés de wp-config.php ont changé
	 * ou si la valeur est abîmée.
	 *
	 * @param string $stored Valeur enregistrée.
	 * @param string $salt   Sel secret (wp_salt( 'auth' )).
	 * @return string|null
	 */
	public static function decrypt( string $stored, string $salt ): ?string {
		if ( ! str_starts_with( $stored, self::FORMAT ) ) {
			return null;
		}

		$raw = base64_decode( substr( $stored, strlen( self::FORMAT ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- lecture des données chiffrées.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}

		$key   = self::key( $salt );
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);
		sodium_memzero( $key );

		return false === $plain ? null : $plain;
	}

	/**
	 * Clé de 32 octets dérivée du sel par HKDF-SHA256.
	 *
	 * @param string $salt Sel secret.
	 * @return string
	 */
	private static function key( string $salt ): string {
		return hash_hkdf( 'sha256', $salt, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::INFO );
	}
}
