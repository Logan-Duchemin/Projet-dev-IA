<?php
/**
 * Tests de MarkdownConverter.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Tests\Unit\Core;

use MarkdownGitPublisher\Core\MarkdownConverter;
use PHPUnit\Framework\TestCase;

/**
 * Conversion Markdown → HTML (test 8 du plan 0001).
 */
final class MarkdownConverterTest extends TestCase {

	/**
	 * Convertisseur testé.
	 *
	 * @var MarkdownConverter
	 */
	private MarkdownConverter $converter;

	/**
	 * Prépare le convertisseur.
	 */
	protected function setUp(): void {
		$this->converter = new MarkdownConverter();
	}

	/**
	 * Titre, gras et lien.
	 */
	public function test_converts_heading_bold_and_link(): void {
		$html = $this->converter->convert( "## Titre\n\nDu **gras** et un [lien](https://example.org)." );

		$this->assertSame(
			"<h2>Titre</h2>\n<p>Du <strong>gras</strong> et un <a href=\"https://example.org\">lien</a>.</p>\n",
			$html
		);
	}

	/**
	 * Tableau GFM.
	 */
	public function test_converts_gfm_table(): void {
		$html = $this->converter->convert( "| A | B |\n|---|---|\n| 1 | 2 |" );

		$this->assertStringContainsString( '<table>', $html );
		$this->assertStringContainsString( '<th>A</th>', $html );
		$this->assertStringContainsString( '<td>2</td>', $html );
	}

	/**
	 * Liste de tâches et lien automatique GFM.
	 */
	public function test_converts_task_list_and_autolink(): void {
		$html = $this->converter->convert( "- [x] fait\n- [ ] à faire\n\nVoir https://example.org" );

		$this->assertStringContainsString( 'type="checkbox"', $html );
		$this->assertStringContainsString( '<a href="https://example.org">https://example.org</a>', $html );
	}

	/**
	 * Un lien `javascript:` n'est pas rendu cliquable.
	 *
	 * @param string $markdown Markdown avec un lien dangereux.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unsafe_links' )]
	public function test_unsafe_links_are_not_clickable( string $markdown ): void {
		$html = $this->converter->convert( $markdown );

		$this->assertStringNotContainsStringIgnoringCase( 'href="javascript:', $html );
	}

	/**
	 * Liens dangereux.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unsafe_links(): array {
		return array(
			'lien en ligne'    => array( '[clic](javascript:alert(1))' ),
			'majuscules'       => array( '[clic](JavaScript:alert(1))' ),
			'lien référencé'   => array( "[clic][x]\n\n[x]: javascript:alert(1)" ),
			'lien automatique' => array( '<javascript:alert(1)>' ),
		);
	}

	/**
	 * Le HTML brut est conservé (il sera filtré par wp_kses_post).
	 */
	public function test_raw_html_is_kept_for_later_filtering(): void {
		$html = $this->converter->convert( "<div class=\"note\">Note</div>\n" );

		$this->assertStringContainsString( '<div class="note">Note</div>', $html );
	}
}
