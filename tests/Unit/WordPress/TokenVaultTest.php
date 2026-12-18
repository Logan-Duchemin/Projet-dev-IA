<?php
/**
 * Tests du chiffrement de TokenVault.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\WordPress;

use MarkdownGitPublisher\WordPress\TokenVault;
use PHPUnit\Framework\TestCase;

/**
 * Chiffrement du jeton (décision 0006), sans WordPress : le sel est donné
 * par le test au lieu de wp_salt().
 */
final class TokenVaultTest extends TestCase {

	private const TOKEN = 'github_pat_11ABCDEFG0123456789_abcdefghijklmnopqrstuvwxyz';
	private const SALT  = 'sel-de-test-qui-remplace-wp_salt-auth';

	/**
	 * Aller-retour : le jeton chiffré se relit, et n'apparaît pas en clair.
	 */
	public function test_round_trip_and_no_plain_text(): void {
		$stored = TokenVault::encrypt( self::TOKEN, self::SALT );

		$this->assertStringStartsWith( 'v1:', $stored );
		$this->assertStringNotContainsString( self::TOKEN, $stored );
		$this->assertStringNotContainsString( 'github_pat', $stored );
		$this->assertSame( self::TOKEN, TokenVault::decrypt( $stored, self::SALT ) );
	}

	/**
	 * Deux chiffrements du même jeton diffèrent (nonce aléatoire).
	 */
	public function test_nonce_is_random(): void {
		$this->assertNotSame( TokenVault::encrypt( self::TOKEN, self::SALT ), TokenVault::encrypt( self::TOKEN, self::SALT ) );
	}

	/**
	 * Clés de wp-config.php changées : le jeton devient illisible.
	 */
	public function test_other_salt_cannot_decrypt(): void {
		$stored = TokenVault::encrypt( self::TOKEN, self::SALT );

		$this->assertNull( TokenVault::decrypt( $stored, 'autre-sel' ) );
	}

	/**
	 * Valeur abîmée ou d'un autre format : null, sans erreur PHP.
	 *
	 * @param string $stored Valeur enregistrée.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'damaged_values' )]
	public function test_damaged_values_give_null( string $stored ): void {
		$this->assertNull( TokenVault::decrypt( $stored, self::SALT ) );
	}

	/**
	 * Valeurs abîmées.
	 *
	 * @return array<string, array{string}>
	 */
	public static function damaged_values(): array {
		$valid    = TokenVault::encrypt( self::TOKEN, self::SALT );
		$tampered = substr( $valid, 0, -4 ) . ( 'AAAA' === substr( $valid, -4 ) ? 'BBBB' : 'AAAA' );

		return array(
			'vide'            => array( '' ),
			'jeton en clair'  => array( self::TOKEN ),
			'base64 invalide' => array( 'v1:@@@' ),
			'trop court'      => array( 'v1:' . base64_encode( 'court' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'modifié'         => array( $tampered ),
		);
	}
}
