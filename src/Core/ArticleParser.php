<?php
/**
 * Lecture d'un fichier Markdown avec front matter.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- ces messages ne sont pas du HTML : ils vont dans le rapport, échappé par l'adaptateur WordPress à l'affichage (voir SettingsPage).

use MarkdownGitPublisher\Vendor\Symfony\Component\Yaml\Exception\ParseException;
use MarkdownGitPublisher\Vendor\Symfony\Component\Yaml\Yaml;

/**
 * Transforme le contenu d'un fichier `.md` en {@see Article}.
 *
 * Aucun champ n'est obligatoire. Un champ inconnu est ignoré. Une valeur
 * invalide lève une {@see InvalidArticle}.
 */
final class ArticleParser {

	/**
	 * Formats de date acceptés quand YAML rend la date sous forme de texte.
	 */
	private const DATE_FORMATS = array( 'Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d' );

	/**
	 * Crée le lecteur.
	 *
	 * @param MarkdownConverter $converter Convertisseur Markdown.
	 */
	public function __construct( private readonly MarkdownConverter $converter ) {
	}

	/**
	 * Lit un fichier.
	 *
	 * @param string $source_path Chemin du fichier dans le dépôt.
	 * @param string $contents    Contenu brut du fichier.
	 * @return Article
	 * @throws InvalidArticle Si le front matter ou une valeur est invalide.
	 */
	public function parse( string $source_path, string $contents ): Article {
		[ $front_matter, $markdown ] = $this->split( $source_path, $contents );

		$title = $this->optional_text( $source_path, $front_matter, 'title' );
		if ( null === $title ) {
			$title = $this->title_from_path( $source_path );
		}

		return new Article(
			source_path: $source_path,
			title: $title,
			status: $this->status( $source_path, $front_matter ),
			date: $this->date( $source_path, $front_matter ),
			slug: $this->optional_text( $source_path, $front_matter, 'slug' ),
			categories: $this->text_list( $source_path, $front_matter, 'categories' ),
			tags: $this->text_list( $source_path, $front_matter, 'tags' ),
			excerpt: $this->optional_text( $source_path, $front_matter, 'excerpt' ),
			template: $this->optional_text( $source_path, $front_matter, 'template' ),
			author: $this->optional_text( $source_path, $front_matter, 'author' ),
			content: $this->converter->convert( $markdown ),
		);
	}

	/**
	 * Sépare le front matter (lu en YAML) du corps Markdown.
	 *
	 * @param string $source_path Chemin du fichier.
	 * @param string $contents    Contenu brut.
	 * @return array{0: array<string, mixed>, 1: string}
	 * @throws InvalidArticle Si le front matter est mal formé.
	 */
	private function split( string $source_path, string $contents ): array {
		// Retire un éventuel BOM UTF-8 et uniformise les fins de ligne.
		$contents = str_replace( array( "\r\n", "\r" ), "\n", $contents );
		if ( str_starts_with( $contents, "\xEF\xBB\xBF" ) ) {
			$contents = substr( $contents, 3 );
		}

		if ( ! preg_match( '/\A---[ \t]*\n/', $contents, $opening ) ) {
			return array( array(), $contents );
		}

		$rest = substr( $contents, strlen( $opening[0] ) );
		if ( ! preg_match( '/^---[ \t]*$/m', $rest, $closing, PREG_OFFSET_CAPTURE ) ) {
			throw new InvalidArticle(
				$source_path,
				null,
				'front_matter_unclosed',
				sprintf( '%s: front matter is not closed (missing --- line).', $source_path )
			);
		}

		$yaml     = substr( $rest, 0, $closing[0][1] );
		$markdown = ltrim( substr( $rest, $closing[0][1] + strlen( $closing[0][0] ) ), "\n" );

		try {
			$data = Yaml::parse( $yaml, Yaml::PARSE_DATETIME | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE );
		} catch ( ParseException $e ) {
			throw new InvalidArticle(
				$source_path,
				null,
				'front_matter_unreadable',
				sprintf( '%s: front matter cannot be read: %s', $source_path, $e->getMessage() ),
				array( 'detail' => $e->getMessage() ),
				$e
			);
		}

		if ( null === $data ) {
			$data = array();
		}

		if ( ! is_array( $data ) || ( array() !== $data && array_is_list( $data ) ) ) {
			throw new InvalidArticle(
				$source_path,
				null,
				'front_matter_not_mapping',
				sprintf( '%s: front matter must be a list of "name: value" fields.', $source_path )
			);
		}

		return array( $data, $markdown );
	}

	/**
	 * Lit le statut.
	 *
	 * @param string               $source_path  Chemin du fichier.
	 * @param array<string, mixed> $front_matter Front matter.
	 * @return string
	 * @throws InvalidArticle Si le statut est inconnu.
	 */
	private function status( string $source_path, array $front_matter ): string {
		$status = $this->optional_text( $source_path, $front_matter, 'status' );
		if ( null === $status ) {
			return Article::STATUS_DRAFT;
		}

		$normalized = strtolower( $status );
		if ( Article::STATUS_DRAFT !== $normalized && Article::STATUS_PUBLISH !== $normalized ) {
			throw new InvalidArticle(
				$source_path,
				'status',
				'status_unknown',
				sprintf( '%s: status "%s" is unknown (expected draft or publish).', $source_path, $status ),
				array( 'value' => $status )
			);
		}

		return $normalized;
	}

	/**
	 * Lit la date et la rend au format `AAAA-MM-JJ HH:MM:SS`, sans fuseau.
	 *
	 * La date est prise telle qu'elle est écrite : c'est l'heure locale du
	 * site. YAML rend certaines dates comme objets en UTC ; on garde leurs
	 * chiffres sans conversion.
	 *
	 * @param string               $source_path  Chemin du fichier.
	 * @param array<string, mixed> $front_matter Front matter.
	 * @return string|null
	 * @throws InvalidArticle Si la date est impossible ou dans un autre format.
	 */
	private function date( string $source_path, array $front_matter ): ?string {
		$value = $front_matter['date'] ?? null;
		if ( null === $value || '' === $value ) {
			return null;
		}

		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( 'Y-m-d H:i:s' );
		}

		if ( is_string( $value ) ) {
			$text = trim( $value );
			foreach ( self::DATE_FORMATS as $format ) {
				$date = \DateTimeImmutable::createFromFormat( '!' . $format, $text, new \DateTimeZone( 'UTC' ) );
				// Le contrôle aller-retour refuse les dates « corrigées » par PHP (31 février, 25:00).
				if ( false !== $date && $date->format( $format ) === $text ) {
					return $date->format( 'Y-m-d H:i:s' );
				}
			}
		}

		$text = $this->describe( $value );
		throw new InvalidArticle(
			$source_path,
			'date',
			'date_invalid',
			sprintf( '%s: date "%s" is invalid (expected YYYY-MM-DD, YYYY-MM-DD HH:MM or YYYY-MM-DD HH:MM:SS).', $source_path, $text ),
			array( 'value' => $text )
		);
	}

	/**
	 * Lit un champ texte facultatif. Un nombre est accepté et converti.
	 *
	 * @param string               $source_path  Chemin du fichier.
	 * @param array<string, mixed> $front_matter Front matter.
	 * @param string               $field        Nom du champ.
	 * @return string|null Null si le champ est absent ou vide.
	 * @throws InvalidArticle Si la valeur n'est pas un texte.
	 */
	private function optional_text( string $source_path, array $front_matter, string $field ): ?string {
		$value = $front_matter[ $field ] ?? null;
		if ( null === $value ) {
			return null;
		}

		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			throw new InvalidArticle(
				$source_path,
				$field,
				'not_text',
				sprintf( '%s: %s must be a text (found: %s).', $source_path, $field, $this->describe( $value ) ),
				array( 'value' => $this->describe( $value ) )
			);
		}

		$text = trim( (string) $value );

		return '' === $text ? null : $text;
	}

	/**
	 * Lit un champ qui accepte un texte seul ou une liste de textes.
	 *
	 * @param string               $source_path  Chemin du fichier.
	 * @param array<string, mixed> $front_matter Front matter.
	 * @param string               $field        Nom du champ.
	 * @return list<string> Valeurs sans doublon ni valeur vide.
	 * @throws InvalidArticle Si une valeur n'est pas un texte.
	 */
	private function text_list( string $source_path, array $front_matter, string $field ): array {
		$value = $front_matter[ $field ] ?? null;
		if ( null === $value ) {
			return array();
		}

		$items = is_array( $value ) ? $value : array( $value );
		$texts = array();
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) && ! is_int( $item ) && ! is_float( $item ) ) {
				throw new InvalidArticle(
					$source_path,
					$field,
					'not_text_list',
					sprintf( '%s: %s must be a text or a list of texts (found: %s).', $source_path, $field, $this->describe( $item ) ),
					array( 'value' => $this->describe( $item ) )
				);
			}

			$text = trim( (string) $item );
			if ( '' !== $text && ! in_array( $text, $texts, true ) ) {
				$texts[] = $text;
			}
		}

		return $texts;
	}

	/**
	 * Titre par défaut : nom du fichier sans `.md`.
	 *
	 * @param string $source_path Chemin du fichier.
	 * @return string
	 */
	private function title_from_path( string $source_path ): string {
		$name = basename( $source_path );

		return (string) preg_replace( '/\.md\z/i', '', $name );
	}

	/**
	 * Décrit une valeur pour un message d'erreur.
	 *
	 * @param mixed $value Valeur lue.
	 * @return string
	 */
	private function describe( mixed $value ): string {
		return match ( true ) {
			is_string( $value ) => $value,
			is_bool( $value )   => $value ? 'true' : 'false',
			is_array( $value )  => 'list',
			is_scalar( $value ) => (string) $value,
			default             => get_debug_type( $value ),
		};
	}
}
