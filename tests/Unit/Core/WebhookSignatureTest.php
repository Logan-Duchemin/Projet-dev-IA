<?php
/**
 * Tests de WebhookSignature.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\WebhookSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Signature des webhooks (test 11 du plan 0001).
 */
final class WebhookSignatureTest extends TestCase {

	private const SECRET    = "It's a Secret to Everybody";
	private const BODY      = 'Hello, World!';
	private const SIGNATURE = 'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17';

	/**
	 * Exemple officiel de la documentation GitHub.
	 */
	public function test_official_github_example_is_valid(): void {
		$this->assertTrue( ( new WebhookSignature() )->is_valid( self::BODY, self::SIGNATURE, self::SECRET ) );
	}

	/**
	 * Cas refusés.
	 *
	 * @param string      $body   Corps.
	 * @param string|null $header En-tête.
	 * @param string      $secret Secret.
	 */
	#[DataProvider( 'invalid_cases' )]
	public function test_rejects( string $body, ?string $header, string $secret ): void {
		$this->assertFalse( ( new WebhookSignature() )->is_valid( $body, $header, $secret ) );
	}

	/**
	 * Cas à refuser.
	 *
	 * @return array<string, array{string, string|null, string}>
	 */
	public static function invalid_cases(): array {
		$hex = substr( self::SIGNATURE, 7 );

		return array(
			'corps modifié'        => array( 'Hello, World?', self::SIGNATURE, self::SECRET ),
			'mauvais secret'       => array( self::BODY, self::SIGNATURE, 'autre secret' ),
			'en-tête sans sha256=' => array( self::BODY, $hex, self::SECRET ),
			'en-tête sha1='        => array( self::BODY, 'sha1=' . $hex, self::SECRET ),
			'en-tête absent'       => array( self::BODY, null, self::SECRET ),
			'en-tête vide'         => array( self::BODY, '', self::SECRET ),
			'secret vide'          => array( self::BODY, 'sha256=' . hash_hmac( 'sha256', self::BODY, '' ), '' ),
		);
	}
}
