<?php
/**
 * Conversion du Markdown en HTML.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

use MarkdownGitPublisher\Vendor\League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Convertit du Markdown (CommonMark + GFM) en HTML.
 *
 * Le HTML brut écrit dans le Markdown est conservé : il est filtré plus tard
 * par l'adaptateur WordPress (`wp_kses_post`). Les liens dangereux
 * (`javascript:`, `vbscript:`, `file:`, certains `data:`) ne sont jamais rendus.
 */
final class MarkdownConverter {

	/**
	 * Convertisseur league/commonmark.
	 *
	 * @var GithubFlavoredMarkdownConverter
	 */
	private GithubFlavoredMarkdownConverter $converter;

	/**
	 * Prépare le convertisseur.
	 */
	public function __construct() {
		$this->converter = new GithubFlavoredMarkdownConverter(
			array(
				'html_input'         => 'allow',
				'allow_unsafe_links' => false,
			)
		);
	}

	/**
	 * Convertit un texte Markdown en HTML.
	 *
	 * @param string $markdown Texte Markdown.
	 * @return string HTML.
	 */
	public function convert( string $markdown ): string {
		return $this->converter->convert( $markdown )->getContent();
	}
}
