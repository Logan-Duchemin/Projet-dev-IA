<?php
/**
 * Traduction des problèmes du cœur (décision 0009).
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\WordPress;

use MarkdownGitPublisher\Core\Problem;

/**
 * Transforme un {@see Problem} en texte traduit. Un code inconnu garde le
 * message anglais du cœur.
 */
final class Messages {

	/**
	 * Texte traduit d'un problème, non échappé.
	 *
	 * @param Problem $problem Problème.
	 * @return string
	 */
	public static function problem( Problem $problem ): string {
		$p = $problem->params;

		$path       = (string) ( $p['path'] ?? '' );
		$value      = (string) ( $p['value'] ?? '' );
		$repository = (string) ( $p['repository'] ?? '' );

		switch ( $problem->code ) {
			case 'front_matter_unclosed':
				/* translators: %s: file path in the repository. */
				return sprintf( __( '%s: the front matter is not closed (missing --- line).', 'markdown-git-publisher' ), $path );

			case 'front_matter_unreadable':
				/* translators: 1: file path in the repository, 2: YAML error, in English. */
				return sprintf( __( '%1$s: the front matter cannot be read: %2$s', 'markdown-git-publisher' ), $path, (string) ( $p['detail'] ?? '' ) );

			case 'front_matter_not_mapping':
				/* translators: %s: file path in the repository. */
				return sprintf( __( '%s: the front matter must be a list of "name: value" fields.', 'markdown-git-publisher' ), $path );

			case 'status_unknown':
				/* translators: 1: file path in the repository, 2: status found in the file. */
				return sprintf( __( '%1$s: status "%2$s" is unknown (expected draft or publish).', 'markdown-git-publisher' ), $path, $value );

			case 'date_invalid':
				/* translators: 1: file path in the repository, 2: date found in the file. */
				return sprintf( __( '%1$s: date "%2$s" is invalid (expected YYYY-MM-DD, YYYY-MM-DD HH:MM or YYYY-MM-DD HH:MM:SS).', 'markdown-git-publisher' ), $path, $value );

			case 'not_text':
				/* translators: 1: file path in the repository, 2: front matter field name, 3: value found. */
				return sprintf( __( '%1$s: %2$s must be a text (found: %3$s).', 'markdown-git-publisher' ), $path, (string) ( $p['field'] ?? '' ), $value );

			case 'not_text_list':
				/* translators: 1: file path in the repository, 2: front matter field name, 3: value found. */
				return sprintf( __( '%1$s: %2$s must be a text or a list of texts (found: %3$s).', 'markdown-git-publisher' ), $path, (string) ( $p['field'] ?? '' ), $value );

			case 'store_failed':
				/* translators: 1: file path in the repository, 2: error returned by WordPress. */
				return sprintf( __( '%1$s: the post could not be saved: %2$s', 'markdown-git-publisher' ), $path, (string) ( $p['detail'] ?? '' ) );

			case 'author_unknown':
				/* translators: 1: file path in the repository, 2: user login. */
				return sprintf( __( '%1$s: author "%2$s" does not exist, the default author was used.', 'markdown-git-publisher' ), $path, (string) ( $p['author'] ?? '' ) );

			case 'template_unavailable':
				/* translators: 1: file path in the repository, 2: template file name. */
				return sprintf( __( '%1$s: template "%2$s" is not available in the active theme, the default template was used.', 'markdown-git-publisher' ), $path, (string) ( $p['template'] ?? '' ) );

			case 'empty_folder':
				$count = (int) ( $p['count'] ?? 0 );
				return sprintf(
					/* translators: 1: folder in the repository, 2: number of posts. */
					_n(
						'No .md file was found in the folder "%1$s" of the repository, although %2$d post comes from it: nothing was changed. Check the folder and the branch.',
						'No .md file was found in the folder "%1$s" of the repository, although %2$d posts come from it: nothing was changed. Check the folder and the branch.',
						$count,
						'markdown-git-publisher'
					),
					(string) ( $p['folder'] ?? '' ),
					$count
				);

			case 'token_rejected':
				return __( 'GitHub rejected the token (invalid or expired).', 'markdown-git-publisher' );

			case 'access_denied':
				/* translators: %s: repository, as owner/name. */
				return sprintf( __( 'GitHub denied access to the repository %s. Check that the token has the "Contents: read" permission on it.', 'markdown-git-publisher' ), $repository );

			case 'not_found':
				/* translators: 1: repository, as owner/name, 2: branch name. */
				return sprintf( __( 'Repository %1$s or branch "%2$s" not found, or the token has no access to this repository.', 'markdown-git-publisher' ), $repository, (string) ( $p['branch'] ?? '' ) );

			case 'not_found_without_token':
				/* translators: 1: repository, as owner/name, 2: branch name. */
				return sprintf( __( 'Repository %1$s or branch "%2$s" not found. A private repository requires an access token.', 'markdown-git-publisher' ), $repository, (string) ( $p['branch'] ?? '' ) );

			case 'empty_repository':
				/* translators: %s: repository, as owner/name. */
				return sprintf( __( 'The repository %s is empty.', 'markdown-git-publisher' ), $repository );

			case 'rate_limited':
				return self::rate_limited( $p );

			case 'tree_truncated':
				return __( 'The repository has too many files to be read at once (GitHub truncated the list after 100,000 entries).', 'markdown-git-publisher' );

			case 'unexpected_response':
				return __( 'Unexpected response from GitHub while listing the repository files.', 'markdown-git-publisher' );

			case 'invalid_sha':
				/* translators: %s: file path in the repository. */
				return sprintf( __( '%s: invalid content identifier.', 'markdown-git-publisher' ), $path );

			case 'http_error':
				/* translators: %d: HTTP status code. */
				return sprintf( __( 'Unexpected error from GitHub (HTTP status %d).', 'markdown-git-publisher' ), (int) ( $p['status'] ?? 0 ) );

			case 'network':
				/* translators: %s: network error, as given by WordPress. */
				return sprintf( __( 'Cannot reach GitHub: %s', 'markdown-git-publisher' ), (string) ( $p['detail'] ?? '' ) );
		}

		return $problem->message;
	}

	/**
	 * Message pour la limite d'appels atteinte.
	 *
	 * @param array<string, string|int|bool|null> $p Valeurs du problème.
	 * @return string
	 */
	private static function rate_limited( array $p ): string {
		if ( isset( $p['retry_after'] ) ) {
			/* translators: %d: number of seconds. */
			$message = sprintf( _n( 'GitHub API rate limit reached. Retry in %d second.', 'GitHub API rate limit reached. Retry in %d seconds.', (int) $p['retry_after'], 'markdown-git-publisher' ), (int) $p['retry_after'] );
		} elseif ( isset( $p['reset'] ) ) {
			/* translators: %s: time, in the site's time format. */
			$message = sprintf( __( 'GitHub API rate limit reached. Retry after %s.', 'markdown-git-publisher' ), wp_date( (string) get_option( 'time_format' ), (int) $p['reset'] ) );
		} else {
			$message = __( 'GitHub API rate limit reached.', 'markdown-git-publisher' );
		}

		if ( empty( $p['has_token'] ) ) {
			$message .= ' ' . __( 'An access token raises the limit from 60 to 5,000 requests per hour.', 'markdown-git-publisher' );
		}

		return $message;
	}
}
